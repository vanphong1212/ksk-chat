<?php
defined('ABSPATH') || exit;

final class KSKChat_Order_Lookup {
    public static function request($r) {
        if (!function_exists('wc_get_order')) {
            return new WP_Error('offline', 'Order lookup is unavailable.', ['status' => 503]);
        }
        $id = $r->get_param('order');
        $email = $r->get_param('email');
        if (!is_string($id) || trim($id) === '' || strlen($id) > 128 || !is_string($email) || !is_email($email)) {
            return new WP_Error('invalid', 'Enter your order number and billing email.', ['status' => 400]);
        }
        if (!KSKChat_Limit::hit('lookup-ip' . KSKChat_Limit::ip_hash(), 15, HOUR_IN_SECONDS)) {
            return new WP_Error('limit', 'Too many requests. Please try again later.', ['status' => 429]);
        }
        $challenge = bin2hex(random_bytes(16));
        $number = trim($id);
        $order = self::find_order($number, $email);
        if (!$order && str_starts_with($number, '#')) {
            $order = self::find_order(substr($number, 1), $email);
        }
        if ($order instanceof WC_Order && strcasecmp($order->get_billing_email(), $email) === 0
            && KSKChat_Limit::hit('lookup-email' . strtolower($email), 5, HOUR_IN_SECONDS)) {
            $code = (string) random_int(100000, 999999);
            $record = ['order' => $order->get_id(), 'hash' => wp_hash($challenge . $code),
                'email' => wp_hash(strtolower($email))];
            set_transient('kskotp_' . $challenge, $record, 600);
            wp_mail($order->get_billing_email(), 'Your order lookup code', "Your verification code is $code. It expires in 10 minutes.");
        }
        return ['challenge' => $challenge];
    }

    private static function find_order(string $number, string $email) {
        if ($number === '') {
            return false;
        }
        // Let any active WooCommerce tracking integration resolve the public number.
        if (has_filter('woocommerce_shortcode_order_tracking_order_id')) {
            $id = apply_filters('woocommerce_shortcode_order_tracking_order_id', $number);
            if (is_scalar($id) && ctype_digit((string) $id) && (int) $id > 0) {
                $candidate = wc_get_order((int) $id);
                if (self::matches($candidate, $number, $email)) {
                    return $candidate;
                }
            }
        }
        // Resolve the public number first, including any leading zeros.
        foreach (['wc_seq_order_number_pro', 'wc_sequential_order_numbers'] as $factory) {
            if (function_exists($factory)) {
                $plugin = $factory();
                if (is_callable([$plugin, 'find_order_by_order_number'])) {
                    $id = $plugin->find_order_by_order_number($number);
                    $candidate = $id ? wc_get_order($id) : false;
                    if (self::matches($candidate, $number, $email)) {
                        return $candidate;
                    }
                }
            }
        }
        if (ctype_digit($number)) {
            $candidate = wc_get_order((int) $number);
            if (self::matches($candidate, $number, $email)) {
                return $candidate;
            }
        }
        // Also handle other display-number filters using WooCommerce's storage API.
        $page = 1;
        do {
            $orders = wc_get_orders(['billing_email' => $email, 'type' => 'shop_order',
                'limit' => 50, 'page' => $page++, 'paginate' => true, 'orderby' => 'ID', 'order' => 'DESC']);
            foreach ($orders->orders as $candidate) {
                if (self::matches($candidate, $number, $email)) {
                    return $candidate;
                }
            }
        } while ($page <= $orders->max_num_pages);
        return false;
    }

    /** Sites with a separate customer-facing reference can return it here. */
    private static function public_number($order): string {
        return (string) apply_filters('kskchat_public_order_number', $order->get_order_number(), $order);
    }

    private static function matches($order, string $number, string $email): bool {
        return $order instanceof WC_Order && self::public_number($order) === $number
            && strcasecmp($order->get_billing_email(), $email) === 0;
    }

    public static function verify($r) {
        $challenge = $r->get_param('challenge');
        $code = $r->get_param('code');
        $invalid = new WP_Error('invalid', 'Invalid or expired code. Check the code or request a new one.', ['status' => 400]);
        if (!is_string($challenge) || !preg_match('/^[a-f0-9]{32}$/D', $challenge)
            || !is_string($code) || !preg_match('/^[0-9]{6}$/D', $code)) {
            return $invalid;
        }
        $key = 'kskotp_' . $challenge;
        $record = get_transient($key);
        if (!$record || !KSKChat_Limit::hit($key, 5, 600)
            || !hash_equals($record['hash'], wp_hash($challenge . $code)) || !delete_transient($key)) {
            return $invalid;
        }
        $order = function_exists('wc_get_order') ? wc_get_order($record['order']) : false;
        if (!$order instanceof WC_Order || !hash_equals($record['email'], wp_hash(strtolower($order->get_billing_email())))) {
            return $invalid;
        }
        $response = new WP_REST_Response(['number' => self::public_number($order), 'status' => wc_get_order_status_name($order->get_status())]);
        $response->header('Cache-Control', 'private, no-store');
        return $response;
    }
}
