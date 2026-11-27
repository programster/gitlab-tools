<?php

/*
 * Records each project's progress in the progress_log table, for its burndown chart: the time estimated and spent on
 * its issues, and how many are open and closed. Run it regularly, e.g. from a cron job.
 */

use Programster\GitlabSdk\Enums\IssueState;
use Programster\GitlabSdk\Models\Project;

require_once(__DIR__ . '/../bootstrap.php');


function createProgressLog(Project $project) : ProgressLog
{
    $secondsRemaining = 0;
    $secondsWorked = 0;
    $numIssuesOpen = 0;
    $numIssuesClosed = 0;

    foreach (SiteSpecific::getGitlabClient()->fetchProjectIssues($project->getId()) as $issue)
    {
        $timeStats = $issue->getTimeStats();

        if ($issue->getState() === IssueState::OPENED)
        {
            $numIssuesOpen++;
            $secondsWorked += $timeStats->getTotalTimeSpent();
            $secondsRemaining += max($timeStats->getTimeEstimate() - $timeStats->getTotalTimeSpent(), 0);
        }
        else
        {
            $numIssuesClosed++;

            # When nobody recorded the time spent on a closed issue, assume it took as long as estimated.
            $secondsWorked += ($timeStats->getTotalTimeSpent() > 0)
                ? $timeStats->getTotalTimeSpent()
                : $timeStats->getTimeEstimate();
        }
    }

    return new ProgressLog(
        $project->getId(),
        $secondsRemaining,
        $secondsWorked,
        $numIssuesOpen,
        $numIssuesClosed,
        time()
    );
}


function main() : void
{
    $logs = [];

    foreach (SiteSpecific::getGitlabClient()->fetchProjects() as $project)
    {
        $logs[] = createProgressLog($project);
    }

    ProgressLogTable::getInstance()->insertLogs(...$logs);
}


main();
