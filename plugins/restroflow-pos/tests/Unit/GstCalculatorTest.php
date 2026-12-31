<?php
/**
 * Unit tests for GstCalculator.
 *
 * @package RestroFlow\Tests\Unit
 */

declare(strict_types=1);

namespace RestroFlow\Tests\Unit;

use Brain\Monkey;
use PHPUnit\Framework\TestCase;
use RestroFlow\Services\GstCalculator;

final class GstCalculatorTest extends TestCase {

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

	public function test_inclusive_five_percent_gst_splits_evenly(): void {
		$calc   = new GstCalculator();
		$result = $calc->calculate( 1050.0, 5.0, true, 0.0 );

		$this->assertSame( 1000.0, $result['taxable_amount'] );
		$this->assertSame( 25.0, $result['cgst'] );
		$this->assertSame( 25.0, $result['sgst'] );
		$this->assertSame( 50.0, $result['tax_total'] );
		$this->assertSame( 1050.0, $result['grand_total'] );
	}

	public function test_exclusive_eighteen_percent_gst_with_discount(): void {
		$calc   = new GstCalculator();
		$result = $calc->calculate( 1100.0, 18.0, false, 100.0 );

		$this->assertSame( 1000.0, $result['taxable_amount'] );
		$this->assertSame( 90.0, $result['cgst'] );
		$this->assertSame( 90.0, $result['sgst'] );
		$this->assertSame( 180.0, $result['tax_total'] );
		$this->assertSame( 1180.0, $result['grand_total'] );
	}

	public function test_rounding_edge_cases_preserve_tax_sum(): void {
		$calc = new GstCalculator();

		$case_low = $calc->calculate( 100.49, 5.0, true );
		$this->assertEqualsWithDelta( $case_low['tax_total'], $case_low['cgst'] + $case_low['sgst'], 0.001 );
		$this->assertEqualsWithDelta( $case_low['grand_total'], $case_low['taxable_amount'] + $case_low['tax_total'], 0.001 );

		$case_mid = $calc->calculate( 100.50, 5.0, true );
		$this->assertEqualsWithDelta( $case_mid['tax_total'], $case_mid['cgst'] + $case_mid['sgst'], 0.001 );
		$this->assertEqualsWithDelta( $case_mid['grand_total'], $case_mid['taxable_amount'] + $case_mid['tax_total'], 0.001 );

		// Exclusive rounding on 0.49 vs 0.50 tax at 10% (5% + 5%).
		$excl_low = $calc->calculate( 9.90, 5.0, false );
		$this->assertSame( 0.25, $excl_low['cgst'] );
		$this->assertSame( 0.25, $excl_low['sgst'] );
		$this->assertSame( 10.40, $excl_low['grand_total'] );
	}
}
