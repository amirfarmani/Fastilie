# Release Policy

## Version Status

- Current release version: `0.9.8.1`
- Version source of truth: `VERSION`, `core.php` (`FASTILIE_VERSION`), and `release-manifest.json` (`version`) are always kept in sync.
- Package model: `single-unified-github-release` — every release ships as one unified archive without separate `hotfix` / `complete` packages.

## Validation (CI Gate)

The `.github/workflows/validate.yml` workflow runs automatically on pushes and pull requests to `main`:

1. `php -l` syntax check across all PHP files.
2. `node --check` syntax check across `assets/` and `modules/` JavaScript files.
3. Design-system and hygiene checks (zero `backdrop-filter`, zero `.bak`/`.orig`/`.tmp` or leftover `.lock` files, 100% `declare(strict_types=1)`).
4. Static structural and security audit (`php tests/verify-audit.php`).
5. Automated functional and regression test suite (`php tests/run-tests.php`).

## Publishing a GitHub Release

The `.github/workflows/build-release.yml` workflow (`workflow_dispatch`) reads `VERSION`, packages the clean repository source (excluding `.git/`, `.github/`, `tests/`, and runtime `storage/` data) into `Fastilie-v<VERSION>.zip` and `Fastilie-latest.zip`, verifies the archive contains no sensitive runtime files, and publishes GitHub Release `v<VERSION>` (`Fastilie v<VERSION>`) as `latest`.

## 1-Click Core Updater Compatibility

Fastilie's built-in updater (`updater.php`) queries `https://github.com/amirfarmani/Fastilie/releases/latest`, compares the release tag against `FASTILIE_VERSION`, runs preflight compatibility checks against `release-manifest.json` (`min_php`, `required_extensions`), verifies the release asset SHA-256 digest, and updates core files while preserving `config/site.json`, `storage/`, `uploads/`, user HTML pages, and `.htaccess` redirect blocks.
