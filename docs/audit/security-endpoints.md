# Fastilie v0.9.6.0 — Endpoint Security Audit Inventory

Audited across all 48 PHP endpoints in `admin/`, `api/`, `modules/*/api.php`, `modules/*/admin.php`, `modules/shop/{callback,cron,download,invoice,webhooks}.php`, and core operational libraries (`backup-manager.php`, `site-publish.php`, `updater.php`).

## Endpoint Security Matrix

| Endpoint | Methods | Auth Check | RBAC Perm | CSRF Check | Rate Limit | Verified Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| `admin/fonts.php` | GET | Session (`fi_require_perm_page`) | `settings` | N/A (read-only view) | No | Verified |
| `admin/health.php` | GET | Session (`fi_require_perm_page`) | `audit_view` | N/A (read-only view) | No | Hardened in 0.9.6.0 |
| `admin/index.php` | GET, POST | Login form + `fi_logged_in()` | Per-widget `fi_admin_can()` | `hash_equals` CSRF token on POST login | `login_attempts` lock + backoff | Verified |
| `admin/layout.php` | Library | Included only by admin views | Filters nav via `fi_admin_can()` | Outputs CSRF meta tag | No | Verified |
| `admin/logout.php` | POST | Session | Authenticated admin | `hash_equals` CSRF token | No | Verified |
| `admin/onboarding.php` | GET, POST | `fi_logged_in()` | Authenticated admin | `fi_verify_csrf()` on POST | No | Verified |
| `admin/preview.php` | GET | `fi_logged_in()` | Authenticated admin | N/A (read-only sandbox preview) | No | Verified |
| `admin/seo.php` | GET | Session (`fi_require_perm_page`) | `seo` | N/A (mutations via `api/seo.php`) | No | Hardened in 0.9.6.0 |
| `admin/setup.php` | GET, POST | One-time `storage/setup-token.txt` (`hash_equals`); returns 404 once `admin.json` exists | Owner bootstrap | One-time token bound | No | Hardened in 0.9.6.0 |
| `admin/site.php` | GET | Session (`fi_require_perm_page`) | `site` | N/A (mutations via `api/site.php`) | No | Verified |
| `admin/system.php` | GET | Session (`fi_require_perm_page`) | `audit_view` (actions gated by `system`) | N/A (mutations via `api/system.php`) | No | Verified |
| `admin/updater.php` | GET | `fi_logged_in()` + `fi_admin_role() === 'owner'` | `owner` only | N/A (mutations via `api/updater.php`) | No | Verified |
| `admin/visual-editor.php` | GET | Session (`fi_require_perm_page`) | `content` | N/A (mutations via `api/save.php`) | No | Verified |
| `api/content.php` | GET | Public read-only site content (`is_admin` flag via `fi_logged_in()`) | Public (non-sensitive content) | N/A (GET only; 405 on POST) | No | Verified |
| `api/fonts.php` | GET, POST | `fi_require_perm('settings')` | `settings` | `fi_verify_csrf()` on POST | No | Verified |
| `api/pages.php` | GET, POST | `fi_require_admin()` + `fi_require_perm('pages')` | `pages` | `fi_verify_csrf()` on POST | No | Verified |
| `api/partials.php` | GET, POST | `fi_require_admin()` + `fi_require_perm('partials')` | `partials` | `fi_verify_csrf()` on POST | No | Verified |
| `api/save.php` | POST | `fi_require_admin()` + `fi_require_perm('content')` | `content` | `fi_verify_csrf()` | No | Verified |
| `api/scan.php` | POST | `fi_require_admin()` + `fi_require_perm('site')` | `site` | `fi_verify_csrf()` | No | Verified |
| `api/seo.php` | GET, POST | `fi_require_admin()` + `fi_require_perm('seo')` | `seo` | `fi_verify_csrf()` on POST | No | Verified |
| `api/site.php` | GET, POST | `fi_require_admin()` + `fi_require_perm('site')` | `site` | `fi_verify_csrf()` on POST | No | Verified |
| `api/system.php` | GET, POST | `fi_require_admin()` + `fi_require_perm()` | `audit_view` / `system` | `fi_verify_csrf()` on POST | No | Verified |
| `api/updater.php` | GET, POST | `fi_require_admin()` + `fi_admin_role() === 'owner'` | `owner` only | `fi_verify_csrf()` on POST | No | Verified |
| `api/upload.php` | POST | `fi_require_admin()` + `fi_require_perm('content')` | `content` | `fi_verify_csrf()` | No | Verified |
| `modules/blog/admin.php` | GET | Session (`fi_require_perm_page`) | `blog` | N/A (mutations via `modules/blog/api.php`) | No | Hardened in 0.9.6.0 |
| `modules/blog/api.php` | GET, POST | `fi_require_admin()` + `fi_require_perm('blog')` | `blog` | `fi_verify_csrf()` on POST | No | Verified |
| `modules/campaigns/admin.php` | GET | Session (`fi_require_perm_page`) | `campaigns` | N/A (mutations via `modules/campaigns/api.php`) | No | Verified |
| `modules/campaigns/api.php` | GET, POST | Public read of active banner; `fi_require_perm('campaigns')` on mutations | `campaigns` | `fi_verify_csrf()` on POST | No | Verified |
| `modules/forms/admin.php` | GET | Session (`fi_require_perm_page`) | `forms` | N/A (mutations via `modules/forms/api.php`) | No | Verified |
| `modules/forms/api.php` | GET, POST | Public form submission; `fi_require_perm('forms')` on admin actions | `forms` | `fi_verify_csrf()` on admin POST | Per-IP rate limit on public submit | Verified |
| `modules/media/admin.php` | GET | Session (`fi_require_perm_page`) | `media` | N/A (mutations via `modules/media/api.php`) | No | Verified |
| `modules/media/api.php` | GET, POST | `fi_require_perm('media')` | `media` | `fi_verify_csrf()` on POST | No | Verified |
| `modules/reviews/admin.php` | GET | Session (`fi_require_perm_page`) | `reviews` | N/A (mutations via `modules/reviews/api.php`) | No | Verified |
| `modules/reviews/api.php` | GET, POST | Public approved reviews; `fi_require_perm('reviews')` on moderation | `reviews` | `fi_verify_csrf()` on admin POST | Per-IP rate limit on submit | Verified |
| `modules/shop/admin.php` | GET | Session (`fi_require_perm_page`) | `shop` (orders tab gated by `orders`) | N/A (mutations via `modules/shop/api.php`) | No | Verified |
| `modules/shop/api.php` | GET, POST | Public catalog/cart/checkout; customer session for `my_orders` (IDOR-scoped to `$uid`); `fi_require_perm('shop'/'orders')` on admin actions | `shop` / `orders` | `fi_verify_csrf()` on admin POST | `fi_shop_checkout_rate_limit()` (15/5min) | Verified |
| `modules/shop/callback.php` | GET | Public gateway redirect; verifies against gateway API + order authority under `fi_with_lock('shop_verify_' . $orderId)` | Public gateway callback | N/A (gateway redirect; idempotent on replay) | Lock-serialized per order | Verified |
| `modules/shop/cron.php` | GET | Constant-time `hash_equals` on `cron_token` (`?token=` or `X-Cron-Token`); 403 on mismatch | Secret token | N/A (machine cron) | No | Verified |
| `modules/shop/download.php` | GET | HMAC-SHA256 signed URL (`fi_shop_download_verify`) + `payment_status === 'paid'` + expiry check | Signed token (IDOR-proof) | N/A (signed GET) | No | Verified |
| `modules/shop/invoice.php` | GET | Admin (`fi_admin_can('orders')`) OR customer owner (`hash_equals($order['user_id'], $uid)`); 403 otherwise | `orders` or owner | N/A (read-only invoice) | No | Verified |
| `modules/shop/webhooks.php` | Library | Outbound HMAC-SHA256 signed webhooks (`X-Fastilie-Signature`) with SSRF private-IP blocking | Internal library | N/A | No | Verified |
| `modules/users/admin.php` | GET | Session (`fi_require_perm_page`) | `users` | N/A (mutations via `modules/users/api.php`) | No | Hardened in 0.9.6.0 |
| `modules/users/api.php` | GET, POST | Customer auth/profile (`fi_users_verify_user_csrf()`) scoped to active session `$uid`; admin actions require `fi_require_perm('users')` + `fi_verify_csrf()` | `users` (admin) / self (customer) | `fi_users_verify_user_csrf()` / `fi_verify_csrf()` | Per-IP + per-account rate limit | Verified |
| `modules/wp-migrator/admin.php` | GET | Session (`fi_require_perm_page`) | `settings` | N/A (mutations via `modules/wp-migrator/api.php`) | No | Verified |
| `modules/wp-migrator/api.php` | GET, POST | `fi_require_perm('settings')` | `settings` | `fi_verify_csrf()` on POST | No | Verified |
| `backup-manager.php` | Library | Called only by `api/system.php` (`system` perm + CSRF); validates SHA-256 manifest, blocks Zip Slip, symlinks, and executables | Internal library | Enforced by caller | No | Verified |
| `site-publish.php` | Library | Called only by `api/site.php` (`site` perm + CSRF); strips dangerous extensions, blocks Zip Slip & symlinks | Internal library | Enforced by caller | No | Verified |
| `updater.php` | Library | Called only by `api/updater.php` (`owner` + CSRF); validates ZIP structure, blocks Zip Slip & protected paths | Internal library | Enforced by caller | No | Verified |

## Additional Defense-in-Depth Controls Verified

- **Web Server Hardening**:
  - `.htaccess` enforces `Options -Indexes`, `RewriteRule ^(storage|config|backups)(/|$) - [F,L]`, `<FilesMatch>` blocking `.json`, `.log`, `.bak`, `.tmp`, `.md`, `.txt`, `.sqlite`, `.sqlite3`, `.db`, `.sql`, `.lock`, `.zip`, `.flag` (with explicit allow for `robots.txt`), and security headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `Strict-Transport-Security`).
  - `uploads/.htaccess` disables directory listing, blocks `.php*`, `.phtml`, `.phar`, `.cgi`, `.pl`, `.py`, `.sh`, and sets `php_flag engine off`.
  - `nginx.conf.example` blocks `^/(storage|config|backups)/`, dotfiles, sensitive file extensions, and PHP execution inside `/uploads/`.
- **Log Redaction**: `error-log.php` redacts `pass`, `secret`, `token`, `key`, `auth`, `cookie`, and `hash` fields in both structured context and free-text log messages before writing to `storage/error.log`.
- **Payment Idempotency**: `fi_shop_gateway_verify()` serializes verification per order via `fi_with_lock('shop_verify_' . $orderId)` and short-circuits with `already_paid: true` when `payment_status === 'paid'`, preventing double-processing or duplicate webhook/stock mutations on callback replay.
