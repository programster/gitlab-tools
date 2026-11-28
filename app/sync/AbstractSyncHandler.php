<?php

/*
 * The base of each sync's task handler, which the workers run: it records in the sync_status table that the sync is
 * running, and how it went, so the pages can say how up to date they are, and logs a failure, once for each new
 * reason, so a GitLab that's down for an hour doesn't fill the logs with the same failure every few seconds.
 *
 * A sync's failure is recorded, rather than thrown, so the task queue sees it as handled: the scheduler asks for the
 * next sync when it's due, whichever way the last one went.
 */

use Programster\GitlabSdk\Exceptions\ExceptionGitlab;
use Programster\PgsqlTaskQueue\Task;
use Programster\PgsqlTaskQueue\TaskHandlerInterface;
use Programster\PgsqlTaskQueue\TaskQueue;

abstract class AbstractSyncHandler implements TaskHandlerInterface
{
    protected readonly TaskQueue $m_queue;


    /**
     * @param TaskQueue $queue - the queue the worker takes the task from, e.g. to extend its lease.
     */
    public function __construct(TaskQueue $queue)
    {
        $this->m_queue = $queue;
    }


    /**
     * Create the handler of a kind of sync.
     * @param SyncKind $kind - what it syncs.
     * @param TaskQueue $queue - the queue the worker takes the tasks from.
     */
    public static function createUsingKind(SyncKind $kind, TaskQueue $queue) : self
    {
        return match ($kind) {
            SyncKind::PROJECTS => new ProjectSyncHandler($queue),
            SyncKind::PIPELINES => new PipelineSyncHandler($queue),
            SyncKind::REGISTRY => new RegistrySyncHandler($queue),
        };
    }


    /**
     * What it syncs.
     */
    abstract public function getKind() : SyncKind;


    /**
     * Fetch what's changed from GitLab, and write it to the cache, with writeToCache().
     * @param GitlabConnection $connection - how to connect to GitLab, from the settings as they were when it started.
     * @param Task $task - the task it's handling, e.g. to extend its lease.
     * @param int $startedAt - when it started.
     * @return void
     * @throws ExceptionGitlabChanged - if the settings changed to a different GitLab while it ran.
     * @throws ExceptionGitlab - if GitLab couldn't be asked for something, or refused.
     * @throws ExceptionSyncIncomplete - if it couldn't fetch some of it, after fetching the rest.
     */
    abstract protected function sync(GitlabConnection $connection, Task $task, int $startedAt) : void;


    public function getType() : string
    {
        return $this->getKind()->getTaskType();
    }


    /**
     * Run the sync, recording how it went. Nothing is done if the site hasn't been set up yet.
     */
    public function handle(Task $task) : void
    {
        try
        {
            $settings = SettingsTable::getInstance()->loadSettings();
            $this->runSync($settings->getGitlabConnection(), $task);
        }
        catch (ExceptionNotConfigured)
        {
            # There's nothing to sync from until GitLab is set up on the Settings page.
        }
    }


    /**
     * Make changes to the cache in one transaction, unless the settings have changed to a different GitLab since the
     * sync started, as what it fetched came from the old one.
     *
     * @param GitlabConnection $connection - the connection the sync was given.
     *
     * @param Closure(): void $makeChanges - makes the changes.
     *
     * @return void
     *
     * @throws ExceptionGitlabChanged - if the settings are for a different GitLab now, in which case nothing changed.
     */
    protected function writeToCache(GitlabConnection $connection, Closure $makeChanges) : void
    {
        if (!GitlabCache::create()->runForConnection($connection->getGitlabUrl(), $makeChanges))
        {
            throw new ExceptionGitlabChanged();
        }
    }


    private function runSync(GitlabConnection $connection, Task $task) : void
    {
        $kind = $this->getKind();
        $statuses = SyncStatusRepository::create();
        $previousError = $statuses->load($kind)->getError();
        $logger = SiteSpecific::getLogger();
        $startedAt = time();
        $statuses->markStarted($kind, $startedAt);

        try
        {
            $this->sync($connection, $task, $startedAt);

            $markSucceeded = function () use ($statuses, $kind, $startedAt) : void {
                $statuses->markSucceeded($kind, $startedAt, time());
            };

            $this->writeToCache($connection, $markSucceeded);

            if ($previousError !== null)
            {
                $logger->info("Syncing {$kind->getDescription()} from GitLab works again.", ['kind' => $kind->value]);
            }
        }
        catch (ExceptionGitlabChanged)
        {
            # The cache was emptied for the new GitLab, which the next sync fills.
            $statuses->markNotRunning($kind);
        }
        catch (ExceptionGitlab | ExceptionSyncIncomplete $exception)
        {
            $error = $exception->getMessage();
            $statuses->markFailed($kind, $error, time());

            if ($error !== $previousError)
            {
                $logContext = ['kind' => $kind->value, 'exception' => $exception];
                $logger->warning("Couldn't sync {$kind->getDescription()} from GitLab: {$error}", $logContext);
            }
        }
        catch (Throwable $exception)
        {
            # Something other than GitLab, e.g. a bug, which is logged every time.
            $error = "Something went wrong, which the Logs page has the details of.";
            $statuses->markFailed($kind, $error, time());
            $logContext = ['kind' => $kind->value, 'exception' => $exception];
            $message = "Couldn't sync {$kind->getDescription()} from GitLab: {$exception->getMessage()}";
            $logger->error($message, $logContext);
        }
    }
}
