<?php
/**
 * Day-End & Date-Range Sales + Item-Wise Reports REST controller.
 *
 * @package RestroFlow\Api
 */

declare(strict_types=1);

namespace RestroFlow\Api;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Exposes GET /wp-json/restroflow/v1/reports/day-end (supports ?date=, ?start_date=, ?end_date=, ?product_id=).
 */
final class ReportsController extends BaseController {

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/reports/day-end',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'day_end_summary' ),
					'permission_callback' => $this->require_cap( 'rf_view_reports' ),
				),
			)
		);
	}

	/**
	 * Aggregate settled orders across a date range grouped by payment mode and menu item.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function day_end_summary( WP_REST_Request $request ): WP_REST_Response {
		$today         = current_time( 'Y-m-d' );
		$raw_date      = sanitize_text_field( (string) $request->get_param( 'date' ) );
		$raw_start     = sanitize_text_field( (string) $request->get_param( 'start_date' ) );
		$raw_end       = sanitize_text_field( (string) $request->get_param( 'end_date' ) );
		$selected_pid  = absint( $request->get_param( 'product_id' ) );
		$selected_key  = sanitize_text_field( (string) $request->get_param( 'item_key' ) );
		$has_filter    = $selected_pid > 0 || '' !== $selected_key;
		$fallback_date = '' !== $raw_date ? $raw_date : $today;
		$start_date    = $this->sanitize_date( '' !== $raw_start ? $raw_start : $fallback_date, $today );
		$end_date      = $this->sanitize_date( '' !== $raw_end ? $raw_end : $start_date, $start_date );

		if ( $start_date > $end_date ) {
			$swap       = $start_date;
			$start_date = $end_date;
			$end_date   = $swap;
		}

		$start_dt = \DateTimeImmutable::createFromFormat( 'Y-m-d', $start_date );
		$end_dt   = \DateTimeImmutable::createFromFormat( 'Y-m-d', $end_date );
		if ( $start_dt instanceof \DateTimeImmutable && $end_dt instanceof \DateTimeImmutable && $start_dt->diff( $end_dt )->days > 366 ) {
			$start_date = $end_dt->modify( '-366 days' )->format( 'Y-m-d' );
		}

		$summary = array(
			'date'                => $end_date,
			'start_date'          => $start_date,
			'end_date'            => $end_date,
			'selected_product_id' => $selected_pid,
			'selected_item_key'   => $selected_key,
			'order_count'         => 0,
			'total_items_sold'    => 0,
			'gross_sales'         => 0.0,
			'change_total'        => 0.0,
			'cash_total'          => 0.0,
			'online_total'        => 0.0,
			'by_payment_mode'     => array(
				'cash'   => 0.0,
				'upi'    => 0.0,
				'card'   => 0.0,
				'online' => 0.0,
			),
			'available_items'     => array(),
			'items_sold'          => array(),
			'orders'              => array(),
		);

		if ( ! function_exists( 'wc_get_orders' ) ) {
			return new WP_REST_Response( $summary, 200 );
		}

		$orders = wc_get_orders(
			array(
				'status'       => array( 'completed' ),
				'date_created' => $start_date . '...' . $end_date,
				'limit'        => -1,
				'orderby'      => 'date',
				'order'        => 'DESC',
			)
		);

		$items_map = array();

		foreach ( $orders as $order ) {
			if ( ! $order instanceof \WC_Order ) {
				continue;
			}
			$breakdown = $order->get_meta( '_rf_payments' );
			if ( ! is_array( $breakdown ) ) {
				continue;
			}

			$order_matches_item = ! $has_filter;
			$order_item_rows    = array();

			foreach ( $order->get_items() as $item ) {
				if ( ! $item instanceof \WC_Order_Item_Product ) {
					continue;
				}
				$pid  = (int) $item->get_product_id();
				$name = $item->get_name();
				$qty  = (int) $item->get_quantity();
				$amt  = round( (float) $item->get_total() + (float) $item->get_total_tax(), 2 );
				$key  = $pid > 0 ? 'p:' . $pid : 'n:' . strtolower( $name );

				if ( ! isset( $items_map[ $key ] ) ) {
					$items_map[ $key ] = array(
						'item_key'   => $key,
						'product_id' => $pid,
						'name'       => $name,
						'qty'        => 0,
						'total'      => 0.0,
					);
				}

				$items_map[ $key ]['qty']  += $qty;
				$items_map[ $key ]['total'] = round( $items_map[ $key ]['total'] + $amt, 2 );
				$matches                    = ( '' !== $selected_key && $key === $selected_key ) || ( $selected_pid > 0 && $pid === $selected_pid );
				$order_item_rows[]          = array(
					'matches' => $matches,
					'qty'     => $qty,
					'amt'     => $amt,
				);

				if ( $has_filter && $matches ) {
					$order_matches_item = true;
				}
			}

			if ( ! $order_matches_item ) {
				continue;
			}

			++$summary['order_count'];

			if ( $has_filter ) {
				$filtered_total = 0.0;
				foreach ( $order_item_rows as $row ) {
					if ( $row['matches'] ) {
						$filtered_total              += $row['amt'];
						$summary['total_items_sold'] += $row['qty'];
					}
				}
				$summary['gross_sales'] = round( $summary['gross_sales'] + $filtered_total, 2 );
			} else {
				$summary['gross_sales']  = round( $summary['gross_sales'] + (float) ( $breakdown['order_total'] ?? $order->get_total() ), 2 );
				$summary['change_total'] = round( $summary['change_total'] + (float) ( $breakdown['change_returned'] ?? 0 ), 2 );
				foreach ( $order_item_rows as $row ) {
					$summary['total_items_sold'] += $row['qty'];
				}
			}

			$order_modes = array();
			if ( isset( $breakdown['payments'] ) && is_array( $breakdown['payments'] ) ) {
				foreach ( $breakdown['payments'] as $payment ) {
					$mode          = strtolower( (string) ( $payment['mode'] ?? '' ) );
					$amount        = (float) ( $payment['amount'] ?? 0 );
					$order_modes[] = $mode;
					if ( ! $has_filter ) {
						if ( ! isset( $summary['by_payment_mode'][ $mode ] ) ) {
							$summary['by_payment_mode'][ $mode ] = 0.0;
						}
						$summary['by_payment_mode'][ $mode ] = round( $summary['by_payment_mode'][ $mode ] + $amount, 2 );
					}
				}
			}

			if ( count( $summary['orders'] ) < 100 ) {
				$raw_tbl             = (string) $order->get_meta( '_rf_table_name' );
				$summary['orders'][] = array(
					'id'           => $order->get_id(),
					'order_number' => $order->get_order_number(),
					'date'         => $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m-d H:i' ) : '',
					'table_name'   => '' !== $raw_tbl ? $raw_tbl : (string) $order->get_meta( '_rf_token_number' ),
					'total'        => round( (float) ( $breakdown['order_total'] ?? $order->get_total() ), 2 ),
					'modes'        => array_values( array_unique( $order_modes ) ),
				);
			}
		}

		$available = array();
		$filtered  = array();

		foreach ( $items_map as $row ) {
			$row['avg_price'] = $row['qty'] > 0 ? round( $row['total'] / $row['qty'], 2 ) : 0.0;
			$available[]      = array(
				'item_key'   => $row['item_key'],
				'product_id' => $row['product_id'],
				'name'       => $row['name'],
			);
			$row_matches      = ( '' !== $selected_key && $row['item_key'] === $selected_key ) || ( $selected_pid > 0 && $row['product_id'] === $selected_pid );
			if ( ! $has_filter || $row_matches ) {
				$filtered[] = $row;
			}
		}

		usort(
			$filtered,
			static fn( array $a, array $b ): int => $b['total'] <=> $a['total']
		);
		usort(
			$available,
			static fn( array $a, array $b ): int => strcmp( $a['name'], $b['name'] )
		);

		$summary['available_items'] = $available;
		$summary['items_sold']      = $filtered;
		$summary['cash_total']      = round( (float) ( $summary['by_payment_mode']['cash'] ?? 0 ), 2 );
		$summary['online_total']    = round(
			(float) ( $summary['by_payment_mode']['upi'] ?? 0 ) +
			(float) ( $summary['by_payment_mode']['card'] ?? 0 ) +
			(float) ( $summary['by_payment_mode']['online'] ?? 0 ),
			2
		);

		/**
		 * Filters the computed Day-End / Date-Range summary payload.
		 *
		 * @param array<string, mixed> $summary Aggregated metrics.
		 * @param string               $date    End date string (Y-m-d).
		 */
		$summary = (array) apply_filters( 'restroflow_day_end_summary', $summary, $end_date );

		return new WP_REST_Response( $summary, 200 );
	}

	/**
	 * Validate YYYY-MM-DD format safely.
	 *
	 * @param string $value    Candidate date string.
	 * @param string $fallback Default date if invalid.
	 */
	private function sanitize_date( string $value, string $fallback ): string {
		if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return $value;
		}
		return $fallback;
	}
}
