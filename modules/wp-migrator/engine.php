<?php
declare(strict_types=1);

/**
 * Core orchestration engine for Fastilie WordPress Importer (Schema v1.0).
 * Supports ZIP and live REST API sources, Dry Run validation, dependency-ordered
 * batched execution, pause/resume, failed-item retry, and Persian reporting.
 */

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/mapping-store.php';
require_once __DIR__ . '/importer-media.php';
require_once __DIR__ . '/importer-shop.php';
require_once __DIR__ . '/elementor-prompt.php';
require_once __DIR__ . '/link-rewriter.php';
require_once __DIR__ . '/importer-content.php';
require_once __DIR__ . '/importer-site.php';
require_once __DIR__ . '/importer-forms.php';
require_once __DIR__ . '/report-audit.php';

function fi_wpm_entity_order(): array {
  return [
    'media', 'site_identity', 'product_categories', 'product_tags', 'product_brands',
    'products', 'coupons', 'shipping', 'customers', 'orders', 'reviews',
    'categories', 'tags', 'posts', 'comments', 'pages', 'forms', 'menus', 'redirects',
  ];
}

function fi_wpm_entity_labels(): array {
  return [
    'media' => 'رسانه‌ها و تصاویر',
    'product_categories' => 'دسته‌بندی محصولات',
    'product_tags' => 'برچسب محصولات',
    'product_brands' => 'برندهای محصولات',
    'products' => 'محصولات و متغیرها',
    'coupons' => 'کدهای تخفیف',
    'customers' => 'مشتریان',
    'orders' => 'سفارش‌ها',
    'reviews' => 'دیدگاه‌های محصول',
    'categories' => 'دسته‌بندی وبلاگ',
    'tags' => 'برچسب‌های وبلاگ',
    'posts' => 'نوشته‌های وبلاگ',
    'comments' => 'دیدگاه‌های وبلاگ',
    'site_identity' => 'هویت سایت (نام، لوگو، فاوآیکون)',
    'shipping' => 'روش‌های ارسال فروشگاه',
    'pages' => 'برگه‌ها (شامل المنتور)',
    'forms' => 'فرم‌های تماس',
    'menus' => 'منوهای ناوبری',
    'redirects' => 'ریدایرکت‌های ۳۰۱',
  ];
}

function fi_wpm_validate_manifest(array $manifest): array {
  $ver = trim((string)($manifest['schema_version'] ?? ''));
  if (!in_array($ver, ['1.0', '1.1', '2.0'], true)) {
    return ['ok' => false, 'error' => 'schema_mismatch', 'message' => 'نسخه اسکیما پشتیبانی نمی‌شود (نسخه‌های مجاز: 1.0، 1.1، 2.0، نسخه دریافتی: ' . ($ver !== '' ? $ver : 'نامشخص') . ').'];
  }
  $siteUrl = trim((string)($manifest['site_url'] ?? ''));
  if ($siteUrl === '') {
    return ['ok' => false, 'error' => 'missing_site_url', 'message' => 'آدرس سایت مبدا (site_url) در manifest.json یافت نشد.'];
  }
  $counts = is_array($manifest['counts'] ?? null) ? $manifest['counts'] : [];
  $normCounts = [];
  foreach (fi_wpm_entity_order() as $ent) {
    $normCounts[$ent] = max(0, (int)($counts[$ent] ?? 0));
  }
  if ($normCounts['site_identity'] === 0 && !empty($manifest['site_profile']) && is_array($manifest['site_profile'])) {
    $normCounts['site_identity'] = 1;
  }
  return [
    'ok' => true,
    'manifest' => array_merge($manifest, ['counts' => $normCounts]),
  ];
}

function fi_wpm_load_zip_entity(string $extractDir, string $entity): array {
  if (!in_array($entity, fi_wpm_entity_order(), true)) return [];
  $path = rtrim($extractDir, '/') . '/data/' . $entity . '.json';
  if (!is_file($path)) return [];
  $raw = json_decode((string)@file_get_contents($path), true);
  if (!is_array($raw)) return [];
  return (isset($raw['items']) && is_array($raw['items'])) ? array_values($raw['items']) : array_values($raw);
}


function fi_wpm_conn_file(string $root = FASTILIE_ROOT): string {
  return fi_wpm_data_dir($root) . '/connection.json';
}

function fi_wpm_conn_read(string $root = FASTILIE_ROOT): array {
  $f = fi_wpm_conn_file($root);
  if (!is_file($f)) return ['site_url' => '', 'token' => '', 'saved_at' => ''];
  $d = json_decode((string)@file_get_contents($f), true);
  if (!is_array($d)) return ['site_url' => '', 'token' => '', 'saved_at' => ''];
  return [
    'site_url' => trim((string)($d['site_url'] ?? '')),
    'token' => trim((string)($d['token'] ?? '')),
    'saved_at' => (string)($d['saved_at'] ?? ''),
  ];
}

function fi_wpm_conn_write(string $siteUrl, string $token, string $root = FASTILIE_ROOT): void {
  $dir = fi_wpm_data_dir($root);
  if (!is_dir($dir)) @mkdir($dir, 0750, true);
  $payload = json_encode([
    'site_url' => rtrim(trim($siteUrl), '/'),
    'token' => trim($token),
    'saved_at' => gmdate('c'),
  ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  if ($payload !== false) {
    $f = fi_wpm_conn_file($root);
    @file_put_contents($f, $payload, LOCK_EX);
    @chmod($f, 0600);
  }
}

function fi_wpm_conn_clear(string $root = FASTILIE_ROOT): void {
  $f = fi_wpm_conn_file($root);
  if (is_file($f)) @unlink($f);
}

function fi_wpm_delta_history_file(string $root = FASTILIE_ROOT): string {
  return fi_wpm_data_dir($root) . '/delta-history.json';
}

function fi_wpm_delta_history_read(string $root = FASTILIE_ROOT, int $limit = 20): array {
  $f = fi_wpm_delta_history_file($root);
  if (!is_file($f)) return [];
  $raw = json_decode((string)@file_get_contents($f), true);
  if (!is_array($raw)) return [];
  $items = array_values(array_filter($raw, static fn($r): bool => is_array($r) && !empty($r['job_id'])));
  usort($items, static fn(array $a, array $b): int => strcmp((string)($b['started_at'] ?? ''), (string)($a['started_at'] ?? '')));
  return array_slice($items, 0, max(1, $limit));
}

function fi_wpm_delta_history_upsert(array $entry, string $root = FASTILIE_ROOT): void {
  $jid = trim((string)($entry['job_id'] ?? ''));
  if ($jid === '') return;
  $dir = fi_wpm_data_dir($root);
  if (!is_dir($dir)) @mkdir($dir, 0750, true);
  $all = fi_wpm_delta_history_read($root, 40);
  $found = false;
  foreach ($all as &$row) {
    if ((string)($row['job_id'] ?? '') === $jid) {
      $row = array_merge($row, $entry);
      $found = true;
      break;
    }
  }
  unset($row);
  if (!$found) {
    array_unshift($all, $entry);
  }
  usort($all, static fn(array $a, array $b): int => strcmp((string)($b['started_at'] ?? ''), (string)($a['started_at'] ?? '')));
  $all = array_slice($all, 0, 30);
  $payload = json_encode($all, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
  if ($payload !== false) {
    $f = fi_wpm_delta_history_file($root);
    @file_put_contents($f, $payload, LOCK_EX);
    @chmod($f, 0600);
  }
}

function fi_wpm_create_pre_migration_backup(string $root = FASTILIE_ROOT): array {
  $rootTrim = rtrim($root, '/');
  $backupMgr = $rootTrim . '/backup-manager.php';
  if (!is_file($backupMgr)) $backupMgr = FASTILIE_ROOT . '/backup-manager.php';
  if (!function_exists('fi_backup_create') && is_file($backupMgr)) {
    require_once $backupMgr;
  }
  if (function_exists('fi_backup_create')) {
    $res = fi_backup_create($rootTrim, 'pre-wp-migration');
    if (!empty($res['ok'])) {
      $bid = (string)($res['id'] ?? $res['backup_id'] ?? 'backup');
      return [
        'ok' => true,
        'type' => 'full_zip',
        'backup_id' => $bid,
        'message' => 'نسخه پشتیبان کامل قبل از انتقال با موفقیت ذخیره شد (' . $bid . ').',
      ];
    }
  }
  // Fallback to pure-PHP JSON snapshot engine (works even without ZipArchive)
  $aiSyncMgr = $rootTrim . '/ai-sync-manager.php';
  if (!is_file($aiSyncMgr)) $aiSyncMgr = FASTILIE_ROOT . '/ai-sync-manager.php';
  if (!function_exists('fi_ai_sync_create_snapshot') && is_file($aiSyncMgr)) {
    require_once $aiSyncMgr;
  }
  if (function_exists('fi_ai_sync_create_snapshot')) {
    $snapId = fi_ai_sync_create_snapshot($rootTrim, 'pre-wp-migration');
    if (is_string($snapId) && $snapId !== '') {
      return [
        'ok' => true,
        'type' => 'snapshot',
        'backup_id' => $snapId,
        'message' => 'اسنپ‌شات خودکار قبل از انتقال با موفقیت ذخیره شد (' . $snapId . ').',
      ];
    }
  }
  return [
    'ok' => false,
    'error' => 'backup_failed',
    'message' => 'ایجاد نسخه پشتیبان خودکار ناموفق بود. لطفاً دسترسی نوشتن پوشه storage را بررسی کنید.',
  ];
}

function fi_wpm_trim_sample_text(string $s, int $max = 88): string {
  $s = trim(preg_replace('/\s+/u', ' ', strip_tags($s)) ?? '');
  if ($s === '') return '';
  if (function_exists('mb_strlen') && function_exists('mb_substr')) {
    return mb_strlen($s, 'UTF-8') > $max ? mb_substr($s, 0, $max - 1, 'UTF-8') . '…' : $s;
  }
  return strlen($s) > $max ? substr($s, 0, $max - 1) . '…' : $s;
}

function fi_wpm_extract_sample_item(string $ent, array $it): ?array {
  $title = '';
  $meta = '';
  if (in_array($ent, ['products', 'posts', 'pages'], true)) {
    $title = (string)($it['title'] ?? $it['name'] ?? '');
    $slug = trim((string)($it['slug'] ?? ''));
    $url = trim((string)($it['url'] ?? $it['link'] ?? ''));
    $meta = $slug !== '' ? ('/' . ltrim($slug, '/')) : $url;
  } elseif ($ent === 'media') {
    $url = trim((string)($it['url'] ?? $it['source_url'] ?? ''));
    $title = (string)($it['filename'] ?? $it['title'] ?? ($url !== '' ? basename(parse_url($url, PHP_URL_PATH) ?: $url) : ''));
    $meta = (string)($it['mime_type'] ?? '');
  } elseif (in_array($ent, ['product_categories', 'product_tags', 'product_brands', 'categories', 'tags'], true)) {
    $title = (string)($it['name'] ?? $it['title'] ?? '');
    $slug = trim((string)($it['slug'] ?? ''));
    $meta = $slug !== '' ? ('/' . ltrim($slug, '/')) : '';
  } elseif ($ent === 'customers') {
    $title = (string)($it['name'] ?? $it['display_name'] ?? $it['username'] ?? $it['email'] ?? '');
    $meta = (string)($it['email'] ?? $it['phone'] ?? '');
  } elseif ($ent === 'orders') {
    $num = (string)($it['number'] ?? $it['id'] ?? '');
    $title = $num !== '' ? ('سفارش #' . $num) : 'سفارش';
    $parts = array_filter([trim((string)($it['status'] ?? '')), trim((string)($it['total'] ?? ''))]);
    $meta = implode(' • ', $parts);
  } elseif ($ent === 'coupons') {
    $title = (string)($it['code'] ?? $it['title'] ?? '');
    $meta = (string)($it['amount'] ?? $it['discount_type'] ?? '');
  } elseif (in_array($ent, ['reviews', 'comments'], true)) {
    $title = (string)($it['author'] ?? $it['author_name'] ?? 'دیدگاه کاربر');
    $meta = fi_wpm_trim_sample_text((string)($it['content'] ?? $it['comment'] ?? ''), 60);
  } elseif ($ent === 'redirects') {
    $title = (string)($it['old_path'] ?? $it['from'] ?? '');
    $to = trim((string)($it['new_path'] ?? $it['to'] ?? ''));
    $meta = $to !== '' ? ('→ ' . $to) : '';
  } elseif ($ent === 'site_identity') {
    $title = (string)($it['site_name'] ?? $it['title'] ?? 'تنظیمات هویت سایت');
    $meta = (string)($it['tagline'] ?? $it['description'] ?? '');
  } else {
    $title = (string)($it['title'] ?? $it['name'] ?? $it['label'] ?? '');
    $meta = (string)($it['slug'] ?? $it['id'] ?? '');
  }
  $title = fi_wpm_trim_sample_text($title, 88);
  $meta = fi_wpm_trim_sample_text($meta, 72);
  if ($title === '' && $meta === '') return null;
  return ['title' => $title !== '' ? $title : $meta, 'meta' => $title !== '' ? $meta : ''];
}

function fi_wpm_list_jobs(string $root = FASTILIE_ROOT, int $limit = 20): array {
  $jobsDir = fi_wpm_data_dir($root) . '/jobs';
  if (!is_dir($jobsDir)) return [];
  $out = [];
  foreach (@scandir($jobsDir) ?: [] as $entry) {
    if ($entry === '.' || $entry === '..') continue;
    $jf = $jobsDir . '/' . $entry . '/job.json';
    if (!is_file($jf)) continue;
    $j = json_decode((string)@file_get_contents($jf), true);
    if (!is_array($j) || empty($j['job_id'])) continue;
    $stats = is_array($j['stats'] ?? null) ? $j['stats'] : [];
    $totals = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
    foreach ($stats as $st) {
      if (!is_array($st)) continue;
      foreach ($totals as $k => $_) $totals[$k] += (int)($st[$k] ?? 0);
    }
    $out[] = [
      'job_id' => (string)$j['job_id'],
      'source_type' => (string)($j['source_type'] ?? 'zip'),
      'site_url' => (string)($j['site_url'] ?? ''),
      'status' => (string)($j['status'] ?? 'init'),
      'created_at' => (string)($j['created_at'] ?? ''),
      'updated_at' => (string)($j['updated_at'] ?? ''),
      'totals' => $totals,
      'stats' => $stats,
      'failed_count' => is_array($j['failed'] ?? null) ? count($j['failed']) : 0,
      'logs_count' => is_array($j['logs'] ?? null) ? count($j['logs']) : 0,
    ];
  }
  usort($out, static fn(array $a, array $b): int => strcmp($b['updated_at'] ?: $b['created_at'], $a['updated_at'] ?: $a['created_at']));
  return array_slice($out, 0, $limit);
}

function fi_wpm_fetch_rest_manifest(string $siteUrl, string $token, string $updatedAfter = ''): array {
  $base = rtrim(trim($siteUrl), '/');
  $endpoint = $base . '/wp-json/fastilie-migrator/v1/manifest';
  if ($updatedAfter !== '') { $endpoint .= '?updated_after=' . rawurlencode($updatedAfter); }
  $headers = ['Accept: application/json'];
  if ($token !== '') {
    $headers[] = 'Authorization: Bearer ' . $token;
  }
  $resp = fi_wpm_http_get($endpoint, $headers, null, 2097152);
  if (!$resp['ok']) {
    return $resp;
  }
  if ((int)$resp['status'] === 401 || (int)$resp['status'] === 403) {
    return ['ok' => false, 'error' => 'rest_unauthorized', 'message' => 'توکن اتصال توسط سایت وردپرس رد شد (خطای دسترسی).'];
  }
  if ((int)$resp['status'] !== 200) {
    return ['ok' => false, 'error' => 'rest_http_' . (int)$resp['status'], 'message' => 'پاسخ نامعتبر از سایت وردپرس (کد HTTP ' . (int)$resp['status'] . ').'];
  }
  $data = json_decode((string)$resp['body'], true);
  if (!is_array($data)) {
    return ['ok' => false, 'error' => 'rest_invalid_json', 'message' => 'پاسخ دریافتی از سایت وردپرس فرمت JSON معتبر ندارد.'];
  }
  return fi_wpm_validate_manifest($data);
}

function fi_wpm_fetch_rest_page(array $job, string $entity, int $page, int $perPage = 50): array {
  $base = rtrim((string)($job['rest_url'] ?? ''), '/');
  $token = (string)($job['rest_token'] ?? '');
  $url = $base . '/wp-json/fastilie-migrator/v1/export/' . rawurlencode($entity) . '?page=' . $page . '&per_page=' . $perPage;
  $ua = trim((string)($job['updated_after'] ?? ''));
  if ($ua !== '') { $url .= '&updated_after=' . rawurlencode($ua); }
  $headers = ['Accept: application/json'];
  if ($token !== '') {
    $headers[] = 'Authorization: Bearer ' . $token;
  }
  $resp = fi_wpm_http_get($url, $headers, null, 10485760);
  if (!$resp['ok']) {
    return $resp;
  }
  if ((int)$resp['status'] !== 200) {
    return ['ok' => false, 'error' => 'rest_http', 'message' => 'خطا در دریافت صفحه ' . $page . ' از ' . $entity . ' (HTTP ' . (int)$resp['status'] . ').'];
  }
  $data = json_decode((string)$resp['body'], true);
  if (!is_array($data) || !isset($data['items']) || !is_array($data['items'])) {
    return ['ok' => false, 'error' => 'rest_bad_shape', 'message' => 'ساختار پاسخ صفحه‌بندی REST نامعتبر است.'];
  }
  return [
    'ok' => true,
    'items' => array_values($data['items']),
    'total' => (int)($data['total'] ?? count($data['items'])),
    'total_pages' => max(1, (int)($data['total_pages'] ?? 1)),
    'page' => (int)($data['page'] ?? $page),
  ];
}

function fi_wpm_init_zip_job(string $zipPath, string $root = FASTILIE_ROOT): array {
  $job = fi_wpm_job_create(['source_type' => 'zip'], $root);
  $extractDir = fi_wpm_job_dir($job['job_id'], $root) . '/extracted';
  $ext = fi_wpm_extract_zip($zipPath, $extractDir);
  if (!$ext['ok']) {
    return $ext;
  }
  $manifestPath = $extractDir . '/manifest.json';
  if (!is_file($manifestPath)) {
    return ['ok' => false, 'error' => 'manifest_missing', 'message' => 'فایل manifest.json در بسته ZIP یافت نشد.'];
  }
  $rawManifest = json_decode((string)@file_get_contents($manifestPath), true);
  if (!is_array($rawManifest)) {
    return ['ok' => false, 'error' => 'manifest_invalid', 'message' => 'فایل manifest.json ساختار JSON معتبری ندارد.'];
  }
  $val = fi_wpm_validate_manifest($rawManifest);
  if (!$val['ok']) {
    return $val;
  }
  $manifest = $val['manifest'];

  // Reconcile actual ZIP counts, count Elementor pages & collect product categories preview
  $elementorCount = 0;
  $catPreview = [];
  foreach (fi_wpm_entity_order() as $ent) {
    $items = fi_wpm_load_zip_entity($extractDir, $ent);
    if ($items) {
      $manifest['counts'][$ent] = count($items);
    }
    if ($ent === 'product_categories') {
      foreach (array_slice($items, 0, 80) as $cat) {
        $cid = trim((string)($cat['id'] ?? ''));
        $cname = trim((string)($cat['name'] ?? ''));
        if ($cid !== '' && $cname !== '') {
          $catPreview[] = ['id' => $cid, 'name' => $cname];
        }
      }
    }
    if ($ent === 'pages') {
      foreach ($items as $pg) {
        if (strtolower((string)($pg['builder'] ?? '')) === 'elementor') {
          $elementorCount++;
        }
      }
    }
  }
  $manifest['elementor_pages_count'] = $elementorCount;
  if ($catPreview) {
    $manifest['product_categories_preview'] = $catPreview;
  }

  $currInfo = fi_wpm_detect_currency_info($manifest, $root);
  $manifest['currency_info'] = $currInfo;
  $job['site_url'] = (string)$manifest['site_url'];
  $job['site_hash'] = fi_wpm_site_hash($job['site_url']);
  $job['manifest'] = $manifest;
  $job['currency_info'] = $currInfo;
  if (!empty($manifest['design_tokens']) && is_array($manifest['design_tokens'])) {
    $cleanTokens = fi_wpm_rewrite_blocks_recursive($manifest['design_tokens'], []);
    $job['design_tokens'] = is_array($cleanTokens) ? $cleanTokens : [];
    fi_wpm_save_design_tokens($job['design_tokens'], $root);
  }
  $job['extract_dir'] = $extractDir;
  fi_wpm_job_write($job['job_id'], $job, $root);

  return ['ok' => true, 'job_id' => $job['job_id'], 'manifest' => $manifest];
}

function fi_wpm_dry_run(string $jobId, array $selectedEntities, string $conflictPolicy, string $elementorMode, string $root = FASTILIE_ROOT, array $extraOpts = []): array {
  $job = fi_wpm_job_read($jobId, $root);
  if ($job === null) {
    return ['ok' => false, 'error' => 'job_not_found', 'message' => 'شناسه نشست مهاجرت یافت نشد.'];
  }
  $policy = $conflictPolicy === 'update' ? 'update' : 'skip';
  $elMode = $elementorMode === 'publish' ? 'publish' : 'draft';
  $pubProductsOnly = !empty($extraOpts['published_products_only']);
  $prodCatIds = [];
  if (!empty($extraOpts['product_category_ids']) && is_array($extraOpts['product_category_ids'])) {
    foreach ($extraOpts['product_category_ids'] as $cid) {
      $cid = trim((string)$cid);
      if ($cid !== '') $prodCatIds[] = $cid;
    }
    $prodCatIds = array_values(array_unique($prodCatIds));
  }
  $prodFilterOpts = ['published_products_only' => $pubProductsOnly, 'product_category_ids' => $prodCatIds];
  $mediaScope = (($extraOpts['media_scope'] ?? 'all') === 'used') ? 'used' : 'all';
  $includeSvg = array_key_exists('include_svg', $extraOpts) ? (bool)$extraOpts['include_svg'] : true;
  $ordered = array_values(array_intersect(fi_wpm_entity_order(), $selectedEntities));
  $mediaFilter = null;
  $restUsedMediaMode = ($mediaScope === 'used' && ($job['source_type'] ?? '') === 'rest' && in_array('media', $ordered, true));
  if ($mediaScope === 'used' && $job['source_type'] === 'zip' && in_array('media', $ordered, true) && function_exists('fi_wpm_collect_referenced_media')) {
    $mediaFilter = fi_wpm_collect_referenced_media($job, $ordered, $prodFilterOpts);
  } elseif ($restUsedMediaMode) {
    // In REST mode with media_scope='used', run content entities first to collect exact referenced media IDs/URLs,
    // then run 'media' strictly filtered to those referenced images (zero unused gallery downloads).
    $ordered = array_values(array_filter($ordered, static fn(string $e): bool => $e !== 'media'));
    $redirIdx = array_search('redirects', $ordered, true);
    if ($redirIdx !== false) {
      array_splice($ordered, (int)$redirIdx, 0, ['media']);
    } else {
      $ordered[] = 'media';
    }
    $mediaFilter = ['ids' => [], 'paths' => [], 'basenames' => []];
  }
  $dryJobView = $job;
  $dryJobView['options']['media_scope'] = $mediaScope;
  $dryJobView['options']['include_svg'] = $includeSvg;
  $dryJobView['media_filter'] = $mediaFilter;
  $labels = fi_wpm_entity_labels();
  $siteHash = (string)$job['site_hash'];
  $isSql = function_exists('fi_db_is_sql') && fi_db_is_sql($root);

  $rows = [];
  $elementorPages = [];
  $customersResetCount = 0;
  $globalWarnings = [];
  $totalPlanned = 0;

  foreach ($ordered as $ent) {
    $existingMap = fi_wpm_map_list($siteHash, $ent, $root);
    $total = 0;
    $toCreate = 0;
    $toUpdate = 0;
    $toSkip = 0;
    $warns = [];
    $samples = [];

    if ($ent === 'site_identity') {
      $hasProf = !empty($job['manifest']['site_profile']) && is_array($job['manifest']['site_profile']);
      $total = $hasProf ? 1 : 0;
      $exists = $hasProf && isset($existingMap['profile']);
      $toCreate = ($hasProf && !$exists) ? 1 : 0;
      $toUpdate = ($exists && $policy === 'update') ? 1 : 0;
      $toSkip = ($exists && $policy === 'skip') ? 1 : 0;
      if ($hasProf) {
        $sp = fi_wpm_extract_sample_item('site_identity', $job['manifest']['site_profile']);
        if ($sp !== null) $samples[] = $sp;
      }
    } elseif ($job['source_type'] === 'zip') {
      $items = fi_wpm_load_zip_entity((string)$job['extract_dir'], $ent);
      $total = count($items);
      foreach ($items as $it) {
        $wid = $ent === 'redirects'
          ? ('redir_' . substr(hash('sha256', (string)($it['old_path'] ?? '')), 0, 16))
          : trim((string)($it['id'] ?? ''));
        $exists = $wid !== '' && isset($existingMap[$wid]);
        if ($ent === 'products' && function_exists('fi_wpm_product_matches_filters') && !fi_wpm_product_matches_filters($it, $prodFilterOpts)) {
          $toSkip++;
          continue;
        }
        if ($ent === 'media') {
          if (!$includeSvg && function_exists('fi_wpm_is_svg_media') && fi_wpm_is_svg_media($it)) {
            $toSkip++;
            continue;
          }
          if ($mediaScope === 'used' && function_exists('fi_wpm_media_matches_scope') && !fi_wpm_media_matches_scope($it, $dryJobView)) {
            $toSkip++;
            continue;
          }
        }
        if ($exists) {
          if ($policy === 'update') {
            $toUpdate++;
          } else {
            $toSkip++;
          }
        } else {
          $toCreate++;
        }
        if ($ent === 'pages' && strtolower((string)($it['builder'] ?? '')) === 'elementor') {
          $elementorPages[] = [
            'id' => $wid,
            'title' => (string)($it['title'] ?? ''),
            'slug' => (string)($it['slug'] ?? ''),
          ];
        }
        if ($ent === 'customers' && !$exists) {
          $customersResetCount++;
        }
        if (count($samples) < 5 && is_array($it)) {
          $sp = fi_wpm_extract_sample_item($ent, $it);
          if ($sp !== null) $samples[] = $sp;
        }
      }
    } else {
      $total = (int)($job['manifest']['counts'][$ent] ?? 0);
      $already = min($total, count($existingMap));
      $toCreate = max(0, $total - $already);
      $toUpdate = $policy === 'update' ? $already : 0;
      $toSkip = $policy === 'skip' ? $already : 0;
      if ($ent === 'customers') {
        $customersResetCount = $toCreate;
      }
      if (!empty($job['manifest']['samples'][$ent]) && is_array($job['manifest']['samples'][$ent])) {
        foreach (array_slice($job['manifest']['samples'][$ent], 0, 5) as $rawSample) {
          if (is_array($rawSample)) {
            $sp = fi_wpm_extract_sample_item($ent, $rawSample);
            if ($sp !== null) $samples[] = $sp;
          }
        }
      } elseif ($ent === 'product_categories' && !empty($job['manifest']['product_categories_preview']) && is_array($job['manifest']['product_categories_preview'])) {
        foreach (array_slice($job['manifest']['product_categories_preview'], 0, 5) as $catPrev) {
          if (is_array($catPrev)) {
            $sp = fi_wpm_extract_sample_item('product_categories', $catPrev);
            if ($sp !== null) $samples[] = $sp;
          }
        }
      } elseif ($total > 0 && in_array($ent, ['products', 'posts', 'pages', 'orders', 'media'], true)) {
        $sampleFetch = fi_wpm_fetch_rest_page($job, $ent, 1, 5);
        if (!empty($sampleFetch['ok']) && !empty($sampleFetch['items']) && is_array($sampleFetch['items'])) {
          foreach (array_slice($sampleFetch['items'], 0, 5) as $rawSample) {
            if (is_array($rawSample)) {
              $sp = fi_wpm_extract_sample_item($ent, $rawSample);
              if ($sp !== null) $samples[] = $sp;
            }
          }
        }
      }
    }

    if (!$isSql && in_array($ent, ['products', 'coupons', 'orders'], true) && $total > 0) {
      $warns[] = 'نیازمند دیتابیس SQLite یا MySQL (درایور فعلی JSON است).';
      $globalWarnings[] = 'برای انتقال ' . $labels[$ent] . ' ابتدا درایور دیتابیس را در تنظیمات به SQLite یا MySQL تغییر دهید.';
    }
    if (function_exists('fi_module_enabled') && $total > 0) {
      $entModMap = ['product_categories' => 'shop', 'product_tags' => 'shop', 'product_brands' => 'shop', 'products' => 'shop', 'coupons' => 'shop', 'shipping' => 'shop', 'orders' => 'shop', 'customers' => 'users', 'reviews' => 'reviews', 'comments' => 'reviews', 'posts' => 'blog', 'categories' => 'blog', 'tags' => 'blog', 'forms' => 'forms', 'media' => 'media'];
      $reqMod = $entModMap[$ent] ?? '';
      if ($reqMod !== '' && !fi_module_enabled($reqMod, $root)) {
        $warns[] = 'ماژول «' . $reqMod . '» در پروفایل فعلی غیرفعال است و این بخش رد می‌شود.';
      }
    }
    if ($ent === 'pages' && $elementorPages && $elMode === 'draft') {
      $warns[] = count($elementorPages) . ' برگه المنتور به‌صورت پیش‌نویس ذخیره می‌شود.';
    }
    if ($ent === 'customers' && $customersResetCount > 0) {
      $warns[] = $customersResetCount . ' مشتری در اولین ورود نیاز به بازیابی رمز عبور دارند.';
    }
    if ($ent === 'products' && ($pubProductsOnly || $prodCatIds)) {
      $fParts = [];
      if ($pubProductsOnly) $fParts[] = 'فقط محصولات منتشرشده';
      if ($prodCatIds) $fParts[] = count($prodCatIds) . ' دسته‌بندی انتخاب‌شده';
      $warns[] = 'فیلتر فعال: ' . implode(' + ', $fParts) . ' (سایر محصولات رد می‌شوند).';
    }
    if ($ent === 'media') {
      $mParts = [];
      if ($mediaScope === 'used') {
        $mParts[] = $job['source_type'] === 'zip'
          ? 'فقط تصاویر استفاده‌شده در بخش‌های انتخابی'
          : 'فیلتر تصاویر استفاده‌شده (دقیق‌ترین حالت در روش فایل ZIP)';
      }
      $mParts[] = $includeSvg ? 'شامل SVG با پاکسازی امنیتی' : 'بدون فایل‌های SVG';
      $warns[] = implode(' • ', $mParts);
    }

    $totalPlanned += $total;
    $rows[] = [
      'entity' => $ent,
      'label' => $labels[$ent] ?? $ent,
      'total' => $total,
      'create' => $toCreate,
      'update' => $toUpdate,
      'skip' => $toSkip,
      'warnings' => $warns,
      'samples' => $samples,
    ];
  }

  // Persist chosen options into job.json (still ZERO writes to Fastilie content/DB)
  $currInfo = fi_wpm_detect_currency_info(is_array($job['manifest'] ?? null) ? $job['manifest'] : [], $root);
  $convertCurr = array_key_exists('convert_currency', $extraOpts) ? (bool)$extraOpts['convert_currency'] : (bool)$currInfo['mismatch'];
  $job['currency_info'] = $currInfo;
  $job['options'] = [
    'entities' => $ordered,
    'conflict_policy' => $policy,
    'elementor_mode' => $elMode,
    'convert_currency' => $convertCurr,
    'currency_multiplier' => $convertCurr ? (float)$currInfo['multiplier'] : 1.0,
    'published_products_only' => $pubProductsOnly,
    'product_category_ids' => $prodCatIds,
    'media_scope' => $mediaScope,
    'include_svg' => $includeSvg,
  ];
  $job['media_filter'] = $mediaFilter;
  $job['link_map'] = fi_wpm_build_internal_link_map($job, $root);
  $job['progress'] = [
    'queue' => $ordered,
    'entity_index' => 0,
    'offset' => 0,
    'page' => 1,
    'processed' => 0,
    'total' => $totalPlanned,
  ];
  $job['status'] = 'dry_run_ok';
  fi_wpm_job_write($jobId, $job, $root);

  return [
    'ok' => true,
    'rows' => $rows,
    'total' => $totalPlanned,
    'elementor_pages' => $elementorPages,
    'password_reset_customers' => $customersResetCount,
    'warnings' => array_values(array_unique($globalWarnings)),
    'currency_info' => $currInfo,
    'convert_currency' => $convertCurr,
  ];
}

function fi_wpm_dispatch_item(string $entity, array $item, array &$job, string $root): array {
  return match ($entity) {
    'media' => fi_wpm_import_media_item($item, $job, $root),
    'site_identity' => fi_wpm_import_site_identity($item, $job, $root),
    'product_categories', 'product_tags', 'product_brands' => fi_wpm_import_product_taxonomy($entity, $item, $job, $root),
    'products' => fi_wpm_import_product($item, $job, $root),
    'coupons' => fi_wpm_import_coupon($item, $job, $root),
    'shipping' => fi_wpm_import_shipping_item($item, $job, $root),
    'customers' => fi_wpm_import_customer($item, $job, $root),
    'orders' => fi_wpm_import_order($item, $job, $root),
    'reviews' => fi_wpm_import_review($item, $job, $root),
    'categories', 'tags' => fi_wpm_import_blog_taxonomy($entity, $item, $job, $root),
    'posts' => fi_wpm_import_post($item, $job, $root),
    'comments' => fi_wpm_import_comment($item, $job, $root),
    'pages' => fi_wpm_import_page($item, $job, $root),
    'forms' => fi_wpm_import_form_item($item, $job, $root),
    'menus' => fi_wpm_import_menu_item($item, $job, $root),
    default => ['status' => 'skipped'],
  };
}

function fi_wpm_run_batch(string $jobId, bool $retryFailedOnly = false, string $root = FASTILIE_ROOT): array {
  $job = fi_wpm_job_read($jobId, $root);
  if ($job === null) {
    return ['ok' => false, 'error' => 'job_not_found', 'message' => 'نشست مهاجرت یافت نشد.'];
  }
  $labels = fi_wpm_entity_labels();
  $batchLogs = [];

  if ($retryFailedOnly) {
    $toRetry = is_array($job['failed'] ?? null) ? $job['failed'] : [];
    $stillFailed = [];
    foreach ($toRetry as $f) {
      $ent = (string)($f['entity'] ?? '');
      $rawItem = is_array($f['item'] ?? null) ? $f['item'] : [];
      if ($ent === '' || !$rawItem) {
        continue;
      }
      $res = $ent === 'redirects'
        ? ['status' => (fi_wpm_import_redirects_batch([$rawItem], $job, $root)['failed'] === 0 ? 'created' : 'failed')]
        : fi_wpm_dispatch_item($ent, $rawItem, $job, $root);
      if (($res['status'] ?? '') === 'failed') {
        $f['error'] = (string)($res['error'] ?? 'خطا در تلاش مجدد');
        $stillFailed[] = $f;
      } else {
        $stKey = (string)($res['status'] ?? 'created');
        $job['stats'][$ent][$stKey] = (int)($job['stats'][$ent][$stKey] ?? 0) + 1;
        $job['stats'][$ent]['failed'] = max(0, (int)($job['stats'][$ent]['failed'] ?? 1) - 1);
        $batchLogs[] = 'تلاش مجدد موفق برای ' . ($labels[$ent] ?? $ent) . ' (شناسه ' . (string)($rawItem['id'] ?? '-') . ')';
      }
    }
    $job['failed'] = $stillFailed;
    $job['logs'] = array_slice(array_merge($job['logs'], $batchLogs), -200);
    fi_wpm_job_write($jobId, $job, $root);
    return ['ok' => true, 'done' => true, 'failed_remaining' => count($stillFailed), 'logs' => $batchLogs, 'stats' => $job['stats']];
  }

  $queue = is_array($job['progress']['queue'] ?? null) ? $job['progress']['queue'] : [];
  $eIdx = (int)($job['progress']['entity_index'] ?? 0);
  if ($eIdx >= count($queue)) {
    $job['status'] = 'completed';
    fi_wpm_job_write($jobId, $job, $root);
    return ['ok' => true, 'done' => true, 'progress' => $job['progress'], 'stats' => $job['stats'], 'logs' => ['مهاجرت با موفقیت به پایان رسید.']];
  }

  $entity = $queue[$eIdx];
  $batchLimit = ($entity === 'media') ? ((($job['options']['media_scope'] ?? 'all') === 'used' && ($job['source_type'] ?? '') === 'rest') ? 50 : 5) : 25;
  $offset = (int)($job['progress']['offset'] ?? 0);
  $page = max(1, (int)($job['progress']['page'] ?? 1));
  $slice = [];
  $entityFinished = false;

  if (in_array($entity, ['products', 'posts', 'pages', 'menus'], true)) {
    $job['link_map'] = fi_wpm_build_internal_link_map($job, $root);
  }
  if ($entity === 'site_identity') {
    $prof = is_array($job['manifest']['site_profile'] ?? null) ? $job['manifest']['site_profile'] : [];
    $slice = $prof ? [$prof] : [];
    $entityFinished = true;
  } elseif ($job['source_type'] === 'zip') {
    $allItems = fi_wpm_load_zip_entity((string)$job['extract_dir'], $entity);
    $slice = array_slice($allItems, $offset, $batchLimit);
    $offset += count($slice);
    $entityFinished = ($offset >= count($allItems));
  } else {
    $fetched = fi_wpm_fetch_rest_page($job, $entity, $page, $batchLimit);
    if (!$fetched['ok']) {
      $errTxt = (string)($fetched['message'] ?? $fetched['error'] ?? 'خطا در ارتباط با وردپرس');
      $job['logs'][] = 'خطای اتصال در بخش ' . ($labels[$entity] ?? $entity) . ': ' . $errTxt;
      $job['logs'] = array_slice($job['logs'], -200);
      $job['status'] = 'error';
      if (!empty($job['is_delta'])) {
        fi_wpm_delta_history_upsert([
          'job_id' => $jobId,
          'status' => 'error',
          'completed_at' => gmdate('Y-m-d\TH:i:s\Z'),
          'error' => $errTxt,
        ], $root);
      }
      fi_wpm_job_write($jobId, $job, $root);
      return $fetched;
    }
    $slice = $fetched['items'];
    $entityFinished = ($page >= $fetched['total_pages'] || !$slice);
    $page++;
  }

  if (!isset($job['stats'][$entity])) {
    $job['stats'][$entity] = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
  }

  if ($entity === 'redirects') {
    foreach ($slice as $item) { if (is_array($item)) fi_wpm_collect_item_legacy_urls('redirects', $item, [], $job); }
    $r = fi_wpm_import_redirects_batch($slice, $job, $root);
    foreach (['created', 'updated', 'skipped', 'failed'] as $k) { $job['stats'][$entity][$k] += (int)$r[$k]; }
    if ($slice) {
      $batchLogs[] = 'ریدایرکت‌های ۳۰۱: ' . $r['created'] . ' ایجاد، ' . $r['updated'] . ' به‌روزرسانی، ' . $r['skipped'] . ' ردشده.';
    }
  } else {
    foreach ($slice as $item) {
      $res = fi_wpm_dispatch_item($entity, $item, $job, $root);
      if (is_array($item)) {
        fi_wpm_collect_item_legacy_urls($entity, $item, $res, $job);
        if (($job['source_type'] ?? '') === 'rest' && ($job['options']['media_scope'] ?? 'all') === 'used' && in_array($entity, ['posts', 'pages', 'products', 'product_categories', 'product_brands', 'site_identity'], true) && function_exists('fi_wpm_record_item_media_refs')) {
          fi_wpm_record_item_media_refs($entity, $item, $res, $job);
        }
      }
      $st = (string)($res['status'] ?? 'failed');
      $job['stats'][$entity][$st] = (int)($job['stats'][$entity][$st] ?? 0) + 1;
      if ($st === 'failed') {
        $errMsg = (string)($res['error'] ?? 'خطای نامشخص');
        $job['failed'][] = ['entity' => $entity, 'id' => (string)($item['id'] ?? ''), 'error' => $errMsg, 'item' => $item];
        $batchLogs[] = 'خطا در ' . ($labels[$entity] ?? $entity) . ' #' . (string)($item['id'] ?? '-') . ': ' . $errMsg;
      }
    }
    if ($slice) {
      $es = $job['stats'][$entity];
      $batchLogs[] = ($labels[$entity] ?? $entity) . ': ' . count($slice) . ' مورد پردازش شد (ایجاد: ' . (int)$es['created'] . '، به‌روزرسانی: ' . (int)$es['updated'] . '، ردشده: ' . (int)$es['skipped'] . '، خطا: ' . (int)$es['failed'] . ').';
    }
  }

  $job['progress']['processed'] = (int)$job['progress']['processed'] + count($slice);
  if ($entityFinished) {
    if ($entity === 'posts' && function_exists('fi_wpm_render_blog_static')) {
      fi_wpm_render_blog_static($root);
    }
    if ($entity === 'media' && ($job['source_type'] ?? '') === 'rest' && ($job['options']['media_scope'] ?? 'all') === 'used' && function_exists('fi_wpm_backfill_deferred_media')) {
      $bf = fi_wpm_backfill_deferred_media($job, $root);
      $bfTotal = (int)($bf['posts'] ?? 0) + (int)($bf['pages'] ?? 0) + (int)($bf['products'] ?? 0);
      if ($bfTotal > 0) {
        $batchLogs[] = 'اتصال تصاویر شاخص و بازنویسی لینک عکس‌های داخل متن انجام شد (' . (int)$bf['posts'] . ' مقاله، ' . (int)$bf['pages'] . ' برگه، ' . (int)$bf['products'] . ' محصول).';
      }
    }
    $job['progress']['entity_index'] = $eIdx + 1;
    $job['progress']['offset'] = 0;
    $job['progress']['page'] = 1;
  } else {
    $job['progress']['offset'] = $offset;
    $job['progress']['page'] = $page;
  }

  $done = ($job['progress']['entity_index'] >= count($queue));
  $job['status'] = $done ? 'completed' : 'running';
  if ($done) {
    if (function_exists('fi_wpm_sync_state_save') && !empty($job['site_url'])) {
      fi_wpm_sync_state_save((string)$job['site_url'], gmdate('Y-m-d\TH:i:s\Z'), (string)($job['source_type'] ?? 'zip'), ['job_id' => $jobId], $root);
    }
    if (!empty($job['is_delta'])) {
      $deltaSynced = 0;
      foreach ((array)($job['stats'] ?? []) as $stRow) {
        if (is_array($stRow)) {
          $deltaSynced += (int)($stRow['created'] ?? 0) + (int)($stRow['updated'] ?? 0);
        }
      }
      fi_wpm_delta_history_upsert([
        'job_id' => $jobId,
        'status' => 'completed',
        'completed_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'synced_count' => $deltaSynced,
        'failed_count' => count($job['failed'] ?? []),
      ], $root);
    }
    if (function_exists('fi_wpm_cleanup_job_artifacts')) { fi_wpm_cleanup_job_artifacts($job, $root); }
    if (in_array('redirects', $queue, true) && function_exists('fi_seo_sync_all_links')) { $sr = fi_seo_sync_all_links($root); $batchLogs[] = (string)($sr['message'] ?? 'همگام‌سازی سئو انجام شد.'); }
    if (function_exists('fi_wpm_build_migration_report')) {
      $autoRep = fi_wpm_build_migration_report($job, $root, true);
      $rc = $autoRep['reconciliation'];
      $ua = $autoRep['url_audit'];
      $job['audit_summary'] = ['all_matched' => $rc['all_matched'], 'mismatch_count' => $rc['mismatch_count'], 'url_total' => $ua['total'], 'url_ok' => $ua['ok_count'], 'url_broken' => $ua['broken_count']];
      $batchLogs[] = 'گزارش خودکار مهاجرت: تطبیق داده ' . $rc['total_live_verified'] . '/' . $rc['total_source'] . ' | آدرس‌های قدیمی: ' . $ua['ok_count'] . ' سالم (' . $ua['same_url_count'] . ' همان آدرس، ' . $ua['redirect_301_count'] . ' ریدایرکت ۳۰۱)، ' . $ua['broken_count'] . ' خطادار.';
    }
  }
  $job['logs'] = array_slice(array_merge($job['logs'], $batchLogs), -200);
  fi_wpm_job_write($jobId, $job, $root);

  return [
    'ok' => true,
    'done' => $done,
    'current_entity' => $entity,
    'current_label' => $labels[$entity] ?? $entity,
    'progress' => $job['progress'],
    'stats' => $job['stats'],
    'failed_count' => count($job['failed']),
    'logs' => $batchLogs,
  ];
}

function fi_wpm_apply_blog_url_structure(string $jobId, string $mode, bool $enableRedirects, string $root = FASTILIE_ROOT): array {
  $blogLib = rtrim($root, '/') . '/modules/blog/lib.php';
  if (!is_file($blogLib)) $blogLib = FASTILIE_ROOT . '/modules/blog/lib.php';
  if (!function_exists('fi_blog_data_read') && is_file($blogLib)) {
    require_once $blogLib;
  }
  if (!function_exists('fi_blog_data_read') || !function_exists('fi_blog_data_write') || !function_exists('fi_blog_rebuild_static')) {
    return ['ok' => false, 'error' => 'blog_module_missing', 'message' => 'ماژول وبلاگ در دسترس نیست.'];
  }
  $cleanMode = fi_blog_valid_permalink_mode($mode);
  $data = fi_blog_data_read($root);
  $data['permalink_mode'] = $cleanMode;
  if (!fi_blog_data_write($data, $root)) {
    return ['ok' => false, 'error' => 'blog_write_failed', 'message' => 'ذخیره الگوی آدرس وبلاگ ناموفق بود.'];
  }
  $rebuild = fi_blog_rebuild_static($root, true);
  if (empty($rebuild['ok'])) {
    return ['ok' => false, 'error' => (string)($rebuild['error'] ?? 'rebuild_failed'), 'message' => 'بازسازی صفحات وبلاگ ناموفق بود.'];
  }

  $redirectsCreated = 0;
  $redirectsSkipped = 0;
  if ($enableRedirects) {
    $job = $jobId !== '' ? fi_wpm_job_read($jobId, $root) : null;
    if (!is_array($job)) {
      $job = ['site_hash' => 'blog_url_switch', 'options' => ['conflict_policy' => 'update']];
    } else {
      $job['options']['conflict_policy'] = 'update';
    }
    $redirItems = [];
    $freshData = fi_blog_data_read($root);
    foreach (is_array($freshData['posts'] ?? null) ? $freshData['posts'] : [] as $post) {
      if (!is_array($post) || ($post['status'] ?? '') !== 'published') continue;
      $rawSrc = trim((string)($post['source_path'] ?? ''));
      if ($rawSrc === '') continue;
      $oldPath = function_exists('fi_wpm_audit_norm_legacy_path') ? fi_wpm_audit_norm_legacy_path($rawSrc) : '/' . trim($rawSrc, '/');
      $oldPath = explode('?', $oldPath, 2)[0];
      if ($oldPath === '' || $oldPath === '/') continue;
      $newPath = fi_blog_post_path($post, $cleanMode, $root, false);
      if ($newPath === '' || rtrim($oldPath, '/') === rtrim($newPath, '/')) continue;
      $redirItems[] = ['old_path' => $oldPath, 'new_path' => $newPath, 'type' => 301];
    }
    if ($redirItems) {
      $rRes = fi_wpm_import_redirects_batch($redirItems, $job, $root);
      $redirectsCreated = (int)($rRes['created'] ?? 0) + (int)($rRes['updated'] ?? 0);
      $redirectsSkipped = (int)($rRes['skipped'] ?? 0);
    }
  }
  if (function_exists('fi_seo_build_sitemap')) {
    fi_seo_build_sitemap($root);
  }
  $modeLabels = [
    'prefix' => '/' . (function_exists('fi_route_base') ? fi_route_base('blog', $root) : 'blog') . '/نام-مقاله/',
    'root' => '/نام-مقاله/ (مستقیم روی دامنه)',
    'category' => '/' . (function_exists('fi_route_base') ? fi_route_base('blog', $root) : 'blog') . '/دسته‌بندی/نام-مقاله/',
  ];
  $msg = 'ساختار آدرس مقالات روی «' . ($modeLabels[$cleanMode] ?? $cleanMode) . '» تنظیم و ' . (int)($rebuild['published_posts'] ?? 0) . ' مقاله منتشر بازسازی شد.';
  if ($enableRedirects) {
    $msg .= ' (' . $redirectsCreated . ' ریدایرکت ۳۰۱ برای مقالات منتقل‌شده فعال شد.)';
  } else {
    $msg .= ' (بدون ایجاد ریدایرکت ۳۰۱.)';
  }
  return [
    'ok' => true,
    'mode' => $cleanMode,
    'published_posts' => (int)($rebuild['published_posts'] ?? 0),
    'redirects_created' => $redirectsCreated,
    'redirects_skipped' => $redirectsSkipped,
    'message' => $msg,
  ];
}
