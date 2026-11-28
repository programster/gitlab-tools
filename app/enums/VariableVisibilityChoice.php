<?php

/*
 * The choices of a CI/CD variable's visibility, as the variables page's form and API name them, and the SDK's
 * CiVariableVisibility each stands for.
 */

use Programster\GitlabSdk\Enums\CiVariableVisibility;

enum VariableVisibilityChoice : string
{
    case VISIBLE = 'visible';
    case MASKED = 'masked';
    case MASKED_AND_HIDDEN = 'masked_and_hidden';


    public static function createUsingVisibility(CiVariableVisibility $visibility) : self
    {
        return match ($visibility) {
            CiVariableVisibility::VISIBLE => self::VISIBLE,
            CiVariableVisibility::MASKED => self::MASKED,
            CiVariableVisibility::MASKED_AND_HIDDEN => self::MASKED_AND_HIDDEN,
        };
    }


    public function getVisibility() : CiVariableVisibility
    {
        return match ($this) {
            self::VISIBLE => CiVariableVisibility::VISIBLE,
            self::MASKED => CiVariableVisibility::MASKED,
            self::MASKED_AND_HIDDEN => CiVariableVisibility::MASKED_AND_HIDDEN,
        };
    }
}
