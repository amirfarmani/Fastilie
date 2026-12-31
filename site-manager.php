<?php
declare(strict_types=1);

const FASTILIE_MAX_ZIP_BYTES = 25 * 1024 * 1024;          // 25 MB compressed ZIP
const FASTILIE_MAX_UNZIP_BYTES = 80 * 1024 * 1024;        // 80 MB total uncompressed
const FASTILIE_MAX_SINGLE_FILE_BYTES = 15 * 1024 * 1024;  // 15 MB per file
const FASTILIE_MAX_ZIP_FILES = 1000;
const FASTILIE_MAX_ZIP_DEPTH = 12;
const FASTILIE_MAX_COMPRESSION_RATIO = 100.0;
const FASTILIE_MAX_BACKUPS = 10;

/**
 * Reserved top-level directories that belong to Fastilie or hosting metadata.
 * Note: "assets" is handled specially so user sites can still ship assets/style.css
 * while Fastilie's own core asset files remain strictly protected.
 */
function fi_site_reserved_dirs(): array {
  return [
    'admin',
    'api',
    'config',
    'storage',
    'modules',
    'uploads',
    'docs',
    '.git',
    '.github',
    'tests',
    'node_modules',
    'vendor',
  ];
}

/** Reserved root-level files belonging to Fastilie. */
function fi_site_reserved_root_files(): array {
  return [
    'core.php',
    'core-scanner.php', 'core-utils.php', 'core-maintenance.php',
    'db.php',
    'rbac.php',
    'routes.php',
  'backup-manager.php',
    'seo.php',
    'setup.php',
    'site-manager.php',
    'site-staging.php',
    'site-publish.php',
    'db-dump.php',
    'totp.php',
    'qr-svg.php',
    'error-log.php',
    'hooks.php',
    'seo-redirects.php',
    'html-baker.php',
    'reauth.php',
    'slot-registry.php',
    'nginx.conf.example',
    'page-manager.php',
    'partials-manager.php',
    'seo-manager.php',
    'updater.php',
    'fonts-manager.php',
    'icons.php',
    'security-gate.php',
    'theme-bridge.php',
    'onboarding-helper.php',
    'tools-links.php',
    'sitemap.xml',
    'robots.txt',
    '.htaccess',
    '.htpasswd',
    '.user.ini',
    '.gitignore',
    '.env',
    'VERSION',
    'CHANGELOG.md',
    'LICENSE',
    'MODULES.md',
    'NOTICE',
    'README.md',
    'README-FA.md',
    'SECURITY.md',
    '404.php',
    'maintenance.php',
    'starter-theme.php',
    'ai-sync-manager.php',
    'module-manager.php',
    'repo-manager.php',
    'release-manifest.json',
    'favicon.ico',
  ];
}

/** Fastilie's own core PHP entrypoints in non-assets subdirectories. */
function fi_site_reserved_subpaths(): array {
  return [
    'shop/index.php',
    'shop/store-layout.php',
    'shop/cart.php',
    'shop/checkout.php',
    'shop/account.php',
    'shop/track.php',
    'admin/onboarding.php',
  ];
}

/** Fastilie's own files inside assets/ that must never be overwritten or deleted. */
function fi_site_reserved_asset_files(): array {
  return [
    'assets/fi-tokens.css',
    'assets/fi-design.css',
    'assets/admin.css',
    'assets/admin-api.js',
    'assets/ai-sync.js',
    'assets/client.js',
    'assets/router.js',
    'assets/auth.js',
    'assets/shop.js',
    'assets/shop-checkout.js',
    'assets/admin-widgets.js',
    'assets/admin-widgets.css',
    'assets/fi-ui.css',
    'assets/admin-ux.js', 'assets/admin-microcopy.js', 'assets/admin-reauth.js', 'assets/admin-cmdk.js', 'assets/admin-pages.css',
    'assets/shop-admin.js', 'assets/shop-admin-ops.js', 'assets/shop-gallery.js', 'assets/ve-seo.js', 'assets/storefront.css', 'assets/storefront.js',
    'assets/site-admin.js',
    'assets/visual-editor.js', 'assets/ve-tools.js', 'assets/media-admin.js', 'assets/media-admin-tools.js',
    'assets/wp-migrator.js', 'assets/wp-migrator-v2.js', 'assets/wp-migrator.css',
    'assets/system-admin-ext.js',
    'assets/fonts/fastilie-fa-regular.woff2',
    'assets/fonts/fastilie-fa-bold.woff2',
    'assets/fastilie-logo.webp',
    'assets/favicon.svg',
    'assets/logo.svg',
    'assets/placeholder.svg',
  ];
}

/** Allowed static web file extensions inside an imported site ZIP. */
function fi_site_allowed_extensions(): array {
  return [
    'html', 'htm', 'css', 'js', 'mjs', 'map', 'json', 'xml', 'txt', 'webmanifest', 'manifest',
    'svg', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'ico', 'bmp',
    'woff', 'woff2', 'ttf', 'otf', 'eot',
    'mp4', 'webm', 'ogg', 'mp3', 'wav', 'pdf',
  ];
}

/** Explicitly blocked dangerous or server-executable extensions. */
function fi_site_blocked_extensions(): array {
  return [
    'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phar', 'inc',
    'cgi', 'pl', 'py', 'rb', 'sh', 'bash', 'zsh', 'ksh',
    'exe', 'dll', 'bat', 'cmd', 'com', 'msi', 'scr', 'vbs', 'ps1',
    'jsp', 'jspx', 'asp', 'aspx', 'cfm', 'cfc',
    'htaccess', 'htpasswd', 'ini', 'env', 'sql', 'sqlite', 'sqlite3', 'db',
  ];
}

function fi_site_storage_dir(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/site';
}

function fi_site_state_path(string $root = FASTILIE_ROOT): string {
  return fi_site_storage_dir($root) . '/state.json';
}

function fi_site_read_state(string $root = FASTILIE_ROOT): array {
  $default = ['active' => null, 'staging' => null, 'backups' => []];
  $sp = fi_site_state_path($root); $raw = is_file($sp) ? file_get_contents($sp) : false;
  if ($raw === false || $raw === '') {
    return $default;
  }
  $decoded = json_decode($raw, true);
  if (!is_array($decoded)) {
    return $default;
  }
  return [
    'active' => is_array($decoded['active'] ?? null) ? $decoded['active'] : null,
    'staging' => is_array($decoded['staging'] ?? null) ? $decoded['staging'] : null,
    'backups' => is_array($decoded['backups'] ?? null) ? array_values($decoded['backups']) : [],
  ];
}

function fi_site_write_state(array $state, string $root = FASTILIE_ROOT): bool {
  $dir = fi_site_storage_dir($root);
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
    return false;
  }
  $path = fi_site_state_path($root);
  $tmp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
  $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
  if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false) {
    return false;
  }
  @chmod($tmp, 0600);
  if (!@rename($tmp, $path)) {
    @unlink($tmp);
    return false;
  }
  return true;
}

/** Check if a relative path collides with any reserved Fastilie file or directory. */
function fi_site_is_reserved_path(string $relativePath, string $root = FASTILIE_ROOT): bool {
  $norm = ltrim(str_replace('\\', '/', $relativePath), '/');
  if ($norm === '') {
    return true;
  }
  $segments = explode('/', $norm);
  $top = strtolower($segments[0]);

  if (str_starts_with($top, '.fastilie-')) {
    return true;
  }
  if (in_array($top, fi_site_reserved_dirs(), true)) {
    return true;
  }
  // Protect Fastilie-managed /blog and /product directories (including custom route bases)
  if ((function_exists('fi_routes_is_managed_dir') && fi_routes_is_managed_dir($top, $root))
      || ($top === 'blog' && is_file(rtrim($root, '/') . '/blog/.fastilie-generated'))) {
    return true;
  }
  // Protect reserved root files (case-insensitive)
  if (count($segments) === 1) {
    foreach (fi_site_reserved_root_files() as $reservedFile) {
      if (strcasecmp($norm, $reservedFile) === 0) {
        return true;
      }
    }
  }
  // Protect Fastilie's bundled 3D avatar pack inside assets/avatars/
  if (str_starts_with(strtolower($norm), 'assets/avatars/')) {
    return true;
  }
  // Protect Fastilie's own files inside assets/ and core subpaths
  foreach (fi_site_reserved_asset_files() as $assetFile) {
    if (strcasecmp($norm, $assetFile) === 0) {
      return true;
    }
  }
  foreach (fi_site_reserved_subpaths() as $subFile) {
    if (strcasecmp($norm, $subFile) === 0) {
      return true;
    }
  }
  return false;
}

/** Normalize and validate a relative path; returns null if unsafe. */
function fi_site_normalize_rel_path(string $path): ?string {
  if ($path === '' || str_contains($path, "\0")) {
    return null;
  }
  if (preg_match('/[\x00-\x1F\x7F]/', $path)) {
    return null;
  }
  // Reject Windows drive letters or absolute paths
  if (preg_match('/^[a-zA-Z]:/', $path) || str_starts_with($path, '/') || str_starts_with($path, '\\')) {
    return null;
  }
  $normalized = str_replace('\\', '/', $path);
  $parts = explode('/', $normalized);
  $clean = [];
  foreach ($parts as $part) {
    if ($part === '' || $part === '.') {
      continue;
    }
    if ($part === '..') {
      return null;
    }
    $clean[] = $part;
  }
  if (!$clean) {
    return null;
  }
  return implode('/', $clean);
}

/** Check if an entry is benign OS metadata that can be safely ignored during ZIP import. */
function fi_site_is_ignored_zip_entry(string $rawName): bool {
  $norm = str_replace('\\', '/', $rawName);
  $trimmed = ltrim($norm, '/');
  if ($trimmed === '' || str_starts_with($trimmed, '__MACOSX/')) {
    return true;
  }
  $base = basename(rtrim($trimmed, '/'));
  return in_array($base, ['.DS_Store', 'Thumbs.db', 'desktop.ini'], true);
}

/** Recursively remove a directory tree safely (without following symlinks). */
function fi_site_remove_tree(string $dir): void {
  if (!is_dir($dir)) {
    return;
  }
  $entries = is_dir($dir) ? scandir($dir) : false;
  if (!is_array($entries)) {
    return;
  }
  foreach ($entries as $entry) {
    if ($entry === '.' || $entry === '..') {
      continue;
    }
    $full = $dir . '/' . $entry;
    if (is_link($full)) {
      @unlink($full);
    } elseif (is_dir($full)) {
      fi_site_remove_tree($full);
    } else {
      @unlink($full);
    }
  }
  @rmdir($dir);
}

/** Discover all current non-reserved user site files in root. */
function fi_site_discover_live_files(string $root = FASTILIE_ROOT): array {
  $root = rtrim($root, '/');
  if (!is_dir($root)) {
    return [];
  }
  $files = [];
  $scanDir = static function (string $absDir, string $relPrefix) use (&$scanDir, &$files, $root): void {
    $entries = is_dir($absDir) ? scandir($absDir) : false;
    if (!is_array($entries)) {
      return;
    }
    foreach ($entries as $entry) {
      if ($entry === '.' || $entry === '..') {
        continue;
      }
      $rel = $relPrefix === '' ? $entry : ($relPrefix . '/' . $entry);
      $full = $absDir . '/' . $entry;
      if (is_link($full)) {
        continue;
      }
      if (is_dir($full)) {
        // Skip reserved top-level dirs (except assets which may contain user assets alongside Fastilie assets)
        if ($relPrefix === '' && fi_site_is_reserved_path($rel . '/_probe', $root)) {
          continue;
        }
        $scanDir($full, $rel);
      } elseif (is_file($full)) {
        if (fi_site_is_reserved_path($rel, $root)) {
          continue;
        }
        $files[] = $rel;
      }
    }
  };
  $scanDir($root, '');
  sort($files);
  return $files;
}

/** Remove empty non-reserved directories under root starting from a list of removed file paths. */
function fi_site_cleanup_empty_dirs(array $removedRelFiles, string $root = FASTILIE_ROOT): void {
  $root = rtrim($root, '/');
  $dirs = [];
  foreach ($removedRelFiles as $rel) {
    $d = dirname($rel);
    while ($d !== '.' && $d !== '' && $d !== '/') {
      $dirs[$d] = substr_count($d, '/');
      $d = dirname($d);
    }
  }
  arsort($dirs); // deepest first
  foreach (array_keys($dirs) as $relDir) {
    if (strcasecmp($relDir, 'assets') === 0 || fi_site_is_reserved_path($relDir . '/_probe', $root)) {
      continue;
    }
    $abs = $root . '/' . $relDir;
    if (is_dir($abs)) {
      $items = is_dir($abs) ? scandir($abs) : false;
      if (is_array($items) && count($items) <= 2) {
        @rmdir($abs);
      }
    }
  }
}

/** Inject /assets/client.js cleanly before </body> without corrupting DOCTYPE or formatting. */
function fi_inject_client_script_into_html(string $html): string {
  if ($html === '' || preg_match('#<script\b[^>]*src\s*=\s*["\'](?:[^"\']*/)?assets/client\.js["\']#i', $html)) {
    return $html;
  }
  $tag = '<script src="/assets/client.js" defer="defer"></script>' . "\n" . '<script src="/assets/router.js" defer="defer"></script>';
  if (preg_match('#</body\s*>#i', $html)) {
    $updated = preg_replace('#</body\s*>#i', $tag . "\n</body>", $html, 1);
    if (is_string($updated)) {
      return $updated;
    }
  }
  if (preg_match('#</html\s*>#i', $html)) {
    $updated = preg_replace('#</html\s*>#i', $tag . "\n</html>", $html, 1);
    if (is_string($updated)) {
      return $updated;
    }
  }
  return $html . "\n" . $tag . "\n";
}

/** Run Fastilie scanner and connect /assets/client.js while preserving existing content/images/seo. */
function fi_site_scan_and_connect(string $root = FASTILIE_ROOT): array {
  $result = fi_scan_site($root);
  if (empty($result['ok'])) {
    return $result;
  }
  $byFile = [];
  foreach ($result['items'] as $item) {
    $byFile[$item['file']][] = $item;
  }
  $targetHtmlFiles = array_values(array_unique(array_merge(array_keys($byFile), (array)($result['files'] ?? []))));
  foreach ($targetHtmlFiles as $relative) {
    $path = rtrim($root, '/') . '/' . $relative;
    $html = is_file($path) ? (string)file_get_contents($path) : '';
    if ($html === '') {
      continue;
    }
    $updated = fi_inject_client_script_into_html($html);
    if (function_exists('fi_inject_auth_script_into_html')) {
      $updated = fi_inject_auth_script_into_html($updated, false, '/login/', $root);
    }
    if (function_exists('fi_inject_shop_script_into_html')) {
      $updated = fi_inject_shop_script_into_html($updated, $root);
    }
    if ($updated !== $html) {
      $tmp = $path . '.fastilie.' . bin2hex(random_bytes(4)) . '.tmp';
      if (@file_put_contents($tmp, $updated, LOCK_EX) !== false) {
        @chmod($tmp, 0644);
        if (!@rename($tmp, $path)) {
          @unlink($tmp);
        }
      }
    }
  }

  // Update only mapping & scan metadata; preserve content, images, seo!
  $p = rtrim($root, '/') . '/storage/content.json';
  $d = is_file($p) ? json_decode((string)file_get_contents($p), true) : null;
  if (!is_array($d)) {
    $d = ['content' => [], 'images' => [], 'seo' => [], 'mapping' => [], 'scan' => []];
  }
  $d['content'] = is_array($d['content'] ?? null) ? $d['content'] : [];
  $d['images'] = is_array($d['images'] ?? null) ? $d['images'] : [];
  $d['seo'] = is_array($d['seo'] ?? null) ? $d['seo'] : [];
  $d['mapping'] = $result['items'];
  $d['scan'] = [
    'scanned_at' => gmdate('c'),
    'files' => $result['files'],
    'count' => $result['count'],
  ];

  $dir = dirname($p);
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
    return ['ok' => false, 'error' => 'storage_write_failed', 'message' => 'امکان ایجاد پوشه storage وجود ندارد.'];
  }
  $tmp = $p . '.' . bin2hex(random_bytes(6)) . '.tmp';
  $json = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
  if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false) {
    return ['ok' => false, 'error' => 'storage_write_failed', 'message' => 'ذخیره اطلاعات اسکن در storage ناموفق بود.'];
  }
  @chmod($tmp, 0600);
  if (!@rename($tmp, $p)) {
    @unlink($tmp);
    return ['ok' => false, 'error' => 'storage_write_failed', 'message' => 'به‌روزرسانی فایل محتوای Fastilie ناموفق بود.'];
  }

  return [
    'ok' => true,
    'files' => $result['files'],
    'count' => $result['count'],
    'items' => $result['items'],
  ];
}

require_once __DIR__ . '/site-staging.php';
require_once __DIR__ . '/site-publish.php';
