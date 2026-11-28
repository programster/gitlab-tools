<?php

/*
 * Creates the sign_in_failure table, which records each wrong admin password, by the address it came from, so too
 * many from one address in a while can be refused (see App\Auth\SignInThrottle).
 */

use PgSql\Connection;

class CreateSignInFailureTable implements Programster\PgsqlMigrations\MigrationInterface
{
    public function up(Connection $connectionResource) : void
    {
        $queries = [
            'CREATE TABLE "sign_in_failure" (
                "id" bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                "ip_address" text NOT NULL,
                "failed_at" bigint NOT NULL
            )',

            'CREATE INDEX "sign_in_failure_ip_address_failed_at" ON "sign_in_failure" ("ip_address", "failed_at")',
        ];

        foreach ($queries as $query)
        {
            if (pg_query($connectionResource, $query) === false)
            {
                $error = pg_last_error($connectionResource);
                throw new RuntimeException("Failed to create the sign_in_failure table: " . $error);
            }
        }
    }


    public function down(Connection $connectionResource) : void
    {
        if (pg_query($connectionResource, 'DROP TABLE "sign_in_failure"') === false)
        {
            $error = pg_last_error($connectionResource);
            throw new RuntimeException("Failed to drop the sign_in_failure table: " . $error);
        }
    }
}
