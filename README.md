# Fastilie

**Current version:** `0.9.7.9`  
**Status:** Production-hardened pre-1.0 release with tiered storage (JSON / SQLite / MySQL), full RBAC & CSRF enforcement, and automated security/functional test coverage.

Fastilie is a lightweight PHP content-management layer for static HTML, CSS, and JavaScript websites, designed for Linux shared hosting (cPanel & DirectAdmin) with Apache—no database or Node.js required.

## Download Latest Release

- **Fastilie (latest ZIP):** [Fastilie-latest.zip](https://github.com/amirfarmani/Fastilie/releases/latest/download/Fastilie-latest.zip)
- **WordPress Migration Plugin:** [fastilie-migrator.zip](https://github.com/amirfarmani/fastilie-migrator/releases/latest/download/fastilie-migrator.zip)
- **All Releases:** [GitHub Releases](https://github.com/amirfarmani/Fastilie/releases)

## Key Capabilities (`v0.9.7.9`)

- **Guided Day-1 Onboarding & Page Manager:** Two-step setup wizard, per-page AI HTML uploads with custom slugs (`/`, `/about`, `/login`, `/profile`), independent backups/rollback, and optional private-page auth protection.
- **ZIP Site Import, Isolated Preview & Rollback:** Secure ZIP validation (Path Traversal, symlinks, executables/PHP, embedded `<?php`, reserved paths, size/count limits), authenticated isolated preview (`/admin/preview.php`), automatic backups, and one-click rollback without touching content, users, settings, or module data.
- **Visual Click-to-Edit Editor & HTML Baker (`/admin/visual-editor.php`):** Edit texts, images, and links directly on live pages with surgical in-place HTML baking, global shared partials (`data-fi-partial`), and automatic HTML scanning (`client.js`).
- **AI Content Pack Sync (`/admin/ai-sync.php`):** Round-trip JSON/ZIP export and import for pages, SEO, blog posts, reviews, campaigns, and shop product copy with dry-run diff, XSS/PHP sanitization, automatic snapshots, and 1-click rollback.
- **WordPress & WooCommerce Migration (`modules/wp-migrator/`):** Clean migration from WordPress, WooCommerce, and Elementor via the [Fastilie Migrator](https://github.com/amirfarmani/fastilie-migrator) plugin, complete with 301 redirect sync and URL/report audits.
- **Custom HTML Blog Module (`modules/blog/`):** Upload custom `blog.html` and `post.html` templates using `data-fi-slot` and `data-fi-template="post-card"`, full Persian/Unicode slugs, and fast static HTML output under `/blog/`.
- **Shop & Iranian Gateways (`modules/shop/`):** Simple, variable, and digital products, coupons, shipping, zero-trust server cart, transactional stock control, ZarinPal v4, Zibal, Card-to-Card with receipt upload, COD, printable A4 invoices, HMAC-signed digital downloads, guest order tracking, and webhooks.
- **Users, Forms, Media, Reviews & Campaigns:** Email/mobile/OTP login and full profile management (`modules/users/`), zero-code forms (`data-fi-form`), WebP media library (`modules/media/`), moderated & scheduled reviews (`modules/reviews/`), and campaigns (`modules/campaigns/`).
- **SEO, Health Check & Full Backups:** Per-page SEO/Open Graph, automatic `sitemap.xml` / `robots.txt`, UTF-8 301 redirects (`/admin/seo.php`), hosting security health check (`/admin/health.php`), and SHA-256 verified full backup/restore.
- **Hybrid Storage & Multi-Admin RBAC (`/admin/system.php`):** Start zero-DB on JSON or switch to SQLite/MySQL with PDO prepared statements, ACID transactions, role-based permissions (`owner`, `admin`, `shop_manager`, `editor`), 2FA/TOTP, re-authentication, and Audit Log.

## Requirements

- PHP 8.2+
- Apache with `.htaccess` support (or Nginx using [nginx.conf.example](nginx.conf.example))
- PHP extensions: `DOM`, `mbstring`, `fileinfo`, `json`, and `zip` (`ZipArchive`)
- Writable `storage` and `uploads` directories (SQLite/MySQL optional)

## Documentation

- [Persian README](README-FA.md)
- [Persian installation guide](docs/INSTALL-FA.md)
- [Persian user guide](docs/USER-GUIDE-FA.md)
- [WordPress migration guide (Persian)](docs/WP-MIGRATION-FA.md)
- [Module contract](docs/MODULE-CONTRACT.md) & [Modules overview](MODULES.md)
- [Theme contract](docs/THEME-CONTRACT.md)
- [Security policy](SECURITY.md)
- [Changelog](CHANGELOG.md)

## License

MIT. See [LICENSE](LICENSE).
