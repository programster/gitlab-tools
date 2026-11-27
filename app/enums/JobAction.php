<?php

/*
 * What the Pipelines page can do to a job, as the last part of its endpoint's path, e.g.
 * POST /api/projects/3/jobs/5/cancel.
 */

enum JobAction : string
{
    case CANCEL = "cancel";
    case RETRY = "retry";
    case PLAY = "play";
}
