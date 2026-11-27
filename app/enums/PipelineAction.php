<?php

/*
 * What the Pipelines page can do to a pipeline, as the last part of its endpoint's path, e.g.
 * POST /api/projects/3/pipelines/90/cancel.
 */

enum PipelineAction : string
{
    case CANCEL = "cancel";
    case RETRY = "retry";
}
