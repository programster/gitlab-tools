<?php

/*
 * The kinds of data the workers sync from GitLab into the cache, each as its own type of task, and with its own row in
 * the sync_status table. The value is that row's "kind".
 */

enum SyncKind : string
{
    case PROJECTS = 'projects';
    case PIPELINES = 'pipelines';
    case REGISTRY = 'registry';

    # How long a worker has to finish a sync, after which the task queue gives up on it (e.g. if the worker was
    # killed). The registry's sync extends its lease after each project, so this only needs to cover one of those.
    public const int LEASE_SECONDS = 600;


    /**
     * The type of task that syncs it, as the task queue knows it.
     */
    public function getTaskType() : string
    {
        return "sync-{$this->value}";
    }


    /**
     * The queue its tasks go in, and so which worker runs them.
     */
    public function getQueue() : WorkerQueue
    {
        return match ($this) {
            self::PROJECTS, self::PIPELINES => WorkerQueue::LIVE,
            self::REGISTRY => WorkerQueue::BULK,
        };
    }


    /**
     * What it syncs, to go in a sentence, e.g. "Couldn't sync the registry images".
     */
    public function getDescription() : string
    {
        return match ($this) {
            self::PROJECTS => "the projects",
            self::PIPELINES => "the pipelines",
            self::REGISTRY => "the registry images",
        };
    }
}
