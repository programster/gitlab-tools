<?php

/*
 * The list of every project, which can be filtered, and selected (one by one, all of those shown, or a range with
 * shift-click) to export them all at once. ProjectsPage.ts queues the exports, after asking to confirm, and the exports
 * worker asks GitLab for one every so often. Export selected is disabled, saying why, while GitLab couldn't upload
 * the exports to this site's address (e.g. localhost).
 */

use Programster\AbstractView\AbstractView;
use Programster\GitlabSdk\Collections\ProjectCollection;

final class ViewProjectsPage extends AbstractView
{
    private readonly ProjectCollection $m_projects;
    private readonly ExportDestination $m_exportDestination;
    private readonly int $m_exportIntervalSeconds;


    /**
     * @param ProjectCollection $projects - the projects.
     *
     * @param ExportDestination $exportDestination - where their exports would be uploaded to.
     *
     * @param int $exportIntervalSeconds - how often the exports worker asks GitLab for the next export, for the
     * confirmation to say how long they'll take.
     */
    public function __construct(
        ProjectCollection $projects,
        ExportDestination $exportDestination,
        int $exportIntervalSeconds
    )
    {
        $this->m_projects = $projects;
        $this->m_exportDestination = $exportDestination;
        $this->m_exportIntervalSeconds = $exportIntervalSeconds;
    }


    protected function renderContent() : void
    {
        $description =
            "Every project the access token can see. Open one for its burndown chart and open issues, or select "
            . "several to export them all at once.";

        $destination = $this->m_exportDestination;
        $unreachableReason = ExportWebhook::describeUnreachableSite($destination->getSiteUrl());
?>
<?= new ViewPageHeaderPartial("Projects", $description); ?>
<div
    id="projects"
    data-export-url="/api/projects/export"
    data-site-url="<?= htmlspecialchars($destination->getSiteUrl()); ?>"
    data-export-interval-seconds="<?= $this->m_exportIntervalSeconds; ?>"
    data-can-export="<?= $destination->isReachableByGitlab() ? "true" : "false"; ?>"
>
    <div class="alert" id="projects-export-result" role="status" hidden></div>

    <div class="toolbar">
        <div class="field">
            <label class="label" for="projects-filter">Find</label>
            <input type="search" class="input" id="projects-filter" placeholder="Project name or path">
        </div>
        <div class="field">
            <span class="hint" id="projects-summary"></span>
        </div>
        <div class="toolbar-spacer"></div>
        <div class="field">
<?php if ($destination->isReachableByGitlab()) { ?>
            <button type="button" class="btn btn-primary" id="projects-export" disabled>Export selected</button>
<?php } else { ?>
            <span title="<?= htmlspecialchars($unreachableReason); ?>">
                <button type="button" class="btn btn-primary" id="projects-export" disabled>Export selected</button>
            </span>
<?php } ?>
        </div>
    </div>
<?php if (!$destination->isReachableByGitlab()) { ?>
    <p class="hint"><?= htmlspecialchars($unreachableReason); ?></p>
<?php } ?>

    <?= new ViewProjectsTablePartial($this->m_projects); ?>
    <p class="empty" id="projects-empty" hidden>No projects match.</p>
    <p class="hint">Tip: tick one box, then hold Shift and tick another, to select every project between them.</p>

    <dialog class="dialog" id="projects-export-confirm" aria-labelledby="projects-export-confirm-title">
        <h2 class="dialog-title" id="projects-export-confirm-title">Export projects?</h2>
        <p id="projects-export-confirm-text"></p>
        <div class="dialog-actions">
            <button type="button" class="btn" id="projects-export-confirm-cancel">Cancel</button>
            <button type="button" class="btn btn-primary" id="projects-export-confirm-export">Export</button>
        </div>
    </dialog>
</div>

<script type="module" src="/js/ProjectsPage.js"></script>
<?php
    }
}
