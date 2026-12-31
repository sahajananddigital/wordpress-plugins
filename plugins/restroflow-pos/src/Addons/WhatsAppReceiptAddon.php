<?php
/**
 * WhatsApp Billing Notifications Add-on (Signed Link & PDF).
 *
 * @package RestroFlow\Addons
 */

declare(strict_types=1);

namespace RestroFlow\Addons;

use RestroFlow\Core\AbstractAddon;
use RestroFlow\Plugin;

/**
 * Generates signed public bill links, PDF URLs, wa.me share links, and optional webhook payloads.
 */
final class WhatsAppReceiptAddon extends AbstractAddon {

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'whatsapp-receipt';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'WhatsApp Receipt Notifications';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_version(): string {
		return '1.0.0';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		$this->add_action( 'restroflow_order_settled', array( $this, 'on_order_settled' ), 10, 2 );
	}

	/**
	 * Generate a non-guessable HMAC hash for a given order.
	 *
	 * @param int    $order_id  WooCommerce order ID.
	 * @param string $order_key WooCommerce order key.
	 */
	public static function generate_hash( int $order_id, string $order_key ): string {
		$salt = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : 'restroflow-default-salt';
		return substr( hash_hmac( 'sha256', $order_id . '|' . $order_key, $salt ), 0, 24 );
	}

	/**
	 * Verify a signed bill hash in constant time.
	 *
	 * @param int    $order_id  WooCommerce order ID.
	 * @param string $order_key WooCommerce order key.
	 * @param string $hash      Provided hash string.
	 */
	public static function verify_hash( int $order_id, string $order_key, string $hash ): bool {
		if ( $order_id <= 0 || '' === trim( $order_key ) || '' === $hash ) {
			return false;
		}
		$expected = self::generate_hash( $order_id, $order_key );
		return hash_equals( $expected, $hash );
	}

	/**
	 * Build the signed public bill URL.
	 *
	 * @param int    $order_id WooCommerce order ID.
	 * @param string $hash     HMAC hash.
	 */
	public static function get_bill_url( int $order_id, string $hash ): string {
		$base = function_exists( 'home_url' ) ? home_url( '/' ) : 'http://localhost/';
		return rtrim( $base, '/' ) . '/restroflow-bill/' . $order_id . '/' . rawurlencode( $hash ) . '/';
	}

	/**
	 * Build the signed PDF receipt download URL.
	 *
	 * @param int    $order_id WooCommerce order ID.
	 * @param string $hash     HMAC hash.
	 * @param string $format   Paper format ('80mm' or 'a4').
	 */
	public static function get_pdf_url( int $order_id, string $hash, string $format = '80mm' ): string {
		$base = function_exists( 'rest_url' )
			? rest_url( 'restroflow/v1/orders/' . $order_id . '/receipt.pdf' )
			: 'http://localhost/wp-json/restroflow/v1/orders/' . $order_id . '/receipt.pdf';

		return $base . '?hash=' . rawurlencode( $hash ) . '&format=' . rawurlencode( $format );
	}

	/**
	 * Format a wa.me one-tap share URL.
	 *
	 * @param string $phone   Customer phone number.
	 * @param string $message Pre-filled WhatsApp message.
	 */
	public static function build_wa_me_url( string $phone, string $message ): string {
		$digits = preg_replace( '/\D+/', '', $phone ) ?? '';
		if ( 10 === strlen( $digits ) ) {
			$digits = '91' . $digits;
		}

		$prefix = '' !== $digits ? 'https://wa.me/' . $digits : 'https://wa.me/';
		return $prefix . '?text=' . rawurlencode( $message );
	}

	/**
	 * Render the notification message and apply the restroflow_whatsapp_message filter.
	 *
	 * @param \WC_Order            $order    WooCommerce order.
	 * @param string               $bill_url Signed bill URL.
	 * @param string               $pdf_url  Signed PDF URL.
	 * @param array<string, mixed> $settings Plugin settings.
	 */
	public function format_message( \WC_Order $order, string $bill_url, string $pdf_url, array $settings ): string {
		$template = (string) ( $settings['whatsapp_message_tpl'] ?? 'Bill #{order_number}: {bill_url}' );
		$message  = strtr(
			$template,
			array(
				'{store_name}'   => (string) ( $settings['store_name'] ?? '' ),
				'{order_number}' => $order->get_order_number(),
				'{currency}'     => (string) ( $settings['currency_symbol'] ?? '₹' ),
				'{total}'        => number_format( (float) $order->get_total(), 2 ),
				'{bill_url}'     => $bill_url,
				'{pdf_url}'      => $pdf_url,
			)
		);

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters the outgoing WhatsApp bill notification message.
			 *
			 * @param string    $message  Formatted message text.
			 * @param \WC_Order $order    WooCommerce order.
			 * @param string    $bill_url Signed public bill URL.
			 * @param string    $pdf_url  Signed PDF receipt URL.
			 */
			$message = (string) apply_filters( 'restroflow_whatsapp_message', $message, $order, $bill_url, $pdf_url );
		}

		return $message;
	}

	/**
	 * Handle restroflow_order_settled action without blocking the cashier UI.
	 *
	 * @param \WC_Order            $order    Settled WooCommerce order.
	 * @param array<string, mixed> $payments Payment breakdown metadata.
	 * @return array<string, mixed> Dispatch result details.
	 */
	public function on_order_settled( \WC_Order $order, array $payments = array() ): array {
		unset( $payments );
		$settings = class_exists( Plugin::class ) ? Plugin::get_settings() : array();

		$hash     = self::generate_hash( $order->get_id(), $order->get_order_key() );
		$format   = (string) ( $settings['receipt_width'] ?? '80mm' );
		$bill_url = self::get_bill_url( $order->get_id(), $hash );
		$pdf_url  = self::get_pdf_url( $order->get_id(), $hash, $format );
		$phone    = $order->get_billing_phone();
		$message  = $this->format_message( $order, $bill_url, $pdf_url, $settings );
		$wa_link  = self::build_wa_me_url( $phone, $message );

		$order->update_meta_data( '_rf_bill_hash', $hash );
		$order->update_meta_data( '_rf_bill_url', $bill_url );
		$order->update_meta_data( '_rf_pdf_url', $pdf_url );
		$order->update_meta_data( '_rf_wa_share_url', $wa_link );
		$order->save();

		$response = array(
			'mode'     => (string) ( $settings['whatsapp_mode'] ?? 'wa_me' ),
			'bill_url' => $bill_url,
			'pdf_url'  => $pdf_url,
			'wa_url'   => $wa_link,
			'sent'     => false,
		);

		$enabled     = ! empty( $settings['whatsapp_enabled'] );
		$webhook_url = trim( (string) ( $settings['whatsapp_webhook_url'] ?? '' ) );

		if ( $enabled && 'webhook' === $response['mode'] && '' !== $webhook_url && '' !== $phone ) {
			$response = $this->dispatch_webhook( $order, $phone, $message, $bill_url, $pdf_url, $webhook_url, $settings, $response );
		}

		if ( function_exists( 'do_action' ) ) {
			/**
			 * Fires after a WhatsApp receipt link or webhook dispatch completes.
			 *
			 * @param \WC_Order            $order    WooCommerce order.
			 * @param array<string, mixed> $response Result metadata.
			 */
			do_action( 'restroflow_whatsapp_sent', $order, $response );
		}

		return $response;
	}

	/**
	 * Send WhatsApp payload asynchronously to a configured webhook bridge.
	 *
	 * @param \WC_Order            $order       WooCommerce order.
	 * @param string               $phone       Customer phone number.
	 * @param string               $message     Formatted message.
	 * @param string               $bill_url    Signed public bill URL.
	 * @param string               $pdf_url     Signed PDF URL.
	 * @param string               $webhook_url Destination URL.
	 * @param array<string, mixed> $settings    Plugin settings.
	 * @param array<string, mixed> $response    Base response array.
	 * @return array<string, mixed>
	 */
	private function dispatch_webhook(
		\WC_Order $order,
		string $phone,
		string $message,
		string $bill_url,
		string $pdf_url,
		string $webhook_url,
		array $settings,
		array $response
	): array {
		$headers = array(
			'Content-Type' => 'application/json',
		);

		$api_key = trim( (string) ( $settings['whatsapp_webhook_key'] ?? '' ) );
		if ( '' !== $api_key ) {
			$headers['Authorization'] = 'Bearer ' . $api_key;
		}

		$payload = array(
			'order_id'     => $order->get_id(),
			'order_number' => $order->get_order_number(),
			'phone'        => $phone,
			'message'      => $message,
			'bill_url'     => $bill_url,
			'pdf_url'      => ! empty( $settings['whatsapp_send_pdf'] ) ? $pdf_url : '',
		);

		$allow_http = function_exists( 'apply_filters' ) ? (bool) apply_filters( 'restroflow_allow_insecure_webhook', false ) : false;
		if ( ! $allow_http && ! str_starts_with( strtolower( $webhook_url ), 'https://' ) ) {
			$response['sent']  = false;
			$response['error'] = 'Webhook URL must use HTTPS.';
			return $response;
		}

		$post_fn = function_exists( 'wp_safe_remote_post' ) ? 'wp_safe_remote_post' : 'wp_remote_post';
		$result  = $post_fn(
			$webhook_url,
			array(
				'timeout'            => 5,
				'blocking'           => false,
				'reject_unsafe_urls' => true,
				'headers'            => $headers,
				'body'               => wp_json_encode( $payload ),
			)
		);

		$response['payload'] = $payload;
		if ( is_wp_error( $result ) ) {
			$response['sent']  = false;
			$response['error'] = $result->get_error_message();
		} else {
			$response['sent'] = true;
		}

		return $response;
	}
}
