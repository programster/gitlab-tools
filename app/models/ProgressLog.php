<?php

/*
 * A record of a project's progress at one moment, which scripts/ProgressRecorder.php saves, and the burndown chart
 * is drawn from. ProgressLogTable loads and saves them.
 */

final readonly class ProgressLog
{
    private int $m_projectId;
    private int $m_secondsRemaining;
    private int $m_secondsWorked;
    private int $m_numIssuesOpen;
    private int $m_numIssuesClosed;
    private int $m_recordedAt;


    /**
     * @param int $projectId - the ID of the GitLab project.
     * @param int $secondsRemaining - the estimated time left on its open issues, in seconds.
     * @param int $secondsWorked - the time spent on its issues, in seconds.
     * @param int $numIssuesOpen - how many issues were open.
     * @param int $numIssuesClosed - how many issues were closed.
     * @param int $recordedAt - when it was recorded, as a UTC Unix timestamp.
     */
    public function __construct(
        int $projectId,
        int $secondsRemaining,
        int $secondsWorked,
        int $numIssuesOpen,
        int $numIssuesClosed,
        int $recordedAt
    )
    {
        $this->m_projectId = $projectId;
        $this->m_secondsRemaining = $secondsRemaining;
        $this->m_secondsWorked = $secondsWorked;
        $this->m_numIssuesOpen = $numIssuesOpen;
        $this->m_numIssuesClosed = $numIssuesClosed;
        $this->m_recordedAt = $recordedAt;
    }


    # Accessors
    public function getProjectId() : int { return $this->m_projectId; }
    public function getSecondsRemaining() : int { return $this->m_secondsRemaining; }
    public function getSecondsWorked() : int { return $this->m_secondsWorked; }
    public function getNumIssuesOpen() : int { return $this->m_numIssuesOpen; }
    public function getNumIssuesClosed() : int { return $this->m_numIssuesClosed; }
    public function getRecordedAt() : int { return $this->m_recordedAt; }
}
