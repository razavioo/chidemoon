<?php
// Run via docker exec -i chidemoon-wordpress-1 php from the local WordPress root.
require 'wp-load.php';
if ( PHP_SAPI !== 'cli' || home_url() !== 'http://localhost:18098' ) {
 exit(1);
}
$root = WP_CONTENT_DIR . '/cache/chidemoon-public';
wp_mkdir_p($root);
Chidemoon_Core_Page_Cache::purge();
$generation = static fn() => file_get_contents($root . '/generation');
$before = $generation();
$check = static function(string $name, bool $changed) use ($generation, &$before) {
 $now = $generation();
 if (!$now || ($now !== $before) !== $changed) {
  throw new RuntimeException($name);
 }
 $before = $now;
 echo "$name OK\n";
};
$file = wp_upload_dir()['path'] . '/cache-test-' . wp_generate_uuid4() . '.jpg';
$id = wp_insert_attachment(['post_title'=>'Cache test','post_mime_type'=>'image/jpeg','post_status'=>'inherit'],$file,0,true);
if (is_wp_error($id) || !$id) throw new RuntimeException('fixture');
try {
 $check('unattached upload',false);
 wp_update_attachment_metadata($id,['width'=>100,'height'=>100]);
 $check('initial image sizes',false);
 foreach (['_thumbnail_id','_price','_stock_status','_chidemoon_source_observations','_wp_attachment_metadata'] as $key) {
  update_post_meta($id,$key,$key === '_thumbnail_id' ? $id : 'changed');
  $check($key,true);
 }
} finally {
 wp_delete_attachment($id,true);
}
