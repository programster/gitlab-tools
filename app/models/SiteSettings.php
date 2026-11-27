<?php

/*
 * The site's settings, entered on its Settings page and kept in the database's one settings row: how to connect to
 * GitLab, the address GitLab can reach this site at (to upload project exports to), and the secret key the export
 * upload addresses are signed with. SettingsTable loads and saves them.
 */

final readonly class SiteSettings
{
    private GitlabConnection $m_gitlabConnection;
    private string $m_publicUrl;
    private string $m_webhookSecret;


    /**
     * @param GitlabConnection $gitlabConnection - how to connect to GitLab.
     *
     * @param string $publicUrl - the address GitLab can reach this site at, e.g. "https://tools.example.com". A
     * trailing slash is removed.
     *
     * @param string $webhookSecret - the key that signs export upload addresses: 64 hexadecimal characters. Use
     * createWithNewWebhookSecret() to create the first settings, and keep the same key when changing them, so exports
     * GitLab is still working on can still be uploaded.
     *
     * @throws ExceptionInvalidRequest - if the public address isn't an http:// or https:// address.
     *
     * @throws LogicException - if the webhook secret isn't 64 hexadecimal characters.
     */
    public function __construct(GitlabConnection $gitlabConnection, string $publicUrl, string $webhookSecret)
    {
        $publicUrl = rtrim(trim($publicUrl), "/");
        $parts = parse_url($publicUrl);

        $isValidPublicUrl = (
               $parts !== false
            && in_array(strtolower($parts['scheme'] ?? ""), ['http', 'https'], true)
            && ($parts['host'] ?? "") !== ""
            && !isset($parts['query'])
            && !isset($parts['fragment'])
            && !isset($parts['user'])
        );

        if (!$isValidPublicUrl)
        {
            $message = "This site's address must be an address such as https://gitlab-tools.example.com";
            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::INVALID_SETTINGS);
        }

        if (preg_match('/^[0-9a-f]{64}$/', $webhookSecret) !== 1)
        {
            throw new LogicException("The webhook secret must be 64 hexadecimal characters.");
        }

        $this->m_gitlabConnection = $gitlabConnection;
        $this->m_publicUrl = $publicUrl;
        $this->m_webhookSecret = $webhookSecret;
    }


    /**
     * Create the site's first settings, with a new, random key to sign export upload addresses with.
     * @throws ExceptionInvalidRequest - if the public address isn't an http:// or https:// address.
     */
    public static function createWithNewWebhookSecret(GitlabConnection $gitlabConnection, string $publicUrl) : self
    {
        return new self($gitlabConnection, $publicUrl, bin2hex(random_bytes(32)));
    }


    # Accessors
    public function getGitlabConnection() : GitlabConnection { return $this->m_gitlabConnection; }
    public function getPublicUrl() : string { return $this->m_publicUrl; }
    public function getWebhookSecret() : string { return $this->m_webhookSecret; }
}
