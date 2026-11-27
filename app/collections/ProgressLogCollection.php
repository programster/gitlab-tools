<?php

/*
 * A readonly collection of progress logs.
 */

use Programster\Collections\AbstractReadonlyCollection;

/**
 * @extends AbstractReadonlyCollection<ProgressLog>
 */
final readonly class ProgressLogCollection extends AbstractReadonlyCollection
{
    public function __construct(ProgressLog ...$logs)
    {
        parent::__construct(...$logs);
    }
}
