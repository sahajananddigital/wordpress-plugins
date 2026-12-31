<?php
/**
 * Base REST API controller with shared namespace, permission, and nonce guards.
 *
 * @package RestroFlow\Api
 */

declare(strict_types=1);

namespace RestroFlow\Api;

use WP_REST_Controller;
use WP_REST_Request;

/**
 * Shared utilities for all RestroFlow v1 REST controllers.
 */
abstract class BaseController extends WP_REST_Controller {

	/**
	 * Constructor sets REST namespace.
	 */
	public function __construct() {
		$this->namespace = RESTROFLOW_REST_NAMESPACE;
	}

	/**
	 * Build a permission callback enforcing a capability and optional REST nonce check.
	 *
	 * @param string $capability Required capability slug.
	 * @return callable(WP_REST_Request): bool
	 */
	protected function require_cap( string $capability ): callable {
		return static function ( WP_REST_Request $request ) use ( $capability ): bool {
			$nonce = $request->get_header( 'X-WP-Nonce' );
			if ( null !== $nonce && '' !== $nonce && ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
				return false;
			}

			$allowed = is_user_logged_in() && current_user_can( $capability );

			/**
			 * Filters REST API permission evaluation for a RestroFlow endpoint.
			 *
			 * @param bool            $allowed    Whether the user is allowed.
			 * @param WP_REST_Request $request    Current REST request.
			 * @param string          $capability Required capability slug.
			 */
			return (bool) apply_filters( 'restroflow_rest_permissions', $allowed, $request, $capability );
		};
	}

	/**
	 * Sanitize a table status value.
	 *
	 * @param string $status Raw status string.
	 */
	protected function sanitize_table_status( string $status ): string {
		$allowed = array( 'vacant', 'occupied', 'billed', 'reserved' );
		$status  = sanitize_key( $status );

		return in_array( $status, $allowed, true ) ? $status : 'vacant';
	}

	/**
	 * Sanitize a KOT status value.
	 *
	 * @param string $status Raw status string.
	 */
	protected function sanitize_kot_status( string $status ): string {
		$allowed = array( 'pending', 'preparing', 'ready', 'served' );
		$status  = sanitize_key( $status );

		return in_array( $status, $allowed, true ) ? $status : 'pending';
	}
}
