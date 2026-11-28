<?php

/*
 * Until the site's settings have been saved, sends every page to the Settings page, so the first thing anyone does is
 * set up the connection to GitLab, and the API responds with a 409. The Settings page, its API, and the paths in
 * ALLOWED_PATH_PREFIXES work without settings.
 */

use Programster\Http\HttpCode;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class RequireSettingsMiddleware implements MiddlewareInterface
{
    # The paths that work before the site is set up: signing in (which comes first), the settings themselves, and the
    # logs, which can help with setting it up.
    private const array ALLOWED_PATH_PREFIXES = ['/sign-in', '/sign-out', '/settings', '/api/settings', '/logs'];

    private ResponseFactoryInterface $m_responseFactory;


    public function __construct(ResponseFactoryInterface $responseFactory)
    {
        $this->m_responseFactory = $responseFactory;
    }


    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler) : ResponseInterface
    {
        $path = $request->getUri()->getPath();
        $isAllowed = false;

        foreach (self::ALLOWED_PATH_PREFIXES as $prefix)
        {
            if ($path === $prefix || str_starts_with($path, "{$prefix}/"))
            {
                $isAllowed = true;
            }
        }

        if ($isAllowed || self::isConfigured())
        {
            $response = $handler->handle($request);
        }
        elseif (str_starts_with($path, '/api/'))
        {
            $exception = new ExceptionNotConfigured();
            $errorResponse = $this->m_responseFactory->createResponse();
            $code = ErrorCodeEnum::NOT_CONFIGURED;
            $message = $exception->getMessage();
            $response = SlimLib::createJsonErrorResponse($errorResponse, $message, $code, HttpCode::CONFLICT);
        }
        else
        {
            $response = SlimLib::createRedirectResponse($this->m_responseFactory->createResponse(), "/settings");
        }

        return $response;
    }


    private static function isConfigured() : bool
    {
        try
        {
            SiteSpecific::getSettings();
            $isConfigured = true;
        }
        catch (ExceptionNotConfigured)
        {
            $isConfigured = false;
        }

        return $isConfigured;
    }
}
