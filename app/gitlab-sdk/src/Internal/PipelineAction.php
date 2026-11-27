<?php

/*
 * The actions GitLab's pipelines API can take on a pipeline, as the last part of each one's path. For the SDK's own use
 * only.
 */

namespace Programster\GitlabSdk\Internal;

enum PipelineAction : string
{
    case CANCEL = "cancel";
    case RETRY = "retry";
}
