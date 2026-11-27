<?php

/*
 * Which issues to fetch, by their state.
 */

namespace Programster\GitlabSdk\Enums;

enum IssueStateFilter : string
{
    case ALL = "all";
    case OPENED = "opened";
    case CLOSED = "closed";
}
