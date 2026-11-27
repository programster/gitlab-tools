<?php

/*
 * Projects by their IDs, so a view can show each issue's project without fetching it.
 */

use Programster\Collections\AbstractReadonlyMap;
use Programster\GitlabSdk\Collections\ProjectCollection;
use Programster\GitlabSdk\Models\Project;

/**
 * @extends AbstractReadonlyMap<Project, ProjectEntry>
 */
final readonly class ProjectMap extends AbstractReadonlyMap
{
    public function __construct(ProjectEntry ...$entries)
    {
        parent::__construct(...$entries);
    }


    public static function createFromCollection(ProjectCollection $projects) : self
    {
        $createEntry = function (Project $project) : ProjectEntry {
            return new ProjectEntry($project->getId(), $project);
        };

        return new self(...$projects->map($createEntry));
    }
}
