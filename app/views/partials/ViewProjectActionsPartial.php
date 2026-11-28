<?php

/*
 * The buttons at the top of a project's page: to open it in GitLab, download its open issues as a CSV, edit its CI/CD
 * variables, and ask GitLab to export it (which ExportButton.ts sends, after asking to confirm). The Export button is
 * disabled, saying why, when GitLab couldn't upload the export to this site's address (e.g. localhost).
 */

use Programster\AbstractView\AbstractView;
use Programster\GitlabSdk\Models\Project;

final class ViewProjectActionsPartial extends AbstractView
{
    private readonly Project $m_project;
    private readonly ExportDestination $m_exportDestination;


    /**
     * @param Project $project - the project.
     * @param ExportDestination $exportDestination - where its export would be uploaded to.
     */
    public function __construct(Project $project, ExportDestination $exportDestination)
    {
        $this->m_project = $project;
        $this->m_exportDestination = $exportDestination;
    }


    protected function renderContent() : void
    {
        $projectId = $this->m_project->getId();
        $destination = $this->m_exportDestination;

        $confirmation =
            "Ask GitLab to export " . $this->m_project->getNameWithNamespace() . "? It will upload the export to "
            . $destination->getSiteUrl() . ", which keeps it on the Exports page, dated, alongside any earlier ones.";

        $unreachableReason = ExportWebhook::describeUnreachableSite($destination->getSiteUrl());
?>
<a class="btn" href="<?= htmlspecialchars($this->m_project->getWebUrl()); ?>">Open in GitLab</a>
<a class="btn" href="/projects/<?= $projectId; ?>/issues/export">Open issues CSV</a>
<a class="btn" href="/projects/<?= $projectId; ?>/variables">CI/CD variables</a>
<?php if ($destination->isReachableByGitlab()) { ?>
    <button
        type="button"
        class="btn"
        id="export-button"
        data-export-url="/api/projects/<?= $projectId; ?>/export"
        data-confirm="<?= htmlspecialchars($confirmation); ?>"
    >Export</button>
<?php } else { ?>
    <span title="<?= htmlspecialchars($unreachableReason); ?>">
        <button type="button" class="btn" disabled>Export</button>
    </span>
<?php } ?>
<?php
    }
}
