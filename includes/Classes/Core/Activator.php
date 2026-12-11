<?php

namespace BivoMedia\Classes\Core;

if (!defined('ABSPATH')) exit;

class Activator
{
    /**
     * Set this site up if it has not been yet. Network activation only runs
     * the hook on the main site, so every request checks the stored version
     * instead. Table changes go in Database/DBMigrator.
     */
    public static function maybeInstall(): void
    {
        if (get_option('bivomedia_version') === BIVOMEDIA_VERSION) {
            return;
        }

        (new self())->run();
    }

    public function run(): void
    {
        \BivoMedia\Classes\Database\DBMigrator::run();
        update_option('bivomedia_db_version', BIVOMEDIA_DB_VERSION, true);
        $this->setDefaults();

        // Index existing attachments for the "Size" sort, batched on cron.
        \BivoMedia\Classes\Services\FileSizeIndexService::reopenBackfill();
        (new \BivoMedia\Classes\Services\FileSizeIndexService())->scheduleBackfill();

        update_option('bivomedia_version', BIVOMEDIA_VERSION);
    }

    private function setDefaults(): void
    {
        if (get_option('bivomedia_settings') === false) {
            update_option('bivomedia_settings', \BivoMedia\Classes\Models\SettingsModel::getDefaults());
        }
    }
}
