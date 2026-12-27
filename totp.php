<?php
declare(strict_types=1);

/**
 * Pure-PHP RFC 6238 TOTP (Time-based One-Time Password) 2FA, Anti-Replay,
 * Hashed Single-Use Recovery Codes & Owner Password Rotation for Fastilie.
 * Zero external libraries; compatible with Google Authenticator, Authy, 1Password, etc.
 */

const FI_TOTP_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
const FI_RECOVERY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

function fi_totp_base32_encode(string $bytes): string {
  if ($bytes === '') return '';
  $bits = '';
  $len = strlen($bytes);
  for ($i = 0; $i < $len; $i++) {
    $bits .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
  }
  $out = '';
  $bitLen = strlen($bits);
  for ($i = 0; $i < $bitLen; $i += 5) {
    $chunk = substr($bits, $i, 5);
    if (strlen($chunk) < 5) $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
    $out .= FI_TOTP_ALPHABET[bindec($chunk)];
  }
  return $out;
}

function fi_totp_base32_decode(string $b32): string {
  $clean = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $b32) ?: '');
  if ($clean === '') return '';
  $bits = '';
  $len = strlen($clean);
  for ($i = 0; $i < $len; $i++) {
    $pos = strpos(FI_TOTP_ALPHABET, $clean[$i]);
    if ($pos === false) continue;
    $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
  }
  $out = '';
  $bitLen = strlen($bits);
  for ($i = 0; $i + 8 <= $bitLen; $i += 8) {
    $out .= chr(bindec(substr($bits, $i, 8)));
  }
  return $out;
}

function fi_totp_generate_secret(int $bytes = 20): string {
  return fi_totp_base32_encode(random_bytes(max(10, min(64, $bytes))));
}

function fi_totp_generate_recovery_codes(int $count = 8): array {
  $count = max(4, min(16, $count));
  $alphaLen = strlen(FI_RECOVERY_ALPHABET);
  $codes = [];
  for ($i = 0; $i < $count; $i++) {
    $raw = '';
    for ($j = 0; $j < 8; $j++) $raw .= FI_RECOVERY_ALPHABET[random_int(0, $alphaLen - 1)];
    $codes[] = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
  }
  return $codes;
}

function fi_totp_code(string $secret, ?int $timestamp = null, int $period = 30, int $digits = 6): string {
  $key = fi_totp_base32_decode($secret);
  if ($key === '') return '';
  $counter = (int)floor(($timestamp ?? time()) / max(1, $period));
  $binCounter = pack('NN', ($counter >> 32) & 0xFFFFFFFF, $counter & 0xFFFFFFFF);
  $hmac = hash_hmac('sha1', $binCounter, $key, true);
  $offset = ord($hmac[strlen($hmac) - 1]) & 0x0F;
  $val = unpack('N', substr($hmac, $offset, 4))[1] & 0x7FFFFFFF;
  $d = max(6, min(8, $digits));
  return str_pad((string)($val % (10 ** $d)), $d, '0', STR_PAD_LEFT);
}

/** Returns matched 30s time-step integer on valid code, or null if invalid. */
function fi_totp_verify_step(string $secret, string $code, int $window = 1, ?int $timestamp = null): ?int {
  $clean = preg_replace('/\D+/', '', $code) ?: '';
  if (strlen($clean) !== 6) return null;
  $ts = $timestamp ?? time();
  $baseStep = (int)floor($ts / 30);
  $window = max(0, min(3, $window));
  for ($i = -$window; $i <= $window; $i++) {
    $expected = fi_totp_code($secret, ($baseStep + $i) * 30);
    if ($expected !== '' && hash_equals($expected, $clean)) {
      return $baseStep + $i;
    }
  }
  return null;
}

function fi_totp_verify(string $secret, string $code, int $window = 1, ?int $timestamp = null): bool {
  return fi_totp_verify_step($secret, $code, $window, $timestamp) !== null;
}

function fi_totp_uri(string $secret, string $account = 'owner', string $issuer = 'Fastilie'): string {
  $label = rawurlencode($issuer . ':' . $account);
  return 'otpauth://totp/' . $label
    . '?secret=' . rawurlencode(strtoupper(preg_replace('/[^A-Z2-7]/i', '', $secret) ?: ''))
    . '&issuer=' . rawurlencode($issuer)
    . '&algorithm=SHA1&digits=6&period=30';
}

function fi_owner_admin_write_atomic(string $path, array $data): bool {
  $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
  $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
  if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false) {
    @unlink($tmp);
    return false;
  }
  @chmod($tmp, 0600);
  if (!@rename($tmp, $path)) {
    @unlink($tmp);
    return false;
  }
  return true;
}

function fi_owner_totp_read(string $root = FASTILIE_ROOT): array {
  $path = rtrim($root, '/') . '/storage/admin.json';
  $data = is_file($path) ? json_decode((string)@file_get_contents($path), true) : null;
  if (!is_array($data)) return ['enabled' => false, 'secret' => '', 'enabled_at' => '', 'recovery_remaining' => 0];
  $secret = trim((string)($data['totp_secret'] ?? ''));
  $enabled = !empty($data['totp_enabled']) && $secret !== '';
  $hashes = is_array($data['totp_recovery_hashes'] ?? null) ? $data['totp_recovery_hashes'] : [];
  return [
    'enabled' => $enabled,
    'secret' => $enabled ? $secret : '',
    'enabled_at' => (string)($data['totp_enabled_at'] ?? ''),
    'recovery_remaining' => $enabled ? count($hashes) : 0,
  ];
}

function fi_owner_totp_enable(string $secret, string $code, string $root = FASTILIE_ROOT): array {
  $cleanSecret = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $secret) ?: '');
  if (strlen($cleanSecret) < 16) {
    return ['ok' => false, 'error' => 'invalid_secret', 'message' => 'کلید مخفی TOTP معتبر نیست.'];
  }
  $step = fi_totp_verify_step($cleanSecret, $code, 1);
  if ($step === null) {
    return ['ok' => false, 'error' => 'invalid_code', 'message' => 'کد ۶ رقمی واردشده صحیح نیست. ساعت دستگاه خود را بررسی و دوباره تلاش کنید.'];
  }
  return (array)fi_with_lock('owner_totp', static function () use ($cleanSecret, $step, $root): array {
    $path = rtrim($root, '/') . '/storage/admin.json';
    $data = is_file($path) ? json_decode((string)@file_get_contents($path), true) : null;
    if (!is_array($data)) return ['ok' => false, 'error' => 'admin_missing', 'message' => 'فایل تنظیمات مالک پیدا نشد.'];
    $recoveryCodes = fi_totp_generate_recovery_codes(8);
    $hashes = array_map(static fn($rc) => password_hash(strtoupper(str_replace('-', '', $rc)), PASSWORD_DEFAULT), $recoveryCodes);
    $data['totp_secret'] = $cleanSecret;
    $data['totp_enabled'] = true;
    $data['totp_enabled_at'] = gmdate('c');
    $data['totp_last_step'] = $step;
    $data['totp_recovery_hashes'] = $hashes;
    if (!fi_owner_admin_write_atomic($path, $data)) {
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره تنظیمات 2FA ناموفق بود.'];
    }
    if (function_exists('fi_audit_log')) fi_audit_log('owner_totp_enabled', 'owner', ['recovery_codes' => count($recoveryCodes)], $root);
    return [
      'ok' => true,
      'enabled' => true,
      'recovery_codes' => $recoveryCodes,
      'message' => 'ورود دومرحله‌ای (2FA) فعال شد. حتماً ۸ کد بازیابی زیر را در جای امن ذخیره کنید.',
    ];
  }, $root);
}

function fi_owner_totp_regenerate_recovery_codes(string $root = FASTILIE_ROOT): array {
  return (array)fi_with_lock('owner_totp', static function () use ($root): array {
    $path = rtrim($root, '/') . '/storage/admin.json';
    $data = is_file($path) ? json_decode((string)@file_get_contents($path), true) : null;
    if (!is_array($data) || empty($data['totp_enabled'])) {
      return ['ok' => false, 'error' => 'totp_not_enabled', 'message' => 'ورود دومرحله‌ای فعال نیست.'];
    }
    $recoveryCodes = fi_totp_generate_recovery_codes(8);
    $data['totp_recovery_hashes'] = array_map(static fn($rc) => password_hash(strtoupper(str_replace('-', '', $rc)), PASSWORD_DEFAULT), $recoveryCodes);
    if (!fi_owner_admin_write_atomic($path, $data)) {
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره کدهای بازیابی جدید ناموفق بود.'];
    }
    if (function_exists('fi_audit_log')) fi_audit_log('owner_totp_recovery_regenerated', 'owner', ['count' => count($recoveryCodes)], $root);
    return [
      'ok' => true,
      'recovery_codes' => $recoveryCodes,
      'message' => '۸ کد بازیابی جدید تولید شد و کدهای قبلی باطل گردیدند. حتماً ذخیره کنید.',
    ];
  }, $root);
}

function fi_owner_totp_verify_or_recover(string $input, string $root = FASTILIE_ROOT, ?int $timestamp = null): array {
  return (array)fi_with_lock('owner_totp', static function () use ($input, $root, $timestamp): array {
    $path = rtrim($root, '/') . '/storage/admin.json';
    $data = is_file($path) ? json_decode((string)@file_get_contents($path), true) : null;
    if (!is_array($data) || empty($data['totp_enabled']) || empty($data['totp_secret'])) {
      return ['ok' => true, 'method' => 'disabled'];
    }
    $step = fi_totp_verify_step((string)$data['totp_secret'], $input, 1, $timestamp);
    if ($step !== null) {
      $lastStep = (int)($data['totp_last_step'] ?? 0);
      if ($step <= $lastStep) {
        return ['ok' => false, 'error' => 'totp_replayed'];
      }
      $data['totp_last_step'] = $step;
      fi_owner_admin_write_atomic($path, $data);
      return ['ok' => true, 'method' => 'totp', 'step' => $step];
    }
    $norm = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $input) ?: '');
    if (strlen($norm) !== 8) return ['ok' => false];
    $hashes = is_array($data['totp_recovery_hashes'] ?? null) ? $data['totp_recovery_hashes'] : [];
    $matchedIdx = null;
    foreach ($hashes as $idx => $h) {
      if (is_string($h) && password_verify($norm, $h)) { $matchedIdx = $idx; break; }
    }
    if ($matchedIdx === null) return ['ok' => false];
    array_splice($hashes, $matchedIdx, 1);
    $data['totp_recovery_hashes'] = array_values($hashes);
    if (!fi_owner_admin_write_atomic($path, $data)) return ['ok' => false];
    if (function_exists('fi_audit_log')) fi_audit_log('owner_totp_recovery_used', 'owner', ['remaining' => count($hashes)], $root);
    return ['ok' => true, 'method' => 'recovery', 'remaining' => count($hashes)];
  }, $root);
}

function fi_owner_totp_disable(string $root = FASTILIE_ROOT): array {
  return (array)fi_with_lock('owner_totp', static function () use ($root): array {
    $path = rtrim($root, '/') . '/storage/admin.json';
    $data = is_file($path) ? json_decode((string)@file_get_contents($path), true) : null;
    if (!is_array($data)) return ['ok' => false, 'error' => 'admin_missing', 'message' => 'فایل تنظیمات مالک پیدا نشد.'];
    unset($data['totp_secret'], $data['totp_recovery_hashes'], $data['totp_last_step']);
    $data['totp_enabled'] = false;
    $data['totp_disabled_at'] = gmdate('c');
    if (!fi_owner_admin_write_atomic($path, $data)) {
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره تنظیمات 2FA ناموفق بود.'];
    }
    if (function_exists('fi_audit_log')) fi_audit_log('owner_totp_disabled', 'owner', [], $root);
    return ['ok' => true, 'enabled' => false, 'message' => 'ورود دومرحله‌ای (2FA) غیرفعال شد.'];
  }, $root);
}

function fi_owner_change_password(string $currentPassword, string $newPassword, string $root = FASTILIE_ROOT): array {
  if (strlen($newPassword) < 8 || !preg_match('/[A-Z]/', $newPassword) || !preg_match('/[a-z]/', $newPassword) || !preg_match('/[0-9]/', $newPassword) || !preg_match('/[^A-Za-z0-9]/', $newPassword)) {
    return ['ok' => false, 'error' => 'weak_password', 'message' => 'رمز جدید باید حداقل ۸ کاراکتر و شامل حروف بزرگ و کوچک، عدد و نماد باشد.'];
  }
  return (array)fi_with_lock('owner_totp', static function () use ($currentPassword, $newPassword, $root): array {
    $path = rtrim($root, '/') . '/storage/admin.json';
    $data = is_file($path) ? json_decode((string)@file_get_contents($path), true) : null;
    $hash = is_array($data) ? (string)($data['password_hash'] ?? '') : '';
    if ($hash === '' || !password_verify($currentPassword, $hash)) {
      return ['ok' => false, 'error' => 'invalid_current_password', 'message' => 'رمز عبور فعلی صحیح نیست.'];
    }
    $data['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
    $data['password_updated_at'] = gmdate('c');
    if (!fi_owner_admin_write_atomic($path, $data)) {
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره رمز جدید ناموفق بود.'];
    }
    if (function_exists('fi_audit_log')) fi_audit_log('owner_password_changed', 'owner', [], $root);
    return ['ok' => true, 'message' => 'رمز عبور مالک با موفقیت تغییر یافت.'];
  }, $root);
}

/* ==================== PER-ADMIN RBAC 2FA (ALL ROLES) ==================== */

function fi_admin_totp_store_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/admin-totp.json';
}

function fi_admin_totp_read_all(string $root = FASTILIE_ROOT): array {
  $p = fi_admin_totp_store_path($root);
  $d = is_file($p) ? json_decode((string)@file_get_contents($p), true) : null;
  return is_array($d) ? $d : [];
}

function fi_admin_totp_read(string $username, string $root = FASTILIE_ROOT): array {
  $u = strtolower(trim($username));
  if ($u === '' || $u === 'owner') return fi_owner_totp_read($root);
  $all = fi_admin_totp_read_all($root);
  $rec = is_array($all[$u] ?? null) ? $all[$u] : [];
  $secret = trim((string)($rec['totp_secret'] ?? ''));
  $enabled = !empty($rec['totp_enabled']) && $secret !== '';
  $hashes = is_array($rec['totp_recovery_hashes'] ?? null) ? $rec['totp_recovery_hashes'] : [];
  return [
    'enabled' => $enabled,
    'secret' => $enabled ? $secret : '',
    'enabled_at' => (string)($rec['totp_enabled_at'] ?? ''),
    'recovery_remaining' => $enabled ? count($hashes) : 0,
  ];
}

function fi_admin_totp_any_enabled(string $root = FASTILIE_ROOT): bool {
  if (!empty(fi_owner_totp_read($root)['enabled'])) return true;
  foreach (fi_admin_totp_read_all($root) as $rec) {
    if (is_array($rec) && !empty($rec['totp_enabled']) && !empty($rec['totp_secret'])) return true;
  }
  return false;
}

function fi_admin_totp_enable(string $username, string $secret, string $code, string $root = FASTILIE_ROOT): array {
  $u = strtolower(trim($username));
  if ($u === '' || $u === 'owner') return fi_owner_totp_enable($secret, $code, $root);
  if (function_exists('fi_rbac_find_by_username') && fi_rbac_find_by_username($u, $root) === null) {
    return ['ok' => false, 'error' => 'admin_not_found', 'message' => 'حساب مدیر پیدا نشد.'];
  }
  $cleanSecret = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $secret) ?: '');
  if (strlen($cleanSecret) < 16) return ['ok' => false, 'error' => 'invalid_secret', 'message' => 'کلید مخفی TOTP معتبر نیست.'];
  $step = fi_totp_verify_step($cleanSecret, $code, 1);
  if ($step === null) return ['ok' => false, 'error' => 'invalid_code', 'message' => 'کد ۶ رقمی واردشده صحیح نیست.'];
  return (array)fi_with_lock('rbac_totp_' . $u, static function () use ($u, $cleanSecret, $step, $root): array {
    $all = fi_admin_totp_read_all($root);
    $recoveryCodes = fi_totp_generate_recovery_codes(8);
    $all[$u] = [
      'totp_secret' => $cleanSecret,
      'totp_enabled' => true,
      'totp_enabled_at' => gmdate('c'),
      'totp_last_step' => $step,
      'totp_recovery_hashes' => array_map(static fn($rc) => password_hash(strtoupper(str_replace('-', '', $rc)), PASSWORD_DEFAULT), $recoveryCodes),
    ];
    if (!fi_owner_admin_write_atomic(fi_admin_totp_store_path($root), $all)) {
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره تنظیمات 2FA ناموفق بود.'];
    }
    if (function_exists('fi_audit_log')) fi_audit_log('admin_totp_enabled', $u, ['recovery_codes' => count($recoveryCodes)], $root);
    return ['ok' => true, 'enabled' => true, 'recovery_codes' => $recoveryCodes, 'message' => 'ورود دومرحله‌ای (2FA) برای حساب شما فعال شد.'];
  }, $root);
}

function fi_admin_totp_regenerate_recovery_codes(string $username, string $root = FASTILIE_ROOT): array {
  $u = strtolower(trim($username));
  if ($u === '' || $u === 'owner') return fi_owner_totp_regenerate_recovery_codes($root);
  return (array)fi_with_lock('rbac_totp_' . $u, static function () use ($u, $root): array {
    $all = fi_admin_totp_read_all($root);
    if (!is_array($all[$u] ?? null) || empty($all[$u]['totp_enabled'])) {
      return ['ok' => false, 'error' => 'totp_not_enabled', 'message' => 'ورود دومرحله‌ای فعال نیست.'];
    }
    $recoveryCodes = fi_totp_generate_recovery_codes(8);
    $all[$u]['totp_recovery_hashes'] = array_map(static fn($rc) => password_hash(strtoupper(str_replace('-', '', $rc)), PASSWORD_DEFAULT), $recoveryCodes);
    if (!fi_owner_admin_write_atomic(fi_admin_totp_store_path($root), $all)) {
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره کدهای بازیابی ناموفق بود.'];
    }
    if (function_exists('fi_audit_log')) fi_audit_log('admin_totp_recovery_regenerated', $u, ['count' => count($recoveryCodes)], $root);
    return ['ok' => true, 'recovery_codes' => $recoveryCodes, 'message' => '۸ کد بازیابی جدید تولید شد.'];
  }, $root);
}

function fi_admin_totp_verify_or_recover(string $username, string $input, string $root = FASTILIE_ROOT, ?int $timestamp = null): array {
  $u = strtolower(trim($username));
  if ($u === '' || $u === 'owner') return fi_owner_totp_verify_or_recover($input, $root, $timestamp);
  return (array)fi_with_lock('rbac_totp_' . $u, static function () use ($u, $input, $root, $timestamp): array {
    $all = fi_admin_totp_read_all($root);
    $rec = is_array($all[$u] ?? null) ? $all[$u] : null;
    if ($rec === null || empty($rec['totp_enabled']) || empty($rec['totp_secret'])) {
      return ['ok' => true, 'method' => 'disabled'];
    }
    $step = fi_totp_verify_step((string)$rec['totp_secret'], $input, 1, $timestamp);
    if ($step !== null) {
      $lastStep = (int)($rec['totp_last_step'] ?? 0);
      if ($step <= $lastStep) return ['ok' => false, 'error' => 'totp_replayed'];
      $all[$u]['totp_last_step'] = $step;
      fi_owner_admin_write_atomic(fi_admin_totp_store_path($root), $all);
      return ['ok' => true, 'method' => 'totp', 'step' => $step];
    }
    $norm = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $input) ?: '');
    if (strlen($norm) !== 8) return ['ok' => false];
    $hashes = is_array($rec['totp_recovery_hashes'] ?? null) ? $rec['totp_recovery_hashes'] : [];
    $matchedIdx = null;
    foreach ($hashes as $idx => $h) {
      if (is_string($h) && password_verify($norm, $h)) { $matchedIdx = $idx; break; }
    }
    if ($matchedIdx === null) return ['ok' => false];
    array_splice($hashes, $matchedIdx, 1);
    $all[$u]['totp_recovery_hashes'] = array_values($hashes);
    if (!fi_owner_admin_write_atomic(fi_admin_totp_store_path($root), $all)) return ['ok' => false];
    if (function_exists('fi_audit_log')) fi_audit_log('admin_totp_recovery_used', $u, ['remaining' => count($hashes)], $root);
    return ['ok' => true, 'method' => 'recovery', 'remaining' => count($hashes)];
  }, $root);
}

function fi_admin_totp_disable(string $username, string $root = FASTILIE_ROOT): array {
  $u = strtolower(trim($username));
  if ($u === '' || $u === 'owner') return fi_owner_totp_disable($root);
  return (array)fi_with_lock('rbac_totp_' . $u, static function () use ($u, $root): array {
    $all = fi_admin_totp_read_all($root);
    unset($all[$u]);
    if (!fi_owner_admin_write_atomic(fi_admin_totp_store_path($root), $all)) {
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'غیرفعال‌سازی 2FA ناموفق بود.'];
    }
    if (function_exists('fi_audit_log')) fi_audit_log('admin_totp_disabled', $u, [], $root);
    return ['ok' => true, 'enabled' => false, 'message' => 'ورود دومرحله‌ای (2FA) غیرفعال شد.'];
  }, $root);
}
