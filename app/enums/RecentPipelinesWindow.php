<?php

/*
 * How far back the Pipelines page shows finished pipelines from, in minutes. The cache keeps the pipelines that
 * finished within the longest of them (createLongest()), so it decides how far back the pipelines sync looks.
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
     * The longest choice, which is how long the cache keeps finished pipelines for.
     */
    public static function createLongest() : self
    {
        return self::SIX_HOURS;
    }


    public function getSeconds() : int
    {
        return $this->value * 60;
    }


    /**
     * Describe it in words, e.g. "1 hour".
     */
    public function getLabel() : string
    {
        return match ($this) {
            self::FIFTEEN_MINUTES => "15 minutes",
            self::ONE_HOUR => "1 hour",
            self::SIX_HOURS => "6 hours",
        };
    }


    /**
     * Describe it in a few characters, for the page's buttons, e.g. "1h".
     */
    public function getShortLabel() : string
    {
        return match ($this) {
            self::FIFTEEN_MINUTES => "15m",
            self::ONE_HOUR => "1h",
            self::SIX_HOURS => "6h",
        };
    }
}
