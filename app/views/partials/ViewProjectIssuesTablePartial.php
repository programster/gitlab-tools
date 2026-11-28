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
        if (count($this->m_issues) === 0)
        {
?>
<p class="empty">No open issues.</p>
<?php
        }
        else
        {
?>
<div class="table-wrap">
    <table class="table table-hover">
        <thead>
            <tr>
                <th scope="col">Title</th>
                <th scope="col" class="num">Time spent</th>
                <th scope="col" class="num">Estimate</th>
                <th scope="col">Assignee</th>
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
                    <td class="num"><?= htmlspecialchars($issue->getTimeStats()->getHumanTotalTimeSpent()); ?></td>
                    <td class="num"><?= htmlspecialchars($issue->getTimeStats()->getHumanTimeEstimate()); ?></td>
                    <td><?= htmlspecialchars($issue->getAssigneeName()); ?></td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
</div>
<?php
        }
    }
}
