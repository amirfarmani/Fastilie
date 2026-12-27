<?php
declare(strict_types=1);

const FASTILIE_FORMS_MAX_FIELDS = 40;
const FASTILIE_FORMS_MAX_FIELD_LEN = 2000;
const FASTILIE_FORMS_MAX_PAYLOAD_BYTES = 32768;
const FASTILIE_FORMS_MAX_ENTRIES = 2000;
const FASTILIE_FORMS_AUTH_RESERVED = ['register', 'login', 'profile', 'password', 'forgot', 'reset'];
require_once __DIR__ . '/forms-db.php';

function fi_forms_dir(string $root = FASTILIE_ROOT): string {
  $dir = rtrim($root, '/') . '/storage/modules/forms';
  if (!is_dir($dir)) {
    @mkdir($dir, 0750, true);
  }
  return $dir;
}

function fi_forms_entries_dir(string $root = FASTILIE_ROOT): string {
  $dir = fi_forms_dir($root) . '/entries';
  if (!is_dir($dir)) {
    @mkdir($dir, 0750, true);
  }
  return $dir;
}

function fi_forms_atomic_write(string $path, array $data): bool {
  $dir = dirname($path);
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
    return false;
  }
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

function fi_forms_normalize_slug(string $raw): ?string {
  $slug = strtolower(trim($raw));
  $slug = preg_replace('/[^a-z0-9_-]+/', '-', $slug) ?? '';
  $slug = trim($slug, '-_');
  if ($slug === '' || strlen($slug) > 48 || !preg_match('/^[a-z0-9][a-z0-9_-]{0,47}$/', $slug)) {
    return null;
  }
  if (in_array($slug, FASTILIE_FORMS_AUTH_RESERVED, true)) {
    return null;
  }
  return $slug;
}

function fi_forms_settings_read(string $root = FASTILIE_ROOT): array {
  $path = fi_forms_dir($root) . '/settings.json';
  $d = json_decode((string)@file_get_contents($path), true);
  $defaults = [
    'enabled' => true,
    'notify_email' => '',
    'success_message' => 'پیام شما با موفقیت ثبت شد. سپاسگزاریم!',
  ];
  if (!is_array($d)) {
    return $defaults;
  }
  return [
    'enabled' => (bool)($d['enabled'] ?? true),
    'notify_email' => trim((string)($d['notify_email'] ?? '')),
    'success_message' => trim((string)($d['success_message'] ?? $defaults['success_message'])) ?: $defaults['success_message'],
  ];
}

function fi_forms_settings_save(array $input, string $root = FASTILIE_ROOT): array {
  $notifyEmail = trim((string)($input['notify_email'] ?? ''));
  if ($notifyEmail !== '' && (!filter_var($notifyEmail, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $notifyEmail))) {
    return ['ok' => false, 'error' => 'invalid_email', 'message' => 'نشانی ایمیل اعلان نامعتبر است.'];
  }
  $msg = trim((string)($input['success_message'] ?? ''));
  if ($msg === '') {
    $msg = 'پیام شما با موفقیت ثبت شد. سپاسگزاریم!';
  }
  $settings = [
    'enabled' => array_key_exists('enabled', $input) ? (bool)$input['enabled'] : true,
    'notify_email' => $notifyEmail,
    'success_message' => mb_substr($msg, 0, 240),
  ];
  $ok = fi_with_lock('forms_settings', static fn() => fi_forms_atomic_write(fi_forms_dir($root) . '/settings.json', $settings), $root);
  if (!$ok) {
    return ['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره تنظیمات فرم‌ها ناموفق بود.'];
  }
  return ['ok' => true, 'settings' => $settings, 'message' => 'تنظیمات فرم‌ها ذخیره شد.'];
}

function fi_forms_rate_check(string $slug, string $ip, int $limit = 10, int $windowSec = 600, string $root = FASTILIE_ROOT): bool {
  return (bool)fi_with_lock('forms_rate', static function () use ($slug, $ip, $limit, $windowSec, $root): bool {
    $path = fi_forms_dir($root) . '/rate.json';
    $data = json_decode((string)@file_get_contents($path), true);
    if (!is_array($data)) {
      $data = [];
    }
    $now = time();
    // Prune stale buckets
    foreach ($data as $k => $bucket) {
      if (!is_array($bucket)) {
        unset($data[$k]);
        continue;
      }
      $fresh = array_values(array_filter($bucket, static fn($ts) => is_int($ts) && ($now - $ts) < $windowSec));
      if (!$fresh) {
        unset($data[$k]);
      } else {
        $data[$k] = $fresh;
      }
    }
    $key = hash('sha256', $slug . '|' . $ip);
    $hits = $data[$key] ?? [];
    if (count($hits) >= $limit) {
      fi_forms_atomic_write($path, $data);
      return false;
    }
    $hits[] = $now;
    $data[$key] = $hits;
    fi_forms_atomic_write($path, $data);
    return true;
  }, $root);
}

function fi_forms_entries_path(string $slug, string $root = FASTILIE_ROOT): string {
  return fi_forms_entries_dir($root) . '/' . $slug . '.json';
}

function fi_forms_read_entries(string $slug, string $root = FASTILIE_ROOT): array {
  $norm = fi_forms_normalize_slug($slug);
  if ($norm === null) return [];
  if (($rows = fi_forms_sql_read_entries($norm, $root)) !== null) return $rows;
  $d = json_decode((string)@file_get_contents(fi_forms_entries_path($norm, $root)), true);
  return is_array($d) ? $d : [];
}

function fi_forms_list(string $root = FASTILIE_ROOT): array {
  if (($rows = fi_forms_sql_list($root)) !== null) return $rows;
  $dir = fi_forms_entries_dir($root);
  $out = [];
  foreach (glob($dir . '/*.json') ?: [] as $file) {
    $slug = basename($file, '.json');
    if (fi_forms_normalize_slug($slug) === null) {
      continue;
    }
    $entries = json_decode((string)@file_get_contents($file), true);
    if (!is_array($entries)) {
      $entries = [];
    }
    $unread = 0;
    $lastAt = '';
    foreach ($entries as $e) {
      if (empty($e['read'])) {
        $unread++;
      }
      $ts = (string)($e['created_at'] ?? '');
      if ($ts > $lastAt) {
        $lastAt = $ts;
      }
    }
    $out[] = [
      'slug' => $slug,
      'total' => count($entries),
      'unread' => $unread,
      'last_at' => $lastAt,
    ];
  }
  usort($out, static fn($a, $b) => strcmp((string)$b['last_at'], (string)$a['last_at']));
  return $out;
}

function fi_forms_submit(string $rawSlug, array $rawFields, array $meta = [], string $root = FASTILIE_ROOT): array {
  $settings = fi_forms_settings_read($root);
  if (empty($settings['enabled'])) {
    return ['ok' => false, 'error' => 'forms_disabled', 'message' => 'دریافت فرم‌ها در حال حاضر غیرفعال است.'];
  }

  $slug = fi_forms_normalize_slug($rawSlug);
  if ($slug === null) {
    return ['ok' => false, 'error' => 'invalid_form', 'message' => 'شناسه فرم نامعتبر است.'];
  }

  // Honeypot anti-spam trap: silently succeed without saving
  $hp = trim((string)($rawFields['_fi_hp'] ?? $meta['honeypot'] ?? ''));
  if ($hp !== '') {
    return [
      'ok' => true,
      'ignored' => true,
      'message' => $settings['success_message'],
    ];
  }

  $ip = (string)($meta['ip'] ?? fi_client_ip($root));
  if (!fi_forms_rate_check($slug, $ip, 10, 600, $root)) {
    return ['ok' => false, 'error' => 'rate_limited', 'message' => 'تعداد ارسال‌های شما بیش از حد مجاز است. لطفاً چند دقیقه دیگر تلاش کنید.'];
  }

  // Sanitize fields
  $clean = [];
  $totalBytes = 0;
  foreach ($rawFields as $k => $v) {
    $key = trim((string)$k);
    if ($key === '' || str_starts_with($key, '_fi_') || $key === 'action' || $key === 'form') {
      continue;
    }
    $key = preg_replace('/[^\p{L}\p{N}_ .-]/u', '', $key) ?? '';
    $key = mb_substr(trim($key), 0, 64);
    if ($key === '') {
      continue;
    }
    if (count($clean) >= FASTILIE_FORMS_MAX_FIELDS) {
      break;
    }
    if (is_array($v)) {
      $v = implode(', ', array_map(static fn($x) => is_scalar($x) ? (string)$x : '', $v));
    } elseif (!is_scalar($v)) {
      continue;
    }
    $val = trim((string)$v);
    $val = str_replace("\0", '', $val);
    if (mb_strlen($val) > FASTILIE_FORMS_MAX_FIELD_LEN) {
      $val = mb_substr($val, 0, FASTILIE_FORMS_MAX_FIELD_LEN);
    }
    $totalBytes += strlen($key) + strlen($val);
    if ($totalBytes > FASTILIE_FORMS_MAX_PAYLOAD_BYTES) {
      return ['ok' => false, 'error' => 'payload_too_large', 'message' => 'حجم داده‌های فرم بیش از حد مجاز است.'];
    }
    $clean[$key] = $val;
  }

  if (!$clean) {
    return ['ok' => false, 'error' => 'empty_form', 'message' => 'هیچ فیلد معتبری در فرم ارسال نشده است.'];
  }

  $pageUrl = trim((string)($meta['page'] ?? ($rawFields['_fi_page'] ?? '/')));
  if ($pageUrl === '' || !preg_match('#^/[^\r\n<>"\']{0,200}$#', $pageUrl)) {
    $pageUrl = '/';
  }

  $entry = [
    'id' => 'frm_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(4)),
    'form' => $slug,
    'fields' => $clean,
    'page' => $pageUrl,
    'ip_hash' => substr(hash('sha256', $ip), 0, 12),
    'read' => false,
    'created_at' => gmdate('c'),
  ];

  if (fi_forms_sql_pdo($root) !== null) {
    $saved = fi_forms_sql_insert($entry, $root);
  } else {
    $saved = (bool)fi_with_lock('forms_' . $slug, static function () use ($slug, $entry, $root): bool {
      $path = fi_forms_entries_path($slug, $root);
      $list = json_decode((string)@file_get_contents($path), true);
      if (!is_array($list)) $list = [];
      array_unshift($list, $entry);
      if (count($list) > FASTILIE_FORMS_MAX_ENTRIES) $list = array_slice($list, 0, FASTILIE_FORMS_MAX_ENTRIES);
      return fi_forms_atomic_write($path, $list);
    }, $root);
  }

  if (!$saved) {
    return ['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره پیام با خطا مواجه شد.'];
  }

  // Optional admin notification via Users module email sender if configured
  $notifyEmail = (string)($settings['notify_email'] ?? '');
  if ($notifyEmail !== '' && (!function_exists('fi_module_enabled') || fi_module_enabled('users', $root)) && is_file(rtrim($root, '/') . '/modules/users/users-core.php')) {
    require_once rtrim($root, '/') . '/modules/users/users-core.php';
    if (function_exists('fi_users_settings_read') && function_exists('fi_users_send_email')) {
      $uSettings = fi_users_settings_read($root);
      $uChannels = fi_users_recovery_channels($uSettings);
      if (!empty($uChannels['email'])) {
        $lines = ["فرم جدید دریافت شد: {$slug}", "صفحه: {$pageUrl}", "زمان: {$entry['created_at']}", ""];
        foreach ($clean as $fk => $fv) {
          $lines[] = "{$fk}: {$fv}";
        }
        @fi_users_send_email($uSettings, $notifyEmail, "پیام جدید از فرم {$slug}", implode("\n", $lines));
      }
    }
  }

  return [
    'ok' => true,
    'id' => $entry['id'],
    'message' => $settings['success_message'],
  ];
}

function fi_forms_set_read(string $rawSlug, string $entryId, bool $read, string $root = FASTILIE_ROOT): array {
  $slug = fi_forms_normalize_slug($rawSlug);
  if ($slug === null || !preg_match('/^frm_[a-zA-Z0-9_]{8,40}$/', $entryId)) {
    return ['ok' => false, 'error' => 'invalid_request', 'message' => 'شناسه فرم یا پیام نامعتبر است.'];
  }
  if (($sqlRes = fi_forms_sql_set_read($slug, $entryId, $read, $root)) !== null) return $sqlRes;
  return (array)fi_with_lock('forms_' . $slug, static function () use ($slug, $entryId, $read, $root): array {
    $path = fi_forms_entries_path($slug, $root);
    $list = json_decode((string)@file_get_contents($path), true);
    if (!is_array($list)) {
      return ['ok' => false, 'error' => 'not_found', 'message' => 'فرم پیدا نشد.'];
    }
    $found = false;
    foreach ($list as &$item) {
      if (($item['id'] ?? '') === $entryId) {
        $item['read'] = $read;
        $found = true;
        break;
      }
    }
    unset($item);
    if (!$found) {
      return ['ok' => false, 'error' => 'not_found', 'message' => 'پیام پیدا نشد.'];
    }
    if (!fi_forms_atomic_write($path, $list)) {
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'به‌روزرسانی پیام ناموفق بود.'];
    }
    return ['ok' => true];
  }, $root);
}

function fi_forms_delete_entry(string $rawSlug, string $entryId, string $root = FASTILIE_ROOT): array {
  $slug = fi_forms_normalize_slug($rawSlug);
  if ($slug === null || !preg_match('/^frm_[a-zA-Z0-9_]{8,40}$/', $entryId)) {
    return ['ok' => false, 'error' => 'invalid_request', 'message' => 'شناسه فرم یا پیام نامعتبر است.'];
  }
  if (($sqlRes = fi_forms_sql_delete_entry($slug, $entryId, $root)) !== null) return $sqlRes;
  return (array)fi_with_lock('forms_' . $slug, static function () use ($slug, $entryId, $root): array {
    $path = fi_forms_entries_path($slug, $root);
    $list = json_decode((string)@file_get_contents($path), true);
    if (!is_array($list)) {
      return ['ok' => false, 'error' => 'not_found', 'message' => 'فرم پیدا نشد.'];
    }
    $next = array_values(array_filter($list, static fn($i) => ($i['id'] ?? '') !== $entryId));
    if (count($next) === count($list)) {
      return ['ok' => false, 'error' => 'not_found', 'message' => 'پیام پیدا نشد.'];
    }
    if (!fi_forms_atomic_write($path, $next)) {
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'حذف پیام ناموفق بود.'];
    }
    return ['ok' => true];
  }, $root);
}

function fi_forms_delete_form(string $rawSlug, string $root = FASTILIE_ROOT): array {
  $slug = fi_forms_normalize_slug($rawSlug);
  if ($slug === null) {
    return ['ok' => false, 'error' => 'invalid_form', 'message' => 'شناسه فرم نامعتبر است.'];
  }
  if (($sqlRes = fi_forms_sql_delete_form($slug, $root)) !== null) return $sqlRes;
  return (array)fi_with_lock('forms_' . $slug, static function () use ($slug, $root): array {
    $path = fi_forms_entries_path($slug, $root);
    if (is_file($path)) {
      @unlink($path);
    }
    return ['ok' => true];
  }, $root);
}

/** Escape a CSV cell value safely against Excel/Sheets formula injection. */
function fi_forms_csv_safe(string $v): string {
  $trimmed = ltrim($v, " \t\r\n");
  if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
    return "'" . $v;
  }
  return $v;
}

function fi_forms_export_csv_string(string $rawSlug, string $root = FASTILIE_ROOT): ?string {
  $slug = fi_forms_normalize_slug($rawSlug);
  if ($slug === null) {
    return null;
  }
  $entries = fi_forms_read_entries($slug, $root);
  $fieldKeys = [];
  foreach ($entries as $e) {
    foreach (array_keys((array)($e['fields'] ?? [])) as $k) {
      $fieldKeys[$k] = true;
    }
  }
  $cols = array_merge(['id', 'created_at', 'page', 'read'], array_keys($fieldKeys));

  $fp = fopen('php://temp', 'r+');
  if ($fp === false) {
    return null;
  }
  // UTF-8 BOM so Persian opens cleanly in Excel
  fwrite($fp, "\xEF\xBB\xBF");
  fputcsv($fp, $cols);
  foreach ($entries as $e) {
    $row = [
      fi_forms_csv_safe((string)($e['id'] ?? '')),
      fi_forms_csv_safe((string)($e['created_at'] ?? '')),
      fi_forms_csv_safe((string)($e['page'] ?? '')),
      !empty($e['read']) ? 'read' : 'unread',
    ];
    $fields = (array)($e['fields'] ?? []);
    foreach (array_keys($fieldKeys) as $k) {
      $row[] = fi_forms_csv_safe((string)($fields[$k] ?? ''));
    }
    fputcsv($fp, $row);
  }
  rewind($fp);
  $csv = stream_get_contents($fp);
  fclose($fp);
  return is_string($csv) ? $csv : null;
}
