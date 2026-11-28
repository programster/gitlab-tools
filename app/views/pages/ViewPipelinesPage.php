<?php

/*
 * The page of every project's pipelines that are in progress, or finished recently, laid out as GitLab's own list of
 * pipelines, with a circle for each stage (which lists its jobs when clicked), and buttons to cancel, retry and start
 * them. PipelinesPage.ts polls the API for them, and keeps the lists up to date in place, so the page never needs
 * reloading.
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
        $description = "The pipelines in progress across all of your projects, and those that finished recently.";
        $controls = new ViewPipelinesControlsPartial($this->m_selectedWindow);
?>
<?= new ViewPageHeaderPartial("Pipelines", $description, $controls); ?>
<div id="pipelines" data-time-zone="<?= htmlspecialchars(TimeDisplay::TIME_ZONE); ?>">
    <div class="alert alert-danger" id="pipelines-error" role="alert" hidden></div>
    <div class="alert" id="pipelines-action-result" role="status" hidden></div>

    <section class="section">
        <h2 class="section-title">In progress <span class="count" id="pipelines-in-progress-count">&ndash;</span></h2>
        <?= new ViewPipelineTablePartial("pipelines-in-progress"); ?>
        <p class="empty" id="pipelines-in-progress-empty" hidden>Nothing is in progress.</p>
    </section>

    <section class="section">
        <h2 class="section-title">
            Finished recently <span class="count" id="pipelines-finished-count">&ndash;</span>
        </h2>
        <?= new ViewPipelineTablePartial("pipelines-finished"); ?>
        <p class="empty" id="pipelines-finished-empty" hidden>Nothing has finished recently.</p>
        <p class="hint" id="pipelines-finished-limit" hidden></p>
    </section>
</div>

<script type="module" src="/js/PipelinesPage.js"></script>
<?php
    }
}
