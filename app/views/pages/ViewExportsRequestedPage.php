<?php

/*
 * The page shown after asking GitLab to export projects: which it accepted, and which it refused, and why.
 */

use Programster\AbstractView\AbstractView;
use Programster\GitlabSdk\Collections\ProjectCollection;

final class ViewExportsRequestedPage extends AbstractView
{
    private readonly ProjectCollection $m_requested;
    private readonly ProjectExportFailureCollection $m_failures;


    /**
     * @param ProjectCollection $requested - the projects GitLab accepted export requests for.
     * @param ProjectExportFailureCollection $failures - the projects it refused, and why.
     */
    public function __construct(ProjectCollection $requested, ProjectExportFailureCollection $failures)
    {
        $this->m_requested = $requested;
        $this->m_failures = $failures;
    }


    protected function renderContent() : void
    {
        $introduction =
            "GitLab exports each project in the background, and uploads it to "
            . ExportWebhook::EXPORTS_DIRECTORY . " here once it's ready.";
?>
<?= new ViewJumbotronPartial("Exports requested", $introduction); ?>
<div class="container">
    <p>Export requests GitLab accepted: <?= count($this->m_requested); ?></p>
    <?php if (count($this->m_failures) > 0) { ?>
        <div class="alert alert-warning">
            <p>Export requests GitLab refused: <?= count($this->m_failures); ?></p>
            <ul class="mb-0">
                <?php foreach ($this->m_failures as $failure) { ?>
                    <li>
                        <strong><?= htmlspecialchars($failure->getProject()->getNameWithNamespace()); ?></strong>:
                        <?= htmlspecialchars($failure->getReason()); ?>
                    </li>
                <?php } ?>
            </ul>
        </div>
    <?php } ?>
</div>
<?php
    }
}
