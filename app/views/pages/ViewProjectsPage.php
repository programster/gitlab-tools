<?php

/*
 * The list of every project.
 */

use Programster\AbstractView\AbstractView;
use Programster\GitlabSdk\Collections\ProjectCollection;

final class ViewProjectsPage extends AbstractView
{
    private readonly ProjectCollection $m_projects;


    public function __construct(ProjectCollection $projects)
    {
        $this->m_projects = $projects;
    }


    protected function renderContent() : void
    {
        $description = "Every project the access token can see. Open one for its burndown chart and open issues.";
?>
<?= new ViewPageHeaderPartial("Projects", $description); ?>
<?= new ViewProjectsTablePartial($this->m_projects); ?>
<?php
    }
}
