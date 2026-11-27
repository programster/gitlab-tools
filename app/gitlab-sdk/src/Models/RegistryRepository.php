<?php

/*
 * One of a project's container registry repositories, which holds the tagged images of one image name, e.g.
 * "registry.example.com/group/project/api".
 */

namespace Programster\GitlabSdk\Models;

use Programster\GitlabSdk\Exceptions\ExceptionUnexpectedResponse;
use Programster\GitlabSdk\Internal\ApiObjectReader;

final readonly class RegistryRepository
{
    private int $m_id;
    private int $m_projectId;
    private string $m_name;
    private string $m_path;
    private string $m_location;


    /**
     * @param int $id - the repository's ID.
     * @param int $projectId - the ID of the project it belongs to.
     * @param string $name - its name within the project, which is empty for the project's own image.
     * @param string $path - its path, e.g. "group/project/api".
     * @param string $location - the image name to pull, e.g. "registry.example.com/group/project/api".
     */
    public function __construct(int $id, int $projectId, string $name, string $path, string $location)
    {
        $this->m_id = $id;
        $this->m_projectId = $projectId;
        $this->m_name = $name;
        $this->m_path = $path;
        $this->m_location = $location;
    }


    /**
     * Create a repository from one of the objects in GitLab's registry repositories API responses.
     * @throws ExceptionUnexpectedResponse - if the object is missing a field, or one is of the wrong type.
     */
    public static function createFromApiObject(\stdClass $data) : self
    {
        return new self(
            ApiObjectReader::readInt($data, 'id'),
            ApiObjectReader::readInt($data, 'project_id'),
            ApiObjectReader::readStringOrEmpty($data, 'name'),
            ApiObjectReader::readString($data, 'path'),
            ApiObjectReader::readString($data, 'location')
        );
    }


    # Accessors
    public function getId() : int { return $this->m_id; }
    public function getProjectId() : int { return $this->m_projectId; }
    public function getName() : string { return $this->m_name; }
    public function getPath() : string { return $this->m_path; }
    public function getLocation() : string { return $this->m_location; }
}
