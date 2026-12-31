# RestroFlow POS

Fast, touch-first WordPress & WooCommerce HPOS Restaurant POS and Kitchen Display System (KDS) alternative to Petpooja.

## Architecture Highlights
- **WooCommerce HPOS + 2 Custom Tables Only:** Uses WooCommerce for menu items, variations, GST taxes, customers, and orders (`wp_wc_orders`). Creates only `{$wpdb->prefix}rf_tables` and `{$wpdb->prefix}rf_kots`.
- **REST API (`/wp-json/restroflow/v1/`):** Zero `admin-ajax.php` calls. Strict capability/nonce permission callbacks with `restroflow_rest_permissions` filter.
- **WordPress Design System First:** Built with `@wordpress/ui`, `@wordpress/theme` (`--wpds-*` design tokens), and `@wordpress/components` fallback.
- **Standalone SPAs:** `/pos/` (Billing Terminal) and `/kds/` (Kitchen Display System) render without WP Admin bar or theme chrome.
- **Delta KOTs:** Appends newly added items to open WooCommerce `on-hold` orders and inserts only newly added items into `rf_kots`.
- **Split Payments & Dynamic UPI QR:** Stores `_rf_payments` breakdown meta and auto-renders `upi://pay?...` QR codes.
- **WhatsApp Billing Notifications (`WhatsAppReceiptAddon`):** Signed public bill URL (`/restroflow-bill/{id}/{hash}/`), PDF endpoint (`/wp-json/restroflow/v1/orders/{id}/receipt.pdf?hash={hash}`), one-tap `wa.me` share link, and optional async webhook bridge.
- **Extensibility:** Typed `AddonInterface`, `AbstractAddon`, `AddonManager` (`restroflow_addons_register`), plus `window.restroflow.hooks` (`@wordpress/hooks`).

## Installation & Build
Requires **WordPress 6.5+** and **WooCommerce** (declared via the `Requires Plugins: woocommerce` header; WP < 6.5 shows a fallback admin notice). For Bedrock / Composer-managed sites, add `wpackagist-plugin/woocommerce` alongside this plugin.

```bash
cd plugins/restroflow-pos
composer install
npm install
npm run build
```

## Quick Local Preview (WordPress Playground)
```bash
npm run playground
```
Uses `blueprint.json` to automatically install and activate WooCommerce, enable HPOS, set pretty permalinks, and mount RestroFlow POS.

## Documentation & Changelog
- [Architecture Overview](docs/architecture.md)
- [REST API Reference](docs/rest-api.md)
- [Extensibility Guide](docs/extensibility.md)
- [Changelog](CHANGELOG.md)

## Quality Assurance & Testing Commands
```bash
# PHP Coding Standards (WPCS: WordPress-Extra + WordPress-Docs + PHP 8.1+)
composer lint
composer lint:fix

# Static Analysis (PHPStan Level 6)
composer phpstan

# Unit Tests (Brain Monkey — zero DB / zero WP bootstrap)
composer test:unit

# Integration Tests (WooCommerce HPOS via wp-env)
npm run env:start
composer test:integration

# Playwright E2E Tests (5 restaurant scenarios)
npx playwright install chromium
npm run test:e2e
```
