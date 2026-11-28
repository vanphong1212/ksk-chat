<?php
defined('ABSPATH') || exit;

/**
 * Cầu nối 2 chiều với Telegram qua BOT RIÊNG (không dùng @kicksink_bot của ADMIN).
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

    private static function call(string $method, array $args) {
        $r = wp_remote_post('https://api.telegram.org/bot' . self::config()['token'] . '/' . $method, [
            'timeout' => 6, 'redirection' => 0,
            'headers' => ['Content-Type' => 'application/json'], 'body' => wp_json_encode($args),
        ]);
        if (is_wp_error($r)) {
            return new WP_Error('kskchat_telegram_http', 'Máy chủ WordPress không kết nối được tới Telegram Bot API.');
        }
        $j = json_decode(wp_remote_retrieve_body($r), true);
        if (($j['ok'] ?? false) === true && array_key_exists('result', $j)) {
            return $j['result'];
        }
        $description = strtolower((string) ($j['description'] ?? ''));
        $code = (int) ($j['error_code'] ?? wp_remote_retrieve_response_code($r));
        // Only surface known error labels. HTTP errors and API responses may contain private data.
        $message = match (true) {
            $code === 401 || $code === 404 => 'Telegram từ chối Bot Token. Kiểm tra token của bot trong BotFather.',
            str_contains($description, 'chat not found') => 'Telegram không tìm thấy nhóm. Kiểm tra ID nhóm và bảo đảm bot đã được thêm vào nhóm.',
            str_contains($description, 'not a forum') => 'Nhóm Telegram chưa bật Topics.',
            str_contains($description, 'thread not found'), str_contains($description, 'topic_closed') => 'Topic không còn mở hoặc không tồn tại.',
            str_contains($description, 'rights'), str_contains($description, 'not an administrator') => 'Bot thiếu quyền trong nhóm. Kiểm tra quyền quản trị và Quản lý chủ đề (Manage Topics).',
            $code === 403 => 'Bot không truy cập hoặc gửi được vào nhóm. Kiểm tra thành viên và quyền của bot.',
            $code === 429 => 'Telegram đang giới hạn số yêu cầu. Hãy thử lại sau.',
            default => 'Telegram không xác nhận yêu cầu' . ($code >= 400 && $code <= 599 ? " (mã $code)." : '.'),
        };
        return new WP_Error('kskchat_telegram_api', $message);
    }

    private static function create_topic(string $name): int|WP_Error {
        $result = self::call('createForumTopic', ['chat_id' => self::config()['chat'], 'name' => mb_substr($name, 0, 120)]);
        if (is_wp_error($result)) {
            return $result;
        }
        $id = (int) ($result['message_thread_id'] ?? 0);
        return $id > 0 ? $id : new WP_Error('kskchat_telegram_topic', 'Telegram không trả về ID Topic.');
    }

    private static function send_to_topic(int $topic, string $text): bool|WP_Error {
        $result = self::call('sendMessage', [
            'chat_id' => self::config()['chat'], 'message_thread_id' => $topic, 'text' => $text,
            'link_preview_options' => ['is_disabled' => true],
        ]);
        if (is_wp_error($result)) {
            return $result;
        }
        return !empty($result['message_id']) ? true : new WP_Error('kskchat_telegram_message', 'Telegram không trả về ID tin nhắn.');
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
            self::record_failure($conv, 'Tạo Topic', $tid);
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
            $info = "New chat #{$c['id']}\nPage: " . ($c['first_url'] ?: '-') . "\nEmail: " . ($c['email'] ?: '-')
                . "\nReply in this topic to answer. /close to close.\nInbox: " . admin_url('admin.php?page=ksk-chat&conv=' . $c['id']);
            $text = mb_substr($info, 0, 1100) . "\n\n" . mb_substr($text, 0, 2850);
        }
        $result = self::send_to_topic($tid, mb_substr($text, 0, 4000));
        if (is_wp_error($result)) {
            self::record_failure($conv, 'Gửi tin vào Topic', $result);
        }
    }

    public static function check_secret(WP_REST_Request $r): bool {
        return self::enabled() && hash_equals(self::config()['secret'], (string) $r->get_header('x_telegram_bot_api_secret_token'));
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
        $text = trim((string) ($m['text'] ?? ''));
        if ($text === '/close' || $text === '/open') {
            $st = $text === '/close' ? 'closed' : 'open';
            KSKChat_Store::update_conv($cid, ['status' => $st, 'closed_at' => $st === 'closed' ? KSKChat_Store::now() : null]);
            KSKChat_Signal::bump($cid);
            KSKChat_Signal::bump(0);
            return ['ok' => true];
        }
        if ($text === '' || ($text[0] === '/' && strpos($text, '/coupon') !== 0)) {
            return ['ok' => true]; // bỏ qua ảnh/sticker/lệnh khác (bản đầu không gửi ảnh)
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
            return 'Chưa có cấu hình Telegram hợp lệ.';
        }
        $res = self::call('setWebhook', ['url' => rest_url(KSKChat_Rest::NS . '/telegram'), 'secret_token' => self::config()['secret'],
            'allowed_updates' => ['message']]);
        if (is_wp_error($res)) {
            return 'Đăng ký webhook · ' . $res->get_error_message();
        }
        return $res === true ? 'Đã đăng ký webhook.' : 'Telegram không xác nhận đăng ký webhook.';
    }

    public static function test_delivery(): bool|WP_Error {
        if (!self::enabled()) {
            return new WP_Error('kskchat_telegram_config', 'Chưa có cấu hình Telegram hợp lệ.');
        }
        $topic = self::create_topic('KSK Chat · Kiểm tra gửi');
        if (is_wp_error($topic)) {
            return new WP_Error('kskchat_telegram_test_topic', 'Tạo Topic · ' . $topic->get_error_message());
        }
        $result = self::send_to_topic($topic, 'KSK Chat: WordPress đã tạo Topic và gửi tin kiểm tra tới nhóm Telegram.');
        return is_wp_error($result)
            ? new WP_Error('kskchat_telegram_test_send', 'Gửi tin vào Topic · ' . $result->get_error_message())
            : true;
    }
}
