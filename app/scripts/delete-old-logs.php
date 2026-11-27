<?php

/*
 * Deletes the logs older than LOG_RETENTION_DAYS, so the log table doesn't grow forever. Run daily, from cron.
 */

require_once(__DIR__ . '/../bootstrap.php');

# How long logs are kept for.
const LOG_RETENTION_DAYS = 90;


function main() : void
{
    $cutoff = (float) (time() - (LOG_RETENTION_DAYS * 86400));
    $numDeleted = LogRepository::create()->deleteOlderThan($cutoff);
    $context = ['num_deleted' => $numDeleted, 'retention_days' => LOG_RETENTION_DAYS];
    SiteSpecific::getLogger()->info("Deleted the logs older than " . LOG_RETENTION_DAYS . " days.", $context);
}


main();
