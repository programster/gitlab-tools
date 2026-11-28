<?php

/*
 * A readonly collection of references to pipelines, e.g. those in the cache that are still in progress.
 */

use Programster\Collections\AbstractReadonlyCollection;
use Programster\GitlabSdk\Models\PipelineReference;

/**
 * @extends AbstractReadonlyCollection<PipelineReference>
 */
final readonly class PipelineReferenceCollection extends AbstractReadonlyCollection
{
    public function __construct(PipelineReference ...$references)
    {
        parent::__construct(...$references);
    }
}
