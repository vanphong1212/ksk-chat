<?php
defined('WP_UNINSTALL_PLUGIN') || exit;

function kskchat_uninstall_directory(string $dir): void {
    if (is_link($dir) || !is_dir($dir)) {
        return;
    }
    foreach (new FilesystemIterator($dir) as $entry) {
        if ($entry->isDir() && !$entry->isLink()) {
            kskchat_uninstall_directory($entry->getPathname());
        } else {
            wp_delete_file($entry->getPathname());
        }
    }
    @rmdir($dir);
}

function kskchat_uninstall_site(): void {
    global $wpdb;
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}kskchat_messages");
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}kskchat_conversations");
    $uploads = wp_get_upload_dir();
    foreach (glob(trailingslashit($uploads['basedir']) . 'ksk-chat-*', GLOB_ONLYDIR) ?: [] as $dir) {
        if (preg_match('/^ksk-chat-[a-f0-9]{32}$/D', basename($dir))) {
            kskchat_uninstall_directory($dir);
        }
    }
    foreach (['kskchat_settings', 'kskchat_telegram_config', 'kskchat_telegram_last_error', 'kskchat_db_ver'] as $option) {
        delete_option($option);
    }
    wp_clear_scheduled_hook('kskchat_cleanup');
    wp_unschedule_hook('kskchat_notify');
}

if (is_multisite()) {
    $offset = 0;
    do {
        $sites = get_sites(['fields' => 'ids', 'number' => 100, 'offset' => $offset]);
        foreach ($sites as $site) {
            switch_to_blog((int) $site);
            kskchat_uninstall_site();
            restore_current_blog();
        }
        $offset += count($sites);
    } while (count($sites) === 100);
} else {
    kskchat_uninstall_site();
}
