<?php

/*
 * The Exports page: the project exports GitLab has uploaded, newest first, to download, or to select (one by one, all
 * of those shown, or a range with shift-click) and delete, and the exports still queued to be asked for. ExportsPage.ts
 * loads them from the API, and checks for new ones every few seconds.
 *
 * The #exports element's data-time-zone attribute tells the script which time zone to show the times in, so
 * TimeDisplay::TIME_ZONE stays the only place that says which.
 */

use Programster\AbstractView\AbstractView;

final class ViewExportsPage extends AbstractView
{
    protected function renderContent() : void
    {
        $description =
            "The project exports GitLab has uploaded here, each a complete copy of its project, kept until you delete "
            . "them. Export projects from the Projects page.";
?>
<?= new ViewPageHeaderPartial("Exports", $description); ?>
<div id="exports" data-time-zone="<?= htmlspecialchars(TimeDisplay::TIME_ZONE); ?>">
    <div class="alert alert-danger" id="exports-error" role="alert" hidden></div>
    <div class="alert alert-success" id="exports-result" role="status" hidden></div>

    <section class="section" id="exports-queued-section" hidden>
        <h2 class="section-title">
            Waiting to be asked for <span class="count" id="exports-queued-count">0</span>
        </h2>
        <ul class="queued-list" id="exports-queued"></ul>
    </section>

    <section class="section">
        <h2 class="section-title">Saved exports <span class="count" id="exports-count">&ndash;</span></h2>

        <div class="toolbar">
            <div class="field">
                <label class="label" for="exports-filter">Find</label>
                <input type="search" class="input" id="exports-filter" placeholder="Project or file name">
            </div>
            <div class="field">
                <span class="hint" id="exports-summary">Loading...</span>
            </div>
            <div class="toolbar-spacer"></div>
            <div class="field">
                <button type="button" class="btn btn-danger" id="exports-delete" disabled>Delete selected</button>
            </div>
        </div>

        <div class="table-wrap">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th scope="col" class="shrink">
                            <input type="checkbox" id="exports-select-all" aria-label="Select every export shown">
                        </th>
                        <th scope="col">Project</th>
                        <th scope="col">Saved</th>
                        <th scope="col" class="num">Size</th>
                        <th scope="col">File</th>
                        <th scope="col" class="shrink"></th>
                    </tr>
                </thead>
                <tbody id="exports-rows"></tbody>
            </table>
        </div>
        <p class="empty" id="exports-empty" hidden></p>
        <p class="hint">Tip: tick one box, then hold Shift and tick another, to select every export between them.</p>
    </section>
</div>

<dialog class="dialog" id="exports-confirm" aria-labelledby="exports-confirm-title">
    <h2 class="dialog-title" id="exports-confirm-title">Delete exports?</h2>
    <p id="exports-confirm-text"></p>
    <div class="dialog-actions">
        <button type="button" class="btn" id="exports-confirm-cancel">Cancel</button>
        <button type="button" class="btn btn-danger" id="exports-confirm-delete">Delete</button>
    </div>
</dialog>

<script type="module" src="/js/ExportsPage.js"></script>
<?php
    }
}
