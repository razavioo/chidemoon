<?php
/**
 * Public affiliate product comparison controls and table data.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Chidemoon_Core_Compare {
	public const ICON_PATH = 'M4.5 5h4A1.5 1.5 0 0 1 10 6.5v11A1.5 1.5 0 0 1 8.5 19h-4A1.5 1.5 0 0 1 3 17.5v-11A1.5 1.5 0 0 1 4.5 5zM15.5 5h4A1.5 1.5 0 0 1 21 6.5v11a1.5 1.5 0 0 1-1.5 1.5h-4a1.5 1.5 0 0 1-1.5-1.5v-11A1.5 1.5 0 0 1 15.5 5zM5.5 9.5h2m-2 4h2m9-4h2m-2 4h2';
	public const MAX_PRODUCTS = 4;
	private const QUERY_VAR = 'products';
	private const FEATURED_OPTION = 'chidemoon_featured_comparison_products';
	private const SEARCH_LIMIT = 12;
	private const CATALOGUE_LIMIT = 24;

	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 40 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
		add_filter( 'woocommerce_loop_add_to_cart_link', array( __CLASS__, 'append_loop_control' ), 100, 3 );
		add_action( 'woocommerce_after_add_to_cart_form', array( __CLASS__, 'render_single_control' ), 25 );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'render_single_control' ), 31 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( __CLASS__, 'offer_label' ), 100, 2 );
		add_filter( 'woocommerce_product_single_add_to_cart_text', array( __CLASS__, 'offer_label' ), 100, 2 );
		add_shortcode( 'chidemoon_compare_action', array( __CLASS__, 'render_shortcode' ) );
		add_shortcode( 'chidemoon_compare_status', array( __CLASS__, 'render_status_shortcode' ) );
		add_shortcode( 'chidemoon_compare_picker', array( __CLASS__, 'render_picker_shortcode' ) );
		add_shortcode( 'chidemoon_compare_table', array( __CLASS__, 'render_compare_table_shortcode' ) );
		add_shortcode( 'chidemoon_home_comparison', array( __CLASS__, 'home_comparison' ) );
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'experience_editor' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_experience' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ), 20 );
		add_action( 'admin_post_chidemoon_save_featured_comparison', array( __CLASS__, 'save_featured_comparison' ) );
		add_action( 'init', array( __CLASS__, 'register_elementor_compare_support' ) );
		add_action( 'template_redirect', array( __CLASS__, 'redirect_legacy_comparison' ) );
	}

	private static function featured_ids(): array {
		return (array) get_option( self::FEATURED_OPTION, array( 451, 455 ) );
	}

	public static function save_featured_comparison(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage comparisons.', 'chidemoon-core' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'chidemoon_save_featured_comparison' );
		$first = $_POST['featured_first'] ?? '';
		$second = $_POST['featured_second'] ?? '';
		$ids = is_string( $first ) && ctype_digit( $first ) && is_string( $second ) && ctype_digit( $second )
			? self::product_ids( array( $first, $second ) )
			: array();
		if ( count( $ids ) !== 2 || count( self::selected_products( $ids ) ) !== 2 ) {
			wp_safe_redirect( admin_url( 'admin.php?page=chidemoon-compare&featured=invalid' ) );
			exit;
		}
		update_option( self::FEATURED_OPTION, $ids );
		wp_safe_redirect( admin_url( 'admin.php?page=chidemoon-compare&featured=saved' ) );
		exit;
	}

	/** A curated, use-case comparison drawn from the products selected in WordPress. */
	public static function home_comparison(): string {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return '';
		}
		$products = self::selected_products( self::featured_ids() );
		if ( count( $products ) !== 2 ) {
			return '';
		}
		self::enqueue_assets();
		ob_start();
		?>
		<section class="ch-compare-preview" dir="rtl" aria-label="مقایسه محصولات">
			<h2>مقایسه محصولات</h2>
			<div class="ch-compare-preview__pair">
				<?php foreach ( $products as $product ) : ?>
					<div class="ch-compare-preview__product">
						<div class="ch-compare-preview__image"><?php echo $product->get_image( 'woocommerce_thumbnail', array( 'alt' => '', 'loading' => 'lazy' ) ); ?></div>
						<strong dir="auto"><?php echo esc_html( $product->get_name() ); ?></strong>
					</div>
				<?php endforeach; ?>
			</div>
			<a class="ch-compare-preview__cta" href="<?php echo esc_url( self::comparison_url( self::featured_ids() ) . '#chidemoon-comparison-table' ); ?>">مشاهده مقایسه <span aria-hidden="true">←</span></a>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	private static function remove_icon(): string {
		return '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m6 6 12 12M6 18 18 6"/></svg>';
	}

	public static function experience_fields(): array {
		return array( 'space'=>'فضا و جای‌گیری', 'daily_use'=>'راحتی استفاده روزمره', 'mobility'=>'نصب و جابه‌جایی', 'care'=>'نگهداری و نکات کاربردی', 'verdict'=>'جمع‌بندی کاربردی چیدمون' );
	}

	/** Only explicitly sourced editorial values are public. Missing values stay empty. */
	public static function experience_values( WC_Product $product ): array {
		$data = $product->get_meta( '_chidemoon_usage_comparison', true );
		$values = array();
		foreach ( self::experience_fields() as $key=>$label ) {
			$values[$key] = '—';
			if ( ! is_array($data) || empty($data['source']) ) { continue; }
			if ( 'not_applicable' === ($data['states'][$key]??'') ) { $values[$key] = 'نیاز ندارد'; continue; }
			if ( isset( $data['values'][$key] ) && is_string( $data['values'][$key] ) ) {
				$text = trim(sanitize_textarea_field( $data['values'][$key] ));
				if ( '' !== $text ) { $values[$key] = $text; }
			}
		}
		return $values;
	}

	public static function experience_editor(): void {
		global $product_object;
		if ( ! $product_object instanceof WC_Product ) { return; }
		$data = (array) $product_object->get_meta( '_chidemoon_usage_comparison', true );
		echo '<div class="options_group"><p class="form-field"><strong>مقایسه کاربردی چیدمون</strong></p>';
		foreach ( self::experience_fields() as $key=>$label ) {
			woocommerce_wp_select( array('id'=>'_ch_usage_state_'.$key,'label'=>$label.' — وضعیت','value'=>$data['states'][$key]??'unknown','options'=>array('unknown'=>'نامشخص','value'=>'دارای توضیح','not_applicable'=>'نیاز ندارد')) );
			woocommerce_wp_textarea_input( array( 'id'=>'_ch_usage_'.$key, 'label'=>$label, 'value'=>$data['values'][$key]??'', 'description'=>'تحلیل مستند را بنویسید؛ اطلاعات نامشخص با خط تیره نمایش داده می‌شود.' ) );
		}
		woocommerce_wp_text_input( array( 'id'=>'_ch_usage_source', 'label'=>'لینک منبع تحلیل', 'type'=>'url', 'value'=>$data['source']??'', 'description'=>'لینک توضیحات محصول یا منبع بررسی‌شده؛ بدون منبع، متن در جدول نمایش داده نمی‌شود.' ) );
		echo '</div>';
	}

	public static function save_experience( WC_Product $product ): void {
		// WooCommerce verifies the product-edit capability and nonce before this hook.
		if ( ! isset( $_POST['_ch_usage_source'] ) ) { return; }
		$values = array(); $states = array();
		foreach ( self::experience_fields() as $key=>$label ) {
			$input = $_POST['_ch_usage_'.$key]??''; $values[$key] = is_string($input)?sanitize_textarea_field(wp_unslash($input)):'';
			$state = $_POST['_ch_usage_state_'.$key]??'unknown';
			$states[$key] = in_array($state,array('unknown','value','not_applicable'),true)?$state:'unknown';
		}
		$source = is_string($_POST['_ch_usage_source'])?esc_url_raw(wp_unslash($_POST['_ch_usage_source'])):'';
		$product->update_meta_data( '_chidemoon_usage_comparison', array('values'=>$values,'states'=>$states,'source'=>$source,'reviewed_by'=>get_current_user_id(),'reviewed_at'=>gmdate('c')) );
	}

	/** Keep previously shared product selections usable after the editorial split. */
	public static function redirect_legacy_comparison(): void {
		if ( ! is_page( 'comparisons' ) || ! isset( $_GET[ self::QUERY_VAR ] ) || ! is_scalar( $_GET[ self::QUERY_VAR ] ) ) { return; }
		$page = get_page_by_path( 'product-comparison' );
		if ( ! $page || 'publish' !== $page->post_status ) { return; }
		$ids = self::product_ids( wp_unslash( (string) $_GET[ self::QUERY_VAR ] ) );
		if ( ! $ids ) { return; }
		wp_safe_redirect( self::comparison_url( $ids ) . '#chidemoon-comparison-table', 302, 'Chidemoon' );
		exit;
	}

	public static function register_assets(): void {
		self::register_asset_handles();
		if ( is_front_page() || is_shop() || is_product_taxonomy() || is_product() || is_singular( Chidemoon_Core_Looks::POST_TYPE ) || is_page( array( 'product-comparison', 'shop-the-look' ) ) || is_page_template( array( 'page-comparisons.php', 'page-shop-the-look.php' ) ) || has_block( 'chidemoon/shop-the-look' ) ) {
			self::enqueue_assets();
		}
	}

	private static function register_asset_handles(): void {
		$script_path = CHIDEMOON_CORE_DIR . 'assets/js/compare.js';
		$style_path  = CHIDEMOON_CORE_DIR . 'assets/css/compare.css';
		wp_register_script( 'chidemoon-core-compare', CHIDEMOON_CORE_URL . 'assets/js/compare.js', array(), file_exists( $script_path ) ? (string) filemtime( $script_path ) : CHIDEMOON_CORE_VERSION, true );
		wp_register_style( 'chidemoon-core-compare', CHIDEMOON_CORE_URL . 'assets/css/compare.css', array( 'chidemoon-public-design' ), file_exists( $style_path ) ? (string) filemtime( $style_path ) : CHIDEMOON_CORE_VERSION );
	}

	public static function enqueue_assets(): void {
		static $configured = false;
		self::register_asset_handles();
		wp_enqueue_script( 'chidemoon-core-compare' );
		wp_enqueue_style( 'chidemoon-core-compare' );
		if ( $configured ) {
			return;
		}
		$configured = true;
		wp_add_inline_script(
			'chidemoon-core-compare',
			'window.ChidemoonCompare=' . wp_json_encode(
				array(
					'key'       => 'chidemoon.compare.products.v1',
					'maximum'   => self::MAX_PRODUCTS,
					'compareUrl'=> self::comparison_url(),
					'restUrl'   => esc_url_raw( rest_url( 'chidemoon-core/v1/compare-products' ) ),
					'tableUrl'  => esc_url_raw( rest_url( 'chidemoon-core/v1/compare-table' ) ),
					'labels'    => array(
						'added'          => __( 'مقایسه', 'chidemoon-core' ),
						'removed'        => __( 'انتخاب شده', 'chidemoon-core' ),
						'full'           => __( 'حداکثر چهار محصول را می‌توانید مقایسه کنید.', 'chidemoon-core' ),
						'compare'        => __( 'مقایسه محصولات', 'chidemoon-core' ),
						'clear'          => __( 'پاک کردن همه', 'chidemoon-core' ),
						'needMore'       => __( 'برای مقایسه حداقل دو محصول انتخاب کنید.', 'chidemoon-core' ),
						'oneMore'        => __( 'برای شروع مقایسه، یک محصول دیگر انتخاب کنید.', 'chidemoon-core' ),
						'count'          => __( 'محصول برای مقایسه', 'chidemoon-core' ),
						'product'        => __( 'محصول', 'chidemoon-core' ),
						'context'        => __( 'برای مقایسه', 'chidemoon-core' ),
						'expand'         => __( 'نمایش محصولات انتخاب‌شده', 'chidemoon-core' ),
						'collapse'       => __( 'بستن فهرست محصولات انتخاب‌شده', 'chidemoon-core' ),
						'removeItem'     => __( 'حذف از مقایسه', 'chidemoon-core' ),
						'loading'        => __( 'در حال جستجوی محصولات…', 'chidemoon-core' ),
						'noResults'      => __( 'محصولی پیدا نشد.', 'chidemoon-core' ),
						'searchError'    => __( 'جستجو در حال حاضر در دسترس نیست. دوباره تلاش کنید.', 'chidemoon-core' ),
						'sessionOnly'    => __( 'انتخاب‌ها فقط تا پایان این صفحه نگه داشته می‌شوند.', 'chidemoon-core' ),
						'staleSelection' => __( 'برخی انتخاب‌ها دیگر قابل مقایسه نیستند و حذف شدند.', 'chidemoon-core' ),
						'singleAdd'        => __( 'افزودن به مقایسه', 'chidemoon-core' ),
						'singleHint'       => __( 'با حداکثر چهار محصول بسنجید', 'chidemoon-core' ),
						'singleIn'         => __( 'در فهرست مقایسه', 'chidemoon-core' ),
						'singleRemoveHint' => __( 'برای حذف از فهرست کلیک کنید', 'chidemoon-core' ),
					),
				),
				JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
			) . ';',
			'before'
		);
	}

	public static function register_rest_routes(): void {
		register_rest_route('chidemoon-core/v1','/compare-table',array(
			'methods'=>WP_REST_Server::READABLE,'permission_callback'=>'__return_true',
			'args'=>array('ids'=>array('type'=>'string','maxLength'=>64,'sanitize_callback'=>'sanitize_text_field')),
			'callback'=>static function(WP_REST_Request $request){
				$throttled=self::throttle_public_search();if(is_wp_error($throttled))return $throttled;
				$products = self::selected_products( (string) $request->get_param( 'ids' ) );
				$html = self::render_comparison_table( $products );
				if(class_exists('Chidemoon_Core_Responsive_Images'))$html=Chidemoon_Core_Responsive_Images::rewrite($html,get_option('chidemoon_responsive_images_v1',array()));
				return rest_ensure_response(array('html'=>$html));
			}
		));
		register_rest_route(
			'chidemoon-core/v1',
			'/compare-products',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'search_products' ),
				// Public catalogue search over reviewed products only. Throttled
				// per-IP inside the callback to avoid unauthenticated scraping.
				'permission_callback' => '__return_true',
				'args'                => array(
					'search' => array(
						'type'              => 'string',
						'maxLength'         => 120,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'browse' => array(
						'type'              => 'boolean',
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
					'ids' => array(
						'type'              => 'string',
						'maxLength'         => 64,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/** @return WP_REST_Response|WP_Error */
	public static function search_products( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$throttled = self::throttle_public_search();
		if ( is_wp_error( $throttled ) ) {
			return $throttled;
		}

		$term       = trim( (string) $request->get_param( 'search' ) );
		$browse     = (bool) $request->get_param( 'browse' );
		$requested  = self::product_ids( (string) $request->get_param( 'ids' ) );
		if ( ! $browse && empty( $requested ) && self::string_length( $term ) < 2 ) {
			return rest_ensure_response( array() );
		}

		$candidates = ! empty( $requested )
			? self::selected_products( $requested )
			: self::eligible_products( self::SEARCH_LIMIT, $browse ? '' : $term );
		$results = array();
		foreach ( $candidates as $product ) {
			$results[] = array(
				'id'    => $product->get_id(),
				'title' => wp_strip_all_tags( $product->get_name() ),
				'image' => (string) wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_gallery_thumbnail' ),
			);
		}

		return rest_ensure_response( $results );
	}

	/** @return WC_Product[] */
	public static function catalogue_products(): array {
		return self::eligible_products( self::CATALOGUE_LIMIT );
	}

	/** @return WC_Product[] */
	public static function eligible_products( int $limit, string $search = '' ): array {
		$args = array(
			'status'  => 'publish',
			'limit'   => max( $limit, 24 ),
			'orderby' => 'date',
			'order'   => 'DESC',
		);
		if ( '' !== $search ) {
			$args['s'] = $search;
		}

		$products = array();
		$offset   = 0;
		do {
			$args['offset'] = $offset;
			$page            = wc_get_products( $args );
			foreach ( $page as $product ) {
				if ( ! $product instanceof WC_Product || 'publish' !== get_post_status( $product ) ) {
					continue;
				}
				if ( ! Chidemoon_Core_Affiliate::is_publicly_eligible( $product ) ) {
					continue;
				}
				$products[] = $product;
				if ( count( $products ) === $limit ) {
					break 2;
				}
			}
			$offset += count( $page );
		} while ( count( $page ) === $args['limit'] );

		return $products;
	}

	public static function offer_label( string $label, WC_Product $product ): string {
		return Chidemoon_Core_Affiliate::is_publicly_eligible( $product ) ? Chidemoon_Core_Affiliate::purchase_label( $product ) : $label;
	}

	/** @param array<string, mixed> $args */
	public static function append_loop_control( string $html, WC_Product $product, array $args ): string {
		unset( $args );
		return $html . self::control( $product );
	}

	public static function render_single_control(): void {
		$product = self::current_product();
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		static $rendered = array();
		$product_id      = $product->get_id();
		if ( isset( $rendered[ $product_id ] ) ) {
			return;
		}
		$rendered[ $product_id ] = true;
		echo self::single_control( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/** @param array<string, string> $attributes */
	public static function render_shortcode( array $attributes = array() ): string {
		$attributes = shortcode_atts( array( 'product_id' => (string) get_the_ID() ), $attributes, 'chidemoon_compare_action' );
		$product    = wc_get_product( absint( $attributes['product_id'] ) );
		return $product instanceof WC_Product ? self::control( $product ) : '';
	}

	/** @param array<string, string> $labels Editable Elementor labels for this instance. */
	public static function single_control( WC_Product $product, array $labels = array() ): string {
		if ( ! Chidemoon_Core_Affiliate::is_publicly_eligible( $product ) ) {
			return '';
		}
		self::enqueue_assets();
		$labels += array(
			'label' => __( 'افزودن به مقایسه', 'chidemoon-core' ),
			'selected_label' => __( 'در فهرست مقایسه', 'chidemoon-core' ),
			'hint' => __( 'با حداکثر چهار محصول بسنجید', 'chidemoon-core' ),
			'selected_hint' => __( 'برای حذف از فهرست کلیک کنید', 'chidemoon-core' ),
		);
		return sprintf(
			'<button type="button" class="chidemoon-compare-single" data-compare-product="%1$d" data-compare-name="%2$s" data-compare-image="%3$s" data-compare-label="%6$s" data-compare-selected-label="%7$s" data-compare-hint="%8$s" data-compare-selected-hint="%9$s" aria-pressed="false">' .
				'<span class="chidemoon-compare-single__icon" aria-hidden="true">' .
					'<svg class="chidemoon-compare-single__icon-add" viewBox="0 0 24 24"><path d="M4 7h11M12 4l3 3-3 3M20 17H9M12 14l-3 3 3 3"/></svg>' .
					'<svg class="chidemoon-compare-single__icon-check" viewBox="0 0 24 24"><path d="M4 12l5 5L20 7"/></svg>' .
				'</span>' .
				'<span class="chidemoon-compare-single__text">' .
					'<span class="chidemoon-compare-single__label">%4$s</span>' .
					'<span class="chidemoon-compare-single__hint"%10$s>%5$s</span>' .
				'</span>' .
			'</button>',
			$product->get_id(),
			esc_attr( $product->get_name() ),
			esc_attr( (string) wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_gallery_thumbnail' ) ),
			esc_html( $labels['label'] ),
			esc_html( $labels['hint'] ),
			esc_attr( $labels['label'] ),
			esc_attr( $labels['selected_label'] ),
			esc_attr( $labels['hint'] ),
			esc_attr( $labels['selected_hint'] ),
			'' === $labels['hint'] ? ' hidden' : ''
		);
	}

	/** @param array<string, string> $labels Editable Elementor labels for this instance. */
	public static function control( WC_Product $product, array $labels = array() ): string {
		if ( ! Chidemoon_Core_Affiliate::is_publicly_eligible( $product ) ) {
			return '';
		}
		self::enqueue_assets();
		$labels += array(
			'label' => __( 'مقایسه', 'chidemoon-core' ),
			'selected_label' => __( 'انتخاب شده', 'chidemoon-core' ),
		);
		return sprintf(
			'<button type="button" class="chidemoon-compare-control" data-compare-product="%1$d" data-compare-name="%2$s" data-compare-image="%4$s" data-compare-label="%5$s" data-compare-selected-label="%6$s" aria-pressed="false">'
			. '<svg viewBox="0 0 24 24" aria-hidden="true">'
			. '<path class="ch-compare-idle" d="%7$s"/>'
			. '<path class="ch-compare-check" d="m5 12 4 4L19 6" hidden="hidden"/>'
			. '</svg><span>%3$s</span></button>',
			$product->get_id(),
			esc_attr( $product->get_name() ),
			esc_html( $labels['label'] ),
			esc_attr( (string) wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_gallery_thumbnail' ) ),
			esc_attr( $labels['label'] ),
			esc_attr( $labels['selected_label'] ),
			esc_attr( self::ICON_PATH )
		);
	}

	/** @param mixed $value @return int[] */
	public static function product_ids( $value ): array {
		$raw = is_array( $value ) ? $value : explode( ',', (string) $value );
		$ids = array();
		foreach ( $raw as $id ) {
			$id = absint( $id );
			if ( $id > 0 && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
			if ( count( $ids ) === self::MAX_PRODUCTS ) {
				break;
			}
		}
		return $ids;
	}

	/** @return WC_Product[] */
	public static function selected_products( $value ): array {
		$products = array();
		foreach ( self::product_ids( $value ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product instanceof WC_Product && Chidemoon_Core_Affiliate::is_publicly_eligible( $product ) ) {
				$products[] = $product;
			}
		}
		return $products;
	}

	/** @return WC_Product[] */
	public static function products_from_request(): array {
		$requested = isset( $_GET[ self::QUERY_VAR ] ) ? wp_unslash( $_GET[ self::QUERY_VAR ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return self::selected_products( $requested );
	}

	/** @return array<string, string> */
	public static function facts( WC_Product $product ): array {
		$raw = $product->get_meta( Chidemoon_Core_Affiliate::META_FACTS, true );
		$data = is_string( $raw ) ? json_decode( $raw, true ) : array();
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		$facts = array();
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) && isset( $value['label'], $value['value'] ) && is_scalar( $value['label'] ) && is_scalar( $value['value'] ) ) {
				$label = sanitize_text_field( (string) $value['label'] );
				$fact  = sanitize_text_field( (string) $value['value'] );
			} elseif ( is_string( $key ) && is_scalar( $value ) ) {
				$label = sanitize_text_field( $key );
				$fact  = sanitize_text_field( (string) $value );
			} else {
				continue;
			}
			if ( '' !== $label && '' !== $fact ) {
				$facts[ $label ] = $fact;
			}
		}
		if ( class_exists( 'Chidemoon_Core_Enrichment' ) && ( get_post_meta( $product->get_id(), Chidemoon_Core_Enrichment::META, true ) || $product->get_meta( Chidemoon_Core_Source_Importer::META_IDENTITY, true ) ) ) {
			$fields = Chidemoon_Core_Enrichment::read( $product->get_id() );
			if ( $fields ) { $facts = array(); }
			foreach ( Chidemoon_Core_Enrichment::TAXONOMIES as $field => $taxonomy ) {
				if ( 'tags' === $field ) { continue; }
				$labels = array();
				foreach ( $fields[ $field ]['value'] ?? array() as $id ) { $term = get_term( $id, $taxonomy ); if ( $term && ! is_wp_error( $term ) ) { $labels[] = $term->name; } }
				$facts[ Chidemoon_Core_Enrichment::field_label( $field ) ] = $labels ? implode( ', ', $labels ) : __( 'not_applicable' === ( $fields[ $field ]['state'] ?? '' ) ? 'Not applicable' : 'Unknown', 'chidemoon-core' );
			}
			foreach ( array( 'length', 'width', 'height', 'depth' ) as $axis ) { $value = $fields['dimensions']['value'][ $axis ] ?? null; $facts[ Chidemoon_Core_Enrichment::field_label( $axis ) . ' (cm)' ] = null === $value ? __( 'Unknown', 'chidemoon-core' ) : (string) $value; }
			$observations = Chidemoon_Core_Commercial::observations( $product );
			$facts[ __( 'Availability', 'chidemoon-core' ) ] = Chidemoon_Core_Commercial::availability_label( $product );
			$facts[ __( 'Availability observed', 'chidemoon-core' ) ] = $observations['availability']['observedAt'] ?? __( 'Unknown', 'chidemoon-core' );
			$facts[ __( 'Price observed', 'chidemoon-core' ) ] = $observations['price']['observedAt'] ?? __( 'Unknown', 'chidemoon-core' );
			$rating = $observations['rating'] ?? null;
			$facts[ __( 'Merchant rating', 'chidemoon-core' ) ] = $rating ? $rating['value'] . '/' . $rating['scale'] . ' (' . $rating['count'] . ') ' . $rating['provider'] . ' — ' . $rating['observedAt'] : __( 'Unavailable', 'chidemoon-core' );
		}
		return array_replace( $facts, Chidemoon_Core_Detailed_Specs::facts( $product ) );
	}

	/** Public specifications exclude operational metadata and missing values. */
	public static function visible_facts( WC_Product $product ): array {
		$category_labels = array( Chidemoon_Core_Enrichment::field_label('category'), 'Category', 'Categories', 'دسته‌بندی', 'دسته بندی', 'دسته', 'گروه محصول' );
		$hidden = array_merge( array( 'Tags', 'برچسب', 'برچسب‌ها', 'برچسب ها' ), array_map( static fn( $label ) => __( $label, 'chidemoon-core' ), array( 'Tags', 'Availability', 'Availability observed', 'Price observed', 'Merchant rating', 'Merchant name' ) ) );
		$missing = array( 'Unknown', 'Unavailable', 'Not applicable', 'نامشخص', 'در دسترس نیست', 'کاربرد ندارد', '—', '-' );
		foreach ( array( 'Unknown', 'Unavailable', 'Not applicable' ) as $label ) { $missing[] = __( $label, 'chidemoon-core' ); }
		return Chidemoon_Core_Detailed_Specs::comparison_facts( array_filter( self::facts( $product ), static fn( $value, $label ) => ! in_array( $label, array_merge($hidden,$category_labels), true ) && ! preg_match( '/فروشنده|زمان بررسی|تاریخ بررسی/u', $label ) && ! in_array( trim( $value ), $missing, true ), ARRAY_FILTER_USE_BOTH ) );
	}

	/** @return string[] */
	public static function fact_labels( array $products ): array {
		$labels = array();
		foreach ( $products as $product ) {
			foreach ( self::visible_facts( $product ) as $label => $value ) {
				$labels[ $label ] = $label;
			}
		}
		return array_values( $labels );
	}

	public static function comparison_url( array $ids = array() ): string {
		$page = get_page_by_path( 'product-comparison' );
		// Keep the previous destination until the new native page has been installed.
		if ( ! $page instanceof WP_Post || 'publish' !== $page->post_status ) { $page = get_page_by_path( 'comparisons' ); }
		$url  = $page instanceof WP_Post ? get_permalink( $page ) : home_url( '/comparisons/' );
		if ( empty( $ids ) ) {
			return $url;
		}
		$eligible_ids = array_map( static fn( WC_Product $product ): int => $product->get_id(), self::selected_products( $ids ) );
		return empty( $eligible_ids ) ? $url : add_query_arg( self::QUERY_VAR, implode( ',', $eligible_ids ), $url );
	}

	private static function current_product(): ?WC_Product {
		global $product;
		if ( $product instanceof WC_Product ) {
			return $product;
		}
		$candidate = wc_get_product( get_the_ID() );
		return $candidate instanceof WC_Product ? $candidate : null;
	}

	private static function string_length( string $value ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $value ) : strlen( $value );
	}

	/**
	 * @return true|WP_Error
	 */
	private static function throttle_public_search() {
		$ip = self::client_ip();
		$key = 'chidemoon_compare_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 36 );
		$count = (int) get_transient( $key );
		if ( $count >= 60 ) {
			return new WP_Error( 'rate_limited', __( 'Too many requests. Please try again later.', 'chidemoon-core' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
		return true;
	}

	private static function client_ip(): string {
		$forwarded = (string) ( $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '' );
		if ( '' !== $forwarded ) {
			$parts = explode( ',', $forwarded );
			$first = trim( (string) reset( $parts ) );
			if ( '' !== $first ) {
				return sanitize_text_field( $first );
			}
		}
		return sanitize_text_field( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	}

	public static function register_elementor_compare_support(): void {
		if ( did_action( 'elementor/loaded' ) ) {
			add_action( 'elementor/widgets/register', array( __CLASS__, 'register_elementor_compare_widget' ) );
		} else {
			add_action( 'plugins_loaded', function (): void {
				if ( did_action( 'elementor/loaded' ) ) {
					add_action( 'elementor/widgets/register', array( __CLASS__, 'register_elementor_compare_widget' ) );
				}
			} );
		}
	}

	/** @param \Elementor\Widgets_Manager $manager */
	public static function register_elementor_compare_widget( $manager ): void {
		$path = CHIDEMOON_CORE_DIR . 'includes/class-chidemoon-core-elementor-compare-widget.php';
		if ( file_exists( $path ) ) {
			require_once $path;
			if ( class_exists( 'Chidemoon_Core_Elementor_Compare_Widget' ) ) {
				$manager->register( new Chidemoon_Core_Elementor_Compare_Widget() );
			}
		}
	}

	public static function register_admin_menu(): void {
		add_submenu_page(
			'chidemoon-readiness',
			__( 'مقایسه محصولات', 'chidemoon-core' ),
			__( 'مقایسه‌ها', 'chidemoon-core' ),
			'chidemoon_view_readiness',
			'chidemoon-compare',
			array( __CLASS__, 'render_admin_page' )
		);
	}

	public static function render_admin_page(): void {
		if ( ! current_user_can( 'chidemoon_view_readiness' ) ) {
			wp_die( esc_html__( 'You are not allowed to view Chidemoon comparisons.', 'chidemoon-core' ) );
		}
		$compare_url = self::comparison_url();
		$catalogue   = self::catalogue_products();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'مدیریت مقایسه محصولات', 'chidemoon-core' ); ?></h1>
			<p><?php esc_html_e( 'این بخش فقط محصولات منتشر شده، بررسی‌شده و قابل‌خرید را برای مقایسه فهرست می‌کند. مشخصات را در ویرایش محصول تغییر دهید و ظاهر را با ویجت مقایسه المنتور تنظیم کنید.', 'chidemoon-core' ); ?></p>
			<p>
				<strong><?php esc_html_e( 'آدرس صفحه مقایسه:', 'chidemoon-core' ); ?></strong>
				<a href="<?php echo esc_url( $compare_url ); ?>" target="_blank"><?php echo esc_html( $compare_url ); ?></a>
				— <code>[chidemoon_compare_table]</code> <?php esc_html_e( 'یا بلوک مقایسه را در آن صفحه قرار دهید.', 'chidemoon-core' ); ?>
			</p>
			<?php if ( current_user_can( 'manage_woocommerce' ) ) : ?>
				<h2>مقایسهٔ ویژهٔ صفحهٔ اصلی</h2>
				<?php if ( 'saved' === ( $_GET['featured'] ?? '' ) ) : ?>
					<div class="notice notice-success inline"><p>محصولات مقایسه ذخیره شدند.</p></div>
				<?php elseif ( 'invalid' === ( $_GET['featured'] ?? '' ) ) : ?>
					<div class="notice notice-error inline"><p>دو محصول متفاوت و قابل مقایسه انتخاب کنید.</p></div>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="chidemoon_save_featured_comparison">
					<?php wp_nonce_field( 'chidemoon_save_featured_comparison' ); ?>
					<?php $featured = self::featured_ids(); ?>
					<p class="description">محصولات اخیر را از پیشنهادها انتخاب کنید یا شناسهٔ هر محصول قابل مقایسه را وارد کنید. متن ویژگی‌ها در بخش «مقایسه کاربردی چیدمون» در ویرایش محصول قابل تغییر است.</p>
					<?php foreach ( array( 'first' => 'محصول سمت راست', 'second' => 'محصول سمت چپ' ) as $index => $label ) : ?>
						<?php $id = $featured[ 'first' === $index ? 0 : 1 ] ?? 0; ?>
						<?php $product = $id ? wc_get_product( $id ) : null; ?>
						<p>
							<label for="featured_<?php echo esc_attr( $index ); ?>"><?php echo esc_html( $label ); ?></label>
							<input type="text" inputmode="numeric" pattern="[0-9]+" size="8" list="featured-products" id="featured_<?php echo esc_attr( $index ); ?>" name="featured_<?php echo esc_attr( $index ); ?>" value="<?php echo esc_attr( $id ); ?>" required>
							<?php if ( $product ) : ?><a href="<?php echo esc_url( get_edit_post_link( $id ) ); ?>"><?php echo esc_html( $product->get_name() ); ?></a><?php endif; ?>
						</p>
					<?php endforeach; ?>
					<datalist id="featured-products">
						<?php foreach ( $catalogue as $product ) : ?>
							<option value="<?php echo esc_attr( $product->get_id() ); ?>"><?php echo esc_html( $product->get_name() ); ?></option>
						<?php endforeach; ?>
					</datalist>
					<?php submit_button( 'ذخیره محصولات مقایسه' ); ?>
				</form>
			<?php endif; ?>

			<h2><?php esc_html_e( 'محصولات قابل مقایسه (حداکثر ۲۴ مورد اخیر)', 'chidemoon-core' ); ?></h2>
			<?php if ( empty( $catalogue ) ) : ?>
				<p><em><?php esc_html_e( 'هنوز محصول قابل‌مقایسه‌ای وجود ندارد. محصول را منتشر، بررسی‌شده و دارای آدرس مقصد معتبر کنید.', 'chidemoon-core' ); ?></em></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'شناسه', 'chidemoon-core' ); ?></th><th><?php esc_html_e( 'عنوان', 'chidemoon-core' ); ?></th><th><?php esc_html_e( 'ویژگی‌ها', 'chidemoon-core' ); ?></th><th><?php esc_html_e( 'اقدام', 'chidemoon-core' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $catalogue as $product ) :
						$facts = self::facts( $product );
						?>
						<tr>
							<td><?php echo esc_html( (string) $product->get_id() ); ?></td>
							<td><a href="<?php echo esc_url( get_edit_post_link( $product->get_id() ) ); ?>"><?php echo esc_html( $product->get_name() ); ?></a><br><small><?php echo esc_html( wp_get_attachment_image_url( $product->get_image_id(), 'thumbnail' ) ?: '— بدون تصویر' ); ?></small></td>
							<td><?php echo esc_html( empty( $facts ) ? '—' : implode( ' | ', array_map( static fn($k,$v) => $k . ': ' . $v, array_keys( $facts ), $facts ) ) ); ?></td>
							<td><a href="<?php echo esc_url( self::comparison_url( array( $product->get_id() ) ) ); ?>" target="_blank" class="button button-small"><?php esc_html_e( 'پیش‌نمایش مقایسه', 'chidemoon-core' ); ?></a></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h2><?php esc_html_e( 'پیش‌نمایش جدول مقایسه', 'chidemoon-core' ); ?></h2>
			<p class="description"><?php esc_html_e( 'شناسه محصولات را وارد کنید (۲ تا ۴ عدد با کاما) تا جدول همانند فرانت‌اند پیش‌نمایش شود.', 'chidemoon-core' ); ?></p>
			<div id="chidemoon-compare-admin-preview" style="margin:12px 0;padding:14px;border:1px solid #c3c4c7;border-radius:6px;background:#fff">
				<p>
					<label for="chidemoon-compare-admin-ids"><strong><?php esc_html_e( 'شناسه محصولات:', 'chidemoon-core' ); ?></strong></label>
					<input type="text" id="chidemoon-compare-admin-ids" placeholder="مثلاً 123,456" style="min-width:260px;margin:0 8px">
					<button type="button" class="button" id="chidemoon-compare-admin-load"><?php esc_html_e( 'نمایش جدول', 'chidemoon-core' ); ?></button>
					<a href="<?php echo esc_url( $compare_url ); ?>" target="_blank" class="button" style="margin-left:8px"><?php esc_html_e( 'رفتن به صفحه مقایسه', 'chidemoon-core' ); ?></a>
				</p>
				<div id="chidemoon-compare-admin-result"></div>
			</div>
			<script>
			(function(){
				var btn = document.getElementById('chidemoon-compare-admin-load');
				var input = document.getElementById('chidemoon-compare-admin-ids');
				var out = document.getElementById('chidemoon-compare-admin-result');
				if(!btn||!input||!out) return;
				btn.addEventListener('click', function(){
					var ids = (input.value||'').trim();
					if(!ids){ out.innerHTML = '<p style="color:#d63638">شناسه وارد کنید.</p>'; return; }
					out.innerHTML = '<p>در حال بارگذاری…</p>';
					fetch('<?php echo esc_url_raw( rest_url( 'chidemoon-core/v1/compare-products' ) ); ?>?ids=' + encodeURIComponent(ids))
						.then(function(r){ if(!r.ok) throw new Error('fetch'); return r.json(); })
						.then(function(products){
							if(!products.length){ out.innerHTML = '<p>محصولی یافت نشد یا قابل مقایسه نیست.</p>'; return; }
							// Fetch facts via second request? We already have simple preview, build minimal table.
							var html = '<p><strong>' + products.length + ' محصول:</strong> ' + products.map(function(p){ return p.title; }).join(' | ') + '</p>';
							html += '<p><a class="button button-primary" href="<?php echo esc_url( $compare_url ); ?>?products=' + encodeURIComponent(products.map(function(p){return p.id}).join(',')) + '#chidemoon-comparison-table" target="_blank">مشاهده در صفحه مقایسه</a></p>';
							out.innerHTML = html;
						})
						.catch(function(){ out.innerHTML = '<p style="color:#d63638">خطا در دریافت محصولات.</p>'; });
				});
			})();
			</script>

			<h2><?php esc_html_e( 'راهنمای ویرایش ویژگی‌های قابل مقایسه', 'chidemoon-core' ); ?></h2>
			<ol>
				<li><?php esc_html_e( 'وارد ویرایش محصول شوید → تب Chidemoon → بخش Structured product facts.', 'chidemoon-core' ); ?></li>
				<li><?php esc_html_e( 'به جای JSON خام، از ویرایشگر ردیفی جدید استفاده کنید: هر ردیف یک ویژگی (برچسب + مقدار) است.', 'chidemoon-core' ); ?></li>
				<li><?php esc_html_e( 'ذخیره کنید؛ جدول مقایسه به‌صورت خودکار این ویژگی‌ها را در ستون‌ها نمایش می‌دهد.', 'chidemoon-core' ); ?></li>
			</ol>
			<p><strong><?php esc_html_e( 'شورت‌کدها:', 'chidemoon-core' ); ?></strong> <code>[chidemoon_compare_action product_id="123"]</code> — <?php esc_html_e( 'دکمه افزودن به مقایسه', 'chidemoon-core' ); ?> · <code>[chidemoon_compare_table products="123,456"]</code> — <?php esc_html_e( 'جدول مقایسه داخل هر برگه (حتی المنتور HTML)', 'chidemoon-core' ); ?></p>
			<p class="description"><?php esc_html_e( 'ویجت مقایسه برای المنتور نیز به‌صورت خودکار ثبت می‌شود اگر المنتور فعال باشد؛ در غیر این صورت از شورت‌کد بالا در ابزارک HTML المنتور استفاده کنید.', 'chidemoon-core' ); ?></p>
		</div>
		<?php
	}

	/** @param array<string,string> $atts */
	public static function render_status_shortcode( $atts = array() ): string {
		unset( $atts );
		self::enqueue_assets();
		return '<section class="chidemoon-comparison-status" data-comparison-status hidden><p class="chidemoon-comparison-status__count" data-comparison-status-count aria-live="polite"></p><div class="chidemoon-comparison-status__chips" data-comparison-status-chips></div><a class="chidemoon-button chidemoon-comparison-status__cta" href="#chidemoon-comparison-table">' . esc_html__( 'دیدن جدول مقایسه', 'chidemoon-core' ) . '</a></section>';
	}

	/** @param array<string,string> $atts */
	public static function render_picker_shortcode( $atts = array() ): string {
		self::enqueue_assets();
		return '<section class="chidemoon-comparison-search chidemoon-comparison-search--persistent" aria-label="افزودن محصول به مقایسه"><label for="ch-compare-search">افزودن محصول به مقایسه</label><div class="chidemoon-comparison-search__field"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4 4"/></svg><input id="ch-compare-search" type="search" data-comparison-search-input autocomplete="off" placeholder="نام محصول را جست‌وجو کنید…" aria-controls="ch-compare-search-results"></div><div id="ch-compare-search-results" class="chidemoon-comparison-search__results" data-comparison-search-results aria-live="polite" hidden></div><p data-comparison-feedback role="status" hidden></p></section>';
	}

	/**
	 * Shortcode: [chidemoon_compare_table products="1,2,3"]
	 *
	 * @param array<string,string> $atts
	 */
	public static function render_compare_table_shortcode( $atts = array() ): string {
		$atts     = shortcode_atts( array( 'products' => '', 'ids' => '', 'show_empty' => true, 'empty_text' => 'دو محصول انتخاب کن تا ویژگی‌ها را کنار هم ببینی.' ), $atts, 'chidemoon_compare_table' );
		$raw      = $atts['products'] ?: $atts['ids'];
		$products = '' === $raw ? self::products_from_request() : self::selected_products( $raw );
		self::enqueue_assets();
		return self::render_comparison_table( $products, $atts );
	}

	/** @param WC_Product[] $products */
	public static function render_comparison_table( array $products, array $settings = array() ): string {
		if ( count( $products ) === 0 ) {
			return '<div id="chidemoon-comparison-table" class="chidemoon-comparison-table-section">' . ( ( $settings['show_empty'] ?? true ) ? '<p class="chidemoon-compare-empty">' . esc_html( $settings['empty_text'] ?? 'دو محصول انتخاب کن تا ویژگی‌ها را کنار هم ببینی.' ) . '</p>' : '' ) . '</div>';
		}
		self::enqueue_assets();
		$labels = array_values( array_filter( self::fact_labels( $products ), static fn( $label ) => $label !== Chidemoon_Core_Enrichment::field_label( 'category' ) ) );
		$usage_rows = array_filter( self::experience_fields(), static function ( $label, $key ) use ( $products ) {
			foreach ( $products as $product ) { $value = trim( self::experience_values( $product )[$key] ?? '' ); if ( ! in_array( $value, array( '', '—', '-' ), true ) ) { return true; } }
			return false;
		}, ARRAY_FILTER_USE_BOTH );
		ob_start();
		?>
		<div id="chidemoon-comparison-table" class="chidemoon-comparison-table-section">
			<div class="chidemoon-comparison-toolbar">
				<h2>مقایسه محصولات</h2>
				<div class="chidemoon-comparison-toolbar__actions" data-comparison-tools hidden><button type="button" data-comparison-share>کپی لینک مقایسه</button></div>
			</div>
			<p class="chidemoon-comparison-scroll-hint">برای دیدن همه محصولات، جدول را به چپ و راست بکشید.</p>
			<div class="chidemoon-comparison-table-wrap" tabindex="0" aria-label="<?php esc_attr_e( 'جدول مقایسه محصولات', 'chidemoon-core' ); ?>">
				<table class="chidemoon-comparison-table" data-product-count="<?php echo esc_attr( count( $products ) ); ?>">
					<caption class="chidemoon-sr-only">مقایسه قیمت و مشخصات محصولات انتخاب شده</caption>
					<thead><tr><th scope="col"><?php esc_html_e( 'محصول', 'chidemoon-core' ); ?></th><?php foreach ( $products as $product ) : ?><th scope="col"><a href="<?php echo esc_url( get_permalink( $product->get_id() ) ); ?>"><?php echo $product->get_image_id() ? wp_get_attachment_image( $product->get_image_id(), 'woocommerce_thumbnail', false, array( 'alt' => '' ) ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $product->get_name() ); ?></span></a><button type="button" class="chidemoon-comparison-table__remove" data-compare-product="<?php echo esc_attr( $product->get_id() ); ?>" data-compare-name="<?php echo esc_attr( $product->get_name() ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'حذف %s از مقایسه', 'chidemoon-core' ), $product->get_name() ) ); ?>"><?php echo self::remove_icon(); ?></button></th><?php endforeach; ?></tr></thead>
					<tbody>
						<?php $cell_label = static function ( WC_Product $product ): void { echo ' data-label="' . esc_attr( $product->get_name() ) . '"'; }; ?>
						<tr><th scope="row"><?php esc_html_e( 'قیمت', 'chidemoon-core' ); ?></th><?php foreach ( $products as $product ) : ?><td<?php $cell_label( $product ); ?>><?php echo wp_kses_post( $product->get_price_html() ); ?></td><?php endforeach; ?></tr>
						<?php foreach ( $labels as $label ) : ?><tr><th scope="row"><?php echo esc_html( $label ); ?></th><?php foreach ( $products as $product ) : $facts = self::visible_facts( $product ); ?><td<?php $cell_label( $product ); ?>><?php echo esc_html( $facts[ $label ] ?? '—' ); ?></td><?php endforeach; ?></tr><?php endforeach; ?>
						<?php foreach ( $usage_rows as $key=>$label ) : ?><tr data-comparison-usage="<?php echo esc_attr($key); ?>"><th scope="row"><?php echo esc_html($label); ?></th><?php foreach($products as $product) : $usage=self::experience_values($product); $value=trim($usage[$key]??''); ?><td<?php $cell_label($product); ?>><?php echo esc_html( in_array($value,array('','—','-'),true) ? 'هنوز بررسی نشده' : $value ); ?></td><?php endforeach; ?></tr><?php endforeach; ?>
						<tr><th scope="row"><?php esc_html_e( 'خرید', 'chidemoon-core' ); ?></th><?php foreach ( $products as $product ) : ?><td<?php $cell_label( $product ); ?>><?php if ( Chidemoon_Core_Affiliate::is_offer_available( $product ) ) : ?><a class="chidemoon-button" href="<?php echo esc_url( Chidemoon_Core_Affiliate::tracking_url( $product->get_id() ) ); ?>" target="_blank" rel="nofollow sponsored noopener"><?php echo esc_html( Chidemoon_Core_Affiliate::purchase_label( $product ) ); ?></a><?php else : ?><span aria-disabled="true"><?php esc_html_e( 'Offer unavailable', 'chidemoon-core' ); ?></span><?php endif; ?></td><?php endforeach; ?></tr>
					</tbody>
				</table>
			</div>
			<?php if ( class_exists( 'Chidemoon_Core_Product_Recommendations' ) ) { echo Chidemoon_Core_Product_Recommendations::comparison( $products ); } ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	private static function product_card( WC_Product $product ): string {
		if ( ! Chidemoon_Core_Affiliate::is_publicly_eligible( $product ) ) {
			return '';
		}
		$product_id = $product->get_id();
		$title      = $product->get_name();
		$image_id   = $product->get_image_id();
		$terms      = get_the_terms( $product_id, 'product_cat' );
		$term       = is_array( $terms ) && ! empty( $terms ) && $terms[0] instanceof WP_Term ? $terms[0] : null;
		ob_start();
		?>
		<article class="chidemoon-core-product-card">
			<a class="chidemoon-core-product-card__media" href="<?php echo esc_url( get_permalink( $product_id ) ); ?>" aria-label="<?php echo esc_attr( $title ); ?>"><?php echo $image_id ? wp_get_attachment_image( $image_id, 'woocommerce_thumbnail', false, array( 'loading' => 'lazy' ) ) : '<span aria-hidden="true"></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
			<div class="chidemoon-core-product-card__body">
				<?php if ( $term ) : ?><p><?php echo esc_html( $term->name ); ?></p><?php endif; ?>
				<h3><a href="<?php echo esc_url( get_permalink( $product_id ) ); ?>"><?php echo esc_html( $title ); ?></a></h3>
				<div class="chidemoon-core-product-card__price"><?php echo wp_kses_post( $product->get_price_html() ); ?></div>
				<?php echo self::control( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
		</article>
		<?php
		return (string) ob_get_clean();
	}
}
