<?php
defined('ABSPATH') || exit;

/**
 * REST /wp-json/ksk-chat/v1/*
 * Khách: định danh bằng cookie HttpOnly `ksk_chat` (token ngẫu nhiên; DB chỉ lưu hash). Mọi POST phải cùng Origin với site
 * (chặn CSRF/CORS: WP mặc định cho mọi origin gửi kèm cookie) + header X-KSK-Chat.
 * Agent: user có quyền `ksk_chat_agent` (hoặc manage_woocommerce) + nonce wp_rest chuẩn.
 */
final class KSKChat_Rest {
    const NS = 'ksk-chat/v1';
    const COOKIE = 'ksk_chat';
    const MAX_LEN = 1000;

    public static function init(): void {
        add_action('rest_api_init', [__CLASS__, 'routes']);
        // Không để WP trả CORS cho namespace này; không cache.
        add_filter('rest_pre_serve_request', [__CLASS__, 'serve_image'], 10, 4);
        add_filter('rest_post_dispatch', [__CLASS__, 'headers'], 10, 3);
    }

    public static function headers($res, $server, $req) {
        if (strpos($req->get_route(), '/' . self::NS) === 0 && $res instanceof WP_REST_Response) {
            $res->header('Cache-Control', 'no-store, max-age=0');
            $res->header('X-Robots-Tag', 'noindex');
        }
        return $res;
    }

    public static function routes(): void {
        $pub = ['permission_callback' => [__CLASS__, 'same_origin']];
        $agent = ['permission_callback' => [__CLASS__, 'is_agent']];
        register_rest_route(self::NS, '/order/request', ['methods' => 'POST', 'callback' => ['KSKChat_Order_Lookup', 'request']] + $pub);
        register_rest_route(self::NS, '/order/verify', ['methods' => 'POST', 'callback' => ['KSKChat_Order_Lookup', 'verify']] + $pub);
        register_rest_route(self::NS, '/image/(?P<conv>\d+)/(?P<image>[a-f0-9]{32})', [
            'methods' => 'GET',
            'permission_callback' => [__CLASS__, 'image_access'],
            'callback' => [__CLASS__, 'image'],
        ]);
        register_rest_route(self::NS, '/session', ['methods' => 'POST', 'callback' => [__CLASS__, 'session']] + $pub);
        register_rest_route(self::NS, '/send', ['methods' => 'POST', 'callback' => [__CLASS__, 'send']] + $pub);
        register_rest_route(self::NS, '/messages', ['methods' => 'GET', 'callback' => [__CLASS__, 'messages']] + $pub);
        register_rest_route(self::NS, '/offline', ['methods' => 'POST', 'callback' => [__CLASS__, 'offline']] + $pub);
        register_rest_route(self::NS, '/event', ['methods' => 'POST', 'callback' => [__CLASS__, 'event']] + $pub);
        register_rest_route(self::NS, '/agent/convs', ['methods' => 'GET', 'callback' => [__CLASS__, 'a_convs']] + $agent);
        register_rest_route(self::NS, '/agent/conv/(?P<id>\d+)', ['methods' => 'GET', 'callback' => [__CLASS__, 'a_conv']] + $agent);
        register_rest_route(self::NS, '/agent/conv/(?P<id>\d+)/send', ['methods' => 'POST', 'callback' => [__CLASS__, 'a_send']] + $agent);
        register_rest_route(self::NS, '/agent/conv/(?P<id>\d+)/status', ['methods' => 'POST', 'callback' => [__CLASS__, 'a_status']] + $agent);
        register_rest_route(self::NS, '/agent/products', ['methods' => 'GET', 'callback' => [__CLASS__, 'a_products']] + $agent);
        register_rest_route(self::NS, '/agent/coupons', ['methods' => 'GET', 'callback' => [__CLASS__, 'a_coupons']] + $agent);
    }

    /* ================= quyền ================= */

    public static function image_access(WP_REST_Request $r): bool {
        if (self::is_agent()) {
            return true;
        }
        if (!KSKChat_Settings::visitor_access(KSKChat_Settings::get('mode'))) {
            return false;
        }
        $conv = self::my_conv();
        return $conv && (int) $conv['id'] === (int) $r['conv'];
    }

    public static function image(WP_REST_Request $r) {
        $bytes = KSKChat_Images::read((int) $r['conv'], $r['image']);
        return $bytes === false ? new WP_Error('kskchat_image_missing', 'Image not found.', ['status' => 404])
            : new WP_REST_Response($bytes, 200, ['Content-Type' => 'image/jpeg', 'X-Content-Type-Options' => 'nosniff']);
    }

    public static function serve_image($served, $result, $r, $server): bool {
        if (!$served && str_starts_with($r->get_route(), '/' . self::NS . '/image/')
            && $result->get_status() === 200 && ($result->get_headers()['Content-Type'] ?? '') === 'image/jpeg') {
            echo $result->get_data();
            return true;
        }
        return $served;
    }

    private static function add_message(WP_REST_Request $r, int $cid, string $sender, string $text, array $meta, ?string $alias = null) {
        $file = $r->get_file_params()['image'] ?? null;
        if ($file !== null) {
            $image = KSKChat_Images::save($cid, $file);
            if (is_wp_error($image)) {
                return $image;
            }
            $meta['image'] = $image;
        }
        $id = KSKChat_Store::add_msg($cid, $sender, $text === '' && isset($image) ? 'Photo attachment' : $text, $meta, $alias);
        if (!$id && isset($image)) {
            KSKChat_Images::remove($cid, $image);
        }
        return $id ?: self::save_error();
    }

    public static function same_origin(WP_REST_Request $r) {
        $mode = KSKChat_Settings::get('mode');
        if ($mode === 'off') {
            return new WP_Error('kskchat_off', 'Chat is unavailable.', ['status' => 503]);
        }
        if (!KSKChat_Settings::visitor_access($mode)) {
            return new WP_Error('kskchat_forbidden', 'Chat is unavailable.', ['status' => 403]);
        }
        if ($r->get_header('x_ksk_chat') !== '1') {
            return new WP_Error('kskchat_bad', 'Bad request.', ['status' => 400]);
        }
        $home = wp_parse_url(home_url(), PHP_URL_HOST);
        $origin = $r->get_header('origin') ?: $r->get_header('referer');
        if ($r->get_method() !== 'GET' || $origin) {
            $h = $origin ? wp_parse_url($origin, PHP_URL_HOST) : null;
            if (!$h || strcasecmp($h, $home) !== 0) {
                return new WP_Error('kskchat_origin', 'Bad origin.', ['status' => 403]);
            }
        }
        return true;
    }

    public static function is_agent(): bool {
        return current_user_can('ksk_chat_agent') || current_user_can('manage_woocommerce');
    }

    /* ================= khách ================= */

    private static function token(bool $create): ?string {
        $t = isset($_COOKIE[self::COOKIE]) ? preg_replace('/[^a-f0-9]/', '', (string) $_COOKIE[self::COOKIE]) : '';
        if (strlen($t) === 32) {
            return $t;
        }
        if (!$create) {
            return null;
        }
        $t = bin2hex(random_bytes(16));
        setcookie(self::COOKIE, $t, [
            'expires' => time() + 90 * DAY_IN_SECONDS, 'path' => '/', 'secure' => is_ssl(),
            'httponly' => true, 'samesite' => 'Lax',
        ]);
        $_COOKIE[self::COOKIE] = $t;
        return $t;
    }

    private static function vhash(string $t): string {
        return hash_hmac('sha256', $t, wp_salt('auth'));
    }

    private static function visitor_user_id(): int {
        return (int) wp_validate_auth_cookie('', 'logged_in');
    }

    private static function my_conv(): ?array {
        $t = self::token(false);
        return $t ? KSKChat_Store::find_open_by_visitor(self::vhash($t), self::visitor_user_id()) : null;
    }

    private static function clean(string $s, int $max = self::MAX_LEN): string {
        $s = wp_check_invalid_utf8($s);
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s);
        $s = trim(preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $s)));
        return mb_substr($s, 0, $max);
    }

    /** Tin khách dùng cho người đọc: chỉ text, không HTML (hiển thị bằng textContent/esc_html). */
    private static function out_msgs(array $rows, bool $for_visitor): array {
        $out = [];
        foreach ($rows as $m) {
            if ($for_visitor && $m['sender'] === 'event') {
                continue;
            }
            $meta = $m['meta'] ? json_decode($m['meta'], true) : null;
            $out[] = [
                'id' => (int) $m['id'], 'from' => $m['sender'],
                'name' => $m['sender'] === 'agent' ? ($m['agent_alias'] ?: KSKChat_Settings::get('agent_alias')) : null,
                'text' => $m['body'],
                'image' => isset($meta['image']) ? rest_url(self::NS . '/image/' . (int) $m['conv_id'] . '/' . $meta['image']) : null,
                'card' => $meta['card'] ?? null, 'coupon' => $meta['coupon'] ?? null,
                'src' => $meta['src'] ?? null, 'ctx' => $for_visitor ? null : ($meta['ctx'] ?? null),
                'at' => mysql2date('c', $m['created_at'] . ' +0000', false),
            ];
        }
        return $out;
    }

    private static function message_page(int $id, int $after, bool $visitor, int $limit = 100): array {
        $version = KSKChat_Signal::get($id);
        $rows = KSKChat_Store::msgs_after($id, $after, $limit + 1);
        $next = count($rows) > $limit ? (int) $rows[$limit - 1]['id'] : 0;
        return ['v' => $version, 'msgs' => self::out_msgs(array_slice($rows, 0, $limit), $visitor), 'next' => $next];
    }

    private static function save_error(): WP_Error {
        return new WP_Error('kskchat_save', 'Could not save the message. Please try again.', ['status' => 503]);
    }

    private static function ctx(WP_REST_Request $r): array {
        $page = esc_url_raw((string) $r->get_param('page'));
        if ($page && wp_parse_url($page, PHP_URL_HOST) !== wp_parse_url(home_url(), PHP_URL_HOST)) {
            $page = '';
        }
        $pid = absint($r->get_param('product_id'));
        $ctx = ['page' => mb_substr($page, 0, 500)];
        if ($pid && function_exists('wc_get_product') && ($p = wc_get_product($pid))) {
            $ctx['product'] = ['id' => $pid, 'name' => $p->get_name(), 'price' => $p->get_price(), 'url' => get_permalink($pid)];
        }
        $cart = $r->get_param('cart');
        if (is_array($cart) && !empty($cart['shared'])) { // chỉ khi khách bấm đồng ý chia sẻ giỏ hàng
            $ctx['cart'] = ['items' => absint($cart['items'] ?? 0), 'total' => sanitize_text_field((string) ($cart['total'] ?? ''))];
        }
        return $ctx;
    }

    public static function session(WP_REST_Request $r) {
        if (!KSKChat_Limit::hit('sess:' . KSKChat_Limit::ip_hash(), 60, HOUR_IN_SECONDS)) {
            return new WP_Error('kskchat_rate', 'Too many requests. Please try again later.', ['status' => 429]);
        }
        $t = self::token(true);
        $conv = KSKChat_Store::find_open_by_visitor(self::vhash($t), self::visitor_user_id());
        $s = KSKChat_Settings::all();
        $quick = array_map(static fn($q, $i) => ['i' => $i, 'q' => $q['q']], $s['quick'], array_keys($s['quick']));
        $uid = self::visitor_user_id(); // REST bỏ user khi không có nonce → tự đọc cookie đăng nhập
        return [
            'conv' => $conv ? (int) $conv['id'] : 0,
            'online' => KSKChat_Hours::is_online(),
            'hours' => KSKChat_Hours::label(),
            'alias' => $s['agent_alias'],
            'greeting' => $s['greeting'],
            'quick' => $quick,
            'needs_contact' => self::needs_contact($uid, $conv),
        ] + ($conv ? self::message_page((int) $conv['id'], 0, true) : ['v' => 0, 'msgs' => [], 'next' => 0]);
    }

    private static function guard_post(WP_REST_Request $r, string $tag) {
        if ((string) $r->get_param('hp') !== '') { // honeypot: bot điền ô ẩn
            return new WP_Error('kskchat_bad', 'Bad request.', ['status' => 400]);
        }
        $opened = (int) $r->get_param('t_open'); // ms từ lúc mở khung chat
        if ($opened > 0 && $opened < 2000) {
            return new WP_Error('kskchat_fast', 'Please wait a moment and try again.', ['status' => 429]);
        }
        $ip = KSKChat_Limit::ip_hash();
        $t = self::token(true);
        if (!KSKChat_Limit::gap("$tag:gap:$t", 2)
            || !KSKChat_Limit::hit("$tag:10m:$t", 30, 10 * MINUTE_IN_SECONDS)
            || !KSKChat_Limit::hit("$tag:ip:$ip", 60, 10 * MINUTE_IN_SECONDS)) {
            return new WP_Error('kskchat_rate', 'You are sending messages too fast. Please slow down.', ['status' => 429]);
        }
        return $t;
    }

    private static function needs_contact(int $uid, ?array $conv): bool {
        return !$uid && (!$conv || empty($conv['name']) || (empty($conv['email']) && empty($conv['whatsapp'])));
    }

    private static function guest_contact(WP_REST_Request $r) {
        $name = $r->get_param('name');
        $email = $r->get_param('email');
        $phone = $r->get_param('whatsapp');
        $name = is_string($name) ? self::clean($name, 100) : '';
        $email = is_string($email) && strlen(trim($email)) <= 190 && is_email(trim($email)) ? trim($email) : null;
        $phone = is_string($phone) && strlen($phone) <= 40 ? preg_replace('/[ ().-]/', '', trim($phone)) : '';
        $phone = preg_match('/^\+[1-9][0-9]{6,14}$/D', $phone) ? $phone : null;
        if ($name === '' || (!$email && !$phone)) {
            return new WP_Error('kskchat_contact', 'Enter your name and a valid email or WhatsApp number with country code.', ['status' => 400]);
        }
        return ['name' => $name] + array_filter(['email' => $email, 'whatsapp' => $phone]);
    }

    public static function send(WP_REST_Request $r) {
        $t = self::guard_post($r, 'send');
        if (is_wp_error($t)) {
            return $t;
        }
        $s = KSKChat_Settings::all();
        $qi = $r->get_param('quick');
        $quick = ($qi !== null && $qi !== '' && isset($s['quick'][(int) $qi])) ? $s['quick'][(int) $qi] : null;
        $body = $quick ? $quick['q'] : self::clean((string) $r->get_param('text'));
        if ($body === '' && empty($r->get_file_params()['image'])) {
            return new WP_Error('kskchat_empty', 'Message is empty.', ['status' => 400]);
        }
        if (preg_match_all('~https?://~i', $body) > 1) {
            return new WP_Error('kskchat_links', 'Please send at most one link per message.', ['status' => 400]);
        }
        $vh = self::vhash($t);
        $uid = self::visitor_user_id();
        $conv = KSKChat_Store::find_open_by_visitor($vh, $uid);
        $details = self::needs_contact($uid, $conv) ? self::guest_contact($r) : [];
        if (is_wp_error($details)) {
            return $details;
        }
        if ($conv && $details) {
            KSKChat_Store::update_conv((int) $conv['id'], $details);
        }
        $ctx = self::ctx($r);
        if (!$conv) {
            $ip = KSKChat_Limit::ip_hash();
            if (!KSKChat_Limit::hit("newconv:$ip", 3, HOUR_IN_SECONDS)) {
                return new WP_Error('kskchat_rate', 'Too many new chats. Please try again later.', ['status' => 429]);
            }
            $email = $uid ? (get_userdata($uid)->user_email ?? null) : null;
            $id = KSKChat_Store::create_conv([
                'visitor_hash' => $vh, 'user_id' => $uid ?: null,
                'first_url' => $ctx['page'] ?? null, 'product_id' => $ctx['product']['id'] ?? null,
                'ip_hash' => $ip, 'consent_at' => KSKChat_Store::now(),
            ] + $details + ['email' => $email]);
            $conv = KSKChat_Store::get_conv($id);
        }
        if (!$conv) {
            return self::save_error();
        }
        $cid = (int) $conv['id'];
        $mid = self::add_message($r, $cid, 'visitor', $body, ['ctx' => $ctx]);
        if (is_wp_error($mid)) {
            return $mid;
        }
        if ($quick) { // trả lời mẫu NGUYÊN VĂN theo trang chính sách, kèm link nguồn
            $meta = !empty($quick['src']) ? ['src' => home_url($quick['src'])] : [];
            KSKChat_Store::add_msg($cid, 'bot', $quick['a'], $meta, $s['agent_alias']);
        }
        return [
            'conv' => $cid, 'id' => $mid,
        ] + self::message_page($cid, absint($r->get_param('after')), true);
    }

    public static function messages(WP_REST_Request $r) {
        $conv = self::my_conv();
        if (!$conv) {
            return ['conv' => 0, 'msgs' => [], 'v' => 0];
        }
        $cid = (int) $conv['id'];
        $version = KSKChat_Signal::get($cid);
        $seen = $r->get_param('version');
        if (is_scalar($seen) && ctype_digit((string) $seen) && (int) $seen === $version) {
            return ['conv' => $cid, 'v' => $version, 'msgs' => []];
        }
        return ['conv' => $cid, 'closed' => $conv['status'] === 'closed']
            + self::message_page($cid, absint($r->get_param('after')), true);
    }

    public static function offline(WP_REST_Request $r) {
        $t = self::guard_post($r, 'off');
        if (is_wp_error($t)) {
            return $t;
        }
        $text = self::clean((string) $r->get_param('text'));
        if ($text === '' && empty($r->get_file_params()['image'])) {
            return new WP_Error('kskchat_form', 'Please enter a message.', ['status' => 400]);
        }
        if (!KSKChat_Limit::hit('offline:' . KSKChat_Limit::ip_hash(), 3, HOUR_IN_SECONDS)) {
            return new WP_Error('kskchat_rate', 'Too many messages. Please try again later.', ['status' => 429]);
        }
        $vh = self::vhash($t);
        $uid = self::visitor_user_id();
        $conv = KSKChat_Store::find_open_by_visitor($vh, $uid);
        $details = self::needs_contact($uid, $conv) ? self::guest_contact($r) : [];
        if (is_wp_error($details)) {
            return $details;
        }
        if ($conv && $details) {
            KSKChat_Store::update_conv((int) $conv['id'], $details);
        }
        $ctx = self::ctx($r);
        $cid = $conv ? (int) $conv['id'] : KSKChat_Store::create_conv([
            'visitor_hash' => $vh, 'user_id' => $uid ?: null,
            'channel' => 'offline_form', 'first_url' => $ctx['page'] ?? null, 'product_id' => $ctx['product']['id'] ?? null,
            'ip_hash' => KSKChat_Limit::ip_hash(), 'consent_at' => KSKChat_Store::now(),
        ] + $details + ($uid ? ['email' => (get_userdata($uid)->user_email ?? null)] : []));
        if (!$cid) {
            return self::save_error();
        }
        $mid = self::add_message($r, $cid, 'visitor', $text, ['ctx' => $ctx, 'offline' => true]);
        if (is_wp_error($mid)) {
            return $mid;
        }
        // Email xác nhận cho khách (không lặp lại nội dung để tránh bị lợi dụng gửi spam).
        $email = $details['email'] ?? $conv['email'] ?? ($uid ? (get_userdata($uid)->user_email ?? '') : '');
        if ($email) {
            $alias = KSKChat_Settings::get('agent_alias');
            wp_mail($email, 'We received your message — ' . $alias,
                "Hi,\n\nThanks for reaching out. We received your message and will reply to this email as soon as we can.\n\n{$alias}\n" . home_url('/'));
        }
        return ['ok' => true, 'conv' => $cid, 'id' => $mid]
            + self::message_page($cid, absint($r->get_param('after')), true);
    }

    public static function event(WP_REST_Request $r) {
        $conv = self::my_conv();
        if (!$conv || !KSKChat_Limit::hit('ev:' . $conv['id'], 30, 10 * MINUTE_IN_SECONDS)) {
            return ['ok' => false];
        }
        $ctx = self::ctx($r);
        if (!empty($ctx['page'])) {
            KSKChat_Store::add_msg((int) $conv['id'], 'event', 'Viewing: ' . ($ctx['product']['name'] ?? $ctx['page']), ['ctx' => $ctx]);
        }
        return ['ok' => true];
    }

    /* ================= agent ================= */

    public static function a_convs(WP_REST_Request $r) {
        $version = KSKChat_Signal::get(0);
        $st = in_array($r->get_param('status'), ['open', 'pending', 'closed', 'all'], true) ? $r->get_param('status') : 'open';
        $rows = KSKChat_Store::list_convs($st, 100);
        global $wpdb;
        $out = [];
        foreach ($rows as $c) {
            $last = $wpdb->get_row($wpdb->prepare('SELECT sender, body FROM ' . KSKChat_Store::t('messages') . " WHERE conv_id=%d AND sender<>'event' ORDER BY id DESC LIMIT 1", $c['id']), ARRAY_A);
            $out[] = [
                'id' => (int) $c['id'], 'status' => $c['status'], 'channel' => $c['channel'], 'email' => $c['email'],
                'name' => $c['name'], 'unread' => (int) $c['unread_agent'], 'last_at' => mysql2date('c', $c['last_msg_at'] . ' +0000', false),
                'last' => $last ? mb_substr($last['body'], 0, 80) : '', 'last_from' => $last['sender'] ?? '',
            ];
        }
        $unread = (int) $wpdb->get_var('SELECT COALESCE(SUM(unread_agent),0) FROM ' . KSKChat_Store::t('conversations') . " WHERE status<>'closed'");
        return ['convs' => $out, 'unread' => $unread, 'v' => $version, 'sig' => KSKChat_Signal::agent_sig()];
    }

    public static function a_conv(WP_REST_Request $r) {
        $c = KSKChat_Store::get_conv((int) $r['id']);
        if (!$c) {
            return new WP_Error('kskchat_404', 'Not found', ['status' => 404]);
        }
        KSKChat_Store::mark_read_by_agent((int) $c['id']);
        $orders = [];
        if (function_exists('wc_get_orders') && ($c['user_id'] || $c['email'])) {
            $q = ['limit' => 3, 'orderby' => 'date', 'order' => 'DESC'];
            $q += $c['user_id'] ? ['customer_id' => (int) $c['user_id']] : ['billing_email' => $c['email']];
            foreach (wc_get_orders($q) as $o) {
                $orders[] = ['id' => $o->get_id(), 'number' => $o->get_order_number(), 'status' => wc_get_order_status_name($o->get_status()),
                    'total' => html_entity_decode(wp_strip_all_tags(wc_price($o->get_total()))), 'date' => $o->get_date_created() ? $o->get_date_created()->date('Y-m-d') : '',
                    'url' => $o->get_edit_order_url()];
            }
        }
        return [
            'conv' => ['id' => (int) $c['id'], 'status' => $c['status'], 'email' => $c['email'], 'name' => $c['name'], 'whatsapp' => $c['whatsapp'],
                'first_url' => $c['first_url'], 'channel' => $c['channel'], 'user_id' => (int) $c['user_id'],
                'created' => mysql2date('c', $c['created_at'] . ' +0000', false)],
            'orders' => $orders, 'sig' => KSKChat_Signal::conv_sig((int) $c['id']),
        ] + self::message_page((int) $c['id'], absint($r->get_param('after')), false, 300);
    }

    public static function a_send(WP_REST_Request $r) {
        $cid = (int) $r['id'];
        $c = KSKChat_Store::get_conv($cid);
        if (!$c) {
            return new WP_Error('kskchat_404', 'Not found', ['status' => 404]);
        }
        $meta = [];
        $text = self::clean((string) $r->get_param('text'), 2000);
        $pid = absint($r->get_param('product_id'));
        if ($pid && function_exists('wc_get_product') && ($p = wc_get_product($pid)) && $p->get_status() === 'publish') {
            $img = wp_get_attachment_image_url($p->get_image_id(), 'woocommerce_thumbnail');
            $meta['card'] = ['id' => $pid, 'name' => $p->get_name(), 'url' => get_permalink($pid), 'img' => $img ?: '',
                'price' => html_entity_decode(wp_strip_all_tags(wc_price($p->get_price())))];
        }
        $code = sanitize_text_field((string) $r->get_param('coupon'));
        if ($code !== '') { // CHỈ mã đã có trong WooCommerce, còn hiệu lực — không tạo mã từ chat
            $ok = self::valid_coupon($code);
            if (!$ok) {
                return new WP_Error('kskchat_coupon', 'Coupon does not exist or has expired.', ['status' => 400]);
            }
            $meta['coupon'] = $ok;
        }
        if ($text === '' && !$meta && empty($r->get_file_params()['image'])) {
            return new WP_Error('kskchat_empty', 'Empty', ['status' => 400]);
        }
        $alias = KSKChat_Settings::get('agent_alias');
        $id = self::add_message($r, $cid, 'agent', $text, $meta, $alias);
        if (is_wp_error($id)) {
            return $id;
        }
        if ($c['status'] === 'closed') {
            KSKChat_Store::update_conv($cid, ['status' => 'open', 'closed_at' => null]);
        }
        do_action('kskchat_agent_sent', $cid, get_current_user_id(), $meta);
        return ['ok' => true, 'id' => $id];
    }

    public static function valid_coupon(string $code): ?array {
        if (!class_exists('WC_Coupon')) {
            return null;
        }
        $id = wc_get_coupon_id_by_code($code);
        if (!$id || get_post_status($id) !== 'publish') {
            return null;
        }
        $cp = new WC_Coupon($id);
        $exp = $cp->get_date_expires();
        if ($exp && $exp->getTimestamp() < time()) {
            return null;
        }
        $lim = $cp->get_usage_limit();
        if ($lim && $cp->get_usage_count() >= $lim) {
            return null;
        }
        return ['code' => $cp->get_code(), 'expires' => $exp ? $exp->date('Y-m-d') : null];
    }

    public static function a_status(WP_REST_Request $r) {
        $st = (string) $r->get_param('status');
        if (!in_array($st, ['open', 'pending', 'closed'], true)) {
            return new WP_Error('kskchat_bad', 'Bad status', ['status' => 400]);
        }
        KSKChat_Store::update_conv((int) $r['id'], ['status' => $st, 'closed_at' => $st === 'closed' ? KSKChat_Store::now() : null]);
        KSKChat_Signal::bump((int) $r['id']);
        KSKChat_Signal::bump(0);
        return ['ok' => true];
    }

    public static function a_products(WP_REST_Request $r) {
        if (!function_exists('wc_get_products')) {
            return [];
        }
        $q = sanitize_text_field((string) $r->get_param('search'));
        $ps = wc_get_products(['status' => 'publish', 'limit' => 10, 's' => $q, 'orderby' => 'date', 'order' => 'DESC']);
        return array_map(static fn($p) => ['id' => $p->get_id(), 'name' => $p->get_name(),
            'price' => html_entity_decode(wp_strip_all_tags(wc_price($p->get_price()))), 'url' => get_permalink($p->get_id())], $ps);
    }

    public static function a_coupons() {
        $ids = get_posts(['post_type' => 'shop_coupon', 'post_status' => 'publish', 'numberposts' => 50, 'fields' => 'ids']);
        $out = [];
        foreach ($ids as $id) {
            $code = get_the_title($id);
            if ($v = self::valid_coupon($code)) {
                $out[] = $v;
            }
        }
        return $out;
    }
}
