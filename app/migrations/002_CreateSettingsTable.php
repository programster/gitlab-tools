<?php

/*
 * Creates the settings table, which holds the site's one row of settings, entered on its Settings page: how to
 * connect to GitLab, and the address GitLab can reach the site at.
 */

use PgSql\Connection;

class CreateSettingsTable implements Programster\PgsqlMigrations\MigrationInterface
{
    public function up(Connection $connectionResource) : void
    {
        $queries = [
            'CREATE TABLE "settings" (
                "id" uuid PRIMARY KEY,
                "gitlab_url" text NOT NULL,
                "access_token" text NOT NULL,
                "allow_plain_http" boolean NOT NULL,
                "public_url" text NOT NULL,
                "webhook_secret" char(64) NOT NULL,
                "updated_at" bigint NOT NULL
            )',

            # Every row has the same value for this index, so it can only ever hold one row.
            'CREATE UNIQUE INDEX "settings_single_row" ON "settings" ((true))',
        ];

        foreach ($queries as $query)
        {
            if (pg_query($connectionResource, $query) === false)
            {
                $error = pg_last_error($connectionResource);
                throw new RuntimeException("Failed to create the settings table: " . $error);
            }
        }
    }


    public function down(Connection $connectionResource) : void
    {
        if (pg_query($connectionResource, 'DROP TABLE "settings"') === false)
        {
            throw new RuntimeException("Failed to drop the settings table: " . pg_last_error($connectionResource));
        }
    }
}
