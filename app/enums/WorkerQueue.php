<?php

/*
 * The task queues the workers (scripts/worker.php) take sync tasks from, each with a worker of its own, so a long sync
 * (e.g. of every registry image) never holds up the quick ones that keep the Pipelines page live.
 */

enum WorkerQueue : string
{
    # The quick syncs: the projects, and the pipelines.
    case LIVE = 'live';

    # The slow syncs, which can take many minutes: the registry images.
    case BULK = 'bulk';
}
