<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/class-chidemoon-core-category-facets.php';

final class Chidemoon_Core_Discovery {
 public static function register(): void {
  add_action('template_redirect', static function(): void {
   if (!is_tax('product_cat')) return;
   $term=get_queried_object();
   $slug=get_term_meta($term->term_id,'_ch_category_redirect',true);
   if (!$slug) return;
   $target=get_term_by('slug',$slug,'product_cat');
   if (!$target) return;
   $url=get_term_link($target);
   if (!is_wp_error($url)) { wp_safe_redirect($url,301); exit; }
  });
  require_once __DIR__ . '/class-chidemoon-core-home-products.php';
  Chidemoon_Core_Home_Products::register();
  add_action( 'wp_enqueue_scripts', static function (): void {
   foreach ( array('css','js') as $type ) {
    $path = 'assets/' . $type . '/category-navigation.' . $type;
    if ( 'css' === $type ) { wp_enqueue_style('chidemoon-category-navigation',CHIDEMOON_CORE_URL.$path,array('chidemoon-public-design'),(string)filemtime(CHIDEMOON_CORE_DIR.$path)); }
    else { wp_enqueue_script('chidemoon-category-navigation',CHIDEMOON_CORE_URL.$path,array('chidemoon-public-design'),(string)filemtime(CHIDEMOON_CORE_DIR.$path),true); }
   }
   $asset = 'assets/css/desktop-navigation.css';
   wp_enqueue_style( 'chidemoon-desktop-navigation', CHIDEMOON_CORE_URL . $asset, array( 'chidemoon-category-navigation' ), (string) filemtime( CHIDEMOON_CORE_DIR . $asset ) );
   $asset = 'assets/js/desktop-navigation.js';
   wp_enqueue_script( 'chidemoon-desktop-navigation', CHIDEMOON_CORE_URL . $asset, array( 'chidemoon-category-navigation' ), (string) filemtime( CHIDEMOON_CORE_DIR . $asset ), true );
   wp_add_inline_script( 'chidemoon-desktop-navigation', 'window.chidemoonDesktopNavigation = ' . wp_json_encode( self::navigation_links(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
  }, 40 );
  add_action( 'woocommerce_product_query', array( __CLASS__, 'filter_archive' ), 25 );
  add_action( 'elementor/query/chidemoon_catalog', array( __CLASS__, 'filter_archive' ), 25 );
  add_action( 'pre_get_posts', static function ( WP_Query $query ): void {
   if ( ! is_admin() && $query->is_main_query() && $query->is_search() && array( 'product' ) === (array) $query->get( 'post_type' ) ) { self::filter_archive( $query ); }
  }, 30 );
  add_shortcode( 'chidemoon_catalog_filters', array( __CLASS__, 'filters' ) );
  add_shortcode( 'chidemoon_catalog_sidebar', array( __CLASS__, 'sidebar_filters' ) );
  add_shortcode( 'chidemoon_category_tree', array( __CLASS__, 'category_tree' ) );
  add_shortcode( 'chidemoon_guided_chooser', array( __CLASS__, 'chooser' ) );
  add_action( 'elementor/widgets/register', array( __CLASS__, 'register_widget' ) );
 }
 public static function category_tree(): string {
  $scope = array_values( array_filter( array_map( 'absint', (array) get_option( 'chidemoon_category_coverage_ids', array() ) ) ) );
  $query = array( 'taxonomy' => 'product_cat', 'hide_empty' => ! $scope, 'hierarchical' => true, 'title_li' => '', 'echo' => false, 'show_count' => false, 'orderby' => 'name' );
  if ( $scope ) { $query['include'] = $scope; }
  $items = wp_list_categories( $query );
  // The shared Elementor template also renders in the header. Only the landing page
  // needs media, and inert templates let the browser load only the selected branch.
  $media = is_page( 'categories' ) ? self::category_media( $query ) : '';
  return '<nav class="ch-category-tree" aria-label="' . esc_attr__( 'دسته‌بندی محصولات', 'chidemoon-core' ) . '"><ul>' . $items . '</ul>' . $media . '</nav>';
 }
 private static function category_media( array $query ): string {
  static $html = null;
  if ( null !== $html ) { return $html; }
  $html = '';
  $terms = get_terms( $query );
  if ( is_wp_error( $terms ) ) { return $html; }

  $parents = array();
  foreach ( $terms as $term ) {
   $parents[ $term->term_id ] = (int) $term->parent;
  }
  $has_children = array_fill_keys( array_values( $parents ), true );
  foreach ( $parents as $id => $parent ) {
   // The page shows cards for the children of each root, or for the root itself if it has no children.
   $parent_is_visible = isset( $parents[ $parent ] );
   if ( $parent_is_visible && isset( $parents[ $parents[ $parent ] ] ) ) { continue; }
   if ( ! $parent_is_visible && isset( $has_children[ $id ] ) ) { continue; }
   $image = self::category_card_image( $id );
   if ( $image ) { $html .= '<template data-category-media="' . (int) $id . '">' . $image . '</template>'; }
  }
  return $html;
 }
 private static function category_card_image( int $term_id ): string {
  $attributes = array( 'alt' => '', 'loading' => 'lazy', 'decoding' => 'async' );
  $thumbnail = absint( get_term_meta( $term_id, 'thumbnail_id', true ) );
  if ( wp_attachment_is_image( $thumbnail ) ) {
   $image = wp_get_attachment_image( $thumbnail, 'medium_large', false, $attributes );
   if ( $image ) { return $image; }
  }
  $products = get_posts( array(
   'post_type' => 'product', 'post_status' => 'publish', 'has_password' => false,
   'posts_per_page' => 8, 'orderby' => 'date ID', 'order' => 'DESC',
   'update_post_term_cache' => false,
   'tax_query' => array(
    array( 'taxonomy' => 'product_cat', 'terms' => array( $term_id ), 'include_children' => true ),
    array( 'taxonomy' => 'product_visibility', 'field' => 'slug', 'terms' => array( 'exclude-from-catalog' ), 'operator' => 'NOT IN' ),
   ),
   'meta_query' => array( array( 'key' => '_thumbnail_id', 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC' ) ),
  ) );
  foreach ( $products as $post ) {
   $thumbnail = get_post_thumbnail_id( $post );
   if ( ! wp_attachment_is_image( $thumbnail ) ) { continue; }
   $image = wp_get_attachment_image( $thumbnail, 'medium_large', false, $attributes );
   if ( $image ) { return $image; }
  }
  return '';
 }
 private static function navigation_links(): array {
  $links = array(
   'home' => home_url( '/' ),
   'categories' => home_url( '/categories/' ),
   'shop' => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' ),
  );
  $links['panels'] = array(
   'shop' => array( array( 'همه محصولات', $links['shop'] ), array( 'دسته‌بندی محصولات', $links['categories'] ) ),
   'comparisons' => array(),
   'shop-the-look' => array(
    array( 'ایده‌ها بر اساس فضا', home_url( '/shop-the-look/room/' ) ),
    array( 'ایده‌ها بر اساس سبک', home_url( '/shop-the-look/styles/' ) ),
   ),
   'guides' => array(),
  );
  foreach ( array( 'shop' => array( 'product-chooser', 'راهنمای انتخاب محصول' ), 'comparisons' => array( 'product-comparison', 'مقایسه محصولات' ) ) as $panel => $entry ) {
   $page = get_page_by_path( $entry[0] );
   if ( $page && 'publish' === $page->post_status ) { $links['panels'][ $panel ][] = array( $entry[1], get_permalink( $page ) ); }
  }
  foreach ( array( 'comparisons' => 2, 'guides' => 3 ) as $section => $limit ) {
   $posts = get_posts( array( 'category_name' => $section, 'posts_per_page' => $limit, 'post_status' => 'publish', 'update_post_meta_cache' => false, 'update_post_term_cache' => false ) );
   foreach ( $posts as $post ) {
    $links['panels'][ $section ][] = array( get_the_title( $post ), get_permalink( $post ) );
   }
  }
  return $links;
 }
 public static function register_widget( $manager ): void { require_once CHIDEMOON_CORE_DIR . 'includes/class-chidemoon-core-elementor-discovery-widget.php'; $manager->register( new Chidemoon_Core_Elementor_Discovery_Widget() ); }
 public static function selection( string $key, array $input ): array {
  $value = $input[ $key ] ?? array();
  if ( is_string( $value ) ) { $value = explode( ',', $value ); }
  if ( ! is_array( $value ) ) { return array(); }
  return array_values( array_unique( array_filter( array_map( static fn( $entry ) => is_scalar( $entry ) ? sanitize_title( (string) $entry ) : '', array_slice( $value, 0, 30 ) ) ) ) );
 }
 public static function groups( string $taxonomy ): array {
  $groups = array(); $terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) );
  foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
   foreach ( (array) get_term_meta( $term->term_id, '_chidemoon_term_groups', true ) as $group ) { if ( $group ) { $groups[ $group ][] = (int) $term->term_id; } }
  }
  return $groups;
 }
 private static function facet_name_key( string $name ): string {
  return preg_replace('/[\s\p{Cf}\p{M}]+/u', '', Chidemoon_Core_Category_Facets::normalize($name));
 }
 private static function facet_aliases( string $taxonomy, array $selected ): array {
  if (!$selected) return [];
  $terms = get_terms(['taxonomy'=>$taxonomy,'hide_empty'=>false]);
  if (is_wp_error($terms)) return $selected;
  $keys = [];
  foreach ($terms as $term) {
   if (in_array($term->slug,$selected,true)) $keys[self::facet_name_key($term->name)] = true;
  }
  foreach ($terms as $term) {
   if (isset($keys[self::facet_name_key($term->name)])) $selected[] = $term->slug;
  }
  return array_values(array_unique($selected));
 }
 public static function query_filters( array $input ): array {
  $tax = array( 'relation' => 'AND', array( 'taxonomy' => 'product_type', 'field' => 'slug', 'terms' => array( 'external' ) ) );
  foreach ( Chidemoon_Core_Enrichment::TAXONOMIES as $field => $taxonomy ) {
   $selected = self::facet_aliases($taxonomy, self::selection( 'ch_' . $field, $input ));
   $group_selected = self::selection( 'ch_' . $field . '_group', $input );
   if ( in_array( $field, array( 'color', 'material' ), true ) && $group_selected ) {
    $group_ids = array(); $groups = self::groups( $taxonomy );
    foreach ( $group_selected as $group ) { $group_ids = array_merge( $group_ids, $groups[ $group ] ?? array() ); }
    $direct = $selected ? get_terms( array( 'taxonomy' => $taxonomy, 'slug' => $selected, 'hide_empty' => false, 'fields' => 'ids' ) ) : array();
    $tax[] = array( 'taxonomy' => $taxonomy, 'field' => 'term_id', 'terms' => array_values( array_unique( array_merge( $group_ids, is_wp_error( $direct ) ? array() : $direct ) ) ) ?: array( 0 ), 'operator' => 'IN' );
   } elseif ( $selected ) { $tax[] = array( 'taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => $selected, 'operator' => 'IN' ); }
  }
  $meta = array( 'relation' => 'AND', array( 'key' => Chidemoon_Core_Affiliate::META_REVIEW_STATE, 'value' => 'reviewed' ) );
  $min = self::number_input( 'ch_min_price', $input ); $max = self::number_input( 'ch_max_price', $input );
  if ( null !== $min || null !== $max ) {
   $meta[] = array( 'key' => '_price', 'value' => array( $min ?? 0, $max ?? 999999999999999 ), 'compare' => 'BETWEEN', 'type' => 'DECIMAL(24,6)' );
  }
  $availability = self::selection( 'ch_availability', $input );
  if ( $availability ) {
   $clauses = array( 'relation' => 'OR' );
   foreach ( $availability as $status ) {
    if ( 'in_stock' === $status ) { $clauses[] = self::available_meta(); }
    elseif ( 'out_of_stock' === $status ) { $clauses[] = array( 'key' => '_chidemoon_availability_status', 'value' => 'out_of_stock' ); }
    elseif ( 'unknown' === $status ) { $clauses[] = array( 'relation' => 'OR', array( 'key' => '_chidemoon_availability_status', 'compare' => 'NOT EXISTS' ), array( 'key' => '_chidemoon_availability_status', 'value' => 'unknown' ), array( 'relation' => 'AND', array( 'key' => '_chidemoon_availability_status', 'value' => 'in_stock' ), array( 'relation' => 'OR', array( 'key' => '_chidemoon_availability_observed_unix', 'compare' => 'NOT EXISTS' ), array( 'key' => '_chidemoon_availability_observed_unix', 'value' => array( time() - Chidemoon_Core_Commercial::FRESHNESS_SECONDS, time() + 300 ), 'compare' => 'NOT BETWEEN', 'type' => 'NUMERIC' ) ) ) ); }
   }
   if ( count( $clauses ) > 1 ) { $meta[] = $clauses; }
  }
  $result = array( 'tax_query' => $tax, 'meta_query' => $meta );
  $matching = Chidemoon_Core_Category_Facets::matching_ids($input);
  if (null !== $matching) { $result['post__in'] = $matching ?: array(0); }
  return $result;
 }
 private static function available_meta(): array { return array( 'relation' => 'AND', array( 'key' => '_chidemoon_availability_status', 'value' => 'in_stock' ), array( 'key' => '_chidemoon_availability_observed_unix', 'value' => array( time() - Chidemoon_Core_Commercial::FRESHNESS_SECONDS, time() + 300 ), 'compare' => 'BETWEEN', 'type' => 'NUMERIC' ), array( 'relation' => 'OR', array( 'key' => Chidemoon_Core_Source_Importer::META_WITHDRAWN, 'value' => '0' ), array( 'key' => Chidemoon_Core_Source_Importer::META_WITHDRAWN, 'compare' => 'NOT EXISTS' ) ) ); }
 public static function filter_archive( WP_Query $query ): void {
  if ( is_admin() || $query->get( '_chidemoon_discovery_filtered' ) ) { return; }
  $query->set( '_chidemoon_discovery_filtered', true );
  $filters = self::query_filters( wp_unslash( $_GET ) );
  foreach ( $filters as $key => $clauses ) {
   $existing = (array) $query->get( $key );
   if ('post__in' === $key) { $query->set($key, $existing ? (array_values(array_intersect($existing,$clauses)) ?: array(0)) : $clauses); }
   else { $query->set( $key, $existing ? array( 'relation' => 'AND', $existing, $clauses ) : $clauses ); }
  }
 }
 public static function number_input( string $key, array $input ): ?float { $value = $input[ $key ] ?? ''; return is_scalar( $value ) && '' !== (string) $value && is_numeric( $value ) && is_finite( (float) $value ) && $value >= 0 && $value <= 999999999999999 ? (float) $value : null; }
 /** Base category scope deliberately ignores selected facets so choices remain editable. */
 public static function category_product_ids(): ?array {
  if ( ! is_product_category() ) { return null; }
  static $cache = array();
  $id = (int) get_queried_object_id();
  if ( ! isset( $cache[$id] ) ) {
   $filters = self::query_filters( array() );
   $filters['tax_query'][] = array( 'taxonomy'=>'product_cat', 'field'=>'term_id', 'terms'=>array($id), 'include_children'=>true );
   $cache[$id] = get_posts( array_merge( array( 'post_type'=>'product', 'post_status'=>'publish', 'posts_per_page'=>-1, 'fields'=>'ids', 'no_found_rows'=>true ), $filters ) );
  }
  return $cache[$id];
 }
 /** Category families choose useful axes; terms still come only from actual products. */
 public static function category_fields(): array {
  $fields = array('color','material','style','room','features','suitability');
  if ( ! is_product_category() ) { return $fields; }
  $term = get_queried_object();
  $profiles = [
   'cushions'=>['room'], 'sofa-throws'=>['room'], 'decorative-textiles'=>['room'],
   'rugs-floor-mats'=>['color','room'], 'carpets'=>['color','material','room'],
   'furniture-decoration'=>['room','style','color','material'],
   'furniture'=>['style','material','color','room'],
   'living-room-furniture'=>['style','material','color'],
   'sofas'=>['style','material','color'],
   'outdoor-seating'=>['material','color'],
   'kids-furniture'=>['material','color'],
   'rocking-chairs'=>['material','color'],
   'dining-tables-chairs'=>['material','color'],
   'coffee-side-tables-poufs'=>['material','style','color'],
   'console-tables'=>['material','style','color'],
   'tv-stands'=>['material','style','color'],
   'runners'=>['material','color'],
   'office-furniture'=>['material','color'],
   'writing-desks'=>['material','color'],
   'bookcases'=>['material','color'],
   'lighting'=>['room','style','color'],
   'floor-bedside-lamps'=>['room','material','color'],
   'desk-lamps'=>['features','color'],
   'wall-lights'=>['room','color'],
   'decorative-lighting'=>['room','color','features'],
   'decorative-accessories'=>['room','material','color'],
   'wall-art'=>['color'],
   'shelves-wall-decor'=>['room','material','color'],
   'storage-baskets'=>['material','room','color'],
   'گل-و-گیاه-مصنوعی'=>['color','room'],
   'ventilation-cooling-and-heating'=>['features'],
   'kitchen-appliances'=>['material','color'],
   'serving'=>['material','color'],
   'kitchen-organizers'=>['material','features'],
   'non-electric-cookware'=>['material','features'],
   'cookware'=>['material','features'],
   'bedroom-essentials'=>['material','color'],
   'bedding'=>['material','color','features'],
   'beds'=>['material','color','style'],
   'nursery-mobiles'=>['color'],
   'vases'=>['material','color'],
  ];
  foreach (array_merge([$term->term_id], get_ancestors($term->term_id,'product_cat')) as $id) {
   $category = get_term($id,'product_cat');
   if ($category && !is_wp_error($category) && isset($profiles[rawurldecode($category->slug)])) {
    return $profiles[rawurldecode($category->slug)];
   }
  }
  $names = array($term->name);
  foreach ( get_ancestors($term->term_id, 'product_cat', 'taxonomy') as $id ) {
   $ancestor = get_term($id, 'product_cat');
   if ( $ancestor && ! is_wp_error($ancestor) ) { $names[] = $ancestor->name; }
  }
  $family = implode(' ', $names);
  if (preg_match('/تابلو/u',$family)) { return array('color'); }
  if ( preg_match('/لوازم برقی|نوشیدنی‌ساز|آماده‌سازی غذا|گرمایشی|ظرفشویی|اسپرسوساز|قهوه‌ساز|چای‌ساز|آسیاب/u', $family) ) {
   return array('features','material','color','suitability');
  }
  if ( preg_match('/آشپزخانه|پخت و پز|پذیرایی|بلور/u', $family) ) {
   return array('material','features','color','style');
  }
  if ( preg_match('/کالای خواب|ملزومات اتاق خواب|پتو|روتختی/u', $family) ) {
   return array('material','suitability','color','features','style');
  }
  return array('style','material','color','room','features','suitability');
 }
 public static function filters( array $attributes = array() ): string {
  $input = wp_unslash( $_GET );
  $html = '<form method="get" class="ch-catalog-filters" aria-label="' . esc_attr__( 'Product filters', 'chidemoon-core' ) . '">';
  foreach ( Chidemoon_Core_Enrichment::TAXONOMIES as $field => $taxonomy ) { if ( 'tags' !== $field ) { $html .= self::facet( $field, $taxonomy, $input ); } }
  foreach ( array( 'color', 'material' ) as $field ) {
   $groups = self::groups( Chidemoon_Core_Enrichment::TAXONOMIES[ $field ] );
   if ( ! $groups ) { continue; }
   $html .= '<fieldset><legend>' . esc_html__( 'color' === $field ? 'Color groups' : 'Material groups', 'chidemoon-core' ) . '</legend>';
   foreach ( array_keys( $groups ) as $group ) { $html .= self::checkbox( 'ch_' . $field . '_group', $group, $group, $input ); }
   $html .= '</fieldset>';
  }
  $html .= '<fieldset><legend>' . esc_html__( 'Availability', 'chidemoon-core' ) . '</legend>';
  foreach ( array( 'in_stock' => 'Available at merchant', 'out_of_stock' => 'Unavailable at merchant', 'unknown' => 'Unconfirmed availability' ) as $value => $label ) { $html .= self::checkbox( 'ch_availability', $value, __( $label, 'chidemoon-core' ), $input ); }
  $html .= '</fieldset>';
  foreach ( array( 'ch_min_price' => 'Minimum price', 'ch_max_price' => 'Maximum price' ) as $key => $label ) { $html .= '<label>' . esc_html__( $label, 'chidemoon-core' ) . ' (' . esc_html( get_woocommerce_currency() ) . ') <input type="number" min="0" step="0.01" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) ( self::number_input( $key, $input ) ?? '' ) ) . '"></label>'; }
  foreach ( array( 's', 'orderby', 'post_type' ) as $key ) { if ( isset( $input[ $key ] ) && is_string( $input[ $key ] ) ) { $html .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( sanitize_text_field( $input[ $key ] ) ) . '">'; } }
  return $html . '<button type="submit">' . esc_html__( 'Apply filters', 'chidemoon-core' ) . '</button></form>';
 }
 public static function sidebar_filters( array $attributes = array() ): string {
  $input = wp_unslash( $_GET );
  $action = wc_get_page_permalink( 'shop' );
  if ( is_product_category() ) { $link = get_term_link( get_queried_object() ); if ( ! is_wp_error( $link ) ) { $action = $link; } }
  if ( is_search() ) {
   $action = home_url( '/' );
   $input['s'] = get_search_query( false );
   $input['content_type'] = 'product';
  }
  $reset = is_search() ? add_query_arg( array( 's' => $input['s'], 'content_type' => 'product' ), $action ) : $action;
  $unit = get_woocommerce_currency_symbol();
  $html = '<form method="get" action="' . esc_url( $action ) . '" class="ch-sidebar-filters" data-price-unit="' . esc_attr( $unit ) . '" aria-label="فیلتر محصولات"><div class="ch-filter-options" tabindex="0" role="region" aria-label="گزینه‌های فیلتر محصولات"><fieldset><legend>قیمت (' . esc_html( $unit ) . ')</legend>';
  foreach ( array( 'ch_min_price' => 'از قیمت', 'ch_max_price' => 'تا قیمت' ) as $key => $label ) {
   $html .= '<label>' . esc_html( $label ) . '<input type="number" inputmode="numeric" min="0" step="1" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) ( self::number_input( $key, $input ) ?? '' ) ) . '" placeholder="' . esc_attr( $unit ) . '"></label>';
  }
  $html .= '</fieldset>';
  $html .= Chidemoon_Core_Category_Facets::render(self::category_product_ids() ?? array(), $input);
  foreach (self::category_fields() as $field) {
   $html .= self::facet($field, Chidemoon_Core_Enrichment::TAXONOMIES[$field], $input);
  }
  foreach ( array( 's', 'orderby', 'post_type', 'content_type' ) as $key ) { if ( isset( $input[ $key ] ) && is_string( $input[ $key ] ) ) { $html .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( sanitize_text_field( $input[ $key ] ) ) . '">'; } }
  return $html . '</div><div class="ch-filter-actions"><button type="submit">اعمال فیلتر</button><a class="ch-sidebar-reset" href="' . esc_url( $reset ) . '">پاک کردن فیلترها</a></div></form>';
 }
 private static function checkbox( string $key, string $value, string $label, array $input ): string { return '<label><input type="checkbox" name="' . esc_attr( $key ) . '[]" value="' . esc_attr( $value ) . '" ' . checked( in_array( $value, self::selection( $key, $input ), true ), true, false ) . '> ' . esc_html( $label ) . '</label> '; }
 private static function facet_label($field){return ['style'=>'سبک‌ها','room'=>'فضاها','color'=>'رنگ‌ها'][$field]??Chidemoon_Core_Enrichment::field_label($field);}
 private static function facet( string $field, string $taxonomy, array $input ): string {
  $scope = self::category_product_ids();
  if (null === $scope && Chidemoon_Core_Primary_Facets::values($taxonomy)) {
   $html='<fieldset><legend>'.esc_html(self::facet_label($field)).'</legend>';
   foreach(Chidemoon_Core_Primary_Facets::terms($taxonomy) as $term)$html.=self::checkbox('ch_'.$field,$term->slug,$term->name,$input);
   return $html.'</fieldset>';
  }
  if ( array() === $scope ) { return ''; }
  $args = array( 'taxonomy' => $taxonomy, 'hide_empty' => true );
  if ( null !== $scope ) { $args['object_ids'] = $scope; }
  $terms = get_terms( $args );
  if ( is_wp_error( $terms ) || ! $terms ) { return ''; }
  $terms = array_values(array_filter($terms, static fn($term) => ! in_array(strtolower(trim($term->name)), array('none','unknown','not applicable','نامشخص','کاربرد ندارد','—','-'), true) && ! ('features' === $field && 'استند چوبی' === $term->name)));
  $selected = self::selection('ch_'.$field,$input);
  $selected_aliases = self::facet_aliases($taxonomy,$selected);
  $unique = [];
  foreach ($terms as $term) {
   $key = self::facet_name_key($term->name);
   if (!isset($unique[$key]) || in_array($term->slug,$selected,true)) $unique[$key] = $term;
  }
  $terms = array_values($unique);
  $input['ch_'.$field] = $selected_aliases;
  // A single value cannot narrow a category and should not consume sidebar space.
  if ( ! $terms || (null !== $scope && count($terms) < 2 && 'room' !== $field) ) { return ''; }
  $html = '<fieldset><legend>' . esc_html( Chidemoon_Core_Enrichment::field_label( $field ) ) . '</legend>';
  $html .= '<label><input type="checkbox" class="ch-facet-all" ' . checked( ! self::selection('ch_' . $field, $input), true, false ) . '> همه</label>';
  foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
   if ('none' === strtolower($term->name)) { continue; }
   if ('features' === $field && 'استند چوبی' === $term->name) { continue; }
   $html .= self::checkbox( 'ch_' . $field, $term->slug, $term->name, $input );
  }
  return $html . '</fieldset>';
 }
 public static function fit( array $dimensions, array $space ): string {
  $requested = array_filter( $space, static fn( $value ) => null !== $value );
  if ( ! $requested ) { return 'insufficient_data'; }
  $missing = false;
  foreach ( $requested as $axis => $limit ) { if ( ! isset( $dimensions[ $axis ] ) ) { $missing = true; } elseif ( $dimensions[ $axis ] > $limit ) { return 'exceeds'; } }
  return $missing ? 'insufficient_data' : 'fits';
 }
 public static function rank( array $ids, array $preferences, array $space = array(), ?float $budget = null ): array {
  $results = array();
  foreach ( $ids as $id ) {
   $product = wc_get_product( $id );
   if ( ! $product instanceof WC_Product || ! Chidemoon_Core_Affiliate::is_publicly_eligible( $product ) || 'in_stock' !== Chidemoon_Core_Commercial::availability( $product ) ) { continue; }
   $observations = Chidemoon_Core_Commercial::observations( $product );
   if ( null !== $budget && ( ! Chidemoon_Core_Commercial::is_fresh( $observations['price']['observedAt'] ?? null ) || '' === $product->get_price() || (float) $product->get_price() > $budget ) ) { continue; }
   $approved = Chidemoon_Core_Enrichment::read( (int) $id );
   $fit = self::fit( $approved['dimensions']['value'] ?? array(), $space );
   if ( 'exceeds' === $fit ) { continue; }
   $matches = array();
   foreach ( $preferences as $field => $preferred ) {
    if ( ! isset( Chidemoon_Core_Enrichment::TAXONOMIES[ $field ] ) || ! $preferred || 'value' !== ( $approved[ $field ]['state'] ?? '' ) ) { continue; }
    $terms = array();
    foreach ( $approved[ $field ]['value'] ?? array() as $term_id ) { $term = get_term( $term_id, Chidemoon_Core_Enrichment::TAXONOMIES[ $field ] ); if ( $term && ! is_wp_error( $term ) && in_array( $term->slug, $preferred, true ) ) { $terms[] = $term->name; } }
    if ( $terms ) { $matches[ $field ] = $terms; }
   }
   $results[] = array( 'id' => (int) $id, 'score' => count( $matches ), 'matches' => $matches, 'fit' => $fit, 'freshness' => max( strtotime( $observations['price']['observedAt'] ?? '' ) ?: 0, strtotime( $observations['availability']['observedAt'] ?? '' ) ?: 0 ), 'identity' => (string) $product->get_meta( Chidemoon_Core_Affiliate::META_SOURCE_KEY, true ) );
  }
  usort( $results, static fn( $left, $right ) => $right['score'] <=> $left['score'] ?: $right['freshness'] <=> $left['freshness'] ?: strcmp( $left['identity'], $right['identity'] ) ?: $left['id'] <=> $right['id'] );
  return $results;
 }
 public static function chooser( array $attributes = array() ): string {
  $input = wp_unslash( $_GET );
  $html = '<form method="get" class="ch-guided-chooser" aria-label="راهنمای انتخاب محصول"><input type="hidden" name="ch_choose" value="1">';
  foreach ( array( 'room', 'style', 'color', 'material' ) as $field ) { $html .= self::facet( $field, Chidemoon_Core_Enrichment::TAXONOMIES[ $field ], $input ); }
  $html .= '<label>' . esc_html__( 'Budget', 'chidemoon-core' ) . ' (' . esc_html( get_woocommerce_currency_symbol() ) . ') <input type="number" inputmode="numeric" min="0" step="1" name="ch_budget" value="' . esc_attr( (string) ( self::number_input( 'ch_budget', $input ) ?? '' ) ) . '"></label>';
  $space = array();
  foreach ( array( 'width', 'depth', 'height' ) as $axis ) { $space[ $axis ] = self::number_input( 'ch_space_' . $axis, $input ); $html .= '<label>' . esc_html( Chidemoon_Core_Enrichment::field_label( $axis ) . ' (سانتی متر)' ) . '<input type="number" inputmode="decimal" min="0" step="0.01" name="ch_space_' . esc_attr( $axis ) . '" value="' . esc_attr( (string) ( $space[ $axis ] ?? '' ) ) . '"></label>'; }
  $html .= '<button type="submit">' . esc_html__( 'Find suitable products', 'chidemoon-core' ) . '</button></form>';
  if ( ! isset( $input['ch_choose'] ) ) { return $html; }
  $requirements = array( 'ch_room' => self::selection( 'ch_room', $input ), 'ch_availability' => array( 'in_stock' ) );
  $query = new WP_Query( array_merge( array( 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true ), self::query_filters( $requirements ) ) );
  $preferences = array(); foreach ( array( 'room', 'style', 'color', 'material' ) as $field ) { $preferences[ $field ] = self::selection( 'ch_' . $field, $input ); }
  $results = self::rank( $query->posts, $preferences, $space, self::number_input( 'ch_budget', $input ) );
  if ( ! $results ) { return $html . '<div class="ch-chooser-empty" role="status"><h2>محصولی با این شرایط پیدا نشد</h2><p>انتخاب ها را تغییر بده یا محصولات بیشتری را در فروشگاه ببین.</p><a href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">دیدن همه محصولات</a></div>'; }
  $page = max( 1, min( 10000, absint( $input['ch_page'] ?? 1 ) ) );
  $html .= '<div class="ch-chooser-results" data-id="ch-chooser-results" aria-live="polite"><p>' . esc_html( number_format_i18n( count( $results ) ) ) . ' ' . esc_html__( 'matching products', 'chidemoon-core' ) . '</p><ul class="ch-chooser-list">';
  $fit_labels = array( 'fits' => __( 'Fits the supplied measurements', 'chidemoon-core' ), 'exceeds' => __( 'Exceeds the supplied measurements', 'chidemoon-core' ), 'insufficient_data' => __( 'Insufficient measurement data', 'chidemoon-core' ) );
  foreach ( array_slice( $results, ( $page - 1 ) * 12, 12 ) as $result ) {
   $product = wc_get_product( $result['id'] );
   $html .= '<li><a href="' . esc_url( get_permalink( $result['id'] ) ) . '">' . wp_get_attachment_image( $product->get_image_id(), 'woocommerce_thumbnail' ) . esc_html( $product->get_name() ) . '</a> ' . $product->get_price_html();
   if ( 'fits' === $result['fit'] && array_filter( $space, static fn( $value ) => null !== $value ) ) { $html .= '<p>' . esc_html( $fit_labels[ $result['fit'] ] ) . '</p>'; }
   $html .= '<ul>';
   foreach ( $result['matches'] as $field => $terms ) { $html .= '<li>' . esc_html( Chidemoon_Core_Enrichment::field_label( $field ) . ': ' . implode( ', ', $terms ) ) . '</li>'; }
   $html .= '</ul>' . Chidemoon_Core_Compare::single_control( $product ) . '</li>';
  }
  $html .= '</ul><nav class="ch-chooser-pagination" aria-label="صفحه های محصولات پیشنهادی">' . paginate_links( array( 'base' => add_query_arg( 'ch_page', '%#%' ), 'format' => '', 'current' => $page, 'total' => max( 1, (int) ceil( count( $results ) / 12 ) ) ) ) . '</nav></div>';
  return $html;
 }
 public static function related_product_ids( int $product_id, int $limit = 12 ): array {
  $fields = Chidemoon_Core_Enrichment::read( $product_id );
  $preferences = array();
  foreach ( array( 'style', 'room', 'color', 'material', 'category' ) as $field ) {
   foreach ( $fields[ $field ]['value'] ?? array() as $id ) { $term = get_term( $id, Chidemoon_Core_Enrichment::TAXONOMIES[ $field ] ); if ( $term && ! is_wp_error( $term ) ) { $preferences[ $field ][] = $term->slug; } }
  }
  $input = array( 'ch_availability' => array( 'in_stock' ) );
  if ( ! empty( $preferences['category'] ) ) { $input['ch_category'] = $preferences['category']; } else { return array(); }
  $query = new WP_Query( array_merge( array( 'post_type' => 'product', 'post_status' => 'publish', 'post__not_in' => array( $product_id ), 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true ), self::query_filters( $input ) ) );
  $ranked = self::rank( $query->posts, $preferences );
  return array_column( array_slice( $ranked, 0, $limit ), 'id' );
 }
 public static function alternatives( int $product_id ): string {
  $html = '';
  foreach ( self::related_product_ids( $product_id, 3 ) as $id ) { $html .= '<li><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></li>'; }
  return $html ? '<p>' . esc_html__( 'Available alternatives', 'chidemoon-core' ) . '</p><ul>' . $html . '</ul>' : '';
 }
}
