<?php

/*
 * The Pipelines page's controls: how far back to show finished pipelines from, and whether the page is live (checking
 * for changes), which PipelinesMonitor.ts keeps up to date.
 */

use Programster\AbstractView\AbstractView;

final class ViewPipelinesControlsPartial extends AbstractView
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
?>
<span class="live" id="pipelines-live">
    <span class="live-dot" aria-hidden="true"></span>
    <span id="pipelines-status" aria-live="polite">Checking the projects...</span>
</span>
<div class="segmented" role="radiogroup" aria-label="Show finished pipelines from the last">
    <?php foreach (RecentPipelinesWindow::cases() as $window) { ?>
        <label title="Show the pipelines that finished in the last <?= htmlspecialchars($window->getLabel()); ?>">
            <input
                type="radio"
                name="pipelines-window"
                value="<?= $window->value; ?>"
                <?= ($window === $this->m_selectedWindow) ? "checked" : ""; ?>
            >
            <?= htmlspecialchars($window->getShortLabel()); ?>
        </label>
    <?php } ?>
</div>
<?php
    }
}
