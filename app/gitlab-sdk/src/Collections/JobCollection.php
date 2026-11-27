<?php

/*
 * A readonly collection of CI/CD jobs.
 */

namespace Programster\GitlabSdk\Collections;

use Programster\Collections\AbstractReadonlyCollection;
use Programster\GitlabSdk\Models\Job;

/**
 * @extends AbstractReadonlyCollection<Job>
 */
final readonly class JobCollection extends AbstractReadonlyCollection
{
    public function __construct(Job ...$jobs)
    {
        parent::__construct(...$jobs);
    }
}
