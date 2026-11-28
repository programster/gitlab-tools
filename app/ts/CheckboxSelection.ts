/**
 * Selecting rows of a table with checkboxes, made quick for many at once: tick one box, then hold Shift and tick
 * another, and every row shown between them is ticked (or unticked) too; or tick the header's box to select every row
 * shown. Each row's checkbox has a data-select-key attribute, which the selection is kept by, so it survives the rows
 * being drawn again (e.g. after an update from the server).
 *
 * Only rows that are shown can be selected: a row that's hidden (e.g. by a filter) or removed is unselected by
 * refresh(), so an action never includes a row that isn't on screen.
 */
export class CheckboxSelection
{
    private readonly m_container : HTMLElement;
    private readonly m_selectAll : HTMLInputElement;
    private readonly m_onChange : () => void;
    private readonly m_selectedKeys : Set<string> = new Set();
    private m_lastClickedKey : string | null = null;


    /**
     * @param container - the element the rows are in, e.g. the table's body.
     * @param selectAll - the header's checkbox, which selects (or unselects) every row shown.
     * @param onChange - called whenever the selection changes, e.g. to update a summary and buttons.
     */
    public constructor(container : HTMLElement, selectAll : HTMLInputElement, onChange : () => void)
    {
        const self = this;
        this.m_container = container;
        this.m_selectAll = selectAll;
        this.m_onChange = onChange;

        const handleClick = function (event : MouseEvent) : void { self.handleClick(event); };
        const handleSelectAllChange = function () : void { self.setAllShown(self.m_selectAll.checked); };
        this.m_container.addEventListener("click", handleClick);
        this.m_selectAll.addEventListener("change", handleSelectAllChange);
    }


    /**
     * The keys of the selected rows, in the order they're shown.
     */
    public getSelectedKeys() : Array<string>
    {
        const self = this;
        const isSelected = function (key : string) : boolean { return self.m_selectedKeys.has(key); };
        return this.getShownKeys().filter(isSelected);
    }


    /**
     * Unselect every row, e.g. after an action on them, so it can't be repeated by mistake.
     */
    public clear() : void
    {
        this.m_selectedKeys.clear();
        this.m_lastClickedKey = null;
        this.refresh();
    }


    /**
     * Bring the checkboxes in line with the selection, after the rows were drawn again, or shown or hidden: unselect
     * any that are no longer shown, tick the boxes of those that are selected, and update the header's box (ticked
     * when every row shown is selected, and part-ticked when only some are).
     */
    public refresh() : void
    {
        let shownKeys = new Set(this.getShownKeys());

        for (let key of Array.from(this.m_selectedKeys))
        {
            if (!shownKeys.has(key))
            {
                this.m_selectedKeys.delete(key);
            }
        }

        for (let checkbox of this.getCheckboxes())
        {
            checkbox.checked = this.m_selectedKeys.has(checkbox.dataset.selectKey ?? "");
        }

        let numSelected = this.m_selectedKeys.size;
        this.m_selectAll.checked = (shownKeys.size > 0 && numSelected === shownKeys.size);
        this.m_selectAll.indeterminate = (numSelected > 0 && numSelected < shownKeys.size);
        this.m_selectAll.disabled = (shownKeys.size === 0);
        this.m_onChange();
    }


    /**
     * Select (or unselect) a row's box that was clicked, and, with Shift held, every row shown between it and the
     * last box clicked, to match it.
     */
    private handleClick(event : MouseEvent) : void
    {
        let target = event.target;

        if (target instanceof HTMLInputElement && target.dataset.selectKey !== undefined)
        {
            let key = target.dataset.selectKey;
            let shownKeys = this.getShownKeys();
            let keysToSet = [key];

            if (event.shiftKey && this.m_lastClickedKey !== null && shownKeys.includes(this.m_lastClickedKey))
            {
                let from = shownKeys.indexOf(this.m_lastClickedKey);
                let to = shownKeys.indexOf(key);
                keysToSet = shownKeys.slice(Math.min(from, to), Math.max(from, to) + 1);
            }

            for (let keyToSet of keysToSet)
            {
                this.setSelected(keyToSet, target.checked);
            }

            this.m_lastClickedKey = key;
            this.refresh();
        }
    }


    private setAllShown(isSelected : boolean) : void
    {
        for (let key of this.getShownKeys())
        {
            this.setSelected(key, isSelected);
        }

        this.refresh();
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
     * The keys of the rows that are shown (not hidden), in order.
     */
    private getShownKeys() : Array<string>
    {
        let keys : Array<string> = [];

        for (let checkbox of this.getCheckboxes())
        {
            let row = checkbox.closest("tr");
            let isShown = (row === null || !row.hidden);

            if (isShown && checkbox.dataset.selectKey !== undefined)
            {
                keys.push(checkbox.dataset.selectKey);
            }
        }

        return keys;
    }


    private getCheckboxes() : Array<HTMLInputElement>
    {
        return Array.from(this.m_container.querySelectorAll<HTMLInputElement>("input[type=checkbox][data-select-key]"));
    }
}
