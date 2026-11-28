<?php
// Gỡ plugin: CHỈ xoá dữ liệu khi admin bật "Xoá toàn bộ dữ liệu chat khi gỡ plugin" trong Cài đặt.
defined('WP_UNINSTALL_PLUGIN') || exit;
$s = get_option('kskchat_settings', []);
if (empty($s['delete_on_uninstall'])) {
    return;
}
global $wpdb;
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}kskchat_messages");
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}kskchat_conversations");
delete_option('kskchat_settings');
delete_option('kskchat_telegram_config');
delete_option('kskchat_telegram_last_error');
delete_option('kskchat_db_ver');
wp_clear_scheduled_hook('kskchat_cleanup');
