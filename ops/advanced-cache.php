<?php
/** Cache public HTML before WordPress connects to the database. */

if ( ! defined( 'ABSPATH' ) || PHP_SAPI === 'cli' || getenv( 'CHIDEMOON_PAGE_CACHE' ) === '0' ) {
	return;
}

( static function (): void {
	$host = strtolower( $_SERVER['HTTP_HOST'] ?? '' );
	$path = $_SERVER['REQUEST_URI'] ?? '';
	$local_test = defined( 'WP_ENVIRONMENT_TYPE' ) && WP_ENVIRONMENT_TYPE === 'local'
		&& $host === 'localhost:18098' && ( $_SERVER['HTTP_X_CHIDEMOON_CACHE_TEST'] ?? '' ) === '1';
	if (
		( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'GET'
		|| ( ! $local_test && ! in_array( $host, array( 'chidemoon.com', 'www.chidemoon.com' ), true ) )
		|| ! preg_match( '~^/(?:|(?:shop|shop-the-look|guides|comparisons|categories)/|shop-the-look/(?:room|styles)/|shopthelook/(?:room|style)/[a-z0-9-]+/|looks/[^/?#]+/|(?:product|product-category)/[^?#]+/)$~D', $path )
		|| ( $_SERVER['QUERY_STRING'] ?? '' ) !== ''
		|| ( $_SERVER['HTTP_AUTHORIZATION'] ?? '' ) !== ''
		|| ( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '' ) !== ''
		|| isset( $_SERVER['PHP_AUTH_USER'] )
		|| ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE )
	) {
		return;
	}

	// Sourcebuster stores attribution in the browser independently of public HTML.
	$attribution_cookies = array(
		'sbjs_current', 'sbjs_current_add', 'sbjs_first', 'sbjs_first_add',
		'sbjs_session', 'sbjs_udata', 'sbjs_migrations', 'sbjs_promo',
	);
	if ( array_diff( array_keys( $_COOKIE ), $attribution_cookies ) ) {
		return;
	}
	$cookie_header = $_SERVER['HTTP_COOKIE'] ?? '';
	if ( $cookie_header !== '' ) {
		foreach ( explode( ';', $cookie_header ) as $cookie ) {
			$pair = explode( '=', ltrim( $cookie ), 2 );
			if ( count( $pair ) !== 2 || ! in_array( $pair[0], $attribution_cookies, true ) ) {
				return;
			}
		}
	}

	$directory = WP_CONTENT_DIR . '/cache/chidemoon-public';
	if ( ! is_dir( $directory ) && ! @mkdir( $directory, 0755, true ) && ! is_dir( $directory ) ) {
		header( 'X-Chidemoon-Cache: BYPASS' );
		return;
	}

	$generation_file = $directory . '/generation';
	$generation      = @file_get_contents( $generation_file );
	// Browsers and crawlers may use different hex case for the same UTF-8 slug.
	$path = preg_replace_callback( '/%[0-9a-f]{2}/i', static fn( $m ) => strtoupper( $m[0] ), $path );
	$scheme          = empty( $_SERVER['HTTPS'] ) || $_SERVER['HTTPS'] === 'off' ? 'http' : 'https';
	$cache_file      = $directory . '/' . hash( 'sha256', '2|' . filemtime( __FILE__ ) . "|$generation|$scheme|$host|$path" ) . '.html';
	$modified        = @filemtime( $cache_file );
	// Refresh on the scheduled pass before expiry. Concurrent visitors can
	// still use the valid file. Never extend its life or reuse a prior generation.
	$refresh = $modified !== false && $modified <= time() - 180 && $modified > time() - 300
		&& ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) === 'Chidemoon-Warm/1.0'
		&& in_array( $path, array( '/', '/shop/', '/shop-the-look/', '/shop-the-look/room/', '/shop-the-look/styles/' ), true );
	if ( $modified !== false && $modified > time() - 300 && ! $refresh ) {
		$cached_page = @fopen( $cache_file, 'rb' );
		if ( $cached_page !== false ) {
			$robots_headers = json_decode( (string) fgets( $cached_page ), true );
			if ( is_array( $robots_headers ) ) {
				foreach ( $robots_headers as $robots_header ) {
					header( $robots_header, false );
				}
				header( 'Content-Type: text/html; charset=UTF-8' );
				header( 'X-Chidemoon-Cache: HIT' );
				header( 'Cache-Control: no-cache, must-revalidate' );
				fpassthru( $cached_page );
				fclose( $cached_page );
				exit;
			}
			fclose( $cached_page );
		}
	}

	header( 'X-Chidemoon-Cache: MISS' );
	header( 'Cache-Control: no-cache, must-revalidate' );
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

		$robots_headers = array();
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
			if ( stripos( $header, 'X-Robots-Tag:' ) === 0 ) {
				$robots_headers[] = $header;
			}
		}

		if ( @file_get_contents( $generation_file ) !== $generation ) {
			return $html;
		}

		$entry = json_encode( $robots_headers, JSON_INVALID_UTF8_SUBSTITUTE ) . "\n" . $html;
		$temp_file = $cache_file . '.' . bin2hex( random_bytes( 5 ) ) . '.tmp';
		if ( @file_put_contents( $temp_file, $entry ) !== strlen( $entry ) || ! @rename( $temp_file, $cache_file ) ) {
			@unlink( $temp_file );
		}
		return $html;
	} );
} )();
