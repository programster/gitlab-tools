import { ApiClient } from './ApiClient.js';
import { ApiError } from './ApiError.js';
import { CheckboxSelection } from './CheckboxSelection.js';


/**
 * The projects page's filter, selection and Export selected button, which queues exports of the selected projects,
 * after asking to confirm (saying how long they'll take, as the server asks GitLab for one at a time).
 */
export class ProjectExporter
{
    // How many of the selected projects' names the confirmation lists, before "and N more".
    private static readonly MAX_NAMES_SHOWN = 8;

    private readonly m_container : HTMLElement;
    private readonly m_rows : HTMLElement;
    private readonly m_filter : HTMLInputElement;
    private readonly m_summary : HTMLElement;
    private readonly m_exportButton : HTMLButtonElement;
    private readonly m_result : HTMLElement;
    private readonly m_empty : HTMLElement;
    private readonly m_confirmDialog : HTMLDialogElement;
    private readonly m_confirmText : HTMLElement;
    private readonly m_confirmCancel : HTMLButtonElement;
    private readonly m_confirmExport : HTMLButtonElement;
    private readonly m_selection : CheckboxSelection;
    private readonly m_canExport : boolean;
    private readonly m_intervalSeconds : number;
    private m_isSending : boolean = false;


    /**
     * @param root - the document the page's markup is in.
     * @throws Error - if any of the elements it needs is missing, naming it.
     */
    public constructor(root : Document)
    {
        const self = this;
        const find = ProjectExporter.findElement;
        this.m_container = find(root, "projects", HTMLElement);
        this.m_rows = find(root, "projects-rows", HTMLElement);
        this.m_filter = find(root, "projects-filter", HTMLInputElement);
        this.m_summary = find(root, "projects-summary", HTMLElement);
        this.m_exportButton = find(root, "projects-export", HTMLButtonElement);
        this.m_result = find(root, "projects-export-result", HTMLElement);
        this.m_empty = find(root, "projects-empty", HTMLElement);
        this.m_confirmDialog = find(root, "projects-export-confirm", HTMLDialogElement);
        this.m_confirmText = find(root, "projects-export-confirm-text", HTMLElement);
        this.m_confirmCancel = find(root, "projects-export-confirm-cancel", HTMLButtonElement);
        this.m_confirmExport = find(root, "projects-export-confirm-export", HTMLButtonElement);
        this.m_canExport = (this.m_container.dataset.canExport === "true");
        this.m_intervalSeconds = Number(this.m_container.dataset.exportIntervalSeconds);

        if (!(this.m_intervalSeconds > 0))
        {
            throw new Error("The projects page's #projects element has no data-export-interval-seconds attribute.");
        }

        const handleSelectionChange = function () : void { self.updateSummary(); };
        const selectAll = find(root, "projects-select-all", HTMLInputElement);
        this.m_selection = new CheckboxSelection(this.m_rows, selectAll, handleSelectionChange);

        const handleFilterInput = function () : void { self.applyFilter(); };
        const handleExportClick = function () : void { self.openConfirmDialog(); };
        const handleCancelClick = function () : void { self.m_confirmDialog.close(); };

        const handleConfirmClick = function () : void {
            self.m_confirmDialog.close();
            void self.sendExports();
        };

        this.m_filter.addEventListener("input", handleFilterInput);
        this.m_exportButton.addEventListener("click", handleExportClick);
        this.m_confirmCancel.addEventListener("click", handleCancelClick);
        this.m_confirmExport.addEventListener("click", handleConfirmClick);
        this.applyFilter();
    }


    /**
     * Show only the projects whose name or path contains the filter's text, unselecting any it hides.
     */
    private applyFilter() : void
    {
        let text = this.m_filter.value.trim().toLowerCase();
        let numShown = 0;

        for (let row of Array.from(this.m_rows.querySelectorAll<HTMLTableRowElement>("tr[data-find-text]")))
        {
            row.hidden = (text !== "" && !(row.dataset.findText ?? "").includes(text));
            numShown += row.hidden ? 0 : 1;
        }

        this.m_empty.hidden = (numShown > 0);
        this.m_selection.refresh();
    }


    private updateSummary() : void
    {
        let numSelected = this.m_selection.getSelectedKeys().length;
        let numShown = this.m_rows.querySelectorAll("tr[data-find-text]:not([hidden])").length;
        let numProjects = this.m_rows.querySelectorAll("tr[data-find-text]").length;
        this.m_summary.textContent = numShown + " of " + numProjects + " projects shown, " + numSelected + " selected.";
        this.m_exportButton.disabled = (!this.m_canExport || numSelected === 0 || this.m_isSending);
        this.m_exportButton.textContent = (numSelected > 0) ? "Export " + numSelected + " selected" : "Export selected";
    }


    /**
     * Ask to confirm exporting the selected projects, saying which, and how long it'll take.
     */
    private openConfirmDialog() : void
    {
        let names = this.getSelectedNames();
        let maxShown = ProjectExporter.MAX_NAMES_SHOWN;
        let shownNames = names.slice(0, maxShown).join(", ");
        let moreText = (names.length > maxShown) ? ", and " + (names.length - maxShown) + " more" : "";
        let minutes = Math.ceil(names.length * this.m_intervalSeconds / 60);
        let siteUrl = this.m_container.dataset.siteUrl ?? "this site";

        this.m_confirmText.textContent =
            "Ask GitLab to export " + ProjectExporter.describeCount(names.length, "project", "projects") + " ("
            + shownNames + moreText + ")? GitLab is asked for one every " + this.m_intervalSeconds + " seconds, so "
            + "that takes about " + ProjectExporter.describeCount(minutes, "minute", "minutes") + ", and it uploads "
            + "each to " + siteUrl + ". They appear on the Exports page as they arrive, and you can close this page.";

        this.m_confirmDialog.showModal();
    }


    /**
     * Queue the exports, then say how it went, and unselect the projects, so they can't be exported twice by mistake.
     */
    private async sendExports() : Promise<void>
    {
        const toNumber = function (key : string) : number { return Number(key); };
        let projectIds = this.m_selection.getSelectedKeys().map(toNumber);
        this.m_isSending = true;
        this.updateSummary();

        try
        {
            let message = await ApiClient.requestExports(projectIds);
            this.showResult(message, true);
            this.m_selection.clear();
        }
        catch (error)
        {
            let reason = "Whoops! something went wrong";

            if (error instanceof ApiError || error instanceof Error)
            {
                reason = error.message;
            }

            this.showResult("Couldn't queue the exports: " + reason, false);
        }

        this.m_isSending = false;
        this.updateSummary();
    }


    private showResult(message : string, isSuccess : boolean) : void
    {
        this.m_result.className = "alert " + (isSuccess ? "alert-success" : "alert-danger");
        this.m_result.textContent = message;

        if (isSuccess)
        {
            let link = document.createElement("a");
            link.href = "/exports";
            link.textContent = "Go to the Exports page";
            this.m_result.append(" ", link);
        }

        this.m_result.hidden = false;
    }


    /**
     * The names of the selected projects, in the order they're shown.
     */
    private getSelectedNames() : Array<string>
    {
        let names : Array<string> = [];

        for (let key of this.m_selection.getSelectedKeys())
        {
            let selector = 'input[data-select-key="' + CSS.escape(key) + '"]';
            let checkbox = this.m_rows.querySelector<HTMLInputElement>(selector);
            names.push(checkbox?.dataset.name ?? "Project " + key);
        }

        return names;
    }


    private static describeCount(count : number, singular : string, plural : string) : string
    {
        return count + " " + ((count === 1) ? singular : plural);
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
            throw new Error("The projects page is missing its #" + id + " element.");
        }

        return element;
    }
}
