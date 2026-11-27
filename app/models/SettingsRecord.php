<?php

/*
 * The row of the settings table. The rest of the site uses SiteSettings, which is readonly, so this is only used by
 * SettingsTable, to load and save them.
 */

use Programster\GitlabSdk\Enums\TransportSecurity;
use Programster\PgsqlObjects\AbstractRecord;
use Programster\PgsqlObjects\TableInterface;

final class SettingsRecord extends AbstractRecord
{
    private ?string $m_gitlabUrl = null;
    private ?string $m_accessToken = null;
    private ?bool $m_allowPlainHttp = null;
    private ?string $m_publicUrl = null;
    private ?string $m_webhookSecret = null;
    private ?int $m_updatedAt = null;


    /**
     * The row's values for some settings.
     * @return array<string, string|bool|int>
     */
    public static function createRow(SiteSettings $settings) : array
    {
        $connection = $settings->getGitlabConnection();

        return [
            'gitlab_url' => $connection->getGitlabUrl(),
            'access_token' => $connection->getAccessToken(),
            'allow_plain_http' => ($connection->getTransportSecurity() === TransportSecurity::ALLOW_PLAIN_HTTP),
            'public_url' => $settings->getPublicUrl(),
            'webhook_secret' => $settings->getWebhookSecret(),
            'updated_at' => time(),
        ];
    }


    public function getTableHandler() : TableInterface
    {
        return SettingsTable::getInstance();
    }


    /**
     * Create the readonly SiteSettings of this row.
     * @throws LogicException - if a column wasn't loaded, which can only happen for a record that was never saved.
     */
    public function createSiteSettings() : SiteSettings
    {
        if (
               $this->m_gitlabUrl === null
            || $this->m_accessToken === null
            || $this->m_allowPlainHttp === null
            || $this->m_publicUrl === null
            || $this->m_webhookSecret === null
        )
        {
            throw new LogicException("The settings record is missing a column.");
        }

        $transportSecurity = $this->m_allowPlainHttp
            ? TransportSecurity::ALLOW_PLAIN_HTTP
            : TransportSecurity::REQUIRE_HTTPS;

        $connection = new GitlabConnection($this->m_gitlabUrl, $this->m_accessToken, $transportSecurity);
        return new SiteSettings($connection, $this->m_publicUrl, $this->m_webhookSecret);
    }


    protected function getAccessorFunctions() : array
    {
        return [
            'gitlab_url' => function () : ?string { return $this->m_gitlabUrl; },
            'access_token' => function () : ?string { return $this->m_accessToken; },
            'allow_plain_http' => function () : ?bool { return $this->m_allowPlainHttp; },
            'public_url' => function () : ?string { return $this->m_publicUrl; },
            'webhook_secret' => function () : ?string { return $this->m_webhookSecret; },
            'updated_at' => function () : ?int { return $this->m_updatedAt; },
        ];
    }


    protected function getSetFunctions() : array
    {
        return [
            'gitlab_url' => function (?string $x) : void { $this->m_gitlabUrl = $x; },
            'access_token' => function (?string $x) : void { $this->m_accessToken = $x; },
            'allow_plain_http' => function (?bool $x) : void { $this->m_allowPlainHttp = $x; },
            'public_url' => function (?string $x) : void { $this->m_publicUrl = $x; },
            'webhook_secret' => function (?string $x) : void { $this->m_webhookSecret = $x; },
            'updated_at' => function (?int $x) : void { $this->m_updatedAt = $x; },
        ];
    }
}
