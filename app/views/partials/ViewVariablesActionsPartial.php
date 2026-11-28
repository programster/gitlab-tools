<?php

/*
 * The buttons at the top of a project's CI/CD variables page: back to the project, open its variables in GitLab, and
 * add a variable (which VariablesPage.ts opens the form for).
 */

use Programster\AbstractView\AbstractView;
use Programster\GitlabSdk\Models\Project;

final class ViewVariablesActionsPartial extends AbstractView
{
    private readonly Project $m_project;


    public function __construct(Project $project)
    {
        $this->m_project = $project;
    }


    protected function renderContent() : void
    {
        $settingsUrl = $this->m_project->getWebUrl() . "/-/settings/ci_cd#js-cicd-variables-settings";
?>
<a class="btn" href="/projects/<?= $this->m_project->getId(); ?>">Back to the project</a>
<a class="btn" href="<?= htmlspecialchars($settingsUrl); ?>">Open in GitLab</a>
<button type="button" class="btn btn-primary" id="variable-add">Add variable</button>
<?php
    }
}
