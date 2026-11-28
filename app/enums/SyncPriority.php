<?php

/*
 * How soon a sync task runs, as its priority in the task queue: those someone asked for (e.g. with a page's button, or
 * by changing the settings) go ahead of the ones that are simply due.
 */

enum SyncPriority : int
{
    case REQUESTED = 10;
    case SCHEDULED = 0;
}
