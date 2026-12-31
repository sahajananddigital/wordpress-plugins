<?php
/**
 * WordPress Admin menu & React settings screen mount.
 *
 * @package RestroFlow\Admin
 */

declare(strict_types=1);

namespace RestroFlow\Admin;

use RestroFlow\Plugin;

/**
 * Registers the RestroFlow POS admin screen powered by @wordpress/ui and @wordpress/theme.
 */
final class AdminMenu {

	/**
	 * Hook into WordPress admin.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu_pages' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Add top-level RestroFlow POS menu and launch links.
	 */
	public function add_menu_pages(): void {
		add_menu_page(
			__( 'RestroFlow POS', 'restroflow' ),
			__( 'RestroFlow POS', 'restroflow' ),
			'rf_manage_settings',
			'restroflow-pos',
			array( $this, 'render_settings_page' ),
			'dashicons-store',
			56
		);

		add_submenu_page(
			'restroflow-pos',
			__( 'Launch POS Terminal', 'restroflow' ),
			__( 'Open POS (/pos/)', 'restroflow' ),
			'rf_access_pos',
			'restroflow-launch-pos',
			array( $this, 'redirect_to_pos' )
		);

		add_submenu_page(
			'restroflow-pos',
			__( 'Launch KDS', 'restroflow' ),
			__( 'Open KDS (/kds/)', 'restroflow' ),
			'rf_view_kds',
			'restroflow-launch-kds',
			array( $this, 'redirect_to_kds' )
		);
	}

	/**
	 * Redirect submenu click to standalone POS terminal.
	 */
	public function redirect_to_pos(): void {
		wp_safe_redirect( home_url( '/pos/' ) );
		exit;
	}

	/**
	 * Redirect submenu click to standalone KDS screen.
	 */
	public function redirect_to_kds(): void {
		wp_safe_redirect( home_url( '/kds/' ) );
		exit;
	}

	/**
	 * Enqueue compiled React admin settings bundle.
	 *
	 * @param string $hook_suffix Current admin screen suffix.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( 'toplevel_page_restroflow-pos' !== $hook_suffix ) {
			return;
		}

		$asset_file = RESTROFLOW_PLUGIN_DIR . 'build/admin.asset.php';
		$asset      = is_readable( $asset_file )
			? require $asset_file
			: array(
				'dependencies' => array(),
				'version'      => RESTROFLOW_VERSION,
			);

		wp_enqueue_script(
			'restroflow-admin',
			RESTROFLOW_PLUGIN_URL . 'build/admin.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		if ( file_exists( RESTROFLOW_PLUGIN_DIR . 'build/admin.css' ) ) {
			wp_enqueue_style(
				'restroflow-admin',
				RESTROFLOW_PLUGIN_URL . 'build/admin.css',
				array(),
				$asset['version']
			);
		}

		wp_localize_script(
			'restroflow-admin',
			'restroflowConfig',
			array(
				'restUrl'  => esc_url_raw( rest_url( RESTROFLOW_REST_NAMESPACE . '/' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'posUrl'   => esc_url_raw( home_url( '/pos/' ) ),
				'kdsUrl'   => esc_url_raw( home_url( '/kds/' ) ),
				'settings' => Plugin::get_settings(),
				'user'     => array(
					'id'   => get_current_user_id(),
					'name' => wp_get_current_user()->display_name,
				),
			)
		);
	}

	/**
	 * Render the admin settings mount container.
	 */
	public function render_settings_page(): void {
		echo '<div class="wrap"><div id="restroflow-admin-root"></div></div>';
	}
}
