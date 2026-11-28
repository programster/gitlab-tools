<?php

/*
 * Creates the .env file from the container's environment variables, as Apache doesn't pass them on to PHP. If a
 * required one is missing, it says which, and exits with 1, without writing anything.
 * Call it with: php create-env-file.php [output filepath]
 */

# The connection to GitLab is set up on the site's Settings page, and kept in the database.
const REQUIRED_ENV_VARS = [
    "ENVIRONMENT",
    "POSTGRES_HOST",
    "POSTGRES_DB",
    "POSTGRES_USER",
    "POSTGRES_PASSWORD",
    "ADMIN_PASSWORD",
];

# The shortest the admin password may be, as anyone who can reach the site can try to guess it. Kept in step with
# App\Auth\AdminPassword::MIN_LENGTH, which checks it again when the site uses it.
const MIN_ADMIN_PASSWORD_LENGTH = 16;


/**
 * Quote a value for the .env file, so it's read back exactly as it is, whatever characters it has.
 * @throws InvalidArgumentException - if it has a line break, which a .env file can't hold on one line.
 */
function quoteValue(string $name, string $value) : string
{
    if (preg_match('/[\r\n]/', $value) === 1)
    {
        throw new InvalidArgumentException("The {$name} environment variable mustn't contain a line break.");
    }

    # Symfony's Dotenv reads single-quoted text literally, and joins quoted pieces that sit next to each other, as a
    # shell does. So each piece between single quotes is single-quoted, and each single quote is written as "'", as a
    # double-quoted value would have its backslashes and dollar signs interpreted.
    $quotedPieces = [];

    foreach (explode("'", $value) as $piece)
    {
        $quotedPieces[] = "'{$piece}'";
    }

    return implode('"\'"', $quotedPieces);
}


function main(string $outputFilepath) : void
{
    $lines = [];
    $missingNames = [];

    foreach (REQUIRED_ENV_VARS as $name)
    {
        $value = getenv($name);

        if ($value !== false)
        {
            $lines[] = "{$name}=" . quoteValue($name, $value);
        }
        else
        {
            $missingNames[] = $name;
        }
    }

    $adminPassword = getenv("ADMIN_PASSWORD");

    if ($adminPassword !== false && strlen($adminPassword) < MIN_ADMIN_PASSWORD_LENGTH)
    {
        $message = "ADMIN_PASSWORD must be at least " . MIN_ADMIN_PASSWORD_LENGTH . " characters long.";
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }

    if (count($missingNames) > 0)
    {
        # Only the names, never the values, as they include secrets, and this ends up in the container's logs.
        fwrite(STDERR, "Missing required environment variables:" . PHP_EOL);

        foreach ($missingNames as $missingName)
        {
            fwrite(STDERR, " - {$missingName}" . PHP_EOL);
        }

        exit(1);
    }

    if (file_put_contents($outputFilepath, implode(PHP_EOL, $lines) . PHP_EOL) === false)
    {
        fwrite(STDERR, "Couldn't write {$outputFilepath}" . PHP_EOL);
        exit(1);
    }
}


if (count($argv) < 2)
{
    fwrite(STDERR, "Missing expected output filepath as parameter." . PHP_EOL);
    exit(1);
}

main($argv[1]);
