<?php

/*
 * An access token's details: its name, what it may do (its scopes), and when it expires.
 */

namespace Programster\GitlabSdk\Models;

use Programster\GitlabSdk\Exceptions\ExceptionUnexpectedResponse;
use Programster\GitlabSdk\Internal\ApiObjectReader;

final readonly class AccessToken
{
    private string $m_name;
    private ?int $m_expiresAt;

    /** @var string[] */
    private array $m_scopes;


    /**
     * @param string $name - the name it was given when it was created.
     *
     * @param int|null $expiresAt - when it expires, as a UTC Unix timestamp (midnight UTC at the start of its expiry
     * date), or null if it never expires, which only GitLab administrators can allow.
     *
     * @param string ...$scopes - what it may do, e.g. "api" or "read_api".
     */
    public function __construct(string $name, ?int $expiresAt, string ...$scopes)
    {
        $this->m_name = $name;
        $this->m_expiresAt = $expiresAt;
        $this->m_scopes = array_values($scopes);
    }


    /**
     * Create a token from the object in GitLab's access tokens API responses.
     * @throws ExceptionUnexpectedResponse - if the object is missing a field, or one is of the wrong type.
     */
    public static function createFromApiObject(\stdClass $data) : self
    {
        return new self(
            ApiObjectReader::readString($data, 'name'),
            ApiObjectReader::readNullableTimestamp($data, 'expires_at'),
            ...ApiObjectReader::readStringList($data, 'scopes')
        );
    }


    /**
     * Whether it has a scope, e.g. "api".
     */
    public function hasScope(string $scope) : bool
    {
        return in_array($scope, $this->m_scopes, true);
    }


    # Accessors
    public function getName() : string { return $this->m_name; }
    public function getExpiresAt() : ?int { return $this->m_expiresAt; }

    /** @return string[] */
    public function getScopes() : array { return $this->m_scopes; }
}
