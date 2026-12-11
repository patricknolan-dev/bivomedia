<?php

namespace BivoMedia\Classes\Core;

if (!defined('ABSPATH')) exit;

class Deactivator
{
    /**
     * @param bool $network_wide Deactivated for the whole network, which
     *                           runs this once, on the main site.
     */
    public function run(bool $network_wide = false): void
    {
        if (!$network_wide || !is_multisite()) {
            $this->runForCurrentSite();
            return;
        }

        foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $site_id) {
            switch_to_blog($site_id);
            $this->runForCurrentSite();
            restore_current_blog();
        }
    }

    private function runForCurrentSite(): void
    {
        // Clean up transients
        \BivoMedia\Classes\Services\FolderService::clearCache();

        // Meta stays (this is not uninstall); the cron event must not.
        \BivoMedia\Classes\Services\FileSizeIndexService::clearScheduledBackfill();
    }
}
