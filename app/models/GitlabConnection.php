<?php

/*
 * How to connect to GitLab: its address, the access token, and whether a plain http:// address is allowed. Checked
 * when it's created, so one that could never work (e.g. an http:// address that isn't allowed) never exists.
 */

use Programster\GitlabSdk\Enums\TransportSecurity;
use Programster\GitlabSdk\Exceptions\ExceptionInvalidArgument;
use Programster\GitlabSdk\GitlabClient;

final readonly class GitlabConnection
{
    private string $m_gitlabUrl;
    private string $m_accessToken;
    private TransportSecurity $m_transportSecurity;


    /**
     * @param string $gitlabUrl - GitLab's address, e.g. "https://gitlab.example.com". A trailing slash is removed.
     * @param string $accessToken - the access token to authenticate with.
     * @param TransportSecurity $transportSecurity - whether a plain http:// address is allowed.
     * @throws ExceptionInvalidRequest - if the address or token can't be valid, saying why.
     */
    public function __construct(string $gitlabUrl, string $accessToken, TransportSecurity $transportSecurity)
    {
        $this->m_gitlabUrl = self::normaliseUrl($gitlabUrl);
        $this->m_accessToken = trim($accessToken);
        $this->m_transportSecurity = $transportSecurity;
        $isPlainHttp = (strtolower((string) parse_url($this->m_gitlabUrl, PHP_URL_SCHEME)) === "http");

        # Said in the Settings page's terms, rather than the SDK's.
        if ($isPlainHttp && $transportSecurity === TransportSecurity::REQUIRE_HTTPS)
        {
            $message =
                "GitLab's address must start with https://, so the access token is never sent unencrypted. To use "
                . "http:// on a trusted network, tick \"Allow a plain http:// address\".";

            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::INVALID_SETTINGS);
        }

        # The SDK's client checks the address and token when it's created, without sending anything.
        $this->createGitlabClient();
    }


    /**
     * Put a GitLab address in the form it's kept in, without spaces or a trailing slash, so two ways of writing the
     * same address can be compared.
     */
    public static function normaliseUrl(string $gitlabUrl) : string
    {
        return rtrim(trim($gitlabUrl), "/");
    }


    /**
     * Create a client for the GitLab API with these details.
     * @throws ExceptionInvalidRequest - if the address or token can't be valid, which only the constructor finds.
     */
    public function createGitlabClient() : GitlabClient
    {
        try
        {
            $client = GitlabClient::createUsingAccessToken(
                $this->m_gitlabUrl,
                $this->m_accessToken,
                $this->m_transportSecurity
            );
        }
        catch (ExceptionInvalidArgument $exception)
        {
            throw new ExceptionInvalidRequest($exception->getMessage(), ErrorCodeEnum::INVALID_SETTINGS);
        }

        return $client;
    }


    # Accessors
    public function getGitlabUrl() : string { return $this->m_gitlabUrl; }
    public function getAccessToken() : string { return $this->m_accessToken; }
    public function getTransportSecurity() : TransportSecurity { return $this->m_transportSecurity; }
}
