<?php
defined('ABSPATH') || exit;

$panels = [
    'widget' => ['Widget', 'visibility'],
    'appearance' => ['Appearance', 'admin-appearance'],
    'hours' => ['Support hours', 'clock'],
    'quick' => ['Quick questions', 'format-chat'],
    'data' => ['Data & email', 'database'],
    'integrations' => ['Integrations', 'admin-plugins'],
];
$modes = [
    'on' => ['Public', 'All visitors can see the chat button.'],
    'hidden' => ['Test mode', 'Only signed-in users who can manage site settings can use chat.'],
    'off' => ['Off', 'Hide the chat button on your site.'],
];
$days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 0 => 'Sunday'];
$online = KSKChat_Hours::is_online();
$telegram = KSKChat_Telegram::enabled();
$telegram_saved = get_option(KSKChat_Telegram_Config::OPTION, null) !== null;
$telegram_secure = KSKChat_Telegram_Config::available();
$telegram_error = get_option(KSKChat_Telegram::LAST_ERROR, []);
$redis = !empty(KSKChat_Signal::config()['redis']);
$mode = $s['mode'];
$mode_label = $modes[$mode][0] ?? $modes['hidden'][0];
$preview_url = home_url('/');
?>
<div class="wrap kskca-wrap ksks" id="ksks">
    <header class="ksks-hero">
        <div class="ksks-hero-copy">
            <span class="ksks-brand"><span class="dashicons dashicons-format-chat" aria-hidden="true"></span> KSK Chat <span class="ksks-version">v<?php echo esc_html(KSKCHAT_VER); ?></span></span>
            <h1>Chat settings</h1>
        </div>
        <a class="ksks-button ksks-hero-link" href="<?php echo esc_url(admin_url('admin.php?page=ksk-chat')); ?>">Open inbox <span aria-hidden="true">↗</span></a>
    </header>
    <?php if ($msg) : ?>
        <p class="ksks-alert <?php echo $error ? 'is-error' : 'is-success'; ?>" role="status"><?php echo esc_html($msg); ?></p>
    <?php endif; ?>
    <div class="ksks-layout">
        <nav class="ksks-nav" aria-label="Settings sections">
            <?php foreach ($panels as $key => [$label, $icon]) : ?>
                <a href="#ksks-<?php echo esc_attr($key); ?>" data-panel="<?php echo esc_attr($key); ?>">
                    <span class="dashicons dashicons-<?php echo esc_attr($icon); ?>" aria-hidden="true"></span>
                    <?php echo esc_html($label); ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="ksks-content">
            <form id="ksks-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('kskchat_save'); ?>
                <input type="hidden" name="action" value="kskchat_save">
                <div class="ksks-alert" id="ksks-error" role="alert" tabindex="-1" hidden></div>
                <section class="ksks-panel" id="ksks-widget">
                    <div class="ksks-section-title">
                        <div><h2>Widget</h2><p>Choose who sees the chat button and how visitors are greeted.</p></div>
                        <span class="ksks-chip" id="ksks-mode-saved" data-mode="<?php echo esc_attr($mode); ?>">Current · <?php echo esc_html($mode_label); ?></span>
                    </div>
                    <div class="ksks-card">
                        <fieldset class="ksks-fieldset">
                            <legend>Widget visibility</legend>
                            <div class="ksks-modes">
                                <?php foreach ($modes as $key => [$label, $description]) : ?>
                                    <label class="ksks-mode">
                                        <input type="radio" name="mode" value="<?php echo esc_attr($key); ?>" <?php checked($mode, $key); ?>>
                                        <span><strong><?php echo esc_html($label); ?></strong><small><?php echo esc_html($description); ?></small></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                        <div class="ksks-mode-footer">
                            <p>If you use page caching, clear the page cache after changing visibility.</p>
                            <a id="ksks-test-link" href="<?php echo esc_url($preview_url); ?>" target="_blank" rel="noopener" <?php echo $mode === 'off' ? 'hidden' : ''; ?>>Open widget on site <span aria-hidden="true">↗</span></a>
                        </div>
                    </div>
                    <div class="ksks-card ksks-preview-layout">
                        <div class="ksks-stack">
                            <h3>Welcome message</h3>
                            <label class="ksks-field">Support name
                                <input id="ksks-alias" name="agent_alias" type="text" value="<?php echo esc_attr($s['agent_alias']); ?>">
                            </label>
                            <label class="ksks-field">Greeting
                                <textarea id="ksks-greeting" name="greeting" rows="3"><?php echo esc_textarea($s['greeting']); ?></textarea>
                            </label>
                        </div>
                        <div class="ksks-preview">
                            <span>Preview</span>
                            <div class="ksks-chat-demo">
                                <div class="ksks-chat-head"><span id="ksks-preview-avatar" aria-hidden="true">K</span><strong id="ksks-preview-alias"><?php echo esc_html($s['agent_alias']); ?></strong></div>
                                <div class="ksks-chat-body"><p id="ksks-preview-greeting"><?php echo esc_html($s['greeting']); ?></p></div>
                            </div>
                        </div>
                    </div>
                    <details class="ksks-card ksks-advanced">
                        <summary>Page visibility and loading</summary>
                        <div class="ksks-twocol">
                            <label class="ksks-field">Hide widget on
                                <textarea name="exclude_paths" rows="3"><?php echo esc_textarea(implode("
", $s['exclude_paths'])); ?></textarea>
                            </label>
                            <label class="ksks-field">Load only on click on
                                <textarea name="static_only_paths" rows="3"><?php echo esc_textarea(implode("
", $s['static_only_paths'])); ?></textarea>
                            </label>
                        </div>
                        <p class="ksks-hint">Enter one path prefix per line, such as /checkout. Chat is always hidden on WooCommerce checkout, cart, and account pages.</p>
                        <label class="ksks-toggle"><input type="checkbox" name="preload_idle" value="1" <?php checked($s['preload_idle']); ?>><span>Preload when the browser is idle<small>Starts at least five seconds after the page loads.</small></span></label>
                    </details>
                </section>

                <?php require KSKCHAT_DIR . 'includes/admin-appearance.php'; ?>

                <section class="ksks-panel" id="ksks-hours">
                    <div class="ksks-section-title">
                        <div><h2>Support hours</h2><p>Outside these hours, new visitors can leave a message.</p></div>
                        <span class="ksks-chip <?php echo $online ? 'is-online' : ''; ?>" id="ksks-hours-saved"><?php echo $online ? 'Within support hours' : 'Outside support hours'; ?></span>
                    </div>
                    <div class="ksks-card ksks-stack">
                        <label class="ksks-toggle"><input type="checkbox" name="force_offline" value="1" <?php checked($s['force_offline']); ?>><span>Pause live chat<small>Let new visitors leave a message even during support hours.</small></span></label>
                        <div class="ksks-schedule-head">
                            <label class="ksks-field">Time zone
                                <input name="timezone" type="text" list="ksks-timezones" required value="<?php echo esc_attr($s['timezone']); ?>" autocomplete="off">
                            </label>
                            <button class="ksks-button" id="ksks-hcm-timezone" type="button" hidden>GMT+7 · Ho Chi Minh City</button>
                            <datalist id="ksks-timezones">
                                <?php foreach (timezone_identifiers_list(DateTimeZone::ALL_WITH_BC) as $timezone) : ?>
                                    <option value="<?php echo esc_attr($timezone); ?>" <?php echo $timezone === 'Asia/Ho_Chi_Minh' ? 'label="GMT+7 · Ho Chi Minh City"' : ''; ?>></option>
                                <?php endforeach; ?>
                            </datalist>
                            <button class="ksks-button" id="ksks-copy-hours" type="button" hidden>Copy Monday’s hours to weekdays</button>
                        </div>
                        <fieldset class="ksks-fieldset">
                            <legend>Weekly schedule</legend>
                            <p class="ksks-hint">Leave both times blank for days off. Each shift must start and end on the same day.</p>
                            <div class="ksks-hours-list">
                                <?php foreach ($days as $i => $day) : $slot = $s['hours'][$i] ?? ['', '']; ?>
                                    <div class="ksks-day" data-day="<?php echo (int) $i; ?>">
                                        <label class="ksks-day-label"><input type="checkbox" data-day-toggle <?php checked(!empty($slot[0]) && !empty($slot[1])); ?> hidden> <span><?php echo esc_html($day); ?></span></label>
                                        <div class="ksks-times">
                                            <input type="time" aria-label="<?php echo esc_attr($day . ' start time'); ?>" name="hours[<?php echo (int) $i; ?>][0]" value="<?php echo esc_attr($slot[0] ?? ''); ?>">
                                            <span aria-hidden="true">–</span>
                                            <input type="time" aria-label="<?php echo esc_attr($day . ' end time'); ?>" name="hours[<?php echo (int) $i; ?>][1]" value="<?php echo esc_attr($slot[1] ?? ''); ?>">
                                        </div>
                                        <span class="ksks-day-off" hidden>Closed</span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    </div>
                </section>

                <section class="ksks-panel" id="ksks-quick">
                    <div class="ksks-section-title"><div><h2>Quick questions</h2><p>Edit questions and automatic replies in the order visitors see them.</p></div></div>
                    <div class="ksks-card ksks-stack">
                        <input type="hidden" name="quick_editor" value="1">
                        <div class="ksks-quick-list" id="ksks-quick-list">
                            <?php foreach (array_values($s['quick']) as $i => $quick) : ?>
                                <?php self::quick_fields((string) $i, $quick); ?>
                            <?php endforeach; ?>
                        </div>
                        <p class="ksks-hint" id="ksks-quick-empty" <?php echo $s['quick'] ? 'hidden' : ''; ?>>Quick questions are hidden when the list is empty.</p>
                        <div class="ksks-quick-create">
                            <button type="button" class="ksks-button ksks-add" id="ksks-add-quick" hidden><span aria-hidden="true">+</span> Add question</button>
                        </div>
                        <label class="ksks-field ksks-date">Policy review date
                            <input name="quick_verified" type="text" placeholder="YYYY-MM-DD" value="<?php echo esc_attr($s['quick_verified']); ?>">
                        </label>
                        <template id="ksks-quick-template"><?php self::quick_fields('', []); ?></template>
                    </div>
                </section>

                <section class="ksks-panel" id="ksks-data">
                    <div class="ksks-section-title"><div><h2>Data and email</h2><p>Set conversation retention periods and the address for staff notifications.</p></div></div>
                    <div class="ksks-card ksks-stack">
                        <h3>Unread message alerts</h3>
                        <div class="ksks-twocol">
                            <label class="ksks-field">Notification email
                                <input name="notify_email" type="email" value="<?php echo esc_attr($s['notify_email']); ?>" autocomplete="email">
                            </label>
                            <label class="ksks-field">Delay in minutes
                                <input name="notify_email_after_min" type="number" min="0" step="1" required value="<?php echo (int) $s['notify_email_after_min']; ?>">
                                <small>Enter 0 to turn off email alerts.</small>
                            </label>
                        </div>
                    </div>
                    <div class="ksks-card ksks-stack">
                        <h3>Conversation retention</h3>
                        <div class="ksks-twocol">
                            <label class="ksks-field">Anonymous visitors (days)
                                <input name="retention_anon_days" type="number" min="7" step="1" required value="<?php echo (int) $s['retention_anon_days']; ?>">
                            </label>
                            <label class="ksks-field">Visitors with an email or order (days)
                                <input name="retention_known_days" type="number" min="30" step="1" required value="<?php echo (int) $s['retention_known_days']; ?>">
                            </label>
                        </div>
                    </div>
                    <div class="ksks-card ksks-danger">
                        <label class="ksks-toggle"><input type="checkbox" name="delete_on_uninstall" value="1" <?php checked($s['delete_on_uninstall']); ?>><span>Delete data on uninstall<small>Delete all conversations when KSK Chat is uninstalled from WordPress.</small></span></label>
                    </div>
                </section>
            </form>

            <section class="ksks-panel" id="ksks-integrations">
                <div class="ksks-section-title"><div><h2>Integrations</h2><p>Connect Telegram and check how message updates are delivered.</p></div></div>
                <div class="ksks-card ksks-stack">
                    <div class="ksks-card-title"><h3>Telegram</h3><span class="ksks-chip <?php echo $telegram ? 'is-online' : ''; ?>"><?php echo $telegram ? ($telegram_saved ? 'Saved and encrypted' : 'Loaded from wp-config.php') : ($telegram_saved ? 'Re-enter credentials' : 'Not configured'); ?></span></div>
                    <?php if ($telegram) :
                        $config = KSKChat_Telegram_Config::load();
                        $ids = preg_split('/[\s,]+/', $config['admins'] ?? '', -1, PREG_SPLIT_NO_EMPTY);
                        $masked = array_map(static fn($id) => substr($id, 0, min(4, max(0, strlen($id) - 1))) . '••••', $ids);
                        ?>
                        <dl class="ksks-diagnostics">
                            <div><dt>Bot token</dt><dd>••••••••</dd></div>
                            <div><dt>Telegram group ID</dt><dd>-100••••••</dd></div>
                            <div><dt>Allowed user IDs</dt><dd><?php echo esc_html(implode(', ', $masked)); ?></dd></div>
                        </dl>
                        <details class="ksks-advanced">
                            <summary>Add users allowed to reply</summary>
                            <form class="ksks-stack" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                <?php wp_nonce_field('kskchat_save_telegram', '_kskchat_add_users_nonce', false); ?>
                                <input type="hidden" name="action" value="kskchat_save_telegram">
                                <label class="ksks-field">New Telegram user IDs
                                    <input name="telegram[add_admins]" type="text" required autocomplete="off" placeholder="123456789, 987654321">
                                    <small>Separate IDs with commas. Existing users keep access.</small>
                                </label>
                                <div><button class="ksks-button ksks-primary" <?php disabled(!$telegram_secure); ?>>Add users</button></div>
                            </form>
                        </details>
                        <details class="ksks-advanced"><summary>Edit connection or replace users</summary>
                    <?php else : ?>
                        <p class="ksks-hint">Add your bot to a supergroup with Topics enabled and grant it Manage Topics permission. Save the settings below, then register the webhook and send a test message.</p>
                    <?php endif; ?>
                    <?php if (!$telegram_secure) : ?>
                        <p class="ksks-hint">Saving credentials requires PHP OpenSSL and a valid <code>AUTH_KEY</code> or <code>KSKCHAT_TG_ENCRYPTION_KEY</code> in <code>wp-config.php</code>.</p>
                    <?php elseif ($telegram_saved && !$telegram) : ?>
                        <p class="ksks-hint">Could not read saved credentials. Enter the bot token, group ID, and allowed user IDs again.</p>
                    <?php endif; ?>
                    <form class="ksks-stack" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" autocomplete="off">
                        <?php wp_nonce_field('kskchat_save_telegram', '_kskchat_telegram_nonce'); ?>
                        <input type="hidden" name="action" value="kskchat_save_telegram">
                        <div class="ksks-twocol">
                            <label class="ksks-field">Bot Token
                                <input type="password" name="telegram[token]" autocomplete="new-password" placeholder="<?php echo $telegram ? 'Leave blank to keep the current token' : 'Token from BotFather'; ?>" spellcheck="false">
                            </label>
                            <label class="ksks-field">Telegram group ID
                                <input type="text" name="telegram[chat]" autocomplete="off" placeholder="-100…" spellcheck="false">
                            </label>
                            <label class="ksks-field"><?php echo $telegram ? 'Replace allowed user IDs' : 'User IDs allowed to reply'; ?>
                                <input type="text" name="telegram[admins]" autocomplete="off" placeholder="Example: 123456789, 987654321" spellcheck="false">
                                <small><?php echo $telegram ? 'Enter the complete list to replace it, or leave blank to keep all users.' : 'Separate user IDs with commas.'; ?></small>
                            </label>
                            <details class="ksks-advanced"><summary>Advanced webhook settings</summary>
                            <label class="ksks-field">Webhook secret
                                <input type="password" name="telegram[secret]" autocomplete="new-password" placeholder="<?php echo $telegram ? 'Leave blank to keep the current secret' : 'Generated if left blank'; ?>" spellcheck="false">
                            </label>
                            </details>
                        </div>
                        <?php if ($telegram) : ?>
                            <p class="ksks-hint">Saved values are hidden. Leave a field blank to keep its current value.</p>
                        <?php endif; ?>
                        <div><button type="submit" class="ksks-button ksks-primary" <?php disabled(!$telegram_secure); ?>>Save Telegram settings</button></div>
                    </form>
                    <?php if ($telegram) : ?></details><?php endif; ?>
                    <form class="ksks-webhook" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <?php wp_nonce_field('kskchat_webhook'); ?>
                        <input type="hidden" name="action" value="kskchat_webhook">
                        <button type="submit" class="ksks-button" <?php disabled(!$telegram); ?>>Register Telegram webhook</button>
                    </form>
                    <form class="ksks-stack" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <?php wp_nonce_field('kskchat_test_telegram', '_kskchat_test_telegram_nonce'); ?>
                        <input type="hidden" name="action" value="kskchat_test_telegram">
                        <div><button type="submit" class="ksks-button" <?php disabled(!$telegram); ?>>Send Telegram test message</button></div>
                        <p class="ksks-hint">Create a test topic and send a sample message to the configured group.</p>
                    </form>
                    <?php if (!empty($telegram_error['message'])) : ?>
                        <div class="ksks-alert is-error">
                            <strong>Last forwarding error · #<?php echo (int) $telegram_error['conv']; ?></strong>
                            <p><?php echo esc_html($telegram_error['message']); ?></p>
                            <small><?php echo esc_html(wp_date('d/m/Y H:i', (int) $telegram_error['at'])); ?></small>
                        </div>
                    <?php endif; ?>
                </div>
                <details class="ksks-card ksks-advanced">
                    <summary>Diagnostics</summary>
                    <dl class="ksks-diagnostics">
                        <div><dt>Message updates</dt><dd><?php echo $redis ? 'Redis' : 'Local file'; ?></dd></div>
                        <div><dt>Configuration directory</dt><dd><code><?php echo esc_html(basename(KSKChat_Signal::dir())); ?></code></dd></div>
                    </dl>
                </details>
            </section>
        </div>
    </div>
    <footer class="ksks-save">
        <p id="ksks-save-status" role="status">Save your changes to apply them.</p>
        <button class="ksks-button ksks-primary" type="submit" form="ksks-form">Save settings</button>
    </footer>
</div>
