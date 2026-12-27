<?php
declare(strict_types=1);

/**
 * Lightweight 5-minute Re-Authentication Gate for Sensitive Admin Operations.
 * Includes per-user/IP brute-force rate limiting and TOTP anti-replay protection
 * (reading owner TOTP from admin.json and sub-admin TOTP from admin-totp.json).
 */

if (!defined('FASTILIE_SESSION_TTL')) {
  define('FASTILIE_SESSION_TTL', 604800); // 7 days
}
if (!defined('FASTILIE_REAUTH_TTL')) {
  define('FASTILIE_REAUTH_TTL', 1800); // 30 minutes
}

function fi_session_save_dir(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/sessions';
}

function fi_session_start_configured(string $root = FASTILIE_ROOT): void {
  if (session_status() === PHP_SESSION_ACTIVE || headers_sent()) return;
  $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
  $sessDir = fi_session_save_dir($root);
  if (!is_dir($sessDir)) {
    @mkdir($sessDir, 0700, true);
    if (PHP_OS_FAMILY !== 'Windows') @chmod($sessDir, 0700);
  }
  if (is_dir($sessDir) && (is_writable($sessDir) || (@touch($sessDir . '/.wtest') && @unlink($sessDir . '/.wtest')))) {
    @session_save_path($sessDir);
  }
  @ini_set('session.gc_maxlifetime', (string)FASTILIE_SESSION_TTL);
  @ini_set('session.gc_probability', '1');
  @ini_set('session.gc_divisor', '100');
  @ini_set('session.use_strict_mode', '1');
  session_name('fastilie_admin');
  $cookieOpts = [
    'lifetime' => FASTILIE_SESSION_TTL,
    'path' => '/',
    'secure' => $secure,
    'httponly' => true,
    'samesite' => 'Lax',
  ];
  session_set_cookie_params($cookieOpts);
  session_start();
  if ((!empty($_SESSION['fi_admin']) || !empty($_SESSION['fi_user_id'])) && PHP_SAPI !== 'cli' && !headers_sent()) {
    $now = time();
    $lastRef = (int)($_SESSION['fi_cookie_refreshed_at'] ?? 0);
    if (($now - $lastRef) >= 3600) {
      $_SESSION['fi_cookie_refreshed_at'] = $now;
      @setcookie(session_name(), session_id(), [
        'expires' => $now + FASTILIE_SESSION_TTL,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
      ]);
    }
  }
}

function fi_reauth_is_fresh(int $maxAgeSeconds = FASTILIE_REAUTH_TTL): bool {
  if (function_exists('fi_start_session')) fi_start_session();
  $ts = (int)($_SESSION['fi_reauth_at'] ?? 0);
  if ($ts <= 0) return false;
  return (time() - $ts) <= $maxAgeSeconds;
}

function fi_reauth_grant(): void {
  if (function_exists('fi_start_session')) fi_start_session();
  $_SESSION['fi_reauth_at'] = time();
}

function fi_reauth_rl_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/reauth-ratelimit.json';
}

function fi_reauth_rl_allowed(string $bucket, int $maxFailures = 5, int $windowSeconds = 300, string $root = FASTILIE_ROOT): bool {
  $path = fi_reauth_rl_path($root);
  if (!is_file($path)) return true;
  $now = time();
  $cutoff = $now - max(1, $windowSeconds);
  $all = json_decode((string)@file_get_contents($path), true);
  if (!is_array($all)) return true;
  $hits = array_values(array_filter(is_array($all[$bucket] ?? null) ? $all[$bucket] : [], static fn($t) => is_int($t) && $t >= $cutoff));
  return count($hits) < max(1, $maxFailures);
}

function fi_reauth_rl_record(string $bucket, bool $success, int $windowSeconds = 300, string $root = FASTILIE_ROOT): void {
  $fn = static function () use ($bucket, $success, $windowSeconds, $root): void {
    $path = fi_reauth_rl_path($root);
    $dir = dirname($path);
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $all = is_file($path) ? json_decode((string)@file_get_contents($path), true) : [];
    if (!is_array($all)) $all = [];
    $now = time();
    $cutoff = $now - max(1, $windowSeconds);
    foreach ($all as $k => $list) {
      $clean = array_values(array_filter(is_array($list) ? $list : [], static fn($t) => is_int($t) && $t >= $cutoff));
      if ($clean) $all[$k] = $clean; else unset($all[$k]);
    }
    if ($success) {
      unset($all[$bucket]);
    } else {
      $all[$bucket][] = $now;
    }
    $tmp = $path . '.tmp.' . bin2hex(random_bytes(3));
    if (@file_put_contents($tmp, json_encode($all, JSON_UNESCAPED_UNICODE), LOCK_EX) !== false) {
      @chmod($tmp, 0600);
      @rename($tmp, $path);
    }
  };
  if (function_exists('fi_with_lock')) {
    fi_with_lock('reauth_rl', $fn, $root);
  } else {
    $fn();
  }
}

function fi_reauth_verify_and_grant(string $password = '', string $totpCode = '', string $root = FASTILIE_ROOT, ?int $timestamp = null): array {
  if (function_exists('fi_start_session')) fi_start_session();
  if (($_SESSION['fi_admin'] ?? false) !== true) {
    return ['ok' => false, 'error' => 'unauthorized', 'message' => 'ابتدا وارد پنل مدیریت شوید.'];
  }
  $username = (string)($_SESSION['fi_admin_username'] ?? 'owner');
  $role = (string)($_SESSION['fi_admin_role'] ?? 'editor');
  $ip = function_exists('fi_client_ip') ? fi_client_ip($root) : (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
  $rlBucket = strtolower($username) . '|' . $ip;

  if (!fi_reauth_rl_allowed($rlBucket, 5, 300, $root)) {
    return ['ok' => false, 'error' => 'rate_limited', 'message' => 'تعداد تلاش‌های ناموفق بیش از حد مجاز است. لطفاً ۵ دقیقه دیگر مجدداً تلاش کنید.'];
  }

  $verified = false;
  $isOwner = ($role === 'owner' || $username === 'owner');

  // 1. Check password if provided
  if ($password !== '') {
    if ($isOwner) {
      $adm = json_decode((string)@file_get_contents(rtrim($root, '/') . '/storage/admin.json'), true);
      $hash = (string)($adm['hash'] ?? $adm['password_hash'] ?? '');
      if ($hash !== '' && password_verify($password, $hash)) $verified = true;
    } elseif (function_exists('fi_rbac_find_by_username')) {
      $rec = fi_rbac_find_by_username($username, $root);
      $hash = (string)($rec['password_hash'] ?? $rec['hash'] ?? '');
      if ($hash !== '' && password_verify($password, $hash)) $verified = true;
    }
  }

  // 2. Check TOTP code with full anti-replay protection (owner -> admin.json, sub-admin -> admin-totp.json)
  if (!$verified && trim($totpCode) !== '') {
    $code = trim($totpCode);
    if ($isOwner && function_exists('fi_owner_totp_verify_or_recover')) {
      $tres = fi_owner_totp_verify_or_recover($code, $root, $timestamp);
      if (!empty($tres['ok']) && in_array((string)($tres['method'] ?? ''), ['totp', 'recovery'], true)) $verified = true;
    } elseif (!$isOwner && function_exists('fi_admin_totp_verify_or_recover')) {
      $tres = fi_admin_totp_verify_or_recover($username, $code, $root, $timestamp);
      if (!empty($tres['ok']) && in_array((string)($tres['method'] ?? ''), ['totp', 'recovery'], true)) $verified = true;
    }
  }

  fi_reauth_rl_record($rlBucket, $verified, 300, $root);

  if (!$verified) {
    return ['ok' => false, 'error' => 'reauth_failed', 'message' => 'رمز عبور یا کد تأیید دو مرحله‌ای نادرست است.'];
  }

  fi_reauth_grant();
  return ['ok' => true, 'expires_in' => FASTILIE_REAUTH_TTL, 'message' => 'هویت شما با موفقیت تأیید شد.'];
}

function fi_require_reauth(int $maxAgeSeconds = FASTILIE_REAUTH_TTL): void {
  if (fi_reauth_is_fresh($maxAgeSeconds)) {
    $_SESSION['fi_reauth_at'] = time();
    return;
  }
  fi_json([
    'ok' => false,
    'error' => 'reauth_required',
    'message' => 'برای انجام این عملیات حساس، رمز عبور یا کد تأیید دو مرحله‌ای خود را وارد کنید.',
  ], 403);
}
