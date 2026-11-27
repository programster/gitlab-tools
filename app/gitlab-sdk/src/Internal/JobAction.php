<?php

/*
 * The actions GitLab's jobs API can take on a job, as the last part of each one's path. For the SDK's own use only.
 */

namespace Programster\GitlabSdk\Internal;

enum JobAction : string
{
    case CANCEL = "cancel";
    case RETRY = "retry";
    case PLAY = "play";
}
