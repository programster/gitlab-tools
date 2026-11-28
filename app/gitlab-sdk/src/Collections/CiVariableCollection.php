<?php

/*
 * A readonly collection of CI/CD variables.
 */

namespace Programster\GitlabSdk\Collections;

use Programster\Collections\AbstractReadonlyCollection;
use Programster\GitlabSdk\Models\CiVariable;

/**
 * @extends AbstractReadonlyCollection<CiVariable>
 */
final readonly class CiVariableCollection extends AbstractReadonlyCollection
{
    public function __construct(CiVariable ...$variables)
    {
        parent::__construct(...$variables);
    }
}
