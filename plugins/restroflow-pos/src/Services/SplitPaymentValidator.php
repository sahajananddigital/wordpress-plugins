<?php
/**
 * Split payment validator for multi-mode settlements.
 *
 * @package RestroFlow\Services
 */

declare(strict_types=1);

namespace RestroFlow\Services;

/**
 * Validates payment rows (cash, upi, card, online) against grand total.
 */
final class SplitPaymentValidator {

	/**
	 * Allowed core payment modes.
	 *
	 * @var array<int, string>
	 */
	private const DEFAULT_MODES = array( 'cash', 'upi', 'card', 'online' );

	/**
	 * Validate a split settlement submission.
	 *
	 * @param float                           $order_total Grand total required.
	 * @param array<int, array<string,mixed>> $payments    Submitted payment rows.
	 * @param array<int, string>              $allowed_modes Optional override of valid modes.
	 * @return array{valid: bool, error: string, total_paid: float, change_returned: float, normalized: array<int, array{mode: string, amount: float, ref: string}>}
	 */
	public function validate( float $order_total, array $payments, array $allowed_modes = array() ): array {
		$order_total = round( max( 0.0, $order_total ), 2 );
		$modes       = ! empty( $allowed_modes ) ? $allowed_modes : self::DEFAULT_MODES;

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters supported settlement payment modes.
			 *
			 * @param array<int, string> $modes Allowed mode slugs.
			 */
			$filtered = apply_filters( 'restroflow_payment_modes', $modes );
			if ( is_array( $filtered ) ) {
				$modes = array_map( 'strval', $filtered );
			}
		}

		if ( empty( $payments ) ) {
			return $this->failure( 'At least one payment entry is required.' );
		}

		$normalized = array();
		$total_paid = 0.0;
		$cash_paid  = 0.0;

		foreach ( $payments as $entry ) {
			$mode   = isset( $entry['mode'] ) ? strtolower( trim( (string) $entry['mode'] ) ) : '';
			$amount = isset( $entry['amount'] ) ? round( (float) $entry['amount'], 2 ) : 0.0;
			$ref    = isset( $entry['ref'] ) ? trim( (string) $entry['ref'] ) : '';

			if ( ! in_array( $mode, $modes, true ) ) {
				return $this->failure( sprintf( 'Unsupported payment mode: %s.', $mode ) );
			}

			if ( $amount <= 0.0 ) {
				return $this->failure( 'Payment amounts must be greater than zero.' );
			}

			$normalized[] = array(
				'mode'   => $mode,
				'amount' => $amount,
				'ref'    => substr( $ref, 0, 100 ),
			);

			$total_paid += $amount;
			if ( 'cash' === $mode ) {
				$cash_paid += $amount;
			}
		}

		$total_paid = round( $total_paid, 2 );

		// Allow tiny floating-point tolerance of 0.01.
		if ( ( $total_paid + 0.01 ) < $order_total ) {
			$short = round( $order_total - $total_paid, 2 );
			return $this->failure(
				sprintf( 'Insufficient payment amount. Short by %.2f.', $short ),
				$total_paid,
				$normalized
			);
		}

		$overpayment     = max( 0.0, round( $total_paid - $order_total, 2 ) );
		$change_returned = $cash_paid > 0.0 ? min( $overpayment, $cash_paid ) : 0.0;

		return array(
			'valid'           => true,
			'error'           => '',
			'total_paid'      => $total_paid,
			'change_returned' => round( $change_returned, 2 ),
			'normalized'      => $normalized,
		);
	}

	/**
	 * Build a failure response payload.
	 *
	 * @param string                                                      $message    Error message.
	 * @param float                                                       $total_paid Sum collected so far.
	 * @param array<int, array{mode: string, amount: float, ref: string}> $normalized Normalized entries.
	 * @return array{valid: bool, error: string, total_paid: float, change_returned: float, normalized: array<int, array{mode: string, amount: float, ref: string}>}
	 */
	private function failure( string $message, float $total_paid = 0.0, array $normalized = array() ): array {
		return array(
			'valid'           => false,
			'error'           => $message,
			'total_paid'      => $total_paid,
			'change_returned' => 0.0,
			'normalized'      => $normalized,
		);
	}
}
