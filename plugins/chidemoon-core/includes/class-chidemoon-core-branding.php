<?php
/** Approved direction 03 assets and their public presentation. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Chidemoon_Core_Branding {

	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ), 40 );
		add_action( 'login_enqueue_scripts', array( self::class, 'login_style' ) );
		add_filter( 'login_headerurl', static fn() => home_url( '/' ) );
		add_filter( 'login_headertext', static fn() => 'چیدمون — خانه، به سلیقه تو' );
		add_action( 'wp_head', array( self::class, 'share_head' ), 0 );
		foreach ( array( 'facebook', 'twitter' ) as $network ) {
			add_filter( "rank_math/opengraph/{$network}/image", static fn( $url ) => is_front_page() ? self::asset_url( 'chidemoon-share-look.jpg' ) : $url );
			add_filter( "rank_math/opengraph/{$network}/image_array", static function ( $image ) {
				if ( is_front_page() && ( $image['url'] ?? '' ) === self::asset_url( 'chidemoon-share-look.jpg' ) ) {
					$image['width'] = 1200;
					$image['height'] = 630;
					$image['alt'] = 'پذیرایی مدرن با نقاط شاپ د لوک چیدمون';
				}
				return $image;
			} );
		}
	}

	public static function asset_url( string $file ): string {
		return CHIDEMOON_CORE_URL . 'assets/brand/' . $file;
	}

	public static function enqueue(): void {
		$path = CHIDEMOON_CORE_DIR . 'assets/css/branding.css';
		wp_enqueue_style( 'chidemoon-branding', CHIDEMOON_CORE_URL . 'assets/css/branding.css', array( 'chidemoon-public-design' ), (string) filemtime( $path ) );
	}

	public static function login_style(): void {
		wp_enqueue_style( 'chidemoon-login-brand', CHIDEMOON_CORE_URL . 'assets/css/branding.css', array(), (string) filemtime( CHIDEMOON_CORE_DIR . 'assets/css/branding.css' ) );
		wp_add_inline_style( 'chidemoon-login-brand', '.login h1 a { background-image: url("' . esc_url( self::asset_url( 'chidemoon-logo-fa.svg' ) ) . '"); }' );
	}

	/** Complete the social metadata without duplicating Rank Math's tags. */
	public static function share_head(): void {
		if ( is_404() || is_feed() || is_preview() || is_embed() || is_admin() ) { return; }
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			add_action( 'rank_math/head', static function () { ob_start(); }, 29 );
			add_action( 'rank_math/head', static function () {
				self::share_tags( ob_get_clean() );
			}, 31 );
		} elseif ( ! defined( 'WPSEO_VERSION' ) && ! defined( 'AIOSEO_VERSION' ) && ! defined( 'SEOPRESS_VERSION' ) ) {
			self::share_tags( '' );
		}
	}

	private static function share_tags( string $head ): void {
		global $wp_query;
		$existing = array();
		$tags = new WP_HTML_Tag_Processor( $head );
		while ( $tags->next_tag( 'meta' ) ) {
			$key = $tags->get_attribute( 'property' ) ?: $tags->get_attribute( 'name' );
			if ( is_string( $key ) ) { $existing[ $key ] ??= (string) $tags->get_attribute( 'content' ); }
		}
		$title = $existing['og:title'] ?? wp_get_document_title();
		$desc = $existing['og:description'] ?? '';
		$url = $existing['og:url'] ?? get_pagenum_link( max( 1, (int) get_query_var( 'paged' ) ), false );
		$image = $existing['og:image'] ?? '';
		$term = Chidemoon_Core_Look_Pages::current_term();
		$names = array();
		$cover = '';
		$private = is_singular() && ( 'publish' !== get_post_status( get_queried_object_id() ) || post_password_required() );
		if ( ! $private ) {
			foreach ( $wp_query->posts as $post ) {
				if ( ! ( $post instanceof WP_Post ) || 'publish' !== $post->post_status || $post->post_password ) { continue; }
				$names[] = get_the_title( $post );
				$cover = $cover ?: get_the_post_thumbnail_url( $post, 'large' );
				if ( count( $names ) >= 3 && $cover ) { break; }
			}
		}
		$list = implode( '، ', array_slice( $names, 0, 3 ) );
		if ( $private ) {
			$desc = $image = '';
		} elseif ( is_front_page() ) {
			$image = self::asset_url( 'chidemoon-share-look.jpg' );
			$desc = $desc ?: 'ایده‌های چیدمان خانه را ببینید و محصولات را مقایسه کنید.';
			$url = home_url( '/' );
		} elseif ( is_search() ) {
			$query = get_search_query( false );
			$type = Chidemoon_Core_Search_Facets::selected_type();
			$label = 'look' === $type ? 'ایده‌های چیدمون' : ( 'post' === $type ? 'مطالب' : 'محصولات' );
			$title = "جست‌وجوی «{$query}» در {$label} | چیدمون";
			$desc = $list ? "نتایج جست‌وجو برای «{$query}»؛ {$list}" : "برای «{$query}» نتیجه‌ای پیدا نشد. عبارت دیگری را در چیدمون جست‌وجو کنید.";
			$image = $cover;
			$url = add_query_arg( 's', rawurlencode( $query ), home_url( '/' ) );
			if ( $type ) { $url = add_query_arg( 'content_type', $type, $url ); }
		} elseif ( is_page( 'product-comparison' ) && function_exists( 'wc_get_product' ) ) {
			$products = Chidemoon_Core_Compare::products_from_request();
			$image = self::asset_url( 'compare-cards.png' );
			$desc = 'دو تا چهار محصول را انتخاب کنید و قیمت و مشخصاتشان را کنار هم ببینید.';
			if ( $products ) {
				$labels = array_map( static fn( $p ) => $p->get_name(), $products );
				$title = 'مقایسه ' . implode( ' و ', $labels ) . ' | چیدمون';
				$desc = 'قیمت و مشخصات این محصولات را کنار هم ببینید؛ ' . implode( '، ', $labels );
				$image = get_the_post_thumbnail_url( $products[0]->get_id(), 'large' ) ?: $image;
				$url = Chidemoon_Core_Compare::comparison_url( array_map( static fn( $p ) => $p->get_id(), $products ) );
			}
		} elseif ( $term || is_page( array( 'shop-the-look', 'styles', 'room' ) ) ) {
			$args = array( 'post_type'=>'chidemoon_look', 'post_status'=>'publish', 'has_password'=>false, 'numberposts'=>1, 'meta_key'=>'_thumbnail_id' );
			if ( $term ) {
				$args['tax_query'] = array( array( 'taxonomy'=>$term->taxonomy, 'terms'=>array( $term->term_id ) ) );
				$title = Chidemoon_Core_Look_Pages::title( $term );
				$desc = Chidemoon_Core_Look_Pages::description( $term );
			} else {
				$desc = 'ایده‌های چیدمان خانه را بر اساس فضا و سبک ببینید و محصولات داخل هر تصویر را پیدا کنید.';
			}
			$looks = get_posts( $args );
			$image = $cover ?: ( $looks ? get_the_post_thumbnail_url( $looks[0], 'large' ) : $image );
		} elseif ( is_archive() || is_home() ) {
			$object = get_queried_object();
			$thumb = $object instanceof WP_Term ? get_term_meta( $object->term_id, 'thumbnail_id', true ) : 0;
			$image = wp_get_attachment_image_url( $thumb, 'large' ) ?: ( $cover ?: $image );
			$desc = $object instanceof WP_Term ? term_description() : '';
			$desc = $desc ?: ( $list ? $title . '؛ ' . $list : $title );
		} elseif ( is_singular() ) {
			$url = get_permalink( get_queried_object_id() );
			$image = $cover ?: $image;
			if ( is_singular( 'chidemoon_look' ) ) {
				$desc = 'چیدمان «' . get_the_title() . '» را ببینید و با انتخاب نقاط تصویر، قیمت و مشخصات وسایل را بررسی کنید.';
			} elseif ( ! $desc ) {
				$desc = get_post_field( 'post_excerpt', get_queried_object_id() ) ?: strip_shortcodes( get_post_field( 'post_content', get_queried_object_id() ) );
			}
		}
		if ( get_query_var( 'paged' ) > 1 ) { $url = get_pagenum_link( get_query_var( 'paged' ), false ); }
		$image = $image ?: self::asset_url( 'chidemoon-share-look.jpg' );
		$clean = static fn( $s ) => trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $s ) ) );
		$title = wp_html_excerpt( $clean( $title ) ?: get_bloginfo( 'name' ), 150, '…' );
		$desc = wp_html_excerpt( $clean( $desc ) ?: $title, 200, '…' );
		$values = array( 'og:title'=>$title, 'og:description'=>$desc, 'og:url'=>$url, 'og:image'=>$image, 'og:image:alt'=>$title,
			'twitter:card'=>'summary_large_image', 'twitter:title'=>$title, 'twitter:description'=>$desc, 'twitter:image'=>$image, 'twitter:image:alt'=>$title );
		if ( empty( $existing['og:type'] ) ) { $values['og:type'] = is_singular( 'post' ) ? 'article' : 'website'; }
		if ( empty( $existing['og:site_name'] ) ) { $values['og:site_name'] = get_bloginfo( 'name' ); }
		// Drop dimensions and MIME data belonging to a replaced image only.
		$head = preg_replace_callback( '/<meta\b[^>]*>/i', static function ( $m ) use ( $values, $existing, $image ) {
			$tag = new WP_HTML_Tag_Processor( $m[0] );
			if ( ! $tag->next_tag() ) { return $m[0]; }
			$key = $tag->get_attribute( 'property' ) ?: $tag->get_attribute( 'name' );
			return isset( $values[$key] ) || ( $image !== ( $existing['og:image'] ?? '' ) && str_starts_with( (string) $key, 'og:image:' ) ) ? '' : $m[0];
		}, $head );
		echo $head;
		foreach ( $values as $key => $value ) {
			printf( '<meta %s="%s" content="%s">' . "\n", str_starts_with( $key, 'og:' ) ? 'property' : 'name', esc_attr( $key ), esc_attr( $value ) );
		}
	}
}
