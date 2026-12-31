<?php
/**
 * Receipt builder, UPI QR string generator, and thermal HTML templates.
 *
 * @package RestroFlow\Services
 */

declare(strict_types=1);

namespace RestroFlow\Services;

use RestroFlow\Plugin;

/**
 * Generates structured receipt payloads, UPI URIs, and printable 58mm/80mm HTML.
 */
final class ReceiptService {

	/**
	 * Build a dynamic UPI payment URI.
	 *
	 * @param string $upi_id       Merchant VPA (e.g. store@upi).
	 * @param string $store_name   Display store name.
	 * @param float  $amount       Amount due.
	 * @param string $order_number Order number/reference.
	 */
	public static function build_upi_uri( string $upi_id, string $store_name, float $amount, string $order_number ): string {
		$params = array(
			'pa' => $upi_id,
			'pn' => $store_name,
			'am' => number_format( max( 0.0, $amount ), 2, '.', '' ),
			'tr' => $order_number,
			'cu' => 'INR',
		);

		$uri = 'upi://pay?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters the generated UPI QR URI string.
			 *
			 * @param string $uri          UPI payment URI.
			 * @param string $upi_id       Merchant VPA.
			 * @param float  $amount       Amount to collect.
			 * @param string $order_number Order reference number.
			 */
			$uri = (string) apply_filters( 'restroflow_upi_qr_string', $uri, $upi_id, $amount, $order_number );
		}

		return $uri;
	}

	/**
	 * Build normalized receipt data from a WooCommerce order.
	 *
	 * @param \WC_Order $order WooCommerce order instance.
	 * @return array<string, mixed>
	 */
	public function get_receipt_data( \WC_Order $order ): array {
		$settings    = Plugin::get_settings();
		$gst_calc    = new GstCalculator();
		$discount    = (float) $order->get_discount_total();
		$items       = array();
		$items_total = 0.0;

		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$line_total   = (float) $item->get_total() + (float) $item->get_total_tax();
			$items_total += $line_total;
			$items[]      = array(
				'name'  => $item->get_name(),
				'qty'   => $item->get_quantity(),
				'price' => $item->get_quantity() > 0 ? round( $line_total / $item->get_quantity(), 2 ) : $line_total,
				'total' => round( $line_total, 2 ),
				'note'  => (string) $item->get_meta( '_rf_note' ),
			);
		}

		$gst_enabled   = ! isset( $settings['gst_enabled'] ) || (bool) $settings['gst_enabled'];
		$gst_breakdown = $gst_calc->calculate(
			$items_total > 0.0 ? $items_total : (float) $order->get_total(),
			$gst_enabled ? (float) ( $settings['default_gst_rate'] ?? 5.0 ) : 0.0,
			(bool) ( $settings['gst_inclusive'] ?? true ),
			$discount
		);

		$payments_meta = $order->get_meta( '_rf_payments' );
		if ( ! is_array( $payments_meta ) ) {
			$payments_meta = array();
		}

		$paid_total = 0.0;
		if ( isset( $payments_meta['payments'] ) && is_array( $payments_meta['payments'] ) ) {
			foreach ( $payments_meta['payments'] as $payment ) {
				$paid_total += (float) ( $payment['amount'] ?? 0 );
			}
		}

		$grand_total = (float) $order->get_total();
		$balance_due = max( 0.0, round( $grand_total - $paid_total, 2 ) );
		$upi_id      = (string) ( $settings['upi_id'] ?? '' );
		$store_name  = (string) ( $settings['store_name'] ?? '' );

		$raw_type = (string) $order->get_meta( '_rf_order_type' );
		$data     = array(
			'order_id'       => $order->get_id(),
			'order_number'   => $order->get_order_number(),
			'status'         => $order->get_status(),
			'table_name'     => (string) $order->get_meta( '_rf_table_name' ),
			'order_type'     => '' !== $raw_type ? $raw_type : 'dine_in',
			'customer_name'  => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'customer_phone' => $order->get_billing_phone(),
			'created_at'     => $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m-d H:i' ) : '',
			'store_name'     => $store_name,
			'store_address'  => (string) ( $settings['store_address'] ?? '' ),
			'store_phone'    => (string) ( $settings['store_phone'] ?? '' ),
			'gstin'          => (string) ( $settings['gstin'] ?? '' ),
			'fssai'          => (string) ( $settings['fssai'] ?? '' ),
			'currency'       => (string) ( $settings['currency_symbol'] ?? '₹' ),
			'receipt_width'  => (string) ( $settings['receipt_width'] ?? '80mm' ),
			'items'          => $items,
			'gst_enabled'    => $gst_enabled,
			'gst'            => $gst_breakdown,
			'grand_total'    => round( $grand_total, 2 ),
			'payments'       => $payments_meta,
			'balance_due'    => $balance_due,
			'upi_uri'        => '' !== $upi_id && $balance_due > 0.0
				? self::build_upi_uri( $upi_id, $store_name, $balance_due, $order->get_order_number() )
				: '',
		);

		/**
		 * Filters normalized receipt data before rendering HTML or PDF.
		 *
		 * @param array<string, mixed> $data  Receipt payload.
		 * @param \WC_Order            $order WooCommerce order.
		 */
		return (array) apply_filters( 'restroflow_receipt_data', $data, $order );
	}

	/**
	 * Render a clean standalone HTML receipt suited for 58mm, 80mm, or A4.
	 *
	 * @param array<string, mixed> $data   Receipt payload from get_receipt_data().
	 * @param string               $format Paper format: '58mm', '80mm', or 'a4'.
	 */
	public function render_bill_html( array $data, string $format = '80mm' ): string {
		$max_width = match ( $format ) {
			'58mm'  => '54mm',
			'a4'    => '190mm',
			default => '76mm',
		};

		$currency = (string) ( $data['currency'] ?? '₹' );
		$gst      = is_array( $data['gst'] ?? null ) ? $data['gst'] : array();
		$items    = is_array( $data['items'] ?? null ) ? $data['items'] : array();

		ob_start();
		?>
<!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title><?php echo esc_html( sprintf( 'Bill #%s - %s', (string) $data['order_number'], (string) $data['store_name'] ) ); ?></title>
	<style>
		body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; color: #111; background: #fff; margin: 0; padding: 12px; }
		.rf-sheet { max-width: <?php echo esc_attr( $max_width ); ?>; margin: 0 auto; font-size: 12px; line-height: 1.4; }
		.rf-center { text-align: center; }
		.rf-sep { border-top: 1px dashed #444; margin: 8px 0; }
		table { width: 100%; border-collapse: collapse; }
		th, td { padding: 3px 0; font-variant-numeric: tabular-nums; }
		.rf-right { text-align: right; }
		.rf-total { font-size: 14px; font-weight: 700; }
		@media print { body { padding: 0; } .rf-no-print { display: none; } }
	</style>
</head>
<body>
	<div class="rf-sheet">
		<div class="rf-center">
			<h2 style="margin:0 0 4px;font-size:16px;"><?php echo esc_html( (string) $data['store_name'] ); ?></h2>
			<?php if ( ! empty( $data['store_address'] ) ) : ?>
				<div><?php echo esc_html( (string) $data['store_address'] ); ?></div>
			<?php endif; ?>
			<?php if ( ! empty( $data['gstin'] ) ) : ?>
				<div><?php echo esc_html( 'GSTIN: ' . (string) $data['gstin'] ); ?></div>
			<?php endif; ?>
		</div>
		<div class="rf-sep"></div>
		<div>
			<div><?php echo esc_html( 'Bill #: ' . (string) $data['order_number'] ); ?></div>
			<?php if ( ! empty( $data['table_name'] ) ) : ?>
				<div><?php echo esc_html( 'Table: ' . (string) $data['table_name'] ); ?></div>
			<?php endif; ?>
			<div><?php echo esc_html( 'Date: ' . (string) $data['created_at'] ); ?></div>
		</div>
		<div class="rf-sep"></div>
		<table>
			<thead>
				<tr>
					<th style="text-align:left;"><?php esc_html_e( 'Item', 'restroflow' ); ?></th>
					<th class="rf-right"><?php esc_html_e( 'Qty', 'restroflow' ); ?></th>
					<th class="rf-right"><?php esc_html_e( 'Amt', 'restroflow' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $items as $item ) : ?>
					<tr>
						<td><?php echo esc_html( (string) ( $item['name'] ?? '' ) ); ?></td>
						<td class="rf-right"><?php echo esc_html( (string) ( $item['qty'] ?? 0 ) ); ?></td>
						<td class="rf-right"><?php echo esc_html( $currency . number_format( (float) ( $item['total'] ?? 0 ), 2 ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<div class="rf-sep"></div>
		<table>
			<?php if ( ! isset( $data['gst_enabled'] ) || ! empty( $data['gst_enabled'] ) ) : ?>
				<tr>
					<td><?php esc_html_e( 'Taxable', 'restroflow' ); ?></td>
					<td class="rf-right"><?php echo esc_html( $currency . number_format( (float) ( $gst['taxable_amount'] ?? 0 ), 2 ) ); ?></td>
				</tr>
				<tr>
					<td><?php echo esc_html( sprintf( 'CGST (%.2f%%)', (float) ( $gst['cgst_rate'] ?? 2.5 ) ) ); ?></td>
					<td class="rf-right"><?php echo esc_html( $currency . number_format( (float) ( $gst['cgst'] ?? 0 ), 2 ) ); ?></td>
				</tr>
				<tr>
					<td><?php echo esc_html( sprintf( 'SGST (%.2f%%)', (float) ( $gst['sgst_rate'] ?? 2.5 ) ) ); ?></td>
					<td class="rf-right"><?php echo esc_html( $currency . number_format( (float) ( $gst['sgst'] ?? 0 ), 2 ) ); ?></td>
				</tr>
			<?php endif; ?>
			<tr class="rf-total">
				<td><?php esc_html_e( 'Grand Total', 'restroflow' ); ?></td>
				<td class="rf-right"><?php echo esc_html( $currency . number_format( (float) ( $data['grand_total'] ?? 0 ), 2 ) ); ?></td>
			</tr>
		</table>
		<div class="rf-sep"></div>
		<div class="rf-center"><?php esc_html_e( 'Thank you! Visit again.', 'restroflow' ); ?></div>
	</div>
</body>
</html>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render a Kitchen Order Ticket (KOT) thermal HTML snippet.
	 *
	 * @param array<string, mixed> $kot KOT payload.
	 */
	public function render_kot_html( array $kot ): string {
		$items = is_array( $kot['items'] ?? null ) ? $kot['items'] : array();
		ob_start();
		?>
<div class="rf-kot-ticket">
	<h3><?php echo esc_html( sprintf( 'KOT #%s', (string) ( $kot['kot_number'] ?? '' ) ) ); ?></h3>
	<div><?php echo esc_html( sprintf( 'Order #%s | %s', (string) ( $kot['order_id'] ?? '' ), (string) ( $kot['station'] ?? 'main' ) ) ); ?></div>
	<hr />
	<ul>
		<?php foreach ( $items as $item ) : ?>
			<li>
				<strong><?php echo esc_html( (string) ( $item['qty'] ?? 1 ) . ' x ' . (string) ( $item['name'] ?? '' ) ); ?></strong>
				<?php if ( ! empty( $item['note'] ) ) : ?>
					<br /><em><?php echo esc_html( (string) $item['note'] ); ?></em>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</div>
		<?php
		$html = (string) ob_get_clean();

		/**
		 * Filters the generated KOT thermal HTML.
		 *
		 * @param string               $html KOT HTML markup.
		 * @param array<string, mixed> $kot  KOT record payload.
		 */
		return (string) apply_filters( 'restroflow_kot_template_html', $html, $kot );
	}
}
