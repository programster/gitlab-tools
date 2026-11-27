<?php

/*
 * Creates the log table (and its log_level type) that the site's logger writes to, with pgsql-logger's own SQL, and
 * an index for the Logs page's filter by level.
 */

use PgSql\Connection;
use Programster\PgsqlLogger\PgSqlLogger;

class CreateLogTable implements Programster\PgsqlMigrations\MigrationInterface
{
    public function up(Connection $connectionResource) : void
    {
        # getCreateTablesSql() is several statements, so it's run with pg_query(), which allows that.
        $queries = [
            PgSqlLogger::getCreateTablesSql(),
            'CREATE INDEX "log_level_created_at_idx" ON "' . PgSqlLogger::DEFAULT_TABLE . '" ("level", "created_at")',
        ];

        foreach ($queries as $query)
        {
            if (pg_query($connectionResource, $query) === false)
            {
                $error = pg_last_error($connectionResource);
                throw new RuntimeException("Failed to create the log table: " . $error);
            }
        }
    }


    public function down(Connection $connectionResource) : void
    {
        $queries = [
            'DROP TABLE "' . PgSqlLogger::DEFAULT_TABLE . '"',
            'DROP TYPE "' . PgSqlLogger::DEFAULT_LEVEL_TYPE . '"',
        ];

        foreach ($queries as $query)
        {
            if (pg_query($connectionResource, $query) === false)
            {
                $error = pg_last_error($connectionResource);
                throw new RuntimeException("Failed to drop the log table: " . $error);
            }
        }
    }
}
