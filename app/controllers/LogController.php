<?php

/*
 * The Logs pages: the list of logs, which can be filtered by level, time and message, a page at a time, and each
 * log's own page, with its full message and context.
 */

use Programster\Http\HttpCode;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;

final class LogController extends AbstractSlimController
{
    public static function registerWebRoutes(App $app) : void
    {
        $handleLogsPage = function (ServerRequestInterface $request, ResponseInterface $response) : ResponseInterface {
            $controller = new LogController($request, $response, []);
            return $controller->handleLogsPage();
        };

        $handleLogPage = function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) : ResponseInterface {
            $controller = new LogController($request, $response, $args);
            return $controller->handleLogPage();
        };

        $app->get('/logs', $handleLogsPage);
        $app->get('/logs/{logId}', $handleLogPage);
    }


    public static function registerApiRoutes(App $app) : void
    {
    }


    private function handleLogsPage() : ResponseInterface
    {
        try
        {
            $filter = LogFilter::createFromQueryParams($this->m_request->getQueryParams());
            $repository = LogRepository::create();
            $numLogs = $repository->count($filter);
            $numPages = max(1, (int) ceil($numLogs / $filter->getPerPage()->value));

            # Past the last page (e.g. from an old link, since logs were deleted), show the last page instead.
            if ($filter->getPage() > $numPages)
            {
                $filter = $filter->withPage($numPages);
            }

            $logsPage = new ViewLogsPage($filter, $repository->loadPage($filter), $numLogs, $numPages);
            $page = new ViewTemplateHtmlShell($logsPage, "Logs", "/logs");
            $response = SlimLib::createHtmlResponse($this->m_response, $page);
        }
        catch (ExceptionInvalidRequest $exception)
        {
            $response = $this->createErrorResponse("Invalid filter", $exception->getMessage(), HttpCode::BAD_REQUEST);
        }

        return $response;
    }


    private function handleLogPage() : ResponseInterface
    {
        $logId = is_string($this->m_args['logId'] ?? null) ? $this->m_args['logId'] : "";

        try
        {
            $logPage = new ViewLogPage(LogRepository::create()->load($logId));
            $page = new ViewTemplateHtmlShell($logPage, "Log", "/logs");
            $response = SlimLib::createHtmlResponse($this->m_response, $page);
        }
        catch (ExceptionNoSuchLog $exception)
        {
            $response = $this->createErrorResponse("No such log", $exception->getMessage(), HttpCode::NOT_FOUND);
        }

        return $response;
    }


    private function createErrorResponse(string $title, string $message, HttpCode $httpCode) : ResponseInterface
    {
        $page = new ViewTemplateHtmlShell(new ViewErrorPage($title, $message, false), $title, "/logs");
        return SlimLib::createHtmlResponse($this->m_response, $page, $httpCode);
    }
}
