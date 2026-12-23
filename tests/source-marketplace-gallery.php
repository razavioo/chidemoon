<?php
// The stored Basalam capture can be a resized main photo, or contain no photos at all.
define( 'ABSPATH', __DIR__ );
define( 'DB_NAME', 'test' );
class WP_Error { public function __construct( public string $code ) {} }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_safe_remote_get( $url, $args ) { return $GLOBALS['response']; }
function wp_remote_retrieve_response_code( $response ) { return $response['status']; }
function wp_remote_retrieve_body( $response ) { return json_encode( $response['body'] ); }
function wp_parse_url( $url, $part ) { return parse_url( $url, $part ); }
function wc_get_product( $id ) { return $GLOBALS['product']; }
function get_post_meta( $id, $key, $single ) { return $GLOBALS['sources'][ $id ][ $key ] ?? ''; }
function get_posts( $args ) { return array( 9 ); }
function expect( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } }
require __DIR__ . '/../plugins/chidemoon-core/includes/class-chidemoon-core-source-importer.php';
require __DIR__ . '/../plugins/chidemoon-core/includes/class-chidemoon-core-importer.php';
$wpdb = new class {
 public $prefix = 'wp_';
 public function prepare( ...$args ) { return $args; }
 public function get_var( $query ) { return '1'; }
};
$product = new class {
 public $featured = 50;
 public $gallery = array( 7, 8 );
 public $cover = array( 'attachment' => 50, 'featured' => 7, 'gallery' => array( 8 ) );
 public $saved = 0;
 public function get_image_id( $context ) { return $this->featured; }
 public function get_gallery_image_ids( $context ) { return $this->gallery; }
 public function set_image_id( $id ) { $this->featured = $id; }
 public function set_gallery_image_ids( $ids ) { $this->gallery = $ids; }
 public function get_meta( $key, $single ) { return $this->cover; }
 public function update_meta_data( $key, $value ) { $this->cover = $value; }
 public function save() { ++$this->saved; }
};
$url = 'https://statics.basalam.com/public-20/users/a/front.jpg';
$side = 'https://statics.basalam.com/public-20/users/a/side.jpg';
$sources = array( 7 => array( '_source_url' => $url . '_800X800X70.jpg' ) );
$identity = array( 'provider' => 'basalam', 'product' => '123', 'store' => 'shop' );
$response = array( 'status' => 200, 'body' => array( 'id' => 123, 'vendor' => array( 'identifier' => 'SHOP' ), 'photo' => array( 'original' => $url ), 'photos' => array( array( 'original' => $url ), array( 'original' => $side ) ) ) );
$urls = Chidemoon_Core_Source_Importer::basalam_gallery( $identity );
expect( array( $url, $side ) === $urls, 'Expected both original views in order' );
Chidemoon_Core_Importer::merge_source_gallery( 1, $urls, 'item' );
$sources[9]['_chidemoon_import_image_url'] = $side;
Chidemoon_Core_Importer::merge_source_gallery( 1, array( $side ), 'item' );
expect( 50 === $product->featured && array( 7, 8, 9 ) === $product->gallery && 1 === $product->saved, 'Partial replay replaced or duplicated editorial media' );
expect( array( 8, 9 ) === $product->cover['gallery'], 'Restoring the cover would lose a new gallery photo' );
$product->featured = 0;
$product->cover = array();
$product->gallery = array();
Chidemoon_Core_Importer::merge_source_gallery( 1, array( $side ), 'item' );
expect( 9 === $product->featured && array() === $product->gallery, 'Empty product missing first-photo fallback' );
$response['body']['vendor']['identifier'] = 'another-shop';
expect( is_wp_error( Chidemoon_Core_Source_Importer::basalam_gallery( $identity ) ), 'Cross-store gallery accepted' );
$response['status'] = 503;
expect( is_wp_error( Chidemoon_Core_Source_Importer::basalam_gallery( $identity ) ), 'Transient error marked as complete' );
echo "Marketplace gallery checks passed.\n";
