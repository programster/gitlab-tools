<?php

/*
 * The task queues the workers (scripts/worker.php) take tasks from, each with a worker of its own, so a long sync
 * (e.g. of every registry image) never holds up the quick ones that keep the Pipelines page live, and neither holds up
 * the project exports that were asked for.
 */

enum WorkerQueue : string
{
    # The quick syncs: the projects, and the pipelines.
    case LIVE = 'live';

    # The slow syncs, which can take many minutes: the registry images.
    case BULK = 'bulk';

    # Asking GitLab to export the projects selected on the Projects page, spaced out to stay within its rate limit.
    case EXPORTS = 'exports';
}
