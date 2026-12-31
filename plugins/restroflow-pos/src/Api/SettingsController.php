<?php
/**
 * Settings REST controller for Admin configuration UI.
 *
 * @package RestroFlow\Api
 */

declare(strict_types=1);

namespace RestroFlow\Api;

use RestroFlow\Core\Updater;
use RestroFlow\Plugin;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Exposes GET/POST /wp-json/restroflow/v1/settings.
 */
final class SettingsController extends BaseController {

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => $this->require_cap( 'rf_access_pos' ),
				),
				array(
					'methods'             => 'POST,PUT,PATCH',
					'callback'            => array( $this, 'save_settings' ),
					'permission_callback' => $this->require_cap( 'rf_manage_settings' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/updates/check',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'check_updates' ),
					'permission_callback' => $this->require_cap( 'rf_manage_settings' ),
				),
			)
		);
	}

	/**
	 * Force a fresh check against the remote info.json manifest.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function check_updates( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );
		$update_url = defined( 'RESTROFLOW_UPDATE_INFO_URL' ) ? RESTROFLOW_UPDATE_INFO_URL : '';
		$update_uri = 'https://opensource.sahajananddigital.in/wordpress-plugins/restroflow-pos/';
		$updater    = new Updater( RESTROFLOW_PLUGIN_FILE, RESTROFLOW_VERSION, $update_url, $update_uri );
		$remote     = $updater->get_remote_info( true );

		delete_site_transient( 'update_plugins' );

		if ( ! $remote ) {
			return new WP_REST_Response(
				array(
					'current_version' => RESTROFLOW_VERSION,
					'latest_version'  => '',
					'has_update'      => false,
					'error'           => __( 'Could not reach the update server right now.', 'restroflow' ),
					'updates_page'    => admin_url( 'update-core.php?force-check=1' ),
				),
				200
			);
		}

		$latest     = (string) $remote->version;
		$has_update = version_compare( RESTROFLOW_VERSION, $latest, '<' );

		return new WP_REST_Response(
			array(
				'current_version' => RESTROFLOW_VERSION,
				'latest_version'  => $latest,
				'has_update'      => $has_update,
				'download_url'    => ! empty( $remote->download_url ) ? (string) $remote->download_url : '',
				'updates_page'    => admin_url( 'update-core.php?force-check=1' ),
			),
			200
		);
	}

	/**
	 * Fetch sanitized settings (masking webhook API key for non-admins).
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function get_settings( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );
		$settings = current_user_can( 'rf_manage_settings' ) ? Plugin::get_settings() : Plugin::get_public_settings();

		return new WP_REST_Response( $settings, 200 );
	}

	/**
	 * Persist sanitized plugin settings.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function save_settings( WP_REST_Request $request ): WP_REST_Response {
		$current = Plugin::get_settings();
		$params  = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = array();
		}

		$raw_webhook_url = esc_url_raw( (string) ( $params['whatsapp_webhook_url'] ?? $current['whatsapp_webhook_url'] ), array( 'https', 'http' ) );
		$allow_http      = (bool) apply_filters( 'restroflow_allow_insecure_webhook', false );
		if ( '' !== $raw_webhook_url && ! $allow_http && ! str_starts_with( strtolower( $raw_webhook_url ), 'https://' ) ) {
			$raw_webhook_url = '';
		}

		$new_key     = isset( $params['whatsapp_webhook_key'] ) ? sanitize_text_field( (string) $params['whatsapp_webhook_key'] ) : '';
		$webhook_key = ! empty( $params['clear_webhook_key'] )
			? ''
			: ( '' !== $new_key ? $new_key : (string) $current['whatsapp_webhook_key'] );

		$updated = array(
			'store_name'           => sanitize_text_field( (string) ( $params['store_name'] ?? $current['store_name'] ) ),
			'store_address'        => sanitize_textarea_field( (string) ( $params['store_address'] ?? $current['store_address'] ) ),
			'store_phone'          => sanitize_text_field( (string) ( $params['store_phone'] ?? $current['store_phone'] ) ),
			'gstin'                => sanitize_text_field( (string) ( $params['gstin'] ?? $current['gstin'] ) ),
			'fssai'                => sanitize_text_field( (string) ( $params['fssai'] ?? $current['fssai'] ) ),
			'upi_id'               => sanitize_text_field( (string) ( $params['upi_id'] ?? $current['upi_id'] ) ),
			'currency_symbol'      => sanitize_text_field( (string) ( $params['currency_symbol'] ?? $current['currency_symbol'] ) ),
			'gst_enabled'          => isset( $params['gst_enabled'] ) ? (bool) $params['gst_enabled'] : (bool) $current['gst_enabled'],
			'gst_inclusive'        => isset( $params['gst_inclusive'] ) ? (bool) $params['gst_inclusive'] : (bool) $current['gst_inclusive'],
			'default_gst_rate'     => max( 0.0, (float) ( $params['default_gst_rate'] ?? $current['default_gst_rate'] ) ),
			'receipt_width'        => in_array( (string) ( $params['receipt_width'] ?? '' ), array( '58mm', '80mm', 'a4' ), true )
				? (string) $params['receipt_width']
				: (string) $current['receipt_width'],
			'kds_poll_seconds'     => max( 2, min( 30, absint( $params['kds_poll_seconds'] ?? $current['kds_poll_seconds'] ) ) ),
			'whatsapp_enabled'     => isset( $params['whatsapp_enabled'] ) ? (bool) $params['whatsapp_enabled'] : (bool) $current['whatsapp_enabled'],
			'whatsapp_mode'        => in_array( (string) ( $params['whatsapp_mode'] ?? '' ), array( 'wa_me', 'webhook' ), true )
				? (string) $params['whatsapp_mode']
				: (string) $current['whatsapp_mode'],
			'whatsapp_webhook_url' => $raw_webhook_url,
			'whatsapp_webhook_key' => $webhook_key,
			'whatsapp_send_pdf'    => isset( $params['whatsapp_send_pdf'] ) ? (bool) $params['whatsapp_send_pdf'] : (bool) $current['whatsapp_send_pdf'],
			'whatsapp_message_tpl' => sanitize_textarea_field( (string) ( $params['whatsapp_message_tpl'] ?? $current['whatsapp_message_tpl'] ) ),
		);

		update_option( 'restroflow_settings', $updated );

		return new WP_REST_Response( $updated, 200 );
	}
}
