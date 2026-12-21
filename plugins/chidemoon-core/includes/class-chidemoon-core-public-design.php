<?php
/**
 * The small public baseline shared by Elementor templates and Core widgets.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Chidemoon_Core_Public_Design {
	public static function register(): void {
		require_once __DIR__ . '/class-chidemoon-core-catalog-empty.php';
		Chidemoon_Core_Catalog_Empty::register();
		add_filter( 'elementor/widget/render_content', array( __CLASS__, 'polish_public_copy' ), 100, 2 );
		add_filter( 'elementor/widget/render_content', static function ( string $html, $widget ): string {
			if ( ! is_front_page() || 'text-editor' !== $widget->get_name() || '118012b7' !== $widget->get_id() ) {
				return $html;
			}

			if ( ! preg_match( '~^\s*(<p>[^<]+?[.!؟])\s+(.+?)</p>(.*)$~su', $html, $parts ) ) {
				return $html;
			}

			$id = esc_attr( wp_unique_id( 'ch-home-about-rest-' ) );
			return $parts[1] . '<span id="' . $id . '"> ' . $parts[2] . '</span></p>'
				. '<button type="button" class="ch-home-about-more" aria-controls="' . $id
				. '" hidden>نمایش بیشتر</button>' . $parts[3];
		}, 110, 2 );
		add_filter( 'the_title', array( __CLASS__, 'normalize_persian' ), 100 );
		add_filter( 'term_name', array( __CLASS__, 'normalize_persian' ), 100 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 30 );
		add_filter( 'comment_form_logged_in', '__return_empty_string' );
		require_once __DIR__ . '/comment-form.php';
		add_action( 'elementor/query/chidemoon_looks', array( __CLASS__, 'looks_query' ) );
		add_action( 'elementor/query/chidemoon_related_posts', array( __CLASS__, 'related_posts_query' ) );
		add_shortcode( 'chidemoon_room_filters', array( __CLASS__, 'room_filters' ) );
		add_filter( 'hello_elementor_skip_link_url', static fn(): string => is_singular( Chidemoon_Core_Looks::POST_TYPE ) || ( is_page() && is_page_template( 'default' ) ) ? '#content' : '#chidemoon-content' );
		// The category drawer label precedes the document heading.
		add_filter( 'elementor/frontend/the_content', static function ( string $html ): string {
			if ( is_search() ) {
				// Product-only search no longer needs the hidden multi-content hint.
				$html = str_replace( '<p>نتیجه‌ها از میان محصولات، ایده‌ها، راهنماها و مقایسه‌ها هستند.</p>', '', $html );
			}
			// Footer link groups start their own sections regardless of the last main heading.
			$html = preg_replace( '~<h3( class="elementor-heading-title[^"]*")>(ایده و مجله|انتخاب و خرید)</h3>~u', '<h2$1>$2</h2>', $html ) ?? $html;
			return preg_replace( '~<h2( class="elementor-heading-title[^"]*")>دسته‌های محصولات</h2>~u', '<div$1>دسته‌های محصولات</div>', $html, 1 ) ?? $html;
		} );
		add_filter( 'the_content', static function ( string $html ): string {
			if ( ! is_page() || ! str_contains( $html, 'seo-article-card' ) ) {
				return $html;
			}
			// Embedded articles sit below the page title. Preserve their internal hierarchy.
			return preg_replace_callback( '~<article\b[^>]*\bseo-article-card\b[^>]*>.*?</article>~is', static function ( $article ) {
				if ( ! preg_match( '~<h1\b~i', $article[0] ) ) {
					return $article[0];
				}
				return preg_replace_callback( '~(</?h)([1-5])\b~i', static fn( $tag ) => $tag[1] . ( (int) $tag[2] + 1 ), $article[0] );
			}, $html ) ?? $html;
		}, 100 );
		add_filter( 'hello_elementor_skip_link_text', static fn(): string => 'رفتن به محتوا' );
		add_filter( 'elementor/fonts/additional_fonts', array( __CLASS__, 'fonts' ) );
		add_filter( 'elementor/utils/get_the_archive_title', static function ( string $title ): string {
			return is_home() ? get_the_title( (int) get_option( 'page_for_posts' ) ) : $title;
		} );
		add_filter( 'elementor/widget/render_content', array( __CLASS__, 'featured_image' ), 10, 2 );
		add_filter( 'elementor/widget/render_content', array( __CLASS__, 'product_card_media' ), 15, 2 );
		add_filter( 'elementor/widget/render_content', array( __CLASS__, 'content_card_details' ), 20, 2 );
		add_action( 'woocommerce_after_shop_loop_item_title', array( __CLASS__, 'loop_merchant' ), 11 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( __CLASS__, 'loop_offer_text' ), 110, 2 );
		add_filter( 'woocommerce_loop_add_to_cart_args', array( __CLASS__, 'loop_offer_label' ), 110, 2 );
		add_filter( 'wc_price_args', array( __CLASS__, 'public_toman_format' ), 100 );
		add_filter( 'formatted_woocommerce_price', array( __CLASS__, 'public_price_digits' ), 100 );
		add_filter( 'wc_price', array( __CLASS__, 'mark_long_toman_amount' ), 100, 3 );
		add_filter( 'woocommerce_catalog_orderby', array( __CLASS__, 'catalog_orderby_labels' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'widgets' ) );
		add_action( 'elementor/dynamic_tags/register', array( __CLASS__, 'data_tags' ) );
		add_action( 'elementor/query/chidemoon_related_products', array( __CLASS__, 'related_products_query' ) );
		add_filter( 'elementor/query/get_query_args/current_query', array( __CLASS__, 'catalog_query_args' ) );
		add_action( 'woocommerce_product_query', array( __CLASS__, 'shuffle_shop_query' ) );
		add_filter( 'loop_shop_per_page', static fn() => 24, 100 );
		add_filter( 'posts_clauses', array( __CLASS__, 'catalog_ordering_clauses' ), 100, 2 );
		add_action( 'pre_get_posts', static function ( WP_Query $query ): void {
			if ( ! is_admin() && $query->is_main_query() && $query->is_search() ) {
				$query->set( 'post_type', 'product' );
			}
		} );
		add_filter( 'gettext', static function ( string $translation, string $text, string $domain ): string {
			return 'hello-elementor' === $domain && 'Skip to content' === $text && is_rtl() ? 'رفتن به محتوا' : $translation;
		}, 10, 3 );
	}

	public static function normalize_persian( string $text ): string {
		if ( is_admin() ) { return $text; }
		return str_replace( array( "\u{0654}", "\u{0655}", 'ه', 'ه', 'ثبت‌شده', 'بررسی‌شده', 'دسته‌بندی', 'جست‌وجو', 'فیلتر‌ها' ), array( '', '', 'ه', 'ه', 'ثبت شده', 'بررسی شده', 'دسته بندی', 'جستجو', 'فیلترها' ), $text );
	}

	public static function polish_public_copy( string $content, $widget ): string {
		if ( is_admin() || ! class_exists( 'DOMDocument' ) || '' === trim( $content ) ) { return $content; }
		if ( in_array( $widget->get_name(), array( 'loop-grid', 'posts', 'archive-posts' ), true ) && str_contains( $content, 'هنوز مطلبی در این بخش منتشر نشده است.' ) ) { return ''; }
		$document = new DOMDocument( '1.0', 'UTF-8' );
		$previous = libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="UTF-8"><div id="ch-copy-root">' . $content . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET );
		libxml_clear_errors(); libxml_use_internal_errors( $previous );
		$xpath = new DOMXPath( $document );
		foreach ( $xpath->query( '//text()[not(ancestor::script) and not(ancestor::style) and not(ancestor::textarea) and not(ancestor::code)]' ) as $node ) {
			$text = self::normalize_persian( $node->nodeValue );
			$text = str_replace( array( 'مشخصات بررسی شده', 'مقاله‌های مقایسه چیدمون به تفاوت کاربرد، اندازه و شرایط استفاده می‌پردازند.', 'مقایسه‌های تحریریه را بخوان و تفاوت گزینه‌ها را بر اساس کاربرد، اندازه و نیاز خانه‌ات بررسی کن.' ), array( 'مشخصات محصول', 'بین چند گزینه مرددی؟ تفاوت‌ها را ببین و مناسب‌ترین را برای خانه‌ات انتخاب کن.', '' ), $text );
			if ( in_array( trim( $text ), array( 'خواندن مطلب', 'مشاهده نتیجه', 'مشاهده نتیجه' ), true ) && in_array( $widget->get_name(), array( 'button', 'posts', 'archive-posts' ), true ) ) { $text = 'product' === get_post_type( get_the_ID() ) ? 'دیدن محصول' : ( 'مقایسه' === self::post_card_label( get_the_ID() ) ? 'مشاهده بیشتر' : 'خواندن ' . self::post_card_label( get_the_ID() ) ); }
			$node->nodeValue = $text;
		}
		$root = $document->getElementById( 'ch-copy-root' );
		if ( ! $root ) { return $content; }
		$result = ''; foreach ( $root->childNodes as $child ) { $result .= $document->saveHTML( $child ); }
		return $result;
	}

	public static function catalog_query_args( array $args ): array {
		$order = $_GET['orderby'] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'product_query' === ( $args['wc_query'] ?? '' ) && is_string( $order ) && in_array( $order, array( 'price', 'price-desc', 'popularity', 'rating' ), true ) ) {
			// Woo removes its SQL ordering filters after the main query. Elementor
			// clones the query vars, so remember the sort for this clone only.
			$args['_chidemoon_catalog_orderby'] = $order;
		}
		return $args;
	}

	public static function shuffle_shop_query( WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_post_type_archive( 'product' ) || $query->is_search() || $query->is_tax() ) { return; }
		$order = $_GET['orderby'] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $order || 'menu_order' === $order ) {
			$query->set( '_chidemoon_catalog_orderby', 'shuffle' );
		}
	}

	public static function catalog_ordering_clauses( array $clauses, WP_Query $query ): array {
		if ( is_admin() || 'product_query' !== $query->get( 'wc_query' ) || ! function_exists( 'WC' ) ) { return $clauses; }
		if ( 'shuffle' === $query->get( '_chidemoon_catalog_orderby' ) ) {
			global $wpdb;
			// A fixed hash mixes consecutive product IDs and keeps pagination consistent.
			// Newly published products participate in the same order automatically.
			$clauses['orderby'] = "MD5(CONCAT('chidemoon-shop:', {$wpdb->posts}.ID)), {$wpdb->posts}.ID";
			return $clauses;
		}
		$methods = array( 'price' => 'order_by_price_asc_post_clauses', 'price-desc' => 'order_by_price_desc_post_clauses', 'popularity' => 'order_by_popularity_post_clauses', 'rating' => 'order_by_rating_post_clauses' );
		$method = $methods[ $query->get( '_chidemoon_catalog_orderby' ) ] ?? '';
		return $method && is_callable( array( WC()->query, $method ) ) ? WC()->query->$method( $clauses ) : $clauses;
	}

	public static function widgets( $manager ): void {
		require_once CHIDEMOON_CORE_DIR . 'includes/class-chidemoon-core-elementor-product-context-widget.php';
		$manager->register( new Chidemoon_Core_Elementor_Product_Context_Widget() );
		require_once CHIDEMOON_CORE_DIR . 'includes/class-chidemoon-core-elementor-product-offer-widget.php';
		require_once CHIDEMOON_CORE_DIR . 'includes/class-chidemoon-core-elementor-room-filters-widget.php';
		require_once CHIDEMOON_CORE_DIR . 'includes/class-chidemoon-core-elementor-product-actions-widget.php';
		require_once CHIDEMOON_CORE_DIR . 'includes/class-chidemoon-core-elementor-catalog-tools-widget.php';
		$manager->register( new Chidemoon_Core_Elementor_Product_Offer_Widget() );
		$manager->register( new Chidemoon_Core_Elementor_Room_Filters_Widget() );
		$manager->register( new Chidemoon_Core_Elementor_Product_Actions_Widget() );
		$manager->register( new Chidemoon_Core_Elementor_Catalog_Tools_Widget() );
		if ( class_exists( '\\ElementorPro\\Modules\\Woocommerce\\Widgets\\Product_Data_Tabs' ) ) {
			require_once CHIDEMOON_CORE_DIR . 'includes/class-chidemoon-core-elementor-product-extra-tabs-widget.php';
			$manager->register( new Chidemoon_Core_Elementor_Product_Extra_Tabs_Widget() );
		}
	}

	public static function data_tags( $manager ): void {
		require_once CHIDEMOON_CORE_DIR . 'includes/class-chidemoon-core-elementor-data-tags.php';
		$manager->register_group( 'chidemoon', array( 'title' => 'چیدمون' ) );
		$manager->register( new Chidemoon_Core_Elementor_Content_Label_Tag() );
		$manager->register( new Chidemoon_Core_Elementor_Product_Field_Tag() );
	}

	public static function related_products_query( WP_Query $query ): void {
		static $ranking = false;
		// Elementor keeps its pre_get_posts callback active during custom queries.
		// The ranking lookup must not re-enter this filter or change its own query.
		if ( $ranking ) { return; }
		$id = (int) get_queried_object_id();
		$query->set( 'post_type', 'product' );
		$query->set( 'post_status', 'publish' );
		if ( function_exists( 'WC' ) && WC()->query ) {
			$query->set( 'tax_query', WC()->query->get_tax_query( (array) $query->get( 'tax_query' ) ) );
			$query->set( 'meta_query', WC()->query->get_meta_query( (array) $query->get( 'meta_query' ) ) );
		}
		if ( $id && 'product' === get_post_type( $id ) ) {
			if ( Chidemoon_Core_Enrichment::read( $id ) ) {
				$ranking = true;
				try {
					$ranked = Chidemoon_Core_Discovery::related_product_ids( $id );
				} finally {
					$ranking = false;
				}
				$existing = (array) $query->get( 'post__in' );
				$query->set( 'post__in', ( $existing ? array_values( array_intersect( $ranked, $existing ) ) : $ranked ) ?: array( 0 ) );
				$query->set( 'orderby', 'post__in' );
				return;
			}
			$query->set( 'post__not_in', array_values( array_unique( array_merge( (array) $query->get( 'post__not_in' ), array( $id ) ) ) ) );
			if ( $query->get( 'post__in' ) ) {
				$included = array_values( array_diff( (array) $query->get( 'post__in' ), (array) $query->get( 'post__not_in' ) ) );
				$query->set( 'post__in', $included ?: array( 0 ) );
			}
			$categories = wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $categories ) && $categories ) {
				$query->set( 'tax_query', array( 'relation' => 'AND', (array) $query->get( 'tax_query' ), array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => $categories ) ) );
			}
		}
	}

	public static function featured_image( string $content, $widget ): string {
		if ( 'theme-post-featured-image' === $widget->get_name() && get_post_meta( get_the_ID(), '_chidemoon_native_look', true ) ) {
			return '';
		}
		return $content;
	}

	public static function product_card_media( string $content, $widget ): string {
		if ( 'image' !== $widget->get_name() || 'product' !== get_post_type( get_the_ID() ) ) {
			return $content;
		}
		$classes = preg_split( '/\s+/', (string) $widget->get_settings_for_display( '_css_classes' ) );
		if ( ! in_array( 'ch-native-card-media', $classes, true ) ) {
			return $content;
		}

		// The product title supplies the card link. Avoid a second focus stop on its photo.
		return preg_replace( '~<a\b[^>]*>(.*?)</a>~is', '$1', $content, 1 ) ?? $content;
	}

	public static function related_posts_query( WP_Query $query ): void {
		$post_id = (int) get_queried_object_id();
		if ( ! $post_id || 'post' !== get_post_type( $post_id ) ) {
			return;
		}
		$query->set( 'post__not_in', array( $post_id ) );
		$query->set( 'posts_per_page', 2 );
		$query->set( 'ignore_sticky_posts', true );
		$categories = wp_get_post_categories( $post_id );
		$shared_categories = array();
		foreach ( $categories as $category_id ) {
			$category = get_term( $category_id, 'category' );
			if ( $category instanceof WP_Term && $category->count > 1 ) {
				$shared_categories[] = $category_id;
			}
		}
		if ( $shared_categories ) {
			$query->set( 'category__in', $shared_categories );
		}
	}

	public static function loop_merchant(): void {
		global $product;
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		$merchant = trim( (string) $product->get_meta( Chidemoon_Core_Affiliate::META_MERCHANT_NAME ) );
		if ( $merchant ) {
			echo '<p class="ch-product-card-merchant">' . esc_html( 'فروشنده: ' . $merchant ) . '</p>';
		}
	}

	public static function loop_offer_text( string $text, WC_Product $product ): string {
		if ( $product->is_type( 'external' ) && ! Chidemoon_Core_Affiliate::is_publicly_eligible( $product ) ) {
			return 'دیدن جزئیات محصول';
		}
		return $text;
	}

	public static function loop_offer_label( array $args, WC_Product $product ): array {
		if ( $product->is_type( 'external' ) ) {
			$args['attributes'] = isset( $args['attributes'] ) && is_array( $args['attributes'] ) ? $args['attributes'] : array();
			$args['attributes']['aria-label'] = sprintf( Chidemoon_Core_Affiliate::is_publicly_eligible( $product ) ? 'دیدن پیشنهاد فروشنده برای %s' : 'دیدن جزئیات محصول %s', $product->get_name() );
		}
		return $args;
	}

	public static function public_toman_format( array $args ): array {
		if ( is_admin() || ! is_rtl() || 'IRT' !== ( ( $args['currency'] ?? '' ) ?: get_woocommerce_currency() ) ) {
			return $args;
		}
		$args['thousand_separator'] = '٬';
		$args['decimal_separator'] = '٫';
		$args['price_format'] = '%2$s&nbsp;%1$s';
		return $args;
	}

	public static function mark_long_toman_amount( string $html, string $price, array $args ): string {
		if ( '٬' !== ( $args['thousand_separator'] ?? '' ) || preg_match_all( '/\p{Nd}/u', $price ) < 11 ) {
			return $html;
		}
		$tags = new WP_HTML_Tag_Processor( $html );
		if ( $tags->next_tag( array( 'class_name' => 'woocommerce-Price-amount' ) ) ) {
			$tags->add_class( 'ch-price-amount-long' );
		}
		return $tags->get_updated_html();
	}

	public static function public_price_digits( string $price ): string {
		return is_admin() ? $price : self::persian_digits( $price );
	}

	public static function catalog_orderby_labels( array $options ): array {
		$labels = array(
			'menu_order' => 'مرتب‌سازی: پیشنهادی',
			'popularity' => 'پرفروش‌ترین',
			'rating'     => 'بالاترین امتیاز',
			'date'       => 'جدیدترین',
			'price'      => 'ارزان‌ترین',
			'price-desc' => 'گران‌ترین',
		);
		foreach ( $labels as $key => $label ) {
			if ( isset( $options[ $key ] ) ) {
				$options[ $key ] = $label;
			}
		}
		return $options;
	}

	public static function content_card_details( string $content, $widget ): string {
		if ( ! in_array( $widget->get_name(), array( 'posts', 'archive-posts' ), true ) || ! method_exists( $widget, 'get_settings_for_display' ) || ! str_contains( $content, 'elementor-post__text' ) || ! class_exists( 'DOMDocument' ) ) {
			return $content;
		}
		$classes = $widget->get_settings_for_display( '_css_classes' );
		if ( ! is_string( $classes ) || ! preg_match( '/(?:^|\s)ch-editorial-feed(?:\s|$)/', $classes ) ) {
			return $content;
		}
		$document = new DOMDocument( '1.0', 'UTF-8' );
		$previous_errors = libxml_use_internal_errors( true );
		$loaded = $document->loadHTML( '<?xml encoding="UTF-8"><div id="chidemoon-card-root">' . $content . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous_errors );
		if ( ! $loaded ) {
			return $content;
		}
		$xpath = new DOMXPath( $document );
		foreach ( $xpath->query( '//article[contains(concat(" ", normalize-space(@class), " "), " elementor-post ")]' ) as $article ) {
			$classes = (string) $article->getAttribute( 'class' );
			if ( ! preg_match( '/(?:^|\s)post-(\d+)(?:\s|$)/', $classes, $match ) ) {
				continue;
			}
			$post_id = (int) $match[1];
			$text = $xpath->query( './/*[contains(concat(" ", normalize-space(@class), " "), " elementor-post__text ")]', $article )->item( 0 );
			if ( ! $text ) {
				continue;
			}
			$type = 'product' === get_post_type( $post_id ) ? 'product' : 'post';
			$label = 'product' === $type ? 'محصول' : self::post_card_label( $post_id );
			$badge = $document->createElement( 'span' );
			$badge->setAttribute( 'class', 'ch-content-type ch-content-type--' . $type );
			$badge->appendChild( $document->createTextNode( $label ) );
			$text->insertBefore( $badge, $text->firstChild );
			if ( 'product' === $type ) {
				$product = wc_get_product( $post_id );
				if ( $product instanceof WC_Product ) {
					$meta = $document->createElement( 'p' );
					$meta->setAttribute( 'class', 'ch-search-product-meta' );
					$price = trim( html_entity_decode( wp_strip_all_tags( $product->get_price_html() ), ENT_QUOTES, 'UTF-8' ) );
					if ( $price ) {
						$amount = $document->createElement( 'span' );
						$amount->setAttribute( 'class', 'ch-search-product-price' );
						$amount->appendChild( $document->createTextNode( self::persian_digits( $price ) ) );
						$meta->appendChild( $amount );
					}
					$merchant = trim( (string) $product->get_meta( Chidemoon_Core_Affiliate::META_MERCHANT_NAME ) );
					if ( $merchant ) {
						$seller = $document->createElement( 'span' );
						$seller->setAttribute( 'class', 'ch-search-product-merchant' );
						$seller->appendChild( $document->createTextNode( 'فروشنده: ' . $merchant ) );
						$meta->appendChild( $seller );
					}
					if ( $meta->hasChildNodes() ) {
						$title = $xpath->query( './/*[contains(concat(" ", normalize-space(@class), " "), " elementor-post__title ")]', $text )->item( 0 );
						if ( $title && $title->nextSibling ) {
							$text->insertBefore( $meta, $title->nextSibling );
						} else {
							$text->appendChild( $meta );
						}
					}
				}
			}
			$action = $xpath->query( './/a[contains(concat(" ", normalize-space(@class), " "), " elementor-post__read-more ")]', $text )->item( 0 );
			if ( $action ) {
				$action->textContent = 'product' === $type ? 'دیدن محصول' : ( 'مقایسه' === $label ? 'مشاهده بیشتر' : 'خواندن ' . $label );
				$action->setAttribute( 'aria-label', $action->textContent . ': ' . get_the_title( $post_id ) );
			}
		}
		$root = $document->getElementById( 'chidemoon-card-root' );
		if ( ! $root ) {
			return $content;
		}
		$result = '';
		foreach ( $root->childNodes as $child ) {
			$result .= $document->saveHTML( $child );
		}
		return $result;
	}

	public static function post_card_label( int $post_id ): string {
		if ( 'chidemoon_look' === get_post_type( $post_id ) ) {
			foreach ( Chidemoon_Core_Looks::relationships( $post_id ) as $row ) {
				$product = $row['product_id'] ? wc_get_product( (int) $row['product_id'] ) : null;
				if ( $product instanceof WC_Product && Chidemoon_Core_Affiliate::is_publicly_eligible( $product ) ) { return 'چیدمان قابل خرید'; }
			}
			return 'ایده مفهومی';
		}
		if ( get_post_meta( $post_id, '_chidemoon_native_look', true ) ) {
			$elements = json_decode( (string) get_post_meta( $post_id, '_elementor_data', true ), true );
			$stack = is_array( $elements ) ? $elements : array();
			while ( $stack ) {
				$element = array_pop( $stack );
				if ( 'chidemoon-shop-the-look' === ( $element['widgetType'] ?? '' ) && self::has_eligible_look_hotspot( $element['settings']['hotspots'] ?? array() ) ) {
					return 'چیدمان قابل خرید';
				}
				foreach ( (array) ( $element['elements'] ?? array() ) as $child ) {
					$stack[] = $child;
				}
			}
			return 'ایده مفهومی';
		}
		$categories = wp_get_post_categories( $post_id, array( 'fields' => 'slugs' ) );
		if ( in_array( 'guides', $categories, true ) ) {
			return 'راهنما';
		}
		if ( in_array( 'comparisons', $categories, true ) ) {
			return 'مقایسه';
		}
		if ( in_array( 'room-ideas', $categories, true ) ) {
			return 'ایده چیدمان';
		}
		return 'مطلب';
	}

	private static function has_eligible_look_hotspot( $hotspots ): bool {
		if ( ! is_array( $hotspots ) || ! function_exists( 'wc_get_product' ) ) {
			return false;
		}
		foreach ( $hotspots as $spot ) {
			if ( ! is_array( $spot ) ) {
				continue;
			}
			$product_id = absint( $spot['product_id'] ?? $spot['productId'] ?? 0 );
			if ( ! $product_id ) {
				$source_key = sanitize_text_field( (string) ( $spot['product_source_key'] ?? $spot['productSourceKey'] ?? '' ) );
				if ( preg_match( '/^[a-z][a-z0-9_-]*:[a-zA-Z0-9_-]+$/', $source_key ) ) {
					$matches = get_posts( array(
						'post_type'      => 'product',
						'post_status'    => 'publish',
						'posts_per_page' => 1,
						'fields'         => 'ids',
						'meta_key'       => Chidemoon_Core_Affiliate::META_SOURCE_KEY,
						'meta_value'     => $source_key,
					) );
					$product_id = $matches ? (int) $matches[0] : 0;
				}
			}
			$product = $product_id ? wc_get_product( $product_id ) : null;
			if ( $product instanceof WC_Product && Chidemoon_Core_Affiliate::is_publicly_eligible( $product ) ) {
				return true;
			}
		}
		return false;
	}

	private static function persian_digits( string $text ): string {
		return strtr( $text, array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' ) );
	}

	public static function fonts( array $fonts ): array {
		$fonts['Peyda'] = \Elementor\Fonts::LOCAL;
		$fonts['YekanBakh'] = \Elementor\Fonts::LOCAL;
		$fonts['Vazirmatn'] = \Elementor\Fonts::LOCAL;
		$fonts['Estedad'] = \Elementor\Fonts::LOCAL;
		return $fonts;
	}

	public static function looks_query( WP_Query $query ): void {
		$query->set( 'post_type', 'chidemoon_look' );
		$query->set( 'post_status', 'publish' );
		foreach ( array( 'cat', 'category_name', 'tag', 'tag_id' ) as $key ) { $query->set( $key, '' ); }
		foreach ( array( 'category__in', 'category__not_in', 'category__and', 'tag__in', 'tag__not_in', 'tag__and', 'tag_slug__in', 'tag_slug__and', 'tax_query' ) as $key ) { $query->set( $key, array() ); }
		$room = isset( $_GET['room'] ) ? sanitize_title( wp_unslash( (string) $_GET['room'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $room && term_exists( $room, Chidemoon_Core_Shop_The_Look::TAXONOMY ) ) {
			$query->set( 'tax_query', array( array( 'taxonomy' => Chidemoon_Core_Shop_The_Look::TAXONOMY, 'field' => 'slug', 'terms' => $room ) ) );
		}
		$style = isset( $_GET['style'] ) && is_string( $_GET['style'] ) ? sanitize_title( wp_unslash( $_GET['style'] ) ) : '';
		if ( $style && term_exists( $style, 'chidemoon_style' ) ) { $query->set( 'tax_query', array( 'relation' => 'AND', (array) $query->get( 'tax_query' ), array( 'taxonomy' => 'chidemoon_style', 'field' => 'slug', 'terms' => $style ) ) ); }
	}

	public static function room_filters( array $attributes = array() ): string {
		$terms = get_terms( array( 'taxonomy' => Chidemoon_Core_Shop_The_Look::TAXONOMY, 'hide_empty' => true ) );
		if ( is_wp_error( $terms ) || ! $terms ) {
			return '';
		}
		$page = get_page_by_path( 'shop-the-look' );
		$url = $page ? get_permalink( $page ) : home_url( '/shop-the-look/' );
		$selected = isset( $_GET['room'] ) ? sanitize_title( wp_unslash( (string) $_GET['room'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$fragment = '#ch-room-filters';
		$nav_id = sanitize_html_class( $attributes['nav_id'] ?? 'ch-room-filters' ) ?: 'ch-room-filters';
		$html = '<nav id="' . esc_attr( $nav_id ) . '" class="ch-room-filters" aria-label="فضای خانه"><a href="' . esc_url( $url . $fragment ) . '"' . ( '' === $selected ? ' aria-current="page"' : '' ) . '>' . esc_html( $attributes['all_label'] ?? 'همه فضاها' ) . '</a>';
		foreach ( $terms as $term ) {
			$html .= '<a href="' . esc_url( add_query_arg( 'room', $term->slug, $url ) . $fragment ) . '"' . ( $selected === $term->slug ? ' aria-current="page"' : '' ) . '>' . esc_html( $term->name ) . '</a>';
		}
		return $html . '</nav>';
	}

	/** Searchable Elementor options include drafts so editors can prepare a page before review. */
	public static function product_options(): array {
		// Saved widget IDs render without building the editor's catalogue.
		if ( ! is_admin() && ! is_user_logged_in() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return array();
		}
		$options = array();
		foreach ( get_posts( array( 'post_type' => 'product', 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ) as $post ) {
			$options[ $post->ID ] = $post->post_title . ' (#' . $post->ID . ')';
		}
		return $options;
	}

	public static function enqueue(): void {
		$path = CHIDEMOON_CORE_DIR . 'assets/css/public-design.css';
		wp_enqueue_style(
			'chidemoon-public-design',
			CHIDEMOON_CORE_URL . 'assets/css/public-design.css',
			array(),
			file_exists( $path ) ? (string) filemtime( $path ) : CHIDEMOON_CORE_VERSION
		);
		$script = CHIDEMOON_CORE_DIR . 'assets/js/public-design.js';
		wp_enqueue_script(
			'chidemoon-public-design',
			CHIDEMOON_CORE_URL . 'assets/js/public-design.js',
			array(),
			file_exists( $script ) ? (string) filemtime( $script ) : CHIDEMOON_CORE_VERSION,
			true
		);
		$settings = array(
			'searchQuery'     => is_search() ? get_search_query( false ) : '',
			'compareIconPath' => Chidemoon_Core_Compare::ICON_PATH,
		);
		wp_add_inline_script( 'chidemoon-public-design', 'window.chidemoonPublicDesign = ' . wp_json_encode( $settings ) . ';', 'before' );
	}
}
