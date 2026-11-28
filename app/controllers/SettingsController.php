<?php

/*
 * The Settings page, where the connection to GitLab and the site's own address are set up (which is required before
 * anything else can be used), and the API endpoints its script uses to test and save them.
 *
 * The saved access token is never sent back to the browser, and is only ever sent to the GitLab address it was saved
 * for: changing the address means entering the token again, so nobody who can open the page can have it sent to a
 * server of their own.
 */

use Programster\GitlabSdk\Enums\TransportSecurity;
use Programster\GitlabSdk\Exceptions\ExceptionGitlab;
use Programster\GitlabSdk\Exceptions\ExceptionGitlabRequestFailed;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;

final class SettingsController extends AbstractSlimController
{
    # A token that expires sooner than this many days away gets a warning, so there's time to replace it.
    private const int EXPIRY_WARNING_DAYS = 30;


    public static function registerWebRoutes(App $app) : void
    {
        $handleSettingsPage = function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) : ResponseInterface {
            $controller = new SettingsController($request, $response, []);
            return $controller->handleSettingsPage();
        };

        $app->get('/settings', $handleSettingsPage);
    }


    public static function registerApiRoutes(App $app) : void
    {
        $handleTest = function (ServerRequestInterface $request, ResponseInterface $response) : ResponseInterface {
            $controller = new SettingsController($request, $response, []);
            return $controller->handleTest();
        };

        $handleSave = function (ServerRequestInterface $request, ResponseInterface $response) : ResponseInterface {
            $controller = new SettingsController($request, $response, []);
            return $controller->handleSave();
        };

        # Test GitLab connection details, without saving them.
        $app->post('/api/settings/test', $handleTest);

        # Test and save the settings.
        $app->post('/api/settings', $handleSave);
    }


    private function handleSettingsPage() : ResponseInterface
    {
        try
        {
            $settings = SiteSpecific::getSettings();
            $connection = $settings->getGitlabConnection();
            $allowPlainHttp = ($connection->getTransportSecurity() === TransportSecurity::ALLOW_PLAIN_HTTP);
            $gitlabUrl = $connection->getGitlabUrl();
            $settingsPage = new ViewSettingsPage(true, $gitlabUrl, $allowPlainHttp, $settings->getPublicUrl());
        }
        catch (ExceptionNotConfigured)
        {
            $settingsPage = new ViewSettingsPage(false, "", false, $this->createSuggestedPublicUrl());
        }

        $page = new ViewTemplateHtmlShell($settingsPage, "Settings", "/settings");
        return SlimLib::createHtmlResponse($this->m_response, $page);
    }


    /**
     * Test connection details: which user the token belongs to, and the token's scopes and expiry, with warnings
     * about anything that'll stop part of the site working.
     *
     * @throws ExceptionForbiddenRequest - if the request isn't JSON from this site's own pages.
     * @throws ExceptionInvalidRequest - if the details can't be valid, or the token is needed and missing.
     * @throws ExceptionGitlab - if GitLab can't be reached, or refuses the token.
     */
    private function handleTest() : ResponseInterface
    {
        RequestGuard::assertSameOriginJson($this->m_request);
        $connection = $this->readConnection($this->readJsonBody());
        return SlimLib::createJsonResponse($this->m_response, self::testConnection($connection));
    }


    /**
     * Test the settings, and save them if they work.
     * @throws ExceptionForbiddenRequest - if the request isn't JSON from this site's own pages.
     * @throws ExceptionInvalidRequest - if the settings can't be valid, or the token is needed and missing.
     * @throws ExceptionGitlab - if GitLab can't be reached, or refuses the token, in which case nothing is saved.
     */
    private function handleSave() : ResponseInterface
    {
        RequestGuard::assertSameOriginJson($this->m_request);
        $body = $this->readJsonBody();
        $connection = $this->readConnection($body);
        $publicUrl = is_string($body['public_url'] ?? null) ? $body['public_url'] : "";
        $testResult = self::testConnection($connection);

        try
        {
            # Keep the same signing key, so exports GitLab is still working on can still be uploaded.
            $webhookSecret = SiteSpecific::getSettings()->getWebhookSecret();
            $settings = new SiteSettings($connection, $publicUrl, $webhookSecret);
        }
        catch (ExceptionNotConfigured)
        {
            $settings = SiteSettings::createWithNewWebhookSecret($connection, $publicUrl);
        }

        $isNewGitlab = SettingsTable::getInstance()->saveSettings($settings);

        # The token may see different projects, so sync them straight away. For a new GitLab, the cache has been
        # emptied, and the workers fill it again from scratch.
        (new SyncRequester(SiteSpecific::getTaskQueue()))->requestSync(SyncKind::PROJECTS, SyncPriority::REQUESTED);

        # Never the token itself.
        $logContext = [
            'gitlab_url' => $connection->getGitlabUrl(),
            'gitlab_user' => $testResult['user']['username'],
            'public_url' => $settings->getPublicUrl(),
            'cache_emptied' => $isNewGitlab,
        ];

        SiteSpecific::getLogger()->info("The settings were saved.", $logContext);

        $testResult['message'] = $isNewGitlab
            ? "The settings have been saved. The pages are being filled in from GitLab, which can take a minute."
            : "The settings have been saved.";

        return SlimLib::createJsonResponse($this->m_response, $testResult);
    }


    /**
     * Read the connection details from a request. An empty token means "keep the saved one", which is only allowed
     * while the GitLab address is the one it was saved for.
     *
     * @param array<mixed> $body - the request's JSON body.
     *
     * @return GitlabConnection
     *
     * @throws ExceptionInvalidRequest - if the details can't be valid, or the token is needed and missing.
     */
    private function readConnection(array $body) : GitlabConnection
    {
        $gitlabUrl = is_string($body['gitlab_url'] ?? null) ? $body['gitlab_url'] : "";
        $accessToken = is_string($body['access_token'] ?? null) ? trim($body['access_token']) : "";
        $allowPlainHttp = (($body['allow_plain_http'] ?? false) === true);

        $transportSecurity = $allowPlainHttp
            ? TransportSecurity::ALLOW_PLAIN_HTTP
            : TransportSecurity::REQUIRE_HTTPS;

        if ($accessToken === "")
        {
            $accessToken = $this->readSavedTokenFor($gitlabUrl);
        }

        return new GitlabConnection($gitlabUrl, $accessToken, $transportSecurity);
    }


    /**
     * Get the saved access token, for the GitLab address it was saved for.
     * @throws ExceptionInvalidRequest - if there isn't one, or it was saved for a different address.
     */
    private function readSavedTokenFor(string $gitlabUrl) : string
    {
        try
        {
            $savedConnection = SiteSpecific::getSettings()->getGitlabConnection();
        }
        catch (ExceptionNotConfigured)
        {
            throw new ExceptionInvalidRequest("Please enter the access token.", ErrorCodeEnum::MISSING_ACCESS_TOKEN);
        }

        if ($savedConnection->getGitlabUrl() !== GitlabConnection::normaliseUrl($gitlabUrl))
        {
            $message =
                "Please enter the access token again, as the GitLab address has changed. The saved token is only ever "
                . "sent to the address it was saved for.";

            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::MISSING_ACCESS_TOKEN);
        }

        return $savedConnection->getAccessToken();
    }


    /**
     * Ask GitLab who the token belongs to, and about the token itself, and describe it for the page.
     *
     * @return array{user: array{username: string, name: string, is_admin: bool}, token: array<string, mixed>|null,
     * warnings: list<string>}
     *
     * @throws ExceptionGitlab - if GitLab can't be reached, or refuses the token.
     */
    private static function testConnection(GitlabConnection $connection) : array
    {
        $gitlab = $connection->createGitlabClient();
        $user = $gitlab->fetchCurrentUser();
        $warnings = [];
        $tokenData = null;

        try
        {
            $token = $gitlab->fetchCurrentAccessToken();
            $tokenData = [
                'name' => $token->getName(),
                'scopes' => $token->getScopes(),
                'expires_at' => $token->getExpiresAt(),
            ];


            if (!$token->hasScope('api'))
            {
                $warnings[] =
                    "The token doesn't have the api scope, so it can only view things: deleting registry images and "
                    . "requesting project exports will fail.";
            }

            $expiresAt = $token->getExpiresAt();

            if ($expiresAt !== null && $expiresAt < time() + (self::EXPIRY_WARNING_DAYS * 86400))
            {
                $daysLeft = max((int) floor(($expiresAt - time()) / 86400), 0);
                $expiryDate = gmdate("j M Y", $expiresAt);
                $warnings[] = "The token expires on {$expiryDate}, in {$daysLeft} days, so create a new one soon.";
            }
        }
        catch (ExceptionGitlabRequestFailed)
        {
            $warnings[] =
                "Couldn't read the token's scopes and expiry date, as it isn't a personal, project or group access "
                . "token.";
        }

        if (!$user->isAdmin())
        {
            $warnings[] =
                "The token's user isn't a GitLab administrator, so only their own projects, and public and internal "
                . "ones, can be seen.";
        }

        return [
            'user' => ['username' => $user->getUsername(), 'name' => $user->getName(), 'is_admin' => $user->isAdmin()],
            'token' => $tokenData,
            'warnings' => $warnings,
        ];
    }


    /**
     * Suggest the address the user reached the site at, for the site's own address, which they can change, e.g. if
     * GitLab reaches the site by a different name.
     */
    private function createSuggestedPublicUrl() : string
    {
        $uri = $this->m_request->getUri();
        $port = $uri->getPort();
        $portText = ($port === null) ? "" : ":{$port}";
        return $uri->getScheme() . "://" . $uri->getHost() . $portText;
    }
}
