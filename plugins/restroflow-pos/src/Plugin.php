<?php
/**
 * Main plugin bootstrapper.
 *
 * @package RestroFlow
 */

declare(strict_types=1);

namespace RestroFlow;

use RestroFlow\Addons\WhatsAppReceiptAddon;
use RestroFlow\Admin\AdminMenu;
use RestroFlow\Api\KotsController;
use RestroFlow\Api\MenuController;
use RestroFlow\Api\OrdersController;
use RestroFlow\Api\ReportsController;
use RestroFlow\Api\SettingsController;
use RestroFlow\Api\TablesController;
use RestroFlow\Core\AddonManager;
use RestroFlow\Core\Updater;
use RestroFlow\Database\Schema;
use RestroFlow\Frontend\AppRouter;

/**
 * Coordinates plugin lifecycle, roles, HPOS compatibility, REST routes, and add-ons.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Whether boot() has already registered hooks.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Return singleton instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Plugin activation callback.
	 */
	public static function activate(): void {
		Schema::create_tables();
		self::register_roles();
		AppRouter::register_rewrite_rules();
		flush_rewrite_rules();

		if ( false === get_option( 'restroflow_settings' ) ) {
			add_option( 'restroflow_settings', self::default_settings() );
		}
	}

	/**
	 * Plugin deactivation callback.
	 */
	public static function deactivate(): void {
		flush_rewrite_rules();
	}

	/**
	 * Default plugin settings array.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings(): array {
		return array(
			'store_name'           => get_bloginfo( 'name' ),
			'store_address'        => '',
			'store_phone'          => '',
			'gstin'                => '',
			'fssai'                => '',
			'upi_id'               => '',
			'currency_symbol'      => '₹',
			'gst_enabled'          => true,
			'gst_inclusive'        => true,
			'default_gst_rate'     => 5.0,
			'receipt_width'        => '80mm',
			'kds_poll_seconds'     => 4,
			'whatsapp_enabled'     => true,
			'whatsapp_mode'        => 'wa_me',
			'whatsapp_webhook_url' => '',
			'whatsapp_webhook_key' => '',
			'whatsapp_send_pdf'    => true,
			'whatsapp_message_tpl' => "Thank you for dining at {store_name}!\nBill #{order_number}\nTotal: {currency}{total}\nView Bill: {bill_url}\nDownload PDF: {pdf_url}",
		);
	}

	/**
	 * Fetch merged plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings(): array {
		$saved = get_option( 'restroflow_settings', array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return array_merge( self::default_settings(), $saved );
	}

	/**
	 * Fetch settings safe to expose to non-admin POS/KDS clients (strips secrets).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_public_settings(): array {
		$settings                         = self::get_settings();
		$settings['whatsapp_webhook_url'] = '';
		$settings['whatsapp_webhook_key'] = '';

		return $settings;
	}

	/**
	 * Register Captain, Cashier, and Admin/Manager capabilities.
	 */
	public static function register_roles(): void {
		$captain_caps = array(
			'read'             => true,
			'rf_access_pos'    => true,
			'rf_manage_tables' => true,
			'rf_create_order'  => true,
			'rf_fire_kot'      => true,
			'rf_view_kds'      => true,
		);

		$cashier_caps = array_merge(
			$captain_caps,
			array(
				'rf_settle_order'   => true,
				'rf_apply_discount' => true,
				'rf_view_reports'   => true,
				'rf_print_bill'     => true,
			)
		);

		$captain = get_role( 'rf_captain' );
		if ( null === $captain ) {
			add_role( 'rf_captain', __( 'RestroFlow Captain', 'restroflow' ), $captain_caps );
		} else {
			foreach ( $captain_caps as $cap => $grant ) {
				$captain->add_cap( $cap, $grant );
			}
		}

		$cashier = get_role( 'rf_cashier' );
		if ( null === $cashier ) {
			add_role( 'rf_cashier', __( 'RestroFlow Cashier', 'restroflow' ), $cashier_caps );
		} else {
			foreach ( $cashier_caps as $cap => $grant ) {
				$cashier->add_cap( $cap, $grant );
			}
		}

		$admin_caps = array_merge(
			array_keys( $cashier_caps ),
			array( 'rf_void_order', 'rf_manage_settings' )
		);

		foreach ( array( 'administrator', 'shop_manager' ) as $role_slug ) {
			$role = get_role( $role_slug );
			if ( null !== $role ) {
				foreach ( $admin_caps as $cap ) {
					$role->add_cap( $cap );
				}
			}
		}
	}

	/**
	 * Register all WordPress hooks.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		add_action( 'before_woocommerce_init', array( $this, 'declare_hpos_compatibility' ) );
		add_action( 'plugins_loaded', array( $this, 'init' ), 10 );
		add_action( 'plugins_loaded', array( $this, 'boot_addons' ), 20 );
		add_action( 'admin_notices', array( $this, 'maybe_render_woocommerce_notice' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_action( 'woocommerce_order_status_processing', array( $this, 'handle_online_order_kot' ), 20, 1 );
		add_action( 'woocommerce_payment_complete', array( $this, 'handle_online_order_kot' ), 20, 1 );
	}

	/**
	 * Display an admin notice when WooCommerce is not active (soft dependency).
	 */
	public function maybe_render_woocommerce_notice(): void {
		if ( class_exists( 'WooCommerce' ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
			wp_kses_post(
				__( '<strong>RestroFlow POS:</strong> WooCommerce is not active. Install and activate WooCommerce to enable menu sync, GST calculations, and HPOS order management.', 'restroflow' )
			)
		);
	}

	/**
	 * Declare WooCommerce High-Performance Order Storage compatibility.
	 */
	public function declare_hpos_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				RESTROFLOW_PLUGIN_FILE,
				true
			);
		}
	}

	/**
	 * Initialize core modules after plugins_loaded.
	 */
	public function init(): void {
		load_plugin_textdomain( 'restroflow', false, dirname( plugin_basename( RESTROFLOW_PLUGIN_FILE ) ) . '/languages' );

		( new AdminMenu() )->register();
		( new AppRouter() )->register();
		$this->init_updater();

		/**
		 * Fires after RestroFlow core modules are initialized.
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		do_action( 'restroflow_init', $this );
	}

	/**
	 * Register the self-hosted GitHub Releases updater in admin/cron/CLI contexts.
	 */
	private function init_updater(): void {
		$is_bg = ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'WP_CLI' ) && WP_CLI );
		if ( ! is_admin() && ! $is_bg ) {
			return;
		}

		/**
		 * Filters whether self-hosted updates are enabled for RestroFlow POS.
		 *
		 * @param bool $enabled Default true.
		 */
		if ( ! apply_filters( 'restroflow_enable_self_hosted_updates', true ) ) {
			return;
		}

		$update_url = defined( 'RESTROFLOW_UPDATE_INFO_URL' ) ? RESTROFLOW_UPDATE_INFO_URL : '';
		$update_uri = 'https://opensource.sahajananddigital.in/wordpress-plugins/restroflow-pos/';
		( new Updater( RESTROFLOW_PLUGIN_FILE, RESTROFLOW_VERSION, $update_url, $update_uri ) )->register();
	}

	/**
	 * Register bundled add-ons and allow third-party add-ons to register.
	 */
	public function boot_addons(): void {
		$manager = AddonManager::instance();
		$manager->register( new WhatsAppReceiptAddon() );
		$manager->boot();
	}

	/**
	 * Register all versioned REST API controllers.
	 */
	public function register_rest_routes(): void {
		$controllers = array(
			new MenuController(),
			new TablesController(),
			new OrdersController(),
			new KotsController(),
			new ReportsController(),
			new SettingsController(),
		);

		foreach ( $controllers as $controller ) {
			$controller->register_routes();
		}

		/**
		 * Fires after RestroFlow REST API routes are registered.
		 *
		 * @param string $namespace REST namespace.
		 */
		do_action( 'restroflow_rest_routes_registered', RESTROFLOW_REST_NAMESPACE );
	}

	/**
	 * Automatically push a KOT into rf_kots for native WooCommerce online orders.
	 *
	 * @param int $order_id WooCommerce order ID.
	 */
	public function handle_online_order_kot( int $order_id ): void {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		// Skip orders originated inside POS (they manage Delta KOTs explicitly).
		if ( 'pos' === $order->get_meta( '_rf_order_source' ) ) {
			return;
		}

		if ( '1' === (string) $order->get_meta( '_rf_online_kot_fired' ) ) {
			return;
		}

		$kot_items = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$station     = (string) $item->get_meta( '_rf_station' );
			$kot_items[] = array(
				'item_id'   => $item->get_id(),
				'name'      => $item->get_name(),
				'qty'       => $item->get_quantity(),
				'note'      => (string) $item->get_meta( '_rf_note' ),
				'station'   => '' !== $station ? $station : 'main',
				'is_online' => true,
			);
			$item->update_meta_data( '_rf_kot_sent', '1' );
			$item->save();
		}

		if ( empty( $kot_items ) ) {
			return;
		}

		OrdersController::insert_kot_row( $order_id, 'online', $kot_items );
		$order->update_meta_data( '_rf_order_source', 'online' );
		$order->update_meta_data( '_rf_online_kot_fired', '1' );
		$order->save();
	}
}
