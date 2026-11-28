import { ApiClient } from './ApiClient.js';
import { ApiError } from './ApiError.js';


/**
 * A project page's Export button, which asks GitLab to export the project, by sending a POST to the endpoint in its
 * data-export-url, after asking to confirm with its data-confirm question, and says what GitLab is doing.
 */
export class ExportButton
{
    private readonly m_button : HTMLButtonElement;
    private readonly m_result : HTMLElement;
    private readonly m_url : string;
    private readonly m_question : string;


    /**
     * @param button - the Export button.
     *
     * @param result - where to say what happened.
     *
     * @throws Error - if the button has no data-export-url or data-confirm, as it must never export without asking
     * first.
     */
    public constructor(button : HTMLButtonElement, result : HTMLElement)
    {
        if (button.dataset.exportUrl === undefined || button.dataset.confirm === undefined)
        {
            throw new Error("The Export button is missing its data-export-url or data-confirm.");
        }

        const self = this;
        const handleClick = function () : void { void self.requestExport(); };
        this.m_button = button;
        this.m_result = result;
        this.m_url = button.dataset.exportUrl;
        this.m_question = button.dataset.confirm;
        this.m_button.addEventListener("click", handleClick);
    }


    private async requestExport() : Promise<void>
    {
        if (window.confirm(this.m_question))
        {
            let label = this.m_button.textContent;
            this.m_button.disabled = true;
            this.m_button.textContent = "Asking GitLab...";

            try
            {
                this.showMessage("alert alert-success", await ApiClient.requestExport(this.m_url));
            }
            catch (error)
            {
                let reason = (error instanceof ApiError || error instanceof Error) ? error.message : "";
                this.showMessage("alert alert-danger", "Couldn't ask GitLab for the export: " + reason);
            }

            this.m_button.disabled = false;
            this.m_button.textContent = label;
        }
    }


    /**
     * Show a message, set as text, so none of it can be read as markup.
     */
    private showMessage(className : string, message : string) : void
    {
        let paragraph = document.createElement("p");
        paragraph.textContent = message;
        this.m_result.replaceChildren(paragraph);
        this.m_result.className = className;
        this.m_result.hidden = false;
    }
}
