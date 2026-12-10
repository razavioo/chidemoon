<?php
add_action('template_redirect', static function () {
    $base = '/product-category/home-appliance/small-home-appliances/';
    $path = wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (!is_string($path) || rtrim($path, '/') !== $base . 'drink-maker/tea-maker') {
        return;
    }
    wp_safe_redirect(home_url($base . 'tea-maker/'), 301);
    exit;
}, 0);
