<?php

/*
 * A project's page: its burndown chart and its open issues.
 */

use Programster\AbstractView\AbstractView;
use Programster\GitlabSdk\Collections\IssueCollection;
use Programster\GitlabSdk\Models\Project;

final class ViewProjectPage extends AbstractView
{
    private readonly Project $m_project;
    private readonly IssueCollection $m_openIssues;
    private readonly ProgressLogCollection $m_progressLogs;


    /**
     * @param Project $project - the project.
     * @param IssueCollection $openIssues - its open issues.
     * @param ProgressLogCollection $progressLogs - its progress logs, oldest first, for the burndown chart.
     */
    public function __construct(Project $project, IssueCollection $openIssues, ProgressLogCollection $progressLogs)
    {
        $this->m_project = $project;
        $this->m_openIssues = $openIssues;
        $this->m_progressLogs = $progressLogs;
    }


    protected function renderContent() : void
    {
        $introduction = trim($this->m_project->getDescription() . "\n" . $this->createHoursSummary());
?>
<?= new ViewJumbotronPartial($this->m_project->getName(), $introduction); ?>
<div class="container-fluid">
    <div class="row">
        <div class="col-xl-6">
            <h2>Burndown</h2>
            <?= new ViewBurndownChartPartial($this->m_progressLogs); ?>
        </div>
        <div class="col-xl-6">
            <h2>Open issues</h2>
            <?= new ViewProjectIssuesTablePartial($this->m_openIssues); ?>
        </div>
    </div>
</div>
<script type="module" src="/js/ProjectPage.js"></script>
<?php
    }


    /**
     * Sum the time spent and estimated on the open issues that are still within their estimates, e.g.
     * "3.50 / 10.00 hours".
     */
    private function createHoursSummary() : string
    {
        $secondsSpent = 0;
        $secondsEstimated = 0;

        foreach ($this->m_openIssues as $issue)
        {
            $timeStats = $issue->getTimeStats();

            if ($timeStats->getTotalTimeSpent() < $timeStats->getTimeEstimate())
            {
                $secondsSpent += $timeStats->getTotalTimeSpent();
                $secondsEstimated += $timeStats->getTimeEstimate();
            }
        }

        $hoursSpent = number_format($secondsSpent / 3600, 2);
        $hoursEstimated = number_format($secondsEstimated / 3600, 2);
        return "{$hoursSpent} / {$hoursEstimated} hours";
    }
}
