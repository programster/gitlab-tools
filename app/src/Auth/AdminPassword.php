<?php

/*
 * The admin password, from ADMIN_PASSWORD in the .env file, which signing in to the site needs. It's checked when it's
 * created, so the site never runs with a password that's too easy to guess.
 */

namespace App\Auth;

use LogicException;

final readonly class AdminPassword
{
    # The shortest it may be. docker/create-env-file.php checks this too, so the container won't start without one.
    public const int MIN_LENGTH = 16;

    private string $m_password;


    /**
     * @param string $password - the password.
     * @throws LogicException - if it's shorter than MIN_LENGTH.
     */
    public function __construct(string $password)
    {
        if (strlen($password) < self::MIN_LENGTH)
        {
            throw new LogicException("ADMIN_PASSWORD must be at least " . self::MIN_LENGTH . " characters long.");
        }

        $this->m_password = $password;
    }


    /**
     * Create it from ADMIN_PASSWORD in the .env file.
     * @throws LogicException - if it's shorter than MIN_LENGTH.
     */
    public static function createFromEnvironment() : self
    {
        return new self(ADMIN_PASSWORD);
    }


    /**
     * Whether an attempt is the password. Both are hashed first, so the comparison takes the same time whatever was
     * typed, and says nothing about the password's length.
     */
    public function matches(string $attempt) : bool
    {
        return hash_equals(hash('sha256', $this->m_password), hash('sha256', $attempt));
    }
}
