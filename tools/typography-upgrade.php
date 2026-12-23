<?php
/** Upgrade existing Elementor typography without rebuilding content. Pass [apply]. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! current_user_can( 'manage_options' ) ) { exit; }
$apply = in_array( 'apply', $args ?? array(), true );
$backup_key = '_chidemoon_before_peyda';
$kit = \Elementor\Plugin::$instance->kits_manager->get_active_kit();
$settings = get_post_meta( $kit->get_main_id(), '_elementor_page_settings', true );
$updated = is_array( $settings ) ? $settings : array();
// Cover kit presets, nested widgets and repeater typography without touching copy or weights.
$replace_family = static function ( &$value, $key ): void {
	if ( is_string( $key ) && preg_match( '/(?:^|_)font_family(?:_(?:mobile|tablet)(?:_extra)?|_laptop|_widescreen)?$/', $key )
		&& is_string( $value ) && 'yekanbakh' === strtolower( str_replace( array( ' ', '-' ), '', $value ) ) ) {
		$value = 'Peyda';
	}
};
array_walk_recursive( $updated, $replace_family );
if ( $updated !== $settings ) {
	WP_CLI::log( 'Update active kit typography.' );
	if ( $apply ) {
		add_post_meta( $kit->get_main_id(), $backup_key . '_kit', $settings, true );
		if ( false === $kit->save( array( 'settings' => $updated ) ) ) { WP_CLI::error( 'Kit save failed.' ); }
	}
}
$ids = get_posts( array( 'post_type' => array( 'page', 'post', 'product', 'chidemoon_look', 'elementor_library' ), 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1, 'fields' => 'ids' ) );
$count = 0;
foreach ( $ids as $id ) {
	$raw = get_post_meta( $id, '_elementor_data', true );
	$nodes = is_string( $raw ) ? json_decode( $raw, true ) : null;
	if ( ! is_array( $nodes ) ) { continue; }
	$before = $nodes;
	array_walk_recursive( $nodes, $replace_family );
	if ( $nodes === $before ) { continue; }
	++$count;
	WP_CLI::log( 'Update document ' . $id . ': ' . get_the_title( $id ) );
	if ( $apply ) {
		add_post_meta( $id, $backup_key, wp_slash( $raw ), true );
		$doc = \Elementor\Plugin::$instance->documents->get( $id, false );
		if ( ! $doc || false === $doc->save( array( 'elements' => $nodes ) ) ) { WP_CLI::error( 'Document save failed: ' . $id ); }
	}
}
if ( $apply ) { \Elementor\Plugin::$instance->files_manager->clear_cache(); }
WP_CLI::success( ( $apply ? 'Applied' : 'Preview' ) . ': ' . $count . ' documents; custom families and other settings preserved.' );
