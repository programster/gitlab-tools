<?php

/*
 * A readonly collection of projects GitLab wouldn't export.
 */

use Programster\Collections\AbstractReadonlyCollection;

/**
 * @extends AbstractReadonlyCollection<ProjectExportFailure>
 */
final readonly class ProjectExportFailureCollection extends AbstractReadonlyCollection
{
    public function __construct(ProjectExportFailure ...$failures)
    {
        parent::__construct(...$failures);
    }
}
