<?php

require_once(__DIR__ . '/../bootstrap.php');

if (ENVIRONMENT === "dev")
{
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
}

$app = Slim\Factory\AppFactory::create();

# Slim runs the middleware added last first. So the error middleware is the outermost, then signing in is required
# (before anything else, the Settings page included), and then the settings are.
$app->add(new RequireSettingsMiddleware($app->getResponseFactory()));
$app->add(new App\Auth\RequireSignInMiddleware($app->getResponseFactory()));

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

App\Controllers\SignInController::registerWebRoutes($app);
App\Controllers\SignInController::registerApiRoutes($app);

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

ExportController::registerWebRoutes($app);
ExportController::registerApiRoutes($app);

VariableController::registerWebRoutes($app);
VariableController::registerApiRoutes($app);

SettingsController::registerWebRoutes($app);
SettingsController::registerApiRoutes($app);

LogController::registerWebRoutes($app);
LogController::registerApiRoutes($app);

$app->run();
