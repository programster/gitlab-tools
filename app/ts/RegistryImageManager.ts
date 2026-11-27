import { ApiClient, RegistryImageData, RegistryImageReference, RegistryProjectData } from './ApiClient.js';
import { ApiError } from './ApiError.js';


/**
 * The registry images page's table: loading every project's images, filtering them by project and age, selecting
 * them (one by one, or every one shown at once), and deleting the selected ones.
 *
 * Only images that are shown can be selected: changing the filters unselects any that it hides, so a delete never
 * includes an image that isn't on screen.
 */
export class RegistryImageManager
{
    // How many projects' images to load at once.
    private static readonly LOAD_CONCURRENCY = 4;

    // How many images to delete per request, so the progress can be shown. The server takes at most 100.
    private static readonly DELETE_BATCH_SIZE = 20;

    private static readonly SECONDS_PER_DAY = 86400;

    private readonly m_errorAlert : HTMLElement;
    private readonly m_progress : HTMLElement;
    private readonly m_progressText : HTMLElement;
    private readonly m_progressBar : HTMLElement;
    private readonly m_reloadButton : HTMLButtonElement;
    private readonly m_projectFilter : HTMLSelectElement;
    private readonly m_minAgeFilter : HTMLInputElement;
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

    private m_projects : Map<number, RegistryProjectData> = new Map();
    private m_images : Array<RegistryImageData> = [];
    private m_selectedKeys : Set<string> = new Set();
    private m_shownImages : Array<RegistryImageData> = [];
    private m_isDeleting : boolean = false;
    private m_pendingDeletion : Array<RegistryImageData> = [];


    /**
     * @param root - the element the page's markup is in, e.g. the document.
     * @throws Error - if any of the elements the table needs is missing, naming it.
     */
    public constructor(root : Document)
    {
        const find = RegistryImageManager.findElement;
        this.m_errorAlert = find(root, "registry-images-error", HTMLElement);
        this.m_progress = find(root, "registry-images-progress", HTMLElement);
        this.m_progressText = find(root, "registry-images-progress-text", HTMLElement);
        this.m_progressBar = find(root, "registry-images-progress-bar", HTMLElement);
        this.m_reloadButton = find(root, "registry-images-reload", HTMLButtonElement);
        this.m_projectFilter = find(root, "registry-images-project-filter", HTMLSelectElement);
        this.m_minAgeFilter = find(root, "registry-images-min-age-filter", HTMLInputElement);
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
        this.addEventListeners();
    }


    /**
     * Load every project's images, filling the table in as each project's arrive.
     */
    public async load() : Promise<void>
    {
        this.m_reloadButton.hidden = true;
        this.m_progress.hidden = false;
        this.hideError();
        this.setProgress("Loading the projects...", 0);

        try
        {
            let projects = await ApiClient.fetchRegistryProjects();
            this.m_projects = new Map();

            for (let project of projects)
            {
                this.m_projects.set(project.id, project);
            }

            await this.loadImages(projects);
        }
        catch (error)
        {
            this.showError("Couldn't load the projects: " + RegistryImageManager.describeError(error));
            this.m_progress.hidden = false;
            this.m_reloadButton.hidden = false;
            this.setProgress("Couldn't load the images.", 0);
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

        const handleReloadClick = function () : void {
            self.m_images = [];
            self.m_selectedKeys.clear();
            self.render();
            void self.load();
        };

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
        this.m_selectAll.addEventListener("change", handleSelectAllChange);
        this.m_rows.addEventListener("change", handleRowChange);
        this.m_deleteButton.addEventListener("click", handleDeleteClick);
        this.m_confirmCancel.addEventListener("click", handleConfirmCancel);
        this.m_confirmDelete.addEventListener("click", handleConfirmDelete);
        this.m_reloadButton.addEventListener("click", handleReloadClick);
    }


    /**
     * Load the projects' images, several projects at once. A project whose images can't be loaded is reported, and
     * doesn't stop the others.
     */
    private async loadImages(projects : Array<RegistryProjectData>) : Promise<void>
    {
        const self = this;
        let nextIndex = 0;
        let numLoaded = 0;
        let failures : Array<string> = [];

        const loadNextProjects = async function () : Promise<void> {
            while (nextIndex < projects.length)
            {
                let project = projects[nextIndex];
                nextIndex++;

                try
                {
                    let images = await ApiClient.fetchRegistryImages(project.id);
                    self.m_images.push(...images);
                }
                catch (error)
                {
                    failures.push(project.name + ": " + RegistryImageManager.describeError(error));
                }

                numLoaded++;
                let progressText = "Loaded the images of " + numLoaded + " of " + projects.length + " projects...";
                self.setProgress(progressText, numLoaded / Math.max(projects.length, 1));
                self.render();
            }
        };

        let workers : Array<Promise<void>> = [];

        for (let workerIndex = 0; workerIndex < RegistryImageManager.LOAD_CONCURRENCY; workerIndex++)
        {
            workers.push(loadNextProjects());
        }

        await Promise.all(workers);
        this.m_progress.hidden = (failures.length === 0);
        this.m_reloadButton.hidden = false;
        this.setProgress("Loaded the images of " + projects.length + " projects.", 1);
        this.render();

        if (failures.length > 0)
        {
            let projectsText = RegistryImageManager.describeCount(failures.length, "project", "projects");
            this.showError("Couldn't load the images of " + projectsText + ":", failures);
        }
    }


    /**
     * Show the images that match the filters, oldest first, unselecting any the filters now hide.
     */
    private render() : void
    {
        this.updateProjectFilterOptions();
        const self = this;
        let selectedProjectId = this.m_projectFilter.value;
        let minAgeDays = RegistryImageManager.readMinAgeDays(this.m_minAgeFilter.value);
        let nowSeconds = Date.now() / 1000;

        const matchesFilters = function (image : RegistryImageData) : boolean {
            let matchesProject = (selectedProjectId === "" || String(image.project_id) === selectedProjectId);
            let matchesAge = true;

            // An image whose build time GitLab doesn't know never matches an age filter, as it might not be that old.
            if (minAgeDays !== null)
            {
                matchesAge = (
                       image.created_at !== null
                    && (nowSeconds - image.created_at) > (minAgeDays * RegistryImageManager.SECONDS_PER_DAY)
                );
            }

            return matchesProject && matchesAge;
        };

        this.m_shownImages = this.m_images.filter(matchesFilters).sort(RegistryImageManager.compareAge);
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
        checkbox.className = "form-check-input";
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
            builtText = new Date(image.created_at * 1000).toLocaleString("en-GB");
            let ageDays = Math.floor((nowSeconds - image.created_at) / RegistryImageManager.SECONDS_PER_DAY);
            ageText = (ageDays === 1) ? "1 day" : ageDays + " days";
        }

        let digestCell = RegistryImageManager.createCell(RegistryImageManager.shortenDigest(image.digest));
        digestCell.title = image.digest ?? "";
        digestCell.className = "font-monospace small";
        let sizeCell = RegistryImageManager.createCell(RegistryImageManager.formatSize(image.total_size));
        sizeCell.className = "text-end text-nowrap";
        let checkboxCell = document.createElement("td");
        checkboxCell.append(checkbox);

        row.append(
            checkboxCell,
            projectCell,
            RegistryImageManager.createCell(image.repository_path),
            RegistryImageManager.createCell(image.tag_name),
            RegistryImageManager.createCell(builtText),
            RegistryImageManager.createCell(ageText),
            sizeCell,
            digestCell
        );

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
        this.m_reloadButton.hidden = true;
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
        this.m_reloadButton.hidden = false;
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
        this.m_progressBar.style.width = Math.round(Math.min(Math.max(fraction, 0), 1) * 100) + "%";
    }


    /**
     * Show an error, with an optional list of details, e.g. the images that couldn't be deleted.
     */
    private showError(message : string, details : Array<string> = []) : void
    {
        let heading = document.createElement("p");
        heading.className = "mb-1";
        heading.textContent = message;
        let list = document.createElement("ul");
        list.className = "mb-0";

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
     * Read the minimum age filter, in days, or null if it's empty or isn't a whole number of days of at least 0.
     */
    private static readMinAgeDays(value : string) : number | null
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
