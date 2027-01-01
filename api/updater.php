<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';
require_once dirname(__DIR__) . '/updater.php';

fi_require_admin();
if (fi_admin_role() !== 'owner') {
  fi_json(['ok' => false, 'error' => 'owner_only', 'message' => 'فقط مالک اصلی سایت مجاز به بروزرسانی هسته است.'], 403);
}

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'GET') {
  if (isset($_GET['repo']) && trim((string)$_GET['repo']) !== '' && !fi_updater_is_allowed_repo((string)$_GET['repo'])) {
    fi_json(['ok' => false, 'error' => 'disallowed_repo', 'message' => 'مخزن درخواستی مجاز نیست؛ فقط مخزن رسمی فستی‌لای مجاز است.'], 403);
  }
  if (($_GET['mode'] ?? '') === 'cached') {
    $res = fi_updater_check_cached(FASTILIE_ROOT, false);
    fi_json([
      'ok' => !empty($res['ok']),
      'cached' => !empty($res['cached']),
      'current_version' => (string)($res['current_version'] ?? FASTILIE_VERSION),
      'latest_version' => (string)($res['latest_version'] ?? ''),
      'has_update' => !empty($res['has_update']),
    'is_ahead' => !empty($res['is_ahead']),
    'relation' => (string)($res['relation'] ?? (!empty($res['has_update']) ? 'update_available' : 'up_to_date')),
      'checked_at' => (int)($res['checked_at'] ?? 0),
      'html_url' => (string)($res['html_url'] ?? ''),
    ], 200);
  }
  $res = fi_updater_check_cached(FASTILIE_ROOT, true);
  $res['backups'] = fi_updater_list_backups(FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 502);
}

if ($method !== 'POST') {
  fi_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

fi_verify_csrf();
$ct = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
$in = str_contains($ct, 'application/json') ? (fi_read_json_body(1048576, true) ?? []) : $_POST;
$action = (string)($in['action'] ?? (isset($_FILES['update_zip']) ? 'upload_zip' : ''));

if (isset($in['repo']) && trim((string)$in['repo']) !== '' && !fi_updater_is_allowed_repo((string)$in['repo'])) {
  fi_json(['ok' => false, 'error' => 'disallowed_repo', 'message' => 'مخزن درخواستی مجاز نیست؛ فقط مخزن رسمی فستی‌لای مجاز است.'], 403);
}

// Re-auth gate for applying core updates
if (in_array($action, ['apply_staged', 'upload_zip', 'install_github'], true) && function_exists('fi_require_reauth')) {
  fi_require_reauth();
}

if ($action === 'stage_zip') {
  $f = $_FILES['update_zip'] ?? null;
  if (!is_array($f) || (int)($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    fi_json(['ok' => false, 'error' => 'upload_failed', 'message' => 'فایل ZIP دریافت نشد یا حجم آن بیش از حد مجاز سرور است.'], 422);
  }
  $tmp = (string)($f['tmp_name'] ?? '');
  $orig = (string)($f['name'] ?? 'update.zip');
  if ($tmp === '' || !is_uploaded_file($tmp) || strtolower(pathinfo($orig, PATHINFO_EXTENSION)) !== 'zip') {
    fi_json(['ok' => false, 'error' => 'invalid_zip', 'message' => 'فقط فایل معتبر با پسوند .zip مجاز است.'], 422);
  }
  $za = new ZipArchive();
  if ($za->open($tmp) !== true) {
    fi_json(['ok' => false, 'error' => 'corrupt_zip', 'message' => 'فایل ZIP خراب است یا قابل خواندن نیست.'], 422);
  }
  $numFiles = $za->numFiles;
  if ($numFiles < 1) {
    $za->close();
    fi_json(['ok' => false, 'error' => 'empty_zip', 'message' => 'فایل ZIP خالی است.'], 422);
  }
  $topDirs = [];
  $entries = [];
  for ($i = 0; $i < $numFiles; $i++) {
    $raw = (string)$za->getNameIndex($i);
    if ($raw === '' || str_ends_with($raw, '/')) continue;
    $norm = ltrim(str_replace('\\', '/', $raw), '/');
    if (str_contains($norm, '..') || str_contains($norm, "\0")) {
      $za->close();
      fi_json(['ok' => false, 'error' => 'unsafe_zip_path', 'message' => 'مسیر ناامن در فایل ZIP شناسایی شد؛ آپلود رد شد.'], 422);
    }
    $st = $za->statIndex($i);
    if (is_array($st) && (((int)($st['external_attributes'] ?? 0) >> 16) & 0170000) === 0120000) {
      $za->close();
      fi_json(['ok' => false, 'error' => 'symlink_blocked', 'message' => 'لینک سمبولیک در فایل ZIP مجاز نیست؛ آپلود رد شد.'], 422);
    }
    $parts = explode('/', $norm);
    if (count($parts) > 1) $topDirs[$parts[0]] = true; else $topDirs['__root__'] = true;
    $entries[] = $norm;
  }
  $za->close();
  $stripPrefix = (count($topDirs) === 1 && !isset($topDirs['__root__'])) ? (array_key_first($topDirs) . '/') : '';
  $validCore = false;
  $coreCount = 0;
  foreach ($entries as $norm) {
    $rel = ($stripPrefix !== '' && str_starts_with($norm, $stripPrefix)) ? substr($norm, strlen($stripPrefix)) : $norm;
    if (!fi_updater_is_core_path($rel)) continue;
    if ($rel === 'core.php' || $rel === 'site-staging.php' || str_starts_with($rel, 'admin/') || str_starts_with($rel, 'modules/')) $validCore = true;
    $coreCount++;
  }
  if (!$validCore || $coreCount < 1) {
    fi_json(['ok' => false, 'error' => 'not_fastilie_pkg', 'message' => 'این فایل ZIP بسته بروزرسانی معتبر Fastilie نیست (فایل‌های هسته فستی‌لای در آن یافت نشد).'], 422);
  }
  $tmpDir = FASTILIE_ROOT . '/storage/tmp';
  if (!is_dir($tmpDir)) @mkdir($tmpDir, 0750, true);
  foreach (glob($tmpDir . '/staged_*.zip') ?: [] as $old) {
    if (@filemtime($old) < time() - 3600) @unlink($old);
  }
  $stageId = bin2hex(random_bytes(6));
  $dest = $tmpDir . '/staged_' . $stageId . '.zip';
  if (!@move_uploaded_file($tmp, $dest)) {
    fi_json(['ok' => false, 'error' => 'stage_failed', 'message' => 'ذخیره موقت فایل آپلودشده روی هاست ناموفق بود.'], 500);
  }
  fi_json([
    'ok' => true,
    'stage_id' => $stageId,
    'filename' => $orig,
    'size' => (int)@filesize($dest),
    'sha256' => (string)@hash_file('sha256', $dest),
    'files_count' => $numFiles,
    'message' => 'آپلود کامل شد و بسته ZIP تأیید شد. اکنون روی «نصب بروزرسانی» کلیک کنید.',
  ]);
}

if ($action === 'apply_staged') {
  $stageId = trim((string)($in['stage_id'] ?? ''));
  $expectedSha = trim((string)($in['sha256'] ?? ''));
  if ($expectedSha !== '' && !preg_match('/^[a-fA-F0-9]{64}$/', $expectedSha)) {
    fi_json(['ok' => false, 'error' => 'sha256_invalid', 'message' => 'فرمت چک‌سام SHA-256 معتبر نیست (باید ۶۴ کاراکتر هگز باشد یا خالی بماند).'], 422);
  }
  if (!preg_match('/^[a-f0-9]{12}$/', $stageId)) {
    fi_json(['ok' => false, 'error' => 'invalid_stage', 'message' => 'بسته آپلودشده معتبر نیست. لطفاً دوباره فایل ZIP را آپلود کنید.'], 422);
  }
  $staged = FASTILIE_ROOT . '/storage/tmp/staged_' . $stageId . '.zip';
  if (!is_file($staged)) {
    fi_json(['ok' => false, 'error' => 'stage_expired', 'message' => 'بسته آپلودشده منقضی شده است. لطفاً دوباره آپلود کنید.'], 404);
  }
  try {
    $res = fi_updater_apply_zip($staged, FASTILIE_ROOT, $expectedSha, $expectedSha !== '');
  } finally {
    @unlink($staged);
  }
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'upload_zip') {
  $f = $_FILES['update_zip'] ?? null;
  if (!is_array($f) || (int)($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    fi_json(['ok' => false, 'error' => 'upload_failed', 'message' => 'فایل ZIP بروزرسانی دریافت نشد یا حجم آن بیش از حد مجاز سرور است.'], 422);
  }
  $tmp = (string)($f['tmp_name'] ?? '');
  $orig = (string)($f['name'] ?? 'update.zip');
  if ($tmp === '' || !is_uploaded_file($tmp) || strtolower(pathinfo($orig, PATHINFO_EXTENSION)) !== 'zip') {
    fi_json(['ok' => false, 'error' => 'invalid_zip', 'message' => 'فقط فایل معتبر با پسوند .zip مجاز است.'], 422);
  }
  $manualSha = trim((string)($in['sha256'] ?? ''));
  if ($manualSha !== '' && !preg_match('/^[a-fA-F0-9]{64}$/', $manualSha)) {
    fi_json(['ok' => false, 'error' => 'sha256_invalid', 'message' => 'فرمت چک‌سام SHA-256 معتبر نیست (باید ۶۴ کاراکتر هگز باشد یا خالی بماند).'], 422);
  }
  $res = fi_updater_apply_zip($tmp, FASTILIE_ROOT, $manualSha, $manualSha !== '');
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'install_github') {
  $chk = fi_updater_check_github(fi_updater_allowed_repo());
  if (empty($chk['ok']) || empty($chk['download_url'])) {
    fi_json(['ok' => false, 'error' => 'github_unavailable', 'message' => $chk['message'] ?? 'بسته بروزرسانی در GitHub پیدا نشد.'], 502);
  }
  $expectedSha = trim((string)($chk['sha256'] ?? ''));
  if ($expectedSha === '' && !empty($chk['sha256_url'])) {
    $sr = fi_updater_http_get((string)$chk['sha256_url'], 15);
    if (!empty($sr['ok']) && preg_match('/\b([a-fA-F0-9]{64})\b/', (string)$sr['body'], $sm)) {
      $expectedSha = strtolower($sm[1]);
    }
  }
  $dl = fi_updater_http_get((string)$chk['download_url'], 60, 'application/octet-stream');
  if (empty($dl['ok'])) fi_json($dl, 502);

  $tmpDir = FASTILIE_ROOT . '/storage/tmp';
  if (!is_dir($tmpDir)) @mkdir($tmpDir, 0750, true);
  $tmpZip = $tmpDir . '/gh_upd_' . bin2hex(random_bytes(5)) . '.zip';
  if (@file_put_contents($tmpZip, (string)$dl['body'], LOCK_EX) === false) {
    fi_json(['ok' => false, 'error' => 'write_tmp_failed', 'message' => 'ذخیره فایل موقت بروزرسانی ناموفق بود.'], 500);
  }
  try {
    $res = fi_updater_apply_zip($tmpZip, FASTILIE_ROOT, $expectedSha, $expectedSha !== '');
  } finally {
    @unlink($tmpZip);
  }
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

fi_json(['ok' => false, 'error' => 'unknown_action', 'message' => 'عملیات درخواستی نامعتبر است.'], 400);
