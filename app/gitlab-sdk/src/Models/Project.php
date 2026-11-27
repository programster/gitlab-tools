<?php

/*
 * A GitLab project.
 */

namespace Programster\GitlabSdk\Models;

use Programster\GitlabSdk\Exceptions\ExceptionUnexpectedResponse;
use Programster\GitlabSdk\Internal\ApiObjectReader;

final readonly class Project
{
    private int $m_id;
    private string $m_name;
    private string $m_nameWithNamespace;
    private string $m_pathWithNamespace;
    private string $m_description;
    private string $m_webUrl;
    private bool $m_hasContainerRegistry;
    private bool $m_hasCiCd;
    private bool $m_isArchived;


    /**
     * @param int $id - the project's ID.
     * @param string $name - the project's name, e.g. "Gitlab Tools".
     * @param string $nameWithNamespace - its name, after its group's, e.g. "Programster / Gitlab Tools".
     * @param string $pathWithNamespace - its path, e.g. "programster/gitlab-tools".
     * @param string $description - its description, or an empty string if it hasn't one.
     * @param string $webUrl - the address of its page in GitLab.
     * @param bool $hasContainerRegistry - false if its container registry is turned off, so it can't have any images.
     * @param bool $hasCiCd - false if its CI/CD is turned off, so it can't have any pipelines.
     * @param bool $isArchived - whether it's archived, so no new pipelines can run in it.
     */
    public function __construct(
        int $id,
        string $name,
        string $nameWithNamespace,
        string $pathWithNamespace,
        string $description,
        string $webUrl,
        bool $hasContainerRegistry,
        bool $hasCiCd,
        bool $isArchived
    )
    {
        $this->m_id = $id;
        $this->m_name = $name;
        $this->m_nameWithNamespace = $nameWithNamespace;
        $this->m_pathWithNamespace = $pathWithNamespace;
        $this->m_description = $description;
        $this->m_webUrl = $webUrl;
        $this->m_hasContainerRegistry = $hasContainerRegistry;
        $this->m_hasCiCd = $hasCiCd;
        $this->m_isArchived = $isArchived;
    }


    /**
     * Create a project from one of the objects in GitLab's projects API responses.
     * @throws ExceptionUnexpectedResponse - if the object is missing a field, or one is of the wrong type.
     */
    public static function createFromApiObject(\stdClass $data) : self
    {
        # container_registry_access_level replaced container_registry_enabled in GitLab 16. GitLab leaves both out for
        # a token that can't see the project's settings, in which case it may still have a registry.
        $registryAccessLevel = ApiObjectReader::readNullableString($data, 'container_registry_access_level');

        # Likewise builds_access_level, which is the access level of the project's CI/CD.
        $ciCdAccessLevel = ApiObjectReader::readNullableString($data, 'builds_access_level');

        return new self(
            ApiObjectReader::readInt($data, 'id'),
            ApiObjectReader::readString($data, 'name'),
            ApiObjectReader::readString($data, 'name_with_namespace'),
            ApiObjectReader::readString($data, 'path_with_namespace'),
            ApiObjectReader::readStringOrEmpty($data, 'description'),
            ApiObjectReader::readString($data, 'web_url'),
            ($registryAccessLevel !== "disabled"),
            ($ciCdAccessLevel !== "disabled"),
            (($data->archived ?? false) === true)
        );
    }


    # Accessors
    public function getId() : int { return $this->m_id; }
    public function getName() : string { return $this->m_name; }
    public function getNameWithNamespace() : string { return $this->m_nameWithNamespace; }
    public function getPathWithNamespace() : string { return $this->m_pathWithNamespace; }
    public function getDescription() : string { return $this->m_description; }
    public function getWebUrl() : string { return $this->m_webUrl; }
    public function hasContainerRegistry() : bool { return $this->m_hasContainerRegistry; }
    public function hasCiCd() : bool { return $this->m_hasCiCd; }
    public function isArchived() : bool { return $this->m_isArchived; }
}
