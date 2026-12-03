<?php
/**
 * Permissioned REST surface for editors and a narrow public assistant.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Chidemoon_AI_REST_Controller {
	private const NAMESPACE = 'chidemoon-ai/v1';
	public static function product_search( WP_REST_Request $request ): array {
		$value = $request->get_param( 'search' );
		$raw = is_string( $value ) ? trim( $value ) : '';
		$is_url = (bool) preg_match( '~^https?://~i', $raw );
		$term = $is_url ? esc_url_raw( $raw ) : sanitize_text_field( $raw );
		if ( mb_strlen( $term ) < 2 ) { return array(); }
		$args = array( 'post_type' => 'product', 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'posts_per_page' => 15, 's' => $term );
		if ( $is_url ) {
			if ( strtolower( (string) wp_parse_url( $term, PHP_URL_HOST ) ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) { return array(); }
			$id = url_to_postid( $term );
			if ( ! $id || 'product' !== get_post_type( $id ) ) { return array(); }
			unset( $args['s'] ); $args['post__in'] = array( $id );
		}
		$result = array();
		foreach ( get_posts( $args ) as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) { continue; }
			$result[] = array( 'id' => $post->ID, 'title' => $post->post_title, 'image' => wp_get_attachment_image_url( get_post_thumbnail_id( $post->ID ), 'thumbnail' ) ?: '' );
		}
		return $result;
	}

	public static function register(): void {
		register_rest_route( self::NAMESPACE, '/products', array(
			'methods' => WP_REST_Server::READABLE,
			'permission_callback' => static fn() => current_user_can( Chidemoon_AI_Capabilities::GENERATE ),
			'callback' => array( __CLASS__, 'product_search' ),
		) );
		register_rest_route(
			self::NAMESPACE,
			'/jobs/text',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_text_job' ),
				'permission_callback' => array( __CLASS__, 'can_create_text_job' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/comparison',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_comparison_job' ),
				'permission_callback' => array( __CLASS__, 'can_create_comparison_job' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/image',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_image_job' ),
				'permission_callback' => array( __CLASS__, 'can_create_image_job' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/look',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_look_job' ),
				'permission_callback' => array( __CLASS__, 'can_create_image_job' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/enrich',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_enrich_job' ),
				'permission_callback' => array( __CLASS__, 'can_create_enrich_job' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/diag/test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'diag_test' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/diag/vision',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'diag_vision' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_job' ),
				'permission_callback' => array( __CLASS__, 'can_view_job' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/(?P<id>\d+)/approve',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'approve_job' ),
				'permission_callback' => array( __CLASS__, 'can_review_job' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/(?P<id>\d+)/reject',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'reject_job' ),
				'permission_callback' => array( __CLASS__, 'can_review_job' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/(?P<id>\d+)/apply',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'apply_job' ),
				'permission_callback' => array( __CLASS__, 'can_review_job' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/(?P<id>\d+)/retry',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'retry_job' ),
				'permission_callback' => array( __CLASS__, 'can_retry_job' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/assistant',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'assistant' ),
				// Public keyword search over published content only (no provider
				// call). Throttled + cached inside the handler.
				'permission_callback' => '__return_true',
				'args'                => array(
					'question' => array(
						'required'          => true,
						'type'              => 'string',
						'minLength'         => 3,
						'maxLength'         => 500,
						'sanitize_callback' => 'sanitize_textarea_field',
					),
				),
			)
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_text_job( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$data       = self::data( $request );
		$kind       = sanitize_key( (string) ( $data['kind'] ?? '' ) );
		$allowed    = array( 'product_description', 'short_description', 'pros_cons', 'faq', 'buying_guide', 'article_outline', 'article_draft', 'seo_draft', 'captions', 'alt_text', 'internal_links', 'shop_the_look', 'shop_the_look_caption' );
		$tone       = sanitize_key( (string) ( $data['tone'] ?? 'formal' ) );
		$length     = sanitize_key( (string) ( $data['length'] ?? 'medium' ) );
		$lang       = sanitize_key( (string) ( $data['lang'] ?? 'fa' ) );
		if ( ! in_array( $tone, array( 'formal', 'friendly', 'expert' ), true ) ) {
			$tone = 'formal';
		}
		if ( ! in_array( $length, array( 'short', 'medium', 'long' ), true ) ) {
			$length = 'medium';
		}
		if ( ! in_array( $lang, array( 'fa', 'en' ), true ) ) {
			$lang = 'fa';
		}
		if ( ! self::valid_optional_id( $data['target_post_id'] ?? null ) ) {
			return self::error( 'chidemoon_ai_target_invalid', __( 'Choose a valid editable target post.', 'chidemoon-ai' ), 400 );
		}
		$target_id  = self::input_id( $data['target_post_id'] ?? null );
		if ( ! self::valid_id_list( $data['source_post_ids'] ?? array(), 0, 4 ) ) {
			return self::error( 'chidemoon_ai_source_list_invalid', __( 'Choose up to four valid WordPress evidence sources.', 'chidemoon-ai' ), 400 );
		}
		$source_ids = self::post_ids( $data['source_post_ids'] ?? array(), 0, 4 );
		if ( ! in_array( $kind, $allowed, true ) ) {
			return self::error( 'chidemoon_ai_kind_invalid', __( 'Choose a supported AI editorial request type.', 'chidemoon-ai' ), 400 );
		}
		if ( $target_id ) {
			$source_ids[] = $target_id;
		}
		$source_ids = array_values( array_unique( $source_ids ) );
		if ( empty( $source_ids ) ) {
			return self::error( 'chidemoon_ai_evidence_required', __( 'Select a current WordPress draft, page, or product as evidence before requesting AI output.', 'chidemoon-ai' ), 400 );
		}

		return self::queue_job(
			$request,
			'text',
			$target_id,
			$source_ids,
			array(
				'kind'            => $kind,
				'tone'            => $tone,
				'length'          => $length,
				'lang'            => $lang,
				'instructions'    => self::bounded_text( (string) ( $data['instructions'] ?? '' ), 2000 ),
				'source_post_ids' => $source_ids,
			)
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_comparison_job( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$data        = self::data( $request );
		if ( ! self::valid_id_list( $data['product_ids'] ?? array(), 2, 4 ) ) {
			return self::error( 'chidemoon_ai_comparison_products', __( 'A comparison needs between two and four distinct WooCommerce products.', 'chidemoon-ai' ), 400 );
		}
		$product_ids = self::post_ids( $data['product_ids'] ?? array(), 2, 4 );
		if ( ! self::valid_optional_id( $data['target_post_id'] ?? null ) ) {
			return self::error( 'chidemoon_ai_target_invalid', __( 'Choose a valid editable target post.', 'chidemoon-ai' ), 400 );
		}
		$target_id   = self::input_id( $data['target_post_id'] ?? null );
		if ( count( $product_ids ) < 2 || count( $product_ids ) > 4 ) {
			return self::error( 'chidemoon_ai_comparison_products', __( 'A comparison needs between two and four distinct WooCommerce products.', 'chidemoon-ai' ), 400 );
		}

		$source_ids = $product_ids;
		if ( $target_id ) {
			$source_ids[] = $target_id;
		}

		return self::queue_job(
			$request,
			'comparison',
			$target_id,
			$source_ids,
			array(
				'kind'         => 'comparison',
				'product_ids'  => $product_ids,
				'instructions' => self::bounded_text( (string) ( $data['instructions'] ?? '' ), 2000 ),
			)
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_image_job( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$data          = self::data( $request );
		$mode          = sanitize_key( (string) ( $data['mode'] ?? 'generate' ) );
		if ( ! self::valid_id_list( $data['source_attachment_ids'] ?? array(), 0, 4 ) ) {
			return self::error( 'chidemoon_ai_source_image_invalid', __( 'Choose up to four valid Media Library source images.', 'chidemoon-ai' ), 400 );
		}
		$attachments   = self::post_ids( $data['source_attachment_ids'] ?? array(), 0, 4 );
		if ( ! self::valid_optional_id( $data['target_post_id'] ?? null ) ) {
			return self::error( 'chidemoon_ai_target_invalid', __( 'Choose a valid editable target post.', 'chidemoon-ai' ), 400 );
		}
		$target_id     = self::input_id( $data['target_post_id'] ?? null );
		$allowed_modes = array( 'enhance', 'background', 'scene', 'aggregate', 'generate' );
		$prompt        = self::bounded_text( (string) ( $data['prompt'] ?? '' ), 1600 );
		if ( ! self::rights_attested( $data['rights_attestation'] ?? false ) ) {
			return self::error( 'chidemoon_ai_rights_attestation_required', __( 'Confirm that you have the rights to use every source image and requested image concept.', 'chidemoon-ai' ), 400 );
		}
		if ( ! in_array( $mode, $allowed_modes, true ) || '' === $prompt ) {
			return self::error( 'chidemoon_ai_image_request_invalid', __( 'Choose an image mode and provide a bounded editor request.', 'chidemoon-ai' ), 400 );
		}
		if ( in_array( $mode, array( 'enhance', 'background', 'scene', 'aggregate' ), true ) && empty( $attachments ) ) {
			return self::error( 'chidemoon_ai_source_image_required', __( 'This image mode requires at least one Media Library source image.', 'chidemoon-ai' ), 400 );
		}

		return self::queue_job(
			$request,
			'image',
			$target_id,
			array(),
			array(
				'mode'                  => $mode,
				'prompt'                => $prompt,
				'source_attachment_ids' => $attachments,
				'rights_attestation'    => true,
			)
		);
	}

	/**
	 * Full look generation: products (+ optional reference images) -> scene.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_look_job( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$data = self::data( $request );
		if ( ! self::valid_id_list( $data['product_ids'] ?? array(), 1, 6 ) ) {
			return self::error( 'chidemoon_ai_look_products', __( 'A look needs between one and six distinct products.', 'chidemoon-ai' ), 400 );
		}
		$product_ids = self::post_ids( $data['product_ids'] ?? array(), 1, 6 );
		foreach ( $product_ids as $pid ) {
			if ( 'product' !== get_post_type( $pid ) ) {
				return self::error( 'chidemoon_ai_look_product_invalid', __( 'A selected look item is not a product.', 'chidemoon-ai' ), 400 );
			}
		}
		// Product photos are mandatory identity references for a look. Text-only
		// generation lets the model substitute unrelated products.
		$product_attachments = array();
		foreach ( $product_ids as $pid ) {
			$image_id = absint( get_post_thumbnail_id( $pid ) );
			$reference = Chidemoon_AI_Media::look_reference( $image_id, $pid );
			if ( is_wp_error( $reference ) ) { return $reference; }
			$product_attachments[] = $image_id;
		}
		$attachments = array();
		if ( isset( $data['source_attachment_ids'] ) ) {
			if ( ! self::valid_id_list( $data['source_attachment_ids'] ?? array(), 0, 2 ) ) {
				return self::error( 'chidemoon_ai_source_image_invalid', __( 'Choose up to two valid reference images.', 'chidemoon-ai' ), 400 );
			}
			$attachments = self::post_ids( $data['source_attachment_ids'] ?? array(), 0, 2 );
			foreach ( $attachments as $attachment_id ) {
				$reference = Chidemoon_AI_Media::validate_source_attachment( $attachment_id );
				if ( is_wp_error( $reference ) ) { return $reference; }
				$reference = Chidemoon_AI_Media::look_reference( $attachment_id );
				if ( is_wp_error( $reference ) ) { return $reference; }
			}
		}
		$attachments = array_values( array_unique( array_merge( $product_attachments, $attachments ) ) );
		if ( ! self::rights_attested( $data['rights_attestation'] ?? false ) ) {
			return self::error( 'chidemoon_ai_rights_attestation_required', __( 'Confirm that you have the rights to use every source image and requested image concept.', 'chidemoon-ai' ), 400 );
		}
		$room  = sanitize_key( (string) ( $data['room'] ?? '' ) );
		$style = sanitize_key( (string) ( $data['style'] ?? 'minimal' ) );
		if ( ! array_key_exists( $style, Chidemoon_AI_Look::styles() ) ) {
			$style = 'minimal';
		}
		$prompt = '';
		if ( class_exists( 'Chidemoon_AI_Look' ) ) {
			$built = Chidemoon_AI_Look::build_prompt( $product_ids, $room, $style, (string) ( $data['instructions'] ?? ( $data['prompt'] ?? '' ) ) );
			if ( is_wp_error( $built ) ) {
				return $built;
			}
			$prompt = (string) $built['prompt'];
		} else {
			$prompt = self::bounded_text( (string) ( $data['instructions'] ?? ( $data['prompt'] ?? '' ) ), 1600 );
		}
		if ( '' === $prompt ) {
			return self::error( 'chidemoon_ai_look_prompt', __( 'Provide an editor request for the look.', 'chidemoon-ai' ), 400 );
		}
		return self::queue_job(
			$request,
			'look',
			0,
			$product_ids,
			array(
				'mode'                  => 'look_scene',
				'prompt'                => $prompt,
				'product_ids'           => $product_ids,
				'room'                  => $room,
				'style'                 => $style,
				'source_attachment_ids' => $attachments,
				'rights_attestation'    => true,
			)
		);
	}

	/**
	 * Product enrichment from local + free web evidence.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_enrich_job( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! class_exists( 'Chidemoon_Core_Enrichment' ) ) { return self::error( 'chidemoon_ai_enrich_model', __( 'The structured editorial model is unavailable.', 'chidemoon-ai' ), 409 ); }
		$data       = self::data( $request );
		$product_id = self::input_id( $data['product_id'] ?? ( $data['target_post_id'] ?? null ) );
		if ( ! $product_id || 'product' !== get_post_type( $product_id ) || ! current_user_can( 'edit_post', $product_id ) ) {
			return self::error( 'chidemoon_ai_enrich_target', __( 'Choose a product you can edit.', 'chidemoon-ai' ), 400 );
		}
		$use_source = ! isset( $data['use_source_url'] ) || ! empty( $data['use_source_url'] );
		$use_web    = ! empty( $data['use_web'] );

		return self::queue_job(
			$request,
			'enrich',
			$product_id,
			array( $product_id ),
			array(
				'kind'            => 'enrich_product',
				'enrichment_revision' => Chidemoon_Core_Enrichment::token( $product_id ),
				'product_id'      => $product_id,
				'use_source_url'  => $use_source,
				'use_web'         => $use_web,
				'instructions'    => self::bounded_text( (string) ( $data['instructions'] ?? 'Enrich this product with accurate, concise Persian copy.' ), 2000 ),
			)
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function diag_test( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		unset( $request );
		$provider = Chidemoon_AI_Provider_Factory::create();
		if ( is_wp_error( $provider ) ) {
			return $provider;
		}
		$started = microtime( true );
		$result  = $provider->generate_text(
			array( 'request_payload' => array( 'kind' => 'article_outline', 'instructions' => 'Reply with a connectivity check.' ) ),
			array(
				array(
					'source_id'      => 'diag',
					'source_type'    => 'post',
					'freshness_at'   => current_time( 'mysql', true ),
					'source_excerpt' => 'Connectivity check. No factual claims needed.',
				),
			)
		);
		$latency = (int) round( ( microtime( true ) - $started ) * 1000 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'ok'           => true,
				'provider'     => $provider->name(),
				'text_model'   => $provider->text_model(),
				'image_model'  => $provider->image_model(),
				'vision_model' => method_exists( $provider, 'vision_model' ) ? $provider->vision_model() : '',
				'latency_ms'   => $latency,
			),
			200
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function diag_vision( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$data          = self::data( $request );
		$attachment_id = self::input_id( $data['attachment_id'] ?? null );
		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
			return self::error( 'chidemoon_ai_vision_target', __( 'Choose a Media Library image to test vision.', 'chidemoon-ai' ), 400 );
		}
		$provider = Chidemoon_AI_Provider_Factory::create();
		if ( is_wp_error( $provider ) ) {
			return $provider;
		}
		if ( ! $provider->supports_vision() ) {
			return self::error( 'chidemoon_ai_vision_unsupported', __( 'Vision is not configured for this provider.', 'chidemoon-ai' ), 400 );
		}
		$result = $provider->analyze_image( array( $attachment_id ), array( array( 'id' => 0, 'name' => 'test object' ) ), 'Describe the main object coordinates as hotspots.' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( array( 'ok' => true, 'vision_model' => $provider->vision_model() ), 200 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_job( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$job = Chidemoon_AI_Repository::find( absint( $request['id'] ) );
		if ( ! $job ) {
			return self::error( 'chidemoon_ai_job_not_found', __( 'The AI job was not found.', 'chidemoon-ai' ), 404 );
		}

		return new WP_REST_Response( self::job_response( $job ), 200 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function approve_job( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$job = self::reviewable_job( $request );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		$result = null;
		if ( 'enrich' === $job['job_type'] ) {
			$validated = Chidemoon_AI_Enrich::validate_result( $job['result_payload'], Chidemoon_AI_Evidence::source_ids( Chidemoon_AI_Evidence::for_job( (int) $job['id'] ) ) );
			if ( is_wp_error( $validated ) ) { return self::error( 'chidemoon_ai_enrich_invalid', $validated->get_error_message(), 422 ); }
			$selected = $request->get_param( 'approvedFields' );
			$proposed = array_column( (array) ( $job['result_payload']['fields'] ?? array() ), 'field' );
			if ( ! is_array( $selected ) || ! $selected || array_diff( $selected, $proposed ) || ! current_user_can( 'chidemoon_manage_affiliate' ) || ! current_user_can( 'edit_post', (int) $job['target_post_id'] ) ) { return self::error( 'chidemoon_ai_enrich_selection', __( 'Select the individual fields you reviewed.', 'chidemoon-ai' ), 422 ); }
			if ( ( $job['request_payload']['enrichment_revision'] ?? '' ) !== Chidemoon_Core_Enrichment::token( (int) $job['target_post_id'] ) ) { return self::error( 'chidemoon_ai_enrich_stale', __( 'Product facts changed. Generate and review another proposal.', 'chidemoon-ai' ), 409 ); }
			$result = $job['result_payload']; $result['approvedFields'] = array_values( array_unique( $selected ) );
		}
		if ( ! Chidemoon_AI_Repository::approve( (int) $job['id'], get_current_user_id(), $result ) ) {
			return self::error( 'chidemoon_ai_state_conflict', __( 'This AI job is no longer awaiting review.', 'chidemoon-ai' ), 409 );
		}
		if ( 'image' === $job['job_type'] ) {
			$attachment_id = absint( $job['result_payload']['attachment_id'] ?? 0 );
			if ( $attachment_id ) {
				update_post_meta( $attachment_id, '_chidemoon_ai_review_state', Chidemoon_AI_State_Machine::APPROVED );
			}
		}

		return new WP_REST_Response( self::job_response( Chidemoon_AI_Repository::find( (int) $job['id'] ) ?: $job ), 200 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function reject_job( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$job = self::reviewable_job( $request );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		if ( ! in_array( $job['state'], array( Chidemoon_AI_State_Machine::REVIEW_REQUIRED, Chidemoon_AI_State_Machine::APPROVED ), true ) ) {
			return self::error( 'chidemoon_ai_state_conflict', __( 'This AI job cannot be rejected in its current state.', 'chidemoon-ai' ), 409 );
		}
		$data   = self::data( $request );
		$reason = self::bounded_text( (string) ( $data['reason'] ?? '' ), 500 );
		if ( ! Chidemoon_AI_Repository::reject( (int) $job['id'], (string) $job['state'], get_current_user_id(), $reason ) ) {
			return self::error( 'chidemoon_ai_state_conflict', __( 'This AI job changed while it was being reviewed.', 'chidemoon-ai' ), 409 );
		}
		if ( 'image' === $job['job_type'] ) {
			$attachment_id = absint( $job['result_payload']['attachment_id'] ?? 0 );
			if ( $attachment_id ) {
				update_post_meta( $attachment_id, '_chidemoon_ai_review_state', Chidemoon_AI_State_Machine::REJECTED );
			}
		}

		return new WP_REST_Response( self::job_response( Chidemoon_AI_Repository::find( (int) $job['id'] ) ?: $job ), 200 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function apply_job( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$job = self::reviewable_job( $request );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		$result = Chidemoon_AI_Runner::apply( $job, get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'job'       => self::job_response( Chidemoon_AI_Repository::find( (int) $job['id'] ) ?: $job ),
				'applied_id' => $result,
				'edit_url'   => 'look' === $job['job_type'] ? (string) get_edit_post_link( $result, 'raw' ) : '',
			),
			200
		);
	}

	/**
	 * Re-queues a failed job with a fresh idempotency key. The original job
	 * stays failed for audit; the new job carries retried_from provenance.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function retry_job( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$job = Chidemoon_AI_Repository::find( absint( $request['id'] ) );
		if ( ! $job ) {
			return self::error( 'chidemoon_ai_job_not_found', __( 'The AI job was not found.', 'chidemoon-ai' ), 404 );
		}
		if ( Chidemoon_AI_State_Machine::FAILED !== (string) $job['state'] ) {
			return self::error( 'chidemoon_ai_retry_state', __( 'Only failed jobs can be retried.', 'chidemoon-ai' ), 409 );
		}
		$provider = Chidemoon_AI_Provider_Factory::create();
		if ( is_wp_error( $provider ) ) {
			return $provider;
		}
		$moderation = Chidemoon_AI_Moderation::validate_configuration();
		if ( is_wp_error( $moderation ) ) {
			return $moderation;
		}

		$payload = is_array( $job['request_payload'] ?? null ) ? $job['request_payload'] : array();
		$job_type = (string) $job['job_type'];
		$target_post_id = absint( $job['target_post_id'] ?? 0 );
		$evidence_ids   = is_array( $payload['evidence_ids'] ?? null ) ? array_map( 'absint', $payload['evidence_ids'] ) : array();

		$new_job = Chidemoon_AI_Repository::create(
			array(
				'idempotency_key' => get_current_user_id() . ':' . $job_type . ':retry-' . (int) $job['id'] . '-' . wp_generate_uuid4(),
				'job_type'        => $job_type,
				'target_post_id'  => $target_post_id,
				'requested_by'    => get_current_user_id(),
				'request_hash'    => (string) ( $job['request_hash'] ?? '' ),
				'request_payload' => $payload,
				'provenance'      => array( 'request_version' => '1', 'review_required' => true, 'retried_from' => (int) $job['id'] ),
			)
		);
		if ( is_wp_error( $new_job ) ) {
			return $new_job;
		}

		if ( in_array( $job_type, array( 'text', 'comparison', 'enrich', 'look' ), true ) ) {
			$relax = in_array( $job_type, array( 'enrich', 'look' ), true );
			$captured = Chidemoon_AI_Evidence::capture_posts( (int) $new_job['id'], $evidence_ids, ! $relax );
			if ( is_wp_error( $captured ) ) {
				Chidemoon_AI_Repository::mark_failed( (int) $new_job['id'], Chidemoon_AI_State_Machine::QUEUED, $captured->get_error_code(), $captured->get_error_message() );
				return $captured;
			}
		}

		if ( 'enrich' === $job_type && class_exists( 'Chidemoon_AI_Web' ) && class_exists( 'Chidemoon_AI_Enrich' ) ) {
			$local = Chidemoon_AI_Enrich::local_context( $target_post_id );
			if ( ! is_wp_error( $local ) ) {
				Chidemoon_AI_Web::collect_for_product(
					(int) $new_job['id'],
					(string) ( $local['title'] ?? '' ),
					(string) ( $local['merchant'] ?? '' ),
					! empty( $payload['use_source_url'] ) ? (string) ( $local['source_url'] ?? '' ) : '',
					! empty( $payload['use_web'] )
				);
			}
		}

		$reserved = Chidemoon_AI_Usage::reserve( (int) $new_job['id'], get_current_user_id(), $job_type );
		if ( is_wp_error( $reserved ) ) {
			Chidemoon_AI_Repository::mark_failed( (int) $new_job['id'], Chidemoon_AI_State_Machine::QUEUED, $reserved->get_error_code(), $reserved->get_error_message() );
			return $reserved;
		}

		Chidemoon_AI_Runner::enqueue( (int) $new_job['id'] );
		return new WP_REST_Response( array( 'job' => self::job_response( Chidemoon_AI_Repository::find( (int) $new_job['id'] ) ?: $new_job ) ), 202 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function assistant( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$data   = self::data( $request );
		$result = Chidemoon_AI_Assistant::answer( (string) ( $data['question'] ?? '' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * @return true|WP_Error
	 */
	public static function can_create_text_job( WP_REST_Request $request ): true|WP_Error {
		if ( ! current_user_can( Chidemoon_AI_Capabilities::GENERATE ) ) {
			return self::forbidden();
		}
		$data   = self::data( $request );
		$target = self::input_id( $data['target_post_id'] ?? null );
		$ids    = self::post_ids( $data['source_post_ids'] ?? array(), 0, 4 );
		if ( $target ) {
			$ids[] = $target;
		}
		return self::can_edit_posts( $ids, array( 'post', 'page', 'product' ) );
	}

	/**
	 * @return true|WP_Error
	 */
	public static function can_create_comparison_job( WP_REST_Request $request ): true|WP_Error {
		if ( ! current_user_can( Chidemoon_AI_Capabilities::GENERATE ) ) {
			return self::forbidden();
		}
		if ( ! function_exists( 'wc_get_product' ) ) {
			return self::error( 'chidemoon_ai_woocommerce_required', __( 'WooCommerce is required for product comparisons.', 'chidemoon-ai' ), 503 );
		}
		$data        = self::data( $request );
		$product_ids = self::post_ids( $data['product_ids'] ?? array(), 2, 4 );
		if ( count( $product_ids ) < 2 || count( $product_ids ) > 4 ) {
			return self::error( 'chidemoon_ai_comparison_products', __( 'A comparison needs between two and four distinct WooCommerce products.', 'chidemoon-ai' ), 400 );
		}
		foreach ( $product_ids as $product_id ) {
			if ( 'product' !== get_post_type( $product_id ) || ! wc_get_product( $product_id ) ) {
				return self::error( 'chidemoon_ai_product_invalid', __( 'A selected comparison item is not a WooCommerce product.', 'chidemoon-ai' ), 400 );
			}
		}
		$target = self::input_id( $data['target_post_id'] ?? null );
		return self::can_edit_posts( $target ? array_merge( $product_ids, array( $target ) ) : $product_ids, array( 'post', 'page', 'product' ) );
	}

	/**
	 * @return true|WP_Error
	 */
	public static function can_create_image_job( WP_REST_Request $request ): true|WP_Error {
		if ( ! current_user_can( Chidemoon_AI_Capabilities::GENERATE ) || ! current_user_can( 'upload_files' ) ) {
			return self::forbidden();
		}
		$data        = self::data( $request );
		$attachments = self::post_ids( $data['source_attachment_ids'] ?? array(), 0, 4 );
		foreach ( $attachments as $attachment_id ) {
			$valid = Chidemoon_AI_Media::validate_source_attachment( $attachment_id );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
		}
		$target = self::input_id( $data['target_post_id'] ?? null );
		return self::can_edit_posts( $target ? array( $target ) : array(), array( 'post', 'page', 'product' ) );
	}

	/**
	 * @return true|WP_Error
	 */
	public static function can_create_enrich_job( WP_REST_Request $request ): true|WP_Error {
		if ( ! current_user_can( Chidemoon_AI_Capabilities::GENERATE ) ) {
			return self::forbidden();
		}
		$data       = self::data( $request );
		$product_id = self::input_id( $data['product_id'] ?? ( $data['target_post_id'] ?? null ) );
		if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
			return self::error( 'chidemoon_ai_enrich_target', __( 'Choose a valid product.', 'chidemoon-ai' ), 400 );
		}

		return self::can_edit_posts( array( $product_id ), array( 'product' ) );
	}

	/**
	 * @return true|WP_Error
	 */
	public static function can_manage( WP_REST_Request $request ): true|WP_Error {
		unset( $request );
		if ( ! current_user_can( Chidemoon_AI_Capabilities::MANAGE ) ) {
			return self::forbidden();
		}

		return true;
	}

	/**
	 * @return true|WP_Error
	 */
	public static function can_retry_job( WP_REST_Request $request ): true|WP_Error {
		$job = Chidemoon_AI_Repository::find( absint( $request['id'] ) );
		if ( ! current_user_can( Chidemoon_AI_Capabilities::GENERATE ) || ( $job && Chidemoon_AI_Product_Cover::is_job( $job ) ) ) {
			return self::forbidden();
		}

		return self::can_view_job( $request );
	}

	/**
	 * @return true|WP_Error
	 */
	public static function can_view_job( WP_REST_Request $request ): true|WP_Error {
		$job = Chidemoon_AI_Repository::find( absint( $request['id'] ) );
		if ( ! $job ) {
			return self::error( 'chidemoon_ai_job_not_found', __( 'The AI job was not found.', 'chidemoon-ai' ), 404 );
		}
		if ( current_user_can( Chidemoon_AI_Capabilities::REVIEW ) && self::can_edit_job_target( $job ) ) {
			return true;
		}
		if ( current_user_can( Chidemoon_AI_Capabilities::GENERATE ) && (int) $job['requested_by'] === get_current_user_id() && self::can_edit_job_target( $job ) ) {
			return true;
		}

		return self::forbidden();
	}

	/**
	 * @return true|WP_Error
	 */
	public static function can_review_job( WP_REST_Request $request ): true|WP_Error {
		if ( ! current_user_can( Chidemoon_AI_Capabilities::REVIEW ) ) {
			return self::forbidden();
		}
		$job = Chidemoon_AI_Repository::find( absint( $request['id'] ) );
		if ( ! $job ) {
			return self::error( 'chidemoon_ai_job_not_found', __( 'The AI job was not found.', 'chidemoon-ai' ), 404 );
		}

		return ! Chidemoon_AI_Product_Cover::is_job( $job ) && self::can_edit_job_target( $job ) ? true : self::forbidden();
	}

	public static function queue_product_cover( WP_REST_Request $request, int $product_id, array $payload ): WP_REST_Response|WP_Error {
		$request->set_header( 'Idempotency-Key', 'product-cover-' . $product_id . '-' . wp_generate_uuid4() );
		return self::queue_job( $request, 'image', $product_id, array(), $payload );
	}

	/**
	 * @param array<string, mixed> $payload
	 * @param array<int, int> $evidence_post_ids
	 * @return WP_REST_Response|WP_Error
	 */
	private static function queue_job( WP_REST_Request $request, string $job_type, int $target_post_id, array $evidence_post_ids, array $payload ): WP_REST_Response|WP_Error {
		$provider = Chidemoon_AI_Provider_Factory::create();
		if ( is_wp_error( $provider ) ) {
			return $provider;
		}
		$moderation = Chidemoon_AI_Moderation::validate_configuration();
		if ( is_wp_error( $moderation ) ) {
			return $moderation;
		}

		$idempotency_key = self::idempotency_key( $request, $job_type );
		$existing        = Chidemoon_AI_Repository::find_by_idempotency_key( $idempotency_key );
		if ( $existing ) {
			return new WP_REST_Response( array( 'job' => self::job_response( $existing ), 'deduplicated' => true ), 200 );
		}

		$payload['target_post_id'] = $target_post_id;
		$payload['evidence_ids']   = array_values( array_unique( array_map( 'absint', $evidence_post_ids ) ) );
		$request_hash               = hash( 'sha256', wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		$initial_provenance = array( 'request_version' => '1', 'review_required' => true );
		if ( in_array( $job_type, array( 'image', 'look' ), true ) ) {
			$initial_provenance['rights_attestation'] = ! empty( $payload['rights_attestation'] );
		}
		if ( 'enrich' === $job_type ) {
			$initial_provenance['web_search'] = ! empty( $payload['use_web'] );
		}
		$job = Chidemoon_AI_Repository::create(
			array(
				'idempotency_key' => $idempotency_key,
				'job_type'        => $job_type,
				'target_post_id'  => $target_post_id,
				'requested_by'    => get_current_user_id(),
				'request_hash'    => $request_hash,
				'request_payload' => $payload,
				'provenance'      => $initial_provenance,
			)
		);
		if ( is_wp_error( $job ) ) {
			return $job;
		}

		// Enrichment and look jobs target products precisely because they are
		// old or incomplete, so the freshness gate would reject exactly the
		// products that need them. The recorded freshness_at still lets the
		// reviewer see the age of every source.
		$relax_freshness = in_array( $job_type, array( 'enrich', 'look' ), true );
		if ( in_array( $job_type, array( 'text', 'comparison', 'enrich', 'look' ), true ) ) {
			$captured = Chidemoon_AI_Evidence::capture_posts( (int) $job['id'], $evidence_post_ids, ! $relax_freshness );
			if ( is_wp_error( $captured ) ) {
				Chidemoon_AI_Repository::mark_failed( (int) $job['id'], Chidemoon_AI_State_Machine::QUEUED, $captured->get_error_code(), $captured->get_error_message() );
				return $captured;
			}
		}

		if ( 'enrich' === $job_type && class_exists( 'Chidemoon_AI_Web' ) && class_exists( 'Chidemoon_AI_Enrich' ) ) {
			$local = Chidemoon_AI_Enrich::local_context( $target_post_id );
			if ( ! is_wp_error( $local ) ) {
				Chidemoon_AI_Web::collect_for_product(
					(int) $job['id'],
					(string) ( $local['title'] ?? '' ),
					(string) ( $local['merchant'] ?? '' ),
					! empty( $payload['use_source_url'] ) ? (string) ( $local['source_url'] ?? '' ) : '',
					! empty( $payload['use_web'] )
				);
			}
		}

		$reserved = Chidemoon_AI_Usage::reserve( (int) $job['id'], get_current_user_id(), $job_type );
		if ( is_wp_error( $reserved ) ) {
			Chidemoon_AI_Repository::mark_failed( (int) $job['id'], Chidemoon_AI_State_Machine::QUEUED, $reserved->get_error_code(), $reserved->get_error_message() );
			return $reserved;
		}

		Chidemoon_AI_Runner::enqueue( (int) $job['id'] );
		return new WP_REST_Response( array( 'job' => self::job_response( Chidemoon_AI_Repository::find( (int) $job['id'] ) ?: $job ), 'deduplicated' => false ), 202 );
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	private static function reviewable_job( WP_REST_Request $request ): array|WP_Error {
		$job = Chidemoon_AI_Repository::find( absint( $request['id'] ) );
		return $job ?: self::error( 'chidemoon_ai_job_not_found', __( 'The AI job was not found.', 'chidemoon-ai' ), 404 );
	}

	/**
	 * @param array<string, mixed> $job
	 * @return array<string, mixed>
	 */
	private static function job_response( array $job ): array {
		$result = is_array( $job['result_payload'] ?? null ) ? $job['result_payload'] : array();
		$attachment_id = absint( $result['attachment_id'] ?? 0 );
		return array(
			'id'             => (int) $job['id'],
			'key'            => (string) $job['job_key'],
			'type'           => (string) $job['job_type'],
			'state'          => (string) $job['state'],
			'target_post_id' => absint( $job['target_post_id'] ?? 0 ),
			'created_at'     => (string) $job['created_at'],
			'updated_at'     => (string) $job['updated_at'],
			'result'         => $result,
			'attachment_url' => $attachment_id ? (string) wp_get_attachment_url( $attachment_id ) : '',
			'provenance'     => is_array( $job['provenance'] ?? null ) ? $job['provenance'] : array(),
			'error'          => ! empty( $job['error_code'] ) ? array( 'code' => (string) $job['error_code'], 'message' => (string) $job['error_message'] ) : null,
		);
	}

	/**
	 * @param array<string, mixed> $job
	 */
	private static function can_edit_job_target( array $job ): bool {
		$target = absint( $job['target_post_id'] ?? 0 );
		return ! $target || current_user_can( 'edit_post', $target );
	}

	/**
	 * @param array<int, int> $ids
	 * @param array<int, string> $allowed_types
	 * @return true|WP_Error
	 */
	private static function can_edit_posts( array $ids, array $allowed_types ): true|WP_Error {
		foreach ( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ) as $post_id ) {
			if ( ! in_array( get_post_type( $post_id ), $allowed_types, true ) || ! current_user_can( 'edit_post', $post_id ) ) {
				return self::forbidden();
			}
		}

		return true;
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function data( WP_REST_Request $request ): array {
		$data = $request->get_json_params();
		return is_array( $data ) ? $data : $request->get_params();
	}

	/**
	 * @param mixed $value
	 * @return array<int, int>
	 */
	private static function post_ids( $value, int $min, int $max ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) );
		return count( $ids ) < $min || count( $ids ) > $max ? array() : $ids;
	}

	/**
	 * Reject malformed or duplicate object IDs instead of silently dropping
	 * them, because a partial evidence selection changes the prompt boundary.
	 *
	 * @param mixed $value
	 */
	private static function valid_id_list( $value, int $min, int $max ): bool {
		if ( ! is_array( $value ) || count( $value ) < $min || count( $value ) > $max ) {
			return false;
		}
		$ids = array();
		foreach ( $value as $raw_id ) {
			if ( ! is_scalar( $raw_id ) || ! preg_match( '/^[1-9][0-9]*$/', (string) $raw_id ) ) {
				return false;
			}
			$ids[] = (int) $raw_id;
		}

		return count( array_unique( $ids ) ) === count( $ids );
	}

	/**
	 * @param mixed $value
	 */
	private static function valid_optional_id( $value ): bool {
		return null === $value || '' === $value || 0 === $value || '0' === $value || ( is_scalar( $value ) && 1 === preg_match( '/^[1-9][0-9]*$/', (string) $value ) );
	}

	/**
	 * @param mixed $value
	 */
	private static function input_id( $value ): int {
		return is_scalar( $value ) && 1 === preg_match( '/^[1-9][0-9]*$/', (string) $value ) ? (int) $value : 0;
	}

	/**
	 * @param mixed $value
	 */
	private static function rights_attested( $value ): bool {
		return true === $value || 1 === $value || '1' === $value || ( is_scalar( $value ) && 'true' === strtolower( (string) $value ) );
	}

	private static function idempotency_key( WP_REST_Request $request, string $job_type ): string {
		$data = self::data( $request );
		$key  = (string) ( $request->get_header( 'Idempotency-Key' ) ?: ( $data['idempotency_key'] ?? '' ) );
		$key  = preg_replace( '/[^A-Za-z0-9._:-]/', '', $key ) ?? '';
		if ( '' === $key ) {
			$key = wp_generate_uuid4();
		}

		return substr( get_current_user_id() . ':' . $job_type . ':' . $key, 0, 191 );
	}

	private static function bounded_text( string $value, int $limit ): string {
		$value = trim( wp_strip_all_tags( $value ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $limit ) : substr( $value, 0, $limit );
	}

	private static function error( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	private static function forbidden(): WP_Error {
		return self::error( 'chidemoon_ai_forbidden', __( 'You do not have permission to perform this AI action.', 'chidemoon-ai' ), 403 );
	}
}
