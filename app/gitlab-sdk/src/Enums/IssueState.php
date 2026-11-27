<?php

/*
 * The state an issue is in.
 */

namespace Programster\GitlabSdk\Enums;

enum IssueState : string
{
    case OPENED = "opened";
    case CLOSED = "closed";
}
