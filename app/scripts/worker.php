<?php

/*
 * A worker, which runs the tasks in one of the task queues (a WorkerQueue) until it's sent SIGTERM or SIGINT: the
 * syncs that keep the cache up to date from GitLab, asking for each when it's due (see SyncScheduler), or the project
 * exports selected on the Projects page (see ExportRequester).
 * The container runs one for each queue, with docker/run-worker.sh, which starts it again if it stops, e.g.:
 *
 *     php worker.php live
 *
 * "php worker.php --list-queues" lists the queues, one per line, so the container knows which to run.
 *
 * It stops (exiting with 1) after anything unexpected, such as losing the database connection, as starting again
 * from scratch is the surest way to recover.
 */

use Programster\PgsqlTaskQueue\Exceptions\ExceptionTaskFailed;
use Programster\PgsqlTaskQueue\Exceptions\ExceptionTasksExpired;
use Programster\PgsqlTaskQueue\Worker;

require_once(__DIR__ . '/../bootstrap.php');

# The longest to wait for a task before checking whether a sync is due.
const WAIT_SECONDS = 1.0;


/**
 * @param list<string> $arguments - the script's arguments, after its name.
 */
function runWorkerScript(array $arguments) : int
{
    $argument = $arguments[0] ?? "";
    $queue = WorkerQueue::tryFrom($argument);
    $exitCode = 0;

    if ($argument === "--list-queues")
    {
        foreach (WorkerQueue::cases() as $listedQueue)
        {
            echo $listedQueue->value . PHP_EOL;
        }
    }
    elseif ($queue === null)
    {
        $getValue = function (WorkerQueue $queue) : string { return $queue->value; };
        $queueNames = implode(" or ", array_map($getValue, WorkerQueue::cases()));
        fwrite(STDERR, "Usage: php worker.php QUEUE, where QUEUE is {$queueNames}." . PHP_EOL);
        $exitCode = 2;
    }
    else
    {
        $exitCode = runWorker($queue);
    }

    return $exitCode;
}


function runWorker(WorkerQueue $queue) : int
{
    $logger = SiteSpecific::getLogger();
    $taskQueue = SiteSpecific::createWorkerTaskQueue();
    $statuses = SyncStatusRepository::create();
    $scheduler = new SyncScheduler(new SyncRequester($taskQueue), $statuses);
    $handlers = [];

    foreach (SyncKind::cases() as $kind)
    {
        if ($kind->getQueue() === $queue)
        {
            # A sync that was running when the worker last stopped will never finish.
            $statuses->markNotRunning($kind);
            $handlers[] = AbstractSyncHandler::createUsingKind($kind, $taskQueue);
        }
    }

    if ($queue === WorkerQueue::EXPORTS)
    {
        $handlers[] = new ExportProjectHandler($taskQueue);
    }

    $worker = new Worker($taskQueue, [$queue->value], ...$handlers);
    $isTerminated = false;
    $exitCode = 0;

    $terminate = function () use (&$isTerminated) : void {
        $isTerminated = true;
    };

    pcntl_async_signals(true);
    pcntl_signal(SIGTERM, $terminate);
    pcntl_signal(SIGINT, $terminate);
    $logger->info("The {$queue->value} worker started.", ['queue' => $queue->value]);

    while (!$isTerminated && $exitCode === 0)
    {
        try
        {
            $scheduler->requestDueSyncs($queue, time());

            if (!$worker->runNext())
            {
                $worker->waitForTask(WAIT_SECONDS);
            }
        }
        catch (ExceptionTasksExpired $exception)
        {
            # Their worker stopped partway through them. They're gone, and the scheduler asks for them again.
            $logger->notice($exception->getMessage(), ['queue' => $queue->value]);
        }
        catch (ExceptionTaskFailed $exception)
        {
            # The handlers record and log their own failures, so this is something unexpected.
            $logContext = ['queue' => $queue->value, 'exception' => $exception];
            $logger->error("A {$queue->value} task failed: {$exception->getMessage()}", $logContext);
        }
        catch (Throwable $exception)
        {
            $logContext = ['queue' => $queue->value, 'exception' => $exception];
            $logger->error("The {$queue->value} worker stopped: {$exception->getMessage()}", $logContext);
            $exitCode = 1;
        }
    }

    return $exitCode;
}


$scriptArguments = [];

$givenArguments = is_array($_SERVER['argv'] ?? null) ? $_SERVER['argv'] : [];

foreach (array_slice($givenArguments, 1) as $scriptArgument)
{
    if (is_string($scriptArgument))
    {
        $scriptArguments[] = $scriptArgument;
    }
}

exit(runWorkerScript($scriptArguments));
