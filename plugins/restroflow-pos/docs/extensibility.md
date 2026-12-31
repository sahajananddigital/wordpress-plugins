# Extensibility Guide

RestroFlow POS exposes a typed PHP add-on contract, WordPress actions/filters, and a React `@wordpress/hooks` registry on `window.restroflow.hooks`.

## PHP Add-on Registration
Implement `RestroFlow\Core\AddonInterface` or extend `RestroFlow\Core\AbstractAddon`, then register on `restroflow_addons_register`:

```php
use RestroFlow\Core\AbstractAddon;
use RestroFlow\Core\AddonManager;

final class MyCustomAddon extends AbstractAddon {
	public function get_id(): string {
		return 'my-custom-addon';
	}
	public function get_name(): string {
		return 'My Custom Add-on';
	}
	public function get_version(): string {
		return '1.0.0';
	}
	public function register(): void {
		$this->add_action( 'restroflow_order_settled', array( $this, 'handle_settled' ), 10, 2 );
	}
}

add_action(
	'restroflow_addons_register',
	static function ( AddonManager $manager ): void {
		$manager->register( new MyCustomAddon() );
	}
);
```

## Core PHP Actions & Filters
- **Bootstrap & REST:** `restroflow_init`, `restroflow_addons_register`, `restroflow_rest_routes_registered`, `restroflow_rest_permissions`
- **Orders & Settlement:** `restroflow_order_payload`, `restroflow_order_created`, `restroflow_order_updated`, `restroflow_gst_calculation`, `restroflow_payment_modes`, `restroflow_before_order_settle`, `restroflow_order_settled`
- **KOT & Kitchen:** `restroflow_kot_items`, `restroflow_kot_created`, `restroflow_kot_status_changed`
- **Tables:** `restroflow_table_status_changed`
- **Receipts & Print:** `restroflow_receipt_data`, `restroflow_upi_qr_string`, `restroflow_kot_template_html`
- **WhatsApp:** `restroflow_whatsapp_message`, `restroflow_whatsapp_sent`
- **Reporting:** `restroflow_day_end_summary`

## React Frontend Hooks (`window.restroflow.hooks`)
Available filter hooks:
- `restroflow.pos.payment_modes` — inject custom payment modes into the Settle modal.
- `restroflow.pos.cart_actions` — append custom action buttons beneath the active cart.
- `restroflow.admin.settings_tabs` — add settings tabs inside the Admin screen.
- `restroflow.kds.ticket_meta` — append metadata chips to KDS ticket cards.
