<?php

/*
 * The settings to create a CI/CD variable with, or update one to: everything GitLab's own form has. Checked when it's
 * created, so settings GitLab would refuse (e.g. an invalid key) never get as far as GitLab. GitLab still checks the
 * rest itself, such as whether a masked value is one it can mask.
 */

namespace Programster\GitlabSdk\Models;

use Programster\GitlabSdk\Enums\CiVariableType;
use Programster\GitlabSdk\Enums\CiVariableVisibility;
use Programster\GitlabSdk\Exceptions\ExceptionInvalidArgument;

final readonly class CiVariableSettings
{
    # The most characters GitLab allows in a key.
    private const int MAX_KEY_LENGTH = 255;

    private string $m_key;
    private ?string $m_value;
    private CiVariableType $m_type;
    private string $m_environmentScope;
    private bool $m_isProtected;
    private CiVariableVisibility $m_visibility;
    private bool $m_expandsReferences;
    private string $m_description;


    /**
     * @param string $key - its key: letters, digits and underscores, e.g. "DB_PASSWORD".
     *
     * @param string|null $value - its value, or null to keep the value it has, which only updating a variable allows
     * (e.g. one that's hidden, whose value can't be read).
     *
     * @param CiVariableType $type - whether it's an environment variable, or a file.
     *
     * @param string $environmentScope - the environments it applies to, e.g. "production", "review/*", or "*" for all.
     *
     * @param bool $isProtected - whether only pipelines on protected branches and tags get it.
     *
     * @param CiVariableVisibility $visibility - whether its value is shown, masked, or masked and hidden. Hidden can
     * only be chosen when it's created.
     *
     * @param bool $expandsReferences - whether a "$OTHER_VARIABLE" in its value is replaced with that variable's value.
     *
     * @param string $description - what it's for, or an empty string.
     *
     * @throws ExceptionInvalidArgument - if the key isn't a valid one, or the environment scope is empty.
     */
    public function __construct(
        string $key,
        ?string $value,
        CiVariableType $type,
        string $environmentScope,
        bool $isProtected,
        CiVariableVisibility $visibility,
        bool $expandsReferences,
        string $description
    )
    {
        self::assertValidKey($key);
        self::assertValidEnvironmentScope($environmentScope);
        $this->m_key = $key;
        $this->m_value = $value;
        $this->m_type = $type;
        $this->m_environmentScope = $environmentScope;
        $this->m_isProtected = $isProtected;
        $this->m_visibility = $visibility;
        $this->m_expandsReferences = $expandsReferences;
        $this->m_description = $description;
    }


    /**
     * Check a key is one GitLab allows: 1 to 255 letters, digits and underscores.
     * @throws ExceptionInvalidArgument - if it isn't.
     */
    public static function assertValidKey(string $key) : void
    {
        if (preg_match('/^[A-Za-z0-9_]{1,' . self::MAX_KEY_LENGTH . '}$/', $key) !== 1)
        {
            $message = "A variable's key must be 1 to " . self::MAX_KEY_LENGTH . " letters, digits and underscores.";
            throw new ExceptionInvalidArgument($message);
        }
    }


    /**
     * Check an environment scope isn't empty (it's "*" for every environment).
     * @throws ExceptionInvalidArgument - if it is.
     */
    public static function assertValidEnvironmentScope(string $environmentScope) : void
    {
        if (trim($environmentScope) === "" || $environmentScope !== trim($environmentScope))
        {
            $message = "A variable's environment scope must be an environment's name, or \"*\" for all of them.";
            throw new ExceptionInvalidArgument($message);
        }
    }


    public function getReference() : CiVariableReference
    {
        return new CiVariableReference($this->m_key, $this->m_environmentScope);
    }


    # Accessors
    public function getKey() : string { return $this->m_key; }
    public function getValue() : ?string { return $this->m_value; }
    public function getType() : CiVariableType { return $this->m_type; }
    public function getEnvironmentScope() : string { return $this->m_environmentScope; }
    public function isProtected() : bool { return $this->m_isProtected; }
    public function getVisibility() : CiVariableVisibility { return $this->m_visibility; }
    public function expandsReferences() : bool { return $this->m_expandsReferences; }
    public function getDescription() : string { return $this->m_description; }
}
