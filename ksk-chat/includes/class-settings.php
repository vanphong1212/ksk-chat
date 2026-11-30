<?php
defined('ABSPATH') || exit;

/** Cài đặt plugin (1 option mảng). Mặc định theo quyết định GĐ/ADMIN 25/11/2026. */
final class KSKChat_Settings {
    const OPT = 'kskchat_settings';

    public static function defaults(): array {
        return [
            // 'off' = tắt hẳn widget; 'hidden' = chỉ admin hoặc cookie test thấy; 'on' = mọi khách.
            'mode'            => 'hidden',
            'timezone'        => wp_timezone_string(),
            // Giờ trực theo trang Contact (Mon-Fri 08:30-17:30, Sat-Sun 10:00-16:00). 0 = Chủ nhật.
            'hours'           => [
                0 => ['10:00', '16:00'], 1 => ['08:30', '17:30'], 2 => ['08:30', '17:30'], 3 => ['08:30', '17:30'],
                4 => ['08:30', '17:30'], 5 => ['08:30', '17:30'], 6 => ['10:00', '16:00'],
            ],
            'force_offline'   => false,           // bật khi GĐ bận: luôn hiện form để lại email
            'exclude_paths'   => ['/checkout', '/order-received', '/order-pay'],
            'static_only_paths' => ['/cart'],     // chỉ nút tĩnh, không tải trước lúc rảnh
            'preload_idle'    => false,           // true: tải widget lúc trình duyệt rảnh (sau 5 s)
            'agent_alias'     => wp_strip_all_tags(get_bloginfo('name')) . ' Support',
            'greeting'        => 'Hi! How can we help you today?',
            'retention_anon_days'  => 90,
            'retention_known_days' => 365,
            'notify_email_after_min' => 10,      // email support@ nếu tin chưa đọc sau X phút
            'notify_email'    => get_option('admin_email'),
            'delete_on_uninstall' => false,
            'quick' => [],
            'quick_verified' => '',
        ];
    }

    public static function visitor_access(string $mode): bool {
        return $mode === 'on' || ($mode === 'hidden' && current_user_can('manage_options'));
    }

    public static function all(): array {
        $s = get_option(self::OPT, []);
        return array_replace(self::defaults(), is_array($s) ? $s : []);
    }

    public static function get(string $k) {
        $a = self::all();
        return $a[$k] ?? null;
    }

    public static function update(array $v): void {
        update_option(self::OPT, array_replace(self::all(), $v), false);
    }
}
