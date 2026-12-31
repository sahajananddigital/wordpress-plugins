<?php
/**
 * Orders REST controller (unsettled orders, Delta KOTs, split settlement, PDF receipt).
 *
 * @package RestroFlow\Api
 */

declare(strict_types=1);

namespace RestroFlow\Api;

use RestroFlow\Addons\WhatsAppReceiptAddon;
use RestroFlow\Database\Schema;
use RestroFlow\Plugin;
use RestroFlow\Services\GstCalculator;
use RestroFlow\Services\PdfGenerator;
use RestroFlow\Services\ReceiptService;
use RestroFlow\Services\SplitPaymentValidator;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Exposes /orders, /orders/{id}, /orders/{id}/kot, /orders/{id}/settle, and /orders/{id}/receipt.pdf.
 */
final class OrdersController extends BaseController {

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/orders',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_open_orders' ),
					'permission_callback' => $this->require_cap( 'rf_access_pos' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_order' ),
					'permission_callback' => $this->require_cap( 'rf_create_order' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/orders/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_order' ),
					'permission_callback' => $this->require_cap( 'rf_access_pos' ),
				),
				array(
					'methods'             => 'PATCH,PUT',
					'callback'            => array( $this, 'update_order' ),
					'permission_callback' => $this->require_cap( 'rf_create_order' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/orders/(?P<id>\d+)/kot',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'fire_kot' ),
					'permission_callback' => $this->require_cap( 'rf_fire_kot' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/orders/(?P<id>\d+)/bill',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'mark_billed' ),
					'permission_callback' => $this->require_cap( 'rf_print_bill' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/orders/(?P<id>\d+)/settle',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'settle_order' ),
					'permission_callback' => $this->require_cap( 'rf_settle_order' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/orders/(?P<id>\d+)/receipt\.pdf',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'stream_pdf' ),
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * List open/unsettled orders (on-hold or pending).
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function list_open_orders( WP_REST_Request $request ): WP_REST_Response {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return new WP_REST_Response( array(), 200 );
		}

		$type_filter = sanitize_key( (string) $request->get_param( 'type' ) );
		$orders      = wc_get_orders(
			array(
				'status'  => array( 'on-hold', 'pending' ),
				'limit'   => 100,
				'orderby' => 'date',
				'order'   => 'DESC',
			)
		);

		$result = array();
		foreach ( $orders as $order ) {
			if ( ! $order instanceof \WC_Order ) {
				continue;
			}
			$raw_type   = (string) $order->get_meta( '_rf_order_type' );
			$order_type = '' !== $raw_type ? $raw_type : 'dine_in';
			if ( '' !== $type_filter && 'all' !== $type_filter && $order_type !== $type_filter ) {
				continue;
			}
			$result[] = $this->format_order( $order );
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Create a new unsettled order (on-hold) linked to a table or takeaway token.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function create_order( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! function_exists( 'wc_create_order' ) ) {
			return new WP_Error( 'restroflow_wc_missing', __( 'WooCommerce is required.', 'restroflow' ), array( 'status' => 500 ) );
		}

		$raw_order_type = sanitize_key( (string) $request->get_param( 'order_type' ) );
		$payload        = array(
			'order_type'     => '' !== $raw_order_type ? $raw_order_type : 'dine_in',
			'table_id'       => absint( $request->get_param( 'table_id' ) ),
			'table_name'     => sanitize_text_field( (string) $request->get_param( 'table_name' ) ),
			'customer_name'  => sanitize_text_field( (string) $request->get_param( 'customer_name' ) ),
			'customer_phone' => sanitize_text_field( (string) $request->get_param( 'customer_phone' ) ),
			'items'          => $request->get_param( 'items' ),
		);

		/**
		 * Filters incoming order creation payload.
		 *
		 * @param array<string, mixed> $payload Sanitized payload.
		 * @param WP_REST_Request      $request Raw request.
		 */
		$payload = (array) apply_filters( 'restroflow_order_payload', $payload, $request );

		$order = wc_create_order( array( 'status' => 'on-hold' ) );
		if ( is_wp_error( $order ) ) {
			return $order;
		}

		$order->update_meta_data( '_rf_order_source', 'pos' );
		$order->update_meta_data( '_rf_order_type', (string) $payload['order_type'] );
		$order->update_meta_data( '_rf_table_id', (int) $payload['table_id'] );
		$order->update_meta_data( '_rf_table_name', (string) $payload['table_name'] );
		$order->update_meta_data( '_rf_token_number', 'TKN-' . $order->get_id() );

		if ( '' !== (string) $payload['customer_name'] ) {
			$order->set_billing_first_name( (string) $payload['customer_name'] );
		}
		if ( '' !== (string) $payload['customer_phone'] ) {
			$order->set_billing_phone( (string) $payload['customer_phone'] );
		}

		if ( is_array( $payload['items'] ) ) {
			$this->append_items_to_order( $order, $payload['items'] );
		}

		$order->calculate_totals();
		$order->save();

		if ( (int) $payload['table_id'] > 0 ) {
			TablesController::set_table_status( (int) $payload['table_id'], 'occupied', $order->get_id() );
		}

		/**
		 * Fires after a new POS order is created.
		 *
		 * @param \WC_Order            $order   Created WooCommerce order.
		 * @param array<string, mixed> $payload Order payload.
		 */
		do_action( 'restroflow_order_created', $order, $payload );

		return new WP_REST_Response( $this->format_order( $order ), 201 );
	}

	/**
	 * Fetch a single order payload.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function get_order( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$order = wc_get_order( absint( $request->get_param( 'id' ) ) );
		if ( ! $order instanceof \WC_Order ) {
			return new WP_Error( 'restroflow_order_not_found', __( 'Order not found.', 'restroflow' ), array( 'status' => 404 ) );
		}

		return new WP_REST_Response( $this->format_order( $order ), 200 );
	}

	/**
	 * Update customer info, discount, or append new items to an open order.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function update_order( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$order = wc_get_order( absint( $request->get_param( 'id' ) ) );
		if ( ! $order instanceof \WC_Order ) {
			return new WP_Error( 'restroflow_order_not_found', __( 'Order not found.', 'restroflow' ), array( 'status' => 404 ) );
		}

		if ( ! $this->is_order_mutable( $order ) ) {
			return new WP_Error( 'restroflow_order_closed', __( 'Closed or settled orders cannot be modified.', 'restroflow' ), array( 'status' => 409 ) );
		}

		if ( null !== $request->get_param( 'customer_name' ) ) {
			$order->set_billing_first_name( sanitize_text_field( (string) $request->get_param( 'customer_name' ) ) );
		}
		if ( null !== $request->get_param( 'customer_phone' ) ) {
			$order->set_billing_phone( sanitize_text_field( (string) $request->get_param( 'customer_phone' ) ) );
		}
		if ( null !== $request->get_param( 'discount' ) && current_user_can( 'rf_apply_discount' ) ) {
			$discount = max( 0.0, (float) $request->get_param( 'discount' ) );
			$order->update_meta_data( '_rf_flat_discount', $discount );
		}

		$new_items = $request->get_param( 'items' );
		if ( is_array( $new_items ) && ! empty( $new_items ) ) {
			$this->append_items_to_order( $order, $new_items );
		}

		$order->calculate_totals();
		$order->save();

		/**
		 * Fires after a POS order is updated.
		 *
		 * @param \WC_Order $order Updated WooCommerce order.
		 */
		do_action( 'restroflow_order_updated', $order );

		return new WP_REST_Response( $this->format_order( $order ), 200 );
	}

	/**
	 * Fire a Delta KOT containing ONLY newly added (unsent) items.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function fire_kot( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$order = wc_get_order( absint( $request->get_param( 'id' ) ) );
		if ( ! $order instanceof \WC_Order ) {
			return new WP_Error( 'restroflow_order_not_found', __( 'Order not found.', 'restroflow' ), array( 'status' => 404 ) );
		}

		if ( ! $this->is_order_mutable( $order ) ) {
			return new WP_Error( 'restroflow_order_closed', __( 'Cannot fire KOT for a closed or settled order.', 'restroflow' ), array( 'status' => 409 ) );
		}

		// Optionally append freshly submitted draft items right before firing KOT.
		$draft_items = $request->get_param( 'items' );
		if ( is_array( $draft_items ) && ! empty( $draft_items ) ) {
			$this->append_items_to_order( $order, $draft_items );
			$order->calculate_totals();
			$order->save();
		}

		$delta_items = array();
		$unsent_objs = array();
		$raw_station = sanitize_key( (string) $request->get_param( 'station' ) );
		$station     = '' !== $raw_station ? $raw_station : 'main';

		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			if ( '1' === (string) $item->get_meta( '_rf_kot_sent' ) ) {
				continue;
			}

			$item_station  = (string) $item->get_meta( '_rf_station' );
			$delta_items[] = array(
				'item_id' => $item->get_id(),
				'name'    => $item->get_name(),
				'qty'     => $item->get_quantity(),
				'note'    => (string) $item->get_meta( '_rf_note' ),
				'station' => '' !== $item_station ? $item_station : $station,
			);
			$unsent_objs[] = $item;
		}

		if ( empty( $delta_items ) ) {
			return new WP_Error( 'restroflow_no_new_items', __( 'No new items to send to kitchen.', 'restroflow' ), array( 'status' => 400 ) );
		}

		/**
		 * Filters the delta KOT items array before inserting into rf_kots.
		 *
		 * @param array<int, array<string, mixed>> $delta_items Newly added items only.
		 * @param \WC_Order                        $order       WooCommerce order.
		 */
		$delta_items = (array) apply_filters( 'restroflow_kot_items', $delta_items, $order );

		$kot_row = self::insert_kot_row( $order->get_id(), $station, $delta_items );

		foreach ( $unsent_objs as $item_obj ) {
			$item_obj->update_meta_data( '_rf_kot_sent', '1' );
			$item_obj->update_meta_data( '_rf_kot_number', (string) $kot_row['kot_number'] );
			$item_obj->save();
		}

		$table_id = (int) $order->get_meta( '_rf_table_id' );
		if ( $table_id > 0 ) {
			TablesController::set_table_status( $table_id, 'occupied', $order->get_id() );
		}

		/**
		 * Fires after a Delta KOT row is created.
		 *
		 * @param array<string, mixed> $kot_row KOT row data.
		 * @param \WC_Order            $order   WooCommerce order.
		 */
		do_action( 'restroflow_kot_created', $kot_row, $order );

		return new WP_REST_Response(
			array(
				'kot'   => $kot_row,
				'order' => $this->format_order( $order ),
			),
			201
		);
	}

	/**
	 * Mark the table as billed (proforma printed).
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function mark_billed( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$order = wc_get_order( absint( $request->get_param( 'id' ) ) );
		if ( ! $order instanceof \WC_Order ) {
			return new WP_Error( 'restroflow_order_not_found', __( 'Order not found.', 'restroflow' ), array( 'status' => 404 ) );
		}

		if ( ! $this->is_order_mutable( $order ) ) {
			return new WP_Error( 'restroflow_order_closed', __( 'Cannot mark a closed order as billed.', 'restroflow' ), array( 'status' => 409 ) );
		}

		$table_id = (int) $order->get_meta( '_rf_table_id' );
		if ( $table_id > 0 ) {
			TablesController::set_table_status( $table_id, 'billed', $order->get_id() );
		}

		$hash     = WhatsAppReceiptAddon::generate_hash( $order->get_id(), $order->get_order_key() );
		$bill_url = WhatsAppReceiptAddon::get_bill_url( $order->get_id(), $hash );
		$pdf_url  = WhatsAppReceiptAddon::get_pdf_url( $order->get_id(), $hash );
		$order->update_meta_data( '_rf_bill_hash', $hash );
		$order->update_meta_data( '_rf_bill_url', $bill_url );
		$order->update_meta_data( '_rf_pdf_url', $pdf_url );
		$order->save();

		$receipt             = ( new ReceiptService() )->get_receipt_data( $order );
		$receipt['bill_url'] = $bill_url;
		$receipt['pdf_url']  = $pdf_url;

		return new WP_REST_Response( $receipt, 200 );
	}

	/**
	 * Settle an order with split payment validation.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function settle_order( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$order = wc_get_order( absint( $request->get_param( 'id' ) ) );
		if ( ! $order instanceof \WC_Order ) {
			return new WP_Error( 'restroflow_order_not_found', __( 'Order not found.', 'restroflow' ), array( 'status' => 404 ) );
		}

		if ( ! $this->is_order_mutable( $order ) ) {
			return new WP_Error( 'restroflow_already_settled', __( 'This order has already been settled or closed.', 'restroflow' ), array( 'status' => 409 ) );
		}

		$payments = $request->get_param( 'payments' );
		if ( ! is_array( $payments ) ) {
			return new WP_Error( 'restroflow_invalid_payments', __( 'Payments array is required.', 'restroflow' ), array( 'status' => 400 ) );
		}

		$discount    = max( 0.0, (float) $order->get_meta( '_rf_flat_discount' ) );
		$order_total = max( 0.0, round( (float) $order->get_total() - $discount, 2 ) );

		$validator  = new SplitPaymentValidator();
		$validation = $validator->validate( $order_total, $payments );

		if ( ! $validation['valid'] ) {
			return new WP_Error( 'restroflow_payment_short', $validation['error'], array( 'status' => 400 ) );
		}

		$breakdown = array(
			'order_total'     => $order_total,
			'payments'        => $validation['normalized'],
			'change_returned' => $validation['change_returned'],
			'settled_by'      => get_current_user_id(),
			'settled_at'      => current_time( 'mysql' ),
		);

		/**
		 * Fires right before an order is marked completed.
		 *
		 * @param \WC_Order            $order     WooCommerce order.
		 * @param array<string, mixed> $breakdown Split payment breakdown.
		 */
		do_action( 'restroflow_before_order_settle', $order, $breakdown );

		$order->update_meta_data( '_rf_payments', $breakdown );
		$order->set_status( 'completed', __( 'Settled via RestroFlow POS.', 'restroflow' ) );
		$order->save();

		$table_id = (int) $order->get_meta( '_rf_table_id' );
		if ( $table_id > 0 ) {
			TablesController::set_table_status( $table_id, 'vacant', 0 );
		}

		/**
		 * Fires after an order is fully settled and marked completed.
		 *
		 * @param \WC_Order            $order     WooCommerce order.
		 * @param array<string, mixed> $breakdown Split payment breakdown.
		 */
		do_action( 'restroflow_order_settled', $order, $breakdown );

		return new WP_REST_Response(
			array(
				'order'        => $this->format_order( $order ),
				'payments'     => $breakdown,
				'bill_url'     => (string) $order->get_meta( '_rf_bill_url' ),
				'pdf_url'      => (string) $order->get_meta( '_rf_pdf_url' ),
				'wa_share_url' => (string) $order->get_meta( '_rf_wa_share_url' ),
			),
			200
		);
	}

	/**
	 * Stream a signed receipt PDF for A4 or 80mm thermal format.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function stream_pdf( WP_REST_Request $request ): void {
		$order_id   = absint( $request->get_param( 'id' ) );
		$hash       = sanitize_text_field( (string) $request->get_param( 'hash' ) );
		$raw_format = sanitize_key( (string) $request->get_param( 'format' ) );
		$format     = '' !== $raw_format ? $raw_format : '80mm';

		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
		if ( ! $order instanceof \WC_Order ) {
			status_header( 404 );
			echo esc_html__( 'Order not found.', 'restroflow' );
			exit;
		}

		$is_cashier = is_user_logged_in() && current_user_can( 'rf_access_pos' );
		$valid_hash = WhatsAppReceiptAddon::verify_hash( $order->get_id(), $order->get_order_key(), $hash );

		if ( ! $is_cashier && ! $valid_hash ) {
			status_header( 403 );
			echo esc_html__( 'Invalid receipt signature.', 'restroflow' );
			exit;
		}

		$receipt = ( new ReceiptService() )->get_receipt_data( $order );
		$bytes   = ( new PdfGenerator() )->generate( $receipt, in_array( $format, array( '58mm', '80mm', 'a4' ), true ) ? $format : '80mm' );

		nocache_headers();
		status_header( 200 );
		$safe_filename = sanitize_file_name( 'restroflow-bill-' . $order->get_order_number() . '.pdf' );
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . $safe_filename . '"' );
		header( 'Content-Length: ' . strlen( $bytes ) );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $bytes;
		exit;
	}

	/**
	 * Append product/variation line items to a WooCommerce order as unsent draft items.
	 *
	 * @param \WC_Order                        $order WooCommerce order.
	 * @param array<int, array<string, mixed>> $items Line item payloads.
	 */
	private function append_items_to_order( \WC_Order $order, array $items ): void {
		foreach ( $items as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$product_id   = absint( $row['variation_id'] ?? $row['product_id'] ?? 0 );
			$quantity     = max( 1, absint( $row['qty'] ?? 1 ) );
			$note         = sanitize_text_field( (string) ( $row['note'] ?? '' ) );
			$station      = sanitize_key( (string) ( $row['station'] ?? 'main' ) );
			$custom_price = isset( $row['price'] ) ? (float) $row['price'] : null;

			$product = $product_id > 0 && function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : false;
			if ( $product instanceof \WC_Product && 'publish' === $product->get_status() ) {
				$item_id = $order->add_product( $product, $quantity );
				$item    = $order->get_item( $item_id );
				if ( $item instanceof \WC_Order_Item_Product ) {
					$item->update_meta_data( '_rf_kot_sent', '0' );
					$item->update_meta_data( '_rf_note', $note );
					$item->update_meta_data( '_rf_station', $station );
					$item->save();
				}
			} elseif ( null !== $custom_price && ! empty( $row['name'] ) && current_user_can( 'rf_manage_settings' ) ) {
				$safe_price = max( 0.0, $custom_price );
				$fee        = new \WC_Order_Item_Product();
				$fee->set_name( sanitize_text_field( (string) $row['name'] ) );
				$fee->set_quantity( $quantity );
				$fee->set_subtotal( (string) ( $safe_price * $quantity ) );
				$fee->set_total( (string) ( $safe_price * $quantity ) );
				$fee->update_meta_data( '_rf_kot_sent', '0' );
				$fee->update_meta_data( '_rf_note', $note );
				$fee->update_meta_data( '_rf_station', $station );
				$order->add_item( $fee );
			}
		}
	}

	/**
	 * Check whether an order is still open and eligible for mutations or settlement.
	 *
	 * @param \WC_Order $order WooCommerce order.
	 */
	private function is_order_mutable( \WC_Order $order ): bool {
		return in_array( $order->get_status(), array( 'on-hold', 'pending' ), true );
	}

	/**
	 * Insert a new KOT record into rf_kots and return its structured representation.
	 *
	 * @param int                              $order_id WooCommerce order ID.
	 * @param string                           $station  Kitchen station slug.
	 * @param array<int, array<string, mixed>> $items    Items included in this KOT.
	 * @return array<string, mixed>
	 */
	public static function insert_kot_row( int $order_id, string $station, array $items ): array {
		global $wpdb;

		$table = Schema::kots_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$next_num = (int) $wpdb->get_var( "SELECT COALESCE(MAX(kot_number), 0) + 1 FROM {$table}" );
		if ( $next_num <= 0 ) {
			$next_num = 1;
		}

		$now        = current_time( 'mysql' );
		$items_json = (string) wp_json_encode( array_values( $items ) );

		$clean_station = sanitize_key( '' !== $station ? $station : 'main' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
			array(
				'kot_number' => $next_num,
				'order_id'   => $order_id,
				'station'    => $clean_station,
				'items_json' => $items_json,
				'status'     => 'pending',
				'printed_at' => $now,
				'created_at' => $now,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		return array(
			'id'         => (int) $wpdb->insert_id,
			'kot_number' => $next_num,
			'order_id'   => $order_id,
			'station'    => $clean_station,
			'items'      => array_values( $items ),
			'status'     => 'pending',
			'printed_at' => $now,
			'created_at' => $now,
		);
	}

	/**
	 * Format a WooCommerce order for the React POS UI.
	 *
	 * @param \WC_Order $order WooCommerce order.
	 * @return array<string, mixed>
	 */
	private function format_order( \WC_Order $order ): array {
		$settings    = Plugin::get_settings();
		$discount    = (float) $order->get_meta( '_rf_flat_discount' );
		$items       = array();
		$items_total = 0.0;

		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$line_total   = (float) $item->get_total() + (float) $item->get_total_tax();
			$items_total += $line_total;
			$item_station = (string) $item->get_meta( '_rf_station' );
			$items[]      = array(
				'id'           => $item->get_id(),
				'product_id'   => $item->get_product_id(),
				'variation_id' => $item->get_variation_id(),
				'name'         => $item->get_name(),
				'qty'          => $item->get_quantity(),
				'price'        => $item->get_quantity() > 0 ? round( $line_total / $item->get_quantity(), 2 ) : $line_total,
				'total'        => round( $line_total, 2 ),
				'note'         => (string) $item->get_meta( '_rf_note' ),
				'station'      => '' !== $item_station ? $item_station : 'main',
				'kot_sent'     => '1' === (string) $item->get_meta( '_rf_kot_sent' ),
			);
		}

		$gst_enabled = ! isset( $settings['gst_enabled'] ) || (bool) $settings['gst_enabled'];
		$gst         = ( new GstCalculator() )->calculate(
			$items_total,
			$gst_enabled ? (float) ( $settings['default_gst_rate'] ?? 5.0 ) : 0.0,
			(bool) ( $settings['gst_inclusive'] ?? true ),
			$discount
		);

		$raw_payments = $order->get_meta( '_rf_payments' );
		$raw_type     = (string) $order->get_meta( '_rf_order_type' );

		return array(
			'id'             => $order->get_id(),
			'order_number'   => $order->get_order_number(),
			'token_number'   => (string) $order->get_meta( '_rf_token_number' ),
			'status'         => $order->get_status(),
			'order_type'     => '' !== $raw_type ? $raw_type : 'dine_in',
			'table_id'       => (int) $order->get_meta( '_rf_table_id' ),
			'table_name'     => (string) $order->get_meta( '_rf_table_name' ),
			'customer_name'  => $order->get_billing_first_name(),
			'customer_phone' => $order->get_billing_phone(),
			'items'          => $items,
			'gst'            => $gst,
			'grand_total'    => $gst['grand_total'],
			'payments'       => is_array( $raw_payments ) ? $raw_payments : null,
			'bill_url'       => (string) $order->get_meta( '_rf_bill_url' ),
			'pdf_url'        => (string) $order->get_meta( '_rf_pdf_url' ),
			'wa_share_url'   => (string) $order->get_meta( '_rf_wa_share_url' ),
			'created_at'     => $order->get_date_created() ? $order->get_date_created()->date_i18n( 'c' ) : '',
		);
	}
}
