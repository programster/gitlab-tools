<?php

/*
 * Syncs the pipelines in progress, and those that finished recently, each with its jobs, into the cache, fetching as
 * little from GitLab as it can. GitLab can only list pipelines one project at a time, so each sync asks each project
 * for the pipelines that changed since the last sync started (a request per project), then asks each of those, and
 * each the cache still has in progress (whose jobs can change without the pipeline itself changing), for its jobs.
 *
 * A project whose pipeline history hasn't been fetched yet (e.g. on the first sync, or when it's new) is asked for its
 * pipelines from the last RecentPipelinesWindow::createLongest() instead, and for its jobs that are running or waiting,
 * which finds the pipelines that have been in progress since before then without changing.
 *
 * Pipelines that haven't changed in that long, and have no job running or waiting, are then forgotten.
 */

use Programster\GitlabSdk\Collections\JobCollection;
use Programster\GitlabSdk\Collections\PipelineCollection;
use Programster\GitlabSdk\Collections\ProjectCollection;
use Programster\GitlabSdk\Enums\CiStatus;
use Programster\GitlabSdk\Exceptions\ExceptionGitlabRequestFailed;
use Programster\GitlabSdk\GitlabClient;
use Programster\GitlabSdk\Models\Job;
use Programster\GitlabSdk\Models\Pipeline;
use Programster\GitlabSdk\Models\Project;
use Programster\PgsqlTaskQueue\Task;

final class PipelineSyncHandler extends AbstractSyncHandler
{
    # How far before the last sync started to ask for the pipelines that changed from, in case GitLab's clock is a
    # little behind this server's.
    private const int OVERLAP_SECONDS = 60;


    public function getKind() : SyncKind
    {
        return SyncKind::PIPELINES;
    }


    protected function sync(GitlabConnection $connection, Task $task, int $startedAt) : void
    {
        $gitlab = $connection->createGitlabClient();
        $cache = GitlabCache::create();
        $pipelineCache = PipelineCache::create();
        $oldestKept = $startedAt - RecentPipelinesWindow::createLongest()->getSeconds();
        $syncedFrom = SyncStatusRepository::create()->load(SyncKind::PIPELINES)->getSyncedFrom() ?? $oldestKept;
        $changedAfter = max($syncedFrom - self::OVERLAP_SECONDS, $oldestKept);
        $projectsWithHistory = $cache->loadPipelineProjects(PipelineHistory::FETCHED);
        $newProjects = $cache->loadPipelineProjects(PipelineHistory::NOT_FETCHED);

        $listedPipelines = $this->fetchPipelinesOfProjects($gitlab, $projectsWithHistory, $changedAfter)->merge(
            $this->fetchPipelinesOfProjects($gitlab, $newProjects, $oldestKept)
        );

        $activeJobs = $this->fetchActiveJobsOfProjects($gitlab, $newProjects);
        $referencesById = [];

        foreach ($pipelineCache->loadInProgressReferences() as $reference)
        {
            $referencesById[$reference->getPipelineId()] = $reference;
        }

        foreach ($listedPipelines as $pipeline)
        {
            $referencesById[$pipeline->getId()] = $pipeline->getReference();
        }

        foreach ($activeJobs as $job)
        {
            $referencesById[$job->getPipeline()->getId()] = $job->getPipeline()->getReference();
        }

        $references = new PipelineReferenceCollection(...array_values($referencesById));
        [$jobs, $missingPipelineIds] = $this->fetchJobsOfPipelines($gitlab, $references);
        $getPipeline = function (Job $job) : Pipeline { return $job->getPipeline(); };
        $listedAndActive = $listedPipelines->merge(new PipelineCollection(...$activeJobs->map($getPipeline)));
        $cachedPipelines = CachedPipelineCollection::createUsingLatest($references, $listedAndActive, $jobs);
        $getId = function (Project $project) : int { return $project->getId(); };

        $saveChanges = function () use (
            $cache,
            $pipelineCache,
            $cachedPipelines,
            $missingPipelineIds,
            $newProjects,
            $oldestKept,
            $getId
        ) : void {
            $pipelineCache->save($cachedPipelines);
            $pipelineCache->delete(...$missingPipelineIds);
            $pipelineCache->deleteUnchangedSince($oldestKept);
            $cache->markPipelineHistoryFetched(...$newProjects->map($getId));
        };

        $this->writeToCache($connection, $saveChanges);
    }


    /**
     * Fetch the projects' pipelines that changed after a time. If GitLab won't give one project's (e.g. it was deleted,
     * or hidden from the token, since the projects were synced), it asks each project on its own, to leave that one
     * out, and asks for the projects to be synced again, so the next sync doesn't have to.
     *
     * @throws ExceptionGitlabRequestFailed - if a project's request fails for another reason.
     */
    private function fetchPipelinesOfProjects(
        GitlabClient $gitlab,
        ProjectCollection $projects,
        int $updatedAfter
    ) : PipelineCollection
    {
        try
        {
            $pipelines = $gitlab->fetchPipelinesOfProjects($projects, $updatedAfter);
        }
        catch (ExceptionGitlabRequestFailed $exception)
        {
            self::assertIsMissing($exception);
            $this->requestProjectsSync();
            $pipelinesOfEach = [];

            foreach ($projects as $project)
            {
                try
                {
                    $onlyProject = new ProjectCollection($project);
                    $projectPipelines = $gitlab->fetchPipelinesOfProjects($onlyProject, $updatedAfter);
                    $pipelinesOfEach = [...$pipelinesOfEach, ...$projectPipelines->toArray()];
                }
                catch (ExceptionGitlabRequestFailed $projectException)
                {
                    self::assertIsMissing($projectException);
                }
            }

            $pipelines = new PipelineCollection(...$pipelinesOfEach);
        }

        return $pipelines;
    }


    /**
     * Fetch the projects' jobs that are running or waiting to run, leaving out any project GitLab won't give them for,
     * as fetchPipelinesOfProjects() does.
     *
     * @throws ExceptionGitlabRequestFailed - if a project's request fails for another reason.
     */
    private function fetchActiveJobsOfProjects(GitlabClient $gitlab, ProjectCollection $projects) : JobCollection
    {
        $activeStatuses = [
            CiStatus::CREATED,
            CiStatus::WAITING_FOR_RESOURCE,
            CiStatus::PREPARING,
            CiStatus::PENDING,
            CiStatus::RUNNING,
        ];

        try
        {
            $jobs = $gitlab->fetchJobsOfProjects($projects, ...$activeStatuses);
        }
        catch (ExceptionGitlabRequestFailed $exception)
        {
            self::assertIsMissing($exception);
            $this->requestProjectsSync();
            $jobsOfEach = [];

            foreach ($projects as $project)
            {
                try
                {
                    $projectJobs = $gitlab->fetchProjectJobs($project->getId(), ...$activeStatuses);
                    $jobsOfEach = [...$jobsOfEach, ...$projectJobs->toArray()];
                }
                catch (ExceptionGitlabRequestFailed $projectException)
                {
                    self::assertIsMissing($projectException);
                }
            }

            $jobs = new JobCollection(...$jobsOfEach);
        }

        return $jobs;
    }


    /**
     * Fetch the pipelines' jobs. If GitLab won't give one pipeline's (e.g. it was deleted), it asks each pipeline on
     * its own, to find which.
     *
     * @return array{0: JobCollection, 1: list<int>} - the jobs, and the IDs of the pipelines GitLab wouldn't give the
     * jobs of, which are removed from the cache.
     *
     * @throws ExceptionGitlabRequestFailed - if a pipeline's request fails for another reason.
     */
    private function fetchJobsOfPipelines(GitlabClient $gitlab, PipelineReferenceCollection $references) : array
    {
        $missingPipelineIds = [];

        try
        {
            $jobs = $gitlab->fetchJobsOfPipelines(...$references);
        }
        catch (ExceptionGitlabRequestFailed $exception)
        {
            self::assertIsMissing($exception);
            $jobsOfEach = [];

            foreach ($references as $reference)
            {
                try
                {
                    $jobsOfEach = [...$jobsOfEach, ...$gitlab->fetchJobsOfPipelines($reference)->toArray()];
                }
                catch (ExceptionGitlabRequestFailed $pipelineException)
                {
                    self::assertIsMissing($pipelineException);
                    $missingPipelineIds[] = $reference->getPipelineId();
                }
            }

            $jobs = new JobCollection(...$jobsOfEach);
        }

        return [$jobs, $missingPipelineIds];
    }


    /**
     * Ask for the projects to be synced again, after finding one that GitLab no longer gives.
     */
    private function requestProjectsSync() : void
    {
        (new SyncRequester($this->m_queue))->requestSync(SyncKind::PROJECTS, SyncPriority::REQUESTED);
    }


    /**
     * Check that a request failed because GitLab won't give what was asked for (it's been deleted, or the token can no
     * longer see it), rather than for some other reason, such as GitLab being down.
     *
     * @throws ExceptionGitlabRequestFailed - the exception itself, if it failed for another reason.
     */
    private static function assertIsMissing(ExceptionGitlabRequestFailed $exception) : void
    {
        if (!in_array($exception->getHttpStatus(), [403, 404], true))
        {
            throw $exception;
        }
    }
}
