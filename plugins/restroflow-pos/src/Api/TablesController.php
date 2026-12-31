<?php
/**
 * Tables REST controller managing rf_tables.
 *
 * @package RestroFlow\Api
 */

declare(strict_types=1);

namespace RestroFlow\Api;

use RestroFlow\Database\Schema;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Exposes CRUD & status endpoints under /wp-json/restroflow/v1/tables.
 */
final class TablesController extends BaseController {

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/tables',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_tables' ),
					'permission_callback' => $this->require_cap( 'rf_access_pos' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_table' ),
					'permission_callback' => $this->require_cap( 'rf_manage_settings' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/tables/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'PATCH,PUT',
					'callback'            => array( $this, 'update_table' ),
					'permission_callback' => $this->require_cap( 'rf_manage_tables' ),
				),
			)
		);
	}

	/**
	 * List all dining tables ordered by floor and name.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function list_tables( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );
		global $wpdb;

		$table = Schema::tables_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT id, floor_name, table_name, capacity, status, current_order_id, updated_at FROM {$table} ORDER BY floor_name ASC, id ASC", ARRAY_A );

		$formatted = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$formatted[] = array(
					'id'               => (int) $row['id'],
					'floor_name'       => (string) $row['floor_name'],
					'table_name'       => (string) $row['table_name'],
					'capacity'         => (int) $row['capacity'],
					'status'           => (string) $row['status'],
					'current_order_id' => (int) $row['current_order_id'],
					'updated_at'       => (string) $row['updated_at'],
				);
			}
		}

		return new WP_REST_Response( $formatted, 200 );
	}

	/**
	 * Create a new restaurant table.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function create_table( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		global $wpdb;

		$raw_floor  = sanitize_text_field( (string) $request->get_param( 'floor_name' ) );
		$floor_name = '' !== $raw_floor ? $raw_floor : 'Main Hall';
		$table_name = sanitize_text_field( (string) $request->get_param( 'table_name' ) );
		$raw_cap    = absint( $request->get_param( 'capacity' ) );
		$capacity   = max( 1, $raw_cap > 0 ? $raw_cap : 4 );

		if ( '' === $table_name ) {
			return new WP_Error( 'restroflow_invalid_table', __( 'Table name is required.', 'restroflow' ), array( 'status' => 400 ) );
		}

		$table = Schema::tables_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			$table,
			array(
				'floor_name'       => $floor_name,
				'table_name'       => $table_name,
				'capacity'         => $capacity,
				'status'           => 'vacant',
				'current_order_id' => 0,
				'updated_at'       => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%d', '%s', '%d', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'restroflow_table_exists', __( 'Could not create table (it may already exist).', 'restroflow' ), array( 'status' => 409 ) );
		}

		return new WP_REST_Response(
			array(
				'id'               => (int) $wpdb->insert_id,
				'floor_name'       => $floor_name,
				'table_name'       => $table_name,
				'capacity'         => $capacity,
				'status'           => 'vacant',
				'current_order_id' => 0,
			),
			201
		);
	}

	/**
	 * Update table status or metadata.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function update_table( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		global $wpdb;

		$id    = absint( $request->get_param( 'id' ) );
		$table = Schema::tables_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		if ( ! is_array( $existing ) ) {
			return new WP_Error( 'restroflow_table_not_found', __( 'Table not found.', 'restroflow' ), array( 'status' => 404 ) );
		}

		$new_status = null !== $request->get_param( 'status' )
			? $this->sanitize_table_status( (string) $request->get_param( 'status' ) )
			: (string) $existing['status'];

		$order_id = null !== $request->get_param( 'current_order_id' )
			? absint( $request->get_param( 'current_order_id' ) )
			: (int) $existing['current_order_id'];

		$existing_order_id = (int) $existing['current_order_id'];
		$is_detaching      = $existing_order_id > 0 && ( 0 === $order_id || 'vacant' === $new_status );
		if ( $is_detaching && ! current_user_can( 'rf_void_order' ) && function_exists( 'wc_get_order' ) ) {
			$linked = wc_get_order( $existing_order_id );
			if ( $linked instanceof \WC_Order && in_array( $linked->get_status(), array( 'on-hold', 'pending' ), true ) ) {
				return new WP_Error(
					'restroflow_table_has_open_order',
					__( 'Cannot vacate a table with an active open order.', 'restroflow' ),
					array( 'status' => 409 )
				);
			}
		}

		self::set_table_status( $id, $new_status, $order_id );

		return new WP_REST_Response(
			array(
				'id'               => $id,
				'status'           => $new_status,
				'current_order_id' => $order_id,
			),
			200
		);
	}

	/**
	 * Update a table row status and fire restroflow_table_status_changed.
	 *
	 * @param int    $table_id Table ID.
	 * @param string $status   New status.
	 * @param int    $order_id Linked WooCommerce order ID (0 when vacant).
	 */
	public static function set_table_status( int $table_id, string $status, int $order_id = 0 ): void {
		global $wpdb;

		if ( $table_id <= 0 ) {
			return;
		}

		$table = Schema::tables_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$old_status = (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$table} WHERE id = %d", $table_id ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'status'           => $status,
				'current_order_id' => $order_id,
				'updated_at'       => current_time( 'mysql' ),
			),
			array( 'id' => $table_id ),
			array( '%s', '%d', '%s' ),
			array( '%d' )
		);

		/**
		 * Fires when a restaurant table's status changes.
		 *
		 * @param int    $table_id   Table ID.
		 * @param string $status     New status.
		 * @param string $old_status Previous status.
		 * @param int    $order_id   Linked order ID.
		 */
		do_action( 'restroflow_table_status_changed', $table_id, $status, $old_status, $order_id );
	}
}
