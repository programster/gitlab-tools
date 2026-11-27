<?php

/*
 * GitLab responded successfully, but with something the SDK couldn't read, e.g. invalid JSON or a missing field.
 */

namespace Programster\GitlabSdk\Exceptions;

final class ExceptionUnexpectedResponse extends ExceptionGitlab
{
}
