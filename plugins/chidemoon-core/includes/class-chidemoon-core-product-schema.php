<?php
defined( 'ABSPATH' ) || exit;

final class Chidemoon_Core_Product_Schema {
 private const CURRENCY = 'IRR';

 public static function register(): void {
  if ( ! is_product() || post_password_required() ) { return; }
  $product = wc_get_product( get_queried_object_id() );
  if ( ! $product || ! $product->is_type( 'external' ) ) { return; }

  add_filter( 'woocommerce_structured_data_product', '__return_empty_array', PHP_INT_MAX );
  foreach ( array( 'rank_math/json_ld', 'wpseo_schema_graph' ) as $hook ) {
   add_filter( $hook, array( self::class, 'exclude_products' ), PHP_INT_MAX );
  }
  add_action( 'wp_head', static function() use ( $product ) {
   $url = get_permalink( $product->get_id() );
   $description = wp_strip_all_tags( strip_shortcodes( $product->get_short_description() ) );
   if ( '' === trim( $description ) ) {
    $body = $product->get_description();
    if ( '[chidemoon_source_description]' === trim( $body ) ) {
     $body = (string) $product->get_meta( '_chidemoon_source_description' );
    }
    $description = wp_trim_words( wp_strip_all_tags( strip_shortcodes( $body ), true ), 60, '...' );
   }
   $data = array_filter( array(
    '@context' => 'https://schema.org',
    '@type' => 'Product',
    '@id' => $url . '#product',
    'url' => $url,
    'name' => wp_strip_all_tags( $product->get_name() ),
    'image' => wp_get_attachment_image_url( $product->get_image_id(), 'full' ),
    'description' => $description,
    'sku' => $product->get_sku(),
    'offers' => self::offer( $product ),
   ) );
   if ( $product->get_rating_count() && $product->get_average_rating() > 0 ) {
    $data['aggregateRating'] = array( '@type' => 'AggregateRating', 'ratingValue' => $product->get_average_rating(), 'ratingCount' => $product->get_rating_count() );
   }
   if ( empty( $data['offers'] ) && empty( $data['aggregateRating'] ) ) { return; }
   echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>';
  } );
 }

 public static function exclude_products( array $graph ): array {
  $filtered = array_filter( $graph, static fn( $node ) => ! in_array( 'Product', (array) ( $node['@type'] ?? null ), true ) );
  return array_is_list( $graph ) ? array_values( $filtered ) : $filtered;
 }

 public static function offer( WC_Product $product ): ?array {
  if ( get_post_meta( $product->get_id(), '_ch_variant_review', true ) ) { return null; }
  $observations = Chidemoon_Core_Commercial::observations( $product );
  $price = $observations['price'] ?? array();
  $stock = Chidemoon_Core_Commercial::availability( $product );
  // Allow one missed daily refresh for the displayed amount only.
  $timestamp = strtotime( $price['observedAt'] ?? '' );
  if ( 'withdrawn' === $stock || ! $timestamp || $timestamp > time() + 300
   || time() - $timestamp > 2 * Chidemoon_Core_Commercial::FRESHNESS_SECONDS ) {
   return null;
  }
  try {
   $amount = Chidemoon_Core_Source_Importer::convert_price( (string) $product->get_price(), get_woocommerce_currency(), self::CURRENCY );
   $source = Chidemoon_Core_Source_Importer::convert_price( (string) ( $price['current'] ?? '' ), $price['currency'] ?? '', self::CURRENCY );
  } catch ( InvalidArgumentException $error ) {
   return null;
  }
  if ( $amount <= 0 || $amount != $source ) { return null; }
  $offer = array(
   '@type' => 'Offer',
   'url' => get_permalink( $product->get_id() ),
   'price' => $amount,
   'priceCurrency' => self::CURRENCY,
  );
  if ( in_array( $stock, array( 'in_stock', 'out_of_stock' ), true )
   && Chidemoon_Core_Commercial::is_fresh( $observations['availability']['observedAt'] ?? null ) ) {
   $offer['availability'] = 'https://schema.org/' . ( 'in_stock' === $stock ? 'InStock' : 'OutOfStock' );
  }
  // The importer records one selected offer. Never attribute its price to other sellers.
  $names = array_unique( array_filter( get_post_meta( $product->get_id(), Chidemoon_Core_Affiliate::META_MERCHANT_NAME ), 'is_string' ) );
  if ( 1 === count( $names ) && trim( reset( $names ) ) !== '' ) {
   $offer['seller'] = array( '@type' => 'Organization', 'name' => trim( reset( $names ) ) );
  }
  return $offer;
 }
}
