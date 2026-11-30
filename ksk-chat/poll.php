<?php
/**
 * KSK Chat — poll siêu nhẹ. KHÔNG nạp WordPress.
 * GET poll.php?c=<conv_id>&s=<chữ ký>&v=<phiên bản khách đang có>
 *   → 204 nếu chưa có gì mới; 200 {"v":N} nếu có (khi đó widget mới gọi REST /messages).
 * c=0 là inbox chung của agent (chữ ký theo ngày).
 */
define('KSKCHAT_POLL', true); // cho phép include config.php (có guard)
header('Cache-Control: no-store, max-age=0');
header('X-Robots-Tag: noindex');
header('Content-Type: application/json');

function kskp_out(int $code, string $body = ''): void {
    http_response_code($code);
    if ($body !== '') {
        echo $body;
    }
    exit;
}

// Thư mục cấu hình có tên ngẫu nhiên: uploads/ksk-chat-<32 hex>/config.php
$cands = [];
foreach ([dirname(__DIR__, 2) . '/uploads', (isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') : '') . '/wp-content/uploads'] as $up) {
    foreach (glob($up . '/ksk-chat-*/config.php') ?: [] as $f) {
        $cands[] = $f;
    }
}
$cfg = null;
foreach ($cands as $f) {
    if (is_file($f)) {
        $cfg = include $f;
        break;
    }
}
if (!is_array($cfg) || empty($cfg['secret'])) {
    kskp_out(503);
}

$c = isset($_GET['c']) ? (int) $_GET['c'] : -1;
$s = isset($_GET['s']) ? (string) $_GET['s'] : '';
$v = isset($_GET['v']) ? (int) $_GET['v'] : 0;
if ($c < 0 || strlen($s) !== 32) {
    kskp_out(400);
}
$scope = $c === 0 ? 'a:' . gmdate('Ymd') : 'agent-conversation:' . gmdate('Ymd') . ':' . $c;
$ok = hash_equals(substr(hash_hmac('sha256', $scope, $cfg['secret']), 0, 32), $s);
if (!$ok && $c === 0) { // chữ ký agent của hôm qua vẫn nhận (qua nửa đêm UTC)
    $ok = hash_equals(substr(hash_hmac('sha256', 'a:' . gmdate('Ymd', time() - 86400), $cfg['secret']), 0, 32), $s);
}
if (!$ok) {
    kskp_out(403);
}

$cur = 0;
if (!empty($cfg['redis']) && class_exists('Redis')) {
    try {
        $r = new Redis();
        if (@$r->connect($cfg['redis']['host'], (int) $cfg['redis']['port'], 0.3)) {
            if (!empty($cfg['redis']['pass'])) {
                $r->auth($cfg['redis']['pass']);
            }
            $r->select((int) $cfg['redis']['db']);
            $cur = (int) $r->get($cfg['prefix'] . $c);
        }
    } catch (Throwable $e) {
        $cur = 0;
    }
} else {
    $f = rtrim($cfg['vdir'], '/\\') . '/' . $c . '.php';
    $s = is_file($f) ? (string) @file_get_contents($f) : '';
    $cur = $s === '' ? 0 : (int) substr($s, (int) strrpos($s, '>') + 1);
}

if ($cur === $v) {
    kskp_out(204);
}
kskp_out(200, '{"v":' . $cur . '}');
