<?php

/*
 * Syncs every image (tag) in the projects' container registries into the cache, a project at a time, replacing each
 * project's cached images as it goes, so the registry images page shows the new ones as soon as each project is done.
 * GitLab only gives a tag's details (when it was built, and its size) one tag at a time, so this can take many
 * minutes, and runs in a queue of its own (WorkerQueue::BULK), so it doesn't hold up the pipelines.
 *
 * A project GitLab gives an error for keeps the images it had in the cache, and doesn't stop the other projects from
 * being synced. The sync then says which projects it couldn't sync.
 */

use Programster\GitlabSdk\Exceptions\ExceptionGitlab;
use Programster\GitlabSdk\Exceptions\ExceptionGitlabRequestFailed;
use Programster\GitlabSdk\GitlabClient;
use Programster\PgsqlTaskQueue\Task;

final class RegistrySyncHandler extends AbstractSyncHandler
{
    public function getKind() : SyncKind
    {
        return SyncKind::REGISTRY;
    }


    /**
     * @throws ExceptionSyncIncomplete - if some of the projects couldn't be synced, after syncing the others.
     */
    protected function sync(GitlabConnection $connection, Task $task, int $startedAt) : void
    {
        $gitlab = $connection->createGitlabClient();
        $imageCache = RegistryImageCache::create();
        $statuses = SyncStatusRepository::create();
        $projects = GitlabCache::create()->loadRegistryProjects();
        $numDone = 0;
        $failures = [];

        foreach ($projects as $project)
        {
            $statuses->markProgress($this->getKind(), $numDone, count($projects));
            $projectId = $project->getId();

            try
            {
                $repositories = self::fetchRepositoriesWithTags($gitlab, $projectId);

                $replaceImages = function () use ($imageCache, $projectId, $repositories) : void {
                    $imageCache->replaceProjectImages($projectId, $repositories);
                };

                $this->writeToCache($connection, $replaceImages);
            }
            catch (ExceptionGitlab $exception)
            {
                $failures[] = "{$project->getNameWithNamespace()} ({$exception->getMessage()})";
            }

            $this->m_queue->extendLease($task, SyncKind::LEASE_SECONDS);
            $numDone++;
        }

        if (count($failures) > 0)
        {
            $projectsText = (count($failures) === 1) ? "1 project" : count($failures) . " projects";
            $message = "Couldn't sync the images of {$projectsText}: " . implode("; ", $failures);
            throw new ExceptionSyncIncomplete($message);
        }
    }


    /**
     * Fetch each of a project's registry repositories, with its tags. A project that's been deleted, or hidden from
     * the token, since the projects were synced has none.
     *
     * @throws ExceptionGitlab - if GitLab couldn't be asked for them, or refused for another reason.
     */
    private static function fetchRepositoriesWithTags(
        GitlabClient $gitlab,
        int $projectId
    ) : RegistryRepositoryTagsCollection
    {
        $repositoriesWithTags = [];

        try
        {
            foreach ($gitlab->fetchRegistryRepositories($projectId) as $repository)
            {
                $tags = $gitlab->fetchRegistryTags($repository);
                $repositoriesWithTags[] = new RegistryRepositoryTags($repository, $tags);
            }
        }
        catch (ExceptionGitlabRequestFailed $exception)
        {
            if (!in_array($exception->getHttpStatus(), [403, 404], true))
            {
                throw $exception;
            }

            $repositoriesWithTags = [];
        }

        return new RegistryRepositoryTagsCollection(...$repositoriesWithTags);
    }
}
