<?php
/**
 * Plugin Name: Chidemoon Admin Font
 * Description: Uses Peyda for the WordPress administration interface.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_enqueue_scripts', static function (): void {
	$font_directory = 'chidemoon-core/assets/fonts/peyda/';
	$css = '';

	foreach ( array( 400 => 'Regular', 500 => 'Medium', 600 => 'SemiBold', 700 => 'Bold' ) as $weight => $name ) {
		$url = wp_json_encode( esc_url_raw( plugins_url( $font_directory . "PeydaWebFaNum-{$name}.woff2" ) ) );
		$css .= <<<CSS
		@font-face {
			font-family: "Chidemoon Admin Peyda";
			font-style: normal;
			font-weight: {$weight};
			font-display: swap;
			src: url({$url}) format("woff2");
		}

		CSS;
	}

	$css .= <<<'CSS'
	body.wp-admin {
		--chidemoon-admin-font: "Chidemoon Admin Peyda", Tahoma, Arial, sans-serif;
		font-family: var(--chidemoon-admin-font);
	}

	body.wp-admin .wrap :is(h1, h2, h3, h4, h5, h6),
	body.wp-admin .wrap :is(button, input, select, textarea):not(.code, .code *, .wp-editor-area),
	body.wp-admin .wp-core-ui .button,
	body.wp-admin #wpadminbar :is(.ab-item, .display-name, .username),
	body.wp-admin .select2-container .select2-selection {
		font-family: var(--chidemoon-admin-font);
	}
	CSS;

	wp_register_style( 'chidemoon-admin-font', false, array( 'common' ) );
	wp_enqueue_style( 'chidemoon-admin-font' );
	wp_add_inline_style( 'chidemoon-admin-font', $css );
}, 100 );
