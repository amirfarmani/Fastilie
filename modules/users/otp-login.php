<?php
declare(strict_types=1);

/** Passwordless Mobile OTP Login/Register with Concurrency Lock & Anti-SMS-Pumping Rate Limit. */

function fi_users_otp_login_request(string $rawMobile, string $root = FASTILIE_ROOT, ?callable $smsTransport = null): array {
  $mobile = fi_users_normalize_mobile($rawMobile);
  if (!fi_users_valid_mobile($mobile)) {
    return ['ok' => false, 'error' => 'invalid_mobile', 'message' => 'شماره موبایل معتبر نیست (مثلاً 09123456789).'];
  }
  // Per-IP anti-SMS-pumping rate limit (max 10 OTP sends per 5 minutes per IP)
  if (!fi_users_rate_check('otp_req_ip', 10, 300, $root)) {
    return ['ok' => false, 'error' => 'rate_limited', 'message' => 'تعداد درخواست‌های کد تأیید از این دستگاه زیاد است. لطفاً چند دقیقه دیگر تلاش کنید.'];
  }
  return (array)fi_with_lock('users_otp', static function () use ($mobile, $root, $smsTransport): array {
    $path = rtrim($root, '/') . '/storage/modules/users/login-otps.json';
    $now = time();
    $data = fi_users_read_json($path, ['items' => []]);
    $items = array_values(array_filter((array)($data['items'] ?? []), static fn($x) => is_array($x) && ((int)($x['expires'] ?? 0)) > $now));

    foreach ($items as $it) {
      if (($it['mobile'] ?? '') === $mobile && ($now - (int)($it['created'] ?? 0)) < 60 && empty($it['used'])) {
        return ['ok' => false, 'error' => 'rate_limited', 'message' => 'کد تأیید به‌تازگی ارسال شده است. لطفاً ۱ دقیقه صبر کنید.'];
      }
    }

    $code = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
    $msg = "کد ورود شما: {$code} (معتبر تا ۵ دقیقه)";
    if ($smsTransport !== null) {
      $sent = (array)$smsTransport($mobile, $code, $msg);
    } else {
      $cfg = fi_users_settings_read($root);
      $sent = fi_users_send_sms((array)($cfg['sms'] ?? []), $mobile, $code);
    }
    if (empty($sent['ok'])) {
      return ['ok' => false, 'error' => (string)($sent['error'] ?? 'sms_failed'), 'message' => (string)($sent['message'] ?? 'ارسال پیامک کد تأیید ناموفق بود.')];
    }

    $items[] = [
      'mobile' => $mobile,
      'hash' => password_hash($code, PASSWORD_DEFAULT),
      'created' => $now,
      'expires' => $now + 300,
      'attempts' => 0,
      'used' => false,
    ];
    fi_users_write_json($path, ['items' => array_slice($items, -200)]);
    return ['ok' => true, 'message' => 'کد تأیید ۶ رقمی به شماره موبایل شما ارسال شد.'];
  }, $root);
}

function fi_users_otp_login_verify(string $rawMobile, string $code, string $name = '', string $root = FASTILIE_ROOT): array {
  $mobile = fi_users_normalize_mobile($rawMobile);
  $code = preg_replace('/[^0-9]/', '', strtr(trim($code), ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9'])) ?? '';
  if (!fi_users_valid_mobile($mobile) || strlen($code) !== 6) {
    return ['ok' => false, 'error' => 'invalid_otp', 'message' => 'شماره موبایل یا کد ۶ رقمی نامعتبر است.'];
  }
  $verified = (array)fi_with_lock('users_otp', static function () use ($mobile, $code, $root): array {
    $path = rtrim($root, '/') . '/storage/modules/users/login-otps.json';
    $now = time();
    $data = fi_users_read_json($path, ['items' => []]);
    $items = (array)($data['items'] ?? []);

    $matchIdx = -1;
    for ($i = count($items) - 1; $i >= 0; $i--) {
      $it = $items[$i];
      if (!is_array($it) || ($it['mobile'] ?? '') !== $mobile || !empty($it['used']) || ((int)($it['expires'] ?? 0)) < $now) continue;
      if (((int)($it['attempts'] ?? 0)) >= 5) {
        return ['ok' => false, 'error' => 'otp_locked', 'message' => 'تعداد تلاش ناموفق زیاد است. کد جدید درخواست دهید.'];
      }
      if (password_verify($code, (string)($it['hash'] ?? ''))) {
        $matchIdx = $i;
        break;
      }
      $items[$i]['attempts'] = ((int)($it['attempts'] ?? 0)) + 1;
      fi_users_write_json($path, ['items' => $items]);
      return ['ok' => false, 'error' => 'wrong_otp', 'message' => 'کد واردشده نادرست است.'];
    }
    if ($matchIdx < 0) {
      return ['ok' => false, 'error' => 'otp_expired', 'message' => 'کد تأیید منقضی شده یا وجود ندارد.'];
    }
    $items[$matchIdx]['used'] = true;
    fi_users_write_json($path, ['items' => $items]);
    return ['ok' => true];
  }, $root);
  if (empty($verified['ok'])) return $verified;

  $found = fi_users_find_by_identifier($mobile, $root);
  if ($found === null) {
    $randPass = bin2hex(random_bytes(12)) . 'A1!';
    $displayName = trim($name) !== '' ? mb_substr(trim($name), 0, 80) : ('کاربر ' . substr($mobile, -4));
    $reg = fi_users_register(['name' => $displayName, 'mobile' => $mobile, 'password' => $randPass], $root);
    if (empty($reg['ok'])) return $reg;
    $found = $reg['user'];
  } else {
    if (($found['status'] ?? 'active') !== 'active') {
      return ['ok' => false, 'error' => 'account_disabled', 'message' => 'این حساب کاربری غیرفعال است.'];
    }
    if (PHP_SAPI !== 'cli') {
      fi_start_session();
      session_regenerate_id(true);
      $_SESSION['fi_user_id'] = (string)$found['id'];
    }
  }
  $safeUser = $found;
  unset($safeUser['password_hash']);
  return ['ok' => true, 'user' => $safeUser, 'message' => 'ورود با موفقیت انجام شد.'];
}
