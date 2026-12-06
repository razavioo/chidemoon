<?php
add_action('template_redirect', static function () {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (!is_string($path)) {
        return;
    }
    $redirects = [
        '/shop-the-look/room-terrace' => '/shopthelook/room/outdoor/',
        '/shop-the-look/style-neoclassic' => '/shopthelook/style/neoclassical/',
    ];
    $destination = $redirects[rtrim($path, '/')] ?? null;
    if (!$destination) {
        return;
    }
    $query = $_SERVER['QUERY_STRING'] ?? '';
    wp_safe_redirect(home_url($destination) . ($query !== '' ? '?' . $query : ''), 301, 'Chidemoon legacy pages');
    exit;
}, 0);
