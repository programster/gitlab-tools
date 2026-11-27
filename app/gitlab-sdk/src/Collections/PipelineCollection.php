<?php

/*
 * A readonly collection of CI/CD pipelines.
 */

namespace Programster\GitlabSdk\Collections;

use Programster\Collections\AbstractReadonlyCollection;
use Programster\GitlabSdk\Models\Pipeline;

/**
 * @extends AbstractReadonlyCollection<Pipeline>
 */
final readonly class PipelineCollection extends AbstractReadonlyCollection
{
    public function __construct(Pipeline ...$pipelines)
    {
        parent::__construct(...$pipelines);
    }
}
