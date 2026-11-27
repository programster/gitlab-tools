<?php

/*
 * Reads the log table that the site's logger (pgsql-logger) writes to, for the Logs page. pgsql-logger only writes
 * logs, so these are the site's own queries, with every value sent as a parameter.
 */

use Programster\Log\LogLevel;
use Programster\PgsqlLib\PgSqlConnection;
use Programster\PgsqlLogger\PgSqlLogger;

final readonly class LogRepository
{
    private PgSqlConnection $m_db;


    public function __construct(PgSqlConnection $db)
    {
        $this->m_db = $db;
    }


    public static function create() : self
    {
        return new self(SiteSpecific::getDb());
    }


    /**
     * Count the logs that match a filter (whichever page it's on).
     */
    public function count(LogFilter $filter) : int
    {
        [$where, $params] = $this->createWhereClause($filter);
        $result = $this->m_db->query("SELECT COUNT(*) AS num_logs FROM {$this->getEscapedTable()} {$where}", $params);
        $row = pg_fetch_assoc($result);
        return is_array($row) ? (int) $row['num_logs'] : 0;
    }


    /**
     * Load the filter's page of the logs that match it, newest first.
     */
    public function loadPage(LogFilter $filter) : LogEntryCollection
    {
        [$where, $params] = $this->createWhereClause($filter);
        $perPage = $filter->getPerPage()->value;
        $params[] = $perPage;
        $params[] = ($filter->getPage() - 1) * $perPage;
        $limitPlaceholder = '$' . (count($params) - 1);
        $offsetPlaceholder = '$' . count($params);

        $query =
            "SELECT * FROM {$this->getEscapedTable()} {$where} "
            . "ORDER BY \"created_at\" DESC, \"id\" DESC LIMIT {$limitPlaceholder} OFFSET {$offsetPlaceholder}";

        $result = $this->m_db->query($query, $params);
        $entries = [];

        while (is_array($row = pg_fetch_assoc($result)))
        {
            $entries[] = LogEntry::createFromDatabaseRow($row);
        }

        return new LogEntryCollection(...$entries);
    }


    /**
     * Load one log.
     * @throws ExceptionNoSuchLog - if there's no log with that ID, or it isn't a UUID.
     */
    public function load(string $id) : LogEntry
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id) !== 1)
        {
            throw new ExceptionNoSuchLog($id);
        }

        $result = $this->m_db->query("SELECT * FROM {$this->getEscapedTable()} WHERE \"id\" = \$1", [$id]);
        $row = pg_fetch_assoc($result);

        if (!is_array($row))
        {
            throw new ExceptionNoSuchLog($id);
        }

        return LogEntry::createFromDatabaseRow($row);
    }


    /**
     * Delete the logs from before a time, e.g. to keep the table from growing forever.
     * @return int - how many were deleted.
     */
    public function deleteOlderThan(float $timestamp) : int
    {
        $result = $this->m_db->query("DELETE FROM {$this->getEscapedTable()} WHERE \"created_at\" < \$1", [$timestamp]);
        return pg_affected_rows($result);
    }


    /**
     * Create the WHERE clause for a filter, with a $n placeholder for each value.
     * @return array{0: string, 1: list<string|float>} - the clause ("" if it filters nothing), and its values.
     */
    private function createWhereClause(LogFilter $filter) : array
    {
        $conditions = [];
        $params = [];

        if (count($filter->getLevels()) > 0)
        {
            $getValue = function (LogLevel $level) : string { return $level->value; };
            $levelType = $this->m_db->escapeIdentifier(PgSqlLogger::DEFAULT_LEVEL_TYPE);
            $params[] = "{" . implode(",", $filter->getLevels()->map($getValue)) . "}";
            $conditions[] = "\"level\" = ANY(\$" . count($params) . "::{$levelType}[])";
        }

        if ($filter->getAfter() !== null)
        {
            $params[] = $filter->getAfter();
            $conditions[] = "\"created_at\" >= \$" . count($params);
        }

        if ($filter->getBefore() !== null)
        {
            $params[] = $filter->getBefore();
            $conditions[] = "\"created_at\" <= \$" . count($params);
        }

        if ($filter->getSearch() !== "")
        {
            $params[] = "%" . addcslashes($filter->getSearch(), "\\%_") . "%";
            $conditions[] = "\"message\" ILIKE \$" . count($params);
        }

        $where = (count($conditions) > 0) ? "WHERE " . implode(" AND ", $conditions) : "";
        return [$where, $params];
    }


    private function getEscapedTable() : string
    {
        return $this->m_db->escapeIdentifier(PgSqlLogger::DEFAULT_TABLE);
    }
}
