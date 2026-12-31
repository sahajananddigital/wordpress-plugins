# Changelog

All notable changes to **RestroFlow POS** will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- **Enable / Disable Tax (GST) toggle:** Added `gst_enabled` setting in Admin (`Store & GST`), REST API (`OrdersController`, `SettingsController`), receipts (`ReceiptService`, `printReceipt.js`), and POS cart (`PosApp.js`) to skip tax calculation and hide CGST/SGST rows when disabled.
- **Sales & Item-Wise Reports dashboard:** Extended `GET /reports/day-end` with `start_date`, `end_date`, `product_id` filter, `total_items_sold`, `cash_total`, `online_total`, `items_sold`, `available_items`, and `orders` list; added **Sales & Reports** tab (`src/app/admin/ReportsTab.js`) with date presets (`Today`, `Yesterday`, `Last 7 Days`, `This Month`), custom date range pickers, item filter dropdown, KPI cards, payment-mode bars, item-wise table, CSV export, and a quick **Reports** link in the POS topbar.
- **Full-screen Settings & Menu/Categories Manager:** Made the Admin Settings workspace full fluid width (`width: 100%`), added `POST/DELETE /menu/categories` and `POST/PATCH/DELETE /menu/items` REST endpoints in `MenuController.php`, and added the **Menu & Categories** tab (`src/app/admin/MenuTab.js`) to create/delete WooCommerce categories and add/edit/trash menu products with dietary & KDS station tags.
- **Self-hosted GitHub Releases updater:** Added `Update URI` header, `src/Core/Updater.php` (Misha Rudrastyh + WP 5.8+ `update_plugins_{$host}` hook, changelog modal via `plugins_api`, folder-name fix, cache purge on upgrade, and one-click **Check for updates** link on the Plugins screen), and generated `docs/restroflow-pos/info.json`.

### Security
- Masked `whatsapp_webhook_url` and `whatsapp_webhook_key` in `/pos/` & `/kds/` inline config via `Plugin::get_public_settings()` and added `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT` encoding in `AppRouter.php` to prevent secret leakage and `<script>` breakout XSS.
- Hardened webhook delivery (`WhatsAppReceiptAddon`, `SettingsController`) with HTTPS-only validation (overrideable via `restroflow_allow_insecure_webhook`) and `wp_safe_remote_post( reject_unsafe_urls => true )`, plus preserved existing API keys when left blank on save.
- Blocked arbitrary/negative price injection in `OrdersController::append_items_to_order()` (published products only for non-admins; custom prices clamped `>= 0` and gated to `rf_manage_settings`).
- Added open-order state guards (`409 Conflict`) preventing double-settlement or mutation of completed/closed orders, prevented detaching occupied tables with unpaid orders (`TablesController`), capped report spans to 366 days (`ReportsController`), sanitized PDF `Content-Disposition` filenames, rejected empty `$order_key` in `verify_hash()`, explicitly disabled Dompdf `isRemoteEnabled`, switched `Updater` to `wp_safe_remote_get()` with HTTPS checks, neutralized CSV formula injection in `ReportsTab.js`, and validated PDF URL schemes in `printReceipt.js`.

### Fixed
- **Settle flow:** Replaced unstyled `@wordpress/components` modal/inputs in `SettleModal` and `ModifierModal` with self-contained accessible Material-3 dialogs; `Settle (F8)` now also supports open orders with new unsent draft items and express checkout directly from a draft cart, and `+ Split UPI QR` auto-splits even when the full amount is already allocated so the dynamic UPI QR renders immediately.
- **Bill printing context loss:** `Bill (F4)` now opens the formatted thermal receipt in a dedicated new print window (`src/app/lib/printReceipt.js`) with Print/PDF/Close controls and popup-blocker fallback link, keeping `/pos/` completely intact.
- **Draft loss on table switch:** Persisted unsent draft items per table/order (`draftsByKey` + IndexedDB `drafts_v1`) with live `X draft` pill badges on table cards so switching tables never discards items.
- **KDS dark-mode contrast & timer timezone bug:** Fixed unreadable dark-on-dark text/buttons on `/kds/` and computed `elapsed_seconds` server-side in `KotsController` using `wp_timezone()` (fixed `336m` UTC offset drift → accurate `7m`/`8m`).
- **Admin toggle black bar glitch:** Replaced unstyled `@wordpress/components` `ToggleControl` / `TextControl` / `SelectControl` in `AdminApp.js` with accessible Material-3 switches and inputs so native checkbox chrome no longer bleeds through, and added the WhatsApp Message Template editor.

### Changed
- Upgraded `/pos/` and `/kds/` visual design to Google Material-3 standards (clean topbar with live clock and active table count, full-width search bar with `/` shortcut keycap, category counts, FSSAI Veg/Non-Veg emblems, live in-cart tile badges, tinted table cards, progress bar in Settle modal, and optional WhatsApp phone input).
- Widened print popup toolbar to `380px` so action buttons stay on a single row.

## [1.0.0] - 2026-12-31

### Added
- Core OOP PHP 8.1+ plugin architecture (`RestroFlow\` PSR-4 autoloading) with WooCommerce HPOS compatibility (`custom_order_tables`).
- Two lean indexed custom tables created via `dbDelta()`: `{$wpdb->prefix}rf_tables` (seeded with `T1`–`T8`) and `{$wpdb->prefix}rf_kots`.
- Role separation with custom capabilities: `rf_captain` (open tables, add items, fire KOTs) and `rf_cashier` (discounts, proforma bills, split settlement, day-end reports), plus full access for `administrator` and `shop_manager`.
- Versioned REST API under `/wp-json/restroflow/v1/` (zero `admin-ajax.php`) with capability and `X-WP-Nonce` permission guards: `/menu`, `/tables`, `/orders`, `/orders/{id}/kot`, `/orders/{id}/bill`, `/orders/{id}/settle`, `/orders/{id}/receipt.pdf`, `/kots`, `/reports/day-end`, and `/settings`.
- Delta KOT workflow: appends newly added items to open WooCommerce `on-hold` orders and inserts only unsent items into `rf_kots`; auto-fires KOTs for native WooCommerce online orders.
- Split payment settlement (`cash`, `upi`, `card`, `online`) stored in `_rf_payments` order meta with cash presets, change calculation, and dynamic `upi://pay?...` QR code generation.
- `WhatsAppReceiptAddon` (`src/Addons/WhatsAppReceiptAddon.php`) providing HMAC-signed public bill links (`/restroflow-bill/{id}/{hash}/`), A4 & 80mm thermal PDF receipts (`dompdf/dompdf` with pure-PHP PDF 1.4 fallback), one-tap `wa.me` share links, and optional non-blocking webhook bridge.
- Modular extensibility via `AddonInterface`, `AbstractAddon`, `AddonManager` (`restroflow_addons_register`), core PHP actions/filters, and JS hooks on `window.restroflow.hooks`.
- Standalone React SPAs for `/pos/` (3-panel billing terminal with keyboard shortcuts `/`, `F2`, `F4`, `F8`, `Enter` and IndexedDB optimistic cache), `/kds/` (dark-mode polling display with elapsed timers), and WordPress Admin Settings built with `@wordpress/ui@0.29.1`, `@wordpress/theme@5.2.1`, and `@wordpress/components` fallback.
- Printable 58mm and 80mm thermal `@media print` receipt templates.
- WordPress Playground `blueprint.json`, `.wp-env.json`, PHPCS (`WordPress-Extra`, `WordPress-Docs`), PHPStan (Level 6), Brain Monkey unit tests, WooCommerce HPOS integration tests, Playwright E2E suite, and GitHub Actions CI workflow.
- Documentation under `docs/` (`architecture.md`, `rest-api.md`, `extensibility.md`).

### Changed
- Declared WooCommerce as a native WordPress dependency via `Requires Plugins: woocommerce` (`Requires at least: 6.5`) while retaining an `admin_notices` fallback warning for WP < 6.5 or deactivated WooCommerce.
- Added `suggest.wpackagist-plugin/woocommerce` in `composer.json` for Composer/Bedrock-managed sites without bundling WooCommerce in `vendor/`.
- Configured Webpack to produce self-contained standalone bundles for `/pos/`, `/kds/`, and Admin (removed `DependencyExtractionWebpackPlugin` to avoid missing `window.wp.*` globals on standalone SPA shells).
