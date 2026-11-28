<?php

/*
 * Empties the cached pipelines, and has the pipelines sync fetch every project's recent pipelines again, so each
 * cached pipeline has the details added since they were cached (its commit's title), rather than only those that
 * change from now on.
 */

use PgSql\Connection;

class RefetchCachedPipelines implements Programster\PgsqlMigrations\MigrationInterface
{
    public function up(Connection $connectionResource) : void
    {
        $this->refetch($connectionResource);
    }


    public function down(Connection $connectionResource) : void
    {
        # The pipelines are fetched again either way, which works for the older code too.
        $this->refetch($connectionResource);
    }


    private function refetch(Connection $connectionResource) : void
    {
        $queries = [
            'DELETE FROM "cached_pipeline"',
            'UPDATE "cached_project" SET "has_pipeline_history" = false',
        ];

        foreach ($queries as $query)
        {
            if (pg_query($connectionResource, $query) === false)
            {
                $error = pg_last_error($connectionResource);
                throw new RuntimeException("Failed to empty the cached pipelines: " . $error);
            }
        }
    }
}
