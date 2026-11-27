<?php

/*
 * The page of every issue, across all of the projects.
 */

use Programster\GitlabSdk\Exceptions\ExceptionGitlab;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;

final class IssueController extends AbstractSlimController
{
    public static function registerWebRoutes(App $app) : void
    {
        $handleIssuesPage = function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) : ResponseInterface {
            $controller = new IssueController($request, $response, []);
            return $controller->handleIssuesPage();
        };

        $app->get('/issues', $handleIssuesPage);
    }


    public static function registerApiRoutes(App $app) : void
    {
    }


    /**
     * @throws ExceptionGitlab - if GitLab can't be asked for the issues or projects.
     */
    private function handleIssuesPage() : ResponseInterface
    {
        $gitlab = SiteSpecific::getGitlabClient();
        $issues = $gitlab->fetchIssues();
        $projects = ProjectMap::createFromCollection($gitlab->fetchProjects());
        $page = new ViewTemplateHtmlShell(new ViewIssuesPage($issues, $projects), "Issues", "/issues");
        return SlimLib::createHtmlResponse($this->m_response, $page);
    }
}
