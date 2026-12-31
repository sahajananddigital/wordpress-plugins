<?php
/**
 * Decoupled standalone router for /pos/, /kds/, and /restroflow-bill/{id}/{hash}/.
 *
 * @package RestroFlow\Frontend
 */

declare(strict_types=1);

namespace RestroFlow\Frontend;

use RestroFlow\Addons\WhatsAppReceiptAddon;
use RestroFlow\Plugin;
use RestroFlow\Services\ReceiptService;

/**
 * Intercepts rewrite rules and serves zero-bloat SPA shells and signed public receipts.
 */
final class AppRouter {

	/**
	 * Register rewrite rules, query vars, and template interception.
	 */
	public function register(): void {
		add_action( 'init', array( self::class, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'handle_route' ), 1 );
	}

	/**
	 * Add custom WordPress rewrite rules.
	 */
	public static function register_rewrite_rules(): void {
		add_rewrite_rule( '^pos/?$', 'index.php?restroflow_app=pos', 'top' );
		add_rewrite_rule( '^kds/?$', 'index.php?restroflow_app=kds', 'top' );
		add_rewrite_rule(
			'^restroflow-bill/([0-9]+)/([a-fA-F0-9]+)/?$',
			'index.php?restroflow_app=bill&restroflow_order_id=$matches[1]&restroflow_bill_hash=$matches[2]',
			'top'
		);
	}

	/**
	 * Whitelist custom query variables.
	 *
	 * @param array<int, string> $vars Existing query vars.
	 * @return array<int, string>
	 */
	public function register_query_vars( array $vars ): array {
		$vars[] = 'restroflow_app';
		$vars[] = 'restroflow_order_id';
		$vars[] = 'restroflow_bill_hash';

		return $vars;
	}

	/**
	 * Dispatch matching RestroFlow standalone routes.
	 */
	public function handle_route(): void {
		$app = sanitize_key( (string) get_query_var( 'restroflow_app' ) );
		if ( '' === $app ) {
			return;
		}

		if ( 'bill' === $app ) {
			$this->render_public_bill();
			exit;
		}

		if ( ! is_user_logged_in() ) {
			auth_redirect();
			exit;
		}

		if ( 'pos' === $app && ! current_user_can( 'rf_access_pos' ) ) {
			wp_die( esc_html__( 'You do not have permission to access RestroFlow POS.', 'restroflow' ), 403 );
		}

		if ( 'kds' === $app && ! current_user_can( 'rf_view_kds' ) ) {
			wp_die( esc_html__( 'You do not have permission to access RestroFlow KDS.', 'restroflow' ), 403 );
		}

		$this->render_spa_shell( $app );
		exit;
	}

	/**
	 * Render standalone React SPA shell with zero WP Admin bar or theme leakage.
	 *
	 * @param string $app Either 'pos' or 'kds'.
	 */
	private function render_spa_shell( string $app ): void {
		show_admin_bar( false );

		$title  = 'kds' === $app ? 'RestroFlow KDS' : 'RestroFlow POS';
		$bundle = 'kds' === $app ? 'kds' : 'pos';
		$config = array(
			'app'      => $bundle,
			'restUrl'  => esc_url_raw( rest_url( RESTROFLOW_REST_NAMESPACE . '/' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'homeUrl'  => esc_url_raw( home_url( '/' ) ),
			'posUrl'   => esc_url_raw( home_url( '/pos/' ) ),
			'kdsUrl'   => esc_url_raw( home_url( '/kds/' ) ),
			'adminUrl' => esc_url_raw( admin_url( 'admin.php?page=restroflow-pos' ) ),
			'settings' => Plugin::get_public_settings(),
			'user'     => array(
				'id'           => get_current_user_id(),
				'name'         => wp_get_current_user()->display_name,
				'canSettle'    => current_user_can( 'rf_settle_order' ),
				'canDiscount'  => current_user_can( 'rf_apply_discount' ),
				'canPrintBill' => current_user_can( 'rf_print_bill' ),
				'canVoid'      => current_user_can( 'rf_void_order' ),
				'canReports'   => current_user_can( 'rf_view_reports' ),
			),
		);

		$js_url  = RESTROFLOW_PLUGIN_URL . 'build/' . $bundle . '.js';
		$css_url = RESTROFLOW_PLUGIN_URL . 'build/' . $bundle . '.css';
		$has_css = file_exists( RESTROFLOW_PLUGIN_DIR . 'build/' . $bundle . '.css' );
		$asset   = is_readable( RESTROFLOW_PLUGIN_DIR . 'build/' . $bundle . '.asset.php' )
			? require RESTROFLOW_PLUGIN_DIR . 'build/' . $bundle . '.asset.php'
			: array( 'version' => RESTROFLOW_VERSION );

		$version = isset( $asset['version'] ) ? (string) $asset['version'] : RESTROFLOW_VERSION;

		nocache_headers();
		status_header( 200 );
		?>
<!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1" />
	<title><?php echo esc_html( $title ); ?></title>
		<?php if ( $has_css ) : ?>
		<?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet ?>
		<link rel="stylesheet" href="<?php echo esc_url( add_query_arg( 'ver', $version, $css_url ) ); ?>" />
	<?php endif; ?>
	<script>window.restroflowConfig = <?php echo wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?>;</script>
</head>
<body class="rf-standalone rf-app-<?php echo esc_attr( $bundle ); ?>">
	<div id="restroflow-<?php echo esc_attr( $bundle ); ?>-root"></div>
	<?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript ?>
	<script src="<?php echo esc_url( add_query_arg( 'ver', $version, $js_url ) ); ?>" defer></script>
</body>
</html>
		<?php
	}

	/**
	 * Render the signed, mobile-friendly public GST bill page with PDF download button.
	 */
	private function render_public_bill(): void {
		$order_id = absint( get_query_var( 'restroflow_order_id' ) );
		$hash     = sanitize_text_field( (string) get_query_var( 'restroflow_bill_hash' ) );

		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
		if ( ! $order instanceof \WC_Order ) {
			status_header( 404 );
			echo esc_html__( 'Receipt not found.', 'restroflow' );
			return;
		}

		if ( ! WhatsAppReceiptAddon::verify_hash( $order->get_id(), $order->get_order_key(), $hash ) ) {
			status_header( 403 );
			echo esc_html__( 'Invalid or expired bill link.', 'restroflow' );
			return;
		}

		$data    = ( new ReceiptService() )->get_receipt_data( $order );
		$pdf_url = WhatsAppReceiptAddon::get_pdf_url( $order->get_id(), $hash, (string) ( $data['receipt_width'] ?? '80mm' ) );
		$a4_url  = WhatsAppReceiptAddon::get_pdf_url( $order->get_id(), $hash, 'a4' );

		nocache_headers();
		status_header( 200 );
		$html = ( new ReceiptService() )->render_bill_html( $data, '80mm' );

		$actions  = '<div class="rf-no-print" style="max-width:76mm;margin:12px auto 0;display:flex;gap:8px;justify-content:center;">';
		$actions .= '<a href="' . esc_url( $pdf_url ) . '" style="padding:8px 12px;background:#1d4ed8;color:#fff;text-decoration:none;border-radius:6px;font-size:12px;">' . esc_html__( 'Download PDF (80mm)', 'restroflow' ) . '</a>';
		$actions .= '<a href="' . esc_url( $a4_url ) . '" style="padding:8px 12px;background:#374151;color:#fff;text-decoration:none;border-radius:6px;font-size:12px;">' . esc_html__( 'A4 PDF', 'restroflow' ) . '</a>';
		$actions .= '</div>';

		if ( ! empty( $data['upi_uri'] ) ) {
			$actions .= '<div class="rf-no-print" style="max-width:76mm;margin:10px auto 0;text-align:center;">';
			$actions .= '<a href="' . esc_url( (string) $data['upi_uri'] ) . '" style="display:inline-block;padding:8px 14px;background:#15803d;color:#fff;text-decoration:none;border-radius:6px;font-size:12px;">' . esc_html__( 'Pay Balance via UPI', 'restroflow' ) . '</a>';
			$actions .= '</div>';
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo str_replace( '</body>', $actions . '</body>', $html );
	}
}
