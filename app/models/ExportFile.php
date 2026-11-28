<?php

/*
 * A project export saved in the exports folder, as GitLab uploaded it. Each upload is kept, under a name that says
 * which project it's of, and when it was saved, e.g. "programster-gitlab-tools.12.2026-11-28T140509Z.tar.gz" (the
 * project's path, its ID, and the time in UTC). Exports saved before that are named just by the project's ID, e.g.
 * "12.tar.gz", and are dated by when the file was last changed.
 *
 * Its name is checked when it's created, so a name from a request (e.g. of a file to delete) can never point outside
 * the exports folder.
 */

final readonly class ExportFile
{
    # A dated export's name, and an older one's.
    private const string DATED_NAME_PATTERN =
        '/^(?<slug>[a-z0-9]+(?:-[a-z0-9]+)*)\.(?<id>[1-9][0-9]{0,18})'
        . '\.(?<date>[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{6}Z)\.tar\.gz$/';

    private const string UNDATED_NAME_PATTERN = '/^(?<id>[1-9][0-9]{0,18})\.tar\.gz$/';

    # The format of the time in a dated export's name, in UTC.
    private const string DATE_FORMAT = 'Y-m-d\THis\Z';

    # The longest a project's path can be in an export's name, so the name never gets too long for the filesystem.
    private const int MAX_SLUG_LENGTH = 100;

    private string $m_fileName;
    private int $m_projectId;
    private int $m_savedAt;
    private int $m_size;


    /**
     * @param string $fileName - its name in the exports folder.
     * @param int $projectId - the ID of the project it's an export of.
     * @param int $savedAt - when it was saved, as a UTC Unix timestamp.
     * @param int $size - its size in bytes.
     */
    private function __construct(string $fileName, int $projectId, int $savedAt, int $size)
    {
        $this->m_fileName = $fileName;
        $this->m_projectId = $projectId;
        $this->m_savedAt = $savedAt;
        $this->m_size = $size;
    }


    /**
     * Create one from a file in the exports folder, reading which project it's of, and when it was saved, from its
     * name (or, for one saved before exports were dated, from when the file last changed).
     *
     * @param string $fileName - its name.
     *
     * @param int $size - its size in bytes.
     *
     * @param int $modifiedAt - when the file last changed, as a UTC Unix timestamp.
     *
     * @return ExportFile
     *
     * @throws ExceptionInvalidRequest - if the name isn't an export's.
     */
    public static function createUsingFileName(string $fileName, int $size, int $modifiedAt) : self
    {
        if (preg_match(self::DATED_NAME_PATTERN, $fileName, $matches) === 1)
        {
            $utc = new DateTimeZone('UTC');
            $savedAt = DateTimeImmutable::createFromFormat(self::DATE_FORMAT, $matches['date'], $utc);
            $savedAtTime = ($savedAt === false) ? $modifiedAt : $savedAt->getTimestamp();
            $file = new self($fileName, (int) $matches['id'], $savedAtTime, $size);
        }
        elseif (preg_match(self::UNDATED_NAME_PATTERN, $fileName, $matches) === 1)
        {
            $file = new self($fileName, (int) $matches['id'], $modifiedAt, $size);
        }
        else
        {
            $message = "\"{$fileName}\" isn't the name of a project export.";
            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::INVALID_EXPORT_FILES);
        }

        return $file;
    }


    /**
     * Create the name to save a project's export as, from the project's path and when it's saved, e.g.
     * "programster-gitlab-tools.12.2026-11-28T140509Z.tar.gz".
     *
     * @param int $projectId - the project's ID.
     *
     * @param string $projectPath - its path, e.g. "programster/gitlab-tools", or an empty string if it isn't known.
     *
     * @param int $savedAt - when it's saved, as a UTC Unix timestamp.
     *
     * @return string
     */
    public static function createFileName(int $projectId, string $projectPath, int $savedAt) : string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($projectPath)), '-');
        $slug = trim(substr($slug, 0, self::MAX_SLUG_LENGTH), '-');
        $slug = ($slug === "") ? "project" : $slug;
        $date = (new DateTimeImmutable("@{$savedAt}"))->setTimezone(new DateTimeZone('UTC'))->format(self::DATE_FORMAT);
        return "{$slug}.{$projectId}.{$date}.tar.gz";
    }


    /**
     * Check that a name is an export's, so it can't point anywhere outside the exports folder.
     * @throws ExceptionInvalidRequest - if it isn't.
     */
    public static function assertValidFileName(string $fileName) : void
    {
        $isValid = (
               preg_match(self::DATED_NAME_PATTERN, $fileName) === 1
            || preg_match(self::UNDATED_NAME_PATTERN, $fileName) === 1
        );

        if (!$isValid)
        {
            $message = "\"{$fileName}\" isn't the name of a project export.";
            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::INVALID_EXPORT_FILES);
        }
    }


    # Accessors
    public function getFileName() : string { return $this->m_fileName; }
    public function getProjectId() : int { return $this->m_projectId; }
    public function getSavedAt() : int { return $this->m_savedAt; }
    public function getSize() : int { return $this->m_size; }
}
