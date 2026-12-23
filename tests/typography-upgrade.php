<?php
/** Standalone checks for the Elementor font migration. */
declare(strict_types=1);

namespace Elementor {
	final class Plugin {
		public static $instance;
	}
}

namespace {
	define( 'WP_CLI', true );
	final class WP_CLI {
		public static function log( string $message ): void {}
		public static function success( string $message ): void {}
		public static function error( string $message ): void { throw new RuntimeException( $message ); }
	}
	function current_user_can( string $capability ): bool { return 'manage_options' === $capability; }
	function get_posts( array $args ): array { return array( 2 ); }
	function get_the_title( int $id ): string { return 'fixture'; }
	function wp_slash( string $value ): string { return addslashes( $value ); }
	function add_post_meta( int $id, string $key, $value, bool $unique ): void { $GLOBALS['snapshots'][] = $id; }
	function get_post_meta( int $id, string $key, bool $single ) {
		return 1 === $id ? $GLOBALS['active_kit'] : json_encode( $GLOBALS['document'] );
	}
	function migrate( array $args ): void { require __DIR__ . '/../tools/typography-upgrade.php'; }
	function check( bool $ok, string $reason ): void {
		if ( ! $ok ) { throw new RuntimeException( $reason ); }
	}
	$active_kit = array( 'system_typography' => array( array( 'typography_font_family' => 'YekanBakh', 'typography_font_weight' => '800' ) ) );
	$document = array( array( 'elements' => array( array( 'settings' => array(
		'typography_font_family_mobile' => 'Yekan Bakh', 'title' => 'YekanBakh', 'other_font_family' => 'Custom',
	) ) ) ) );
	$snapshots = array();
	$api = new class {
		public function get_active_kit(): self { return $this; }
		public function get_main_id(): int { return 1; }
		public function get( int $id, bool $cache ): self { return $this; }
		public function save( array $data ): bool {
			if ( isset( $data['settings'] ) ) { $GLOBALS['active_kit'] = $data['settings']; }
			if ( isset( $data['elements'] ) ) { $GLOBALS['document'] = $data['elements']; }
			return true;
		}
		public function clear_cache(): void {}
	};
	\Elementor\Plugin::$instance = (object) array( 'kits_manager' => $api, 'documents' => $api, 'files_manager' => $api );
	migrate( array() );
	check( ! $snapshots && 'YekanBakh' === $active_kit['system_typography'][0]['typography_font_family'], 'Preview changed data.' );
	migrate( array( 'apply' ) );
	check( array( 'typography_font_family' => 'Peyda', 'typography_font_weight' => '800' ) === $active_kit['system_typography'][0], 'Kit family or weight incorrect.' );
	check( array( 'typography_font_family_mobile' => 'Peyda', 'title' => 'YekanBakh', 'other_font_family' => 'Custom' ) === $document[0]['elements'][0]['settings'], 'Nested typography or copy changed unexpectedly.' );
	migrate( array( 'apply' ) );
	check( array( 1, 2 ) === $snapshots, 'Reapplying the migration must leave both documents alone.' );
	echo "Typography migration checks passed.\n";
}
