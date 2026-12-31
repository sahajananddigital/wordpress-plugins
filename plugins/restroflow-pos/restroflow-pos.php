<?php
/**
 * Plugin Name:       RestroFlow POS
 * Plugin URI:        https://github.com/sahajananddigital/wordpress-plugins
 * Update URI:        https://opensource.sahajananddigital.in/wordpress-plugins/restroflow-pos/
 * Description:       Fast, touch-first WordPress & WooCommerce HPOS Restaurant POS and Kitchen Display System (KDS) with Delta KOTs, split payments, and WhatsApp billing.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Tested up to:      7.2
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * Author:            RestroFlow Team
 * Author URI:        https://sahajananddigital.in
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       restroflow
 * Domain Path:       /languages
 *
 * @package RestroFlow
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RESTROFLOW_VERSION', '1.0.0' );
define( 'RESTROFLOW_PLUGIN_FILE', __FILE__ );
define( 'RESTROFLOW_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'RESTROFLOW_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'RESTROFLOW_REST_NAMESPACE', 'restroflow/v1' );
define( 'RESTROFLOW_UPDATE_INFO_URL', 'https://opensource.sahajananddigital.in/wordpress-plugins/restroflow-pos/info.json' );

if ( file_exists( RESTROFLOW_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
	require_once RESTROFLOW_PLUGIN_DIR . 'vendor/autoload.php';
} else {
	spl_autoload_register(
		static function ( string $class_name ): void {
			$prefix = 'RestroFlow\\';
			if ( ! str_starts_with( $class_name, $prefix ) ) {
				return;
			}
			$relative = substr( $class_name, strlen( $prefix ) );
			$file     = RESTROFLOW_PLUGIN_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

register_activation_hook( __FILE__, array( \RestroFlow\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \RestroFlow\Plugin::class, 'deactivate' ) );

\RestroFlow\Plugin::instance()->boot();
