<?php
defined('ABSPATH') || exit;

/** Cài đặt plugin (1 option mảng). Mặc định theo quyết định GĐ/ADMIN 25/11/2026. */
final class KSKChat_Settings {
    const OPT = 'kskchat_settings';

    public static function defaults(): array {
        return [
            // 'off' = tắt hẳn widget; 'hidden' = chỉ admin hoặc cookie test thấy; 'on' = mọi khách.
            'mode'            => 'hidden',
            'test_key'        => 'test',          // ?kskchat=test → đặt cookie kskchat_test để thấy widget ở chế độ ẩn
            'timezone'        => 'America/Chicago',
            // Giờ trực theo trang Contact (Mon-Fri 08:30-17:30, Sat-Sun 10:00-16:00). 0 = Chủ nhật.
            'hours'           => [
                0 => ['10:00', '16:00'], 1 => ['08:30', '17:30'], 2 => ['08:30', '17:30'], 3 => ['08:30', '17:30'],
                4 => ['08:30', '17:30'], 5 => ['08:30', '17:30'], 6 => ['10:00', '16:00'],
            ],
            'force_offline'   => false,           // bật khi GĐ bận: luôn hiện form để lại email
            'exclude_paths'   => ['/checkout', '/order-received', '/order-pay'],
            'static_only_paths' => ['/cart'],     // chỉ nút tĩnh, không tải trước lúc rảnh
            'preload_idle'    => false,           // true: tải widget lúc trình duyệt rảnh (sau 5 s)
            'agent_alias'     => 'KicksInk Support',
            'greeting'        => 'Hi! Questions about sizes, painting time or shipping? Ask us here.',
            'retention_anon_days'  => 90,
            'retention_known_days' => 365,
            'notify_email_after_min' => 10,      // email support@ nếu tin chưa đọc sau X phút
            'notify_email'    => 'support@kicksink.com',
            'delete_on_uninstall' => false,
            // Câu hỏi nhanh: NGUYÊN VĂN theo trang chính sách (đối chiếu 25/11/2026). Sửa trong trang cài đặt.
            'quick' => [
                ['q' => 'What sizes do you have?', 'a' => 'We paint kids US 6C, youth and adult sizes up to US Men 12. Please check the size chart on the product page before ordering.', 'src' => '/shop/'],
                ['q' => 'How long does painting take?', 'a' => 'Each pair is hand-painted to order. Production time before your order ships: Standard: 5–7 business days. Holiday season: 7–10 business days.', 'src' => '/shipping-delivery/'],
                ['q' => 'How long is shipping?', 'a' => 'Shipping is free on all US orders. After your order ships, US delivery takes about 8–15 business days; international 10–35 business days. Delivery times are estimates.', 'src' => '/shipping-delivery/'],
                ['q' => 'Can I return or exchange?', 'a' => 'Because every pair is made to order, we do not accept returns or exchanges for change of mind or a wrong size choice. If something is wrong because of us (wrong size, wrong design, damaged or wrong item), we will repair, remake or refund. Please email support@kicksink.com within 7 days of delivery with photos.', 'src' => '/refund_returns/'],
                ['q' => 'Can I change or cancel my order?', 'a' => 'You can cancel or modify your order within 24 hours of purchase. Please email support@kicksink.com with your order number.', 'src' => '/faqs/'],
            ],
            'quick_verified'  => '2026-11-25',
        ];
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
