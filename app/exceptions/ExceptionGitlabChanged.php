<?php

/*
 * The settings were changed to a different GitLab while a sync was running, so what it fetched came from the old one,
 * and was thrown away, rather than written to the cache (which was emptied for the new one).
 */

final class ExceptionGitlabChanged extends Exception
{
    public function __construct()
    {
        parent::__construct("The settings changed to a different GitLab while syncing from the old one.");
    }
}
