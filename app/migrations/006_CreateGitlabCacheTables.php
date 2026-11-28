<?php

/*
 * Creates the tables that cache what the site shows from GitLab, so its pages load from the database straight away,
 * rather than waiting for GitLab. The workers (scripts/worker.php) keep them up to date, and GitlabCache reads and
 * writes them. They only ever hold what came from the GitLab address in the settings: changing it empties them.
 *
 * - cached_project: the projects the token can see. can_see_pipelines says whether the token can see its pipelines,
 *   and has_pipeline_history whether its recent pipelines have been fetched since it was added (after which, only
 *   those that change are).
 * - cached_pipeline: the pipelines in progress, and those that finished recently, each with its jobs, as the
 *   Pipelines page's API gives them, in "data".
 * - cached_registry_image: every tag in the projects' container registries.
 * - sync_status: how each kind of sync (SyncKind) is getting on: how far through it is, when it last worked, what went
 *   wrong if it didn't, and when its page was last looked at. synced_from is when the last sync that worked started,
 *   as everything that changed in GitLab before then is in the cache.
 */

use PgSql\Connection;

class CreateGitlabCacheTables implements Programster\PgsqlMigrations\MigrationInterface
{
    public function up(Connection $connectionResource) : void
    {
        $queries = [
            'CREATE TABLE "cached_project" (
                "id" bigint PRIMARY KEY,
                "name" text NOT NULL,
                "name_with_namespace" text NOT NULL,
                "path_with_namespace" text NOT NULL,
                "description" text NOT NULL,
                "web_url" text NOT NULL,
                "has_ci_cd" boolean NOT NULL,
                "has_container_registry" boolean NOT NULL,
                "is_archived" boolean NOT NULL,
                "can_see_pipelines" boolean NOT NULL,
                "has_pipeline_history" boolean NOT NULL DEFAULT false
            )',

            'CREATE TABLE "cached_pipeline" (
                "id" bigint PRIMARY KEY,
                "project_id" bigint NOT NULL REFERENCES "cached_project" ("id") ON DELETE CASCADE,
                "is_finished" boolean NOT NULL,
                "has_active_job" boolean NOT NULL,
                "updated_at" bigint NOT NULL,
                "data" jsonb NOT NULL
            )',

            'CREATE INDEX "cached_pipeline_project_id" ON "cached_pipeline" ("project_id")',
            'CREATE INDEX "cached_pipeline_finished_updated" ON "cached_pipeline" ("is_finished", "updated_at")',

            'CREATE TABLE "cached_registry_image" (
                "project_id" bigint NOT NULL REFERENCES "cached_project" ("id") ON DELETE CASCADE,
                "repository_id" bigint NOT NULL,
                "repository_path" text NOT NULL,
                "tag_name" text NOT NULL,
                "location" text NOT NULL,
                "digest" text NULL,
                "created_at" bigint NULL,
                "total_size" bigint NULL,
                PRIMARY KEY ("project_id", "repository_id", "tag_name")
            )',

            'CREATE TABLE "sync_status" (
                "kind" text PRIMARY KEY,
                "running_since" bigint NULL,
                "num_done" integer NULL,
                "num_total" integer NULL,
                "last_finished_at" bigint NULL,
                "last_succeeded_at" bigint NULL,
                "synced_from" bigint NULL,
                "error" text NULL,
                "viewed_at" bigint NULL
            )',
        ];

        foreach ($queries as $query)
        {
            if (pg_query($connectionResource, $query) === false)
            {
                $error = pg_last_error($connectionResource);
                throw new RuntimeException("Failed to create the GitLab cache's tables: " . $error);
            }
        }
    }


    public function down(Connection $connectionResource) : void
    {
        $query = 'DROP TABLE "sync_status", "cached_registry_image", "cached_pipeline", "cached_project"';

        if (pg_query($connectionResource, $query) === false)
        {
            $error = pg_last_error($connectionResource);
            throw new RuntimeException("Failed to drop the GitLab cache's tables: " . $error);
        }
    }
}
