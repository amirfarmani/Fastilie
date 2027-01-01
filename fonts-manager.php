<?php
declare(strict_types=1);

/**
 * Fastilie Typography & Font Manager (Admin Panel + Public Site).
 * Supports built-in offline Vazirmatn, system fonts, and custom uploaded .woff2/.woff/.ttf fonts.
 */

const FASTILIE_MAX_FONT_BYTES = 3 * 1024 * 1024; // 3 MB

function fi_fonts_config_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/fonts.json';
}

function fi_fonts_upload_dir(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/uploads/fonts';
}

function fi_fonts_defaults(): array {
  return [
    'admin_mode' => 'vazir',
    'admin_accent' => 'charcoal',  // charcoal | coral       // vazir | system | custom
    'admin_custom_file' => '',
    'site_mode' => 'theme',        // theme | vazir | system | custom
    'site_custom_body' => '',
    'site_custom_heading' => '',
    'site_scope' => 'all',         // all | body | headings
    'updated_at' => '',
  ];
}

function fi_fonts_read(string $root = FASTILIE_ROOT): array {
  $def = fi_fonts_defaults();
  $path = fi_fonts_config_path($root);
  if (!is_file($path)) return $def;
  $raw = json_decode((string)@file_get_contents($path), true);
  if (!is_array($raw)) return $def;
  return array_merge($def, $raw);
}

function fi_fonts_save(array $input, string $root = FASTILIE_ROOT): array {
  $cur = fi_fonts_read($root);
  $rawAccent = (string)($input['admin_accent'] ?? $cur['admin_accent'] ?? 'charcoal');
  if ($rawAccent === 'violet') $rawAccent = 'charcoal';
  $adminAccent = in_array($rawAccent, ['charcoal', 'coral'], true) ? $rawAccent : 'charcoal';
  $adminMode = in_array((string)($input['admin_mode'] ?? $cur['admin_mode']), ['vazir', 'system', 'custom'], true)
    ? (string)($input['admin_mode'] ?? $cur['admin_mode']) : 'vazir';
  $siteMode = in_array((string)($input['site_mode'] ?? $cur['site_mode']), ['theme', 'vazir', 'system', 'custom'], true)
    ? (string)($input['site_mode'] ?? $cur['site_mode']) : 'theme';
  $siteScope = in_array((string)($input['site_scope'] ?? $cur['site_scope']), ['all', 'body', 'headings'], true)
    ? (string)($input['site_scope'] ?? $cur['site_scope']) : 'all';

  $cleanFile = static function (string $name) use ($root): string {
    $name = basename(trim($name));
    if ($name === '' || !preg_match('/^[a-zA-Z0-9._-]+\.(woff2|woff|ttf)$/i', $name)) return '';
    return is_file(fi_fonts_upload_dir($root) . '/' . $name) ? $name : '';
  };

  $next = [
    'admin_mode' => $adminMode,
    'admin_accent' => $adminAccent,
    'admin_custom_file' => $cleanFile((string)($input['admin_custom_file'] ?? $cur['admin_custom_file'])),
    'site_mode' => $siteMode,
    'site_custom_body' => $cleanFile((string)($input['site_custom_body'] ?? $cur['site_custom_body'])),
    'site_custom_heading' => $cleanFile((string)($input['site_custom_heading'] ?? $cur['site_custom_heading'])),
    'site_scope' => $siteScope,
    'updated_at' => gmdate('c'),
  ];
  if ($next['admin_mode'] === 'custom' && $next['admin_custom_file'] === '') {
    $next['admin_mode'] = 'vazir';
  }
  if ($next['site_mode'] === 'custom' && $next['site_custom_body'] === '' && $next['site_custom_heading'] === '') {
    $next['site_mode'] = 'theme';
  }

  $dir = dirname(fi_fonts_config_path($root));
  if (!is_dir($dir)) @mkdir($dir, 0755, true);
  @file_put_contents(fi_fonts_config_path($root), json_encode($next, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
  return $next;
}

function fi_fonts_list_uploaded(string $root = FASTILIE_ROOT): array {
  $dir = fi_fonts_upload_dir($root);
  if (!is_dir($dir)) return [];
  $out = [];
  foreach (scandir($dir) ?: [] as $f) {
    if ($f === '.' || $f === '..') continue;
    if (!preg_match('/^[a-zA-Z0-9._-]+\.(woff2|woff|ttf)$/i', $f)) continue;
    $p = $dir . '/' . $f;
    if (!is_file($p)) continue;
    $out[] = [
      'filename' => $f,
      'url' => '/uploads/fonts/' . $f,
      'size' => (int)filesize($p),
      'ext' => strtolower(pathinfo($f, PATHINFO_EXTENSION)),
    ];
  }
  usort($out, fn($a, $b) => strcmp($a['filename'], $b['filename']));
  return $out;
}

function fi_fonts_validate_magic(string $tmpPath, string $ext): bool {
  $fh = @fopen($tmpPath, 'rb');
  if (!$fh) return false;
  $head = (string)fread($fh, 4);
  fclose($fh);
  if (strlen($head) < 4) return false;
  if ($ext === 'woff2') return $head === 'wOF2';
  if ($ext === 'woff') return $head === 'wOFF';
  if ($ext === 'ttf') {
    return $head === "\x00\x01\x00\x00" || $head === 'true' || $head === 'OTTO';
  }
  return false;
}

function fi_fonts_upload(array $file, string $root = FASTILIE_ROOT): array {
  if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    return ['ok' => false, 'error' => 'upload_failed', 'message' => 'آپلود فایل فونت ناموفق بود.'];
  }
  $size = (int)($file['size'] ?? 0);
  if ($size <= 0 || $size > FASTILIE_MAX_FONT_BYTES) {
    return ['ok' => false, 'error' => 'invalid_size', 'message' => 'حجم فایل فونت باید کمتر از ۳ مگابایت باشد.'];
  }
  $orig = (string)($file['name'] ?? '');
  $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
  if (!in_array($ext, ['woff2', 'woff', 'ttf'], true)) {
    return ['ok' => false, 'error' => 'invalid_ext', 'message' => 'فقط فرمت‌های WOFF2، WOFF و TTF مجاز هستند.'];
  }
  $tmp = (string)($file['tmp_name'] ?? '');
  if (!is_file($tmp) || !fi_fonts_validate_magic($tmp, $ext)) {
    return ['ok' => false, 'error' => 'invalid_magic', 'message' => 'ساختار باینری فایل فونت معتبر نیست.'];
  }
  $base = preg_replace('/[^a-zA-Z0-9_-]+/', '-', pathinfo($orig, PATHINFO_FILENAME));
  $base = trim((string)$base, '-');
  if ($base === '') $base = 'custom-font';
  $filename = strtolower(substr($base, 0, 42)) . '-' . substr(bin2hex(random_bytes(3)), 0, 6) . '.' . $ext;

  $dir = fi_fonts_upload_dir($root);
  if (!is_dir($dir)) @mkdir($dir, 0755, true);
  if (!is_file($dir . '/.htaccess')) {
    @file_put_contents($dir . '/.htaccess', "Options -Indexes\n<FilesMatch \"\\.php$\">\n  Require all denied\n</FilesMatch>\n");
  }
  $dest = $dir . '/' . $filename;
  $moved = is_uploaded_file($tmp) ? @move_uploaded_file($tmp, $dest) : @rename($tmp, $dest);
  if (!$moved && !@copy($tmp, $dest)) {
    return ['ok' => false, 'error' => 'save_failed', 'message' => 'ذخیره فایل فونت روی سرور ممکن نشد.'];
  }
  return [
    'ok' => true,
    'filename' => $filename,
    'url' => '/uploads/fonts/' . $filename,
    'size' => (int)filesize($dest),
    'message' => 'فونت با موفقیت آپلود شد.',
  ];
}

function fi_fonts_delete(string $filename, string $root = FASTILIE_ROOT): array {
  $filename = basename(trim($filename));
  if ($filename === '' || !preg_match('/^[a-zA-Z0-9._-]+\.(woff2|woff|ttf)$/i', $filename)) {
    return ['ok' => false, 'error' => 'invalid_name', 'message' => 'نام فایل نامعتبر است.'];
  }
  $p = fi_fonts_upload_dir($root) . '/' . $filename;
  if (!is_file($p)) return ['ok' => false, 'error' => 'not_found', 'message' => 'فایل فونت پیدا نشد.'];
  @unlink($p);
  // Clean references if deleted font was active
  fi_fonts_save([], $root);
  return ['ok' => true, 'message' => 'فایل فونت حذف شد.'];
}

function fi_fonts_format_css(string $ext): string {
  return match (strtolower($ext)) {
    'woff2' => 'woff2',
    'woff' => 'woff',
    default => 'truetype',
  };
}

function fi_fonts_admin_css(string $root = FASTILIE_ROOT): string {
  $cfg = fi_fonts_read($root);
  if ($cfg['admin_mode'] === 'system') {
    return ':root{--fi-font-admin:Tahoma,system-ui,-apple-system,sans-serif;--fi-font:Tahoma,system-ui,-apple-system,sans-serif;}';
  }
  if ($cfg['admin_mode'] === 'custom' && $cfg['admin_custom_file'] !== '') {
    $fn = $cfg['admin_custom_file'];
    $fmt = fi_fonts_format_css(pathinfo($fn, PATHINFO_EXTENSION));
    $url = '/uploads/fonts/' . rawurlencode($fn);
    return "@font-face{font-family:'FastilieAdminCustom';src:url('{$url}') format('{$fmt}');font-weight:100 900;font-display:block;}"
      . ":root{--fi-font-admin:'FastilieAdminCustom','FastilieFA',Tahoma,sans-serif;--fi-font:'FastilieAdminCustom','FastilieFA',Tahoma,sans-serif;}";
  }
  return '';
}

function fi_fonts_public_payload(string $root = FASTILIE_ROOT): array {
  $cfg = fi_fonts_read($root);
  if ($cfg['site_mode'] === 'theme') {
    return ['mode' => 'theme'];
  }
  if ($cfg['site_mode'] === 'vazir') {
    return [
      'mode' => 'vazir',
      'scope' => $cfg['site_scope'],
      'body_url' => '/assets/fonts/fastilie-fa-regular.woff2',
      'bold_url' => '/assets/fonts/fastilie-fa-bold.woff2',
    ];
  }
  if ($cfg['site_mode'] === 'system') {
    return ['mode' => 'system', 'scope' => $cfg['site_scope']];
  }
  $out = ['mode' => 'custom', 'scope' => $cfg['site_scope']];
  if ($cfg['site_custom_body'] !== '') {
    $out['body_url'] = '/uploads/fonts/' . rawurlencode($cfg['site_custom_body']);
    $out['body_format'] = fi_fonts_format_css(pathinfo($cfg['site_custom_body'], PATHINFO_EXTENSION));
  }
  if ($cfg['site_custom_heading'] !== '') {
    $out['heading_url'] = '/uploads/fonts/' . rawurlencode($cfg['site_custom_heading']);
    $out['heading_format'] = fi_fonts_format_css(pathinfo($cfg['site_custom_heading'], PATHINFO_EXTENSION));
  }
  return $out;
}

if (!function_exists('fi_admin_accent_read')) {
  function fi_admin_accent_read(string $root = FASTILIE_ROOT): string {
    $cfg = fi_fonts_read($root);
    $acc = (string)($cfg['admin_accent'] ?? 'charcoal');
    if ($acc === 'violet') $acc = 'charcoal';
    return in_array($acc, ['charcoal', 'coral'], true) ? $acc : 'charcoal';
  }
}
