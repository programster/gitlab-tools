<?php

/*
 * There's no export with the name asked for, e.g. as it's been deleted.
 */

final class ExceptionNoSuchExport extends Exception
{
    public function __construct(string $fileName)
    {
        parent::__construct("There's no export called " . json_encode($fileName) . ".");
    }
}
