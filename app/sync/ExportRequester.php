<?php

/*
 * Queues project exports for the exports worker to ask GitLab for (see ExportProjectHandler), spaced out so they stay
 * within GitLab's rate limit on project exports (by default, 6 a minute for each user), however many are selected at
 * once. The worker asks for each when its time comes, so the page that queued them doesn't have to stay open.
 */

use Programster\PgsqlTaskQueue\Task;
use Programster\PgsqlTaskQueue\TaskQueue;
use Programster\PgsqlTaskQueue\TaskStatus;

final readonly class ExportRequester
{
    # The type of task that asks GitLab for an export.
    public const string TASK_TYPE = 'export-project';

    # How long to leave between asking for one export and the next.
    public const int INTERVAL_SECONDS = 10;

    private TaskQueue $m_queue;


    public function __construct(TaskQueue $queue)
    {
        $this->m_queue = $queue;
    }


    /**
     * Queue exports of projects, each INTERVAL_SECONDS after the one before (and after any already queued). A project
     * that's already queued isn't queued again.
     *
     * @param int ...$projectIds - the projects to export.
     *
     * @return int - how many were queued (not counting those that were already).
     */
    public function requestExports(int ...$projectIds) : int
    {
        $queued = $this->loadQueued();
        $queuedProjectIds = [];
        $nextAt = time();
        $tasks = [];

        foreach ($queued as $queuedExport)
        {
            $queuedProjectIds[$queuedExport->getProjectId()] = true;
            $nextAt = max($nextAt, $queuedExport->getAvailableAt() + self::INTERVAL_SECONDS);
        }

        foreach (array_unique($projectIds) as $projectId)
        {
            if (!isset($queuedProjectIds[$projectId]))
            {
                $tasks[] = self::createTask($projectId, $nextAt);
                $nextAt += self::INTERVAL_SECONDS;
            }
        }

        if (count($tasks) > 0)
        {
            $this->m_queue->enqueue(...$tasks);
        }

        return count($tasks);
    }


    /**
     * Queue an export again, after GitLab refused it for being asked for too soon (its rate limit).
     */
    public function requestAgainLater(int $projectId, int $delaySeconds) : void
    {
        $this->m_queue->enqueue(self::createTask($projectId, time() + $delaySeconds));
    }


    /**
     * Load the exports waiting to be asked for, soonest first. One that's being asked for right now is left out.
     */
    public function loadQueued() : QueuedExportCollection
    {
        $queued = [];

        foreach ($this->m_queue->fetchWithData(self::TASK_TYPE, []) as $task)
        {
            $projectId = $task->getData()['project_id'] ?? null;
            $availableAt = $task->getAvailableAt()?->getTimestamp() ?? $task->getCreatedAt()->getTimestamp();

            if (is_int($projectId) && $task->getStatus() !== TaskStatus::RUNNING)
            {
                $queued[] = new QueuedExport($projectId, $availableAt);
            }
        }

        $compareSoonestFirst = function (QueuedExport $a, QueuedExport $b) : int {
            return $a->getAvailableAt() <=> $b->getAvailableAt();
        };

        usort($queued, $compareSoonestFirst);
        return new QueuedExportCollection(...$queued);
    }


    private static function createTask(int $projectId, int $availableAt) : Task
    {
        return Task::create(
            self::TASK_TYPE,
            ['project_id' => $projectId],
            queue: WorkerQueue::EXPORTS->value,
            notBefore: new DateTimeImmutable("@{$availableAt}"),
            leaseSeconds: 300
        );
    }
}
