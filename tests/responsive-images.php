<?php
/** Read-only WordPress integration checks for responsive image rewriting. */
if(!defined('WP_CLI')||!WP_CLI)exit(1);
$base=trailingslashit(wp_upload_dir()['baseurl']);
$product = '<img src="logo" fetchpriority="high"><img src="main" class="wp-post-image" fetchpriority="high" fetchpriority="high" loading="eager"><img src="slide" loading="lazy" loading="lazy"><img src="related">';
$output = Chidemoon_Core_Responsive_Images::rewrite( $product, array(), 'wp-post-image' );
if ( 1 !== substr_count( $output, 'fetchpriority="high"' ) || 1 !== substr_count( $output, 'loading="eager"' ) || 2 !== substr_count( $output, 'loading="lazy"' ) ) {
 WP_CLI::error( 'Product priority or deferred gallery loading failed.' );
}
$hero = '<div class="ch-home-look-mosaic">' . str_repeat( '<img src="hero" class="ch-scene-image" loading="eager">', 3 ) . '</div><img src="related">';
$output = Chidemoon_Core_Responsive_Images::rewrite( $hero, array(), 'ch-scene-image' );
if ( 3 !== substr_count( $output, 'loading="eager"' ) || 1 !== substr_count( $output, 'fetchpriority="high"' ) || ! str_contains( explode( '<img', $output )[3], 'fetchpriority="high"' ) || ! str_contains( $output, 'loading="lazy"' ) ) {
 WP_CLI::error( 'Mosaic priority failed.' );
}
$manifest=['test/source.jpg'=>['id'=>123,'width'=>1200,'height'=>800,'variants'=>[['url'=>$base.'test/640.webp','width'=>640],['url'=>$base.'test/1200.webp','width'=>1200]]]];
$html='<a href="'.$base.'test/source.jpg"><img src="'.$base.'test/source.jpg" alt="محصول" sizes="50vw" data-large_image="'.$base.'test/source.jpg"></a><img src="https://example.org/external.jpg">';
$result=Chidemoon_Core_Responsive_Images::rewrite($html,$manifest);
$checks=[
 'compact and legacy manifests produce identical markup'=>$result===Chidemoon_Core_Responsive_Images::rewrite($html,Chidemoon_Core_Responsive_Images::index($manifest)),
 'responsive WebP candidates are emitted'=>str_contains($result,'640.webp 640w')&&str_contains($result,'1200.webp 1200w'),
 'fallback src uses the smaller candidate'=>str_contains($result,'src="'.$base.'test/640.webp"'),
 'layout sizes remain intact'=>str_contains($result,'sizes="50vw"'),
 'zoom and original-image link remain intact'=>str_contains($result,'href="'.$base.'test/source.jpg"')&&str_contains($result,'data-large_image="'.$base.'test/source.jpg"'),
 'external assets are untouched'=>str_contains($result,'src="https://example.org/external.jpg"'),
 'intrinsic aspect ratio remains intact'=>str_contains($result,'width="1200"')&&str_contains($result,'height="800"'),
];
foreach($checks as $label=>$pass){if(!$pass)WP_CLI::error($label);WP_CLI::log('PASS: '.$label);}

// Use a temporary attachment in the test site's real upload pipeline.
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
$source = __DIR__ . '/../tools/seed-images/looks/look-media-wall-minimal.jpg';
$temp = wp_tempnam( $source );
$id = 0;
try {
 if ( ! copy( $source, $temp ) ) { throw new RuntimeException( 'Cannot copy image fixture.' ); }
 $upload = media_handle_sideload( array( 'name' => 'responsive-image-test.jpg', 'tmp_name' => $temp ), 0 );
 if ( is_wp_error( $upload ) ) { throw new RuntimeException( $upload->get_error_message() ); }
 $id = $upload;
 $entry = Chidemoon_Core_Responsive_Images::entry( $id );
 if ( count( $entry['variants'] ?? array() ) < 3 ) { throw new RuntimeException( 'Upload did not generate multiple WebP sizes.' ); }
 $original = get_attached_file( $id );
 if ( hash_file( 'sha256', $original ) !== hash_file( 'sha256', $source ) ) { throw new RuntimeException( 'Upload altered the source.' ); }
 $paths = array();
 foreach ( $entry['variants'] as $variant ) {
  $path = dirname( $original ) . '/' . $variant['file'];
  $paths[] = $path;
  $size = getimagesize( $path );
  if ( ! $size || $size['mime'] !== 'image/webp' || $size[0] !== $variant['width'] ||
       abs( $size[1] - $entry['height'] * $size[0] / $entry['width'] ) > 1 ||
       filesize( $path ) >= filesize( $original ) ) {
   throw new RuntimeException( 'Invalid, cropped, or oversized derivative.' );
  }
 }
 $image = wp_get_attachment_image( $id, 'full', false, array( 'sizes' => '160px', 'data-large_image' => wp_get_attachment_url( $id ) ) );
 if ( ! str_contains( $image, '.webp 160w' ) || ! str_contains( $image, 'data-large_image="' . wp_get_attachment_url( $id ) . '"' ) ) {
  throw new RuntimeException( 'Attachment markup lost its responsive candidates or full-size zoom URL.' );
 }
 if ( Chidemoon_Core_Responsive_Images::generate( wp_get_attachment_metadata( $id ), $id ) !== wp_get_attachment_metadata( $id ) ) {
  throw new RuntimeException( 'Repeated generation changed attachment metadata.' );
 }
 WP_CLI::log( 'PASS: automatic upload generation, source preservation, aspect ratio, compression and retry.' );
} finally {
 if ( $id ) { wp_delete_attachment( $id, true ); }
 if ( is_file( $temp ) ) { wp_delete_file( $temp ); }
}
foreach ( $paths as $path ) {
 if ( is_file( $path ) ) { WP_CLI::error( 'Deleting an attachment left a responsive copy behind.' ); }
}
WP_CLI::log( 'PASS: attachment deletion removed responsive copies.' );
