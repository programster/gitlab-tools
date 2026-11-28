<?php

/*
 * A container registry repository, with its tags (the images), as they're saved to the cache.
 */

use Programster\GitlabSdk\Collections\RegistryTagCollection;
use Programster\GitlabSdk\Models\RegistryRepository;

final readonly class RegistryRepositoryTags
{
    private RegistryRepository $m_repository;
    private RegistryTagCollection $m_tags;


    public function __construct(RegistryRepository $repository, RegistryTagCollection $tags)
    {
        $this->m_repository = $repository;
        $this->m_tags = $tags;
    }


    # Accessors
    public function getRepository() : RegistryRepository { return $this->m_repository; }
    public function getTags() : RegistryTagCollection { return $this->m_tags; }
}
