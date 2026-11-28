import {
    ApiClient,
    VariableData,
    VariableReference,
    VariableType,
    VariableVisibility,
    VariableWithValueData,
} from './ApiClient.js';
import { ApiError } from './ApiError.js';


/**
 * What the form is doing: adding a new variable, changing one, or making a copy of one under a different key or
 * environment.
 */
enum EditorMode
{
    ADD = "add",
    EDIT = "edit",
    CLONE = "clone",
}


/**
 * What a row's button does to its variable.
 */
enum RowAction
{
    EDIT = "edit",
    CLONE = "clone",
    DELETE = "delete",
}


/**
 * A project's CI/CD variables page: the table of its variables (without their values), and the large form to add,
 * edit or clone one, with every setting GitLab has.
 *
 * A value is only fetched when its variable is opened, and is cleared from the form when it closes, so it isn't left
 * in the page. GitLab never gives a hidden variable's value, so editing one leaves its value as it is unless a new
 * one is typed, and cloning one needs its value typed in again.
 *
 * GitLab allows one variable for each key and environment, so the form says when the key and environment chosen are
 * already taken, and won't save until they aren't.
 */
export class VariableEditor
{
    private readonly m_projectId : number;
    private readonly m_errorAlert : HTMLElement;
    private readonly m_resultAlert : HTMLElement;
    private readonly m_filter : HTMLInputElement;
    private readonly m_summary : HTMLElement;
    private readonly m_rows : HTMLTableSectionElement;
    private readonly m_empty : HTMLElement;
    private readonly m_addButton : HTMLButtonElement;
    private readonly m_dialog : HTMLDialogElement;
    private readonly m_form : HTMLFormElement;
    private readonly m_title : HTMLElement;
    private readonly m_formError : HTMLElement;
    private readonly m_keyInput : HTMLInputElement;
    private readonly m_environmentInput : HTMLInputElement;
    private readonly m_environments : HTMLDataListElement;
    private readonly m_clashWarning : HTMLElement;
    private readonly m_typeHint : HTMLElement;
    private readonly m_valueInput : HTMLTextAreaElement;
    private readonly m_valueHint : HTMLElement;
    private readonly m_protectedInput : HTMLInputElement;
    private readonly m_expandInput : HTMLInputElement;
    private readonly m_descriptionInput : HTMLInputElement;
    private readonly m_cancelButton : HTMLButtonElement;
    private readonly m_saveButton : HTMLButtonElement;
    private readonly m_typeChoices : Array<HTMLInputElement>;
    private readonly m_visibilityChoices : Array<HTMLInputElement>;
    private readonly m_deleteDialog : HTMLDialogElement;
    private readonly m_deleteText : HTMLElement;
    private readonly m_deleteCancel : HTMLButtonElement;
    private readonly m_deleteConfirm : HTMLButtonElement;

    private m_variables : Array<VariableData> = [];
    private m_isLoaded : boolean = false;
    private m_mode : EditorMode = EditorMode.ADD;

    // The variable being edited or cloned, as it was opened, or null when adding one.
    private m_original : VariableWithValueData | null = null;

    private m_pendingDelete : VariableReference | null = null;
    private m_isSaving : boolean = false;


    /**
     * @param root - the document the page's markup is in.
     * @throws Error - if any of the elements it needs is missing, naming it.
     */
    public constructor(root : Document)
    {
        const find = VariableEditor.findElement;
        let container = find(root, "variables", HTMLElement);
        this.m_projectId = Number(container.dataset.projectId);

        if (!(this.m_projectId > 0))
        {
            throw new Error("The variables page's #variables element has no data-project-id attribute.");
        }

        this.m_errorAlert = find(root, "variables-error", HTMLElement);
        this.m_resultAlert = find(root, "variables-result", HTMLElement);
        this.m_filter = find(root, "variables-filter", HTMLInputElement);
        this.m_summary = find(root, "variables-summary", HTMLElement);
        this.m_rows = find(root, "variables-rows", HTMLTableSectionElement);
        this.m_empty = find(root, "variables-empty", HTMLElement);
        this.m_addButton = find(root, "variable-add", HTMLButtonElement);
        this.m_dialog = find(root, "variable-editor", HTMLDialogElement);
        this.m_form = find(root, "variable-form", HTMLFormElement);
        this.m_title = find(root, "variable-editor-title", HTMLElement);
        this.m_formError = find(root, "variable-editor-error", HTMLElement);
        this.m_keyInput = find(root, "variable-key", HTMLInputElement);
        this.m_environmentInput = find(root, "variable-environment", HTMLInputElement);
        this.m_environments = find(root, "variable-environments", HTMLDataListElement);
        this.m_clashWarning = find(root, "variable-clash", HTMLElement);
        this.m_typeHint = find(root, "variable-type-hint", HTMLElement);
        this.m_valueInput = find(root, "variable-value", HTMLTextAreaElement);
        this.m_valueHint = find(root, "variable-value-hint", HTMLElement);
        this.m_protectedInput = find(root, "variable-protected", HTMLInputElement);
        this.m_expandInput = find(root, "variable-expand", HTMLInputElement);
        this.m_descriptionInput = find(root, "variable-description", HTMLInputElement);
        this.m_cancelButton = find(root, "variable-cancel", HTMLButtonElement);
        this.m_saveButton = find(root, "variable-save", HTMLButtonElement);
        this.m_deleteDialog = find(root, "variable-delete-confirm", HTMLDialogElement);
        this.m_deleteText = find(root, "variable-delete-text", HTMLElement);
        this.m_deleteCancel = find(root, "variable-delete-cancel", HTMLButtonElement);
        this.m_deleteConfirm = find(root, "variable-delete-confirm-button", HTMLButtonElement);
        this.m_typeChoices = Array.from(root.querySelectorAll<HTMLInputElement>('input[name="variable-type"]'));
        let visibilityChoices = root.querySelectorAll<HTMLInputElement>('input[name="variable-visibility"]');
        this.m_visibilityChoices = Array.from(visibilityChoices);

        if (this.m_typeChoices.length === 0 || this.m_visibilityChoices.length === 0)
        {
            throw new Error("The variables page is missing its choices of type and visibility.");
        }
    }


    /**
     * Load the variables, and listen for the page's buttons.
     */
    public start() : void
    {
        const self = this;
        const handleAddClick = function () : void { self.openForm(EditorMode.ADD, null); };
        const handleFilterInput = function () : void { self.applyFilter(); };
        const handleRowClick = function (event : MouseEvent) : void { self.handleRowClick(event); };
        const handleFormChange = function () : void { self.updateForm(); };
        const handleCancelClick = function () : void { self.m_dialog.close(); };
        const handleDialogClose = function () : void { self.clearForm(); };
        const handleDeleteCancel = function () : void { self.m_deleteDialog.close(); };

        const handleSubmit = function (event : SubmitEvent) : void {
            event.preventDefault();
            void self.save();
        };

        const handleDeleteConfirm = function () : void {
            self.m_deleteDialog.close();
            void self.deletePending();
        };

        this.m_addButton.addEventListener("click", handleAddClick);
        this.m_filter.addEventListener("input", handleFilterInput);
        this.m_rows.addEventListener("click", handleRowClick);
        this.m_form.addEventListener("input", handleFormChange);
        this.m_form.addEventListener("change", handleFormChange);
        this.m_form.addEventListener("submit", handleSubmit);
        this.m_cancelButton.addEventListener("click", handleCancelClick);
        this.m_dialog.addEventListener("close", handleDialogClose);
        this.m_deleteCancel.addEventListener("click", handleDeleteCancel);
        this.m_deleteConfirm.addEventListener("click", handleDeleteConfirm);
        void this.load();
    }


    private async load() : Promise<void>
    {
        try
        {
            this.m_variables = await ApiClient.fetchVariables(this.m_projectId);
            this.m_isLoaded = true;
            this.drawRows();
            this.updateEnvironmentChoices();
        }
        catch (error)
        {
            this.showError("Couldn't load the variables: " + VariableEditor.describeError(error));
            this.m_summary.textContent = "";
        }
    }


    private drawRows() : void
    {
        let rows : Array<HTMLTableRowElement> = [];

        for (let index = 0; index < this.m_variables.length; index++)
        {
            rows.push(this.createRow(this.m_variables[index], index));
        }

        this.m_rows.replaceChildren(...rows);
        this.applyFilter();
    }


    private createRow(variable : VariableData, index : number) : HTMLTableRowElement
    {
        let row = document.createElement("tr");
        let findText = variable.key + " " + variable.environment_scope + " " + variable.description;
        row.dataset.findText = findText.toLowerCase();

        let keyCell = VariableEditor.createCell(variable.key);
        keyCell.className = "mono";
        let environmentCell = VariableEditor.createCell(VariableEditor.describeScope(variable.environment_scope));
        let typeCell = document.createElement("td");
        let isFile = (variable.type === VariableType.FILE);
        let typeBadge = VariableEditor.createBadge(isFile ? "File" : "Variable", isFile ? "tone-info" : "tone-neutral");
        typeCell.append(typeBadge);
        let visibilityCell = document.createElement("td");
        visibilityCell.append(VariableEditor.createVisibilityBadge(variable.visibility));
        let protectedCell = VariableEditor.createCell(variable.protected ? "Yes" : "No");
        let expandCell = VariableEditor.createCell(variable.expand ? "Yes" : "No");
        let descriptionCell = VariableEditor.createCell(variable.description);
        descriptionCell.className = "muted";

        let actions = document.createElement("div");
        actions.className = "row-actions";

        actions.append(
            VariableEditor.createRowButton("Edit", RowAction.EDIT, index),
            VariableEditor.createRowButton("Clone", RowAction.CLONE, index),
            VariableEditor.createRowButton("Delete", RowAction.DELETE, index)
        );

        let actionsCell = document.createElement("td");
        actionsCell.className = "nowrap";
        actionsCell.append(actions);
        row.append(keyCell, environmentCell, typeCell, visibilityCell);
        row.append(protectedCell, expandCell, descriptionCell, actionsCell);
        return row;
    }


    private applyFilter() : void
    {
        let text = this.m_filter.value.trim().toLowerCase();
        let numShown = 0;

        for (let row of Array.from(this.m_rows.rows))
        {
            row.hidden = (text !== "" && !(row.dataset.findText ?? "").includes(text));
            numShown += row.hidden ? 0 : 1;
        }

        this.m_summary.textContent = numShown + " of " + this.m_variables.length + " variables shown.";
        this.m_empty.hidden = (numShown > 0 || !this.m_isLoaded);

        this.m_empty.textContent = (this.m_variables.length === 0)
            ? "This project has no CI/CD variables yet."
            : "No variables match.";
    }


    /**
     * Offer each environment the variables use as a choice in the form, along with "*" for all of them.
     */
    private updateEnvironmentChoices() : void
    {
        let scopes = new Set<string>(["*"]);

        for (let variable of this.m_variables)
        {
            scopes.add(variable.environment_scope);
        }

        let options : Array<HTMLOptionElement> = [];

        for (let scope of Array.from(scopes).sort())
        {
            let option = document.createElement("option");
            option.value = scope;
            options.push(option);
        }

        this.m_environments.replaceChildren(...options);
    }


    private handleRowClick(event : MouseEvent) : void
    {
        let target = (event.target instanceof Element) ? event.target.closest("button[data-row-action]") : null;

        if (target instanceof HTMLButtonElement)
        {
            let variable = this.m_variables[Number(target.dataset.index)];
            let action = target.dataset.rowAction;

            if (variable !== undefined && action === RowAction.DELETE)
            {
                this.openDeleteDialog(variable);
            }
            else if (variable !== undefined && (action === RowAction.EDIT || action === RowAction.CLONE))
            {
                void this.openVariable((action === RowAction.EDIT) ? EditorMode.EDIT : EditorMode.CLONE, variable);
            }
        }
    }


    /**
     * Fetch a variable's value, then open the form to edit or clone it.
     */
    private async openVariable(mode : EditorMode, variable : VariableData) : Promise<void>
    {
        this.hideAlerts();

        try
        {
            let withValue = await ApiClient.readVariable(this.m_projectId, variable);
            this.openForm(mode, withValue);
        }
        catch (error)
        {
            let reason = VariableEditor.describeError(error);
            this.showError("Couldn't open " + VariableEditor.describe(variable) + ": " + reason);
        }
    }


    /**
     * Fill the form in, and open it.
     * @param mode - whether it's adding, editing or cloning a variable.
     * @param variable - the variable to edit or clone, with its value, or null to add a new one.
     */
    private openForm(mode : EditorMode, variable : VariableWithValueData | null) : void
    {
        this.m_mode = mode;
        this.m_original = variable;
        this.m_formError.hidden = true;
        this.hideAlerts();
        let isHidden = (variable !== null && variable.visibility === VariableVisibility.MASKED_AND_HIDDEN);

        this.m_title.textContent = (variable === null)
            ? "Add a variable"
            : ((mode === EditorMode.EDIT) ? "Edit " : "Clone ") + VariableEditor.describe(variable);

        this.m_keyInput.value = variable?.key ?? "";
        this.m_environmentInput.value = variable?.environment_scope ?? "*";
        this.setChoice(this.m_typeChoices, variable?.type ?? VariableType.ENV_VAR);
        this.setChoice(this.m_visibilityChoices, variable?.visibility ?? VariableVisibility.VISIBLE);
        this.m_protectedInput.checked = variable?.protected ?? false;
        this.m_expandInput.checked = variable?.expand ?? true;
        this.m_descriptionInput.value = variable?.description ?? "";

        // A hidden variable's value can't be read, so a clone of one needs it typed in again.
        this.m_valueInput.value = (isHidden || variable === null) ? "" : (variable.value ?? "");

        this.updateForm();
        this.m_dialog.showModal();
        this.m_keyInput.focus();
    }


    /**
     * Bring the form in line with its choices: the value's size and hints, which visibilities can be chosen, and
     * whether the key and environment are already taken.
     */
    private updateForm() : void
    {
        let type = this.readChoice(this.m_typeChoices);
        let visibility = this.readChoice(this.m_visibilityChoices);
        let isFile = (type === VariableType.FILE);
        let originalIsHidden = (this.m_original?.visibility === VariableVisibility.MASKED_AND_HIDDEN);
        let isEditingHidden = (this.m_mode === EditorMode.EDIT && originalIsHidden);

        this.m_valueInput.classList.toggle("is-file", isFile);
        this.m_valueInput.rows = isFile ? 20 : 8;

        this.m_typeHint.textContent = isFile
            ? "A job gets the value written to a file, and the variable set to the file's path, e.g. for a key or a "
                + "config file."
            : "A job gets the value as an environment variable.";

        // GitLab only lets a variable be hidden when it's created, and never unhidden.
        for (let choice of this.m_visibilityChoices)
        {
            let isHiddenChoice = (choice.value === VariableVisibility.MASKED_AND_HIDDEN);
            choice.disabled = (this.m_mode === EditorMode.EDIT) && (isHiddenChoice !== originalIsHidden);
        }

        let valueHints : Array<string> = [];

        if (isEditingHidden)
        {
            valueHints.push("This variable is hidden, so its value can't be shown. Leave this empty to keep it.");
        }
        else if (this.m_mode === EditorMode.CLONE && originalIsHidden)
        {
            valueHints.push("The original is hidden, so its value can't be copied: enter the value for the clone.");
        }

        if (visibility !== VariableVisibility.VISIBLE)
        {
            valueHints.push("To be masked, it must be at least 8 characters, on one line, with no spaces.");
        }

        this.m_valueHint.textContent = valueHints.join(" ");
        this.m_valueInput.placeholder = isEditingHidden ? "(hidden: leave empty to keep the current value)" : "";
        let clash = this.findClash();
        this.m_clashWarning.hidden = (clash === null);

        if (clash !== null)
        {
            this.m_clashWarning.textContent =
                "There's already a variable " + VariableEditor.describe(clash) + ". Change the key or environment to "
                + "save this one.";
        }

        this.m_saveButton.disabled = (clash !== null || this.m_isSaving);
        this.m_saveButton.textContent = (this.m_mode === EditorMode.CLONE) ? "Save the clone" : "Save";
    }


    /**
     * Find the variable that already has the key and environment in the form, other than the one being edited.
     */
    private findClash() : VariableData | null
    {
        let key = this.m_keyInput.value.trim();
        let scope = this.m_environmentInput.value.trim();
        let original = (this.m_mode === EditorMode.EDIT) ? this.m_original : null;
        let clash : VariableData | null = null;

        for (let variable of this.m_variables)
        {
            let isOriginal = (
                   original !== null
                && variable.key === original.key
                && variable.environment_scope === original.environment_scope
            );


            if (clash === null && !isOriginal && variable.key === key && variable.environment_scope === scope)
            {
                clash = variable;
            }
        }

        return clash;
    }


    /**
     * Save the form: add the variable (or the clone), or change the one being edited.
     */
    private async save() : Promise<void>
    {
        let problem = this.checkForm();

        if (problem !== "")
        {
            this.showFormError(problem);
        }
        else
        {
            let settings = this.readSettings();
            this.m_isSaving = true;
            this.updateForm();

            try
            {
                let original = this.m_original;

                let message = (this.m_mode === EditorMode.EDIT && original !== null)
                    ? await ApiClient.updateVariable(this.m_projectId, original, settings)
                    : await ApiClient.createVariable(this.m_projectId, settings);

                this.m_dialog.close();
                this.showResult(message);
                await this.load();
            }
            catch (error)
            {
                this.showFormError(VariableEditor.describeError(error));
            }

            this.m_isSaving = false;
            this.updateForm();
        }
    }


    /**
     * Check the form for mistakes GitLab would refuse, so they're pointed out before it's sent.
     * @returns - what's wrong, or an empty string if nothing is.
     */
    private checkForm() : string
    {
        let key = this.m_keyInput.value.trim();
        let scope = this.m_environmentInput.value.trim();
        let originalIsHidden = (this.m_original?.visibility === VariableVisibility.MASKED_AND_HIDDEN);
        let canKeepValue = (this.m_mode === EditorMode.EDIT && originalIsHidden);
        let problem = "";

        if (!/^[A-Za-z0-9_]{1,255}$/.test(key))
        {
            problem = "The key must be letters, digits and underscores, e.g. DB_PASSWORD.";
        }
        else if (scope === "")
        {
            problem = "Enter an environment scope, or * for every environment.";
        }
        else if (this.m_valueInput.value === "" && !canKeepValue)
        {
            problem = "Enter the variable's value.";
        }

        return problem;
    }


    /**
     * Read the form's settings. An empty value keeps a hidden variable's value when it's edited.
     */
    private readSettings() : VariableWithValueData
    {
        let originalIsHidden = (this.m_original?.visibility === VariableVisibility.MASKED_AND_HIDDEN);
        let keepsValue = (this.m_mode === EditorMode.EDIT && originalIsHidden && this.m_valueInput.value === "");

        return {
            key: this.m_keyInput.value.trim(),
            environment_scope: this.m_environmentInput.value.trim(),
            type: <VariableType> this.readChoice(this.m_typeChoices),
            visibility: <VariableVisibility> this.readChoice(this.m_visibilityChoices),
            protected: this.m_protectedInput.checked,
            expand: this.m_expandInput.checked,
            description: this.m_descriptionInput.value.trim(),
            value: keepsValue ? null : this.m_valueInput.value,
        };
    }


    /**
     * Clear the form when it closes, so a variable's value isn't left in the page.
     */
    private clearForm() : void
    {
        this.m_valueInput.value = "";
        this.m_original = null;
    }


    private openDeleteDialog(variable : VariableData) : void
    {
        this.m_pendingDelete = { key: variable.key, environment_scope: variable.environment_scope };

        this.m_deleteText.textContent =
            "Delete " + VariableEditor.describe(variable) + " from GitLab? This can't be undone, and any pipeline "
            + "that uses it will no longer get it.";

        this.m_deleteDialog.showModal();
    }


    private async deletePending() : Promise<void>
    {
        let variable = this.m_pendingDelete;
        this.m_pendingDelete = null;
        this.hideAlerts();

        if (variable !== null)
        {
            try
            {
                this.showResult(await ApiClient.deleteVariable(this.m_projectId, variable));
            }
            catch (error)
            {
                let reason = VariableEditor.describeError(error);
                this.showError("Couldn't delete " + VariableEditor.describe(variable) + ": " + reason);
            }

            await this.load();
        }
    }


    private setChoice(choices : Array<HTMLInputElement>, value : string) : void
    {
        for (let choice of choices)
        {
            choice.checked = (choice.value === value);
        }
    }


    private readChoice(choices : Array<HTMLInputElement>) : string
    {
        const isChecked = function (choice : HTMLInputElement) : boolean { return choice.checked; };
        return (choices.find(isChecked) ?? choices[0]).value;
    }


    private showFormError(message : string) : void
    {
        this.m_formError.textContent = message;
        this.m_formError.hidden = false;
    }


    private showError(message : string) : void
    {
        this.m_errorAlert.textContent = message;
        this.m_errorAlert.hidden = false;
    }


    private showResult(message : string) : void
    {
        this.m_resultAlert.textContent = message;
        this.m_resultAlert.hidden = false;
    }


    private hideAlerts() : void
    {
        this.m_errorAlert.hidden = true;
        this.m_resultAlert.hidden = true;
    }


    private static createRowButton(label : string, action : RowAction, index : number) : HTMLButtonElement
    {
        let button = document.createElement("button");
        button.type = "button";
        button.className = "btn btn-sm" + ((action === RowAction.DELETE) ? " btn-danger-outline" : "");
        button.textContent = label;
        button.dataset.rowAction = action;
        button.dataset.index = String(index);
        return button;
    }


    private static createVisibilityBadge(visibility : VariableVisibility) : HTMLElement
    {
        let labels : Record<VariableVisibility, [string, string]> = {
            [VariableVisibility.VISIBLE]: ["Visible", "tone-neutral"],
            [VariableVisibility.MASKED]: ["Masked", "tone-warning"],
            [VariableVisibility.MASKED_AND_HIDDEN]: ["Masked and hidden", "tone-accent"],
        };

        let [label, tone] = labels[visibility] ?? [visibility, "tone-neutral"];
        return VariableEditor.createBadge(label, tone);
    }


    private static createBadge(label : string, tone : string) : HTMLElement
    {
        let badge = document.createElement("span");
        badge.className = "badge " + tone;
        badge.textContent = label;
        return badge;
    }


    private static createCell(text : string) : HTMLTableCellElement
    {
        let cell = document.createElement("td");
        cell.textContent = text;
        return cell;
    }


    /**
     * Name a variable by its key and environment, e.g. "DB_PASSWORD (production)".
     */
    private static describe(variable : VariableReference) : string
    {
        return variable.key + " (" + VariableEditor.describeScope(variable.environment_scope) + ")";
    }


    private static describeScope(scope : string) : string
    {
        return (scope === "*") ? "all environments" : scope;
    }


    private static describeError(error : unknown) : string
    {
        let message = "Whoops! something went wrong";

        if (error instanceof ApiError || error instanceof Error)
        {
            message = error.message;
        }

        return message;
    }


    /**
     * Find an element by its ID, checking it's of the type needed.
     * @throws Error - if it's missing, or of another type.
     */
    private static findElement<T extends HTMLElement>(
        root : Document,
        id : string,
        type : { new() : T, prototype : T }
    ) : T
    {
        let element = root.getElementById(id);

        if (!(element instanceof type))
        {
            throw new Error("The variables page is missing its #" + id + " element.");
        }

        return element;
    }
}
