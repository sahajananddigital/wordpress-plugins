<?php
/**
 * Brain Monkey bootstrap for fast, zero-database unit tests.
 *
 * @package RestroFlow\Tests
 */

declare(strict_types=1);

$plugin_dir = dirname( __DIR__ );

if ( file_exists( $plugin_dir . '/vendor/autoload.php' ) ) {
	require_once $plugin_dir . '/vendor/autoload.php';
} elseif ( file_exists( dirname( $plugin_dir, 2 ) . '/vendor/autoload.php' ) ) {
	require_once dirname( $plugin_dir, 2 ) . '/vendor/autoload.php';
}

spl_autoload_register(
	static function ( string $class_name ) use ( $plugin_dir ): void {
		$prefix = 'RestroFlow\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = $plugin_dir . '/src/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

if ( ! defined( 'RESTROFLOW_VERSION' ) ) {
	define( 'RESTROFLOW_VERSION', '1.0.0' );
}
if ( ! defined( 'RESTROFLOW_REST_NAMESPACE' ) ) {
	define( 'RESTROFLOW_REST_NAMESPACE', 'restroflow/v1' );
}

// Lightweight WC_Order stub for pure unit tests when WooCommerce isn't loaded.
if ( ! class_exists( 'WC_Order' ) ) {
	/**
	 * Minimal WC_Order double for unit testing without WooCommerce bootstrap.
	 */
	class WC_Order {
		/** @var array<string, mixed> */
		public array $meta          = array();
		public int $id              = 101;
		public string $order_key    = 'wc_order_testkey';
		public string $order_number = '101';
		public float $total         = 1250.0;
		public string $phone        = '9876543210';

		public function get_id(): int {
			return $this->id;
		}
		public function get_order_key(): string {
			return $this->order_key;
		}
		public function get_order_number(): string {
			return $this->order_number;
		}
		public function get_total(): float {
			return $this->total;
		}
		public function get_billing_phone(): string {
			return $this->phone;
		}
		public function update_meta_data( string $key, mixed $value ): void {
			$this->meta[ $key ] = $value;
		}
		public function get_meta( string $key ): mixed {
			return $this->meta[ $key ] ?? '';
		}
		public function save(): int {
			return $this->id;
		}
	}
}
