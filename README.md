# Fastilie

**Version:** 0.7.0  
**Status:** Development build — validate on a backup before production use.

Fastilie is a lightweight PHP content-management layer for static HTML, CSS, and JavaScript websites, designed for Linux shared hosting with Apache.

## Current capabilities
- Root-level setup at `/setup.php` and admin panel at `/admin/`.
- JSON-based storage; no database or Node.js required.
- Automatic analysis of static HTML pages to discover editable text, image, and link elements.
- Selector-based content mapping and frontend synchronization without manually authored data attributes or config keys.
- SEO metadata settings.
- Modular architecture, including a blog module that publishes static HTML pages.

## Requirements
- PHP 8.1+
- Apache with `.htaccess` support
- PHP extensions: `DOM`, `mbstring`, `fileinfo`, and `json`
- Writable `storage` and `uploads` directories

## Installation
Download the ZIP from [GitHub Releases](https://github.com/amirfarmani/Fastilie/releases). Extract it directly into the domain document root and open `https://YOUR-DOMAIN/setup.php`.

See the [Persian installation guide](docs/INSTALL-FA.md) and [user guide](docs/USER-GUIDE-FA.md).

## Important limitations
The current scanner works with static HTML files present in the installation root. JavaScript-rendered content, complex repeated components, and advanced DOM structures may not be matched reliably. The scanner modifies HTML files to add the client connector; create a backup before the first scan. A real cPanel installation test is still required before production use.

## License
MIT. See [LICENSE](LICENSE).
