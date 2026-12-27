<?php
declare(strict_types=1);

/**
 * Fastilie Lightweight Extensibility Layer:
 * - Event/Action hooks (fi_on, fi_emit)
 * - Filter hooks (fi_filter_add, fi_filter)
 * - Lightweight service registry (fi_service_register, fi_service)
 * - Manifest-driven module discovery, bootstrap loader, permissions & admin menu helpers
 *
 * Pure PHP 8.2+, zero external dependencies.
 */

const FASTILIE_MODULE_API_VERSION = '1';

const FASTILIE_PROFILES = [
  'corporate' => [
    'label' => 'شرکتی / شخصی',
    'storage' => 'json',
    'disabled_modules' => ['shop'],
  ],
  'ecommerce' => [
    'label' => 'فروشگاهی',
    'storage' => 'sqlite',
    'disabled_modules' => [],
  ],
];

function fi_profile_path(?string $root = null): string {
  return rtrim($root ?? FASTILIE_ROOT, '/') . '/storage/profile.json';
}

function fi_profile_read(?string $root = null): array {
  $rootPath = rtrim($root ?? FASTILIE_ROOT, '/');
  $path = fi_profile_path($rootPath);
  if (is_file($path)) {
    $raw = is_file($path) ? json_decode((string)file_get_contents($path), true) : null;
    if (is_array($raw)) {
      $prof = strtolower(trim((string)($raw['profile'] ?? 'corporate')));
      if (!isset(FASTILIE_PROFILES[$prof])) $prof = 'corporate';
      $mods = [];
      foreach ((is_array($raw['modules'] ?? null) ? $raw['modules'] : []) as $k => $v) {
        if (is_string($k) && preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $k)) $mods[$k] = (bool)$v;
      }
      return ['configured' => true, 'profile' => $prof, 'modules' => $mods, 'updated_at' => (string)($raw['updated_at'] ?? '')];
    }
  }
  $inferred = (function_exists('fi_db_is_sql') && fi_db_is_sql($rootPath)) ? 'ecommerce' : 'corporate';
  return ['configured' => false, 'profile' => $inferred, 'modules' => [], 'updated_at' => ''];
}

function fi_module_is_enabled_in_profile(string $slug, array $profState, array $manifest = []): bool {
  $prof = (string)($profState['profile'] ?? 'corporate');
  if (!empty($profState['configured']) && $prof === 'corporate' && $slug === 'shop') {
    return false;
  }
  $overrides = is_array($profState['modules'] ?? null) ? $profState['modules'] : [];
  if (array_key_exists($slug, $overrides)) {
    return (bool)$overrides[$slug];
  }
  if (array_key_exists('enabled', $manifest) && $manifest['enabled'] === false) {
    return false;
  }
  if (!empty($profState['configured']) && in_array($slug, FASTILIE_PROFILES[$prof]['disabled_modules'] ?? [], true)) {
    return false;
  }
  return true;
}

function fi_modules_root_dir(string $rootPath): string {
  $local = $rootPath . '/modules';
  if (is_dir($local)) return $local;
  $fRoot = rtrim(FASTILIE_ROOT, '/') . '/modules';
  return is_dir($fRoot) ? $fRoot : (__DIR__ . '/modules');
}

/** Internal state registry for hooks/modules backed by fi_app_state_store() (zero raw $GLOBALS). */
function &fi_hooks_state(string $bucket): array {
  if (function_exists('fi_app_state_store')) {
    $store = &fi_app_state_store();
    $key = 'hooks.' . $bucket;
    if (!isset($store[$key]) || !is_array($store[$key])) {
      $store[$key] = [];
    }
    return $store[$key];
  }
  static $fallback = [];
  if (!isset($fallback[$bucket]) || !is_array($fallback[$bucket])) {
    $fallback[$bucket] = [];
  }
  return $fallback[$bucket];
}

function fi_hooks_reset(): void {
  foreach (['events', 'filters', 'services', 'booted_modules', 'modules_cache', 'module_boot_errors'] as $b) {
    $ref = &fi_hooks_state($b);
    $ref = [];
  }
}

/** Register an event listener with ascending priority (lower runs first). */
function fi_on(string $event, callable $listener, int $priority = 10): void {
  $key = trim($event);
  if ($key === '') return;
  $events = &fi_hooks_state('events');
  $events[$key][$priority][] = $listener;
}

/** Execute all listeners for an event in ascending priority order with exception isolation. */
function fi_emit(string $event, array $payload = []): array {
  $key = trim($event);
  $events = &fi_hooks_state('events');
  if ($key === '' || empty($events[$key])) {
    return [];
  }
  $buckets = $events[$key];
  ksort($buckets, SORT_NUMERIC);
  $results = [];
  foreach ($buckets as $listeners) {
    foreach ($listeners as $listener) {
      try {
        $results[] = $listener($payload);
      } catch (Throwable $e) {
        if (function_exists('fi_log_error')) {
          fi_log_error('EVENT_LISTENER_ERROR', "Listener for '{$key}' failed: " . $e->getMessage(), ['event' => $key]);
        }
      }
    }
  }
  return $results;
}

/** Register a filter callback with ascending priority (lower runs first). */
function fi_filter_add(string $hook, callable $callback, int $priority = 10): void {
  $key = trim($hook);
  if ($key === '') return;
  $filters = &fi_hooks_state('filters');
  $filters[$key][$priority][] = $callback;
}

/** Pass a value sequentially through all registered filters for a hook. */
function fi_filter(string $hook, mixed $value, array $context = []): mixed {
  $key = trim($hook);
  $filters = &fi_hooks_state('filters');
  if ($key === '' || empty($filters[$key])) {
    return $value;
  }
  $buckets = $filters[$key];
  ksort($buckets, SORT_NUMERIC);
  foreach ($buckets as $callbacks) {
    foreach ($callbacks as $cb) {
      try {
        $value = $cb($value, $context);
      } catch (Throwable $e) {
        if (function_exists('fi_log_error')) {
          fi_log_error('FILTER_ERROR', "Filter '{$key}' failed: " . $e->getMessage(), ['hook' => $key]);
        }
      }
    }
  }
  return $value;
}

/** Register a service instance or factory value in the lightweight registry. */
function fi_service_register(string $name, mixed $service): void {
  $key = trim($name);
  if ($key === '') return;
  $services = &fi_hooks_state('services');
  $services[$key] = $service;
}

/** Retrieve a registered service by name, or null if not registered. */
function fi_service(string $name): mixed {
  $key = trim($name);
  $services = &fi_hooks_state('services');
  return $services[$key] ?? null;
}

/** Check that a declared module file path stays strictly inside the module directory. */
function fi_module_safe_file(string $modDir, string $relFile): ?string {
  $rel = trim(str_replace('\\', '/', $relFile));
  if ($rel === '' || str_starts_with($rel, '/') || str_contains($rel, '..') || str_contains($rel, "\0")) {
    return null;
  }
  if (!preg_match('/^[a-zA-Z0-9._\/-]+\.php$/', $rel)) {
    return null;
  }
  $baseReal = realpath($modDir);
  $fileReal = realpath(rtrim($modDir, '/') . '/' . $rel);
  if ($baseReal === false || $fileReal === false || !is_file($fileReal)) {
    return null;
  }
  $basePrefix = rtrim($baseReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
  if (!str_starts_with($fileReal, $basePrefix)) {
    return null;
  }
  return $fileReal;
}

/**
 * Discover modules under <root>/modules/<slug>/module.json.
 * - Backward compatible with legacy modules (admin.php + api.php).
 * - Supports bootstrap-only modules (bootstrap.php declared in manifest).
 * - Respects "enabled": false by excluding disabled modules.
 * - Supports both "api_version" and legacy "fastilie_api".
 */
function fi_modules_manifest_cache_path(string $rootPath): string {
  return rtrim($rootPath, '/') . '/storage/cache/modules-manifest.json';
}

function fi_modules_manifest_cache_clear(?string $root = null): void {
  $rootPath = rtrim($root ?? FASTILIE_ROOT, '/');
  $cachePath = fi_modules_manifest_cache_path($rootPath);
  if (is_file($cachePath)) {
    unlink($cachePath);
  }
  if (function_exists('fi_app_state_unset')) { fi_app_state_unset('modules.raw.' . $rootPath); fi_app_state_unset('modules.discovered.' . $rootPath); }
  $mc = &fi_hooks_state('modules_cache');
  unset($mc[$rootPath]);
}

/**
 * Load all valid module.json manifests using an O(1) disk cache validated against
 * modules/ directory mtime + per-manifest mtimes. Automatically rebuilds on any change.
 */
function fi_modules_load_manifests(string $rootPath, bool $reset = false): array {
  $rootPath = rtrim($rootPath, '/');
  if ($reset) {
    fi_modules_manifest_cache_clear($rootPath);
  }
  if (!$reset && function_exists('fi_app_state_get')) {
    $cachedMem = fi_app_state_get('modules.raw.' . $rootPath, null);
    if (is_array($cachedMem)) return $cachedMem;
  }
  $modRoot = fi_modules_root_dir($rootPath);
  if (!is_dir($modRoot)) {
    if (function_exists('fi_app_state_set')) fi_app_state_set('modules.raw.' . $rootPath, []);
    return [];
  }

  $dirMtime = is_dir($modRoot) ? (int)(filemtime($modRoot) ?: 0) : 0;
  $cachePath = fi_modules_manifest_cache_path($rootPath);

  if (!$reset && is_file($cachePath)) {
    $cached = is_readable($cachePath) ? json_decode((string)file_get_contents($cachePath), true) : null;
    if (is_array($cached) && (int)($cached['dir_mtime'] ?? -1) === $dirMtime && is_array($cached['manifests'] ?? null) && is_array($cached['mtimes'] ?? null)) {
      $fresh = true;
      foreach ($cached['mtimes'] as $slug => $mt) {
        $mp = $modRoot . '/' . $slug . '/module.json';
        if (!is_file($mp) || (int)(filemtime($mp) ?: 0) !== (int)$mt) {
          $fresh = false;
          break;
        }
      }
      if ($fresh) {
        if (function_exists('fi_app_state_set')) fi_app_state_set('modules.raw.' . $rootPath, $cached['manifests']);
        return $cached['manifests'];
      }
    }
  }

  $manifests = [];
  $mtimes = [];
  foreach (glob($modRoot . '/*/module.json') ?: [] as $manifestPath) {
    $modDir = dirname($manifestPath);
    $slug = basename($modDir);
    if (!preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $slug)) continue;
    $m = is_file($manifestPath) ? json_decode((string)file_get_contents($manifestPath), true) : null;
    if (!is_array($m) || ($m['slug'] ?? '') !== $slug) continue;
    $manifests[$slug] = $m;
    $mtimes[$slug] = is_file($manifestPath) ? (int)(filemtime($manifestPath) ?: 0) : 0;
  }
  ksort($manifests);

  // Best-effort atomic cache write (only if storage/ exists or can be created)
  $cacheDir = dirname($cachePath);
  if (is_dir($rootPath . '/storage') && (is_dir($cacheDir) || @mkdir($cacheDir, 0755, true))) {
    $tmp = $cachePath . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $payload = json_encode(['dir_mtime' => $dirMtime, 'mtimes' => $mtimes, 'manifests' => $manifests], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($payload !== false && @file_put_contents($tmp, $payload, LOCK_EX) !== false) {
      if (!@rename($tmp, $cachePath)) {
        @unlink($tmp);
      }
    }
  }

  if (function_exists('fi_app_state_set')) fi_app_state_set('modules.raw.' . $rootPath, $manifests);
  return $manifests;
}

function fi_modules_discover(?string $root = null, bool $reset = false): array {
  $rootPath = rtrim($root ?? FASTILIE_ROOT, '/');
  if (!$reset && function_exists('fi_app_state_get')) {
    $discMem = fi_app_state_get('modules.discovered.' . $rootPath, null);
    if (is_array($discMem)) return $discMem;
  }
  $items = [];
  $modRoot = fi_modules_root_dir($rootPath);
  if (!is_dir($modRoot)) {
    if (function_exists('fi_app_state_set')) fi_app_state_set('modules.discovered.' . $rootPath, $items);
    return $items;
  }
  $profState = fi_profile_read($rootPath);
  foreach (fi_modules_load_manifests($rootPath, $reset) as $slug => $m) {
    $modDir = $modRoot . '/' . $slug;
    if (!fi_module_is_enabled_in_profile($slug, $profState, $m)) continue;

    // Validate API version when declared (supports both api_version and legacy fastilie_api)
    $apiVer = (string)($m['api_version'] ?? ($m['fastilie_api'] ?? ''));
    if ($apiVer !== '' && $apiVer !== FASTILIE_MODULE_API_VERSION) continue;

    $hasBootstrap = false;
    $bootstrapRel = isset($m['bootstrap']) ? (string)$m['bootstrap'] : '';
    if ($bootstrapRel !== '') {
      $safeBoot = fi_module_safe_file($modDir, $bootstrapRel);
      if ($safeBoot === null) {
        if (function_exists('fi_log_error')) {
          fi_log_error('MODULE_UNSAFE_BOOTSTRAP', "Rejected unsafe bootstrap path in module '{$slug}'", ['slug' => $slug, 'bootstrap' => $bootstrapRel]);
        }
        continue;
      }
      $hasBootstrap = true;
    }

    $af = (string)($m['admin'] ?? 'admin.php');
    $pf = (string)($m['api'] ?? 'api.php');
    $hasLegacyAdminApi = basename($af) === $af && basename($pf) === $pf
      && is_file($modDir . '/' . $af) && is_file($modDir . '/' . $pf);

    if (!$hasLegacyAdminApi && !$hasBootstrap) continue;

    $items[$slug] = $m + [
      'slug' => $slug,
      'enabled' => true,
      '_dir' => $modDir,
    ];
  }
  ksort($items);
  if (function_exists('fi_app_state_set')) fi_app_state_set('modules.discovered.' . $rootPath, $items);
  return $items;
}

/** Boot enabled modules that declare a safe bootstrap.php inside their directory. */
function fi_modules_boot(?string $root = null): array {
  $rootPath = rtrim($root ?? FASTILIE_ROOT, '/');
  $modules = fi_modules_discover($rootPath, false);
  $booted = [];
  foreach ($modules as $slug => $m) {
    $bootRel = isset($m['bootstrap']) ? (string)$m['bootstrap'] : '';
    if ($bootRel === '') continue;
    $modDir = (string)($m['_dir'] ?? ($rootPath . '/modules/' . $slug));
    $safeBoot = fi_module_safe_file($modDir, $bootRel);
    if ($safeBoot === null) continue;
    $bootKey = $rootPath . ':' . $slug;
    $bootedMap = &fi_hooks_state('booted_modules');
    if (!empty($bootedMap[$bootKey])) {
      $booted[] = $slug;
      continue;
    }
    try {
      require $safeBoot;
      $bootedMap[$bootKey] = true;
      $booted[] = $slug;
    } catch (Throwable $e) {
      $bootErrors = &fi_hooks_state('module_boot_errors');
      $bootErrors[$rootPath][$slug] = $e->getMessage();
      if (function_exists('fi_log_error')) {
        fi_log_error('MODULE_BOOT_ERROR', "Bootstrap failed for module '{$slug}': " . $e->getMessage(), ['slug' => $slug]);
      }
    }
  }
  fi_emit('modules.booted', ['root' => $rootPath, 'modules' => $booted]);
  return $booted;
}

/** Return validated admin_menu entries declared by enabled modules. */
function fi_modules_admin_menus(?string $root = null): array {
  $out = [];
  $seen = [];
  foreach (fi_modules_discover($root, false) as $slug => $m) {
    $menu = $m['admin_menu'] ?? null;
    if (!is_array($menu)) continue;
    $id = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)($menu['id'] ?? $slug))) ?: $slug;
    $label = trim((string)($menu['label'] ?? ($m['name'] ?? $slug)));
    $href = trim((string)($menu['href'] ?? ''));
    if ($label === '' || $href === '' || isset($seen[$id])) continue;
    // Allow strictly internal module or admin paths only (no schemes, no //, no traversal)
    if (str_contains($href, '..') || str_contains($href, '\\') || !preg_match('#^/(modules/' . preg_quote($slug, '#') . '/|admin/)[a-zA-Z0-9._/\-?=&%]*$#', $href)) {
      continue;
    }
    $perm = isset($menu['perm']) && is_string($menu['perm']) && trim($menu['perm']) !== ''
      ? trim($menu['perm'])
      : null;
    $icon = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($menu['icon'] ?? 'layers'))) ?: 'layers';
    $group = trim((string)($menu['group'] ?? 'محتوا و عملیات روزمره'));
    $seen[$id] = true;
    $out[] = [
      'id' => $id,
      'slug' => $slug,
      'group' => $group,
      'label' => $label,
      'href' => $href,
      'perm' => $perm,
      'icon' => $icon,
    ];
  }
  return $out;
}

function fi_module_enabled(string $slug, ?string $root = null): bool {
  return isset(fi_modules_discover($root, false)[$slug]);
}

function fi_modules_catalog(?string $root = null): array {
  $rootPath = rtrim($root ?? FASTILIE_ROOT, '/');
  $modRoot = fi_modules_root_dir($rootPath);
  $profState = fi_profile_read($rootPath);
  $out = [];
  foreach (fi_modules_load_manifests($rootPath, false) as $slug => $m) {
    $out[] = [
      'slug' => $slug,
      'name' => (string)($m['name'] ?? $slug),
      'description' => (string)($m['description'] ?? ''),
      'enabled' => fi_module_is_enabled_in_profile($slug, $profState, $m),
      'tier' => (($m['tier'] ?? 'optional') === 'default' ? 'default' : 'optional'),
      'version' => (string)($m['version'] ?? '1.0.0'),
      'api_version' => (string)($m['api_version'] ?? ($m['fastilie_api'] ?? '1')),
      'locked_off_in_corporate' => $slug === 'shop',
    ];
  }
  usort($out, static fn(array $a, array $b): int => strcmp($a['slug'], $b['slug']));
  return $out;
}

function fi_require_module_enabled(string $slug, string $mode = 'admin', ?string $root = null): void {
  $rootPath = rtrim($root ?? FASTILIE_ROOT, '/');
  if (fi_module_enabled($slug, $rootPath)) return;
  if ($mode === 'api') {
    fi_json(['ok' => false, 'error' => 'module_disabled', 'module' => $slug, 'message' => 'این ماژول در پروفایل فعلی سایت غیرفعال است.'], 404);
  }
  if ($mode === 'public') {
    http_response_code(404);
    $p404 = $rootPath . '/404.php';
    if (is_file($p404)) { require $p404; exit; }
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>۴۰۴</title><body><h1>صفحه پیدا نشد (۴۰۴)</h1></body></html>';
    exit;
  }
  if (function_exists('fi_require_admin_page')) fi_require_admin_page();
  http_response_code(404);
  header('Content-Type: text/html; charset=utf-8');
  $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>ماژول غیرفعال | Fastilie</title>'
    . '<link rel="stylesheet" href="/assets/fi-tokens.css"><link rel="stylesheet" href="/assets/fi-ui.css">'
    . '<body class="fi-admin-body" style="padding:48px 20px;text-align:center">'
    . '<div class="fi-card" style="max-width:480px;margin:0 auto;padding:28px">'
    . '<h1 style="margin:0 0 10px;font-size:20px">ماژول «' . $e($slug) . '» غیرفعال است</h1>'
    . '<p style="color:var(--fi-muted);margin:0 0 18px">این ماژول در پروفایل فعلی سایت بارگذاری نمی‌شود. داده‌های قبلی حذف نشده‌اند.</p>'
    . '<a class="fi-btn fi-btn--primary" href="/admin/system.php?tab=db">مدیریت پروفایل و ماژول‌ها</a>'
    . '</div></body></html>';
  exit;
}

function fi_profile_export_shared_sql_to_json(string $rootPath): void {
  if (!function_exists('fi_db_is_sql') || !fi_db_is_sql($rootPath)) return;
  $pdo = fi_db($rootPath);
  if ($pdo === null) return;
  try {
    $tAdmins = fi_db_table('admins', $rootPath);
    $sqlAdmins = $pdo->query("SELECT * FROM {$tAdmins} ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if ($sqlAdmins && function_exists('fi_rbac_admins_json_path')) {
      $jp = fi_rbac_admins_json_path($rootPath);
      $existing = is_file($jp) ? (json_decode((string)file_get_contents($jp), true) ?: []) : [];
      $byUser = [];
      foreach ((is_array($existing) ? $existing : []) as $row) {
        if (is_array($row) && !empty($row['username'])) $byUser[strtolower((string)$row['username'])] = $row;
      }
      foreach ($sqlAdmins as $row) {
        if (!empty($row['username'])) $byUser[strtolower((string)$row['username'])] = $row;
      }
      fi_atomic_write_json($jp, array_values($byUser), 0600);
    }
  } catch (Throwable) {}
  $modBase = fi_modules_root_dir($rootPath);
  $medCore = $modBase . '/media/media-core.php';
  if (is_file($medCore)) {
    try {
      require_once $medCore;
      $items = function_exists('fi_media_read_index') ? fi_media_read_index($rootPath) : [];
      if ($items && function_exists('fi_media_write_index')) fi_media_write_index($items, $rootPath);
    } catch (Throwable) {}
  }
  $frmCore = $modBase . '/forms/forms-core.php';
  if (is_file($frmCore)) {
    try {
      require_once $frmCore;
      if (function_exists('fi_forms_list') && function_exists('fi_forms_read_entries') && function_exists('fi_forms_entries_path') && function_exists('fi_forms_atomic_write')) {
        foreach (fi_forms_list($rootPath) as $fm) {
          $slug = (string)($fm['slug'] ?? '');
          if ($slug === '') continue;
          $entries = fi_forms_read_entries($slug, $rootPath);
          if ($entries) fi_forms_atomic_write(fi_forms_entries_path($slug, $rootPath), $entries);
        }
      }
    } catch (Throwable) {}
  }
  $revCore = $modBase . '/reviews/reviews-core.php';
  if (is_file($revCore)) {
    try {
      require_once $revCore;
      $rv = function_exists('fi_reviews_list') ? (fi_reviews_list([], false, $rootPath)['items'] ?? []) : [];
      if ($rv && function_exists('fi_reviews_write_json')) fi_reviews_write_json($rv, $rootPath);
    } catch (Throwable) {}
  }
}

function fi_profile_unmount_compiled_products(string $rootPath): void {
  foreach (glob($rootPath . '/product/*/index.html') ?: [] as $idx) {
    $head = is_file($idx) ? (string)file_get_contents($idx, false, null, 0, 4096) : '';
    if (str_contains($head, 'data-fi-shop="product"') || str_contains($head, '/assets/shop.js')) {
      @unlink($idx);
      @rmdir(dirname($idx));
    }
  }
  @rmdir($rootPath . '/product');
}

function fi_profile_apply(string $profile, ?string $root = null, array $moduleOverrides = []): array {
  $rootPath = rtrim($root ?? FASTILIE_ROOT, '/');
  $profile = strtolower(trim($profile));
  if (!isset(FASTILIE_PROFILES[$profile])) {
    return ['ok' => false, 'error' => 'invalid_profile', 'message' => 'پروفایل انتخاب‌شده معتبر نیست.'];
  }
  $validSlugs = [];
  foreach (glob(fi_modules_root_dir($rootPath) . '/*/module.json') ?: [] as $mp) {
    $validSlugs[basename(dirname($mp))] = true;
  }
  $cleanOverrides = [];
  foreach ($moduleOverrides as $k => $v) {
    if (is_string($k) && isset($validSlugs[$k])) $cleanOverrides[$k] = (bool)$v;
  }
  if ($profile === 'corporate') {
    if (isset($validSlugs['shop'])) $cleanOverrides['shop'] = false;
    if (function_exists('fi_db_is_sql') && fi_db_is_sql($rootPath)) {
      fi_profile_export_shared_sql_to_json($rootPath);
      $dbCfg = fi_db_config_read($rootPath);
      $dbCfg['driver'] = 'json';
      $dbCfg['updated_at'] = gmdate('c');
      fi_atomic_write_json(fi_db_config_path($rootPath), $dbCfg, 0600);
      fi_db_reset($rootPath);
    }
    fi_profile_unmount_compiled_products($rootPath);
  } elseif (isset($validSlugs['shop'])) {
    $cleanOverrides['shop'] = true;
  }
  $payload = ['profile' => $profile, 'modules' => $cleanOverrides, 'updated_at' => gmdate('c')];
  if (!fi_atomic_write_json(fi_profile_path($rootPath), $payload, 0600)) {
    return ['ok' => false, 'error' => 'profile_write_failed', 'message' => 'ذخیره تنظیمات پروفایل ناموفق بود.'];
  }
  $mc = &fi_hooks_state('modules_cache');
  unset($mc[$rootPath]);
  $bm = &fi_hooks_state('booted_modules');
  $bm = [];

  if ($profile === 'ecommerce') {
    if (function_exists('fi_db_driver') && fi_db_driver($rootPath) === 'json') {
      $prevDb = fi_db_config_read($rootPath);
      $dbRes = fi_db_config_save(['driver' => 'sqlite', 'prefix' => $prevDb['prefix'] ?? 'fi_'], $rootPath);
      if (empty($dbRes['ok'])) return $dbRes;
    }
    $modBase = fi_modules_root_dir($rootPath);
    if (is_file($modBase . '/shop/orders-core.php')) require_once $modBase . '/shop/orders-core.php';
    if (is_file($modBase . '/shop/ssr.php')) require_once $modBase . '/shop/ssr.php';
    if (fi_module_enabled('users', $rootPath) && is_file($modBase . '/users/users-core.php')) require_once $modBase . '/users/users-core.php';
    if (function_exists('fi_db_migrate')) fi_db_migrate($rootPath);
    if (function_exists('fi_shop_compile_all_products')) fi_shop_compile_all_products($rootPath);
    fi_modules_boot($rootPath);
  }
  if (is_file($rootPath . '/storage/content.json') && function_exists('fi_update_content')) {
    fi_update_content(static function (array $d) use ($profile): array {
      if ($profile === 'ecommerce') $d['site_type'] = 'shop';
      elseif (($d['site_type'] ?? '') === 'shop') $d['site_type'] = 'personal';
      return $d;
    }, $rootPath);
  }
  if (function_exists('fi_seo_build_sitemap') && (is_file($rootPath . '/sitemap.xml') || is_file($rootPath . '/storage/seo.json'))) {
    fi_seo_build_sitemap($rootPath);
  }
  if (function_exists('fi_audit_log')) {
    fi_audit_log('profile_updated', $profile, ['driver' => function_exists('fi_db_driver') ? fi_db_driver($rootPath) : 'json'], $rootPath);
  }
  return [
    'ok' => true,
    'profile' => $profile,
    'driver' => function_exists('fi_db_driver') ? fi_db_driver($rootPath) : 'json',
    'active_modules' => array_keys(fi_modules_discover($rootPath, true)),
    'message' => $profile === 'ecommerce'
      ? 'پروفایل فروشگاهی (SQLite) فعال شد.'
      : 'پروفایل شرکتی (JSON) فعال شد؛ داده‌های قبلی بدون حذف محفوظ ماندند.',
  ];
}

/** Diagnose module folders in modules/ that were skipped due to invalid or mismatched module.json. */
function fi_modules_diagnostics(?string $root = null): array {
  $rootPath = rtrim($root ?? FASTILIE_ROOT, '/');
  $modRoot = fi_modules_root_dir($rootPath);
  if (!is_dir($modRoot)) return [];
  $issues = [];
  foreach (glob($modRoot . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
    $folder = basename($dir);
    if (str_starts_with($folder, '.')) continue;
    $mPath = $dir . '/module.json';
    if (!is_file($mPath)) {
      $issues[] = ['folder' => $folder, 'code' => 'missing_manifest', 'message' => "پوشه «{$folder}» فاقد فایل module.json است و بارگذاری نشد."];
      continue;
    }
    $m = is_file($mPath) ? json_decode((string)file_get_contents($mPath), true) : null;
    if (!is_array($m)) {
      $issues[] = ['folder' => $folder, 'code' => 'invalid_json', 'message' => "فایل module.json در پوشه «{$folder}» ساختار JSON معتبر ندارد."];
      continue;
    }
    $slug = (string)($m['slug'] ?? '');
    if ($slug !== $folder) {
      $issues[] = ['folder' => $folder, 'code' => 'slug_mismatch', 'message' => "پوشه «{$folder}» نادیده گرفته شد: نام پوشه باید دقیقاً با slug داخل module.json («{$slug}») برابر باشد."];
      continue;
    }
    $apiVer = (string)($m['api_version'] ?? ($m['fastilie_api'] ?? ''));
    if ($apiVer !== '' && $apiVer !== FASTILIE_MODULE_API_VERSION) {
      $issues[] = ['folder' => $folder, 'code' => 'api_mismatch', 'message' => "ماژول «{$folder}» نسخه API ناسازگار («{$apiVer}») دارد؛ نسخه مجاز «" . FASTILIE_MODULE_API_VERSION . "» است."];
    }
  }
  $bootErrors = fi_hooks_state('module_boot_errors');
  foreach (($bootErrors[$rootPath] ?? []) as $slug => $errMsg) {
    $issues[] = ['folder' => (string)$slug, 'code' => 'boot_error', 'message' => "اجرای bootstrap.php در ماژول «{$slug}» با خطا متوقف شد: " . (string)$errMsg];
  }
  return $issues;
}
