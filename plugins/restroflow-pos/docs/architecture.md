# RestroFlow POS Architecture

## Core Principles
1. **WooCommerce HPOS + 2 Custom Tables Only**
   - Menu items, categories, variations/modifiers, GST tax classes, customers, and settled orders use WooCommerce HPOS (`wp_wc_orders`).
   - Only two custom tables are created via `dbDelta()` in [Schema.php](../src/Database/Schema.php):
     - `{$wpdb->prefix}rf_tables`: `id`, `floor_name`, `table_name`, `capacity`, `status` (`vacant|occupied|billed|reserved`), `current_order_id`, `updated_at`.
     - `{$wpdb->prefix}rf_kots`: `id`, `kot_number`, `order_id`, `station`, `items_json`, `status` (`pending|preparing|ready|served`), `printed_at`, `created_at`.
2. **No `admin-ajax.php`**
   - All client-server traffic goes through `/wp-json/restroflow/v1/` with `X-WP-Nonce` and capability checks.
3. **Decoupled Standalone SPAs**
   - [AppRouter.php](../src/Frontend/AppRouter.php) serves `/pos/` and `/kds/` without the WP Admin bar, theme header, sidebar, or footer.
   - Webpack bundles `pos.js`, `kds.js`, and `admin.js` as self-contained artifacts using `@wordpress/ui`, `@wordpress/theme` (`--wpds-*` tokens), and `@wordpress/components` fallback.

## Key Workflows
- **Unsettled Open Orders & Delta KOTs:** Orders save as WooCommerce `on-hold` linked to `rf_tables.current_order_id`. When firing a KOT (`POST /orders/{id}/kot`), each line item is tracked with `_rf_kot_sent` meta so subsequent KOTs insert **only newly added items** into `rf_kots`.
- **Online Order Auto-KOT:** `Plugin::handle_online_order_kot()` listens on `woocommerce_order_status_processing` and `woocommerce_payment_complete`, skips POS-originated orders (`_rf_order_source === 'pos'`), and prevents duplicates via `_rf_online_kot_fired`.
- **Split Settlement:** `SplitPaymentValidator` enforces `SUM(payments.amount) >= grand_total`, computes cash change returned, persists `_rf_payments` meta, marks the order `completed`, resets the table to `vacant`, and triggers `restroflow_order_settled`.
- **WhatsApp Billing Notifications:** `WhatsAppReceiptAddon` listens on `restroflow_order_settled`, generates an HMAC-SHA256 bill hash (verified with `hash_equals()`), stores signed bill/PDF/`wa.me` URLs in order meta, and optionally dispatches a non-blocking `wp_remote_post()` webhook (`timeout: 5`, `blocking: false`).

## Roles & Capabilities
| Capability | `rf_captain` | `rf_cashier` | `administrator` / `shop_manager` |
| --- | :---: | :---: | :---: |
| `rf_access_pos`, `rf_manage_tables`, `rf_create_order`, `rf_fire_kot`, `rf_view_kds` | Yes | Yes | Yes |
| `rf_settle_order`, `rf_apply_discount`, `rf_view_reports`, `rf_print_bill` | No | Yes | Yes |
| `rf_void_order`, `rf_manage_settings` | No | No | Yes |
