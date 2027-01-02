<?php
declare(strict_types=1);

/**
 * Media importer for Fastilie WordPress Migrator.
 * Imports verified images from ZIP archive or SSRF-safe remote download into
 * uploads/wp-import/YYYY/MM/, registers them in modules/media/media-core.php,
 * and maintains old_url -> new_url rewrite mapping.
 */

// Lazy-loaded inside fi_wpm_register_media_record() only when media module is enabled.

function fi_wpm_rewrite_media_urls(string $html, array $urlMap): string {
  if ($html === '' || !$urlMap) {
    return $html;
  }
  $search = [];
  $replace = [];
  $normMap = [];
  $baseMap = [];
  foreach ($urlMap as $old => $new) {
    $old = trim((string)$old);
    $new = trim((string)$new);
    if ($old === '' || $new === '') {
      continue;
    }
    $search[] = $old;
    $replace[] = $new;
    if (str_starts_with($old, 'https://')) {
      $search[] = 'http://' . substr($old, 8);
      $replace[] = $new;
    } elseif (str_starts_with($old, 'http://')) {
      $search[] = 'https://' . substr($old, 7);
      $replace[] = $new;
    }
    $dec = rawurldecode($old);
    if ($dec !== $old) {
      $search[] = $dec;
      $replace[] = $new;
    }
    $norm = fi_wpm_norm_media_path($old);
    if ($norm !== '') {
      $normMap[$norm] = $new;
      $noScaled = (string)preg_replace('/-scaled(?=\.[a-z0-9]{2,5}$)/i', '', $norm);
      if ($noScaled !== $norm) $normMap[$noScaled] = $new;
      $bn = basename($noScaled);
      if ($bn !== '' && str_contains($bn, '.') && !isset($baseMap[$bn])) {
        $baseMap[$bn] = $new;
      }
    }
  }
  $html = str_replace($search, $replace, $html);

  if ($normMap) {
    $lookup = static function (string $rawUrl) use ($normMap, $baseMap): ?string {
      $n = fi_wpm_norm_media_path($rawUrl);
      if ($n === '') return null;
      if (isset($normMap[$n])) return $normMap[$n];
      $noScaled = (string)preg_replace('/-scaled(?=\.[a-z0-9]{2,5}$)/i', '', $n);
      if (isset($normMap[$noScaled])) return $normMap[$noScaled];
      if (str_contains($noScaled, 'wp-content/uploads/')) {
        $bn = basename($noScaled);
        if ($bn !== '' && isset($baseMap[$bn])) return $baseMap[$bn];
      }
      return null;
    };

    // Rewrite src / data-src / data-lazy-src / href / poster even with WP -WxH thumbnail suffixes
    $html = (string)preg_replace_callback(
      '/\b(src|data-src|data-lazy-src|data-original|poster|href)\s*=\s*(["\'])([^"\']+\.(?:jpe?g|png|webp|gif|svg)(?:\?[^"\']*)?)\2/i',
      static function (array $m) use ($lookup): string {
        $rep = $lookup($m[3]);
        return $rep !== null ? ($m[1] . '=' . $m[2] . $rep . $m[2]) : $m[0];
      },
      $html
    );

    // Rewrite or strip stale WordPress srcset attributes pointing to mapped images so browser uses local src
    $html = (string)preg_replace_callback(
      '/\s+srcset\s*=\s*(["\'])([^"\']+)\1/i',
      static function (array $m) use ($lookup): string {
        $parts = preg_split('/\s*,\s*/', trim($m[2])) ?: [];
        $matchedAny = false;
        foreach ($parts as $p) {
          $tok = preg_split('/\s+/', trim($p))[0] ?? '';
          if ($tok !== '' && $lookup($tok) !== null) {
            $matchedAny = true;
            break;
          }
        }
        return $matchedAny ? '' : $m[0];
      },
      $html
    );
  }
  return $html;
}

function fi_wpm_resolve_media_url(string $siteHash, mixed $mediaId, string $root = FASTILIE_ROOT): string {
  $idStr = trim((string)$mediaId);
  if ($idStr === '' || $idStr === '0') {
    return '';
  }
  $mapped = fi_wpm_map_get($siteHash, 'media', $idStr, $root);
  if (is_array($mapped) && !empty($mapped['extra']['url'])) {
    return (string)$mapped['extra']['url'];
  }
  return '';
}

function fi_wpm_register_media_record(array $item, string $root = FASTILIE_ROOT): void {
  if (function_exists('fi_module_enabled') && !fi_module_enabled('media', $root)) return;
  if (!function_exists('fi_media_read_index') && is_file(FASTILIE_ROOT . '/modules/media/media-core.php')) {
    require_once FASTILIE_ROOT . '/modules/media/media-core.php';
  }
  if (empty($item['folder'])) $item['folder'] = 'wp-import';
  if (function_exists('fi_media_sql_pdo') && fi_media_sql_pdo($root) !== null && function_exists('fi_media_sql_insert')) {
    fi_media_sql_insert($item, $root);
    return;
  }
  if (!function_exists('fi_media_read_index') || !function_exists('fi_media_write_index')) {
    return;
  }
  $writeFn = static function () use ($item, $root): void {
    $items = fi_media_read_index($root);
    array_unshift($items, $item);
    fi_media_write_index($items, $root);
  };
  if (function_exists('fi_with_lock')) {
    fi_with_lock('media_index', $writeFn, $root);
  } else {
    $writeFn();
  }
}

function fi_wpm_is_svg_media(array $item): bool {
  $mime = strtolower(trim((string)($item['mime_type'] ?? ($item['mime'] ?? ''))));
  if ($mime === 'image/svg+xml' || $mime === 'image/svg') {
    return true;
  }
  foreach ([(string)($item['relative_path'] ?? ''), (string)($item['source_url'] ?? '')] as $rawPath) {
    if ($rawPath === '') continue;
    $path = (string)(parse_url($rawPath, PHP_URL_PATH) ?: $rawPath);
    if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'svg') {
      return true;
    }
  }
  return false;
}

function fi_wpm_norm_media_path(string $raw): string {
  $raw = trim(str_replace('\\', '/', $raw));
  if ($raw === '') return '';
  $path = (string)(parse_url($raw, PHP_URL_PATH) ?: $raw);
  $path = strtolower(ltrim(rawurldecode($path), '/'));
  // Strip WP thumbnail dimension suffix (e.g. -300x200.jpg -> .jpg)
  $path = (string)preg_replace('/-\d+x\d+(?=\.[a-z0-9]{2,5}$)/i', '', $path);
  $path = (string)preg_replace('/-scaled(?=\.[a-z0-9]{2,5}$)/i', '', $path);
  return $path;
}

function fi_wpm_collect_referenced_media(array $job, array $orderedEntities, array $prodFilterOpts = []): array {
  $ids = [];
  $paths = [];
  $basenames = [];
  $extractDir = (string)($job['extract_dir'] ?? '');
  if ($extractDir === '' || !is_dir($extractDir)) {
    return ['ids' => [], 'paths' => [], 'basenames' => []];
  }
  $addId = static function ($v) use (&$ids): void {
    $s = trim((string)$v);
    if ($s !== '' && $s !== '0') $ids[$s] = true;
  };
  $addUrl = static function ($u) use (&$paths, &$basenames): void {
    $n = fi_wpm_norm_media_path((string)$u);
    if ($n === '') return;
    $paths[$n] = true;
    $bn = basename($n);
    if ($bn !== '' && str_contains($bn, '.')) $basenames[$bn] = true;
  };
  $scanHtml = static function (string $html) use ($addId, $addUrl): void {
    if ($html === '') return;
    if (preg_match_all('/\bwp-image-(\d+)\b/i', $html, $m)) {
      foreach ($m[1] as $id) $addId($id);
    }
    if (preg_match_all('/(?:src|data-src|data-lazy-src|data-original|poster|href)\s*=\s*[\"\']([^\"\']+\.(?:jpe?g|png|webp|gif|svg)(?:\?[^\"\']*)?)[\"\']/i', $html, $m)) {
      foreach ($m[1] as $u) $addUrl($u);
    }
    if (preg_match_all('#https?://[^\s\"\'<>\\\\]+\.(?:jpe?g|png|webp|gif|svg)#i', $html, $m)) {
      foreach ($m[0] as $u) $addUrl($u);
    }
  };

  if (in_array('site_identity', $orderedEntities, true) && !empty($job['manifest']['site_profile']) && is_array($job['manifest']['site_profile'])) {
    $sp = $job['manifest']['site_profile'];
    foreach (['logo_id', 'favicon_id', 'site_icon_id'] as $k) { if (!empty($sp[$k])) $addId($sp[$k]); }
    foreach (['logo_url', 'favicon_url', 'site_icon_url'] as $k) { if (!empty($sp[$k])) $addUrl($sp[$k]); }
  }

  $scanEntities = array_values(array_intersect($orderedEntities, ['posts', 'pages', 'products', 'product_categories', 'product_brands']));
  foreach ($scanEntities as $ent) {
    $items = fi_wpm_load_zip_entity($extractDir, $ent);
    foreach ($items as $it) {
      if (!is_array($it)) continue;
      if ($ent === 'products' && function_exists('fi_wpm_product_matches_filters') && !fi_wpm_product_matches_filters($it, $prodFilterOpts)) {
        continue;
      }
      foreach (['featured_media_id', 'image_id', 'thumbnail_id'] as $k) {
        if (!empty($it[$k])) $addId($it[$k]);
      }
      foreach (['featured_image_url', 'cover_url', 'thumbnail_url'] as $uk) {
        if (!empty($it[$uk]) && is_string($it[$uk])) $addUrl($it[$uk]);
      }
      if (!empty($it['gallery_media_ids']) && is_array($it['gallery_media_ids'])) {
        foreach ($it['gallery_media_ids'] as $gid) $addId($gid);
      }
      if (!empty($it['variations']) && is_array($it['variations'])) {
        foreach ($it['variations'] as $var) {
          if (is_array($var) && !empty($var['image_id'])) $addId($var['image_id']);
        }
      }
      foreach (['rendered_html', 'content', 'body', 'description', 'short_description', 'excerpt'] as $hk) {
        if (!empty($it[$hk]) && is_string($it[$hk])) $scanHtml($it[$hk]);
      }
      if (!empty($it['elementor_data'])) {
        $scanHtml(is_string($it['elementor_data']) ? $it['elementor_data'] : (string)json_encode($it['elementor_data'], JSON_UNESCAPED_SLASHES));
      }
    }
  }
  return ['ids' => $ids, 'paths' => $paths, 'basenames' => $basenames];
}

function fi_wpm_media_matches_scope(array $item, array $job): bool {
  $scope = (string)($job['options']['media_scope'] ?? 'all');
  if ($scope !== 'used') {
    return true;
  }
  $filter = is_array($job['media_filter'] ?? null) ? $job['media_filter'] : null;
  if ($filter === null) {
    // REST jobs do not have full content pre-downloaded; allow if no pre-index exists.
    return true;
  }
  $wpId = trim((string)($item['id'] ?? ''));
  if ($wpId !== '' && !empty($filter['ids'][$wpId])) {
    return true;
  }
  foreach ([(string)($item['source_url'] ?? ''), (string)($item['relative_path'] ?? '')] as $u) {
    $n = fi_wpm_norm_media_path($u);
    if ($n === '') continue;
    if (!empty($filter['paths'][$n])) return true;
    $bn = basename($n);
    if ($bn !== '' && !empty($filter['basenames'][$bn])) return true;
  }
  return false;
}

function fi_wpm_is_non_image_media(array $item): ?string {
  if (fi_wpm_is_svg_media($item)) {
    return null;
  }
  $mime = strtolower(trim((string)($item['mime_type'] ?? ($item['mime'] ?? ''))));
  if ($mime !== '' && !str_starts_with($mime, 'image/')) {
    return $mime;
  }
  $checkPaths = [(string)($item['relative_path'] ?? ''), (string)($item['source_url'] ?? '')];
  $skipExts = [
    'json', 'ttf', 'otf', 'woff', 'woff2', 'eot', 'pdf', 'mp4', 'mov', 'webm',
    'avi', 'mp3', 'wav', 'ogg', 'zip', 'rar', '7z', 'doc', 'docx', 'xls', 'xlsx',
    'ppt', 'pptx', 'txt', 'csv', 'css', 'js', 'xml',
  ];
  foreach ($checkPaths as $rawPath) {
    if ($rawPath === '') continue;
    $path = (string)(parse_url($rawPath, PHP_URL_PATH) ?: $rawPath);
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if ($ext !== '' && in_array($ext, $skipExts, true)) {
      return 'ext:' . $ext;
    }
  }
  return null;
}

function fi_wpm_import_media_item(array $item, array &$job, string $root = FASTILIE_ROOT): array {
  $wpId = trim((string)($item['id'] ?? ''));
  $sourceUrl = trim((string)($item['source_url'] ?? ''));
  $relPath = ltrim(str_replace('\\', '/', trim((string)($item['relative_path'] ?? ''))), '/');
  $alt = mb_substr(trim((string)($item['alt_text'] ?? '')), 0, 200);
  $siteHash = (string)($job['site_hash'] ?? '');
  $policy = (string)($job['options']['conflict_policy'] ?? 'skip');

  if ($wpId === '') {
    return ['status' => 'failed', 'error' => 'شناسه رسانه در فایل مبدا خالی است.'];
  }

  $existing = fi_wpm_map_get($siteHash, 'media', $wpId, $root);
  if ($existing !== null && $policy === 'skip') {
    $oldNew = (string)($existing['extra']['url'] ?? '');
    $oldAbs = $oldNew !== '' ? (rtrim($root, '/') . '/' . ltrim($oldNew, '/')) : '';
    if ($oldAbs !== '' && is_file($oldAbs)) {
      if ($sourceUrl !== '') {
        $job['url_map'][$sourceUrl] = $oldNew;
      }
      return ['status' => 'skipped', 'fastilie_id' => $existing['fastilie_id'], 'url' => $oldNew];
    }
  }

  $includeSvg = array_key_exists('include_svg', (array)($job['options'] ?? []))
    ? (bool)$job['options']['include_svg']
    : true;
  if (!$includeSvg && fi_wpm_is_svg_media($item)) {
    return ['status' => 'skipped', 'reason' => 'svg_disabled'];
  }
  if (!fi_wpm_media_matches_scope($item, $job)) {
    return ['status' => 'skipped', 'reason' => 'unused_media'];
  }

  $nonImg = fi_wpm_is_non_image_media($item);
  if ($nonImg !== null) {
    return ['status' => 'skipped', 'reason' => 'non_image', 'mime' => $nonImg];
  }

  $tmpDownloaded = null;
  $srcFile = null;

  // Prefer bundled ZIP media file when present
  $extractDir = (string)($job['extract_dir'] ?? '');
  if ($extractDir !== '' && $relPath !== '' && !str_contains($relPath, '..')) {
    $candidate = $extractDir . '/' . $relPath;
    if (!is_file($candidate) && !str_starts_with($relPath, 'media/')) {
      $candidate = $extractDir . '/media/' . $relPath;
    }
    $realExtract = realpath($extractDir);
    $realCand = realpath($candidate);
    if ($realExtract !== false && $realCand !== false && str_starts_with($realCand, $realExtract . DIRECTORY_SEPARATOR) && is_file($realCand)) {
      $srcFile = $realCand;
    }
  }

  // Fallback to SSRF-safe remote download
  if ($srcFile === null && $sourceUrl !== '') {
    $tmpDir = fi_wpm_data_dir($root) . '/tmp';
    if (!is_dir($tmpDir)) {
      @mkdir($tmpDir, 0750, true);
    }
    $tmpDownloaded = $tmpDir . '/dl_' . bin2hex(random_bytes(8));
    $dl = fi_wpm_http_get($sourceUrl, [], $tmpDownloaded, FI_WPM_MAX_FILE_BYTES);
    if (!$dl['ok'] || (int)($dl['status'] ?? 0) >= 400) {
      @unlink($tmpDownloaded);
      $msg = (string)($dl['message'] ?? ('کد خطای HTTP: ' . (int)($dl['status'] ?? 0)));
      return ['status' => 'failed', 'error' => 'دانلود تصویر ناموفق بود: ' . $msg];
    }
    $srcFile = $tmpDownloaded;
  }

  if ($srcFile === null) {
    return ['status' => 'failed', 'error' => 'منبع فایل رسانه (در ZIP یا آدرس اینترنتی) یافت نشد.'];
  }

  $verify = fi_wpm_verify_image($srcFile);
  if (!$verify['ok']) {
    if ($tmpDownloaded !== null) {
      @unlink($tmpDownloaded);
    }
    if (!empty($verify['skip'])) {
      return ['status' => 'skipped', 'reason' => 'non_image', 'message' => (string)$verify['message']];
    }
    return ['status' => 'failed', 'error' => (string)$verify['message']];
  }

  $subRel = 'uploads/wp-import/' . gmdate('Y/m');
  $destDir = rtrim($root, '/') . '/' . $subRel;
  if (!is_dir($destDir) && !@mkdir($destDir, 0755, true)) {
    if ($tmpDownloaded !== null) {
      @unlink($tmpDownloaded);
    }
    return ['status' => 'failed', 'error' => 'ساخت پوشه ذخیره رسانه‌ها ناموفق بود.'];
  }
  if (function_exists('fi_media_ensure_uploads_guard')) {
    fi_media_ensure_uploads_guard($root);
  }

  $mediaId = $existing !== null ? (string)$existing['fastilie_id'] : ('wpm_' . substr(hash('sha256', $siteHash . '_' . $wpId), 0, 12));
  $safeWp = preg_replace('/[^a-zA-Z0-9_-]/', '', $wpId);
  $filename = 'wp_' . ($safeWp !== '' ? $safeWp : 'img') . '_' . substr($mediaId, -6) . '.' . $verify['ext'];
  $destAbs = $destDir . '/' . $filename;

  if (isset($verify['sanitized_content']) && is_string($verify['sanitized_content'])) {
    $copied = @file_put_contents($destAbs, $verify['sanitized_content'], LOCK_EX) !== false;
  } else {
    $copied = @copy($srcFile, $destAbs);
  }
  if ($tmpDownloaded !== null) {
    @unlink($tmpDownloaded);
  }
  if (!$copied) {
    return ['status' => 'failed', 'error' => 'کپی فایل تصویر به پوشه آپلودها ناموفق بود.'];
  }
  @chmod($destAbs, 0644);

  $newUrl = '/' . $subRel . '/' . $filename;
  $record = [
    'id' => $mediaId,
    'filename' => $filename,
    'rel_path' => $subRel . '/' . $filename,
    'url' => $newUrl,
    'thumb_rel' => $subRel . '/' . $filename,
    'thumb_url' => $newUrl,
    'alt' => $alt,
    'mime' => $verify['mime'],
    'size' => (int)$verify['size'],
    'width' => (int)$verify['width'],
    'height' => (int)$verify['height'],
    'webp_converted' => $verify['ext'] === 'webp',
    'created_at' => gmdate('c'),
  ];

  if ($existing === null) {
    fi_wpm_register_media_record($record, $root);
  }

  fi_wpm_map_set($siteHash, 'media', $wpId, $mediaId, [
    'url' => $newUrl,
    'source_url' => $sourceUrl,
  ], $root);

  if ($sourceUrl !== '') {
    $job['url_map'][$sourceUrl] = $newUrl;
  }

  return [
    'status' => $existing !== null ? 'updated' : 'created',
    'fastilie_id' => $mediaId,
    'url' => $newUrl,
  ];
}

/**
 * Incrementally record media IDs & URLs referenced by an imported REST item
 * so media_scope='used' works accurately in live REST migrations too.
 */
function fi_wpm_record_item_media_refs(string $entity, array $item, array $res, array &$job): void {
  if (($job['options']['media_scope'] ?? 'all') !== 'used') return;
  if (!isset($job['media_filter']) || !is_array($job['media_filter'])) {
    $job['media_filter'] = ['ids' => [], 'paths' => [], 'basenames' => []];
  }
  $addId = static function ($v) use (&$job): void {
    $s = trim((string)$v);
    if ($s !== '' && $s !== '0') $job['media_filter']['ids'][$s] = true;
  };
  $addUrl = static function (string $u) use (&$job): void {
    $n = fi_wpm_norm_media_path($u);
    if ($n === '') return;
    $job['media_filter']['paths'][$n] = true;
    $bn = basename($n);
    if ($bn !== '') $job['media_filter']['basenames'][$bn] = true;
  };
  $scanHtml = static function (string $html) use ($addId, $addUrl): void {
    if ($html === '') return;
    if (preg_match_all('/\bwp-image-(\d+)\b/i', $html, $m)) {
      foreach ($m[1] as $id) $addId($id);
    }
    if (preg_match_all('/(?:src|data-src|data-lazy-src|data-original|poster|href)\s*=\s*[\"\']([^\"\']+\.(?:jpe?g|png|webp|gif|svg)(?:\?[^\"\']*)?)[\"\']/i', $html, $m)) {
      foreach ($m[1] as $u) $addUrl($u);
    }
    if (preg_match_all('#https?://[^\s\"\'<>\\\\]+\.(?:jpe?g|png|webp|gif|svg)#i', $html, $m)) {
      foreach ($m[0] as $u) $addUrl($u);
    }
  };

  if ($entity === 'site_identity') {
    foreach (['logo_id', 'favicon_id', 'site_icon_id'] as $k) { if (!empty($item[$k])) $addId($item[$k]); }
    foreach (['logo_url', 'favicon_url', 'site_icon_url'] as $k) { if (!empty($item[$k])) $addUrl((string)$item[$k]); }
    return;
  }

  foreach (['featured_media_id', 'image_id', 'thumbnail_id'] as $k) {
    if (!empty($item[$k])) $addId($item[$k]);
  }
  foreach (['featured_image_url', 'cover_url', 'thumbnail_url'] as $uk) {
    if (!empty($item[$uk]) && is_string($item[$uk])) $addUrl($item[$uk]);
  }
  if (!empty($item['gallery_media_ids']) && is_array($item['gallery_media_ids'])) {
    foreach ($item['gallery_media_ids'] as $gid) $addId($gid);
  }
  if (!empty($item['variations']) && is_array($item['variations'])) {
    foreach ($item['variations'] as $var) {
      if (is_array($var) && !empty($var['image_id'])) $addId($var['image_id']);
    }
  }
  foreach (['rendered_html', 'content', 'body', 'description', 'short_description', 'excerpt'] as $hk) {
    if (!empty($item[$hk]) && is_string($item[$hk])) $scanHtml($item[$hk]);
  }
  foreach (['elementor_data', 'elementor_blocks', 'layout_tree'] as $ek) {
    if (!empty($item[$ek])) {
      $scanHtml(is_string($item[$ek]) ? $item[$ek] : (string)json_encode($item[$ek], JSON_UNESCAPED_SLASHES));
    }
  }

  $fid = trim((string)($res['fastilie_id'] ?? ''));
  if ($fid === '') return;
  if (!isset($job['deferred_media_links']) || !is_array($job['deferred_media_links'])) {
    $job['deferred_media_links'] = ['posts' => [], 'pages' => [], 'products' => []];
  }
  if ($entity === 'posts') {
    $job['deferred_media_links']['posts'][$fid] = [
      'featured_media_id' => trim((string)($item['featured_media_id'] ?? '')),
    ];
  } elseif ($entity === 'pages') {
    $job['deferred_media_links']['pages'][$fid] = [
      'draft' => !empty($res['draft']),
    ];
  } elseif ($entity === 'products') {
    $job['deferred_media_links']['products'][$fid] = [
      'featured_media_id' => trim((string)($item['featured_media_id'] ?? '')),
      'gallery_media_ids' => is_array($item['gallery_media_ids'] ?? null) ? array_values($item['gallery_media_ids']) : [],
    ];
  }
}

/**
 * After deferred REST 'media' finishes (media_scope='used'), attach covers & rewrite inline image URLs
 * on already-imported posts, pages, and products, then rebuild static blog HTML.
 */
function fi_wpm_backfill_deferred_media(array &$job, string $root = FASTILIE_ROOT): array {
  $links = is_array($job['deferred_media_links'] ?? null) ? $job['deferred_media_links'] : [];
  $urlMap = is_array($job['url_map'] ?? null) ? $job['url_map'] : [];
  $siteHash = (string)($job['site_hash'] ?? '');
  if ($siteHash !== '' && function_exists('fi_wpm_map_list')) {
    foreach (fi_wpm_map_list($siteHash, 'media', $root) as $mRow) {
      $su = trim((string)($mRow['extra']['source_url'] ?? ''));
      $nu = trim((string)($mRow['extra']['url'] ?? ''));
      if ($su !== '' && $nu !== '' && !isset($urlMap[$su])) {
        $urlMap[$su] = $nu;
      }
    }
  }
  $updatedPosts = 0;
  $updatedPages = 0;
  $updatedProducts = 0;

  // 1. Blog posts (covers + inline images)
  if (!empty($links['posts']) && is_array($links['posts'])) {
    $blogLib = rtrim($root, '/') . '/modules/blog/lib.php';
    if (!is_file($blogLib)) $blogLib = FASTILIE_ROOT . '/modules/blog/lib.php';
    if (!function_exists('fi_blog_data_read') && is_file($blogLib)) {
      require_once $blogLib;
    }
    if (function_exists('fi_blog_data_read') && function_exists('fi_blog_data_write')) {
      $data = fi_blog_data_read($root);
      $changed = false;
      foreach ($data['posts'] as $idx => $post) {
        if (!is_array($post)) continue;
        $pid = (string)($post['id'] ?? '');
        if ($pid === '' || !isset($links['posts'][$pid])) continue;
        $postChanged = false;
        $featId = (string)($links['posts'][$pid]['featured_media_id'] ?? '');
        if ($featId !== '' && trim((string)($post['cover'] ?? '')) === '') {
          $cov = fi_wpm_resolve_media_url($siteHash, $featId, $root);
          if ($cov !== '') {
            $data['posts'][$idx]['cover'] = $cov;
            $postChanged = true;
          }
        }
        if ($urlMap && !empty($post['content']) && is_string($post['content'])) {
          $newContent = fi_wpm_rewrite_media_urls($post['content'], $urlMap);
          if ($newContent !== $post['content']) {
            $data['posts'][$idx]['content'] = $newContent;
            $postChanged = true;
          }
        }
        if ($postChanged) {
          $changed = true;
          $updatedPosts++;
        }
      }
      if ($changed) {
        fi_blog_data_write($data, $root);
        if (function_exists('fi_wpm_render_blog_static')) {
          fi_wpm_render_blog_static($root);
        }
      }
    }
  }

  // 2. Pages (published HTML files + Elementor drafts)
  if (!empty($links['pages']) && is_array($links['pages']) && $urlMap) {
    $siteRoot = rtrim($root, '/');
    foreach ($links['pages'] as $slug => $meta) {
      $cleanSlug = ltrim(str_replace('draft:', '', (string)$slug), '/');
      if ($cleanSlug === '' || str_contains($cleanSlug, '..')) continue;
      $candFiles = [
        $siteRoot . '/' . $cleanSlug . '/index.html',
        $siteRoot . '/' . $cleanSlug . '.html',
      ];
      foreach ($candFiles as $cf) {
        if (!is_file($cf)) continue;
        $orig = (string)@file_get_contents($cf);
        $rew = fi_wpm_rewrite_media_urls($orig, $urlMap);
        if ($rew !== $orig) {
          @file_put_contents($cf, $rew, LOCK_EX);
          $updatedPages++;
        }
      }
    }
  }

  // 3. Products (cover, gallery, description)
  if (!empty($links['products']) && is_array($links['products']) && function_exists('fi_db_is_sql') && fi_db_is_sql($root)) {
    try {
      $pdo = fi_db($root);
      if ($pdo !== null) {
        $t = fi_db_table('shop_products', $root);
        foreach ($links['products'] as $pid => $meta) {
          $st = $pdo->prepare("SELECT id, image, gallery, description FROM {$t} WHERE id = :id LIMIT 1");
          $st->execute([':id' => $pid]);
          $row = $st->fetch(PDO::FETCH_ASSOC);
          if (!is_array($row)) continue;
          $newImg = (string)($row['image'] ?? '');
          $featId = (string)($meta['featured_media_id'] ?? '');
          if ($newImg === '' && $featId !== '') {
            $newImg = fi_wpm_resolve_media_url($siteHash, $featId, $root);
          }
          $galArr = json_decode((string)($row['gallery'] ?? '[]'), true);
          if (!is_array($galArr)) $galArr = [];
          foreach ((array)($meta['gallery_media_ids'] ?? []) as $gid) {
            $gu = fi_wpm_resolve_media_url($siteHash, $gid, $root);
            if ($gu !== '' && !in_array($gu, $galArr, true)) $galArr[] = $gu;
          }
          $newDesc = $urlMap ? fi_wpm_rewrite_media_urls((string)($row['description'] ?? ''), $urlMap) : (string)($row['description'] ?? '');
          $upd = $pdo->prepare("UPDATE {$t} SET image = :img, gallery = :gal, description = :dsc WHERE id = :id");
          $upd->execute([
            ':img' => $newImg,
            ':gal' => json_encode($galArr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':dsc' => $newDesc,
            ':id' => $pid,
          ]);
          $updatedProducts++;
        }
      }
    } catch (Throwable $e) {}
  }

  return ['posts' => $updatedPosts, 'pages' => $updatedPages, 'products' => $updatedProducts];
}
