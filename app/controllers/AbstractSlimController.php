<?php

/*
 * A controller handles one request: each route creates one, and calls the method that handles it. Refer to
 * "Slim3 - Simplifying Routing At Scale": https://blog.programster.org/slim3-simplifying-routing-at-scale
 */

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Exception\HttpNotFoundException;

abstract class AbstractSlimController
{
    protected readonly ServerRequestInterface $m_request;
    protected readonly ResponseInterface $m_response;

    /** @var array<mixed> - the route's arguments, e.g. ['projectId' => '5'], read with getIntArg(). */
    protected readonly array $m_args;


    /**
     * @param ServerRequestInterface $request - the request being handled.
     * @param ResponseInterface $response - the response to build on.
     * @param array<mixed> $args - the route's arguments, as Slim gives them.
     */
    public function __construct(ServerRequestInterface $request, ResponseInterface $response, array $args)
    {
        $this->m_request = $request;
        $this->m_response = $response;
        $this->m_args = $args;
    }


    /**
     * Register the routes for the controller's full pages.
     * @param App<\Psr\Container\ContainerInterface|null> $app
     */
    abstract public static function registerWebRoutes(App $app) : void;


    /**
     * Register the routes for the controller's API endpoints, which are called from JavaScript and return JSON.
     * @param App<\Psr\Container\ContainerInterface|null> $app
     */
    abstract public static function registerApiRoutes(App $app) : void;


    /**
     * Read a route argument that's a positive whole number, e.g. an ID matched by "{projectId:[0-9]+}".
     *
     * @throws HttpNotFoundException - if the route has no such argument, or it isn't a positive whole number, as no
     * page or endpoint exists for it.
     */
    protected function getIntArg(string $name) : int
    {
        $value = $this->m_args[$name] ?? null;

        if (!is_string($value) || !ctype_digit($value) || (int) $value < 1)
        {
            throw new HttpNotFoundException($this->m_request);
        }

        return (int) $value;
    }


    /**
     * Read a route argument that's a string, e.g. an action matched by "{action:cancel|retry}".
     * @throws HttpNotFoundException - if the route has no such argument, as no page or endpoint exists for it.
     */
    protected function getStringArg(string $name) : string
    {
        $value = $this->m_args[$name] ?? null;

        if (!is_string($value))
        {
            throw new HttpNotFoundException($this->m_request);
        }

        return $value;
    }


    /**
     * Read the request's body as a JSON object.
     * @return array<mixed> - the object's fields.
     * @throws ExceptionInvalidRequest - if the body isn't a valid JSON object.
     */
    protected function readJsonBody() : array
    {
        try
        {
            $body = json_decode((string) $this->m_request->getBody(), true, 16, JSON_THROW_ON_ERROR);
        }
        catch (JsonException)
        {
            throw new ExceptionInvalidRequest("The request's body isn't valid JSON.", ErrorCodeEnum::INVALID_JSON);
        }

        if (!is_array($body) || (count($body) > 0 && array_is_list($body)))
        {
            throw new ExceptionInvalidRequest("The request's body must be a JSON object.", ErrorCodeEnum::INVALID_JSON);
        }

        return $body;
    }
}
