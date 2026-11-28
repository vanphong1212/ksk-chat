<?php
/**
 * Plugin Name: KSK Chat
 * Description: Live chat nhẹ tự viết cho KicksInk (WooCommerce). Widget vanilla JS chỉ tải khi khách bấm; poll siêu nhẹ không nạp WordPress; inbox WP admin + Telegram bot riêng.
 * Version: 0.4.4
 * Update URI: https://github.com/vanphong1212/ksk-chat
 * Author: KicksInk (WEBSITE NV DEV)
 * Requires PHP: 8.1
 * Requires at least: 6.4
 * Text Domain: ksk-chat
 */

defined('ABSPATH') || exit;

define('KSKCHAT_VER', '0.4.4');
define('KSKCHAT_FILE', __FILE__);
define('KSKCHAT_DIR', plugin_dir_path(__FILE__));
define('KSKCHAT_URL', plugin_dir_url(__FILE__));
define('KSKCHAT_DB_VER', '2');

// Tắt khẩn cấp mức 2: define('KSKCHAT_DISABLE', true); trong wp-config.php → plugin không làm gì.
if (defined('KSKCHAT_DISABLE') && KSKCHAT_DISABLE) {
    return;
}

require_once KSKCHAT_DIR . 'includes/github-updates.php';
require_once KSKCHAT_DIR . 'includes/class-settings.php';
require_once KSKCHAT_DIR . 'includes/class-appearance.php';
require_once KSKCHAT_DIR . 'includes/class-store.php';
require_once KSKCHAT_DIR . 'includes/class-signal.php';
require_once KSKCHAT_DIR . 'includes/class-limit.php';
require_once KSKCHAT_DIR . 'includes/class-hours.php';
require_once KSKCHAT_DIR . 'includes/class-order-lookup.php';
require_once KSKCHAT_DIR . 'includes/class-rest.php';
require_once KSKCHAT_DIR . 'includes/class-front.php';
require_once KSKCHAT_DIR . 'includes/class-admin.php';
require_once KSKCHAT_DIR . 'includes/class-telegram-config.php';
require_once KSKCHAT_DIR . 'includes/class-telegram.php';
require_once KSKCHAT_DIR . 'includes/class-privacy.php';

register_activation_hook(__FILE__, ['KSKChat_Store', 'install']);
register_deactivation_hook(__FILE__, static function () {
    wp_clear_scheduled_hook('kskchat_cleanup');
});

add_action('plugins_loaded', static function () {
    if (get_option('kskchat_db_ver') !== KSKCHAT_DB_VER) {
        KSKChat_Store::install();
    } elseif (!is_file(KSKChat_Signal::dir() . '/config.php')) {
        KSKChat_Signal::ensure_secret(); // tự tạo lại thư mục cấu hình nếu bị xoá/đổi
    }
    KSKChat_Rest::init();
    KSKChat_Front::init();
    KSKChat_Admin::init();
    KSKChat_Telegram::init();
    KSKChat_Privacy::init();
});

// Dọn dữ liệu theo hạn lưu (mỗi ngày).
add_action('kskchat_cleanup', ['KSKChat_Store', 'cleanup']);
