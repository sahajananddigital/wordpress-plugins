<?php
/**
 * Unit tests for WhatsAppReceiptAddon.
 *
 * @package RestroFlow\Tests\Unit
 */

declare(strict_types=1);

namespace RestroFlow\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use RestroFlow\Addons\WhatsAppReceiptAddon;
use WC_Order;

final class WhatsAppReceiptAddonTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		if ( class_exists( Monkey::class ) ) {
			Monkey\setUp();
		}
	}

	protected function tearDown(): void {
		if ( class_exists( Monkey::class ) ) {
			Monkey\tearDown();
		}
		parent::tearDown();
	}

	public function test_signed_hash_verification(): void {
		if ( class_exists( Functions::class ) ) {
			Functions\when( 'wp_salt' )->justReturn( 'test-secret-salt' );
		}

		$hash = WhatsAppReceiptAddon::generate_hash( 42, 'wc_order_abc' );

		$this->assertSame( 24, strlen( $hash ) );
		$this->assertTrue( WhatsAppReceiptAddon::verify_hash( 42, 'wc_order_abc', $hash ) );
		$this->assertFalse( WhatsAppReceiptAddon::verify_hash( 43, 'wc_order_abc', $hash ) );
		$this->assertFalse( WhatsAppReceiptAddon::verify_hash( 42, 'wc_order_abc', 'invalid-hash' ) );
		$this->assertFalse( WhatsAppReceiptAddon::verify_hash( 42, 'wc_order_abc', '' ) );
	}

	public function test_wa_me_link_formatting_prepends_country_code_for_ten_digits(): void {
		$url = WhatsAppReceiptAddon::build_wa_me_url( '98765-43210', 'Bill #101 ₹500' );

		$this->assertStringStartsWith( 'https://wa.me/919876543210?text=', $url );
		$this->assertStringContainsString( rawurlencode( 'Bill #101 ₹500' ), $url );
	}

	public function test_format_message_applies_restroflow_whatsapp_message_filter(): void {
		$addon = new WhatsAppReceiptAddon();
		$order = new WC_Order();

		if ( class_exists( Filters::class ) ) {
			Filters\expectApplied( 'restroflow_whatsapp_message' )
				->once()
				->andReturn( 'Filtered WhatsApp message' );
		}

		$result = $addon->format_message(
			$order,
			'https://example.test/restroflow-bill/101/abc/',
			'https://example.test/wp-json/restroflow/v1/orders/101/receipt.pdf?hash=abc',
			array(
				'store_name'           => 'Spice Hub',
				'currency_symbol'      => '₹',
				'whatsapp_message_tpl' => 'Bill #{order_number} {bill_url}',
			)
		);

		if ( class_exists( Filters::class ) ) {
			$this->assertSame( 'Filtered WhatsApp message', $result );
		} else {
			$this->assertStringContainsString( 'Bill #101', $result );
		}
	}

	public function test_webhook_dispatch_sends_expected_payload(): void {
		if ( ! class_exists( Functions::class ) ) {
			$this->markTestSkipped( 'Brain Monkey is required for webhook dispatch mocking.' );
		}

		$addon = new WhatsAppReceiptAddon();
		$order = new WC_Order();

		Functions\when( 'wp_salt' )->justReturn( 'test-secret-salt' );
		Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
		Functions\when( 'rest_url' )->justReturn( 'https://example.test/wp-json/restroflow/v1/orders/101/receipt.pdf' );
		Functions\when( 'get_bloginfo' )->justReturn( 'Spice Hub' );
		Functions\when( 'get_option' )->justReturn(
			array(
				'store_name'           => 'Spice Hub',
				'whatsapp_enabled'     => true,
				'whatsapp_mode'        => 'webhook',
				'whatsapp_webhook_url' => 'https://wa-bridge.example.test/send',
				'whatsapp_webhook_key' => 'secret-token',
				'whatsapp_send_pdf'    => true,
			)
		);
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'is_wp_error' )->justReturn( false );

		Functions\expect( 'wp_remote_post' )
			->once()
			->with(
				'https://wa-bridge.example.test/send',
				\Mockery::on(
					static function ( array $args ): bool {
						$body = json_decode( (string) $args['body'], true );
						return false === $args['blocking']
							&& 'Bearer secret-token' === ( $args['headers']['Authorization'] ?? '' )
							&& '9876543210' === ( $body['phone'] ?? '' )
							&& str_contains( (string) ( $body['bill_url'] ?? '' ), '/restroflow-bill/101/' )
							&& str_contains( (string) ( $body['pdf_url'] ?? '' ), 'receipt.pdf' );
					}
				)
			)
			->andReturn( array( 'response' => array( 'code' => 200 ) ) );

		Actions\expectDone( 'restroflow_whatsapp_sent' )->once();

		$response = $addon->on_order_settled( $order );
		$this->assertTrue( $response['sent'] );
		$this->assertSame( 'webhook', $response['mode'] );
	}
}
