import {
    ApiClient,
    RegistryImageData,
    RegistryImageReference,
    RegistryImagesData,
    RegistryProjectData,
    SyncStatusData,
} from './ApiClient.js';
import { ApiError } from './ApiError.js';
import { PageTimeFormat } from './PageTimeFormat.js';


/**
 * The columns the table can be sorted by, as their headings' data-sort-key attributes say.
 */
enum SortColumn
{
    PROJECT = "project",
    REPOSITORY = "repository",
    TAG = "tag",
    BUILT = "built",
    AGE = "age",
    SIZE = "size",
    DIGEST = "digest",
}


enum SortDirection
{
    ASCENDING = "ascending",
    DESCENDING = "descending",
}


/**
 * The registry images page's table: loading every project's images, filtering them by project and age, selecting
 * them (one by one, or every one shown at once), and deleting the selected ones.
 *
 * The images come from the server's cache, which a worker syncs from GitLab every so often, so they show straight
 * away. The panel above the table says when they were synced, and has a button to sync them now. While a sync is
 * running, the page checks every few seconds, showing its progress and each project's images as they arrive.
 *
 * Clicking a column's heading sorts the table by it (A to Z, or smallest first), clicking it again reverses that, and
 * clicking it a third time goes back to the usual order (oldest first). Images without a value in that column (e.g.
 * a size GitLab doesn't know) always go last.
 *
 * Only images that are shown can be selected: changing the filters unselects any that it hides, so a delete never
 * includes an image that isn't on screen.
 */
export class RegistryImageManager
{
    // How long to wait between checks while a sync is running.
    private static readonly SYNC_POLL_INTERVAL_MILLISECONDS = 3000;

    // How long to wait for a sync that was asked for to start, before giving up on it (e.g. if no worker is running).
    private static readonly SYNC_START_TIMEOUT_MILLISECONDS = 60000;

    // How many images to delete per request, so the progress can be shown. The server takes at most 100.
    private static readonly DELETE_BATCH_SIZE = 20;

    private static readonly SECONDS_PER_DAY = 86400;

    private readonly m_errorAlert : HTMLElement;
    private readonly m_progress : HTMLElement;
    private readonly m_progressText : HTMLElement;
    private readonly m_progressBar : HTMLProgressElement;
    private readonly m_syncButton : HTMLButtonElement;
    private readonly m_projectFilter : HTMLSelectElement;
    private readonly m_minAgeFilter : HTMLInputElement;
    private readonly m_maxAgeFilter : HTMLInputElement;
    private readonly m_builtFromFilter : HTMLInputElement;
    private readonly m_builtToFilter : HTMLInputElement;
    private readonly m_clearFiltersButton : HTMLButtonElement;
    private readonly m_sortButtons : Array<HTMLButtonElement>;
    private readonly m_dateFormat : Intl.DateTimeFormat;
    private readonly m_summary : HTMLElement;
    private readonly m_deleteButton : HTMLButtonElement;
    private readonly m_selectAll : HTMLInputElement;
    private readonly m_rows : HTMLTableSectionElement;
    private readonly m_emptyMessage : HTMLElement;
    private readonly m_confirmDialog : HTMLDialogElement;
    private readonly m_confirmText : HTMLElement;
    private readonly m_confirmWarning : HTMLElement;
    private readonly m_confirmCancel : HTMLButtonElement;
    private readonly m_confirmDelete : HTMLButtonElement;
    private readonly m_timeFormat : Intl.DateTimeFormat;

    private m_projects : Map<number, RegistryProjectData> = new Map();
    private m_images : Array<RegistryImageData> = [];
    private m_selectedKeys : Set<string> = new Set();
    private m_shownImages : Array<RegistryImageData> = [];
    private m_isDeleting : boolean = false;
    private m_pendingDeletion : Array<RegistryImageData> = [];
    private m_pollTimerId : number | null = null;
    private m_sortColumn : SortColumn | null = null;
    private m_sortDirection : SortDirection = SortDirection.ASCENDING;

    // While waiting for a sync that was asked for to start: when it was asked for, and what the sync status said
    // then, so it's clear when it has run (even if it finished between two checks, as its finish time changes).
    private m_syncRequestedAt : number | null = null;
    private m_statusWhenRequested : SyncStatusData | null = null;


    /**
     * @param root - the element the page's markup is in, e.g. the document.
     *
     * @throws Error - if any of the elements the table needs is missing, naming it, or the #registry-images-progress
     * element doesn't say which time zone to show the times in (in its data-time-zone attribute, which the server sets
     * from TimeDisplay::TIME_ZONE).
     *
     * @throws RangeError - if that time zone isn't one the browser knows.
     */
    public constructor(root : Document)
    {
        const find = RegistryImageManager.findElement;
        this.m_errorAlert = find(root, "registry-images-error", HTMLElement);
        this.m_progress = find(root, "registry-images-progress", HTMLElement);
        this.m_progressText = find(root, "registry-images-progress-text", HTMLElement);
        this.m_progressBar = find(root, "registry-images-progress-bar", HTMLProgressElement);
        this.m_syncButton = find(root, "registry-images-sync", HTMLButtonElement);
        this.m_projectFilter = find(root, "registry-images-project-filter", HTMLSelectElement);
        this.m_minAgeFilter = find(root, "registry-images-min-age-filter", HTMLInputElement);
        this.m_maxAgeFilter = find(root, "registry-images-max-age-filter", HTMLInputElement);
        this.m_builtFromFilter = find(root, "registry-images-built-from-filter", HTMLInputElement);
        this.m_builtToFilter = find(root, "registry-images-built-to-filter", HTMLInputElement);
        this.m_clearFiltersButton = find(root, "registry-images-clear-filters", HTMLButtonElement);
        this.m_sortButtons = Array.from(root.querySelectorAll<HTMLButtonElement>("button[data-sort-key]"));
        this.m_summary = find(root, "registry-images-summary", HTMLElement);
        this.m_deleteButton = find(root, "registry-images-delete", HTMLButtonElement);
        this.m_selectAll = find(root, "registry-images-select-all", HTMLInputElement);
        this.m_rows = find(root, "registry-images-rows", HTMLTableSectionElement);
        this.m_emptyMessage = find(root, "registry-images-empty", HTMLElement);
        this.m_confirmDialog = find(root, "registry-images-confirm", HTMLDialogElement);
        this.m_confirmText = find(root, "registry-images-confirm-text", HTMLElement);
        this.m_confirmWarning = find(root, "registry-images-confirm-warning", HTMLElement);
        this.m_confirmCancel = find(root, "registry-images-confirm-cancel", HTMLButtonElement);
        this.m_confirmDelete = find(root, "registry-images-confirm-delete", HTMLButtonElement);
        this.m_timeFormat = PageTimeFormat.create(this.m_progress);
        this.m_dateFormat = PageTimeFormat.createDateOnly(this.m_progress);

        // Check every heading's column now, rather than when it's first clicked.
        for (let button of this.m_sortButtons)
        {
            RegistryImageManager.readSortColumn(button);
        }
        this.addEventListeners();
    }


    /**
     * Load the cached images, and keep checking while a sync is running, so its images show as they arrive.
     */
    public async load() : Promise<void>
    {
        this.cancelNextPoll();

        try
        {
            let data = await ApiClient.fetchRegistryImages();

            // Leave the table as it is while a delete is going, which removes the deleted images itself.
            if (!this.m_isDeleting)
            {
                this.applyData(data);
            }

            this.showSyncStatus(data.sync);
        }
        catch (error)
        {
            this.showError("Couldn't load the images: " + RegistryImageManager.describeError(error));
            this.m_syncButton.disabled = false;
        }
    }


    private addEventListeners() : void
    {
        const self = this;
        const handleFilterChange = function () : void { self.render(); };
        const handleSelectAllChange = function () : void { self.handleSelectAllChange(); };
        const handleDeleteClick = function () : void { self.openConfirmDialog(); };
        const handleConfirmCancel = function () : void { self.m_confirmDialog.close(); };

        const handleConfirmDelete = function () : void {
            self.m_confirmDialog.close();
            void self.deletePendingImages();
        };

        const handleSyncClick = function () : void { void self.requestSync(); };

        const handleRowChange = function (event : Event) : void {
            let target = event.target;

            if (target instanceof HTMLInputElement && target.dataset.imageKey !== undefined)
            {
                self.setSelected(target.dataset.imageKey, target.checked);
                self.updateSelectionState();
            }
        };

        this.m_projectFilter.addEventListener("change", handleFilterChange);
        this.m_minAgeFilter.addEventListener("input", handleFilterChange);
        this.m_maxAgeFilter.addEventListener("input", handleFilterChange);
        this.m_builtFromFilter.addEventListener("input", handleFilterChange);
        this.m_builtToFilter.addEventListener("input", handleFilterChange);

        const handleClearFiltersClick = function () : void {
            for (let filter of [self.m_minAgeFilter, self.m_maxAgeFilter, self.m_builtFromFilter, self.m_builtToFilter])
            {
                filter.value = "";
            }

            self.m_projectFilter.value = "";
            self.render();
        };

        const handleSortClick = function (event : Event) : void {
            if (event.currentTarget instanceof HTMLButtonElement)
            {
                self.cycleSort(RegistryImageManager.readSortColumn(event.currentTarget));
            }
        };

        this.m_clearFiltersButton.addEventListener("click", handleClearFiltersClick);

        for (let button of this.m_sortButtons)
        {
            button.addEventListener("click", handleSortClick);
        }
        this.m_selectAll.addEventListener("change", handleSelectAllChange);
        this.m_rows.addEventListener("change", handleRowChange);
        this.m_deleteButton.addEventListener("click", handleDeleteClick);
        this.m_confirmCancel.addEventListener("click", handleConfirmCancel);
        this.m_confirmDelete.addEventListener("click", handleConfirmDelete);
        this.m_syncButton.addEventListener("click", handleSyncClick);
    }


    /**
     * Show the images from the cache, keeping the ones that are selected selected, if they're still there.
     */
    private applyData(data : RegistryImagesData) : void
    {
        this.m_projects = new Map();

        for (let project of data.projects)
        {
            this.m_projects.set(project.id, project);
        }

        this.m_images = data.images;
        this.render();
    }


    /**
     * Ask the server to sync the images from GitLab now, then follow its progress.
     */
    private async requestSync() : Promise<void>
    {
        this.m_syncButton.disabled = true;
        this.hideError();

        try
        {
            let sync = await ApiClient.requestRegistrySync();
            this.m_syncRequestedAt = Date.now();
            this.m_statusWhenRequested = sync;
            this.showSyncStatus(sync);
        }
        catch (error)
        {
            this.showError("Couldn't ask for a sync: " + RegistryImageManager.describeError(error));
            this.m_syncButton.disabled = false;
        }
    }


    /**
     * Say how up to date the images are, or how far through the sync that's running is, checking again soon if one is
     * running (or was just asked for).
     */
    private showSyncStatus(sync : SyncStatusData) : void
    {
        let lastSynced = "They haven't been synced from GitLab yet.";
        let before = this.m_statusWhenRequested;

        if (sync.last_finished_at !== null && sync.error !== null)
        {
            lastSynced = "Last synced from GitLab at " + this.formatTime(sync.last_finished_at) + ", with problems.";
        }
        else if (sync.last_finished_at !== null)
        {
            lastSynced = "Synced from GitLab at " + this.formatTime(sync.last_finished_at) + ".";
        }

        let isAwaitingStart = (
               !sync.is_running
            && before !== null
            && this.m_syncRequestedAt !== null
            && Date.now() - this.m_syncRequestedAt < RegistryImageManager.SYNC_START_TIMEOUT_MILLISECONDS
            && sync.last_finished_at === before.last_finished_at
        );

        if (sync.is_running || !isAwaitingStart)
        {
            this.m_syncRequestedAt = null;
            this.m_statusWhenRequested = null;
        }

        if (isAwaitingStart)
        {
            this.setProgress("Waiting for the sync to start...", 0);
            this.m_progressBar.hidden = false;
            this.m_syncButton.disabled = true;
            this.scheduleNextPoll();
        }
        else if (sync.is_running)
        {
            let numDone = sync.num_done ?? 0;
            let numTotal = sync.num_total ?? 0;
            let progressText = "Syncing from GitLab...";

            if (numTotal > 0)
            {
                progressText = "Syncing from GitLab: " + numDone + " of " + numTotal + " projects done...";
            }

            this.setProgress(progressText, (numTotal > 0) ? numDone / numTotal : 0);
            this.m_progressBar.hidden = false;
            this.m_syncButton.disabled = true;
            this.scheduleNextPoll();
        }
        else
        {
            this.setProgress(lastSynced + " They're synced every hour.", 1);
            this.m_progressBar.hidden = true;
            this.m_syncButton.disabled = false;
        }

        if (sync.error !== null && !sync.is_running)
        {
            this.showError("The last sync from GitLab failed, so these may be out of date: " + sync.error);
        }
    }


    private scheduleNextPoll() : void
    {
        const self = this;
        const handleTimer = function () : void { void self.load(); };
        this.cancelNextPoll();
        this.m_pollTimerId = window.setTimeout(handleTimer, RegistryImageManager.SYNC_POLL_INTERVAL_MILLISECONDS);
    }


    private cancelNextPoll() : void
    {
        if (this.m_pollTimerId !== null)
        {
            window.clearTimeout(this.m_pollTimerId);
            this.m_pollTimerId = null;
        }
    }


    /**
     * Show a UTC Unix timestamp as a date and time, in the page's time zone, e.g. "27/11/2026, 10:47:38".
     */
    private formatTime(timestamp : number) : string
    {
        return this.m_timeFormat.format(new Date(timestamp * 1000));
    }


    /**
     * Show the images that match the filters, in the chosen order, unselecting any the filters now hide.
     */
    private render() : void
    {
        this.updateProjectFilterOptions();
        this.updateSortHeadings();
        const self = this;
        let selectedProjectId = this.m_projectFilter.value;
        let secondsPerDay = RegistryImageManager.SECONDS_PER_DAY;
        let minAgeDays = RegistryImageManager.readDays(this.m_minAgeFilter.value);
        let maxAgeDays = RegistryImageManager.readDays(this.m_maxAgeFilter.value);
        let builtFrom = this.m_builtFromFilter.value;
        let builtTo = this.m_builtToFilter.value;
        let hasBuildFilter = (minAgeDays !== null || maxAgeDays !== null || builtFrom !== "" || builtTo !== "");
        let nowSeconds = Date.now() / 1000;

        const matchesFilters = function (image : RegistryImageData) : boolean {
            let matchesProject = (selectedProjectId === "" || String(image.project_id) === selectedProjectId);

            // An image whose build time GitLab doesn't know never matches an age or date filter, as it might not be
            // that old (or that new).
            let matchesBuilt = !hasBuildFilter;

            if (hasBuildFilter && image.created_at !== null)
            {
                let ageSeconds = nowSeconds - image.created_at;

                // In the page's time zone, as the date inputs give it, e.g. "2026-11-27", which compare as text.
                let builtDate = self.m_dateFormat.format(new Date(image.created_at * 1000));

                matchesBuilt = (
                       (minAgeDays === null || ageSeconds > minAgeDays * secondsPerDay)
                    && (maxAgeDays === null || ageSeconds < maxAgeDays * secondsPerDay)
                    && (builtFrom === "" || builtDate >= builtFrom)
                    && (builtTo === "" || builtDate <= builtTo)
                );
            }

            return matchesProject && matchesBuilt;
        };

        const compare = function (a : RegistryImageData, b : RegistryImageData) : number {
            return self.compareImages(a, b);
        };

        this.m_shownImages = this.m_images.filter(matchesFilters).sort(compare);
        let shownKeys = new Set(this.m_shownImages.map(RegistryImageManager.createKey));

        for (let key of Array.from(this.m_selectedKeys))
        {
            if (!shownKeys.has(key))
            {
                this.m_selectedKeys.delete(key);
            }
        }

        const createRow = function (image : RegistryImageData) : HTMLTableRowElement {
            return self.createRow(image, nowSeconds);
        };

        this.m_rows.replaceChildren(...this.m_shownImages.map(createRow));
        this.m_emptyMessage.hidden = (this.m_shownImages.length > 0 || this.m_images.length === 0);
        this.updateSelectionState();
    }


    private createRow(image : RegistryImageData, nowSeconds : number) : HTMLTableRowElement
    {
        let key = RegistryImageManager.createKey(image);
        let row = document.createElement("tr");
        let checkbox = document.createElement("input");
        checkbox.type = "checkbox";
        checkbox.dataset.imageKey = key;
        checkbox.checked = this.m_selectedKeys.has(key);
        checkbox.disabled = this.m_isDeleting;
        checkbox.setAttribute("aria-label", "Select " + image.location);
        let project = this.m_projects.get(image.project_id);
        let projectCell = document.createElement("td");

        if (project === undefined)
        {
            projectCell.textContent = "Project " + image.project_id;
        }
        else
        {
            let projectLink = document.createElement("a");
            projectLink.href = project.web_url;
            projectLink.textContent = project.name;
            projectCell.append(projectLink);
        }

        let builtText = "Unknown";
        let ageText = "Unknown";

        if (image.created_at !== null)
        {
            builtText = this.formatTime(image.created_at);
            let ageDays = Math.floor((nowSeconds - image.created_at) / RegistryImageManager.SECONDS_PER_DAY);
            ageText = (ageDays === 1) ? "1 day" : ageDays + " days";
        }

        let digestCell = RegistryImageManager.createCell(RegistryImageManager.shortenDigest(image.digest));
        digestCell.title = image.digest ?? "";
        digestCell.className = "mono muted";
        let sizeCell = RegistryImageManager.createCell(RegistryImageManager.formatSize(image.total_size));
        sizeCell.className = "num nowrap";
        let checkboxCell = document.createElement("td");
        checkboxCell.append(checkbox);

        let repositoryCell = RegistryImageManager.createCell(image.repository_path);
        repositoryCell.className = "muted";
        let tagCell = RegistryImageManager.createCell(image.tag_name);
        tagCell.className = "mono";
        let builtCell = RegistryImageManager.createCell(builtText);
        builtCell.className = "nowrap";
        let ageCell = RegistryImageManager.createCell(ageText);
        ageCell.className = "num nowrap";
        row.append(checkboxCell, projectCell, repositoryCell, tagCell, builtCell, ageCell, sizeCell, digestCell);

        return row;
    }


    /**
     * Select (or unselect) every image shown, when the header's checkbox is clicked.
     */
    private handleSelectAllChange() : void
    {
        let isChecked = this.m_selectAll.checked;

        for (let image of this.m_shownImages)
        {
            this.setSelected(RegistryImageManager.createKey(image), isChecked);
        }

        for (let checkbox of Array.from(this.m_rows.querySelectorAll<HTMLInputElement>("input[data-image-key]")))
        {
            checkbox.checked = isChecked;
        }

        this.updateSelectionState();
    }


    private setSelected(key : string, isSelected : boolean) : void
    {
        if (isSelected)
        {
            this.m_selectedKeys.add(key);
        }
        else
        {
            this.m_selectedKeys.delete(key);
        }
    }


    /**
     * Update the summary, the delete button, and the header's checkbox: ticked when every image shown is selected,
     * and part-ticked when only some are.
     */
    private updateSelectionState() : void
    {
        let selectedImages = this.getSelectedImages();
        let numSelected = selectedImages.length;
        let numShown = this.m_shownImages.length;
        let selectedSize = RegistryImageManager.sumSizes(selectedImages);

        this.m_summary.textContent =
            numShown + " of " + this.m_images.length + " images shown, " + numSelected + " selected"
            + ((numSelected > 0) ? " (" + RegistryImageManager.formatSize(selectedSize) + ")" : "") + ".";

        this.m_selectAll.checked = (numShown > 0 && numSelected === numShown);
        this.m_selectAll.indeterminate = (numSelected > 0 && numSelected < numShown);
        this.m_selectAll.disabled = (numShown === 0 || this.m_isDeleting);
        this.m_deleteButton.disabled = (numSelected === 0 || this.m_isDeleting);
        this.m_deleteButton.textContent = (numSelected > 0) ? "Delete " + numSelected + " selected" : "Delete selected";
    }


    /**
     * Get the selected images, in the order they're shown.
     */
    private getSelectedImages() : Array<RegistryImageData>
    {
        const self = this;

        const isSelected = function (image : RegistryImageData) : boolean {
            return self.m_selectedKeys.has(RegistryImageManager.createKey(image));
        };

        return this.m_shownImages.filter(isSelected);
    }


    /**
     * Ask the user to confirm deleting the selected images, warning them if any point to the same image (digest) as
     * a tag that isn't selected.
     */
    private openConfirmDialog() : void
    {
        this.m_pendingDeletion = this.getSelectedImages();
        let numImages = this.m_pendingDeletion.length;
        let size = RegistryImageManager.formatSize(RegistryImageManager.sumSizes(this.m_pendingDeletion));
        let imagesText = RegistryImageManager.describeCount(numImages, "image", "images");

        this.m_confirmText.textContent =
            "Delete " + imagesText + " (" + size + ") from GitLab? "
            + "This can't be undone. The disk space is only freed once the registry's garbage collection has run.";

        let sharedTagNames = this.findUnselectedTagsSharingDigests(this.m_pendingDeletion);
        this.m_confirmWarning.hidden = (sharedTagNames.length === 0);

        if (sharedTagNames.length > 0)
        {
            let examples = sharedTagNames.slice(0, 5).join(", ") + ((sharedTagNames.length > 5) ? ", ..." : "");

            this.m_confirmWarning.textContent =
                "Some of these point to the same image as "
                + RegistryImageManager.describeCount(sharedTagNames.length, "tag", "tags") + " you haven't selected ("
                + examples + "). Depending on your GitLab version, deleting them might delete those tags too.";
        }

        this.m_confirmDialog.showModal();
    }


    /**
     * Find the tags that aren't being deleted, but point to the same image (digest, in the same repository) as one
     * that is, e.g. "latest" pointing to the same image as "1.2.0".
     */
    private findUnselectedTagsSharingDigests(images : Array<RegistryImageData>) : Array<string>
    {
        let deletingKeys = new Set(images.map(RegistryImageManager.createKey));
        let deletingDigests = new Set<string>();

        for (let image of images)
        {
            if (image.digest !== null)
            {
                deletingDigests.add(image.project_id + ":" + image.repository_id + ":" + image.digest);
            }
        }

        let sharedTagNames : Array<string> = [];

        for (let image of this.m_images)
        {
            let digestKey = image.project_id + ":" + image.repository_id + ":" + image.digest;

            if (
                   image.digest !== null
                && deletingDigests.has(digestKey)
                && !deletingKeys.has(RegistryImageManager.createKey(image))
            )
            {
                sharedTagNames.push(image.repository_path + ":" + image.tag_name);
            }
        }

        return sharedTagNames;
    }


    /**
     * Delete the images the user confirmed, in batches, then remove the ones that were deleted from the table, and
     * report any that weren't.
     */
    private async deletePendingImages() : Promise<void>
    {
        let images = this.m_pendingDeletion;
        this.m_pendingDeletion = [];
        this.m_isDeleting = true;
        this.m_progress.hidden = false;
        this.m_syncButton.disabled = true;
        this.hideError();
        this.render();
        let deletedKeys = new Set<string>();
        let failures : Array<string> = [];
        let repositoryPaths = new Map<number, string>();

        for (let image of images)
        {
            repositoryPaths.set(image.repository_id, image.repository_path);
        }

        for (let start = 0; start < images.length; start += RegistryImageManager.DELETE_BATCH_SIZE)
        {
            let batch = images.slice(start, start + RegistryImageManager.DELETE_BATCH_SIZE);
            this.setProgress("Deleting images: " + start + " of " + images.length + " done...", start / images.length);

            try
            {
                let results = await ApiClient.deleteRegistryImages(batch.map(RegistryImageManager.createReference));

                for (let result of results)
                {
                    if (result.deleted)
                    {
                        deletedKeys.add(RegistryImageManager.createKey(result));
                    }
                    else
                    {
                        let repositoryPath = repositoryPaths.get(result.repository_id) ?? "";
                        failures.push(repositoryPath + ":" + result.tag_name + ": " + result.message);
                    }
                }
            }
            catch (error)
            {
                let message = RegistryImageManager.describeError(error);

                for (let image of batch)
                {
                    failures.push(image.repository_path + ":" + image.tag_name + ": " + message);
                }
            }
        }

        const wasNotDeleted = function (image : RegistryImageData) : boolean {
            return !deletedKeys.has(RegistryImageManager.createKey(image));
        };

        // Nothing stays selected, so clicking delete again can't repeat a delete by mistake.
        this.m_images = this.m_images.filter(wasNotDeleted);
        this.m_selectedKeys.clear();
        this.m_isDeleting = false;
        this.m_syncButton.disabled = (this.m_pollTimerId !== null);
        this.setProgress("Deleted " + deletedKeys.size + " of " + images.length + " images.", 1);
        this.render();

        if (failures.length > 0)
        {
            let imagesText = RegistryImageManager.describeCount(failures.length, "image", "images");
            this.showError("Couldn't delete " + imagesText + ":", failures);
        }
    }


    /**
     * Add an option to the project filter for each project with images, keeping the one that's chosen.
     */
    private updateProjectFilterOptions() : void
    {
        let projectIdsWithImages = new Set(this.m_images.map(RegistryImageManager.getProjectId));
        let selectedValue = this.m_projectFilter.value;
        let allOption = document.createElement("option");
        allOption.value = "";
        allOption.textContent = "All projects";
        let options = [allOption];

        for (let project of Array.from(this.m_projects.values()))
        {
            if (projectIdsWithImages.has(project.id) || String(project.id) === selectedValue)
            {
                let option = document.createElement("option");
                option.value = String(project.id);
                option.textContent = project.name;
                options.push(option);
            }
        }

        if (options.length !== this.m_projectFilter.options.length)
        {
            this.m_projectFilter.replaceChildren(...options);
            this.m_projectFilter.value = selectedValue;
        }
    }


    private setProgress(text : string, fraction : number) : void
    {
        this.m_progressText.textContent = text;
        this.m_progressBar.value = Math.min(Math.max(fraction, 0), 1);
    }


    /**
     * Show an error, with an optional list of details, e.g. the images that couldn't be deleted.
     */
    private showError(message : string, details : Array<string> = []) : void
    {
        let heading = document.createElement("p");
        heading.textContent = message;
        let list = document.createElement("ul");

        for (let detail of details)
        {
            let item = document.createElement("li");
            item.textContent = detail;
            list.append(item);
        }

        this.m_errorAlert.replaceChildren(heading);

        if (details.length > 0)
        {
            this.m_errorAlert.append(list);
        }

        this.m_errorAlert.hidden = false;
    }


    private hideError() : void
    {
        this.m_errorAlert.hidden = true;
        this.m_errorAlert.replaceChildren();
    }


    /**
     * Find an element by its ID, checking it's of the type the table needs.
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
            throw new Error("The registry images page is missing its #" + id + " element.");
        }

        return element;
    }


    /**
     * Sort by a column, when its heading is clicked: A to Z the first time, Z to A the second, and back to the usual
     * order the third. Clicking another column's heading sorts by that one instead, starting from A to Z.
     */
    private cycleSort(column : SortColumn) : void
    {
        if (this.m_sortColumn !== column)
        {
            this.m_sortColumn = column;
            this.m_sortDirection = SortDirection.ASCENDING;
        }
        else if (this.m_sortDirection === SortDirection.ASCENDING)
        {
            this.m_sortDirection = SortDirection.DESCENDING;
        }
        else
        {
            this.m_sortColumn = null;
            this.m_sortDirection = SortDirection.ASCENDING;
        }

        this.render();
    }


    /**
     * Say on each heading whether the table's sorted by its column, and which way, for the arrow and screen readers.
     */
    private updateSortHeadings() : void
    {
        for (let button of this.m_sortButtons)
        {
            let isSorted = (RegistryImageManager.readSortColumn(button) === this.m_sortColumn);
            let isAscending = (this.m_sortDirection === SortDirection.ASCENDING);
            let heading = button.closest("th");
            button.classList.toggle("is-ascending", isSorted && isAscending);
            button.classList.toggle("is-descending", isSorted && !isAscending);

            if (heading !== null)
            {
                heading.setAttribute("aria-sort", isSorted ? (isAscending ? "ascending" : "descending") : "none");
            }
        }
    }


    /**
     * Compare two images for the table's order: by the sorted column, if there is one, then oldest first, and then by
     * their keys, so the order never changes between updates.
     */
    private compareImages(a : RegistryImageData, b : RegistryImageData) : number
    {
        let result = 0;

        if (this.m_sortColumn !== null)
        {
            let direction = (this.m_sortDirection === SortDirection.ASCENDING) ? 1 : -1;
            result = this.compareByColumn(a, b, this.m_sortColumn, direction);
        }

        if (result === 0)
        {
            result = RegistryImageManager.compareAge(a, b);
        }

        if (result === 0)
        {
            result = RegistryImageManager.createKey(a).localeCompare(RegistryImageManager.createKey(b));
        }

        return result;
    }


    /**
     * Compare two images by a column's values, in a direction (1 for ascending, -1 for descending). Text compares
     * naturally (so "1.10.0" comes after "1.9.0"), and an image without a value always goes last.
     */
    private compareByColumn(
        a : RegistryImageData,
        b : RegistryImageData,
        column : SortColumn,
        direction : number
    ) : number
    {
        const self = this;

        const projectName = function (image : RegistryImageData) : string | null {
            return self.m_projects.get(image.project_id)?.name ?? null;
        };

        const negate = function (value : number | null) : number | null {
            return (value === null) ? null : -value;
        };

        // Age sorts the youngest first, the opposite of when they were built.
        let values : Record<SortColumn, [string | number | null, string | number | null]> = {
            [SortColumn.PROJECT]: [projectName(a), projectName(b)],
            [SortColumn.REPOSITORY]: [a.repository_path, b.repository_path],
            [SortColumn.TAG]: [a.tag_name, b.tag_name],
            [SortColumn.BUILT]: [a.created_at, b.created_at],
            [SortColumn.AGE]: [negate(a.created_at), negate(b.created_at)],
            [SortColumn.SIZE]: [a.total_size, b.total_size],
            [SortColumn.DIGEST]: [a.digest, b.digest],
        };

        let [valueA, valueB] = values[column];
        let result = 0;

        if (valueA === null || valueB === null)
        {
            result = ((valueA === null) ? 1 : 0) - ((valueB === null) ? 1 : 0);
        }
        else if (typeof valueA === "number" && typeof valueB === "number")
        {
            result = (valueA - valueB) * direction;
        }
        else
        {
            let options : Intl.CollatorOptions = { numeric: true, sensitivity: "base" };
            result = String(valueA).localeCompare(String(valueB), "en-GB", options) * direction;
        }

        return result;
    }


    /**
     * Read the column a heading's button sorts by.
     * @throws Error - if its data-sort-key isn't one of SortColumn's values.
     */
    private static readSortColumn(button : HTMLButtonElement) : SortColumn
    {
        let key = button.dataset.sortKey ?? "";
        let columns : Array<string> = Object.values(SortColumn);

        if (!columns.includes(key))
        {
            throw new Error("The registry images table can't be sorted by \"" + key + "\".");
        }

        return <SortColumn> key;
    }


    /**
     * Read a number of days from a filter, or null if it's empty or isn't a whole number of days of at least 0.
     */
    private static readDays(value : string) : number | null
    {
        let days = (value.trim() === "") ? NaN : Number(value);
        return (Number.isInteger(days) && days >= 0) ? days : null;
    }


    /**
     * Compare two images' ages, for sorting the oldest first, with the images of unknown age last.
     */
    private static compareAge(a : RegistryImageData, b : RegistryImageData) : number
    {
        let aCreatedAt = a.created_at ?? Number.POSITIVE_INFINITY;
        let bCreatedAt = b.created_at ?? Number.POSITIVE_INFINITY;
        let result = 0;

        if (aCreatedAt !== bCreatedAt)
        {
            result = (aCreatedAt < bCreatedAt) ? -1 : 1;
        }

        return result;
    }


    private static createKey(image : RegistryImageReference) : string
    {
        return image.project_id + ":" + image.repository_id + ":" + image.tag_name;
    }


    private static createReference(image : RegistryImageData) : RegistryImageReference
    {
        return { project_id: image.project_id, repository_id: image.repository_id, tag_name: image.tag_name };
    }


    private static getProjectId(image : RegistryImageData) : number
    {
        return image.project_id;
    }


    private static createCell(text : string) : HTMLTableCellElement
    {
        let cell = document.createElement("td");
        cell.textContent = text;
        return cell;
    }


    private static sumSizes(images : Array<RegistryImageData>) : number
    {
        let total = 0;

        for (let image of images)
        {
            total += image.total_size ?? 0;
        }

        return total;
    }


    /**
     * Format a size in bytes, e.g. "12.3 MB", or "Unknown" for null.
     */
    private static formatSize(bytes : number | null) : string
    {
        let units = ["B", "KB", "MB", "GB", "TB"];
        let text = "Unknown";

        if (bytes !== null)
        {
            let size = bytes;
            let unitIndex = 0;

            while (size >= 1024 && unitIndex < units.length - 1)
            {
                size /= 1024;
                unitIndex++;
            }

            text = ((unitIndex === 0) ? String(size) : size.toFixed(1)) + " " + units[unitIndex];
        }

        return text;
    }


    /**
     * Shorten a digest to the start of its hash, e.g. "sha256:c3d2a1b0e9f8", or "Unknown" for null.
     */
    private static shortenDigest(digest : string | null) : string
    {
        return (digest === null) ? "Unknown" : digest.substring(0, 19);
    }


    /**
     * Describe a number of things, e.g. "1 image" or "3 images".
     */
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
}
