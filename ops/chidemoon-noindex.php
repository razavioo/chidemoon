<?php
/** Plugin Name: Chidemoon Noindex */
add_filter('robots_txt', static function ($output) {
    return preg_replace('~^Disallow:[ \t]*/[ \t]*\r?$~m', '', $output);
}, PHP_INT_MAX);
add_filter('rank_math/frontend/robots', static function ($robots) {
    $robots['index'] = 'noindex';
    return $robots;
}, PHP_INT_MAX);
add_action('send_headers', static function () {
    header('X-Robots-Tag: noindex', true);
});