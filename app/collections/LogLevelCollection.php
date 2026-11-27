<?php

/*
 * A readonly collection of log levels, e.g. the levels the Logs page is filtered to.
 */

use Programster\Collections\AbstractReadonlyCollection;
use Programster\Log\LogLevel;

/**
 * @extends AbstractReadonlyCollection<LogLevel>
 */
final readonly class LogLevelCollection extends AbstractReadonlyCollection
{
    public function __construct(LogLevel ...$levels)
    {
        parent::__construct(...$levels);
    }
}
