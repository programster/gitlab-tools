import { ApiClient, JobAction, PipelineAction, PipelineData, PipelineJobData, PipelinesData } from './ApiClient.js';
import { ApiError } from './ApiError.js';


/**
 * What a button acts on, as the first part of its action key.
 */
enum ActionTarget
{
    JOB = "job",
    PIPELINE = "pipeline",
}


/**
 * The Pipelines page's tables, of the pipelines in progress and those that finished recently, with buttons to cancel,
 * retry and start their jobs, as GitLab's own pipeline pages have. It polls the server, and redraws the tables with
 * each answer, so they're always up to date without the page being reloaded.
 *
 * It waits for each check to finish before waiting for the next, so a slow GitLab never has checks piling up, and it
 * stops checking while the tab is hidden, as nobody's looking, checking again as soon as it's shown. After a button
 * is used, or the window of finished pipelines is changed, it checks straight away.
 */
export class PipelinesMonitor
{
    // How long to wait after one check finishes before starting the next.
    private static readonly POLL_INTERVAL_MILLISECONDS = 10000;

    private readonly m_root : Document;
    private readonly m_container : HTMLElement;
    private readonly m_windowSelect : HTMLSelectElement;
    private readonly m_status : HTMLElement;
    private readonly m_errorAlert : HTMLElement;
    private readonly m_actionResult : HTMLElement;
    private readonly m_inProgressRows : HTMLTableSectionElement;
    private readonly m_inProgressEmpty : HTMLElement;
    private readonly m_finishedRows : HTMLTableSectionElement;
    private readonly m_finishedEmpty : HTMLElement;
    private readonly m_finishedLimit : HTMLElement;
    private readonly m_timeFormat : Intl.DateTimeFormat;

    // The buttons whose action is being sent, by createActionKey(), which stay disabled across redraws until it's done.
    private readonly m_busyActionKeys : Set<string> = new Set();

    private m_isChecking : boolean = false;
    private m_isCheckWanted : boolean = false;
    private m_timerId : number | null = null;
    private m_lastData : PipelinesData | null = null;


    /**
     * @param root - the document the page's markup is in.
     *
     * @throws Error - if any of the elements the page needs is missing, naming it, or the #pipelines element doesn't
     * say which time zone to show the times in (in its data-time-zone attribute, which the server sets from
     * TimeDisplay::TIME_ZONE).
     *
     * @throws RangeError - if that time zone isn't one the browser knows.
     */
    public constructor(root : Document)
    {
        const find = PipelinesMonitor.findElement;
        this.m_root = root;
        this.m_container = find(root, "pipelines", HTMLElement);
        this.m_windowSelect = find(root, "pipelines-window", HTMLSelectElement);
        this.m_status = find(root, "pipelines-status", HTMLElement);
        this.m_errorAlert = find(root, "pipelines-error", HTMLElement);
        this.m_actionResult = find(root, "pipelines-action-result", HTMLElement);
        this.m_inProgressRows = find(root, "pipelines-in-progress-rows", HTMLTableSectionElement);
        this.m_inProgressEmpty = find(root, "pipelines-in-progress-empty", HTMLElement);
        this.m_finishedRows = find(root, "pipelines-finished-rows", HTMLTableSectionElement);
        this.m_finishedEmpty = find(root, "pipelines-finished-empty", HTMLElement);
        this.m_finishedLimit = find(root, "pipelines-finished-limit", HTMLElement);
        this.m_timeFormat = PipelinesMonitor.createTimeFormat(this.m_container);
    }


    /**
     * Check for the pipelines now, and keep checking.
     */
    public start() : void
    {
        const self = this;
        const handleVisibilityChange = function () : void { self.handleVisibilityChange(); };
        const handleWindowChange = function () : void { self.checkNow(); };
        const handleClick = function (event : MouseEvent) : void { self.handleClick(event); };
        this.m_root.addEventListener("visibilitychange", handleVisibilityChange);
        this.m_windowSelect.addEventListener("change", handleWindowChange);
        this.m_container.addEventListener("click", handleClick);
        void this.check();
    }


    private handleVisibilityChange() : void
    {
        if (this.m_root.hidden)
        {
            this.cancelNextCheck();
            this.updateStatus();
        }
        else
        {
            this.checkNow();
        }
    }


    /**
     * Check straight away, or as soon as the check that's running finishes, as it may have started before whatever
     * made this one wanted.
     */
    private checkNow() : void
    {
        if (this.m_isChecking)
        {
            this.m_isCheckWanted = true;
        }
        else
        {
            this.cancelNextCheck();
            void this.check();
        }
    }


    /**
     * Fetch the pipelines and redraw the tables, then wait to check again. When a check fails, the tables keep
     * showing what the last one found, and the status says when that was.
     */
    private async check() : Promise<void>
    {
        this.m_isChecking = true;
        this.m_isCheckWanted = false;
        this.m_timerId = null;

        try
        {
            let data = await ApiClient.fetchPipelines(Number(this.m_windowSelect.value));
            this.m_lastData = data;
            this.hideError();
            this.render();
        }
        catch (error)
        {
            let reason = PipelinesMonitor.describeError(error).replace(/[.!]*$/, "");
            this.showError("Couldn't check the pipelines: " + reason + ". It'll try again in a moment.");
        }

        this.m_isChecking = false;
        this.updateStatus();

        if (this.m_isCheckWanted)
        {
            void this.check();
        }
        else
        {
            this.scheduleNextCheck();
        }
    }


    private scheduleNextCheck() : void
    {
        const self = this;
        const handleTimer = function () : void { void self.check(); };

        if (!this.m_root.hidden && this.m_timerId === null)
        {
            this.m_timerId = window.setTimeout(handleTimer, PipelinesMonitor.POLL_INTERVAL_MILLISECONDS);
        }
    }


    private cancelNextCheck() : void
    {
        if (this.m_timerId !== null)
        {
            window.clearTimeout(this.m_timerId);
            this.m_timerId = null;
        }
    }


    /**
     * Send the action of a button that was clicked, if one was, then check straight away to show what it did.
     */
    private handleClick(event : MouseEvent) : void
    {
        let target = event.target;
        let button = (target instanceof Element) ? target.closest("button[data-action-key]") : null;

        if (button instanceof HTMLButtonElement && button.dataset.actionKey !== undefined)
        {
            void this.runAction(button.dataset.actionKey);
        }
    }


    /**
     * @param actionKey - the button's action, from createActionKey(), e.g. "job/cancel/3/501".
     */
    private async runAction(actionKey : string) : Promise<void>
    {
        let [target, action, projectId, targetId] = actionKey.split("/");

        if (!this.m_busyActionKeys.has(actionKey))
        {
            this.m_busyActionKeys.add(actionKey);
            this.render();

            try
            {
                let message = "";

                if (target === ActionTarget.JOB)
                {
                    let jobAction = PipelinesMonitor.readEnumValue(JobAction, action);
                    message = await ApiClient.runJobAction(Number(projectId), Number(targetId), jobAction);
                }
                else
                {
                    let pipelineAction = PipelinesMonitor.readEnumValue(PipelineAction, action);
                    message = await ApiClient.runPipelineAction(Number(projectId), Number(targetId), pipelineAction);
                }

                this.showActionResult(message, true);
            }
            catch (error)
            {
                this.showActionResult("GitLab refused: " + PipelinesMonitor.describeError(error), false);
            }

            this.m_busyActionKeys.delete(actionKey);
            this.render();
            this.checkNow();
        }
    }


    private render() : void
    {
        if (this.m_lastData !== null)
        {
            let data = this.m_lastData;
            this.renderRows(this.m_inProgressRows, data.in_progress, data.checked_at);
            this.renderRows(this.m_finishedRows, data.finished, data.checked_at);
            this.m_inProgressEmpty.hidden = (data.in_progress.length > 0);
            this.m_finishedEmpty.hidden = (data.finished.length > 0);
            this.m_finishedLimit.hidden = (data.num_finished_not_shown === 0);

            this.m_finishedLimit.textContent =
                "Only the newest " + data.finished.length + " are shown, as "
                + PipelinesMonitor.describeCount(data.num_finished_not_shown, "more has", "more have")
                + " finished. Choose a shorter time to see fewer.";
        }
    }


    private renderRows(rows : HTMLTableSectionElement, pipelines : Array<PipelineData>, checkedAt : number) : void
    {
        let newRows : Array<HTMLTableRowElement> = [];

        for (let pipeline of pipelines)
        {
            newRows.push(this.createRow(pipeline, checkedAt));
        }

        rows.replaceChildren(...newRows);
    }


    /**
     * Say how many pipelines there are, and when they were last checked.
     */
    private updateStatus() : void
    {
        let text = "Checking the projects...";
        let intervalSeconds = PipelinesMonitor.POLL_INTERVAL_MILLISECONDS / 1000;

        if (this.m_lastData !== null)
        {
            const describeCount = PipelinesMonitor.describeCount;
            let data = this.m_lastData;
            let inProgressText = describeCount(data.in_progress.length, "pipeline", "pipelines") + " in progress";
            let projectsText = describeCount(data.num_projects, "project", "projects");
            text = inProgressText + " in " + projectsText + ", as of " + this.formatTime(data.checked_at) + ". ";

            if (this.m_root.hidden)
            {
                text += "Paused while this tab is hidden.";
            }
            else
            {
                text += "Checking again every " + intervalSeconds + " seconds.";
            }
        }

        this.m_status.textContent = text;
    }


    /**
     * @param pipeline - the pipeline to show.
     * @param checkedAt - when the server checked, which the durations are measured to, rather than this computer's
     * clock, which may not agree with the server's.
     */
    private createRow(pipeline : PipelineData, checkedAt : number) : HTMLTableRowElement
    {
        const create = PipelinesMonitor.createCell;
        let row = document.createElement("tr");

        let projectCell = create("");
        projectCell.append(PipelinesMonitor.createLink(pipeline.project.name, pipeline.project.web_url));

        let pipelineCell = create("");
        pipelineCell.append(PipelinesMonitor.createLink("#" + pipeline.iid, pipeline.web_url));
        pipelineCell.append(PipelinesMonitor.createSmallText(pipeline.sha.substring(0, 8)));
        let pipelineButtons = document.createElement("div");
        pipelineButtons.className = "d-flex flex-wrap gap-1 mt-1";

        if (pipeline.can_cancel)
        {
            let key = PipelinesMonitor.createPipelineActionKey(PipelineAction.CANCEL, pipeline);
            pipelineButtons.append(this.createActionButton("Cancel pipeline", "Cancelling...", key));
        }

        if (pipeline.can_retry)
        {
            let key = PipelinesMonitor.createPipelineActionKey(PipelineAction.RETRY, pipeline);
            pipelineButtons.append(this.createActionButton("Retry failed jobs", "Retrying...", key));
        }

        pipelineCell.append(pipelineButtons);

        let refCell = create("");
        let refCode = document.createElement("code");
        refCode.textContent = pipeline.ref;
        refCell.append(refCode);

        let statusCell = create("");
        statusCell.append(PipelinesMonitor.createStatusBadge(pipeline.status, false));
        statusCell.append(PipelinesMonitor.createSmallText(PipelinesMonitor.describeProgress(pipeline, checkedAt)));

        let jobsCell = create("");
        let jobsList = document.createElement("ul");
        jobsList.className = "list-unstyled mb-0";

        for (let job of pipeline.jobs)
        {
            jobsList.append(this.createJobItem(job, pipeline.project.id));
        }

        jobsCell.append(jobsList);

        let userCell = create((pipeline.user === null) ? "Unknown" : pipeline.user.name);

        if (pipeline.source !== "")
        {
            userCell.append(PipelinesMonitor.createSmallText("via " + pipeline.source.replace(/_/g, " ")));
        }

        let createdCell = create(PipelinesMonitor.describeDuration(checkedAt - pipeline.created_at) + " ago");
        createdCell.title = this.formatTime(pipeline.created_at);

        row.append(projectCell, pipelineCell, refCell, statusCell, jobsCell, userCell, createdCell);
        return row;
    }


    /**
     * A job's line in its pipeline's list: its status, its name (linking to its page in GitLab), and its buttons.
     */
    private createJobItem(job : PipelineJobData, projectId : number) : HTMLLIElement
    {
        let item = document.createElement("li");
        item.className = "d-flex flex-wrap align-items-center gap-1 mb-1";
        let badge = PipelinesMonitor.createStatusBadge(job.status, job.allow_failure);
        let link = PipelinesMonitor.createLink(job.name, job.web_url);
        link.title = "Stage: " + job.stage;
        item.append(badge, link);

        if (job.can_cancel)
        {
            let key = PipelinesMonitor.createActionKey(ActionTarget.JOB, JobAction.CANCEL, projectId, job.id);
            item.append(this.createActionButton("Cancel", "Cancelling...", key));
        }

        if (job.can_play)
        {
            let key = PipelinesMonitor.createActionKey(ActionTarget.JOB, JobAction.PLAY, projectId, job.id);
            item.append(this.createActionButton("Run", "Starting...", key));
        }

        if (job.can_retry)
        {
            let key = PipelinesMonitor.createActionKey(ActionTarget.JOB, JobAction.RETRY, projectId, job.id);
            item.append(this.createActionButton("Retry", "Retrying...", key));
        }

        if (job.artifacts_download_url !== null)
        {
            item.append(PipelinesMonitor.createArtifactsLink(job.artifacts_download_url, job.artifacts_size));
        }

        return item;
    }


    /**
     * @param label - the button's text, e.g. "Cancel".
     * @param busyLabel - its text while its action is being sent, e.g. "Cancelling...".
     * @param actionKey - its action, from createActionKey().
     */
    private createActionButton(label : string, busyLabel : string, actionKey : string) : HTMLButtonElement
    {
        let isBusy = this.m_busyActionKeys.has(actionKey);
        let button = document.createElement("button");
        button.type = "button";
        button.className = "btn btn-outline-secondary btn-sm py-0 px-1";
        button.dataset.actionKey = actionKey;
        button.disabled = isBusy;
        button.textContent = isBusy ? busyLabel : label;
        return button;
    }


    private showActionResult(message : string, isSuccess : boolean) : void
    {
        this.m_actionResult.className = "alert " + (isSuccess ? "alert-success" : "alert-danger");
        this.m_actionResult.textContent = message;
        this.m_actionResult.hidden = false;
    }


    private showError(message : string) : void
    {
        this.m_errorAlert.textContent = message;
        this.m_errorAlert.hidden = false;
    }


    private hideError() : void
    {
        this.m_errorAlert.hidden = true;
        this.m_errorAlert.textContent = "";
    }


    /**
     * Show a UTC Unix timestamp as a date and time, in the page's time zone, e.g. "27/11/2026, 10:47:38".
     */
    private formatTime(timestamp : number) : string
    {
        return this.m_timeFormat.format(new Date(timestamp * 1000));
    }


    /**
     * Create the format the times are shown in, e.g. "27/11/2026, 10:47:38", in the time zone the container's
     * data-time-zone attribute names.
     *
     * @throws Error - if the container has no data-time-zone attribute.
     * @throws RangeError - if it isn't a time zone the browser knows.
     */
    private static createTimeFormat(container : HTMLElement) : Intl.DateTimeFormat
    {
        let timeZone = container.dataset.timeZone ?? "";

        if (timeZone === "")
        {
            throw new Error("The pipelines page's #" + container.id + " element has no data-time-zone attribute.");
        }

        let options : Intl.DateTimeFormatOptions = { timeZone: timeZone, dateStyle: "short", timeStyle: "medium" };
        return new Intl.DateTimeFormat("en-GB", options);
    }


    /**
     * Identify a button's action, e.g. "job/cancel/3/501", which says everything needed to send it.
     */
    private static createActionKey(
        target : ActionTarget,
        action : JobAction | PipelineAction,
        projectId : number,
        targetId : number
    ) : string
    {
        return target + "/" + action + "/" + projectId + "/" + targetId;
    }


    private static createPipelineActionKey(action : PipelineAction, pipeline : PipelineData) : string
    {
        return PipelinesMonitor.createActionKey(ActionTarget.PIPELINE, action, pipeline.project.id, pipeline.id);
    }


    /**
     * Read one of a string enum's values, e.g. from an action key.
     * @throws Error - if it isn't one of them.
     */
    private static readEnumValue<T extends string>(enumObject : Record<string, T>, value : string) : T
    {
        let values : Array<string> = Object.values(enumObject);

        if (!values.includes(value))
        {
            throw new Error("Unknown action: " + value);
        }

        return <T> value;
    }


    /**
     * Describe how long a pipeline took, has been running, or has been waiting to, e.g. "took 4m 12s", "for 4m 12s",
     * or "waiting 30s".
     */
    private static describeProgress(pipeline : PipelineData, checkedAt : number) : string
    {
        const describeDuration = PipelinesMonitor.describeDuration;
        let description = "waiting " + describeDuration(checkedAt - pipeline.created_at);

        if (pipeline.started_at !== null && pipeline.finished_at !== null)
        {
            description = "took " + describeDuration(pipeline.finished_at - pipeline.started_at);
        }
        else if (pipeline.started_at !== null)
        {
            description = "for " + describeDuration(checkedAt - pipeline.started_at);
        }

        return description;
    }


    /**
     * A link to download a job's artifacts from GitLab, which needs the browser to be signed in to GitLab, as this
     * site never hands out its access token.
     */
    private static createArtifactsLink(url : string, size : number | null) : HTMLElement
    {
        let link = PipelinesMonitor.createLink("Artefacts", url);
        let sizeText = (size === null) ? "" : " (" + PipelinesMonitor.formatSize(size) + ")";
        link.className = "btn btn-outline-secondary btn-sm py-0 px-1";
        link.title = "Download the artefacts" + sizeText + " from GitLab, which you need to be signed in to";
        return link;
    }


    /**
     * @param status - the job's or pipeline's status, e.g. "running".
     *
     * @param allowsFailure - whether it's a job whose failure doesn't fail its pipeline, which GitLab shows as a
     * warning.
     */
    private static createStatusBadge(status : string, allowsFailure : boolean) : HTMLElement
    {
        let badge = document.createElement("span");
        let isWarning = (allowsFailure && status === "failed");
        badge.className = "badge " + (isWarning ? "text-bg-warning" : PipelinesMonitor.getStatusClass(status));
        badge.textContent = status.replace(/_/g, " ") + (isWarning ? " (allowed)" : "");
        return badge;
    }


    private static getStatusClass(status : string) : string
    {
        let statusClasses : Record<string, string> = {
            running: "text-bg-primary",
            pending: "text-bg-warning",
            success: "text-bg-success",
            failed: "text-bg-danger",
            manual: "text-bg-info",
            scheduled: "text-bg-info",
        };

        return statusClasses[status] ?? "text-bg-secondary";
    }


    /**
     * Create a link to a page in GitLab. Only http:// and https:// addresses are linked, so an address in GitLab's
     * response could never run a script (e.g. a javascript: one). Any other is shown as plain text.
     */
    private static createLink(text : string, url : string) : HTMLElement
    {
        let element : HTMLElement = document.createElement("span");

        if (/^https?:\/\//i.test(url))
        {
            let link = document.createElement("a");
            link.href = url;
            link.rel = "noopener noreferrer";
            element = link;
        }

        element.textContent = text;
        return element;
    }


    private static createSmallText(text : string) : HTMLElement
    {
        let element = document.createElement("div");
        element.className = "small text-body-secondary";
        element.textContent = text;
        return element;
    }


    private static createCell(text : string) : HTMLTableCellElement
    {
        let cell = document.createElement("td");
        cell.textContent = text;
        return cell;
    }


    /**
     * Describe a number of seconds, e.g. "45s", "4m 12s", "2h 5m" or "3d 4h".
     */
    private static describeDuration(totalSeconds : number) : string
    {
        let seconds = Math.max(Math.floor(totalSeconds), 0);
        let days = Math.floor(seconds / 86400);
        let hours = Math.floor((seconds % 86400) / 3600);
        let minutes = Math.floor((seconds % 3600) / 60);
        let description = (seconds % 60) + "s";

        if (days > 0)
        {
            description = days + "d " + hours + "h";
        }
        else if (hours > 0)
        {
            description = hours + "h " + minutes + "m";
        }
        else if (minutes > 0)
        {
            description = minutes + "m " + (seconds % 60) + "s";
        }

        return description;
    }


    /**
     * Describe a size in bytes, e.g. "512 B", "1.5 MB".
     */
    private static formatSize(bytes : number) : string
    {
        let units = ["B", "KB", "MB", "GB"];
        let size = bytes;
        let unitIndex = 0;

        while (size >= 1024 && unitIndex < units.length - 1)
        {
            size /= 1024;
            unitIndex++;
        }

        return ((unitIndex === 0) ? String(size) : size.toFixed(1)) + " " + units[unitIndex];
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


    private static findElement<T extends HTMLElement>(
        root : Document,
        id : string,
        type : { new() : T, prototype : T }
    ) : T
    {
        let element = root.getElementById(id);

        if (!(element instanceof type))
        {
            throw new Error("The pipelines page is missing its #" + id + " element.");
        }

        return element;
    }
}
