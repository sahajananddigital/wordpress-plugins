<?php
/**
 * PDF generator for customer GST receipts (A4 and 80mm thermal).
 *
 * @package RestroFlow\Services
 */

declare(strict_types=1);

namespace RestroFlow\Services;

/**
 * Uses dompdf/dompdf when installed, with a compact pure-PHP PDF 1.4 fallback.
 */
final class PdfGenerator {

	/**
	 * Render receipt PDF bytes from receipt data array.
	 *
	 * @param array<string, mixed> $receipt_data Structured receipt data.
	 * @param string               $format       Format: '80mm', '58mm', or 'a4'.
	 * @return string Raw PDF binary bytes.
	 */
	public function generate( array $receipt_data, string $format = '80mm' ): string {
		if ( class_exists( \Dompdf\Dompdf::class ) ) {
			$html = ( new ReceiptService() )->render_bill_html( $receipt_data, $format );
			if ( class_exists( \Dompdf\Options::class ) ) {
				$options = new \Dompdf\Options();
				$options->set( 'isRemoteEnabled', false );
				$dompdf = new \Dompdf\Dompdf( $options );
			} else {
				$dompdf = new \Dompdf\Dompdf();
			}
			$dompdf->loadHtml( $html );

			if ( 'a4' === $format ) {
				$dompdf->setPaper( 'A4', 'portrait' );
			} else {
				$width_pt = '58mm' === $format ? 164.4 : 226.8;
				$dompdf->setPaper( array( 0, 0, $width_pt, 600.0 ), 'portrait' );
			}

			$dompdf->render();
			return (string) $dompdf->output();
		}

		return $this->build_minimal_pdf( $receipt_data, $format );
	}

	/**
	 * Minimal dependency-free PDF 1.4 generator so endpoints always return valid application/pdf.
	 *
	 * @param array<string, mixed> $data   Structured receipt data.
	 * @param string               $format Paper format.
	 */
	private function build_minimal_pdf( array $data, string $format ): string {
		$page_w = 'a4' === $format ? 595 : ( '58mm' === $format ? 165 : 227 );
		$page_h = 'a4' === $format ? 842 : 520;
		$lines  = array(
			(string) ( $data['store_name'] ?? 'RestroFlow POS' ),
			'Bill #' . (string) ( $data['order_number'] ?? '' ),
			'Date: ' . (string) ( $data['created_at'] ?? '' ),
			'--------------------------------',
		);

		$items = is_array( $data['items'] ?? null ) ? $data['items'] : array();
		foreach ( $items as $item ) {
			$lines[] = sprintf(
				'%dx %s  %.2f',
				(int) ( $item['qty'] ?? 1 ),
				substr( (string) ( $item['name'] ?? '' ), 0, 20 ),
				(float) ( $item['total'] ?? 0 )
			);
		}

		$gst     = is_array( $data['gst'] ?? null ) ? $data['gst'] : array();
		$lines[] = '--------------------------------';
		$lines[] = sprintf( 'CGST: %.2f', (float) ( $gst['cgst'] ?? 0 ) );
		$lines[] = sprintf( 'SGST: %.2f', (float) ( $gst['sgst'] ?? 0 ) );
		$lines[] = sprintf( 'TOTAL: %.2f', (float) ( $data['grand_total'] ?? 0 ) );
		$lines[] = 'Thank you! Visit again.';

		$y       = $page_h - 32;
		$content = "BT\n/F1 10 Tf\n";
		foreach ( $lines as $line ) {
			$escaped  = str_replace( array( '\\', '(', ')' ), array( '\\\\', '\\(', '\\)' ), $line );
			$escaped  = preg_replace( '/[^\x20-\x7E]/', '', $escaped ) ?? '';
			$content .= sprintf( "1 0 0 1 14 %d Tm (%s) Tj\n", $y, $escaped );
			$y       -= 14;
			if ( $y < 20 ) {
				break;
			}
		}
		$content .= "ET\n";

		$objects   = array();
		$objects[] = '1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj';
		$objects[] = '2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj';
		$objects[] = sprintf(
			'3 0 obj << /Type /Page /Parent 2 0 R /Resources << /Font << /F1 4 0 R >> >> /MediaBox [0 0 %d %d] /Contents 5 0 R >> endobj',
			$page_w,
			$page_h
		);
		$objects[] = '4 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Courier >> endobj';
		$objects[] = sprintf( "5 0 obj << /Length %d >> stream\n%sendstream endobj", strlen( $content ), $content );

		$pdf     = "%PDF-1.4\n";
		$offsets = array( 0 );
		foreach ( $objects as $obj ) {
			$offsets[] = strlen( $pdf );
			$pdf      .= $obj . "\n";
		}

		$xref_offset = strlen( $pdf );
		$pdf        .= sprintf( "xref\n0 %d\n", count( $offsets ) );
		$pdf        .= "0000000000 65535 f \n";
		for ( $i = 1, $count = count( $offsets ); $i < $count; $i++ ) {
			$pdf .= sprintf( "%010d 00000 n \n", $offsets[ $i ] );
		}

		$pdf .= sprintf(
			"trailer << /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n",
			count( $offsets ),
			$xref_offset
		);

		return $pdf;
	}
}
