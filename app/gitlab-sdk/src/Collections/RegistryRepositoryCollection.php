<?php

/*
 * A readonly collection of container registry repositories.
 */

namespace Programster\GitlabSdk\Collections;

use Programster\Collections\AbstractReadonlyCollection;
use Programster\GitlabSdk\Models\RegistryRepository;

/**
 * @extends AbstractReadonlyCollection<RegistryRepository>
 */
final readonly class RegistryRepositoryCollection extends AbstractReadonlyCollection
{
    public function __construct(RegistryRepository ...$repositories)
    {
        parent::__construct(...$repositories);
    }
}
