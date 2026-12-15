<?php
defined('ABSPATH') || exit;

/**
 * Cầu nối 2 chiều với Telegram qua BOT RIÊNG.
 * Mỗi hội thoại = 1 topic. Trả lời trong topic → tin về khách. Lệnh trong topic: /close, /open.
 */
final class KSKChat_Telegram {
    const LAST_ERROR = 'kskchat_telegram_last_error';
    private static ?array $config = null;

    private static function config(): array {
        return self::$config ??= KSKChat_Telegram_Config::load();
    }

    public static function enabled(): bool {
        $config = self::config();
        return !empty($config['token']) && !empty($config['chat']) && strlen($config['secret'] ?? '') >= 24;
    }

    public static function init(): void {
        add_action('rest_api_init', static function () {
            register_rest_route(KSKChat_Rest::NS, '/telegram', [
                'methods' => 'POST', 'callback' => [__CLASS__, 'webhook'], 'permission_callback' => [__CLASS__, 'check_secret'],
            ]);
        });
        add_action('kskchat_message_added', [__CLASS__, 'forward'], 10, 5);
    }

    private static function call(string $method, array $args, ?string $photo = null) {
        $type = 'application/json';
        $body = wp_json_encode($args);
        if ($photo !== null) {
            $boundary = 'kskchat-' . bin2hex(random_bytes(16));
            $type = 'multipart/form-data; boundary=' . $boundary;
            $body = '';
            foreach ($args as $key => $value) {
                $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$key\"\r\n\r\n$value\r\n";
            }
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"photo\"; filename=\"chat-photo.jpg\"\r\n"
                . "Content-Type: image/jpeg\r\n\r\n" . $photo . "\r\n--$boundary--\r\n";
        }
        $r = wp_remote_post('https://api.telegram.org/bot' . self::config()['token'] . '/' . $method, [
            'timeout' => 6, 'redirection' => 0,
            'headers' => ['Content-Type' => $type], 'body' => $body,
        ]);
        if (is_wp_error($r)) {
            return new WP_Error('kskchat_telegram_http', 'WordPress could not reach the Telegram Bot API.');
        }
        $j = json_decode(wp_remote_retrieve_body($r), true);
        if (($j['ok'] ?? false) === true && array_key_exists('result', $j)) {
            return $j['result'];
        }
        $description = strtolower((string) ($j['description'] ?? ''));
        $code = (int) ($j['error_code'] ?? wp_remote_retrieve_response_code($r));
        // Only surface known error labels. HTTP errors and API responses may contain private data.
        $message = match (true) {
            $code === 401 || $code === 404 => 'Telegram rejected the bot token. Check the token in BotFather.',
            str_contains($description, 'chat not found') => 'Telegram could not find the group. Check its ID and group membership for the bot.',
            str_contains($description, 'not a forum') => 'Enable Topics in the Telegram group.',
            str_contains($description, 'thread not found'), str_contains($description, 'topic_closed') => 'The topic is closed or no longer exists.',
            str_contains($description, 'rights'), str_contains($description, 'not an administrator') => 'Grant the bot administrator and Manage Topics permissions.',
            $code === 403 => 'The bot cannot send to this group. Check its membership and permissions.',
            $code === 429 => 'Telegram is rate limiting requests. Try again later.',
            default => 'Telegram did not confirm the request' . ($code >= 400 && $code <= 599 ? " (code $code)." : '.'),
        };
        return new WP_Error('kskchat_telegram_api', $message);
    }

    private static function create_topic(string $name): int|WP_Error {
        $result = self::call('createForumTopic', ['chat_id' => self::config()['chat'], 'name' => mb_substr($name, 0, 120)]);
        if (is_wp_error($result)) {
            return $result;
        }
        $id = (int) ($result['message_thread_id'] ?? 0);
        return $id > 0 ? $id : new WP_Error('kskchat_telegram_topic', 'Telegram did not return a topic ID.');
    }

    private static function send_to_topic(int $topic, string $text): bool|WP_Error {
        $result = self::call('sendMessage', [
            'chat_id' => self::config()['chat'], 'message_thread_id' => $topic, 'text' => $text,
            'link_preview_options' => ['is_disabled' => true],
        ]);
        if (is_wp_error($result)) {
            return $result;
        }
        return !empty($result['message_id']) ? true : new WP_Error('kskchat_telegram_message', 'Telegram did not return a message ID.');
    }

    private static function topic_for(array $c, bool &$created): int|WP_Error {
        $chat = self::config()['chat'];
        $scope = KSKChat_Telegram_Config::scope($chat);
        $previous_scope = $c['tg_scope'] ?? null;
        if (!empty($c['tg_topic'])) {
            if ($previous_scope === $scope || ($previous_scope === null && $chat === KSKChat_Telegram_Config::legacy_chat())) {
                return (int) $c['tg_topic'];
            }
        }
        $label = '#' . $c['id'] . ' ' . ($c['email'] ?: ($c['name'] ?: 'Guest'));
        $tid = self::create_topic($label);
        if (is_wp_error($tid)) {
            return $tid;
        }
        KSKChat_Store::update_conv((int) $c['id'], ['tg_topic' => $tid, 'tg_scope' => $scope]);
        $created = true;
        return $tid;
    }

    private static function record_failure(int $conv, string $stage, WP_Error $error): void {
        update_option(self::LAST_ERROR, [
            'conv' => $conv, 'at' => time(), 'message' => $stage . ' · ' . $error->get_error_message(),
        ], false);
    }

    public static function forward(int $mid, int $conv, string $sender, string $body, array $meta): void {
        if ($sender === 'event' || !empty($meta['from_tg']) || !self::enabled()) {
            return;
        }
        $c = KSKChat_Store::get_conv($conv);
        if (!$c) {
            return;
        }
        $created = false;
        $tid = self::topic_for($c, $created);
        if (is_wp_error($tid)) {
            self::record_failure($conv, 'Create topic', $tid);
            return;
        }
        $prefix = ['visitor' => '👤 ', 'agent' => '↪ (WP) ', 'bot' => '🤖 ', 'system' => 'ℹ️ '][$sender] ?? '';
        $text = $prefix . $body;
        if (!empty($meta['ctx']['product']['name'])) {
            $text .= "\n— viewing: " . $meta['ctx']['product']['name'];
        }
        if (!empty($meta['card']['url'])) {
            $text .= "\n[product] " . $meta['card']['url'];
        }
        if (!empty($meta['coupon']['code'])) {
            $text .= "\n[coupon] " . $meta['coupon']['code'];
        }
        if ($created) {
            $info = "New chat #{$c['id']}\nPage: " . ($c['first_url'] ?: '-') . "\nName: " . ($c['name'] ?: '-') . "\nEmail: " . ($c['email'] ?: '-') . "\nWhatsApp: " . ($c['whatsapp'] ?: '-')
                . "\nReply in this topic to answer. /close to close.\nInbox: " . admin_url('admin.php?page=ksk-chat&conv=' . $c['id']);
            $text = mb_substr($info, 0, 1100) . "\n\n" . mb_substr($text, 0, 2850);
        }
        if ($sender === 'visitor' && !empty($meta['image'])) {
            $photo = KSKChat_Images::read($conv, $meta['image']);
            $inline = intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2) <= 1024;
            $result = is_string($photo) ? self::call('sendPhoto', [
                'chat_id' => self::config()['chat'],
                'message_thread_id' => $tid,
                'caption' => $inline ? $text : 'Photo attachment',
            ], $photo) : new WP_Error('kskchat_telegram_photo', 'Could not read the saved chat photo.');
            if (!is_wp_error($result) && !empty($result['message_id'])) {
                if ($inline) {
                    return;
                }
            } else {
                $error = is_wp_error($result) ? $result : new WP_Error('kskchat_telegram_photo', 'Telegram did not confirm photo delivery.');
                self::record_failure($conv, 'Send photo to topic', $error);
                self::send_to_topic($tid, "Photo available in WordPress Inbox: "
                    . admin_url('admin.php?page=ksk-chat&conv=' . $conv) . "\n\n" . mb_substr($text, 0, 3600));
                return;
            }
        }
        $result = self::send_to_topic($tid, mb_substr($text, 0, 4000));
        if (is_wp_error($result)) {
            self::record_failure($conv, 'Send to topic', $result);
        }
    }

    public static function check_secret(WP_REST_Request $r): bool {
        return self::enabled() && hash_equals(self::config()['secret'], (string) $r->get_header('x_telegram_bot_api_secret_token'));
    }

    private static function receive_photo(int $conversation, array $message): bool {
        $message_id = (int) ($message['message_id'] ?? 0);
        if (!$message_id) {
            return false;
        }
        global $wpdb;
        $table = KSKChat_Store::t('messages');
        $marker = hash('sha256', self::config()['chat'] . ':' . $message_id);
        $seen = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table WHERE conv_id=%d AND meta LIKE %s LIMIT 1",
            $conversation, '%' . $wpdb->esc_like('"telegram_photo":"' . $marker . '"') . '%'
        ));
        if ($seen) {
            return true;
        }

        $file_id = '';
        $best = 0;
        foreach ($message['photo'] as $photo) {
            if (!is_array($photo) || empty($photo['file_id']) || (int) ($photo['file_size'] ?? 0) > 5 * MB_IN_BYTES) {
                continue;
            }
            $pixels = (int) ($photo['width'] ?? 0) * (int) ($photo['height'] ?? 0);
            if ($pixels > $best && $pixels <= 20000000) {
                $best = $pixels;
                $file_id = $photo['file_id'];
            }
        }
        if (!$file_id) {
            return false;
        }
        $file = self::call('getFile', ['file_id' => $file_id]);
        $path = is_array($file) ? ($file['file_path'] ?? '') : '';
        if (!preg_match('~^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*/[A-Za-z0-9_-]+\.[A-Za-z0-9]+$~D', $path)) {
            return false;
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $temp = wp_tempnam('kskchat-telegram-photo');
        if (!$temp) {
            return false;
        }
        try {
            $download = wp_remote_get('https://api.telegram.org/file/bot' . self::config()['token'] . '/' . $path, [
                'timeout' => 8, 'redirection' => 0, 'stream' => true, 'filename' => $temp,
                'limit_response_size' => 5 * MB_IN_BYTES + 1,
            ]);
            if (is_wp_error($download) || wp_remote_retrieve_response_code($download) !== 200) {
                return false;
            }
            $image = KSKChat_Images::save_local($conversation, $temp);
            if (is_wp_error($image)) {
                return false;
            }
            $caption = mb_substr(wp_check_invalid_utf8(trim((string) ($message['caption'] ?? ''))), 0, 2000);
            $id = KSKChat_Store::add_msg($conversation, 'agent', $caption !== '' ? $caption : 'Photo attachment',
                ['from_tg' => true, 'image' => $image, 'telegram_photo' => $marker], KSKChat_Settings::get('agent_alias'));
            if (!$id) {
                KSKChat_Images::remove($conversation, $image);
                return false;
            }
            KSKChat_Store::mark_read_by_agent($conversation);
            return true;
        } finally {
            wp_delete_file($temp);
        }
    }

    public static function webhook(WP_REST_Request $r) {
        $u = $r->get_json_params();
        $m = $u['message'] ?? null;
        $config = self::config();
        $chat = $config['chat'];
        if (!$m || (string) ($m['chat']['id'] ?? '') !== $chat || empty($m['message_thread_id'])) {
            return ['ok' => true];
        }
        $admins = array_filter(array_map('trim', explode(',', $config['admins'])));
        if (!in_array((string) ($m['from']['id'] ?? ''), $admins, true) || !empty($m['from']['is_bot'])) {
            return ['ok' => true];
        }
        global $wpdb;
        $table = KSKChat_Store::t('conversations');
        $scope_match = $chat === KSKChat_Telegram_Config::legacy_chat() ? '(tg_scope=%s OR tg_scope IS NULL)' : 'tg_scope=%s';
        $cid = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE tg_topic=%d AND $scope_match ORDER BY tg_scope IS NULL, id DESC LIMIT 1",
            (int) $m['message_thread_id'], KSKChat_Telegram_Config::scope($chat)));
        if (!$cid) {
            return ['ok' => true];
        }
        if (!empty($m['photo']) && is_array($m['photo'])) {
            if (!self::receive_photo($cid, $m)) {
                self::send_to_topic((int) $m['message_thread_id'], 'Could not deliver this photo to the visitor. Try sending a smaller photo.');
            }
            return ['ok' => true];
        }
        $text = trim((string) ($m['text'] ?? ''));
        if ($text === '/close' || $text === '/open') {
            $st = $text === '/close' ? 'closed' : 'open';
            KSKChat_Store::update_conv($cid, ['status' => $st, 'closed_at' => $st === 'closed' ? KSKChat_Store::now() : null]);
            KSKChat_Signal::bump($cid);
            KSKChat_Signal::bump(0);
            return ['ok' => true];
        }
        if ($text === '' || ($text[0] === '/' && strpos($text, '/coupon') !== 0)) {
            return ['ok' => true];
        }
        $meta = ['from_tg' => true];
        $code = '';
        if (preg_match('~^/coupon\s+(\S+)~', $text, $mm)) { // /coupon CODE — chỉ mã có sẵn trong Woo
            $code = $mm[1];
            $ok = KSKChat_Rest::valid_coupon($code);
            if (!$ok) {
                self::send_to_topic((int) $m['message_thread_id'], '⚠ Coupon not found/expired: ' . mb_substr($code, 0, 240));
                return ['ok' => true];
            }
            $meta['coupon'] = $ok;
            $text = trim(substr($text, strlen($mm[0])));
            if ($text === '') {
                $text = 'Here is a code you can use at checkout:';
            }
        }
        $body = mb_substr(wp_check_invalid_utf8($text), 0, 2000);
        KSKChat_Store::add_msg($cid, 'agent', $body, $meta, KSKChat_Settings::get('agent_alias'));
        KSKChat_Store::mark_read_by_agent($cid);
        return ['ok' => true];
    }

    /** Gọi từ trang cài đặt (nút "Đăng ký webhook"). */
    public static function set_webhook(): string {
        if (!self::enabled()) {
            return 'Configure Telegram first.';
        }
        $res = self::call('setWebhook', ['url' => rest_url(KSKChat_Rest::NS . '/telegram'), 'secret_token' => self::config()['secret'],
            'allowed_updates' => ['message']]);
        if (is_wp_error($res)) {
            return 'Register webhook · ' . $res->get_error_message();
        }
        return $res === true ? 'Webhook registered.' : 'Telegram did not confirm webhook registration.';
    }

    public static function test_delivery(): bool|WP_Error {
        if (!self::enabled()) {
            return new WP_Error('kskchat_telegram_config', 'Configure Telegram first.');
        }
        $topic = self::create_topic('KSK Chat · Delivery test');
        if (is_wp_error($topic)) {
            return new WP_Error('kskchat_telegram_test_topic', 'Create topic · ' . $topic->get_error_message());
        }
        $result = self::send_to_topic($topic, 'KSK Chat created a topic and sent this test message from WordPress.');
        return is_wp_error($result)
            ? new WP_Error('kskchat_telegram_test_send', 'Send to topic · ' . $result->get_error_message())
            : true;
    }
}
