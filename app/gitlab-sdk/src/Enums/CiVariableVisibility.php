<?php

/*
 * Whether a CI/CD variable's value is shown: in job logs, and to people who can see the project's settings.
 *
 * - VISIBLE: shown everywhere.
 * - MASKED: replaced with "[MASKED]" in job logs, but shown in the project's settings.
 * - MASKED_AND_HIDDEN: masked in job logs, and never shown again after it's created, even to GitLab's API (its value
 *   comes back as null). It can only be chosen when a variable is created, and can't be undone.
 *
 * GitLab only allows masking a value that's at least 8 characters, on one line, made of characters it can find in a
 * job log reliably.
 */

namespace Programster\GitlabSdk\Enums;

enum CiVariableVisibility
{
    case VISIBLE;
    case MASKED;
    case MASKED_AND_HIDDEN;


    public function isMasked() : bool
    {
        return match ($this) {
            self::VISIBLE => false,
            self::MASKED, self::MASKED_AND_HIDDEN => true,
        };
    }


    public function isHidden() : bool
    {
        return ($this === self::MASKED_AND_HIDDEN);
    }
}
