# Fastilie Modules

Fastilie is organized around a lean, pure-PHP 8.2+ core (`core.php`, `core-scanner.php`, `core-utils.php`, `core-maintenance.php`, `db.php`, `rbac.php`, `hooks.php`, `slot-registry.php`, `site-manager.php`, `seo-manager.php`) and **isolated modules** under `modules/`.

## Default Built-in Modules (`tier: "default"`)

1. **`modules/blog` — Static Blog & Categories**: Persian-slug static HTML blog generator, custom root/module templates (`blog.html`, `post.html`), categories, pagination, and SEO/sitemap integration.
2. **`modules/campaigns` — Announcements & Campaigns**: Top announcement bars, promotional banners, and scheduled campaign controls injected via `client.js`.
3. **`modules/forms` — Zero-Code HTML Forms**: Automatic capture for `data-fi-form` forms with honeypot anti-spam, per-IP rate limiting, SQL/JSON storage, and CSV export.
4. **`modules/media` — Media Hub**: Unified media library with folder CRUD, 8-source usage tracking, orphan detection, in-place file replacement, and SHA-256 deduplication.
5. **`modules/reviews` — Moderation & Reviews**: Product/page review submission, moderation queue, admin replies, and rating aggregation.
6. **`modules/users` — User Accounts & Profiles**: Registration and login via email or mobile number, full profile editing, avatar upload, and SMTP/SMS/manual password recovery.

## Optional Modules (`tier: "optional"`)

7. **`modules/shop` — E-Commerce Engine**: Products, variants, categories, atomic locked cart (`cart-core.php`), coupons, Iran province/weight shipping, ACID order/stock checkout (`orders-core.php`), payment gateways (Zarinpal, IDPay, Zibal, card-to-card), and static storefront SSR. Requires SQL storage and `users`.
8. **`modules/wp-migrator` — WordPress Migration Suite**: Import posts, products, categories, media, Elementor drafts, automated reconciliation/URL audit reports, and 301 Persian-slug redirects from WordPress/WooCommerce.

## Module & Theme Contracts

- Every module declares metadata in `modules/<slug>/module.json` (`api_version: "1"`, `tier: "default" | "optional"`) and is discovered by `fi_modules_discover()`. See [`docs/MODULE-CONTRACT.md`](docs/MODULE-CONTRACT.md) and the starter template in [`docs/starter-module/`](docs/starter-module/).
- Site profiles (`corporate` JSON-only vs. `ecommerce` SQLite/MySQL) keep optional modules cleanly isolated without deleting stored data.
- Static HTML theme integration rules are documented in [`docs/THEME-CONTRACT.md`](docs/THEME-CONTRACT.md).
- Module runtime data lives strictly under `storage/modules/<slug>/` (or prefixed SQL tables via `fi_db_table()`), so disabling or replacing a theme or module never corrupts core data.
- Minimum runtime requirement: **PHP 8.2+** with `dom`, `mbstring`, `json`, `fileinfo`, and `zip` extensions.
