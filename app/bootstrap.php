<?php

/*
 * Sets up everything a request or script needs: the autoloaders, and the settings from the .env file, which are
 * defined as constants of the same names.
 */

require_once(__DIR__ . '/vendor/autoload.php');

if (!file_exists(__DIR__ . '/.env'))
{
    throw new Exception("Missing the required environment file: " . __DIR__ . "/.env");
}

$dotEnv = new Symfony\Component\Dotenv\Dotenv();
$dotEnv->load(__DIR__ . '/.env');

# The connection to GitLab is set up on the Settings page, and kept in the database.
$requiredVars = [
    "ENVIRONMENT",
    "POSTGRES_HOST",
    "POSTGRES_DB",
    "POSTGRES_USER",
    "POSTGRES_PASSWORD",
    "ADMIN_PASSWORD",
];

foreach ($requiredVars as $requiredVar)
{
    $value = $_ENV[$requiredVar] ?? getenv($requiredVar);

    if ($value === false)
    {
        throw new Exception("Missing required environment variable: " . $requiredVar);
    }

    define($requiredVar, $value);
}

new Programster\Autoloader\Autoloader([
    __DIR__ . '/controllers',
    __DIR__ . '/collections',
    __DIR__ . '/enums',
    __DIR__ . '/exceptions',
    __DIR__ . '/libs',
    __DIR__ . '/models',
    __DIR__ . '/sync',
    __DIR__ . '/views',
    __DIR__ . '/views/pages',
    __DIR__ . '/views/partials',
]);
