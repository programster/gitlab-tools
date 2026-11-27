<?php

/*
 * Helpers for building Slim's responses.
 */

use Programster\AbstractView\AbstractView;
use Programster\Http\HttpCode;
use Psr\Http\Message\ResponseInterface;

final class SlimLib
{
    /**
     * Create a response for a full page load.
     *
     * @param ResponseInterface $response - the existing response to work with.
     *
     * @param AbstractView $page - the page to send, e.g. a page view in the HTML shell template.
     *
     * @param HttpCode $httpCode - the HTTP status code, e.g. BAD_REQUEST for a form shown again with an error. Defaults
     * to 200 (OK).
     *
     * @return ResponseInterface
     */
    public static function createHtmlResponse(
        ResponseInterface $response,
        AbstractView $page,
        HttpCode $httpCode = HttpCode::OK
    ) : ResponseInterface
    {
        $response->getBody()->write((string) $page);
        $htmlResponse = $response->withHeader('Content-Type', 'text/html; charset=utf-8');
        return $htmlResponse->withStatus($httpCode->value);
    }


    /**
     * Create a JSON response.
     * @param ResponseInterface $response - the existing response to work with.
     * @param array<mixed>|stdClass|JsonSerializable $responseData - the data to send.
     * @param HttpCode $httpCode - the HTTP status code. Defaults to 200 (OK).
     * @return ResponseInterface
     */
    public static function createJsonResponse(
        ResponseInterface $response,
        array|stdClass|JsonSerializable $responseData,
        HttpCode $httpCode = HttpCode::OK
    ) : ResponseInterface
    {
        $response->getBody()->write(json_encode($responseData, JSON_THROW_ON_ERROR));
        $jsonResponse = $response->withHeader('Content-Type', 'application/json');
        $jsonResponse = $jsonResponse->withHeader('Cache-Control', 'no-cache');
        return $jsonResponse->withStatus($httpCode->value);
    }


    /**
     * Create a JSON error response, shaped like { "error": { "message": "...", "code": -1 } }.
     *
     * @param ResponseInterface $response - the existing response to work with.
     *
     * @param string $message - the message for the user.
     *
     * @param ErrorCodeEnum $errorCode - the application-specific code for the error, which lets the front end tell
     * apart errors with the same HTTP status.
     *
     * @param HttpCode $httpCode - the HTTP status code.
     *
     * @return ResponseInterface
     */
    public static function createJsonErrorResponse(
        ResponseInterface $response,
        string $message,
        ErrorCodeEnum $errorCode,
        HttpCode $httpCode
    ) : ResponseInterface
    {
        $responseData = ['error' => ['message' => $message, 'code' => $errorCode->value]];
        return SlimLib::createJsonResponse($response, $responseData, $httpCode);
    }


    /**
     * Create a redirect response.
     *
     * @param ResponseInterface $response - the existing response to work with.
     *
     * @param string $newLocation - where you wish to redirect the user, e.g. a path on this site.
     *
     * @param bool $useTemporaryRedirect - whether this redirect is temporary, or the browser should cache it.
     * Defaults to temporary.
     *
     * @return ResponseInterface - the redirect response.
     */
    public static function createRedirectResponse(
        ResponseInterface $response,
        string $newLocation,
        bool $useTemporaryRedirect = true
    ) : ResponseInterface
    {
        $httpCode = ($useTemporaryRedirect) ? HttpCode::FOUND : HttpCode::MOVED_PERMANENTLY;
        return $response->withHeader('Location', $newLocation)->withStatus($httpCode->value);
    }
}
