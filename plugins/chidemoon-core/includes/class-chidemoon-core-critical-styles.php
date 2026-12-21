<?php
/** Inline small local styles in their original cascade position, avoiding serial mobile requests. */
if(!defined('ABSPATH'))exit;
final class Chidemoon_Core_Critical_Styles {
 public static function register():void {
  add_action('template_redirect',[__CLASS__,'start'],19);
  add_action('wp_head',static function():void {
   if (is_singular(['post','product'])) {
    echo '<link rel="preload" as="font" type="font/woff2" crossorigin href="'.esc_url(CHIDEMOON_CORE_URL.'assets/fonts/peyda/PeydaWebFaNum-Regular.woff2').'">';
   }
   if (is_singular(['post','product','chidemoon_look']) || is_page(['shop-the-look','product-comparison']) || is_search()) {
    echo '<link rel="preload" as="font" type="font/woff2" crossorigin href="'.esc_url(CHIDEMOON_CORE_URL.'assets/fonts/peyda/PeydaWebFaNum-Bold.woff2').'">';
   }
  },1);
  foreach ( ['style_loader_src','script_loader_src'] as $hook ) {
   add_filter($hook,[__CLASS__,'asset']);
  }
 }
 public static function asset($src) {
  $base = CHIDEMOON_CORE_URL . 'assets/';
  if (!is_string($src) || !str_starts_with($src,$base) || is_admin() || is_customize_preview() || isset($_GET['elementor-preview'])) return $src;
  static $manifest;
  $dir = CHIDEMOON_CORE_DIR . 'assets/';
  if (!isset($manifest)) $manifest = is_file($dir.'optimized.json') ? json_decode(file_get_contents($dir.'optimized.json'),true) : [];
  $file = explode('?',substr($src,strlen($base)))[0];
  if (!isset($manifest[$file]) || !is_readable($dir.$file)) return $src;
  $scope = '';
  if ($file === 'css/public-design.css') {
   $scope = '.' . (is_front_page() ? 'home' : (is_search() ? 'search' : (is_singular('product') ? 'product' : 'other')));
  }
  $min = preg_replace('/\.(js|css)$/',$scope.'.min.$1',$file);
  // Never serve stale generated code after editing the original.
  if (!is_readable($dir.$min) || hash('sha256',str_replace("\r\n","\n",file_get_contents($dir.$file))) !== $manifest[$file]) return $src;
  return $base.$min.'?ver='.filemtime($dir.$min);
 }
 public static function start():void {
  if(is_admin()||is_feed()||wp_is_json_request())return;
  ob_start([__CLASS__,'rewrite']);
 }
 private static function initial_layout(string $html):string {
  if (is_customize_preview() || isset($_GET['elementor-preview']) || !str_contains($html,'</head>')) return $html;
  if (is_search() && !str_contains($html,'fetchpriority="high"')) {
   // Use the final responsive candidates so the browser reuses the same download.
   $tags=new WP_HTML_Tag_Processor($html);
   if ($tags->next_tag('main') && $tags->next_tag(['tag_name'=>'IMG','class_name'=>'attachment-woocommerce_thumbnail'])) {
    $src=esc_url((string)$tags->get_attribute('src'));
    $set=(string)$tags->get_attribute('srcset');
    $sizes=preg_replace('/^auto\s*,\s*/i','',(string)$tags->get_attribute('sizes'));
    if ($src && $set && $sizes) {
     $tags->remove_attribute('loading');
     $tags->set_attribute('loading','eager');
     $tags->set_attribute('fetchpriority','high');
     $tags->set_attribute('sizes',$sizes);
     $hint='<link rel="preload" as="image" fetchpriority="high" href="'.$src.'" imagesrcset="'.esc_attr($set).'" imagesizes="'.esc_attr($sizes).'">';
     $html=str_replace('</head>',$hint.'</head>',$tags->get_updated_html());
    }
   }
  }
  if (is_page('room') && str_contains($html,'[لینک صفحه')) {
   $rooms = [
    'چیدمان و دکوراسیون پذیرایی'=>'living-room',
    'ایده‌های دکوراسیون آشپزخانه'=>'kitchen',
    'دکوراسیون اتاق خواب بزرگسال'=>'bedroom',
    'چیدمان اتاق کودک و نوجوان'=>'kids-room',
    'چیدمان اتاق کار در منزل'=>'home-office',
   ];
   foreach ($rooms as $label=>$slug) {
    $html = str_replace('href="[لینک صفحه '.$label.']"', 'href="'.esc_url(home_url('/shopthelook/room/'.$slug.'/')).'"', $html);
   }
  }
  // Match only the known Elementor template. Keep the existing JS fallback for other layouts.
  if (is_singular('product') && substr_count($html,' ch-product-layout e-flex')===1 &&
      preg_match('~<div class="[^"]*elementor-widget-woocommerce-product-title[^"]*"[^>]*>\s*<h1\b[^>]*>.*?</h1>\s*</div>~s', $html, $title, PREG_OFFSET_CAPTURE) &&
      preg_match('~<aside class="[^"]* ch-product-purchase [^"]*"[^>]*>(?:(?!<aside\b).)*?</aside>~s', $html, $box, PREG_OFFSET_CAPTURE)) {
   $at = $title[0][1]+strlen($title[0][0]);
   if ($at < $box[0][1]) {
    $html = substr_replace($html,'',$box[0][1],strlen($box[0][0]));
    $html = substr_replace($html,$box[0][0],$at,0);
    $html = str_replace(' ch-product-layout e-flex',' ch-product-layout ch-buy-layout e-flex',$html);
   }
  }
  $css = '';
  if (str_contains($html,'ch-look-browse')) {
   $html = str_replace('</head>','<script>document.documentElement.classList.add("ch-pending-filters");window.addEventListener("load",()=>document.documentElement.classList.remove("ch-pending-filters"),{once:true});</script></head>',$html);
   $css .= '@media(max-width:1024px) and (scripting:enabled){html.ch-pending-filters .ch-look-browse>.ch-look-sidebar{display:none}body .ch-look-browse>.ch-look-tools:empty{min-height:44px}}';
  }
  if (is_singular('chidemoon_look')) {
   $css .= '@media(scripting:enabled){body .ch-look-detail .ch-look-figure:not(:has(>.ch-feedback)){box-sizing:border-box;border:1px solid var(--chidemoon-line,#dce5e1);border-radius:14px;padding:8px 8px 49px}}';
  }
  if (is_singular(['post','product'])) {
   $css .= '@media(max-width:767px) and (scripting:enabled){body.single-post .ch-breadcrumb:not(:has(>.ch-trail-back)),body.single-product .woocommerce-breadcrumb:not(:has(>.ch-trail-back)){padding-inline-start:44px}}';
  }
  return $css ? str_replace('</head>','<style id="ch-initial-layout">'.$css.'</style></head>',$html) : $html;
 }
 public static function rewrite(string $html):string {
  $html = self::initial_layout($html);
  if (!is_user_logged_in() && !str_contains($html,'elementor-popup') && !str_contains($html,'elementor-form')) {
   if (!str_contains($html,'m-icon-')) {
    $html = preg_replace('~<link\b[^>]*\bid=["\x27]mega-theme-icon-css["\x27][^>]*>~i','',$html) ?? $html;
   }
   if (!preg_match('/data-look-id|data-related-look|ch-look-figure|ch-home-room-tabs|ch-look-gallery-scene|ch-scene-canvas/',$html) && !is_singular('chidemoon_look')) {
    $html = preg_replace('~<script\b[^>]*\bid=["\x27](?:chidemoon-look-views|ch-look-feedback)-js["\x27][^>]*>\s*</script>|<link\b[^>]*\bid=["\x27]ch-look-feedback-css["\x27][^>]*>~i','',$html) ?? $html;
   }
  }
  // Preserve form dependencies for editors, popups and dynamically populated forms.
  if (!is_user_logged_in() && !preg_match('/elementor-(?:persian-date|date-time-picker|form|popup)|shamsi_due_date|flatpickr|pDatepicker\s*\(/i',$html)) {
   $html = preg_replace('~<script\b[^>]*\bid=["\x27](?:pDate|pDatepicker|pDatepickerLoader)-js["\x27][^>]*>\s*</script>|<link\b[^>]*\bid=["\x27]pDate-style-css["\x27][^>]*>~i','',$html) ?? $html;
  }
  $bytes=0;$host=parse_url(home_url(),PHP_URL_HOST);
  return preg_replace_callback('/<link\b[^>]*>/i',static function($match)use(&$bytes,$host){
   $tag=new WP_HTML_Tag_Processor($match[0]);if(!$tag->next_tag('link')||$tag->get_attribute('rel')!=='stylesheet')return $match[0];
   $url=html_entity_decode((string)$tag->get_attribute('href'),ENT_QUOTES,'UTF-8');$parts=parse_url($url);
   if(!$parts||($parts['host']??$host)!==$host||!str_ends_with($parts['path']??'','.css'))return $match[0];
   $file=realpath(ABSPATH.ltrim(rawurldecode($parts['path']),'/'));
   if(!$file||!str_starts_with($file,realpath(ABSPATH).DIRECTORY_SEPARATOR)||!is_readable($file)||filesize($file)>32768||$bytes+filesize($file)>131072)return $match[0];
   $css=file_get_contents($file);if(stripos($css,'@import')!==false||stripos($css,'</style')!==false)return $match[0];
   $base=home_url(dirname($parts['path']).'/');
   $css=preg_replace_callback('~url\(\s*([\'\"]?)([^)\'\"]+)\1\s*\)~i',static function($m)use($base){$value=trim($m[2]);return preg_match('~^(?:[a-z][a-z0-9+.-]*:|/|\#)~i',$value)?$m[0]:'url("'.$base.$value.'")';},$css);
   $css=preg_replace('/@charset\s+[\'\"][^\'\"]+[\'\"];?/i','',$css);$bytes+=strlen($css);
   $id=$tag->get_attribute('id');$media=$tag->get_attribute('media');return '<style'.($id?' id="'.esc_attr($id).'"':'').($media?' media="'.esc_attr($media).'"':'').' data-ch-inline="1">'.$css.'</style>';
  },$html);
 }
}
