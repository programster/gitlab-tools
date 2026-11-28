<?php

/*
 * The cached pipelines (the cached_pipeline table), each with its jobs: those in progress, and those that finished
 * recently, which the pipelines sync keeps up to date, and the Pipelines page shows. See GitlabCache.
 */

use Programster\GitlabSdk\Enums\CiStatus;
use Programster\GitlabSdk\Models\PipelineReference;
use Programster\PgsqlLib\PgSqlConnection;

final readonly class PipelineCache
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
     * Save pipelines, replacing what was cached for each. A pipeline whose project isn't cached (e.g. it was deleted
     * since the projects were last synced) is left out, as the page couldn't say which project it's in.
     */
    public function save(CachedPipelineCollection $pipelines) : void
    {
        $query =
            'INSERT INTO "cached_pipeline" ("id", "project_id", "is_finished", "has_active_job", "updated_at", "data") '
            . 'SELECT $1, $2, $3, $4, $5, $6::jsonb WHERE EXISTS (SELECT 1 FROM "cached_project" WHERE "id" = $2) '
            . 'ON CONFLICT ("id") DO UPDATE SET "is_finished" = EXCLUDED."is_finished", '
            . '"has_active_job" = EXCLUDED."has_active_job", "updated_at" = EXCLUDED."updated_at", '
            . '"data" = EXCLUDED."data"';

        foreach ($pipelines as $pipeline)
        {
            $values = [
                $pipeline->getId(),
                $pipeline->getProjectId(),
                $pipeline->isFinished(),
                $pipeline->hasActiveJob(),
                $pipeline->getUpdatedAt(),
                $pipeline->getDataJson(),
            ];

            $this->m_db->query($query, $values);
        }
    }


    /**
     * Load the cached pipelines that are still in progress, which the sync checks again each time, as their jobs can
     * change without the pipeline itself changing.
     */
    public function loadInProgressReferences() : PipelineReferenceCollection
    {
        $result = $this->m_db->query('SELECT "id", "project_id" FROM "cached_pipeline" WHERE NOT "is_finished"');
        $references = [];

        while (is_array($row = pg_fetch_assoc($result)))
        {
            $references[] = new PipelineReference((int) $row['project_id'], (int) $row['id']);
        }

        return new PipelineReferenceCollection(...$references);
    }


    /**
     * Remove pipelines, e.g. because GitLab says they've been deleted.
     */
    public function delete(int ...$pipelineIds) : void
    {
        $query = 'DELETE FROM "cached_pipeline" WHERE "id" = ANY($1::bigint[])';
        $this->m_db->query($query, [GitlabCache::createIntArrayLiteral(...$pipelineIds)]);
    }


    /**
     * Remove the pipelines that haven't changed since a time, unless they have a job running or waiting to run, so
     * the cache only keeps what the page can show: e.g. a pipeline that's waiting for a manual job that nobody started
     * is forgotten once it's older than the page's longest time window, as GitLab's own list would.
     */
    public function deleteUnchangedSince(int $time) : void
    {
        $query = 'DELETE FROM "cached_pipeline" WHERE "updated_at" < $1 AND NOT "has_active_job"';
        $this->m_db->query($query, [$time]);
    }


    /**
     * Load the pipelines the Pipelines page shows, newest first, each with its project's details: those in progress
     * (running, or waiting to run, as GitLab counts them), and the others that changed recently. A pipeline waiting
     * for someone to start a manual job, or for a scheduled time, isn't in progress, as nothing is running, so it's
     * shown with the finished ones (with its buttons).
     *
     * @param int $finishedAfter - the time to show the pipelines that aren't in progress from: those that last changed
     * after it.
     *
     * @param int $maxFinished - the most pipelines that aren't in progress to give.
     *
     * @return array{in_progress: list<array<string, mixed>>, finished: list<array<string, mixed>>,
     * num_finished_not_shown: int} - the pipelines in progress, and the newest others, as the page's API gives them,
     * and how many more others there are.
     *
     * @throws UnexpectedValueException - if a pipeline's cached details aren't a JSON object, which they always are.
     */
    public function loadForPage(int $finishedAfter, int $maxFinished) : array
    {
        $query =
            'SELECT "cached_pipeline"."updated_at", "cached_pipeline"."data", '
            . '"cached_pipeline"."data"->>\'status\' AS "status", '
            . '"cached_project"."id" AS "project_id", "cached_project"."name_with_namespace" AS "project_name", '
            . '"cached_project"."web_url" AS "project_web_url" '
            . 'FROM "cached_pipeline" JOIN "cached_project" ON "cached_project"."id" = "cached_pipeline"."project_id" '
            . 'WHERE "cached_project"."can_see_pipelines" AND "cached_project"."has_ci_cd" '
            . 'AND NOT "cached_project"."is_archived" '
            . 'ORDER BY "cached_pipeline"."id" DESC';

        $result = $this->m_db->query($query);
        $inProgress = [];
        $finished = [];
        $numFinished = 0;

        while (is_array($row = pg_fetch_assoc($result)))
        {
            $isInProgress = (CiStatus::tryFrom((string) $row['status'])?->isActive() === true);
            $isFinished = (!$isInProgress && (int) $row['updated_at'] > $finishedAfter);
            $numFinished += $isFinished ? 1 : 0;

            if ($isInProgress || ($isFinished && $numFinished <= $maxFinished))
            {
                $pipelineData = self::decodePipelineData((string) $row['data']);

                $pipelineData['project'] = [
                    'id' => (int) $row['project_id'],
                    'name' => $row['project_name'],
                    'web_url' => $row['project_web_url'],
                ];

                if ($isFinished)
                {
                    $finished[] = $pipelineData;
                }
                else
                {
                    $inProgress[] = $pipelineData;
                }
            }
        }

        return [
            'in_progress' => $inProgress,
            'finished' => $finished,
            'num_finished_not_shown' => $numFinished - count($finished),
        ];
    }


    /**
     * Decode a pipeline's cached details.
     * @return array<string, mixed>
     * @throws UnexpectedValueException - if they aren't a JSON object, which they always are.
     */
    private static function decodePipelineData(string $json) : array
    {
        try
        {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        }
        catch (JsonException $exception)
        {
            throw new UnexpectedValueException("A cached pipeline's details aren't valid JSON.", 0, $exception);
        }

        if (!is_array($data) || array_is_list($data))
        {
            throw new UnexpectedValueException("A cached pipeline's details aren't a JSON object.");
        }

        $pipelineData = [];

        foreach ($data as $key => $value)
        {
            $pipelineData[(string) $key] = $value;
        }

        return $pipelineData;
    }
}
