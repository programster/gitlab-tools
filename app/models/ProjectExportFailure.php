<?php

/*
 * A project GitLab wouldn't export, and why.
 */

use Programster\GitlabSdk\Models\Project;

final readonly class ProjectExportFailure
{
    private Project $m_project;
    private string $m_reason;


    public function __construct(Project $project, string $reason)
    {
        $this->m_project = $project;
        $this->m_reason = $reason;
    }


    # Accessors
    public function getProject() : Project { return $this->m_project; }
    public function getReason() : string { return $this->m_reason; }
}
