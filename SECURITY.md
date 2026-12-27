# Security Policy

## Supported Versions & Runtime Matrix

| Component | Supported Requirement | Notes |
| :--- | :--- | :--- |
| **Fastilie Release** | `0.9.6.x` | Pre-1.0 production-hardened release |
| **PHP Runtime** | `8.2+` (recommended `8.2` / `8.3`) | Required extensions: `dom`, `mbstring`, `fileinfo`, `json`, `zip`; recommended: `pdo_sqlite`, `pdo_mysql`, `gd` |
| **Storage Drivers** | **JSON** (atomic file writes), **SQLite** (WAL), **MySQL / MariaDB** (InnoDB) | JSON is supported for lightweight static/brochure/blog sites; SQLite or MySQL is recommended when the Shop module is active |
| **Web Servers** | Apache (`mod_rewrite`, `mod_headers`) or Nginx (`nginx.conf.example`) | Direct web access to `storage/`, `config/`, and `backups/` must be blocked |

## Shared-Hosting Production Checklist

1. **HTTPS Only:** Serve `/admin/`, `/api/`, and `/shop/` exclusively over HTTPS so session cookies (`HttpOnly`, `SameSite=Lax`, `Secure`) and HSTS headers are enforced.
2. **Directory & File Protection:** Confirm `.htaccess` (Apache) or `nginx.conf.example` (Nginx) is active and returns `403` for `/storage/`, `/config/`, `/backups/`, `*.sqlite*`, and `*.json`.
3. **Upload Isolation:** Keep `uploads/.htaccess` (or the Nginx `/uploads/` PHP-deny block) intact so uploaded files can never be executed as PHP.
4. **Least-Privilege Permissions:** Use `0750` for `storage/` and `0600` for sensitive JSON/SQLite/key files; never set `0777`.
5. **Setup Token Cleanup:** Complete `/admin/setup.php` immediately after upload and confirm `storage/setup-token.txt` has been removed.
6. **Admin Hardening:** Enable TOTP 2FA for the `owner` account in `/admin/system.php` and assign least-privilege RBAC roles (`editor`, `shop_manager`, `support`) to team members.
7. **Regular Backups:** Create and download full ZIP backups (SHA-256 verified) from `/admin/system.php` before major changes or updates.

## Reporting a Vulnerability

If you discover a security vulnerability in Fastilie:

- Open a **private security advisory** through GitHub Security Advisories for this repository.
- Do **not** disclose unpatched security issues in public issues, pull requests, or community forums.
- Include reproduction steps, affected endpoint/file, and impact so we can verify and ship a fix promptly.
