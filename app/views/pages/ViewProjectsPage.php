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
?>
<?= new ViewJumbotronPartial("Projects", "View your projects."); ?>
<div class="container-fluid">
    <?= new ViewProjectsTablePartial($this->m_projects); ?>
</div>
<?php
    }
}
