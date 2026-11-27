<?php

/*
 * A fake GitLab for the tests: a GitlabClient whose Guzzle client answers with queued, made-up responses rather than
 * sending anything, and records every request it would have sent, so a test can check exactly what that was.
 */

declare(strict_types = 1);

namespace Programster\GitlabSdk\Testing;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Programster\GitlabSdk\GitlabClient;
use Psr\Http\Message\RequestInterface;

final class FakeGitlab
{
    public const string URL = "https://gitlab.example.com";
    public const string API_URL = self::URL . "/api/v4";
    public const string TOKEN = "glpat-test-token-123";

    private readonly GitlabClient $m_client;
    private readonly MockHandler $m_mockHandler;

    /** @var array<int, array{request: RequestInterface, options: array<string, mixed>}> */
    private array $m_history = [];


    public function __construct()
    {
        $this->m_mockHandler = new MockHandler();
        $handlerStack = HandlerStack::create($this->m_mockHandler);
        $handlerStack->push(Middleware::history($this->m_history));
        $this->m_client = new GitlabClient(self::URL, self::TOKEN, new Client(['handler' => $handlerStack]));
    }


    /**
     * Queue a JSON response.
     * @param mixed $data - what to encode as the body.
     * @param int $status - the HTTP status.
     * @param array<string, string> $headers - any headers, e.g. a Link header for the next page.
     * @return void
     */
    public function queueJson(mixed $data, int $status = 200, array $headers = []) : void
    {
        $headers['Content-Type'] = 'application/json';
        $this->m_mockHandler->append(new Response($status, $headers, json_encode($data, JSON_THROW_ON_ERROR)));
    }


    public function queueRaw(int $status, string $body) : void
    {
        $this->m_mockHandler->append(new Response($status, [], $body));
    }


    /**
     * Get the request with this index, in the order they were sent.
     */
    public function getRequest(int $index) : RequestInterface
    {
        return $this->m_history[$index]['request'];
    }


    /**
     * Get the Guzzle options the request with this index was sent with.
     * @return array<string, mixed>
     */
    public function getOptions(int $index) : array
    {
        return $this->m_history[$index]['options'];
    }


    # Accessors
    public function getClient() : GitlabClient { return $this->m_client; }
    public function getNumRequests() : int { return count($this->m_history); }
    public function getNumQueued() : int { return $this->m_mockHandler->count(); }
}
