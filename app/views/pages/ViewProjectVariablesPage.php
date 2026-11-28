<?php

/*
 * A project's CI/CD variables page: a table of its variables (without their values), and a large form, in a dialog,
 * to add, edit or clone one, with every setting GitLab has, and a large text area for its value (larger still for a
 * file). VariablesPage.ts loads the variables from the API, and only fetches a value when its variable is opened.
 */

use Programster\AbstractView\AbstractView;
use Programster\GitlabSdk\Models\Project;

final class ViewProjectVariablesPage extends AbstractView
{
    private readonly Project $m_project;


    public function __construct(Project $project)
    {
        $this->m_project = $project;
    }


    protected function renderContent() : void
    {
        $project = $this->m_project;

        $description =
            "The CI/CD variables of " . $project->getNameWithNamespace() . ". Values are only loaded when you open a "
            . "variable. Changes are made in GitLab straight away.";

        $actions = new ViewVariablesActionsPartial($project);
?>
<?= new ViewPageHeaderPartial("CI/CD variables", $description, $actions); ?>
<div id="variables" data-project-id="<?= $project->getId(); ?>">
    <div class="alert alert-danger" id="variables-error" role="alert" hidden></div>
    <div class="alert alert-success" id="variables-result" role="status" hidden></div>

    <div class="toolbar">
        <div class="field">
            <label class="label" for="variables-filter">Find</label>
            <input type="search" class="input" id="variables-filter" placeholder="Key, environment or description">
        </div>
        <div class="field">
            <span class="hint" id="variables-summary">Loading...</span>
        </div>
    </div>

    <div class="table-wrap">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th scope="col">Key</th>
                    <th scope="col">Environment</th>
                    <th scope="col">Type</th>
                    <th scope="col">Visibility</th>
                    <th scope="col">Protected</th>
                    <th scope="col">Expanded</th>
                    <th scope="col">Description</th>
                    <th scope="col" class="shrink"></th>
                </tr>
            </thead>
            <tbody id="variables-rows"></tbody>
        </table>
    </div>
    <p class="empty" id="variables-empty" hidden></p>
</div>

<dialog class="dialog dialog-large" id="variable-editor" aria-labelledby="variable-editor-title">
    <form class="variable-form" id="variable-form" method="dialog" novalidate>
        <h2 class="dialog-title" id="variable-editor-title">Add variable</h2>
        <div class="alert alert-danger" id="variable-editor-error" role="alert" hidden></div>

        <div class="form-grid">
            <div class="field">
                <label class="label" for="variable-key">Key</label>
                <input
                    type="text"
                    class="input mono"
                    id="variable-key"
                    autocomplete="off"
                    spellcheck="false"
                    maxlength="255"
                    required
                >
                <span class="hint">Letters, digits and underscores, e.g. DB_PASSWORD.</span>
            </div>

            <div class="field">
                <label class="label" for="variable-environment">Environment scope</label>
                <input
                    type="text"
                    class="input mono"
                    id="variable-environment"
                    list="variable-environments"
                    autocomplete="off"
                    spellcheck="false"
                    required
                >
                <datalist id="variable-environments"></datalist>
                <span class="hint">
                    An environment's name (e.g. production, or review/* for several), or * for all.
                </span>
            </div>
        </div>
        <p class="field-warning" id="variable-clash" hidden></p>

        <fieldset class="field">
            <legend class="label">Type</legend>
            <div class="segmented">
                <label><input type="radio" name="variable-type" value="env_var" checked> Variable</label>
                <label><input type="radio" name="variable-type" value="file"> File</label>
            </div>
            <span class="hint" id="variable-type-hint"></span>
        </fieldset>

        <div class="field">
            <label class="label" for="variable-value">Value</label>
            <textarea
                class="input mono variable-value"
                id="variable-value"
                rows="8"
                autocomplete="off"
                autocapitalize="off"
                spellcheck="false"
                wrap="off"
            ></textarea>
            <span class="hint" id="variable-value-hint"></span>
        </div>

        <fieldset class="field">
            <legend class="label">Visibility</legend>
            <div class="choice-list">
                <label class="check">
                    <input type="radio" name="variable-visibility" value="visible" checked>
                    <span><strong>Visible</strong><br>
                    <span class="hint">Shown in job logs, and in the project's settings.</span></span>
                </label>
                <label class="check">
                    <input type="radio" name="variable-visibility" value="masked">
                    <span><strong>Masked</strong><br>
                    <span class="hint">Replaced with [MASKED] in job logs. The value must be at least 8 characters,
                    on one line, with no spaces.</span></span>
                </label>
                <label class="check">
                    <input type="radio" name="variable-visibility" value="masked_and_hidden">
                    <span><strong>Masked and hidden</strong><br>
                    <span class="hint">Masked, and never shown again, even here. It can only be chosen when a
                    variable is created, and can't be undone.</span></span>
                </label>
            </div>
        </fieldset>

        <fieldset class="field">
            <legend class="label">Flags</legend>
            <div class="choice-list">
                <label class="check">
                    <input type="checkbox" id="variable-protected">
                    <span><strong>Protected</strong><br>
                    <span class="hint">Only pipelines on protected branches and tags get it.</span></span>
                </label>
                <label class="check">
                    <input type="checkbox" id="variable-expand" checked>
                    <span><strong>Expand variable references</strong><br>
                    <span class="hint">A $OTHER_VARIABLE in the value is replaced with that variable's value. Untick
                    it if the value has a $ that should stay as it is, e.g. in a password.</span></span>
                </label>
            </div>
        </fieldset>

        <div class="field">
            <label class="label" for="variable-description">Description</label>
            <input type="text" class="input" id="variable-description" maxlength="255" autocomplete="off">
        </div>

        <div class="dialog-actions">
            <button type="button" class="btn" id="variable-cancel">Cancel</button>
            <button type="submit" class="btn btn-primary" id="variable-save">Save</button>
        </div>
    </form>
</dialog>

<dialog class="dialog" id="variable-delete-confirm" aria-labelledby="variable-delete-title">
    <h2 class="dialog-title" id="variable-delete-title">Delete variable?</h2>
    <p id="variable-delete-text"></p>
    <div class="dialog-actions">
        <button type="button" class="btn" id="variable-delete-cancel">Cancel</button>
        <button type="button" class="btn btn-danger" id="variable-delete-confirm-button">Delete</button>
    </div>
</dialog>

<script type="module" src="/js/VariablesPage.js"></script>
<?php
    }
}
