<?php

/*
 * A readonly collection of log entries.
 */

use Programster\Collections\AbstractReadonlyCollection;

/**
 * @extends AbstractReadonlyCollection<LogEntry>
 */
final readonly class LogEntryCollection extends AbstractReadonlyCollection
{
    public function __construct(LogEntry ...$entries)
    {
        parent::__construct(...$entries);
    }
}
