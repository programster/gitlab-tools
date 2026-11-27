<?php

/*
 * A table of one project's issues.
 */

use Programster\AbstractView\AbstractView;
use Programster\GitlabSdk\Collections\IssueCollection;

final class ViewProjectIssuesTablePartial extends AbstractView
{
    private readonly IssueCollection $m_issues;


    public function __construct(IssueCollection $issues)
    {
        $this->m_issues = $issues;
    }


    protected function renderContent() : void
    {
?>
<table class="table table-hover">
    <thead>
        <tr>
            <th>Title</th>
            <th>Time spent</th>
            <th>Estimate</th>
            <th>Assignee</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($this->m_issues as $issue) { ?>
            <tr>
                <td>
                    <a href="<?= htmlspecialchars($issue->getWebUrl()); ?>">
                        <?= htmlspecialchars($issue->getTitle()); ?>
                    </a>
                </td>
                <td><?= htmlspecialchars($issue->getTimeStats()->getHumanTotalTimeSpent()); ?></td>
                <td><?= htmlspecialchars($issue->getTimeStats()->getHumanTimeEstimate()); ?></td>
                <td><?= htmlspecialchars($issue->getAssigneeName()); ?></td>
            </tr>
        <?php } ?>
    </tbody>
</table>
<?php
    }
}
