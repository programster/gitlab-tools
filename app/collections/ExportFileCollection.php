<?php

/*
 * A readonly collection of the project exports saved in the exports folder.
 */

use Programster\Collections\AbstractReadonlyCollection;

/**
 * @extends AbstractReadonlyCollection<ExportFile>
 */
final readonly class ExportFileCollection extends AbstractReadonlyCollection
{
    public function __construct(ExportFile ...$exports)
    {
        parent::__construct(...$exports);
    }
}
