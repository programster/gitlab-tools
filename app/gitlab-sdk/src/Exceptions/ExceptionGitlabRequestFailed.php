<?php

/*
 * GitLab answered a request with an error status, e.g. 401 for a token that's expired or been revoked, 403 for one
 * without the scope the request needs (or a protected tag), or 404 for something that doesn't exist.
 */

namespace Programster\GitlabSdk\Exceptions;

final class ExceptionGitlabRequestFailed extends ExceptionGitlab
{
    private readonly int $m_httpStatus;


    /**
     * @param string $method - the request's HTTP method, e.g. "DELETE".
     * @param string $path - the API path that was requested, without the token or host, e.g. "/projects/5".
     * @param int $httpStatus - the status GitLab responded with.
     * @param string $gitlabMessage - the message GitLab gave with it, if any.
     */
    public function __construct(string $method, string $path, int $httpStatus, string $gitlabMessage)
    {
        $this->m_httpStatus = $httpStatus;
        $hint = self::getHint($httpStatus);
        $detail = ($gitlabMessage !== "") ? ": {$gitlabMessage}" : "";
        parent::__construct("GitLab responded to {$method} {$path} with {$httpStatus}{$detail}.{$hint}");
    }


    private static function getHint(int $httpStatus) : string
    {
        $redirectHint = " GitLab redirected the request, so check its URL, e.g. that it starts with https://.";

        return match ($httpStatus) {
            301, 302, 303, 307, 308 => $redirectHint,
            401 => " The access token may have expired or been revoked.",
            403 => " The access token may be missing the scope this needs (e.g. api), or the resource is protected.",
            429 => " GitLab's rate limit was reached, so try again later.",
            default => "",
        };
    }


    # Accessors
    public function getHttpStatus() : int { return $this->m_httpStatus; }
}
