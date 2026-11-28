<?php

/*
 * A CI/CD pipeline, with the details GitLab gives in its lists of pipelines, and in each job's details.
 */

namespace Programster\GitlabSdk\Models;

use Programster\GitlabSdk\Enums\CiStatus;
use Programster\GitlabSdk\Exceptions\ExceptionUnexpectedResponse;
use Programster\GitlabSdk\Internal\ApiObjectReader;

final readonly class Pipeline
{
    private int $m_id;
    private int $m_iid;
    private int $m_projectId;
    private string $m_sha;
    private string $m_ref;
    private CiStatus $m_status;
    private string $m_source;
    private int $m_createdAt;
    private int $m_updatedAt;
    private string $m_webUrl;


    /**
     * @param int $id - the pipeline's ID, which is unique across the GitLab instance.
     *
     * @param int $iid - its number within its project, e.g. 42 for the project's "#42", as GitLab's pages show it.
     *
     * @param int $projectId - the ID of the project it belongs to.
     *
     * @param string $sha - the commit it runs for.
     *
     * @param string $ref - the branch or tag it runs for, e.g. "main" or "v1.2.0", or a merge request's ref.
     *
     * @param CiStatus $status - its status.
     *
     * @param string $source - what started it, e.g. "push", "web", "schedule" or "merge_request_event", or an empty
     * string if GitLab doesn't say.
     *
     * @param int $createdAt - when it was created, as a UTC Unix timestamp.
     *
     * @param int $updatedAt - when it last changed (e.g. a job started or finished), as a UTC Unix timestamp.
     *
     * @param string $webUrl - the address of its page in GitLab.
     */
    public function __construct(
        int $id,
        int $iid,
        int $projectId,
        string $sha,
        string $ref,
        CiStatus $status,
        string $source,
        int $createdAt,
        int $updatedAt,
        string $webUrl
    )
    {
        $this->m_id = $id;
        $this->m_iid = $iid;
        $this->m_projectId = $projectId;
        $this->m_sha = $sha;
        $this->m_ref = $ref;
        $this->m_status = $status;
        $this->m_source = $source;
        $this->m_createdAt = $createdAt;
        $this->m_updatedAt = $updatedAt;
        $this->m_webUrl = $webUrl;
    }


    /**
     * Create a pipeline from one of the objects in GitLab's lists of pipelines, or the one in a job's details.
     * @throws ExceptionUnexpectedResponse - if the object is missing a field, or one is of the wrong type.
     */
    public static function createFromApiObject(\stdClass $data) : self
    {
        return new self(
            ApiObjectReader::readInt($data, 'id'),
            ApiObjectReader::readInt($data, 'iid'),
            ApiObjectReader::readInt($data, 'project_id'),
            ApiObjectReader::readString($data, 'sha'),
            ApiObjectReader::readString($data, 'ref'),
            ApiObjectReader::readCiStatus($data, 'status'),
            ApiObjectReader::readStringOrEmpty($data, 'source'),
            ApiObjectReader::readTimestamp($data, 'created_at'),
            ApiObjectReader::readTimestamp($data, 'updated_at'),
            ApiObjectReader::readString($data, 'web_url')
        );
    }


    /**
     * Whether it can be cancelled, which cancels each of its jobs that's running or waiting to run.
     */
    public function isCancelable() : bool
    {
        return $this->m_status->isCancelable();
    }


    /**
     * Whether it can be retried, which retries each of its jobs that failed or was cancelled.
     */
    public function isRetryable() : bool
    {
        return in_array($this->m_status, [CiStatus::FAILED, CiStatus::CANCELED], true);
    }


    public function getReference() : PipelineReference
    {
        return new PipelineReference($this->m_projectId, $this->m_id);
    }


    # Accessors
    public function getId() : int { return $this->m_id; }
    public function getIid() : int { return $this->m_iid; }
    public function getProjectId() : int { return $this->m_projectId; }
    public function getSha() : string { return $this->m_sha; }
    public function getRef() : string { return $this->m_ref; }
    public function getStatus() : CiStatus { return $this->m_status; }
    public function getSource() : string { return $this->m_source; }
    public function getCreatedAt() : int { return $this->m_createdAt; }
    public function getUpdatedAt() : int { return $this->m_updatedAt; }
    public function getWebUrl() : string { return $this->m_webUrl; }
}
