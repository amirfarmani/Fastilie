<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';

fi_require_admin();
fi_require_perm('site');

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
  $state = fi_site_read_state(FASTILIE_ROOT);
  fi_json([
    'ok' => true,
    'active' => $state['active'],
    'staging' => $state['staging'],
    'backups' => $state['backups'],
    'limits' => [
      'max_zip_bytes' => FASTILIE_MAX_ZIP_BYTES,
      'max_unzip_bytes' => FASTILIE_MAX_UNZIP_BYTES,
      'max_files' => FASTILIE_MAX_ZIP_FILES,
      'zip_extension' => class_exists(ZipArchive::class),
    ],
  ]);
}

if ($method !== 'POST') {
  fi_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

fi_verify_csrf();

// Determine action from multipart form or JSON body
$contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
if (str_contains($contentType, 'application/json')) {
  $in = fi_read_json_body(1048576, true);
  if (!is_array($in)) {
    fi_json(['ok' => false, 'error' => 'invalid_json', 'message' => 'بدنه درخواست JSON نامعتبر است.'], 400);
  }
  $action = (string)($in['action'] ?? '');
} else {
  $in = $_POST;
  $action = (string)($_POST['action'] ?? (isset($_FILES['site_zip']) ? 'upload' : ''));
}

if ($action === 'upload') {
  if (fi_admin_role() !== 'owner') { fi_json(['ok' => false, 'error' => 'owner_only', 'message' => 'آپلود فایل HTML خام یا بسته ZIP قالب فقط برای مالک اصلی سایت مجاز است.'], 403); }
  if (!isset($_FILES['site_zip']) || !is_array($_FILES['site_zip'])) {
    fi_json(['ok' => false, 'error' => 'missing_file', 'message' => 'فایل ZIP انتخاب نشده است.'], 400);
  }
  $f = $_FILES['site_zip'];
  $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
  if ($err !== UPLOAD_ERR_OK) {
    $msg = match ($err) {
      UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'حجم فایل ZIP از محدودیت آپلود سرور بیشتر است.',
      UPLOAD_ERR_PARTIAL => 'آپلود فایل ناقص انجام شد. دوباره تلاش کنید.',
      UPLOAD_ERR_NO_FILE => 'هیچ فایلی انتخاب نشده است.',
      default => 'خطا در دریافت فایل آپلودشده روی سرور.',
    };
    fi_json(['ok' => false, 'error' => 'upload_failed', 'message' => $msg], 422);
  }
  $tmpName = (string)($f['tmp_name'] ?? '');
  $origName = (string)($f['name'] ?? 'site.zip');
  if ($tmpName === '' || !is_uploaded_file($tmpName)) {
    fi_json(['ok' => false, 'error' => 'invalid_upload', 'message' => 'فایل آپلودشده معتبر نیست.'], 400);
  }
  if (strtolower(pathinfo($origName, PATHINFO_EXTENSION)) !== 'zip') {
    fi_json(['ok' => false, 'error' => 'invalid_extension', 'message' => 'فقط فایل با پسوند .zip مجاز است.'], 422);
  }

  $res = fi_site_stage_zip($tmpName, $origName, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'publish') {
  $res = fi_site_publish_staging(FASTILIE_ROOT);
  $status = !empty($res['ok']) ? 200 : (in_array((string)($res['error'] ?? ''), ['no_staging', 'staging_missing'], true) ? 404 : 500);
  fi_json($res, $status);
}

if ($action === 'discard') {
  $res = fi_site_discard_staging(FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 500);
}

if ($action === 'rollback') {
  $backupId = (string)($in['backup_id'] ?? '');
  if ($backupId === '') {
    fi_json(['ok' => false, 'error' => 'missing_backup_id', 'message' => 'شناسه نسخه بکاپ مشخص نشده است.'], 400);
  }
  $res = fi_site_rollback($backupId, FASTILIE_ROOT);
  $status = !empty($res['ok']) ? 200 : (in_array((string)($res['error'] ?? ''), ['invalid_backup_id', 'backup_not_found', 'backup_dir_missing'], true) ? 404 : 500);
  fi_json($res, $status);
}

// Theme Bridge: safe brand/menu/footer sync from index.html | همگام‌سازی امن هدر، منو و فوتر از index.html
if ($action === 'sync_brand_shell') {
  $res = fi_theme_bridge_sync(FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'reset_brand_shell') {
  $res = fi_theme_bridge_reset(FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 500);
}

if ($action === 'site_general_save') {
  fi_require_perm('site');
  $cfg = fi_config();
  $brandName = trim((string)($in['brand_name'] ?? ($cfg['brand']['name'] ?? '')));
  $tagline = trim((string)($in['tagline'] ?? ($cfg['brand']['tagline'] ?? '')));
  $currency = trim((string)($in['currency'] ?? ($cfg['brand']['currency'] ?? 'تومان')));
  $logoUrl = trim((string)($in['logo_url'] ?? ($cfg['brand']['logo'] ?? '')));
  $showContact = !empty($in['show_footer_contact']);
  $hasMaintKey = array_key_exists('maintenance_enabled', $in);
  $maintEnabled = !empty($in['maintenance_enabled']);

  if (!is_array($cfg['brand'] ?? null)) $cfg['brand'] = [];
  if ($brandName !== '') $cfg['brand']['name'] = mb_substr($brandName, 0, 120);
  $cfg['brand']['tagline'] = mb_substr($tagline, 0, 300);
  $cfg['brand']['currency'] = in_array($currency, ['تومان', 'ریال'], true) ? $currency : 'تومان';
  if ($logoUrl === '' || str_starts_with($logoUrl, '/')) {
    $cfg['brand']['logo'] = $logoUrl;
  }
  $cfg['brand']['show_footer_contact'] = $showContact;

  $cfgPath = FASTILIE_ROOT . '/config/site.json';
  if (function_exists('fi_atomic_write')) {
    fi_atomic_write($cfgPath, json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
  } else {
    file_put_contents($cfgPath, json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
  }
  if ($hasMaintKey && function_exists('fi_maintenance_write') && function_exists('fi_maintenance_read')) {
    $mCur = fi_maintenance_read(FASTILIE_ROOT);
    $mCur['enabled'] = $maintEnabled;
    fi_maintenance_write($mCur, FASTILIE_ROOT);
  }
  fi_json(['ok' => true, 'message' => 'تنظیمات سایت با موفقیت ذخیره شد.']);
}

fi_json(['ok' => false, 'error' => 'unknown_action', 'message' => 'عملیات درخواستی معتبر نیست.'], 400);
