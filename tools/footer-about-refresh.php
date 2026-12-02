<?php
/** Refresh the native Elementor footer. Run with wp eval-file as an administrator, optionally with apply. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! current_user_can( 'manage_options' ) ) {
	exit;
}

$apply = in_array( 'apply', $args ?? array(), true );
$post = get_page_by_path( 'chidemoon-site-footer', OBJECT, 'elementor_library' );
if ( ! $post || 'footer' !== get_post_meta( $post->ID, '_elementor_template_type', true ) || ! class_exists( '\\Elementor\\Plugin' ) ) {
	WP_CLI::error( 'The native Chidemoon footer is unavailable.' );
}

$raw = (string) get_post_meta( $post->ID, '_elementor_data', true );
$elements = json_decode( $raw, true );
if ( ! is_array( $elements ) ) {
	WP_CLI::error( 'Invalid footer template data.' );
}

$has_class = static function ( array $node, string $class ): bool {
	$settings = $node['settings'] ?? array();
	return in_array( $class, preg_split( '/\s+/', trim( (string) ( $settings['css_classes'] ?? $settings['_css_classes'] ?? '' ) ) ), true );
};
$sections = array_filter( $elements, static fn( array $node ): bool => $has_class( $node, 'ch-footer' ) );
if ( 1 !== count( $sections ) ) {
	WP_CLI::error( 'Expected one Chidemoon footer section.' );
}

$section_index = array_key_first( $sections );
$children = $sections[ $section_index ]['elements'] ?? array();
$brand_index = null;
$groups = array();
$items_by_path = array();
$groups_by_route = array(
	'/magazine/' => 'editorial',
	'/shop/'     => 'shopping',
);

foreach ( $children as $index => $node ) {
	if ( $has_class( $node, 'ch-footer-about' ) ) {
		$brand_index = $index;
	}
	if ( ! $has_class( $node, 'ch-footer-links' ) ) {
		continue;
	}
	$heading = null;
	$list = null;
	$group = null;
	foreach ( $node['elements'] as $widget_index => $widget ) {
		if ( 'heading' === ( $widget['widgetType'] ?? '' ) ) {
			$heading = $widget_index;
		}
		if ( ! $has_class( $widget, 'ch-footer-nav' ) || 'icon-list' !== ( $widget['widgetType'] ?? '' ) ) {
			continue;
		}
		$list = $widget_index;
		foreach ( $widget['settings']['icon_list'] ?? array() as $item ) {
			$path = wp_parse_url( (string) ( $item['link']['url'] ?? '' ), PHP_URL_PATH );
			if ( ! is_string( $path ) || '' === $path ) {
				continue;
			}
			$path = trailingslashit( $path );
			$items_by_path[ $path ] = $item;
			$group = $groups_by_route[ $path ] ?? $group;
		}
	}
	if ( null === $heading || null === $list || null === $group || isset( $groups[ $group ] ) ) {
		WP_CLI::error( 'The footer navigation differs from the managed template.' );
	}
	$groups[ $group ] = array( $index, $heading, $list );
}

if ( null === $brand_index || ! isset( $groups['editorial'], $groups['shopping'] ) ) {
	WP_CLI::error( 'Expected the brand and both navigation groups.' );
}

$brand = &$children[ $brand_index ];
$copy_changes = array();
foreach ( $brand['elements'] as &$widget ) {
	if ( 'text-editor' !== ( $widget['widgetType'] ?? '' ) ) {
		continue;
	}
	$is_tagline = $has_class( $widget, 'ch-footer-tagline' );
	$key = $is_tagline ? 'tagline' : 'intro';
	$copy_changes[ $key ] = ( $copy_changes[ $key ] ?? 0 ) + 1;
	$widget['settings']['editor'] = $is_tagline
		? '<p>خانه دلخواهت</p>'
		: '<p>چیدمون، مجله دکوراسیون و راهنمای انتخاب وسایل خانه.</p>';
}
unset( $widget, $brand );
if ( 1 !== ( $copy_changes['tagline'] ?? 0 ) || 1 !== ( $copy_changes['intro'] ?? 0 ) ) {
	WP_CLI::error( 'Expected one slogan and one brand introduction.' );
}

$labels = array(
	'editorial' => array(
		'/shop-the-look/' => 'ایده‌های چیدمان',
		'/magazine/'      => 'مجله چیدمون',
		'/comparisons/'   => 'مقاله‌های مقایسه',
	),
	'shopping' => array(
		'/shop/'               => 'همه محصولات',
		'/guides/'             => 'راهنمای خرید',
		'/product-comparison/' => 'مقایسه محصولات',
	),
);
$group_titles = array( 'editorial' => 'ایده و مجله', 'shopping' => 'انتخاب و خرید' );
$managed_paths = $labels['editorial'] + $labels['shopping'] + array( '/product-category/desk-lamps/' => '' );
$footer_children = array( $children[ $brand_index ] );
foreach ( $labels as $group => $links ) {
	list( $index, $heading, $list ) = $groups[ $group ];
	$node = $children[ $index ];
	$node['settings']['html_tag'] = 'nav';
	$node['elements'][ $heading ]['settings']['title'] = $group_titles[ $group ];
	$list_settings = &$node['elements'][ $list ]['settings'];
	$custom_items = array_filter( $list_settings['icon_list'] ?? array(), static function ( array $item ) use ( $managed_paths ): bool {
		$path = (string) wp_parse_url( (string) ( $item['link']['url'] ?? '' ), PHP_URL_PATH );
		return ! isset( $managed_paths[ trailingslashit( $path ) ] );
	} );
	$list_settings['icon_list'] = array();
	foreach ( $links as $path => $label ) {
		$item = $items_by_path[ $path ] ?? array( '_id' => substr( md5( 'chidemoon-footer:' . $path ), 0, 7 ), 'link' => array( 'url' => $path ) );
		$item['text'] = $label;
		$item['selected_icon'] = array( 'value' => 'fas fa-arrow-left', 'library' => 'fa-solid' );
		$list_settings['icon_list'][] = $item;
	}
	$list_settings['icon_list'] = array_merge( $list_settings['icon_list'], array_values( $custom_items ) );
	unset( $list_settings );
	$footer_children[] = $node;
	unset( $children[ $index ] );
}
unset( $children[ $brand_index ] );
$keep = static fn( array $node ): bool => ! $has_class( $node, 'ch-footer-bottom' );
$elements[ $section_index ]['elements'] = array_merge( $footer_children, array_values( array_filter( $children, $keep ) ) );
$elements = array_values( array_filter( $elements, $keep ) );

if ( $elements === json_decode( $raw, true ) ) {
	WP_CLI::success( 'The footer is already up to date.' );
	return;
}

WP_CLI::log( 'Footer #' . $post->ID . ' will use the two approved navigation groups and the new brand copy.' );
if ( ! $apply ) {
	WP_CLI::success( 'Preview complete. Pass apply to save the footer.' );
	return;
}

$document = \Elementor\Plugin::$instance->documents->get( $post->ID, false );
if ( ! $document || $raw !== get_post_meta( $post->ID, '_elementor_data', true ) ) {
	WP_CLI::error( 'The footer changed while preparing the update. Run the preview again.' );
}
$backup_key = '_chidemoon_pre_footer_redesign_elementor_data';
if ( ! metadata_exists( 'post', $post->ID, $backup_key ) && ! add_post_meta( $post->ID, $backup_key, wp_slash( $raw ), true ) ) {
	WP_CLI::error( 'Could not save the previous footer data.' );
}
if ( ! $document->save( array( 'elements' => $elements ) ) ) {
	WP_CLI::error( 'Elementor could not save the footer.' );
}
\Elementor\Plugin::$instance->files_manager->clear_cache();
WP_CLI::success( 'Updated the native Elementor footer.' );
