<?php

/*
 * A project's CI/CD variables page, and the endpoints its script uses to list the variables, read one's value, add one
 * (or a clone of one), update one, and delete one, in GitLab.
 *
 * The variables are usually secrets, so:
 *
 * - The list never includes their values. A value is only sent when its variable is opened, to edit or clone it.
 * - Every response tells the browser not to store it, and every change must be JSON from this site's own pages.
 * - Values are never cached in the database, or logged: the logs only say which variable was changed.
 *
 * Reading and changing them needs the token's user to be at least a Maintainer of the project, and the token to have
 * the api scope.
 */

use Programster\GitlabSdk\Enums\CiVariableType;
use Programster\GitlabSdk\Exceptions\ExceptionGitlab;
use Programster\GitlabSdk\Exceptions\ExceptionGitlabRequestFailed;
use Programster\GitlabSdk\Exceptions\ExceptionInvalidArgument;
use Programster\GitlabSdk\GitlabClient;
use Programster\GitlabSdk\Models\CiVariable;
use Programster\GitlabSdk\Models\CiVariableReference;
use Programster\GitlabSdk\Models\CiVariableSettings;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;

final class VariableController extends AbstractSlimController
{
    public static function registerWebRoutes(App $app) : void
    {
        $handleVariablesPage = function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) : ResponseInterface {
            $controller = new VariableController($request, $response, $args);
            return $controller->handleVariablesPage($controller->getIntArg('projectId'));
        };

        $app->get('/projects/{projectId:[0-9]+}/variables', $handleVariablesPage);
    }


    public static function registerApiRoutes(App $app) : void
    {
        $handleList = function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) : ResponseInterface {
            $controller = new VariableController($request, $response, $args);
            return $controller->handleListVariables($controller->getIntArg('projectId'));
        };

        $handleRead = function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) : ResponseInterface {
            $controller = new VariableController($request, $response, $args);
            return $controller->handleReadVariable($controller->getIntArg('projectId'));
        };

        $handleCreate = function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) : ResponseInterface {
            $controller = new VariableController($request, $response, $args);
            return $controller->handleCreateVariable($controller->getIntArg('projectId'));
        };

        $handleUpdate = function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) : ResponseInterface {
            $controller = new VariableController($request, $response, $args);
            return $controller->handleUpdateVariable($controller->getIntArg('projectId'));
        };

        $handleDelete = function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) : ResponseInterface {
            $controller = new VariableController($request, $response, $args);
            return $controller->handleDeleteVariable($controller->getIntArg('projectId'));
        };

        $variablesPath = '/api/projects/{projectId:[0-9]+}/variables';

        # The project's variables, without their values.
        $app->get($variablesPath, $handleList);

        # One variable, with its value, sent as JSON: { "key": "DB_PASSWORD", "environment_scope": "staging" }. It's a
        # POST, so only this site's own pages can read a value.
        $app->post("{$variablesPath}/read", $handleRead);

        # Add a variable (or a clone of one), sent as JSON: { "variable": { ...its settings } }.
        $app->post($variablesPath, $handleCreate);

        # Change a variable, sent as JSON: { "original": { "key", "environment_scope" }, "variable": { ... } }.
        $app->post("{$variablesPath}/update", $handleUpdate);

        # Delete a variable, sent as JSON: { "key": "DB_PASSWORD", "environment_scope": "staging" }.
        $app->post("{$variablesPath}/delete", $handleDelete);
    }


    /**
     * @throws ExceptionGitlab - if GitLab can't be asked for the project.
     */
    private function handleVariablesPage(int $projectId) : ResponseInterface
    {
        $project = SiteSpecific::getGitlabClient()->fetchProject($projectId);
        $pageView = new ViewProjectVariablesPage($project);
        $title = "{$project->getName()} variables";
        $page = new ViewTemplateHtmlShell($pageView, $title, "/projects/{$projectId}/variables");
        return SlimLib::createHtmlResponse($this->m_response, $page);
    }


    /**
     * List the project's variables, by key and then environment, without their values.
     * @throws ExceptionGitlab - if GitLab can't be asked for them (e.g. the token's user isn't a Maintainer).
     */
    private function handleListVariables(int $projectId) : ResponseInterface
    {
        $variables = SiteSpecific::getGitlabClient()->fetchProjectVariables($projectId)->toArray();

        $compareKeys = function (CiVariable $a, CiVariable $b) : int {
            return [$a->getKey(), $a->getEnvironmentScope()] <=> [$b->getKey(), $b->getEnvironmentScope()];
        };

        usort($variables, $compareKeys);
        $variablesData = array_map(self::createVariableData(...), $variables);
        return $this->createPrivateJsonResponse(['variables' => $variablesData]);
    }


    /**
     * Send one variable, with its value (null if it's hidden, as GitLab never gives a hidden variable's value).
     * @throws ExceptionForbiddenRequest - if the request isn't JSON from this site's own pages.
     * @throws ExceptionInvalidRequest - if it doesn't say which variable properly.
     * @throws ExceptionGitlab - if GitLab can't be asked for it (e.g. it's been deleted).
     */
    private function handleReadVariable(int $projectId) : ResponseInterface
    {
        RequestGuard::assertSameOriginJson($this->m_request);
        $reference = self::readReference($this->readJsonBody());
        $variable = SiteSpecific::getGitlabClient()->fetchProjectVariable($projectId, $reference);
        $variableData = [...self::createVariableData($variable), 'value' => $variable->getValue()];
        return $this->createPrivateJsonResponse(['variable' => $variableData]);
    }


    /**
     * Add a variable, e.g. a clone of another with a different key or environment, unless one with its key and
     * environment already exists.
     *
     * @throws ExceptionForbiddenRequest - if the request isn't JSON from this site's own pages.
     * @throws ExceptionInvalidRequest - if the settings aren't valid, or such a variable already exists.
     * @throws ExceptionGitlab - if GitLab refuses for another reason.
     */
    private function handleCreateVariable(int $projectId) : ResponseInterface
    {
        RequestGuard::assertSameOriginJson($this->m_request);
        $settings = self::readSettings($this->readJsonBody()['variable'] ?? null);
        $gitlab = SiteSpecific::getGitlabClient();
        self::assertNoSuchVariable($gitlab, $projectId, $settings->getReference());

        $createVariable = function () use ($gitlab, $projectId, $settings) : CiVariable {
            return $gitlab->createProjectVariable($projectId, $settings);
        };

        $variable = self::sendToGitlab($createVariable, $settings);

        $message = "Added " . self::describe($variable->getReference()) . ".";
        $this->log("Added the CI/CD variable", $projectId, $variable->getReference());
        return $this->createPrivateJsonResponse(['message' => $message]);
    }


    /**
     * Change a variable. GitLab can't change a variable's key, so a new key adds a variable with it (and the same
     * value, unless a new one's given), then deletes the old one. Whether it's hidden can't be changed either.
     *
     * @throws ExceptionForbiddenRequest - if the request isn't JSON from this site's own pages.
     *
     * @throws ExceptionInvalidRequest - if the settings aren't valid, it would clash with another variable, it would
     * change whether it's hidden, or it's hidden and a new key was given without a value.
     *
     * @throws ExceptionGitlab - if GitLab refuses for another reason, or the variable has been deleted.
     */
    private function handleUpdateVariable(int $projectId) : ResponseInterface
    {
        RequestGuard::assertSameOriginJson($this->m_request);
        $body = $this->readJsonBody();
        $original = self::readReference(is_array($body['original'] ?? null) ? $body['original'] : []);
        $settings = self::readSettings($body['variable'] ?? null);
        $gitlab = SiteSpecific::getGitlabClient();
        $existing = $gitlab->fetchProjectVariable($projectId, $original);
        $newReference = $settings->getReference();
        $isMoved = (self::describe($newReference) !== self::describe($original));

        if ($existing->getVisibility()->isHidden() !== $settings->getVisibility()->isHidden())
        {
            $message =
                "Whether a variable is hidden can only be chosen when it's created. Clone it into a new variable "
                . "instead, then delete this one.";

            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::INVALID_VARIABLE);
        }

        if ($isMoved)
        {
            self::assertNoSuchVariable($gitlab, $projectId, $newReference);
        }

        if ($settings->getKey() === $original->getKey())
        {
            $updateVariable = function () use ($gitlab, $projectId, $original, $settings) : CiVariable {
                return $gitlab->updateProjectVariable($projectId, $original, $settings);
            };

            self::sendToGitlab($updateVariable, $settings);
        }
        else
        {
            $this->renameVariable($gitlab, $projectId, $existing, $settings);
        }

        $message = "Saved " . self::describe($newReference) . ".";
        $this->log("Changed the CI/CD variable " . self::describe($original) . " to", $projectId, $newReference);
        return $this->createPrivateJsonResponse(['message' => $message]);
    }


    /**
     * Delete a variable.
     * @throws ExceptionForbiddenRequest - if the request isn't JSON from this site's own pages.
     * @throws ExceptionInvalidRequest - if it doesn't say which variable properly.
     * @throws ExceptionGitlab - if GitLab refuses, e.g. as it's already been deleted.
     */
    private function handleDeleteVariable(int $projectId) : ResponseInterface
    {
        RequestGuard::assertSameOriginJson($this->m_request);
        $reference = self::readReference($this->readJsonBody());
        SiteSpecific::getGitlabClient()->deleteProjectVariable($projectId, $reference);
        $this->log("Deleted the CI/CD variable", $projectId, $reference);
        $message = "Deleted " . self::describe($reference) . ".";
        return $this->createPrivateJsonResponse(['message' => $message]);
    }


    /**
     * Create a JSON response the browser won't store (e.g. in its cache), as it may hold a variable's value.
     * @param array<string, mixed> $responseData
     */
    private function createPrivateJsonResponse(array $responseData) : ResponseInterface
    {
        $response = SlimLib::createJsonResponse($this->m_response, $responseData);
        return $response->withHeader('Cache-Control', 'no-store');
    }


    /**
     * Give a variable a new key: add one with the new key (and its value, if no new one's given), then delete the old.
     * @throws ExceptionInvalidRequest - if it's hidden, so its value can't be read, and no new value was given.
     * @throws ExceptionGitlab - if GitLab refuses.
     */
    private function renameVariable(
        GitlabClient $gitlab,
        int $projectId,
        CiVariable $existing,
        CiVariableSettings $settings
    ) : void
    {
        $value = $settings->getValue() ?? $existing->getValue();

        if ($value === null)
        {
            $message = "A hidden variable's value can't be read, so enter its value to give it a new key.";
            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::INVALID_VARIABLE);
        }

        $renamed = new CiVariableSettings(
            $settings->getKey(),
            $value,
            $settings->getType(),
            $settings->getEnvironmentScope(),
            $settings->isProtected(),
            $settings->getVisibility(),
            $settings->expandsReferences(),
            $settings->getDescription()
        );

        $createRenamed = function () use ($gitlab, $projectId, $renamed) : CiVariable {
            return $gitlab->createProjectVariable($projectId, $renamed);
        };

        self::sendToGitlab($createRenamed, $renamed);

        $gitlab->deleteProjectVariable($projectId, $existing->getReference());
    }


    /**
     * Log a change to a variable, saying which it was (never its value).
     */
    private function log(string $action, int $projectId, CiVariableReference $reference) : void
    {
        $logContext = [
            'project_id' => $projectId,
            'key' => $reference->getKey(),
            'environment_scope' => $reference->getEnvironmentScope(),
        ];

        $message = "{$action} " . self::describe($reference) . " in project {$projectId}.";
        SiteSpecific::getLogger()->info($message, $logContext);
    }


    /**
     * Check no variable already has a key and environment, as GitLab only allows one of each.
     * @throws ExceptionInvalidRequest - if one does.
     * @throws ExceptionGitlab - if GitLab can't be asked for the variables.
     */
    private static function assertNoSuchVariable(
        GitlabClient $gitlab,
        int $projectId,
        CiVariableReference $reference
    ) : void
    {
        foreach ($gitlab->fetchProjectVariables($projectId) as $variable)
        {
            if (self::describe($variable->getReference()) === self::describe($reference))
            {
                $message =
                    "There's already a variable " . self::describe($reference) . ". Choose a different key or "
                    . "environment.";

                throw new ExceptionInvalidRequest($message, ErrorCodeEnum::VARIABLE_ALREADY_EXISTS);
            }
        }
    }


    /**
     * Send a change to GitLab, turning its refusal of the settings (a 400, e.g. for a value it can't mask) into an
     * invalid request, so the page can say what GitLab said is wrong with them.
     *
     * @param Closure(): CiVariable $send - sends the change.
     *
     * @param CiVariableSettings $settings - the settings being sent, to explain a refusal of a masked value.
     *
     * @return CiVariable - the variable, as GitLab saved it.
     *
     * @throws ExceptionInvalidRequest - if GitLab refused the settings.
     *
     * @throws ExceptionGitlab - if GitLab couldn't be asked, or refused for another reason.
     */
    private static function sendToGitlab(Closure $send, CiVariableSettings $settings) : CiVariable
    {
        try
        {
            $variable = $send();
        }
        catch (ExceptionGitlabRequestFailed $exception)
        {
            if ($exception->getHttpStatus() !== 400)
            {
                throw $exception;
            }

            # GitLab only says a value it can't mask "is invalid", so say why.
            $isValueRefused = str_contains($exception->getMessage(), '"value"');
            $isMaskingRefused = ($settings->getVisibility()->isMasked() && $isValueRefused);

            $message = $isMaskingRefused
                ? "GitLab can't mask this value. A masked value must be at least 8 characters, on one line, with no "
                    . "spaces, and only use characters GitLab can mask (letters, digits and a few symbols)."
                : "GitLab refused the variable: " . $exception->getMessage();

            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::INVALID_VARIABLE);
        }

        return $variable;
    }


    /**
     * Read which variable a request is about, from its key and environment scope.
     * @param array<mixed> $data
     * @throws ExceptionInvalidRequest - if either is missing or invalid.
     */
    private static function readReference(array $data) : CiVariableReference
    {
        $key = $data['key'] ?? null;
        $environmentScope = $data['environment_scope'] ?? null;

        try
        {
            if (!is_string($key) || !is_string($environmentScope))
            {
                throw new ExceptionInvalidArgument("Say which variable, by its \"key\" and \"environment_scope\".");
            }

            $reference = new CiVariableReference($key, $environmentScope);
        }
        catch (ExceptionInvalidArgument $exception)
        {
            throw new ExceptionInvalidRequest($exception->getMessage(), ErrorCodeEnum::INVALID_VARIABLE);
        }

        return $reference;
    }


    /**
     * Read a variable's settings from a request. A null value means "keep its value", which only changing a variable
     * allows.
     *
     * @throws ExceptionInvalidRequest - if any setting is missing or invalid.
     */
    private static function readSettings(mixed $data) : CiVariableSettings
    {
        $fields = is_array($data) ? $data : [];
        $value = $fields['value'] ?? null;
        $typeValue = $fields['type'] ?? null;
        $visibilityValue = $fields['visibility'] ?? null;
        $type = CiVariableType::tryFrom(is_string($typeValue) ? $typeValue : "");
        $visibility = VariableVisibilityChoice::tryFrom(is_string($visibilityValue) ? $visibilityValue : "");
        $isProtected = $fields['protected'] ?? null;
        $expands = $fields['expand'] ?? null;
        $description = $fields['description'] ?? "";

        $isValid = (
               is_array($data)
            && is_string($fields['key'] ?? null)
            && is_string($fields['environment_scope'] ?? null)
            && ($value === null || is_string($value))
            && $type !== null
            && $visibility !== null
            && is_bool($isProtected)
            && is_bool($expands)
            && is_string($description)
        );

        try
        {
            if (!$isValid)
            {
                throw new ExceptionInvalidArgument("The variable's settings are missing, or aren't valid.");
            }

            $settings = new CiVariableSettings(
                $fields['key'],
                $value,
                $type,
                $fields['environment_scope'],
                $isProtected,
                $visibility->getVisibility(),
                $expands,
                $description
            );
        }
        catch (ExceptionInvalidArgument $exception)
        {
            throw new ExceptionInvalidRequest($exception->getMessage(), ErrorCodeEnum::INVALID_VARIABLE);
        }

        return $settings;
    }


    /**
     * A variable's settings, for the page, without its value.
     * @return array<string, string|bool>
     */
    private static function createVariableData(CiVariable $variable) : array
    {
        return [
            'key' => $variable->getKey(),
            'environment_scope' => $variable->getEnvironmentScope(),
            'type' => $variable->getType()->value,
            'visibility' => VariableVisibilityChoice::createUsingVisibility($variable->getVisibility())->value,
            'protected' => $variable->isProtected(),
            'expand' => $variable->expandsReferences(),
            'description' => $variable->getDescription(),
        ];
    }


    /**
     * Name a variable by its key and environment, e.g. "DB_PASSWORD (production)", or "DB_PASSWORD (all environments)".
     */
    private static function describe(CiVariableReference $reference) : string
    {
        $scope = $reference->getEnvironmentScope();
        $environment = ($scope === "*") ? "all environments" : $scope;
        return "{$reference->getKey()} ({$environment})";
    }
}
