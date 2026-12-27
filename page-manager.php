<?php
declare(strict_types=1);

const FASTILIE_MAX_PAGE_HTML_BYTES = 5 * 1024 * 1024; // 5 MB per HTML page
const FASTILIE_MAX_PAGE_BACKUPS = 8;

function fi_pages_state_path(string $root = FASTILIE_ROOT): string {
  return fi_site_storage_dir($root) . '/pages.json';
}

function fi_pages_read(string $root = FASTILIE_ROOT): array {
  $raw = @file_get_contents(fi_pages_state_path($root));
  if ($raw === false || $raw === '') {
    return ['pages' => []];
  }
  $decoded = json_decode($raw, true);
  if (!is_array($decoded) || !is_array($decoded['pages'] ?? null)) {
    return ['pages' => []];
  }
  return ['pages' => $decoded['pages']];
}

function fi_pages_write(array $data, string $root = FASTILIE_ROOT): bool {
  $dir = fi_site_storage_dir($root);
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
    return false;
  }
  $path = fi_pages_state_path($root);
  $tmp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
  $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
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

function fi_page_normalize_slug(string $rawSlug, string $root = FASTILIE_ROOT): ?string {
  $slug = trim($rawSlug);
  $slug = str_replace('\\', '/', $slug);
  $slug = trim($slug, '/');
  if ($slug === '' || strtolower($slug) === 'index' || strtolower($slug) === 'index.html') {
    return '';
  }
  $slug = strtolower($slug);
  if (strlen($slug) > 120) {
    return null;
  }
  $segments = explode('/', $slug);
  if (count($segments) > 4) {
    return null;
  }
  foreach ($segments as $seg) {
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $seg)) {
      return null;
    }
  }
  $targetRel = $slug . '/index.html';
  if (fi_site_is_reserved_path($targetRel, $root) || $segments[0] === 'blog' || $segments[0] === 'assets') {
    return null;
  }
  return $slug;
}

function fi_page_target_rel(string $normalizedSlug, bool $authRequired = false): string {
  $file = $authRequired ? 'index.php' : 'index.html';
  return $normalizedSlug === '' ? $file : ($normalizedSlug . '/' . $file);
}

function fi_page_url(string $normalizedSlug): string {
  return $normalizedSlug === '' ? '/' : ('/' . $normalizedSlug . '/');
}

function fi_page_storage_key(string $normalizedSlug): string {
  return $normalizedSlug === '' ? '_home' : str_replace('/', '__', $normalizedSlug);
}

function fi_page_private_html_path(string $normalizedSlug, string $root = FASTILIE_ROOT): string {
  return fi_site_storage_dir($root) . '/private-pages/' . fi_page_storage_key($normalizedSlug) . '.html';
}

/** Generate a minimal server-side PHP gatekeeper that checks user auth before serving private HTML. */
function fi_page_build_gatekeeper_php(string $normalizedSlug, string $loginRedirect): string {
  $depth = $normalizedSlug === '' ? 0 : (substr_count($normalizedSlug, '/') + 1);
  $rootExpr = $depth === 0 ? '__DIR__' : ('dirname(__DIR__, ' . $depth . ')');
  $key = fi_page_storage_key($normalizedSlug);
  $safeRedirect = preg_match('#^/[a-zA-Z0-9/_-]*$#', $loginRedirect) ? $loginRedirect : '/login/';
  $redPhp = var_export($safeRedirect, true);
  $keyPhp = var_export($key, true);
  return <<<PHP
<?php
declare(strict_types=1);
// Fastilie server-side private page gatekeeper
\$__fiRoot = {$rootExpr};
require_once \$__fiRoot . '/core.php';
if (function_exists('fi_module_enabled') && !fi_module_enabled('users', \$__fiRoot)) { http_response_code(404); exit('Page not found'); }
require_once \$__fiRoot . '/modules/users/users-core.php';
fi_start_session();
\$__fiUid = fi_users_current_id();
\$__fiRec = \$__fiUid !== null ? fi_users_find_by_id(\$__fiUid, \$__fiRoot) : null;
if (\$__fiRec === null || (\$__fiRec['status'] ?? 'active') !== 'active') {
  header('Cache-Control: no-store');
  header('Location: ' . {$redPhp});
  exit;
}
header('Cache-Control: no-store, private');
header('Content-Type: text/html; charset=utf-8');
\$__fiHtml = fi_site_storage_dir(\$__fiRoot) . '/private-pages/' . {$keyPhp} . '.html';
if (!is_file(\$__fiHtml)) { http_response_code(404); exit('Page not found'); }
readfile(\$__fiHtml);

PHP;
}

/** Inject /assets/auth.js cleanly into HTML when needed. */
function fi_inject_auth_script_into_html(string $html, bool $authRequired, string $loginRedirect = '/login/', string $root = FASTILIE_ROOT): string {
  $usersOn = !function_exists('fi_module_enabled') || fi_module_enabled('users', $root);
  $needsAuthScript = $usersOn && ($authRequired
    || (bool)preg_match('/\bdata-fi-form\s*=\s*["\'](?:register|login|profile|password|forgot|reset)["\']/i', $html)
    || (bool)preg_match('/\bdata-fi-(user|show|action|avatar-input|require-auth)\b/i', $html));
  $html = (string)preg_replace('#\s*<script\b[^>]*src\s*=\s*["\']/assets/auth\.js["\'][^>]*></script>#i', '', $html);
  if (!$needsAuthScript) {
    return $html;
  }
  $guardAttr = '';
  if ($authRequired) {
    $safeRedirect = preg_match('#^/[a-zA-Z0-9/_-]*$#', $loginRedirect) ? $loginRedirect : '/login/';
    $guardAttr = ' data-fi-require-auth="' . htmlspecialchars($safeRedirect, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
  }
  $tag = '<script src="/assets/auth.js" defer="defer"' . $guardAttr . '></script>';
  if (preg_match('#</body\s*>#i', $html)) {
    $updated = preg_replace('#</body\s*>#i', $tag . "\n</body>", $html, 1);
    if (is_string($updated)) {
      return $updated;
    }
  }
  return $html . "\n" . $tag . "\n";
}

/** Inject /assets/shop.js cleanly into HTML when declarative shop attributes are present. */
function fi_inject_shop_script_into_html(string $html, string $root = FASTILIE_ROOT): string {
  $shopOn = !function_exists('fi_module_enabled') || fi_module_enabled('shop', $root);
  $needsShopScript = $shopOn && (bool)preg_match('/\bdata-fi-(?:shop|add-to-cart)\b/i', $html);
  $html = (string)preg_replace('#\s*<script\b[^>]*src\s*=\s*["\']/assets/shop\.js["\'][^>]*></script>#i', '', $html);
  if (!$needsShopScript) {
    return $html;
  }
  $tag = '<script src="/assets/shop.js" defer="defer"></script>';
  if (preg_match('#</body\s*>#i', $html)) {
    $updated = preg_replace('#</body\s*>#i', $tag . "\n</body>", $html, 1);
    if (is_string($updated)) {
      return $updated;
    }
  }
  return $html . "\n" . $tag . "\n";
}

/** Read current HTML content of a managed page (whether public or private). */
function fi_page_read_current_html(string $normalizedSlug, string $root = FASTILIE_ROOT): ?string {
  $priv = fi_page_private_html_path($normalizedSlug, $root);
  if (is_file($priv)) {
    return (string)@file_get_contents($priv);
  }
  $pub = rtrim($root, '/') . '/' . fi_page_target_rel($normalizedSlug, false);
  if (is_file($pub)) {
    return (string)@file_get_contents($pub);
  }
  return null;
}

/** Create a per-page backup if the target HTML currently exists (public or private). */
function fi_page_backup_existing(string $normalizedSlug, string $root = FASTILIE_ROOT): ?array {
  $existingHtml = fi_page_read_current_html($normalizedSlug, $root);
  if ($existingHtml === null) {
    return null;
  }
  $key = fi_page_storage_key($normalizedSlug);
  $bkpDir = fi_site_storage_dir($root) . '/page-backups/' . $key;
  if (!is_dir($bkpDir) && !@mkdir($bkpDir, 0750, true) && !is_dir($bkpDir)) {
    return null;
  }
  $bkpId = 'pgb_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3));
  $bkpPath = $bkpDir . '/' . $bkpId . '.html';
  if (@file_put_contents($bkpPath, $existingHtml, LOCK_EX) === false) {
    return null;
  }
  @chmod($bkpPath, 0600);
  return [
    'id' => $bkpId,
    'created_at' => gmdate('c'),
    'size' => strlen($existingHtml),
  ];
}

/** Incrementally scan a single HTML page and merge its mapping into storage/content.json without rescanning the whole site. */
function fi_page_incremental_scan(string $normalizedSlug, ?string $html, string $root = FASTILIE_ROOT): array {
  $mapRel = fi_page_target_rel($normalizedSlug, false);
  $phpRel = fi_page_target_rel($normalizedSlug, true);
  $newItems = ($html !== null && $html !== '') ? array_values(fi_scan_html_string($html, $mapRel)) : [];

  return (array)fi_with_lock('content_json', static function () use ($mapRel, $phpRel, $newItems, $root): array {
    $p = rtrim($root, '/') . '/storage/content.json';
    $d = json_decode((string)@file_get_contents($p), true);
    if (!is_array($d)) {
      $d = ['content' => [], 'images' => [], 'seo' => [], 'mapping' => [], 'scan' => []];
    }
    $d['content'] = is_array($d['content'] ?? null) ? $d['content'] : [];
    $d['images'] = is_array($d['images'] ?? null) ? $d['images'] : [];
    $d['seo'] = is_array($d['seo'] ?? null) ? $d['seo'] : [];
    $prevMapping = is_array($d['mapping'] ?? null) ? $d['mapping'] : [];

    // Keep mappings of all OTHER pages untouched; replace only this page's entries
    $merged = array_values(array_filter(
      $prevMapping,
      static fn($item) => is_array($item) && !in_array((string)($item['file'] ?? ''), [$mapRel, $phpRel], true)
    ));
    foreach ($newItems as $item) {
      $merged[] = $item;
    }

    $distinctFiles = [];
    foreach ($merged as $item) {
      if (!empty($item['file'])) $distinctFiles[(string)$item['file']] = true;
    }

    $d['mapping'] = $merged;
    $d['scan'] = [
      'scanned_at' => gmdate('c'),
      'files' => count($distinctFiles),
      'count' => count($merged),
      'mode' => 'incremental',
    ];

    $dir = dirname($p);
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
      return ['ok' => false, 'error' => 'storage_write_failed'];
    }
    $tmp = $p . '.' . bin2hex(random_bytes(6)) . '.tmp';
    $json = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false) {
      return ['ok' => false, 'error' => 'storage_write_failed'];
    }
    @chmod($tmp, 0600);
    if (!@rename($tmp, $p)) {
      @unlink($tmp);
      return ['ok' => false, 'error' => 'storage_write_failed'];
    }

    return ['ok' => true, 'files' => count($distinctFiles), 'count' => count($merged), 'page_items' => count($newItems)];
  }, $root);
}

/** Save or update a single HTML page by slug with security validation, server-side auth gate, backup, and scanner connection. */
function fi_page_save(
  string $rawSlug,
  string $html,
  string $title = '',
  bool $authRequired = false,
  string $loginRedirect = '/login/',
  string $root = FASTILIE_ROOT,
  bool $autoInject = true
): array {
  $slug = fi_page_normalize_slug($rawSlug, $root);
  if ($slug === null) {
    return [
      'ok' => false,
      'error' => 'invalid_slug',
      'message' => 'نشانی صفحه (Slug) نامعتبر یا جزو مسیرهای رزروشده سیستم است. از حروف انگلیسی کوچک، عدد و خط تیره استفاده کنید (یا برای صفحه اصلی خالی بگذارید).',
    ];
  }

  if (trim($html) === '') {
    return ['ok' => false, 'error' => 'empty_html', 'message' => 'محتوای HTML صفحه خالی است.'];
  }
  if (strlen($html) > FASTILIE_MAX_PAGE_HTML_BYTES) {
    return ['ok' => false, 'error' => 'html_too_large', 'message' => 'حجم فایل HTML بیش از حد مجاز (۵ مگابایت) است.'];
  }
  if (preg_match('/<\?(?:php|=|\s)/i', $html)) {
    return [
      'ok' => false,
      'error' => 'embedded_php_detected',
      'message' => 'کد اجرایی PHP داخل فایل HTML شناسایی شد و به دلایل امنیتی رد شد.',
    ];
  }

  $root = rtrim($root, '/');
  $pubRel = fi_page_target_rel($slug, false);
  $phpRel = fi_page_target_rel($slug, true);
  $pubAbs = $root . '/' . $pubRel;
  $phpAbs = $root . '/' . $phpRel;
  $privAbs = fi_page_private_html_path($slug, $root);
  $dir = dirname($pubAbs);

  if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
    return ['ok' => false, 'error' => 'mkdir_failed', 'message' => 'امکان ایجاد پوشه صفحه وجود ندارد.'];
  }

  $backup = fi_page_backup_existing($slug, $root);

  if ($autoInject) {
    $finalHtml = fi_inject_client_script_into_html($html);
    $finalHtml = fi_inject_auth_script_into_html($finalHtml, $authRequired, $loginRedirect, $root);
    $finalHtml = fi_inject_shop_script_into_html($finalHtml, $root);
  } else {
    $finalHtml = $authRequired ? fi_inject_auth_script_into_html($html, true, $loginRedirect, $root) : $html;
  }

  if ($authRequired) {
    // Store HTML privately inside storage/site/private-pages/ and write a server-side PHP gatekeeper
    $privDir = dirname($privAbs);
    if (!is_dir($privDir) && !@mkdir($privDir, 0750, true) && !is_dir($privDir)) {
      return ['ok' => false, 'error' => 'mkdir_failed', 'message' => 'امکان ایجاد پوشه صفحات خصوصی وجود ندارد.'];
    }
    $tmpHtml = $privAbs . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmpHtml, $finalHtml, LOCK_EX) === false || !@rename($tmpHtml, $privAbs)) {
      @unlink($tmpHtml);
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره محتوای صفحه خصوصی ناموفق بود.'];
    }
    @chmod($privAbs, 0600);

    $gatePhp = fi_page_build_gatekeeper_php($slug, $loginRedirect);
    $tmpPhp = $phpAbs . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmpPhp, $gatePhp, LOCK_EX) === false || !@rename($tmpPhp, $phpAbs)) {
      @unlink($tmpPhp);
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'ایجاد دروازه احراز هویت صفحه خصوصی ناموفق بود.'];
    }
    @chmod($phpAbs, 0644);
    // Remove public static HTML so it cannot be fetched directly without authentication
    if (is_file($pubAbs)) {
      @unlink($pubAbs);
    }
    $activeRel = $phpRel;
  } else {
    $tmp = $pubAbs . '.fastilie.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $finalHtml, LOCK_EX) === false || !@rename($tmp, $pubAbs)) {
      @unlink($tmp);
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره‌سازی نهایی صفحه ناموفق بود.'];
    }
    @chmod($pubAbs, 0644);
    // Clean up any previous private gatekeeper files
    if (is_file($phpAbs)) @unlink($phpAbs);
    if (is_file($privAbs)) @unlink($privAbs);
    $activeRel = $pubRel;
  }

  // Incrementally scan only this page and merge into mapping without rescanning the whole site
  $scanRes = fi_page_incremental_scan($slug, $finalHtml, $root);

  $state = fi_pages_read($root);
  $key = fi_page_storage_key($slug);
  $existing = is_array($state['pages'][$key] ?? null) ? $state['pages'][$key] : [];
  $backups = is_array($existing['backups'] ?? null) ? $existing['backups'] : [];
  if ($backup !== null) {
    array_unshift($backups, $backup);
    if (count($backups) > FASTILIE_MAX_PAGE_BACKUPS) {
      $drop = array_slice($backups, FASTILIE_MAX_PAGE_BACKUPS);
      $backups = array_slice($backups, 0, FASTILIE_MAX_PAGE_BACKUPS);
      $bkpDir = fi_site_storage_dir($root) . '/page-backups/' . $key;
      foreach ($drop as $old) {
        if (!empty($old['id'])) {
          @unlink($bkpDir . '/' . basename((string)$old['id']) . '.html');
        }
      }
    }
  }

  $resolvedTitle = trim($title);
  if ($resolvedTitle === '' && preg_match('#<title[^>]*>(.*?)</title>#is', $html, $tm)) {
    $resolvedTitle = trim(html_entity_decode(strip_tags($tm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
  }
  if ($resolvedTitle === '') {
    $resolvedTitle = $slug === '' ? 'صفحه اصلی' : $slug;
  }

  $pageMeta = [
    'key' => $key,
    'slug' => $slug,
    'url' => fi_page_url($slug),
    'file' => $activeRel,
    'title' => mb_substr($resolvedTitle, 0, 140),
    'auth_required' => $authRequired,
    'auto_inject' => $autoInject,
    'login_redirect' => preg_match('#^/[a-zA-Z0-9/_-]*$#', $loginRedirect) ? $loginRedirect : '/login/',
    'size' => strlen($finalHtml),
    'updated_at' => gmdate('c'),
    'backups' => $backups,
  ];
  $state['pages'][$key] = $pageMeta;
  fi_pages_write($state, $root);

  return [
    'ok' => true,
    'message' => 'صفحه با موفقیت ذخیره و منتشر شد.',
    'page' => $pageMeta,
    'backup' => $backup,
    'scan' => $scanRes,
  ];
}

function fi_page_rollback(string $rawSlug, string $backupId, string $root = FASTILIE_ROOT): array {
  $slug = fi_page_normalize_slug($rawSlug, $root);
  if ($slug === null || !preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $backupId)) {
    return ['ok' => false, 'error' => 'invalid_request', 'message' => 'شناسه صفحه یا بکاپ نامعتبر است.'];
  }
  $key = fi_page_storage_key($slug);
  $bkpFile = fi_site_storage_dir($root) . '/page-backups/' . $key . '/' . $backupId . '.html';
  if (!is_file($bkpFile)) {
    return ['ok' => false, 'error' => 'backup_not_found', 'message' => 'فایل بکاپ این صفحه پیدا نشد.'];
  }
  $html = (string)@file_get_contents($bkpFile);
  $state = fi_pages_read($root);
  $meta = is_array($state['pages'][$key] ?? null) ? $state['pages'][$key] : [];
  return fi_page_save(
    $slug,
    $html,
    (string)($meta['title'] ?? ''),
    (bool)($meta['auth_required'] ?? false),
    (string)($meta['login_redirect'] ?? '/login/'),
    $root
  );
}

function fi_page_toggle_auth(string $rawSlug, bool $authRequired, string $loginRedirect = '/login/', string $root = FASTILIE_ROOT): array {
  $slug = fi_page_normalize_slug($rawSlug, $root);
  if ($slug === null) {
    return ['ok' => false, 'error' => 'invalid_slug', 'message' => 'نشانی صفحه نامعتبر است.'];
  }
  $html = fi_page_read_current_html($slug, $root);
  if ($html === null) {
    return ['ok' => false, 'error' => 'page_not_found', 'message' => 'فایل صفحه روی سرور پیدا نشد.'];
  }
  $state = fi_pages_read($root);
  $key = fi_page_storage_key($slug);
  $meta = is_array($state['pages'][$key] ?? null) ? $state['pages'][$key] : [];
  return fi_page_save($slug, $html, (string)($meta['title'] ?? ''), $authRequired, $loginRedirect, $root);
}

function fi_page_delete(string $rawSlug, string $root = FASTILIE_ROOT): array {
  $slug = fi_page_normalize_slug($rawSlug, $root);
  if ($slug === null) {
    return ['ok' => false, 'error' => 'invalid_slug', 'message' => 'نشانی صفحه نامعتبر است.'];
  }
  fi_page_backup_existing($slug, $root);
  $root = rtrim($root, '/');
  $pubRel = fi_page_target_rel($slug, false);
  $phpRel = fi_page_target_rel($slug, true);
  $privAbs = fi_page_private_html_path($slug, $root);
  if (is_file($root . '/' . $pubRel)) @unlink($root . '/' . $pubRel);
  if (is_file($root . '/' . $phpRel)) @unlink($root . '/' . $phpRel);
  if (is_file($privAbs)) @unlink($privAbs);
  if ($slug !== '') {
    fi_site_cleanup_empty_dirs([$pubRel, $phpRel], $root);
  }
  $state = fi_pages_read($root);
  $key = fi_page_storage_key($slug);
  unset($state['pages'][$key]);
  fi_pages_write($state, $root);
  fi_page_incremental_scan($slug, null, $root);
  return ['ok' => true, 'message' => 'صفحه حذف شد.'];
}

/** List all live HTML pages eligible as duplication templates (both ZIP root files and managed pages). */
function fi_page_list_duplicable_sources(string $root = FASTILIE_ROOT): array {
  $r = rtrim($root, '/');
  $skip = ['404.html', 'maintenance.html', 'offline.html'];
  $byRel = [];

  $liveFiles = function_exists('fi_site_discover_live_files') ? fi_site_discover_live_files($r) : [];
  foreach ($liveFiles as $rel) {
    $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
    if ($ext !== 'html' && $ext !== 'htm') continue;
    $low = strtolower($rel);
    if (in_array($low, $skip, true)) continue;
    $abs = $r . '/' . $rel;
    if (!is_file($abs)) continue;
    $title = '';
    $head = (string)@file_get_contents($abs, false, null, 0, 8192);
    if ($head !== '' && preg_match('/<title[^>]*>(.*?)<\/title>/is', $head, $tm)) {
      $title = trim(html_entity_decode(strip_tags($tm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    $byRel[$rel] = ['file' => $rel, 'title' => $title !== '' ? $title : $rel];
  }

  $managed = fi_pages_read($r)['pages'] ?? [];
  foreach ($managed as $pg) {
    if (!is_array($pg) || !empty($pg['auth_required'])) continue;
    $rel = ltrim((string)($pg['file'] ?? ''), '/');
    if ($rel === '' || !is_file($r . '/' . $rel)) continue;
    $byRel[$rel] = [
      'file' => $rel,
      'title' => trim((string)($pg['title'] ?? '')) ?: ($byRel[$rel]['title'] ?? $rel),
    ];
  }

  $list = array_values($byRel);
  usort($list, static fn(array $a, array $b): int => strcmp($a['file'], $b['file']));
  return $list;
}

/** Normalize relative asset/link URLs (src/href/poster/action & CSS url()) to root-relative /... paths. */
function fi_page_normalize_relative_assets(string $html, string $sourceRel): string {
  $dir = str_replace('\\', '/', dirname(ltrim($sourceRel, '/')));
  $baseParts = ($dir === '' || $dir === '.') ? [] : array_values(array_filter(explode('/', $dir), static fn($p) => $p !== ''));

  $resolve = static function (string $val) use ($baseParts): string {
    $t = trim($val);
    if ($t === '' || $t[0] === '/' || $t[0] === '#' || $t[0] === '?') return $val;
    if (preg_match('#^(?:https?:|mailto:|tel:|javascript:|data:|blob:|//)#i', $t)) return $val;
    $suffix = '';
    if (preg_match('/^([^?#]+)([?#].*)$/', $t, $sm)) {
      $t = $sm[1];
      $suffix = $sm[2];
    }
    $parts = $baseParts;
    foreach (explode('/', $t) as $seg) {
      if ($seg === '' || $seg === '.') continue;
      if ($seg === '..') { array_pop($parts); continue; }
      $parts[] = $seg;
    }
    return '/' . implode('/', $parts) . $suffix;
  };

  $out = preg_replace_callback(
    '#\b(src|href|poster|action)\s*=\s*(["\'])([^"\']+)\2#i',
    static function (array $m) use ($resolve): string {
      $next = $resolve($m[3]);
      return $next === $m[3] ? $m[0] : ($m[1] . '=' . $m[2] . $next . $m[2]);
    },
    $html
  );
  if (!is_string($out)) $out = $html;

  $out2 = preg_replace_callback(
    '#url\(\s*(["\']?)([^)"\']+)\1\s*\)#i',
    static function (array $m) use ($resolve): string {
      $next = $resolve($m[2]);
      return $next === $m[2] ? $m[0] : ('url(' . $m[1] . $next . $m[1] . ')');
    },
    $out
  );
  return is_string($out2) ? $out2 : $out;
}

/** Duplicate any live HTML page (ZIP root file or managed page) to a new slug, ready for Visual Editor. */
function fi_page_duplicate(
  string $sourceRel,
  string $targetSlug,
  string $title = '',
  string $root = FASTILIE_ROOT
): array {
  $r = rtrim($root, '/');
  $cleanSrc = ltrim(str_replace('\\', '/', trim($sourceRel)), '/');
  if ($cleanSrc === '' || str_contains($cleanSrc, '..')) {
    return ['ok' => false, 'error' => 'invalid_source', 'message' => 'صفحه مبدا نامعتبر است.'];
  }

  $allowed = [];
  foreach (fi_page_list_duplicable_sources($r) as $item) {
    $allowed[$item['file']] = true;
  }
  if (!isset($allowed[$cleanSrc]) || !is_file($r . '/' . $cleanSrc)) {
    return ['ok' => false, 'error' => 'source_not_found', 'message' => 'فایل صفحه مبدا پیدا نشد یا قابل تکثیر نیست.'];
  }

  $normSlug = fi_page_normalize_slug($targetSlug, $r);
  if ($normSlug === null || $normSlug === '') {
    return ['ok' => false, 'error' => 'invalid_slug', 'message' => 'مسیر (Slug) صفحه جدید نامعتبر یا رزروشده است (مثلاً project-brand).'];
  }
  if (is_file($r . '/' . $normSlug . '/index.html') || is_file($r . '/' . $normSlug . '.html')) {
    return ['ok' => false, 'error' => 'slug_exists', 'message' => "صفحه‌ای با مسیر «/{$normSlug}/» از قبل وجود دارد؛ لطفاً مسیر دیگری وارد کنید."];
  }

  $html = (string)@file_get_contents($r . '/' . $cleanSrc);
  if (trim($html) === '') {
    return ['ok' => false, 'error' => 'empty_source', 'message' => 'فایل مبدا خالی است.'];
  }

  $html = fi_page_normalize_relative_assets($html, $cleanSrc);
  $cleanTitle = trim($title);
  if ($cleanTitle !== '') {
    $escTitle = htmlspecialchars($cleanTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    if (preg_match('/<title[^>]*>.*?<\/title>/is', $html)) {
      $html = (string)preg_replace('/<title[^>]*>.*?<\/title>/is', '<title>' . $escTitle . '</title>', $html, 1);
    } elseif (stripos($html, '</head>') !== false) {
      $html = (string)preg_replace('/<\/head>/i', "  <title>{$escTitle}</title>\n</head>", $html, 1);
    }
  }

  $res = fi_page_save($normSlug, $html, $cleanTitle, false, '/login/', $r, true);
  if (empty($res['ok'])) return $res;

  $url = (string)($res['page']['url'] ?? $res['url'] ?? fi_page_url($normSlug));
  $res['url'] = $url;
  $res['slug'] = $normSlug;
  $res['source'] = $cleanSrc;
  $res['visual_editor_url'] = '/admin/visual-editor.php?url=' . rawurlencode($url);
  $res['message'] = "صفحه جدید با مسیر «{$url}» از روی «{$cleanSrc}» تکثیر شد و آماده ویرایش بصری است.";
  return $res;
}
