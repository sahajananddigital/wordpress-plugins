<?php
/**
 * GST calculation service (CGST/SGST splits with inclusive & exclusive modes).
 *
 * @package RestroFlow\Services
 */

declare(strict_types=1);

namespace RestroFlow\Services;

/**
 * Pure, framework-independent GST calculator for unit-testable accuracy.
 */
final class GstCalculator {

	/**
	 * Calculate subtotal, CGST, SGST, total GST, and grand total.
	 *
	 * @param float $amount    Base line total (tax-inclusive or tax-exclusive).
	 * @param float $gst_rate  Combined GST percentage (e.g. 5.0 for 2.5% CGST + 2.5% SGST).
	 * @param bool  $inclusive Whether $amount already includes GST.
	 * @param float $discount  Optional flat discount applied before tax calculation.
	 * @return array{subtotal: float, taxable_amount: float, cgst_rate: float, sgst_rate: float, cgst: float, sgst: float, tax_total: float, discount: float, grand_total: float}
	 */
	public function calculate( float $amount, float $gst_rate = 5.0, bool $inclusive = true, float $discount = 0.0 ): array {
		$amount    = max( 0.0, $amount );
		$gst_rate  = max( 0.0, $gst_rate );
		$discount  = max( 0.0, min( $discount, $amount ) );
		$net       = round( $amount - $discount, 2 );
		$half_rate = round( $gst_rate / 2, 4 );

		if ( $inclusive && $gst_rate > 0.0 ) {
			$taxable     = round( $net / ( 1 + ( $gst_rate / 100 ) ), 2 );
			$tax_total   = round( $net - $taxable, 2 );
			$cgst        = round( $tax_total / 2, 2, PHP_ROUND_HALF_UP );
			$sgst        = round( $tax_total - $cgst, 2 );
			$grand_total = round( $net, 2 );
		} else {
			$taxable     = round( $net, 2 );
			$cgst        = round( $taxable * ( $half_rate / 100 ), 2, PHP_ROUND_HALF_UP );
			$sgst        = round( $taxable * ( $half_rate / 100 ), 2, PHP_ROUND_HALF_UP );
			$tax_total   = round( $cgst + $sgst, 2 );
			$grand_total = round( $taxable + $tax_total, 2 );
		}

		$result = array(
			'subtotal'       => round( $amount, 2 ),
			'taxable_amount' => $taxable,
			'cgst_rate'      => $half_rate,
			'sgst_rate'      => $half_rate,
			'cgst'           => $cgst,
			'sgst'           => $sgst,
			'tax_total'      => $tax_total,
			'discount'       => round( $discount, 2 ),
			'grand_total'    => $grand_total,
		);

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters the GST breakdown array.
			 *
			 * @param array<string, float> $result    Calculated breakdown.
			 * @param float                $amount    Original amount.
			 * @param float                $gst_rate  Combined GST rate.
			 * @param bool                 $inclusive Whether amount is GST-inclusive.
			 * @param float                $discount  Discount applied.
			 */
			$filtered = apply_filters( 'restroflow_gst_calculation', $result, $amount, $gst_rate, $inclusive, $discount );
			if ( is_array( $filtered ) ) {
				return $filtered;
			}
		}

		return $result;
	}
}
