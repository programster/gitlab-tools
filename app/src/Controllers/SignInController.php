<?php

/*
 * Signing in to the site with the admin password, and signing out. Both are ordinary forms, so they work without
 * JavaScript, and both refuse a form sent from another site. Too many wrong passwords from one address make it wait
 * (see SignInThrottle). Signing in, signing out and every wrong password are logged, but never the password.
 */

namespace App\Controllers;

use AbstractSlimController;
use ExceptionForbiddenRequest;
use App\Auth\AdminPassword;
use App\Auth\AdminSession;
use App\Auth\SignInThrottle;
use App\Views\ViewSignInPage;
use App\Views\ViewSignedOutShell;
use Programster\Http\HttpCode;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RequestGuard;
use SiteSpecific;
use Slim\App;
use SlimLib;

final class SignInController extends AbstractSlimController
{
    public static function registerWebRoutes(App $app) : void
    {
        $handleSignInPage = function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) : ResponseInterface {
            $controller = new SignInController($request, $response, []);
            return $controller->handleSignInPage();
        };

        $handleSignIn = function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) : ResponseInterface {
            $controller = new SignInController($request, $response, []);
            return $controller->handleSignIn();
        };

        $handleSignOut = function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) : ResponseInterface {
            $controller = new SignInController($request, $response, []);
            return $controller->handleSignOut();
        };

        $app->get('/sign-in', $handleSignInPage);
        $app->post('/sign-in', $handleSignIn);
        $app->post('/sign-out', $handleSignOut);
    }


    public static function registerApiRoutes(App $app) : void
    {
        # Signing in and out are forms, rather than API endpoints.
    }


    /**
     * Show the sign-in form, or go straight to the page asked for if the browser is already signed in.
     */
    private function handleSignInPage() : ResponseInterface
    {
        $returnTo = self::readReturnPath($this->m_request->getQueryParams()['return'] ?? null);

        $response = AdminSession::isSignedIn($this->m_request)
            ? SlimLib::createRedirectResponse($this->m_response, $returnTo)
            : $this->createSignInPage($returnTo, "", HttpCode::OK);

        return $response;
    }


    /**
     * Check the password, and sign in if it's right, going on to the page that was asked for. A form sent from another
     * site is refused, without checking it.
     */
    private function handleSignIn() : ResponseInterface
    {
        try
        {
            RequestGuard::assertSameOriginForm($this->m_request);
            $response = $this->checkPassword();
        }
        catch (ExceptionForbiddenRequest $exception)
        {
            $response = $this->createSignInPage("/", $exception->getMessage(), HttpCode::FORBIDDEN);
        }

        return $response;
    }


    /**
     * Check the sign-in form's password, unless there have been too many wrong ones from its address lately.
     */
    private function checkPassword() : ResponseInterface
    {
        $form = (array) $this->m_request->getParsedBody();
        $attempt = is_string($form['password'] ?? null) ? $form['password'] : "";
        $returnTo = self::readReturnPath($form['return'] ?? null);
        $ipAddress = $this->readIpAddress();
        $throttle = SignInThrottle::create();
        $logger = SiteSpecific::getLogger();
        $now = time();
        $waitSeconds = $throttle->getWaitSeconds($ipAddress, $now);

        if ($waitSeconds > 0)
        {
            $minutes = (int) ceil($waitSeconds / 60);
            $minutesText = ($minutes === 1) ? "1 minute" : "{$minutes} minutes";
            $error = "There have been too many wrong passwords from here. Try again in {$minutesText}.";
            $logContext = ['ip_address' => $ipAddress];
            $logger->warning("Refused a sign-in attempt, after too many wrong passwords.", $logContext);
            $response = $this->createSignInPage($returnTo, $error, HttpCode::TOO_MANY_REQUESTS);
        }
        elseif (AdminPassword::createFromEnvironment()->matches($attempt))
        {
            AdminSession::signIn($this->m_request);
            $logger->info("Signed in.", ['ip_address' => $ipAddress]);
            $response = SlimLib::createRedirectResponse($this->m_response, $returnTo);
        }
        else
        {
            $throttle->recordFailure($ipAddress, $now);
            $logger->warning("Someone entered the wrong password to sign in.", ['ip_address' => $ipAddress]);
            $response = $this->createSignInPage($returnTo, "That isn't the right password.", HttpCode::UNAUTHORIZED);
        }

        return $response;
    }


    /**
     * Sign out, and go back to the sign-in page, unless the form was sent from another site (e.g. to sign someone out
     * as a nuisance), which is refused.
     */
    private function handleSignOut() : ResponseInterface
    {
        try
        {
            RequestGuard::assertSameOriginForm($this->m_request);
            AdminSession::signOut($this->m_request);
            SiteSpecific::getLogger()->info("Signed out.", ['ip_address' => $this->readIpAddress()]);
            $response = SlimLib::createRedirectResponse($this->m_response, "/sign-in");
        }
        catch (ExceptionForbiddenRequest $exception)
        {
            $page = new ViewSignedOutShell(new ViewSignInPage("/", $exception->getMessage()), "Sign out");
            $response = SlimLib::createHtmlResponse($this->m_response, $page, HttpCode::FORBIDDEN);
        }

        return $response;
    }


    /**
     * The address the request came from (the reverse proxy's, if there's one in front of the site).
     */
    private function readIpAddress() : string
    {
        $ipAddress = $this->m_request->getServerParams()['REMOTE_ADDR'] ?? null;
        return is_string($ipAddress) ? $ipAddress : "unknown";
    }


    private function createSignInPage(string $returnTo, string $error, HttpCode $httpCode) : ResponseInterface
    {
        $page = new ViewSignedOutShell(new ViewSignInPage($returnTo, $error), "Sign in");
        return SlimLib::createHtmlResponse($this->m_response, $page, $httpCode);
    }


    /**
     * Read the page to go to after signing in, which must be a path on this site, so the sign-in page can't be used
     * to send someone to another site (e.g. "//evil.example.com" or "https://evil.example.com"), or "/" if it isn't.
     */
    private static function readReturnPath(mixed $returnTo) : string
    {
        $isLocalPath = (
               is_string($returnTo)
            && strlen($returnTo) <= 2000
            && preg_match('#^/(?![/\\\\])[^\x00-\x1f\x7f\\\\]*$#', $returnTo) === 1
        );

        return $isLocalPath ? $returnTo : "/";
    }
}
