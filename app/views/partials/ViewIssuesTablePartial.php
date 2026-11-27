<?php

/*
 * A table of issues from any project, showing the project each belongs to.
 */

use Programster\AbstractView\AbstractView;
use Programster\GitlabSdk\Collections\IssueCollection;

final class ViewIssuesTablePartial extends AbstractView
{
    private readonly IssueCollection $m_issues;
    private readonly ProjectMap $m_projects;


    /**
     * @param IssueCollection $issues - the issues to list.
     *
     * @param ProjectMap $projects - the projects, by ID, to show each issue's project. An issue whose project isn't in
     * it is shown with its project ID.
     */
    public function __construct(IssueCollection $issues, ProjectMap $projects)
    {
        $this->m_issues = $issues;
        $this->m_projects = $projects;
    }


    protected function renderContent() : void
    {
?>
<table class="table table-hover">
    <thead>
        <tr>
            <th>Title</th>
            <th>Project</th>
            <th>Time spent</th>
            <th>Estimate</th>
            <th>Status</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($this->m_issues as $issue) { ?>
            <?php
            $projectId = $issue->getProjectId();

            $projectName = $this->m_projects->containsKey($projectId)
                ? $this->m_projects->get($projectId)->getNameWithNamespace()
                : "Project {$projectId}";
            ?>
            <tr>
                <td>
                    <a href="<?= htmlspecialchars($issue->getWebUrl()); ?>">
                        <?= htmlspecialchars($issue->getTitle()); ?>
                    </a>
                </td>
                <td><a href="/projects/<?= $projectId; ?>"><?= htmlspecialchars($projectName); ?></a></td>
                <td><?= htmlspecialchars($issue->getTimeStats()->getHumanTotalTimeSpent()); ?></td>
                <td><?= htmlspecialchars($issue->getTimeStats()->getHumanTimeEstimate()); ?></td>
                <td><?= htmlspecialchars($issue->getState()->value); ?></td>
            </tr>
        <?php } ?>
    </tbody>
</table>
<?php
    }
}
