<?php
defined('ABSPATH') || exit;

/** Nối vào Tools → Export/Erase Personal Data của WordPress (GDPR/CCPA). */
final class KSKChat_Privacy {

    public static function init(): void {
        add_filter('wp_privacy_personal_data_exporters', static function ($e) {
            $e['ksk-chat'] = ['exporter_friendly_name' => 'KSK Chat conversations', 'callback' => [__CLASS__, 'export']];
            return $e;
        });
        add_filter('wp_privacy_personal_data_erasers', static function ($e) {
            $e['ksk-chat'] = ['eraser_friendly_name' => 'KSK Chat conversations', 'callback' => [__CLASS__, 'erase']];
            return $e;
        });
        add_action('admin_init', static function () {
            if (function_exists('wp_add_privacy_policy_content')) {
                wp_add_privacy_policy_content('KSK Chat', wp_kses_post(
                    '<p>When you start a live chat, we store your messages, the page or product you were viewing and, if you give it or are logged in, your email. '
                    . 'A functional cookie (<code>ksk_chat</code>) is set only after you open the chat, so we can show your conversation again. '
                    . 'Chats without an email are deleted after 90 days of inactivity; chats with an email or order are deleted after 12 months. '
                    . 'If enabled, chat messages are forwarded to our support team through Telegram. You can ask us to export or delete your chat data at support@kicksink.com.</p>'
                ));
            }
        });
    }

    public static function export(string $email, int $page = 1): array {
        $data = [];
        foreach (KSKChat_Store::convs_by_email($email) as $cid) {
            foreach (KSKChat_Store::msgs_after((int) $cid, 0, 1000) as $m) {
                if ($m['sender'] === 'event') {
                    continue;
                }
                $data[] = ['group_id' => 'ksk-chat', 'group_label' => 'Live chat', 'item_id' => 'kskchat-' . $m['id'],
                    'data' => [['name' => 'Time (UTC)', 'value' => $m['created_at']], ['name' => 'From', 'value' => $m['sender']],
                        ['name' => 'Message', 'value' => $m['body']]]];
            }
        }
        return ['data' => $data, 'done' => true];
    }

    public static function erase(string $email, int $page = 1): array {
        $n = KSKChat_Store::delete_convs(array_map('intval', KSKChat_Store::convs_by_email($email)));
        return ['items_removed' => $n > 0, 'items_retained' => false, 'messages' => [], 'done' => true];
    }
}
