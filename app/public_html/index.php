<?php

require_once(__DIR__ . '/../bootstrap.php');

if (ENVIRONMENT === "dev")
{
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
}

$app = Slim\Factory\AppFactory::create();

# Added before the error middleware, so it runs after it: the error middleware is the outermost.
$app->add(new RequireSettingsMiddleware($app->getResponseFactory()));

$displayErrorDetails = (ENVIRONMENT === "dev");
$errorMiddleware = $app->addErrorMiddleware(
    $displayErrorDetails,
    logErrors: true,
    logErrorDetails: true,
    logger: SiteSpecific::getLogger()
);

$slimErrorHandler = $errorMiddleware->getDefaultErrorHandler();

if (!($slimErrorHandler instanceof Slim\Interfaces\ErrorHandlerInterface))
{
    throw new LogicException("Slim's default error handler should be an ErrorHandlerInterface.");
}

$errorHandler = new SiteErrorHandler($slimErrorHandler, $app->getResponseFactory());
$errorMiddleware->setDefaultErrorHandler($errorHandler);

HomeController::registerWebRoutes($app);
HomeController::registerApiRoutes($app);

IssueController::registerWebRoutes($app);
IssueController::registerApiRoutes($app);

ProjectController::registerWebRoutes($app);
ProjectController::registerApiRoutes($app);

PipelineController::registerWebRoutes($app);
PipelineController::registerApiRoutes($app);

RegistryController::registerWebRoutes($app);
RegistryController::registerApiRoutes($app);

SettingsController::registerWebRoutes($app);
SettingsController::registerApiRoutes($app);

LogController::registerWebRoutes($app);
LogController::registerApiRoutes($app);

$app->run();
