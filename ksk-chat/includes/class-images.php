<?php
defined('ABSPATH') || exit;

/** Images are re-encoded and stored outside the Media Library. */
final class KSKChat_Images {
    private static function root(): string {
        return KSKChat_Signal::dir() . '/chat-images';
    }

    private static function key(): string {
        return hash_hmac('sha256', 'ksk-chat/images/v1', wp_salt('auth'), true);
    }

    public static function save(int $conversation, array $file) {
        $source = $file['tmp_name'] ?? '';
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($source) || !is_uploaded_file($source)) {
            return self::invalid_image();
        }
        return self::save_local($conversation, $source);
    }

    private static function invalid_image(): WP_Error {
        return new WP_Error('kskchat_image', 'Choose a JPEG, PNG, or WebP image up to 5 MB and 20 megapixels.', ['status' => 400]);
    }

    public static function save_local(int $conversation, string $source) {
        $size = is_file($source) ? filesize($source) : false;
        if (!$size || $size > 5 * MB_IN_BYTES) {
            return self::invalid_image();
        }
        $info = wp_getimagesize($source);
        if (!$info || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)
            || $info[0] * $info[1] > 20000000) {
            return self::invalid_image();
        }
        $failure = new WP_Error('kskchat_image_storage', 'Could not optimize or save the image. Try a smaller image.', ['status' => 503]);
        if (!function_exists('openssl_encrypt')) {
            return $failure;
        }
        $editor = wp_get_image_editor($source);
        if (is_wp_error($editor)) {
            return $failure;
        }
        if (max($info[0], $info[1]) > 1280 && is_wp_error($editor->resize(1280, 1280))) {
            return $failure;
        }
        $editor->set_quality(78);
        $temp = $source . '.jpg';
        try {
            $result = $editor->save($temp, 'image/jpeg');
            if (is_wp_error($result) || wp_get_image_mime($temp) !== 'image/jpeg') {
                return $failure;
            }
            $bytes = file_get_contents($temp);
            $iv = random_bytes(12);
            $encoded = is_string($bytes) ? openssl_encrypt($bytes, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag) : false;
            $dir = self::root() . '/' . $conversation;
            if ($encoded === false || !wp_mkdir_p($dir)) {
                return $failure;
            }
            $id = bin2hex(random_bytes(16));
            $path = "$dir/$id.bin";
            $stored = $iv . $tag . $encoded;
            if (@file_put_contents($path, $stored, LOCK_EX) !== strlen($stored)) {
                self::remove($conversation, $id);
                return $failure;
            }
            return $id;
        } finally {
            if (is_file($temp)) {
                wp_delete_file($temp);
            }
        }
    }

    public static function read(int $conversation, string $id) {
        $path = self::root() . "/$conversation/$id.bin";
        if (!preg_match('/^[a-f0-9]{32}$/D', $id) || !is_file($path) || !function_exists('openssl_decrypt')) {
            return false;
        }
        $bytes = @file_get_contents($path);
        return is_string($bytes) && strlen($bytes) > 28
            ? openssl_decrypt(substr($bytes, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($bytes, 0, 12), substr($bytes, 12, 16))
            : false;
    }

    public static function remove(int $conversation, string $id): void {
        $path = self::root() . "/$conversation/$id.bin";
        if (preg_match('/^[a-f0-9]{32}$/D', $id) && is_file($path)) {
            wp_delete_file($path);
        }
    }

    public static function delete_conversation(int $conversation): void {
        $dir = self::root() . '/' . $conversation;
        if (!is_dir($dir) || is_link($dir)) {
            return;
        }
        foreach (glob($dir . '/*.bin') ?: [] as $path) {
            self::remove($conversation, basename($path, '.bin'));
        }
        @rmdir($dir);
    }
}
