<?php

/*
 * A client for GitLab's REST API (v4), authenticating with an access token (personal, project or group) in the
 * PRIVATE-TOKEN header, as GitLab recommends, so the token never appears in a URL, where it would end up in logs.
 *
 * Every list is fetched in full, following GitLab's pagination, and every request either succeeds or throws an
 * ExceptionGitlab, so nothing ever silently returns a partial list or a failure value.
 */

namespace Programster\GitlabSdk;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Pool;
use GuzzleHttp\RetryMiddleware;
use Programster\GitlabSdk\Collections\CiVariableCollection;
use Programster\GitlabSdk\Collections\IssueCollection;
use Programster\GitlabSdk\Collections\JobCollection;
use Programster\GitlabSdk\Collections\PipelineCollection;
use Programster\GitlabSdk\Collections\ProjectCollection;
use Programster\GitlabSdk\Collections\RegistryRepositoryCollection;
use Programster\GitlabSdk\Collections\RegistryTagCollection;
use Programster\GitlabSdk\Enums\AccessLevel;
use Programster\GitlabSdk\Enums\CiStatus;
use Programster\GitlabSdk\Enums\IssueStateFilter;
use Programster\GitlabSdk\Enums\TransportSecurity;
use Programster\GitlabSdk\Exceptions\ExceptionGitlab;
use Programster\GitlabSdk\Exceptions\ExceptionGitlabRequestFailed;
use Programster\GitlabSdk\Exceptions\ExceptionInvalidArgument;
use Programster\GitlabSdk\Exceptions\ExceptionUnexpectedResponse;
use Programster\GitlabSdk\Internal\JobAction;
use Programster\GitlabSdk\Internal\PipelineAction;
use Programster\GitlabSdk\Models\AccessToken;
use Programster\GitlabSdk\Models\CiVariable;
use Programster\GitlabSdk\Models\CiVariableReference;
use Programster\GitlabSdk\Models\CiVariableSettings;
use Programster\GitlabSdk\Models\Issue;
use Programster\GitlabSdk\Models\Job;
use Programster\GitlabSdk\Models\JobReference;
use Programster\GitlabSdk\Models\Pipeline;
use Programster\GitlabSdk\Models\PipelineReference;
use Programster\GitlabSdk\Models\Project;
use Programster\GitlabSdk\Models\RegistryRepository;
use Programster\GitlabSdk\Models\RegistryTag;
use Programster\GitlabSdk\Models\RegistryTagReference;
use Programster\GitlabSdk\Models\User;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final readonly class GitlabClient
{
    # The most GitLab gives per page.
    private const int PER_PAGE = 100;

    # How many requests to send at once, when fetching many things, such as each tag's details.
    private const int CONCURRENCY = 10;

    # How many times the default HTTP client retries a GET or DELETE that hit GitLab's rate limit or a gateway error.
    private const int MAX_RETRIES = 3;

    # The longest the default HTTP client waits before a retry, even if GitLab's Retry-After header asks for longer.
    private const int MAX_RETRY_DELAY_SECONDS = 60;

    private string $m_apiUrl;
    private string $m_accessToken;
    private ClientInterface $m_httpClient;


    /**
     * Create a client that sends its requests through an HTTP client of your own, e.g. a fake in tests. To use a
     * sensibly configured Guzzle client, use createUsingAccessToken() instead.
     *
     * @param string $gitlabUrl - the address of the GitLab instance, e.g. "https://gitlab.example.com".
     *
     * @param string $accessToken - a personal, project or group access token. Reading needs the read_api scope, and
     * deleting tags or requesting exports needs the api scope.
     *
     * @param ClientInterface $httpClient - the Guzzle client to send the requests with. Each request sets its own
     * headers, and turns off Guzzle's exceptions for error statuses and its redirects, whatever the client's defaults.
     *
     * @param TransportSecurity $transportSecurity - whether to allow a plain http:// address. Defaults to requiring
     * https://, as every request carries the access token.
     *
     * @throws ExceptionInvalidArgument - if the address isn't a valid GitLab address, or the token is empty.
     */
    public function __construct(
        string $gitlabUrl,
        string $accessToken,
        ClientInterface $httpClient,
        TransportSecurity $transportSecurity = TransportSecurity::REQUIRE_HTTPS
    )
    {
        $this->m_apiUrl = self::createApiUrl($gitlabUrl, $transportSecurity);

        if (trim($accessToken) === "" || preg_match('/\s/', $accessToken) === 1)
        {
            throw new ExceptionInvalidArgument("The GitLab access token must not be empty or contain whitespace.");
        }

        $this->m_accessToken = $accessToken;
        $this->m_httpClient = $httpClient;
    }


    /**
     * Create a client using a Guzzle client set up for GitLab: with timeouts, and retrying GETs and DELETEs that hit
     * GitLab's rate limit (after waiting as long as its Retry-After header asks, up to a minute) or a gateway error.
     *
     * @param string $gitlabUrl - the address of the GitLab instance, e.g. "https://gitlab.example.com".
     *
     * @param string $accessToken - a personal, project or group access token. Reading needs the read_api scope, and
     * deleting tags or requesting exports needs the api scope.
     *
     * @param TransportSecurity $transportSecurity - whether to allow a plain http:// address. Defaults to requiring
     * https://, as every request carries the access token.
     *
     * @return GitlabClient
     *
     * @throws ExceptionInvalidArgument - if the address isn't a valid GitLab address, or the token is empty.
     */
    public static function createUsingAccessToken(
        string $gitlabUrl,
        string $accessToken,
        TransportSecurity $transportSecurity = TransportSecurity::REQUIRE_HTTPS
    ) : self
    {
        $handlerStack = HandlerStack::create();
        $handlerStack->push(Middleware::retry(self::shouldRetry(...), self::getRetryDelay(...)));

        $httpClient = new Client([
            'handler' => $handlerStack,
            'timeout' => 120,
            'connect_timeout' => 10,
        ]);

        return new self($gitlabUrl, $accessToken, $httpClient, $transportSecurity);
    }


    /**
     * Fetch the user the access token belongs to, e.g. to check the token works.
     *
     * @throws ExceptionGitlab - if the request fails (e.g. with a 401 for an expired token), or GitLab's response
     * can't be read.
     */
    public function fetchCurrentUser() : User
    {
        return User::createFromApiObject($this->fetchObject("/user", []));
    }


    /**
     * Fetch the access token's own details: its scopes, and when it expires. This only works for personal, project
     * and group access tokens.
     *
     * @throws ExceptionGitlab - if the request fails (e.g. with a 401 for an expired token), or GitLab's response
     * can't be read.
     */
    public function fetchCurrentAccessToken() : AccessToken
    {
        return AccessToken::createFromApiObject($this->fetchObject("/personal_access_tokens/self", []));
    }


    /**
     * Fetch every project the access token can see, oldest first. For an administrator's token, that's every project
     * on the instance. Otherwise it's every project they're a member of, along with every public and internal one.
     *
     * @throws ExceptionGitlab - if a request fails, or GitLab's response can't be read.
     */
    public function fetchProjects() : ProjectCollection
    {
        $query = ['order_by' => 'id', 'sort' => 'asc', 'pagination' => 'keyset'];
        $createProject = function (\stdClass $data) : Project { return Project::createFromApiObject($data); };
        $projects = array_map($createProject, $this->fetchAllPages("/projects", $query));
        return new ProjectCollection(...$projects);
    }


    /**
     * Fetch the projects the access token's user is a member of, with at least a given role, oldest first. Unlike
     * fetchProjects(), this leaves out the public and internal projects they aren't a member of, even for an
     * administrator.
     *
     * @param AccessLevel $minAccessLevel - the lowest role to include, e.g. AccessLevel::REPORTER for the projects
     * whose pipelines and jobs they can see, even when those are only visible to members.
     *
     * @return ProjectCollection
     *
     * @throws ExceptionGitlab - if a request fails, or GitLab's response can't be read.
     */
    public function fetchMemberProjects(AccessLevel $minAccessLevel) : ProjectCollection
    {
        $query = [
            'order_by' => 'id',
            'sort' => 'asc',
            'pagination' => 'keyset',
            'min_access_level' => (string) $minAccessLevel->value,
        ];

        $createProject = function (\stdClass $data) : Project { return Project::createFromApiObject($data); };
        $projects = array_map($createProject, $this->fetchAllPages("/projects", $query));
        return new ProjectCollection(...$projects);
    }


    /**
     * Fetch a project.
     *
     * @throws ExceptionGitlab - if the request fails (e.g. with a 404 if there's no such project), or GitLab's
     * response can't be read.
     */
    public function fetchProject(int $projectId) : Project
    {
        $data = $this->fetchObject("/projects/{$projectId}", []);
        return Project::createFromApiObject($data);
    }


    /**
     * Fetch the issues of every project the access token can see.
     * @param IssueStateFilter $stateFilter - which issues to fetch, by their state. Defaults to all of them.
     * @return IssueCollection
     * @throws ExceptionGitlab - if a request fails, or GitLab's response can't be read.
     */
    public function fetchIssues(IssueStateFilter $stateFilter = IssueStateFilter::ALL) : IssueCollection
    {
        $query = ['scope' => 'all', 'state' => $stateFilter->value];
        return $this->fetchIssueList("/issues", $query);
    }


    /**
     * Fetch a project's issues.
     *
     * @param int $projectId - the project's ID.
     *
     * @param IssueStateFilter $stateFilter - which issues to fetch, by their state. Defaults to all of them.
     *
     * @return IssueCollection
     *
     * @throws ExceptionGitlab - if a request fails (e.g. with a 404 if there's no such project), or GitLab's
     * response can't be read.
     */
    public function fetchProjectIssues(
        int $projectId,
        IssueStateFilter $stateFilter = IssueStateFilter::ALL
    ) : IssueCollection
    {
        return $this->fetchIssueList("/projects/{$projectId}/issues", ['state' => $stateFilter->value]);
    }


    /**
     * Fetch a project's CI/CD jobs, newest first, with the pipeline each belongs to.
     *
     * @param int $projectId - the project's ID.
     *
     * @param CiStatus ...$statuses - the statuses of the jobs to fetch, e.g. CiStatus::RUNNING. With none, every job
     * is fetched, which for a busy project can be a great many.
     *
     * @return JobCollection
     *
     * @throws ExceptionGitlab - if a request fails (e.g. with a 403 if the token can't see the project's jobs), or
     * GitLab's response can't be read.
     */
    public function fetchProjectJobs(int $projectId, CiStatus ...$statuses) : JobCollection
    {
        return $this->fetchJobsAtPaths(["/projects/{$projectId}/jobs"], self::createJobStatusQuery(...$statuses));
    }


    /**
     * Fetch the CI/CD jobs of several projects, several projects at once, e.g. to see everything that's running.
     * GitLab has no list of every project's jobs (other than for administrators), so this asks each project.
     *
     * @param ProjectCollection $projects - the projects, e.g. from fetchMemberProjects().
     *
     * @param CiStatus ...$statuses - the statuses of the jobs to fetch, e.g. CiStatus::RUNNING. With none, every job
     * is fetched, which can be a great many.
     *
     * @return JobCollection - the jobs, a project at a time, in the projects' order, and newest first within each.
     *
     * @throws ExceptionGitlab - if any project's request fails (e.g. with a 403 if the token can't see its jobs), or
     * GitLab's response can't be read.
     */
    public function fetchJobsOfProjects(ProjectCollection $projects, CiStatus ...$statuses) : JobCollection
    {
        $createPath = function (Project $project) : string { return "/projects/{$project->getId()}/jobs"; };
        $paths = array_map($createPath, $projects->toArray());
        return $this->fetchJobsAtPaths($paths, self::createJobStatusQuery(...$statuses));
    }


    /**
     * Fetch every job of several pipelines, several pipelines at once. A job that's been retried is left out, leaving
     * only its latest attempt, as GitLab's pipeline pages show them.
     *
     * @param PipelineReference ...$pipelines - the pipelines, e.g. from Pipeline::getReference().
     *
     * @return JobCollection - the jobs, a pipeline at a time, in the pipelines' order.
     *
     * @throws ExceptionGitlab - if any pipeline's request fails (e.g. with a 404 if it's been deleted), or GitLab's
     * response can't be read.
     */
    public function fetchJobsOfPipelines(PipelineReference ...$pipelines) : JobCollection
    {
        $createPath = function (PipelineReference $pipeline) : string {
            return "/projects/{$pipeline->getProjectId()}/pipelines/{$pipeline->getPipelineId()}/jobs";
        };

        return $this->fetchJobsAtPaths(array_map($createPath, $pipelines), []);
    }


    /**
     * Fetch the pipelines of several projects that were created or changed (e.g. finished) after a time, several
     * projects at once, e.g. to see what's run recently. A pipeline that's been running or waiting since before then,
     * without changing, is left out, so fetch the active jobs too (with fetchJobsOfProjects()) to find those.
     *
     * @param ProjectCollection $projects - the projects, e.g. from fetchMemberProjects().
     *
     * @param int $updatedAfter - the time, as a UTC Unix timestamp.
     *
     * @return PipelineCollection - the pipelines, a project at a time, in the projects' order, and newest first within
     * each.
     *
     * @throws ExceptionGitlab - if any project's request fails, or GitLab's response can't be read.
     */
    public function fetchPipelinesOfProjects(ProjectCollection $projects, int $updatedAfter) : PipelineCollection
    {
        $createPath = function (Project $project) : string { return "/projects/{$project->getId()}/pipelines"; };
        $paths = array_map($createPath, $projects->toArray());
        $query = ['updated_after' => gmdate('Y-m-d\TH:i:s\Z', $updatedAfter), 'order_by' => 'id', 'sort' => 'desc'];
        $pipelines = [];

        foreach ($this->fetchAllPagesOfEach($paths, $query) as $objects)
        {
            foreach ($objects as $object)
            {
                $pipelines[] = Pipeline::createFromApiObject($object);
            }
        }

        return new PipelineCollection(...$pipelines);
    }


    /**
     * Cancel a job that's running or waiting to run (see Job::isCancelable()).
     * @return Job - the job, as GitLab gives it after cancelling it.
     * @throws ExceptionGitlab - if GitLab refuses, e.g. with a 403 if the token's user isn't allowed to.
     */
    public function cancelJob(JobReference $job) : Job
    {
        return $this->postJobAction($job, JobAction::CANCEL);
    }


    /**
     * Retry a job that succeeded, failed or was cancelled (see Job::isRetryable()), which runs it again as a new job.
     * @return Job - the new job.
     * @throws ExceptionGitlab - if GitLab refuses, e.g. with a 403 if the token's user isn't allowed to.
     */
    public function retryJob(JobReference $job) : Job
    {
        return $this->postJobAction($job, JobAction::RETRY);
    }


    /**
     * Start a manual job, or a delayed one straight away (see Job::isPlayable()).
     *
     * @return Job - the job, as GitLab gives it after starting it.
     *
     * @throws ExceptionGitlab - if GitLab refuses, e.g. with a 403 if the token's user isn't allowed to (such as for
     * a protected environment's deployment).
     */
    public function playJob(JobReference $job) : Job
    {
        return $this->postJobAction($job, JobAction::PLAY);
    }


    /**
     * Cancel a pipeline's jobs that are running or waiting to run (see Pipeline::isCancelable()).
     * @return Pipeline - the pipeline, as GitLab gives it after cancelling it.
     * @throws ExceptionGitlab - if GitLab refuses, e.g. with a 403 if the token's user isn't allowed to.
     */
    public function cancelPipeline(PipelineReference $pipeline) : Pipeline
    {
        return $this->postPipelineAction($pipeline, PipelineAction::CANCEL);
    }


    /**
     * Retry a pipeline's jobs that failed or were cancelled (see Pipeline::isRetryable()).
     * @return Pipeline - the pipeline, as GitLab gives it after retrying it.
     * @throws ExceptionGitlab - if GitLab refuses, e.g. with a 403 if the token's user isn't allowed to.
     */
    public function retryPipeline(PipelineReference $pipeline) : Pipeline
    {
        return $this->postPipelineAction($pipeline, PipelineAction::RETRY);
    }


    /**
     * Ask GitLab to export a project, and upload the export file (a .tar.gz) to a URL once it's ready, with a PUT
     * request. GitLab does this in the background, so this returns as soon as GitLab has queued it.
     *
     * @param int $projectId - the project's ID.
     *
     * @param string $uploadUrl - where GitLab should upload the export to. Your GitLab administrator may need to
     * allow requests to the local network, for an address on it.
     *
     * @return void
     *
     * @throws ExceptionInvalidArgument - if $uploadUrl isn't an http:// or https:// URL.
     * @throws ExceptionGitlab - if the request fails, e.g. with a 429 if the project was exported too recently.
     */
    public function requestProjectExport(int $projectId, string $uploadUrl) : void
    {
        $uploadScheme = strtolower((string) parse_url($uploadUrl, PHP_URL_SCHEME));

        if (!in_array($uploadScheme, ['http', 'https'], true))
        {
            throw new ExceptionInvalidArgument("The export's upload URL must be an http:// or https:// URL.");
        }

        $options = $this->createRequestOptions();
        $options['form_params'] = ['upload' => ['url' => $uploadUrl, 'http_method' => 'PUT']];
        $path = "/projects/{$projectId}/export";
        $response = $this->sendRequest('POST', $path, $options);
        self::assertSuccessful($response, 'POST', $path);
    }


    /**
     * Fetch a project's CI/CD variables, with their values (other than hidden ones', which GitLab never gives).
     * Reading them needs the token's user to be at least a Maintainer of the project.
     *
     * @throws ExceptionGitlab - if a request fails (e.g. with a 403 if the token's user isn't a Maintainer), or
     * GitLab's response can't be read.
     */
    public function fetchProjectVariables(int $projectId) : CiVariableCollection
    {
        $createVariable = function (\stdClass $data) : CiVariable { return CiVariable::createFromApiObject($data); };
        $objects = $this->fetchAllPages("/projects/{$projectId}/variables", []);
        return new CiVariableCollection(...array_map($createVariable, $objects));
    }


    /**
     * Fetch one of a project's CI/CD variables, by its key and environment scope.
     * @throws ExceptionGitlab - if a request fails (e.g. with a 404 if there's no such variable).
     */
    public function fetchProjectVariable(int $projectId, CiVariableReference $variable) : CiVariable
    {
        $path = self::createVariablePath($projectId, $variable);
        $data = $this->fetchObject($path, self::createVariableFilter($variable));
        return CiVariable::createFromApiObject($data);
    }


    /**
     * Create a CI/CD variable in a project. Its value is sent in the request's body, never its address.
     *
     * @param int $projectId - the project.
     *
     * @param CiVariableSettings $settings - the variable, which must have a value.
     *
     * @return CiVariable - the variable, as GitLab created it.
     *
     * @throws ExceptionInvalidArgument - if the settings have no value.
     *
     * @throws ExceptionGitlab - if GitLab refuses, e.g. with a 400 if a variable with that key and environment scope
     * already exists, or a masked value can't be masked.
     */
    public function createProjectVariable(int $projectId, CiVariableSettings $settings) : CiVariable
    {
        $value = $settings->getValue();

        if ($value === null)
        {
            throw new ExceptionInvalidArgument("A new variable needs a value.");
        }

        $formParams = [
            ...self::createVariableFormParams($settings, $value),
            'key' => $settings->getKey(),
            'masked_and_hidden' => $settings->getVisibility()->isHidden() ? 'true' : 'false',
        ];

        return $this->sendFormForVariable('POST', "/projects/{$projectId}/variables", [], $formParams);
    }


    /**
     * Update one of a project's CI/CD variables. Its key can't be changed (GitLab identifies it by its key), but its
     * environment scope can. Whether it's hidden can't be changed either, so a hidden variable stays hidden.
     *
     * @param int $projectId - the project.
     *
     * @param CiVariableReference $variable - the variable, by its current key and environment scope.
     *
     * @param CiVariableSettings $settings - its new settings, with the same key. A null value keeps its value.
     *
     * @return CiVariable - the variable, as GitLab updated it.
     *
     * @throws ExceptionInvalidArgument - if the settings have a different key.
     *
     * @throws ExceptionGitlab - if GitLab refuses, e.g. with a 404 if there's no such variable.
     */
    public function updateProjectVariable(
        int $projectId,
        CiVariableReference $variable,
        CiVariableSettings $settings
    ) : CiVariable
    {
        if ($settings->getKey() !== $variable->getKey())
        {
            $message = "A variable's key can't be changed: create one with the new key, and delete the old one.";
            throw new ExceptionInvalidArgument($message);
        }

        $path = self::createVariablePath($projectId, $variable);
        $formParams = self::createVariableFormParams($settings, $settings->getValue());
        return $this->sendFormForVariable('PUT', $path, self::createVariableFilter($variable), $formParams);
    }


    /**
     * Delete one of a project's CI/CD variables.
     * @throws ExceptionGitlabRequestFailed - if GitLab refuses, e.g. with a 404 if there's no such variable.
     */
    public function deleteProjectVariable(int $projectId, CiVariableReference $variable) : void
    {
        $path = self::createVariablePath($projectId, $variable);
        $options = $this->createRequestOptions();
        $options['query'] = self::createVariableFilter($variable);
        $response = $this->sendRequest('DELETE', $path, $options);
        self::assertSuccessful($response, 'DELETE', $path);
    }


    /**
     * Fetch a project's container registry repositories. A project has one for each image name it pushes, e.g. its
     * own image, and others such as "group/project/api".
     *
     * @throws ExceptionGitlab - if a request fails (e.g. with a 404 if there's no such project), or GitLab's
     * response can't be read.
     */
    public function fetchRegistryRepositories(int $projectId) : RegistryRepositoryCollection
    {
        $createRepository = function (\stdClass $data) : RegistryRepository {
            return RegistryRepository::createFromApiObject($data);
        };

        $pages = $this->fetchAllPages("/projects/{$projectId}/registry/repositories", []);
        return new RegistryRepositoryCollection(...array_map($createRepository, $pages));
    }


    /**
     * Fetch every tag in a registry repository, with its details (when it was built, its size and its digest). GitLab's
     * list of tags only gives their names, so this fetches each one's details too, several at once. A tag that's
     * deleted while this runs is left out.
     *
     * @param RegistryRepository $repository - the repository, from fetchRegistryRepositories().
     *
     * @return RegistryTagCollection - the tags, in GitLab's order (by name).
     *
     * @throws ExceptionGitlab - if a request fails, or GitLab's response can't be read.
     */
    public function fetchRegistryTags(RegistryRepository $repository) : RegistryTagCollection
    {
        $repositoryPath = self::createRepositoryPath($repository->getProjectId(), $repository->getId());
        $tagReferences = [];

        foreach ($this->fetchAllPages("{$repositoryPath}/tags", []) as $tagData)
        {
            $tagName = $this->readListedTagName($tagData);
            $tagReferences[] = new RegistryTagReference($repository->getProjectId(), $repository->getId(), $tagName);
        }

        return $this->fetchTagDetails($repository, ...$tagReferences);
    }


    /**
     * Delete a tag from a registry repository. This doesn't free any space by itself: the image's layers are only
     * removed by the registry's garbage collection, which a self-managed GitLab's administrator has to run, unless
     * the registry uses GitLab's metadata database, whose online garbage collection does it automatically.
     *
     * @param RegistryTagReference $tag - the tag to delete, e.g. from RegistryTag::getReference().
     *
     * @return void
     *
     * @throws ExceptionGitlabRequestFailed - if GitLab refuses, e.g. with a 403 for a protected tag, or a 404 if
     * the tag doesn't exist (e.g. it's already been deleted).
     */
    public function deleteRegistryTag(RegistryTagReference $tag) : void
    {
        $path = $this->createTagPath($tag);
        $response = $this->sendRequest('DELETE', $path, $this->createRequestOptions());
        self::assertSuccessful($response, 'DELETE', $path);
    }


    /**
     * @throws ExceptionInvalidArgument
     */
    private static function createApiUrl(string $gitlabUrl, TransportSecurity $transportSecurity) : string
    {
        $parts = parse_url($gitlabUrl);
        $allowedSchemes = match ($transportSecurity) {
            TransportSecurity::REQUIRE_HTTPS => ['https'],
            TransportSecurity::ALLOW_PLAIN_HTTP => ['https', 'http'],
        };

        if ($parts === false || !isset($parts['scheme'], $parts['host']))
        {
            throw new ExceptionInvalidArgument("The GitLab URL must be an address such as https://gitlab.example.com");
        }

        if (!in_array(strtolower($parts['scheme']), $allowedSchemes, true))
        {
            $message =
                "The GitLab URL must start with https://, so the access token is never sent unencrypted. "
                . "Pass TransportSecurity::ALLOW_PLAIN_HTTP to allow http:// on a trusted network.";

            throw new ExceptionInvalidArgument($message);
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']))
        {
            $message = "The GitLab URL mustn't include a username, password, query or fragment.";
            throw new ExceptionInvalidArgument($message);
        }

        return rtrim($gitlabUrl, "/") . "/api/v4";
    }


    /**
     * The default HTTP client's decision on whether to retry a request: only GETs and DELETEs, which are safe to send
     * twice, and only for a rate limit, a gateway error, or a connection that couldn't be made.
     */
    private static function shouldRetry(
        int $retries,
        RequestInterface $request,
        ?ResponseInterface $response,
        ?\Throwable $exception
    ) : bool
    {
        $isRetryableMethod = in_array($request->getMethod(), ['GET', 'DELETE'], true);
        $isRetryableResponse = ($response !== null && in_array($response->getStatusCode(), [429, 502, 503, 504], true));

        return (
               $retries < self::MAX_RETRIES
            && $isRetryableMethod
            && ($isRetryableResponse || $exception instanceof ConnectException)
        );
    }


    /**
     * The default HTTP client's delay before a retry, in milliseconds: as long as GitLab's Retry-After header asks
     * (up to a minute), or otherwise exponentially longer each time.
     */
    private static function getRetryDelay(int $retries, ?ResponseInterface $response) : int
    {
        $retryAfter = ($response !== null) ? $response->getHeaderLine('Retry-After') : "";

        if (ctype_digit($retryAfter))
        {
            $delay = min((int) $retryAfter, self::MAX_RETRY_DELAY_SECONDS) * 1000;
        }
        else
        {
            $delay = RetryMiddleware::exponentialDelay($retries);
        }

        return $delay;
    }


    private static function createVariablePath(int $projectId, CiVariableReference $variable) : string
    {
        return "/projects/{$projectId}/variables/" . rawurlencode($variable->getKey());
    }


    /**
     * The query that picks out a variable by its environment scope, as several can share a key.
     * @return array<string, array<string, string>>
     */
    private static function createVariableFilter(CiVariableReference $variable) : array
    {
        return ['filter' => ['environment_scope' => $variable->getEnvironmentScope()]];
    }


    /**
     * The form fields that set a variable's settings, other than its key (and whether it's hidden, which only creating
     * a variable can set).
     *
     * @param CiVariableSettings $settings - the settings.
     *
     * @param string|null $value - its value, or null to leave its value as it is.
     *
     * @return array<string, string>
     */
    private static function createVariableFormParams(CiVariableSettings $settings, ?string $value) : array
    {
        $formParams = [
            'variable_type' => $settings->getType()->value,
            'environment_scope' => $settings->getEnvironmentScope(),
            'protected' => $settings->isProtected() ? 'true' : 'false',
            'masked' => $settings->getVisibility()->isMasked() ? 'true' : 'false',
            'raw' => $settings->expandsReferences() ? 'false' : 'true',
            'description' => $settings->getDescription(),
        ];

        if ($value !== null)
        {
            $formParams['value'] = $value;
        }

        return $formParams;
    }


    /**
     * Send a variable's settings as a form, and read the variable GitLab responds with.
     * @param array<string, array<string, string>> $query
     * @param array<string, string> $formParams
     * @throws ExceptionGitlab
     */
    private function sendFormForVariable(string $method, string $path, array $query, array $formParams) : CiVariable
    {
        $options = $this->createRequestOptions();
        $options['query'] = $query;
        $options['form_params'] = $formParams;
        $response = $this->sendRequest($method, $path, $options);
        return CiVariable::createFromApiObject(self::decodeObject($response, $method, $path));
    }


    private static function createRepositoryPath(int $projectId, int $repositoryId) : string
    {
        return "/projects/{$projectId}/registry/repositories/{$repositoryId}";
    }


    /**
     * The query that asks for jobs in any of the statuses, or every job when there are none.
     * @return array<string, string[]>
     */
    private static function createJobStatusQuery(CiStatus ...$statuses) : array
    {
        $getValue = function (CiStatus $status) : string { return $status->value; };
        return (count($statuses) > 0) ? ['scope' => array_map($getValue, $statuses)] : [];
    }


    /**
     * Fetch every page of several lists of jobs, several at once.
     * @param string[] $paths
     * @param array<string, string|string[]> $query
     * @throws ExceptionGitlab
     */
    private function fetchJobsAtPaths(array $paths, array $query) : JobCollection
    {
        $jobs = [];

        foreach ($this->fetchAllPagesOfEach($paths, $query) as $objects)
        {
            foreach ($objects as $object)
            {
                $jobs[] = Job::createFromApiObject($object);
            }
        }

        return new JobCollection(...$jobs);
    }


    /**
     * @throws ExceptionGitlab
     */
    private function postJobAction(JobReference $job, JobAction $action) : Job
    {
        $path = "/projects/{$job->getProjectId()}/jobs/{$job->getJobId()}/{$action->value}";
        return Job::createFromApiObject($this->postForObject($path));
    }


    /**
     * @throws ExceptionGitlab
     */
    private function postPipelineAction(PipelineReference $pipeline, PipelineAction $action) : Pipeline
    {
        $path = "/projects/{$pipeline->getProjectId()}/pipelines/{$pipeline->getPipelineId()}/{$action->value}";
        return Pipeline::createFromApiObject($this->postForObject($path));
    }


    /**
     * Send a POST with no body, and read the object GitLab responds with.
     * @throws ExceptionGitlab
     */
    private function postForObject(string $path) : \stdClass
    {
        $response = $this->sendRequest('POST', $path, $this->createRequestOptions());
        return self::decodeObject($response, 'POST', $path);
    }


    /**
     * @param array<string, string> $query
     * @throws ExceptionGitlab
     */
    private function fetchIssueList(string $path, array $query) : IssueCollection
    {
        $createIssue = function (\stdClass $data) : Issue { return Issue::createFromApiObject($data); };
        $issues = array_map($createIssue, $this->fetchAllPages($path, $query));
        return new IssueCollection(...$issues);
    }


    /**
     * Fetch the details of tags, several at once.
     * @throws ExceptionGitlab
     */
    private function fetchTagDetails(
        RegistryRepository $repository,
        RegistryTagReference ...$tagReferences
    ) : RegistryTagCollection
    {
        $tagsByIndex = [];
        $failures = [];
        $options = $this->createRequestOptions();

        $createRequests = function () use ($tagReferences, $options) : \Generator {
            foreach ($tagReferences as $index => $tagReference)
            {
                $path = $this->createTagPath($tagReference);

                $sendRequest = function () use ($path, $options) {
                    return $this->m_httpClient->requestAsync('GET', $this->m_apiUrl . $path, $options);
                };

                yield $index => $sendRequest;
            }
        };

        $handleResponse = function (ResponseInterface $response, int $index) use (
            $repository,
            $tagReferences,
            &$tagsByIndex,
            &$failures
        ) : void {
            $path = $this->createTagPath($tagReferences[$index]);

            # A tag deleted since it was listed is left out, as it no longer exists.
            if ($response->getStatusCode() !== 404)
            {
                try
                {
                    $data = self::decodeObject($response, 'GET', $path);
                    $tagsByIndex[$index] = RegistryTag::createFromApiObject($repository, $data);
                }
                catch (ExceptionGitlab $exception)
                {
                    $failures[] = $exception;
                }
            }
        };

        $handleFailure = function (mixed $reason, int $index) use ($tagReferences, &$failures) : void {
            $path = $this->createTagPath($tagReferences[$index]);
            $failures[] = self::createConnectionFailure('GET', $path, $reason);
        };

        $pool = new Pool($this->m_httpClient, $createRequests(), [
            'concurrency' => self::CONCURRENCY,
            'fulfilled' => $handleResponse,
            'rejected' => $handleFailure,
        ]);

        $pool->promise()->wait();

        if (count($failures) > 0)
        {
            throw $failures[0];
        }

        ksort($tagsByIndex);
        return new RegistryTagCollection(...array_values($tagsByIndex));
    }


    private function createTagPath(RegistryTagReference $tag) : string
    {
        $repositoryPath = self::createRepositoryPath($tag->getProjectId(), $tag->getRepositoryId());
        return "{$repositoryPath}/tags/" . rawurlencode($tag->getTagName());
    }


    /**
     * Read a tag's name from GitLab's list of a repository's tags.
     * @throws ExceptionUnexpectedResponse - if it hasn't a name, or one that isn't valid.
     */
    private function readListedTagName(\stdClass $tagData) : string
    {
        $tagName = $tagData->name ?? null;

        if (!is_string($tagName))
        {
            throw new ExceptionUnexpectedResponse("GitLab listed a registry tag without a name.");
        }

        return $tagName;
    }


    /**
     * Fetch every page of a list, following the "next" links GitLab gives in its Link header, which works for both
     * its offset and keyset pagination.
     *
     * @param string $path - the API path, e.g. "/projects".
     *
     * @param array<string, string|string[]> $query - the query parameters for the first page, other than per_page.
     *
     * @return \stdClass[] - every object in the list.
     *
     * @throws ExceptionGitlab
     */
    private function fetchAllPages(string $path, array $query) : array
    {
        return $this->fetchPagesFrom($this->createListUrl($path, $query), $path);
    }


    /**
     * Fetch every page of several lists, sending the first page of each at once, then following any lists that have
     * more pages, one page at a time.
     *
     * @param string[] $paths - the API paths, e.g. "/projects/3/jobs".
     *
     * @param array<string, string|string[]> $query - the query parameters for each list's first page, other than
     * per_page.
     *
     * @return array<int, \stdClass[]> - every object in each list, with the same keys as $paths.
     *
     * @throws ExceptionGitlab - if any of the requests fails.
     */
    private function fetchAllPagesOfEach(array $paths, array $query) : array
    {
        $objectsByIndex = [];
        $nextUrlsByIndex = [];
        $failures = [];
        $options = $this->createRequestOptions();

        $createRequests = function () use ($paths, $query, $options) : \Generator {
            foreach ($paths as $index => $path)
            {
                $url = $this->createListUrl($path, $query);

                $sendRequest = function () use ($url, $options) {
                    return $this->m_httpClient->requestAsync('GET', $url, $options);
                };

                yield $index => $sendRequest;
            }
        };

        $handleResponse = function (ResponseInterface $response, int $index) use (
            $paths,
            &$objectsByIndex,
            &$nextUrlsByIndex,
            &$failures
        ) : void {
            try
            {
                $objectsByIndex[$index] = self::decodePage($response, $paths[$index]);
                $nextUrlsByIndex[$index] = $this->readNextPageUrl($response, $paths[$index]);
            }
            catch (ExceptionGitlab $exception)
            {
                $failures[] = $exception;
            }
        };

        $handleFailure = function (mixed $reason, int $index) use ($paths, &$failures) : void {
            $failures[] = self::createConnectionFailure('GET', $paths[$index], $reason);
        };

        $pool = new Pool($this->m_httpClient, $createRequests(), [
            'concurrency' => self::CONCURRENCY,
            'fulfilled' => $handleResponse,
            'rejected' => $handleFailure,
        ]);

        $pool->promise()->wait();

        if (count($failures) > 0)
        {
            throw $failures[0];
        }

        foreach ($nextUrlsByIndex as $index => $nextUrl)
        {
            if ($nextUrl !== "")
            {
                $remainingObjects = $this->fetchPagesFrom($nextUrl, $paths[$index]);
                $objectsByIndex[$index] = [...$objectsByIndex[$index], ...$remainingObjects];
            }
        }

        ksort($objectsByIndex);
        return $objectsByIndex;
    }


    /**
     * The address of a list's first page. A list in the query, such as several job statuses, is sent the way GitLab
     * reads one, e.g. "scope[]=pending&scope[]=running", rather than as PHP's numbered "scope[0]=pending".
     *
     * @param array<string, string|string[]> $query
     */
    private function createListUrl(string $path, array $query) : string
    {
        $query['per_page'] = (string) self::PER_PAGE;
        $queryString = (string) preg_replace('/%5B[0-9]+%5D=/', '%5B%5D=', http_build_query($query));
        return $this->m_apiUrl . $path . '?' . $queryString;
    }


    /**
     * Fetch a page of a list, and every page after it.
     * @param string $url - the page's full address.
     * @param string $path - the API path, for error messages.
     * @return \stdClass[] - every object on the pages.
     * @throws ExceptionGitlab
     */
    private function fetchPagesFrom(string $url, string $path) : array
    {
        $objects = [];

        while ($url !== "")
        {
            $response = $this->sendRequestToUrl('GET', $url, $path, $this->createRequestOptions());
            $objects = [...$objects, ...self::decodePage($response, $path)];
            $url = $this->readNextPageUrl($response, $path);
        }

        return $objects;
    }


    /**
     * Read one page of a list.
     * @return \stdClass[]
     * @throws ExceptionGitlab - if the response has an error status, or isn't a list of objects.
     */
    private static function decodePage(ResponseInterface $response, string $path) : array
    {
        $page = self::decodeJson($response, 'GET', $path);

        if (!is_array($page) || !array_is_list($page))
        {
            throw new ExceptionUnexpectedResponse("GitLab's response to GET {$path} should be a list.");
        }

        foreach ($page as $object)
        {
            if (!($object instanceof \stdClass))
            {
                throw new ExceptionUnexpectedResponse("GitLab's response to GET {$path} should list objects.");
            }
        }

        return $page;
    }


    /**
     * Read the address of the next page from a response's Link header.
     *
     * @return string - the address, or an empty string if this is the last page.
     *
     * @throws ExceptionUnexpectedResponse - if the next page isn't on this GitLab's API, as the access token is
     * never sent anywhere else.
     */
    private function readNextPageUrl(ResponseInterface $response, string $path) : string
    {
        $nextUrl = "";

        foreach (explode(",", $response->getHeaderLine('Link')) as $link)
        {
            if (preg_match('/<([^>]+)>\s*;\s*rel="next"/', $link, $matches) === 1)
            {
                $nextUrl = $matches[1];
            }
        }

        if ($nextUrl !== "" && !str_starts_with($nextUrl, $this->m_apiUrl . "/"))
        {
            throw new ExceptionUnexpectedResponse("GitLab's next page of GET {$path} isn't on its own API.");
        }

        return $nextUrl;
    }


    /**
     * @param array<string, string|array<string, string>> $query
     * @throws ExceptionGitlab
     */
    private function fetchObject(string $path, array $query) : \stdClass
    {
        $options = $this->createRequestOptions();
        $options['query'] = $query;
        $response = $this->sendRequest('GET', $path, $options);
        return self::decodeObject($response, 'GET', $path);
    }


    /**
     * The options every request is sent with, whatever the HTTP client's own defaults: the token, and no exceptions
     * for error statuses (which assertSuccessful() handles) or redirects (which would send the token on to wherever
     * they pointed, as Guzzle only removes the Authorization header when following one, not PRIVATE-TOKEN).
     *
     * @return array<string, mixed>
     */
    private function createRequestOptions() : array
    {
        return [
            'headers' => ['PRIVATE-TOKEN' => $this->m_accessToken, 'Accept' => 'application/json'],
            'http_errors' => false,
            'allow_redirects' => false,
        ];
    }


    /**
     * @param array<string, mixed> $options
     * @throws ExceptionGitlabRequestFailed - if the request couldn't be sent.
     */
    private function sendRequest(string $method, string $path, array $options) : ResponseInterface
    {
        return $this->sendRequestToUrl($method, $this->m_apiUrl . $path, $path, $options);
    }


    /**
     * @param string $method - the HTTP method.
     * @param string $url - the full address to send it to.
     * @param string $path - the API path, for error messages, which never include the full address.
     * @param array<string, mixed> $options - the Guzzle request options.
     * @return ResponseInterface
     * @throws ExceptionGitlabRequestFailed - if the request couldn't be sent.
     */
    private function sendRequestToUrl(string $method, string $url, string $path, array $options) : ResponseInterface
    {
        try
        {
            $response = $this->m_httpClient->request($method, $url, $options);
        }
        catch (GuzzleException $exception)
        {
            throw self::createConnectionFailure($method, $path, $exception);
        }

        return $response;
    }


    private static function createConnectionFailure(
        string $method,
        string $path,
        mixed $reason
    ) : ExceptionGitlabRequestFailed
    {
        $detail = ($reason instanceof \Throwable) ? $reason->getMessage() : "unknown error";
        return new ExceptionGitlabRequestFailed($method, $path, 0, "the request couldn't be sent ({$detail})");
    }


    /**
     * @throws ExceptionGitlab
     */
    private static function decodeObject(ResponseInterface $response, string $method, string $path) : \stdClass
    {
        $data = self::decodeJson($response, $method, $path);

        if (!($data instanceof \stdClass))
        {
            throw new ExceptionUnexpectedResponse("GitLab's response to {$method} {$path} should be an object.");
        }

        return $data;
    }


    /**
     * @throws ExceptionGitlab - if the response has an error status, or isn't valid JSON.
     */
    private static function decodeJson(ResponseInterface $response, string $method, string $path) : mixed
    {
        self::assertSuccessful($response, $method, $path);

        try
        {
            $data = json_decode((string) $response->getBody(), false, 512, JSON_THROW_ON_ERROR);
        }
        catch (\JsonException $exception)
        {
            $message = "GitLab's response to {$method} {$path} isn't valid JSON.";
            throw new ExceptionUnexpectedResponse($message, 0, $exception);
        }

        return $data;
    }


    /**
     * @throws ExceptionGitlabRequestFailed - if the response doesn't have a 2xx status.
     */
    private static function assertSuccessful(ResponseInterface $response, string $method, string $path) : void
    {
        $status = $response->getStatusCode();

        if ($status < 200 || $status > 299)
        {
            throw new ExceptionGitlabRequestFailed($method, $path, $status, self::readErrorMessage($response));
        }
    }


    /**
     * Read the message GitLab gives with an error, which is in a "message" or "error" field, and is sometimes an
     * object of messages by field, rather than a string.
     */
    private static function readErrorMessage(ResponseInterface $response) : string
    {
        $data = json_decode((string) $response->getBody());
        $message = "";

        if ($data instanceof \stdClass)
        {
            $value = $data->message ?? $data->error ?? "";
            $message = is_string($value) ? $value : (string) json_encode($value);
        }

        return mb_substr($message, 0, 500);
    }
}
