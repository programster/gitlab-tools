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
    private readonly ExportDestination $m_exportDestination;


    /**
     * @param Project $project - the project.
     * @param IssueCollection $openIssues - its open issues.
     * @param ProgressLogCollection $progressLogs - its progress logs, oldest first, for the burndown chart.
     * @param ExportDestination $exportDestination - where its export would be uploaded to, for the Export button.
     */
    public function __construct(
        Project $project,
        IssueCollection $openIssues,
        ProgressLogCollection $progressLogs,
        ExportDestination $exportDestination
    )
    {
        $this->m_project = $project;
        $this->m_openIssues = $openIssues;
        $this->m_progressLogs = $progressLogs;
        $this->m_exportDestination = $exportDestination;
    }


    protected function renderContent() : void
    {
        $project = $this->m_project;
        $description = trim($project->getDescription() . "\n" . $this->createHoursSummary());
        $actions = new ViewProjectActionsPartial($project, $this->m_exportDestination);
?>
<?= new ViewPageHeaderPartial($project->getNameWithNamespace(), $description, $actions); ?>
<div class="alert" id="export-result" role="status" hidden></div>
<div class="columns">
    <section class="panel">
        <div class="panel-body">
            <h2 class="panel-title">Burndown</h2>
            <?= new ViewBurndownChartPartial($this->m_progressLogs); ?>
        </div>
    </section>
    <section>
        <h2 class="section-title">Open issues <span class="count"><?= count($this->m_openIssues); ?></span></h2>
        <?= new ViewProjectIssuesTablePartial($this->m_openIssues); ?>
    </section>
</div>
<script type="module" src="/js/ProjectPage.js"></script>
<?php
    }


    /**
     * Sum the time spent and estimated on the open issues that are still within their estimates, e.g.
     * "3.50 of 10.00 estimated hours spent on the open issues."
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
        return "{$hoursSpent} of {$hoursEstimated} estimated hours spent on the open issues.";
    }
}
