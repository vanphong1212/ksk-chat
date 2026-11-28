<?php
defined('ABSPATH') || exit;

$panels = [
    'widget' => ['Widget', 'visibility'],
    'appearance' => ['Giao diện', 'admin-appearance'],
    'hours' => ['Giờ trực', 'clock'],
    'quick' => ['Câu hỏi nhanh', 'format-chat'],
    'data' => ['Dữ liệu & email', 'database'],
    'integrations' => ['Tích hợp', 'admin-plugins'],
];
$modes = [
    'on' => ['Công khai', 'Mọi khách truy cập đều thấy nút chat.'],
    'hidden' => ['Thử nghiệm', 'Hiển thị cho nhân viên có quyền hoặc người có liên kết thử.'],
    'off' => ['Tắt', 'Ẩn nút chat trên website.'],
];
$days = [1 => 'Thứ hai', 2 => 'Thứ ba', 3 => 'Thứ tư', 4 => 'Thứ năm', 5 => 'Thứ sáu', 6 => 'Thứ bảy', 0 => 'Chủ nhật'];
$online = KSKChat_Hours::is_online();
$telegram = KSKChat_Telegram::enabled();
$telegram_saved = get_option(KSKChat_Telegram_Config::OPTION, null) !== null;
$telegram_secure = KSKChat_Telegram_Config::available();
$telegram_error = get_option(KSKChat_Telegram::LAST_ERROR, []);
$redis = !empty(KSKChat_Signal::config()['redis']);
$mode = $s['mode'];
$mode_label = $modes[$mode][0] ?? $modes['hidden'][0];
$preview_url = add_query_arg('kskchat', $s['test_key'], home_url('/'));
?>
<div class="wrap kskca-wrap ksks" id="ksks">
    <header class="ksks-hero">
        <div class="ksks-hero-copy">
            <span class="ksks-brand"><span class="dashicons dashicons-format-chat" aria-hidden="true"></span> KSK Chat</span>
            <h1>Cài đặt chat</h1>
        </div>
        <a class="ksks-button ksks-hero-link" href="<?php echo esc_url(admin_url('admin.php?page=ksk-chat')); ?>">Mở hộp thư <span aria-hidden="true">↗</span></a>
    </header>
    <?php if ($msg) : ?>
        <p class="ksks-alert <?php echo $error ? 'is-error' : 'is-success'; ?>" role="status"><?php echo esc_html($msg); ?></p>
    <?php endif; ?>
    <div class="ksks-layout">
        <nav class="ksks-nav" aria-label="Nhóm cài đặt">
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
                        <div><h2>Widget</h2><p>Chọn ai thấy nút chat và nội dung chào khách.</p></div>
                        <span class="ksks-chip" id="ksks-mode-saved" data-mode="<?php echo esc_attr($mode); ?>">Đang áp dụng · <?php echo esc_html($mode_label); ?></span>
                    </div>
                    <div class="ksks-card">
                        <fieldset class="ksks-fieldset">
                            <legend>Chế độ hiển thị</legend>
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
                            <p>Với FlyingPress, xóa cache trang sau khi đổi chế độ.</p>
                            <a id="ksks-test-link" href="<?php echo esc_url($preview_url); ?>" target="_blank" rel="noopener" <?php echo $mode === 'off' ? 'hidden' : ''; ?>>Mở widget trên website <span aria-hidden="true">↗</span></a>
                        </div>
                    </div>
                    <div class="ksks-card ksks-preview-layout">
                        <div class="ksks-stack">
                            <h3>Nội dung chào khách</h3>
                            <label class="ksks-field">Tên hỗ trợ
                                <input id="ksks-alias" name="agent_alias" type="text" value="<?php echo esc_attr($s['agent_alias']); ?>">
                            </label>
                            <label class="ksks-field">Lời chào
                                <textarea id="ksks-greeting" name="greeting" rows="3"><?php echo esc_textarea($s['greeting']); ?></textarea>
                            </label>
                        </div>
                        <div class="ksks-preview">
                            <span>Xem trước</span>
                            <div class="ksks-chat-demo">
                                <div class="ksks-chat-head"><span id="ksks-preview-avatar" aria-hidden="true">K</span><strong id="ksks-preview-alias"><?php echo esc_html($s['agent_alias']); ?></strong></div>
                                <div class="ksks-chat-body"><p id="ksks-preview-greeting"><?php echo esc_html($s['greeting']); ?></p></div>
                            </div>
                        </div>
                    </div>
                    <details class="ksks-card ksks-advanced">
                        <summary>Trang hiển thị và tốc độ tải</summary>
                        <div class="ksks-twocol">
                            <label class="ksks-field">Ẩn widget tại
                                <textarea name="exclude_paths" rows="3"><?php echo esc_textarea(implode("
", $s['exclude_paths'])); ?></textarea>
                            </label>
                            <label class="ksks-field">Chỉ tải khi bấm tại
                                <textarea name="static_only_paths" rows="3"><?php echo esc_textarea(implode("
", $s['static_only_paths'])); ?></textarea>
                            </label>
                        </div>
                        <p class="ksks-hint">Nhập mỗi tiền tố đường dẫn trên một dòng, ví dụ /checkout. Plugin luôn ẩn chat ở các trang thanh toán, giỏ hàng và tài khoản WooCommerce.</p>
                        <label class="ksks-toggle"><input type="checkbox" name="preload_idle" value="1" <?php checked($s['preload_idle']); ?>><span>Tải trước khi trình duyệt rảnh<small>Bắt đầu sau khi trang tải xong ít nhất 5 giây.</small></span></label>
                    </details>
                </section>

                <?php require KSKCHAT_DIR . 'includes/admin-appearance.php'; ?>

                <section class="ksks-panel" id="ksks-hours">
                    <div class="ksks-section-title">
                        <div><h2>Giờ trực</h2><p>Ngoài lịch này, khách mới sẽ thấy form để lại lời nhắn.</p></div>
                        <span class="ksks-chip <?php echo $online ? 'is-online' : ''; ?>" id="ksks-hours-saved"><?php echo $online ? 'Đang trong giờ trực' : 'Ngoài giờ trực'; ?></span>
                    </div>
                    <div class="ksks-card ksks-stack">
                        <label class="ksks-toggle"><input type="checkbox" name="force_offline" value="1" <?php checked($s['force_offline']); ?>><span>Tạm ngừng chat trực tiếp<small>Hiện form để lại lời nhắn cho khách mới ngay cả trong giờ trực.</small></span></label>
                        <div class="ksks-schedule-head">
                            <label class="ksks-field">Múi giờ
                                <input name="timezone" type="text" list="ksks-timezones" required value="<?php echo esc_attr($s['timezone']); ?>" autocomplete="off">
                            </label>
                            <button class="ksks-button" id="ksks-hcm-timezone" type="button" hidden>GMT+7 · Hồ Chí Minh</button>
                            <datalist id="ksks-timezones">
                                <?php foreach (timezone_identifiers_list(DateTimeZone::ALL_WITH_BC) as $timezone) : ?>
                                    <option value="<?php echo esc_attr($timezone); ?>" <?php echo $timezone === 'Asia/Ho_Chi_Minh' ? 'label="GMT+7 · Hồ Chí Minh"' : ''; ?>></option>
                                <?php endforeach; ?>
                            </datalist>
                            <button class="ksks-button" id="ksks-copy-hours" type="button" hidden>Dùng giờ thứ hai cho các ngày trong tuần</button>
                        </div>
                        <fieldset class="ksks-fieldset">
                            <legend>Lịch theo ngày</legend>
                            <p class="ksks-hint">Để trống cả hai mốc nếu nghỉ. Ca trực bắt đầu và kết thúc trong cùng ngày.</p>
                            <div class="ksks-hours-list">
                                <?php foreach ($days as $i => $day) : $slot = $s['hours'][$i] ?? ['', '']; ?>
                                    <div class="ksks-day" data-day="<?php echo (int) $i; ?>">
                                        <label class="ksks-day-label"><input type="checkbox" data-day-toggle <?php checked(!empty($slot[0]) && !empty($slot[1])); ?> hidden> <span><?php echo esc_html($day); ?></span></label>
                                        <div class="ksks-times">
                                            <input type="time" aria-label="<?php echo esc_attr($day . ' bắt đầu'); ?>" name="hours[<?php echo (int) $i; ?>][0]" value="<?php echo esc_attr($slot[0] ?? ''); ?>">
                                            <span aria-hidden="true">–</span>
                                            <input type="time" aria-label="<?php echo esc_attr($day . ' kết thúc'); ?>" name="hours[<?php echo (int) $i; ?>][1]" value="<?php echo esc_attr($slot[1] ?? ''); ?>">
                                        </div>
                                        <span class="ksks-day-off" hidden>Nghỉ</span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    </div>
                </section>

                <section class="ksks-panel" id="ksks-quick">
                    <div class="ksks-section-title"><div><h2>Câu hỏi nhanh</h2><p>Chỉnh câu hỏi và câu trả lời tự động theo thứ tự hiển thị trong widget.</p></div></div>
                    <div class="ksks-card ksks-stack">
                        <input type="hidden" name="quick_editor" value="1">
                        <div class="ksks-quick-list" id="ksks-quick-list">
                            <?php foreach (array_values($s['quick']) as $i => $quick) : ?>
                                <?php self::quick_fields((string) $i, $quick); ?>
                            <?php endforeach; ?>
                        </div>
                        <p class="ksks-hint" id="ksks-quick-empty" <?php echo $s['quick'] ? 'hidden' : ''; ?>>Widget sẽ ẩn mục Câu hỏi nhanh khi danh sách trống.</p>
                        <div class="ksks-quick-create">
                            <button type="button" class="ksks-button ksks-add" id="ksks-add-quick" hidden><span aria-hidden="true">+</span> Thêm câu hỏi</button>
                        </div>
                        <label class="ksks-field ksks-date">Ngày đối chiếu chính sách
                            <input name="quick_verified" type="text" placeholder="YYYY-MM-DD" value="<?php echo esc_attr($s['quick_verified']); ?>">
                        </label>
                        <template id="ksks-quick-template"><?php self::quick_fields('', []); ?></template>
                    </div>
                </section>

                <section class="ksks-panel" id="ksks-data">
                    <div class="ksks-section-title"><div><h2>Dữ liệu và email</h2><p>Đặt thời gian lưu hội thoại và email nhận thông báo nội bộ.</p></div></div>
                    <div class="ksks-card ksks-stack">
                        <h3>Thông báo tin chưa đọc</h3>
                        <div class="ksks-twocol">
                            <label class="ksks-field">Email nhận thông báo
                                <input name="notify_email" type="email" value="<?php echo esc_attr($s['notify_email']); ?>" autocomplete="email">
                            </label>
                            <label class="ksks-field">Gửi sau bao nhiêu phút
                                <input name="notify_email_after_min" type="number" min="0" step="1" required value="<?php echo (int) $s['notify_email_after_min']; ?>">
                                <small>Nhập 0 để tắt thông báo qua email.</small>
                            </label>
                        </div>
                    </div>
                    <div class="ksks-card ksks-stack">
                        <h3>Thời gian lưu hội thoại</h3>
                        <div class="ksks-twocol">
                            <label class="ksks-field">Khách vãng lai (ngày)
                                <input name="retention_anon_days" type="number" min="7" step="1" required value="<?php echo (int) $s['retention_anon_days']; ?>">
                            </label>
                            <label class="ksks-field">Khách có email hoặc đơn (ngày)
                                <input name="retention_known_days" type="number" min="30" step="1" required value="<?php echo (int) $s['retention_known_days']; ?>">
                            </label>
                        </div>
                    </div>
                    <div class="ksks-card ksks-danger">
                        <label class="ksks-toggle"><input type="checkbox" name="delete_on_uninstall" value="1" <?php checked($s['delete_on_uninstall']); ?>><span>Xóa dữ liệu khi gỡ plugin<small>Bật tùy chọn này sẽ xóa toàn bộ hội thoại khi gỡ KSK Chat khỏi WordPress.</small></span></label>
                    </div>
                </section>
            </form>

            <section class="ksks-panel" id="ksks-integrations">
                <div class="ksks-section-title"><div><h2>Tích hợp</h2><p>Kết nối Telegram và kiểm tra tín hiệu cập nhật tin nhắn.</p></div></div>
                <div class="ksks-card ksks-stack">
                    <div class="ksks-card-title"><h3>Telegram</h3><span class="ksks-chip <?php echo $telegram ? 'is-online' : ''; ?>"><?php echo $telegram ? ($telegram_saved ? 'Đã lưu mã hóa' : 'Đọc từ wp-config.php') : ($telegram_saved ? 'Cần nhập lại cấu hình' : 'Chưa cấu hình'); ?></span></div>
                    <p class="ksks-hint">Dùng bot riêng trong supergroup đã bật Topics. Cấp quyền quản lý chủ đề cho bot rồi đăng ký webhook sau khi lưu.</p>
                    <?php if (!$telegram_secure) : ?>
                        <p class="ksks-hint">Để lưu cấu hình, máy chủ cần PHP OpenSSL và <code>AUTH_KEY</code> hoặc <code>KSKCHAT_TG_ENCRYPTION_KEY</code> hợp lệ trong <code>wp-config.php</code>.</p>
                    <?php elseif ($telegram_saved && !$telegram) : ?>
                        <p class="ksks-hint">Không đọc được cấu hình đã lưu. Nhập lại Bot Token, ID nhóm và ID người trả lời.</p>
                    <?php endif; ?>
                    <form class="ksks-stack" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" autocomplete="off">
                        <?php wp_nonce_field('kskchat_save_telegram', '_kskchat_telegram_nonce'); ?>
                        <input type="hidden" name="action" value="kskchat_save_telegram">
                        <div class="ksks-twocol">
                            <label class="ksks-field">Bot Token
                                <input type="password" name="telegram[token]" autocomplete="new-password" placeholder="<?php echo $telegram ? 'Để trống để giữ token hiện tại' : 'Token từ BotFather'; ?>" spellcheck="false">
                            </label>
                            <label class="ksks-field">ID nhóm Telegram
                                <input type="text" name="telegram[chat]" autocomplete="off" placeholder="-100…" spellcheck="false">
                            </label>
                            <label class="ksks-field">ID người được phép trả lời
                                <input type="text" name="telegram[admins]" autocomplete="off" placeholder="Ví dụ 123456789, 987654321" spellcheck="false">
                                <small>Tách các ID người dùng bằng dấu phẩy.</small>
                            </label>
                            <label class="ksks-field">Mã bí mật webhook
                                <input type="password" name="telegram[secret]" autocomplete="new-password" placeholder="<?php echo $telegram ? 'Để trống để giữ mã hiện tại' : 'Tự tạo nếu để trống'; ?>" spellcheck="false">
                            </label>
                        </div>
                        <?php if ($telegram) : ?>
                            <p class="ksks-hint">Các trường đã lưu được ẩn. Để trống trường muốn giữ nguyên.</p>
                        <?php endif; ?>
                        <div><button type="submit" class="ksks-button ksks-primary" <?php disabled(!$telegram_secure); ?>>Lưu cấu hình Telegram</button></div>
                    </form>
                    <form class="ksks-webhook" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <?php wp_nonce_field('kskchat_webhook'); ?>
                        <input type="hidden" name="action" value="kskchat_webhook">
                        <button type="submit" class="ksks-button" <?php disabled(!$telegram); ?>>Đăng ký webhook Telegram</button>
                    </form>
                    <form class="ksks-stack" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <?php wp_nonce_field('kskchat_test_telegram', '_kskchat_test_telegram_nonce'); ?>
                        <input type="hidden" name="action" value="kskchat_test_telegram">
                        <div><button type="submit" class="ksks-button" <?php disabled(!$telegram); ?>>Gửi tin kiểm tra Telegram</button></div>
                        <p class="ksks-hint">Tạo một Topic kiểm tra và gửi một tin mẫu vào nhóm đã cài đặt.</p>
                    </form>
                    <?php if (!empty($telegram_error['message'])) : ?>
                        <div class="ksks-alert is-error">
                            <strong>Lỗi chuyển tiếp gần nhất · #<?php echo (int) $telegram_error['conv']; ?></strong>
                            <p><?php echo esc_html($telegram_error['message']); ?></p>
                            <small><?php echo esc_html(wp_date('d/m/Y H:i', (int) $telegram_error['at'])); ?></small>
                        </div>
                    <?php endif; ?>
                </div>
                <details class="ksks-card ksks-advanced">
                    <summary>Chẩn đoán kỹ thuật</summary>
                    <dl class="ksks-diagnostics">
                        <div><dt>Tín hiệu cập nhật</dt><dd><?php echo $redis ? 'Redis' : 'Tệp cục bộ'; ?></dd></div>
                        <div><dt>Thư mục cấu hình</dt><dd><code><?php echo esc_html(basename(KSKChat_Signal::dir())); ?></code></dd></div>
                    </dl>
                </details>
            </section>
        </div>
    </div>
    <footer class="ksks-save">
        <p id="ksks-save-status" role="status">Thay đổi được áp dụng sau khi lưu.</p>
        <button class="ksks-button ksks-primary" type="submit" form="ksks-form">Lưu cài đặt</button>
    </footer>
</div>
