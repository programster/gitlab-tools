<?php

/*
 * The site's settings haven't been saved yet, so it can't connect to GitLab. Pages send the user to the Settings page,
 * and the API responds with a 409.
 */

final class ExceptionNotConfigured extends Exception
{
    public function __construct()
    {
        parent::__construct("Gitlab Tools hasn't been set up yet. Please enter its settings on the Settings page.");
    }
}
