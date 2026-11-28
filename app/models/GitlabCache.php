<?php

/*
 * The cache of what the site shows from GitLab, kept in the database so the pages load straight away, rather than
 * waiting for GitLab: the projects (here), their pipelines (PipelineCache) and their registry images
 * (RegistryImageCache), and how each kind of sync is getting on (SyncStatusRepository).
 *
 * The cache only ever holds what came from the GitLab address in the settings. Saving a different address empties it
 * (clearAll(), in the same transaction), and every sync writes its changes with runForConnection(), which only writes
 * them if the address is still the one the sync fetched them from. The two lock the settings row, so neither can
 * happen in the middle of the other: a sync that was running when the address changed throws its changes away.
 */

use Programster\GitlabSdk\Collections\ProjectCollection;
use Programster\GitlabSdk\Models\Project;
use Programster\PgsqlLib\PgSqlConnection;

final readonly class GitlabCache
{
    private PgSqlConnection $m_db;


    public function __construct(PgSqlConnection $db)
    {
        $this->m_db = $db;
    }


    public static function create() : self
    {
        return new self(SiteSpecific::getDb());
    }


    /**
     * Make changes to the cache in one transaction, but only if the settings are still for the GitLab address the
     * changes came from. The settings row is locked until they're committed, so the address can't change meanwhile.
     *
     * @param string $gitlabUrl - the address the changes came from, as GitlabConnection::getGitlabUrl() gives it.
     *
     * @param Closure(): void $makeChanges - makes the changes, on this connection (SiteSpecific::getDb()).
     *
     * @return bool - whether they were made (false if the address has changed, or there are no settings any more).
     *
     * @throws Throwable - whatever $makeChanges throws, after rolling back.
     */
    public function runForConnection(string $gitlabUrl, Closure $makeChanges) : bool
    {
        $this->m_db->query('BEGIN');

        try
        {
            $result = $this->m_db->query('SELECT "gitlab_url" FROM "settings" FOR SHARE');
            $row = pg_fetch_assoc($result);
            $isSameGitlab = (is_array($row) && $row['gitlab_url'] === $gitlabUrl);

            if ($isSameGitlab)
            {
                $makeChanges();
                $this->m_db->query('COMMIT');
            }
            else
            {
                $this->m_db->query('ROLLBACK');
            }
        }
        catch (Throwable $exception)
        {
            $this->m_db->query('ROLLBACK');
            throw $exception;
        }

        return $isSameGitlab;
    }


    /**
     * Empty the cache, and forget how each kind of sync was getting on, so everything is fetched again from scratch,
     * e.g. when the settings change to a different GitLab. Call it in the same transaction as saving the settings.
     */
    public function clearAll() : void
    {
        # The pipelines and registry images go with their projects.
        $this->m_db->query('DELETE FROM "cached_project"');
        (new SyncStatusRepository($this->m_db))->deleteAll();
    }


    /**
     * Replace the cached projects with those the token can see now. Those it no longer can are removed, with their
     * pipelines and images. Each project that was already cached keeps whether its pipeline history has been fetched.
     *
     * @param ProjectCollection $projects - every project the token can see.
     *
     * @param ProjectCollection $projectsWithVisiblePipelines - those whose pipelines the token can see (all of them
     * for an administrator, otherwise those its user is at least a reporter in).
     *
     * @return void
     */
    public function saveProjects(ProjectCollection $projects, ProjectCollection $projectsWithVisiblePipelines) : void
    {
        $pipelineProjectIds = [];
        $projectIds = [];

        foreach ($projectsWithVisiblePipelines as $project)
        {
            $pipelineProjectIds[$project->getId()] = true;
        }

        $query =
            'INSERT INTO "cached_project" ("id", "name", "name_with_namespace", "path_with_namespace", "description", '
            . '"web_url", "has_ci_cd", "has_container_registry", "is_archived", "can_see_pipelines") '
            . 'VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10) '
            . 'ON CONFLICT ("id") DO UPDATE SET "name" = EXCLUDED."name", '
            . '"name_with_namespace" = EXCLUDED."name_with_namespace", '
            . '"path_with_namespace" = EXCLUDED."path_with_namespace", "description" = EXCLUDED."description", '
            . '"web_url" = EXCLUDED."web_url", "has_ci_cd" = EXCLUDED."has_ci_cd", '
            . '"has_container_registry" = EXCLUDED."has_container_registry", "is_archived" = EXCLUDED."is_archived", '
            . '"can_see_pipelines" = EXCLUDED."can_see_pipelines"';

        foreach ($projects as $project)
        {
            $projectIds[] = $project->getId();

            $values = [
                $project->getId(),
                $project->getName(),
                $project->getNameWithNamespace(),
                $project->getPathWithNamespace(),
                $project->getDescription(),
                $project->getWebUrl(),
                $project->hasCiCd(),
                $project->hasContainerRegistry(),
                $project->isArchived(),
                isset($pipelineProjectIds[$project->getId()]),
            ];

            $this->m_db->query($query, $values);
        }

        $this->m_db->query('DELETE FROM "cached_project" WHERE NOT ("id" = ANY($1::bigint[]))', [
            self::createIntArrayLiteral(...$projectIds),
        ]);
    }


    /**
     * Load the cached projects that can have pipelines the token can see: those with CI/CD turned on, which aren't
     * archived, and whose pipelines it can see, split by whether their pipeline history has been fetched yet.
     *
     * @param PipelineHistory $history - whether to load those whose history has been fetched, or those whose hasn't.
     *
     * @return ProjectCollection
     */
    public function loadPipelineProjects(PipelineHistory $history) : ProjectCollection
    {
        $hasHistory = match ($history) {
            PipelineHistory::FETCHED => true,
            PipelineHistory::NOT_FETCHED => false,
        };

        $query =
            'SELECT * FROM "cached_project" WHERE "can_see_pipelines" AND "has_ci_cd" AND NOT "is_archived" '
            . 'AND "has_pipeline_history" = $1 ORDER BY "id"';

        return $this->loadProjects($query, [$hasHistory]);
    }


    /**
     * Count the cached projects whose pipelines the Pipelines page shows.
     */
    public function countPipelineProjects() : int
    {
        $query =
            'SELECT COUNT(*) AS "num_projects" FROM "cached_project" '
            . 'WHERE "can_see_pipelines" AND "has_ci_cd" AND NOT "is_archived"';

        $row = pg_fetch_assoc($this->m_db->query($query));
        return is_array($row) ? (int) $row['num_projects'] : 0;
    }


    /**
     * Record that projects' pipeline history has been fetched, so only their pipelines that change are fetched now.
     */
    public function markPipelineHistoryFetched(int ...$projectIds) : void
    {
        $query = 'UPDATE "cached_project" SET "has_pipeline_history" = true WHERE "id" = ANY($1::bigint[])';
        $this->m_db->query($query, [self::createIntArrayLiteral(...$projectIds)]);
    }


    /**
     * Find a cached project's path, e.g. "programster/gitlab-tools", to name its export after.
     * @return string - its path, or an empty string if it isn't cached (e.g. it's newer than the last projects sync).
     */
    public function findProjectPath(int $projectId) : string
    {
        $query = 'SELECT "path_with_namespace" FROM "cached_project" WHERE "id" = $1';
        $result = $this->m_db->query($query, [$projectId]);
        $row = pg_fetch_assoc($result);
        return is_array($row) ? (string) $row['path_with_namespace'] : "";
    }


    /**
     * Load the cached projects with any of the IDs. Those that aren't cached are left out.
     */
    public function loadProjectsUsingIds(int ...$projectIds) : ProjectCollection
    {
        $query = 'SELECT * FROM "cached_project" WHERE "id" = ANY($1::bigint[]) ORDER BY "id"';
        return $this->loadProjects($query, [self::createIntArrayLiteral(...$projectIds)]);
    }


    /**
     * Load the cached projects whose container registry isn't turned off, so may have images.
     */
    public function loadRegistryProjects() : ProjectCollection
    {
        return $this->loadProjects('SELECT * FROM "cached_project" WHERE "has_container_registry" ORDER BY "id"', []);
    }


    /**
     * Write a list of integers as a PostgreSQL array, e.g. "{1,2,3}", to send as one parameter.
     */
    public static function createIntArrayLiteral(int ...$values) : string
    {
        return "{" . implode(",", $values) . "}";
    }


    /**
     * @param string $query - a query of the cached_project table, which selects every column.
     * @param list<bool|int|string> $params - its values.
     * @return ProjectCollection
     */
    private function loadProjects(string $query, array $params) : ProjectCollection
    {
        $result = $this->m_db->query($query, $params);
        $projects = [];

        while (is_array($row = pg_fetch_assoc($result)))
        {
            $projects[] = new Project(
                (int) $row['id'],
                (string) $row['name'],
                (string) $row['name_with_namespace'],
                (string) $row['path_with_namespace'],
                (string) $row['description'],
                (string) $row['web_url'],
                ($row['has_container_registry'] === 't'),
                ($row['has_ci_cd'] === 't'),
                ($row['is_archived'] === 't')
            );
        }

        return new ProjectCollection(...$projects);
    }
}
