import { ApiClient, ExportData, ExportsData } from './ApiClient.js';
import { ApiError } from './ApiError.js';
import { CheckboxSelection } from './CheckboxSelection.js';
import { PageTimeFormat } from './PageTimeFormat.js';


/**
 * The exports page's list of the saved exports, and of those waiting to be asked for: filtering them, selecting them
 * (see CheckboxSelection), downloading one, and deleting the selected ones, after asking to confirm.
 *
 * It checks the server for new exports every few seconds while the page is shown, so exports appear as GitLab uploads
 * them. The table is only drawn again when the exports themselves have changed, so a check never disturbs what's
 * being selected.
 */
export class ExportList
{
    // How long to wait after one check before the next.
    private static readonly POLL_INTERVAL_MILLISECONDS = 5000;

    // How many exports to delete per request. The server takes at most 1,000.
    private static readonly DELETE_BATCH_SIZE = 200;

    private readonly m_root : Document;
    private readonly m_errorAlert : HTMLElement;
    private readonly m_resultAlert : HTMLElement;
    private readonly m_queuedSection : HTMLElement;
    private readonly m_queuedCount : HTMLElement;
    private readonly m_queuedList : HTMLElement;
    private readonly m_count : HTMLElement;
    private readonly m_filter : HTMLInputElement;
    private readonly m_summary : HTMLElement;
    private readonly m_deleteButton : HTMLButtonElement;
    private readonly m_rows : HTMLTableSectionElement;
    private readonly m_empty : HTMLElement;
    private readonly m_confirmDialog : HTMLDialogElement;
    private readonly m_confirmText : HTMLElement;
    private readonly m_confirmCancel : HTMLButtonElement;
    private readonly m_confirmDelete : HTMLButtonElement;
    private readonly m_selection : CheckboxSelection;
    private readonly m_timeFormat : Intl.DateTimeFormat;

    private m_exports : Array<ExportData> = [];
    private m_exportsSignature : string = "";
    private m_isLoaded : boolean = false;
    private m_isDeleting : boolean = false;
    private m_pendingDeletion : Array<string> = [];
    private m_timerId : number | null = null;


    /**
     * @param root - the document the page's markup is in.
     *
     * @throws Error - if any of the elements it needs is missing, naming it, or the #exports element doesn't say which
     * time zone to show the times in.
     *
     * @throws RangeError - if that time zone isn't one the browser knows.
     */
    public constructor(root : Document)
    {
        const self = this;
        const find = ExportList.findElement;
        this.m_root = root;
        this.m_errorAlert = find(root, "exports-error", HTMLElement);
        this.m_resultAlert = find(root, "exports-result", HTMLElement);
        this.m_queuedSection = find(root, "exports-queued-section", HTMLElement);
        this.m_queuedCount = find(root, "exports-queued-count", HTMLElement);
        this.m_queuedList = find(root, "exports-queued", HTMLElement);
        this.m_count = find(root, "exports-count", HTMLElement);
        this.m_filter = find(root, "exports-filter", HTMLInputElement);
        this.m_summary = find(root, "exports-summary", HTMLElement);
        this.m_deleteButton = find(root, "exports-delete", HTMLButtonElement);
        this.m_rows = find(root, "exports-rows", HTMLTableSectionElement);
        this.m_empty = find(root, "exports-empty", HTMLElement);
        this.m_confirmDialog = find(root, "exports-confirm", HTMLDialogElement);
        this.m_confirmText = find(root, "exports-confirm-text", HTMLElement);
        this.m_confirmCancel = find(root, "exports-confirm-cancel", HTMLButtonElement);
        this.m_confirmDelete = find(root, "exports-confirm-delete", HTMLButtonElement);
        this.m_timeFormat = PageTimeFormat.create(find(root, "exports", HTMLElement));

        const handleSelectionChange = function () : void { self.updateSummary(); };
        const selectAll = find(root, "exports-select-all", HTMLInputElement);
        this.m_selection = new CheckboxSelection(this.m_rows, selectAll, handleSelectionChange);
    }


    /**
     * Load the exports, and keep checking for new ones while the page is shown.
     */
    public start() : void
    {
        const self = this;
        const handleFilterInput = function () : void { self.applyFilter(); };
        const handleDeleteClick = function () : void { self.openConfirmDialog(); };
        const handleCancelClick = function () : void { self.m_confirmDialog.close(); };

        const handleConfirmClick = function () : void {
            self.m_confirmDialog.close();
            void self.deletePending();
        };

        const handleVisibilityChange = function () : void {
            if (!self.m_root.hidden)
            {
                void self.check();
            }
        };

        this.m_filter.addEventListener("input", handleFilterInput);
        this.m_deleteButton.addEventListener("click", handleDeleteClick);
        this.m_confirmCancel.addEventListener("click", handleCancelClick);
        this.m_confirmDelete.addEventListener("click", handleConfirmClick);
        this.m_root.addEventListener("visibilitychange", handleVisibilityChange);
        void this.check();
    }


    /**
     * Fetch the exports, and show them, then check again in a few seconds (unless the page is hidden).
     */
    private async check() : Promise<void>
    {
        const self = this;
        const handleTimer = function () : void { void self.check(); };

        if (this.m_timerId !== null)
        {
            window.clearTimeout(this.m_timerId);
            this.m_timerId = null;
        }

        try
        {
            let data = await ApiClient.fetchExports();
            this.m_errorAlert.hidden = true;

            // Leave the table alone while a delete is going, which redraws it when it's done.
            if (!this.m_isDeleting)
            {
                this.show(data);
            }
        }
        catch (error)
        {
            this.showError("Couldn't load the exports: " + ExportList.describeError(error));
        }

        if (!this.m_root.hidden)
        {
            this.m_timerId = window.setTimeout(handleTimer, ExportList.POLL_INTERVAL_MILLISECONDS);
        }
    }


    private show(data : ExportsData) : void
    {
        const getSignaturePart = function (data : ExportData) : string {
            return data.file_name + ":" + data.size + ":" + data.project.name;
        };

        let signature = data.exports.map(getSignaturePart).join("|");
        this.m_isLoaded = true;

        if (signature !== this.m_exportsSignature)
        {
            this.m_exportsSignature = signature;
            this.m_exports = data.exports;
            this.drawRows(data.checked_at);
        }

        this.drawQueued(data);
        this.m_count.textContent = String(data.exports.length);
    }


    private drawRows(checkedAt : number) : void
    {
        let rows : Array<HTMLTableRowElement> = [];

        for (let exportData of this.m_exports)
        {
            rows.push(this.createRow(exportData, checkedAt));
        }

        this.m_rows.replaceChildren(...rows);
        this.applyFilter();
    }


    private createRow(exportData : ExportData, checkedAt : number) : HTMLTableRowElement
    {
        let row = document.createElement("tr");
        row.dataset.findText = (exportData.project.name + " " + exportData.file_name).toLowerCase();

        let checkbox = document.createElement("input");
        checkbox.type = "checkbox";
        checkbox.dataset.selectKey = exportData.file_name;
        checkbox.setAttribute("aria-label", "Select " + exportData.file_name);
        let checkboxCell = document.createElement("td");
        checkboxCell.append(checkbox);

        let projectCell = document.createElement("td");
        projectCell.append(ExportList.createProjectLink(exportData.project.name, exportData.project.web_url));

        let savedCell = ExportList.createCell(this.m_timeFormat.format(new Date(exportData.saved_at * 1000)));
        savedCell.className = "nowrap";
        savedCell.title = ExportList.describeAgo(checkedAt - exportData.saved_at);

        let sizeCell = ExportList.createCell(ExportList.formatSize(exportData.size));
        sizeCell.className = "num nowrap";
        let fileCell = ExportList.createCell(exportData.file_name);
        fileCell.className = "mono muted";

        let download = document.createElement("a");
        download.className = "btn btn-sm";
        download.href = exportData.download_url;
        download.textContent = "Download";
        download.setAttribute("download", exportData.file_name);
        let downloadCell = document.createElement("td");
        downloadCell.append(download);

        row.append(checkboxCell, projectCell, savedCell, sizeCell, fileCell, downloadCell);
        return row;
    }


    /**
     * List the exports waiting to be asked for, and when each will be.
     */
    private drawQueued(data : ExportsData) : void
    {
        let items : Array<HTMLLIElement> = [];

        for (let queued of data.queued)
        {
            let item = document.createElement("li");
            let secondsLeft = queued.available_at - data.checked_at;
            let when = (secondsLeft > 0) ? "in about " + ExportList.describeDuration(secondsLeft) : "any moment now";
            let whenText = document.createElement("span");
            whenText.className = "muted";
            whenText.textContent = " asked for " + when;
            item.append(ExportList.createProjectLink(queued.project.name, queued.project.web_url), whenText);
            items.push(item);
        }

        this.m_queuedList.replaceChildren(...items);
        this.m_queuedCount.textContent = String(data.queued.length);
        this.m_queuedSection.hidden = (data.queued.length === 0);
    }


    /**
     * Show only the exports whose project or file name contains the filter's text, unselecting any it hides.
     */
    private applyFilter() : void
    {
        let text = this.m_filter.value.trim().toLowerCase();
        let numShown = 0;

        for (let row of Array.from(this.m_rows.rows))
        {
            row.hidden = (text !== "" && !(row.dataset.findText ?? "").includes(text));
            numShown += row.hidden ? 0 : 1;
        }

        this.m_empty.hidden = (numShown > 0 || !this.m_isLoaded);

        this.m_empty.textContent = (this.m_exports.length === 0)
            ? "There are no exports yet. Export projects from the Projects page."
            : "No exports match.";

        this.m_selection.refresh();
    }


    private updateSummary() : void
    {
        let selected = this.getSelectedExports();
        let numShown = this.m_rows.querySelectorAll("tr:not([hidden])").length;
        let totalSize = ExportList.sumSizes(this.m_exports);
        let selectedSize = ExportList.formatSize(ExportList.sumSizes(selected));
        let selectedText = (selected.length > 0) ? " (" + selectedSize + ")" : "";

        this.m_summary.textContent = !this.m_isLoaded
            ? "Loading..."
            : numShown + " of " + this.m_exports.length + " exports shown (" + ExportList.formatSize(totalSize)
                + " in all), " + selected.length + " selected" + selectedText + ".";

        this.m_deleteButton.disabled = (selected.length === 0 || this.m_isDeleting);
        let buttonText = (selected.length > 0) ? "Delete " + selected.length + " selected" : "Delete selected";
        this.m_deleteButton.textContent = buttonText;
    }


    private openConfirmDialog() : void
    {
        let selected = this.getSelectedExports();
        const getFileName = function (exportData : ExportData) : string { return exportData.file_name; };
        this.m_pendingDeletion = selected.map(getFileName);

        this.m_confirmText.textContent =
            "Delete " + ExportList.describeCount(selected.length, "export", "exports") + " ("
            + ExportList.formatSize(ExportList.sumSizes(selected)) + ") from this server? This can't be undone, "
            + "though GitLab can always export the projects again.";

        this.m_confirmDialog.showModal();
    }


    /**
     * Delete the exports the user confirmed, in batches, then say how it went, and show the list again.
     */
    private async deletePending() : Promise<void>
    {
        let fileNames = this.m_pendingDeletion;
        this.m_pendingDeletion = [];
        this.m_isDeleting = true;
        this.m_resultAlert.hidden = true;
        this.m_errorAlert.hidden = true;
        this.updateSummary();
        let numDeleted = 0;
        let failures : Array<string> = [];

        for (let start = 0; start < fileNames.length; start += ExportList.DELETE_BATCH_SIZE)
        {
            let batch = fileNames.slice(start, start + ExportList.DELETE_BATCH_SIZE);

            try
            {
                for (let result of await ApiClient.deleteExports(batch))
                {
                    numDeleted += result.deleted ? 1 : 0;
                }
            }
            catch (error)
            {
                failures.push(ExportList.describeError(error));
            }
        }

        this.m_isDeleting = false;
        this.m_selection.clear();
        this.m_resultAlert.textContent = "Deleted " + ExportList.describeCount(numDeleted, "export", "exports") + ".";
        this.m_resultAlert.hidden = (numDeleted === 0);

        if (failures.length > 0)
        {
            this.showError("Couldn't delete some of the exports: " + failures.join(" "));
        }

        await this.check();
    }


    /**
     * The selected exports, in the order they're shown.
     */
    private getSelectedExports() : Array<ExportData>
    {
        let selectedNames = new Set(this.m_selection.getSelectedKeys());
        const isSelected = function (exportData : ExportData) : boolean {
            return selectedNames.has(exportData.file_name);
        };

        return this.m_exports.filter(isSelected);
    }


    private showError(message : string) : void
    {
        this.m_errorAlert.textContent = message;
        this.m_errorAlert.hidden = false;
    }


    /**
     * A link to a project's page in GitLab, or just its name if it hasn't one (e.g. it's been deleted). Only http://
     * and https:// addresses are linked, so an address from the server could never run a script.
     */
    private static createProjectLink(name : string, url : string | null) : HTMLElement
    {
        let element : HTMLElement = document.createElement("span");

        if (url !== null && /^https?:\/\//i.test(url))
        {
            let link = document.createElement("a");
            link.href = url;
            link.rel = "noopener noreferrer";
            element = link;
        }

        element.textContent = name;
        return element;
    }


    private static createCell(text : string) : HTMLTableCellElement
    {
        let cell = document.createElement("td");
        cell.textContent = text;
        return cell;
    }


    private static sumSizes(exports : Array<ExportData>) : number
    {
        let total = 0;

        for (let exportData of exports)
        {
            total += exportData.size;
        }

        return total;
    }


    /**
     * Format a size in bytes, e.g. "12.3 MB".
     */
    private static formatSize(bytes : number) : string
    {
        let units = ["B", "KB", "MB", "GB", "TB"];
        let size = bytes;
        let unitIndex = 0;

        while (size >= 1024 && unitIndex < units.length - 1)
        {
            size /= 1024;
            unitIndex++;
        }

        return ((unitIndex === 0) ? String(size) : size.toFixed(1)) + " " + units[unitIndex];
    }


    /**
     * Describe a number of seconds, e.g. "45 seconds" or "3 minutes".
     */
    private static describeDuration(seconds : number) : string
    {
        let minutes = Math.round(seconds / 60);

        return (seconds < 90)
            ? ExportList.describeCount(Math.max(Math.round(seconds), 1), "second", "seconds")
            : ExportList.describeCount(minutes, "minute", "minutes");
    }


    /**
     * Describe how long ago something was, e.g. "3 hours ago".
     */
    private static describeAgo(seconds : number) : string
    {
        let units : Array<[number, string]> = [[86400, "day"], [3600, "hour"], [60, "minute"]];
        const fits = function (unit : [number, string]) : boolean { return seconds >= unit[0]; };
        let unit = units.find(fits);
        let count = (unit === undefined) ? 0 : Math.floor(seconds / unit[0]);
        return (unit === undefined) ? "Just now" : ExportList.describeCount(count, unit[1], unit[1] + "s") + " ago";
    }


    private static describeCount(count : number, singular : string, plural : string) : string
    {
        return count + " " + ((count === 1) ? singular : plural);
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
            throw new Error("The exports page is missing its #" + id + " element.");
        }

        return element;
    }
}
