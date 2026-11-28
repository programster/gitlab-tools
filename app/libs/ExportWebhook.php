<?php

/*
 * The address GitLab uploads a project's export to, once it's ready. Anyone who can reach this site could otherwise
 * upload a file of any size as any project's export, so each address is signed with the settings' secret key, which
 * only this site knows, and an upload without the right signature is refused.
 */

final class ExportWebhook
{
    # Where the exports are saved, as "<project ID>.tar.gz".
    public const string EXPORTS_DIRECTORY = "/exports";


    /**
     * Describe where a project's export would be uploaded to, and whether GitLab could reach it, for the project's
     * page.
     */
    public static function describeDestination(SiteSettings $settings, int $projectId) : ExportDestination
    {
        $fileName = self::EXPORTS_DIRECTORY . "/{$projectId}.tar.gz";
        return new ExportDestination($settings->getPublicUrl(), $fileName, self::canGitlabUpload($settings));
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
     * Create the address for GitLab to upload a project's export to.
     */
    public static function createUploadUrl(SiteSettings $settings, int $projectId) : string
    {
        $signature = self::createSignature($settings, $projectId);
        return $settings->getPublicUrl() . "/api/webhooks/project-export/{$projectId}?signature={$signature}";
    }


    /**
     * Save an upload's body as the project's export, after checking its signature. It's written to a temporary file
     * first, which then replaces any earlier export, so a failed upload never leaves half a file in its place.
     *
     * @param SiteSettings $settings - the site's settings, whose key the address was signed with.
     *
     * @param int $projectId - the project the export is for, from the address.
     *
     * @param string $signature - the signature from the address.
     *
     * @param \Psr\Http\Message\StreamInterface $body - the upload: the export's .tar.gz file.
     *
     * @return void
     *
     * @throws ExceptionForbiddenRequest - if the signature isn't right for the project.
     *
     * @throws RuntimeException - if the file can't be written.
     */
    public static function saveExport(
        SiteSettings $settings,
        int $projectId,
        string $signature,
        Psr\Http\Message\StreamInterface $body
    ) : void
    {
        if (!hash_equals(self::createSignature($settings, $projectId), $signature))
        {
            throw new ExceptionForbiddenRequest("Invalid export signature.", ErrorCodeEnum::INVALID_EXPORT_SIGNATURE);
        }

        $finalPath = self::EXPORTS_DIRECTORY . "/{$projectId}.tar.gz";
        $temporaryPath = self::EXPORTS_DIRECTORY . "/.{$projectId}.tar.gz." . bin2hex(random_bytes(8)) . ".part";
        $fileHandle = fopen($temporaryPath, 'xb');

        if ($fileHandle === false)
        {
            throw new RuntimeException("Couldn't create {$temporaryPath} to save project {$projectId}'s export.");
        }

        try
        {
            while (!$body->eof())
            {
                if (fwrite($fileHandle, $body->read(1024 * 1024)) === false)
                {
                    throw new RuntimeException("Couldn't write project {$projectId}'s export to {$temporaryPath}.");
                }
            }

            fclose($fileHandle);

            if (!rename($temporaryPath, $finalPath))
            {
                throw new RuntimeException("Couldn't move project {$projectId}'s export to {$finalPath}.");
            }
        }
        catch (Throwable $exception)
        {
            if (is_resource($fileHandle))
            {
                fclose($fileHandle);
            }

            @unlink($temporaryPath);
            throw $exception;
        }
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


    private static function createSignature(SiteSettings $settings, int $projectId) : string
    {
        return hash_hmac('sha256', "project-export:{$projectId}", $settings->getWebhookSecret());
    }
}
