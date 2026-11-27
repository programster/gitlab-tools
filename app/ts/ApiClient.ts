import { ApiError } from './ApiError.js';


/**
 * A project that can have registry images, as the server gives it.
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
    in_progress : Array<PipelineData>,
    finished : Array<PipelineData>,
    num_finished_not_shown : number
}


interface ActionResultResponse
{
    message : string
}


interface RegistryProjectsResponse
{
    projects : Array<RegistryProjectData>
}


interface RegistryImagesResponse
{
    images : Array<RegistryImageData>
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
     * Fetch the projects that can have registry images, by name.
     */
    public static async fetchRegistryProjects() : Promise<Array<RegistryProjectData>>
    {
        let url = "/api/registry/projects";
        let responseData = <RegistryProjectsResponse> await ApiClient.sendRequest("GET", url, null);
        return responseData.projects;
    }


    /**
     * Fetch a project's registry images, with their details.
     * @param projectId - the project's ID.
     */
    public static async fetchRegistryImages(projectId : number) : Promise<Array<RegistryImageData>>
    {
        let url = "/api/registry/projects/" + encodeURIComponent(String(projectId)) + "/images";
        let responseData = <RegistryImagesResponse> await ApiClient.sendRequest("GET", url, null);
        return responseData.images;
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
