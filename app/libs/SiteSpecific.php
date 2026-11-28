<?php

/*
 * The site's shared resources, each created the first time it's needed, and reused after that.
 */

use Programster\GitlabSdk\GitlabClient;
use Programster\Log\CachingLoggerFactory;
use Programster\Log\FailoverLogger;
use Programster\Log\FileFormat;
use Programster\Log\FileLogger;
use Programster\Log\LogLevel;
use Programster\Log\MinLevelLogger;
use Programster\PgsqlLib\PgSqlConnection;
use Programster\PgsqlLogger\PgSqlLogger;
use Programster\PgsqlTaskQueue\TaskQueue;
use Psr\Log\LoggerInterface;

final class SiteSpecific
{
    # Where the logs go when the database can't be logged to, e.g. while it's down.
    public const string FALLBACK_LOG_FILE = "/var/log/gitlab-tools/app-logs.json";

    private static ?PgSqlConnection $s_db = null;
    private static ?SiteSettings $s_settings = null;
    private static ?GitlabClient $s_gitlabClient = null;
    private static ?LoggerInterface $s_logger = null;
    private static ?TaskQueue $s_taskQueue = null;


    /**
     * Get the connection to the database, which is opened the first time, and kept for the rest of the request.
     * @throws Programster\PgsqlLib\Exceptions\ExceptionConnectionError - if it can't connect, saying why.
     */
    public static function getDb() : PgSqlConnection
    {
        if (self::$s_db === null)
        {
            self::$s_db = self::createDbConnection();
        }

        return self::$s_db;
    }


    /**
     * Get the saved settings, which are loaded from the database the first time, and kept for the rest of the request.
     * @throws ExceptionNotConfigured - if none have been saved yet.
     */
    public static function getSettings() : SiteSettings
    {
        if (self::$s_settings === null)
        {
            self::$s_settings = SettingsTable::getInstance()->loadSettings();
        }

        return self::$s_settings;
    }


    /**
     * Get a GitLab client for the saved settings, which is created the first time, and kept for the rest of the
     * request.
     *
     * @throws ExceptionNotConfigured - if no settings have been saved yet.
     */
    public static function getGitlabClient() : GitlabClient
    {
        if (self::$s_gitlabClient === null)
        {
            self::$s_gitlabClient = self::getSettings()->getGitlabConnection()->createGitlabClient();
        }

        return self::$s_gitlabClient;
    }


    /**
     * Get the background task queue, on the request's database connection, e.g. to ask the workers for a sync, which
     * is created the first time, and kept for the rest of the request. A worker uses createWorkerTaskQueue() instead.
     */
    public static function getTaskQueue() : TaskQueue
    {
        if (self::$s_taskQueue === null)
        {
            self::$s_taskQueue = new TaskQueue(self::getDb());
        }

        return self::$s_taskQueue;
    }


    /**
     * Create the background task queue on a database connection of its own, as a worker needs, since it listens for
     * notifications on it.
     *
     * @throws Programster\PgsqlLib\Exceptions\ExceptionConnectionError - if it can't connect, saying why.
     */
    public static function createWorkerTaskQueue() : TaskQueue
    {
        return new TaskQueue(self::createDbConnection());
    }


    /**
     * Get the site's logger, which is created the first time, and kept for the rest of the request. It logs to the
     * log table (shown on the Logs page), on a connection of its own, so a log written in a transaction that's rolled
     * back isn't lost with it. If the database can't be logged to, it logs to FALLBACK_LOG_FILE instead, and tries the
     * database again later. Debug logs are only kept in the dev environment.
     */
    public static function getLogger() : LoggerInterface
    {
        if (self::$s_logger === null)
        {
            $minimumLevel = (ENVIRONMENT === "dev") ? LogLevel::DEBUG : LogLevel::INFO;

            $createDatabaseLogger = function () : LoggerInterface {
                return new PgSqlLogger(self::createDbConnection()->getResource());
            };

            $createFileLogger = function () : LoggerInterface {
                return new FileLogger(self::FALLBACK_LOG_FILE, fileFormat: FileFormat::JSON);
            };

            $failoverLogger = FailoverLogger::create(
                new CachingLoggerFactory($createDatabaseLogger),
                new CachingLoggerFactory($createFileLogger)
            );

            self::$s_logger = new MinLevelLogger($minimumLevel, $failoverLogger);
        }

        return self::$s_logger;
    }


    /**
     * Open a new, independent connection to the database.
     * @throws Programster\PgsqlLib\Exceptions\ExceptionConnectionError - if it can't connect, saying why.
     */
    private static function createDbConnection() : PgSqlConnection
    {
        return PgSqlConnection::create(
            host: POSTGRES_HOST,
            dbName: POSTGRES_DB,
            user: POSTGRES_USER,
            password: POSTGRES_PASSWORD,
            forceNew: true
        );
    }
}
