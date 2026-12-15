<?php
defined('ABSPATH') || exit;

/** Bảng riêng + truy vấn. Không dùng post/meta của WP để khỏi phình wp_posts. */
final class KSKChat_Store {

    public static function t(string $name): string {
        global $wpdb;
        return $wpdb->prefix . 'kskchat_' . $name;
    }

    public static function install(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $cs = $wpdb->get_charset_collate();
        $c = self::t('conversations');
        $m = self::t('messages');
        dbDelta("CREATE TABLE $c (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            visitor_hash CHAR(64) NOT NULL,
            user_id BIGINT UNSIGNED NULL,
            email VARCHAR(190) NULL,
            whatsapp VARCHAR(16) NULL,
            name VARCHAR(100) NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'open',
            channel VARCHAR(16) NOT NULL DEFAULT 'chat',
            first_url VARCHAR(500) NULL,
            product_id BIGINT UNSIGNED NULL,
            unread_agent INT UNSIGNED NOT NULL DEFAULT 0,
            tg_topic BIGINT NULL,
            tg_scope CHAR(64) NULL,
            ip_hash CHAR(64) NULL,
            consent_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            last_msg_at DATETIME NOT NULL,
            notified_at DATETIME NULL,
            closed_at DATETIME NULL,
            PRIMARY KEY  (id),
            KEY visitor_hash (visitor_hash),
            KEY last_msg_at (last_msg_at),
            KEY email (email),
            KEY status (status),
            KEY tg_topic_scope (tg_topic, tg_scope)
        ) $cs;");
        dbDelta("CREATE TABLE $m (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            conv_id BIGINT UNSIGNED NOT NULL,
            sender VARCHAR(10) NOT NULL,
            agent_alias VARCHAR(100) NULL,
            body TEXT NOT NULL,
            meta TEXT NULL,
            created_at DATETIME NOT NULL,
            read_at DATETIME NULL,
            PRIMARY KEY  (id),
            KEY conv_id (conv_id, id)
        ) $cs;");
        $legacy_chat = KSKChat_Telegram_Config::legacy_chat();
        if ($legacy_chat !== '') {
            $wpdb->query($wpdb->prepare("UPDATE $c SET tg_scope=%s WHERE tg_topic IS NOT NULL AND tg_scope IS NULL",
                KSKChat_Telegram_Config::scope($legacy_chat)));
        }
        update_option('kskchat_db_ver', KSKCHAT_DB_VER, false);
        KSKChat_Signal::ensure_secret();
        if (!wp_next_scheduled('kskchat_cleanup')) {
            wp_schedule_event(time() + 3600, 'daily', 'kskchat_cleanup');
        }
    }

    public static function now(): string {
        return gmdate('Y-m-d H:i:s');
    }

    /* ---------- hội thoại ---------- */

    public static function find_open_by_visitor(string $vhash, int $user_id): ?array {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM ' . self::t('conversations') . " WHERE visitor_hash=%s AND COALESCE(user_id,0)=%d AND status<>'closed' ORDER BY id DESC LIMIT 1",
            $vhash, $user_id
        ), ARRAY_A);
        return $row ?: null;
    }

    public static function get_conv(int $id): ?array {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::t('conversations') . ' WHERE id=%d', $id), ARRAY_A);
        return $row ?: null;
    }

    public static function create_conv(array $d): int {
        global $wpdb;
        $now = self::now();
        $inserted = $wpdb->insert(self::t('conversations'), array_merge([
            'status' => 'open', 'channel' => 'chat', 'created_at' => $now, 'last_msg_at' => $now,
        ], $d));
        return $inserted ? (int) $wpdb->insert_id : 0;
    }

    public static function update_conv(int $id, array $d): void {
        global $wpdb;
        $wpdb->update(self::t('conversations'), $d, ['id' => $id]);
    }

    public static function list_convs(string $status = 'open', int $limit = 50): array {
        global $wpdb;
        $c = self::t('conversations');
        if ($status === 'all') {
            return $wpdb->get_results($wpdb->prepare("SELECT * FROM $c ORDER BY last_msg_at DESC LIMIT %d", $limit), ARRAY_A);
        }
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM $c WHERE status=%s ORDER BY last_msg_at DESC LIMIT %d", $status, $limit), ARRAY_A);
    }

    /* ---------- tin nhắn ---------- */

    public static function add_msg(int $conv, string $sender, string $body, array $meta = [], ?string $alias = null): int {
        global $wpdb;
        $now = self::now();
        $inserted = $wpdb->insert(self::t('messages'), [
            'conv_id' => $conv, 'sender' => $sender, 'agent_alias' => $alias,
            'body' => $body, 'meta' => $meta ? wp_json_encode($meta) : null, 'created_at' => $now,
        ]);
        if (!$inserted) {
            return 0;
        }
        $id = (int) $wpdb->insert_id;
        $c = self::t('conversations');
        if ($sender === 'visitor') {
            $wpdb->query($wpdb->prepare("UPDATE $c SET last_msg_at=%s, unread_agent=unread_agent+1, status=IF(status='closed','open',status) WHERE id=%d", $now, $conv));
        } else {
            $wpdb->query($wpdb->prepare("UPDATE $c SET last_msg_at=%s WHERE id=%d", $now, $conv));
        }
        KSKChat_Signal::bump($conv);
        KSKChat_Signal::bump(0); // phiên bản chung cho inbox agent
        do_action('kskchat_message_added', $id, $conv, $sender, $body, $meta);
        return $id;
    }

    public static function msgs_after(int $conv, int $after = 0, int $limit = 100): array {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            'SELECT id, conv_id, sender, agent_alias, body, meta, created_at FROM ' . self::t('messages') . ' WHERE conv_id=%d AND id>%d ORDER BY id ASC LIMIT %d',
            $conv, $after, $limit
        ), ARRAY_A);
    }

    public static function mark_read_by_agent(int $conv): void {
        global $wpdb;
        $changed = $wpdb->query($wpdb->prepare('UPDATE ' . self::t('conversations') . ' SET unread_agent=0 WHERE id=%d AND unread_agent>0', $conv));
        $wpdb->query($wpdb->prepare('UPDATE ' . self::t('messages') . " SET read_at=%s WHERE conv_id=%d AND sender='visitor' AND read_at IS NULL", self::now(), $conv));
        if ($changed) {
            KSKChat_Signal::bump(0);
        }
    }

    /* ---------- dọn theo hạn lưu ---------- */

    public static function cleanup(): void {
        global $wpdb;
        $c = self::t('conversations');
        $m = self::t('messages');
        $anon = max(7, (int) KSKChat_Settings::get('retention_anon_days'));
        $known = max(30, (int) KSKChat_Settings::get('retention_known_days'));
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM $c WHERE (email IS NULL AND whatsapp IS NULL AND user_id IS NULL AND last_msg_at < %s) OR (last_msg_at < %s) LIMIT 500",
            gmdate('Y-m-d H:i:s', time() - $anon * DAY_IN_SECONDS),
            gmdate('Y-m-d H:i:s', time() - $known * DAY_IN_SECONDS)
        ));
        if ($ids) {
            self::delete_convs(array_map('intval', $ids));
        }
        // ip_hash chỉ dùng cho chống spam: bỏ sau 30 ngày.
        $wpdb->query($wpdb->prepare("UPDATE $c SET ip_hash=NULL WHERE ip_hash IS NOT NULL AND created_at < %s", gmdate('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS)));
    }

    public static function delete_convs(array $ids): int {
        global $wpdb;
        if (!$ids) {
            return 0;
        }
        $in = implode(',', array_map('intval', $ids));
        $wpdb->query('DELETE FROM ' . self::t('messages') . " WHERE conv_id IN ($in)");
        $deleted = $wpdb->query('DELETE FROM ' . self::t('conversations') . " WHERE id IN ($in)");
        if ($deleted !== false) {
            foreach ($ids as $id) {
                KSKChat_Images::delete_conversation((int) $id);
            }
        }
        return (int) $deleted;
    }

    public static function convs_by_email(string $email): array {
        global $wpdb;
        $uid = 0;
        $u = get_user_by('email', $email);
        if ($u) {
            $uid = (int) $u->ID;
        }
        return $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . self::t('conversations') . ' WHERE email=%s OR (user_id=%d AND user_id>0)', $email, $uid));
    }
}
