<?php
if(!defined('ABSPATH'))exit;
final class Chidemoon_Core_Page_Cache {
 private static array $uploads = [];
 public static function register():void {
  // Revisions cannot change the public representation.
  foreach(['save_post','deleted_post'] as $hook){
   add_action($hook,static function($id,$post){
    if($post instanceof WP_Post && $post->post_type==='revision')return;
    self::invalidate();
   },999,2);
  }
  add_action('set_object_terms',static function($id,$terms,$ids,$taxonomy,$append,$old){
   if(!$append && !array_diff($ids,$old) && !array_diff($old,$ids))return;
   self::invalidate();
  },999,6);
  // A new, unattached image is not public product content. Once an editor
  // assigns it, the thumbnail/gallery or post save below invalidates immediately.
  // WordPress writes _wp_attached_file before firing add_attachment.
  $pending=[];
  add_filter('wp_insert_attachment_data',static function($data,$post,$raw,$update)use(&$pending){
   if(!$update && empty($data['post_parent']) && !empty($post['file'])){
    $pending[_wp_relative_upload_path($post['file'])]=true;
   }
   return $data;
  },999,4);
  add_action('added_post_meta',static function($meta,$id,$key,$file)use(&$pending){
   if($key==='_wp_attached_file' && is_string($file) && isset($pending[$file])){
    unset($pending[$file]);
    self::$uploads[$id]=true;
   }
  },1,4);
  foreach(['edit_attachment','edited_term','created_term','delete_term','woocommerce_update_product','woocommerce_product_set_stock','woocommerce_variation_set_stock','woocommerce_product_set_stock_status','woocommerce_variation_set_stock_status','elementor/core/files/clear_cache'] as $hook)add_action($hook,[__CLASS__,'invalidate'],999,0);
  foreach(['added_post_meta','updated_post_meta','deleted_post_meta'] as $hook) {
   add_action($hook,static function($meta_id,$post_id,$key){
    if($key==='_elementor_data' && wp_is_post_revision($post_id))return;
    if(isset(self::$uploads[$post_id]) && in_array($key,['_wp_attachment_metadata','_wp_attached_file','chidemoon_webp'],true))return;
    if(in_array($key,['_price','_regular_price','_sale_price','_stock_status','_stock','_manage_stock','_chidemoon_source_observations','_chidemoon_source_withdrawn','_chidemoon_merchant_inventory','_thumbnail_id','_product_image_gallery','_wp_attachment_metadata','_wp_attached_file','_chidemoon_look_revision','_chidemoon_look_webp','_chidemoon_watermark_versions','_chidemoon_watermarked_files','chidemoon_webp','_elementor_data'],true))self::invalidate();
   },999,3);
  }
  add_action('template_redirect',static function(){
   if(is_account_page() || is_cart() || is_checkout() || is_page('product-comparison') || isset($_GET['products'])) {
    nocache_headers();
    header('Cache-Control: private, no-store, max-age=0');
   }
  },0);
  add_filter('rest_post_dispatch',static function($response,$server,$request){
   if(preg_match('~^/chidemoon-core/v1/(?:compare-products|compare-table|looks/(?:feedback|views))/?$~',$request->get_route())) {
    $response->header('Cache-Control','private, no-store, max-age=0');
   }
   return $response;
  },100,3);
  add_action('updated_option',static function($name){if(in_array($name,['chidemoon_responsive_images_v1','elementor_active_kit','stylesheet','template'],true))self::purge();},999,1);
 }
 public static function invalidate():void {
  self::$uploads=[];
  // A bulk import may save hundreds of fields before its transaction commits.
  static $scheduled=false;
  if($scheduled){
   self::rotate();
   return;
  }
  $scheduled=true;
  self::purge();
  add_action('shutdown',[__CLASS__,'purge'],PHP_INT_MAX,0);
 }
 private static function rotate():void {
  $root=WP_CONTENT_DIR.'/cache/chidemoon-public';if(!is_dir($root))return;
  $temp=$root.'/generation.'.bin2hex(random_bytes(5));file_put_contents($temp,bin2hex(random_bytes(16)),LOCK_EX);rename($temp,$root.'/generation');
 }
 public static function purge():void {
  self::rotate();
  $root=WP_CONTENT_DIR.'/cache/chidemoon-public';
  foreach(glob($root.'/*.html')?:[] as $file)if(@filemtime($file)<time()-600)@unlink($file);
 }
}
