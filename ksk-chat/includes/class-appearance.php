<?php
defined('ABSPATH') || exit;

/** Appearance shared by the admin preview and the cacheable storefront launcher. */
final class KSKChat_Appearance {
    const DEVICES = ['mobile', 'tablet', 'desktop'];

    public static function defaults(): array {
        return [
            'brand' => '#1e1c17', 'accent' => '#f4c452', 'label' => 'Chat with us',
            'mobile' => ['side' => 'right', 'layout' => 'fullscreen', 'launcher' => 'text', 'bottom' => 18],
            'tablet' => ['side' => 'right', 'layout' => 'compact', 'launcher' => 'text', 'bottom' => 18],
            'desktop' => ['side' => 'right', 'layout' => 'compact', 'launcher' => 'text', 'bottom' => 18],
        ];
    }

    public static function clean($input, ?array $previous = null): array {
        $input = is_array($input) ? $input : [];
        $settings = $previous ?? self::defaults();
        foreach (['brand', 'accent'] as $color) {
            $value = $input[$color] ?? '';
            if (is_string($value) && preg_match('/^#[0-9a-f]{6}$/iD', $value)) {
                $settings[$color] = strtolower($value);
            }
        }
        if (isset($input['label']) && is_string($input['label'])) {
            $settings['label'] = mb_substr(sanitize_text_field($input['label']), 0, 32) ?: 'Chat with us';
        }
        foreach (self::DEVICES as $device) {
            $profile = $input[$device] ?? [];
            foreach (['side' => ['left', 'right'], 'layout' => ['compact', 'large', 'fullscreen'], 'launcher' => ['text', 'icon']] as $key => $choices) {
                if (in_array($profile[$key] ?? null, $choices, true)) {
                    $settings[$device][$key] = $profile[$key];
                }
            }
            $bottom = filter_var($profile['bottom'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 12, 'max_range' => 96]]);
            if ($bottom !== false) {
                $settings[$device]['bottom'] = $bottom;
            }
        }
        return $settings;
    }

    public static function foreground(string $hex): string {
        $rgb = array_map(static function ($pair) {
            $value = hexdec($pair) / 255;
            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));
        return 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2] >= 0.179 ? '#000' : '#fff';
    }

    /** Only emit overrides so the default cached launcher stays small. */
    public static function css(array $settings): string {
        $defaults = self::defaults();
        $selector = '#kskc-btn,#kskc-panel';
        $colors = '';
        foreach (['brand', 'accent'] as $color) {
            if ($settings[$color] !== $defaults[$color]) {
                $colors .= "--ks-$color:" . $settings[$color] . ";--ks-$color-text:" . self::foreground($settings[$color]) . ';';
            }
        }
        $css = $colors ? "$selector{" . $colors . '--ks-icon:' . self::foreground($settings['brand']) . ';}' : '';
        $previous = $defaults['mobile'];
        foreach (['mobile' => 0, 'tablet' => 521, 'desktop' => 1024] as $device => $min) {
            $profile = $settings[$device];
            $vars = '';
            if ($profile['side'] !== $previous['side']) {
                $left = $profile['side'] === 'left';
                $vars .= '--ks-left:' . ($left ? '18px' : 'auto') . ';--ks-right:' . ($left ? 'auto' : '18px') . ';';
            }
            if ($profile['bottom'] !== $previous['bottom']) {
                $vars .= '--ks-bottom:' . $profile['bottom'] . 'px;';
            }
            if ($profile['launcher'] !== $previous['launcher']) {
                $vars .= '--ks-text:' . ($profile['launcher'] === 'icon' ? 'none' : 'inline') . ';';
            }
            if ($vars !== '') {
                $rule = "$selector{" . $vars . '}';
                $css .= $min ? "@media(min-width:{$min}px){" . $rule . '}' : $rule;
            }
            $previous = $profile;
        }
        return $css;
    }
}

