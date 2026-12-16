<?php
/** Plugin Name: Chidemoon public sitemap policy */
defined( 'ABSPATH' ) || exit;

// Avoid stale page boundaries after bulk price updates. Keep the staging-wide
// noindex untouched; exclude individual opt-outs even during launch preparation.
add_filter( 'rank_math/sitemap/enable_caching', '__return_false' );
add_filter( 'option_rank-math-options-sitemap', static function ( $settings ) {
    $settings['items_per_page'] = 2000;
    $settings['tax_chidemoon_room_sitemap'] = 'off';
    $settings['tax_chidemoon_style_sitemap'] = 'off';
    return $settings;
} );
add_filter( 'rank_math/sitemap/post_type_archive_link', static function ( $url, $type ) {
    return in_array( $type, [ 'product', 'chidemoon_look' ], true ) ? false : $url;
}, 10, 2 );
add_filter( 'rank_math/sitemap/entry', static function ( $url, $type, $object ) {
    if ( empty( $url['loc'] ) ) { return $url; }
    $path = wp_parse_url( $url['loc'], PHP_URL_PATH );
    if ( wp_parse_url( $url['loc'], PHP_URL_QUERY ) ||
        preg_match( '~^/(my-account|cart|checkout|product-comparison|search|filter|go)(/|$)~', $path ) ) {
        return false;
    }
    if ( $object instanceof WP_Term ) {
        $target = get_term_meta( $object->term_id, '_ch_category_redirect', true );
        if ( $target && 'product_cat' === $object->taxonomy && get_term_by( 'slug', $target, 'product_cat' ) ) { return false; }
        if ( in_array( 'noindex', (array) get_term_meta( $object->term_id, 'rank_math_robots', true ), true ) ) { return false; }
    }
    // Rank Math also passes partial database rows (stdClass).
    if ( isset( $object->ID, $object->post_status ) ) {
        if ( 'publish' !== $object->post_status || ! empty( $object->post_password ) ||
            in_array( 'noindex', (array) get_post_meta( $object->ID, 'rank_math_robots', true ), true ) ) { return false; }
        $canonical = get_post_meta( $object->ID, 'rank_math_canonical_url', true );
        if ( $canonical && untrailingslashit( $canonical ) !== untrailingslashit( $url['loc'] ) ) { return false; }
        if ( class_exists( 'Chidemoon_Core_Look_Pages' ) && preg_match( '~^/shopthelook/(room|style)/~', $path ) ) {
            $term = get_term( (int) get_post_meta( $object->ID, Chidemoon_Core_Look_Pages::META, true ) );
            if ( ! $term || is_wp_error( $term ) || ! get_posts( [
                'post_type' => 'chidemoon_look', 'post_status' => 'publish',
                'fields' => 'ids', 'numberposts' => 1, 'has_password' => false,
                'tax_query' => [ [ 'taxonomy' => $term->taxonomy, 'terms' => [ $term->term_id ] ] ],
            ] ) ) { return false; }
        }
    }
    return $url;
}, 99, 3 );
