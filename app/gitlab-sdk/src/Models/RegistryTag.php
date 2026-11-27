<?php

/*
 * A tagged image in a container registry repository, with its details: when it was built, its size and its digest.
 */

namespace Programster\GitlabSdk\Models;

use Programster\GitlabSdk\Exceptions\ExceptionInvalidArgument;
use Programster\GitlabSdk\Exceptions\ExceptionUnexpectedResponse;
use Programster\GitlabSdk\Internal\ApiObjectReader;

final readonly class RegistryTag
{
    private RegistryTagReference $m_reference;
    private string $m_location;
    private ?string $m_digest;
    private ?int $m_createdAt;
    private ?int $m_totalSize;


    /**
     * GitLab can't always say when an image was built, how big it is or what its digest is (e.g. for a
     * multi-architecture image, whose manifest list has no build time of its own), so those are nullable, as null
     * means something different from any value they could otherwise have.
     *
     * @param RegistryTagReference $reference - which tag this is, of which repository.
     *
     * @param string $location - the image to pull, e.g. "registry.example.com/group/project:latest".
     *
     * @param string|null $digest - the digest of the image the tag points to, e.g. "sha256:c3d2...", or null if
     * GitLab doesn't know it. Tags with the same digest point to the same image.
     *
     * @param int|null $createdAt - when the image was built, as a UTC Unix timestamp, or null if GitLab doesn't know.
     *
     * @param int|null $totalSize - the image's size in bytes, or null if GitLab doesn't know.
     */
    public function __construct(
        RegistryTagReference $reference,
        string $location,
        ?string $digest,
        ?int $createdAt,
        ?int $totalSize
    )
    {
        $this->m_reference = $reference;
        $this->m_location = $location;
        $this->m_digest = $digest;
        $this->m_createdAt = $createdAt;
        $this->m_totalSize = $totalSize;
    }


    /**
     * Create a tag from the object in GitLab's response to a request for a tag's details.
     *
     * @param RegistryRepository $repository - the repository the tag belongs to, as GitLab's response doesn't say.
     *
     * @param \stdClass $data - the decoded response.
     *
     * @return RegistryTag
     *
     * @throws ExceptionUnexpectedResponse - if the object is missing a field, one is of the wrong type, or GitLab
     * gave a tag name that isn't valid.
     */
    public static function createFromApiObject(RegistryRepository $repository, \stdClass $data) : self
    {
        $tagName = ApiObjectReader::readString($data, 'name');

        try
        {
            $reference = new RegistryTagReference($repository->getProjectId(), $repository->getId(), $tagName);
        }
        catch (ExceptionInvalidArgument $exception)
        {
            $message = "GitLab gave an invalid tag: " . $exception->getMessage();
            throw new ExceptionUnexpectedResponse($message, 0, $exception);
        }

        return new self(
            $reference,
            ApiObjectReader::readString($data, 'location'),
            ApiObjectReader::readNullableString($data, 'digest'),
            ApiObjectReader::readNullableTimestamp($data, 'created_at'),
            ApiObjectReader::readNullableInt($data, 'total_size')
        );
    }


    # Accessors
    public function getReference() : RegistryTagReference { return $this->m_reference; }
    public function getName() : string { return $this->m_reference->getTagName(); }
    public function getLocation() : string { return $this->m_location; }
    public function getDigest() : ?string { return $this->m_digest; }
    public function getCreatedAt() : ?int { return $this->m_createdAt; }
    public function getTotalSize() : ?int { return $this->m_totalSize; }
}
