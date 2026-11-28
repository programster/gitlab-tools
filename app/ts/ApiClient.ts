import { ApiError } from './ApiError.js';


/**
 * How a sync of the cache from GitLab is getting on, as the server gives it: whether one is running (and how far
 * through it is, if it says), when the last one finished (whether or not it worked), when the last one that worked
 * finished, and what went wrong in the last one, if anything. Before the first sync has worked, last_succeeded_at is
 * null, and the cache may be empty.
 */
export interface SyncStatusData
{
    is_running : boolean,
    num_done : number | null,
    num_total : number | null,
    last_finished_at : number | null,
    last_succeeded_at : number | null,
    error : string | null
}


/**
 * A project that has registry images, as the server gives it.
 */
export interface RegistryProjectData
{
    id : number,
    name : string,
    web_url : string
}


/**
 * A registry image (a tag), as the server gives it. GitLab doesn't always know when an image was built, its size or
 * its digest (e.g. for a multi-architecture image), so those can be null.
 */
export interface RegistryImageData
{
    project_id : number,
    repository_id : number,
    repository_path : string,
    tag_name : string,
    location : string,
    digest : string | null,
    created_at : number | null,
    total_size : number | null
}


/**
 * Which image to delete.
 */
export interface RegistryImageReference
{
    project_id : number,
    repository_id : number,
    tag_name : string
}


/**
 * The result of deleting one image. An image that had already been deleted counts as deleted.
 */
export interface RegistryImageDeletionResult extends RegistryImageReference
{
    deleted : boolean,
    message : string
}


/**
 * Every cached registry image, the projects they're in, and how up to date the cache is.
 */
export interface RegistryImagesData
{
    projects : Array<RegistryProjectData>,
    images : Array<RegistryImageData>,
    sync : SyncStatusData
}


/**
 * GitLab connection details to test, or settings to save. An empty access_token keeps the saved one, which the server
 * only allows while gitlab_url is the address it was saved for.
 */
export interface SettingsData
{
    gitlab_url : string,
    access_token : string,
    allow_plain_http : boolean,
    public_url ?: string
}


/**
 * What a connection test found: who the token belongs to, the token's own details (if GitLab gives them), and
 * anything that'll stop part of the site working.
 */
export interface ConnectionTestResult
{
    user : { username : string, name : string, is_admin : boolean },
    token : { name : string, scopes : Array<string>, expires_at : number | null } | null,
    warnings : Array<string>,
    message ?: string
}


/**
 * What can be done to a job, as the last part of its endpoint's path, as JobAction is on the server.
 */
export enum JobAction
{
    CANCEL = "cancel",
    RETRY = "retry",
    PLAY = "play",
}


/**
 * What can be done to a pipeline, as the last part of its endpoint's path, as PipelineAction is on the server.
 */
export enum PipelineAction
{
    CANCEL = "cancel",
    RETRY = "retry",
}


/**
 * A pipeline's job, as the server gives it. A job that hasn't started (or finished) has no start (or finish) time,
 * and one without artifacts has no download address or size. The can_ fields say which of the actions GitLab allows
 * in its status.
 */
export interface PipelineJobData
{
    id : number,
    name : string,
    stage : string,
    status : string,
    allow_failure : boolean,
    started_at : number | null,
    finished_at : number | null,
    web_url : string,
    artifacts_download_url : string | null,
    artifacts_size : number | null,
    can_cancel : boolean,
    can_retry : boolean,
    can_play : boolean
}


/**
 * A pipeline, with its jobs, as the server gives it. Its start time is when its first job started, or null if none
 * has yet, its finish time is when its last job finished (only once it has finished), and its user is who started its
 * first job, if GitLab says.
 */
export interface PipelineData
{
    id : number,
    iid : number,
    project : { id : number, name : string, web_url : string },
    ref : string,
    sha : string,
    commit_title : string,
    status : string,
    source : string,
    created_at : number,
    started_at : number | null,
    finished_at : number | null,
    web_url : string,
    user : { username : string, name : string } | null,
    can_cancel : boolean,
    can_retry : boolean,
    jobs : Array<PipelineJobData>
}


/**
 * Every project's pipelines that are in progress, and those that finished recently (up to a limit), newest first, as
 * they were when the server checked.
 */
export interface PipelinesData
{
    checked_at : number,
    num_projects : number,
    finished_within_minutes : number,
    sync : SyncStatusData,
    in_progress : Array<PipelineData>,
    finished : Array<PipelineData>,
    num_finished_not_shown : number
}


/**
 * The project an export is of: its name and page in GitLab, or just its ID if it isn't known (e.g. it was deleted).
 */
export interface ExportProjectData
{
    id : number,
    name : string,
    web_url : string | null
}


/**
 * A project export saved here, as the server gives it.
 */
export interface ExportData
{
    file_name : string,
    project : ExportProjectData,
    saved_at : number,
    size : number,
    download_url : string
}


/**
 * A project export waiting to be asked for, and when it will be, at the earliest.
 */
export interface QueuedExportData
{
    project : ExportProjectData,
    available_at : number
}


/**
 * The saved exports, newest first, and those waiting to be asked for, soonest first.
 */
export interface ExportsData
{
    checked_at : number,
    exports : Array<ExportData>,
    queued : Array<QueuedExportData>
}


/**
 * The result of deleting one export. An export that had already been deleted counts as deleted.
 */
export interface ExportDeletionResult
{
    file_name : string,
    deleted : boolean,
    message : string
}


/**
 * A CI/CD variable's type: an environment variable, or a file.
 */
export enum VariableType
{
    ENV_VAR = "env_var",
    FILE = "file",
}


/**
 * Whether a CI/CD variable's value is shown, masked in job logs, or masked and never shown again.
 */
export enum VariableVisibility
{
    VISIBLE = "visible",
    MASKED = "masked",
    MASKED_AND_HIDDEN = "masked_and_hidden",
}


/**
 * Which CI/CD variable: one is identified by its key and environment scope together.
 */
export interface VariableReference
{
    key : string,
    environment_scope : string
}


/**
 * A CI/CD variable's settings, without its value, as the server lists them.
 */
export interface VariableData extends VariableReference
{
    type : VariableType,
    visibility : VariableVisibility,
    protected : boolean,
    expand : boolean,
    description : string
}


/**
 * A CI/CD variable's settings and value. The value is null for a hidden variable, as GitLab never gives it, and in a
 * change, null keeps the variable's value.
 */
export interface VariableWithValueData extends VariableData
{
    value : string | null
}


interface ActionResultResponse
{
    message : string
}


interface VariablesResponse
{
    variables : Array<VariableData>
}


interface VariableResponse
{
    variable : VariableWithValueData
}


interface ExportDeletionResultsResponse
{
    results : Array<ExportDeletionResult>
}


interface SyncRequestResponse
{
    sync : SyncStatusData
}


interface DeletionResultsResponse
{
    results : Array<RegistryImageDeletionResult>
}


interface ErrorResponse
{
    error ?: {
        message ?: string,
        code ?: number
    }
}


/**
 * The site's API endpoints, which all send and receive JSON.
 */
export class ApiClient
{
    /**
     * Fetch every cached registry image, with the projects they're in, and how up to date the cache is.
     */
    public static async fetchRegistryImages() : Promise<RegistryImagesData>
    {
        return <RegistryImagesData> await ApiClient.sendRequest("GET", "/api/registry/images", null);
    }


    /**
     * Ask for the registry images to be synced from GitLab now, and get how the sync is getting on.
     */
    public static async requestRegistrySync() : Promise<SyncStatusData>
    {
        let responseData = <SyncRequestResponse> await ApiClient.sendRequest("POST", "/api/registry/sync", {});
        return responseData.sync;
    }


    /**
     * Delete registry images, and get the result of each.
     * @param images - the images to delete, at most 100.
     */
    public static async deleteRegistryImages(
        images : Array<RegistryImageReference>
    ) : Promise<Array<RegistryImageDeletionResult>>
    {
        let body = { images: images };
        let url = "/api/registry/images/delete";
        let responseData = <DeletionResultsResponse> await ApiClient.sendRequest("POST", url, body);
        return responseData.results;
    }


    /**
     * Fetch every project's pipelines that are in progress, and those that finished recently.
     * @param finishedWithinMinutes - how far back to include finished pipelines from, e.g. 60.
     */
    public static async fetchPipelines(finishedWithinMinutes : number) : Promise<PipelinesData>
    {
        let url = "/api/pipelines?finished_within_minutes=" + encodeURIComponent(String(finishedWithinMinutes));
        return <PipelinesData> await ApiClient.sendRequest("GET", url, null);
    }


    /**
     * Cancel, retry or start a job.
     * @returns - a message saying what was done, e.g. "Cancelled the build job."
     */
    public static async runJobAction(projectId : number, jobId : number, action : JobAction) : Promise<string>
    {
        let url = "/api/projects/" + encodeURIComponent(String(projectId)) + "/jobs/"
            + encodeURIComponent(String(jobId)) + "/" + action;

        let responseData = <ActionResultResponse> await ApiClient.sendRequest("POST", url, {});
        return responseData.message;
    }


    /**
     * Cancel or retry a pipeline.
     * @returns - a message saying what was done, e.g. "Cancelled pipeline #12."
     */
    public static async runPipelineAction(
        projectId : number,
        pipelineId : number,
        action : PipelineAction
    ) : Promise<string>
    {
        let url = "/api/projects/" + encodeURIComponent(String(projectId)) + "/pipelines/"
            + encodeURIComponent(String(pipelineId)) + "/" + action;

        let responseData = <ActionResultResponse> await ApiClient.sendRequest("POST", url, {});
        return responseData.message;
    }


    /**
     * Ask GitLab to export a project.
     * @param url - the project's export endpoint, e.g. "/api/projects/5/export".
     * @returns - a message saying what GitLab is doing, and where the export will be saved.
     */
    public static async requestExport(url : string) : Promise<string>
    {
        let responseData = <ActionResultResponse> await ApiClient.sendRequest("POST", url, {});
        return responseData.message;
    }


    /**
     * Queue exports of several projects, which the server asks GitLab for one at a time.
     * @param projectIds - the projects' IDs.
     * @returns - a message saying how many were queued, and how long they'll take.
     */
    public static async requestExports(projectIds : Array<number>) : Promise<string>
    {
        let body = { project_ids: projectIds };
        let responseData = <ActionResultResponse> await ApiClient.sendRequest("POST", "/api/projects/export", body);
        return responseData.message;
    }


    /**
     * Fetch the saved exports, and those waiting to be asked for.
     */
    public static async fetchExports() : Promise<ExportsData>
    {
        return <ExportsData> await ApiClient.sendRequest("GET", "/api/exports", null);
    }


    /**
     * Delete exports, and get the result of each.
     * @param fileNames - the exports' file names, at most 1,000.
     */
    public static async deleteExports(fileNames : Array<string>) : Promise<Array<ExportDeletionResult>>
    {
        let body = { file_names: fileNames };
        let url = "/api/exports/delete";
        let responseData = <ExportDeletionResultsResponse> await ApiClient.sendRequest("POST", url, body);
        return responseData.results;
    }


    /**
     * Fetch a project's CI/CD variables, without their values.
     */
    public static async fetchVariables(projectId : number) : Promise<Array<VariableData>>
    {
        let url = ApiClient.createVariablesUrl(projectId);
        let responseData = <VariablesResponse> await ApiClient.sendRequest("GET", url, null);
        return responseData.variables;
    }


    /**
     * Fetch one CI/CD variable, with its value (null if it's hidden).
     */
    public static async readVariable(projectId : number, variable : VariableReference) : Promise<VariableWithValueData>
    {
        let url = ApiClient.createVariablesUrl(projectId) + "/read";
        let body = { key: variable.key, environment_scope: variable.environment_scope };
        let responseData = <VariableResponse> await ApiClient.sendRequest("POST", url, body);
        return responseData.variable;
    }


    /**
     * Add a CI/CD variable (e.g. a clone of another), which the server refuses if one with its key and environment
     * already exists.
     *
     * @returns - a message saying what was added.
     */
    public static async createVariable(projectId : number, variable : VariableWithValueData) : Promise<string>
    {
        let url = ApiClient.createVariablesUrl(projectId);
        let responseData = <ActionResultResponse> await ApiClient.sendRequest("POST", url, { variable: variable });
        return responseData.message;
    }


    /**
     * Change a CI/CD variable, including its key or environment.
     * @param original - the variable, by the key and environment it has now.
     * @param variable - its new settings. A null value keeps its value.
     * @returns - a message saying what was saved.
     */
    public static async updateVariable(
        projectId : number,
        original : VariableReference,
        variable : VariableWithValueData
    ) : Promise<string>
    {
        let url = ApiClient.createVariablesUrl(projectId) + "/update";
        let originalReference = { key: original.key, environment_scope: original.environment_scope };
        let body = { original: originalReference, variable: variable };
        let responseData = <ActionResultResponse> await ApiClient.sendRequest("POST", url, body);
        return responseData.message;
    }


    /**
     * Delete a CI/CD variable.
     * @returns - a message saying what was deleted.
     */
    public static async deleteVariable(projectId : number, variable : VariableReference) : Promise<string>
    {
        let url = ApiClient.createVariablesUrl(projectId) + "/delete";
        let body = { key: variable.key, environment_scope: variable.environment_scope };
        let responseData = <ActionResultResponse> await ApiClient.sendRequest("POST", url, body);
        return responseData.message;
    }


    /**
     * Test GitLab connection details, without saving them.
     */
    public static async testConnection(settings : SettingsData) : Promise<ConnectionTestResult>
    {
        return <ConnectionTestResult> await ApiClient.sendRequest("POST", "/api/settings/test", settings);
    }


    /**
     * Test the settings, and save them if they work.
     */
    public static async saveSettings(settings : SettingsData) : Promise<ConnectionTestResult>
    {
        return <ConnectionTestResult> await ApiClient.sendRequest("POST", "/api/settings", settings);
    }


    /**
     * Send a request, with its body encoded as JSON (or none), and return the decoded JSON response.
     * @throws ApiError - if the server responds with an error.
     */
    private static createVariablesUrl(projectId : number) : string
    {
        return "/api/projects/" + encodeURIComponent(String(projectId)) + "/variables";
    }


    private static async sendRequest(method : string, url : string, body : object | null) : Promise<unknown>
    {
        let requestInit : RequestInit = {
            method: method,
            headers: { "Content-Type": "application/json", "Accept": "application/json" },
            credentials: "same-origin",
        };

        if (body !== null)
        {
            requestInit.body = JSON.stringify(body);
        }

        let response = await fetch(url, requestInit);
        let responseText = await response.text();

        // Only signing in responds with a 401: the session has ended, so sign in again, then come back to this page.
        if (response.status === 401)
        {
            let returnTo = window.location.pathname + window.location.search;
            window.location.assign("/sign-in?return=" + encodeURIComponent(returnTo));
        }

        if (!response.ok)
        {
            throw ApiClient.createErrorFromResponse(response.status, responseText);
        }

        let responseData : unknown = JSON.parse(responseText);
        return responseData;
    }


    /**
     * Create the error for an error response. Its body should be JSON, but may not be, e.g. when a proxy in front
     * of the site responds instead, in which case the error has a generic message.
     */
    private static createErrorFromResponse(httpStatus : number, responseText : string) : ApiError
    {
        let responseData : ErrorResponse = {};

        try
        {
            responseData = <ErrorResponse> JSON.parse(responseText);
        }
        catch (e)
        {
            console.warn("The error response from the server wasn't JSON: ", responseText);
        }

        let message = responseData.error?.message ?? "Whoops! something went wrong";
        let errorCode = responseData.error?.code ?? -1;
        return new ApiError(message, httpStatus, errorCode);
    }
}
