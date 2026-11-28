<?php

/*
 * A readonly collection of registry repositories, each with its tags, e.g. every one of a project's.
 */

use Programster\Collections\AbstractReadonlyCollection;

/**
 * @extends AbstractReadonlyCollection<RegistryRepositoryTags>
 */
final readonly class RegistryRepositoryTagsCollection extends AbstractReadonlyCollection
{
    public function __construct(RegistryRepositoryTags ...$repositories)
    {
        parent::__construct(...$repositories);
    }
}
