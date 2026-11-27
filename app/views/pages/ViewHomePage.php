<?php

/*
 * The home page, which says what each part of the site does.
 */

use Programster\AbstractView\AbstractView;

final class ViewHomePage extends AbstractView
{
    protected function renderContent() : void
    {
?>
<?= new ViewJumbotronPartial("Gitlab Tools", "Tools for looking after your GitLab projects."); ?>
<div class="container">
    <div class="list-group">
        <a class="list-group-item list-group-item-action" href="/projects">
            <strong>Projects</strong>: every project, each with a burndown chart and its open issues.
        </a>
        <a class="list-group-item list-group-item-action" href="/issues">
            <strong>Issues</strong>: every issue, across all of the projects.
        </a>
        <a class="list-group-item list-group-item-action" href="/registry">
            <strong>Registry images</strong>: every image in the projects' container registries, to find and delete
            old ones.
        </a>
        <a class="list-group-item list-group-item-action" href="/projects/export-all">
            <strong>Export everything</strong>: asks GitLab to export every project, and send the exports here.
        </a>
    </div>
</div>
<?php
    }
}
