<?php

/*
 * A project export that's waiting in the task queue for a worker to ask GitLab for it.
 */

final readonly class QueuedExport
{
    private int $m_projectId;
    private int $m_availableAt;


    /**
     * @param int $projectId - the project to export.
     * @param int $availableAt - when it'll be asked for, at the earliest, as a UTC Unix timestamp.
     */
    public function __construct(int $projectId, int $availableAt)
    {
        $this->m_projectId = $projectId;
        $this->m_availableAt = $availableAt;
    }


    # Accessors
    public function getProjectId() : int { return $this->m_projectId; }
    public function getAvailableAt() : int { return $this->m_availableAt; }
}
