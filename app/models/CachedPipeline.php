<?php

/*
 * A pipeline and its jobs, as they're kept in the cached_pipeline table: the details the Pipelines page shows, as its
 * API gives them (other than the project's, which are added from the cached project when it's read, so a renamed
 * project shows its new name), and the details the cache is queried and tidied by.
 */

use Programster\GitlabSdk\Collections\JobCollection;
use Programster\GitlabSdk\Models\Job;
use Programster\GitlabSdk\Models\Pipeline;

final readonly class CachedPipeline
{
    private int $m_id;
    private int $m_projectId;
    private bool $m_isFinished;
    private bool $m_hasActiveJob;
    private int $m_updatedAt;
    private string $m_dataJson;


    /**
     * @param Pipeline $pipeline - the pipeline, as GitLab last gave it.
     * @param JobCollection $jobs - its jobs, of which there may be none (e.g. if it only triggers other pipelines).
     * @throws JsonException - if its details can't be encoded as JSON, which they always can.
     */
    public function __construct(Pipeline $pipeline, JobCollection $jobs)
    {
        $hasActiveJob = false;

        foreach ($jobs as $job)
        {
            $hasActiveJob = ($hasActiveJob || $job->getStatus()->isActive());
        }

        $this->m_id = $pipeline->getId();
        $this->m_projectId = $pipeline->getProjectId();
        $this->m_isFinished = $pipeline->getStatus()->isFinished();
        $this->m_hasActiveJob = $hasActiveJob;
        $this->m_updatedAt = $pipeline->getUpdatedAt();
        $this->m_dataJson = json_encode(self::createPipelineData($pipeline, $jobs), JSON_THROW_ON_ERROR);
    }


    /**
     * The details the Pipelines page shows, other than the project's.
     * @return array<string, mixed>
     */
    private static function createPipelineData(Pipeline $pipeline, JobCollection $jobs) : array
    {
        $jobsArray = $jobs->toArray();
        $compareIds = function (Job $a, Job $b) : int { return $a->getId() <=> $b->getId(); };
        usort($jobsArray, $compareIds);

        $user = (count($jobsArray) > 0) ? $jobsArray[0]->getUser() : null;
        $commitTitle = (count($jobsArray) > 0) ? $jobsArray[0]->getCommitTitle() : "";
        $startTimes = [];
        $finishTimes = [];
        $jobsData = [];

        foreach ($jobsArray as $job)
        {
            if ($job->getStartedAt() !== null)
            {
                $startTimes[] = $job->getStartedAt();
            }

            if ($job->getFinishedAt() !== null)
            {
                $finishTimes[] = $job->getFinishedAt();
            }

            $jobsData[] = self::createJobData($job);
        }

        $isFinished = $pipeline->getStatus()->isFinished();

        return [
            'id' => $pipeline->getId(),
            'iid' => $pipeline->getIid(),
            'ref' => $pipeline->getRef(),
            'sha' => $pipeline->getSha(),
            'commit_title' => $commitTitle,
            'status' => $pipeline->getStatus()->value,
            'source' => $pipeline->getSource(),
            'created_at' => $pipeline->getCreatedAt(),
            'started_at' => (count($startTimes) > 0) ? min($startTimes) : null,
            'finished_at' => ($isFinished && count($finishTimes) > 0) ? max($finishTimes) : null,
            'web_url' => $pipeline->getWebUrl(),
            'user' => ($user === null) ? null : ['username' => $user->getUsername(), 'name' => $user->getName()],
            'can_cancel' => $pipeline->isCancelable(),
            'can_retry' => $pipeline->isRetryable(),
            'jobs' => $jobsData,
        ];
    }


    /**
     * @return array<string, mixed>
     */
    private static function createJobData(Job $job) : array
    {
        $artifactsArchive = $job->getArtifactsArchive();

        return [
            'id' => $job->getId(),
            'name' => $job->getName(),
            'stage' => $job->getStage(),
            'status' => $job->getStatus()->value,
            'allow_failure' => $job->allowsFailure(),
            'started_at' => $job->getStartedAt(),
            'finished_at' => $job->getFinishedAt(),
            'web_url' => $job->getWebUrl(),
            'artifacts_download_url' => $artifactsArchive?->getWebDownloadUrl(),
            'artifacts_size' => $artifactsArchive?->getSize(),
            'can_cancel' => $job->isCancelable(),
            'can_retry' => $job->isRetryable(),
            'can_play' => $job->isPlayable(),
        ];
    }


    # Accessors
    public function getId() : int { return $this->m_id; }
    public function getProjectId() : int { return $this->m_projectId; }
    public function isFinished() : bool { return $this->m_isFinished; }
    public function hasActiveJob() : bool { return $this->m_hasActiveJob; }
    public function getUpdatedAt() : int { return $this->m_updatedAt; }
    public function getDataJson() : string { return $this->m_dataJson; }
}
