<?php
defined('ABSPATH') || exit;

/** Trang quản trị: Hộp thư (inbox) + Cài đặt + email báo tin chưa đọc. */
final class KSKChat_Admin {

    public static function init(): void {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_post_kskchat_save', [__CLASS__, 'save']);
        add_action('admin_post_kskchat_save_telegram', [__CLASS__, 'save_telegram']);
        add_action('admin_post_kskchat_webhook', [__CLASS__, 'webhook']);
        add_action('admin_post_kskchat_test_telegram', [__CLASS__, 'test_telegram']);
        add_action('kskchat_message_added', [__CLASS__, 'schedule_notify'], 20, 3);
        add_action('kskchat_notify', [__CLASS__, 'notify']);
        add_action('admin_bar_menu', [__CLASS__, 'bar'], 90);
    }

    private static function cap(): string {
        return current_user_can('ksk_chat_agent') ? 'ksk_chat_agent' : 'manage_woocommerce';
    }

    public static function menu(): void {
        $h = add_menu_page('KSK Chat', 'KSK Chat', self::cap(), 'ksk-chat', [__CLASS__, 'inbox'], KSKCHAT_URL . 'assets/icon-20.png', 56);
        add_submenu_page('ksk-chat', 'Inbox', 'Inbox', self::cap(), 'ksk-chat', [__CLASS__, 'inbox']);
        $settings = add_submenu_page('ksk-chat', 'KSK Chat settings', 'Settings', 'manage_options', 'ksk-chat-settings', [__CLASS__, 'settings']);
        add_action('admin_enqueue_scripts', static function ($page) use ($h, $settings) {
            if ($page === $h) {
                wp_enqueue_style('kskchat-admin', KSKCHAT_URL . 'assets/admin.css', [], KSKCHAT_VER);
                self::assets();
            }
            if ($page === $settings) {
                wp_enqueue_style('kskchat-settings', KSKCHAT_URL . 'assets/settings.css', [], KSKCHAT_VER);
                wp_enqueue_script('kskchat-settings', KSKCHAT_URL . 'assets/settings.js', [], KSKCHAT_VER, true);
            }
        });
    }

    public static function assets(): void {
        wp_enqueue_script('kskchat-admin', KSKCHAT_URL . 'assets/admin.js', [], KSKCHAT_VER, true);
        wp_localize_script('kskchat-admin', 'KSKCA', [
            'rest' => esc_url_raw(rest_url(KSKChat_Rest::NS)), 'nonce' => wp_create_nonce('wp_rest'),
            'poll' => KSKCHAT_URL . 'poll.php', 'open' => absint($_GET['conv'] ?? 0),
            'online' => KSKChat_Hours::is_online(), 'hours' => KSKChat_Hours::label(),
            'mode' => KSKChat_Settings::get('mode'),
        ]);
    }

    public static function inbox(): void {
        echo '<div class="wrap kskca-wrap"><h1>KSK Chat inbox</h1><div id="kskca-app">Loading…</div></div>';
    }

    /** Số tin chưa đọc trên thanh admin (chỉ đọc DB lúc tải trang admin, không poll). */
    public static function bar($bar): void {
        if (!is_admin() || !current_user_can(self::cap())) {
            return;
        }
        global $wpdb;
        $n = (int) $wpdb->get_var('SELECT COALESCE(SUM(unread_agent),0) FROM ' . KSKChat_Store::t('conversations') . " WHERE status<>'closed'");
        $bar->add_node(['id' => 'kskchat', 'title' => 'Chat' . ($n ? " ($n)" : ''), 'href' => admin_url('admin.php?page=ksk-chat')]);
    }

    /* ---------------- cài đặt ---------------- */

    public static function settings(): void {
        if (!current_user_can('manage_options')) {
            return;
        }
        $s = KSKChat_Settings::all();
        $msg = isset($_GET['kskmsg']) && is_string($_GET['kskmsg']) ? sanitize_text_field(wp_unslash($_GET['kskmsg'])) : '';
        $error = isset($_GET['kskerror']);
        require KSKCHAT_DIR . 'includes/admin-settings.php';
    }

    private static function quick_fields(string $index, array $quick): void {
        ?>
        <details class="ksks-quick-item">
            <summary><span data-quick-title><?php echo esc_html($quick['q'] ?? 'New question'); ?></span></summary>
            <div class="ksks-quick-fields">
                <label class="ksks-field">Question
                    <input type="text" name="quick_items[<?php echo esc_attr($index); ?>][q]" data-quick-field="q" value="<?php echo esc_attr($quick['q'] ?? ''); ?>" required>
                </label>
                <label class="ksks-field">Answer
                    <textarea name="quick_items[<?php echo esc_attr($index); ?>][a]" data-quick-field="a" rows="3" required><?php echo esc_textarea($quick['a'] ?? ''); ?></textarea>
                </label>
                <label class="ksks-field">Policy link <small>(optional)</small>
                    <input type="text" name="quick_items[<?php echo esc_attr($index); ?>][src]" data-quick-field="src" placeholder="/shipping-delivery/" value="<?php echo esc_attr($quick['src'] ?? ''); ?>">
                </label>
                <div class="ksks-quick-tools" hidden>
                    <button type="button" class="ksks-button" data-quick-action="up">Move up</button>
                    <button type="button" class="ksks-button" data-quick-action="down">Move down</button>
                    <button type="button" class="ksks-button ksks-remove" data-quick-action="remove">Remove question</button>
                </div>
            </div>
        </details>
        <?php
    }

    private static function settings_response(string $message, string $field = ''): void {
        if (!empty($_POST['ksk_async'])) {
            if ($field !== '') {
                wp_send_json_error(['message' => $message, 'field' => $field], 422);
            }
            wp_send_json_success([
                'message' => $message, 'mode' => KSKChat_Settings::get('mode'),
                'online' => KSKChat_Hours::is_online(),
            ]);
        }
        $args = ['page' => 'ksk-chat-settings', 'kskmsg' => rawurlencode($message)];
        if ($field !== '') {
            $args['kskerror'] = '1';
        }
        wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
        exit;
    }

    public static function save(): void {
        if (!current_user_can('manage_options') || !check_admin_referer('kskchat_save')) {
            wp_die('Permission denied.');
        }
        $p = wp_unslash($_POST);
        $saved = KSKChat_Settings::all();
        $mode = $p['mode'] ?? '';
        if (!in_array($mode, ['off', 'hidden', 'on'], true)) {
            self::settings_response('Choose a widget visibility option.', 'mode');
        }
        $timezone = sanitize_text_field($p['timezone'] ?? '');
        if (!in_array($timezone, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true) && $timezone !== 'UTC') {
            self::settings_response('Choose a valid time zone, such as America/Chicago.', 'timezone');
        }
        $hours = [];
        $day_names = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        foreach ($day_names as $day => $label) {
            $start = sanitize_text_field($p['hours'][$day][0] ?? '');
            $end = sanitize_text_field($p['hours'][$day][1] ?? '');
            $hours[$day] = null;
            if ($start === '' && $end === '') {
                continue;
            }
            $time = '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/';
            if (!preg_match($time, $start) || !preg_match($time, $end) || $start >= $end) {
                self::settings_response($label . ' requires valid start and end times on the same day.', "hours[$day][0]");
            }
            $hours[$day] = [$start, $end];
        }
        $quick_rows = $saved['quick'];
        if (!empty($p['quick_editor'])) {
            $quick_rows = $p['quick_items'] ?? [];
        } elseif (isset($p['quick']) && is_string($p['quick'])) {
            $quick_rows = json_decode($p['quick'], true);
        }
        if (!is_array($quick_rows)) {
            self::settings_response('Invalid quick question list.', 'quick_editor');
        }
        $quick = [];
        foreach ($quick_rows as $id => $row) {
            $q = sanitize_text_field($row['q'] ?? '');
            $a = sanitize_textarea_field($row['a'] ?? '');
            $source = sanitize_text_field($row['src'] ?? '');
            if ($q === '' || $a === '') {
                self::settings_response('Enter both a question and an answer.', "quick_items[$id][" . ($q === '' ? 'q' : 'a') . ']');
            }
            if ($source !== '' && !preg_match('~^/(?!/)[^\\\\\s]*$~', $source)) {
                self::settings_response('The source path must start with a single slash, such as /shipping-delivery/.', "quick_items[$id][src]");
            }
            $quick[] = ['q' => $q, 'a' => $a, 'src' => $source];
        }
        $email = sanitize_text_field($p['notify_email'] ?? '');
        if ($email !== '' && !is_email($email)) {
            self::settings_response('Enter a valid notification email address.', 'notify_email');
        }
        $numbers = [];
        foreach (['retention_anon_days' => 7, 'retention_known_days' => 30, 'notify_email_after_min' => 0] as $field => $min) {
            $value = filter_var($p[$field] ?? $saved[$field], FILTER_VALIDATE_INT, ['options' => ['min_range' => $min]]);
            if ($value === false) {
                self::settings_response('Enter an integer of ' . $min . ' or higher.', $field);
            }
            $numbers[$field] = $value;
        }
        $paths = static function ($value): array {
            $parts = preg_split('/[\r\n,]+/', is_string($value) ? $value : '');
            return array_values(array_unique(array_filter(array_map(static function ($part) {
                $path = trim(sanitize_text_field($part), '/ ');
                return $path === '' ? '' : '/' . $path;
            }, $parts))));
        };
        $saved_appearance = KSKChat_Appearance::clean($saved['appearance'] ?? []);
        $appearance = KSKChat_Appearance::clean($p['appearance'] ?? [], $saved_appearance);
        KSKChat_Settings::update([
            'mode' => $mode, 'timezone' => $timezone, 'hours' => $hours,
            'force_offline' => !empty($p['force_offline']), 'preload_idle' => !empty($p['preload_idle']),
            'delete_on_uninstall' => !empty($p['delete_on_uninstall']),
            'exclude_paths' => $paths($p['exclude_paths'] ?? ''), 'static_only_paths' => $paths($p['static_only_paths'] ?? ''),
            'agent_alias' => sanitize_text_field($p['agent_alias'] ?? '') ?: KSKChat_Settings::defaults()['agent_alias'],
            'greeting' => sanitize_textarea_field($p['greeting'] ?? ''),
            'quick' => $quick, 'quick_verified' => sanitize_text_field($p['quick_verified'] ?? ''),
            'notify_email' => $email,
            'appearance' => $appearance,
        ] + $numbers);
        $mode_changed = $mode !== $saved['mode'];
        $appearance_changed = $appearance !== $saved_appearance;
        self::settings_response($mode_changed || $appearance_changed ? 'Settings saved. If you use page caching, clear the page cache.' : 'Settings saved.');
    }

    public static function save_telegram(): void {
        if (!current_user_can('manage_options') || !check_admin_referer('kskchat_save_telegram', isset($_POST['_kskchat_add_users_nonce']) ? '_kskchat_add_users_nonce' : '_kskchat_telegram_nonce')) {
            wp_die('Permission denied.');
        }
        $input = wp_unslash($_POST['telegram'] ?? []);
        $result = KSKChat_Telegram_Config::save(is_array($input) ? $input : []);
        if (!is_wp_error($result)) {
            delete_option(KSKChat_Telegram::LAST_ERROR);
        }
        self::telegram_response(is_wp_error($result) ? $result->get_error_message()
            : (isset($input['add_admins']) ? 'Allowed user IDs updated.' : 'Telegram settings saved. Register the webhook after setting up or changing bot credentials.'), is_wp_error($result));
    }

    public static function webhook(): void {
        if (!current_user_can('manage_options') || !check_admin_referer('kskchat_webhook')) {
            wp_die('Permission denied.');
        }
        $message = KSKChat_Telegram::set_webhook();
        self::telegram_response($message, $message !== 'Webhook registered.');
    }

    public static function test_telegram(): void {
        if (!current_user_can('manage_options') || !check_admin_referer('kskchat_test_telegram', '_kskchat_test_telegram_nonce')) {
            wp_die('Permission denied.');
        }
        $result = KSKChat_Telegram::test_delivery();
        self::telegram_response(is_wp_error($result) ? $result->get_error_message()
            : 'Telegram confirmed delivery. Open the “KSK Chat · Delivery test” topic in your group.', is_wp_error($result));
    }

    private static function telegram_response(string $message, bool $error): void {
        $args = ['page' => 'ksk-chat-settings', 'kskmsg' => rawurlencode($message)];
        if ($error) {
            $args['kskerror'] = '1';
        }
        wp_safe_redirect(add_query_arg($args, admin_url('admin.php')) . '#ksks-integrations');
        exit;
    }

    /* ---------------- email báo tin chưa đọc ---------------- */

    public static function schedule_notify(int $mid, int $conv, string $sender): void {
        $min = (int) KSKChat_Settings::get('notify_email_after_min');
        if ($sender !== 'visitor' || $min <= 0 || wp_next_scheduled('kskchat_notify', [$conv])) {
            return;
        }
        wp_schedule_single_event(time() + $min * 60, 'kskchat_notify', [$conv]);
    }

    public static function notify(int $conv): void {
        $c = KSKChat_Store::get_conv($conv);
        $to = KSKChat_Settings::get('notify_email');
        if (!$c || (int) $c['unread_agent'] === 0 || !is_email($to)) {
            return;
        }
        $rows = KSKChat_Store::msgs_after($conv, 0, 200);
        $last = '';
        foreach (array_reverse($rows) as $m) {
            if ($m['sender'] === 'visitor') {
                $last = $m['body'];
                break;
            }
        }
        wp_mail($to, "[KSK Chat] Unread message #$conv", "Visitor: " . ($c['email'] ?: 'Guest') . "\nTin: " . mb_substr($last, 0, 500)
            . "\n\nReply: " . admin_url('admin.php?page=ksk-chat&conv=' . $conv));
        KSKChat_Store::update_conv($conv, ['notified_at' => KSKChat_Store::now()]);
    }
}
