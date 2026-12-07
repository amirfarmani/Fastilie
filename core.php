<?php
declare(strict_types=1);
const FASTILIE_ROOT = __DIR__;
function fi_config(): array {
  static $c = null;
  if ($c === null) { $raw = file_get_contents(FASTILIE_ROOT.'/config/site.json'); $c = json_decode((string)$raw, true); if (!is_array($c)) throw new RuntimeException('Invalid site config'); }
  return $c;
}
function fi_read(): array {
  $p = FASTILIE_ROOT.'/storage/content.json';
  $d = json_decode((string)@file_get_contents($p), true);
  return is_array($d) ? $d : ['content'=>[], 'images'=>[], 'seo'=>[]];
}
function fi_write(array $data): bool {
  $p = FASTILIE_ROOT.'/storage/content.json'; $tmp = $p.'.'.bin2hex(random_bytes(6)).'.tmp';
  $json = json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);
  if ($json === false || file_put_contents($tmp, $json, LOCK_EX) === false) return false;
  @chmod($tmp, 0600); $ok = rename($tmp, $p); if (!$ok) @unlink($tmp); return $ok;
}
function fi_json(array $data, int $status=200): never {
  http_response_code($status); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
  echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit;
}
function fi_start_session(): void {
  if (session_status() === PHP_SESSION_ACTIVE) return;
  $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
  session_name('fastilie_admin'); session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Strict']);
  ini_set('session.use_strict_mode','1'); session_start();
}
function fi_logged_in(): bool { fi_start_session(); return ($_SESSION['fi_admin'] ?? false) === true; }
function fi_require_admin(): void { if (!fi_logged_in()) fi_json(['ok'=>false,'error'=>'unauthorized'],401); }
function fi_csrf(): string { fi_start_session(); if (empty($_SESSION['fi_csrf'])) $_SESSION['fi_csrf'] = bin2hex(random_bytes(32)); return $_SESSION['fi_csrf']; }
function fi_verify_csrf(): void {
  fi_start_session(); $t = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
  if (!$t || !hash_equals((string)($_SESSION['fi_csrf'] ?? ''), $t)) fi_json(['ok'=>false,'error'=>'csrf'],403);
}
function fi_valid_url(string $v): bool { return $v === '' || (filter_var($v, FILTER_VALIDATE_URL) && in_array((string)parse_url($v, PHP_URL_SCHEME), ['http','https'], true)); }
/** Module contract: modules/<slug>/module.json + admin.php + api.php.
 * Module data belongs in storage/modules/<slug>/ and must never be web-accessible.
 */
function fi_modules(): array {
  static $items = null;
  if ($items !== null) return $items;
  $items = [];
  $root = FASTILIE_ROOT . '/modules';
  if (!is_dir($root)) return $items;
  foreach (glob($root . '/*/module.json') ?: [] as $manifestPath) {
    $slug = basename(dirname($manifestPath));
    if (!preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $slug)) continue;
    $manifest = json_decode((string)@file_get_contents($manifestPath), true);
    if (!is_array($manifest) || ($manifest['slug'] ?? '') !== $slug) continue;
    $adminFile = (string)($manifest['admin'] ?? 'admin.php');
    $apiFile = (string)($manifest['api'] ?? 'api.php');
    if (basename($adminFile) !== $adminFile || basename($apiFile) !== $apiFile) continue;
    if (!is_file(dirname($manifestPath) . '/' . $adminFile) || !is_file(dirname($manifestPath) . '/' . $apiFile)) continue;
    $items[$slug] = $manifest + ['slug' => $slug, 'enabled' => true];
  }
  ksort($items);
  return $items;
}
function fi_module_data_dir(string $slug): string {
  if (!preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $slug) || !isset(fi_modules()[$slug])) throw new RuntimeException('Invalid module');
  $dir = FASTILIE_ROOT . '/storage/modules/' . $slug;
  if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) throw new RuntimeException('Cannot create module storage');
  return $dir;
}
function fi_require_admin_page(): void {
  if (!fi_logged_in()) { header('Location: /fastilie/admin/'); exit; }
}
