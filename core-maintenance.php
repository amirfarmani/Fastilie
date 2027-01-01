<?php
declare(strict_types=1);

/**
 * Fastilie Maintenance Mode Service.
 * Manages atomic maintenance state, secret admin bypass tokens, and .htaccess sync.
 */

/** Return or generate the per-installation secret token for the admin Maintenance Mode bypass cookie. */
function fi_maintenance_bypass_token(string $root = FASTILIE_ROOT): string {
  $dir = rtrim($root, '/') . '/storage';
  $path = $dir . '/maintenance.json';
  $dec = is_file($path) ? json_decode((string)@file_get_contents($path), true) : null;
  $tok = is_array($dec) ? trim((string)($dec['bypass_token'] ?? '')) : '';
  if (preg_match('/^[a-f0-9]{32}$/', $tok)) {
    return $tok;
  }

  $tok = bin2hex(random_bytes(16));
  if (!is_dir($dir)) {
    @mkdir($dir, 0750, true);
  }
  $payload = is_array($dec) ? $dec : ['enabled' => false, 'message' => '', 'updated_at' => ''];
  $payload['bypass_token'] = $tok;
  fi_atomic_write_json($path, $payload, 0600);
  return $tok;
}

/** Sync the secret maintenance bypass cookie value into root .htaccess safely. */
function fi_maintenance_sync_htaccess(string $token, string $root = FASTILIE_ROOT): void {
  $ht = rtrim($root, '/') . '/.htaccess';
  if (!is_file($ht) || !is_writable($ht) || !preg_match('/^[a-f0-9]{32}$/', $token)) {
    return;
  }
  $writeFn = static function () use ($ht, $token): void {
    $src = (string)@file_get_contents($ht);
    $updated = preg_replace(
      '/RewriteCond\s+%\{HTTP_COOKIE\}\s+!fi_admin_bypass=[^\s]+/',
      'RewriteCond %{HTTP_COOKIE} !fi_admin_bypass=' . $token,
      $src,
      1
    );
    if (is_string($updated) && $updated !== $src) {
      $tmp = $ht . '.' . bin2hex(random_bytes(4)) . '.tmp';
      if (@file_put_contents($tmp, $updated, LOCK_EX) !== false && @rename($tmp, $ht)) {
        @chmod($ht, 0644);
      } else {
        @unlink($tmp);
      }
    }
  };
  if (function_exists('fi_with_lock')) {
    try { fi_with_lock('htaccess', $writeFn, $root); return; } catch (Throwable) {}
  }
  $writeFn();
}

/** Read Maintenance Mode state (blocks public checkout while allowing admins full access). */
function fi_maintenance_read(string $root = FASTILIE_ROOT): array {
  $path = rtrim($root, '/') . '/storage/maintenance.json';
  $raw = is_file($path) ? @file_get_contents($path) : false;
  $dec = is_string($raw) ? json_decode($raw, true) : null;
  return [
    'enabled' => !empty($dec['enabled']),
    'message' => trim((string)($dec['message'] ?? '')) ?: 'در حال انجام بهبودهای فنی و ارتقای خدمات هستیم. لطفاً چند دقیقه دیگر دوباره سر بزنید.',
    'eta' => trim((string)($dec['eta'] ?? '')) ?: 'حدود ۳۰ دقیقه دیگر',
    'updated_at' => (string)($dec['updated_at'] ?? ''),
  ];
}

/** Enable or disable Maintenance Mode atomically with secret bypass token rotation. */
function fi_maintenance_set(bool $enabled, string $message = '', string $root = FASTILIE_ROOT, string $eta = ''): array {
  $dir = rtrim($root, '/') . '/storage';
  if (!is_dir($dir)) {
    @mkdir($dir, 0750, true);
  }
  $msg = trim($message) ?: 'در حال انجام بهبودهای فنی و ارتقای خدمات هستیم. لطفاً چند دقیقه دیگر دوباره سر بزنید.';
  $etaVal = trim($eta) ?: 'حدود ۳۰ دقیقه دیگر';
  $tok = $enabled ? bin2hex(random_bytes(16)) : fi_maintenance_bypass_token($root);
  $payload = [
    'enabled' => $enabled,
    'message' => mb_substr($msg, 0, 300),
    'eta' => mb_substr($etaVal, 0, 120),
    'bypass_token' => $tok,
    'updated_at' => gmdate('c'),
  ];
  $path = $dir . '/maintenance.json';
  fi_atomic_write_json($path, $payload, 0600);

  $flagPath = $dir . '/maintenance.flag';
  if ($enabled) {
    @file_put_contents($flagPath, '1', LOCK_EX);
    fi_maintenance_sync_htaccess($tok, $root);
    if (PHP_SAPI !== 'cli' && !headers_sent() && fi_logged_in()) {
      $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
      @setcookie('fi_admin_bypass', $tok, [
        'expires' => time() + 604800,
        'path' => '/',
        'secure' => $secure,
        'samesite' => 'Lax',
        'httponly' => true,
      ]);
    }
  } elseif (is_file($flagPath)) {
    @unlink($flagPath);
  }

  fi_audit_log('maintenance_toggle', $enabled ? 'on' : 'off', ['enabled' => $enabled], $root);
  return [
    'ok' => true,
    'maintenance' => [
      'enabled' => $enabled,
      'message' => $payload['message'],
      'eta' => $payload['eta'],
      'updated_at' => $payload['updated_at'],
    ],
    'message' => $enabled ? 'حالت تعمیر و نگهداری فعال شد.' : 'حالت تعمیر و نگهداری غیرفعال شد.',
  ];
}
