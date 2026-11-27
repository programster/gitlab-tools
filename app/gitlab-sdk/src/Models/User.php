<?php

/*
 * A GitLab user, e.g. the one an access token belongs to.
 */

namespace Programster\GitlabSdk\Models;

use Programster\GitlabSdk\Exceptions\ExceptionUnexpectedResponse;
use Programster\GitlabSdk\Internal\ApiObjectReader;

final readonly class User
{
    private int $m_id;
    private string $m_username;
    private string $m_name;
    private bool $m_isAdmin;


    /**
     * @param int $id - the user's ID.
     * @param string $username - their username, e.g. "jsmith".
     * @param string $name - their name, e.g. "Jo Smith".
     * @param bool $isAdmin - whether they're an administrator of the GitLab instance.
     */
    public function __construct(int $id, string $username, string $name, bool $isAdmin)
    {
        $this->m_id = $id;
        $this->m_username = $username;
        $this->m_name = $name;
        $this->m_isAdmin = $isAdmin;
    }


    /**
     * Create a user from the object in GitLab's users API responses.
     * @throws ExceptionUnexpectedResponse - if the object is missing a field, or one is of the wrong type.
     */
    public static function createFromApiObject(\stdClass $data) : self
    {
        # GitLab only includes is_admin when the token's user is an administrator.
        return new self(
            ApiObjectReader::readInt($data, 'id'),
            ApiObjectReader::readString($data, 'username'),
            ApiObjectReader::readString($data, 'name'),
            (($data->is_admin ?? false) === true)
        );
    }


    # Accessors
    public function getId() : int { return $this->m_id; }
    public function getUsername() : string { return $this->m_username; }
    public function getName() : string { return $this->m_name; }
    public function isAdmin() : bool { return $this->m_isAdmin; }
}
