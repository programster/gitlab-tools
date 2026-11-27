<?php

/*
 * Which tag of which registry repository to act on, e.g. to delete it. Checked when it's created, so a tag name that
 * could change which API path is requested (e.g. "../x") can never reach GitLab.
 */

namespace Programster\GitlabSdk\Models;

use Programster\GitlabSdk\Exceptions\ExceptionInvalidArgument;

final readonly class RegistryTagReference
{
    # The tag names Docker accepts: up to 128 letters, digits, underscores, full stops and hyphens, which can't start
    # with a full stop or a hyphen.
    private const string TAG_NAME_PATTERN = '/^[A-Za-z0-9_][A-Za-z0-9_.-]{0,127}$/';

    private int $m_projectId;
    private int $m_repositoryId;
    private string $m_tagName;


    /**
     * @param int $projectId - the ID of the project the repository belongs to.
     * @param int $repositoryId - the repository's ID.
     * @param string $tagName - the tag's name, e.g. "latest" or "1.2.0".
     * @throws ExceptionInvalidArgument - if an ID isn't positive, or the tag name isn't one Docker would accept.
     */
    public function __construct(int $projectId, int $repositoryId, string $tagName)
    {
        if ($projectId < 1 || $repositoryId < 1)
        {
            throw new ExceptionInvalidArgument("Project and repository IDs must be positive integers.");
        }

        if (preg_match(self::TAG_NAME_PATTERN, $tagName) !== 1)
        {
            throw new ExceptionInvalidArgument(json_encode($tagName) . " isn't a valid Docker tag name.");
        }

        $this->m_projectId = $projectId;
        $this->m_repositoryId = $repositoryId;
        $this->m_tagName = $tagName;
    }


    # Accessors
    public function getProjectId() : int { return $this->m_projectId; }
    public function getRepositoryId() : int { return $this->m_repositoryId; }
    public function getTagName() : string { return $this->m_tagName; }
}
