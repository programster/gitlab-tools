<?php

/*
 * A member's role in a GitLab project or group, as the access level GitLab's API uses for it.
 */

namespace Programster\GitlabSdk\Enums;

enum AccessLevel : int
{
    case GUEST = 10;
    case PLANNER = 15;
    case REPORTER = 20;
    case DEVELOPER = 30;
    case MAINTAINER = 40;
    case OWNER = 50;
}
