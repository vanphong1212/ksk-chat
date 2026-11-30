# KSK Chat

KSK Chat brings a live support widget to WordPress. Agents can reply from the WordPress inbox or a Telegram group. On WooCommerce stores, guests can check an order from the widget using its customer-facing number and their billing email.

## Installation

Requires WordPress 6.4 or later and PHP 8.1 or later. WooCommerce enables the cart and order features.

1. Open the [latest release](https://github.com/vanphong1212/ksk-chat/releases/latest) and download the attached `ksk-chat-VERSION.zip` under **Assets**. GitHub's **Source code** archives are for developers.
2. In WordPress, open **Plugins → Add New → Upload Plugin**, upload the ZIP, and activate **KSK Chat**.
3. Open the chat settings. New installations start in hidden mode. Preview it while signed in with permission to manage site settings. Switch to Public when you are ready to accept visitors.

## Set up the widget

Choose the support name, greeting, appearance, and layout for mobile, tablet, and desktop. Set your support hours and time zone, confirm the notification address, and add quick answers that reflect your store's policies. Fresh installations use the WordPress site name, time zone, and administrator email as defaults.

## Reply from Telegram

1. Create a dedicated bot with BotFather. Add it to a Telegram supergroup with Topics enabled and grant it permission to manage topics.
2. Open **Integrations** in the chat settings. Enter the bot token, group ID, IDs of the agents allowed to reply, and webhook secret. Save the configuration and register the webhook. Your site must be reachable from Telegram over HTTPS.
3. Run the outbound test, then send a visitor message from the widget. Reply inside that conversation's Telegram topic and check the widget for the reply.

Review message retention and the site's privacy notice before routing visitor messages to a third-party service.

## Guest order tracking

A visitor selects **Track order** and enters the order number from their confirmation email and their billing email address. When both match, the plugin emails a six-digit verification code valid for ten minutes. After verification, the widget shows the order number and status. Test WordPress email delivery before enabling this workflow for customers.

KSK Chat uses WooCommerce's tracking integration and compares the customer-facing order number. If necessary, it looks through orders for the submitted billing email. Stores that keep a separate public reference in order metadata can supply it through a filter. Replace the example key with the key your store uses.

```php
add_filter('kskchat_public_order_number', static function ($number, $order) {
    $reference = $order->get_meta('_your_public_order_reference');
    return $reference !== '' ? (string) $reference : $number;
}, 10, 2);
```

## Updates and releases

A release ZIP includes the repository address used by the WordPress updater. Once installed, open **Dashboard → Updates → Check again** to check for a newer release.

For maintainers, keep the plugin header version and `KSKCHAT_VER` in `ksk-chat/ksk-chat.php` in sync. To publish, push a commit to `main` with the exact subject `Release KSK Chat vX.Y.Z`, substituting the new version, or push the matching version tag. GitHub Actions packages the plugin directory and attaches the installable ZIP to the release. Confirm the release is marked **Latest** and its versioned ZIP is available before announcing the update.
