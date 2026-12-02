<?php
/** Backfill responsive copies of existing WordPress attachments in batches. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! current_user_can( 'manage_options' ) ) { exit( 1 ); }

$args = $args ?? array();
$apply = in_array( 'apply', $args, true );
$positionals = array_values( array_filter( $args, 'ctype_digit' ) );
$offset = (int) ( $positionals[0] ?? 0 );
$limit = max( 1, (int) ( $positionals[1] ?? 250 ) );

if ( $apply && ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
 WP_CLI::error( 'Run this command with the WordPress PHP runtime and a WebP-capable image editor.' );
}

$media = array(
 'post_type' => 'attachment',
 'post_status' => 'inherit',
 'post_mime_type' => array( 'image/jpeg', 'image/png', 'image/webp', 'image/avif' ),
 'posts_per_page' => -1,
 'fields' => 'ids',
 'orderby' => 'ID',
 'order' => 'ASC',
);
$ids = get_posts( $media );
$rows = array();
$changed = false;

foreach ( array_slice( $ids, $offset, $limit ) as $id ) {
 $entry = Chidemoon_Core_Responsive_Images::entry( $id );
 $file = get_attached_file( $id );
 $row = array( 'id' => $id, 'file' => $file ? basename( $file ) : '', 'status' => 'pending', 'variants' => 0 );

 if ( ! $file || ! is_file( $file ) ) {
  $row['status'] = 'missing-file';
 } elseif ( $entry ) {
  $row['status'] = 'covered';
  $row['variants'] = count( $entry['variants'] ?? array() );
 } elseif ( $apply ) {
  $metadata = wp_get_attachment_metadata( $id, true );
  $metadata = Chidemoon_Core_Responsive_Images::generate( (array) $metadata, $id );
  $variants = $metadata[ Chidemoon_Core_Responsive_Images::META_KEY ]['variants'] ?? array();

  if ( ! $variants ) {
   $row['status'] = 'no-smaller-webp';
  } else {
   $marked = get_post_meta( $id, '_chidemoon_watermarked_files', true );
   $result = $marked ? Chidemoon_Core_Look_Watermark::apply( $id, $metadata ) : true;
   if ( is_wp_error( $result ) ) {
    $row['status'] = 'watermark-failed';
    $row['message'] = $result->get_error_message();
   } elseif ( wp_update_attachment_metadata( $id, $metadata ) || wp_get_attachment_metadata( $id, true ) === $metadata ) {
    $row['status'] = 'generated';
    $row['variants'] = count( $variants );
    $changed = true;
   } else {
    $row['status'] = 'metadata-write-failed';
   }
  }
 }
 $rows[] = $row;
}

if ( $changed ) { Chidemoon_Core_Page_Cache::purge(); }
WP_CLI::log( wp_json_encode( array(
 'totalImages' => count( $ids ),
 'offset' => $offset,
 'nextOffset' => $offset + count( $rows ) < count( $ids ) ? $offset + count( $rows ) : null,
 'statuses' => array_count_values( array_column( $rows, 'status' ) ),
 'images' => $rows,
), JSON_UNESCAPED_SLASHES ) );
