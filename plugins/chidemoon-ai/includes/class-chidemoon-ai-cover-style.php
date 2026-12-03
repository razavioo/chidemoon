<?php
/** Shared catalog cover prompt and image checks for the panel and batch CLI. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Chidemoon_AI_Cover_Style {
	public const VERSION = 'ivory-studio-v2';
	public const TEMPLATE = 'Precisely retouch the product photograph for «{product}». Use the first selected view as the base and any additional photographs only as references for the same model and colorway. Preserve the actual product’s silhouette, pose, proportions, material, color, surface texture, markings, patterns, and exact number of pieces. Keep original product pixels wherever possible and never redraw a print or invent a hidden detail. Remove unrelated props and the original background. Place the whole product within generous margins at 72–80% scale on a continuous, opaque matte warm-ivory studio backdrop and floor (#EFE9DE), with soft neutral daylight from the left and a subtle contact shadow. Output one square catalog photograph without added logos, text, watermarks or borders.';
	public const REVIEW = 'Compare candidate image 1 with the real product in the remaining photos. Return products_match=true only if the whole same model or set and colorway are visible on an ivory background, with exact parts, proportions, material, marks and print preserved. Reject invented details, clipped products, distracting props, added text or logo, or ambiguous identity. Report any specific mismatch in a short Persian excerpt.';

	public static function prompt( string $name ): string {
		return str_replace( '{product}', mb_substr( wp_strip_all_tags( $name ), 0, 230 ), self::TEMPLATE );
	}

	public static function normalize( array $asset ): array|WP_Error {
		$bytes = base64_decode( (string) ( $asset['b64_json'] ?? '' ), true );
		$info = $bytes && strlen( $bytes ) <= Chidemoon_AI_Media::MAX_BYTES ? @getimagesizefromstring( $bytes ) : false;
		if ( ! $info || $info[0] !== $info[1] || $info[0] < 768 || $info[0] > 4096 || ! in_array( $info['mime'], Chidemoon_AI_Media::ALLOWED_MIME_TYPES, true ) ) {
			return new WP_Error( 'chidemoon_cover_image_invalid', 'خروجی باید یک تصویر مربعی سالم باشد. دوباره تلاش کنید.' );
		}
		if ( ! function_exists( 'imagewebp' ) ) {
			return $asset;
		}
		$image = @imagecreatefromstring( $bytes );
		if ( ! $image ) {
			return new WP_Error( 'chidemoon_cover_image_invalid', 'فایل خروجی باز نشد. دوباره تلاش کنید.' );
		}
		$canvas = imagecreatetruecolor( $info[0], $info[1] );
		imagefill( $canvas, 0, 0, imagecolorallocate( $canvas, 239, 233, 222 ) );
		imagecopy( $canvas, $image, 0, 0, 0, 0, $info[0], $info[1] );
		ob_start();
		$saved = imagewebp( $canvas, null, 89 );
		$webp = ob_get_clean();
		if ( ! $saved || ! $webp ) {
			return new WP_Error( 'chidemoon_cover_image_invalid', 'ذخیرهٔ فایل خروجی ناموفق بود. دوباره تلاش کنید.' );
		}
		$asset['b64_json'] = base64_encode( $webp );
		return $asset;
	}
}
