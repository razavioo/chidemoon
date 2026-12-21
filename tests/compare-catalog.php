<?php
/** Run via wp eval-file tests/compare-catalog.php, or PHP CLI from WordPress root. */
if ( PHP_SAPI !== 'cli' ) { exit( 1 ); }
if ( ! defined( 'ABSPATH' ) ) { require 'wp-load.php'; }
global $wpdb;
$ids = $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_type='product' AND post_status='publish' ORDER BY ID" );
$groups = $errors = $thin = [];
foreach ( array_chunk( $ids, 80 ) as $chunk ) {
	update_object_term_cache( $chunk, 'product' );
	foreach ( $chunk as $id ) {
		$terms = get_the_terms( $id, 'product_cat' ) ?: [];
		$groups[ is_array( $terms ) ? ( end( $terms )->term_id ?? 0 ) : 0 ][] = $id;
	}
}
$tables = 0;
foreach ( $groups as $group ) {
	foreach ( array_chunk( $group, Chidemoon_Core_Compare::MAX_PRODUCTS ) as $batch ) {
		$products = array_map( 'wc_get_product', $batch );
		if ( in_array( false, $products, true ) ) { $errors[] = $batch; continue; }
		$html = Chidemoon_Core_Compare::render_comparison_table( $products );
		++$tables;
		preg_match_all( '~<th scope="row">([^<]+)</th>(.*?)</tr>~s', $html, $rows );
		$labels = $rows[1];
		$technical = array_diff( $labels, ['قیمت','موجودی','خرید','رنگ','سبک','جنس','فضای مناسب'] );
		if ( count( $technical ) > 6 || count( $labels ) !== count( array_unique( $labels ) )
			|| array_diff( ['قیمت','موجودی','خرید'], $labels ) ) { $errors[] = $batch; }
		if ( ! $technical ) { $thin[] = $batch; }
		foreach ( $rows[2] as $cells ) {
			$text = html_entity_decode( wp_strip_all_tags( $cells ), ENT_QUOTES, 'UTF-8' );
			if ( substr_count( $cells, '<td' ) !== count( $batch ) || preg_match( '/^[\s—-]*$/u', $text ) ) {
				$errors[] = $batch;
				break;
			}
		}
		if ( 0 === $tables % 20 ) { wp_cache_flush_runtime(); }
	}
}
echo wp_json_encode( [ 'products'=>count($ids), 'groups'=>count($groups), 'tables'=>$tables, 'errors'=>$errors, 'without_technical_rows'=>$thin ] );
exit( $errors || ! $ids ? 1 : 0 );
