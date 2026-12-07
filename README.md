# Fastilie

**Version:** 0.6.0  
**Status:** Early public release — review before production use.

Fastilie is a lightweight PHP content-management layer for static HTML, CSS, and JavaScript websites, designed for Linux shared hosting with Apache.

## Download

Get the installation package from the [Fastilie v0.6.0 release](https://github.com/amirfarmani/Fastilie/releases/tag/v0.6.0):
- `Fastilie-v0.6.zip`
- `Fastilie-latest.zip`

## Features in this release

- PHP setup and password-protected admin panel.
- JSON-based content storage; no database or Node.js required.
- Editable text, image, and link fields.
- SEO metadata settings.
- Modular structure with a blog module that publishes static HTML pages.
- Persian installation and user guides.

## Requirements

- PHP 8.1+
- Apache with `.htaccess` support
- PHP `json` and `fileinfo` extensions
- Writable `storage` and `uploads` directories

## Documentation

- [Installation guide (Persian)](docs/INSTALL-FA.md)
- [User guide (Persian)](docs/USER-GUIDE-FA.md)
- [Module structure](MODULES.md)
- [Security policy](SECURITY.md)

## Important

This is an early release. It has not been validated through a real cPanel installation. Review the code, test on a non-production site, and keep backups before upgrading or deploying.

## License

MIT. See [LICENSE](LICENSE).
