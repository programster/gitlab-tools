<?php

/*
 * Reads and records how each kind of sync from GitLab is getting on, in the sync_status table, which has a row for
 * each kind once it has first run. Every value is sent as a parameter.
 */

use Programster\PgsqlLib\PgSqlConnection;

final readonly class SyncStatusRepository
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
     * Load how a kind of sync is getting on, which is that it has never run if it has no row yet.
     */
    public function load(SyncKind $kind) : SyncStatus
    {
        $result = $this->m_db->query('SELECT * FROM "sync_status" WHERE "kind" = $1', [$kind->value]);
        $row = pg_fetch_assoc($result);
        return is_array($row) ? SyncStatus::createFromDatabaseRow($row) : SyncStatus::createNeverRun($kind);
    }


    /**
     * Record that a sync has started, with no progress yet.
     */
    public function markStarted(SyncKind $kind, int $startedAt) : void
    {
        $this->upsert($kind, ['running_since' => $startedAt, 'num_done' => null, 'num_total' => null]);
    }


    /**
     * Record how far through the things it works through (e.g. projects) the sync that's running is.
     */
    public function markProgress(SyncKind $kind, int $numDone, int $numTotal) : void
    {
        $this->upsert($kind, ['num_done' => $numDone, 'num_total' => $numTotal]);
    }


    /**
     * Record that a sync worked. Call it in the same transaction as the sync's last changes to the cache (see
     * GitlabCache::runForConnection()), so it's thrown away with them if the GitLab address changed in the meantime.
     *
     * @param SyncKind $kind - what was synced.
     *
     * @param int $startedAt - when it started, as everything that changed in GitLab before then is now in the cache.
     *
     * @param int $finishedAt - when it finished.
     *
     * @return void
     */
    public function markSucceeded(SyncKind $kind, int $startedAt, int $finishedAt) : void
    {
        $values = [
            'running_since' => null,
            'num_done' => null,
            'num_total' => null,
            'last_finished_at' => $finishedAt,
            'last_succeeded_at' => $finishedAt,
            'synced_from' => $startedAt,
            'error' => null,
        ];

        $this->upsert($kind, $values);
    }


    /**
     * Record that a sync failed, and why, in words that can be shown on its page.
     */
    public function markFailed(SyncKind $kind, string $error, int $finishedAt) : void
    {
        $values = [
            'running_since' => null,
            'num_done' => null,
            'num_total' => null,
            'last_finished_at' => $finishedAt,
            'error' => $error,
        ];

        $this->upsert($kind, $values);
    }


    /**
     * Record that no sync of a kind is running, e.g. when its worker starts, as one that was running when the worker
     * last stopped will never finish.
     */
    public function markNotRunning(SyncKind $kind) : void
    {
        $this->upsert($kind, ['running_since' => null, 'num_done' => null, 'num_total' => null]);
    }


    /**
     * Record that a kind of sync's page was looked at, which makes the pipelines sync more often while it is.
     */
    public function markViewed(SyncKind $kind, int $viewedAt) : void
    {
        $this->upsert($kind, ['viewed_at' => $viewedAt]);
    }


    /**
     * Forget every kind of sync's status, when the cache is emptied, so each starts again from scratch.
     */
    public function deleteAll() : void
    {
        $this->m_db->query('DELETE FROM "sync_status"');
    }


    /**
     * Set some of a kind of sync's columns, adding its row if it hasn't one yet.
     * @param array<string, int|string|null> $values - the values, by column.
     */
    private function upsert(SyncKind $kind, array $values) : void
    {
        $columns = ['kind', ...array_keys($values)];
        $escapedColumns = $this->m_db->escapeIdentifiers($columns);
        $placeholders = [];
        $updates = [];

        foreach ($escapedColumns as $index => $escapedColumn)
        {
            $placeholders[] = '$' . ($index + 1);

            if ($index > 0)
            {
                $updates[] = "{$escapedColumn} = EXCLUDED.{$escapedColumn}";
            }
        }

        $query =
            'INSERT INTO "sync_status" (' . implode(", ", $escapedColumns) . ') '
            . 'VALUES (' . implode(", ", $placeholders) . ') '
            . 'ON CONFLICT ("kind") DO UPDATE SET ' . implode(", ", $updates);

        $this->m_db->query($query, [$kind->value, ...array_values($values)]);
    }
}
