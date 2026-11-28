<?php

/*
 * Asks the workers to sync something from GitLab, by adding a task for it to the task queue, unless one is already
 * waiting to run (which will pick up whatever changed, as it hasn't started yet). One that's running doesn't count,
 * as it may have started before the change it's wanted for.
 */

use Programster\PgsqlTaskQueue\Task;
use Programster\PgsqlTaskQueue\TaskQueue;
use Programster\PgsqlTaskQueue\TaskStatus;

final readonly class SyncRequester
{
    private TaskQueue $m_queue;


    public function __construct(TaskQueue $queue)
    {
        $this->m_queue = $queue;
    }


    /**
     * Ask for a sync, unless one is already waiting to run.
     * @param SyncKind $kind - what to sync.
     * @param SyncPriority $priority - how soon it runs.
     * @return bool - whether a task was added (false if one was already waiting).
     */
    public function requestSync(SyncKind $kind, SyncPriority $priority) : bool
    {
        $isWaiting = false;

        foreach ($this->m_queue->fetchWithData($kind->getTaskType(), []) as $task)
        {
            $isWaiting = ($isWaiting || $task->getStatus() !== TaskStatus::RUNNING);
        }

        if (!$isWaiting)
        {
            $task = Task::create(
                $kind->getTaskType(),
                [],
                queue: $kind->getQueue()->value,
                priority: $priority->value,
                leaseSeconds: SyncKind::LEASE_SECONDS
            );

            $this->m_queue->enqueue($task);
        }

        return !$isWaiting;
    }
}
