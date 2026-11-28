<?php

/*
 * The type of a CI/CD variable: an ordinary environment variable, or a file, whose value a job gets written to a
 * temporary file, with the variable set to that file's path (e.g. for a key or a config file).
 */

namespace Programster\GitlabSdk\Enums;

enum CiVariableType : string
{
    case ENV_VAR = 'env_var';
    case FILE = 'file';
}
