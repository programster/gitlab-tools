<?php

/*
 * Requires the admin to be signed in for every page and API endpoint, other than signing in itself, and GitLab
 * uploading an export (which is protected by its own signed address instead, as GitLab can't sign in). A page sends a
 * browser that isn't signed in to the sign-in page, which brings it back afterwards, and the API responds with a 401.
 */

namespace App\Auth;

use ErrorCodeEnum;
use Programster\Http\HttpCode;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SlimLib;

final readonly class RequireSignInMiddleware implements MiddlewareInterface
{
    # The paths that work without signing in: exactly these, or anything under them.
    private const array OPEN_PATHS = ['/sign-in', '/api/webhooks/project-export'];

    private ResponseFactoryInterface $m_responseFactory;


    public function __construct(ResponseFactoryInterface $responseFactory)
    {
        $this->m_responseFactory = $responseFactory;
    }


    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler) : ResponseInterface
    {
        $path = $request->getUri()->getPath();
        $isOpen = false;

        foreach (self::OPEN_PATHS as $openPath)
        {
            $isOpen = ($isOpen || $path === $openPath || str_starts_with($path, "{$openPath}/"));
        }

        if ($isOpen || AdminSession::isSignedIn($request))
        {
            $response = $handler->handle($request);
        }
        elseif (str_starts_with($path, '/api/'))
        {
            $message = "Please sign in again: your session has ended.";
            $code = ErrorCodeEnum::SIGN_IN_REQUIRED;
            $errorResponse = $this->m_responseFactory->createResponse();
            $response = SlimLib::createJsonErrorResponse($errorResponse, $message, $code, HttpCode::UNAUTHORIZED);
        }
        else
        {
            # Only a page that was being looked at is returned to afterwards, not one that was being sent a form.
            $query = $request->getUri()->getQuery();
            $returnTo = $path . (($query === "") ? "" : "?{$query}");
            $location = ($request->getMethod() === 'GET') ? "/sign-in?return=" . rawurlencode($returnTo) : "/sign-in";
            $response = SlimLib::createRedirectResponse($this->m_responseFactory->createResponse(), $location);
        }

        return $response;
    }
}
