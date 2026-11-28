<?php

/*
 * A CI/CD job, with the pipeline it belongs to.
 */

namespace Programster\GitlabSdk\Models;

use Programster\GitlabSdk\Enums\CiStatus;
use Programster\GitlabSdk\Exceptions\ExceptionUnexpectedResponse;
use Programster\GitlabSdk\Internal\ApiObjectReader;

final readonly class Job
{
    private int $m_id;
    private string $m_name;
    private string $m_stage;
    private CiStatus $m_status;
    private int $m_createdAt;
    private ?int $m_startedAt;
    private ?int $m_finishedAt;
    private bool $m_allowsFailure;
    private ?ArtifactsArchive $m_artifactsArchive;
    private string $m_webUrl;
    private ?User $m_user;
    private string $m_commitTitle;
    private Pipeline $m_pipeline;


    /**
     * A job that hasn't started (or finished) has no start (or finish) time, one without artifacts has no archive,
     * and one GitLab started without a user (e.g. for a deleted user) has no user, so those are nullable, as null
     * means something different from any value they could have.
     *
     * @param int $id - the job's ID, which is unique across the GitLab instance.
     *
     * @param string $name - its name, e.g. "build".
     *
     * @param string $stage - the stage it's in, e.g. "test".
     *
     * @param CiStatus $status - its status.
     *
     * @param int $createdAt - when it was created, as a UTC Unix timestamp.
     *
     * @param int|null $startedAt - when it started running, as a UTC Unix timestamp, or null if it hasn't yet.
     *
     * @param int|null $finishedAt - when it finished, as a UTC Unix timestamp, or null if it hasn't yet.
     *
     * @param bool $allowsFailure - whether its pipeline carries on if it fails, e.g. a manual job that's optional.
     *
     * @param ArtifactsArchive|null $artifactsArchive - its artifacts' archive, or null if it has none (e.g. because
     * they've expired).
     *
     * @param string $webUrl - the address of its page in GitLab.
     *
     * @param User|null $user - who started it, or null if GitLab doesn't say.
     *
     * @param string $commitTitle - the title (first line) of the commit it runs for, or an empty string if GitLab
     * doesn't say.
     *
     * @param Pipeline $pipeline - the pipeline it belongs to, as it was when the job was fetched.
     */
    public function __construct(
        int $id,
        string $name,
        string $stage,
        CiStatus $status,
        int $createdAt,
        ?int $startedAt,
        ?int $finishedAt,
        bool $allowsFailure,
        ?ArtifactsArchive $artifactsArchive,
        string $webUrl,
        ?User $user,
        string $commitTitle,
        Pipeline $pipeline
    )
    {
        $this->m_id = $id;
        $this->m_name = $name;
        $this->m_stage = $stage;
        $this->m_status = $status;
        $this->m_createdAt = $createdAt;
        $this->m_startedAt = $startedAt;
        $this->m_finishedAt = $finishedAt;
        $this->m_allowsFailure = $allowsFailure;
        $this->m_artifactsArchive = $artifactsArchive;
        $this->m_webUrl = $webUrl;
        $this->m_user = $user;
        $this->m_commitTitle = $commitTitle;
        $this->m_pipeline = $pipeline;
    }


    /**
     * Create a job from one of the objects in GitLab's jobs API responses.
     * @throws ExceptionUnexpectedResponse - if the object is missing a field, or one is of the wrong type.
     */
    public static function createFromApiObject(\stdClass $data) : self
    {
        $userData = $data->user ?? null;
        $commitData = $data->commit ?? null;
        $artifactsData = $data->artifacts_file ?? null;
        $webUrl = ApiObjectReader::readString($data, 'web_url');

        if ($artifactsData === null)
        {
            $artifactsArchive = null;
        }
        elseif ($artifactsData instanceof \stdClass)
        {
            $artifactsArchive = ArtifactsArchive::createFromApiObject($artifactsData, $webUrl);
        }
        else
        {
            throw new ExceptionUnexpectedResponse("GitLab's artifacts_file field should be an object or null.");
        }

        if ($userData === null)
        {
            $user = null;
        }
        elseif ($userData instanceof \stdClass)
        {
            $user = User::createFromApiObject($userData);
        }
        else
        {
            throw new ExceptionUnexpectedResponse("GitLab's user field should be an object or null.");
        }

        # GitLab gives the commit's details in a job's, other than in some old versions.
        $hasCommit = ($commitData instanceof \stdClass);
        $commitTitle = $hasCommit ? ApiObjectReader::readStringOrEmpty($commitData, 'title') : "";

        return new self(
            ApiObjectReader::readInt($data, 'id'),
            ApiObjectReader::readString($data, 'name'),
            ApiObjectReader::readString($data, 'stage'),
            ApiObjectReader::readCiStatus($data, 'status'),
            ApiObjectReader::readTimestamp($data, 'created_at'),
            ApiObjectReader::readNullableTimestamp($data, 'started_at'),
            ApiObjectReader::readNullableTimestamp($data, 'finished_at'),
            (($data->allow_failure ?? false) === true),
            $artifactsArchive,
            $webUrl,
            $user,
            $commitTitle,
            Pipeline::createFromApiObject(ApiObjectReader::readObject($data, 'pipeline'))
        );
    }


    /**
     * Whether it can be cancelled: it's running, waiting to run, or waiting for its scheduled time.
     */
    public function isCancelable() : bool
    {
        return $this->m_status->isCancelable();
    }


    /**
     * Whether it can be retried, which runs it again as a new job: it succeeded, failed or was cancelled.
     */
    public function isRetryable() : bool
    {
        return in_array($this->m_status, [CiStatus::SUCCESS, CiStatus::FAILED, CiStatus::CANCELED], true);
    }


    /**
     * Whether it can be started by hand: it's a manual job, or a delayed one waiting for its scheduled time (which
     * starts it straight away).
     */
    public function isPlayable() : bool
    {
        return in_array($this->m_status, [CiStatus::MANUAL, CiStatus::SCHEDULED], true);
    }


    public function getReference() : JobReference
    {
        return new JobReference($this->m_pipeline->getProjectId(), $this->m_id);
    }


    # Accessors
    public function getId() : int { return $this->m_id; }
    public function getName() : string { return $this->m_name; }
    public function getStage() : string { return $this->m_stage; }
    public function getStatus() : CiStatus { return $this->m_status; }
    public function getCreatedAt() : int { return $this->m_createdAt; }
    public function getStartedAt() : ?int { return $this->m_startedAt; }
    public function getFinishedAt() : ?int { return $this->m_finishedAt; }
    public function allowsFailure() : bool { return $this->m_allowsFailure; }
    public function getArtifactsArchive() : ?ArtifactsArchive { return $this->m_artifactsArchive; }
    public function getWebUrl() : string { return $this->m_webUrl; }
    public function getUser() : ?User { return $this->m_user; }
    public function getCommitTitle() : string { return $this->m_commitTitle; }
    public function getPipeline() : Pipeline { return $this->m_pipeline; }
}
