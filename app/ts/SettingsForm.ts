import { ApiClient, ConnectionTestResult, SettingsData } from './ApiClient.js';
import { ApiError } from './ApiError.js';


/**
 * The Settings page's form: testing the GitLab connection details, and saving the settings.
 *
 * On the first set up, the second step (this site's address) and saving stay locked until the connection has been
 * tested successfully, and lock again if the connection details are changed afterwards. Saving always tests the
 * connection again on the server, which refuses settings that don't work.
 */
export class SettingsForm
{
    // How long to show "saved" on the first set up, before going to the home page.
    private static readonly REDIRECT_DELAY_MS = 1500;

    private readonly m_isFirstSetUp : boolean;
    private readonly m_gitlabUrl : HTMLInputElement;
    private readonly m_accessToken : HTMLInputElement;
    private readonly m_allowPlainHttp : HTMLInputElement;
    private readonly m_createTokenLink : HTMLAnchorElement;
    private readonly m_testButton : HTMLButtonElement;
    private readonly m_testResult : HTMLElement;
    private readonly m_siteStep : HTMLFieldSetElement;
    private readonly m_publicUrl : HTMLInputElement;
    private readonly m_saveButton : HTMLButtonElement;
    private readonly m_status : HTMLElement;


    /**
     * @param root - the page's document.
     * @throws Error - if any of the elements the form needs is missing, naming it.
     */
    public constructor(root : Document)
    {
        const find = SettingsForm.findElement;
        let container = find(root, "settings", HTMLElement);
        this.m_isFirstSetUp = (container.dataset.firstSetUp === "true");
        this.m_gitlabUrl = find(root, "settings-gitlab-url", HTMLInputElement);
        this.m_accessToken = find(root, "settings-access-token", HTMLInputElement);
        this.m_allowPlainHttp = find(root, "settings-allow-plain-http", HTMLInputElement);
        this.m_createTokenLink = find(root, "settings-create-token-link", HTMLAnchorElement);
        this.m_testButton = find(root, "settings-test", HTMLButtonElement);
        this.m_testResult = find(root, "settings-test-result", HTMLElement);
        this.m_siteStep = find(root, "settings-site-step", HTMLFieldSetElement);
        this.m_publicUrl = find(root, "settings-public-url", HTMLInputElement);
        this.m_saveButton = find(root, "settings-save", HTMLButtonElement);
        this.m_status = find(root, "settings-status", HTMLElement);
        this.m_siteStep.disabled = this.m_isFirstSetUp;
        this.updateCreateTokenLink();
        this.addEventListeners();
    }


    private addEventListeners() : void
    {
        const self = this;
        const handleTestClick = function () : void { void self.testConnection(); };
        const handleSaveClick = function () : void { void self.save(); };

        const handleConnectionChange = function () : void {
            self.updateCreateTokenLink();

            // Changed details need testing again before the first set up can carry on.
            if (self.m_isFirstSetUp)
            {
                self.m_siteStep.disabled = true;
            }
        };

        this.m_gitlabUrl.addEventListener("input", handleConnectionChange);
        this.m_accessToken.addEventListener("input", handleConnectionChange);
        this.m_allowPlainHttp.addEventListener("change", handleConnectionChange);
        this.m_testButton.addEventListener("click", handleTestClick);
        this.m_saveButton.addEventListener("click", handleSaveClick);
    }


    private async testConnection() : Promise<void>
    {
        this.m_testButton.disabled = true;
        this.m_status.hidden = true;
        this.showMessage(this.m_testResult, "alert alert-secondary", "Testing the connection...", []);

        try
        {
            let result = await ApiClient.testConnection(this.readSettings());
            this.showTestResult(result);
            this.m_siteStep.disabled = false;
        }
        catch (error)
        {
            this.showMessage(this.m_testResult, "alert alert-danger", SettingsForm.describeError(error), []);
        }

        this.m_testButton.disabled = false;
    }


    private async save() : Promise<void>
    {
        this.m_saveButton.disabled = true;
        this.showMessage(this.m_status, "alert alert-secondary", "Testing the connection, and saving...", []);

        try
        {
            let settings = this.readSettings();
            settings.public_url = this.m_publicUrl.value;
            let result = await ApiClient.saveSettings(settings);
            this.showTestResult(result);
            this.m_accessToken.value = "";
            this.m_accessToken.placeholder = "Saved. Leave empty to keep it.";

            if (this.m_isFirstSetUp)
            {
                this.showMessage(this.m_status, "alert alert-success", "Saved. Taking you to the home page...", []);
                const goHome = function () : void { window.location.assign("/"); };
                window.setTimeout(goHome, SettingsForm.REDIRECT_DELAY_MS);
            }
            else
            {
                this.showMessage(this.m_status, "alert alert-success", result.message ?? "Saved.", []);
                this.m_saveButton.disabled = false;
            }
        }
        catch (error)
        {
            this.showMessage(this.m_status, "alert alert-danger", SettingsForm.describeError(error), []);
            this.m_saveButton.disabled = false;
        }
    }


    private readSettings() : SettingsData
    {
        return {
            gitlab_url: this.m_gitlabUrl.value,
            access_token: this.m_accessToken.value,
            allow_plain_http: this.m_allowPlainHttp.checked,
        };
    }


    /**
     * Describe who the token belongs to, and its scopes and expiry, with any warnings.
     */
    private showTestResult(result : ConnectionTestResult) : void
    {
        let admin = result.user.is_admin ? ", an administrator" : "";
        let message = "Connected as " + result.user.name + " (@" + result.user.username + admin + ").";

        if (result.token !== null)
        {
            let expiry = (result.token.expires_at === null)
                ? "never expires"
                : "expires on " + SettingsForm.formatDate(result.token.expires_at);

            message +=
                " The token \"" + result.token.name + "\" has the scopes " + result.token.scopes.join(", ")
                + ", and " + expiry + ".";
        }

        let className = (result.warnings.length > 0) ? "alert alert-warning" : "alert alert-success";
        this.showMessage(this.m_testResult, className, message, result.warnings);
    }


    /**
     * Show a message, with an optional list of details, set as text, so none of it can be read as markup.
     */
    private showMessage(element : HTMLElement, className : string, message : string, details : Array<string>) : void
    {
        let paragraph = document.createElement("p");
        paragraph.className = "mb-0";
        paragraph.textContent = message;
        element.replaceChildren(paragraph);

        if (details.length > 0)
        {
            let list = document.createElement("ul");
            list.className = "mb-0 mt-2";

            for (let detail of details)
            {
                let item = document.createElement("li");
                item.textContent = detail;
                list.append(item);
            }

            element.append(list);
        }

        element.className = className;
        element.hidden = false;
    }


    /**
     * Link to the page in the GitLab entered that creates an access token, with its name and the api scope filled in.
     * The link is only shown for an http:// or https:// address.
     */
    private updateCreateTokenLink() : void
    {
        let isValid = false;

        try
        {
            let url = new URL(this.m_gitlabUrl.value.trim().replace(/\/+$/, ""));
            isValid = (url.protocol === "https:" || url.protocol === "http:");

            if (isValid)
            {
                let path = url.pathname.replace(/\/+$/, "") + "/-/user_settings/personal_access_tokens";
                this.m_createTokenLink.href = url.origin + path + "?name=Gitlab%20Tools&scopes=api";
            }
        }
        catch (error)
        {
            isValid = false;
        }

        this.m_createTokenLink.hidden = !isValid;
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
            throw new Error("The settings page is missing its #" + id + " element.");
        }

        return element;
    }


    private static formatDate(timestamp : number) : string
    {
        let options : Intl.DateTimeFormatOptions = { day: "numeric", month: "short", year: "numeric", timeZone: "UTC" };
        return new Date(timestamp * 1000).toLocaleDateString("en-GB", options);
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
