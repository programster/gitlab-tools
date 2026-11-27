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


    private static function createSignature(SiteSettings $settings, int $projectId) : string
    {
        return hash_hmac('sha256', "project-export:{$projectId}", $settings->getWebhookSecret());
    }
}
