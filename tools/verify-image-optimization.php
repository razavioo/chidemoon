<?php
/** Verify responsive media files and report attachments still served by WordPress. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! current_user_can( 'manage_options' ) ) { exit( 1 ); }

$uploads = wp_get_upload_dir();
$media = get_posts( array(
 'post_type' => 'attachment',
 'post_status' => 'inherit',
 'post_mime_type' => array( 'image/jpeg', 'image/png', 'image/webp', 'image/avif' ),
 'posts_per_page' => -1,
 'fields' => 'ids',
) );
$optimized = 0;
$variants = 0;
$bytes = 0;
$invalid = array();
$missing = array();
foreach ( $media as $id ) {
 $entry = Chidemoon_Core_Responsive_Images::entry( $id );
 if ( empty( $entry['variants'] ) ) {
  $missing[] = $id;
  continue;
 }
 ++$optimized;
 foreach ( $entry['variants'] as $variant ) {
  $prefix = trailingslashit( wp_parse_url( $uploads['baseurl'], PHP_URL_PATH ) );
  $url_path = (string) wp_parse_url( $variant['url'], PHP_URL_PATH );
  $file = str_starts_with( $url_path, $prefix ) ? trailingslashit( $uploads['basedir'] ) . rawurldecode( substr( $url_path, strlen( $prefix ) ) ) : '';
  $size = is_file( $file ) ? wp_getimagesize( $file ) : false;
  if ( ! $size || $size[0] !== (int) $variant['width'] || $size[1] !== (int) $variant['height'] || $size['mime'] !== 'image/webp' ) {
   $invalid[] = array( 'id' => $id, 'url' => $variant['url'] );
  } else {
   $bytes += filesize( $file );
  }
  ++$variants;
 }
}

$references = 0;
$missing_products = array();
$missing_lookup = array_fill_keys( $missing, true );
foreach ( get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $product_id ) {
 $images = array_merge( array( get_post_thumbnail_id( $product_id ) ), explode( ',', get_post_meta( $product_id, '_product_image_gallery', true ) ) );
 foreach ( array_filter( array_map( 'absint', $images ) ) as $image_id ) {
  ++$references;
  if ( isset( $missing_lookup[ $image_id ] ) ) {
   $missing_products[ $image_id ] = array( 'product' => $product_id, 'image' => $image_id );
  }
 }
}

WP_CLI::log( wp_json_encode( array(
 'optimizedImages' => $optimized,
 'variants' => $variants,
 'variantBytes' => $bytes,
 'invalidVariants' => $invalid,
 'productImageReferences' => $references,
 'missingProductImages' => array_values( $missing_products ),
 'rasterAttachments' => count( $media ),
 'missingMediaImages' => $missing,
), JSON_UNESCAPED_SLASHES ) );
