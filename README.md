# Fastilie

**Development version:** `0.7.0-dev` (main branch)  
**Latest published release:** `0.6.0`  
**Status:** 0.7.0 is under development and is not yet a published release.

Fastilie is a lightweight PHP content-management layer for static HTML, CSS, and JavaScript websites, designed for Linux shared hosting with Apache.

## Choose the version

- **Published release (0.6.0):** [Download from GitHub Releases](https://github.com/amirfarmani/Fastilie/releases/tag/v0.6.0). This package predates the automatic HTML scanner and mapping editor.
- **Development build (0.7.0-dev):** use the `main` branch source via **Code → Download ZIP**. This build includes the newer automatic HTML scanner, but is not yet a stable release and should only be tested on a backup or test domain.

Do not assume the development build is production-ready. A real cPanel installation test is still required.

## Current development capabilities

- Root-level setup at `/setup.php` and admin panel at `/admin/`.
- JSON-based storage; no database or Node.js required.
- Automatic analysis of static HTML files to discover editable text, image, and link elements.
- Selector-based content mapping and frontend synchronization without manually authored data attributes or config keys.
- SEO metadata settings.
- Modular architecture, including a blog module that publishes static HTML pages.

## Requirements

- PHP 8.1+
- Apache with `.htaccess` support
- PHP extensions: `DOM`, `mbstring`, `fileinfo`, and `json`
- Writable `storage` and `uploads` directories

## Installation of the development build

1. Open the repository's `main` branch.
2. Select **Code → Download ZIP** and extract the archive directly into a test domain's document root.
3. Open `https://YOUR-DOMAIN/setup.php`.
4. Follow [the Persian installation guide](docs/INSTALL-FA.md).

The development scanner currently works with static HTML files already present in the installation root. It does **not** provide a complete ZIP-based website import/replacement workflow. JavaScript-rendered content, complex repeated components, and advanced DOM structures may not be matched reliably. The scanner modifies HTML files to add the client connector; create a backup before the first scan.

## Documentation

- [Persian installation guide](docs/INSTALL-FA.md)
- [Persian user guide](docs/USER-GUIDE-FA.md)
- [Release policy](docs/RELEASE.md)

## License

MIT. See [LICENSE](LICENSE).
