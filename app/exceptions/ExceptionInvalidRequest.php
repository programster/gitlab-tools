<?php

/*
 * The request can't be handled as it is, e.g. it's missing a field. Its message is shown to the user, so it should
 * say what's wrong, and the API sends it with a 400 status.
 */

final class ExceptionInvalidRequest extends Exception
{
    private readonly ErrorCodeEnum $m_errorCode;


    public function __construct(string $message, ErrorCodeEnum $errorCode)
    {
        parent::__construct($message);
        $this->m_errorCode = $errorCode;
    }


    # Accessors
    public function getErrorCode() : ErrorCodeEnum { return $this->m_errorCode; }
}
