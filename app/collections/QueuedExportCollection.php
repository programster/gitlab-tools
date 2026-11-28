<?php

/*
 * A readonly collection of the project exports waiting to be asked for.
 */

use Programster\Collections\AbstractReadonlyCollection;

/**
 * @extends AbstractReadonlyCollection<QueuedExport>
 */
final readonly class QueuedExportCollection extends AbstractReadonlyCollection
{
    public function __construct(QueuedExport ...$exports)
    {
        parent::__construct(...$exports);
    }
}
