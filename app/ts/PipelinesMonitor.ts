import { ApiClient, JobAction, PipelineAction, PipelineData, PipelineJobData, PipelinesData } from './ApiClient.js';
import { ApiError } from './ApiError.js';
import { DomPatcher } from './DomPatcher.js';
import { IconName, Icons } from './Icons.js';
import { PageTimeFormat } from './PageTimeFormat.js';


/**
 * What a button acts on, as the first part of its action key.
 */
enum ActionTarget
{
    JOB = "job",
    PIPELINE = "pipeline",
}


/**
 * The Pipelines page's lists, of the pipelines in progress and those that finished recently, each with its jobs grouped
 * by stage, and buttons to cancel, retry and start them, as GitLab's own pipeline pages have. It polls the server's
 * JSON API, and updates the lists in place with each answer (see DomPatcher), changing only what's changed, so they're
 * always up to date without the page being reloaded, and without losing what the mouse is over, or which button has
 * focus.
 *
 * The server answers from its cache, which its workers keep up to date from GitLab, so the lists show straight away.
 * While the page is polling, the workers sync every few seconds, and the status says when GitLab was last asked.
 *
 * It waits for each check to finish before waiting for the next, so checks never pile up, and it stops checking while
 * the tab is hidden, as nobody's looking (which lets the workers sync less often), checking again as soon as it's
 * shown. After a button is used, or the window of finished pipelines is changed, it checks straight away.
 */
export class PipelinesMonitor
{
    // A stage's status when its jobs all passed, but one that's allowed to fail failed, as GitLab shows with a warning.
    private static readonly STAGE_WARNING = "warning";

    // How long to wait after one check finishes before starting the next. A check only reads the server's cache.
    private static readonly POLL_INTERVAL_MILLISECONDS = 3000;

    private readonly m_root : Document;
    private readonly m_container : HTMLElement;
    private readonly m_windowChoices : Array<HTMLInputElement>;
    private readonly m_live : HTMLElement;
    private readonly m_status : HTMLElement;
    private readonly m_errorAlert : HTMLElement;
    private readonly m_actionResult : HTMLElement;
    private readonly m_inProgressList : HTMLElement;
    private readonly m_inProgressCount : HTMLElement;
    private readonly m_inProgressEmpty : HTMLElement;
    private readonly m_finishedList : HTMLElement;
    private readonly m_finishedCount : HTMLElement;
    private readonly m_finishedEmpty : HTMLElement;
    private readonly m_finishedLimit : HTMLElement;
    private readonly m_timeFormat : Intl.DateTimeFormat;

    // The buttons whose action is being sent, by createActionKey(), which stay disabled across redraws until it's done.
    private readonly m_busyActionKeys : Set<string> = new Set();

    private m_isChecking : boolean = false;
    private m_isCheckWanted : boolean = false;
    private m_timerId : number | null = null;
    private m_lastData : PipelinesData | null = null;
    private m_isFailing : boolean = false;

    // The menu that's open (a stage's jobs, or a pipeline's manual jobs or artefacts), which stays open across the
    // updates, until it's closed by clicking elsewhere, or pressing Escape.
    private m_openMenuKey : string | null = null;


    /**
     * @param root - the document the page's markup is in.
     *
     * @throws Error - if any of the elements the page needs is missing, naming it (or the time window's choices are),
     * or the #pipelines element doesn't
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
        this.m_windowChoices = Array.from(root.querySelectorAll<HTMLInputElement>('input[name="pipelines-window"]'));
        this.m_live = find(root, "pipelines-live", HTMLElement);
        this.m_status = find(root, "pipelines-status", HTMLElement);
        this.m_errorAlert = find(root, "pipelines-error", HTMLElement);
        this.m_actionResult = find(root, "pipelines-action-result", HTMLElement);
        this.m_inProgressList = find(root, "pipelines-in-progress", HTMLElement);
        this.m_inProgressCount = find(root, "pipelines-in-progress-count", HTMLElement);
        this.m_inProgressEmpty = find(root, "pipelines-in-progress-empty", HTMLElement);
        this.m_finishedList = find(root, "pipelines-finished", HTMLElement);
        this.m_finishedCount = find(root, "pipelines-finished-count", HTMLElement);
        this.m_finishedEmpty = find(root, "pipelines-finished-empty", HTMLElement);
        this.m_finishedLimit = find(root, "pipelines-finished-limit", HTMLElement);
        this.m_timeFormat = PageTimeFormat.create(this.m_container);

        if (this.m_windowChoices.length === 0)
        {
            throw new Error("The pipelines page is missing its choices of how far back to show finished pipelines.");
        }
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
        const handleKeyDown = function (event : KeyboardEvent) : void { self.handleKeyDown(event); };
        this.m_root.addEventListener("visibilitychange", handleVisibilityChange);
        for (let choice of this.m_windowChoices)
        {
            choice.addEventListener("change", handleWindowChange);
        }

        // On the whole document, so a click anywhere else closes the open menu.
        this.m_root.addEventListener("click", handleClick);
        this.m_root.addEventListener("keydown", handleKeyDown);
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
     * Fetch the pipelines and redraw the lists, then wait to check again. When a check fails, the lists keep
     * showing what the last one found, and the status says when that was.
     */
    private async check() : Promise<void>
    {
        this.m_isChecking = true;
        this.m_isCheckWanted = false;
        this.m_timerId = null;

        try
        {
            let data = await ApiClient.fetchPipelines(this.readWindowMinutes());
            this.m_lastData = data;
            this.m_isFailing = false;
            this.showSyncError(data);
            this.render();
        }
        catch (error)
        {
            let reason = PipelinesMonitor.describeError(error).replace(/[.!]*$/, "");
            this.m_isFailing = true;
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
     * Handle a click anywhere on the page: send the action of a button that was clicked (then check straight away to
     * show what it did), open or close a menu whose button was clicked, or close the open menu when anything else
     * outside it was.
     */
    private handleClick(event : MouseEvent) : void
    {
        let target = (event.target instanceof Element) ? event.target : null;
        let actionButton = target?.closest("button[data-action-key]") ?? null;
        let menuButton = target?.closest("button[data-menu-key]") ?? null;
        let isInMenu = ((target?.closest(".menu") ?? null) !== null);

        if (actionButton instanceof HTMLButtonElement && actionButton.dataset.actionKey !== undefined)
        {
            this.m_openMenuKey = null;
            void this.runAction(actionButton.dataset.actionKey);
        }
        else if (menuButton instanceof HTMLButtonElement && menuButton.dataset.menuKey !== undefined)
        {
            let menuKey = menuButton.dataset.menuKey;
            this.m_openMenuKey = (this.m_openMenuKey === menuKey) ? null : menuKey;
            this.render();
        }
        else if (this.m_openMenuKey !== null && !isInMenu)
        {
            this.m_openMenuKey = null;
            this.render();
        }
    }


    /**
     * Close the open menu when Escape is pressed.
     */
    private handleKeyDown(event : KeyboardEvent) : void
    {
        if (event.key === "Escape" && this.m_openMenuKey !== null)
        {
            this.m_openMenuKey = null;
            this.render();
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
            this.renderList(this.m_inProgressList, data.in_progress, data.checked_at);
            this.renderList(this.m_finishedList, data.finished, data.checked_at);
            this.m_inProgressCount.textContent = String(data.in_progress.length);
            this.m_finishedCount.textContent = String(data.finished.length + data.num_finished_not_shown);
            // Before the first sync, the lists are empty because nothing has been fetched yet, which the status says.
            let hasSynced = (data.sync.last_succeeded_at !== null);
            this.m_inProgressEmpty.hidden = (data.in_progress.length > 0 || !hasSynced);
            this.m_finishedEmpty.hidden = (data.finished.length > 0 || !hasSynced);
            this.m_finishedLimit.hidden = (data.num_finished_not_shown === 0);

            this.m_finishedLimit.textContent =
                "Only the newest " + data.finished.length + " are shown, as "
                + PipelinesMonitor.describeCount(data.num_finished_not_shown, "more has", "more have")
                + " finished. Choose a shorter time to see fewer.";
        }
    }


    /**
     * Update a list in place to show the pipelines: each pipeline's element is kept (matched by its ID), and only its
     * text and attributes that changed are updated.
     */
    private renderList(list : HTMLElement, pipelines : Array<PipelineData>, checkedAt : number) : void
    {
        let elements : Array<Node> = [];

        for (let pipeline of pipelines)
        {
            elements.push(this.createPipeline(pipeline, checkedAt));
        }

        DomPatcher.patchChildren(list, elements);
    }


    /**
     * How far back to show finished pipelines from, in minutes, from the chosen button.
     */
    private readWindowMinutes() : number
    {
        const isChecked = function (choice : HTMLInputElement) : boolean { return choice.checked; };
        let chosen = this.m_windowChoices.find(isChecked) ?? this.m_windowChoices[0];
        return Number(chosen.value);
    }


    /**
     * Say whether the page is live, paused or failing, and when it last checked.
     */
    private updateStatus() : void
    {
        let text = "Loading...";
        let isFailing = this.m_isFailing;

        if (this.m_lastData !== null)
        {
            let sync = this.m_lastData.sync;
            let projectsText = PipelinesMonitor.describeCount(this.m_lastData.num_projects, "project", "projects");
            let syncedText = "Not fetched from GitLab yet";
            isFailing = (isFailing || sync.error !== null);

            if (sync.last_succeeded_at !== null)
            {
                syncedText = "updated from GitLab at " + this.formatTime(sync.last_succeeded_at);
            }

            if (this.m_isFailing)
            {
                text = "Couldn't check the server. " + PipelinesMonitor.capitalise(syncedText);
            }
            else if (this.m_root.hidden)
            {
                text = "Paused while hidden. " + PipelinesMonitor.capitalise(syncedText);
            }
            else if (sync.last_succeeded_at === null && sync.error === null)
            {
                text = "Fetching the pipelines from GitLab for the first time, which can take a minute...";
            }
            else
            {
                text = "Live: " + projectsText + ", " + syncedText;
            }
        }

        this.m_live.classList.toggle("is-paused", this.m_root.hidden);
        this.m_live.classList.toggle("is-failing", isFailing);
        this.m_status.textContent = text;
    }


    /**
     * Say that the server couldn't sync from GitLab, if it couldn't, in which case the lists are what it last fetched.
     */
    private showSyncError(data : PipelinesData) : void
    {
        if (data.sync.error === null)
        {
            this.hideError();
        }
        else
        {
            let reason = data.sync.error.replace(/[.!]*$/, "");
            let shown = "nothing yet";

            if (data.sync.last_succeeded_at !== null)
            {
                shown = "what it last gave, at " + this.formatTime(data.sync.last_succeeded_at);
            }

            this.showError("Couldn't get the latest from GitLab: " + reason + ". Showing " + shown + ".");
        }
    }


    /**
     * A pipeline's row, laid out as GitLab's list of pipelines: its status, the pipeline itself, who started it, a
     * circle for each stage, and its buttons on the right.
     *
     * @param pipeline - the pipeline to show.
     *
     * @param checkedAt - when the server checked, which the durations are measured to, rather than this computer's
     * clock, which may not agree with the server's.
     */
    private createPipeline(pipeline : PipelineData, checkedAt : number) : HTMLElement
    {
        let row = document.createElement("div");
        row.className = "pipeline-row";
        row.dataset.key = String(pipeline.id);
        row.setAttribute("role", "row");

        row.append(
            this.createStatusCell(pipeline, checkedAt),
            PipelinesMonitor.createPipelineCell(pipeline),
            PipelinesMonitor.createUserCell(pipeline),
            this.createStagesCell(pipeline),
            this.createActionsCell(pipeline)
        );

        return row;
    }


    /**
     * The status column: the status's badge, how long the pipeline took (or has been running), and when it finished
     * (or was created).
     */
    private createStatusCell(pipeline : PipelineData, checkedAt : number) : HTMLElement
    {
        let cell = PipelinesMonitor.createCell("pipeline-cell-status");
        let badge = document.createElement("span");
        let label = (pipeline.status === "manual") ? "Blocked" : Icons.getStatusLabel(pipeline.status, false);
        badge.className = "badge pipeline-badge " + Icons.getStatusTone(pipeline.status, false);
        badge.append(Icons.createStatus(pipeline.status, false), PipelinesMonitor.createText(label));
        cell.append(badge);

        if (pipeline.started_at !== null)
        {
            let endedAt = pipeline.finished_at ?? checkedAt;
            let duration = PipelinesMonitor.formatClockDuration(endedAt - pipeline.started_at);
            let durationLine = PipelinesMonitor.createIconText(IconName.CLOCK, duration);
            durationLine.title = (pipeline.finished_at === null) ? "Running for" : "Duration";
            cell.append(durationLine);
        }

        let happenedAt = pipeline.finished_at ?? pipeline.created_at;
        let ago = PipelinesMonitor.describeAgo(checkedAt - happenedAt);
        let agoLine = PipelinesMonitor.createIconText(IconName.CALENDAR, ago);
        let happened = (pipeline.finished_at === null) ? "Created at " : "Finished at ";
        agoLine.title = happened + this.formatTime(happenedAt);
        cell.append(agoLine);
        return cell;
    }


    /**
     * The pipeline column: its project, its number, its commit's title, and its branch (or tag) and commit.
     */
    private static createPipelineCell(pipeline : PipelineData) : HTMLElement
    {
        let cell = PipelinesMonitor.createCell("pipeline-cell-pipeline");
        let commitUrl = pipeline.project.web_url + "/-/commit/" + pipeline.sha;

        let project = PipelinesMonitor.createLink(pipeline.project.name, pipeline.project.web_url);
        project.classList.add("pipeline-project");
        let number = PipelinesMonitor.createLink("#" + pipeline.id, pipeline.web_url);
        number.classList.add("pipeline-number");
        cell.append(project, number);

        if (pipeline.commit_title !== "")
        {
            let title = PipelinesMonitor.createLink(pipeline.commit_title, commitUrl);
            title.classList.add("pipeline-commit");
            cell.append(title);
        }

        let chips = document.createElement("div");
        chips.className = "pipeline-chips";
        let sha = PipelinesMonitor.createLink(pipeline.sha.substring(0, 8), commitUrl);
        sha.prepend(Icons.create(IconName.COMMIT));
        sha.classList.add("chip");
        chips.append(PipelinesMonitor.createChip(IconName.BRANCH, pipeline.ref), sha);

        if (pipeline.source !== "")
        {
            let source = PipelinesMonitor.createText(pipeline.source.replace(/_/g, " "));
            source.className = "badge tone-info";
            chips.append(source);
        }

        cell.append(chips);
        return cell;
    }


    /**
     * The "created by" column: the initials and name of whoever started the pipeline, if GitLab says.
     */
    private static createUserCell(pipeline : PipelineData) : HTMLElement
    {
        let cell = PipelinesMonitor.createCell("pipeline-cell-user");

        if (pipeline.user === null)
        {
            let unknown = PipelinesMonitor.createText("Unknown");
            unknown.className = "muted";
            cell.append(unknown);
        }
        else
        {
            let initials = pipeline.user.name.split(/\s+/).map(PipelinesMonitor.getInitial).join("").substring(0, 2);
            let avatar = PipelinesMonitor.createText(initials.toUpperCase());
            avatar.className = "avatar";
            avatar.title = pipeline.user.name + " (" + pipeline.user.username + ")";
            let name = PipelinesMonitor.createText(pipeline.user.name);
            name.className = "pipeline-user-name";
            cell.append(avatar, name);
        }

        return cell;
    }


    /**
     * The stages column: a circle for each stage, in its status, which opens a list of the stage's jobs when clicked,
     * each with its own status and buttons.
     */
    private createStagesCell(pipeline : PipelineData) : HTMLElement
    {
        let cell = PipelinesMonitor.createCell("pipeline-cell-stages");
        let graph = document.createElement("div");
        graph.className = "stage-graph";
        let jobsByStage = new Map<string, Array<PipelineJobData>>();

        // The jobs are in the order they were created, which follows the stages.
        for (let job of pipeline.jobs)
        {
            let stageJobs = jobsByStage.get(job.stage) ?? [];
            stageJobs.push(job);
            jobsByStage.set(job.stage, stageJobs);
        }

        for (let [stageName, stageJobs] of Array.from(jobsByStage.entries()))
        {
            let status = PipelinesMonitor.getStageStatus(stageJobs);
            let isWarning = (status === PipelinesMonitor.STAGE_WARNING);
            let iconStatus = isWarning ? "failed" : status;
            let menuKey = "stage/" + pipeline.id + "/" + stageName;
            let label = stageName + ": " + Icons.getStatusLabel(iconStatus, isWarning).toLowerCase();
            let button = this.createMenuButton(menuKey, label, "stage-button");
            button.append(Icons.createStatus(iconStatus, isWarning));
            let items : Array<HTMLElement> = [];

            for (let job of stageJobs)
            {
                items.push(this.createStageJob(job, pipeline.project.id));
            }

            graph.append(this.createMenuAnchor(stageName, button, this.createMenu(menuKey, stageName, items, false)));
        }

        cell.append(graph);
        return cell;
    }


    /**
     * A job in a stage's list: its status, its name (linking to its page in GitLab), and its button.
     */
    private createStageJob(job : PipelineJobData, projectId : number) : HTMLElement
    {
        let item = document.createElement("div");
        item.className = "menu-job";
        item.dataset.key = String(job.id);
        let name = PipelinesMonitor.createLink(job.name, job.web_url);
        name.classList.add("menu-job-name");
        name.title = job.name + ": " + Icons.getStatusLabel(job.status, job.allow_failure).toLowerCase();
        item.append(Icons.createStatus(job.status, job.allow_failure), name);

        if (job.can_cancel)
        {
            let key = PipelinesMonitor.createActionKey(ActionTarget.JOB, JobAction.CANCEL, projectId, job.id);
            item.append(this.createIconButton(IconName.CANCEL, "Cancel " + job.name, key, "btn-round"));
        }

        if (job.can_play)
        {
            let key = PipelinesMonitor.createActionKey(ActionTarget.JOB, JobAction.PLAY, projectId, job.id);
            item.append(this.createIconButton(IconName.PLAY, "Run " + job.name, key, "btn-round"));
        }

        if (job.can_retry)
        {
            let key = PipelinesMonitor.createActionKey(ActionTarget.JOB, JobAction.RETRY, projectId, job.id);
            item.append(this.createIconButton(IconName.RETRY, "Retry " + job.name, key, "btn-round"));
        }

        return item;
    }


    /**
     * The actions column, on the right: a menu of the manual jobs to run, the buttons to retry the failed jobs and to
     * cancel the pipeline, and a menu of the artefacts to download, as GitLab has.
     */
    private createActionsCell(pipeline : PipelineData) : HTMLElement
    {
        let cell = PipelinesMonitor.createCell("pipeline-cell-actions");
        let group = document.createElement("div");
        group.className = "btn-group";
        let projectId = pipeline.project.id;
        let manualItems : Array<HTMLElement> = [];
        let artefactItems : Array<HTMLElement> = [];

        for (let job of pipeline.jobs)
        {
            if (job.can_play)
            {
                let key = PipelinesMonitor.createActionKey(ActionTarget.JOB, JobAction.PLAY, projectId, job.id);
                let item = this.createIconButton(IconName.PLAY, "Run " + job.name, key, "menu-item");
                item.append(PipelinesMonitor.createText(job.name));
                manualItems.push(item);
            }

            if (job.artifacts_download_url !== null)
            {
                let size = (job.artifacts_size === null) ? "" : PipelinesMonitor.formatSize(job.artifacts_size);
                let sizeText = (size === "") ? "" : " (" + size + ")";
                let link = PipelinesMonitor.createLink(job.name + sizeText, job.artifacts_download_url);
                link.classList.add("menu-item");
                link.dataset.key = "artefacts/" + job.id;
                link.prepend(Icons.create(IconName.DOWNLOAD));
                link.title = "Download " + job.name + "'s artefacts from GitLab, which you need to be signed in to";
                artefactItems.push(link);
            }
        }

        if (manualItems.length > 0)
        {
            let menuKey = "manual/" + pipeline.id;
            let button = this.createMenuButton(menuKey, "Run a manual job", "btn btn-icon");
            button.append(Icons.create(IconName.PLAY), Icons.create(IconName.CHEVRON_DOWN));
            let menu = this.createMenu(menuKey, "Manual jobs", manualItems, true);
            group.append(this.createMenuAnchor("manual", button, menu));
        }

        if (pipeline.can_retry)
        {
            let key = PipelinesMonitor.createPipelineActionKey(PipelineAction.RETRY, pipeline);
            let label = "Retry the failed and cancelled jobs";
            group.append(this.createIconButton(IconName.RETRY, label, key, "btn btn-icon"));
        }

        if (pipeline.can_cancel)
        {
            let key = PipelinesMonitor.createPipelineActionKey(PipelineAction.CANCEL, pipeline);
            group.append(this.createIconButton(IconName.CANCEL, "Cancel the pipeline", key, "btn btn-icon"));
        }

        if (artefactItems.length > 0)
        {
            let menuKey = "artefacts/" + pipeline.id;
            let button = this.createMenuButton(menuKey, "Download artefacts", "btn btn-icon");
            button.append(Icons.create(IconName.DOWNLOAD), Icons.create(IconName.CHEVRON_DOWN));
            let menu = this.createMenu(menuKey, "Download artefacts", artefactItems, true);
            group.append(this.createMenuAnchor("artefacts", button, menu));
        }

        cell.append(group);
        return cell;
    }


    /**
     * A button that sends an action, showing only its icon, with its label as its tooltip. While its action is being
     * sent, it's disabled, and its icon spins.
     *
     * @param icon - its icon.
     * @param label - what it does, e.g. "Retry build".
     * @param actionKey - its action, from createActionKey().
     * @param className - its classes, e.g. "btn btn-icon".
     */
    private createIconButton(
        icon : IconName,
        label : string,
        actionKey : string,
        className : string
    ) : HTMLButtonElement
    {
        let isBusy = this.m_busyActionKeys.has(actionKey);
        let button = document.createElement("button");
        button.type = "button";
        button.className = className + (isBusy ? " is-busy" : "");
        button.dataset.actionKey = actionKey;
        button.dataset.key = actionKey;
        button.disabled = isBusy;
        button.title = label;
        button.setAttribute("aria-label", label);
        button.append(Icons.create(icon));
        return button;
    }


    /**
     * A button that opens (or closes) a menu, which stays open across the page's updates until it's closed.
     */
    private createMenuButton(menuKey : string, label : string, className : string) : HTMLButtonElement
    {
        let isOpen = (this.m_openMenuKey === menuKey);
        let button = document.createElement("button");
        button.type = "button";
        button.className = className + (isOpen ? " is-open" : "");
        button.dataset.menuKey = menuKey;
        button.title = label;
        button.setAttribute("aria-label", label);
        button.setAttribute("aria-haspopup", "true");
        button.setAttribute("aria-expanded", isOpen ? "true" : "false");
        return button;
    }


    /**
     * A menu, which is shown while it's the open one.
     *
     * @param menuKey - which menu it is, as its button says.
     * @param title - its heading.
     * @param items - its items.
     * @param alignEnd - whether to line it up with its button's right edge (for a button on the right of the page).
     */
    private createMenu(menuKey : string, title : string, items : Array<HTMLElement>, alignEnd : boolean) : HTMLElement
    {
        let menu = document.createElement("div");
        menu.className = "menu" + (alignEnd ? " menu-end" : "");
        menu.hidden = (this.m_openMenuKey !== menuKey);
        let heading = PipelinesMonitor.createText(title);
        heading.className = "menu-title";
        menu.append(heading, ...items);
        return menu;
    }


    /**
     * The element that holds a menu's button and the menu itself, which the menu is positioned against.
     */
    private createMenuAnchor(key : string, button : HTMLButtonElement, menu : HTMLElement) : HTMLElement
    {
        let anchor = document.createElement("div");
        anchor.className = "menu-anchor";
        anchor.dataset.key = key;
        anchor.append(button, menu);
        return anchor;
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
     * A stage's status, from its jobs', as GitLab works it out: it's running while any job is running, then waiting
     * while any is waiting, failed if any failed (other than those allowed to), waiting for someone while any manual
     * job is, and so on, and passed once they've all passed or been skipped (with a warning if any that were allowed
     * to fail did).
     *
     * @returns a status, as GitLab gives them (e.g. "running"), or STAGE_WARNING.
     */
    private static getStageStatus(jobs : Array<PipelineJobData>) : string
    {
        let statuses = new Set<string>();

        for (let job of jobs)
        {
            statuses.add((job.status === "failed" && job.allow_failure) ? PipelinesMonitor.STAGE_WARNING : job.status);
        }

        let inOrder = [
            "running",
            "canceling",
            "pending",
            "preparing",
            "waiting_for_resource",
            "failed",
            "manual",
            "scheduled",
            "canceled",
            "created",
        ];

        const isInStage = function (status : string) : boolean { return statuses.has(status); };
        let status = inOrder.find(isInStage) ?? "success";

        if (status === "success" && statuses.has(PipelinesMonitor.STAGE_WARNING))
        {
            status = PipelinesMonitor.STAGE_WARNING;
        }
        else if (status === "success" && statuses.size === 1 && statuses.has("skipped"))
        {
            status = "skipped";
        }

        return status;
    }


    /**
     * Describe a number of seconds as a clock, as GitLab does, e.g. "00:04:12".
     */
    private static formatClockDuration(totalSeconds : number) : string
    {
        let seconds = Math.max(Math.floor(totalSeconds), 0);
        const pad = function (value : number) : string { return String(value).padStart(2, "0"); };
        return pad(Math.floor(seconds / 3600)) + ":" + pad(Math.floor((seconds % 3600) / 60)) + ":" + pad(seconds % 60);
    }


    /**
     * Describe how long ago something was, e.g. "just now", "5 minutes ago" or "3 hours ago".
     */
    private static describeAgo(totalSeconds : number) : string
    {
        let seconds = Math.max(Math.floor(totalSeconds), 0);
        let description = "just now";

        let units : Array<[number, string]> = [
            [86400, "day"],
            [3600, "hour"],
            [60, "minute"],
        ];

        const fits = function (unit : [number, string]) : boolean { return seconds >= unit[0]; };
        let unit = units.find(fits);

        if (unit !== undefined)
        {
            let count = Math.floor(seconds / unit[0]);
            description = PipelinesMonitor.describeCount(count, unit[1], unit[1] + "s") + " ago";
        }
        else if (seconds >= 10)
        {
            description = seconds + " seconds ago";
        }

        return description;
    }


    /**
     * A small line of text with an icon in front, e.g. the clock and duration under a pipeline's status.
     */
    private static createIconText(icon : IconName, text : string) : HTMLElement
    {
        let line = document.createElement("div");
        line.className = "icon-text";
        line.append(Icons.create(icon), PipelinesMonitor.createText(text));
        return line;
    }


    /**
     * A grey chip with an icon, e.g. a pipeline's branch.
     */
    private static createChip(icon : IconName, text : string) : HTMLElement
    {
        let chip = document.createElement("span");
        chip.className = "chip";
        chip.title = text;
        chip.append(Icons.create(icon), PipelinesMonitor.createText(text));
        return chip;
    }


    private static createCell(className : string) : HTMLElement
    {
        let cell = document.createElement("div");
        cell.className = "pipeline-cell " + className;
        cell.setAttribute("role", "cell");
        return cell;
    }


    private static getInitial(word : string) : string
    {
        return word.charAt(0);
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


    private static createText(text : string) : HTMLElement
    {
        let element = document.createElement("span");
        element.textContent = text;
        return element;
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


    private static capitalise(text : string) : string
    {
        return text.charAt(0).toUpperCase() + text.substring(1);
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
