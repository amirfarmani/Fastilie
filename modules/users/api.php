<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('users', 'api', FASTILIE_ROOT);
require_once __DIR__ . '/users-core.php';

fi_start_session();
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

// GET: return current logged-in user + CSRF token + recovery capability status
if ($method === 'GET') {
  $settings = fi_users_settings_read(FASTILIE_ROOT);
  $channels = fi_users_recovery_channels($settings);
  $uid = fi_users_current_id();
  $user = null;
  if ($uid !== null) {
    $rec = fi_users_find_by_id($uid, FASTILIE_ROOT);
    if ($rec !== null && ($rec['status'] ?? 'active') === 'active') {
      $user = fi_users_profile_read($uid, FASTILIE_ROOT);
    } else {
      unset($_SESSION['fi_user_id']);
    }
  }
  fi_json([
    'ok' => true,
    'authenticated' => $user !== null,
    'user' => $user,
    'csrf' => fi_users_user_csrf(),
    'recovery' => [
      'enabled' => $channels['any'],
      'email' => $channels['email'],
      'sms' => $channels['sms'],
      'support_note' => (string)$settings['support_note'],
    ],
  ]);
}

if ($method !== 'POST') {
  fi_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

$contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
if (str_contains($contentType, 'application/json')) {
  $in = fi_read_json_body(1048576, true);
  if (!is_array($in)) {
    fi_json(['ok' => false, 'error' => 'invalid_json', 'message' => 'درخواست JSON نامعتبر است.'], 400);
  }
} else {
  $in = $_POST;
}

$action = (string)($in['action'] ?? '');

// --- Admin-only actions ---
$adminActions = ['admin_list', 'admin_toggle_status', 'admin_delete_user', 'admin_create_reset_link', 'admin_save_settings', 'admin_test_smtp', 'admin_test_sms', 'admin_save_note'];
if (in_array($action, $adminActions, true)) {
  fi_require_admin();
  fi_require_perm('users');
  fi_verify_csrf();

  if ($action === 'admin_list') {
    $list = [];
    foreach (fi_users_index_read(FASTILIE_ROOT) as $u) {
      $p = fi_users_profile_read((string)$u['id'], FASTILIE_ROOT);
      $list[] = [
        'id' => $u['id'],
        'name' => $p['name'] ?? '',
        'email' => $u['email'] ?? '',
        'mobile' => $u['mobile'] ?? '',
        'bio' => $p['bio'] ?? '',
        'avatar' => $p['avatar'] ?? '',
        'meta' => $p['meta'] ?? [],
        'status' => $u['status'] ?? 'active',
        'created_at' => $u['created_at'] ?? '',
        'last_login_at' => $u['last_login_at'] ?? '',
      ];
    }
    fi_json(['ok' => true, 'users' => $list]);
  }

  if ($action === 'admin_toggle_status') {
    $uid = (string)($in['user_id'] ?? '');
    $users = fi_users_index_read(FASTILIE_ROOT);
    foreach ($users as &$u) {
      if (($u['id'] ?? '') === $uid) {
        $u['status'] = ($u['status'] ?? 'active') === 'active' ? 'disabled' : 'active';
        fi_users_index_write($users, FASTILIE_ROOT);
        fi_json(['ok' => true, 'status' => $u['status'], 'message' => 'وضعیت کاربر تغییر کرد.']);
      }
    }
    unset($u);
    fi_json(['ok' => false, 'error' => 'user_not_found', 'message' => 'کاربر پیدا نشد.'], 404);
  }

  if ($action === 'admin_delete_user') {
    $uid = (string)($in['user_id'] ?? '');
    $users = fi_users_index_read(FASTILIE_ROOT);
    $next = array_values(array_filter($users, fn($u) => ($u['id'] ?? '') !== $uid));
    if (count($next) === count($users)) {
      fi_json(['ok' => false, 'error' => 'user_not_found', 'message' => 'کاربر پیدا نشد.'], 404);
    }
    fi_users_index_write($next, FASTILIE_ROOT);
    @unlink(fi_users_profile_path($uid, FASTILIE_ROOT));
    fi_json(['ok' => true, 'message' => 'کاربر حذف شد.']);
  }

  if ($action === 'admin_update_user') {
    $uid = trim((string)($in['user_id'] ?? ''));
    $name = mb_substr(trim((string)($in['name'] ?? '')), 0, 120);
    $email = strtolower(trim((string)($in['email'] ?? '')));
    $mobile = trim((string)($in['mobile'] ?? ''));
    if ($name === '') {
      fi_json(['ok' => false, 'error' => 'invalid_name', 'message' => 'نام کاربر نمی‌تواند خالی باشد.'], 422);
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
      fi_json(['ok' => false, 'error' => 'invalid_email', 'message' => 'نشانی ایمیل معتبر نیست.'], 422);
    }
    $users = fi_users_index_read(FASTILIE_ROOT);
    $found = false;
    foreach ($users as &$u) {
      if (($u['id'] ?? '') === $uid) {
        $u['name'] = $name;
        $u['email'] = $email;
        $u['mobile'] = $mobile;
        $u['updated_at'] = gmdate('c');
        $found = true;
        break;
      }
    }
    unset($u);
    if (!$found) {
      fi_json(['ok' => false, 'error' => 'user_not_found', 'message' => 'کاربر پیدا نشد.'], 404);
    }
    fi_users_index_write($users, FASTILIE_ROOT);
    $prof = fi_users_profile_read($uid, FASTILIE_ROOT);
    $prof['name'] = $name;
    $prof['email'] = $email;
    $prof['mobile'] = $mobile;
    $prof['updated_at'] = gmdate('c');
    if (function_exists('fi_users_profile_write')) {
      fi_users_profile_write($uid, $prof, FASTILIE_ROOT);
    }
    fi_json(['ok' => true, 'message' => 'اطلاعات کاربر با موفقیت ذخیره شد.']);
  }

  if ($action === 'admin_save_note') {
    $uid = (string)($in['user_id'] ?? '');
    if ($uid === '' || fi_users_find_by_id($uid, FASTILIE_ROOT) === null) {
      fi_json(['ok' => false, 'error' => 'user_not_found', 'message' => 'کاربر پیدا نشد.'], 404);
    }
    $note = mb_substr(trim((string)($in['admin_note'] ?? '')), 0, 2000);
    $prof = fi_users_profile_read($uid, FASTILIE_ROOT);
    if (!is_array($prof['meta'] ?? null)) $prof['meta'] = [];
    $prof['meta']['admin_note'] = $note;
    $path = fi_users_profile_path($uid, FASTILIE_ROOT);
    if (!is_dir(dirname($path))) @mkdir(dirname($path), 0750, true);
    $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $enc = json_encode($prof, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($enc === false || @file_put_contents($tmp, $enc, LOCK_EX) === false || !@rename($tmp, $path)) {
      @unlink($tmp);
      fi_json(['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره یادداشت ناموفق بود.'], 500);
    }
    @chmod($path, 0600);
    fi_json(['ok' => true, 'message' => 'یادداشت مدیر ذخیره شد.']);
  }

  if ($action === 'admin_create_reset_link') {
    $res = fi_users_admin_create_reset_link((string)($in['user_id'] ?? ''), FASTILIE_ROOT);
    fi_json($res, !empty($res['ok']) ? 200 : 404);
  }

  if ($action === 'admin_save_settings') {
    $cur = fi_users_settings_read(FASTILIE_ROOT);
    $emailIn = is_array($in['email'] ?? null) ? $in['email'] : [];
    $smsIn = is_array($in['sms'] ?? null) ? $in['sms'] : [];

    $cur['email']['enabled'] = filter_var($emailIn['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $cur['email']['mode'] = in_array((string)($emailIn['mode'] ?? 'smtp'), ['smtp', 'php_mail'], true) ? (string)$emailIn['mode'] : 'smtp';
    $cur['email']['host'] = trim((string)($emailIn['host'] ?? ''));
    $cur['email']['port'] = max(1, min(65535, (int)($emailIn['port'] ?? 587)));
    $cur['email']['encryption'] = in_array((string)($emailIn['encryption'] ?? 'tls'), ['tls', 'ssl', 'none'], true) ? (string)$emailIn['encryption'] : 'tls';
    $cur['email']['username'] = trim((string)($emailIn['username'] ?? ''));
    if (isset($emailIn['password']) && (string)$emailIn['password'] !== '') {
      $cur['email']['password'] = (string)$emailIn['password'];
    }
    $cur['email']['from_email'] = trim((string)($emailIn['from_email'] ?? ''));
    $cur['email']['from_name'] = mb_substr(trim((string)($emailIn['from_name'] ?? 'Fastilie')), 0, 80);

    $cur['sms']['enabled'] = filter_var($smsIn['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $cur['sms']['provider'] = in_array((string)($smsIn['provider'] ?? 'custom'), ['kavenegar', 'ippanel', 'smsir', 'custom'], true) ? (string)$smsIn['provider'] : 'custom';
    if (isset($smsIn['api_key']) && (string)$smsIn['api_key'] !== '') {
      $cur['sms']['api_key'] = trim((string)$smsIn['api_key']);
    }
    $cur['sms']['sender'] = trim((string)($smsIn['sender'] ?? ''));
    $cur['sms']['pattern'] = trim((string)($smsIn['pattern'] ?? ''));
    $cur['sms']['custom_url'] = trim((string)($smsIn['custom_url'] ?? ''));
    $cur['sms']['custom_method'] = strtoupper((string)($smsIn['custom_method'] ?? 'POST')) === 'GET' ? 'GET' : 'POST';
    $cur['sms']['custom_headers'] = trim((string)($smsIn['custom_headers'] ?? ''));
    $cur['sms']['custom_body'] = (string)($smsIn['custom_body'] ?? '');

    $resetUrl = trim((string)($in['reset_page_url'] ?? '/reset-password/'));
    $cur['reset_page_url'] = str_starts_with($resetUrl, '/') ? $resetUrl : '/reset-password/';
    $cur['support_note'] = mb_substr(trim((string)($in['support_note'] ?? $cur['support_note'])), 0, 500);

    if (!fi_users_settings_write($cur, FASTILIE_ROOT)) {
      fi_json(['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره تنظیمات ناموفق بود.'], 500);
    }
    fi_json(['ok' => true, 'message' => 'تنظیمات بازیابی رمز عبور ذخیره شد.', 'channels' => fi_users_recovery_channels($cur)]);
  }

  if ($action === 'admin_test_smtp') {
    $to = fi_users_normalize_email((string)($in['to'] ?? ''));
    if (!fi_users_valid_email($to)) {
      fi_json(['ok' => false, 'error' => 'invalid_email', 'message' => 'ایمیل مقصد برای تست معتبر نیست.'], 422);
    }
    $settings = fi_users_settings_read(FASTILIE_ROOT);
    $res = fi_users_send_smtp($settings['email'], $to, 'تست اتصال ایمیل Fastilie', 'این یک ایمیل آزمایشی برای بررسی تنظیمات بازیابی رمز عبور در Fastilie است.');
    fi_json($res + ['message' => !empty($res['ok']) ? 'ایمیل تست با موفقیت ارسال شد.' : ($res['message'] ?? 'ارسال ایمیل تست ناموفق بود.')], !empty($res['ok']) ? 200 : 422);
  }

  if ($action === 'admin_test_sms') {
    $mobile = fi_users_normalize_mobile((string)($in['mobile'] ?? ''));
    if (!fi_users_valid_mobile($mobile)) {
      fi_json(['ok' => false, 'error' => 'invalid_mobile', 'message' => 'شماره موبایل مقصد معتبر نیست.'], 422);
    }
    $settings = fi_users_settings_read(FASTILIE_ROOT);
    $res = fi_users_send_sms($settings['sms'], $mobile, '123456', '/reset-password/?token=test');
    fi_json($res + ['message' => !empty($res['ok']) ? 'پیامک تست ارسال شد.' : ($res['message'] ?? 'ارسال پیامک تست ناموفق بود.')], !empty($res['ok']) ? 200 : 422);
  }
}

// --- Public / User actions ---
if (in_array($action, ['register', 'otp_login_request'], true) && function_exists('fi_maintenance_read') && !empty(fi_maintenance_read(FASTILIE_ROOT)['enabled'])) {
  fi_json(['ok' => false, 'error' => 'maintenance_mode', 'message' => fi_maintenance_read(FASTILIE_ROOT)['message']], 503);
}
if (!fi_users_verify_user_csrf()) {
  fi_json(['ok' => false, 'error' => 'csrf', 'message' => 'نشست امنیتی منقضی شده است؛ صفحه را رفرش کنید.'], 403);
}

if ($action === 'register') {
  if (function_exists('fi_maintenance_read') && !empty(fi_maintenance_read(FASTILIE_ROOT)['enabled'])) fi_json(['ok' => false, 'error' => 'maintenance_mode', 'message' => fi_maintenance_read(FASTILIE_ROOT)['message']], 503);

  if (!fi_users_rate_check('register', 10, 900, FASTILIE_ROOT)) {
    fi_json(['ok' => false, 'error' => 'rate_limited', 'message' => 'تعداد درخواست ثبت‌نام زیاد است. کمی بعد دوباره امتحان کنید.'], 429);
  }
  $res = fi_users_register($in, FASTILIE_ROOT);
  if (!empty($res['ok'])) {
    session_regenerate_id(true);
    $_SESSION['fi_user_id'] = (string)$res['user']['id'];
    $_SESSION['fi_user_csrf'] = bin2hex(random_bytes(32));
    $res['csrf'] = $_SESSION['fi_user_csrf'];
  }
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'login') {
  if (!fi_users_rate_check('login', 12, 900, FASTILIE_ROOT)) {
    fi_json(['ok' => false, 'error' => 'rate_limited', 'message' => 'تلاش ناموفق زیاد است. ۱۵ دقیقه دیگر دوباره امتحان کنید.'], 429);
  }
  $identifier = (string)($in['identifier'] ?? $in['email'] ?? $in['mobile'] ?? '');
  $res = fi_users_authenticate($identifier, (string)($in['password'] ?? ''), FASTILIE_ROOT);
  if (!empty($res['ok'])) {
    session_regenerate_id(true);
    $_SESSION['fi_user_id'] = (string)$res['user']['id'];
    $_SESSION['fi_user_csrf'] = bin2hex(random_bytes(32));
    $res['csrf'] = $_SESSION['fi_user_csrf'];
  }
  fi_json($res, !empty($res['ok']) ? 200 : 401);
}

if ($action === 'logout') {
  unset($_SESSION['fi_user_id']);
  fi_json(['ok' => true, 'message' => 'خروج با موفقیت انجام شد.']);
}

if ($action === 'otp_login_request') {
  if (function_exists('fi_maintenance_read') && !empty(fi_maintenance_read(FASTILIE_ROOT)['enabled'])) fi_json(['ok' => false, 'error' => 'maintenance_mode', 'message' => fi_maintenance_read(FASTILIE_ROOT)['message']], 503);

  fi_json(fi_users_otp_login_request((string)($in['mobile'] ?? ''), FASTILIE_ROOT));
}

if ($action === 'otp_login_verify') {
  fi_json(fi_users_otp_login_verify((string)($in['mobile'] ?? ''), (string)($in['code'] ?? ''), (string)($in['name'] ?? ''), FASTILIE_ROOT));
}

if ($action === 'forgot_password') {
  if (!fi_users_rate_check('forgot', 8, 900, FASTILIE_ROOT)) {
    fi_json(['ok' => false, 'error' => 'rate_limited', 'message' => 'درخواست‌های بازیابی زیاد است. کمی صبر کنید.'], 429);
  }
  $identifier = (string)($in['identifier'] ?? $in['email'] ?? $in['mobile'] ?? '');
  $res = fi_users_request_recovery($identifier, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'reset_password') {
  $res = fi_users_complete_recovery($in, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

// --- Authenticated user profile actions ---
$uid = fi_users_current_id();
if ($uid === null) {
  fi_json(['ok' => false, 'error' => 'unauthorized', 'message' => 'ابتدا وارد حساب کاربری خود شوید.'], 401);
}

if ($action === 'update_profile') {
  $res = fi_users_update_profile($uid, $in, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'change_password') {
  $res = fi_users_change_password($uid, (string)($in['current_password'] ?? ''), (string)($in['new_password'] ?? ''), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'upload_avatar') {
  if (!isset($_FILES['avatar']) || !is_array($_FILES['avatar'])) {
    fi_json(['ok' => false, 'error' => 'missing_file', 'message' => 'تصویر پروفایل انتخاب نشده است.'], 400);
  }
  $f = $_FILES['avatar'];
  if ((int)$f['error'] !== UPLOAD_ERR_OK || (int)$f['size'] > FASTILIE_MAX_AVATAR_BYTES || !is_uploaded_file((string)$f['tmp_name'])) {
    fi_json(['ok' => false, 'error' => 'invalid_upload', 'message' => 'حجم یا فایل تصویر معتبر نیست (حداکثر ۴ مگابایت).'], 422);
  }
  $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string)$f['tmp_name']);
  $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
  if (!isset($types[$mime]) || @getimagesize((string)$f['tmp_name']) === false) {
    fi_json(['ok' => false, 'error' => 'unsupported_type', 'message' => 'فقط تصاویر JPG، PNG، WEBP یا GIF مجاز هستند.'], 422);
  }
  $dir = FASTILIE_ROOT . '/uploads/avatars';
  if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
    fi_json(['ok' => false, 'error' => 'mkdir_failed', 'message' => 'امکان ایجاد پوشه آواتار وجود ندارد.'], 500);
  }
  $filename = bin2hex(random_bytes(16)) . '.' . $types[$mime];
  if (!move_uploaded_file((string)$f['tmp_name'], $dir . '/' . $filename)) {
    fi_json(['ok' => false, 'error' => 'move_failed', 'message' => 'ذخیره تصویر ناموفق بود.'], 500);
  }
  @chmod($dir . '/' . $filename, 0644);
  $url = '/uploads/avatars/' . $filename;
  $profile = fi_users_profile_read($uid, FASTILIE_ROOT);
  $oldAvatar = (string)($profile['avatar'] ?? '');
  if (str_starts_with($oldAvatar, '/uploads/avatars/')) {
    $oldFile = FASTILIE_ROOT . '/uploads/avatars/' . basename($oldAvatar);
    if (is_file($oldFile)) @unlink($oldFile);
  }
  $profile['avatar'] = $url;
  $profile['updated_at'] = gmdate('c');
  fi_users_profile_write($uid, $profile, FASTILIE_ROOT);
  fi_json(['ok' => true, 'avatar' => $url, 'user' => $profile, 'message' => 'تصویر پروفایل ذخیره شد.']);
}

fi_json(['ok' => false, 'error' => 'unknown_action', 'message' => 'عملیات نامعتبر است.'], 400);
