<?php

/*
 * Changes the log table's created_at from the decimal(15,4) that pgsql-logger 3.0.0-alpha1 created it with, to the
 * double precision that later versions use. A double precision is PHP's native float, so it's read back exactly,
 * whereas a decimal has no PHP type that matches it, and rounds the microseconds to a 10,000th of a second.
 * PostgreSQL converts the existing timestamps, and rebuilds the indexes on the column. A table that's already a double
 * precision (e.g. one pgsql-logger 3.0.0-alpha2 created) is left as it is.
 */

use PgSql\Connection;
use Programster\PgsqlLogger\PgSqlLogger;

class ChangeLogCreatedAtToDouble implements Programster\PgsqlMigrations\MigrationInterface
{
    public function up(Connection $connectionResource) : void
    {
        $this->changeType($connectionResource, "DOUBLE PRECISION");
    }


    public function down(Connection $connectionResource) : void
    {
        $this->changeType($connectionResource, "DECIMAL(15,4)");
    }


    private function changeType(Connection $connectionResource, string $type) : void
    {
        $table = pg_escape_identifier($connectionResource, PgSqlLogger::DEFAULT_TABLE);
        $query = "ALTER TABLE {$table} ALTER COLUMN \"created_at\" TYPE {$type}";

        if (pg_query($connectionResource, $query) === false)
        {
            $error = pg_last_error($connectionResource);
            throw new RuntimeException("Failed to change the log table's created_at to {$type}: " . $error);
        }
    }
}
