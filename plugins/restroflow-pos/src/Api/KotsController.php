<?php
/**
 * KOT REST controller powering the Kitchen Display System (/kds/).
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
 * Exposes GET /kots and PATCH /kots/{id}.
 */
final class KotsController extends BaseController {

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/kots',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_kots' ),
					'permission_callback' => $this->require_cap( 'rf_view_kds' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/kots/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'PATCH,PUT',
					'callback'            => array( $this, 'update_kot_status' ),
					'permission_callback' => $this->require_cap( 'rf_view_kds' ),
				),
			)
		);
	}

	/**
	 * List KOT rows filtered by comma-separated status list.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function list_kots( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$raw_status = sanitize_text_field( (string) $request->get_param( 'status' ) );
		if ( '' === $raw_status ) {
			$raw_status = 'pending,preparing';
		}
		$statuses = array();
		foreach ( explode( ',', $raw_status ) as $part ) {
			$clean = $this->sanitize_kot_status( $part );
			if ( ! in_array( $clean, $statuses, true ) ) {
				$statuses[] = $clean;
			}
		}

		if ( empty( $statuses ) ) {
			$statuses = array( 'pending', 'preparing' );
		}

		$table        = Schema::kots_table();
		$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, kot_number, order_id, station, items_json, status, printed_at, created_at FROM {$table} WHERE status IN ({$placeholders}) ORDER BY created_at ASC", ...$statuses ), ARRAY_A );

		$tz     = wp_timezone();
		$now_ts = ( new \DateTimeImmutable( 'now', $tz ) )->getTimestamp();
		$result = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$order_id   = (int) $row['order_id'];
				$table_name = '';
				if ( function_exists( 'wc_get_order' ) ) {
					$order = wc_get_order( $order_id );
					if ( $order instanceof \WC_Order ) {
						$raw_tbl    = (string) $order->get_meta( '_rf_table_name' );
						$table_name = '' !== $raw_tbl ? $raw_tbl : (string) $order->get_meta( '_rf_token_number' );
					}
				}
				$created_dt = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', (string) $row['created_at'], $tz );
				$elapsed    = $created_dt instanceof \DateTimeImmutable ? max( 0, $now_ts - $created_dt->getTimestamp() ) : 0;
				$decoded    = json_decode( (string) $row['items_json'], true );
				$result[]   = array(
					'id'              => (int) $row['id'],
					'kot_number'      => (int) $row['kot_number'],
					'order_id'        => $order_id,
					'table_name'      => $table_name,
					'station'         => (string) $row['station'],
					'items'           => is_array( $decoded ) ? $decoded : array(),
					'status'          => (string) $row['status'],
					'printed_at'      => (string) $row['printed_at'],
					'created_at'      => (string) $row['created_at'],
					'elapsed_seconds' => $elapsed,
				);
			}
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Update KOT status (pending -> preparing -> ready -> served).
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function update_kot_status( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		global $wpdb;

		$id     = absint( $request->get_param( 'id' ) );
		$status = $this->sanitize_kot_status( (string) $request->get_param( 'status' ) );
		$table  = Schema::kots_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$old_status = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$table} WHERE id = %d", $id ) );
		if ( null === $old_status ) {
			return new WP_Error( 'restroflow_kot_not_found', __( 'KOT ticket not found.', 'restroflow' ), array( 'status' => 404 ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array( 'status' => $status ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);

		/**
		 * Fires after a KOT ticket transitions status.
		 *
		 * @param int    $id         KOT record ID.
		 * @param string $status     New status.
		 * @param string $old_status Previous status.
		 */
		do_action( 'restroflow_kot_status_changed', $id, $status, (string) $old_status );

		return new WP_REST_Response(
			array(
				'id'     => $id,
				'status' => $status,
			),
			200
		);
	}
}
