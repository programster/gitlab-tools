<?php

/*
 * Whether a cached project's pipeline history has been fetched: its recent pipelines, and those with jobs still
 * running or waiting. Until it has, e.g. when it's first cached, the pipelines sync looks back through them, and from
 * then on only fetches the pipelines that change.
 */

enum PipelineHistory
{
    case FETCHED;
    case NOT_FETCHED;
}
