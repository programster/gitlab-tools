<?php

/*
 * A project in a ProjectMap, under its ID.
 */

use Programster\Collections\AbstractEntry;
use Programster\GitlabSdk\Models\Project;

/**
 * @extends AbstractEntry<Project>
 */
final readonly class ProjectEntry extends AbstractEntry
{
    public function __construct(int|string $key, Project $project)
    {
        parent::__construct($key, $project);
    }
}
