<?php

/*
 * A row of the progress_log table. The rest of the site uses ProgressLog, which is readonly, so this is only used by
 * ProgressLogTable, to load and save them.
 */

use Programster\PgsqlObjects\AbstractRecord;
use Programster\PgsqlObjects\TableInterface;

final class ProgressLogRecord extends AbstractRecord
{
    private ?int $m_projectId = null;
    private ?int $m_secondsRemaining = null;
    private ?int $m_secondsWorked = null;
    private ?int $m_openIssues = null;
    private ?int $m_closedIssues = null;
    private ?int $m_recordedAt = null;


    public function getTableHandler() : TableInterface
    {
        return ProgressLogTable::getInstance();
    }


    /**
     * Create the readonly ProgressLog of this row.
     * @throws LogicException - if a column wasn't loaded, which can only happen for a record that was never saved.
     */
    public function createProgressLog() : ProgressLog
    {
        if (
               $this->m_projectId === null
            || $this->m_secondsRemaining === null
            || $this->m_secondsWorked === null
            || $this->m_openIssues === null
            || $this->m_closedIssues === null
            || $this->m_recordedAt === null
        )
        {
            throw new LogicException("A progress log record is missing a column.");
        }

        return new ProgressLog(
            $this->m_projectId,
            $this->m_secondsRemaining,
            $this->m_secondsWorked,
            $this->m_openIssues,
            $this->m_closedIssues,
            $this->m_recordedAt
        );
    }


    protected function getAccessorFunctions() : array
    {
        return [
            'project_id' => function () : ?int { return $this->m_projectId; },
            'seconds_remaining' => function () : ?int { return $this->m_secondsRemaining; },
            'seconds_worked' => function () : ?int { return $this->m_secondsWorked; },
            'open_issues' => function () : ?int { return $this->m_openIssues; },
            'closed_issues' => function () : ?int { return $this->m_closedIssues; },
            'recorded_at' => function () : ?int { return $this->m_recordedAt; },
        ];
    }


    protected function getSetFunctions() : array
    {
        return [
            'project_id' => function (?int $x) : void { $this->m_projectId = $x; },
            'seconds_remaining' => function (?int $x) : void { $this->m_secondsRemaining = $x; },
            'seconds_worked' => function (?int $x) : void { $this->m_secondsWorked = $x; },
            'open_issues' => function (?int $x) : void { $this->m_openIssues = $x; },
            'closed_issues' => function (?int $x) : void { $this->m_closedIssues = $x; },
            'recorded_at' => function (?int $x) : void { $this->m_recordedAt = $x; },
        ];
    }
}
