<?php

/*
 * How far back the Pipelines page shows finished pipelines from, in minutes. Each finished pipeline shown costs a
 * request to GitLab on every check, so the longest is kept short.
 */

enum RecentPipelinesWindow : int
{
    case FIFTEEN_MINUTES = 15;
    case ONE_HOUR = 60;
    case SIX_HOURS = 360;


    /**
     * The choice the page starts with.
     */
    public static function createDefault() : self
    {
        return self::ONE_HOUR;
    }


    /**
     * Describe it for the page's dropdown, e.g. "1 hour".
     */
    public function getLabel() : string
    {
        return match ($this) {
            self::FIFTEEN_MINUTES => "15 minutes",
            self::ONE_HOUR => "1 hour",
            self::SIX_HOURS => "6 hours",
        };
    }
}
