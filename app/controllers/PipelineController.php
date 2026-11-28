<?php

/*
 * The Pipelines page, the API endpoint its script polls for the pipelines in progress and those that finished
 * recently, and the endpoints for its buttons, which cancel, retry and start jobs and pipelines.
 */

use Programster\GitlabSdk\Collections\PipelineCollection;
use Programster\GitlabSdk\Exceptions\ExceptionGitlab;
use Programster\GitlabSdk\Models\JobReference;
use Programster\GitlabSdk\Models\PipelineReference;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Exception\HttpNotFoundException;

final class PipelineController extends AbstractSlimController
{
    # The most finished pipelines to show, newest first, so the page stays quick to draw.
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
     * List the pipelines in progress (running, or waiting to run), and the others that changed recently (finished,
     * or waiting for someone to start a manual job), newest first, each with its jobs, from the cache, with how up to
     * date it is. The workers keep the cache up to date, and while the page asks for it, they sync every few seconds.
     *
     * @throws ExceptionInvalidRequest - if the window isn't one of RecentPipelinesWindow's values.
     * @throws UnexpectedValueException - if a cached pipeline is not a JSON object, which it always is.
     */
    private function handleListPipelines() : ResponseInterface
    {
        $window = $this->readWindow();
        $now = time();
        $statuses = SyncStatusRepository::create();
        $statuses->markViewed(SyncKind::PIPELINES, $now);
        $pipelines = PipelineCache::create()->loadForPage($now - $window->getSeconds(), self::MAX_FINISHED_PIPELINES);

        $responseData = [
            'checked_at' => $now,
            'num_projects' => GitlabCache::create()->countPipelineProjects(),
            'finished_within_minutes' => $window->value,
            'sync' => $statuses->load(SyncKind::PIPELINES)->toApiData(),
            'in_progress' => $pipelines['in_progress'],
            'finished' => $pipelines['finished'],
            'num_finished_not_shown' => $pipelines['num_finished_not_shown'],
        ];

        return SlimLib::createJsonResponse($this->m_response, $responseData);
    }


    /**
     * Cancel, retry or start a job.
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
        self::refreshCachedPipeline($job->getPipeline()->getReference(), new PipelineCollection($job->getPipeline()));
        return SlimLib::createJsonResponse($this->m_response, ['message' => $message]);
    }


    /**
     * Cancel or retry a pipeline.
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
        self::refreshCachedPipeline($reference, new PipelineCollection($pipeline));
        return SlimLib::createJsonResponse($this->m_response, ['message' => $message]);
    }


    /**
     * Fetch a pipeline's jobs again, after one of the buttons changed it, and save it to the cache, so the page shows
     * what the button did straight away, rather than after the next sync. If GitLab can't be asked, the next sync
     * shows it instead, as the button itself worked.
     *
     * @param PipelineReference $reference - the pipeline.
     *
     * @param PipelineCollection $pipelines - the pipeline, as GitLab gave it in its answer to the button.
     *
     * @return void
     */
    private static function refreshCachedPipeline(PipelineReference $reference, PipelineCollection $pipelines) : void
    {
        try
        {
            $jobs = SiteSpecific::getGitlabClient()->fetchJobsOfPipelines($reference);
            $references = new PipelineReferenceCollection($reference);
            $cachedPipelines = CachedPipelineCollection::createUsingLatest($references, $pipelines, $jobs);
            $gitlabUrl = SiteSpecific::getSettings()->getGitlabConnection()->getGitlabUrl();

            $savePipeline = function () use ($cachedPipelines) : void {
                PipelineCache::create()->save($cachedPipelines);
            };

            GitlabCache::create()->runForConnection($gitlabUrl, $savePipeline);
        }
        catch (ExceptionGitlab $exception)
        {
            $message = "Couldn't refresh the cached pipeline after a button changed it.";
            $logContext = ['pipeline_id' => $reference->getPipelineId(), 'exception' => $exception];
            SiteSpecific::getLogger()->notice($message, $logContext);
        }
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
}
