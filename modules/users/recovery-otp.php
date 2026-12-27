<?php
declare(strict_types=1);

/** SMTP/SMS Transports, Password Recovery & Mobile OTP Login (split from users-core.php). */

/** Pure-PHP lightweight SMTP client (STARTTLS / SSL / plain) without external dependencies. */
function fi_users_send_smtp(array $cfg, string $to, string $subject, string $body): array {
  $host = trim((string)($cfg['host'] ?? ''));
  $port = (int)($cfg['port'] ?? 587);
  $enc = strtolower((string)($cfg['encryption'] ?? 'tls'));
  $user = str_replace(["\r", "\n"], '', (string)($cfg['username'] ?? ''));
  $pass = (string)($cfg['password'] ?? '');
  $from = str_replace(["\r", "\n"], '', trim((string)($cfg['from_email'] ?? $user)));
  $to = str_replace(["\r", "\n"], '', trim($to));
  $subject = str_replace(["\r", "\n"], ' ', trim($subject));
  $fromName = str_replace(["\r", "\n"], ' ', trim((string)($cfg['from_name'] ?? 'Fastilie')));
  if (!fi_users_valid_email($from) || !fi_users_valid_email($to)) {
    return ['ok' => false, 'error' => 'invalid_email', 'message' => 'آدرس ایمیل فرستنده یا گیرنده معتبر نیست.'];
  }

  if (($cfg['mode'] ?? 'smtp') === 'php_mail') {
    $headers = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nFrom: =?UTF-8?B?" . base64_encode($fromName) . "?= <{$from}>\r\n";
    $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
    return $ok ? ['ok' => true] : ['ok' => false, 'error' => 'php_mail_failed', 'message' => 'ارسال با تابع PHP mail() ناموفق بود.'];
  }

  if ($host === '' || $port <= 0 || $from === '') {
    return ['ok' => false, 'error' => 'smtp_not_configured', 'message' => 'تنظیمات SMTP کامل نیست.'];
  }
  if (!fi_users_is_public_host($host)) {
    return ['ok' => false, 'error' => 'ssrf_blocked', 'message' => 'هاست SMTP به آدرس داخلی یا غیرعمومی اشاره دارد و مسدود شد.'];
  }

  $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
  $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
  $fp = @stream_socket_client($remote, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
  if (!$fp) {
    return ['ok' => false, 'error' => 'smtp_connect_failed', 'message' => "اتصال به سرور SMTP ناموفق بود: {$errstr}"];
  }
  stream_set_timeout($fp, 12);

  $read = static function () use ($fp): string {
    $resp = '';
    while (($line = fgets($fp, 515)) !== false) {
      $resp .= $line;
      if (isset($line[3]) && $line[3] === ' ') break;
    }
    return $resp;
  };
  $cmd = static function (string $c, array $expect) use ($fp, $read): string {
    fwrite($fp, $c . "\r\n");
    $r = $read();
    $code = (int)substr($r, 0, 3);
    if (!in_array($code, $expect, true)) {
      throw new RuntimeException('SMTP error (' . $code . '): ' . trim($r));
    }
    return $r;
  };

  try {
    $banner = $read();
    if ((int)substr($banner, 0, 3) !== 220) {
      throw new RuntimeException('Invalid SMTP banner: ' . trim($banner));
    }
    $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
    $cmd("EHLO {$ehloHost}", [250]);

    if ($enc === 'tls') {
      $cmd('STARTTLS', [220]);
      if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
        throw new RuntimeException('STARTTLS handshake failed');
      }
      $cmd("EHLO {$ehloHost}", [250]);
    }

    if ($user !== '') {
      $cmd('AUTH LOGIN', [334]);
      $cmd(base64_encode($user), [334]);
      $cmd(base64_encode($pass), [235]);
    }

    $cmd("MAIL FROM:<{$from}>", [250]);
    $cmd("RCPT TO:<{$to}>", [250, 251]);
    $cmd('DATA', [354]);

    $safeBody = str_replace("\n.", "\n..", str_replace(["\r\n", "\r"], "\n", $body));
    $msg = "From: =?UTF-8?B?" . base64_encode($fromName) . "?= <{$from}>\r\n"
      . "To: <{$to}>\r\n"
      . "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n"
      . "MIME-Version: 1.0\r\n"
      . "Content-Type: text/plain; charset=UTF-8\r\n"
      . "Content-Transfer-Encoding: base64\r\n\r\n"
      . chunk_split(base64_encode($safeBody)) . "\r\n.";
    $cmd($msg, [250]);
    @fwrite($fp, "QUIT\r\n");
    fclose($fp);
    return ['ok' => true];
  } catch (Throwable $ex) {
    fclose($fp);
    return ['ok' => false, 'error' => 'smtp_send_failed', 'message' => $ex->getMessage()];
  }
}

/** Send recovery SMS via preset Iranian providers or custom HTTP webhook. */
function fi_users_send_sms(array $cfg, string $mobile, string $code, string $resetUrl = ''): array {
  $provider = (string)($cfg['provider'] ?? 'custom');
  $apiKey = trim((string)($cfg['api_key'] ?? ''));
  $sender = trim((string)($cfg['sender'] ?? ''));
  $pattern = trim((string)($cfg['pattern'] ?? ''));

  $url = '';
  $method = 'POST';
  $headers = ['Content-Type: application/json'];
  $body = '';

  if ($provider === 'kavenegar') {
    if ($apiKey === '') return ['ok' => false, 'error' => 'sms_not_configured', 'message' => 'کلید API کاوه‌نگار وارد نشده است.'];
    if ($pattern !== '') {
      $url = 'https://api.kavenegar.com/v1/' . rawurlencode($apiKey) . '/verify/lookup.json';
      $headers = ['Content-Type: application/x-www-form-urlencoded'];
      $body = http_build_query(['receptor' => $mobile, 'token' => $code, 'template' => $pattern]);
    } else {
      $url = 'https://api.kavenegar.com/v1/' . rawurlencode($apiKey) . '/sms/send.json';
      $headers = ['Content-Type: application/x-www-form-urlencoded'];
      $body = http_build_query(['receptor' => $mobile, 'sender' => $sender, 'message' => "کد بازیابی رمز عبور: {$code}"]);
    }
  } elseif ($provider === 'ippanel') {
    if ($apiKey === '') return ['ok' => false, 'error' => 'sms_not_configured', 'message' => 'کلید API پنل IPPanel وارد نشده است.'];
    $url = 'https://api2.ippanel.com/api/v1/sms/pattern/normal/send';
    $headers = ['Content-Type: application/json', 'apikey: ' . $apiKey];
    $body = json_encode(['code' => $pattern, 'sender' => $sender, 'recipient' => $mobile, 'variable' => ['code' => $code]], JSON_UNESCAPED_UNICODE);
  } elseif ($provider === 'smsir') {
    if ($apiKey === '') return ['ok' => false, 'error' => 'sms_not_configured', 'message' => 'کلید API سرویس SMS.ir وارد نشده است.'];
    $url = 'https://api.sms.ir/v1/send/verify';
    $headers = ['Content-Type: application/json', 'x-api-key: ' . $apiKey];
    $body = json_encode(['mobile' => $mobile, 'templateId' => (int)$pattern, 'parameters' => [['name' => 'CODE', 'value' => $code]]], JSON_UNESCAPED_UNICODE);
  } else {
    $url = trim((string)($cfg['custom_url'] ?? ''));
    if ($url === '' || !fi_valid_url($url)) {
      return ['ok' => false, 'error' => 'sms_not_configured', 'message' => 'آدرس وب‌هوک پیامک معتبر نیست.'];
    }
    $parsedHost = (string)parse_url($url, PHP_URL_HOST);
    if (!fi_users_is_public_host($parsedHost)) {
      return ['ok' => false, 'error' => 'ssrf_blocked', 'message' => 'آدرس وب‌هوک پیامک به شبکه داخلی اشاره دارد و به دلایل امنیتی مسدود شد.'];
    }
    $method = strtoupper((string)($cfg['custom_method'] ?? 'POST')) === 'GET' ? 'GET' : 'POST';
    $repl = ['{{mobile}}' => $mobile, '{{code}}' => $code, '{{reset_url}}' => $resetUrl];
    $url = strtr($url, $repl);
    $body = strtr((string)($cfg['custom_body'] ?? ''), $repl);
    $rawHeaders = trim((string)($cfg['custom_headers'] ?? ''));
    if ($rawHeaders !== '') {
      $headers = array_values(array_filter(array_map('trim', preg_split('/\R/', $rawHeaders) ?: [])));
    }
  }

  if (function_exists('curl_init')) {
    $ch = curl_init($url);
    if ($ch === false) return ['ok' => false, 'error' => 'curl_failed', 'message' => 'خطا در راه‌اندازی cURL.'];
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 12);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    if ($method === 'POST') curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $resp = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($resp === false || $status < 200 || $status >= 300) {
      return ['ok' => false, 'error' => 'sms_send_failed', 'message' => 'ارسال پیامک ناموفق بود (HTTP ' . $status . ($err ? ': ' . $err : '') . ').'];
    }
    return ['ok' => true];
  }

  $ctx = stream_context_create([
    'http' => [
      'method' => $method,
      'header' => implode("\r\n", $headers),
      'content' => $method === 'POST' ? $body : '',
      'timeout' => 12,
      'ignore_errors' => true,
    ],
  ]);
  $resp = @file_get_contents($url, false, $ctx);
  if ($resp === false) {
    return ['ok' => false, 'error' => 'sms_send_failed', 'message' => 'ارسال درخواست به سرویس پیامک ناموفق بود.'];
  }
  return ['ok' => true];
}

/** Create a one-time password recovery token + 6-digit OTP stored securely (hashed). */
function fi_users_create_reset_record(string $userId, string $channel, int $ttlSeconds, string $root = FASTILIE_ROOT): array {
  $token = bin2hex(random_bytes(24));
  $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
  $path = fi_users_dir($root) . '/resets.json';
  $all = fi_users_read_json($path, ['items' => []]);
  $now = time();
  $items = array_values(array_filter(
    is_array($all['items'] ?? null) ? $all['items'] : [],
    fn($r) => is_array($r) && (int)($r['expires_at'] ?? 0) > $now && empty($r['used']) && ($r['user_id'] ?? '') !== $userId
  ));
  $items[] = [
    'id' => 'rst_' . bin2hex(random_bytes(6)),
    'user_id' => $userId,
    'channel' => $channel,
    'token_hash' => hash('sha256', $token),
    'code_hash' => hash('sha256', $code),
    'expires_at' => $now + $ttlSeconds,
    'used' => false,
    'attempts' => 0,
    'created_at' => gmdate('c'),
  ];
  fi_users_write_json($path, ['items' => $items]);
  return ['token' => $token, 'code' => $code, 'expires_at' => $now + $ttlSeconds];
}

/** Admin manual fallback: generate a 1-hour one-time reset link for a user even if SMTP/SMS are not configured. */
function fi_users_admin_create_reset_link(string $userId, string $root = FASTILIE_ROOT): array {
  $user = fi_users_find_by_id($userId, $root);
  if ($user === null) {
    return ['ok' => false, 'error' => 'user_not_found', 'message' => 'کاربر پیدا نشد.'];
  }
  $rec = fi_users_create_reset_record($userId, 'manual', 3600, $root);
  $settings = fi_users_settings_read($root);
  $resetPath = trim((string)($settings['reset_page_url'] ?? '/reset-password/'));
  if ($resetPath === '' || !str_starts_with($resetPath, '/')) {
    $resetPath = '/reset-password/';
  }
  $sep = str_contains($resetPath, '?') ? '&' : '?';
  $url = $resetPath . $sep . 'token=' . rawurlencode($rec['token']);
  return [
    'ok' => true,
    'reset_url' => $url,
    'token' => $rec['token'],
    'code' => $rec['code'],
    'expires_in_minutes' => 60,
  ];
}

/** Public forgot-password request: sends OTP/link via configured email or SMS channel. */
function fi_users_request_recovery(string $identifier, string $root = FASTILIE_ROOT, ?callable $transportOverride = null): array {
  $settings = fi_users_settings_read($root);
  $channels = fi_users_recovery_channels($settings);
  if (!$channels['any']) {
    return [
      'ok' => false,
      'error' => 'recovery_not_configured',
      'message' => (string)$settings['support_note'],
    ];
  }

  $identifier = trim($identifier);
  if ($identifier === '') {
    return ['ok' => false, 'error' => 'identifier_required', 'message' => 'ایمیل یا شماره موبایل خود را وارد کنید.'];
  }

  $user = fi_users_find_by_identifier($identifier, $root);
  // Always return generic success message when user is not found to prevent user enumeration
  if ($user === null || ($user['status'] ?? 'active') !== 'active') {
    return ['ok' => true, 'message' => 'اگر حسابی با این مشخصات وجود داشته باشد، کد یا لینک بازیابی ارسال خواهد شد.'];
  }

  $isEmailInput = fi_users_valid_email(fi_users_normalize_email($identifier));
  $sendVia = null;
  if ($isEmailInput && $channels['email'] && ($user['email'] ?? '') !== '') {
    $sendVia = 'email';
  } elseif (!$isEmailInput && $channels['sms'] && ($user['mobile'] ?? '') !== '') {
    $sendVia = 'sms';
  } elseif ($channels['email'] && ($user['email'] ?? '') !== '') {
    $sendVia = 'email';
  } elseif ($channels['sms'] && ($user['mobile'] ?? '') !== '') {
    $sendVia = 'sms';
  }

  if ($sendVia === null) {
    return [
      'ok' => false,
      'error' => 'channel_unavailable_for_user',
      'message' => 'کانال ارسال متناسب با اطلاعات ثبت‌شده این حساب فعال نیست. لطفاً با پشتیبانی تماس بگیرید.',
    ];
  }

  $rec = fi_users_create_reset_record((string)$user['id'], $sendVia, 900, $root);
  $resetPath = trim((string)($settings['reset_page_url'] ?? '/reset-password/'));
  $sep = str_contains($resetPath, '?') ? '&' : '?';
  $resetUrl = $resetPath . $sep . 'token=' . rawurlencode($rec['token']);

  if ($transportOverride !== null) {
    $sendRes = $transportOverride($sendVia, $user, $rec['code'], $resetUrl);
  } elseif ($sendVia === 'email') {
    $body = "درخواست بازیابی رمز عبور ثبت شد.\n\nکد تأیید ۶ رقمی (معتبر تا ۱۵ دقیقه): {$rec['code']}\nلینک مستقیم تغییر رمز: {$resetUrl}\n";
    $sendRes = fi_users_send_smtp($settings['email'], (string)$user['email'], 'بازیابی رمز عبور', $body);
  } else {
    $sendRes = fi_users_send_sms($settings['sms'], (string)$user['mobile'], $rec['code'], $resetUrl);
  }

  if (empty($sendRes['ok'])) {
    return ['ok' => false, 'error' => 'delivery_failed', 'message' => (string)($sendRes['message'] ?? 'ارسال کد بازیابی ناموفق بود.')];
  }

  return [
    'ok' => true,
    'channel' => $sendVia,
    'message' => $sendVia === 'email'
      ? 'کد و لینک بازیابی رمز عبور به ایمیل شما ارسال شد.'
      : 'کد بازیابی رمز عبور به شماره موبایل شما پیامک شد.',
  ];
}

/** Complete password reset using either one-time token OR identifier + 6-digit OTP code. */
function fi_users_complete_recovery(array $input, string $root = FASTILIE_ROOT): array {
  $token = trim((string)($input['token'] ?? ''));
  $identifier = trim((string)($input['identifier'] ?? ''));
  $code = fi_users_normalize_mobile((string)($input['code'] ?? ''));
  // Keep raw 6-digit code (strip non-digits)
  $code = preg_replace('/\D+/', '', strtr(trim((string)($input['code'] ?? '')), [
    '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
  ])) ?? '';
  $newPassword = (string)($input['new_password'] ?? '');

  if (strlen($newPassword) < 8 || strlen($newPassword) > 128) {
    return ['ok' => false, 'error' => 'weak_password', 'message' => 'رمز عبور جدید باید حداقل ۸ کاراکتر باشد.'];
  }
  if ($token === '' && ($identifier === '' || strlen($code) !== 6)) {
    return ['ok' => false, 'error' => 'invalid_reset_input', 'message' => 'لینک بازیابی یا ایمیل/موبایل همراه با کد ۶ رقمی الزامی است.'];
  }

  $path = fi_users_dir($root) . '/resets.json';
  $all = fi_users_read_json($path, ['items' => []]);
  $items = is_array($all['items'] ?? null) ? $all['items'] : [];
  $now = time();
  $matchedIdx = null;
  $targetUserId = null;

  if ($token !== '') {
    $th = hash('sha256', $token);
    foreach ($items as $i => $r) {
      if (empty($r['used']) && (int)($r['expires_at'] ?? 0) > $now && hash_equals((string)($r['token_hash'] ?? ''), $th)) {
        $matchedIdx = $i;
        $targetUserId = (string)$r['user_id'];
        break;
      }
    }
  } else {
    $user = fi_users_find_by_identifier($identifier, $root);
    if ($user !== null) {
      $ch = hash('sha256', $code);
      foreach ($items as $i => $r) {
        if (($r['user_id'] ?? '') === $user['id'] && empty($r['used']) && (int)($r['expires_at'] ?? 0) > $now) {
          if ((int)($r['attempts'] ?? 0) >= 5) {
            return ['ok' => false, 'error' => 'too_many_attempts', 'message' => 'تعداد تلاش ناموفق برای این کد بیش از حد مجاز است. درخواست کد جدید بدهید.'];
          }
          if (hash_equals((string)($r['code_hash'] ?? ''), $ch)) {
            $matchedIdx = $i;
            $targetUserId = (string)$user['id'];
            break;
          }
          $items[$i]['attempts'] = (int)($r['attempts'] ?? 0) + 1;
          fi_users_write_json($path, ['items' => $items]);
          return ['ok' => false, 'error' => 'invalid_code', 'message' => 'کد بازیابی نادرست است.'];
        }
      }
    }
  }

  if ($matchedIdx === null || $targetUserId === null) {
    return ['ok' => false, 'error' => 'invalid_or_expired_token', 'message' => 'لینک یا کد بازیابی نامعتبر یا منقضی شده است.'];
  }

  $users = fi_users_index_read($root);
  $updated = false;
  foreach ($users as &$u) {
    if (($u['id'] ?? '') === $targetUserId) {
      $u['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
      $updated = true;
      break;
    }
  }
  unset($u);
  if (!$updated || !fi_users_index_write($users, $root)) {
    return ['ok' => false, 'error' => 'storage_write_failed', 'message' => 'به‌روزرسانی رمز عبور ناموفق بود.'];
  }

  $items[$matchedIdx]['used'] = true;
  fi_users_write_json($path, ['items' => $items]);
  return ['ok' => true, 'message' => 'رمز عبور شما با موفقیت تغییر کرد. اکنون می‌توانید وارد شوید.'];
}
