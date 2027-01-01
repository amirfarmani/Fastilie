<?php
declare(strict_types=1);

/**
 * Automatic Migration Report & Live Count Reconciliation.
 * Compares WordPress source counts against actual live Fastilie DB/file records
 * and integrates the complete Legacy URL Audit (url-audit.php).
 */

require_once __DIR__ . '/url-audit.php';

function fi_wpm_live_entity_ids(string $entity, string $root): array {
  $siteRoot = rtrim(str_replace('\\', '/', $root), '/');
  $pdo = (function_exists('fi_db_is_sql') && fi_db_is_sql($root)) ? fi_db($root) : null;
  $sqlIds = static function (?PDO $db, string $table, string $col = 'id') use ($root): ?array {
    if ($db === null) return null;
    try {
      $t = fi_db_table($table, $root);
      $rows = $db->query("SELECT {$col} FROM {$t}")?->fetchAll(PDO::FETCH_COLUMN);
      if (!is_array($rows)) return [];
      $set = [];
      foreach ($rows as $v) { $set[(string)$v] = true; }
      return $set;
    } catch (Throwable $e) { return null; }
  };

  if ($entity === 'products') return $sqlIds($pdo, 'shop_products') ?? [];
  if ($entity === 'product_categories') return $sqlIds($pdo, 'shop_categories') ?? [];
  if ($entity === 'coupons') return $sqlIds($pdo, 'shop_coupons') ?? [];
  if ($entity === 'shipping') return $sqlIds($pdo, 'shop_shipping', 'code') ?? [];
  if ($entity === 'orders') return $sqlIds($pdo, 'shop_orders') ?? [];
  if ($entity === 'customers') {
    $fromSql = $sqlIds($pdo, 'users');
    if ($fromSql !== null) return $fromSql;
    $j = json_decode((string)@file_get_contents($siteRoot . '/storage/modules/users/users.json'), true);
    $set = [];
    foreach (is_array($j['users'] ?? $j) ? ($j['users'] ?? $j) : [] as $u) {
      if (is_array($u) && isset($u['id'])) $set[(string)$u['id']] = true;
    }
    return $set;
  }
  if ($entity === 'reviews' || $entity === 'comments') {
    $fromSql = $sqlIds($pdo, 'reviews');
    if ($fromSql !== null) return $fromSql;
    $j = json_decode((string)@file_get_contents($siteRoot . '/storage/modules/reviews/reviews.json'), true);
    $set = [];
    foreach (is_array($j['reviews'] ?? $j) ? ($j['reviews'] ?? $j) : [] as $r) {
      if (is_array($r) && isset($r['id'])) $set[(string)$r['id']] = true;
    }
    return $set;
  }
  if ($entity === 'posts') {
    $blogLib = $siteRoot . '/modules/blog/lib.php';
    if (!is_file($blogLib)) { $blogLib = FASTILIE_ROOT . '/modules/blog/lib.php'; }
    if (!function_exists('fi_blog_data_read') && is_file($blogLib)) {
      require_once $blogLib;
    }
    $j = function_exists('fi_blog_data_read')
      ? fi_blog_data_read($siteRoot)
      : json_decode((string)@file_get_contents($siteRoot . '/storage/modules/blog/data.json'), true);
    $set = [];
    foreach (is_array($j['posts'] ?? null) ? $j['posts'] : [] as $p) {
      if (is_array($p) && isset($p['id'])) $set[(string)$p['id']] = true;
    }
    return $set;
  }
  if ($entity === 'pages') {
    $set = [];
    $pgs = function_exists('fi_pages_read') ? (fi_pages_read($root)['pages'] ?? []) : [];
    foreach ($pgs as $pg) { if (is_array($pg) && isset($pg['slug'])) $set[(string)$pg['slug']] = true; }
    foreach (glob(fi_wpm_draft_pages_dir($root) . '/*.json') ?: [] as $df) {
      $dj = json_decode((string)@file_get_contents($df), true);
      if (is_array($dj) && !empty($dj['slug'])) $set['draft:' . (string)$dj['slug']] = true;
    }
    return $set;
  }
  if ($entity === 'forms') {
    $j = json_decode((string)@file_get_contents($siteRoot . '/storage/modules/forms/schemas.json'), true);
    return is_array($j) ? array_fill_keys(array_map('strval', array_keys($j)), true) : [];
  }
  if ($entity === 'menus') {
    $j = json_decode((string)@file_get_contents(fi_wpm_data_dir($root) . '/menus.json'), true);
    return is_array($j) ? array_fill_keys(array_map('strval', array_keys($j)), true) : [];
  }
  if ($entity === 'site_identity') {
    return is_file(fi_wpm_data_dir($root) . '/site-identity.json') ? ['site_identity' => true] : [];
  }
  if ($entity === 'redirects') {
    $seo = function_exists('fi_seo_read') ? fi_seo_read($root) : ['redirects' => []];
    $set = [];
    foreach (is_array($seo['redirects'] ?? null) ? $seo['redirects'] : [] as $r) {
      $f = (string)($r['from'] ?? '');
      if ($f === '') continue;
      $set[$f] = true;
      if (function_exists('fi_seo_redirect_canonical_key')) $set[fi_seo_redirect_canonical_key($f)] = true;
    }
    return $set;
  }
  return [];
}

function fi_wpm_reconcile_counts(array $job, string $root = FASTILIE_ROOT): array {
  $siteRoot = rtrim(str_replace('\\', '/', $root), '/');
  $siteHash = (string)($job['site_hash'] ?? '');
  $labels = fi_wpm_entity_labels();
  $srcCounts = is_array($job['manifest']['counts'] ?? null) ? $job['manifest']['counts'] : [];
  $stats = is_array($job['stats'] ?? null) ? $job['stats'] : [];
  $selected = is_array($job['options']['entities'] ?? null) ? $job['options']['entities'] : array_keys($stats);
  $entModMap = [
    'product_categories' => 'shop', 'product_tags' => 'shop', 'product_brands' => 'shop',
    'products' => 'shop', 'coupons' => 'shop', 'shipping' => 'shop', 'orders' => 'shop',
    'customers' => 'users', 'reviews' => 'reviews', 'comments' => 'reviews',
    'posts' => 'blog', 'categories' => 'blog', 'tags' => 'blog', 'forms' => 'forms', 'media' => 'media',
  ];
  $metaOnly = ['product_tags' => true, 'product_brands' => true, 'categories' => true, 'tags' => true];

  $rows = [];
  $totalSource = 0;
  $totalVerified = 0;
  $mismatchCount = 0;

  foreach (fi_wpm_entity_order() as $ent) {
    $srcCnt = max(0, (int)($srcCounts[$ent] ?? 0));
    $st = is_array($stats[$ent] ?? null) ? $stats[$ent] : [];
    $isSel = in_array($ent, $selected, true);
    if ($srcCnt === 0 && !$st && !$isSel) continue;

    $created = (int)($st['created'] ?? 0);
    $updated = (int)($st['updated'] ?? 0);
    $skipped = (int)($st['skipped'] ?? 0);
    $failed = (int)($st['failed'] ?? 0);
    $mapped = ($siteHash !== '') ? fi_wpm_map_list($siteHash, $ent, $root) : [];
    $mappedCount = count($mapped);

    $reqMod = $entModMap[$ent] ?? '';
    $modDisabled = ($reqMod !== '' && function_exists('fi_module_enabled') && !fi_module_enabled($reqMod, $root));

    $liveVerified = 0;
    $targetTotal = 0;
    if ($ent === 'media') {
      foreach ($mapped as $rec) {
        $u = (string)($rec['extra']['url'] ?? '');
        if ($u !== '' && is_file($siteRoot . '/' . ltrim($u, '/'))) $liveVerified++;
      }
      $targetTotal = $liveVerified;
    } elseif (isset($metaOnly[$ent])) {
      $liveVerified = $mappedCount;
      $targetTotal = $mappedCount;
    } else {
      $liveSet = fi_wpm_live_entity_ids($ent, $root);
      $targetTotal = count($liveSet);
      foreach ($mapped as $rec) {
        $fid = (string)($rec['fastilie_id'] ?? '');
        if ($fid === '') continue;
        $hit = isset($liveSet[$fid]);
        if (!$hit && $ent === 'redirects' && function_exists('fi_seo_redirect_canonical_key')) {
          $hit = isset($liveSet[fi_seo_redirect_canonical_key($fid)]);
        }
        if ($hit) $liveVerified++;
      }
    }

    if (!$isSel) {
      $status = 'not_selected';
      $note = 'در این مهاجرت انتخاب نشده است';
    } elseif ($modDisabled) {
      $status = 'module_disabled';
      $note = 'ماژول «' . $reqMod . '» در پروفایل فعلی خاموش است';
    } elseif ($failed === 0 && ($srcCnt === 0 || $liveVerified >= $srcCnt)) {
      $status = 'matched';
      $note = 'تطبیق کامل با دیتابیس/فایل زنده فستی‌لای';
    } else {
      $status = 'mismatch';
      $mismatchCount++;
      $diff = max(0, $srcCnt - $liveVerified);
      $note = $failed > 0
        ? ($failed . ' مورد با خطا مواجه شد (' . $liveVerified . ' از ' . $srcCnt . ' در مقصد تأیید شد)')
        : ($diff . ' مورد از مبدأ در مقصد زنده پیدا نشد');
    }

    if ($isSel && !$modDisabled) {
      $totalSource += $srcCnt;
      $totalVerified += min($srcCnt, $liveVerified);
    }

    $rows[] = [
      'entity' => $ent,
      'label' => $labels[$ent] ?? $ent,
      'selected' => $isSel,
      'source_count' => $srcCnt,
      'created' => $created,
      'updated' => $updated,
      'skipped' => $skipped,
      'failed' => $failed,
      'mapped_count' => $mappedCount,
      'live_verified_count' => $liveVerified,
      'target_total_count' => $targetTotal,
      'status' => $status,
      'note' => $note,
    ];
  }

  return [
    'all_matched' => ($mismatchCount === 0),
    'total_source' => $totalSource,
    'total_live_verified' => $totalVerified,
    'mismatch_count' => $mismatchCount,
    'rows' => $rows,
  ];
}

function fi_wpm_analyze_blog_urls(array $job, string $root = FASTILIE_ROOT): array {
  $blogLib = rtrim($root, '/') . '/modules/blog/lib.php';
  if (!is_file($blogLib)) $blogLib = FASTILIE_ROOT . '/modules/blog/lib.php';
  if (!function_exists('fi_blog_data_read') && is_file($blogLib)) {
    require_once $blogLib;
  }
  $blogBase = function_exists('fi_route_base') ? fi_route_base('blog', $root) : 'blog';
  $blogData = function_exists('fi_blog_data_read') ? fi_blog_data_read($root) : ['posts' => [], 'permalink_mode' => 'prefix'];
  $currentMode = function_exists('fi_blog_valid_permalink_mode')
    ? fi_blog_valid_permalink_mode((string)($blogData['permalink_mode'] ?? 'prefix'))
    : 'prefix';

  $siteHash = (string)($job['site_hash'] ?? '');
  $mappedPosts = ($siteHash !== '' && function_exists('fi_wpm_map_list')) ? fi_wpm_map_list($siteHash, 'posts', $root) : [];
  $mappedSet = [];
  foreach ($mappedPosts as $rec) {
    $fid = (string)($rec['fastilie_id'] ?? '');
    if ($fid !== '') $mappedSet[$fid] = true;
  }

  $votes = ['prefix' => 0, 'root' => 0, 'category' => 0];
  $sampleOld = '';
  $importedCount = 0;
  $publishedImported = 0;
  $diffFromCurrent = 0;

  foreach (is_array($blogData['posts'] ?? null) ? $blogData['posts'] : [] as $post) {
    if (!is_array($post)) continue;
    $pid = (string)($post['id'] ?? '');
    if ($mappedSet && !isset($mappedSet[$pid]) && !str_starts_with($pid, 'wp_')) continue;
    $importedCount++;
    $isPub = ($post['status'] ?? '') === 'published';
    if ($isPub) $publishedImported++;
    $rawSrc = trim((string)($post['source_path'] ?? ''));
    if ($rawSrc === '') continue;
    $normOld = function_exists('fi_wpm_audit_norm_legacy_path') ? fi_wpm_audit_norm_legacy_path($rawSrc) : '/' . trim($rawSrc, '/');
    $normOld = explode('?', $normOld, 2)[0];
    if ($normOld === '' || $normOld === '/') continue;
    if ($sampleOld === '' && $isPub) $sampleOld = $normOld . '/';

    $segs = array_values(array_filter(explode('/', trim($normOld, '/')), static fn($s): bool => $s !== ''));
    if (count($segs) === 1) {
      $votes['root']++;
    } elseif (count($segs) === 2 && strtolower($segs[0]) === strtolower($blogBase)) {
      $votes['prefix']++;
    } elseif (count($segs) >= 3 && strtolower($segs[0]) === strtolower($blogBase)) {
      $votes['category']++;
    } elseif (count($segs) === 2) {
      $votes['category']++;
    }

    if ($isPub && function_exists('fi_blog_post_path')) {
      $curPath = rtrim(fi_blog_post_path($post, $currentMode, $root, false), '/');
      if ($curPath !== '' && $curPath !== rtrim($normOld, '/')) {
        $diffFromCurrent++;
      }
    }
  }

  arsort($votes);
  $topMode = (string)array_key_first($votes);
  $detectedMode = ($votes[$topMode] ?? 0) > 0 ? $topMode : 'prefix';
  if ($sampleOld === '' && $importedCount > 0) {
    $sampleOld = '/' . $blogBase . '/sample-post/';
  }

  return [
    'blog_base' => $blogBase,
    'detected_mode' => $detectedMode,
    'current_mode' => $currentMode,
    'sample_old_url' => $sampleOld,
    'imported_posts_count' => $importedCount,
    'published_imported_count' => $publishedImported,
    'diff_from_current_count' => $diffFromCurrent,
    'votes' => $votes,
  ];
}

function fi_wpm_build_migration_report(array $job, string $root = FASTILIE_ROOT, bool $persist = true): array {
  $reconciliation = fi_wpm_reconcile_counts($job, $root);
  $urlAudit = fi_wpm_audit_all_legacy_urls($job, $root);
  $report = [
    'job_id' => (string)($job['job_id'] ?? ''),
    'site_url' => (string)($job['site_url'] ?? ''),
    'status' => (string)($job['status'] ?? ''),
    'created_at' => (string)($job['created_at'] ?? ''),
    'updated_at' => (string)($job['updated_at'] ?? ''),
    'generated_at' => gmdate('c'),
    'stats' => is_array($job['stats'] ?? null) ? $job['stats'] : [],
    'source_counts' => is_array($job['manifest']['counts'] ?? null) ? $job['manifest']['counts'] : [],
    'rewritten_links_count' => (int)($job['rewritten_links_count'] ?? 0),
    'currency_info' => is_array($job['currency_info'] ?? null) ? $job['currency_info'] : [],
    'updated_after' => (string)($job['updated_after'] ?? ''),
    'entity_labels' => fi_wpm_entity_labels(),
    'design_tokens' => is_array($job['design_tokens'] ?? null) ? $job['design_tokens'] : [],
    'elementor_drafts' => is_array($job['elementor_drafts'] ?? null) ? $job['elementor_drafts'] : [],
    'password_reset_customers' => (int)($job['password_reset_customers'] ?? 0),
    'failed_count' => count(is_array($job['failed'] ?? null) ? $job['failed'] : []),
    'failed_items' => array_map(static fn(array $f): array => [
      'entity' => $f['entity'] ?? '',
      'id' => $f['id'] ?? '',
      'error' => $f['error'] ?? '',
    ], is_array($job['failed'] ?? null) ? $job['failed'] : []),
    'reconciliation' => $reconciliation,
    'url_audit' => $urlAudit,
    'blog_url_analysis' => fi_wpm_analyze_blog_urls($job, $root),
    'logs' => is_array($job['logs'] ?? null) ? $job['logs'] : [],
  ];
  if ($persist && !empty($report['job_id']) && fi_wpm_valid_job_id($report['job_id'])) {
    $dir = fi_wpm_job_dir($report['job_id'], $root);
    if ($dir !== null) fi_wpm_write_json($dir . '/report.json', $report);
  }
  return $report;
}
