<?php

/*
 * The Pipelines page, the API endpoint its script polls for the pipelines in progress and those that finished
 * recently, and the endpoints for its buttons, which cancel, retry and start jobs and pipelines.
 */

use Programster\GitlabSdk\Collections\JobCollection;
use Programster\GitlabSdk\Collections\ProjectCollection;
use Programster\GitlabSdk\Enums\AccessLevel;
use Programster\GitlabSdk\Enums\CiStatus;
use Programster\GitlabSdk\Exceptions\ExceptionGitlab;
use Programster\GitlabSdk\Models\Job;
use Programster\GitlabSdk\Models\JobReference;
use Programster\GitlabSdk\Models\Pipeline;
use Programster\GitlabSdk\Models\PipelineReference;
use Programster\GitlabSdk\Models\Project;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Exception\HttpNotFoundException;

final class PipelineController extends AbstractSlimController
{
    # The most finished pipelines to show, newest first. Each one shown costs a request to GitLab on every check, for
    # its jobs.
    private const int MAX_FINISHED_PIPELINES = 25;


    public static function registerWebRoutes(App $app) : void
    {
        $handlePipelinesPage = function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) : ResponseInterface {
            $controller = new PipelineController($request, $response, []);
            return $controller->handlePipelinesPage();
        };

        $app->get('/pipelines', $handlePipelinesPage);
    }


    public static function registerApiRoutes(App $app) : void
    {
        $handleListPipelines = function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) : ResponseInterface {
            $controller = new PipelineController($request, $response, []);
            return $controller->handleListPipelines();
        };

        $handleJobAction = function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) : ResponseInterface {
            $controller = new PipelineController($request, $response, $args);
            return $controller->handleJobAction();
        };

        $handlePipelineAction = function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) : ResponseInterface {
            $controller = new PipelineController($request, $response, $args);
            return $controller->handlePipelineAction();
        };

        # The pipelines in progress, and those that finished recently, each with its jobs. Takes
        # ?finished_within_minutes=, one of RecentPipelinesWindow's values.
        $app->get('/api/pipelines', $handleListPipelines);

        # Cancel, retry or start (play) a job, by JobAction. Sent as JSON, with an empty object as the body.
        $jobPath = '/api/projects/{projectId:[0-9]+}/jobs/{jobId:[0-9]+}/{action:[a-z]+}';
        $app->post($jobPath, $handleJobAction);

        # Cancel or retry a pipeline, by PipelineAction. Sent as JSON, with an empty object as the body.
        $pipelinePath = '/api/projects/{projectId:[0-9]+}/pipelines/{pipelineId:[0-9]+}/{action:[a-z]+}';
        $app->post($pipelinePath, $handlePipelineAction);
    }


    private function handlePipelinesPage() : ResponseInterface
    {
        $pageView = new ViewPipelinesPage(RecentPipelinesWindow::createDefault());
        $page = new ViewTemplateHtmlShell($pageView, "Pipelines", "/pipelines");
        return SlimLib::createHtmlResponse($this->m_response, $page);
    }


    /**
     * List the pipelines in every project with CI/CD that are in progress (running, waiting to run, or waiting for
     * someone to start a manual job), and those that finished recently, newest first, each with its jobs.
     *
     * GitLab can only list pipelines one project at a time, so this asks each project for its pipelines that changed
     * recently, and for its active jobs, which finds the pipelines that have been running or waiting since before
     * then without changing (asking for jobs, as a job request can ask for several statuses at once, whereas a
     * pipeline request can only ask for one). Then it asks each pipeline to be shown for its jobs.
     *
     * @throws ExceptionInvalidRequest - if the window isn't one of RecentPipelinesWindow's values.
     * @throws ExceptionGitlab - if GitLab can't be asked for the projects, pipelines or jobs.
     */
    private function handleListPipelines() : ResponseInterface
    {
        $window = $this->readWindow();
        $gitlab = SiteSpecific::getGitlabClient();
        $checkedAt = time();
        $projects = self::fetchProjectsWithPipelines();

        $activeJobs = $gitlab->fetchJobsOfProjects(
            $projects,
            CiStatus::CREATED,
            CiStatus::WAITING_FOR_RESOURCE,
            CiStatus::PREPARING,
            CiStatus::PENDING,
            CiStatus::RUNNING
        );

        $recentPipelines = $gitlab->fetchPipelinesOfProjects($projects, $checkedAt - $window->value * 60);
        $pipelinesById = [];

        foreach ($activeJobs as $job)
        {
            $pipelinesById[$job->getPipeline()->getId()] = $job->getPipeline();
        }

        # The pipelines from the list are newer than those in the jobs' details, which were fetched first.
        foreach ($recentPipelines as $pipeline)
        {
            $pipelinesById[$pipeline->getId()] = $pipeline;
        }

        $inProgress = [];
        $finished = [];

        foreach ($pipelinesById as $pipeline)
        {
            if ($pipeline->getStatus()->isFinished())
            {
                $finished[] = $pipeline;
            }
            else
            {
                $inProgress[] = $pipeline;
            }
        }

        $compareNewestFirst = function (Pipeline $a, Pipeline $b) : int { return $b->getId() <=> $a->getId(); };
        usort($inProgress, $compareNewestFirst);
        usort($finished, $compareNewestFirst);
        $finishedShown = array_slice($finished, 0, self::MAX_FINISHED_PIPELINES);

        $getReference = function (Pipeline $pipeline) : PipelineReference { return $pipeline->getReference(); };
        $references = array_map($getReference, [...$inProgress, ...$finishedShown]);
        $jobs = $gitlab->fetchJobsOfPipelines(...$references);

        $responseData = [
            'checked_at' => $checkedAt,
            'num_projects' => count($projects),
            'finished_within_minutes' => $window->value,
            'in_progress' => self::createPipelinesData($projects, $jobs, ...$inProgress),
            'finished' => self::createPipelinesData($projects, $jobs, ...$finishedShown),
            'num_finished_not_shown' => count($finished) - count($finishedShown),
        ];

        return SlimLib::createJsonResponse($this->m_response, $responseData);
    }


    /**
     * Cancel, retry or start a job.
     *
     * @throws HttpNotFoundException - if the action isn't one of JobAction's.
     * @throws ExceptionForbiddenRequest - if the request isn't JSON from this site's own pages.
     * @throws ExceptionGitlab - if GitLab refuses, e.g. because the token's user isn't allowed to.
     */
    private function handleJobAction() : ResponseInterface
    {
        $actionArg = $this->getStringArg('action');
        $action = JobAction::tryFrom($actionArg) ?? throw new HttpNotFoundException($this->m_request);
        RequestGuard::assertSameOriginJson($this->m_request);
        $reference = new JobReference($this->getIntArg('projectId'), $this->getIntArg('jobId'));
        $gitlab = SiteSpecific::getGitlabClient();

        $job = match ($action) {
            JobAction::CANCEL => $gitlab->cancelJob($reference),
            JobAction::RETRY => $gitlab->retryJob($reference),
            JobAction::PLAY => $gitlab->playJob($reference),
        };

        $message = match ($action) {
            JobAction::CANCEL => "Cancelled the {$job->getName()} job.",
            JobAction::RETRY => "Retrying the {$job->getName()} job.",
            JobAction::PLAY => "Started the {$job->getName()} job.",
        };

        $logContext = [
            'action' => $action->value,
            'project_id' => $reference->getProjectId(),
            'job_id' => $reference->getJobId(),
            'job_name' => $job->getName(),
            'resulting_job_id' => $job->getId(),
            'pipeline_id' => $job->getPipeline()->getId(),
        ];

        SiteSpecific::getLogger()->info($message, $logContext);
        return SlimLib::createJsonResponse($this->m_response, ['message' => $message]);
    }


    /**
     * Cancel or retry a pipeline.
     *
     * @throws HttpNotFoundException - if the action isn't one of PipelineAction's.
     * @throws ExceptionForbiddenRequest - if the request isn't JSON from this site's own pages.
     * @throws ExceptionGitlab - if GitLab refuses, e.g. because the token's user isn't allowed to.
     */
    private function handlePipelineAction() : ResponseInterface
    {
        $actionArg = $this->getStringArg('action');
        $action = PipelineAction::tryFrom($actionArg) ?? throw new HttpNotFoundException($this->m_request);
        RequestGuard::assertSameOriginJson($this->m_request);
        $reference = new PipelineReference($this->getIntArg('projectId'), $this->getIntArg('pipelineId'));
        $gitlab = SiteSpecific::getGitlabClient();

        $pipeline = match ($action) {
            PipelineAction::CANCEL => $gitlab->cancelPipeline($reference),
            PipelineAction::RETRY => $gitlab->retryPipeline($reference),
        };

        $message = match ($action) {
            PipelineAction::CANCEL => "Cancelled pipeline #{$pipeline->getIid()}.",
            PipelineAction::RETRY => "Retrying the failed and cancelled jobs of pipeline #{$pipeline->getIid()}.",
        };

        $logContext = [
            'action' => $action->value,
            'project_id' => $reference->getProjectId(),
            'pipeline_id' => $reference->getPipelineId(),
        ];

        SiteSpecific::getLogger()->info($message, $logContext);
        return SlimLib::createJsonResponse($this->m_response, ['message' => $message]);
    }


    /**
     * Fetch the projects that can have pipelines: those with CI/CD turned on, which aren't archived. For an
     * administrator's token, that's every project on the instance. Otherwise it's every project the token's user is
     * at least a reporter in, as the jobs of other projects (e.g. public ones they aren't a member of) can be hidden
     * from them, which would stop the whole list from loading.
     *
     * @throws ExceptionGitlab
     */
    private static function fetchProjectsWithPipelines() : ProjectCollection
    {
        $gitlab = SiteSpecific::getGitlabClient();

        if ($gitlab->fetchCurrentUser()->isAdmin())
        {
            $projects = $gitlab->fetchProjects();
        }
        else
        {
            $projects = $gitlab->fetchMemberProjects(AccessLevel::REPORTER);
        }

        $canHavePipelines = function (Project $project) : bool {
            return ($project->hasCiCd() && !$project->isArchived());
        };

        return $projects->filter($canHavePipelines);
    }


    /**
     * Read how far back to show finished pipelines from, from the query string.
     * @throws ExceptionInvalidRequest - if it's given, and isn't one of RecentPipelinesWindow's values.
     */
    private function readWindow() : RecentPipelinesWindow
    {
        $value = $this->m_request->getQueryParams()['finished_within_minutes'] ?? null;

        if ($value === null)
        {
            $window = RecentPipelinesWindow::createDefault();
        }
        elseif (is_string($value) && ctype_digit($value) && RecentPipelinesWindow::tryFrom((int) $value) !== null)
        {
            $window = RecentPipelinesWindow::from((int) $value);
        }
        else
        {
            $message = "finished_within_minutes must be one of: " . implode(", ", self::getWindowValues()) . ".";
            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::INVALID_PIPELINES_WINDOW);
        }

        return $window;
    }


    /**
     * @return int[]
     */
    private static function getWindowValues() : array
    {
        $getValue = function (RecentPipelinesWindow $window) : int { return $window->value; };
        return array_map($getValue, RecentPipelinesWindow::cases());
    }


    /**
     * @param ProjectCollection $projects - the projects the pipelines belong to.
     * @param JobCollection $jobs - the pipelines' jobs, and maybe others.
     * @param Pipeline ...$pipelines - the pipelines, in the order to list them.
     * @return array<int, array<string, mixed>>
     */
    private static function createPipelinesData(
        ProjectCollection $projects,
        JobCollection $jobs,
        Pipeline ...$pipelines
    ) : array
    {
        $projectsById = [];
        $jobsByPipelineId = [];
        $pipelinesData = [];

        foreach ($projects as $project)
        {
            $projectsById[$project->getId()] = $project;
        }

        foreach ($jobs as $job)
        {
            $jobsByPipelineId[$job->getPipeline()->getId()][] = $job;
        }

        foreach ($pipelines as $pipeline)
        {
            $project = $projectsById[$pipeline->getProjectId()] ?? null;

            if ($project !== null)
            {
                $pipelineJobs = new JobCollection(...($jobsByPipelineId[$pipeline->getId()] ?? []));
                $pipelinesData[] = self::createPipelineData($project, $pipeline, $pipelineJobs);
            }
        }

        return $pipelinesData;
    }


    /**
     * @param Project $project - the project the pipeline belongs to.
     * @param Pipeline $pipeline - the pipeline.
     * @param JobCollection $jobs - its jobs, of which there may be none (e.g. if it only triggers other pipelines).
     * @return array<string, mixed>
     */
    private static function createPipelineData(Project $project, Pipeline $pipeline, JobCollection $jobs) : array
    {
        $jobsArray = $jobs->toArray();
        $compareIds = function (Job $a, Job $b) : int { return $a->getId() <=> $b->getId(); };
        usort($jobsArray, $compareIds);

        $user = (count($jobsArray) > 0) ? $jobsArray[0]->getUser() : null;
        $startTimes = [];
        $finishTimes = [];
        $jobsData = [];

        foreach ($jobsArray as $job)
        {
            if ($job->getStartedAt() !== null)
            {
                $startTimes[] = $job->getStartedAt();
            }

            if ($job->getFinishedAt() !== null)
            {
                $finishTimes[] = $job->getFinishedAt();
            }

            $jobsData[] = self::createJobData($job);
        }

        $isFinished = $pipeline->getStatus()->isFinished();

        return [
            'id' => $pipeline->getId(),
            'iid' => $pipeline->getIid(),
            'project' => [
                'id' => $project->getId(),
                'name' => $project->getNameWithNamespace(),
                'web_url' => $project->getWebUrl(),
            ],
            'ref' => $pipeline->getRef(),
            'sha' => $pipeline->getSha(),
            'status' => $pipeline->getStatus()->value,
            'source' => $pipeline->getSource(),
            'created_at' => $pipeline->getCreatedAt(),
            'started_at' => (count($startTimes) > 0) ? min($startTimes) : null,
            'finished_at' => ($isFinished && count($finishTimes) > 0) ? max($finishTimes) : null,
            'web_url' => $pipeline->getWebUrl(),
            'user' => ($user === null) ? null : ['username' => $user->getUsername(), 'name' => $user->getName()],
            'can_cancel' => $pipeline->isCancelable(),
            'can_retry' => $pipeline->isRetryable(),
            'jobs' => $jobsData,
        ];
    }


    /**
     * @return array<string, mixed>
     */
    private static function createJobData(Job $job) : array
    {
        $artifactsArchive = $job->getArtifactsArchive();

        return [
            'id' => $job->getId(),
            'name' => $job->getName(),
            'stage' => $job->getStage(),
            'status' => $job->getStatus()->value,
            'allow_failure' => $job->allowsFailure(),
            'started_at' => $job->getStartedAt(),
            'finished_at' => $job->getFinishedAt(),
            'web_url' => $job->getWebUrl(),
            'artifacts_download_url' => $artifactsArchive?->getWebDownloadUrl(),
            'artifacts_size' => $artifactsArchive?->getSize(),
            'can_cancel' => $job->isCancelable(),
            'can_retry' => $job->isRetryable(),
            'can_play' => $job->isPlayable(),
        ];
    }
}
