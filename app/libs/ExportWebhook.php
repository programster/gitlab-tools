<?php

/*
 * The address GitLab uploads a project's export to, once it's ready. Anyone who can reach this site could otherwise
 * upload a file of any size as any project's export, so each address is signed with the settings' secret key, which
 * only this site knows, and an upload without the right signature is refused. Each address also says when the export
 * was asked for, which is signed too, and stops working a day later, so an address that leaked couldn't be used to
 * fill the disk with uploads (each upload is kept, as a new dated file).
 */

use Psr\Http\Message\StreamInterface;

final class ExportWebhook
{
    # How long after an export is asked for GitLab can upload it. GitLab usually takes minutes, even for a big project.
    private const int UPLOAD_VALID_SECONDS = 86400;

    # How far ahead of this server's clock an address's time may be, in case the clocks differ slightly.
    private const int CLOCK_LEEWAY_SECONDS = 300;


    /**
     * Describe where a project's export would be uploaded to, and whether GitLab could reach it, for the pages to say
     * before an export is asked for.
     */
    public static function describeDestination(SiteSettings $settings) : ExportDestination
    {
        return new ExportDestination($settings->getPublicUrl(), self::canGitlabUpload($settings));
    }


    /**
     * Check that GitLab could upload an export to this site's address, before asking it for one. An address such as
     * http://localhost:8000 only works in this computer's browser: to GitLab, it's GitLab's own server, so every
     * upload would fail, and GitLab would email an error for each.
     *
     * @throws ExceptionInvalidRequest - if the address is one GitLab can't reach.
     */
    public static function assertGitlabCanUpload(SiteSettings $settings) : void
    {
        if (!self::canGitlabUpload($settings))
        {
            $message = self::describeUnreachableSite($settings->getPublicUrl());
            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::UNREACHABLE_PUBLIC_URL);
        }
    }


    /**
     * Explain that GitLab can't upload exports to this site's address, and how to fix it.
     * @param string $siteUrl - the site's address, e.g. "http://localhost:8000".
     */
    public static function describeUnreachableSite(string $siteUrl) : string
    {
        return
            "GitLab can't upload exports to {$siteUrl}, as that address only works on this computer. Set this "
            . "site's address on the Settings page to one your GitLab server can reach.";
    }


    /**
     * Create the address for GitLab to upload a project's export to, which works for a day from now.
     */
    public static function createUploadUrl(SiteSettings $settings, int $projectId) : string
    {
        $requestedAt = time();
        $signature = self::createSignature($settings, $projectId, $requestedAt);

        return
            $settings->getPublicUrl() . "/api/webhooks/project-export/{$projectId}"
            . "?requested_at={$requestedAt}&signature={$signature}";
    }


    /**
     * Check an upload's address, then save the upload as a new export of the project.
     * @param SiteSettings $settings - the site's settings, whose key the address was signed with.
     * @param int $projectId - the project the export is for, from the address.
     * @param string $requestedAt - when the export was asked for, from the address.
     * @param string $signature - the signature from the address.
     * @param StreamInterface $body - the upload: the export's .tar.gz file.
     * @return ExportFile - the saved export.
     * @throws ExceptionForbiddenRequest - if the signature isn't right, or the address has expired.
     * @throws RuntimeException - if the file can't be written.
     */
    public static function saveExport(
        SiteSettings $settings,
        int $projectId,
        string $requestedAt,
        string $signature,
        StreamInterface $body
    ) : ExportFile
    {
        $requestedAtTime = ctype_digit($requestedAt) ? (int) $requestedAt : 0;
        $expectedSignature = self::createSignature($settings, $projectId, $requestedAtTime);

        if (!hash_equals($expectedSignature, $signature))
        {
            throw new ExceptionForbiddenRequest("Invalid export signature.", ErrorCodeEnum::INVALID_EXPORT_SIGNATURE);
        }

        $now = time();

        $isExpired = (
               $requestedAtTime < $now - self::UPLOAD_VALID_SECONDS
            || $requestedAtTime > $now + self::CLOCK_LEEWAY_SECONDS
        );

        if ($isExpired)
        {
            $message = "This export's upload address has expired: ask for the export again.";
            throw new ExceptionForbiddenRequest($message, ErrorCodeEnum::INVALID_EXPORT_SIGNATURE);
        }

        $projectPath = GitlabCache::create()->findProjectPath($projectId);
        return ExportStore::create()->save($projectId, $projectPath, $body);
    }


    /**
     * Whether GitLab's server could reach this site's address: not a loopback one (e.g. localhost or 127.0.0.1), or
     * another reserved one (e.g. 0.0.0.0), which can only ever mean the server itself, or nothing.
     */
    private static function canGitlabUpload(SiteSettings $settings) : bool
    {
        $host = strtolower(trim((string) parse_url($settings->getPublicUrl(), PHP_URL_HOST), "[]"));
        $isIpAddress = (filter_var($host, FILTER_VALIDATE_IP) !== false);
        $isPublicOrPrivateIp = (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE) !== false);

        return (
               $host !== ""
            && $host !== "localhost"
            && !str_ends_with($host, ".localhost")
            && (!$isIpAddress || $isPublicOrPrivateIp)
        );
    }


    private static function createSignature(SiteSettings $settings, int $projectId, int $requestedAt) : string
    {
        return hash_hmac('sha256', "project-export:{$projectId}:{$requestedAt}", $settings->getWebhookSecret());
    }
}
