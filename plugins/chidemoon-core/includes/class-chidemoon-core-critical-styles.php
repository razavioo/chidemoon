<?php
/** Inline small local styles in their original cascade position, avoiding serial mobile requests. */
if(!defined('ABSPATH'))exit;
final class Chidemoon_Core_Critical_Styles {
 public static function register():void {
  add_action('template_redirect',[__CLASS__,'start'],19);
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
 public static function rewrite(string $html):string {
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
