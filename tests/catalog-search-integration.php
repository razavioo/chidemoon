<?php
// Run inside the WordPress container with php from the WordPress root.
if ( PHP_SAPI !== 'cli' ) { exit; }
require 'wp-load.php';

function catalog_search_ids( string $phrase ): array {
	global $wp_query, $wp_the_query;
	$wp_query = $wp_the_query = new WP_Query();
	$wp_query->query( array( 's'=>$phrase, 'fields'=>'ids', 'nopaging'=>true ) );
	return $wp_query->posts;
}

$terms = get_terms( array( 'taxonomy'=>'product_cat', 'hide_empty'=>true ) );
if ( is_wp_error( $terms ) || ! $terms ) { throw new RuntimeException( 'Missing catalog' ); }
foreach ( $terms as $term ) {
	$products = get_posts( array(
		'post_type'=>'product', 'numberposts'=>-1, 'fields'=>'ids',
		'tax_query'=>array( array( 'taxonomy'=>'product_cat', 'terms'=>array( $term->term_id ) ) ),
	) );
	foreach ( array_diff( $products, catalog_search_ids( $term->name ) ) as $id ) {
		if ( ! has_term( 'exclude-from-search', 'product_visibility', $id )
			&& Chidemoon_Core_Affiliate::is_publicly_eligible( wc_get_product( $id ) ) ) {
			throw new RuntimeException( "Missing $id for $term->name" );
		}
	}
}
foreach ( array( 'میز عسلی'=>'میزعسلی', 'کوسن'=>'كوسن', 'تخت خواب'=>'تخت‌خواب', 'مبل ۸ نفره'=>'مبل 8 نفره' ) as $a=>$b ) {
	$x = catalog_search_ids( $a );
	$y = catalog_search_ids( $b );
	sort( $x );
	sort( $y );
	if ( ! $x || $x !== $y ) { throw new RuntimeException( "Mismatch $a / $b" ); }
}
echo count( $terms ) . " categories and spelling checks passed\n";
