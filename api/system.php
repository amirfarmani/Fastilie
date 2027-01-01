<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
  fi_require_perm('audit_view');
  $isOwner = fi_admin_role() === 'owner';
  if (($_GET['action'] ?? '') === 'download_backup') {
    if (!$isOwner) fi_json(['ok' => false, 'error' => 'forbidden'], 403);
    $bid = basename((string)($_GET['id'] ?? ''));
    if (!preg_match('/^fastilie-full-[a-zA-Z0-9._-]+\.zip$/', $bid)) { http_response_code(400); exit; }
    $abs = fi_backup_dir(FASTILIE_ROOT) . '/' . $bid;
    if (!is_file($abs)) { http_response_code(404); exit; }
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $bid . '"');
    header('Content-Length: ' . (string)filesize($abs));
    readfile($abs);
    exit;
  }
  fi_json([
    'ok' => true,
    'role' => fi_admin_role(),
    'is_owner' => $isOwner,
    'db' => fi_db_config_public(FASTILIE_ROOT),
    'profile' => function_exists('fi_profile_read') ? fi_profile_read(FASTILIE_ROOT) : null,
    'modules_catalog' => function_exists('fi_modules_catalog') ? fi_modules_catalog(FASTILIE_ROOT) : [],
    'drivers' => fi_db_available_drivers(),
    'admins' => $isOwner ? fi_rbac_list_admins(FASTILIE_ROOT) : [],
    'audit_logs' => fi_audit_list(60, FASTILIE_ROOT),
    'backups' => fi_admin_role() === 'owner' ? fi_backup_list(FASTILIE_ROOT) : [],
  ]);
}

if ($method !== 'POST') {
  fi_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

// Self-service personal 2FA actions are allowed for any authenticated admin (strictly on own account)
fi_require_admin();
fi_verify_csrf();

$ct = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
if (str_contains($ct, 'application/json')) {
  $in = fi_read_json_body(1048576, true);
  if (!is_array($in)) {
    fi_json(['ok' => false, 'error' => 'invalid_json', 'message' => 'بدنه JSON نامعتبر است.'], 400);
  }
} else {
  $in = $_POST;
}

$action = (string)($in['action'] ?? '');
$curUser = fi_admin_username() ?: 'owner';

if ($action === 'reauth') {
  $res = fi_reauth_verify_and_grant((string)($in['password'] ?? ''), (string)($in['totp_code'] ?? ''), FASTILIE_ROOT);
  $code = !empty($res['ok']) ? 200 : (($res['error'] ?? '') === 'rate_limited' ? 429 : 403);
  fi_json($res, $code);
}

if ($action === 'totp_setup') {
  $secret = fi_totp_generate_secret(20);
  $site = trim((string)(fi_config()['site_name'] ?? ''));
  if ($site === '' || strcasecmp($site, 'My Website') === 0) {
    $seoBase = function_exists('fi_seo_read') ? trim((string)(fi_seo_read(FASTILIE_ROOT)['base_url'] ?? '')) : '';
    $host = $seoBase !== '' ? (string)(parse_url($seoBase, PHP_URL_HOST) ?? '') : '';
    if ($host === '' && !empty($_SERVER['HTTP_HOST'])) {
      $host = (string)preg_replace('/:\d+$/', '', (string)$_SERVER['HTTP_HOST']);
    }
    $site = $host !== '' ? $host : 'Fastilie';
  }
  $uri = fi_totp_uri($secret, $curUser, $site);
  $qrSvg = function_exists('fi_qr_svg') ? fi_qr_svg($uri, 5, 4) : '';
  fi_json([
    'ok' => true,
    'username' => $curUser,
    'secret' => $secret,
    'uri' => $uri,
    'qr_svg' => $qrSvg,
    'qr_data_uri' => $qrSvg !== '' ? ('data:image/svg+xml;base64,' . base64_encode($qrSvg)) : '',
  ]);
}
if ($action === 'totp_enable') {
  $res = fi_admin_totp_enable($curUser, (string)($in['secret'] ?? ''), (string)($in['code'] ?? ''), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}
if ($action === 'totp_regenerate_recovery') {
  $res = fi_admin_totp_regenerate_recovery_codes($curUser, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}
if ($action === 'totp_disable') {
  fi_require_reauth();
  $res = fi_admin_totp_disable($curUser, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

// All database, backup, maintenance & RBAC mutations are strictly owner-only
fi_require_perm('system');

if ($action === 'profile_save') {
  fi_require_reauth();
  $mods = is_array($in['modules'] ?? null) ? $in['modules'] : [];
  $res = fi_profile_apply((string)($in['profile'] ?? 'corporate'), FASTILIE_ROOT, $mods);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'module_install') {
  if (fi_admin_role() !== 'owner') {
    fi_json(['ok' => false, 'error' => 'owner_only', 'message' => 'نصب ماژول جدید فقط برای مالک کل (Owner) مجاز است.'], 403);
  }
  fi_require_reauth();
  if (!function_exists('fi_module_install_zip')) {
    fi_json(['ok' => false, 'error' => 'module_manager_missing', 'message' => 'زیرسیستم مدیریت ماژول‌ها در دسترس نیست.'], 500);
  }
  $file = $_FILES['module_zip'] ?? null;
  $upErr = is_array($file) ? (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
  if ($upErr === UPLOAD_ERR_INI_SIZE || $upErr === UPLOAD_ERR_FORM_SIZE) {
    $maxIni = (string)(ini_get('upload_max_filesize') ?: '2M');
    fi_json(['ok' => false, 'error' => 'upload_size_limit', 'message' => "حجم فایل ZIP از سقف مجاز آپلود PHP هاست ({$maxIni}) بیشتر است."], 422);
  }
  if ($upErr === UPLOAD_ERR_PARTIAL) {
    fi_json(['ok' => false, 'error' => 'upload_partial', 'message' => 'آپلود فایل ZIP ناقص انجام شد؛ لطفاً دوباره تلاش کنید.'], 422);
  }
  if ($upErr === UPLOAD_ERR_NO_TMP_DIR || $upErr === UPLOAD_ERR_CANT_WRITE) {
    fi_json(['ok' => false, 'error' => 'upload_server_io', 'message' => 'پوشه موقت آپلود روی سرور قابل نوشتن نیست.'], 500);
  }
  if (!is_array($file) || $upErr !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
    fi_json(['ok' => false, 'error' => 'upload_failed', 'message' => 'لطفاً یک فایل ZIP معتبر انتخاب کنید.'], 422);
  }
  $origName = strtolower((string)($file['name'] ?? ''));
  if (!str_ends_with($origName, '.zip')) {
    fi_json(['ok' => false, 'error' => 'invalid_extension', 'message' => 'فقط فایل با پسوند .zip پذیرفته می‌شود.'], 422);
  }
  $overwrite = !empty($in['overwrite']) && (string)$in['overwrite'] !== '0';
  $res = fi_module_install_zip((string)$file['tmp_name'], FASTILIE_ROOT, $overwrite);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'module_delete') {
  if (fi_admin_role() !== 'owner') {
    fi_json(['ok' => false, 'error' => 'owner_only', 'message' => 'حذف ماژول فقط برای مالک کل (Owner) مجاز است.'], 403);
  }
  fi_require_reauth();
  if (!function_exists('fi_module_delete')) {
    fi_json(['ok' => false, 'error' => 'module_manager_missing', 'message' => 'زیرسیستم مدیریت ماژول‌ها در دسترس نیست.'], 500);
  }
  $slug = trim((string)($in['slug'] ?? ''));
  $res = fi_module_delete($slug, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'db_test') {
  $res = fi_db_test_connection($in, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'db_save') {
  fi_require_reauth();
  $res = fi_db_config_save($in, FASTILIE_ROOT);
  if (!empty($res['ok'])) {
    fi_audit_log('db_config_updated', (string)($res['driver'] ?? 'json'), [], FASTILIE_ROOT);
  }
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'db_migrate') {
  $res = fi_db_migrate(FASTILIE_ROOT);
  if (!empty($res['ok'])) {
    fi_audit_log('db_migrated', (string)($res['driver'] ?? 'json'), ['applied' => $res['applied'] ?? []], FASTILIE_ROOT);
  }
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'admin_create') {
  fi_require_reauth();
  $res = fi_rbac_create_admin($in, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'admin_update') {
  fi_require_reauth();
  $res = fi_rbac_update_admin((string)($in['username'] ?? ''), $in, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'admin_delete') {
  fi_require_reauth();
  $res = fi_rbac_delete_admin((string)($in['username'] ?? ''), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}


if ($action === 'create_backup') {
  $res = fi_backup_create(FASTILIE_ROOT, 'manual');
  fi_json($res, !empty($res['ok']) ? 200 : 500);
}

if ($action === 'download_db') {
  $drv = fi_db_driver(FASTILIE_ROOT);
  if ($drv === 'sqlite') {
    $snap = fi_db_atomic_sqlite_snapshot(FASTILIE_ROOT);
    if ($snap === null || !is_file($snap)) {
      fi_json(['ok' => false, 'error' => 'snapshot_failed', 'message' => 'ساخت نسخه اتمیک دیتابیس SQLite ناموفق بود.'], 500);
    }
    register_shutdown_function(static function () use ($snap): void { if (is_file($snap)) { @unlink($snap); } });
    fi_audit_log('db_downloaded', 'sqlite', ['size' => (int)@filesize($snap)], FASTILIE_ROOT);
    $fname = 'fastilie-db-' . gmdate('Ymd_His') . '.sqlite';
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: application/vnd.sqlite3');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    header('Content-Length: ' . (string)filesize($snap));
    $fp = fopen($snap, 'rb');
    if ($fp !== false) { while (!feof($fp)) { echo fread($fp, 65536); } fclose($fp); }
    @unlink($snap);
    exit;
  }
  if ($drv === 'mysql') {
    $pdo = fi_db(FASTILIE_ROOT);
    $cfg = fi_db_config_read(FASTILIE_ROOT);
    if ($pdo === null) fi_json(['ok' => false, 'error' => 'db_unavailable'], 500);
    $sql = fi_db_dump_sql($pdo, 'mysql', (string)($cfg['prefix'] ?? 'fi_'));
    fi_audit_log('db_downloaded', 'mysql', ['size' => strlen($sql)], FASTILIE_ROOT);
    $fname = 'fastilie-db-' . gmdate('Ymd_His') . '.sql';
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    header('Content-Length: ' . (string)strlen($sql));
    echo $sql;
    exit;
  }
  fi_json(['ok' => false, 'error' => 'json_driver', 'message' => 'درایور فعال JSON است؛ از دکمه دانلود بکاپ کامل استفاده کنید.'], 422);
}

if ($action === 'download_full_backup') {
  $res = fi_backup_create(FASTILIE_ROOT, 'owner-dl');
  if (empty($res['ok']) || empty($res['path']) || !is_file((string)$res['path'])) {
    fi_json($res, 500);
  }
  $abs = (string)$res['path'];
  register_shutdown_function(static function () use ($abs): void { if (is_file($abs)) { @unlink($abs); } });
  fi_audit_log('backup_downloaded', (string)$res['id'], ['size' => (int)($res['size'] ?? 0)], FASTILIE_ROOT);
  header('Cache-Control: private, no-store');
  header('X-Robots-Tag: noindex, nofollow');
  header('X-Content-Type-Options: nosniff');
  header('Content-Type: application/zip');
  header('Content-Disposition: attachment; filename="' . basename($abs) . '"');
  header('Content-Length: ' . (string)filesize($abs));
  $fp = fopen($abs, 'rb');
  if ($fp !== false) { while (!feof($fp)) { echo fread($fp, 65536); } fclose($fp); }
  exit;
}



if ($action === 'owner_change_password') {
  fi_require_reauth();
  $res = fi_owner_change_password((string)($in['current_password'] ?? ''), (string)($in['new_password'] ?? ''), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}



if ($action === 'security_gate_save') {
  if (function_exists('fi_require_reauth')) fi_require_reauth();
  $res = fi_security_save_login_slug((string)($in['admin_login_slug'] ?? ''), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'owner_avatar_upload') {
  if (!isset($_FILES['avatar_file']) || !is_array($_FILES['avatar_file']) || (int)($_FILES['avatar_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    fi_json(['ok' => false, 'error' => 'missing_file', 'message' => 'فایل تصویر آواتار انتخاب نشده است.'], 422);
  }
  $size = (int)($_FILES['avatar_file']['size'] ?? 0);
  if ($size <= 0 || $size > 2 * 1024 * 1024) {
    fi_json(['ok' => false, 'error' => 'file_too_large', 'message' => 'حداکثر حجم مجاز برای آواتار ۲ مگابایت است.'], 422);
  }
  $tmp = (string)$_FILES['avatar_file']['tmp_name'];
  $info = @getimagesize($tmp);
  $mime = is_array($info) ? strtolower((string)($info['mime'] ?? '')) : '';
  $extMap = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
  if (!isset($extMap[$mime])) {
    fi_json(['ok' => false, 'error' => 'invalid_image', 'message' => 'فقط فرمت‌های PNG، JPG یا WebP مجاز هستند.'], 422);
  }
  $dir = FASTILIE_ROOT . '/uploads/avatars';
  if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
    fi_json(['ok' => false, 'error' => 'mkdir_failed', 'message' => 'خطا در ایجاد پوشه ذخیره آواتار.'], 500);
  }
  $fname = 'owner_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $extMap[$mime];
  $dest = $dir . '/' . $fname;
  if (!@move_uploaded_file($tmp, $dest) && !@rename($tmp, $dest)) {
    fi_json(['ok' => false, 'error' => 'save_failed', 'message' => 'ذخیره فایل آواتار ناموفق بود.'], 500);
  }
  $relUrl = '/uploads/avatars/' . $fname;
  $cfg = fi_config(true, FASTILIE_ROOT);
  $cfg['admin_avatar'] = $relUrl;
  @file_put_contents(FASTILIE_ROOT . '/config/site.json', json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
  fi_config(true, FASTILIE_ROOT);
  fi_audit_log('owner_avatar_upload', 'profile', ['avatar' => $relUrl], FASTILIE_ROOT);
  fi_json(['ok' => true, 'avatar' => $relUrl, 'message' => 'آواتار سفارشی با موفقیت بارگذاری و ذخیره شد.']);
}

if ($action === 'owner_profile_save') {
  $dispName = trim((string)($in['owner_display_name'] ?? ''));
  if (mb_strlen($dispName) > 80) $dispName = mb_substr($dispName, 0, 80);
  $avatarIn = trim((string)($in['admin_avatar'] ?? ''));
  $allowedPresets = [
    '/assets/avatars/cat.webp', '/assets/avatars/panda.webp', '/assets/avatars/whale.webp',
    '/assets/avatars/penguin.webp', '/assets/avatars/octopus.webp', '/assets/avatars/fox.webp',
    '/assets/avatars/owl.webp', '/assets/avatars/bunny.webp',
  ];
  $validAvatar = '';
  if ($avatarIn === '' || in_array($avatarIn, $allowedPresets, true) || preg_match('#^/uploads/avatars/[a-zA-Z0-9._-]+\.(png|jpe?g|webp)$#i', $avatarIn)) {
    $validAvatar = $avatarIn;
  } else {
    fi_json(['ok' => false, 'error' => 'invalid_avatar', 'message' => 'مسیر آواتار انتخاب‌شده معتبر نیست.'], 422);
  }
  $newUser = trim((string)($in['owner_username'] ?? ''));
  $newSlug = trim((string)($in['admin_login_slug'] ?? ''));
  $curUser = function_exists('fi_owner_username') ? fi_owner_username(FASTILIE_ROOT) : 'owner';
  $curSec = function_exists('fi_security_read') ? fi_security_read(FASTILIE_ROOT) : ['admin_login_slug' => ''];
  $curSlug = trim((string)($curSec['admin_login_slug'] ?? ''));
  $sensChanged = ($newUser !== '' && $newUser !== $curUser) || ($newSlug !== $curSlug);
  if ($sensChanged && function_exists('fi_require_reauth')) {
    fi_require_reauth();
  }
  if ($newUser !== '' && $newUser !== $curUser) {
    $ru = fi_owner_save_username($newUser, FASTILIE_ROOT);
    if (empty($ru['ok'])) fi_json($ru, 422);
  }
  if ($newSlug !== $curSlug) {
    $rs = fi_security_save_login_slug($newSlug, FASTILIE_ROOT);
    if (empty($rs['ok'])) fi_json($rs, 422);
  }
  $cfg = fi_config(true, FASTILIE_ROOT);
  $cfg['owner_display_name'] = $dispName;
  $cfg['admin_avatar'] = $validAvatar;
  @file_put_contents(FASTILIE_ROOT . '/config/site.json', json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
  fi_config(true, FASTILIE_ROOT);
  fi_audit_log('owner_profile_save', 'profile', ['display_name' => $dispName, 'avatar' => $validAvatar], FASTILIE_ROOT);
  fi_json([
    'ok' => true,
    'owner_display_name' => $dispName,
    'admin_avatar' => $validAvatar,
    'owner_username' => $newUser !== '' ? $newUser : $curUser,
    'admin_login_slug' => $newSlug,
    'message' => 'پروفایل مالک و تنظیمات مسیر ورود با موفقیت ذخیره شد.',
  ]);
}

if ($action === 'owner_username_save') {
  if (function_exists('fi_require_reauth')) fi_require_reauth();
  $res = fi_owner_save_username((string)($in['username'] ?? ''), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'maintenance_set') {
  fi_json(fi_maintenance_set(!empty($in['enabled']), (string)($in['message'] ?? ''), FASTILIE_ROOT, (string)($in['eta'] ?? '')));
}

if ($action === 'restore_backup') {
  fi_require_reauth();
  if (!isset($_FILES['backup_zip']) || !is_array($_FILES['backup_zip']) || (int)$_FILES['backup_zip']['error'] !== UPLOAD_ERR_OK) {
    fi_json(['ok' => false, 'error' => 'missing_file', 'message' => 'فایل ZIP بکاپ انتخاب نشده است.'], 422);
  }
  $res = fi_backup_restore_zip((string)$_FILES['backup_zip']['tmp_name'], FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

fi_json(['ok' => false, 'error' => 'unknown_action'], 400);
