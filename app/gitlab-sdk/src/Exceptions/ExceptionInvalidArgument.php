<?php

/*
 * A value given to the SDK can't be valid, e.g. an empty access token or a tag name GitLab would never accept.
 */

namespace Programster\GitlabSdk\Exceptions;

final class ExceptionInvalidArgument extends ExceptionGitlab
{
}
