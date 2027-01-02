<?php
declare(strict_types=1);

/**
 * Admin-only CSRF-protected AJAX endpoints for Fastilie WordPress Importer.
 * Actions: upload, test_connection, dry_run, run_batch, retry_failed, status, report.
 */

require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('wp-migrator', 'api', FASTILIE_ROOT);
require_once __DIR__ . '/engine.php';

if (!fi_logged_in()) {
  fi_json(['ok' => false, 'error' => 'forbidden', 'message' => 'برای دسترسی به این بخش باید به‌عنوان مدیر وارد شوید.'], 403);
}
fi_require_perm('settings');

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
  $action = (string)($_GET['action'] ?? 'status');
  if ($action === 'elementor_pages') {
    fi_json(['ok' => true, 'pages' => fi_wpm_list_elementor_pages(FASTILIE_ROOT)]);
  }
  if ($action === 'sync_state') {
    $latestRest = fi_wpm_sync_state_latest(FASTILIE_ROOT, 'rest');
    $latestAny = $latestRest ?? fi_wpm_sync_state_latest(FASTILIE_ROOT);
    $deltaHistory = fi_wpm_delta_history_read(FASTILIE_ROOT, 20);
    fi_json(['ok' => true, 'latest_rest' => $latestRest, 'latest' => $latestAny, 'delta_history' => $deltaHistory]);
  }
  if ($action === 'elementor_prompt') {
    $slug = trim((string)($_GET['slug'] ?? ''));
    $rec = $slug !== '' ? fi_wpm_read_elementor_page($slug, FASTILIE_ROOT) : null;
    if ($rec === null) {
      fi_json(['ok' => false, 'error' => 'not_found', 'message' => 'برگه المنتور مورد نظر یافت نشد.'], 404);
    }
    $tokens = (!empty($rec['design_tokens']) && is_array($rec['design_tokens'])) ? $rec['design_tokens'] : fi_wpm_read_design_tokens(FASTILIE_ROOT);
    $prompt = fi_wpm_build_elementor_prompt($rec, '', $tokens);
    if (!empty($_GET['download'])) {
      $fname = 'fastilie-elementor-prompt-' . fi_wpm_elementor_file_key((string)($rec['slug'] ?? $slug)) . '.txt';
      header('Content-Type: text/plain; charset=utf-8');
      header('Content-Disposition: attachment; filename="' . $fname . '"');
      echo $prompt;
      exit;
    }
    fi_json(['ok' => true, 'slug' => (string)($rec['slug'] ?? $slug), 'title' => (string)($rec['title'] ?? ''), 'prompt' => $prompt]);
  }
  if ($action === 'list_jobs') {
    $conn = fi_wpm_conn_read(FASTILIE_ROOT);
    fi_json([
      'ok' => true,
      'jobs' => fi_wpm_list_jobs(FASTILIE_ROOT, 20),
      'connection' => [
        'site_url' => $conn['site_url'],
        'has_token' => $conn['token'] !== '',
        'saved_at' => $conn['saved_at'],
      ],
    ]);
  }
  if ($action === 'get_job') {
    $gid = trim((string)($_GET['job_id'] ?? ''));
    $gjob = fi_wpm_job_read($gid, FASTILIE_ROOT);
    if ($gjob === null) {
      fi_json(['ok' => false, 'error' => 'job_not_found', 'message' => 'گزارش موردنظر یافت نشد.'], 404);
    }
    $failedSafe = [];
    foreach ((array)($gjob['failed'] ?? []) as $f) {
      if (!is_array($f)) continue;
      $failedSafe[] = [
        'entity' => (string)($f['entity'] ?? ''),
        'id' => (string)($f['id'] ?? ''),
        'error' => (string)($f['error'] ?? ''),
      ];
    }
    fi_json([
      'ok' => true,
      'job' => [
        'job_id' => (string)($gjob['job_id'] ?? ''),
        'source_type' => (string)($gjob['source_type'] ?? ''),
        'site_url' => (string)($gjob['site_url'] ?? ''),
        'status' => (string)($gjob['status'] ?? ''),
        'created_at' => (string)($gjob['created_at'] ?? ''),
        'updated_at' => (string)($gjob['updated_at'] ?? ''),
        'stats' => is_array($gjob['stats'] ?? null) ? $gjob['stats'] : [],
        'logs' => is_array($gjob['logs'] ?? null) ? $gjob['logs'] : [],
        'failed' => $failedSafe,
        'options' => is_array($gjob['options'] ?? null) ? $gjob['options'] : [],
      ],
    ]);
  }
  $jobId = trim((string)($_GET['job_id'] ?? ''));
  $job = fi_wpm_job_read($jobId, FASTILIE_ROOT);
  if ($job === null) {
    fi_json(['ok' => false, 'error' => 'job_not_found', 'message' => 'نشست مهاجرت یافت نشد.'], 404);
  }
  if ($action === 'report') {
    $summary = fi_wpm_build_migration_report($job, FASTILIE_ROOT, true);
    if (!empty($_GET['download'])) {
      header('Content-Type: application/json; charset=utf-8');
      header('Content-Disposition: attachment; filename="fastilie-wp-migration-report-' . $job['job_id'] . '.json"');
      echo json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
      exit;
    }
    fi_json(['ok' => true, 'report' => $summary]);
  }
  fi_json([
    'ok' => true,
    'status' => $job['status'],
    'progress' => $job['progress'],
    'stats' => $job['stats'],
    'failed_count' => count($job['failed'] ?? []),
    'elementor_drafts' => $job['elementor_drafts'] ?? [],
    'password_reset_customers' => (int)($job['password_reset_customers'] ?? 0),
  ]);
}

if ($method !== 'POST') {
  fi_json(['ok' => false, 'error' => 'method_not_allowed', 'message' => 'متد درخواست مجاز نیست.'], 405);
}

fi_verify_csrf();

$ct = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
$in = str_contains($ct, 'application/json') ? fi_read_json_body(1048576, true) : $_POST;
$action = trim((string)($in['action'] ?? ($_GET['action'] ?? '')));

if ($action === 'upload') {
  if (!isset($_FILES['file']) || !is_array($_FILES['file']) || (int)($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    fi_json(['ok' => false, 'error' => 'upload_failed', 'message' => 'آپلود فایل ZIP ناموفق بود یا فایلی انتخاب نشده است.'], 422);
  }
  $origName = strtolower((string)($_FILES['file']['name'] ?? ''));
  if (!str_ends_with($origName, '.zip')) {
    fi_json(['ok' => false, 'error' => 'not_zip', 'message' => 'فقط فایل با پسوند .zip مجاز است.'], 422);
  }
  $tmpPath = (string)($_FILES['file']['tmp_name'] ?? '');
  $res = fi_wpm_init_zip_job($tmpPath, FASTILIE_ROOT);
  if (!$res['ok']) {
    fi_json($res, 422);
  }
  fi_json($res);
}

if ($action === 'test_connection') {
  $siteUrl = trim((string)($in['site_url'] ?? ''));
  $token = trim((string)($in['token'] ?? ''));
  if ($token === '') {
    $savedConn = fi_wpm_conn_read(FASTILIE_ROOT);
    if ($savedConn['token'] !== '' && ($siteUrl === '' || rtrim($siteUrl, '/') === rtrim($savedConn['site_url'], '/'))) {
      $token = $savedConn['token'];
      if ($siteUrl === '') $siteUrl = $savedConn['site_url'];
    }
  }
  if ($siteUrl === '') {
    fi_json(['ok' => false, 'error' => 'missing_url', 'message' => 'آدرس سایت وردپرس الزامی است.'], 422);
  }
  $res = fi_wpm_fetch_rest_manifest($siteUrl, $token);
  if (!$res['ok']) {
    fi_json($res, 422);
  }
  $manifest = $res['manifest'];
  $currInfo = fi_wpm_detect_currency_info($manifest, FASTILIE_ROOT);
  $manifest['currency_info'] = $currInfo;
  if ((int)($manifest['counts']['product_categories'] ?? 0) > 0 && empty($manifest['product_categories_preview'])) {
    $catFetch = fi_wpm_fetch_rest_page(['rest_url' => rtrim($siteUrl, '/'), 'rest_token' => $token], 'product_categories', 1, 50);
    if (!empty($catFetch['ok']) && !empty($catFetch['items']) && is_array($catFetch['items'])) {
      $catPreview = [];
      foreach ($catFetch['items'] as $cat) {
        $cid = trim((string)($cat['id'] ?? ''));
        $cname = trim((string)($cat['name'] ?? ''));
        if ($cid !== '' && $cname !== '') {
          $catPreview[] = ['id' => $cid, 'name' => $cname];
        }
      }
      if ($catPreview) {
        $manifest['product_categories_preview'] = $catPreview;
      }
    }
  }
  $job = fi_wpm_job_create([
    'currency_info' => $currInfo,
    'source_type' => 'rest',
    'site_url' => (string)$manifest['site_url'],
    'site_hash' => fi_wpm_site_hash((string)$manifest['site_url']),
    'manifest' => $manifest,
    'design_tokens' => (!empty($manifest['design_tokens']) && is_array($manifest['design_tokens']))
      ? (array)fi_wpm_rewrite_blocks_recursive($manifest['design_tokens'], [])
      : [],
    'rest_url' => rtrim($siteUrl, '/'),
    'rest_token' => $token,
  ], FASTILIE_ROOT);
  if (!empty($job['design_tokens']) && is_array($job['design_tokens'])) { fi_wpm_save_design_tokens($job['design_tokens'], FASTILIE_ROOT); }
  fi_wpm_conn_write($siteUrl, $token, FASTILIE_ROOT);
  fi_json(['ok' => true, 'job_id' => $job['job_id'], 'manifest' => $manifest, 'connection_saved' => true]);
}

if ($action === 'dry_run') {
  $jobId = trim((string)($in['job_id'] ?? ''));
  $entities = is_array($in['entities'] ?? null) ? $in['entities'] : [];
  $policy = (string)($in['conflict_policy'] ?? 'skip');
  $elMode = (string)($in['elementor_mode'] ?? 'draft');
  $extraOpts = [];
  if (array_key_exists('convert_currency', $in)) { $extraOpts['convert_currency'] = (bool)$in['convert_currency']; }
  if (array_key_exists('published_products_only', $in)) { $extraOpts['published_products_only'] = (bool)$in['published_products_only']; }
  if (isset($in['product_category_ids']) && is_array($in['product_category_ids'])) { $extraOpts['product_category_ids'] = $in['product_category_ids']; }
  if (isset($in['media_scope'])) { $extraOpts['media_scope'] = (string)$in['media_scope']; }
  if (array_key_exists('include_svg', $in)) { $extraOpts['include_svg'] = (bool)$in['include_svg']; }
  $res = fi_wpm_dry_run($jobId, $entities, $policy, $elMode, FASTILIE_ROOT, $extraOpts);
  if (!$res['ok']) {
    fi_json($res, 422);
  }
  fi_json($res);
}

if ($action === 'create_backup') {
  $jobId = trim((string)($in['job_id'] ?? ''));
  $res = fi_wpm_create_pre_migration_backup(FASTILIE_ROOT);
  if (!$res['ok']) {
    fi_json($res, 500);
  }
  if ($jobId !== '') {
    $job = fi_wpm_job_read($jobId, FASTILIE_ROOT);
    if (is_array($job)) {
      $job['pre_migration_backup'] = $res['backup_id'];
      $job['logs'][] = (string)$res['message'];
      $job['logs'] = array_slice($job['logs'], -200);
      fi_wpm_job_write($jobId, $job, FASTILIE_ROOT);
    }
  }
  fi_json($res);
}

if ($action === 'run_batch') {
  $jobId = trim((string)($in['job_id'] ?? ''));
  $retry = !empty($in['retry_failed']);
  $res = fi_wpm_run_batch($jobId, $retry, FASTILIE_ROOT);
  if (!$res['ok']) {
    fi_json($res, 422);
  }
  fi_json($res);
}

if ($action === 'clear_connection') {
  fi_wpm_conn_clear(FASTILIE_ROOT);
  fi_json(['ok' => true]);
}

if ($action === 'delete_job') {
  $jid = trim((string)($in['job_id'] ?? ''));
  if ($jid === '' || !preg_match('/^[a-zA-Z0-9_\-]{6,64}$/', $jid)) {
    fi_json(['ok' => false, 'error' => 'invalid_job_id', 'message' => 'شناسه گزارش معتبر نیست.'], 422);
  }
  $jobDir = fi_wpm_jobs_dir(FASTILIE_ROOT) . '/' . $jid;
  if (!is_dir($jobDir)) {
    fi_json(['ok' => false, 'error' => 'job_not_found', 'message' => 'گزارش مورد نظر یافت نشد.'], 404);
  }
  $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($jobDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
  foreach ($it as $f) {
    if ($f->isDir()) @rmdir($f->getPathname());
    else @unlink($f->getPathname());
  }
  @rmdir($jobDir);
  fi_json(['ok' => true, 'message' => 'رکورد مهاجرت از تاریخچه حذف شد.']);
}

if ($action === 'delta_sync') {
  $siteUrl = trim((string)($in['site_url'] ?? ''));
  $token = trim((string)($in['token'] ?? ''));
  if ($token === '') {
    $savedConn = fi_wpm_conn_read(FASTILIE_ROOT);
    $token = $savedConn['token'];
  }
  $rawAfter = trim((string)($in['updated_after'] ?? ''));
  if ($siteUrl === '') {
    $latest = fi_wpm_sync_state_latest(FASTILIE_ROOT, 'rest');
    $siteUrl = (string)($latest['source_site_url'] ?? '');
  }
  if ($siteUrl === '') {
    fi_json(['ok' => false, 'error' => 'missing_url', 'message' => 'آدرس سایت وردپرس برای همگام‌سازی الزامی است.'], 422);
  }
  if ($rawAfter === '') {
    $st = fi_wpm_sync_state_get(fi_wpm_site_hash($siteUrl), FASTILIE_ROOT);
    $rawAfter = (string)($st['last_synced_at'] ?? '');
  }
  $validAfter = fi_wpm_validate_iso8601($rawAfter);
  if ($validAfter === null) {
    fi_json(['ok' => false, 'error' => 'invalid_updated_after', 'message' => 'فرمت تاریخ آخرین همگام‌سازی (updated_after) نامعتبر است.'], 422);
  }
  $res = fi_wpm_fetch_rest_manifest($siteUrl, $token, $validAfter);
  if (!$res['ok']) { fi_json($res, 422); }
  $manifest = $res['manifest'];
  $currInfo = fi_wpm_detect_currency_info($manifest, FASTILIE_ROOT);
  $manifest['currency_info'] = $currInfo;
  $job = fi_wpm_job_create([
    'source_type' => 'rest', 'site_url' => (string)$manifest['site_url'],
    'site_hash' => fi_wpm_site_hash((string)$manifest['site_url']),
    'manifest' => $manifest, 'currency_info' => $currInfo,
    'rest_url' => rtrim($siteUrl, '/'), 'rest_token' => $token, 'updated_after' => $validAfter,
    'is_delta' => true,
  ], FASTILIE_ROOT);
  fi_wpm_delta_history_upsert([
    'job_id' => $job['job_id'],
    'site_url' => (string)$manifest['site_url'],
    'started_at' => gmdate('Y-m-d\TH:i:s\Z'),
    'updated_after' => $validAfter,
    'scope' => 'محصولات، سفارش‌ها، مشتریان و نوشته‌ها',
    'synced_count' => 0,
    'status' => 'running',
  ], FASTILIE_ROOT);
  $deltaEntities = ['media', 'products', 'customers', 'orders', 'posts', 'comments', 'reviews'];
  $dry = fi_wpm_dry_run($job['job_id'], $deltaEntities, 'update', 'draft', FASTILIE_ROOT, ['convert_currency' => (bool)$currInfo['mismatch']]);
  fi_json(['ok' => true, 'job_id' => $job['job_id'], 'updated_after' => $validAfter, 'manifest' => $manifest, 'dry_run' => $dry]);
}

if ($action === 'verify_redirects') {
  $jobId = trim((string)($in['job_id'] ?? ''));
  if ($jobId !== '') {
    $job = fi_wpm_job_read($jobId, FASTILIE_ROOT);
    if ($job === null) {
      fi_json(['ok' => false, 'error' => 'job_not_found', 'message' => 'نشست مهاجرت یافت نشد.'], 404);
    }
    $audit = fi_wpm_audit_all_legacy_urls($job, FASTILIE_ROOT);
    fi_json([
      'ok' => true,
      'url_audit' => $audit,
      'total_redirects' => (int)$audit['total'],
      'tested' => (int)$audit['total'],
      'passed' => (int)$audit['ok_count'],
      'results' => array_map(static fn(array $r): array => [
        'from' => $r['url'],
        'to' => $r['resolved_to'] !== '' ? $r['resolved_to'] : '—',
        'code' => $r['http_code'],
        'status' => $r['status'],
        'ok' => $r['ok'],
        'hops' => $r['hops'],
        'issue' => $r['issue'],
      ], $audit['items']),
    ]);
  }
  $limit = max(1, min(20, (int)($in['limit'] ?? 5)));
  fi_json(fi_wpm_verify_sample_redirects($limit, FASTILIE_ROOT));
}

if ($action === 'apply_blog_url_structure') {
  $jobId = trim((string)($in['job_id'] ?? ''));
  $mode = trim((string)($in['mode'] ?? 'prefix'));
  $enableRedirects = !empty($in['enable_redirects']);
  $res = fi_wpm_apply_blog_url_structure($jobId, $mode, $enableRedirects, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

fi_json(['ok' => false, 'error' => 'unknown_action', 'message' => 'عملیات درخواستی معتبر نیست.'], 400);
