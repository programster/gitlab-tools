<?php

/*
 * The page of every image in the projects' container registries, which can be filtered by project, age and build
 * date, sorted by any column (by clicking its heading), selected and deleted. RegistryImagesPage.ts loads them from
 * the API, which gives them from the cache (synced from GitLab every hour, or when the "Sync now" button is pressed),
 * so they show straight away.
 *
 * The progress panel's data-time-zone attribute tells the script which time zone to show the times in, so
 * TimeDisplay::TIME_ZONE stays the only place that says which.
 */

use Programster\AbstractView\AbstractView;

final class ViewRegistryImagesPage extends AbstractView
{
    protected function renderContent() : void
    {
        $introduction =
            "Every tagged image in your projects' container registries. Filter them, select the ones you no longer "
            . "need, and delete them.\nDeleting a tag only frees disk space once the registry's garbage collection "
            . "has run.";

        # Each column the table can be sorted by, by the key RegistryImageManager.ts's SortColumn knows it by, with its
        # heading, and the class of its cells ("num" for numbers, which line up on the right).
        $sortableColumns = [
            'project' => ["Project", ""],
            'repository' => ["Repository", ""],
            'tag' => ["Tag", ""],
            'built' => ["Built", ""],
            'age' => ["Age", "num"],
            'size' => ["Size", "num"],
            'digest' => ["Digest", ""],
        ];
?>
<?= new ViewPageHeaderPartial("Registry images", $introduction); ?>
<div class="alert alert-danger" id="registry-images-error" role="alert" hidden></div>

<div
    class="panel registry-images-progress"
    id="registry-images-progress"
    data-time-zone="<?= htmlspecialchars(TimeDisplay::TIME_ZONE); ?>"
>
    <div class="panel-body">
        <div class="progress-label">
            <span id="registry-images-progress-text">Loading the images...</span>
            <button type="button" class="btn btn-sm" id="registry-images-sync" disabled>Sync now</button>
        </div>
        <progress class="progress" id="registry-images-progress-bar" max="1" value="0" hidden>Loading</progress>
    </div>
</div>

<div class="toolbar">
    <div class="field">
        <label class="label" for="registry-images-project-filter">Project</label>
        <select class="input" id="registry-images-project-filter">
            <option value="">All projects</option>
        </select>
    </div>
    <div class="field">
        <label class="label" for="registry-images-min-age-filter">Built more than</label>
        <div class="input-group">
            <input
                type="number"
                class="input input-narrow"
                id="registry-images-min-age-filter"
                min="0"
                step="1"
                placeholder="any"
            >
            <span class="input-group-text">days ago</span>
        </div>
    </div>
    <div class="field">
        <label class="label" for="registry-images-max-age-filter">and less than</label>
        <div class="input-group">
            <input
                type="number"
                class="input input-narrow"
                id="registry-images-max-age-filter"
                min="0"
                step="1"
                placeholder="any"
            >
            <span class="input-group-text">days ago</span>
        </div>
    </div>
    <div class="field">
        <label class="label" for="registry-images-built-from-filter">Built from</label>
        <input type="date" class="input" id="registry-images-built-from-filter">
    </div>
    <div class="field">
        <label class="label" for="registry-images-built-to-filter">to</label>
        <input type="date" class="input" id="registry-images-built-to-filter">
    </div>
    <div class="field">
        <button type="button" class="btn btn-link small" id="registry-images-clear-filters">Clear filters</button>
    </div>
    <div class="field">
        <span class="hint" id="registry-images-summary">No images yet.</span>
    </div>
    <div class="toolbar-spacer"></div>
    <div class="field">
        <button type="button" class="btn btn-danger" id="registry-images-delete" disabled>Delete selected</button>
    </div>
</div>

<div class="table-wrap">
    <table class="table table-hover table-sticky">
        <thead>
            <tr>
                <th scope="col" class="shrink">
                    <input type="checkbox" id="registry-images-select-all" aria-label="Select every image shown">
                </th>
<?php foreach ($sortableColumns as $sortKey => [$heading, $cellClass]): ?>
                <th scope="col" class="<?= htmlspecialchars($cellClass); ?>">
                    <button type="button" class="sort-button" data-sort-key="<?= htmlspecialchars($sortKey); ?>">
                        <?= htmlspecialchars($heading); ?>
                    </button>
                </th>
<?php endforeach; ?>
            </tr>
        </thead>
        <tbody id="registry-images-rows"></tbody>
    </table>
</div>
<p class="empty" id="registry-images-empty" hidden>No images match the filters.</p>

<dialog class="dialog" id="registry-images-confirm" aria-labelledby="registry-images-confirm-title">
    <h2 class="dialog-title" id="registry-images-confirm-title">Delete images?</h2>
    <p id="registry-images-confirm-text"></p>
    <div class="alert alert-warning" id="registry-images-confirm-warning" hidden></div>
    <div class="dialog-actions">
        <button type="button" class="btn" id="registry-images-confirm-cancel">Cancel</button>
        <button type="button" class="btn btn-danger" id="registry-images-confirm-delete">Delete</button>
    </div>
</dialog>

<script type="module" src="/js/RegistryImagesPage.js"></script>
<?php
    }
}
