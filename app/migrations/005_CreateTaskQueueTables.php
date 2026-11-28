<?php

/*
 * Creates the tables of the background task queue (programster/pgsql-task-queue), in a schema of their own, which the
 * workers (scripts/worker.php) take the tasks that sync the cache from GitLab from.
 */

use PgSql\Connection;
use Programster\PgsqlTaskQueue\TaskQueue;

class CreateTaskQueueTables implements Programster\PgsqlMigrations\MigrationInterface
{
    public function up(Connection $connectionResource) : void
    {
        if (pg_query($connectionResource, TaskQueue::getCreateTablesSql()) === false)
        {
            $error = pg_last_error($connectionResource);
            throw new RuntimeException("Failed to create the task queue's tables: " . $error);
        }
    }


    public function down(Connection $connectionResource) : void
    {
        $schema = pg_escape_identifier($connectionResource, TaskQueue::DEFAULT_SCHEMA);

        if (pg_query($connectionResource, "DROP SCHEMA {$schema} CASCADE") === false)
        {
            $error = pg_last_error($connectionResource);
            throw new RuntimeException("Failed to drop the task queue's tables: " . $error);
        }
    }
}
