<?php
declare(strict_types=1);

define( 'ABSPATH', __DIR__ );

class WC_Product {
	public function __construct(
		private int $id,
		private string $review_state = 'reviewed',
		private string $destination = 'https://seller.example/product',
		private string $native_url = '',
		private string $source_key = '',
		private array $source_aliases = array()
	) {}
	public function get_id(): int { return $this->id; }
	public function is_type( string $type ): bool { return 'external' === $type; }
	public function get_meta( string $key, bool $single = true ): string|array {
		return match ( $key ) {
			Chidemoon_Core_Affiliate::META_REVIEW_STATE => $this->review_state,
			Chidemoon_Core_Affiliate::META_AFFILIATE_URL => $this->destination,
			'_product_url' => $this->native_url,
			Chidemoon_Core_Affiliate::META_SOURCE_KEY => $this->source_key,
			'_chidemoon_source_aliases' => $this->source_aliases,
			default => '',
		};
	}
}

function get_post_status( int $id ): string { return 'publish'; }
function get_permalink( int $id ): string { return '/product/' . $id . '/'; }
function home_url( string $path ): string { return $path; }
function wp_parse_url( string $url, int $component = -1 ) { return parse_url( $url, $component ); }
function esc_url_raw( string $url, array $protocols ): string { return $url; }
function wc_get_product( int $id ) { return $GLOBALS['affiliate_test_products'][ $id ] ?? false; }
function add_query_arg( array $args, string $url ): string { return $url . '?' . http_build_query( $args ); }

require __DIR__ . '/../plugins/chidemoon-core/includes/class-chidemoon-core-affiliate.php';

function check( bool $condition, string $message ): void {
	if ( ! $condition ) throw new RuntimeException( $message );
}

$reviewed = new WC_Product( 10 );
$unreviewed = new WC_Product( 11, 'draft' );
$basalam_destination = 'https://basalam.com/parselectronic1/product/25688211?variant=1234';
$basalam = new WC_Product( 12, 'reviewed', $basalam_destination, source_aliases: array( 'kalahamoon:123:base' ) );
$legacy_basalam = new WC_Product( 13, 'reviewed', '', 'https://www.basalam.com/p/12345', 'kalahamoon:456:base' );
$similar_host = new WC_Product( 14, 'reviewed', 'https://basalam.com.example.org/p/12345', source_key: 'kalahamoon:789:base' );
$manual_basalam = new WC_Product( 15, 'reviewed', 'https://basalam.com/p/12345', source_aliases: array( 'basalam:12345' ) );
$digikala = new WC_Product( 16, 'reviewed', 'https://www.digikala.com/product/dkp-123/', source_key: 'kalahamoon:999:base' );
$GLOBALS['affiliate_test_products'] = array( 10 => $reviewed, 11 => $unreviewed, 12 => $basalam, 13 => $legacy_basalam, 14 => $similar_host, 15 => $manual_basalam, 16 => $digikala );

check( 'https://seller.example/product?utm_source=chidemoon&utm_medium=affiliate&utm_campaign=chidemoon_product_10' === Chidemoon_Core_Affiliate::use_tracking_url_for_product_cta( 'https://seller.example/product', $reviewed ), 'Reviewed offer uses tracked seller destination.' );
check( '_blank' === Chidemoon_Core_Affiliate::open_product_cta_in_new_tab( array(), $reviewed )['attributes']['target'], 'Reviewed offer opens the seller in a new tab.' );
check( '/product/11/' === Chidemoon_Core_Affiliate::use_tracking_url_for_product_cta( 'https://seller.example/product', $unreviewed ), 'Unreviewed offer opens its detail page rather than a rejected redirect.' );
check( array() === Chidemoon_Core_Affiliate::open_product_cta_in_new_tab( array(), $unreviewed ), 'Unreviewed detail destination stays in the current tab.' );

foreach ( array( $basalam, $legacy_basalam ) as $product ) {
	$destination = Chidemoon_Core_Affiliate::get_affiliate_url( $product );
	$link = Chidemoon_Core_Affiliate::use_tracking_url_for_product_cta( $destination, $product );
	check( 'a.bslm.ir' === parse_url( $link, PHP_URL_HOST ), 'Basalam CTA uses the official tracker.' );
	check( str_starts_with( parse_url( $link, PHP_URL_PATH ), '/api/v1/tracking/click/g/' ), 'Basalam CTA uses the public tracking endpoint.' );
	parse_str( parse_url( $link, PHP_URL_QUERY ), $query );
	check( array( 'b64' => base64_encode( $destination ) ) === $query, 'Basalam CTA preserves the full product destination.' );
}
check( str_starts_with( Chidemoon_Core_Affiliate::tracking_url( 14 ), 'https://basalam.com.example.org/' ), 'Similar domains do not use Basalam attribution.' );
check( 'basalam.com' === parse_url( Chidemoon_Core_Affiliate::tracking_url( 15 ), PHP_URL_HOST ), 'Basalam products without Kalahamoon provenance keep their direct destination.' );
check( 'www.digikala.com' === parse_url( Chidemoon_Core_Affiliate::tracking_url( 16 ), PHP_URL_HOST ), 'Kalahamoon products from other merchants keep their direct destination.' );
check( '' === Chidemoon_Core_Affiliate::tracking_url( 99 ), 'Missing products have no tracking URL.' );

echo "Affiliate archive CTA checks passed.\n";
