<?php
// Run with the bundled PHP against the disposable local WordPress installation.
if (PHP_SAPI !== 'cli') exit;
define('WP_HTTP_BLOCK_EXTERNAL', true);
define('DISABLE_WP_CRON', true);
$_SERVER['HTTP_HOST'] = '127.0.0.1:8088';
$_SERVER['REQUEST_URI'] = '/';
require __DIR__ . '/site/wp-load.php';
global $wpdb;
function check_access($ok, $label) {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}
function identity($id) {
    wp_set_current_user($id);
    if ($id) $_COOKIE[LOGGED_IN_COOKIE] = wp_generate_auth_cookie($id, time() + 3600, 'logged_in');
    else unset($_COOKIE[LOGGED_IN_COOKIE]);
}
$wpdb->query('START TRANSACTION');
try {
    $admin = get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0];
    $other = wp_insert_user(['user_login'=>'ksk_test_' . bin2hex(random_bytes(6)), 'user_pass'=>wp_generate_password(), 'role'=>'subscriber']);
    check_access(!is_wp_error($other), 'test account fixture');
    $req = new WP_REST_Request('POST', '/ksk-chat/v1/session');
    $req->set_header('X-KSK-Chat','1');
    $req->set_header('Origin',home_url());
    KSKChat_Settings::update(['mode'=>'hidden']);
    $_GET['kskchat']='test';
    foreach ([0, $other, $admin] as $id) {
        identity($id);
        $allowed = (int)$id === (int)$admin;
        check_access(KSKChat_Front::visible() === $allowed && (KSKChat_Rest::same_origin($req) === true) === $allowed, "hidden widget and API for user $id");
    }
    KSKChat_Settings::update(['mode'=>'on']);
    identity(0);
    check_access(KSKChat_Front::visible() && KSKChat_Rest::same_origin($req) === true, 'public guest widget and API');
    $token = bin2hex(random_bytes(16));
    $_COOKIE[KSKChat_Rest::COOKIE] = $token;
    $hash = hash_hmac('sha256', $token, wp_salt('auth'));
    $create = static fn($uid) => KSKChat_Store::create_conv(['visitor_hash'=>$hash,'user_id'=>$uid,'ip_hash'=>str_repeat('0',64)]);
    remove_all_actions('kskchat_message_added');
    add_filter('pre_wp_mail', '__return_true');
    $guest = $create(null);
    $owner = $create($admin);
    check_access($guest && $owner, 'distinct conversation fixtures');
    foreach ([[$admin,$owner], [0,$guest], [$other,0], [$admin,$owner]] as [$uid,$expected]) {
        identity($uid);
        $session = KSKChat_Rest::session($req);
        $messages = KSKChat_Rest::messages($req);
        check_access((int)$session['conv'] === (int)$expected && (int)$messages['conv'] === (int)$expected, "session and messages after identity switch to $uid");
    }
    identity($other);
    $req->set_param('text','First message from the second account');
    $req->set_param('page',home_url('/'));
    $sent = KSKChat_Rest::send($req);
    check_access(!is_wp_error($sent) && $sent['conv'] !== $owner && (int)KSKChat_Store::get_conv($sent['conv'])['user_id'] === (int)$other, 'second account writes to its own conversation');
    identity(0);
    delete_transient('kskgap_' . substr(md5('send:gap:' . $token), 0, 20));
    $missing = KSKChat_Rest::send($req);
    check_access(is_wp_error($missing) && $missing->get_error_code() === 'kskchat_contact', 'guest send requires contact details');
    $req->set_param('name','Guest example');
    $req->set_param('whatsapp','+1 202 555 0123');
    $offline = KSKChat_Rest::offline($req);
    check_access(!is_wp_error($offline) && $offline['conv'] === $guest, 'signed-out offline form continues guest conversation');
    check_access(KSKChat_Store::get_conv($guest)['whatsapp'] === '+12025550123', 'offline WhatsApp number is normalized and saved');
    $req->set_param('version', (string)$offline['v']);
    $unchanged = KSKChat_Rest::messages($req);
    check_access($unchanged['conv'] === $guest && $unchanged['msgs'] === [], 'idle poll checks ownership and skips the message page');
    $_COOKIE[KSKChat_Rest::COOKIE] = bin2hex(random_bytes(16));
    $req->set_param('whatsapp','');
    $req->set_param('email','guest@example.test');
    $sent = KSKChat_Rest::send($req);
    check_access(!is_wp_error($sent) && KSKChat_Store::get_conv($sent['conv'])['email'] === 'guest@example.test', 'new guest can start chat with email');
    $before = KSKChat_Store::msgs_after($owner, 0, 100);
    KSKChat_Rest::event($req);
    check_access($before === KSKChat_Store::msgs_after($owner, 0, 100), 'guest activity leaves account history unchanged');
} finally {
    $wpdb->query('ROLLBACK');

}
