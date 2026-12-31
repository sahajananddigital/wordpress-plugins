<?php
/**
 * WooCommerce HPOS integration tests covering Open Orders, Delta KOTs, Split Settlement, and Day-End Summary.
 *
 * @package RestroFlow\Tests\Integration
 */

declare(strict_types=1);

namespace RestroFlow\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RestroFlow\Api\OrdersController;
use RestroFlow\Api\ReportsController;
use RestroFlow\Database\Schema;
use RestroFlow\Plugin;
use WP_REST_Request;

/**
 * Requires a live WordPress + WooCommerce HPOS test environment (e.g. via wp-env).
 */
final class OrderWorkflowTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		if ( ! function_exists( 'wc_create_order' ) || ! defined( 'WP_TESTS_DOMAIN' ) ) {
			$this->markTestSkipped( 'WordPress + WooCommerce HPOS test suite is not loaded in this run.' );
		}

		Schema::create_tables();
		Plugin::register_roles();
		wp_set_current_user( $this->create_admin_user() );
	}

	private function create_admin_user(): int {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'rf_test_cashier_' . wp_generate_password( 6, false ),
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		return is_int( $user_id ) ? $user_id : 1;
	}

	public function test_unsettled_order_delta_kots_split_settlement_and_day_end(): void {
		global $wpdb;

		$tables_table = Schema::tables_table();
		$kots_table   = Schema::kots_table();
		$table_id     = (int) $wpdb->get_var( "SELECT id FROM {$tables_table} ORDER BY id ASC LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$controller = new OrdersController();

		// 1. Create unsettled on-hold order locking Table 1.
		$create_req = new WP_REST_Request( 'POST', '/restroflow/v1/orders' );
		$create_req->set_param( 'order_type', 'dine_in' );
		$create_req->set_param( 'table_id', $table_id );
		$create_req->set_param( 'table_name', 'T1' );
		$create_req->set_param(
			'items',
			array(
				array(
					'name'  => 'Paneer Tikka',
					'price' => 300,
					'qty'   => 1,
				),
				array(
					'name'  => 'Butter Naan',
					'price' => 100,
					'qty'   => 2,
				),
			)
		);

		$create_res = $controller->create_order( $create_req );
		$this->assertSame( 201, $create_res->get_status() );
		$order_data = $create_res->get_data();
		$order_id   = (int) $order_data['id'];

		$wc_order = wc_get_order( $order_id );
		$this->assertSame( 'on-hold', $wc_order->get_status() );
		$this->assertSame( 'occupied', $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$tables_table} WHERE id = %d", $table_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// 2. Fire Delta KOT #1 (2 items).
		$kot1_req = new WP_REST_Request( 'POST', "/restroflow/v1/orders/{$order_id}/kot" );
		$kot1_req->set_param( 'id', $order_id );
		$kot1_res = $controller->fire_kot( $kot1_req );
		$this->assertSame( 201, $kot1_res->get_status() );
		$this->assertCount( 2, $kot1_res->get_data()['kot']['items'] );

		// 3. Fire Delta KOT #2 with 1 new item — must contain ONLY the 1 new item.
		$kot2_req = new WP_REST_Request( 'POST', "/restroflow/v1/orders/{$order_id}/kot" );
		$kot2_req->set_param( 'id', $order_id );
		$kot2_req->set_param(
			'items',
			array(
				array(
					'name'  => 'Masala Chai',
					'price' => 50,
					'qty'   => 1,
				),
			)
		);
		$kot2_res = $controller->fire_kot( $kot2_req );
		$this->assertSame( 201, $kot2_res->get_status() );
		$kot2_items = $kot2_res->get_data()['kot']['items'];
		$this->assertCount( 1, $kot2_items );
		$this->assertSame( 'Masala Chai', $kot2_items[0]['name'] );

		$total_kots = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$kots_table} WHERE order_id = %d", $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->assertSame( 2, $total_kots );

		// 4. Split settle: ₹250 Cash + ₹300 UPI = ₹550.
		$settle_req = new WP_REST_Request( 'POST', "/restroflow/v1/orders/{$order_id}/settle" );
		$settle_req->set_param( 'id', $order_id );
		$settle_req->set_param(
			'payments',
			array(
				array(
					'mode'   => 'cash',
					'amount' => 250,
					'ref'    => '',
				),
				array(
					'mode'   => 'upi',
					'amount' => 300,
					'ref'    => 'UTRTEST123',
				),
			)
		);
		$settle_res = $controller->settle_order( $settle_req );
		$this->assertSame( 200, $settle_res->get_status() );

		$settled_order = wc_get_order( $order_id );
		$this->assertSame( 'completed', $settled_order->get_status() );
		$this->assertSame( 'vacant', $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$tables_table} WHERE id = %d", $table_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->assertIsArray( $settled_order->get_meta( '_rf_payments' ) );

		// 5. Verify Day-End summary separates cash, upi, card, online.
		$reports_req = new WP_REST_Request( 'GET', '/restroflow/v1/reports/day-end' );
		$reports_res = ( new ReportsController() )->day_end_summary( $reports_req );
		$summary     = $reports_res->get_data();

		$this->assertGreaterThanOrEqual( 250.0, $summary['by_payment_mode']['cash'] );
		$this->assertGreaterThanOrEqual( 300.0, $summary['by_payment_mode']['upi'] );
		$this->assertArrayHasKey( 'card', $summary['by_payment_mode'] );
		$this->assertArrayHasKey( 'online', $summary['by_payment_mode'] );
	}
}
