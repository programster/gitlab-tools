<?php

/*
 * Whether the browser making a request is signed in, kept in a PHP session. Its cookie can't be read by scripts, is
 * only sent with requests from this site's own pages and links to it (SameSite=Lax), and only over HTTPS when the site
 * is reached over HTTPS. Signing in gives the browser a new session ID, so one planted beforehand is useless.
 *
 * A session ends after IDLE_TIMEOUT_SECONDS without a request, or MAX_AGE_SECONDS after signing in, whichever is first.
 */

namespace App\Auth;

use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

final class AdminSession
{
    # The name of the session's cookie.
    private const string COOKIE_NAME = 'gitlab_tools_session';

    # How long a session lasts without a request, and at most.
    private const int IDLE_TIMEOUT_SECONDS = 12 * 3600;
    private const int MAX_AGE_SECONDS = 7 * 86400;

    private static bool $s_isStarted = false;


    /**
     * Whether the request's browser is signed in. A session that has expired is ended. A signed-in one is kept alive.
     */
    public static function isSignedIn(ServerRequestInterface $request) : bool
    {
        self::start($request);
        $now = time();
        $signedInAt = $_SESSION['signed_in_at'] ?? null;
        $lastSeenAt = $_SESSION['last_seen_at'] ?? null;

        $isSignedIn = (
               is_int($signedInAt)
            && is_int($lastSeenAt)
            && $now - $signedInAt < self::MAX_AGE_SECONDS
            && $now - $lastSeenAt < self::IDLE_TIMEOUT_SECONDS
        );

        if ($isSignedIn)
        {
            $_SESSION['last_seen_at'] = $now;
        }
        elseif (is_int($signedInAt))
        {
            self::signOut($request);
        }

        return $isSignedIn;
    }


    /**
     * Sign the request's browser in, under a new session ID.
     * @throws RuntimeException - if the session's ID can't be changed.
     */
    public static function signIn(ServerRequestInterface $request) : void
    {
        self::start($request);

        if (!session_regenerate_id(true))
        {
            throw new RuntimeException("Couldn't give the session a new ID.");
        }

        $_SESSION['signed_in_at'] = time();
        $_SESSION['last_seen_at'] = time();
    }


    /**
     * Sign the request's browser out, ending its session.
     */
    public static function signOut(ServerRequestInterface $request) : void
    {
        self::start($request);
        $_SESSION = [];
        session_destroy();
        self::$s_isStarted = false;
        $cookieParams = session_get_cookie_params();

        setcookie(self::COOKIE_NAME, '', [
            'expires' => time() - 3600,
            'path' => $cookieParams['path'],
            'secure' => $cookieParams['secure'],
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }


    /**
     * Start the session, with a cookie that's as hard to misuse as possible, once per request.
     * @throws RuntimeException - if it can't be started.
     */
    private static function start(ServerRequestInterface $request) : void
    {
        if (!self::$s_isStarted)
        {
            # A reverse proxy that ends HTTPS says so in X-Forwarded-Proto. Believing a false one could only make the
            # cookie stricter.
            $isHttps = (
                   $request->getUri()->getScheme() === 'https'
                || strtolower($request->getHeaderLine('X-Forwarded-Proto')) === 'https'
            );

            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.gc_maxlifetime', (string) self::IDLE_TIMEOUT_SECONDS);
            session_name(self::COOKIE_NAME);

            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);

            if (!session_start())
            {
                throw new RuntimeException("Couldn't start the session.");
            }

            self::$s_isStarted = true;
        }
    }
}
