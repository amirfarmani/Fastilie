<?php
declare(strict_types=1);

// Safe UTF-8 polyfills for shared hosts where php-mbstring is disabled
if (!function_exists('mb_substr')) {
  function mb_substr(string $s, int $start, ?int $len = null, ?string $enc = null): string {
    $c = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);
    return is_array($c) ? implode('', array_slice($c, $start, $len)) : substr($s, $start, $len ?? strlen($s));
  }
}
if (!function_exists('mb_strlen')) {
  function mb_strlen(string $s, ?string $enc = null): int {
    $c = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);
    return is_array($c) ? count($c) : strlen($s);
  }
}
if (!function_exists('mb_strtoupper')) {
  function mb_strtoupper(string $s, ?string $enc = null): string { return strtoupper($s); }
}
if (!function_exists('mb_strtolower')) {
  function mb_strtolower(string $s, ?string $enc = null): string { return strtolower($s); }
}
if (!function_exists('mb_strpos')) {
  function mb_strpos(string $h, string $n, int $o = 0, ?string $enc = null): int|false { return strpos($h, $n, $o); }
}
if (!function_exists('mb_check_encoding')) {
  function mb_check_encoding(array|string|null $value = null, ?string $encoding = null): bool {
    if ($value === null) return true;
    if (is_array($value)) {
      foreach ($value as $v) {
        if (!mb_check_encoding($v, $encoding)) return false;
      }
      return true;
    }
    $enc = strtoupper(trim((string)($encoding ?? 'UTF-8')));
    if ($enc === '' || $enc === 'UTF-8' || $enc === 'UTF8') {
      return preg_match('//u', (string)$value) === 1;
    }
    if ($enc === 'ASCII') {
      return preg_match('/^[\x00-\x7F]*$/', (string)$value) === 1;
    }
    return true;
  }
}

if (!defined('FASTILIE_ROOT')) {
  define('FASTILIE_ROOT', __DIR__);
}
const FASTILIE_VERSION = '0.9.8.41';

function fi_config(bool $reload = false, string $root = FASTILIE_ROOT): array {
  static $c = null;
  static $cachedRoot = '';
  if ($reload || $c === null || $cachedRoot !== $root) {
    $cfgFile = rtrim($root, '/') . '/config/site.json';
    $defFile = rtrim($root, '/') . '/config/site.default.json';
    if (!is_file($cfgFile) && is_file($defFile) && is_readable($defFile)) {
      $defRaw = @file_get_contents($defFile);
      if ($defRaw !== false) {
        @file_put_contents($cfgFile, $defRaw, LOCK_EX);
      }
    }
    $readPath = (is_file($cfgFile) && is_readable($cfgFile)) ? $cfgFile : $defFile;
    $raw = (is_file($readPath) && is_readable($readPath)) ? file_get_contents($readPath) : false;
    $c = json_decode((string)$raw, true);
    if (!is_array($c)) {
      $c = [];
    }
    $cachedRoot = $root;
  }
  return $c;
}

function fi_read(?string $root = null): array {
  $p = rtrim($root ?? FASTILIE_ROOT, '/') . '/storage/content.json';
  if (!file_exists($p)) {
    return ['content' => [], 'images' => [], 'seo' => [], 'mapping' => [], 'scan' => []];
  }
  $raw = is_readable($p) ? file_get_contents($p) : false;
  if ($raw === false) {
    $st = &fi_app_state_store();
    $st['content.corrupt'] = true;
    $st['content.corrupt_paths'][$p] = true;
    if (function_exists('fi_log_error')) {
      fi_log_error('STORAGE_READ', 'content.json exists but is unreadable', ['path' => $p]);
    }
    throw new RuntimeException('content_storage_unreadable');
  }
  $d = json_decode($raw, true);
  if (!is_array($d)) {
    $st = &fi_app_state_store();
    $st['content.corrupt'] = true;
    $st['content.corrupt_paths'][$p] = true;
    if (function_exists('fi_log_error')) {
      fi_log_error('STORAGE_CORRUPT', 'content.json contains invalid JSON', ['path' => $p]);
    }
    throw new RuntimeException('content_storage_corrupted');
  }
  return $d;
}

function fi_atomic_write_json(
  string $path,
  mixed $data,
  int $mode = 0600,
  int $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
): bool {
  $dir = dirname($path);
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
    return false;
  }
  $json = json_encode($data, $flags);
  if ($json === false) {
    return false;
  }
  $tmp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
  $fp = @fopen($tmp, 'wb');
  if ($fp === false) {
    return false;
  }
  $ok = false;
  if (flock($fp, LOCK_EX)) {
    $written = fwrite($fp, $json);
    $flushed = ($written === strlen($json)) && fflush($fp);
    flock($fp, LOCK_UN);
    $ok = $flushed;
  }
  fclose($fp);
  if (!$ok) {
    if (is_file($tmp)) unlink($tmp);
    return false;
  }
  @chmod($tmp, $mode);
  if (!@rename($tmp, $path)) {
    @unlink($tmp);
    return false;
  }
  return true;
}

function fi_write(array $data, ?string $root = null): bool {
  $base = rtrim($root ?? FASTILIE_ROOT, '/');
  $path = $base . '/storage/content.json';
  $st = &fi_app_state_store();
  if (!empty($st['content.corrupt_paths'][$path]) || !empty($st['content.corrupt'])) {
    return false;
  }
  return fi_atomic_write_json($path, $data, 0600);
}

/**
 * Atomically read, mutate, and persist storage/content.json under an exclusive file lock.
 * Use this helper instead of bare fi_read()/fi_write() pairs to prevent lost updates.
 */
function fi_update_content(callable $mutator, ?string $root = null): bool {
  $base = rtrim($root ?? FASTILIE_ROOT, '/');
  return (bool)fi_with_lock('content_json', static function () use ($mutator, $base): bool {
    $data = fi_read($base);
    $updated = $mutator($data);
    if (is_array($updated)) {
      $data = $updated;
    }
    return fi_write($data, $base);
  }, $base);
}

function fi_read_json_body(int $maxBytes = 1048576, bool $allowEmpty = false): array {
  $cl = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
  if ($cl > $maxBytes) {
    fi_json(['ok' => false, 'error' => 'payload_too_large', 'message' => 'حجم درخواست بیش از حد مجاز است.'], 413);
  }
  $raw = (string)@file_get_contents('php://input', false, null, 0, $maxBytes + 1);
  if (strlen($raw) > $maxBytes) {
    fi_json(['ok' => false, 'error' => 'payload_too_large', 'message' => 'حجم درخواست بیش از حد مجاز است.'], 413);
  }
  if (trim($raw) === '' && $allowEmpty) {
    return [];
  }
  $in = json_decode($raw, true);
  if (!is_array($in)) {
    fi_json(['ok' => false, 'error' => 'invalid_json', 'message' => 'بدنه درخواست JSON معتبر نیست.'], 400);
  }
  return $in;
}

function fi_ip_in_cidr(string $ip, string $cidr): bool {
  if (!str_contains($cidr, '/')) {
    return $ip === $cidr;
  }
  [$subnet, $bits] = explode('/', $cidr, 2);
  $ipBin = @inet_pton($ip);
  $subBin = @inet_pton($subnet);
  if ($ipBin === false || $subBin === false || strlen($ipBin) !== strlen($subBin)) {
    return false;
  }
  $maxBits = strlen($ipBin) * 8;
  $maskBits = max(0, min($maxBits, (int)$bits));
  $fullBytes = intdiv($maskBits, 8);
  $remBits = $maskBits % 8;
  if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subBin, 0, $fullBytes)) {
    return false;
  }
  if ($remBits > 0) {
    $mask = (~((1 << (8 - $remBits)) - 1)) & 0xFF;
    return (ord($ipBin[$fullBytes]) & $mask) === (ord($subBin[$fullBytes]) & $mask);
  }
  return true;
}

function fi_client_ip(string $root = FASTILIE_ROOT): string {
  $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
  if ($remote === '' || !filter_var($remote, FILTER_VALIDATE_IP)) {
    return '0.0.0.0';
  }
  $cfgPath = rtrim($root, '/') . '/config/site.json';
  $sec = (is_file($cfgPath) && is_readable($cfgPath)) ? json_decode((string)file_get_contents($cfgPath), true) : null;
  $trusted = is_array($sec['trusted_proxies'] ?? null) ? $sec['trusted_proxies'] : [];
  if (!$trusted) {
    return $remote;
  }
  $isTrusted = false;
  foreach ($trusted as $cidr) {
    if (is_string($cidr) && $cidr !== '' && fi_ip_in_cidr($remote, trim($cidr))) {
      $isTrusted = true;
      break;
    }
  }
  if (!$isTrusted) {
    return $remote;
  }
  $cfIp = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
  if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP)) {
    return $cfIp;
  }
  $xff = trim((string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
  if ($xff !== '') {
    foreach (explode(',', $xff) as $part) {
      $cand = trim($part);
      if (filter_var($cand, FILTER_VALIDATE_IP)) {
        return $cand;
      }
    }
  }
  return $remote;
}

function fi_json(array $data, int $status = 200): never {
  http_response_code($status);
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store');
  echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

function fi_start_session(): void {
  if (session_status() === PHP_SESSION_ACTIVE) {
    return;
  }
  if (function_exists('fi_session_start_configured')) {
    fi_session_start_configured(FASTILIE_ROOT);
    return;
  }
  $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
  session_name('fastilie_admin');
  session_set_cookie_params([
    'lifetime' => 604800,
    'path' => '/',
    'secure' => $secure,
    'httponly' => true,
    'samesite'=>'Lax',
  ]);
  ini_set('session.use_strict_mode', '1');
  session_start();
}

function fi_logged_in(): bool {
  fi_start_session();
  if (($_SESSION['fi_admin'] ?? false) !== true) {
    return false;
  }
  $u = (string)($_SESSION['fi_admin_username'] ?? 'owner');
  $isOwnerSession = (string)($_SESSION['fi_admin_id'] ?? '') === 'owner';
  if (!$isOwnerSession && $u !== '' && $u !== 'owner' && function_exists('fi_rbac_find_by_username')) {
    $rec = fi_rbac_find_by_username($u, FASTILIE_ROOT);
    if ($rec === null || ($rec['status'] ?? 'active') !== 'active') {
      $_SESSION = [];
      return false;
    }
    $_SESSION['fi_admin_role'] = (string)($rec['role'] ?? 'editor');
      if (isset($rec['perms']) && is_array($rec['perms'])) { $_SESSION['fi_admin_perms'] = $rec['perms']; } else { unset($_SESSION['fi_admin_perms']); }
  }
  return true;
}

function fi_require_admin(): void {
  if (function_exists('fi_core_load_admin_subsystems')) fi_core_load_admin_subsystems();
  if (!fi_logged_in()) {
    fi_json(['ok' => false, 'error' => 'unauthorized'], 401);
  }
}

function fi_csrf(): string {
  fi_start_session();
  if (empty($_SESSION['fi_csrf'])) {
    $_SESSION['fi_csrf'] = bin2hex(random_bytes(32));
  }
  return $_SESSION['fi_csrf'];
}

function fi_verify_csrf(): void {
  fi_start_session();
  $t = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? ($_POST['csrf_token'] ?? '')));
  if (!$t || !hash_equals((string)($_SESSION['fi_csrf'] ?? ''), $t)) {
    fi_json(['ok' => false, 'error' => 'csrf'], 403);
  }
}

function fi_valid_url(string $v): bool {
  if ($v === '') {
    return true;
  }
  return (bool)(filter_var($v, FILTER_VALIDATE_URL)
    && in_array((string)parse_url($v, PHP_URL_SCHEME), ['http', 'https'], true));
}

function fi_modules(?string $root = null, bool $reset = false): array {
  return fi_modules_discover($root, $reset);
}

function fi_module_data_dir(string $slug): string {
  if (!preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $slug) || !isset(fi_modules()[$slug])) {
    throw new RuntimeException('Invalid module');
  }
  $dir = FASTILIE_ROOT . '/storage/modules/' . $slug;
  if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
    throw new RuntimeException('Cannot create module storage');
  }
  return $dir;
}

function fi_require_admin_page(): void {
  if (function_exists('fi_core_load_admin_subsystems')) fi_core_load_admin_subsystems();
  if (!fi_logged_in()) {
    header('Location: /admin/');
    exit;
  }
}

function fi_with_lock(string $name, callable $fn, string $root = FASTILIE_ROOT, bool $nonBlocking = false): mixed {
  $safe = preg_replace('/[^a-zA-Z0-9_-]/', '_', $name) ?: 'default';
  $dir = rtrim($root, '/') . '/storage/.locks';
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
    throw new RuntimeException('lock_dir_unavailable');
  }
  $fp = @fopen($dir . '/' . $safe . '.lock', 'c+');
  if ($fp === false) {
    throw new RuntimeException('lock_open_failed');
  }
  $mode = $nonBlocking ? (LOCK_EX | LOCK_NB) : LOCK_EX;
  try {
    if (!flock($fp, $mode)) {
      throw new RuntimeException('lock_acquire_failed');
    }
    return $fn();
  } finally {
    flock($fp, LOCK_UN);
    fclose($fp);
  }
}

// Core extracted services
require_once __DIR__ . '/core-scanner.php';
require_once __DIR__ . '/core-utils.php';
require_once __DIR__ . '/core-maintenance.php';

// Platform subsystems
/**
 * Scoped Application State Container (replaces scattered raw $GLOBALS).
 * Allows deterministic single-call state reset in tests and after config/module changes.
 */
function &fi_app_state_store(): array {
  static $store = [];
  return $store;
}
function fi_app_state_get(string $key, mixed $default = null): mixed {
  $store = &fi_app_state_store();
  return array_key_exists($key, $store) ? $store[$key] : $default;
}
function fi_app_state_set(string $key, mixed $value): void {
  $store = &fi_app_state_store();
  $store[$key] = $value;
}
function fi_app_state_unset(string $key): void {
  $store = &fi_app_state_store();
  unset($store[$key]);
}
function fi_app_state_reset(?string $prefix = null): void {
  $store = &fi_app_state_store();
  if ($prefix === null || $prefix === '') {
    $store = [];
    return;
  }
  foreach (array_keys($store) as $k) {
    if (str_starts_with((string)$k, $prefix)) {
      unset($store[$k]);
    }
  }
}

require_once __DIR__ . '/db.php';
if (is_file(__DIR__ . '/repo-manager.php')) require_once __DIR__ . '/repo-manager.php';
require_once __DIR__ . '/rbac.php';
require_once __DIR__ . '/routes.php';
require_once __DIR__ . '/site-manager.php';
require_once __DIR__ . '/page-manager.php';
require_once __DIR__ . '/error-log.php';
require_once __DIR__ . '/hooks.php';
require_once __DIR__ . '/slot-registry.php';
if (is_file(__DIR__ . '/icons.php')) require_once __DIR__ . '/icons.php';
if (is_file(__DIR__ . '/security-gate.php')) require_once __DIR__ . '/security-gate.php';
fi_register_error_handlers(FASTILIE_ROOT);
require_once __DIR__ . '/partials-manager.php';
require_once __DIR__ . '/seo-manager.php';
if (is_file(__DIR__ . '/fonts-manager.php')) require_once __DIR__ . '/fonts-manager.php';
if (is_file(__DIR__ . '/reauth.php')) require_once __DIR__ . '/reauth.php';

function fi_core_load_admin_subsystems(): void {
  static $loaded = false;
  if ($loaded) return;
  $loaded = true;
  foreach (['totp.php', 'qr-svg.php', 'backup-manager.php', 'tools-links.php', 'theme-bridge.php', 'module-manager.php'] as $f) {
    if (is_file(__DIR__ . '/' . $f)) require_once __DIR__ . '/' . $f;
  }
}
function fi_core_is_admin_request(): bool {
  if (defined('FASTILIE_PUBLIC_FASTPATH') && FASTILIE_PUBLIC_FASTPATH) return false;
  if (PHP_SAPI === 'cli') return true;
  $s = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ($_SERVER['PHP_SELF'] ?? '')));
  if (str_starts_with($s, '/admin/') || str_ends_with($s, '/admin.php')) return true;
  return in_array($s, ['/api/system.php', '/api/site.php', '/api/updater.php', '/api/save.php', '/api/pages.php', '/api/seo.php', '/api/partials.php', '/api/fonts.php'], true);
}
if (fi_core_is_admin_request()) fi_core_load_admin_subsystems();
