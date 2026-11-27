<?php

/*
 * Checks that a request which changes something came from this site's own pages, rather than from another site the
 * user has open (cross-site request forgery), as this site has no sign-in to protect it.
 */

use Psr\Http\Message\ServerRequestInterface;

final class RequestGuard
{
    /**
     * Check that a request is JSON from this site's own pages. Another site can't send a JSON request here without
     * the browser first asking this site's permission (a CORS preflight), which it never gives, and browsers say
     * where a request came from in the Sec-Fetch-Site header, which pages can't change.
     *
     * @throws ExceptionForbiddenRequest - if it isn't JSON, or a browser says it came from another site.
     */
    public static function assertSameOriginJson(ServerRequestInterface $request) : void
    {
        $contentType = strtolower(trim(explode(";", $request->getHeaderLine('Content-Type'))[0]));
        $fetchSite = strtolower($request->getHeaderLine('Sec-Fetch-Site'));

        if ($contentType !== 'application/json')
        {
            throw new ExceptionForbiddenRequest("This endpoint only accepts JSON.", ErrorCodeEnum::CROSS_SITE_REQUEST);
        }

        if ($fetchSite !== "" && $fetchSite !== 'same-origin')
        {
            $message = "This request came from another site, so it was refused.";
            throw new ExceptionForbiddenRequest($message, ErrorCodeEnum::CROSS_SITE_REQUEST);
        }
    }
}
