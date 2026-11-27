<?php

/*
 * The request isn't allowed, e.g. it came from another site, or an export upload's signature is wrong. Its message is
 * shown to the user, and the API sends it with a 403 status.
 */

final class ExceptionForbiddenRequest extends Exception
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
