<?php

/*
 * Which CI/CD pipeline to act on (e.g. to cancel or retry), or fetch the jobs of, by its project's ID and its own.
 */

namespace Programster\GitlabSdk\Models;

use Programster\GitlabSdk\Exceptions\ExceptionInvalidArgument;

final readonly class PipelineReference
{
    private int $m_projectId;
    private int $m_pipelineId;


    /**
     * @param int $projectId - the ID of the project the pipeline belongs to.
     * @param int $pipelineId - the pipeline's ID (not its number within the project, its iid).
     * @throws ExceptionInvalidArgument - if an ID isn't positive.
     */
    public function __construct(int $projectId, int $pipelineId)
    {
        if ($projectId < 1 || $pipelineId < 1)
        {
            throw new ExceptionInvalidArgument("Project and pipeline IDs must be positive integers.");
        }

        $this->m_projectId = $projectId;
        $this->m_pipelineId = $pipelineId;
    }


    # Accessors
    public function getProjectId() : int { return $this->m_projectId; }
    public function getPipelineId() : int { return $this->m_pipelineId; }
}
