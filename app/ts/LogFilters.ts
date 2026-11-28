/**
 * The Logs page's filter form: the level dropdown's button says which levels are chosen, its buttons choose
 * "warning or higher" or every level at once, and changing how many logs to show per page applies straight away.
 */
export class LogFilters
{
    private readonly m_form : HTMLFormElement;
    private readonly m_root : Document;
    private readonly m_levelsDropdown : HTMLDetailsElement;
    private readonly m_levelsButton : HTMLElement;
    private readonly m_notifiableButton : HTMLButtonElement;
    private readonly m_allLevelsButton : HTMLButtonElement;
    private readonly m_perPage : HTMLSelectElement;
    private readonly m_checkboxes : Array<HTMLInputElement>;


    /**
     * @param root - the page's document.
     * @throws Error - if any of the elements the form needs is missing, naming it.
     */
    public constructor(root : Document)
    {
        const find = LogFilters.findElement;
        this.m_form = find(root, "log-filters-form", HTMLFormElement);
        this.m_root = root;
        this.m_levelsDropdown = find(root, "log-levels-dropdown", HTMLDetailsElement);
        this.m_levelsButton = find(root, "log-levels-button", HTMLElement);
        this.m_notifiableButton = find(root, "log-levels-notifiable", HTMLButtonElement);
        this.m_allLevelsButton = find(root, "log-levels-all", HTMLButtonElement);
        this.m_perPage = find(root, "log-filter-per-page", HTMLSelectElement);
        this.m_checkboxes = Array.from(root.querySelectorAll<HTMLInputElement>("input.log-level-checkbox"));

        if (this.m_checkboxes.length === 0)
        {
            throw new Error("The logs page is missing its log level checkboxes.");
        }

        if (this.m_notifiableButton.dataset.levels === undefined)
        {
            throw new Error("The logs page's #log-levels-notifiable button is missing its data-levels.");
        }

        this.addEventListeners(<Array<string>> JSON.parse(this.m_notifiableButton.dataset.levels));
        this.updateLevelsButton();
    }


    private addEventListeners(notifiableLevels : Array<string>) : void
    {
        const self = this;
        const handleLevelChange = function () : void { self.updateLevelsButton(); };
        const handlePerPageChange = function () : void { self.m_form.requestSubmit(); };

        // The levels dropdown closes when anything outside it is clicked, as other dropdowns do.
        const handleDocumentClick = function (event : MouseEvent) : void {
            let target = event.target;

            if (self.m_levelsDropdown.open && target instanceof Node && !self.m_levelsDropdown.contains(target))
            {
                self.m_levelsDropdown.open = false;
            }
        };

        const chooseNotifiableLevels = function () : void {
            for (let checkbox of self.m_checkboxes)
            {
                checkbox.checked = notifiableLevels.includes(checkbox.value);
            }

            self.updateLevelsButton();
        };

        const chooseAllLevels = function () : void {
            for (let checkbox of self.m_checkboxes)
            {
                checkbox.checked = false;
            }

            self.updateLevelsButton();
        };

        for (let checkbox of this.m_checkboxes)
        {
            checkbox.addEventListener("change", handleLevelChange);
        }

        this.m_notifiableButton.addEventListener("click", chooseNotifiableLevels);
        this.m_allLevelsButton.addEventListener("click", chooseAllLevels);
        this.m_perPage.addEventListener("change", handlePerPageChange);
        this.m_root.addEventListener("click", handleDocumentClick);
    }


    /**
     * Show the chosen levels on the dropdown's button, or "All levels" when none or all of them are chosen, as
     * either shows every level.
     */
    private updateLevelsButton() : void
    {
        const isChecked = function (checkbox : HTMLInputElement) : boolean { return checkbox.checked; };
        const getLabel = function (checkbox : HTMLInputElement) : string { return checkbox.value; };
        let chosen = this.m_checkboxes.filter(isChecked);
        let isEveryLevel = (chosen.length === 0 || chosen.length === this.m_checkboxes.length);
        this.m_levelsButton.textContent = isEveryLevel ? "All levels" : chosen.map(getLabel).join(", ");
    }


    /**
     * Find an element by its ID, checking it's of the type the form needs.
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
            throw new Error("The logs page is missing its #" + id + " element.");
        }

        return element;
    }
}
