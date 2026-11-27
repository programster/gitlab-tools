<?php

/*
 * Brings the database up to date, by running any migrations in ../migrations that haven't been run yet.
 */

require_once(__DIR__ . '/../bootstrap.php');

$migrationManager = new Programster\PgsqlMigrations\MigrationManager(
    __DIR__ . '/../migrations',
    SiteSpecific::getDb()->getResource()
);

$migrationManager->migrate();
