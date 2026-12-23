<?php
/** Generate and serve uncropped responsive WebP copies of local attachments. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Chidemoon_Core_Responsive_Images {
 public const META_KEY = 'chidemoon_webp';
 private const WIDTHS = array( 160, 320, 480, 640, 768, 960, 1440 );
 private const LEGACY_OPTION = 'chidemoon_responsive_images_v1';
 private static ?array $legacy = null;

 public static function register(): void {
  add_action( 'wp_enqueue_scripts', static function (): void {
   if ( ! is_singular( 'product' ) ) { return; }
   // Keep PhotoSwipe and the zoom button. Defer only Woo's inline zoom bitmap.
   wp_add_inline_script( 'wc-single-product', <<<'JS'
jQuery(document).on('wc-product-gallery-before-init', '.woocommerce-product-gallery', function () {
 if (!window.matchMedia('(max-width: 767px)').matches) return;
 const gallery = jQuery(this);
 const slides = gallery.find('.woocommerce-product-gallery__image');
 slides.each(function () {
  const slide = jQuery(this);
  const image = slide.find('img').first();
  const width = image.data('large_image_width');
  if (!width) return;
  image.data('large_image_width', 0);
  slide.one('pointerdown focusin mouseenter', function activate() {
   const instance = gallery.data('product_gallery');
   if (!instance || !instance.zoom_enabled) return;
   slide.off('pointerdown focusin mouseenter', activate);
   image.data('large_image_width', width);
   instance.initZoomForTarget(slide);
  });
 });
});
JS
   , 'before' );
  }, 100 );
  add_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'generate' ), 25, 2 );
  add_action( 'delete_attachment', array( __CLASS__, 'delete_files' ) );
  add_filter( 'wp_get_attachment_image_attributes', array( __CLASS__, 'attachment_attributes' ), 90, 2 );
  add_filter( 'woocommerce_gallery_image_html_attachment_image_params', array( __CLASS__, 'gallery_zoom' ), 20, 2 );
  add_filter( 'elementor/widget/render_content', array( __CLASS__, 'widget' ), 120, 2 );
  add_action( 'template_redirect', array( __CLASS__, 'start' ), 20 );
  add_action( 'update_option_' . self::LEGACY_OPTION, static function (): void { self::$legacy = null; } );
 }

 public static function supports( int $id ): bool {
  return in_array( get_post_mime_type( $id ), array( 'image/jpeg', 'image/png', 'image/webp', 'image/avif' ), true );
 }

 public static function generate( array $metadata, int $id ): array {
  if ( empty( $metadata['file'] ) || ! self::supports( $id ) ) { return $metadata; }
  $file = get_attached_file( $id );
  if ( ! $file || ! is_file( $file ) ) { return $metadata; }

  // Generate from the protected clean copy so the Look watermark can be applied once at each size.
  $fingerprint = hash_file( 'sha256', $file );
  $source = $file;
  $marked = get_post_meta( $id, '_chidemoon_watermarked_files', true );
  if ( $fingerprint && ( $marked[ $file ] ?? null ) === $fingerprint ) {
   $originals = get_post_meta( $id, '_chidemoon_watermark_originals', true );
   $source = $originals[ $file ] ?? '';
   if ( ! is_file( $source ) ) { return $metadata; }
   $fingerprint = hash_file( 'sha256', $source );
  }
  $dimensions = wp_getimagesize( $source );
  if ( ! $fingerprint || ! $dimensions || ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
   return $metadata;
  }
  // An animated WebP must keep its frames when WordPress uses GD.
  if ( $dimensions['mime'] === 'image/webp' ) {
   $header = file_get_contents( $source, false, null, 0, 21 );
   if ( strlen( (string) $header ) === 21 && substr( $header, 12, 4 ) === 'VP8X' && ( ord( $header[20] ) & 2 ) ) {
    return $metadata;
   }
  }

  list( $width, $height ) = $dimensions;
  $widths = array_unique( array_map( static fn( $limit ) => min( $limit, $width ), self::WIDTHS ) );
  $variants = array();
  foreach ( $widths as $target ) {
   $name = sprintf( 'ch-opt-%d-%d-v2-%s.webp', $id, $target, substr( $fingerprint, 0, 16 ) );
   $path = dirname( $file ) . '/' . $name;
   $size = is_file( $path ) ? wp_getimagesize( $path ) : false;
   if ( ! $size || $size['mime'] !== 'image/webp' || $size[0] !== $target ) {
    $size = self::save_variant( $source, $path, $target, max( 1, (int) round( $height * $target / $width ) ) );
   }
   if ( $size ) {
    $variants[] = array( 'file' => $name, 'width' => $size[0], 'height' => $size[1] );
   }
  }
  if ( $variants ) {
   $metadata[ self::META_KEY ] = array(
    'source' => $metadata['file'],
    'width' => $width,
    'height' => $height,
    'variants' => $variants,
   );
  }
  return $metadata;
 }

 private static function save_variant( string $source, string $path, int $width, int $height ): array|false {
  $editor = wp_get_image_editor( $source );
  if ( is_wp_error( $editor ) || is_wp_error( $editor->set_quality( 76 ) ) ) { return false; }
  if ( is_wp_error( $editor->resize( $width, $height ) ) ) { return false; }

  $temp = tempnam( dirname( $path ), '.ch-opt-' );
  if ( ! $temp ) { return false; }
  try {
   // WordPress may return a different filename when it changes the extension.
   $saved = $editor->save( $temp . '.webp', 'image/webp' );
   if ( is_wp_error( $saved ) ) { return false; }
   $size = wp_getimagesize( $saved['path'] );
   if ( ! $size || $size['mime'] !== 'image/webp' || $size[0] !== $width ) { return false; }
   if ( filesize( $saved['path'] ) >= filesize( $source ) ) { return false; }
   return rename( $saved['path'], $path ) ? $size : false;
  } finally {
   wp_delete_file( $temp );
   if ( is_file( $temp . '.webp' ) ) { wp_delete_file( $temp . '.webp' ); }
   if ( is_array( $saved ?? null ) && $saved['path'] !== $temp . '.webp' && is_file( $saved['path'] ) ) {
    wp_delete_file( $saved['path'] );
   }
  }
 }

 public static function delete_files( int $id ): void {
  $file = get_attached_file( $id );
  if ( ! $file ) { return; }
  foreach ( glob( dirname( $file ) . '/ch-opt-' . $id . '-*-v2-*.webp' ) ?: array() as $variant ) {
   wp_delete_file_from_directory( $variant, wp_get_upload_dir()['basedir'] );
  }
 }

 public static function index( array $manifest ): array {
  if ( ( $manifest['version'] ?? null ) === 2 ) { return $manifest; }
  $index = array( 'version' => 2, 'images' => array(), 'paths' => array() );
  foreach ( $manifest as $path => $entry ) {
   if ( ! is_array( $entry ) || empty( $entry['id'] ) ) { continue; }
   $index['images'][ $entry['id'] ] = $entry;
   $index['paths'][ $path ] = $entry['id'];
  }
  return $index;
 }

 public static function entry( int $id ): array {
  $metadata = wp_get_attachment_metadata( $id );
  $entry = $metadata[ self::META_KEY ] ?? array();
  if ( ! empty( $entry['variants'] ) && $entry['source'] === $metadata['file'] ) {
   $directory = dirname( $entry['source'] );
   $uploads = trailingslashit( wp_get_upload_dir()['baseurl'] );
   $base = $directory === '.' ? $uploads : $uploads . $directory . '/';
   foreach ( $entry['variants'] as &$variant ) {
    $variant['url'] = $base . rawurlencode( $variant['file'] );
   }
   unset( $variant );
   $entry['id'] = $id;
   return $entry;
  }
  $manifest = self::legacy_manifest();
  $legacy = $manifest['images'][ $id ] ?? array();
  // After a WordPress edit, a manifest for an older file must not replace the edited image.
  if ( ! empty( $metadata['file'] ) && (int) ( $manifest['paths'][ $metadata['file'] ] ?? 0 ) !== $id ) {
   return array();
  }
  return $legacy;
 }

 private static function legacy_manifest(): array {
  return self::$legacy ??= self::index( get_option( self::LEGACY_OPTION, array() ) );
 }

 public static function attachment_attributes( array $attributes, WP_Post $attachment ): array {
  if ( is_admin() || ! self::upload_path( $attributes['src'] ?? '' ) ) { return $attributes; }
  $entry = self::entry( $attachment->ID );
  if ( ! empty( $entry['source'] ) && ! empty( $entry['variants'] ) ) {
   $attributes = array_replace( $attributes, self::display_attributes( $attributes, $entry ) );
  }
  return $attributes;
 }

 public static function gallery_zoom( array $attributes, int $id ): array {
  $variants = self::entry( $id )['variants'] ?? array();
  if ( $variants ) {
   // WooCommerce eagerly fetches data-src for inline zoom, while PhotoSwipe uses data-large_image.
   $largest = end( $variants );
   $attributes['data-src'] = Chidemoon_Core_Look_Watermark::image_url( $largest['url'], $id );
  }
  return $attributes;
 }

 private static function upload_path( string $url ): ?string {
  $base = trailingslashit( wp_get_upload_dir()['baseurl'] );
  if ( ! str_starts_with( $url, $base ) ) { return null; }
  return rawurldecode( strtok( substr( $url, strlen( $base ) ), '?#' ) ?: '' );
 }

 private static function display_attributes( array $attributes, array $entry ): array {
  $width = min( (int) $entry['width'], (int) ( ( $attributes['width'] ?? 0 ) ?: $entry['width'] ) );
  $height = max( 1, (int) round( $width * $entry['height'] / $entry['width'] ) );
  $sizes = ( $attributes['sizes'] ?? '' ) ?: sprintf( '(max-width: %1$dpx) 100vw, %1$dpx', $width );
  $fallback_width = min( $width, 640 );
  if ( preg_match( '/(?:^|\s)(\d+)px$/', $sizes, $matches ) ) {
   $fallback_width = min( $fallback_width, (int) $matches[1] );
  }

  $fallback = '';
  $last_width = 0;
  $candidates = array();
  foreach ( $entry['variants'] as $variant ) {
   $url = Chidemoon_Core_Look_Watermark::image_url( $variant['url'], (int) $entry['id'] );
   $candidates[] = $url . ' ' . $variant['width'] . 'w';
   if ( ! $fallback || $last_width < $fallback_width ) { $fallback = $url; }
   $last_width = $variant['width'];
  }
  return array(
   'src' => $fallback,
   'srcset' => implode( ', ', $candidates ),
   'sizes' => $sizes,
   'width' => (string) $width,
   'height' => (string) $height,
   'decoding' => 'async',
  );
 }

 public static function rewrite( string $html, array $manifest, string $primary_class = '' ): string {
  $manifest = self::index( $manifest );
  // Prefer known larger copies of the same imported marketplace photograph.
  static $sources = null;
  static $source_manifest = null;
  if ( $source_manifest !== $manifest ) {
   $source_manifest = $manifest;
   $sources = array();
   foreach ( $manifest['paths'] as $key => $id ) {
    if ( ! preg_match( '/\.(?:jpe?g|png)(?:_\d+X\d+X\d+(?:-\d+)?\.webp)?$/i', $key ) ) { continue; }
    $entry = $manifest['images'][ $id ] ?? array();
    $identity = self::source_identity( $key );
    if ( ( $entry['width'] ?? 0 ) > ( $sources[ $identity ]['width'] ?? 0 ) ) {
     $sources[ $identity ] = $entry;
    }
   }
  }
  $tags = new WP_HTML_Tag_Processor( $html );
  $resolved = array();
  $primary_found = false;
  $mosaic = 'ch-scene-image' === $primary_class && str_contains( $html, 'class="ch-home-look-mosaic' );
  $hero_remaining = 0;
  if ( $mosaic ) {
   // The final tile is the large desktop image. A partial mosaic may have fewer than three.
   $tiles = new WP_HTML_Tag_Processor( $html );
   while ( $hero_remaining < 3 && $tiles->next_tag( array( 'tag_name' => 'IMG', 'class_name' => 'ch-scene-image' ) ) ) {
    if ( 'eager' !== $tiles->get_attribute( 'loading' ) ) { break; }
    ++$hero_remaining;
   }
  }
  while ( $tags->next_tag( 'img' ) ) {
   // On archives Elementor can prepend a second hint. Keep the browser's first value.
   if ( '' === $primary_class ) {
    foreach ( array( 'loading', 'fetchpriority' ) as $hint ) {
     $value = $tags->get_attribute( $hint );
     if ( is_string( $value ) ) {
      $tags->remove_attribute( $hint );
      if ( 'fetchpriority' === $hint && 'high' === $value && str_contains( (string) $tags->get_attribute( 'src' ), '/chidemoon-wordmark-fa.svg' ) ) {
       continue;
      }
      $tags->set_attribute( $hint, $value );
     }
    }
   }
   if ( $tags->has_class( 'ch-scene-image' ) && $tags->get_attribute( 'sizes' ) === '(max-width: 767px) calc(100vw - 32px), (max-width: 1280px) calc(100vw - 48px), 1232px' ) {
    $tags->set_attribute( 'sizes', '(max-width: 767px) calc(100vw - 32px), (max-width: 1024px) 94vw, 820px' );
   }
   if ( $primary_class !== '' ) {
    // Elementor may prepend loading attributes after the widget has rendered.
    // remove_attribute also drops duplicate tokens that set_attribute leaves behind.
    $primary = ! $primary_found && $tags->has_class( $primary_class ) && $tags->get_attribute( 'src' );
    $tags->remove_attribute( 'fetchpriority' );
    $tags->remove_attribute( 'loading' );
    if ( $primary ) {
     if ( $mosaic ) {
      foreach ( ['src', 'srcset'] as $name ) {
       $value = $tags->get_attribute( $name );
       if ( ! is_string( $value ) || ! str_contains( $value, '.png' ) ) continue;
       $tags->set_attribute( $name, preg_replace_callback( '~https?://[^\s,?]+\.png(?=[?,\s]|$)~i', static function ( $match ) {
        $relative = self::upload_path( $match[0] );
        if ( ! $relative || str_contains( $relative, '..' ) ) return $match[0];
        $file = trailingslashit( wp_get_upload_dir()['basedir'] ) . $relative;
        $webp = $file . '.lossless.webp';
        return is_file( $webp ) && is_file( $file ) && filemtime( $webp ) >= filemtime( $file ) ? $match[0] . '.lossless.webp' : $match[0];
       }, $value ) ?? $value );
      }
     }
     $tags->set_attribute( 'loading', 'eager' );
     if ( $hero_remaining <= 1 ) {
      $primary_found = true;
      $tags->set_attribute( 'fetchpriority', 'high' );
     }
     --$hero_remaining;
     $sizes = (string) $tags->get_attribute( 'sizes' );
     if ( preg_match( '/^auto\s*,\s*/i', $sizes ) ) {
      $tags->set_attribute( 'sizes', preg_replace( '/^auto\s*,\s*/i', '', $sizes ) );
     }
    } elseif ( $primary_found || $tags->has_class( 'attachment-woocommerce_thumbnail' ) ) {
     $tags->set_attribute( 'loading', 'lazy' );
    }
   }
   $src = (string) $tags->get_attribute( 'src' );
   $key = self::upload_path( $src );
   if ( ! $key || ( $tags->get_attribute( 'srcset' ) && str_starts_with( basename( $key ), 'ch-opt-' ) ) ) { continue; }

   $id = (int) ( $manifest['paths'][ $key ] ?? 0 );
   $entry = $manifest['images'][ $id ] ?? array();
   if ( $entry ) {
    $larger = $sources[ self::source_identity( $key ) ] ?? array();
    if ( ( $larger['width'] ?? 0 ) > $entry['width'] ) { $entry = $larger; }
   } else {
    $classes = (string) $tags->get_attribute( 'class' );
    if ( preg_match( '/(?:^|\s)wp-image-(\d+)(?:\s|$)/', $classes, $match ) || preg_match( '/^ch-opt-(\d+)-/', basename( $key ), $match ) ) {
     $id = (int) $match[1];
    } elseif ( preg_match( '/\.(?:jpe?g|png|webp|avif)$/i', $key ) ) {
     $id = $resolved[ $key ] ??= (int) attachment_url_to_postid( strtok( $src, '?#' ) );
    }
    $entry = $id ? self::entry( $id ) : array();
   }
   if ( empty( $entry['variants'] ) ) { continue; }

   $attributes = array( 'sizes' => $tags->get_attribute( 'sizes' ), 'width' => $tags->get_attribute( 'width' ) );
   foreach ( self::display_attributes( $attributes, $entry ) as $name => $value ) {
    $tags->set_attribute( $name, $value );
   }
  }
  return $tags->get_updated_html();
 }

 private static function source_identity( string $path ): string {
  return preg_replace( '/\.(jpe?g|png)_\d+X\d+X\d+(?:-\d+)?\.webp$/i', '.$1', $path );
 }

 public static function start(): void {
  if ( is_admin() || is_feed() || wp_is_json_request() ) { return; }
  $primary = '';
  if ( is_singular( 'product' ) ) {
   $primary = 'wp-post-image';
  } elseif ( is_front_page() || is_singular( 'chidemoon_look' ) || is_page( 'shop-the-look' ) || Chidemoon_Core_Look_Pages::current_term() ) {
   $primary = 'ch-scene-image';
  }
  ob_start( static fn( string $html ): string => self::version_images( self::rewrite( $html, self::legacy_manifest(), $primary ) ) );
 }

 // Legacy uploads can be replaced in place. Fingerprinted WebP files already
 // change URL when their source changes. Keep watermark parameters intact.
 public static function version_images( string $html ): string {
  $uploads = wp_get_upload_dir();
  $base = trailingslashit( $uploads['baseurl'] );
  if ( ! str_contains( $html, $base ) ) return $html;
  $versions = [];
  $version = static function ( $match ) use ( $uploads, $base, &$versions ) {
   $url = $match[0];
   if ( isset( $versions[$url] ) ) return $versions[$url];
   if ( preg_match( '~[?&]chv=|/ch-opt-\d+-\d+-v2-[0-9a-f]{16}\.webp~', $url ) ) return $url;
   $path = rawurldecode( explode( '?', substr( $url, strlen( $base ) ) )[0] );
   if ( str_contains( $path, '..' ) || str_contains( $path, "\0" ) || ! preg_match( '/\.(webp|avif|png|jpe?g|gif|svg)$/iD', $path ) ) return $url;
   $file = trailingslashit( $uploads['basedir'] ) . $path;
   if ( ! is_file( $file ) ) return $url;
   return $versions[$url] = $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . 'chv=' . filemtime( $file ) . '-' . filesize( $file );
  };
  $tags = new WP_HTML_Tag_Processor( $html );
  while ( $tags->next_tag() ) {
   if ( ! in_array( $tags->get_tag(), ['IMG','SOURCE'], true ) && ! $tags->get_attribute('data-thumb') ) continue;
   foreach ( ['src','srcset','data-src','data-large_image','data-thumb','data-thumb-srcset'] as $name ) {
    $value = $tags->get_attribute( $name );
    if ( ! is_string( $value ) || ! str_starts_with( $value, $base ) ) continue;
    $new = preg_replace_callback( '~'.preg_quote( $base, '~' ).'[^\s,#]+~', $version, $value );
    if ( $new !== null && $new !== $value ) $tags->set_attribute( $name, $new );
   }
  }
  return $tags->get_updated_html();
 }

 public static function widget( string $html, $widget ): string {
  $classes = (string) $widget->get_settings( '_css_classes' );
  $sizes = '';
  if ( str_contains( $classes, 'ch-native-card-media' ) ) {
   $sizes = 'product' === get_post_type() ? '(max-width: 767px) calc(50vw - 24px), (max-width: 1024px) 32vw, 310px' : '(max-width: 767px) 90vw, (max-width: 1024px) 45vw, 420px';
  }
  if ( str_contains( $classes, 'ch-home-products-row' ) ) { $sizes = '(max-width: 767px) 40vw, (max-width: 1024px) 30vw, 250px'; }
  $magazine = str_contains( $classes, 'ch-home-magazine-row' );
  if ( $magazine ) { $sizes = '(max-width: 979px) calc(100vw - 32px), min(48vw, 620px)'; }
  $hero = str_contains( $classes, 'ch-hero-media' );
  if ( $hero || str_contains( $classes, 'ch-home-action-image' ) ) { $sizes = '(max-width: 767px) calc(100vw - 32px), (max-width: 1280px) 48vw, 640px'; }
  if ( str_contains( $classes, 'ch-route-media' ) ) { $sizes = '(max-width: 767px) calc(100vw - 58px), (max-width: 1024px) 30vw, 400px'; }
  if ( str_contains( $classes, 'ch-article-media' ) ) { $sizes = '(max-width: 767px) calc(100vw - 32px), 960px'; }
  $gallery = $widget->get_name() === 'woocommerce-product-images';
  if ( $gallery ) { $sizes = '(max-width: 767px) calc(100vw - 32px), (max-width: 1280px) 50vw, 640px'; }
  if ( ! $sizes ) { return $html; }

  $tags = new WP_HTML_Tag_Processor( $html );
  while ( $tags->next_tag( 'img' ) ) {
   $tags->set_attribute( 'sizes', $magazine && 'lazy' === $tags->get_attribute( 'loading' ) ? 'auto, ' . $sizes : $sizes );
   if ( $hero || ( $gallery && $tags->has_class( 'wp-post-image' ) ) ) {
    $tags->set_attribute( 'loading', 'eager' );
    $tags->set_attribute( 'fetchpriority', 'high' );
   } elseif ( $gallery || ( is_singular( 'product' ) && str_contains( $classes, 'ch-native-card-media' ) ) ) {
    $tags->set_attribute( 'loading', 'lazy' );
    $tags->remove_attribute( 'fetchpriority' );
   }
  }
  return $tags->get_updated_html();
 }
}
