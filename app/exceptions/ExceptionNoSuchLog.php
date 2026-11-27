<?php

/*
 * There's no log with the ID asked for, e.g. as it was deleted for being old, or the ID isn't a UUID.
 */

final class ExceptionNoSuchLog extends Exception
{
    public function __construct(string $id)
    {
        parent::__construct("There's no log with the ID " . json_encode($id) . ".");
    }
}
