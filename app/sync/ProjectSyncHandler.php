<?php

/*
 * Syncs the projects the token can see into the cache, noting which of them it can see the pipelines of: every one,
 * for an administrator's token, and otherwise those its user is at least a reporter in, as the jobs of other projects
 * (e.g. public ones they aren't a member of) can be hidden from them.
 */

use Programster\GitlabSdk\Enums\AccessLevel;
use Programster\PgsqlTaskQueue\Task;

final class ProjectSyncHandler extends AbstractSyncHandler
{
    public function getKind() : SyncKind
    {
        return SyncKind::PROJECTS;
    }


    protected function sync(GitlabConnection $connection, Task $task, int $startedAt) : void
    {
        $gitlab = $connection->createGitlabClient();
        $projects = $gitlab->fetchProjects();

        if ($gitlab->fetchCurrentUser()->isAdmin())
        {
            $projectsWithVisiblePipelines = $projects;
        }
        else
        {
            $projectsWithVisiblePipelines = $gitlab->fetchMemberProjects(AccessLevel::REPORTER);
        }

        $saveProjects = function () use ($projects, $projectsWithVisiblePipelines) : void {
            GitlabCache::create()->saveProjects($projects, $projectsWithVisiblePipelines);
        };

        $this->writeToCache($connection, $saveProjects);
    }
}
