<?php

/*
 * A table of projects, each linking to its page on this site.
 */

use Programster\AbstractView\AbstractView;
use Programster\GitlabSdk\Collections\ProjectCollection;

final class ViewProjectsTablePartial extends AbstractView
{
    private readonly ProjectCollection $m_projects;


    public function __construct(ProjectCollection $projects)
    {
        $this->m_projects = $projects;
    }


    protected function renderContent() : void
    {
?>
<table class="table table-hover">
    <thead>
        <tr>
            <th>ID</th>
            <th>Name</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($this->m_projects as $project) { ?>
            <tr>
                <td><?= $project->getId(); ?></td>
                <td>
                    <a href="/projects/<?= $project->getId(); ?>">
                        <?= htmlspecialchars($project->getNameWithNamespace()); ?>
                    </a>
                </td>
            </tr>
        <?php } ?>
    </tbody>
</table>
<?php
    }
}
