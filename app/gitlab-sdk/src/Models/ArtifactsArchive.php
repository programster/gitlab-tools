<?php

/*
 * The archive of a CI/CD job's artifacts, which GitLab keeps until they expire.
 */

namespace Programster\GitlabSdk\Models;

use Programster\GitlabSdk\Exceptions\ExceptionUnexpectedResponse;
use Programster\GitlabSdk\Internal\ApiObjectReader;

final readonly class ArtifactsArchive
{
    private string $m_fileName;
    private int $m_size;
    private string $m_webDownloadUrl;


    /**
     * @param string $fileName - the archive's file name, e.g. "artifacts.zip".
     *
     * @param int $size - its size in bytes.
     *
     * @param string $webDownloadUrl - the address of GitLab's own page that downloads it, e.g.
     * "https://gitlab.example.com/group/project/-/jobs/5/artifacts/download", which works in a browser that's signed
     * in to GitLab, with no access token.
     */
    public function __construct(string $fileName, int $size, string $webDownloadUrl)
    {
        $this->m_fileName = $fileName;
        $this->m_size = $size;
        $this->m_webDownloadUrl = $webDownloadUrl;
    }


    /**
     * Create it from the artifacts_file object in GitLab's jobs API responses.
     *
     * @param \stdClass $data - the artifacts_file object.
     *
     * @param string $jobWebUrl - the address of the job's page in GitLab, which its download page is under.
     *
     * @return ArtifactsArchive
     *
     * @throws ExceptionUnexpectedResponse - if the object is missing a field, or one is of the wrong type.
     */
    public static function createFromApiObject(\stdClass $data, string $jobWebUrl) : self
    {
        return new self(
            ApiObjectReader::readString($data, 'filename'),
            ApiObjectReader::readInt($data, 'size'),
            rtrim($jobWebUrl, "/") . "/artifacts/download"
        );
    }


    # Accessors
    public function getFileName() : string { return $this->m_fileName; }
    public function getSize() : int { return $this->m_size; }
    public function getWebDownloadUrl() : string { return $this->m_webDownloadUrl; }
}
