<?php

/*
 * The page of every project's pipelines that are in progress, or finished recently, with their jobs, and buttons to
 * cancel, retry and start them, as GitLab's own pipeline pages have. PipelinesPage.ts polls the API for them, and keeps
 * the tables up to date, so the page never needs reloading.
 *
 * The #pipelines element's data-time-zone attribute tells the script which time zone to show the times in, so
 * TimeDisplay::TIME_ZONE stays the only place that says which.
 */

use Programster\AbstractView\AbstractView;

final class ViewPipelinesPage extends AbstractView
{
    private readonly RecentPipelinesWindow $m_selectedWindow;


    /**
     * @param RecentPipelinesWindow $selectedWindow - how far back to show finished pipelines from, to begin with.
     */
    public function __construct(RecentPipelinesWindow $selectedWindow)
    {
        $this->m_selectedWindow = $selectedWindow;
    }


    protected function renderContent() : void
    {
        $introduction =
            "The pipelines in progress across all of your projects, and those that finished recently.\nIt keeps "
            . "itself up to date, so there's no need to reload the page.";
?>
<?= new ViewJumbotronPartial("Pipelines", $introduction); ?>
<div class="container-fluid" id="pipelines" data-time-zone="<?= htmlspecialchars(TimeDisplay::TIME_ZONE); ?>">
    <div class="row g-3 align-items-end mb-3">
        <div class="col-sm-auto">
            <label class="form-label" for="pipelines-window">Show finished pipelines from the last</label>
            <select class="form-select" id="pipelines-window">
                <?php foreach (RecentPipelinesWindow::cases() as $window) { ?>
                    <option
                        value="<?= $window->value; ?>"
                        <?= ($window === $this->m_selectedWindow) ? "selected" : ""; ?>
                    ><?= htmlspecialchars($window->getLabel()); ?></option>
                <?php } ?>
            </select>
        </div>
        <div class="col-sm">
            <p class="small text-body-secondary mb-2" id="pipelines-status" aria-live="polite">
                Checking the projects...
            </p>
        </div>
    </div>

    <div class="alert alert-danger" id="pipelines-error" role="alert" hidden></div>
    <div class="alert" id="pipelines-action-result" role="status" hidden></div>

    <h2 class="h4">In progress</h2>
    <?= new ViewPipelinesTablePartial("pipelines-in-progress-rows"); ?>
    <p class="text-body-secondary" id="pipelines-in-progress-empty" hidden>Nothing is in progress.</p>

    <h2 class="h4 mt-4">Finished recently</h2>
    <?= new ViewPipelinesTablePartial("pipelines-finished-rows"); ?>
    <p class="text-body-secondary" id="pipelines-finished-empty" hidden>Nothing has finished recently.</p>
    <p class="small text-body-secondary" id="pipelines-finished-limit" hidden></p>
</div>

<script type="module" src="/js/PipelinesPage.js"></script>
<?php
    }
}
