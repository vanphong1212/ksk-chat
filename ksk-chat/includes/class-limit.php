<?php
defined('ABSPATH') || exit;

/** Rate-limit đơn giản bằng transient (vào Redis nếu site có object cache Redis, không thì DB). */
final class KSKChat_Limit {

    public static function ip_hash(): string {
        // Chỉ tin REMOTE_ADDR: nginx bật real_ip (set_real_ip_from dải Cloudflare + real_ip_header CF-Connecting-IP) nên đây là IP thật.
        // Không đọc thẳng header CF-Connecting-IP (có thể bị giả nếu ai đó gọi trực tiếp vào IP gốc).
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0';
        return hash_hmac('sha256', (string) $ip, wp_salt('nonce'));
    }

    /** true nếu còn trong hạn mức; tăng bộ đếm. */
    public static function hit(string $key, int $max, int $window): bool {
        $k = 'kskrl_' . substr(md5($key), 0, 20);
        $n = (int) get_transient($k);
        if ($n >= $max) {
            return false;
        }
        set_transient($k, $n + 1, $window);
        return true;
    }

    /** Khoảng cách tối thiểu giữa 2 tin của cùng khách (giây). */
    public static function gap(string $key, int $seconds): bool {
        $k = 'kskgap_' . substr(md5($key), 0, 20);
        if (get_transient($k)) {
            return false;
        }
        set_transient($k, 1, $seconds);
        return true;
    }
}
