<?php
defined('ABSPATH') || exit;

/**
 * Nút chat tĩnh (HTML + CSS inline ~1 KB) in ở wp_footer CHỈ KHI visible(). Widget thật (widget.js/css) chỉ tải khi bấm.
 */
final class KSKChat_Front {

    public static function init(): void {
        add_action('wp_footer', [__CLASS__, 'button'], 50);
    }

    /**
     * Quyết định Ở SERVER (ADMIN 25/11): chế độ Ẩn → khách thường nhận 0 byte; chỉ in cho admin/agent (FlyingPress không cache
     * người đăng nhập) hoặc khi URL có ?kskchat=<test_key>. Trang checkout/cart/tài khoản/đơn hàng: không in gì ở mọi chế độ.
     */
    public static function visible(): bool {
        $s = KSKChat_Settings::all();
        if ($s['mode'] === 'off' || is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return false;
        }
        if ((function_exists('is_checkout') && is_checkout()) || (function_exists('is_cart') && is_cart())
            || (function_exists('is_account_page') && is_account_page())
            || (function_exists('is_wc_endpoint_url') && (is_wc_endpoint_url('order-received') || is_wc_endpoint_url('order-pay')))) {
            return false;
        }
        $path = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        foreach ((array) $s['exclude_paths'] as $ex) {
            if ($ex !== '' && strpos($path, $ex) === 0) {
                return false;
            }
        }
        if ($s['mode'] === 'hidden') {
            $agent = current_user_can('ksk_chat_agent') || current_user_can('manage_woocommerce');
            $test = isset($_GET['kskchat']) && is_string($_GET['kskchat'])
                && hash_equals((string) $s['test_key'], wp_unslash($_GET['kskchat']));
            return $agent || $test;
        }
        return true;
    }

    public static function button(): void {
        if (!self::visible()) {
            return;
        }
        $s = KSKChat_Settings::all();
        $path = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $static = false;
        foreach ((array) $s['static_only_paths'] as $sp) {
            if ($sp !== '' && strpos($path, $sp) === 0) {
                $static = true;
            }
        }
        $pid = (function_exists('is_product') && is_product()) ? get_queried_object_id() : 0;
        $appearance = KSKChat_Appearance::clean($s['appearance'] ?? []);
        $cfg = [
            'idle' => !empty($s['preload_idle']) && !$static, 'pid' => $pid,
            'title' => $s['agent_alias'], 'privacy' => get_privacy_policy_url(),
            'cart' => class_exists('WooCommerce') ? rest_url('wc/store/v1/cart') : '',
            'rest' => esc_url_raw(rest_url(KSKChat_Rest::NS)), 'poll' => KSKCHAT_URL . 'poll.php',
            'js' => KSKCHAT_URL . 'assets/widget.js?v=' . KSKCHAT_VER, 'css' => KSKCHAT_URL . 'assets/widget.css?v=' . KSKCHAT_VER,
        ];
        $layouts = array_map(static fn($device) => $appearance[$device]['layout'], KSKChat_Appearance::DEVICES);
        if ($layouts !== ['fullscreen', 'compact', 'compact']) {
            $cfg['layout'] = $layouts;
        }
        ?>
<style id="kskc-btn-css">#kskc-btn{position:fixed;left:var(--ks-left,auto);right:var(--ks-right,18px);bottom:calc(var(--ks-bottom,18px) + env(safe-area-inset-bottom));z-index:99990;min-width:54px;min-height:54px;max-width:calc(100vw - 36px);border:0;border-radius:30px;background:var(--ks-brand,#171714);color:var(--ks-brand-text,#fff);box-shadow:0 6px 22px #17171440;cursor:pointer;display:none;align-items:center;justify-content:center;gap:9px;padding:0 18px;font:700 14px system-ui,sans-serif}#kskc-btn span{display:var(--ks-text,inline);overflow-wrap:anywhere}#kskc-btn i{position:relative;flex:0 0 19px;height:15px;border:2px solid var(--ks-icon,#f4c452);border-radius:5px}#kskc-btn i::after{content:"";position:absolute;left:3px;bottom:-4px;width:5px;height:5px;border:solid var(--ks-icon,#f4c452);border-width:0 0 2px 2px;transform:skewY(-28deg)}#kskc-btn:focus-visible{outline:3px solid #ad7500;outline-offset:3px}@media print{#kskc-btn{display:none!important}}<?php echo KSKChat_Appearance::css($appearance); ?></style>
<button id="kskc-btn" type="button" aria-label="<?php echo esc_attr($appearance['label']); ?>" aria-haspopup="dialog" aria-expanded="false"><i aria-hidden="true"></i><span><?php echo esc_html($appearance['label']); ?></span></button>
<script id="kskc-boot">(function(c){var d=document,b=d.getElementById('kskc-btn'),label=b.lastElementChild,name=label.textContent,p,w;
window.KSKC=c;b.style.display='flex';
function text(t){label.textContent=t;b.setAttribute('aria-label',t)}
function asset(tag,url,key){return new Promise(function(ok,fail){var e=d.createElement(tag);if(tag==='link')e.rel='stylesheet';e[key]=url;e.onload=ok;e.onerror=function(){e.remove();fail()};d.head.appendChild(e)})}
function load(open){if(w&&window.KSKC_toggle){if(open)window.KSKC_toggle();return}if(open){text('Opening…');b.setAttribute('aria-busy','true')}
if(!p)p=asset('link',c.css,'href');if(!w)w=p.then(function(){return asset('script',c.js,'src')},function(){p=null;throw 0});
w.then(function(){text(name);b.removeAttribute('aria-busy');if(open)window.KSKC_open()},function(){w=null;text(open?'Retry chat':name);b.removeAttribute('aria-busy')})}
b.onclick=function(){load(true)};
if(c.idle){var go=function(){setTimeout(function(){if(window.requestIdleCallback)requestIdleCallback(function(){load(false)});else load(false)},5000)};if(d.readyState==='complete')go();else addEventListener('load',go,{once:true})}
if(/(?:^|;\s*)kskchat_open=1(?:;|$)/.test(d.cookie))load(true);
})(<?php echo wp_json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>);</script>
        <?php
    }
}
