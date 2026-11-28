<?php

/*
 * A table of projects, each linking to its page on this site, with a checkbox to select it (e.g. to export it), and
 * the text it can be found by, for ProjectsPage.ts's filter.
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
<div class="table-wrap">
    <table class="table table-hover">
        <thead>
            <tr>
                <th scope="col" class="shrink">
                    <input type="checkbox" id="projects-select-all" aria-label="Select every project shown">
                </th>
                <th scope="col">Project</th>
                <th scope="col">Path</th>
                <th scope="col" class="num">ID</th>
            </tr>
        </thead>
        <tbody id="projects-rows">
            <?php foreach ($this->m_projects as $project) { ?>
                <?php $findText = "{$project->getNameWithNamespace()} {$project->getPathWithNamespace()}"; ?>
                <tr data-find-text="<?= htmlspecialchars(strtolower($findText)); ?>">
                    <td>
                        <input
                            type="checkbox"
                            data-select-key="<?= $project->getId(); ?>"
                            data-name="<?= htmlspecialchars($project->getNameWithNamespace()); ?>"
                            aria-label="Select <?= htmlspecialchars($project->getNameWithNamespace()); ?>"
                        >
                    </td>
                    <td>
                        <a href="/projects/<?= $project->getId(); ?>">
                            <?= htmlspecialchars($project->getNameWithNamespace()); ?>
                        </a>
                    </td>
                    <td class="mono muted"><?= htmlspecialchars($project->getPathWithNamespace()); ?></td>
                    <td class="num muted"><?= $project->getId(); ?></td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
</div>
<?php
    }
}
