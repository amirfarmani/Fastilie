<?php
declare(strict_types=1);

require dirname(__DIR__) . '/core.php';
require_once dirname(__DIR__) . '/ai-sync-manager.php';

fi_require_admin();
fi_require_perm('content');

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'GET') {
  $action = (string)($_GET['action'] ?? 'overview');

  if ($action === 'overview') {
    fi_json([
      'ok' => true,
      'pages' => fi_ai_sync_list_pages(FASTILIE_ROOT),
      'counts' => fi_ai_sync_scope_counts(FASTILIE_ROOT),
      'zip_supported' => class_exists(ZipArchive::class),
      'snapshots' => fi_ai_sync_list_snapshots(FASTILIE_ROOT),
    ]);
  }

  if ($action === 'export') {
    $includePages = !isset($_GET['include_pages']) || (string)$_GET['include_pages'] !== '0';
    $includeBlog = !isset($_GET['include_blog']) || (string)$_GET['include_blog'] !== '0';
    $includeReviews = isset($_GET['include_reviews']) && (string)$_GET['include_reviews'] === '1';
    $includeCampaigns = isset($_GET['include_campaigns']) && (string)$_GET['include_campaigns'] === '1';
    $includeShop = isset($_GET['include_shop']) && (string)$_GET['include_shop'] === '1';
    $includeCollections = isset($_GET['include_collections']) && (string)$_GET['include_collections'] === '1';
    $includeImages = isset($_GET['include_images']) && (string)$_GET['include_images'] === '1';
    $pagesRaw = trim((string)($_GET['pages'] ?? ''));
    $selectedPages = $pagesRaw !== '' ? array_values(array_filter(array_map('trim', explode(',', $pagesRaw)))) : [];

    $opts = [
      'include_pages' => $includePages,
      'include_blog' => $includeBlog,
      'include_reviews' => $includeReviews,
      'include_campaigns' => $includeCampaigns,
      'include_shop' => $includeShop,
      'include_collections' => $includeCollections,
      'include_images' => $includeImages,
      'pages' => $selectedPages,
    ];
    $stamp = gmdate('Ymd-His');

    if ($includeImages) {
      $res = fi_ai_sync_export_zip($opts, FASTILIE_ROOT);
      if (empty($res['ok'])) fi_json($res, 422);
      $zipPath = (string)$res['zip_path'];
      header('Content-Type: application/zip');
      header('Content-Disposition: attachment; filename="fastilie-ai-pack-' . $stamp . '.zip"');
      header('Content-Length: ' . (string)(filesize($zipPath) ?: 0));
      header('X-Content-Type-Options: nosniff');
      readfile($zipPath);
      if (is_file($zipPath)) unlink($zipPath);
      exit;
    }

    $built = fi_ai_sync_build_pack($opts, FASTILIE_ROOT);
    $json = json_encode($built['pack'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($json === false) fi_json(['ok' => false, 'error' => 'json_encode_failed', 'message' => 'خطا در تولید فایل JSON.'], 500);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="fastilie-ai-pack-' . $stamp . '.json"');
    header('Content-Length: ' . (string)strlen($json));
    header('X-Content-Type-Options: nosniff');
    echo $json;
    exit;
  }

  fi_json(['ok' => false, 'error' => 'unknown_action'], 400);
}

if ($method !== 'POST') fi_json(['ok' => false, 'error' => 'method_not_allowed'], 405);

fi_verify_csrf();

$ct = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
$isJsonBody = str_contains($ct, 'application/json');
$input = $isJsonBody ? fi_read_json_body(FASTILIE_AI_SYNC_MAX_JSON_BYTES, false) : $_POST;
if (!is_array($input)) $input = [];

$action = (string)($input['action'] ?? '');

if ($action === 'rollback') {
  $snapId = trim((string)($input['snapshot_id'] ?? ''));
  $res = fi_ai_sync_rollback_snapshot($snapId, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'apply_chunk') {
  $jobId = trim((string)($input['job_id'] ?? ''));
  $idempKey = trim((string)($input['idempotency_key'] ?? ''));
  $chunkSize = isset($input['chunk_size']) ? (int)$input['chunk_size'] : 15;
  $res = fi_ai_sync_apply_job_chunk($jobId, ['idempotency_key' => $idempKey, 'chunk_size' => $chunkSize], FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'analyze' || $action === 'apply') {
  $allowDeletes = !empty($input['allow_deletes']) && (string)$input['allow_deletes'] !== '0' && (string)$input['allow_deletes'] !== 'false';

  // Single-upload apply via staged job_id (eliminates double upload)
  if ($action === 'apply' && !empty($input['job_id']) && is_string($input['job_id'])) {
    $jobId = trim($input['job_id']);
    $idempKey = trim((string)($input['idempotency_key'] ?? ''));
    $res = ['ok' => false, 'error' => 'apply_failed'];
    for ($step = 0; $step < 200; $step++) {
      $res = fi_ai_sync_apply_job_chunk($jobId, ['idempotency_key' => $idempKey, 'chunk_size' => 25], FASTILIE_ROOT);
      if (empty($res['ok']) || !empty($res['done'])) break;
    }
    fi_json($res, !empty($res['ok']) ? 200 : 422);
  }

  $stage = ($action === 'analyze') ? fi_ai_sync_create_stage_dir(FASTILIE_ROOT) : null;
  $stageDir = (is_array($stage) && !empty($stage['ok'])) ? (string)$stage['job_dir'] : null;
  $parsed = null;

  if (isset($_FILES['pack_file']) && is_array($_FILES['pack_file']) && (int)($_FILES['pack_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $err = (int)($_FILES['pack_file']['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($stageDir !== null && $err !== UPLOAD_ERR_OK) fi_ai_sync_rmdir_recursive($stageDir);
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
      fi_json(['ok' => false, 'error' => 'upload_too_large', 'message' => 'حجم فایل از سقف آپلود PHP سرور بیشتر است (upload_max_filesize).'], 413);
    }
    if ($err !== UPLOAD_ERR_OK) fi_json(['ok' => false, 'error' => 'upload_error', 'message' => 'خطا در آپلود فایل (کد ' . $err . ').'], 400);
    $tmpPath = (string)($_FILES['pack_file']['tmp_name'] ?? '');
    $origName = (string)($_FILES['pack_file']['name'] ?? 'pack.json');
    if (!is_uploaded_file($tmpPath)) {
      if ($stageDir !== null) fi_ai_sync_rmdir_recursive($stageDir);
      fi_json(['ok' => false, 'error' => 'invalid_upload'], 400);
    }
    $parsed = fi_ai_sync_parse_upload($tmpPath, $origName, false, $stageDir);
  } elseif (isset($input['raw_json']) && is_string($input['raw_json']) && trim($input['raw_json']) !== '') {
    $parsed = fi_ai_sync_parse_upload($input['raw_json'], 'pack.json', true, $stageDir);
  } else {
    if ($stageDir !== null) fi_ai_sync_rmdir_recursive($stageDir);
    fi_json(['ok' => false, 'error' => 'missing_input', 'message' => 'لطفاً فایل pack.json / ZIP را انتخاب کنید یا متن JSON را جای‌گذاری نمایید.'], 422);
  }

  if (empty($parsed['ok'])) {
    if ($stageDir !== null) fi_ai_sync_rmdir_recursive($stageDir);
    fi_json($parsed, 422);
  }

  if ($action === 'analyze') {
    $analysis = fi_ai_sync_analyze_pack($parsed['pack'], $parsed['images'], ['allow_deletes' => $allowDeletes], FASTILIE_ROOT);
    $warnings = array_values(array_unique(array_merge((array)($parsed['warnings'] ?? []), (array)($analysis['warnings'] ?? []))));
    $analysis['warnings'] = $warnings;
    $jobId = null;
    $totalTasks = 0;
    if (is_array($stage) && !empty($stage['ok'])) {
      $staged = fi_ai_sync_stage_job((string)$stage['job_id'], (string)$stage['job_dir'], $parsed, $analysis, ['allow_deletes' => $allowDeletes], FASTILIE_ROOT);
      if (!empty($staged['ok'])) {
        $jobId = (string)$staged['job_id'];
        $totalTasks = (int)($staged['total_tasks'] ?? 0);
      }
    }
    fi_json([
      'ok' => true,
      'job_id' => $jobId,
      'total_tasks' => $totalTasks,
      'summary' => $analysis['summary'],
      'diffs' => $analysis['diffs'],
      'warnings' => $warnings,
    ]);
  }

  $res = fi_ai_sync_apply_pack($parsed['pack'], $parsed['images'], ['allow_deletes' => $allowDeletes], FASTILIE_ROOT);
  if (!empty($res['ok'])) $res['snapshots'] = fi_ai_sync_list_snapshots(FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

fi_json(['ok' => false, 'error' => 'unknown_action'], 400);
