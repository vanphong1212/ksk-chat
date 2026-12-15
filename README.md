# KSK Chat

KSK Chat brings a live support widget to WordPress. Agents can reply from the WordPress inbox or a Telegram group. On WooCommerce stores, guests can check an order from the widget using its customer-facing number and their billing email.

## Installation

Requires WordPress 6.4 or later and PHP 8.1 or later. WooCommerce enables the cart and order features.

1. Open the [latest release](https://github.com/vanphong1212/ksk-chat/releases/latest) and download the attached `ksk-chat-VERSION.zip` under **Assets**. GitHub's **Source code** archives are for developers.
2. In WordPress, open **Plugins → Add New → Upload Plugin**, upload the ZIP, and activate **KSK Chat**.
3. Open the chat settings. New installations start in hidden mode. Preview it while signed in with permission to manage site settings. Switch to Public when you are ready to accept visitors.

## Set up the widget

Choose the support name, greeting, appearance, and layout for mobile, tablet, and desktop. Set your support hours and time zone, confirm the notification address, and add quick answers that reflect your store's policies. Fresh installations use the WordPress site name, time zone, and administrator email as defaults.

### Open chat from your own button

Put `#ksk-chat` in the **Link** field of a button or menu item on the same page. A regular click opens the widget in the current tab, even if the button is set to open in a new tab. To point to chat from another page, use the destination URL followed by `#ksk-chat`, for example `https://example.com/contact/#ksk-chat`. Choose a destination where the widget is enabled. The link follows the same visibility settings as the floating launcher and loads the widget on demand.

### Visitor and agent workflows

- Guests enter their name and choose email or WhatsApp when sending their first message. For WhatsApp, include the international country code. Signed-in visitors can send immediately.
- Agents can view visitor contact details in the WordPress inbox and use the WhatsApp link to reply externally. When Telegram forwarding is enabled, the new conversation summary includes the contact details.
- In Test mode, only signed-in users with permission to manage site settings can view or use chat. Public mode accepts guests. Conversations linked to a WordPress account require the original signed-in account and the existing chat cookie to resume.
- Use **Data & email** to manage unread-message notifications and retention. When there are no new messages, polling checks access and skips loading the message list.

## Reply from Telegram

1. Create a dedicated bot with BotFather. Add it to a Telegram supergroup with Topics enabled and grant it permission to manage topics.
2. Open **Integrations** in the chat settings. Enter the bot token, group ID, IDs of the agents allowed to reply, and any optional webhook secret under **Advanced webhook settings**. The plugin generates a secret when the field is empty. Save the configuration and register the webhook. Your site must be reachable from Telegram over HTTPS.
3. Run the outbound test, then send a visitor message from the widget. Reply inside that conversation's Telegram topic and check the widget for the reply.

After saving, the bot token, group ID, and allowed user IDs are masked. Use **Add users allowed to reply** to grant access without re-entering the current list. Use **Edit connection or replace users** to replace credentials or revoke access by submitting the remaining IDs.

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

## Chat photos and data removal

Visitors can attach one JPEG, PNG, or WebP image per message, up to 5 MB and 20 megapixels. WordPress scales the image to fit within 1280 × 1280 pixels and saves a compressed JPEG. Image processing requires a WordPress-compatible image editor and PHP OpenSSL. Images are encrypted in a dedicated directory and served only to the visitor authorized for the conversation or to WordPress inbox agents. When Telegram forwarding is enabled, the optimized visitor photo appears in the conversation topic. If photo delivery fails, the bot sends an Inbox link when it can. Agents can attach a photo beside **Write a reply** in the WordPress Inbox, or send a photo with an optional caption from the Telegram topic. The optimized copy appears in the website widget and WordPress Inbox.

Deleting a conversation through retention cleanup or the WordPress privacy eraser also removes its images. **Deleting KSK Chat from WordPress permanently removes its conversation tables, stored images, and settings.** Deactivation alone keeps data. This cleanup covers data stored by the plugin on your WordPress site.

## Updates and releases

A release ZIP includes the repository address used by the WordPress updater. Once installed, open **Dashboard → Updates → Check again** to check for a newer release.

For maintainers, keep the plugin header version and `KSKCHAT_VER` in `ksk-chat/ksk-chat.php` in sync. To publish, push a commit to `main` with the exact subject `Release KSK Chat vX.Y.Z`, substituting the new version, or push the matching version tag. GitHub Actions packages the plugin directory and attaches the installable ZIP to the release. Confirm the release is marked **Latest** and its versioned ZIP is available before announcing the update.


## Release history

| Version | Changes |
| --- | --- |
| 0.5.8 | Matched the Inbox attachment button to the widget paperclip. |
| 0.5.7 | Added photo attachments to the WordPress Inbox reply composer. |
| 0.5.6 | Forwarded visitor photos directly to their Telegram topic and removed an empty card from Data & email. |
| 0.5.5 | Moved photo attachment to a compact composer button and made message links visibly underlined. |
| 0.5.4 | Added photo replies from Telegram to the website chat and WordPress Inbox. |
| 0.5.3 | Added private photo attachments, image compression, and removal of stored chat data and images on uninstall. |
| 0.5.2 | Added the installed version to Chat settings and kept same-page chat links in the current tab. |
| 0.5.1 | Added `#ksk-chat` for buttons, menu links, and direct links that open the widget. |
| 0.5.0 | Added guest contact collection with email or WhatsApp, agent contact links, and a lighter check when there are no new messages. |
| 0.4.9 | Restricted Test mode to site managers and enforced ownership for account-linked conversations. |
| 0.4.8 | Added masked Telegram credentials and separate controls for adding or replacing allowed user IDs. |
| 0.4.7 | Translated the admin interface, inbox, settings feedback, and Telegram setup to English. |
| 0.4.6 | Added the KSK Chat icon for WordPress admin and update screens. |
| 0.4.5 | Simplified branding and switched fresh installs to site-specific WordPress defaults. |
| 0.4.4 | Generalized custom order number lookup and added the `kskchat_public_order_number` filter. |
| 0.4.3 | Enabled release packages to carry their GitHub update location. |
| 0.4.2 | Added direct integration with WebToffee's order tracking hook. |
| 0.4.1 | Accepted formatted order numbers and added GitHub release update support. |
| 0.4.0 | Added guest order tracking with email verification. |
| 0.3.0 | Added per-device widget layouts and appearance settings. |
| 0.2.4 | Added a Telegram outbound test and forwarding diagnostics. |
| 0.2.3 | Refined the storefront chat composer and layout. |
| 0.2.2 | Added encrypted Telegram settings and the Ho Chi Minh City time zone shortcut. |
| 0.2.1 | Redesigned the settings interface. |
| 0.2.0 | Updated the widget, agent inbox, and conversation handling. |
| 0.1.0–0.1.1 | Initial WordPress widget, agent inbox, and Telegram bridge releases. |

See [GitHub Releases](https://github.com/vanphong1212/ksk-chat/releases) for published packages.
