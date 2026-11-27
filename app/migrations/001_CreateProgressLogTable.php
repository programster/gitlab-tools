<?php

/*
 * Creates the progress_log table, which keeps track of how much work has been done on each project over time, for its
 * burndown chart.
 */

use PgSql\Connection;

class CreateProgressLogTable implements Programster\PgsqlMigrations\MigrationInterface
{
    public function up(Connection $connectionResource) : void
    {
        $queries = [
            'CREATE TABLE "progress_log" (
                "id" uuid PRIMARY KEY,
                "project_id" integer NOT NULL,
                "seconds_remaining" bigint NOT NULL,
                "seconds_worked" bigint NOT NULL,
                "open_issues" integer NOT NULL,
                "closed_issues" integer NOT NULL,
                "recorded_at" bigint NOT NULL
            )',
            'CREATE INDEX "progress_log_project_id_recorded_at" ON "progress_log" ("project_id", "recorded_at")',
        ];

        foreach ($queries as $query)
        {
            if (pg_query($connectionResource, $query) === false)
            {
                $error = pg_last_error($connectionResource);
                throw new RuntimeException("Failed to create the progress_log table: " . $error);
            }
        }
    }


    public function down(Connection $connectionResource) : void
    {
        if (pg_query($connectionResource, 'DROP TABLE "progress_log"') === false)
        {
            throw new RuntimeException("Failed to drop the progress_log table: " . pg_last_error($connectionResource));
        }
    }
}
