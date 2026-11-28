<?php

/*
 * Checks that a request which changes something came from this site's own pages, rather than from another site the
 * user has open (cross-site request forgery). The session cookie is SameSite=Lax as well, but this also covers
 * browsers that don't support that, and requests that need no sign-in.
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


    /**
     * Check that a form was sent from this site's own pages, e.g. the sign-in form. Browsers say where a request came
     * from in the Sec-Fetch-Site header, and older ones in the Origin header, which pages can't change.
     *
     * @throws ExceptionForbiddenRequest - if a browser says it came from another site.
     */
    public static function assertSameOriginForm(ServerRequestInterface $request) : void
    {
        $fetchSite = strtolower($request->getHeaderLine('Sec-Fetch-Site'));
        $origin = $request->getHeaderLine('Origin');
        $originHost = strtolower((string) parse_url($origin, PHP_URL_HOST));
        $originPort = parse_url($origin, PHP_URL_PORT);
        $origin = $originHost . (is_int($originPort) ? ":{$originPort}" : "");
        $host = strtolower($request->getHeaderLine('Host'));

        $isCrossSite = (
               ($fetchSite !== "" && $fetchSite !== 'same-origin')
            || ($fetchSite === "" && $origin !== "" && $origin !== $host)
        );

        if ($isCrossSite)
        {
            $message = "This request came from another site, so it was refused.";
            throw new ExceptionForbiddenRequest($message, ErrorCodeEnum::CROSS_SITE_REQUEST);
        }
    }
}
