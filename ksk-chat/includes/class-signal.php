<?php
defined('ABSPATH') || exit;

/**
 * "Tín hiệu phiên bản" cho poll siêu nhẹ: mỗi hội thoại có 1 số đếm tăng mỗi khi có tin mới.
 * poll.php (không nạp WP) chỉ đọc số này. Lưu ở Redis (nếu có phpredis + WP_REDIS_HOST) hoặc file nhỏ trong uploads.
 * Cấu hình cho poll.php (secret HMAC + nơi lưu) nằm ở uploads/ksk-chat-<32 hex ngẫu nhiên>/config.php, tạo khi kích hoạt.
 * Bảo vệ khi KHÔNG có rule nginx (Giám đốc chốt 25/11 không sửa server), 3 lớp:
 *   (1) tên thư mục ngẫu nhiên, không đoán được (nginx tắt autoindex mặc định);
 *   (2) config.php có guard → 404 nếu bị gọi trực tiếp (khi PHP được chạy);
 *   (3) có index.php rỗng; số đếm phiên bản lưu dạng .php mở đầu bằng exit.
 */
final class KSKChat_Signal {

    public static function dir(): string {
        static $d = null;
        if ($d !== null) {
            return $d;
        }
        $base = trailingslashit(wp_upload_dir(null, false)['basedir']);
        $found = glob($base . 'ksk-chat-*', GLOB_ONLYDIR) ?: [];
        if ($found) {
            return $d = $found[0];
        }
        return $d = $base . 'ksk-chat-' . bin2hex(random_bytes(16));
    }

    public static function config(): array {
        static $cfg = null;
        if ($cfg === null) {
            $f = self::dir() . '/config.php';
            if (!defined('KSKCHAT_POLL')) {
                define('KSKCHAT_POLL', true); // guard trong config.php: thiếu hằng này thì trả 404, không lộ gì
            }
            $cfg = is_file($f) ? (include $f) : [];
            if (!is_array($cfg)) {
                $cfg = [];
            }
        }
        return $cfg;
    }

    public static function ensure_secret(): void {
        $d = self::dir();
        if (!is_dir($d . '/v')) {
            wp_mkdir_p($d . '/v');
        }
        // Chặn truy cập trực tiếp thư mục (nginx bỏ qua .htaccess: cấu hình nginx deny ghi trong README).
        foreach (['index.php' => "<?php // silence\n", '.htaccess' => "Require all denied\nDeny from all\n"] as $n => $c) {
            if (!is_file("$d/$n")) {
                file_put_contents("$d/$n", $c);
            }
            if (!is_file("$d/v/$n")) {
                file_put_contents("$d/v/$n", $c);
            }
        }
        $f = $d . '/config.php';
        if (is_file($f)) {
            return;
        }
        $redis = null;
        if (class_exists('Redis') && defined('WP_REDIS_HOST')) {
            $redis = [
                'host' => WP_REDIS_HOST,
                'port' => defined('WP_REDIS_PORT') ? (int) WP_REDIS_PORT : 6379,
                'db'   => defined('WP_REDIS_DATABASE') ? (int) WP_REDIS_DATABASE : 0,
                'pass' => defined('WP_REDIS_PASSWORD') ? WP_REDIS_PASSWORD : null,
            ];
        }
        $cfg = [
            'secret' => bin2hex(random_bytes(32)),
            'redis'  => $redis,
            'prefix' => 'kskchat:' . substr(md5(home_url()), 0, 8) . ':v:',
            'vdir'   => $d . '/v',
        ];
        file_put_contents($f, "<?php\n// KSK Chat — tạo tự động, KHÔNG chia sẻ (chứa secret HMAC).\nif (!defined('KSKCHAT_POLL')) { http_response_code(404); exit; }\nreturn " . var_export($cfg, true) . ";\n");
        @chmod($f, 0640);
    }

    public static function sig(string $scope): string {
        $s = self::config()['secret'] ?? wp_salt('auth');
        return substr(hash_hmac('sha256', $scope, $s), 0, 32);
    }

    /** Chữ ký poll cho hội thoại của khách. */
    public static function conv_sig(int $conv): string {
        return self::sig('agent-conversation:' . gmdate('Ymd') . ':' . $conv);
    }

    /** Chữ ký poll inbox cho agent (theo ngày, đổi mỗi ngày). */
    public static function agent_sig(): string {
        return self::sig('a:' . gmdate('Ymd'));
    }

    private static function redis() {
        static $r = false;
        if ($r !== false) {
            return $r;
        }
        $r = null;
        $c = self::config()['redis'] ?? null;
        if ($c && class_exists('Redis')) {
            try {
                $x = new Redis();
                if (@$x->connect($c['host'], (int) $c['port'], 0.5)) {
                    if (!empty($c['pass'])) {
                        $x->auth($c['pass']);
                    }
                    $x->select((int) $c['db']);
                    $r = $x;
                }
            } catch (Throwable $e) {
                $r = null;
            }
        }
        return $r;
    }

    public static function get(int $conv): int {
        $r = self::redis();
        if ($r) {
            return (int) $r->get(self::config()['prefix'] . $conv);
        }
        return self::read_vfile(self::vfile($conv));
    }

    private static function vfile(int $conv): string {
        return (self::config()['vdir'] ?? self::dir() . '/v') . '/' . $conv . '.php';
    }

    private static function read_vfile(string $f): int {
        if (!is_file($f)) {
            return 0;
        }
        $s = (string) file_get_contents($f);
        return (int) substr($s, (int) strrpos($s, '>') + 1);
    }

    public static function bump(int $conv): int {
        $r = self::redis();
        if ($r) {
            $k = self::config()['prefix'] . $conv;
            $v = (int) $r->incr($k);
            $r->expire($k, 400 * DAY_IN_SECONDS);
            return $v;
        }
        $f = self::vfile($conv);
        $v = self::read_vfile($f) + 1;
        file_put_contents($f, "<?php exit; ?>" . $v, LOCK_EX); // .php + exit: mở trực tiếp không đọc được số đếm
        return $v;
    }
}
