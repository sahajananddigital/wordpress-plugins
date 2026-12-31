# REST API Reference

Base URL: `/wp-json/restroflow/v1/`

All authenticated endpoints validate the `X-WP-Nonce` header (when supplied) against `wp_rest`, require a logged-in user holding the listed capability, and pass through `apply_filters( 'restroflow_rest_permissions', $allowed, $request, $capability )`.

## Endpoints

| Method | Route | Capability | Purpose |
| --- | --- | --- | --- |
| `GET` | `/menu` | `rf_access_pos` | List WooCommerce categories, products, and variations (`?search=&category=`). |
| `POST` | `/menu/categories` | `rf_manage_settings` | Create a new WooCommerce `product_cat` category. |
| `DELETE` | `/menu/categories/{id}` | `rf_manage_settings` | Delete a WooCommerce `product_cat` category. |
| `POST` | `/menu/items` | `rf_manage_settings` | Create a new simple menu product (`name`, `price`, `category_id`, `dietary`, `station`, `in_stock`). |
| `PATCH`/`PUT` | `/menu/items/{id}` | `rf_manage_settings` | Update an existing WooCommerce menu product. |
| `DELETE` | `/menu/items/{id}` | `rf_manage_settings` | Trash a WooCommerce menu product. |
| `GET` | `/tables` | `rf_access_pos` | List dining tables ordered by floor and ID. |
| `POST` | `/tables` | `rf_manage_settings` | Create a new table (`floor_name`, `table_name`, `capacity`). |
| `PATCH`/`PUT` | `/tables/{id}` | `rf_manage_tables` | Update table status or linked `current_order_id`. |
| `GET` | `/orders` | `rf_access_pos` | List open (`on-hold`, `pending`) orders (`?type=dine_in\|takeaway`). |
| `POST` | `/orders` | `rf_create_order` | Create an unsettled `on-hold` order and optionally lock a table. |
| `GET` | `/orders/{id}` | `rf_access_pos` | Fetch a single order payload with GST breakdown. |
| `PATCH`/`PUT` | `/orders/{id}` | `rf_create_order` | Update customer details, flat discount (`rf_apply_discount`), or append draft items. |
| `POST` | `/orders/{id}/kot` | `rf_fire_kot` | Append optional draft `items` and insert a Delta KOT row with unsent items only. |
| `POST` | `/orders/{id}/bill` | `rf_print_bill` | Mark linked table as `billed` and return receipt payload. |
| `POST` | `/orders/{id}/settle` | `rf_settle_order` | Validate split `payments`, complete order, free table, trigger `restroflow_order_settled`. |
| `GET` | `/orders/{id}/receipt.pdf` | Signed `hash` or `rf_access_pos` | Stream `application/pdf` receipt (`?hash=...&format=58mm\|80mm\|a4`). |
| `GET` | `/kots` | `rf_view_kds` | List active KOT tickets (`?status=pending,preparing`). |
| `PATCH`/`PUT` | `/kots/{id}` | `rf_view_kds` | Transition KOT status (`pending`, `preparing`, `ready`, `served`). |
| `GET` | `/reports/day-end` | `rf_view_reports` | Date-range & item-wise sales totals, payment mode breakdown (`cash`, `upi`, `card`, `online`), items sold, and settled orders (`?date=&start_date=&end_date=&product_id=`). |
| `GET` | `/settings` | `rf_access_pos` | Fetch plugin settings (masks webhook URL/key for non-admins). |
| `POST`/`PUT`/`PATCH` | `/settings` | `rf_manage_settings` | Save sanitized plugin settings. |
| `POST` | `/updates/check` | `rf_manage_settings` | Force-check remote `info.json` manifest and return update availability. |

## Split Settlement Payload Example
```json
{
	"payments": [
		{ "mode": "cash", "amount": 500, "ref": "" },
		{ "mode": "upi",  "amount": 750, "ref": "UTR436512345678" }
	]
}
```
