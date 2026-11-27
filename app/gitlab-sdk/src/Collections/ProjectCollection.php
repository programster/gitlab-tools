<?php

/*
 * A readonly collection of projects.
 */

namespace Programster\GitlabSdk\Collections;

use Programster\Collections\AbstractReadonlyCollection;
use Programster\GitlabSdk\Models\Project;

/**
 * @extends AbstractReadonlyCollection<Project>
 */
final readonly class ProjectCollection extends AbstractReadonlyCollection
{
    public function __construct(Project ...$projects)
    {
        parent::__construct(...$projects);
    }
}
