<?php

/*
 * The page of every image in the projects' container registries, which can be filtered by project and age, selected
 * and deleted. The images are loaded by RegistryImagesPage.ts from the API, project by project, so the page shows
 * straight away, and fills in as each project's images arrive.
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
?>
<?= new ViewJumbotronPartial("Registry images", $introduction); ?>
<div class="container-fluid">
    <div class="alert alert-danger" id="registry-images-error" role="alert" hidden></div>

    <div class="mb-3" id="registry-images-progress">
        <div class="d-flex justify-content-between small text-body-secondary mb-1">
            <span id="registry-images-progress-text">Loading the projects...</span>
            <button type="button" class="btn btn-link btn-sm p-0" id="registry-images-reload" hidden>Reload</button>
        </div>
        <div class="progress" role="progressbar" aria-label="Loading the images">
            <div class="progress-bar" id="registry-images-progress-bar"></div>
        </div>
    </div>

    <div class="row g-3 align-items-end mb-3">
        <div class="col-sm-auto">
            <label class="form-label" for="registry-images-project-filter">Project</label>
            <select class="form-select" id="registry-images-project-filter">
                <option value="">All projects</option>
            </select>
        </div>
        <div class="col-sm-auto">
            <label class="form-label" for="registry-images-min-age-filter">Built more than</label>
            <div class="input-group">
                <input
                    type="number"
                    class="form-control registry-images-age-input"
                    id="registry-images-min-age-filter"
                    min="0"
                    step="1"
                    placeholder="any"
                >
                <span class="input-group-text">days ago</span>
            </div>
        </div>
        <div class="col-sm-auto">
            <span class="form-text" id="registry-images-summary">No images yet.</span>
        </div>
        <div class="col-sm-auto ms-sm-auto">
            <button type="button" class="btn btn-danger" id="registry-images-delete" disabled>Delete selected</button>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover table-sm align-middle">
            <thead class="registry-images-head">
                <tr>
                    <th scope="col">
                        <input
                            type="checkbox"
                            class="form-check-input"
                            id="registry-images-select-all"
                            aria-label="Select every image shown"
                        >
                    </th>
                    <th scope="col">Project</th>
                    <th scope="col">Repository</th>
                    <th scope="col">Tag</th>
                    <th scope="col">Built</th>
                    <th scope="col">Age</th>
                    <th scope="col" class="text-end">Size</th>
                    <th scope="col">Digest</th>
                </tr>
            </thead>
            <tbody id="registry-images-rows"></tbody>
        </table>
    </div>
    <p class="text-body-secondary" id="registry-images-empty" hidden>No images match the filters.</p>
</div>

<dialog class="registry-images-dialog" id="registry-images-confirm" aria-labelledby="registry-images-confirm-title">
    <h2 class="h5" id="registry-images-confirm-title">Delete images?</h2>
    <p id="registry-images-confirm-text"></p>
    <div class="alert alert-warning" id="registry-images-confirm-warning" hidden></div>
    <div class="d-flex justify-content-end gap-2">
        <button type="button" class="btn btn-secondary" id="registry-images-confirm-cancel">Cancel</button>
        <button type="button" class="btn btn-danger" id="registry-images-confirm-delete">Delete</button>
    </div>
</dialog>

<script type="module" src="/js/RegistryImagesPage.js"></script>
<?php
    }
}
