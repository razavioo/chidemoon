<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Chidemoon_Core_Looks {
 public const POST_TYPE = 'chidemoon_look';
 public const PALETTE = '_chidemoon_look_palette';
 public const PRIMARY_STYLES = array('classic','neoclassical','modern','iranian','minimal','french','boho');
 public const COLORS = array(
  'white'=>array('سفید','#ffffff'), 'cream'=>array('کرم','#eee1c6'), 'beige'=>array('بژ','#cbb99b'), 'gray'=>array('طوسی','#939799'),
  'black'=>array('مشکی','#262626'), 'brown'=>array('قهوه‌ای','#886044'), 'green'=>array('سبز','#61815b'), 'blue'=>array('آبی','#537fa3'),
  'red'=>array('قرمز','#b64c4c'), 'orange'=>array('نارنجی','#cd854b'), 'yellow'=>array('زرد','#dfbd50'), 'pink'=>array('صورتی','#d79ba9'),
  'purple'=>array('بنفش','#91709d'), 'gold'=>array('طلایی','#b99b56'), 'silver'=>array('نقره‌ای','#b8bec3'),
 );

 public static function register(): void {
  require_once __DIR__ . '/class-chidemoon-core-look-views.php';
  Chidemoon_Core_Look_Views::register();
  require_once __DIR__ . '/class-chidemoon-core-look-watermark.php';
  Chidemoon_Core_Look_Watermark::register();
  require_once __DIR__ . '/class-chidemoon-core-look-pages.php';
  Chidemoon_Core_Look_Pages::register();
  add_action( 'init', array( __CLASS__, 'register_model' ), 6 );
  add_filter( 'use_block_editor_for_post_type', static fn( $use, $type ) => self::POST_TYPE === $type ? false : $use, 10, 2 );
  add_action( 'add_meta_boxes_' . self::POST_TYPE, array( __CLASS__, 'add_editor' ) );
  add_action( 'add_meta_boxes_' . self::POST_TYPE, array( __CLASS__, 'add_classification_boxes' ), 20 );
  add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save_editor' ), 20, 2 );
  add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
  add_filter( 'rest_pre_insert_' . self::POST_TYPE, static function( $prepared, $request ) {
   $meta = $request->get_param( 'meta' );
   if ( is_array( $meta ) && array_key_exists( self::PALETTE, $meta ) ) {
    try { self::palette( $meta[ self::PALETTE ] ); }
    catch ( Throwable $exception ) { return new WP_Error( 'invalid_look_palette', $exception->getMessage(), array( 'status' => 422 ) ); }
   }
   return $prepared;
  }, 10, 2 );
  add_action( 'admin_enqueue_scripts', static function(): void {
   if ( self::POST_TYPE !== ( get_current_screen()->post_type ?? '' ) ) { return; }
   wp_enqueue_script( 'chidemoon-look-editor', CHIDEMOON_CORE_URL . 'assets/js/look-editor.js', array( 'wp-api-fetch' ), CHIDEMOON_CORE_VERSION, true );
  } );
  add_action( 'admin_notices', static function(): void {
   $key = 'chidemoon_look_error_' . get_current_user_id(); $error = get_transient( $key );
   if ( $error ) { delete_transient( $key ); echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>'; }
   $post = get_post();
   if ( 'post' !== ( get_current_screen()->base ?? '' ) || ! $post || self::POST_TYPE !== $post->post_type ) { return; }
   foreach ( self::relationships( $post->ID ) as $row ) {
    if ( null !== $row['hotspot_x'] && null !== $row['hotspot_y'] && $row['hotspot_approved'] ) { continue; }
    echo '<div class="notice notice-warning"><p>' . esc_html( 'برای نمایش نقاط روی عکس، جای هات‌اسپات محصولات را مشخص کنید، گزینهٔ تأیید را بزنید و چیدمان را ذخیره کنید.' ) . '</p></div>';
    break;
   }
  } );
  add_filter( 'the_content', array( __CLASS__, 'render_content' ), 25 );
  add_action( 'wp_enqueue_scripts', static function (): void {
   if ( ! is_singular( self::POST_TYPE ) || post_password_required() ) { return; }
   Chidemoon_Core_Compare::enqueue_assets();
   $css = 'assets/css/look-detail.css';
   $js = 'assets/js/look-detail.js';
   wp_enqueue_style( 'chidemoon-look-detail', CHIDEMOON_CORE_URL . $css, array( 'chidemoon-public-design', 'chidemoon-core-compare' ), (string) filemtime( CHIDEMOON_CORE_DIR . $css ) );
   wp_enqueue_script( 'chidemoon-look-detail', CHIDEMOON_CORE_URL . $js, array( 'chidemoon-public-design' ), (string) filemtime( CHIDEMOON_CORE_DIR . $js ), true );
  }, 35 );
  add_filter( 'hello_elementor_page_title', static function ( bool $show ): bool {
   return $show && ( ! is_singular( self::POST_TYPE ) || post_password_required() );
  } );
  add_action( 'init', static function (): void { add_post_type_support( self::POST_TYPE, 'comments' ); }, 99 );
  add_shortcode( 'chidemoon_product_looks', array( __CLASS__, 'product_looks_shortcode' ) );
  add_shortcode( 'chidemoon_look_gallery', array( __CLASS__, 'gallery' ) );
  add_shortcode( 'chidemoon_home_looks', array( __CLASS__, 'home_looks' ) );
  add_action( 'woocommerce_after_single_product_summary', array( __CLASS__, 'product_looks' ), 12 );
  add_filter( 'option_elementor_cpt_support', static fn( $types ) => array_values( array_unique( array_merge( $types, array( self::POST_TYPE ) ) ) ) );
 }
 public static function install(): void {
  global $wpdb;
  dbDelta( "CREATE TABLE {$wpdb->prefix}chidemoon_look_products (
   id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
   look_id bigint(20) unsigned NOT NULL,
   product_id bigint(20) unsigned DEFAULT NULL,
   source_key varchar(190) DEFAULT NULL,
   role varchar(20) DEFAULT NULL,
   position int unsigned NOT NULL DEFAULT 0,
   hotspot_x decimal(7,4) DEFAULT NULL,
   hotspot_y decimal(7,4) DEFAULT NULL,
   hotspot_approved tinyint(1) NOT NULL DEFAULT 0,
   PRIMARY KEY  (id),
   UNIQUE KEY look_product (look_id, product_id),
   KEY look_position (look_id, position),
   KEY product_look (product_id, look_id),
   KEY source_look (source_key, look_id)
  ) {$wpdb->get_charset_collate()};" );
 }
 public static function register_model(): void {
  register_taxonomy('chidemoon_look_color', self::POST_TYPE, array('label'=>'رنگ‌های چیدمان','public'=>false,'show_ui'=>true,'show_in_rest'=>true,'hierarchical'=>false,'capabilities'=>array('manage_terms'=>'chidemoon_manage_affiliate','edit_terms'=>'chidemoon_manage_affiliate','delete_terms'=>'chidemoon_manage_affiliate','assign_terms'=>'chidemoon_manage_affiliate')));
  $capabilities = array_fill_keys( array( 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts' ), 'chidemoon_manage_affiliate' );
  $capabilities['edit_post'] = 'edit_chidemoon_look'; $capabilities['read_post'] = 'read_chidemoon_look'; $capabilities['delete_post'] = 'delete_chidemoon_look';
  register_post_type( self::POST_TYPE, array( 'labels' => array( 'name' => __( 'Looks', 'chidemoon-core' ), 'singular_name' => __( 'Look', 'chidemoon-core' ) ), 'public' => true, 'show_in_rest' => true, 'has_archive' => true, 'rewrite' => array( 'slug' => 'looks' ), 'supports' => array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions', 'custom-fields', 'author', 'elementor' ), 'taxonomies' => array( 'chidemoon_style', 'chidemoon_room' ), 'map_meta_cap' => true, 'capabilities' => $capabilities, 'menu_icon' => 'dashicons-layout' ) );
  register_taxonomy_for_object_type( 'chidemoon_room', self::POST_TYPE );
  register_post_meta( self::POST_TYPE, self::PALETTE, array( 'type' => 'array', 'single' => true, 'show_in_rest' => array( 'schema' => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'additionalProperties' => false, 'properties' => array( 'colorId' => array( 'type' => 'integer', 'minimum' => 1 ), 'hex' => array( 'type' => 'string', 'pattern' => '^#[a-fA-F0-9]{6}$' ), 'proportion' => array( 'type' => 'number', 'minimum' => 0, 'maximum' => 1 ) ), 'required' => array( 'colorId' ) ) ) ), 'sanitize_callback' => array( __CLASS__, 'palette' ), 'auth_callback' => static fn( $allowed, $key, $id ) => current_user_can( 'chidemoon_manage_affiliate' ) && current_user_can( 'edit_post', $id ) ) );
 }
 public static function palette( $value ): array {
  if ( ! is_array( $value ) || count( $value ) > 12 ) { throw new InvalidArgumentException( 'Invalid palette' ); }
  $colors = array(); $total = 0;
  foreach ( $value as $color ) {
   if ( ! is_array( $color ) || array_diff( array_keys( $color ), array( 'colorId', 'hex', 'proportion' ) ) || ! is_int( $color['colorId'] ?? null ) || ! term_exists( $color['colorId'], 'pa_color' ) ) { throw new InvalidArgumentException( 'Palette needs approved color references' ); }
   if ( isset( $color['hex'] ) && ! preg_match( '/^#[a-fA-F0-9]{6}$/D', $color['hex'] ) ) { throw new InvalidArgumentException( 'Invalid palette HEX' ); }
   if ( isset( $color['proportion'] ) ) { if ( ! is_numeric( $color['proportion'] ) || $color['proportion'] < 0 || $color['proportion'] > 1 ) { throw new InvalidArgumentException( 'Invalid palette proportion' ); } $total += (float) $color['proportion']; }
   $colors[] = $color;
  }
  if ( $total > 1.00001 ) { throw new InvalidArgumentException( 'Palette proportions exceed 100%' ); }
  return $colors;
 }
 public static function relationships( int $look_id ): array {
  global $wpdb;
  return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}chidemoon_look_products WHERE look_id = %d ORDER BY position, id", $look_id ), ARRAY_A ) ?: array();
 }
 public static function set_relationships( int $look_id, array $rows, string $expected_revision, bool $hotspots_confirmed = false, bool $manage_transaction = true ): void {
  global $wpdb;
  if ( self::POST_TYPE !== get_post_type( $look_id ) || ! current_user_can( 'edit_post', $look_id ) || ! current_user_can( 'chidemoon_manage_affiliate' ) || count( $rows ) > 50 ) { throw new RuntimeException( 'forbidden' ); }
  if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', 'ch_look_' . $look_id ) ) ) { throw new RuntimeException( 'revision_conflict' ); }
  try {
   wp_cache_delete( $look_id, 'post_meta' );
   if ( (string) (int) get_post_meta( $look_id, '_chidemoon_look_revision', true ) !== $expected_revision ) { throw new RuntimeException( 'revision_conflict' ); }
   $clean = array(); $seen = array();
   $previous = self::relationships( $look_id );
   foreach ( $rows as $index => $row ) {
    if ( ! is_array( $row ) || array_diff( array_keys( $row ), array( 'productId', 'sourceKey', 'role', 'x', 'y', 'position' ) ) ) { throw new InvalidArgumentException( 'Invalid Look relationship' ); }
    $product_id = (int) ( $row['productId'] ?? 0 ); $source_key = trim( (string) ( $row['sourceKey'] ?? '' ) );
    if ( $source_key && ! preg_match( '/^[A-Za-z0-9._:-]{1,190}$/D', $source_key ) ) { throw new InvalidArgumentException( 'Invalid source reference' ); }
    if ( ! $product_id && $source_key ) {
     if ( str_starts_with( $source_key, 'src:v2:' ) ) { $product_id = Chidemoon_Core_Source_Importer::resolve( $source_key ); }
     else { $matches = Chidemoon_Core_Source_Importer::find_reference_ids( $source_key ); if ( count( $matches ) > 1 ) { throw new RuntimeException( 'identity_collision' ); } $product_id = $matches[0] ?? 0; }
    }
    if ( ! $product_id && ! $source_key ) { throw new InvalidArgumentException( 'A product or unresolved source reference is required' ); }
    if ( $product_id && ( 'product' !== get_post_type( $product_id ) || isset( $seen[ $product_id ] ) ) ) { throw new InvalidArgumentException( 'Invalid or duplicate product reference' ); }
    if ( $product_id ) { $seen[ $product_id ] = true; }
    $role = $row['role'] ?? null;
    if ( '' === $role ) { $role = null; }
    if ( null !== $role && ! in_array( $role, array( 'main', 'secondary', 'accent', 'decorative' ), true ) ) { throw new InvalidArgumentException( 'Invalid role' ); }
    $x = $row['x'] ?? null; $y = $row['y'] ?? null;
    if ( ( null === $x ) !== ( null === $y ) || ( null !== $x && ( ! is_numeric( $x ) || ! is_numeric( $y ) || ! is_finite( (float) $x ) || ! is_finite( (float) $y ) || $x < 0 || $x > 100 || $y < 0 || $y > 100 ) ) ) { throw new InvalidArgumentException( 'Hotspot coordinates must be paired percentages from 0 to 100' ); }
    $position = $row['position'] ?? $index;
    if ( ! is_int( $position ) || $position < 0 || $position > 10000 ) { throw new InvalidArgumentException( 'Invalid product order' ); }
    $confirmed = $hotspots_confirmed;
    foreach ( $previous as $old ) {
     if ( (int) $old['product_id'] === $product_id && (string) $old['source_key'] === $source_key && null !== $x && null !== $old['hotspot_x'] && (float) $old['hotspot_x'] === (float) $x && (float) $old['hotspot_y'] === (float) $y && $old['hotspot_approved'] ) { $confirmed = true; }
    }
    $clean[] = array( 'look_id' => $look_id, 'product_id' => $product_id ?: null, 'source_key' => $source_key ?: null, 'role' => $role, 'position' => $position, 'hotspot_x' => $x, 'hotspot_y' => $y, 'hotspot_approved' => $confirmed && null !== $x ? 1 : 0 );
   }
   if ( $manage_transaction ) { $wpdb->query( 'START TRANSACTION' ); }
   try {
    if ( false === $wpdb->delete( $wpdb->prefix . 'chidemoon_look_products', array( 'look_id' => $look_id ), array( '%d' ) ) ) { throw new RuntimeException( 'Relationship save failed' ); }
    foreach ( $clean as $row ) { if ( false === $wpdb->insert( $wpdb->prefix . 'chidemoon_look_products', $row ) ) { throw new RuntimeException( 'Relationship save failed' ); } }
    update_post_meta( $look_id, '_chidemoon_look_revision', (int) $expected_revision + 1 );
    if ( $manage_transaction ) { $wpdb->query( 'COMMIT' ); }
   } catch ( Throwable $exception ) { if ( $manage_transaction ) { $wpdb->query( 'ROLLBACK' ); } wp_cache_delete( $look_id, 'post_meta' ); throw $exception; }
  } finally { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'ch_look_' . $look_id ) ); }
 }
 /** A shared registry keeps future sidebar facets and result queries in sync. */
 public static function add_classification_boxes(): void {
  foreach ( array( 'chidemoon_look_color', 'chidemoon_style' ) as $taxonomy ) {
   $model = get_taxonomy( $taxonomy );
   if ( ! $model || ! current_user_can( $model->cap->assign_terms ) ) { continue; }
   remove_meta_box( 'tagsdiv-' . $taxonomy, self::POST_TYPE, 'side' );
   add_meta_box( 'ch-look-' . $taxonomy, $model->labels->name, array( __CLASS__, 'classification_box' ), self::POST_TYPE, 'side', 'default', array( 'taxonomy' => $taxonomy ) );
  }
 }

 public static function classification_box( WP_Post $post, array $box ): void {
  $taxonomy = $box['args']['taxonomy'];
  $colors = 'chidemoon_look_color' === $taxonomy;
  $slugs = $colors ? array_keys( self::COLORS ) : self::PRIMARY_STYLES;
  $terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'slug' => $slugs, 'orderby' => 'slug__in' ) );
  $selected = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'all' ) );
  if ( is_wp_error( $terms ) || is_wp_error( $selected ) ) { return; }
  $name = 'tax_input[' . $taxonomy . '][]';
  printf( '<input type="hidden" name="%s" value="">', esc_attr( $name ) );
  $visible = array_fill_keys( wp_list_pluck( $terms, 'term_id' ), true );
  foreach ( $selected as $term ) {
   if ( ! isset( $visible[ $term->term_id ] ) ) {
    printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $term->name ) );
   }
  }
  $selected_ids = wp_list_pluck( $selected, 'term_id' );
  echo '<div class="categorydiv"><ul class="categorychecklist form-no-clear">';
  foreach ( $terms as $term ) {
   printf( '<li><label class="selectit"><input type="checkbox" name="%s" value="%s"%s> ', esc_attr( $name ), esc_attr( $term->name ), checked( in_array( $term->term_id, $selected_ids, true ), true, false ) );
   if ( $colors ) {
    printf( '<span aria-hidden="true" style="display:inline-block;width:12px;height:12px;border:1px solid #8c8f94;border-radius:50%%;vertical-align:middle;background:%s"></span> ', esc_attr( self::COLORS[ $term->slug ][1] ) );
   }
   echo esc_html( $term->name ) . '</label></li>';
  }
  echo '</ul></div>';
 }

 public static function filter_taxonomies(): array {
  return apply_filters('chidemoon_look_filter_taxonomies', ['room'=>'chidemoon_room','style'=>'chidemoon_style','color'=>'chidemoon_look_color']);
 }
 public static function filter_query(array $input): array {
  $clauses=['relation'=>'AND'];
  foreach(self::filter_taxonomies() as $key=>$taxonomy){
   if(!isset($input[$key])||!is_string($input[$key])||$input[$key]==='')continue;
   if('color'===$key&&!isset(self::COLORS[$input[$key]]))continue;
   if('style'===$key&&!in_array($input[$key],self::PRIMARY_STYLES,true))continue;
   $clauses[]=['taxonomy'=>$taxonomy,'field'=>'slug','terms'=>sanitize_title(wp_unslash($input[$key]))];
  }
  return count($clauses)>1?['tax_query'=>$clauses]:[];
 }
 public static function filters(): string {
  $page=get_page_by_path('shop-the-look');$url=$page?get_permalink($page):home_url('/shop-the-look/');
  $html='<aside class="ch-look-sidebar" aria-label="فیلترها"><form class="ch-sidebar-filters ch-look-filters" method="get" action="'.esc_url($url).'#ch-look-results"><div class="ch-filter-options" tabindex="0" aria-label="گزینه‌های فیلتر">';
  foreach(self::filter_taxonomies() as $key=>$taxonomy){
   $term_args=['taxonomy'=>$taxonomy,'hide_empty'=>false];
   if('style'===$key)$term_args['slug']=self::PRIMARY_STYLES;
   $term_args['slug']=array_keys(Chidemoon_Core_Primary_Facets::values($taxonomy));
   $terms=get_terms($term_args);if(is_wp_error($terms)||!$terms)continue;
   $label=['room'=>'فضاهای خانه','style'=>'سبک‌ها','color'=>'رنگ‌ها'][$key]??get_taxonomy($taxonomy)->label;
   $selected=isset($_GET[$key])&&is_string($_GET[$key])?sanitize_title(wp_unslash($_GET[$key])):'';
   if('style'===$key&&!in_array($selected,self::PRIMARY_STYLES,true))$selected='';
   $html.='<fieldset class="ch-look-filter-group"> <legend>'.esc_html($label).'</legend><label><input type="radio" name="'.esc_attr($key).'" value="" '.checked($selected,'',false).'> همه</label>';
   foreach($terms as $term){
    if(strtolower($term->name)==='none'||('color'===$key&&!isset(self::COLORS[$term->slug])))continue;
    $swatch='color'===$key?'<span class="ch-color-swatch" style="--ch-swatch:'.esc_attr(self::COLORS[$term->slug][1]).'" aria-hidden="true"></span>':'';
    $html.='<label><input type="radio" name="'.esc_attr($key).'" value="'.esc_attr($term->slug).'" '.checked($selected,$term->slug,false).'>'.$swatch.' '.esc_html($term->name).'</label>';
   }
   $html.='</fieldset>';
  }
  return $html.'</div><div class="ch-filter-actions"><button class="ch-look-filter-submit" type="submit">اعمال فیلترها</button><a class="ch-sidebar-reset ch-look-filter-reset" href="'.esc_url($url).'">پاک کردن فیلترها</a></div></form></aside>';
 }
 public static function gallery( $attributes = array() ): string {
  $preview_limit = ! empty( $attributes['preview_limit'] ) ? max( 1, min( 12, (int) $attributes['preview_limit'] ) ) : 0;
  $args = array( 'post_type' => self::POST_TYPE, 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'date', 'order' => 'DESC' );
  $args=array_merge($args,self::filter_query($_GET));
  $landing = Chidemoon_Core_Look_Pages::current_term();
  if ( isset( $attributes['term'] ) && $attributes['term'] instanceof WP_Term ) { $landing = $attributes['term']; }
  if ( $landing ) { $args['tax_query'] = array( array( 'taxonomy' => $landing->taxonomy, 'field' => 'term_id', 'terms' => $landing->term_id ) ); }
  $html = '<div class="ch-look-browse"><div class="ch-look-tools ch-catalog-tools"></div>'.self::filters().'<div id="ch-look-results" class="ch-look-gallery" aria-label="نتایج چیدمون‌ها">';
  if ( $landing || ! empty( $attributes['group'] ) ) { $html = '<div class="ch-look-browse ch-look-browse--landing"><div id="ch-look-results" class="ch-look-gallery" aria-label="' . esc_attr( $landing ? 'ایده‌های ' . $landing->name : 'همه ایده‌های چیدمون' ) . '">'; }
  $shown = 0;
  foreach ( get_posts( $args ) as $look ) {
   if ( self::POST_TYPE === $look->post_type && get_post_meta( $look->ID, '_chidemoon_reycob_scene', true ) ) { continue; }
   $content = self::render( $look->ID, '', false );
   if ( ! trim( $content ) ) { continue; }
   // Published Looks remain discoverable before optional hotspot approval.
   if ( ! str_contains( $content, '<img' ) ) { continue; }
   $title = $look->post_title;
   $content = preg_replace( '/^<h2>.*?<\/h2>/s', '', $content, 1 );
   $chips = '';
   foreach ( array( 'chidemoon_room' => 'فضا', 'chidemoon_style' => 'سبک' ) as $taxonomy => $label ) {
    $tags = wp_get_object_terms( $look->ID, $taxonomy );
    if ( is_wp_error( $tags ) ) { continue; }
    foreach ( array_filter( $tags, static fn( $tag ) => 'none' !== $tag->slug ) as $tag ) {
     $key = 'chidemoon_room' === $taxonomy ? 'room' : 'style';
     $page = get_page_by_path( 'shop-the-look' );
     $base = $page ? get_permalink( $page ) : home_url( '/shop-the-look/' );
     $href = Chidemoon_Core_Look_Pages::url( $tag );
     $class = 'ch-look-card-tag ch-look-card-tag--' . $key;
     $chips .= '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $href ) . '" aria-label="' . esc_attr( $label . ': ' . $tag->name ) . '">' . esc_html( $tag->name ) . '</a>';
    }
   }
   $heading_id = 'ch-look-title-' . (int) $look->ID;
   $header = '<header class="ch-look-card-heading"><h2 id="' . $heading_id . '"><a href="' . esc_url( self::scene_url( $look ) ) . '">' . esc_html( $title ) . '</a></h2><div class="ch-look-card-tags">' . $chips . '</div></header>';
   $html .= '<section id="ch-scene-' . (int) $look->ID . '" class="ch-look-gallery-scene" aria-labelledby="' . $heading_id . '" data-look-id="' . (int) $look->ID . '">' . $header . self::link_scene( $content, $look ) . '</section>';
   ++$shown;
   if ( $preview_limit && $shown >= $preview_limit ) { break; }
  }
  if ( ! $shown ) { $html .= '<p>چیدمانی با این فیلترها پیدا نشد؛ فیلترها را تغییر دهید یا پاک کنید.</p>'; }
  return Chidemoon_Core_Look_Pages::category_link() . $html . '</div></div>';
 }
 public static function home_looks(array $attributes = array()): string {
  $hero = 'hero' === ($attributes['mode'] ?? '');
  if ( ! $hero ) { return self::home_tabs(); }
  $scenes = get_posts(array('post_type'=>self::POST_TYPE,'post_status'=>'publish','posts_per_page'=>12,'orderby'=>'date','order'=>'DESC'));
  // The homepage hero is a permanent editorial selection. New Looks belong to
  // the full ideas page and the shoppable strip, never to this fixed hero.
  $fixed = array_map('absint', (array) get_option('chidemoon_home_hero_look_ids', array()));
  if ($hero && count($fixed) !== 3) {
   $fixed = array();
   foreach ($scenes as $scene) {
    $points = array_filter(self::relationships($scene->ID), static function($point) {
     $product = wc_get_product((int)($point['product_id'] ?? 0));
     return $product && Chidemoon_Core_Affiliate::is_offer_available($product);
    });
    if (count($points) >= 2) $fixed[] = (int) $scene->ID;
    if (count($fixed) === 3) break;
   }
   if (count($fixed) === 3) update_option('chidemoon_home_hero_look_ids', $fixed, false);
  }
  if ($hero && count($fixed) === 3) {
   $lookup = array_fill_keys($fixed, true);
   $scenes = array_values(array_filter(get_posts(array('post_type'=>self::POST_TYPE,'post_status'=>'publish','post__in'=>$fixed,'orderby'=>'post__in','posts_per_page'=>3)), static fn($scene) => isset($lookup[$scene->ID])));
  }
  $cards = array();
  foreach($scenes as $scene) {
   $content = self::render($scene->ID,'',false);
   if (!$content) continue;
   if ( $hero ) {
    $sizes = count( $cards ) < 2 ? '(max-width: 767px) calc((100vw - 54px) / 2), (max-width: 1280px) 24vw, 320px' : '(max-width: 767px) calc(100vw - 44px), 640px';
    $content = self::scene_sizes( $content, $sizes, true );
   }
   // Every placement needs independent IDs for accessible popover controls.
   $content=str_replace('ch-scene-'.$scene->ID.'-', 'ch-home-'.($hero?'hero':'row').'-'.$scene->ID.'-', $content);
   $cards[]='<article class="ch-home-look-card" data-look-id="'.(int)$scene->ID.'">'.self::link_scene( $content, $scene ).($hero?'':'<a class="ch-home-look-link" href="'.esc_url( self::scene_url( $scene ) ).'">دیدن چیدمون <span class="ch-look-link-arrow" aria-hidden="true">&#8592;</span></a>').'</article>';
   if($hero && count($cards)>=3)break;
  }
  if($hero) {
   // Hero must contain exactly the three fixed, hotspot-enabled Looks.
   return '<div class="ch-home-look-mosaic" aria-label="چیدمون‌های پیشنهادی">'.implode('',$cards).'</div>';
  }
  return '<div class="'.($hero?'ch-home-look-mosaic':'ch-home-look-strip').'" aria-label="'.($hero?'چیدمون‌های پیشنهادی':'چیدمون‌های قابل خرید').'">'.implode('',$cards).'</div>';
 }
 /** Fetch the newest published scenes with an image within the selected room. */
 public static function home_tab_cards( string $room = '', int $limit = 12 ): string {
  $cards = array();
  for ( $page = 1; count( $cards ) < $limit; ++$page ) {
   $args = array( 'post_type' => self::POST_TYPE, 'post_status' => 'publish', 'posts_per_page' => 24, 'paged' => $page, 'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ) );
   if ( '' !== $room ) { $args['tax_query'] = array( array( 'taxonomy' => 'chidemoon_room', 'field' => 'slug', 'terms' => $room ) ); }
   $scenes = get_posts( $args );
   foreach ( $scenes as $scene ) {
    if ( self::POST_TYPE === $scene->post_type && get_post_meta( $scene->ID, '_chidemoon_reycob_scene', true ) ) { continue; }
    $content = self::render( $scene->ID, '', false );
    if ( '' === $content ) { continue; }
    $content = str_replace( 'ch-scene-' . $scene->ID . '-', 'ch-home-tabs-' . $scene->ID . '-', $content );
    $cards[] = self::strip_card( $scene, $content );
    if ( count( $cards ) >= $limit ) { break; }
   }
   if ( count( $scenes ) < 24 ) { break; }
  }
  return $cards ? implode( '', $cards ) : '<p class="ch-home-looks-empty">هنوز تصویری برای این فضا منتشر نشده است.</p>';
 }
 public static function home_tabs(): string {
  $id = wp_unique_id( 'ch-home-looks-' );
  $html = '<section class="ch-home-looks-tabs" data-endpoint="' . esc_url( rest_url( 'chidemoon-core/v1/looks/home' ) ) . '"><nav class="ch-home-room-tabs" aria-label="فضاهای چیدمون"><a id="' . $id . '-all" class="is-active" data-room="" href="' . esc_url( home_url( '/shop-the-look/' ) ) . '">همه</a>';
  $terms = get_terms( array( 'taxonomy' => 'chidemoon_room', 'hide_empty' => false, 'orderby' => 'name', 'order' => 'ASC' ) );
  if ( ! is_wp_error( $terms ) ) {
   // Stable partition: actual displayable scenes first; product term counts
   // cannot tell us whether a room has a shoppable image.
   $populated = $empty = array();
   foreach ( $terms as $term ) {
    if ( 'terrace' === $term->slug ) { continue; }
    if ( str_contains( self::home_tab_cards( $term->slug, 1 ), 'data-look-id=' ) ) { $populated[] = $term; }
    else { $empty[] = $term; }
   }
   $terms = array_merge( $populated, $empty );
   foreach ( $terms as $term ) {
    if ( 'none' === $term->slug || str_starts_with( $term->slug, 'review-' ) ) { continue; }
    $html .= '<a id="' . $id . '-' . (int) $term->term_id . '" data-room="' . esc_attr( $term->slug ) . '" href="' . esc_url( Chidemoon_Core_Look_Pages::url( $term ) ) . '">' . esc_html( $term->name ) . '</a>';
   }
  }
  return $html . '</nav><div id="' . $id . '-panel" class="ch-home-look-strip" aria-label="جدیدترین چیدمون‌ها">' . self::home_tab_cards() . '</div><p class="ch-home-looks-status screen-reader-text" role="status" aria-live="polite"></p>' . Chidemoon_Core_Look_Pages::category_link() . '</section>';
 }
 public static function scene_image( int $id, bool $first = false ): string {
  $image = wp_get_attachment_image( $id, 'full', false, array( 'class' => 'ch-scene-image', 'loading' => $first ? 'eager' : 'lazy', 'fetchpriority' => $first ? 'high' : 'auto', 'decoding' => 'async', 'sizes' => '(max-width: 767px) calc(100vw - 32px), (max-width: 1280px) calc(100vw - 48px), 1232px' ) );
  $variants = (array) get_post_meta( $id, '_chidemoon_look_webp', true );
  if ( class_exists( 'Chidemoon_Core_Responsive_Images' ) ) {
   $entry = Chidemoon_Core_Responsive_Images::entry( $id );
   // New derivatives are already in the attachment img's srcset, including in REST responses.
   if ( ! empty( $entry['source'] ) ) { return $image; }
   if ( ! empty( $entry['variants'] ) ) { $variants = $entry['variants']; }
  }
  if ( ! $image || ! $variants ) { return $image; }
  $srcset = array();
  foreach ( $variants as $variant ) {
   if ( ! is_array( $variant ) || empty( $variant['url'] ) || empty( $variant['width'] ) ) { continue; }
   $url = class_exists( 'Chidemoon_Core_Look_Watermark' ) ? Chidemoon_Core_Look_Watermark::image_url( $variant['url'], $id ) : $variant['url'];
   $srcset[] = esc_url( $url ) . ' ' . (int) $variant['width'] . 'w';
  }
  if ( ! $srcset ) { return $image; }
  return '<picture><source type="image/webp" srcset="' . esc_attr( implode( ', ', $srcset ) ) . '" sizes="(max-width: 767px) calc(100vw - 32px), (max-width: 1280px) calc(100vw - 48px), 1232px">' . $image . '</picture>';
 }
 private static function scene_canvas( int $image_id, array $points, bool $first, ?array $cards = null ): string {
  $image = self::scene_image( $image_id, $first );
  if ( ! $image ) { return ''; }
  $meta = wp_get_attachment_metadata( $image_id );
  $width = (int) ( $meta['width'] ?? 0 ); $height = (int) ( $meta['height'] ?? 0 );
  $ratio = $width > 0 && $height > 0 ? ' style="aspect-ratio:' . $width . '/' . $height . '"' : '';
  $html = '<div class="' . ( null === $cards ? 'ch-scene-canvas' : 'ch-look-photo' ) . '"' . $ratio . '>' . $image;
  foreach ( $points as $point ) {
   $product = wc_get_product( (int) ( $point['product_id'] ?? 0 ) );
   if ( ! $product || ! Chidemoon_Core_Affiliate::is_publicly_eligible( $product ) || '1' === (string) $product->get_meta( '_chidemoon_source_withdrawn', true ) || ! isset( $point['x'], $point['y'] ) ) { continue; }
   $style = 'left:' . max( 0, min( 100, (float) $point['x'] ) ) . '%;top:' . max( 0, min( 100, (float) $point['y'] ) ) . '%';
   if ( null !== $cards ) {
    $card = $cards[ $product->get_id() ] ?? null;
    if ( ! $card ) { continue; }
    $html .= '<button type="button" class="ch-look-pin" style="' . esc_attr( $style ) . '" aria-controls="' . $card['id'] . '" aria-pressed="' . ( $card['first'] ? 'true' : 'false' ) . '" aria-label="' . esc_attr( $card['number'] . '، ' . $product->get_name() ) . '"><span>' . $card['number'] . '</span></button>';
    continue;
   }
   $price = Chidemoon_Core_Affiliate::hotspot_price( $product );
   $market = trim( Chidemoon_Core_Affiliate::marketplace( $product ) );
   $seller = $market === '' ? '' : '<span class="ch-hotspot-market">' . esc_html( $market ) . '</span>';
   $offer = Chidemoon_Core_Affiliate::is_offer_available( $product )
    ? '<a class="ch-scene-cta" href="' . esc_url( Chidemoon_Core_Affiliate::tracking_url( $product->get_id() ) ) . '" target="_blank" rel="nofollow sponsored noopener">' . ( trim( $price ) !== '' ? $price : esc_html( 'مشاهده محصول' ) ) . $seller . '</a>'
    : '<div class="ch-scene-price">' . esc_html( 'ناموجود' ) . $seller . '</div>';
   $key = wp_unique_id( 'ch-scene-product-' );
   $title = '<a class="ch-hotspot-product-title" href="' . esc_url( Chidemoon_Core_Affiliate::tracking_url( $product->get_id() ) ) . '" target="_blank" rel="nofollow sponsored noopener">' . esc_html( $product->get_name() ) . '</a>';
   $html .= '<button type="button" class="ch-scene-point" style="' . esc_attr( $style ) . '" aria-expanded="false" aria-controls="' . esc_attr( $key ) . '" aria-label="' . esc_attr( 'مشاهده ' . $product->get_name() ) . '"><span aria-hidden="true"></span></button>';
   $html .= '<div class="ch-scene-popover" id="' . esc_attr( $key ) . '" hidden>' . $product->get_image( 'woocommerce_thumbnail', array( 'loading' => 'lazy', 'sizes' => '48px' ) ) . '<div><strong>' . $title . '</strong>' . $offer . '</div></div>';
  }
  if ( null !== $cards ) {
   $html .= '<button type="button" class="ch-look-expand" aria-label="بزرگ‌نمایی تصویر" aria-haspopup="dialog" hidden>' . self::detail_icon( 'expand' ) . '</button>';
  }
  return $html . '</div>';
 }
 private static function public_excerpt( int $id ): string {
  $excerpt = trim( wp_strip_all_tags( (string) get_post_field( 'post_excerpt', $id ) ) );
  if ( '' === $excerpt ) { return ''; }

  // The original Elementor seed caption was copied into the migrated Look.
  if ( 'چیدمان بازسازی‌شده بر پایه تصاویر محصولات' === $excerpt && get_post_meta( $id, '_chidemoon_scene_original_post_id', true ) ) { return ''; }

  // Older Studio drafts were prefilled with the job excerpt. Keep editor overrides.
  $job_id = (int) get_post_meta( $id, '_chidemoon_ai_last_job_id', true );
  if ( $job_id > 0 && class_exists( 'Chidemoon_AI_Repository' ) ) {
   $job = Chidemoon_AI_Repository::find( $job_id );
   $generated = sanitize_text_field( (string) ( $job['result_payload']['excerpt'] ?? '' ) );
   if ( $excerpt === $generated ) { return ''; }
  }
  return $excerpt;
 }
 private static function detail_description( string $description ): string {
  if ( '' === trim( $description ) ) { return ''; }

  $copy_id = esc_attr( wp_unique_id( 'ch-look-description-copy-' ) );
  return '<section class="ch-look-story"><h2>دربارهٔ این چیدمون</h2><div class="ch-look-description">' .
   '<div id="' . $copy_id . '" class="ch-look-description-copy">' . $description . '</div>' .
   '<button type="button" class="ch-look-description-toggle" aria-controls="' . $copy_id . '" hidden>نمایش بیشتر</button></div></section>';
 }
 public static function render( int $id, string $extra_class = '', bool $include_details = true, ?string $description = null ): string {
  if ( self::POST_TYPE !== get_post_type( $id ) || ( 'publish' !== get_post_status( $id ) && ! current_user_can( 'edit_post', $id ) ) ) { return ''; }
  $spots = array();
  // Publishing a Look Studio draft also publishes its saved hotspot positions.
  $published_studio_look = 'publish' === get_post_status( $id ) && (int) get_post_meta( $id, '_chidemoon_ai_last_job_id', true ) > 0;
  $editor_preview = is_preview() && current_user_can( 'edit_post', $id );
  foreach ( self::relationships( $id ) as $row ) {
   $product = ! empty( $row['product_id'] ) ? wc_get_product( (int) $row['product_id'] ) : false;
   if ( ! $product instanceof WC_Product || ! Chidemoon_Core_Affiliate::is_publicly_eligible( $product ) ) {
    continue;
   }
   if ( null !== $row['hotspot_x'] && null !== $row['hotspot_y'] && ( $row['hotspot_approved'] || $published_studio_look || $editor_preview ) ) { $spots[] = array( 'product_id' => $product->get_id(), 'x' => (float) $row['hotspot_x'], 'y' => (float) $row['hotspot_y'] ); }
  }
  $image = get_post_thumbnail_id( $id );
  $is_detail_page = $include_details && null !== $description;
  $cards = $is_detail_page ? self::shopping_cards( $id ) : null;
  $canvas = self::scene_canvas( (int) $image, $spots, $include_details && get_queried_object_id() === $id, $cards );
  if ( ! $include_details ) { return $canvas; }
  $caption = self::public_excerpt( $id );
  $html = $is_detail_page ? self::page_heading( $id ) : '';
  $html .= $canvas ? '<figure class="' . esc_attr( trim( 'ch-look-figure ' . $extra_class ) ) . '">' . $canvas .
   ( $caption && ! $is_detail_page ? '<figcaption>' . esc_html( $caption ) . '</figcaption>' : '' ) . '</figure>' : '';
  $html .= $is_detail_page ? self::shopping_list( $cards ) : self::detail_products( $id );
  if ( $is_detail_page ) {
   if ( '' === trim( $description ) && $caption ) {
    $description = '<p>' . esc_html( $caption ) . '</p>';
   }
   $html .= self::detail_description( $description );
  }
  $html .= '<ul class="ch-look-palette" aria-label="' . esc_attr__( 'Approved palette', 'chidemoon-core' ) . '">';
  foreach ( (array) get_post_meta( $id, self::PALETTE, true ) as $color ) {
   $term = get_term( (int) ( $color['colorId'] ?? 0 ), 'pa_color' );
   if ( ! $term || is_wp_error( $term ) ) { continue; }
   $style = ! empty( $color['hex'] ) && preg_match( '/^#[a-fA-F0-9]{6}$/D', $color['hex'] ) ? ' style="background-color:' . esc_attr( $color['hex'] ) . '"' : '';
   $html .= '<li><span aria-hidden="true"' . $style . '></span>' . esc_html( $term->name ) . ( isset( $color['proportion'] ) ? ' ' . esc_html( (string) round( 100 * $color['proportion'] ) . '%' ) : '' ) . '</li>';
  }
  $size = $is_detail_page && $canvas ? wp_get_attachment_metadata( $image ) : array();
  $ratio = ! empty( $size['width'] ) && ! empty( $size['height'] ) ? absint( $size['width'] ) / absint( $size['height'] ) : 1.5;
  $layout = $is_detail_page ? ' ch-look-page" style="--look-ratio:' . esc_attr( (string) $ratio ) : '';
  return '<div class="ch-look-detail' . $layout . '">' . $html . '</ul></div>';
 }
 private static function detail_icon( string $name ): string {
  $paths = array(
   'left' => 'M19 12H5m7-7-7 7 7 7',
   'next' => 'm15 6-6 6 6 6',
   'prev' => 'm9 6 6 6-6 6',
   'expand' => 'M14 4h6v6m0-6-6 6M4 14v6h6m-6 0 6-6',
  );
  return '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $paths[ $name ] . '"/></svg>';
 }
 private static function shopping_cards( int $id ): array {
  $cards = array();
  foreach ( Chidemoon_Core_Content_Relations::references( $id ) as $product_id ) {
   $product = wc_get_product( $product_id );
   if ( ! $product || ! Chidemoon_Core_Affiliate::is_publicly_eligible( $product ) ) { continue; }
   $cards[ $product_id ] = array(
    'product' => $product,
    'id' => esc_attr( wp_unique_id( 'ch-look-item-' ) ),
    'first' => ! $cards,
    'number' => strtr( (string) ( count( $cards ) + 1 ), array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ) ),
   );
  }
  return $cards;
 }
 private static function shopping_list( array $cards ): string {
  if ( ! $cards ) { return ''; }
  $rail = esc_attr( wp_unique_id( 'ch-look-rail-' ) );
  $html = '<section class="ch-look-list" aria-labelledby="' . $rail . '-title"><div class="ch-look-list-head">'
   . '<h2 id="' . $rail . '-title"><span>فهرست خرید این چیدمون</span><span>محصولات این چیدمون</span></h2>'
   . '<div class="ch-look-arrows" hidden><button type="button" aria-controls="' . $rail . '" aria-label="محصول قبلی">' . self::detail_icon( 'prev' ) . '</button>'
   . '<button type="button" aria-controls="' . $rail . '" aria-label="محصول بعدی">' . self::detail_icon( 'next' ) . '</button></div></div>'
   . '<div class="ch-look-rail" id="' . $rail . '">';
  foreach ( $cards as $card ) {
   $product = $card['product'];
   $url = esc_url( $product->get_permalink() );
   $title = $product->get_name();
   $short = trim( preg_split( '/[،(]|\s+[-|]\s+/u', $title, 2 )[0] );
   $price = Chidemoon_Core_Affiliate::is_offer_available( $product ) ? Chidemoon_Core_Affiliate::hotspot_price( $product ) : 'ناموجود';
   $market = Chidemoon_Core_Affiliate::marketplace( $product );
   $html .= '<article id="' . $card['id'] . '" class="ch-look-item' . ( $card['first'] ? ' is-active' : '' ) . '">'
    . '<a class="ch-look-summary" href="' . $url . '" aria-label="' . esc_attr( $title ) . '">'
    . '<span class="ch-look-thumb">' . $product->get_image( 'woocommerce_thumbnail', array( 'sizes' => '88px', 'alt' => '' ) ) . '<b>' . $card['number'] . '</b></span>'
    . '<span class="ch-look-info"><span class="ch-look-name" title="' . esc_attr( $title ) . '">' . esc_html( $short ?: $title ) . '</span>'
    . '<span class="ch-look-cost">' . $price . '</span></span>' . self::detail_icon( 'left' ) . '</a>'
    . '<button type="button" class="ch-look-choose" aria-label="' . esc_attr( 'انتخاب ' . $title ) . '" hidden>' . self::detail_icon( 'next' ) . '</button>'
    . '<div class="ch-look-actions"><span class="ch-look-market">' . esc_html( $market ) . '</span>' . Chidemoon_Core_Compare::control( $product )
    . '<a class="ch-look-visit" href="' . $url . '">دیدن محصول' . self::detail_icon( 'left' ) . '</a></div></article>';
  }
  return $html . '</div></section>';
 }
 private static function strip_card( WP_Post $look, string $content ): string {
  $url = esc_url( self::scene_url( $look ) );
  $label = get_the_title( $look );
  $content = preg_replace( '~^<h2>.*?</h2>~s', '', $content, 1 ) ?? $content;
  $content = self::scene_sizes( $content, '(max-width: 767px) 82vw, 360px' );
  return '<article class="ch-home-look-card" data-look-id="' . (int) $look->ID . '">' .
   '<h3 class="ch-home-look-title"><a href="' . $url . '">' . esc_html( $label ) . '</a></h3>' .
   self::link_scene( $content, $look ) . '<a class="ch-home-look-link" href="' . $url .
   '">دیدن چیدمون <span class="ch-look-link-arrow" aria-hidden="true">&#8592;</span></a></article>';
 }

 private static function scene_sizes( string $content, string $sizes, bool $hero = false ): string {
  $tags = new WP_HTML_Tag_Processor( $content );
  while ( $tags->next_tag() ) {
   if ( $tags->get_tag() === 'SOURCE' && $tags->get_attribute( 'srcset' ) ) {
    $tags->set_attribute( 'sizes', $sizes );
   }
   if ( $tags->get_tag() !== 'IMG' || ! $tags->has_class( 'ch-scene-image' ) ) { continue; }
   $tags->set_attribute( 'sizes', $sizes );
   $tags->set_attribute( 'loading', $hero ? 'eager' : 'lazy' );
   if ( $hero ) { $tags->set_attribute( 'fetchpriority', 'high' ); }
   else { $tags->remove_attribute( 'fetchpriority' ); }
  }
  return $tags->get_updated_html();
 }

 private static function detail_products( int $id, string $heading = 'محصولات این چیدمون' ): string {
  if ( ! function_exists( 'wc_get_product' ) ) { return ''; }
  $ids = array_filter( Chidemoon_Core_Content_Relations::references( $id ), static function ( int $product_id ): bool {
   $product = wc_get_product( $product_id );
   return $product && Chidemoon_Core_Affiliate::is_publicly_eligible( $product );
  } );
  if ( ! $ids ) { return ''; }

  // This is the shared product Loop Item used by the catalog and homepage.
  $template_id = (int) apply_filters( 'chidemoon_look_product_template_id', 509 );
  $html = '';
  if ( did_action( 'elementor/loaded' ) && 'publish' === get_post_status( $template_id ) ) {
   $grid = \Elementor\Plugin::$instance->elements_manager->create_element_instance( array(
    'id' => 'chlook' . $id,
    'elType' => 'widget',
    'widgetType' => 'loop-grid',
    'settings' => array(
     'template_id' => $template_id,
     '_skin' => 'product',
     'product_query_post_type' => 'by_id',
     'product_query_posts_ids' => array_values( $ids ),
     'product_query_orderby' => 'post__in',
     'posts_per_page' => count( $ids ),
     'columns' => 4,
     'columns_tablet' => 3,
     'columns_mobile' => 2,
    ),
   ) );
   if ( $grid ) {
    $grid->enqueue_styles();
    $grid->enqueue_scripts();
    ob_start();
    $grid->print_element();
    $html = ob_get_clean();
   }
  }
  preg_match_all( '/\be-loop-item-(\d+)\b/', $html, $items );
  if ( array_values( $ids ) !== array_map( 'intval', $items[1] ) ) {
   $html = do_shortcode( '[products columns="4" orderby="post__in" ids="' . implode( ',', $ids ) . '"]' );
  }
  $heading_id = esc_attr( wp_unique_id( 'ch-look-products-heading-' ) );
  return '<section class="ch-look-shopping" aria-labelledby="' . $heading_id . '">'
   . '<h2 id="' . $heading_id . '">' . esc_html( $heading ) . '</h2>' . $html . '</section>';
 }
 private static function scene_url( WP_Post $look ): string {
  return get_permalink( $look );
 }
 private static function link_scene( string $content, WP_Post $look ): string {
  $link = '<a class="ch-look-image-link" href="' . esc_url( self::scene_url( $look ) ) .
   '" aria-label="' . esc_attr( 'مشاهده چیدمون ' . get_the_title( $look ) ) . '"></a>';
  return preg_replace_callback(
   '~<div class="(?:chidemoon-shop-the-look__canvas|ch-scene-canvas)"[^>]*>~',
   static fn( array $match ): string => $match[0] . $link,
   $content,
   1
  ) ?? $content;
 }
 private static function page_heading( int $id ): string {
  return '<h1 class="entry-title">' . esc_html( get_the_title( $id ) ) . '</h1>';
 }
 public static function render_content( string $content ): string {
  if ( ! is_singular( self::POST_TYPE ) || ! in_the_loop() || ! is_main_query() || post_password_required() ) { return $content; }
  $id = get_the_ID();
  // Some older Looks repeat the WordPress title at the start of their description.
  $content = preg_replace_callback( '~^\s*<h1\b[^>]*>(.*?)</h1>\s*~is', static function ( array $match ) use ( $id ): string {
   $title = html_entity_decode( wp_strip_all_tags( $match[1] ), ENT_QUOTES, 'UTF-8' );
   return trim( $title ) === get_the_title( $id ) ? '' : $match[0];
  }, $content, 1 ) ?? $content;
  if ( ! str_contains( $content, 'ch-look-detail' ) && ! str_contains( $content, 'chidemoon-shop-the-look' ) ) {
   $content = self::render( $id, '', true, $content );
  } elseif ( ! preg_match( '~<h1\b~i', $content ) ) {
   $content = self::page_heading( $id ) . $content;
  }
  $query = array(
   'post_type' => self::POST_TYPE, 'post_status' => 'publish',
   'post__not_in' => array( $id ), 'posts_per_page' => 3,
   'meta_query' => array(
    array( 'key' => '_thumbnail_id', 'compare' => 'EXISTS' ),
   ), 'no_found_rows' => true,
  );
  $matches = array( 'relation' => 'OR' );
  foreach ( array( 'chidemoon_room', 'chidemoon_style' ) as $taxonomy ) {
   $terms = wp_get_post_terms( $id, $taxonomy, array( 'fields' => 'ids' ) );
   if ( ! is_wp_error( $terms ) && $terms ) {
    $matches[] = array( 'taxonomy' => $taxonomy, 'terms' => $terms );
   }
  }
  if ( count( $matches ) > 1 ) { $query['tax_query'] = $matches; }
  $related = get_posts( $query );
  if ( ! $related && isset( $query['tax_query'] ) ) {
   unset( $query['tax_query'] );
   $related = get_posts( $query );
  }
  if ( ! $related ) {
   return $content . '<section class="ch-look-related"><h2>چیدمون‌های دیگر</h2><a href="' . esc_url( home_url( '/shop-the-look/' ) ) . '">دیدن گالری چیدمون‌ها</a></section>';
  }
  $heading = isset( $query['tax_query'] ) ? 'چیدمون‌های مشابه' : 'چیدمون‌های دیگر';
  $content .= '<section class="ch-look-more"><div class="ch-look-more-head"><h2>' . $heading . '</h2><a href="' . esc_url( home_url( '/shop-the-look/' ) ) . '">دیدن همه' . self::detail_icon( 'left' ) . '</a></div><div class="ch-look-grid">';
  foreach ( $related as $look ) {
   $scene = self::scene_image( (int) get_post_thumbnail_id( $look->ID ) );
   if ( ! $scene ) { continue; }
   $content .= '<a href="' . esc_url( self::scene_url( $look ) ) . '">' . self::scene_sizes( $scene, '(max-width: 640px) 46vw, (max-width: 1344px) 30vw, 412px' ) . '<span>' . esc_html( get_the_title( $look ) ) . '</span></a>';
  }
  return $content . '</div></section>';
 }
 public static function product_looks(): void { echo self::product_looks_shortcode(); }
 public static function product_looks_shortcode( array $attributes = array() ): string {
  global $wpdb;
  $id = absint( $attributes['product_id'] ?? get_the_ID() );
  $ids = $wpdb->get_col( $wpdb->prepare( "SELECT look_id FROM {$wpdb->prefix}chidemoon_look_products WHERE product_id = %d ORDER BY look_id", $id ) );
  $html = '';
  foreach ( array_unique( $ids ) as $look_id ) {
   if ( 'publish' !== get_post_status( $look_id ) ) { continue; }
   $html .= '<a class="ch-used-look" href="' . esc_url( get_permalink( $look_id ) ) . '">'
    . get_the_post_thumbnail( $look_id, 'medium', array( 'alt' => '', 'sizes' => '105px' ) )
    . '<span>' . esc_html( get_the_title( $look_id ) ) . '<strong>دیدن چیدمون</strong></span></a>';
  }
  return $html ? '<section class="ch-product-looks" aria-label="استفاده در این چیدمون‌ها">' . $html . '</section>' : '';
 }
 public static function register_routes(): void {
  register_rest_route( 'chidemoon-core/v1', '/looks/home', array(
   'methods' => 'GET', 'permission_callback' => '__return_true',
   'args' => array( 'room' => array( 'default' => '', 'type' => 'string', 'sanitize_callback' => 'sanitize_title' ) ),
   'callback' => static function( $request ) {
    $room = (string) $request->get_param( 'room' );
    if ( '' !== $room && ( 'none' === $room || ! get_term_by( 'slug', $room, 'chidemoon_room' ) ) ) { return new WP_Error( 'invalid_room', 'فضا پیدا نشد.', array( 'status' => 404 ) ); }
    return rest_ensure_response( array( 'html' => self::home_tab_cards( $room ) ) );
   },
  ) );
  register_rest_route( 'chidemoon-core/v1', '/looks/product-search', array(
   'methods' => 'GET', 'permission_callback' => static fn() => current_user_can( 'chidemoon_manage_affiliate' ),
   'callback' => static function( $request ) {
    $query = new WP_Query( array( 'post_type' => 'product', 'post_status' => array( 'publish', 'draft', 'pending' ), 'posts_per_page' => 20, 's' => sanitize_text_field( (string) $request->get_param( 'search' ) ), 'tax_query' => array( array( 'taxonomy' => 'product_type', 'field' => 'slug', 'terms' => array( 'external' ) ) ) ) );
    $products = array();
    foreach ( $query->posts as $post ) { if ( current_user_can( 'edit_post', $post->ID ) ) { $products[] = array( 'id' => $post->ID, 'title' => $post->post_title, 'status' => $post->post_status ); } }
    return $products;
   },
  ) );
  register_rest_route( 'chidemoon-core/v1', '/looks/(?P<id>\d+)/preview', array(
   'methods' => 'GET', 'permission_callback' => static fn( $request ) => self::POST_TYPE === get_post_type( (int) $request['id'] ) && ( 'publish' === get_post_status( (int) $request['id'] ) || current_user_can( 'edit_post', (int) $request['id'] ) ),
   'callback' => static fn( $request ) => array( 'html' => self::render( (int) $request['id'] ), 'editUrl' => current_user_can( 'edit_post', (int) $request['id'] ) ? get_edit_post_link( (int) $request['id'], 'raw' ) : null ),
  ) );
  register_rest_route( 'chidemoon-core/v1', '/looks/(?P<id>\d+)/products', array(
   'methods' => 'PUT', 'permission_callback' => static fn( $request ) => current_user_can( 'chidemoon_manage_affiliate' ) && current_user_can( 'edit_post', (int) $request['id'] ),
   'callback' => static function( $request ) {
    try { self::set_relationships( (int) $request['id'], (array) $request->get_param( 'products' ), (string) $request->get_param( 'revision' ), true === $request->get_param( 'confirmHotspots' ) ); return array( 'revision' => (int) get_post_meta( (int) $request['id'], '_chidemoon_look_revision', true ), 'products' => self::relationships( (int) $request['id'] ) ); }
    catch ( Throwable $exception ) { return new WP_Error( 'look_save_rejected', $exception->getMessage(), array( 'status' => 'revision_conflict' === $exception->getMessage() ? 409 : 422 ) ); }
   },
  ) );
 }
 public static function add_editor(): void { add_meta_box( 'chidemoon-look-products', __( 'Look products, roles, hotspots and palette', 'chidemoon-core' ), array( __CLASS__, 'render_editor' ), self::POST_TYPE, 'normal', 'high' ); }
 public static function render_editor( WP_Post $post ): void {
  wp_nonce_field( 'chidemoon_look_' . $post->ID, 'chidemoon_look_nonce' );
  echo '<div class="ch-look-editor"><input type="hidden" name="chidemoon_look_revision" value="' . (int) get_post_meta( $post->ID, '_chidemoon_look_revision', true ) . '"><p>' . esc_html__( 'Products and coordinates belong to this Look. X/Y are paired percentages measured from the image top-left corner. Leave both blank for a list-only item.', 'chidemoon-core' ) . '</p><label>' . esc_html__( 'Find products', 'chidemoon-core' ) . ' <input class="ch-look-product-search" type="search" autocomplete="off"></label><ul class="ch-look-search-results" aria-live="polite"></ul>';
  $cover = get_post_thumbnail_id( $post->ID );
  if ( $cover ) { echo '<figure class="ch-look-editor-canvas" style="position:relative;max-width:900px;margin:16px 0">' . wp_get_attachment_image( $cover, 'large', false, array( 'style' => 'width:100%;height:auto;display:block;' ) ) . '<div class="ch-look-editor-points" style="position:absolute;inset:0;pointer-events:none"></div></figure>'; }
  echo '<div style="overflow-x:auto"><table class="widefat ch-look-editor-table"><thead><tr><th>' . esc_html__( 'Product ID / source key', 'chidemoon-core' ) . '</th><th>' . esc_html__( 'Role', 'chidemoon-core' ) . '</th><th>' . esc_html__( 'Order', 'chidemoon-core' ) . '</th><th>X</th><th>Y</th><th>' . esc_html__( 'Remove', 'chidemoon-core' ) . '</th></tr></thead><tbody>';
  $rows = self::relationships( $post->ID ); $rows[] = array(); $rows[] = array();
  foreach ( $rows as $index => $row ) {
   echo '<tr><td><input type="number" min="1" name="chidemoon_look_products[' . $index . '][productId]" value="' . esc_attr( (string) ( $row['product_id'] ?? '' ) ) . '" aria-label="' . esc_attr__( 'Product ID', 'chidemoon-core' ) . '"><input name="chidemoon_look_products[' . $index . '][sourceKey]" value="' . esc_attr( (string) ( $row['source_key'] ?? '' ) ) . '" aria-label="' . esc_attr__( 'Source key', 'chidemoon-core' ) . '"></td><td><select aria-label="' . esc_attr__( 'Role', 'chidemoon-core' ) . '" name="chidemoon_look_products[' . $index . '][role]">';
   foreach ( array( '', 'main', 'secondary', 'accent', 'decorative' ) as $role ) { echo '<option value="' . esc_attr( $role ) . '" ' . selected( $role, $row['role'] ?? '', false ) . '>' . esc_html__( '' === $role ? 'No role' : ucfirst( $role ), 'chidemoon-core' ) . '</option>'; }
   echo '</select></td>';
   echo '<td><input style="width:65px" type="number" min="0" max="10000" name="chidemoon_look_products[' . $index . '][position]" value="' . (int) ( $row['position'] ?? $index ) . '" aria-label="' . esc_attr__( 'Order', 'chidemoon-core' ) . '"></td>';
   foreach ( array( 'x', 'y' ) as $axis ) { echo '<td><input style="width:80px" type="number" min="0" max="100" step="0.0001" name="chidemoon_look_products[' . $index . '][' . $axis . ']" value="' . esc_attr( (string) ( $row['hotspot_' . $axis] ?? '' ) ) . '" aria-label="' . esc_attr( strtoupper( $axis ) ) . '"></td>'; }
   echo '<td><button type="button" class="button ch-look-remove">' . esc_html__( 'Remove', 'chidemoon-core' ) . '</button></td></tr>';
  }
  echo '</tbody></table></div><p><button type="button" class="button ch-look-add">' . esc_html__( 'Add product', 'chidemoon-core' ) . '</button></p><p><label><input type="checkbox" name="chidemoon_confirm_hotspots" value="1"> ' . esc_html__( 'I reviewed and confirm the displayed hotspot coordinates', 'chidemoon-core' ) . '</label></p><h3>' . esc_html__( 'Approved palette', 'chidemoon-core' ) . '</h3><p>' . esc_html__( 'Select approved colors. HEX and proportion are optional; proportions together cannot exceed 100%.', 'chidemoon-core' ) . '</p><table class="widefat ch-look-palette-editor"><thead><tr><th>' . esc_html__( 'Color', 'chidemoon-core' ) . '</th><th>HEX</th><th>' . esc_html__( 'Proportion (%)', 'chidemoon-core' ) . '</th><th>' . esc_html__( 'Remove', 'chidemoon-core' ) . '</th></tr></thead><tbody>';
  $palette = (array) get_post_meta( $post->ID, self::PALETTE, true ); $palette[] = array();
  $terms = get_terms( array( 'taxonomy' => 'pa_color', 'hide_empty' => false ) );
  foreach ( $palette as $index => $color ) {
   echo '<tr><td><select aria-label="' . esc_attr__( 'Color', 'chidemoon-core' ) . '" name="chidemoon_palette_rows[' . $index . '][colorId]"><option value="">—</option>';
   foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) { echo '<option value="' . (int) $term->term_id . '" ' . selected( $term->term_id, $color['colorId'] ?? '', false ) . '>' . esc_html( $term->name ) . '</option>'; }
   echo '</select></td><td><input name="chidemoon_palette_rows[' . $index . '][hex]" aria-label="HEX" pattern="#[a-fA-F0-9]{6}" placeholder="#aabbcc" value="' . esc_attr( $color['hex'] ?? '' ) . '"></td><td><input name="chidemoon_palette_rows[' . $index . '][proportion]" aria-label="' . esc_attr__( 'Proportion (%)', 'chidemoon-core' ) . '" type="number" min="0" max="100" step="0.01" value="' . esc_attr( isset( $color['proportion'] ) ? (string) ( 100 * $color['proportion'] ) : '' ) . '"></td><td><button type="button" class="button ch-look-palette-remove">' . esc_html__( 'Remove', 'chidemoon-core' ) . '</button></td></tr>';
  }
  echo '</tbody></table><p><button type="button" class="button ch-look-palette-add">' . esc_html__( 'Add color', 'chidemoon-core' ) . '</button></p></div>';
 }
 public static function save_editor( int $id, WP_Post $post ): void {
  if ( wp_is_post_revision( $id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! isset( $_POST['chidemoon_look_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['chidemoon_look_nonce'] ) ), 'chidemoon_look_' . $id ) ) { return; }
  try {
   $rows = array();
   foreach ( (array) ( $_POST['chidemoon_look_products'] ?? array() ) as $row ) {
    if ( ! is_array( $row ) || ( empty( $row['productId'] ) && empty( $row['sourceKey'] ) ) ) { continue; }
    $rows[] = array( 'productId' => (int) ( $row['productId'] ?? 0 ), 'sourceKey' => sanitize_text_field( wp_unslash( $row['sourceKey'] ?? '' ) ), 'role' => sanitize_key( $row['role'] ?? '' ), 'position' => (int) ( $row['position'] ?? count( $rows ) ), 'x' => '' === ( $row['x'] ?? '' ) ? null : (float) $row['x'], 'y' => '' === ( $row['y'] ?? '' ) ? null : (float) $row['y'] );
   }
   $palette_rows = array();
   foreach ( (array) ( $_POST['chidemoon_palette_rows'] ?? array() ) as $color ) {
    if ( ! is_array( $color ) || empty( $color['colorId'] ) ) { continue; }
    $row = array( 'colorId' => (int) $color['colorId'] );
    if ( '' !== ( $color['hex'] ?? '' ) ) { $row['hex'] = sanitize_text_field( wp_unslash( $color['hex'] ) ); }
    if ( '' !== ( $color['proportion'] ?? '' ) ) { if ( ! is_numeric( $color['proportion'] ) ) { throw new InvalidArgumentException( 'Invalid palette proportion' ); } $row['proportion'] = (float) $color['proportion'] / 100; }
    $palette_rows[] = $row;
   }
   $palette = self::palette( $palette_rows );
   self::set_relationships( $id, $rows, sanitize_text_field( wp_unslash( $_POST['chidemoon_look_revision'] ?? '' ) ), ! empty( $_POST['chidemoon_confirm_hotspots'] ) );
   update_post_meta( $id, self::PALETTE, $palette );
  } catch ( Throwable $exception ) { set_transient( 'chidemoon_look_error_' . get_current_user_id(), $exception->getMessage(), 60 ); }
 }
}
