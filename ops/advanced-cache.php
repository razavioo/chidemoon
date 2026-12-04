<?php
/** Cache public HTML before WordPress connects to the database. */

if ( ! defined( 'ABSPATH' ) || PHP_SAPI === 'cli' || getenv( 'CHIDEMOON_PAGE_CACHE' ) === '0' ) {
	return;
}

( static function (): void {
	$host = strtolower( $_SERVER['HTTP_HOST'] ?? '' );
	$path = $_SERVER['REQUEST_URI'] ?? '';
	if (
		( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'GET'
		|| ! in_array( $host, array( 'chidemoon.com', 'www.chidemoon.com' ), true )
		|| ! preg_match( '~^/(?:|(?:shop|shop-the-look|guides|comparisons|categories)/|(?:product|product-category)/[^?#]+/)$~D', $path )
		|| ( $_SERVER['QUERY_STRING'] ?? '' ) !== ''
		|| ! empty( $_COOKIE )
		|| ! empty( $_SERVER['HTTP_COOKIE'] )
		|| ( $_SERVER['HTTP_AUTHORIZATION'] ?? '' ) !== ''
		|| ( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '' ) !== ''
		|| isset( $_SERVER['PHP_AUTH_USER'] )
		|| ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE )
	) {
		return;
	}

	$directory = WP_CONTENT_DIR . '/cache/chidemoon-public';
	if ( ! is_dir( $directory ) && ! @mkdir( $directory, 0755, true ) && ! is_dir( $directory ) ) {
		header( 'X-Chidemoon-Cache: BYPASS' );
		return;
	}

	$generation_file = $directory . '/generation';
	$generation      = @file_get_contents( $generation_file );
	$scheme          = empty( $_SERVER['HTTPS'] ) || $_SERVER['HTTPS'] === 'off' ? 'http' : 'https';
	$cache_file      = $directory . '/' . hash( 'sha256', filemtime( __FILE__ ) . "|$generation|$scheme|$host|$path" ) . '.html';
	$modified        = @filemtime( $cache_file );
	if ( $modified !== false && $modified > time() - 300 ) {
		$cached_page = @fopen( $cache_file, 'rb' );
		if ( $cached_page !== false ) {
			header( 'Content-Type: text/html; charset=UTF-8' );
			header( 'X-Chidemoon-Cache: HIT' );
			header( 'Cache-Control: no-cache, must-revalidate' );
			fpassthru( $cached_page );
			fclose( $cached_page );
			exit;
		}
	}

	header( 'X-Chidemoon-Cache: MISS' );
	ob_start( static function ( string $html, int $phase ) use ( $cache_file, $generation_file, $generation ): string {
		if (
			! ( $phase & PHP_OUTPUT_HANDLER_FINAL )
			|| ( $phase & PHP_OUTPUT_HANDLER_CLEAN )
			|| http_response_code() !== 200
			|| strlen( $html ) < 500
			|| ! preg_match( '~^\s*<!doctype\s+html\b~i', $html )
			|| ! str_contains( $html, '</html>' )
			|| ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE )
		) {
			return $html;
		}

		foreach ( headers_list() as $header ) {
			if ( preg_match( '~^(?:Set-Cookie|Location):|^Cache-Control:.*\b(?:private|no-store)\b~i', $header ) ) {
				return $html;
			}
			if ( stripos( $header, 'Content-Type:' ) === 0 && ! preg_match( '~^Content-Type:\s*text/html\b~i', $header ) ) {
				return $html;
			}
			if ( stripos( $header, 'Vary:' ) === 0 && ! preg_match( '~^Vary:\s*Accept-Encoding\s*$~i', $header ) ) {
				return $html;
			}
		}

		if ( @file_get_contents( $generation_file ) !== $generation ) {
			return $html;
		}

		$temp_file = $cache_file . '.' . bin2hex( random_bytes( 5 ) ) . '.tmp';
		if ( @file_put_contents( $temp_file, $html ) !== strlen( $html ) || ! @rename( $temp_file, $cache_file ) ) {
			@unlink( $temp_file );
		}
		return $html;
	} );
} )();
