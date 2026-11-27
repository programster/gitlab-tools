<?php

/*
 * Which CI/CD job to act on (e.g. to cancel or retry), by its project's ID and its own.
 */

namespace Programster\GitlabSdk\Models;

use Programster\GitlabSdk\Exceptions\ExceptionInvalidArgument;

final readonly class JobReference
{
    private int $m_projectId;
    private int $m_jobId;


    /**
     * @param int $projectId - the ID of the project the job belongs to.
     * @param int $jobId - the job's ID.
     * @throws ExceptionInvalidArgument - if an ID isn't positive.
     */
    public function __construct(int $projectId, int $jobId)
    {
        if ($projectId < 1 || $jobId < 1)
        {
            throw new ExceptionInvalidArgument("Project and job IDs must be positive integers.");
        }

        $this->m_projectId = $projectId;
        $this->m_jobId = $jobId;
    }


    # Accessors
    public function getProjectId() : int { return $this->m_projectId; }
    public function getJobId() : int { return $this->m_jobId; }
}
