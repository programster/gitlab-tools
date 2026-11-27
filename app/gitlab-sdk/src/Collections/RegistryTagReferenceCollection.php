<?php

/*
 * A readonly collection of references to registry tags, e.g. the tags to delete.
 */

namespace Programster\GitlabSdk\Collections;

use Programster\Collections\AbstractReadonlyCollection;
use Programster\GitlabSdk\Models\RegistryTagReference;

/**
 * @extends AbstractReadonlyCollection<RegistryTagReference>
 */
final readonly class RegistryTagReferenceCollection extends AbstractReadonlyCollection
{
    public function __construct(RegistryTagReference ...$tags)
    {
        parent::__construct(...$tags);
    }
}
