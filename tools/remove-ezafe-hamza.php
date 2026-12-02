<?php
/** Normalize the spelling of Persian ezafe in current WordPress content. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit; }

global $wpdb;
$apply = in_array( 'apply', $args ?? array(), true );
$heh = "\u{0647}";
$variants = array(
 $heh . "\u{0654}" => $heh,
 "\u{06C0}" => $heh,
 '\u0647\u0654' => '\u0647',
 '\u06c0' => '\u0647',
 '\u06C0' => '\u0647',
);
foreach ( array( $heh, '&#1607;', '&#x647;', '&#x0647;' ) as $base ) {
 foreach ( array( '&#1620;', '&#x654;', '&#x0654;' ) as $mark ) {
  $variants[ $base . $mark ] = $base;
 }
}
foreach ( array( '&#1728;', '&#x6c0;', '&#x06c0;', '&#x6C0;', '&#x06C0;' ) as $variant ) {
 $variants[ $variant ] = $heh;
}

$meta_keys = array(
 '_elementor_data', '_elementor_page_settings', '_button_text', '_wp_attachment_image_alt',
 '_chidemoon_detailed_specs_v1', '_chidemoon_product_facts', '_chidemoon_source_content',
 '_chidemoon_source_description', '_chidemoon_enrichment', '_chidemoon_usage_comparison',
);
$meta_scope = $wpdb->prepare(
 "meta_key IN (" . implode( ', ', array_fill( 0, count( $meta_keys ), '%s' ) ) . ")
  AND post_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_status NOT IN ('trash', 'auto-draft'))",
 $meta_keys
);
$targets = array(
 array( $wpdb->posts, 'ID', array( 'post_title', 'post_content', 'post_excerpt' ), "post_type <> 'revision' AND post_status NOT IN ('trash', 'auto-draft')" ),
 array( $wpdb->postmeta, 'meta_id', array( 'meta_value' ), $meta_scope ),
 array( $wpdb->terms, 'term_id', array( 'name' ), '1=1' ),
 array( $wpdb->term_taxonomy, 'term_taxonomy_id', array( 'description' ), '1=1' ),
 array( $wpdb->comments, 'comment_ID', array( 'comment_content' ), "comment_approved = '1'" ),
 array( $wpdb->options, 'option_id', array( 'option_value' ), "option_name IN ('blogname', 'blogdescription') OR LEFT(option_name, 7) = 'widget_'" ),
);

$normalize = static function ( $value ) use ( &$normalize, $variants ) {
 if ( is_array( $value ) ) {
  return array_map( $normalize, $value );
 }
 if ( ! is_string( $value ) ) { return $value; }
 if ( is_serialized( $value ) ) {
  $decoded = unserialize( $value, array( 'allowed_classes' => false ) );
  $updated = $normalize( $decoded );
  return $updated === $decoded ? $value : serialize( $updated );
 }
 return strtr( $value, $variants );
};

$total = 0;
if ( $apply && false === $wpdb->query( 'START TRANSACTION' ) ) {
 WP_CLI::error( 'Could not open the normalization transaction.' );
}
try {
 foreach ( $targets as [ $table, $id_column, $columns, $scope ] ) {
  $tests = $values = array();
  foreach ( $columns as $column ) {
   foreach ( array_keys( $variants ) as $variant ) {
    $tests[] = "CAST($column AS BINARY) LIKE %s";
    $values[] = '%' . $wpdb->esc_like( $variant ) . '%';
   }
  }
  $fields = implode( ', ', $columns );
  $where = implode( ' OR ', $tests );
  $rows = $wpdb->get_results( $wpdb->prepare( "SELECT $id_column, $fields FROM $table WHERE ($scope) AND ($where)", $values ), ARRAY_A );
  if ( $wpdb->last_error ) { throw new RuntimeException( "Could not read $table." ); }
  $count = 0;
  foreach ( $rows as $row ) {
   $changed = $before = array();
   foreach ( $columns as $column ) {
    $updated = $normalize( $row[ $column ] );
    if ( $updated !== $row[ $column ] ) {
     $changed[ $column ] = $updated;
     $before[ $column ] = $row[ $column ];
    }
   }
   if ( ! $changed ) { continue; }
   if ( $apply ) {
    // Refuse the update if this row was edited after it was read.
    $assignments = implode( ', ', array_map( static fn( $column ) => "$column = %s", array_keys( $changed ) ) );
    $guards = implode( ' AND ', array_map( static fn( $column ) => "CAST($column AS BINARY) = %s", array_keys( $before ) ) );
    $query = $wpdb->prepare( "UPDATE $table SET $assignments WHERE $id_column = %d AND $guards", array_merge( array_values( $changed ), array( $row[ $id_column ] ), array_values( $before ) ) );
    if ( 1 !== $wpdb->query( $query ) ) { throw new RuntimeException( "Could not normalize row {$row[ $id_column ]} in $table." ); }
   }
   ++$count;
  }
  $total += $count;
  WP_CLI::log( "$table: $count rows" );
 }
 if ( $apply ) {
  if ( false === $wpdb->query( 'COMMIT' ) ) { throw new RuntimeException( 'Could not commit the content changes.' ); }
  if ( class_exists( '\Elementor\Plugin' ) ) {
   delete_post_meta_by_key( '_elementor_element_cache' );
   \Elementor\Plugin::$instance->files_manager->clear_cache();
  }
  wp_cache_flush();
  $generation = WP_CONTENT_DIR . '/cache/chidemoon-public/generation';
  if ( is_dir( dirname( $generation ) ) && false === file_put_contents( $generation, wp_generate_uuid4(), LOCK_EX ) ) {
   WP_CLI::warning( 'Could not invalidate the public page cache.' );
  }
 }
} catch ( Throwable $error ) {
 if ( $apply ) { $wpdb->query( 'ROLLBACK' ); }
 WP_CLI::error( $error->getMessage() );
}
WP_CLI::success( ( $apply ? 'Updated ' : 'Previewed ' ) . "$total rows." );
