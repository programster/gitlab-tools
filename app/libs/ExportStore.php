<?php

/*
 * The exports folder, where GitLab's project exports are saved (see ExportFile for their names): saving an upload,
 * listing the exports, and deleting them. Every name it's given is checked to be an export's first, so nothing outside
 * the folder (or that isn't an export) can be read or deleted through it.
 */

use Psr\Http\Message\StreamInterface;

final readonly class ExportStore
{
    # Where the exports are saved. The container mounts the exports folder beside docker-compose.yml here.
    public const string DIRECTORY = "/exports";

    private string $m_directory;


    /**
     * @param string $directory - the folder the exports are saved in.
     */
    public function __construct(string $directory)
    {
        $this->m_directory = rtrim($directory, "/");
    }


    public static function create() : self
    {
        return new self(self::DIRECTORY);
    }


    /**
     * Save an upload as a new export of a project, named after the project and the time, so earlier exports are kept.
     * It's written to a temporary file first, which is only renamed once it's complete, so a failed upload never
     * leaves half an export behind.
     *
     * @param int $projectId - the project.
     *
     * @param string $projectPath - its path, e.g. "programster/gitlab-tools", for the file's name, or an empty string
     * if it isn't known.
     *
     * @param StreamInterface $body - the upload: the export's .tar.gz file.
     *
     * @return ExportFile - the saved export.
     *
     * @throws RuntimeException - if the file can't be written.
     */
    public function save(int $projectId, string $projectPath, StreamInterface $body) : ExportFile
    {
        $savedAt = time();
        $fileName = ExportFile::createFileName($projectId, $projectPath, $savedAt);
        $temporaryPath = "{$this->m_directory}/.{$fileName}." . bin2hex(random_bytes(8)) . ".part";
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
            $size = (int) filesize($temporaryPath);

            if (!rename($temporaryPath, "{$this->m_directory}/{$fileName}"))
            {
                throw new RuntimeException("Couldn't move project {$projectId}'s export to {$fileName}.");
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

        return ExportFile::createUsingFileName($fileName, $size, $savedAt);
    }


    /**
     * List the exports, newest first. Anything else in the folder (e.g. an upload that's still arriving) is left out.
     */
    public function listExports() : ExportFileCollection
    {
        $exports = [];
        $fileNames = is_dir($this->m_directory) ? scandir($this->m_directory) : [];

        foreach (($fileNames === false) ? [] : $fileNames as $fileName)
        {
            $path = "{$this->m_directory}/{$fileName}";

            try
            {
                ExportFile::assertValidFileName($fileName);
                $isExport = is_file($path);
            }
            catch (ExceptionInvalidRequest)
            {
                $isExport = false;
            }

            if ($isExport)
            {
                $exports[] = ExportFile::createUsingFileName($fileName, (int) filesize($path), (int) filemtime($path));
            }
        }

        $compareNewestFirst = function (ExportFile $a, ExportFile $b) : int {
            return [$b->getSavedAt(), $b->getFileName()] <=> [$a->getSavedAt(), $a->getFileName()];
        };

        usort($exports, $compareNewestFirst);
        return new ExportFileCollection(...$exports);
    }


    /**
     * Load an export by its name, e.g. to download it.
     * @throws ExceptionInvalidRequest - if the name isn't an export's.
     * @throws ExceptionNoSuchExport - if there's no such export.
     */
    public function load(string $fileName) : ExportFile
    {
        ExportFile::assertValidFileName($fileName);
        $path = $this->getPath($fileName);

        if (!is_file($path))
        {
            throw new ExceptionNoSuchExport($fileName);
        }

        return ExportFile::createUsingFileName($fileName, (int) filesize($path), (int) filemtime($path));
    }


    /**
     * Delete an export.
     * @param string $fileName - its name.
     * @return bool - whether it was deleted (false if it had already gone).
     * @throws ExceptionInvalidRequest - if the name isn't an export's, in which case nothing is deleted.
     * @throws RuntimeException - if it's there, but couldn't be deleted.
     */
    public function delete(string $fileName) : bool
    {
        ExportFile::assertValidFileName($fileName);
        $path = $this->getPath($fileName);
        $exists = is_file($path);

        if ($exists && !unlink($path))
        {
            throw new RuntimeException("Couldn't delete the export {$fileName}.");
        }

        return $exists;
    }


    /**
     * The path of an export in the folder, e.g. to send it.
     * @throws ExceptionInvalidRequest - if the name isn't an export's.
     */
    public function getPath(string $fileName) : string
    {
        ExportFile::assertValidFileName($fileName);
        return "{$this->m_directory}/{$fileName}";
    }
}
