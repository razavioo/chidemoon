<?php
/** On-demand product covers in the WooCommerce product editor. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Chidemoon_AI_Product_Cover {
	private const JOB_META = '_chidemoon_cover_job_id';
	private const COVER_META = '_chidemoon_ivory_product_cover';

	public static function register(): void {
		add_action( 'add_meta_boxes_product', array( __CLASS__, 'add_box' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'woocommerce_product_get_image_id', array( __CLASS__, 'fallback' ), 10, 2 );
		add_filter( 'post_thumbnail_id', array( __CLASS__, 'wp_fallback' ), 10, 2 );
	}

	public static function wp_fallback( $attachment, $post ): int {
		if ( ! $attachment && $post && 'product' === $post->post_type && ! is_admin() && 'publish' === $post->post_status ) {
			$attachment = wp_parse_id_list( (string) get_post_meta( $post->ID, '_product_image_gallery', true ) )[0] ?? 0;
		}
		return (int) $attachment;
	}

	public static function fallback( $attachment, $product ): int {
		if ( ! $attachment && ! is_admin() && 'publish' === $product->get_status() ) {
			$attachment = $product->get_gallery_image_ids( 'edit' )[0] ?? 0;
		}
		return (int) $attachment;
	}

	private static function allowed( int $id ): bool {
		return 'product' === get_post_type( $id ) && current_user_can( 'edit_post', $id )
			&& current_user_can( 'upload_files' ) && current_user_can( Chidemoon_AI_Capabilities::GENERATE );
	}

	public static function add_box( WP_Post $post ): void {
		if ( self::allowed( $post->ID ) ) {
			add_meta_box( 'chidemoon-product-cover', 'ساخت تصویر شاخص چیدمون', array( __CLASS__, 'box' ), 'product', 'side', 'default' );
		}
	}

	public static function assets( string $hook ): void {
		$screen = get_current_screen();
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && $screen && 'product' === $screen->post_type ) {
			$file = 'assets/js/product-cover.js';
			wp_enqueue_script( 'chidemoon-product-cover', CHIDEMOON_AI_URL . $file, array( 'wp-api-fetch' ), (string) filemtime( CHIDEMOON_AI_DIR . $file ), true );
		}
	}

	public static function box( WP_Post $post ): void {
		?>
		<div data-chidemoon-cover="<?php echo esc_attr( (string) $post->ID ); ?>" data-apply="<?php echo current_user_can( Chidemoon_AI_Capabilities::REVIEW ) ? '1' : '0'; ?>" dir="rtl">
			<p>عکس‌های واقعی محصول را در گالری یا بخش تصویر محصول بگذارید. کاور حالت A مربعی، با زمینهٔ کرم روشن و بدون لوگوی چیدمون ساخته می‌شود.</p>
			<p><button type="button" class="button" data-cover-generate>ساخت پیش‌نمایش کاور</button></p>
			<p role="status" aria-live="polite" data-cover-status></p>
			<img hidden data-cover-preview alt="پیش‌نمایش کاور ساخته‌شده با هوش مصنوعی" style="max-width:100%;height:auto">
			<p><button hidden type="button" class="button button-primary" data-cover-apply>استفاده به‌عنوان تصویر شاخص</button></p>
			<details>
				<summary>متن پرامپت حالت A</summary>
				<textarea dir="ltr" aria-label="متن پرامپت حالت A" readonly rows="9" style="width:100%"><?php echo esc_textarea( Chidemoon_AI_Cover_Style::TEMPLATE ); ?></textarea>
			</details>
		</div>
		<?php
	}

	public static function routes(): void {
		$path = '/products/(?P<product_id>\d+)/cover';
		$permission = static fn( WP_REST_Request $req ): bool => self::allowed( (int) $req['product_id'] );
		register_rest_route( 'chidemoon-ai/v1', $path, array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'status' ), 'permission_callback' => $permission ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'queue' ), 'permission_callback' => $permission ),
		) );
		register_rest_route( 'chidemoon-ai/v1', $path . '/apply', array(
			'methods' => 'POST', 'callback' => array( __CLASS__, 'apply' ),
			'permission_callback' => static fn( WP_REST_Request $req ): bool => $permission( $req ) && current_user_can( Chidemoon_AI_Capabilities::REVIEW ),
		) );
	}

	public static function is_job( array $job ): bool {
		return 'image' === $job['job_type'] && ! empty( $job['request_payload']['catalog_cover'] );
	}

	private static function latest( int $id ): ?array {
		$job_id = (int) get_post_meta( $id, self::JOB_META, true );
		$job = $job_id ? Chidemoon_AI_Repository::find( $job_id ) : null;
		return $job && self::is_job( $job ) && (int) $job['target_post_id'] === $id ? $job : null;
	}

	public static function status( WP_REST_Request $request ): array {
		$job = self::latest( (int) $request['product_id'] );
		if ( ! $job ) {
			return array( 'job' => null );
		}
		$result = $job['result_payload'] ?? array();
		$id = (int) ( $result['attachment_id'] ?? 0 );
		return array( 'job' => array(
			'id' => (int) $job['id'], 'state' => $job['state'], 'matched' => true === ( $result['products_match'] ?? false ),
			'preview' => $id ? wp_get_attachment_image_url( $id, 'medium' ) : '',
			'details' => $result['cover_finding'] ?? '',
			'error' => str_starts_with( (string) ( $job['error_code'] ?? '' ), 'chidemoon_cover_' ) ? $job['error_message'] : '',
			'editor' => $job['request_payload']['cover_editor'],
		) );
	}

	private static function media( WC_Product $product ): array {
		return array( 'featured' => (int) $product->get_image_id( 'edit' ), 'gallery' => array_map( 'intval', $product->get_gallery_image_ids( 'edit' ) ) );
	}

	private static function with_lock( int $id, callable $operation ): mixed {
		global $wpdb;
		$lock = 'chidemoon-cover-' . md5( DB_NAME . ':' . $wpdb->prefix . ':' . $id );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return self::error( 'درخواست دیگری برای این محصول در حال اجراست. دوباره تلاش کنید.', 409 );
		}
		try {
			return $operation();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	public static function queue( WP_REST_Request $request ): mixed {
		$id = (int) $request['product_id'];
		return self::with_lock( $id, static function () use ( $id, $request ) {
			$product = wc_get_product( $id );
			if ( ! $product || 'trash' === $product->get_status() ) {
				return self::error( 'ابتدا محصول را به‌عنوان پیش‌نویس ذخیره کنید.', 409 );
			}
			$current = self::latest( $id );
			if ( $current && in_array( $current['state'], array( 'queued', 'generating' ), true ) ) {
				return self::status( $request );
			}
			$name = is_string( $request['name'] ) ? sanitize_text_field( $request['name'] ) : '';
			if ( ! is_array( $request['gallery'] ) || array_filter( $request['gallery'], static fn( $value ) => ! is_int( $value ) || $value < 1 ) ) {
				return self::error( 'عکس‌های گالری را بررسی کنید.', 422 );
			}
			$gallery = wp_parse_id_list( $request['gallery'] );
			$featured = absint( $request['featured'] );
			$saved = self::media( $product );
			if ( '' === $name || count( $gallery ) > 100 ) {
				return self::error( 'نام محصول و عکس‌های گالری را بررسی کنید.', 422 );
			}
			$originals = array_values( array_unique( array_filter( array_merge( array( $featured ), $gallery ) ) ) );
			foreach ( $originals as $source ) {
				if ( ! in_array( $source, array_merge( array( $saved['featured'] ), $saved['gallery'] ), true ) && ! current_user_can( 'edit_post', $source ) ) {
					return self::error( 'دسترسی به یکی از عکس‌های انتخاب‌شده وجود ندارد.', 403 );
				}
				if ( 'attachment' !== get_post_type( $source ) || ! wp_attachment_is_image( $source ) ) {
					return self::error( 'یکی از عکس‌های گالری معتبر نیست.', 422 );
				}
			}
			$sources = array_values( array_filter( $originals, static fn( $source ) => ! get_post_meta( $source, '_chidemoon_ai_generated', true ) && ! is_wp_error( Chidemoon_AI_Media::look_reference( $source ) ) ) );
			if ( ! $sources ) {
				return self::error( 'حداقل یک عکس واقعی JPEG، PNG یا WebP در گالری محصول بگذارید.', 422 );
			}
			$payload = array(
				'mode' => 'background', 'catalog_cover' => Chidemoon_AI_Cover_Style::VERSION,
				'prompt' => Chidemoon_AI_Cover_Style::prompt( $name ), 'product_name' => $name,
				'source_attachment_ids' => array_slice( $sources, 0, 12 ), 'rights_attestation' => true,
				'cover_saved' => $saved, 'cover_saved_name' => $product->get_name( 'edit' ),
				'cover_editor' => array( 'name' => $name, 'featured' => $featured, 'gallery' => $gallery ),
			);
			$response = Chidemoon_AI_REST_Controller::queue_product_cover( $request, $id, $payload );
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			$job = $response->get_data()['job'];
			update_post_meta( $id, self::JOB_META, $job['id'] );
			return new WP_REST_Response( self::status( $request ), 202 );
		} );
	}

	public static function select_sources( array $job, Chidemoon_AI_Provider_Interface $provider ): array|WP_Error {
		$payload = $job['request_payload'];
		$sources = $payload['source_attachment_ids'];
		$context = array( array( 'id' => (int) $job['target_post_id'], 'name' => $payload['product_name'] ) );
		$prompt = 'These are real seller photos numbered from 1. Select the cleanest view documenting the entire named model, colorway and exact set. Use image 1 to determine the variant. Choose up to three photographs of that same variant and list the best base photograph first, adding only useful detail references. Never combine variant colors or components or extrapolate a hidden print or shape. If the true subject cannot be documented, return 0. Put only comma-separated 1-based indices or 0 in JSON title.';
		$selection = $provider->analyze_image( $sources, $context, $prompt );
		if ( is_wp_error( $selection ) ) {
			return self::error( 'بررسی عکس‌های مرجع فعلاً انجام نشد. دوباره تلاش کنید.', 503 );
		}
		$indices = trim( (string) ( $selection['title'] ?? '' ) );
		if ( ! preg_match( '/^[1-9][0-9]*(?:\s*[,،]\s*[1-9][0-9]*){0,2}$/uD', $indices ) ) {
			return self::error( 'عکس‌های فعلی نمای کافی از محصول ندارند. یک عکس واضح از تمام محصول اضافه کنید.', 422 );
		}
		$selected = array();
		foreach ( preg_split( '/\s*[,،]\s*/u', $indices ) as $index ) {
			if ( ! isset( $sources[ (int) $index - 1 ] ) ) {
				return self::error( 'انتخاب عکس مرجع انجام نشد. دوباره تلاش کنید.', 503 );
			}
			$selected[] = $sources[ (int) $index - 1 ];
		}
		return array_values( array_unique( $selected ) );
	}

	public static function assess( array $job, Chidemoon_AI_Provider_Interface $provider, int $attachment, array $originals ): array {
		$payload = $job['request_payload'];
		$references = array_values( array_unique( array_merge( array( $attachment, $originals[0] ), $payload['source_attachment_ids'] ) ) );
		$assessment = $provider->analyze_image( $references, array( array( 'id' => (int) $job['target_post_id'], 'name' => $payload['product_name'] ) ), Chidemoon_AI_Cover_Style::REVIEW );
		return array(
			'products_match' => ! is_wp_error( $assessment ) && true === ( $assessment['products_match'] ?? false ),
			'cover_finding' => is_wp_error( $assessment ) ? 'بررسی تطابق تصویر انجام نشد. دوباره تلاش کنید.' : mb_substr( sanitize_text_field( (string) ( $assessment['excerpt'] ?? '' ) ), 0, 400 ),
		);
	}

	public static function apply( WP_REST_Request $request ): mixed {
		$id = (int) $request['product_id'];
		return self::with_lock( $id, static function () use ( $id, $request ) {
			global $wpdb;
			$job = self::latest( $id );
			$product = wc_get_product( $id );
			$attachment = (int) ( $job['result_payload']['attachment_id'] ?? 0 );
			if ( ! $product || ! $job || (int) $request['job_id'] !== (int) $job['id'] || ! $attachment ) {
				return self::error( 'این پیش‌نمایش دیگر در دسترس نیست.', 409 );
			}
			$state = $job['state'];
			$saved = self::media( $product );
			if ( Chidemoon_AI_State_Machine::APPLIED === $state && $saved['featured'] === $attachment ) {
				return self::editor_media( $product, $attachment );
			}
			$payload = $job['request_payload'];
			$editor = $payload['cover_editor'];
			if ( ! in_array( $state, array( Chidemoon_AI_State_Machine::REVIEW_REQUIRED, Chidemoon_AI_State_Machine::APPROVED ), true )
				|| true !== ( $job['result_payload']['products_match'] ?? false ) ) {
				return self::error( 'تطابق این کاور با محصول تأیید نشده است.', 409 );
			}
			$form_media = array( 'featured' => $editor['featured'], 'gallery' => $editor['gallery'] );
			$form_names = array( $editor['name'], $payload['cover_saved_name'] );
			if ( ( $saved !== $payload['cover_saved'] && $saved !== $form_media ) || ! in_array( $product->get_name( 'edit' ), $form_names, true ) ) {
				return self::error( 'نام یا عکس‌های محصول تغییر کرده‌اند. صفحه را تازه کنید و پیش‌نمایش تازه بسازید.', 409 );
			}
			if ( (int) get_post_meta( $attachment, '_chidemoon_ai_job_id', true ) !== (int) $job['id'] || is_wp_error( Chidemoon_AI_Media::look_reference( $attachment ) ) ) {
				return self::error( 'فایل پیش‌نمایش قابل استفاده نیست.', 409 );
			}

			$prior_cover = (array) get_post_meta( $id, self::COVER_META, true );
			$replaced = (int) ( $prior_cover['attachment'] ?? 0 );
			$original_featured = $replaced && $replaced === $editor['featured'] ? (int) $prior_cover['featured'] : $editor['featured'];
			$gallery = array_merge( array( $original_featured, $saved['featured'] ), $editor['gallery'] );
			if ( $replaced ) {
				$gallery = array_values( array_diff( $gallery, array( $replaced ) ) );
			}
			$gallery = array_values( array_unique( array_filter( array_diff( $gallery, array( $attachment ) ) ) ) );
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
				return self::error( 'ذخیرهٔ کاور انجام نشد. دوباره تلاش کنید.', 500 );
			}
			try {
				if ( Chidemoon_AI_State_Machine::REVIEW_REQUIRED === $state && ! Chidemoon_AI_Repository::approve( (int) $job['id'], get_current_user_id() ) ) {
					throw new RuntimeException( 'Cover approval changed' );
				}
				$product->set_image_id( $attachment );
				$product->set_gallery_image_ids( $gallery );
				$product->save();
				$original_gallery = array_values( array_diff( $gallery, array( $original_featured ) ) );
				update_post_meta( $id, self::COVER_META, array(
					'style' => $payload['catalog_cover'], 'attachment' => $attachment,
					'featured' => $original_featured, 'gallery' => $original_gallery,
					'references' => $job['provenance']['source_ids'] ?? array(),
				) );
				update_post_meta( $attachment, '_chidemoon_product_cover_owner', $id );
				update_post_meta( $attachment, '_chidemoon_ai_review_state', Chidemoon_AI_State_Machine::APPROVED );
				update_post_meta( $attachment, '_wp_attachment_image_alt', wp_slash( $payload['product_name'] ) );
				$updated = wp_update_post( array( 'ID' => $attachment, 'post_parent' => $id, 'post_title' => wp_slash( $payload['product_name'] ) ), true );
				$verified = (int) get_post_meta( $id, '_thumbnail_id', true ) === $attachment
					&& wp_parse_id_list( (string) get_post_meta( $id, '_product_image_gallery', true ) ) === $gallery;
				if ( ! $verified || is_wp_error( $updated ) || ! $updated || ! Chidemoon_AI_Repository::mark_applied( (int) $job['id'], $id ) || false === $wpdb->query( 'COMMIT' ) ) {
					throw new RuntimeException( 'Cover write failed' );
				}
			} catch ( Throwable $error ) {
				$wpdb->query( 'ROLLBACK' );
				clean_post_cache( $id );
				clean_post_cache( $attachment );
				return self::error( 'ذخیرهٔ کاور انجام نشد. دوباره تلاش کنید.', 500 );
			}
			return self::editor_media( $product, $attachment );
		} );
	}

	private static function editor_media( WC_Product $product, int $attachment ): array {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		return array(
			'featured' => $attachment,
			'featured_html' => _wp_post_thumbnail_html( $attachment, $product->get_id() ),
			'gallery' => array_map( static fn( int $source ): array => array(
				'id' => $source, 'image' => wp_get_attachment_image( $source, 'thumbnail' ),
			), $product->get_gallery_image_ids( 'edit' ) ),
		);
	}

	private static function error( string $message, int $status ): WP_Error {
		return new WP_Error( 'chidemoon_cover_request', $message, array( 'status' => $status ) );
	}
}
