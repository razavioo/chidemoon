<?php
defined( 'ABSPATH' ) || exit;

add_action( 'init', static function () {
    global $wpdb;
    if ( get_option( 'ch_feedback_schema' ) ) { return; }
    $table = $wpdb->prefix . 'ch_look_votes';
    $sql = "CREATE TABLE IF NOT EXISTS $table (
        look_id bigint unsigned NOT NULL,
        visitor char(64) NOT NULL,
        vote tinyint NOT NULL,
        changed_at datetime NOT NULL,
        PRIMARY KEY (look_id,visitor),
        KEY preferences (visitor,vote)
    ) " . $wpdb->get_charset_collate();
    if ( false !== $wpdb->query( $sql ) ) { update_option( 'ch_feedback_schema', 1, false ); }
} );

add_action( 'wp_enqueue_scripts', static function () {
    foreach ( array( 'css', 'js' ) as $ext ) {
        $path = "assets/$ext/look-feedback.$ext";
        $enqueue = 'js' === $ext ? 'wp_enqueue_script' : 'wp_enqueue_style';
        $enqueue( 'ch-look-feedback', CHIDEMOON_CORE_URL . $path, array(), filemtime( CHIDEMOON_CORE_DIR . $path ), 'js' === $ext ? true : 'all' );
    }
    wp_add_inline_script( 'ch-look-feedback', 'window.chFeedback=' . wp_json_encode( array(
        'endpoint' => rest_url( 'chidemoon-core/v1/looks/feedback' ),
        'id' => is_singular( 'chidemoon_look' ) ? get_queried_object_id() : 0,
    ) ) . ';', 'before' );
}, 60 );

add_action( 'rest_api_init', static function () {
    register_rest_route( 'chidemoon-core/v1', '/looks/feedback', array(
        'methods' => 'POST', 'permission_callback' => '__return_true',
        'callback' => 'chidemoon_look_feedback',
    ) );
} );

function chidemoon_look_feedback( WP_REST_Request $request ) {
    global $wpdb;
    $data = $request->get_json_params();
    $token = $data['visitor'] ?? '';
    $items = $data['ids'] ?? null;
    $bad = new WP_Error( 'invalid_feedback', 'Invalid request', array( 'status' => 400 ) );
    if ( ! is_string( $token ) || ! preg_match( '/^[a-zA-Z0-9-]{16,80}$/D', $token )
        || ! is_array( $items ) || ! $items || count( $items ) > 40 ) { return $bad; }
    $ids = array();
    foreach ( $items as $item ) {
        if ( ! is_int( $item ) || $item < 1 ) { return $bad; }
        $ids[] = $item;
    }
    $list = implode( ',', $ids );
    $valid = $wpdb->get_results( "SELECT ID,comment_count FROM $wpdb->posts WHERE ID IN ($list)
        AND post_status='publish' AND post_type='chidemoon_look' AND post_password=''" );
    if ( ! $valid ) { return $bad; }
    $table = $wpdb->prefix . 'ch_look_votes';
    $visitor = hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
    if ( array_key_exists( 'vote', $data ) ) {
        $vote = $data['vote'];
        if ( count( $items ) !== 1 || ! in_array( $vote, array( -1, 0, 1 ), true ) ) { return $bad; }
        if ( $request->get_header( 'origin' ) !== untrailingslashit( home_url() ) ) { return $bad; }
        $ok = $vote ? $wpdb->query( $wpdb->prepare(
            "INSERT INTO $table (look_id,visitor,vote,changed_at) VALUES (%d,%s,%d,UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE vote=VALUES(vote),changed_at=UTC_TIMESTAMP()", $ids[0], $visitor, $vote
        ) ) : $wpdb->delete( $table, array( 'look_id' => $ids[0], 'visitor' => $visitor ) );
        if ( false === $ok ) { return new WP_Error( 'write_failed', 'Vote failed', array( 'status' => 500 ) ); }
    }
    $out = array();
    foreach ( $valid as $row ) {
        $out[$row->ID] = array( 'comments' => (int) $row->comment_count, 'views' => 0, 'up' => 0, 'down' => 0, 'mine' => 0 );
    }
    $list = implode( ',', array_keys( $out ) );
    foreach ( $wpdb->get_results( "SELECT look_id,COUNT(*) n FROM {$wpdb->prefix}ch_look_views WHERE look_id IN ($list) GROUP BY look_id" ) as $row ) {
        $out[$row->look_id]['views'] = (int) $row->n;
    }
    foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT look_id,SUM(vote=1) likes,SUM(vote=-1) dislikes,
        SUM(IF(visitor=%s,vote,0)) mine FROM $table WHERE look_id IN ($list) GROUP BY look_id", $visitor ) ) as $row ) {
        $out[$row->look_id]['up'] = (int) $row->likes;
        $out[$row->look_id]['down'] = (int) $row->dislikes;
        $out[$row->look_id]['mine'] = (int) $row->mine;
    }
    return new WP_REST_Response( $out, 200, array( 'Cache-Control' => 'private, no-store' ) );
}


add_filter( 'the_content', static function ( $html ) {
    if ( ! is_singular( 'chidemoon_look' ) || ! str_contains( $html, 'ch-look-grid' ) ) { return $html; }
    $tags = new WP_HTML_Tag_Processor( $html );
    if ( ! $tags->next_tag( array( 'class_name' => 'ch-look-grid' ) ) ) { return $html; }
    while ( $tags->next_tag( 'a' ) ) {
        $url = $tags->get_attribute( 'href' );
        if ( ! is_string( $url ) || ! str_contains( $url, '/looks/' ) ) { continue; }
        $id = url_to_postid( $url );
        if ( $id ) { $tags->set_attribute( 'data-related-look', $id ); }
    }
    return $tags->get_updated_html();
}, 999 );