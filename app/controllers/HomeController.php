<?php

/*
 * The home page.
 */

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;

final class HomeController extends AbstractSlimController
{
    public static function registerWebRoutes(App $app) : void
    {
        $handleHomePage = function (ServerRequestInterface $request, ResponseInterface $response) : ResponseInterface {
            $controller = new HomeController($request, $response, []);
            return $controller->handleHomePage();
        };

        $app->get('/', $handleHomePage);
    }


    public static function registerApiRoutes(App $app) : void
    {
    }


    private function handleHomePage() : ResponseInterface
    {
        $page = new ViewTemplateHtmlShell(new ViewHomePage(), "Home", "/");
        return SlimLib::createHtmlResponse($this->m_response, $page);
    }
}
