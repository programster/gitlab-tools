<?php

/*
 * A readonly collection of container registry tags.
 */

namespace Programster\GitlabSdk\Collections;

use Programster\Collections\AbstractReadonlyCollection;
use Programster\GitlabSdk\Models\RegistryTag;

/**
 * @extends AbstractReadonlyCollection<RegistryTag>
 */
final readonly class RegistryTagCollection extends AbstractReadonlyCollection
{
    public function __construct(RegistryTag ...$tags)
    {
        parent::__construct(...$tags);
    }
}
