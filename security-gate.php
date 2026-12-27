<?php
declare(strict_types=1);

/**
 * Fastilie Custom Admin Login URL (Security Gate) & Owner Username Manager.
 * Allows owner to replace default /admin/ login path with a custom secret slug
 * and returns 404 on /admin/ for unauthenticated guests.
 */

function fi_security_config_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/security.json';
}

function fi_security_read(string $root = FASTILIE_ROOT): array {
  $p = fi_security_config_path($root);
  $d = is_file($p) ? json_decode((string)@file_get_contents($p), true) : null;
  if (!is_array($d)) $d = [];
  return [
    'admin_login_slug' => trim((string)($d['admin_login_slug'] ?? '')),
    'updated_at' => (string)($d['updated_at'] ?? ''),
  ];
}

function fi_owner_username(string $root = FASTILIE_ROOT): string {
  $p = rtrim($root, '/') . '/storage/admin.json';
  $d = is_file($p) ? json_decode((string)@file_get_contents($p), true) : null;
  $u = is_array($d) ? trim((string)($d['username'] ?? '')) : '';
  return $u !== '' ? $u : 'owner';
}

function fi_owner_save_username(string $raw, string $root = FASTILIE_ROOT): array {
  $u = strtolower(trim($raw));
  if (!preg_match('/^[a-z][a-z0-9._-]{2,31}$/', $u)) {
    return ['ok' => false, 'error' => 'invalid_username', 'message' => 'نام کاربری باید با حرف انگلیسی شروع شود و ۳ تا ۳۲ کاراکتر مجاز داشته باشد.'];
  }
  $p = rtrim($root, '/') . '/storage/admin.json';
  $d = is_file($p) ? json_decode((string)@file_get_contents($p), true) : null;
  if (!is_array($d)) return ['ok' => false, 'error' => 'owner_missing', 'message' => 'فایل حساب مالک پیدا نشد.'];
  $d['username'] = $u;
  @file_put_contents($p, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
  if (isset($_SESSION['fi_admin_role']) && $_SESSION['fi_admin_role'] === 'owner') {
    $_SESSION['fi_admin_username'] = $u;
  }
  if (function_exists('fi_audit_log')) fi_audit_log('owner_username_changed', $u, [], $root);
  return ['ok' => true, 'username' => $u, 'message' => 'نام کاربری مالک اصلی به‌روزرسانی شد.'];
}

function fi_security_sync_htaccess(string $slug, string $root = FASTILIE_ROOT): void {
  $ht = rtrim($root, '/') . '/.htaccess';
  if (!is_file($ht) || !is_writable($ht)) return;
  $writeFn = static function () use ($ht, $slug): void {
    $src = (string)@file_get_contents($ht);
    $src = (string)preg_replace('/\n?# BEGIN FASTILIE LOGIN GATE.*?# END FASTILIE LOGIN GATE\n?/s', "\n", $src);
    if ($slug !== '') {
      $block = "\n# BEGIN FASTILIE LOGIN GATE\n<IfModule mod_rewrite.c>\n RewriteEngine On\n RewriteRule ^" . preg_quote($slug, '#') . "/?$ /admin/index.php?fi_gate=" . $slug . " [L,QSA]\n</IfModule>\n# END FASTILIE LOGIN GATE\n";
      $src = $block . ltrim($src, "\n");
    }
    $tmp = $ht . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $src, LOCK_EX) !== false && @rename($tmp, $ht)) {
      @chmod($ht, 0644);
    } else {
      @unlink($tmp);
    }
  };
  if (function_exists('fi_with_lock')) {
    try { fi_with_lock('htaccess', $writeFn, $root); return; } catch (Throwable) {}
  }
  $writeFn();
}

function fi_security_save_login_slug(string $rawSlug, string $root = FASTILIE_ROOT): array {
  $slug = strtolower(trim($rawSlug, " \t\n\r\0\x0B/"));
  $reserved = ['admin', 'api', 'assets', 'modules', 'storage', 'config', 'uploads', 'shop', 'blog', 'product', 'login', 'setup', 'maintenance', '404'];
  if ($slug !== '') {
    if (!preg_match('/^[a-z0-9][a-z0-9-]{2,40}$/', $slug) || in_array($slug, $reserved, true)) {
      return ['ok' => false, 'error' => 'invalid_slug', 'message' => 'آدرس ورود باید ۳ تا ۴۰ کاراکتر انگلیسی کوچک و خط تیره بوده و نام رزروشده نباشد (مثلاً my-panel-99).'];
    }
  }
  $dir = dirname(fi_security_config_path($root));
  if (!is_dir($dir)) @mkdir($dir, 0755, true);
  $payload = ['admin_login_slug' => $slug, 'updated_at' => gmdate('c')];
  @file_put_contents(fi_security_config_path($root), json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
  fi_security_sync_htaccess($slug, $root);
  if (function_exists('fi_audit_log')) fi_audit_log('login_slug_updated', $slug ?: 'default', [], $root);
  return [
    'ok' => true,
    'admin_login_slug' => $slug,
    'login_url' => $slug !== '' ? ('/' . $slug . '/') : '/admin/',
    'message' => $slug !== ''
      ? ("آدرس ورود پنل به /{$slug}/ تغییر کرد و مسیر /admin/ برای افراد غیرلاگین‌شده ۴۰۴ می‌شود.")
      : 'آدرس ورود به حالت پیش‌فرض (/admin/) بازگشت.',
  ];
}
