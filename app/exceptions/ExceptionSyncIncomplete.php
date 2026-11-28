<?php

/*
 * A sync from GitLab finished, but couldn't fetch some of what it should have (e.g. one project's registry images,
 * when GitLab gave an error for it), so the cache still has the old copy of those.
 */

final class ExceptionSyncIncomplete extends Exception
{
}
