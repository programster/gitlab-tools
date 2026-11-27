<?php

/*
 * How many logs the Logs page shows on each page.
 */

enum LogsPerPageEnum : int
{
    case TEN = 10;
    case FIFTY = 50;
    case HUNDRED = 100;

    public const self DEFAULT = self::FIFTY;
}
