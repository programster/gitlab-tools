<?php

/*
 * A readonly collection of issues.
 */

namespace Programster\GitlabSdk\Collections;

use Programster\Collections\AbstractReadonlyCollection;
use Programster\GitlabSdk\Models\Issue;

/**
 * @extends AbstractReadonlyCollection<Issue>
 */
final readonly class IssueCollection extends AbstractReadonlyCollection
{
    public function __construct(Issue ...$issues)
    {
        parent::__construct(...$issues);
    }
}
