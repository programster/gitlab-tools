<?php

/*
 * Handles exceptions that a route doesn't. The API's endpoints get a JSON error response, shaped like
 * { "error": { "message": "...", "code": -1 } }. Pages get a page explaining what GitLab refused, are sent to the
 * Settings page if the site isn't set up, and otherwise get Slim's own error page.
 */

use Programster\GitlabSdk\Exceptions\ExceptionGitlab;
use Programster\Http\HttpCode;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpException;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Slim\Interfaces\ErrorHandlerInterface;

final readonly class SiteErrorHandler implements ErrorHandlerInterface
{
    private ErrorHandlerInterface $m_pageErrorHandler;
    private ResponseFactoryInterface $m_responseFactory;


    /**
     * @param ErrorHandlerInterface $pageErrorHandler - the handler for pages that aren't part of the API, e.g.
     * Slim's own, from ErrorMiddleware::getDefaultErrorHandler().
     *
     * @param ResponseFactoryInterface $responseFactory - creates the API's error responses.
     */
    public function __construct(ErrorHandlerInterface $pageErrorHandler, ResponseFactoryInterface $responseFactory)
    {
        $this->m_pageErrorHandler = $pageErrorHandler;
        $this->m_responseFactory = $responseFactory;
    }


    public function __invoke(
        ServerRequestInterface $request,
        Throwable $exception,
        bool $displayErrorDetails,
        bool $logErrors,
        bool $logErrorDetails
    ) : ResponseInterface
    {
        $isApiRequest = str_starts_with($request->getUri()->getPath(), '/api/');

        if ($isApiRequest)
        {
            $response = $this->createApiErrorResponse($request, $exception);
        }
        elseif ($exception instanceof ExceptionNotConfigured)
        {
            $response = SlimLib::createRedirectResponse($this->m_responseFactory->createResponse(), "/settings");
        }
        elseif ($exception instanceof ExceptionGitlab)
        {
            # The SDK's messages say what GitLab objected to (e.g. an expired token), and never include the token.
            $context = self::createLogContext($request, $exception);
            SiteSpecific::getLogger()->error("GitLab request failed: " . $exception->getMessage(), $context);
            $errorPage = new ViewErrorPage("GitLab couldn't be asked", $exception->getMessage(), true);
            $page = new ViewTemplateHtmlShell($errorPage, "GitLab error", $request->getUri()->getPath());
            $emptyResponse = $this->m_responseFactory->createResponse();
            $response = SlimLib::createHtmlResponse($emptyResponse, $page, HttpCode::BAD_GATEWAY);
        }
        else
        {
            # Logged here rather than by Slim's handler, so a missing page (e.g. a browser asking for a favicon) is
            # only a notice, rather than an error.
            $context = self::createLogContext($request, $exception);

            if ($exception instanceof HttpException && $exception->getCode() < 500)
            {
                SiteSpecific::getLogger()->notice("Page request refused: " . $exception->getMessage(), $context);
            }
            else
            {
                SiteSpecific::getLogger()->error("Page request failed: " . $exception->getMessage(), $context);
            }

            $handlePageError = $this->m_pageErrorHandler;
            $response = $handlePageError($request, $exception, $displayErrorDetails, false, false);
        }

        return $response;
    }


    private function createApiErrorResponse(ServerRequestInterface $request, Throwable $exception) : ResponseInterface
    {
        $response = $this->m_responseFactory->createResponse();

        if ($exception instanceof ExceptionInvalidRequest)
        {
            $message = $exception->getMessage();
            $errorCode = $exception->getErrorCode();
            $httpCode = HttpCode::BAD_REQUEST;
        }
        elseif ($exception instanceof ExceptionForbiddenRequest)
        {
            $message = $exception->getMessage();
            $errorCode = $exception->getErrorCode();
            $httpCode = HttpCode::FORBIDDEN;
        }
        elseif ($exception instanceof ExceptionNotConfigured)
        {
            $message = $exception->getMessage();
            $errorCode = ErrorCodeEnum::NOT_CONFIGURED;
            $httpCode = HttpCode::CONFLICT;
        }
        elseif ($exception instanceof ExceptionGitlab)
        {
            # The SDK's messages never include the access token, and say what GitLab objected to, e.g. a token
            # that's expired, which is what the user needs to know to fix it.
            $message = $exception->getMessage();
            $errorCode = ErrorCodeEnum::GITLAB_REQUEST_FAILED;
            $httpCode = HttpCode::BAD_GATEWAY;
        }
        elseif ($exception instanceof HttpNotFoundException)
        {
            $message = "No such endpoint.";
            $errorCode = ErrorCodeEnum::NO_SUCH_ENDPOINT;
            $httpCode = HttpCode::NOT_FOUND;
        }
        elseif ($exception instanceof HttpMethodNotAllowedException)
        {
            $message = "That endpoint doesn't accept " . $exception->getRequest()->getMethod() . " requests.";
            $errorCode = ErrorCodeEnum::METHOD_NOT_ALLOWED;
            $httpCode = HttpCode::METHOD_NOT_ALLOWED;
        }
        else
        {
            $message = "Whoops! something went wrong";
            $errorCode = ErrorCodeEnum::UNKNOWN;
            $httpCode = HttpCode::INTERNAL_SERVER_ERROR;
        }

        # Problems with the server or GitLab are errors. A request that was refused is only a notice.
        $context = self::createLogContext($request, $exception);

        if ($httpCode->value >= 500)
        {
            SiteSpecific::getLogger()->error("API request failed: " . $exception->getMessage(), $context);
        }
        else
        {
            SiteSpecific::getLogger()->notice("API request refused: " . $exception->getMessage(), $context);
        }

        return SlimLib::createJsonErrorResponse($response, $message, $errorCode, $httpCode);
    }


    /**
     * What to log with an exception: the request, and the exception itself, which the logger stores in full, with
     * its trace.
     *
     * @return array<string, mixed>
     */
    private static function createLogContext(ServerRequestInterface $request, Throwable $exception) : array
    {
        return [
            'method' => $request->getMethod(),
            'path' => $request->getUri()->getPath(),
            'exception' => $exception,
        ];
    }
}
