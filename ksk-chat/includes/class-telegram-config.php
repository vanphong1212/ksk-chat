<?php
defined('ABSPATH') || exit;

/** Telegram credentials are stored in a separate, non-autoloaded option. */
final class KSKChat_Telegram_Config {
    const OPTION = 'kskchat_telegram_config';
    const CIPHER = 'aes-256-gcm';
    const CONTEXT = 'ksk-chat/telegram/v1';

    private static function key(): ?string {
        $key = defined('KSKCHAT_TG_ENCRYPTION_KEY') ? KSKCHAT_TG_ENCRYPTION_KEY : (defined('AUTH_KEY') ? AUTH_KEY : '');
        if (!is_string($key) || strlen($key) < 32 || $key === 'put your unique phrase here') {
            return null;
        }
        return hash_hkdf('sha256', $key, 32, self::CONTEXT);
    }

    public static function available(): bool {
        return self::key() !== null && function_exists('openssl_get_cipher_methods')
            && in_array(self::CIPHER, openssl_get_cipher_methods(), true);
    }

    public static function legacy_chat(): string {
        return defined('KSKCHAT_TG_CHAT') ? (string) KSKCHAT_TG_CHAT : '';
    }

    public static function load(): array {
        $stored = get_option(self::OPTION, null);
        if ($stored === null) {
            return [
                'token' => defined('KSKCHAT_TG_TOKEN') ? (string) KSKCHAT_TG_TOKEN : '',
                'chat' => self::legacy_chat(),
                'secret' => defined('KSKCHAT_TG_SECRET') ? (string) KSKCHAT_TG_SECRET : '',
                'admins' => defined('KSKCHAT_TG_ADMINS') ? (string) KSKCHAT_TG_ADMINS : '',
            ];
        }
        return self::decrypt($stored);
    }

    private static function decrypt($stored): array {
        if (!is_string($stored) || !str_starts_with($stored, 'v1:') || !self::available()) {
            return [];
        }
        $bytes = base64_decode(substr($stored, 3), true);
        if ($bytes === false || strlen($bytes) <= 28) {
            return [];
        }
        $json = openssl_decrypt(substr($bytes, 28), self::CIPHER, self::key(), OPENSSL_RAW_DATA,
            substr($bytes, 0, 12), substr($bytes, 12, 16), self::CONTEXT);
        $config = is_string($json) ? json_decode($json, true) : null;
        return is_array($config) ? $config : [];
    }

    public static function save(array $input) {
        if (!self::available()) {
            return new WP_Error('kskchat_encryption', 'Cần PHP OpenSSL và khóa mã hóa hợp lệ trong wp-config.php.');
        }
        $config = self::load();
        foreach (['token', 'chat', 'secret', 'admins'] as $field) {
            $value = trim(is_string($input[$field] ?? null) ? $input[$field] : '');
            if ($value !== '') {
                $config[$field] = $value;
            }
        }
        if (!preg_match('/^[0-9]+:[A-Za-z0-9_-]+$/D', $config['token'] ?? '')) {
            return new WP_Error('kskchat_tg_token', 'Nhập Bot Token hợp lệ từ BotFather.');
        }
        if (!preg_match('/^-100[0-9]+$/D', $config['chat'] ?? '')) {
            return new WP_Error('kskchat_tg_chat', 'Nhập ID supergroup Telegram bắt đầu bằng -100.');
        }
        $admins = preg_split('/[\s,]+/', $config['admins'] ?? '', -1, PREG_SPLIT_NO_EMPTY);
        if (!$admins || array_filter($admins, static fn($id) => !preg_match('/^[1-9][0-9]*$/D', $id))) {
            return new WP_Error('kskchat_tg_admins', 'Nhập ít nhất một ID người dùng Telegram hợp lệ.');
        }
        $config['admins'] = implode(',', array_unique($admins));
        try {
            $config['secret'] = ($config['secret'] ?? '') ?: bin2hex(random_bytes(32));
            if (!preg_match('/^[A-Za-z0-9_-]{24,256}$/D', $config['secret'])) {
                return new WP_Error('kskchat_tg_secret', 'Mã bí mật webhook cần 24–256 ký tự gồm chữ, số, dấu gạch ngang hoặc gạch dưới.');
            }
            $iv = random_bytes(12);
            $encrypted = openssl_encrypt(wp_json_encode($config), self::CIPHER, self::key(), OPENSSL_RAW_DATA,
                $iv, $tag, self::CONTEXT, 16);
            if ($encrypted === false) {
                return new WP_Error('kskchat_encryption', 'Không thể mã hóa cấu hình Telegram.');
            }
            $stored = 'v1:' . base64_encode($iv . $tag . $encrypted);
            if (!update_option(self::OPTION, $stored, false)) {
                return new WP_Error('kskchat_tg_save', 'Không thể lưu cấu hình Telegram.');
            }
        } catch (Throwable $error) {
            return new WP_Error('kskchat_encryption', 'Không thể mã hóa cấu hình Telegram.');
        }
        return true;
    }

    public static function scope(string $chat): string {
        return hash_hmac('sha256', 'ksk-chat/telegram/topic/' . $chat, self::key() ?? wp_salt('auth'));
    }
}
