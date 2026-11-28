<?php
defined('ABSPATH') || exit;

add_filter('update_plugins_github.com', static function ($update, $data, $file) {
    if ($file !== plugin_basename(KSKCHAT_FILE)) {
        return $update;
    }
    $uri = $data['UpdateURI'] ?? '';
    $repo = defined('KSKCHAT_GITHUB_REPO') ? KSKCHAT_GITHUB_REPO : '';
    if (!defined('KSKCHAT_GITHUB_REPO') && str_starts_with($uri, 'https://github.com/')) {
        $repo = substr($uri, strlen('https://github.com/'));
    }
    if (!is_string($repo) || !preg_match('~^[A-Za-z0-9-]+/[A-Za-z0-9_-][A-Za-z0-9._-]*$~D', $repo)) {
        return $update;
    }
    $response = wp_safe_remote_get("https://api.github.com/repos/$repo/releases/latest", ['timeout' => 6]);
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return $update;
    }
    $release = json_decode(wp_remote_retrieve_body($response), true);
    $tag = $release['tag_name'] ?? '';
    if (!preg_match('/^v?([0-9]+[.][0-9]+[.][0-9]+)$/D', $tag, $parts)
        || !empty($release['draft']) || !empty($release['prerelease'])) {
        return $update;
    }
    $asset = "ksk-chat-{$parts[1]}.zip";
    foreach ($release['assets'] ?? [] as $item) {
        if (($item['name'] ?? '') === $asset && ($item['state'] ?? '') === 'uploaded') {
            return ['slug' => 'ksk-chat', 'version' => $parts[1],
                'icons' => ['1x' => KSKCHAT_URL . 'assets/icon-128.png', '2x' => KSKCHAT_URL . 'assets/icon-256.png'],
                'url' => "https://github.com/$repo/releases/tag/$tag",
                'package' => "https://github.com/$repo/releases/download/$tag/$asset"];
        }
    }
    return $update;
}, 10, 3);
