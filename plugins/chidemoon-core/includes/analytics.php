<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/analytics-reports.php';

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


function cdm_shopping_metrics() {
	return array(
		'shop_the_look_click'=>'ورود به شاپ د لوک',
		'select_look'=>'انتخاب چیدمان',
		'view_look'=>'بازدید صفحه چیدمان',
		'look_pin_click'=>'کلیک روی نقطه محصول',
		'look_product_click'=>'انتخاب محصول چیدمان',
		'add_to_compare'=>'افزودن به مقایسه',
		'remove_from_compare'=>'حذف از مقایسه',
		'open_compare'=>'کلیک نمایش مقایسه',
		'compare_product_click'=>'مشاهده محصول از جدول',
		'buy_compare'=>'کلیک خرید از جدول مقایسه',
		'buy_look'=>'کلیک خرید مستقیم از چیدمان',
	);
}

// Keep daily counters independent of analytics consent. No visitor identifiers.
function cdm_count_daily( $metric ) {
	global $wpdb;
	$name = 'cdm_daily_' . current_datetime()->format('Ymd') . '_' . $metric;
	$wpdb->query( $wpdb->prepare(
		"INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,1,'no')
		 ON DUPLICATE KEY UPDATE option_value=option_value+1", $name
	) );
}

add_action( 'init', static function () {
	if ( get_option('cdm_visits_schema') === '1' ) return;
	global $wpdb;
	$sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}cdm_visits (
		day_key date NOT NULL, visitor char(64) NOT NULL, visit char(64) NOT NULL,
		clicked tinyint unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY(day_key,visitor,visit), KEY history(visitor,day_key)
	) " . $wpdb->get_charset_collate();
	if ( false !== $wpdb->query($sql) ) update_option('cdm_visits_schema','1',true);
} );

function cdm_visit_report() {
	global $wpdb;
	$table = $wpdb->prefix.'cdm_visits';
	$since = current_datetime()->modify('-6 days')->format('Y-m-d');
	$row = $wpdb->get_row($wpdb->prepare(
		"SELECT COUNT(*) visitors, COALESCE(SUM(sessions),0) sessions,
		 COALESCE(SUM(clicked),0) buyers, COALESCE(SUM(all_sessions>1),0) returning_count
		 FROM (SELECT visitor, COUNT(DISTINCT visit) all_sessions,
		 COUNT(DISTINCT IF(day_key >= %s,visit,NULL)) sessions,
		 MAX(IF(day_key >= %s,clicked,0)) clicked
		 FROM $table WHERE day_key >= %s GROUP BY visitor HAVING sessions>0) stats",
		$since,$since,current_datetime()->modify('-29 days')->format('Y-m-d')
	));
	if ( ! $row ) return;
	echo '<strong>بازدیدکنندگان با رضایت ثبت آمار</strong>';
	foreach (array('visitors'=>'بازدیدکننده یکتا','sessions'=>'نشست','returning_count'=>'بازگشتی در ۳۰ روز اخیر','buyers'=>'افراد یکتایی که روی خرید کلیک کردند') as $field=>$label) {
		echo '<p>'.esc_html($label).' — '.(int)$row->$field.'</p>';
	}
	$rate = $row->visitors ? round(100*$row->buyers/$row->visitors,2).'٪' : '—';
	echo '<p>درصد بازدیدکنندگانی که روی خرید کلیک کردند — '.esc_html($rate).'</p>';
}

add_action( 'wp_scheduled_delete', static function () {
	global $wpdb;
	$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cdm_visits WHERE day_key < %s",current_datetime()->modify('-29 days')->format('Y-m-d')));
	$keep=[];
	for ($i=0;$i<30;$i++) {
		$day=current_datetime()->modify("-$i days");
		$keep[]=$day->format('Ymd');
		$keep[]=wp_date('Ymd',$day->getTimestamp());
	}
	$slots=implode(',',array_fill(0,count($keep),'%s'));
	$wpdb->query($wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND SUBSTRING(option_name,11,8) NOT IN ($slots)",
		array_merge([$wpdb->esc_like('cdm_daily_').'%'],$keep)
	));
} );

add_action( 'rest_api_init', static function () {
	register_rest_route( 'chidemoon/v1', '/daily', array(
		'methods' => 'POST',
		'permission_callback' => static function ( $r ) {
			return '1' === $r->get_header( 'x-cdm' ) && get_http_origin() === untrailingslashit( home_url() );
		},
		'callback' => static function ( $r ) {
			if ( cdm_bot_request() ) return new WP_REST_Response(null,204);
			$data = $r->get_json_params();
			$event = $data['event'] ?? '';
			if ( 'visit' === $event || 'visit_click' === $event ) {
				foreach ( array('visitor','visit') as $key ) {
					if ( ! is_string($data[$key] ?? null) || ! preg_match('/^[a-f0-9]{32}$/D',$data[$key]) )
						return new WP_REST_Response(null,400);
				}
				global $wpdb;
				$ok = $wpdb->query($wpdb->prepare(
					"INSERT INTO {$wpdb->prefix}cdm_visits (day_key,visitor,visit,clicked)
					VALUES (%s,%s,%s,%d) ON DUPLICATE KEY UPDATE clicked=GREATEST(clicked,VALUES(clicked))",
					current_datetime()->format('Y-m-d'),hash_hmac('sha256',$data['visitor'],wp_salt()),
					hash_hmac('sha256',$data['visit'],wp_salt()),(int)('visit_click' === $event)
				));
				return new WP_REST_Response(null,false === $ok ? 500 : 204);
			}
			if ( ! in_array( $event, array_merge( array( 'view','search','product','click','shown','yes','no' ), array_keys(cdm_shopping_metrics()) ), true ) ) {
				return new WP_REST_Response( null, 400 );
			}
			if ( 'product' === $event ) {
				if ( ! is_int( $data['id'] ?? null ) ) return new WP_REST_Response( null, 400 );
				$id = absint( $data['id'] ?? 0 );
				if ( ! $id || 'product' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
					return new WP_REST_Response( null, 400 );
				}
				$event .= '_' . $id;
			}
			cdm_dimensions($data);
			cdm_count_daily( $event );
			return new WP_REST_Response( null, 204 );
		},
	) );
} );

add_action( 'wp_dashboard_setup', static function () {
	if ( ! current_user_can( 'manage_options' ) ) return;
	wp_add_dashboard_widget( 'cdm_daily', 'آمار چیدمون در ۷ روز اخیر', static function () {
		global $wpdb;
		echo '<a href="'.esc_url(admin_url('index.php?page=cdm-reports')).'">گزارش تفصیلی و خروجی اکسل</a>';
		$rows=[];
		foreach (cdm_day_rows(current_datetime()->modify('-6 days'),current_datetime()) as $record) {
			$metric=$record->metric;
			$rows[$metric]=(object)['total'=>($rows[$metric]->total??0)+(int)$record->option_value];
		}
		uasort($rows,static fn($a,$b)=>$b->total<=>$a->total);
		$n = static function($k) use (&$rows) { return (int) ($rows[$k]->total ?? 0); };
		foreach ( $rows as $metric=>$row ) {
			if ( str_starts_with($metric,'product_') || 'search' === $metric ) {
				$rows['view'] = (object) array('total'=>$n('view') + $row->total);
			}
		}
		foreach ( array('view'=>'بازدید صفحات','search'=>'بازدید نتایج جست‌وجو','login'=>'ورود اعضا','click'=>'کلیک خرید','shown'=>'نمایش درخواست رضایت','yes'=>'پذیرش','no'=>'رد') as $k=>$label ) {
			echo '<p>'.esc_html($label).' — '.$n($k).'</p>';
		}
		$answers = $n('yes') + $n('no');
		if ( $answers ) echo '<p>درصد پذیرش از پاسخ‌ها — '.round(100*$n('yes')/$answers,1).'%</p>';
		echo '<strong>شاپ د لوک و مقایسه</strong>';
		foreach ( cdm_shopping_metrics() as $key=>$label ) {
			echo '<p>'.esc_html($label).' — '.$n($key).'</p>';
		}
		cdm_visit_report();
		echo '<strong>محصولات پربازدید</strong>';
		$count = 0;
		foreach ( $rows as $k=>$row ) {
			if ( preg_match('/^product_(\d+)$/',$k,$m) && ++$count <= 5 )
				echo '<p>'.esc_html(get_the_title((int)$m[1])).' — '.$n($k).'</p>';
		}
	} );
} );

// One short-lived flag per authenticated session, consumed on the next public page.
add_action( 'set_logged_in_cookie', static function ( $cookie,$expire,$expiration,$id,$scheme,$token ) {
	if ( user_can($id,'edit_posts') || user_can($id,'manage_woocommerce') ) return;
	set_transient( 'cdm_login_'.wp_hash($token), 1, 15*MINUTE_IN_SECONDS );
}, 10, 6 );

add_action( 'wp_login', static function ( $name,$user ) {
	if ( ! cdm_bot_request() && ! user_can($user,'edit_posts') && ! user_can($user,'manage_woocommerce') ) cdm_count_daily('login');
}, 10, 2 );

add_action( 'wp_footer', static function () {
	$ga = get_option( 'chidemoon_ga4', '' );
	$cl = get_option( 'chidemoon_clarity', '' );
	if ( ( ! $ga && ! $cl ) || current_user_can('edit_posts') || current_user_can('manage_woocommerce') || is_preview() || post_password_required() || is_404()
		|| ( function_exists( 'is_checkout' ) && ( is_checkout() || is_cart() || is_account_page() ) ) ) {
		return;
	}
	$login = false;
	if ( is_user_logged_in() && wp_get_session_token() ) {
		$key = 'cdm_login_'.wp_hash(wp_get_session_token());
		$login = get_transient($key) && delete_transient($key);
	}
	?>
	<style>
	#cdm-privacy{position:fixed;inset:auto 16px 16px auto;width:min(390px,calc(100vw - 32px));box-sizing:border-box;padding:18px;border:1px solid #d5e0dc;border-radius:16px;background:#fff;color:#193e37;box-shadow:0 6px 30px #152b2826;z-index:99999;font:inherit;font-size:14px;line-height:1.9;max-height:80vh;overflow:auto}
	#cdm-privacy[hidden]{display:none!important}
	#cdm-privacy section{display:flex;gap:10px;margin-top:12px}
	#cdm-privacy button{flex:1;background:#164f44;color:white;border:0;border-radius:10px;padding:10px 4px;min-height:44px;font:inherit;cursor:pointer}
	#cdm-privacy button:hover{background:#103831}
	#cdm-preferences{display:block;margin:10px auto;background:white;color:#164f44;border:0;text-decoration:underline;font:inherit;font-size:13px;cursor:pointer}
	</style>
	<div id="cdm-privacy" dir="rtl" hidden role="region" aria-label="انتخاب حریم خصوصی">
		<strong>تجربه بهتر با کوکی‌ها 🍪</strong>
		<div>چیدمون برای بهبود تجربه شما و ارائه محتوای متناسب با سلیقه‌تان از کوکی‌ها استفاده می‌کند. با پذیرش کوکی‌ها، به ما در بهتر شدن کمک می‌کنید.</div>
		<section><button type="button">می‌پذیرم</button><button type="button">نمی‌پذیرم</button></section>
	</div>
	<button type="button" id="cdm-preferences">تنظیمات حریم خصوصی</button>
	<script>
	((ga, cl, context) => {
		const count = (event,id,extra={}) => fetch(context.endpoint, {
			method:'POST', credentials:'omit', referrerPolicy:'no-referrer', keepalive:true,
			headers:{'Content-Type':'application/json','X-CDM':'1'},body:JSON.stringify({event,id,...extra})
		}).catch(()=>{});
		const term = new URLSearchParams(location.search).get('s') || '';
		const words = new Set(<?php echo wp_json_encode(explode(' ',CDM_SEARCH_WORDS)); ?>);
		const safe = term && term.length <= 60 && term.trim().split(/\s+/).every(w=>words.has(w));
		const search = context.search || !!term;
		if (navigator.webdriver) return;
		count(context.search ? 'search' : context.product ? 'product' : 'view',context.product,{
			look:context.look,category:context.category,empty:context.empty,
			query:safe ? term.trim().replace(/\s+/g,' ') : ''
		});
		const allowReplay = !search || (safe && !location.hash && location.pathname==='/' && [...new URLSearchParams(location.search).keys()].every(k=>k==='s') && new URLSearchParams(location.search).getAll('s').length===1);
		let active = false;
		const storageKey='cdm-stats-v1';
		let stats;
		function trackVisit(clicked=false) {
			if (!active) return;
			const now=Date.now();
			const random=()=>Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join('');
			try { stats=JSON.parse(localStorage.getItem(storageKey)) || stats; } catch {}
			if (!stats || now-stats.last>=2592000000 || !/^[a-f0-9]{32}$/.test(stats.visitor))
				stats={visitor:random()};
			if (!stats.visit || now-stats.last>=1800000 || stats.member!==Boolean(context.member))
				stats.visit=random();
			stats.last=now;
			stats.member=Boolean(context.member);
			try { localStorage.setItem(storageKey,JSON.stringify(stats)); } catch {}
			fetch(context.endpoint,{method:'POST',credentials:'omit',referrerPolicy:'no-referrer',keepalive:true,
				headers:{'Content-Type':'application/json','X-CDM':'1'},
				body:JSON.stringify({event:clicked?'visit_click':'visit',visitor:context.member||stats.visitor,visit:stats.visit})
			}).catch(()=>{});
		}
		window.addEventListener('storage',e=>{
			if (active && e.key===key && e.newValue!=='yes') location.reload();
		});
		function shopping(name,params) {
			count(name);
			if (active) send(name,params);
		}
		function selected(id) {
			try {
				const items=JSON.parse(localStorage.getItem(window.ChidemoonCompare.key)||'[]');
				return items.some(item=>String(item.id)===id);
			} catch { return null; }
		}
		const offerId=a=>a?.pathname?.match(/^\/go\/(\d+)\/?$/)?.[1];
		if (context.look) count('view_look');
		document.addEventListener('click', e => {
			const t=e.target;
			const a=t.closest('a[href]');
			const scene=t.closest('[data-look-id]');
			const look=scene?.dataset.lookId || context.look;
			const table=t.closest('#chidemoon-comparison-table,.chidemoon-comparison-table-section');
			const source=t.closest('.ch-compare-buy') ? 'compare' :
				t.closest('.ch-look-detail,.ch-scene-popover,.ch-look-shopping') ? 'shop_the_look' :
				table ? 'comparison_page' : context.product ? 'product' : 'catalog';
			const params={click_source:source};
			if (look) params.look_id=String(look);
			const button=t.closest('.chidemoon-compare-control,.chidemoon-compare-single,.chidemoon-comparison-search__result,[data-remove-compare],[data-comparison-remove],.chidemoon-comparison-table__remove');
			if (button) {
				const id=button.dataset.compareProduct||button.dataset.removeCompare||button.dataset.comparisonRemove;
				if (!id) return;
				const before=selected(id);
				// Compare updates its stored selection in the bubbling click handler.
				setTimeout(()=>{
					const after=selected(id);
					if (before!==null && after!==null && before!==after)
						shopping(after?'add_to_compare':'remove_from_compare',{...params,product_id:id});
				},0);
				return;
			}
			if (t.closest('.chidemoon-compare-bar__go,.chidemoon-comparison-status__cta'))
				return shopping('open_compare',params);
			const pin=t.closest('.ch-look-pin,.ch-scene-point');
			const item=pin ? document.getElementById(pin.getAttribute('aria-controls')) : t.closest('.ch-look-item');
			const id=item?.querySelector('[data-compare-product]')?.dataset.compareProduct ||
				offerId(item?.querySelector('a[href]'));
			if (id) params.product_id=id;
			if (pin) return shopping('look_pin_click',params);
			if (t.closest('.ch-look-choose')) return shopping('look_product_click',{...params,action_type:'select'});
			if (!a || a.origin!==location.origin) return;
			const product=offerId(a);
			if (product) {
				count('click',Number(product),{detail:source==='product' && context.product===Number(product)});
				trackVisit(true);
				if (source==='compare') count('buy_compare');
				if (source==='shop_the_look') count('buy_look');
				if (active) send('affiliate_click',{...params,product_id:product});
				return;
			}
			if (item) return shopping('look_product_click',{...params,action_type:'link'});
			if (t.closest('.chidemoon-comparison-table thead')) {
				const control=t.closest('th')?.querySelector('[data-compare-product]');
				return shopping('compare_product_click',{...params,product_id:control?.dataset.compareProduct});
			}
			if (t.closest('.ch-look-image-link,.ch-home-look-title,.ch-home-look-link,.ch-look-card-heading h2,.ch-used-look'))
				return shopping('select_look',params);
			if (/^\/shop-the-look\/?$/.test(a.pathname) && !a.hasAttribute('data-room'))
				shopping('shop_the_look_click',params);
		},true);
		function send(name,params={}) {
			if (ga) window.gtag('event',name,params);
			if (cl && allowReplay) {
				window.clarity('event',name);
				if (name==='affiliate_click') {
					window.clarity('set','cdm_buy_click','yes');
					window.clarity('set','cdm_buy_source',params.click_source);
				}
				if (name==='add_to_compare') window.clarity('set','cdm_compare_added','yes');
				if (name==='look_product_click' || name==='look_pin_click')
					window.clarity('set','cdm_look_interaction','yes');
			}
		}
		function tagClaritySession() {
			// Positive observations only. Exclude sessions with buy clicks in Clarity.
			if (context.product) window.clarity('set','cdm_product_view','yes');
			if (context.look) window.clarity('set','cdm_look_view','yes');
			if (search) window.clarity('set','cdm_search','yes');
			const section=document.getElementById('chidemoon-comparison-table');
			if (!section) return;
			// The comparison table can be replaced after an asynchronous request.
			const observer=new MutationObserver(checkTable);
			function checkTable() {
				if (!active) return observer.disconnect();
				const table=document.querySelector('#chidemoon-comparison-table .chidemoon-comparison-table[data-product-count]');
				if (table && Number(table.dataset.productCount)>=2) {
					window.clarity('set','cdm_compared','yes');
					observer.disconnect();
				}
			}
			observer.observe(section.parentNode,{childList:true,subtree:true});
			checkTable();
		}
		const panel = document.getElementById('cdm-privacy');
		const key = 'cdm-consent-v2-' + ga + '-' + cl;
		let choice;
		try { choice = localStorage.getItem(key); } catch {}
		const load = src => {
			const tag = document.createElement('script');
			tag.async = true;
			tag.src = src;
			document.head.append(tag);
		};
		function start() {
			active=true;
			trackVisit();
			document.querySelectorAll('form,#wpadminbar,.ch-search-query').forEach(el=>el.setAttribute('data-clarity-mask','true'));
			if (ga) {
				window.dataLayer = window.dataLayer || [];
				window.gtag = window.gtag || function(){ window.dataLayer.push(arguments); };
				gtag('js', new Date());
				gtag('config', ga, {page_location: location.origin + (search?'/search/':location.pathname), page_title:search?'جست‌وجو':document.title, page_referrer:document.referrer.split(/[?#]/)[0], allow_google_signals:false, allow_ad_personalization_signals:false});
				load('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(ga));
			}
			if (cl && allowReplay) {
				window.clarity = window.clarity || function(){ (window.clarity.q = window.clarity.q || []).push(arguments); };
				clarity('consentv2', {analytics_Storage:'granted', ad_Storage:'denied'});
				load('https://www.clarity.ms/tag/' + encodeURIComponent(cl));
				tagClaritySession();
			}
			if(context.look) send('view_look',{look_id:String(context.look)});
			if(context.login) send('login');
			if(search) send('view_search_results',{search_term:safe?term:'[redacted]'});
		}
		document.getElementById('cdm-preferences').onclick = () => { panel.hidden=false; count('shown'); };
		panel.querySelectorAll('button').forEach((button, i) => button.onclick = () => {
			const next = i ? 'no' : 'yes';
			try { localStorage.setItem(key, next); } catch {}
			panel.hidden = true;
			count(next);
			if (choice === next) return;
			if (!i) start();
			else if (choice === 'yes') {
				if (ga) window['ga-disable-' + ga] = true;
				active=false;
				try { localStorage.removeItem(storageKey); } catch {}
				if (cl && allowReplay) clarity('consentv2', {analytics_Storage:'denied', ad_Storage:'denied'});
				location.reload();
			}
			choice = next;
		});
		if (choice === 'yes') start();
		else if (choice !== 'no') { panel.hidden=false; count('shown'); }
	})(<?php echo wp_json_encode( $ga ); ?>, <?php echo wp_json_encode( $cl ); ?>, <?php echo wp_json_encode(array(
		'endpoint'=>wp_make_link_relative(rest_url('chidemoon/v1/daily')),
		'member'=>is_user_logged_in() ? substr(hash_hmac('sha256','member:'.get_current_user_id(),wp_salt('nonce')),0,32) : '',
		'category'=>is_tax(array('product_cat','category')) || is_category() ? get_queried_object_id() : 0,
		'empty'=>is_search() && !is_paged() && 0 === (int)$GLOBALS['wp_query']->found_posts,
		'look'=>is_singular('chidemoon_look') ? get_queried_object_id() : 0,
		'login'=>$login, 'search'=>is_search(), 'product'=>is_singular('product') ? get_queried_object_id() : 0
	)); ?>);
	</script>
	<?php
} );
