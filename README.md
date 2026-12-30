# Fastilie

**Current version:** `0.9.8.10`  
**Status:** Production-hardened pre-1.0 release with tiered storage (JSON / SQLite / MySQL), full RBAC & CSRF enforcement, and automated security/functional test coverage.

Fastilie is a lightweight PHP content-management layer for static HTML, CSS, and JavaScript websites, designed for Linux shared hosting (cPanel & DirectAdmin) with Apache—no database and no Node.js required.

## Key Capabilities (v0.9.8.10)

- **Page-by-Page HTML Manager:** Upload individual AI-generated HTML pages one by one with custom URL slugs (`/`, `/about`, `/login`, `/profile`), independent per-page backups/rollback, and optional private-page auth protection.
- **Custom AI HTML Blog Templates:** Upload your own `blog.html` and `post.html` designs in the Blog module using declarative `data-fi-slot` and `data-fi-template="post-card"` attributes while still publishing fast static HTML under `/blog/`.
- **Users & Complete Profile Module (`modules/users/` & `/assets/auth.js`):** Two-tier JSON storage (no database), registration and login via email or mobile number, full profile editing (name, email, mobile, bio, avatar upload, flexible `meta` fields), password change, built-in pure-PHP SMTP + SMS presets/webhook recovery, admin warning when recovery channels are not configured, and a manual 1-hour one-time reset link generator.
- **ZIP Site Import, Isolated Preview & Rollback:** Secure ZIP validation (Path Traversal, symlinks, executables/PHP, embedded `<?php`, reserved Fastilie paths, size/count limits), authenticated isolated preview (`/admin/preview.php`), automatic backups, failure auto-recovery, and one-click rollback without touching Fastilie content, users, settings, or module data.
- **Automatic HTML Scanner, Mapping & SEO:** Discovers editable text, image, and link elements across static pages and syncs them via `/assets/client.js`.

## Requirements

- PHP 8.2+
- Apache with `.htaccess` support
- PHP extensions: `DOM`, `mbstring`, `fileinfo`, `json`, and `zip` (`ZipArchive`)
- Writable `storage` and `uploads` directories

## Automated Tests

```bash
php tests/run-tests.php
```

## Documentation

- [Persian README](README-FA.md)
- [Persian installation guide](docs/INSTALL-FA.md)
- [Persian user guide](docs/USER-GUIDE-FA.md)
- [Release policy](docs/RELEASE.md)
- [Changelog](CHANGELOG.md)

## License

MIT. See [LICENSE](LICENSE).

## AI-First & WordPress Migration Features (`0.9.8.10`)

- **Zero-Code Forms (`data-fi-form`)**: Connect any HTML form directly to `/modules/forms/admin.php` with automatic Honeypot anti-spam, rate limiting, and safe CSV export.
- **AI Prompt Helper & Smart Auto-Inject**: Copy ready-to-use prompts from `/admin/site.php`; `client.js` and `auth.js` are injected automatically when needed.
- **Global Partials (`data-fi-partial`)**: Manage shared headers, footers, and navigation once across all pages.
- **Visual Click-to-Edit Editor (`/admin/visual-editor.php`)**: Click texts, images, or links directly on your live page to edit and upload replacements.
- **SEO, Auto `sitemap.xml` / `robots.txt` & 301 Redirects (`/admin/seo.php`)**: Per-page SEO/Open Graph controls and safe `.htaccess` 301 redirects for migrating from WordPress.
- **Security & Hosting Health Check (`/admin/health.php`)**: Live checks for PHP version/extensions, `storage/` permissions, `.htaccess` guards, HTTPS, and recovery channels.

## WordPress & WooCommerce Replacement Modules (Phases A–D)

- **Hybrid Database (JSON / SQLite / MySQL) & Multi-Admin RBAC (`/admin/system.php`)**: PDO prepared statements, ACID transactions, idempotent migrations, role-based permissions (`owner`, `admin`, `shop_manager`, `editor`), and security Audit Log.
- **Shop & Iranian Gateways (`modules/shop/`, `assets/shop.js`)**: Simple/variable/digital products, coupons, shipping, zero-trust server cart, transactional stock deduction & auto-restock, ZarinPal v4, Zibal, Card-to-Card with receipt upload, COD, printable A4 invoice, HMAC-signed digital downloads, profile order history (`data-fi-user-orders`), and SSRF-safe HMAC webhooks.
- **Media Library (`modules/media/`)**: Safe uploads with automatic WebP conversion & 400px thumbnails.
- **Reviews & Ratings (`modules/reviews/`)**: Moderated reviews with verified-buyer badge and `data-fi-reviews` widget.
- **Full Backup & Restore (`backup-manager.php`)**: SHA-256 verified ZIP backups of `storage/` + `uploads/` with safe owner-only restore.
- **Automated Test Suite**: 38 functional, HTTP E2E, and security tests (`php tests/run-tests.php`).

- **Unified Admin Shell & v0.8 Hardening (Phases I–J)**: Persistent RBAC sidebar (`admin/layout.php`), offline bundled Persian WOFF2 fonts, slide-over Product Drawer, custom RTL confirm modals & Toasts (`FastilieUX`), Jalali (Tehran) dates, XSS-safe Markdown rendering, interactive multi-image product gallery, batch N+1-free SQL hydration, per-IP checkout rate limiting, modular `modules/shop/views/` + `assets/shop-admin.js`, and 48 automated/security tests.
- **Phase K (Full Unification & Performance)**: All 12 admin/module pages unified under `admin/layout.php`, live Executive KPI Dashboard on `/admin/index.php`, zero native `confirm`/`prompt` or raw `UTC` dates, double-submit button protection, keyboard-accessible tablists, modular `coupons-shipping.php` + `cart-core.php` split, 60s catalog facets micro-cache, and **50 passing automated/security tests**.
- **v0.9.1 (Phase L — Production & Growth Release)**: Root `.htaccess` DB/lock hardening + `nginx.conf.example`, Maintenance Mode, O(1)-RAM streaming backups, `shop_orders`/`shop_order_items` SQL indexes, `AggregateRating` + `BreadcrumbList` Product JSON-LD, postal `tracking_code` & Guest Order Tracking (`data-fi-shop="track-order"`), UTF-8 BOM formula-safe Orders CSV Export, Passwordless Mobile OTP Login/Registration, Bulk Products/Orders actions, Modal/Drawer Focus Trap, and **54 passing automated/security tests**.
