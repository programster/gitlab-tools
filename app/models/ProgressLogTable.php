<?php

/*
 * The progress_log table, which keeps track of how much work has been done on each project over time.
 */

use Programster\PgsqlLib\PgSqlConnection;
use Programster\PgsqlObjects\AbstractUuidTable;
use Programster\PgsqlObjects\CacheMode;
use Programster\PgsqlObjects\SortBy;
use Programster\PgsqlObjects\SortOrder;

/**
 * @extends AbstractUuidTable<ProgressLogRecord>
 */
final class ProgressLogTable extends AbstractUuidTable
{
    /**
     * Load a project's progress logs, oldest first.
     */
    public function loadForProject(int $projectId) : ProgressLogCollection
    {
        $sortBy = new SortBy('recorded_at', SortOrder::ASC);
        $records = $this->loadWhereAnd(['project_id' => $projectId], CacheMode::IGNORE_CACHE, $sortBy);

        $createLog = function (ProgressLogRecord $record) : ProgressLog {
            return $record->createProgressLog();
        };

        return new ProgressLogCollection(...array_map($createLog, $records));
    }


    /**
     * Save new progress logs, in as few queries as it takes.
     */
    public function insertLogs(ProgressLog ...$logs) : void
    {
        $createRow = function (ProgressLog $log) : array {
            return [
                'project_id' => $log->getProjectId(),
                'seconds_remaining' => $log->getSecondsRemaining(),
                'seconds_worked' => $log->getSecondsWorked(),
                'open_issues' => $log->getNumIssuesOpen(),
                'closed_issues' => $log->getNumIssuesClosed(),
                'recorded_at' => $log->getRecordedAt(),
            ];
        };

        if (count($logs) > 0)
        {
            $this->batchInsert(array_map($createRow, $logs));
        }
    }


    public function getDb() : PgSqlConnection
    {
        return SiteSpecific::getDb();
    }


    public function getFieldsThatAllowNull() : array
    {
        return [];
    }


    public function getFieldsThatHaveDefaults() : array
    {
        return [];
    }


    public function getVirtualFields() : array
    {
        return [];
    }


    public function getObjectClassName() : string
    {
        return ProgressLogRecord::class;
    }


    public function getTableName() : string
    {
        return 'progress_log';
    }
}
