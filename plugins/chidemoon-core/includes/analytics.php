<?php
defined( 'ABSPATH' ) || exit;

add_action( 'admin_init', static function () {
	foreach ( array(
		'chidemoon_ga4'     => array( 'GA4 Measurement ID', '/^G-[A-Z0-9]+$/D' ),
		'chidemoon_clarity' => array( 'Microsoft Clarity Project ID', '/^[a-z0-9]+$/D' ),
	) as $key => list( $label, $pattern ) ) {
		register_setting( 'general', $key, array(
			'sanitize_callback' => static function ( $value ) use ( $key, $label, $pattern ) {
				$value = is_string( $value ) ? trim( $value ) : '';
				if ( '' === $value || preg_match( $pattern, $value ) ) {
					return $value;
				}
				add_settings_error( $key, 'invalid_id', $label . ' نامعتبر است.' );
				return get_option( $key, '' );
			},
		) );
		add_settings_field( $key, $label, static function () use ( $key ) {
			printf( '<input dir="ltr" name="%1$s" id="%1$s" value="%2$s">', esc_attr( $key ), esc_attr( get_option( $key, '' ) ) );
		}, 'general', 'default', array( 'label_for' => $key ) );
	}
} );

add_action( 'wp_footer', static function () {
	$ga = get_option( 'chidemoon_ga4', '' );
	$cl = get_option( 'chidemoon_clarity', '' );
	if ( ( ! $ga && ! $cl ) || is_user_logged_in() || is_preview() || is_search() || is_404()
		|| ( function_exists( 'is_checkout' ) && ( is_checkout() || is_cart() || is_account_page() ) ) ) {
		return;
	}
	?>
	<div id="cdm-privacy" dir="rtl" hidden style="position:fixed;bottom:12px;right:12px;max-width:min(390px,90vw);background:white;color:#222;padding:12px;box-shadow:0 2px 18px #0002;z-index:99999">
		<div>برای آمار بازدید با Google Analytics و ضبط تعامل‌ها با Microsoft Clarity اجازه می‌دهید از کوکی استفاده کنیم؟</div>
		<button type="button">می‌پذیرم</button>
		<button type="button">رد می‌کنم</button>
	</div>
	<button type="button" id="cdm-preferences">تنظیمات حریم خصوصی</button>
	<script>
	((ga, cl) => {
		const panel = document.getElementById('cdm-privacy');
		const key = 'cdm-consent-v1-' + ga + '-' + cl;
		let choice;
		try { choice = localStorage.getItem(key); } catch {}
		const load = src => {
			const tag = document.createElement('script');
			tag.async = true;
			tag.src = src;
			document.head.append(tag);
		};
		function start() {
			if (ga) {
				window.dataLayer = window.dataLayer || [];
				window.gtag = window.gtag || function(){ window.dataLayer.push(arguments); };
				gtag('js', new Date());
				gtag('config', ga, {page_location: location.origin + location.pathname, allow_google_signals:false, allow_ad_personalization_signals:false});
				load('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(ga));
			}
			if (cl) {
				window.clarity = window.clarity || function(){ (window.clarity.q = window.clarity.q || []).push(arguments); };
				clarity('consentv2', {analytics_Storage:'granted', ad_Storage:'denied'});
				load('https://www.clarity.ms/tag/' + encodeURIComponent(cl));
			}
			document.addEventListener('click', e => {
				const a = e.target.closest('a[href]');
				if (!a || a.origin !== location.origin) return;
				const match = a.pathname.match(/^\/go\/(\d+)\/?$/);
				if (!match) return;
				if (ga) gtag('event', 'affiliate_click', {product_id:match[1]});
				if (cl) clarity('event', 'affiliate_click');
			}, true);
		}
		document.getElementById('cdm-preferences').onclick = () => panel.hidden = false;
		panel.querySelectorAll('button').forEach((button, i) => button.onclick = () => {
			const next = i ? 'no' : 'yes';
			try { localStorage.setItem(key, next); } catch {}
			panel.hidden = true;
			if (choice === next) return;
			if (!i) start();
			else if (choice === 'yes') {
				if (ga) window['ga-disable-' + ga] = true;
				if (cl) clarity('consentv2', {analytics_Storage:'denied', ad_Storage:'denied'});
				location.reload();
			}
			choice = next;
		});
		if (choice === 'yes') start();
		else if (choice !== 'no') panel.hidden = false;
	})(<?php echo wp_json_encode( $ga ); ?>, <?php echo wp_json_encode( $cl ); ?>);
	</script>
	<?php
} );