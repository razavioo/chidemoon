<?php
/**
 * Redirect the retired duplicate style archive to the primary style.
 */
add_action('template_redirect', static function () {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (!is_string($path) || !preg_match('~^/chidemoon_style/neoclassic(/.*)?$~', $path, $matches)) {
        return;
    }
    $target = home_url('/chidemoon_style/neoclassical' . ($matches[1] ?? '/'));
    if (!empty($_SERVER['QUERY_STRING'])) {
        $target .= '?' . $_SERVER['QUERY_STRING'];
    }
    wp_safe_redirect($target, 301, 'Chidemoon style consolidation');
    exit;
}, 1);
