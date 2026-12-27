<?php
/**
 * Counts and filters the two content types shown in public search.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Chidemoon_Core_Search_Facets {
	public static function register(): void {
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_query' ), 20 );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_elementor_widget' ), 10 );
		add_filter( 'posts_search', array( __CLASS__, 'look_search' ), 20, 2 );
		add_filter( 'posts_search', array( __CLASS__, 'product_search' ), 20, 2 );
		add_filter( 'posts_orderby', array( __CLASS__, 'stable_search_order' ), 100, 2 );
		add_filter( 'elementor/widget/render_content', array( __CLASS__, 'global_search_form' ), 30, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'canonical_search' ), 0 );
		add_filter( 'elementor/widget/render_content', array( __CLASS__, 'product_grid' ), 200, 2 );
	}

	public static function global_search_form( string $html, $widget ): string {
		if ( 'search' !== $widget->get_name() ) { return $html; }
		// The public search uses Core's post/product query, not a widget-bound
		// query whose template ID can become stale after native migrations.
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( 'INPUT' ) ) {
			if ( 'e_search_props' === $tags->get_attribute( 'name' ) ) {
				$tags->set_attribute( 'disabled', true );
			}
		}
		return $tags->get_updated_html();
	}

	public static function canonical_search(): void {
		if ( is_admin() || wp_doing_ajax() || ! isset( $_GET['e_search_props'], $_GET['s'] ) || ! is_string( $_GET['s'] ) || '' === trim( $_GET['s'] ) ) { return; }
		// Also recover old bookmarks that Elementor has already marked 404.
		wp_safe_redirect( remove_query_arg( 'e_search_props' ), 302, 'Chidemoon Search' );
		exit;
	}

	public static function register_elementor_widget( $manager ): void {
		require_once CHIDEMOON_CORE_DIR . 'includes/class-chidemoon-core-elementor-search-facets-widget.php';
		$manager->register( new Chidemoon_Core_Elementor_Search_Facets_Widget() );
	}

	public static function selected_type(): string {
		$input = $_GET['content_type'] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$type = is_string( $input ) ? sanitize_key( wp_unslash( $input ) ) : '';
		return in_array( $type, array( 'product', 'look' ), true ) ? $type : '';
	}

	public static function filter_query( WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_search() ) {
			return;
		}
		$type = self::selected_type();
		if ( $type ) {
			$query->set( 'post_type', 'look' === $type ? 'chidemoon_look' : $type );
		}
		// The search grid has two, three, or four columns depending on the viewport.
		$query->set( 'posts_per_page', 12 );
		$query->set( 'posts_per_archive_page', 12 );
	}

	private static function words( string $text ): array {
		$text = Chidemoon_Core_Category_Facets::normalize( $text );
		return preg_split( '/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
	}

	// Longest complete phrase wins, so "شال مبل" doesn't select the sofa category.
	private static function category_match( array $words ): array {
		$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
		if ( is_wp_error( $terms ) ) { return array( array(), $words, '' ); }
		$names = $by_id = array();
		foreach ( $terms as $term ) {
			$names[ implode( '', self::words( $term->name ) ) ][] = $term->term_id;
			$by_id[ $term->term_id ] = $term->term_taxonomy_id;
		}
		$aliases = array(
			'میزنهارخوری'=>'میزوصندلیغذاخوری', 'میزناهارخوری'=>'میزوصندلیغذاخوری', 'میزغذاخوری'=>'میزوصندلیغذاخوری',
			'میزوصندلینهارخوری'=>'میزوصندلیغذاخوری', 'میزوصندلیناهارخوری'=>'میزوصندلیغذاخوری',
			'نهارخوری'=>'میزوصندلیغذاخوری', 'ناهارخوری'=>'میزوصندلیغذاخوری',
			'جاحوله'=>'آویزحوله', 'جاحولهای'=>'آویزحوله', 'حولهآویز'=>'آویزحوله',
			'جاشمعی'=>'شمعدانوجاشمعی', 'شمعدان'=>'شمعدانوجاشمعی', 'جاشمع'=>'شمعدانوجاشمعی',
			'اینه'=>'آینه', 'روشویی'=>'روشوییوکابینتروشویی', 'کابینتروشویی'=>'روشوییوکابینتروشویی',
			'قفسهحمام'=>'قفسهواستندحمام', 'استندحمام'=>'قفسهواستندحمام', 'شلفحمام'=>'قفسهواستندحمام',
			'ستبهداشتی'=>'ستسرویسبهداشتی', 'ستدستشویی'=>'ستسرویسبهداشتی', 'سرویسبهداشتی'=>'ستسرویسبهداشتی',
			'میزتحریر'=>'میزتحریروکامپیوتر', 'میزکامپیوتر'=>'میزتحریروکامپیوتر',
			'میزتیوی'=>'میزتلویزیون', 'میزتلوزیون'=>'میزتلویزیون',
			'کنسول'=>'میزکنسول', 'قالی'=>'فرش', 'گلدون'=>'گلدان',
			'مبلمان'=>'مبل', 'تختخواب'=>'تخت', 'کتابخونه'=>'کتابخانه',
		);
		for ( $length = count( $words ); $length > 0; --$length ) {
			for ( $i = 0; $i + $length <= count( $words ); ++$i ) {
				$key = implode( '', array_slice( $words, $i, $length ) );
				if ( ! $key ) { continue; }
				if ( ! isset( $names[ $key ] ) && ! isset( $aliases[ $key ] ) ) {
					$key = preg_replace( '/های?$/u', '', $key );
				}
				if ( '' === $key ) { continue; }
				$ids = $names[ $key ] ?? $names[ $aliases[ $key ] ?? '' ] ?? array();
				if ( ! $ids ) { continue; }
				$all = $ids;
				foreach ( $ids as $id ) {
					$children = get_term_children( $id, 'product_cat' );
					if ( ! is_wp_error( $children ) ) { $all = array_merge( $all, $children ); }
				}
				array_splice( $words, $i, $length );
				return array( array_intersect_key( $by_id, array_flip( $all ) ), $words, $key );
			}
		}
		return array( array(), $words, '' );
	}

	private static function term_condition( array $ids ): string {
		global $wpdb;
		$list = implode( ',', array_map( 'intval', $ids ) );
		return "EXISTS (SELECT 1 FROM {$wpdb->term_relationships} r WHERE r.object_id={$wpdb->posts}.ID AND r.term_taxonomy_id IN ($list))";
	}

	// Run before LIMIT so the count and every page share the same search criteria.
	// Match the complete catalog before paginating scenes. Keep s intact for
	// search links and use the same condition for the tab count and the grid.
	public static function look_search( string $sql, WP_Query $query ): string {
		if ( is_admin() || ! $query->is_search() || 'chidemoon_look' !== $query->get( 'post_type' )
			|| ( ! $query->is_main_query() && ! $query->get( 'ch_search_count' ) ) ) {
			return $sql;
		}
		global $wpdb;
		$term = trim( (string) $query->get( 's' ) );
		if ( '' === $term ) { return $sql; }
		$products = new WP_Query( array(
			'post_type' => 'product', 'post_status' => 'publish', 's' => $term,
			'ch_search_count' => true, 'fields' => 'ids', 'posts_per_page' => -1,
			'no_found_rows' => true, 'ignore_sticky_posts' => true,
		) );
		$posts = $wpdb->posts;
		$match = '(1=1 ' . $sql . ')';
		if ( $products->posts ) {
			$ids = implode( ',', array_map( 'intval', $products->posts ) );
			$match .= " OR $posts.ID IN (SELECT look_id FROM {$wpdb->prefix}chidemoon_look_products WHERE product_id IN ($ids))";
		}
		return " AND ($match) AND $posts.post_status='publish' AND $posts.post_password=''
			AND EXISTS (SELECT 1 FROM $wpdb->postmeta m JOIN $posts img ON img.ID=m.meta_value
				WHERE m.post_id=$posts.ID AND m.meta_key='_thumbnail_id' AND img.post_type='attachment' AND img.post_status<>'trash')";
	}

	public static function product_search( string $sql, WP_Query $query ): string {
		if ( is_admin() || ! $query->is_search() || array( 'product' ) !== (array) $query->get( 'post_type' )
			|| ( ! $query->is_main_query() && ! $query->get( 'ch_search_count' ) ) ) {
			return $sql;
		}
		global $wpdb;
		$words = self::words( $query->get( 's' ) );
		if ( ! $words || count( $words ) > 24 ) { return $sql; }
		$title = "{$wpdb->posts}.post_title";
		foreach ( array( 'ي'=>'ی', 'ك'=>'ک', '‌'=>'', ' '=>'', '-'=>'', '،'=>'' ) as $from => $to ) {
			$title = "REPLACE($title,'$from','$to')";
		}
		if ( preg_match( '/[0-9]/', implode( '', $words ) ) ) {
			foreach ( array( '۰۱۲۳۴۵۶۷۸۹', '٠١٢٣٤٥٦٧٨٩' ) as $digits ) {
				foreach ( preg_split( '//u', $digits, -1, PREG_SPLIT_NO_EMPTY ) as $i => $digit ) {
					$title = "REPLACE($title,'$digit','$i')";
				}
			}
		}
		// Fold alef variants for title matching without changing taxonomy keys.
		$folded = "REPLACE($title,'آ','ا')";
		$like = static function ( string $term ) use ( $wpdb, $folded ): string {
			$term = str_replace( 'آ', 'ا', $term );
			return $wpdb->prepare( "$folded LIKE %s", '%' . $wpdb->esc_like( $term ) . '%' );
		};
		$phrase = $like( implode( '', $words ) );
		list( $categories, $remaining, $name ) = self::category_match( $words );
		$conditions = array();
		if ( $categories ) {
			// A product may be filed under a parent or a different branch. Accept
			// leading product names too, but never a mention buried in the title.
			$prefix = $wpdb->prepare( "$title REGEXP %s", '^(ست|سرویس|مجموعه|یکعدد)?' . $name );
			$conditions[] = '(' . self::term_condition( $categories ) . " OR $prefix)";
		}

		// Subtypes sharing a category must not expand to all of its siblings.
		$joined = implode( ' ', $remaining );
		if ( preg_match( '/(?:^| )((?:میز *)?(?:عسلی|کنار *مبلی))(?= |$)/u', $joined, $m ) ) {
			$conditions[] = '((' . $like( 'عسلی' ) . ' AND (' . $like( 'میز' ) . ' OR ' . $like( 'جلومبلی' ) . ')) OR ' . $like( 'کنارمبلی' ) . ')';
			$remaining = self::words( str_replace( $m[1], '', $joined ) );
		}
		$attributes = array();
		if ( $remaining ) {
			$terms = get_terms( array( 'taxonomy'=>array( 'pa_color','pa_material','chidemoon_style','pa_features' ), 'hide_empty'=>true ) );
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$attributes[ implode( '', self::words( $term->name ) ) ][] = $term->term_taxonomy_id;
				}
			}
		}
		foreach ( array_unique( $remaining ) as $word ) {
			if ( 'و' === $word ) { continue; }
			$choices = array( $like( $word ) );
			$ids = $attributes[ $word ] ?? $attributes[ preg_replace( '/ی$/u', '', $word ) ] ?? array();
			if ( $ids ) { $choices[] = self::term_condition( $ids ); }
			$conditions[] = '(' . implode( ' OR ', $choices ) . ')';
		}
		if ( ! $conditions ) { return $sql; }
		$match = implode( ' AND ', $conditions );
		// A category word in a longer product title must not hide an exact title match.
		if ( $categories && $remaining ) {
			$match = "($match) OR $phrase";
		}
		$query->set( '_ch_title_priority', $phrase );
		return " AND ($match)" . ( is_user_logged_in() ? '' : " AND {$wpdb->posts}.post_password = ''" );
	}


	public static function stable_search_order( string $order, WP_Query $query ): string {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_search() ) {
			return $order;
		}
		global $wpdb;
		$priority = $query->get( '_ch_title_priority' );
		if ( $priority && empty( $_GET['orderby'] ) ) {
			$order = "($priority) DESC" . ( $order ? ", $order" : '' );
		}
		return ( $order ? $order . ', ' : '' ) . "{$wpdb->posts}.ID DESC";
	}

	public static function render( array $settings = array(), bool $preview = false ): string {
		if ( ! is_search() && ! $preview ) {
			return '';
		}
		$term = is_search() ? get_search_query( false ) : '';
		$counts = array( '' => 0, 'product' => 0, 'look' => 0 );
		if ( is_search() && 'yes' !== ( $settings['hide_counts'] ?? '' ) ) {
			foreach ( array( 'product', 'look' ) as $type ) {
				$results = new WP_Query( array(
					'post_type' => 'look' === $type ? 'chidemoon_look' : $type,
					'post_status' => 'publish',
					's' => $term,
					'ch_search_count' => true,
					'posts_per_page' => 1,
					'fields' => 'ids',
					'ignore_sticky_posts' => true,
				) );
				$counts[ $type ] = (int) $results->found_posts;
			}
		}
		$counts[''] = $counts['product'] + $counts['look'];
		$selected = is_search() ? self::selected_type() : '';
		$url = is_search() ? get_search_link( $term ) : '#';
		$html = '<nav class="ch-search-facets" aria-label="نوع نتایج جست‌وجو">';
		$defaults = array( 'all_label' => 'همه', 'product_label' => 'محصولات', 'look_label' => 'ایده‌های چیدمون' );
		$labels = array( '' => 'all_label', 'product' => 'product_label', 'look' => 'look_label' );
		global $wp_query;
		// The storefront defaults to products and has no mixed archive.
		if ( ! $preview && $wp_query instanceof WP_Query && in_array( $wp_query->get( 'post_type' ), array( 'product', 'chidemoon_look' ), true ) ) {
			unset( $labels[''] );
			$selected = 'chidemoon_look' === $wp_query->get( 'post_type' ) ? 'look' : $wp_query->get( 'post_type' );
			$counts[ $selected ] = (int) $wp_query->found_posts;
		}
		foreach ( $labels as $type => $key ) {
			$label = trim( (string) ( $settings[ $key ] ?? '' ) ) ?: $defaults[ $key ];
			$link = $type && ! $preview ? add_query_arg( 'content_type', $type, $url ) : $url;
			$current = $selected === $type ? ' aria-current="page"' : '';
			$html .= '<a href="' . esc_url( $link ) . '"' . $current . '><span>' . esc_html( $label ) . '</span>';
			if ( 'yes' !== ( $settings['hide_counts'] ?? '' ) && ! $preview ) {
				$html .= '<span class="ch-search-facets__count">' . esc_html( self::persian_digits( (string) $counts[ $type ] ) ) . '</span>';
			}
			$html .= '</a>';
		}
		return $html . '</nav>';
	}

	public static function product_grid(string $html,$widget):string {
		if(!is_search())return $html;
		if ( 'theme-archive-title' === $widget->get_name() && '' !== get_search_query( false ) ) {
			return '<h1 class="elementor-heading-title ch-search-query">' . esc_html( get_search_query( false ) ) . '</h1>';
		}
		if(!in_array($widget->get_name(),['archive-posts','posts','loop-grid'],true)||!str_contains((string)$widget->get_settings('_css_classes'),'ch-search-results-feed'))return $html;
		global $wp_query;
		if ( 'chidemoon_look' === $wp_query->get( 'post_type' ) ) {
			$cards = '';
			foreach ( $wp_query->posts as $look ) {
				if ( ! has_post_thumbnail( $look ) ) { continue; }
				$scene = Chidemoon_Core_Looks::render( $look->ID, '', false );
				$cards .= '<article class="ch-result-card ch-result-card--look" data-look-id="' . (int) $look->ID . '">'
					. '<div class="ch-home-look-card">' . $scene . '</div>'
					. '<div class="ch-result-info" style="gap:0;padding-block:12px 6px"><h2 style="min-height:0;height:auto"><a href="' . esc_url( get_permalink( $look ) ) . '">' . esc_html( get_the_title( $look ) ) . '</a></h2><a class="ch-look-cta" style="position:relative;z-index:2;display:flex;align-items:center;min-height:44px;margin-top:auto;font-weight:600;text-decoration:underline;text-underline-offset:4px" href="' . esc_url( get_permalink( $look ) ) . '">دیدن چیدمان و محصولات</a></div></article>';
			}
			return $cards ? '<style media="(max-width:767px)">body.search .ch-result-card--look .ch-result-info a.ch-look-cta{font-size:13px;white-space:nowrap}</style><div class="ch-result-grid">' . $cards . '</div><nav class="ch-result-pagination" aria-label="صفحه‌های ایده‌ها">' . paginate_links() . '</nav>' : '<div class="ch-result-empty"><h2>ایده‌ای پیدا نشد</h2></div>';
		}
		if ( 'post' === $wp_query->get( 'post_type' ) ) {
			if ( ! $wp_query->posts ) {
				return '<div class="ch-result-empty"><h2>مطلبی پیدا نشد</h2></div>';
			}
			$cards = '';
			foreach ( $wp_query->posts as $article ) {
				$cards .= '<article class="ch-result-card"><div class="ch-result-image">' . get_the_post_thumbnail( $article, 'medium' )
					. '</div><div class="ch-result-info"><h2><a href="' . esc_url( get_permalink( $article ) ) . '">'
					. esc_html( get_the_title( $article ) ) . '</a></h2></div></article>';
			}
			return '<div class="ch-result-grid">' . $cards . '</div><nav class="ch-result-pagination">' . paginate_links() . '</nav>';
		}
		$posts = $wp_query->posts;
		$cards = '';
		foreach ( $posts as $post ) {
			$product = wc_get_product( $post->ID );
			if ( ! $product || ! Chidemoon_Core_Affiliate::is_publicly_eligible( $product ) ) {
				continue;
			}
			$image = wp_get_attachment_image( $product->get_image_id(), 'woocommerce_thumbnail', false, array(
				'sizes' => '(max-width: 360px) calc(100vw - 32px), (max-width: 700px) 46vw, (max-width: 1200px) 30vw, 340px',
			) );
			$cards .= '<article class="ch-result-card">'
				. '<div class="ch-result-image">' . $image . '</div>'
				. '<div class="ch-result-info"><h2><a href="' . esc_url( get_permalink( $product->get_id() ) ) . '">'
				. esc_html( $product->get_name() ) . '</a></h2>'
				. '<div class="ch-result-price">' . wp_kses_post( $product->get_price_html() ) . '</div></div>'
				. Chidemoon_Core_Compare::control( $product, array( 'selected_label' => 'حذف مقایسه' ) )
				. '</article>';
		}
		if(!$cards)return '<div class="ch-result-empty"><h2>محصولی پیدا نشد</h2><p>نام کوتاه‌تر یا عبارت دیگری را جستجو کن.</p><a href="'.esc_url(home_url('/shop/')).'">دیدن همه محصولات</a></div>';
		return '<div class="ch-result-grid">'.$cards.'</div><nav class="ch-result-pagination" aria-label="صفحه‌های نتایج">'.paginate_links(['total'=>$wp_query->max_num_pages,'current'=>max(1,get_query_var('paged')),'prev_text'=>'→','next_text'=>'←']).'</nav>';
	}
	private static function persian_digits( string $text ): string {
		return strtr( $text, array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' ) );
	}
}
