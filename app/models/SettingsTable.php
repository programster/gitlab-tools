<?php

/*
 * The settings table, which holds the site's one row of settings (see SiteSettings).
 */

use Programster\PgsqlLib\PgSqlConnection;
use Programster\PgsqlObjects\AbstractUuidTable;
use Programster\PgsqlObjects\CacheMode;

/**
 * @extends AbstractUuidTable<SettingsRecord>
 */
final class SettingsTable extends AbstractUuidTable
{
    /**
     * Load the saved settings.
     * @throws ExceptionNotConfigured - if none have been saved yet.
     */
    public function loadSettings() : SiteSettings
    {
        return $this->loadRecord()->createSiteSettings();
    }


    /**
     * Save the settings, replacing any saved before (the table can only hold one row). If they're for a different
     * GitLab address than before, the cache of what came from the old one is emptied, in the same transaction, so the
     * site never shows one GitLab's projects as another's.
     *
     * @param SiteSettings $settings - the settings to save.
     *
     * @return bool - whether the GitLab address changed (or there were no settings before), so the cache was emptied.
     *
     * @throws Throwable - if they couldn't be saved, in which case nothing changed.
     */
    public function saveSettings(SiteSettings $settings) : bool
    {
        $db = $this->getDb();
        $row = SettingsRecord::createRow($settings);
        $db->query('BEGIN');

        try
        {
            try
            {
                $record = $this->loadRecord();
                $savedUrl = $record->createSiteSettings()->getGitlabConnection()->getGitlabUrl();
                $isNewGitlab = ($savedUrl !== $settings->getGitlabConnection()->getGitlabUrl());
                $record->update($row);
            }
            catch (ExceptionNotConfigured)
            {
                SettingsRecord::createFromArray($row)->save();
                $isNewGitlab = true;
            }

            if ($isNewGitlab)
            {
                GitlabCache::create()->clearAll();
            }

            $db->query('COMMIT');
        }
        catch (Throwable $exception)
        {
            $db->query('ROLLBACK');
            throw $exception;
        }

        return $isNewGitlab;
    }


    public function getDb() : PgSqlConnection
    {
        return SiteSpecific::getDb();
    }


    public function getFieldsThatAllowNull() : array
    {
        return [];
    }


    public function getFieldsThatHaveDefaults() : array
    {
        return [];
    }


    public function getVirtualFields() : array
    {
        return [];
    }


    public function getObjectClassName() : string
    {
        return SettingsRecord::class;
    }


    public function getTableName() : string
    {
        return 'settings';
    }


    /**
     * @throws ExceptionNotConfigured - if no settings have been saved yet.
     */
    private function loadRecord() : SettingsRecord
    {
        $records = $this->loadAll(CacheMode::IGNORE_CACHE);

        if (count($records) === 0)
        {
            throw new ExceptionNotConfigured();
        }

        return $records[array_key_first($records)];
    }
}
