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
     * Save the settings, replacing any saved before. The table can only hold one row.
     */
    public function saveSettings(SiteSettings $settings) : void
    {
        $row = SettingsRecord::createRow($settings);

        try
        {
            $this->loadRecord()->update($row);
        }
        catch (ExceptionNotConfigured)
        {
            SettingsRecord::createFromArray($row)->save();
        }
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
