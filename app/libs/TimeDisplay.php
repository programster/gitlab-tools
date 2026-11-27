<?php

/*
 * Shows times on the site's pages, which are all in UK time, and describes how long ago they were.
 */

final class TimeDisplay
{
    # The time zone every time on the site is shown in. Times are always stored as UTC Unix timestamps.
    public const string TIME_ZONE = "Europe/London";


    /**
     * Show a timestamp as a date and time in UK time, e.g. "2026-11-27 10:47:38 GMT".
     * @param float $timestamp - a UTC Unix timestamp.
     * @param bool $showMilliseconds - whether to show the milliseconds too, e.g. "10:47:38.229".
     */
    public static function format(float $timestamp, bool $showMilliseconds = false) : string
    {
        $format = $showMilliseconds ? "Y-m-d H:i:s.v T" : "Y-m-d H:i:s T";
        return self::createDateTime($timestamp)->format($format);
    }


    /**
     * Show a timestamp as the value of a datetime-local input, in UK time, e.g. "2026-11-27T10:47".
     */
    public static function formatForInput(float $timestamp) : string
    {
        return self::createDateTime($timestamp)->format("Y-m-d\\TH:i");
    }


    /**
     * Read the value of a datetime-local input, in UK time, e.g. "2026-11-27T10:47" or "2026-11-27T10:47:38".
     * @return float - the UTC Unix timestamp.
     * @throws ExceptionInvalidRequest - if it isn't a date and time in that form.
     */
    public static function parseInput(string $value) : float
    {
        $timeZone = new DateTimeZone(self::TIME_ZONE);
        $dateTime = DateTimeImmutable::createFromFormat("!Y-m-d\\TH:i:s", $value, $timeZone);

        if ($dateTime === false)
        {
            $dateTime = DateTimeImmutable::createFromFormat("!Y-m-d\\TH:i", $value, $timeZone);
        }

        if ($dateTime === false)
        {
            $message = json_encode($value) . " isn't a date and time, such as 2026-11-27T10:47.";
            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::INVALID_LOG_FILTER);
        }

        return (float) $dateTime->getTimestamp();
    }


    /**
     * Describe how long ago a timestamp was, e.g. "just now", "5 minutes ago" or "3 days ago".
     */
    public static function describeAgo(float $timestamp) : string
    {
        $seconds = (int) max(time() - $timestamp, 0);

        $units = [
            [365 * 86400, "year"],
            [30 * 86400, "month"],
            [7 * 86400, "week"],
            [86400, "day"],
            [3600, "hour"],
            [60, "minute"],
        ];

        $description = "just now";
        $isDescribed = false;

        foreach ($units as [$unitSeconds, $unitName])
        {
            if (!$isDescribed && $seconds >= $unitSeconds)
            {
                $count = intdiv($seconds, $unitSeconds);
                $description = "{$count} {$unitName}" . (($count === 1) ? "" : "s") . " ago";
                $isDescribed = true;
            }
        }

        return $description;
    }


    private static function createDateTime(float $timestamp) : DateTimeImmutable
    {
        $dateTime = DateTimeImmutable::createFromFormat("U.u", sprintf("%.6F", $timestamp));

        if ($dateTime === false)
        {
            throw new LogicException("Couldn't read the timestamp {$timestamp}.");
        }

        return $dateTime->setTimezone(new DateTimeZone(self::TIME_ZONE));
    }
}
