<?php

/*
 * A readonly collection of pipelines with their jobs, to be saved to the cache.
 */

use Programster\Collections\AbstractReadonlyCollection;
use Programster\GitlabSdk\Collections\JobCollection;
use Programster\GitlabSdk\Collections\PipelineCollection;
use Programster\GitlabSdk\Models\Pipeline;

/**
 * @extends AbstractReadonlyCollection<CachedPipeline>
 */
final readonly class CachedPipelineCollection extends AbstractReadonlyCollection
{
    public function __construct(CachedPipeline ...$pipelines)
    {
        parent::__construct(...$pipelines);
    }


    /**
     * Put each pipeline together with its jobs, as GitLab most recently gave it: from a list of pipelines, or in the
     * details of one of its jobs, whichever changed last (or the list's, if they're the same).
     *
     * @param PipelineReferenceCollection $references - the pipelines to create. One that GitLab hasn't given at all
     * (it's in neither the pipelines nor the jobs, e.g. a pipeline with no jobs that hasn't changed) is left out, as
     * there's nothing new to save for it.
     *
     * @param PipelineCollection $pipelines - pipelines from GitLab's lists of them, which may include others.
     *
     * @param JobCollection $jobs - the pipelines' jobs, which may include others.
     *
     * @return CachedPipelineCollection
     */
    public static function createUsingLatest(
        PipelineReferenceCollection $references,
        PipelineCollection $pipelines,
        JobCollection $jobs
    ) : self
    {
        $latestById = [];
        $jobsById = [];
        $cachedPipelines = [];

        $keepIfLatest = function (Pipeline $pipeline) use (&$latestById) : void {
            $latest = $latestById[$pipeline->getId()] ?? null;

            if ($latest === null || $pipeline->getUpdatedAt() > $latest->getUpdatedAt())
            {
                $latestById[$pipeline->getId()] = $pipeline;
            }
        };

        foreach ($pipelines as $pipeline)
        {
            $keepIfLatest($pipeline);
        }

        foreach ($jobs as $job)
        {
            $keepIfLatest($job->getPipeline());
            $jobsById[$job->getPipeline()->getId()][] = $job;
        }

        foreach ($references as $reference)
        {
            $pipeline = $latestById[$reference->getPipelineId()] ?? null;

            if ($pipeline !== null)
            {
                $pipelineJobs = new JobCollection(...($jobsById[$reference->getPipelineId()] ?? []));
                $cachedPipelines[] = new CachedPipeline($pipeline, $pipelineJobs);
            }
        }

        return new self(...$cachedPipelines);
    }
}
