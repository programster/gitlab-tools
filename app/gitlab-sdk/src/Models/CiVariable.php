<?php

/*
 * One of a project's CI/CD variables, as GitLab gives it.
 */

namespace Programster\GitlabSdk\Models;

use Programster\GitlabSdk\Enums\CiVariableType;
use Programster\GitlabSdk\Enums\CiVariableVisibility;
use Programster\GitlabSdk\Exceptions\ExceptionInvalidArgument;
use Programster\GitlabSdk\Exceptions\ExceptionUnexpectedResponse;
use Programster\GitlabSdk\Internal\ApiObjectReader;

final readonly class CiVariable
{
    private CiVariableSettings $m_settings;


    /**
     * @param CiVariableSettings $settings - its settings. Its value is null if it's hidden, as GitLab never gives a
     * hidden variable's value.
     */
    public function __construct(CiVariableSettings $settings)
    {
        $this->m_settings = $settings;
    }


    /**
     * Create one from an object in GitLab's project variables API responses.
     * @throws ExceptionUnexpectedResponse - if the object is missing a field, or one is of the wrong type or invalid.
     */
    public static function createFromApiObject(\stdClass $data) : self
    {
        $typeValue = ApiObjectReader::readString($data, 'variable_type');
        $type = CiVariableType::tryFrom($typeValue);
        $isHidden = (($data->hidden ?? false) === true);
        $isMasked = (($data->masked ?? false) === true);

        if ($type === null)
        {
            throw new ExceptionUnexpectedResponse("GitLab gave a variable of an unknown type: {$typeValue}.");
        }

        $visibility = match (true) {
            $isHidden => CiVariableVisibility::MASKED_AND_HIDDEN,
            $isMasked => CiVariableVisibility::MASKED,
            default => CiVariableVisibility::VISIBLE,
        };

        try
        {
            $settings = new CiVariableSettings(
                ApiObjectReader::readString($data, 'key'),
                $isHidden ? null : ApiObjectReader::readStringOrEmpty($data, 'value'),
                $type,
                ApiObjectReader::readString($data, 'environment_scope'),
                (($data->protected ?? false) === true),
                $visibility,
                (($data->raw ?? false) !== true),
                ApiObjectReader::readStringOrEmpty($data, 'description')
            );
        }
        catch (ExceptionInvalidArgument $exception)
        {
            throw new ExceptionUnexpectedResponse("GitLab gave an invalid variable: {$exception->getMessage()}");
        }

        return new self($settings);
    }


    public function getReference() : CiVariableReference
    {
        return $this->m_settings->getReference();
    }


    # Accessors
    public function getSettings() : CiVariableSettings { return $this->m_settings; }
    public function getKey() : string { return $this->m_settings->getKey(); }
    public function getValue() : ?string { return $this->m_settings->getValue(); }
    public function getType() : CiVariableType { return $this->m_settings->getType(); }
    public function getEnvironmentScope() : string { return $this->m_settings->getEnvironmentScope(); }
    public function isProtected() : bool { return $this->m_settings->isProtected(); }
    public function getVisibility() : CiVariableVisibility { return $this->m_settings->getVisibility(); }
    public function expandsReferences() : bool { return $this->m_settings->expandsReferences(); }
    public function getDescription() : string { return $this->m_settings->getDescription(); }
}
