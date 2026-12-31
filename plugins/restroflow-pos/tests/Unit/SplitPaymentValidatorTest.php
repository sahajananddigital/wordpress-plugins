<?php
/**
 * Unit tests for SplitPaymentValidator.
 *
 * @package RestroFlow\Tests\Unit
 */

declare(strict_types=1);

namespace RestroFlow\Tests\Unit;

use Brain\Monkey;
use PHPUnit\Framework\TestCase;
use RestroFlow\Services\SplitPaymentValidator;

final class SplitPaymentValidatorTest extends TestCase {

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

	public function test_rejects_underpaid_settlement(): void {
		$validator = new SplitPaymentValidator();
		$result    = $validator->validate(
			1250.0,
			array(
				array(
					'mode'   => 'cash',
					'amount' => 500.0,
					'ref'    => '',
				),
				array(
					'mode'   => 'upi',
					'amount' => 700.0,
					'ref'    => 'UTR123',
				),
			)
		);

		$this->assertFalse( $result['valid'] );
		$this->assertStringContainsString( '50.00', $result['error'] );
	}

	public function test_accepts_exact_cash_and_upi_split(): void {
		$validator = new SplitPaymentValidator();
		$result    = $validator->validate(
			1250.0,
			array(
				array(
					'mode'   => 'cash',
					'amount' => 500.0,
					'ref'    => '',
				),
				array(
					'mode'   => 'upi',
					'amount' => 750.0,
					'ref'    => 'UTR436512345678',
				),
			)
		);

		$this->assertTrue( $result['valid'] );
		$this->assertSame( 1250.0, $result['total_paid'] );
		$this->assertSame( 0.0, $result['change_returned'] );
		$this->assertCount( 2, $result['normalized'] );
	}

	public function test_calculates_change_returned_for_overpaid_cash(): void {
		$validator = new SplitPaymentValidator();
		$result    = $validator->validate(
			1250.0,
			array(
				array(
					'mode'   => 'cash',
					'amount' => 1000.0,
					'ref'    => '',
				),
				array(
					'mode'   => 'upi',
					'amount' => 500.0,
					'ref'    => 'UTR999',
				),
			)
		);

		$this->assertTrue( $result['valid'] );
		$this->assertSame( 1500.0, $result['total_paid'] );
		$this->assertSame( 250.0, $result['change_returned'] );
	}

	public function test_rejects_unsupported_payment_mode(): void {
		$validator = new SplitPaymentValidator();
		$result    = $validator->validate(
			500.0,
			array(
				array(
					'mode'   => 'crypto',
					'amount' => 500.0,
					'ref'    => '',
				),
			)
		);

		$this->assertFalse( $result['valid'] );
		$this->assertStringContainsString( 'crypto', $result['error'] );
	}
}
