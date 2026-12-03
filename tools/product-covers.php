<?php
/**
 * WordPress CLI operations for Chidemoon's ivory product covers.
 * Run with wp eval-file, or with PHP in the WordPress container as www-data.
 */
if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}
if ( ! defined( 'ABSPATH' ) ) {
	require '/var/www/html/wp-load.php';
}

final class Chidemoon_Product_Covers {
	private const META = '_chidemoon_ivory_product_cover';
	private const OWNER = '_chidemoon_product_cover_owner';
	private const STYLE = Chidemoon_AI_Cover_Style::VERSION;

	public static function run( array $args ): array {
		$command = $args[0] ?? '';
		if ( 'list' === $command ) {
			return self::products( (int) ( $args[1] ?? 0 ), (int) ( $args[2] ?? 40 ) );
		}
		$id = filter_var( $args[1] ?? '', FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		if ( false === $id || ! in_array( $command, array( 'inspect', 'import', 'generate', 'repair', 'recover', 'matte', 'reframe', 'review', 'publish', 'restore' ), true ) ) {
			throw new RuntimeException( 'usage: list [after] [limit] | inspect ID | import ID FILE | generate ID | repair ID FEEDBACK | recover ID FEEDBACK | matte ID | reframe ID | review ID [ATTACHMENT] | publish ID [ATTACHMENT] | restore ID' );
		}

		global $wpdb;
		$lock = 'chidemoon-cover-' . md5( DB_NAME . ':' . $wpdb->prefix . ':' . $id );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return array( 'product' => $id, 'status' => 'busy' );
		}
		try {
			$product = wc_get_product( $id );
			if ( ! $product || 'publish' !== $product->get_status() || $product->is_type( 'variation' ) ) {
				throw new RuntimeException( 'published_product_required' );
			}
			$state = (array) get_post_meta( $id, self::META, true );
			$gallery = array_map( 'intval', $product->get_gallery_image_ids( 'edit' ) );
			$featured = (int) $product->get_image_id( 'edit' );
			$attachment = (int) ( $state['attachment'] ?? 0 );
			$applied = $attachment > 0 && $attachment === $featured;

			if ( 'inspect' === $command ) {
				return array(
					'product' => $id, 'name' => $product->get_name(), 'url' => $product->get_permalink(),
					'featured' => $featured, 'gallery' => $gallery, 'state' => $state,
					'cover_url' => $attachment ? wp_get_attachment_url( $attachment ) : null,
				);
			}
			if ( 'restore' === $command ) {
				if ( $applied ) {
					$product->set_gallery_image_ids( $state['gallery'] );
					$product->set_image_id( $state['featured'] );
					$product->save();
				}
				return array( 'product' => $id, 'status' => $applied ? 'restored' : 'unchanged' );
			}
			if ( $applied && ! is_wp_error( Chidemoon_AI_Media::look_reference( $attachment ) ) ) {
				return array( 'product' => $id, 'attachment' => $attachment, 'status' => 'published' );
			}
			if ( $applied ) {
				$product->set_gallery_image_ids( $state['gallery'] );
				$product->set_image_id( $state['featured'] );
				$product->save();
				$featured = $state['featured'];
				$gallery = $state['gallery'];
			}

			$originals = array_values( array_unique( array_filter( array_merge( array( $featured ), $gallery ) ) ) );
			$references = self::references( $originals );
			$valid_candidate = $attachment > 0 && self::STYLE === ( $state['style'] ?? null )
				&& $featured === ( $state['featured'] ?? null ) && $gallery === ( $state['gallery'] ?? null )
				&& $id === (int) get_post_meta( $attachment, self::OWNER, true )
				&& ! is_wp_error( Chidemoon_AI_Media::look_reference( $attachment ) );

			if ( 'publish' === $command || 'review' === $command ) {
				if ( ! $valid_candidate || ( isset( $args[2] ) && (int) $args[2] !== $attachment ) ) {
					throw new RuntimeException( 'candidate_missing_or_product_images_changed' );
				}
				if ( 'review' === $command ) {
					$references = $state['references'] ?? $references;
					if ( ! empty( $state['gallery_recovery'] ) ) {
						$references = array_values( array_unique( array_merge( self::references( $originals ), $references ) ) );
					}
					return self::review( $product, $attachment, $references );
				}
				return self::publish( $product, $attachment, $originals );
			}
			$reuse = match ( $command ) {
				'repair' => ! empty( $state['repaired'] ),
				'recover' => ! empty( $state['gallery_recovery'] ),
				'matte' => ! empty( $state['matted'] ),
				'reframe' => ! empty( $state['reframed'] ),
				default => true,
			};
			if ( $valid_candidate && $reuse ) {
				return array( 'product' => $id, 'attachment' => $attachment, 'status' => 'ready', 'url' => wp_get_attachment_url( $attachment ) );
			}
			if ( ! $references ) {
				return array( 'product' => $id, 'status' => 'no_usable_source' );
			}
			if ( 'reframe' === $command ) {
				if ( preg_match( '/فرش|پادری|قالی|گلیم/u', $product->get_name() ) ) {
					$sources = array_unique( array_merge( $valid_candidate ? ( $state['references'] ?? array() ) : array(), $originals ) );
					foreach ( $sources as $source ) {
						if ( ! in_array( $source, $originals, true ) || is_wp_error( Chidemoon_AI_Media::look_reference( $source ) ) ) {
							continue;
						}
						$bytes = self::flat_photo( $source );
						if ( null !== $bytes ) {
							return self::prepare( $command, $product, $featured, $gallery, array( $source ), '', $bytes );
						}
					}
				}
				return array( 'product' => $id, 'status' => 'no_flat_photo' );
			}
			if ( 'matte' === $command ) {
				if ( ! $valid_candidate ) {
					throw new RuntimeException( 'candidate_missing_or_product_images_changed' );
				}
				return self::prepare( $command, $product, $featured, $gallery, $state['references'] ?? $references, get_attached_file( $attachment ) );
			}
			if ( 'repair' === $command || 'recover' === $command ) {
				$references = self::repair_references( $product, $originals, 'recover' === $command );
				if ( ! $references ) {
					return array( 'product' => $id, 'status' => 'source_incomplete' );
				}
			}
			return self::prepare( $command, $product, $featured, $gallery, $references, $args[2] ?? '' );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private static function products( int $after, int $limit ): array {
		global $wpdb;
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' AND ID > %d ORDER BY ID LIMIT %d",
				max( 0, $after ),
				max( 1, min( 200, $limit ) )
			)
		);
		return array( 'products' => array_map( 'intval', $ids ) );
	}

	private static function references( array $originals ): array {
		foreach ( $originals as $attachment ) {
			if ( ! is_wp_error( Chidemoon_AI_Media::look_reference( $attachment ) ) ) {
				// The catalog may mix variants and diagrams in the gallery.
				// Use the original hero when possible, else the first valid gallery photo.
				return array( $attachment );
			}
		}
		return array();
	}

	private static function repair_references( WC_Product $product, array $originals, bool $multiple ): array {
		$options = array();
		foreach ( $originals as $attachment ) {
			if ( ! is_wp_error( Chidemoon_AI_Media::look_reference( $attachment ) ) ) {
				$options[] = $attachment;
				if ( count( $options ) >= ( $multiple ? 12 : 7 ) ) {
					break;
				}
			}
		}
		$provider = self::require_success( Chidemoon_AI_Provider_Factory::create() );
		$brief = $multiple
			? 'All images are real seller photos numbered from 1. Identify the exact model and colorway sold using the name and first photo. Choose up to three photographs of that same variant which together document a complete front or three-quarter view. List the best base photo first, then only genuinely useful supporting detail or alternate views. Flat printed designs must be fully documented. A typical photographic occlusion inside the silhouette is acceptable; never infer missing defining geometry, pattern, lettering or quantity. One sufficient photograph is enough. Never combine colorways, options, or additional pieces from other variants. If the view cannot be produced faithfully, select 0. Return only comma-separated 1-based indices or 0 in JSON title. Briefly explain in excerpt.'
			: 'All images are original supplier photos numbered from 1. Select the cleanest single photograph of the complete named product or set with its whole outline visible. Keep the same variant and color as the first photo. Prefer a direct view of the entire design for rugs and prints. In JSON title return only its index or 0 if all photos are incomplete, ambiguous or of a different variant. Explain in excerpt.';
		$selection = self::require_success( $provider->analyze_image( $options, array( array( 'id' => $product->get_id(), 'name' => $product->get_name() ) ), $brief ) );
		$indices = trim( (string) ( $selection['title'] ?? '' ) );
		if ( '0' === $indices ) {
			return array();
		}
		if ( ! preg_match( '/^[1-9][0-9]*(?:\s*[,،]\s*[1-9][0-9]*){0,2}$/uD', $indices ) ) {
			throw new RuntimeException( 'source_selection_invalid' );
		}
		$chosen = array();
		foreach ( preg_split( '/\s*[,،]\s*/u', $indices ) as $index ) {
			if ( ! isset( $options[ (int) $index - 1 ] ) ) {
				throw new RuntimeException( 'source_selection_invalid' );
			}
			$chosen[] = $options[ (int) $index - 1 ];
		}
		return array_values( array_unique( $multiple ? $chosen : array_slice( $chosen, 0, 1 ) ) );
	}

	/** Reframe a rectangular seller photograph on its original axes, preserving the printed design. */
	private static function flat_photo( int $source ): ?string {
		$photo = new Imagick( get_attached_file( $source ) );
		if ( $photo->getNumberImages() !== 1 ) {
			return null;
		}
		$photo->setImagePage( 0, 0, 0, 0 );
		$width = $photo->getImageWidth();
		$height = $photo->getImageHeight();
		$background = $photo->getImagePixelColor( 0, 0 )->getColor();
		$rgb = array( $background['r'], $background['g'], $background['b'] );
		if ( min( $rgb ) < 210 || max( $rgb ) - min( $rgb ) > 15 ) {
			return null;
		}
		$quantum = Imagick::getQuantumRange()['quantumRangeLong'];
		$photo->trimImage( 0.045 * $quantum );
		$page = $photo->getImagePage();
		$w = $photo->getImageWidth();
		$h = $photo->getImageHeight();
		$side_margin = min( $page['x'], $width - $page['x'] - $w ) / $width;
		$end_margin = min( $page['y'], $height - $page['y'] - $h ) / $height;
		if ( max( $side_margin, $end_margin ) < 0.035 || min( $w, $h ) < 240 ) {
			return null;
		}
		// All four inner corners must contain the subject. Reject angled, folded or irregular outlines.
		foreach ( array( 0.03, 0.97 ) as $x ) {
			foreach ( array( 0.03, 0.97 ) as $y ) {
				$color = $photo->getImagePixelColor( (int) ( $x * $w ), (int) ( $y * $h ) )->getColor();
				if ( max( abs( $color['r'] - $rgb[0] ), abs( $color['g'] - $rgb[1] ), abs( $color['b'] - $rgb[2] ) ) < 10 ) {
					return null;
				}
			}
		}
		$photo->setImagePage( 0, 0, 0, 0 );
		$photo->thumbnailImage( 800, 800, true );
		$canvas = new Imagick();
		$canvas->newImage( 1024, 1024, new ImagickPixel( '#efe9de' ), 'png' );
		$canvas->compositeImage( $photo, Imagick::COMPOSITE_OVER, intdiv( 1024 - $photo->getImageWidth(), 2 ), intdiv( 1024 - $photo->getImageHeight(), 2 ) );
		return $canvas->getImageBlob();
	}

	private static function prepare( string $command, WC_Product $product, int $featured, array $gallery, array $references, string $file, ?string $bytes = null ): array {
		$id = $product->get_id();
		if ( 'import' === $command || 'matte' === $command ) {
			$size = is_file( $file ) && is_readable( $file ) ? filesize( $file ) : false;
			if ( ! $size || $size > Chidemoon_AI_Media::MAX_BYTES ) {
				throw new RuntimeException( 'invalid_cover_file' );
			}
			$bytes = file_get_contents( $file );
		} elseif ( null === $bytes ) {
			$name = mb_substr( wp_strip_all_tags( $product->get_name() ), 0, 230 );
			$job = array( 'request_payload' => array(
				'mode' => 'background',
				'source_attachment_ids' => $references,
				'prompt' => Chidemoon_AI_Cover_Style::prompt( $name ),
			) );
			if ( 'repair' === $command ) {
				$detail = mb_substr( trim( wp_strip_all_tags( $file ) ), 0, 300 );
				$job['request_payload']['prompt'] .= " Repair the previous attempt. QA finding: «{$detail}». Leave a generous margin on all four sides. Copy printed graphics, text, patterns and numeric markings pixel faithfully from the reference; do not redraw or fill in missing product details.";
			}
			if ( 'recover' === $command ) {
				$detail = mb_substr( trim( wp_strip_all_tags( $file ) ), 0, 300 );
				$job['request_payload']['prompt'] .= " Correct this earlier review finding «{$detail}».";
			}
			self::require_success( Chidemoon_AI_Moderation::review_input( $job ) );
			$provider = self::require_success( Chidemoon_AI_Provider_Factory::create() );
			$asset = self::require_success( $provider->generate_image( $job ) );
			$bytes = base64_decode( $asset['b64_json'] ?? '', true );
		}
		$info = $bytes ? @getimagesizefromstring( $bytes ) : false;
		if ( ! $info || $info[0] < 768 || $info[0] !== $info[1] || ! in_array( $info['mime'], Chidemoon_AI_Media::ALLOWED_MIME_TYPES, true ) ) {
			throw new RuntimeException( 'square_raster_cover_required' );
		}
		if ( strlen( $bytes ) > Chidemoon_AI_Media::MAX_BYTES ) {
			throw new RuntimeException( 'cover_file_too_large' );
		}
		$matted = false;
		$encoded = self::webp( $bytes, $info['mime'], $matted );
		if ( 'matte' === $command && ! $matted ) {
			return array( 'product' => $id, 'status' => 'no_matte_needed' );
		}
		$asset = array( 'b64_json' => base64_encode( $encoded ) );
		self::require_success( Chidemoon_AI_Moderation::review_image_output( $asset ) );
		$attachment = self::require_success( Chidemoon_AI_Media::persist_generated_image( $asset, 0, get_current_user_id() ) );
		wp_update_post( array( 'ID' => $attachment, 'post_parent' => $id, 'post_title' => $product->get_name() ) );
		update_post_meta( $attachment, '_wp_attachment_image_alt', wp_slash( wp_strip_all_tags( $product->get_name() ) ) );
		update_post_meta( $attachment, self::OWNER, $id );
		update_post_meta( $id, self::META, array(
			'style' => self::STYLE, 'attachment' => $attachment, 'featured' => $featured, 'gallery' => $gallery,
			'references' => $references, 'repaired' => 'repair' === $command, 'gallery_recovery' => in_array( $command, array( 'recover', 'matte', 'reframe' ), true ),
			'matted' => $matted,
			'reframed' => 'reframe' === $command,
		) );
		return array( 'product' => $id, 'attachment' => $attachment, 'status' => 'ready', 'url' => wp_get_attachment_url( $attachment ) );
	}

	private static function webp( string $bytes, string $mime, bool &$matted ): string {
		if ( ! function_exists( 'imagewebp' ) ) {
			return $bytes;
		}
		$image = @imagecreatefromstring( $bytes );
		if ( ! $image ) {
			throw new RuntimeException( 'cover_image_decode_failed' );
		}
		$width = imagesx( $image );
		$height = imagesy( $image );
		foreach ( array( array( 0, 0 ), array( $width - 1, 0 ), array( 0, $height - 1 ), array( $width - 1, $height - 1 ) ) as list( $x, $y ) ) {
			$color = imagecolorsforindex( $image, imagecolorat( $image, $x, $y ) );
			if ( $color['alpha'] > 0 ) {
				$matte = imagecreatetruecolor( $width, $height );
				imagefill( $matte, 0, 0, imagecolorallocate( $matte, 239, 233, 222 ) );
				imagecopy( $matte, $image, 0, 0, 0, 0, $width, $height );
				$image = $matte;
				$matted = true;
				break;
			}
		}
		if ( ! $matted && 'image/webp' === $mime ) {
			return $bytes;
		}
		imagesavealpha( $image, ! $matted );
		ob_start();
		$converted = imagewebp( $image, null, 89 );
		$output = ob_get_clean();
		$info = $output ? @getimagesizefromstring( $output ) : false;
		if ( $converted && $info && 'image/webp' === $info['mime'] ) {
			return $output;
		}
		if ( $matted ) {
			throw new RuntimeException( 'cover_matte_encode_failed' );
		}
		return $bytes;
	}

	private static function review( WC_Product $product, int $attachment, array $references ): array {
		$id = $product->get_id();
		$provider = self::require_success( Chidemoon_AI_Provider_Factory::create() );
		$result = self::require_success( $provider->analyze_image(
			array_merge( array( $attachment ), $references ),
			array( array( 'id' => $id, 'name' => $product->get_name() ) ),
			Chidemoon_AI_Cover_Style::REVIEW
		) );
		return array( 'product' => $id, 'status' => true === ( $result['products_match'] ?? null ) ? 'matched' : 'needs_review', 'details' => $result['excerpt'] ?? '' );
	}

	private static function publish( WC_Product $product, int $attachment, array $originals ): array {
		$id = $product->get_id();
		$product->set_gallery_image_ids( $originals );
		$product->set_image_id( $attachment );
		$product->save();
		update_post_meta( $attachment, '_chidemoon_ai_review_state', Chidemoon_AI_State_Machine::APPROVED );
		$saved = wc_get_product( $id );
		if ( $attachment !== (int) $saved->get_image_id( 'edit' ) || $originals !== array_map( 'intval', $saved->get_gallery_image_ids( 'edit' ) ) ) {
			throw new RuntimeException( 'product_media_save_not_verified' );
		}
		return array( 'product' => $id, 'attachment' => $attachment, 'status' => 'published', 'url' => wp_get_attachment_url( $attachment ) );
	}

	private static function require_success( mixed $result ): mixed {
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			$http = is_array( $data ) ? ( $data['provider_status'] ?? $data['status'] ?? null ) : null;
			throw new RuntimeException( $result->get_error_code() . ( is_numeric( $http ) ? ' (' . $http . ')' : '' ) );
		}
		return $result;
	}
}

try {
	$result = Chidemoon_Product_Covers::run( $args ?? array_slice( $argv, 1 ) );
	echo wp_json_encode( $result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . PHP_EOL;
} catch ( Throwable $error ) {
	fwrite( STDERR, $error->getMessage() . PHP_EOL );
	exit( 1 );
}
