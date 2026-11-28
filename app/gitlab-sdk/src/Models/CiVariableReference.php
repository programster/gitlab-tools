<?php

/*
 * Which of a project's CI/CD variables to act on: a variable is identified by its key and its environment scope
 * together, as the same key can be set once for each environment (e.g. DB_PASSWORD for "staging" and "production").
 */

namespace Programster\GitlabSdk\Models;

use Programster\GitlabSdk\Exceptions\ExceptionInvalidArgument;

final readonly class CiVariableReference
{
    private string $m_key;
    private string $m_environmentScope;


    /**
     * @param string $key - the variable's key, e.g. "DB_PASSWORD".
     * @param string $environmentScope - the environments it applies to, e.g. "production", or "*" for all of them.
     * @throws ExceptionInvalidArgument - if the key isn't a valid one, or the scope is empty.
     */
    public function __construct(string $key, string $environmentScope)
    {
        CiVariableSettings::assertValidKey($key);
        CiVariableSettings::assertValidEnvironmentScope($environmentScope);
        $this->m_key = $key;
        $this->m_environmentScope = $environmentScope;
    }


    # Accessors
    public function getKey() : string { return $this->m_key; }
    public function getEnvironmentScope() : string { return $this->m_environmentScope; }
}
