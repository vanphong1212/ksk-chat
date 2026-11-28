<?php
defined('ABSPATH') || exit;

$appearance = KSKChat_Appearance::clean($s['appearance'] ?? []);
$devices = ['mobile' => 'Mobile', 'tablet' => 'Tablet', 'desktop' => 'Desktop'];
$choices = [
    'side' => ['Position', ['left' => 'Bottom left', 'right' => 'Bottom right']],
    'launcher' => ['Launcher style', ['text' => 'Icon and text', 'icon' => 'Icon only']],
    'layout' => ['Chat window', ['compact' => 'Compact', 'large' => 'Wide', 'fullscreen' => 'Full screen']],
];
?>
<section class="ksks-panel" id="ksks-appearance">
    <div class="ksks-section-title">
        <div><h2>Appearance</h2><p>Customize your brand colors and chat layout for each screen size.</p></div>
    </div>
    <div class="ksks-card ksks-stack">
        <h3>Colors and button label</h3>
        <div class="ksks-appearance-brand">
            <label class="ksks-field">Primary color
                <input type="color" name="appearance[brand]" value="<?php echo esc_attr($appearance['brand']); ?>">
            </label>
            <label class="ksks-field">Accent color
                <input type="color" name="appearance[accent]" value="<?php echo esc_attr($appearance['accent']); ?>">
            </label>
            <label class="ksks-field">Chat button label
                <input type="text" name="appearance[label]" maxlength="32" value="<?php echo esc_attr($appearance['label']); ?>">
            </label>
        </div>
    </div>
    <div class="ksks-card ksks-stack">
        <h3>Device settings</h3>
        <div class="ksks-appearance-switch" role="group" aria-label="Preview device" hidden>
            <?php foreach ($devices as $key => $label) : ?>
                <button class="ksks-button" type="button" data-device="<?php echo esc_attr($key); ?>" aria-controls="ksks-device-<?php echo esc_attr($key); ?>" aria-pressed="false"><?php echo esc_html($label); ?></button>
            <?php endforeach; ?>
        </div>
        <div class="ksks-appearance-grid">
            <div class="ksks-stack">
                <?php foreach ($devices as $key => $label) : ?>
                    <fieldset class="ksks-fieldset ksks-device-fields" id="ksks-device-<?php echo esc_attr($key); ?>" data-profile="<?php echo esc_attr($key); ?>">
                        <legend><?php echo esc_html($label); ?></legend>
                        <?php foreach ($choices as $name => [$title, $options]) : ?>
                            <label class="ksks-field"><?php echo esc_html($title); ?>
                                <select name="appearance[<?php echo esc_attr($key); ?>][<?php echo esc_attr($name); ?>]">
                                    <?php foreach ($options as $value => $text) : ?>
                                        <option value="<?php echo esc_attr($value); ?>" <?php selected($appearance[$key][$name], $value); ?>><?php echo esc_html($text); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        <?php endforeach; ?>
                        <label class="ksks-field">Bottom spacing (px)
                            <input type="number" name="appearance[<?php echo esc_attr($key); ?>][bottom]" min="12" max="96" step="1" required value="<?php echo (int) $appearance[$key]['bottom']; ?>">
                            <small>Adjust the spacing if the launcher overlaps navigation or another button.</small>
                        </label>
                    </fieldset>
                <?php endforeach; ?>
            </div>
            <div class="ksks-appearance-preview" hidden>
                <h4>Preview</h4>
                <div class="ksks-demo-screen" data-preview-device="mobile">
                    <div class="ksks-demo-page" aria-hidden="true"><span></span><span></span><span></span></div>
                    <button class="ksks-demo-trigger" type="button" aria-haspopup="dialog" aria-expanded="true" aria-controls="ksks-demo-chat">
                        <span class="dashicons dashicons-format-chat" aria-hidden="true"></span><span data-demo-label></span>
                    </button>
                    <div class="ksks-demo-chat" id="ksks-demo-chat" role="dialog" aria-label="Chat window preview">
                        <header><span class="ksks-demo-mark" aria-hidden="true"></span><strong></strong><button type="button" aria-label="Minimize preview">×</button></header>
                        <div class="ksks-demo-thread"><p data-demo-greeting></p></div>
                        <div class="ksks-demo-compose" aria-hidden="true"><span>Write a message…</span><b>Send</b></div>
                    </div>
                </div>
            </div>
        </div>
        <p class="ksks-hint">Mobile: below 521 px. Tablet: 521–1023 px. Desktop: 1024 px and up.</p>
    </div>
</section>
