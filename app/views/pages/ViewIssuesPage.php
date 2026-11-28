<?php

/*
 * The list of every issue, across all of the projects.
 */

use Programster\AbstractView\AbstractView;
use Programster\GitlabSdk\Collections\IssueCollection;

final class ViewIssuesPage extends AbstractView
{
    private readonly IssueCollection $m_issues;
    private readonly ProjectMap $m_projects;


    /**
     * @param IssueCollection $issues - the issues to list.
     * @param ProjectMap $projects - the projects, by ID, to show each issue's project.
     */
    public function __construct(IssueCollection $issues, ProjectMap $projects)
    {
        $this->m_issues = $issues;
        $this->m_projects = $projects;
    }


    protected function renderContent() : void
    {
?>
<?= new ViewPageHeaderPartial("Issues", "Every issue, across all of the projects."); ?>
<?= new ViewIssuesTablePartial($this->m_issues, $this->m_projects); ?>
<?php
    }
}
