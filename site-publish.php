<?php
declare(strict_types=1);

/** Atomic Site Publishing, Backups, Rollback & Preview Rewriting (split from site-manager.php). */

/** Create a backup snapshot of the current live user-site files inside storage/site/backups/. */
function fi_site_create_backup(
  string $reason,
  string $sourceName,
  string $root = FASTILIE_ROOT
): array {
  $root = rtrim($root, '/');
  $liveFiles = fi_site_discover_live_files($root);
  if (!$liveFiles) {
    return ['ok' => true, 'backup' => null];
  }

  $backupId = 'bkp_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(4));
  $backupDir = fi_site_storage_dir($root) . '/backups/' . $backupId;
  if (!is_dir($backupDir) && !@mkdir($backupDir, 0750, true) && !is_dir($backupDir)) {
    return ['ok' => false, 'error' => 'backup_dir_failed', 'message' => 'امکان ایجاد پوشه بکاپ وجود ندارد.'];
  }

  $totalSize = 0;
  foreach ($liveFiles as $rel) {
    $src = $root . '/' . $rel;
    $dst = $backupDir . '/' . $rel;
    $dstDir = dirname($dst);
    if (!is_dir($dstDir) && !@mkdir($dstDir, 0750, true) && !is_dir($dstDir)) {
      fi_site_remove_tree($backupDir);
      return ['ok' => false, 'error' => 'backup_copy_failed', 'message' => "ایجاد پوشه بکاپ برای «{$rel}» ناموفق بود."];
    }
    if (!@copy($src, $dst)) {
      fi_site_remove_tree($backupDir);
      return ['ok' => false, 'error' => 'backup_copy_failed', 'message' => "بکاپ‌گیری از فایل «{$rel}» ناموفق بود."];
    }
    @chmod($dst, 0640);
    $totalSize += (int)@filesize($dst);
  }

  return [
    'ok' => true,
    'backup' => [
      'id' => $backupId,
      'created_at' => gmdate('c'),
      'reason' => $reason,
      'source_name' => $sourceName !== '' ? $sourceName : 'سایت قبلی',
      'file_count' => count($liveFiles),
      'total_size' => $totalSize,
      'files' => $liveFiles,
    ],
  ];
}

/**
 * Swap live user-site files with files from $sourceDir, restoring from $backupMeta on any failure.
 * Strictly protects all Fastilie system paths, content, settings, users, and module data.
 */
function fi_site_apply_directory_safely(
  string $sourceDir,
  array $sourceRelFiles,
  ?array $backupMeta,
  string $root = FASTILIE_ROOT,
  ?callable $faultInjector = null
): array {
  $root = rtrim($root, '/');
  $liveFiles = fi_site_discover_live_files($root);
  $writtenFiles = [];

  $restoreFromBackup = static function () use (&$writtenFiles, $backupMeta, $root): void {
    // Remove any newly written files first
    foreach ($writtenFiles as $rel) {
      if (!fi_site_is_reserved_path($rel, $root)) {
        @unlink($root . '/' . $rel);
      }
    }
    fi_site_cleanup_empty_dirs($writtenFiles, $root);

    if ($backupMeta && !empty($backupMeta['id'])) {
      $bkpDir = fi_site_storage_dir($root) . '/backups/' . basename((string)$backupMeta['id']);
      foreach (($backupMeta['files'] ?? []) as $rel) {
        if (!is_string($rel) || fi_site_is_reserved_path($rel, $root)) {
          continue;
        }
        $src = $bkpDir . '/' . $rel;
        $dst = $root . '/' . $rel;
        if (!is_file($src)) {
          continue;
        }
        $dstDir = dirname($dst);
        if (!is_dir($dstDir)) {
          @mkdir($dstDir, 0755, true);
        }
        if (@copy($src, $dst)) {
          @chmod($dst, 0644);
        }
      }
    }
  };

  try {
    // 1. Validate every target path before mutating anything
    foreach ($sourceRelFiles as $rel) {
      if (!is_string($rel) || fi_site_normalize_rel_path($rel) !== $rel || fi_site_is_reserved_path($rel, $root)) {
        throw new RuntimeException('مسیر غیرمجاز در نسخه جدید: ' . (string)$rel);
      }
      if (!is_file($sourceDir . '/' . $rel)) {
        throw new RuntimeException('فایل مورد انتظار در نسخه جدید پیدا نشد: ' . $rel);
      }
    }

    // 2. Remove previous live user-site files (never touching reserved Fastilie paths)
    foreach ($liveFiles as $rel) {
      if (fi_site_is_reserved_path($rel, $root)) {
        continue;
      }
      $abs = $root . '/' . $rel;
      if (is_file($abs) && !@unlink($abs)) {
        throw new RuntimeException('حذف فایل قدیمی ناموفق بود: ' . $rel);
      }
    }
    fi_site_cleanup_empty_dirs($liveFiles, $root);

    // 3. Copy new site files into place
    $index = 0;
    foreach ($sourceRelFiles as $rel) {
      if ($faultInjector !== null) {
        $faultInjector($rel, $index);
      }
      $src = $sourceDir . '/' . $rel;
      $dst = $root . '/' . $rel;
      $dstDir = dirname($dst);
      if (!is_dir($dstDir) && !@mkdir($dstDir, 0755, true) && !is_dir($dstDir)) {
        throw new RuntimeException('ایجاد پوشه سایت ناموفق بود: ' . dirname($rel));
      }
      if (!@copy($src, $dst)) {
        throw new RuntimeException('کپی فایل سایت ناموفق بود: ' . $rel);
      }
      @chmod($dst, 0644);
      $writtenFiles[] = $rel;
      $index++;
    }

    return ['ok' => true, 'files' => $writtenFiles];
  } catch (Throwable $ex) {
    $restoreFromBackup();
    return [
      'ok' => false,
      'error' => 'apply_failed_restored',
      'message' => 'عملیات جایگزینی ناموفق بود و سایت قبلی بدون آسیب بازگردانی شد. (' . $ex->getMessage() . ')',
    ];
  }
}

/** Prune backups beyond FASTILIE_MAX_BACKUPS. */
function fi_site_prune_backups(array &$backups, string $root = FASTILIE_ROOT): void {
  if (count($backups) <= FASTILIE_MAX_BACKUPS) {
    return;
  }
  $keep = array_slice($backups, 0, FASTILIE_MAX_BACKUPS);
  $drop = array_slice($backups, FASTILIE_MAX_BACKUPS);
  foreach ($drop as $old) {
    if (!empty($old['id'])) {
      $dir = fi_site_storage_dir($root) . '/backups/' . basename((string)$old['id']);
      if (is_dir($dir)) {
        fi_site_remove_tree($dir);
      }
    }
  }
  $backups = $keep;
}

/**
 * Publish the currently staged preview site after user confirmation:
 * 1. Backs up current live site.
 * 2. Replaces live site files safely (auto-restoring on failure).
 * 3. Connects the new site to the scanner & mapping system while preserving content/settings/modules.
 */
function fi_site_publish_staging(
  string $root = FASTILIE_ROOT,
  ?callable $faultInjector = null
): array {
  $state = fi_site_read_state($root);
  $staging = $state['staging'];
  if (!is_array($staging) || empty($staging['id'])) {
    return ['ok' => false, 'error' => 'no_staging', 'message' => 'نسخه پیش‌نمایشی برای انتشار وجود ندارد.'];
  }

  $stagingId = basename((string)$staging['id']);
  $stagingDir = fi_site_storage_dir($root) . '/staging/' . $stagingId;
  if (!is_dir($stagingDir)) {
    return ['ok' => false, 'error' => 'staging_missing', 'message' => 'فایل‌های نسخه پیش‌نمایش پیدا نشدند.'];
  }

  $prevName = (string)($state['active']['source_name'] ?? 'نسخه قبلی سایت');
  $backupRes = fi_site_create_backup('replace', $prevName, $root);
  if (empty($backupRes['ok'])) {
    return $backupRes;
  }
  $backupMeta = $backupRes['backup'];

  $applyRes = fi_site_apply_directory_safely(
    $stagingDir,
    (array)($staging['files'] ?? []),
    $backupMeta,
    $root,
    $faultInjector
  );
  if (empty($applyRes['ok'])) {
    // Keep staging intact so user can retry or inspect; remove redundant backup only if unused? Keep backup for safety!
    return $applyRes;
  }

  // Run scanner & connect client.js to the newly published site
  $scanRes = fi_site_scan_and_connect($root);
  if (function_exists('fi_seo_bake_canonical_html')) {
    try { fi_seo_bake_canonical_html($root); } catch (Throwable) {}
  }

  // Clean up staging directory after successful publish
  fi_site_remove_tree($stagingDir);

  if ($backupMeta !== null) {
    array_unshift($state['backups'], $backupMeta);
    fi_site_prune_backups($state['backups'], $root);
  }

  $state['active'] = [
    'id' => 'rel_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3)),
    'published_at' => gmdate('c'),
    'source_name' => (string)($staging['source_name'] ?? 'site.zip'),
    'file_count' => (int)($staging['file_count'] ?? count($applyRes['files'])),
    'total_size' => (int)($staging['total_size'] ?? 0),
    'entry_html' => (string)($staging['entry_html'] ?? 'index.html'),
    'files' => $applyRes['files'],
    'scan_count' => !empty($scanRes['ok']) ? (int)($scanRes['count'] ?? 0) : 0,
  ];
  $state['staging'] = null;

  if (!fi_site_write_state($state, $root)) {
    return ['ok' => false, 'error' => 'state_write_failed', 'message' => 'سایت منتشر شد اما ذخیره وضعیت در storage ناموفق بود.'];
  }

  $rBase = rtrim($root, '/');
  if (is_file(__DIR__ . '/modules/media/media-core.php')) {
    require_once __DIR__ . '/modules/media/media-core.php';
    if (function_exists('fi_media_sync_theme_assets')) {
      try { fi_media_sync_theme_assets($root); } catch (Throwable $e) {}
    }
  }
  $hasBlogTpl = in_array('blog.html', $applyRes['files'], true) || in_array('post.html', $applyRes['files'], true) || is_file($rBase . '/blog/.fastilie-generated') || (is_file($rBase . '/index.html') && str_contains((string)file_get_contents($rBase . '/index.html'), 'data-fi-blog'));
  if ($hasBlogTpl && is_file($rBase . '/storage/modules/blog/data.json') && (!function_exists('fi_module_enabled') || fi_module_enabled('blog', $root))) {
    try {
      if (!function_exists('fi_blog_rebuild_static') && is_file(__DIR__ . '/modules/blog/lib.php')) {
        require_once __DIR__ . '/modules/blog/lib.php';
      }
      if (function_exists('fi_blog_rebuild_static')) fi_blog_rebuild_static($root, false);
    } catch (Throwable $ex) {}
  }

  return [
    'ok' => true,
    'message' => 'نسخه جدید سایت با موفقیت منتشر شد و به سیستم اسکن و Mapping متصل گردید.',
    'active' => $state['active'],
    'backup' => $backupMeta,
    'scan' => $scanRes,
  ];
}

/**
 * Rollback the live site to a previous backup snapshot.
 * Preserves Fastilie content, users, settings, and module data.
 */
function fi_site_rollback(
  string $backupId,
  string $root = FASTILIE_ROOT,
  ?callable $faultInjector = null
): array {
  if (!preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $backupId)) {
    return ['ok' => false, 'error' => 'invalid_backup_id', 'message' => 'شناسه بکاپ نامعتبر است.'];
  }

  $state = fi_site_read_state($root);
  $targetBackup = null;
  foreach ($state['backups'] as $bkp) {
    if (is_array($bkp) && (string)($bkp['id'] ?? '') === $backupId) {
      $targetBackup = $bkp;
      break;
    }
  }
  if ($targetBackup === null) {
    return ['ok' => false, 'error' => 'backup_not_found', 'message' => 'نسخه بکاپ موردنظر در تاریخچه پیدا نشد.'];
  }

  $backupDir = fi_site_storage_dir($root) . '/backups/' . $backupId;
  if (!is_dir($backupDir)) {
    return ['ok' => false, 'error' => 'backup_dir_missing', 'message' => 'پوشه فایل‌های این بکاپ روی سرور موجود نیست.'];
  }

  // Create a safety backup of the current live site before rolling back
  $currentName = (string)($state['active']['source_name'] ?? 'نسخه فعلی پیش از بازگردانی');
  $safetyRes = fi_site_create_backup('rollback', $currentName, $root);
  if (empty($safetyRes['ok'])) {
    return $safetyRes;
  }
  $safetyMeta = $safetyRes['backup'];

  $applyRes = fi_site_apply_directory_safely(
    $backupDir,
    (array)($targetBackup['files'] ?? []),
    $safetyMeta,
    $root,
    $faultInjector
  );
  if (empty($applyRes['ok'])) {
    return $applyRes;
  }

  // Re-connect scanner & mapping without wiping Fastilie content/users/settings/modules
  $scanRes = fi_site_scan_and_connect($root);

  if ($safetyMeta !== null) {
    array_unshift($state['backups'], $safetyMeta);
    fi_site_prune_backups($state['backups'], $root);
  }

  $state['active'] = [
    'id' => 'rbk_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3)),
    'published_at' => gmdate('c'),
    'source_name' => (string)($targetBackup['source_name'] ?? $backupId) . ' (بازگردانی‌شده)',
    'restored_from' => $backupId,
    'file_count' => count($applyRes['files']),
    'total_size' => (int)($targetBackup['total_size'] ?? 0),
    'entry_html' => in_array('index.html', $applyRes['files'], true) ? 'index.html' : 'index.htm',
    'files' => $applyRes['files'],
    'scan_count' => !empty($scanRes['ok']) ? (int)($scanRes['count'] ?? 0) : 0,
  ];

  if (!fi_site_write_state($state, $root)) {
    return ['ok' => false, 'error' => 'state_write_failed', 'message' => 'نسخه قبلی بازگردانی شد اما ذخیره وضعیت در storage ناموفق بود.'];
  }

  $rBase = rtrim($root, '/');
  if (is_file(__DIR__ . '/modules/media/media-core.php')) {
    require_once __DIR__ . '/modules/media/media-core.php';
    if (function_exists('fi_media_sync_theme_assets')) {
      try { fi_media_sync_theme_assets($root); } catch (Throwable $e) {}
    }
  }
  $hasBlogTpl = in_array('blog.html', $applyRes['files'], true) || in_array('post.html', $applyRes['files'], true) || is_file($rBase . '/blog/.fastilie-generated') || (is_file($rBase . '/index.html') && str_contains((string)file_get_contents($rBase . '/index.html'), 'data-fi-blog'));
  if ($hasBlogTpl && is_file($rBase . '/storage/modules/blog/data.json') && (!function_exists('fi_module_enabled') || fi_module_enabled('blog', $root))) {
    try {
      if (!function_exists('fi_blog_rebuild_static') && is_file(__DIR__ . '/modules/blog/lib.php')) {
        require_once __DIR__ . '/modules/blog/lib.php';
      }
      if (function_exists('fi_blog_rebuild_static')) fi_blog_rebuild_static($root, false);
    } catch (Throwable $ex) {}
  }

  return [
    'ok' => true,
    'message' => 'نسخه انتخاب‌شده با موفقیت بازگردانی شد. محتوا، کاربران، تنظیمات و ماژول‌های Fastilie حفظ شدند.',
    'active' => $state['active'],
    'safety_backup' => $safetyMeta,
    'scan' => $scanRes,
  ];
}

/** Resolve a relative asset path inside a staged site for preview URL rewriting. */
function fi_site_resolve_preview_rel(string $currentFile, string $ref): ?string {
  $ref = trim($ref);
  if (
    $ref === '' ||
    str_starts_with($ref, '#') ||
    preg_match('#^(https?:|mailto:|tel:|data:|javascript:|//)#i', $ref)
  ) {
    return null;
  }
  $hashPos = strpos($ref, '#');
  $queryPos = strpos($ref, '?');
  $cut = strlen($ref);
  if ($hashPos !== false) {
    $cut = min($cut, $hashPos);
  }
  if ($queryPos !== false) {
    $cut = min($cut, $queryPos);
  }
  $pathPart = substr($ref, 0, $cut);
  if ($pathPart === '') {
    return null;
  }

  if (str_starts_with($pathPart, '/')) {
    $combined = ltrim($pathPart, '/');
  } else {
    $baseDir = dirname($currentFile);
    $combined = ($baseDir === '.' || $baseDir === '') ? $pathPart : ($baseDir . '/' . $pathPart);
  }

  // Collapse ./ and ../ segments safely
  $parts = explode('/', str_replace('\\', '/', $combined));
  $stack = [];
  foreach ($parts as $part) {
    if ($part === '' || $part === '.') {
      continue;
    }
    if ($part === '..') {
      if (!$stack) {
        return null;
      }
      array_pop($stack);
      continue;
    }
    $stack[] = $part;
  }
  if (!$stack) {
    return 'index.html';
  }
  return implode('/', $stack);
}


/** Generate a short-lived HMAC preview token so opaque-origin sandboxed iframes can load static staging assets safely. */
function fi_site_preview_secret(string $root = FASTILIE_ROOT): string {
  $sf = fi_site_storage_dir($root) . '/.preview-secret';
  if (is_file($sf)) {
    $v = trim((string)@file_get_contents($sf));
    if (strlen($v) >= 32) return $v;
  }
  $v = bin2hex(random_bytes(32));
  @file_put_contents($sf, $v, LOCK_EX);
  @chmod($sf, 0600);
  return $v;
}

function fi_site_preview_token(string $stagingId, string $root = FASTILIE_ROOT, int $ttl = 1800): string {
  $exp = time() + max(60, $ttl);
  $sig = hash_hmac('sha256', $stagingId . '|' . $exp, fi_site_preview_secret($root));
  return $exp . '.' . $sig;
}

function fi_site_verify_preview_token(string $stagingId, string $token, string $root = FASTILIE_ROOT): bool {
  if (!str_contains($token, '.')) return false;
  [$expStr, $sig] = explode('.', $token, 2);
  if (!ctype_digit($expStr) || (int)$expStr < time()) return false;
  $expected = hash_hmac('sha256', $stagingId . '|' . $expStr, fi_site_preview_secret($root));
  return hash_equals($expected, $sig);
}

/** Shared preview URL builder used by onboarding, site manager, and preview asset rewriters. */
function fi_site_preview_url(string $stagingId, string $path = 'index.html', string $root = FASTILIE_ROOT, string $suffix = '', ?string $ptok = null): string {
  $tok = ($ptok !== null && $ptok !== '') ? $ptok : fi_site_preview_token($stagingId, $root);
  return '/admin/preview.php?id=' . rawurlencode($stagingId) . '&path=' . rawurlencode($path) . '&ptok=' . rawurlencode($tok) . $suffix;
}

/** Rewrite relative URLs in HTML for isolated authenticated preview. */
function fi_site_rewrite_preview_html(string $html, string $stagingId, string $currentRel, string $stagingDir): string {
  $ptok = fi_site_preview_token($stagingId);
  $makeUrl = static function (string $targetRel, string $suffix = '') use ($stagingId, $ptok): string {
    return fi_site_preview_url($stagingId, $targetRel, FASTILIE_ROOT, $suffix, $ptok);
  };

  $rewritten = preg_replace_callback(
    '#\b(href|src|poster|action)\s*=\s*(["\'])([^"\']+)\2#i',
    static function (array $m) use ($currentRel, $stagingDir, $makeUrl): string {
      $attr = $m[1];
      $quote = $m[2];
      $rawVal = $m[3];
      $resolved = fi_site_resolve_preview_rel($currentRel, $rawVal);
      if ($resolved === null) {
        return $m[0];
      }
      $candidate = $stagingDir . '/' . $resolved;
      if (is_dir($candidate) && is_file($candidate . '/index.html')) {
        $resolved .= '/index.html';
        $candidate = $stagingDir . '/' . $resolved;
      }
      if (!is_file($candidate)) {
        return $m[0];
      }
      $suffix = '';
      if (preg_match('/(#.*)$/', $rawVal, $hm)) {
        $suffix = $hm[1];
      }
      return $attr . '=' . $quote . htmlspecialchars($makeUrl($resolved, $suffix), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . $quote;
    },
    $html
  );
  if (!is_string($rewritten)) {
    $rewritten = $html;
  }

  // Rewrite url(...) inside inline <style> blocks
  $rewritten = preg_replace_callback(
    '#(<style\b[^>]*>)(.*?)(</style>)#is',
    static function (array $m) use ($stagingId, $currentRel, $stagingDir): string {
      return $m[1] . fi_site_rewrite_preview_css($m[2], $stagingId, $currentRel, $stagingDir) . $m[3];
    },
    $rewritten
  );

  return is_string($rewritten) ? $rewritten : $html;
}

/** Rewrite relative url(...) references in CSS for isolated authenticated preview. */
function fi_site_rewrite_preview_css(string $css, string $stagingId, string $currentRel, string $stagingDir): string {
  $rewritten = preg_replace_callback(
    '#url\(\s*(["\']?)([^)"\']+)\1\s*\)#i',
    static function (array $m) use ($stagingId, $currentRel, $stagingDir): string {
      $quote = $m[1];
      $rawVal = trim($m[2]);
      $resolved = fi_site_resolve_preview_rel($currentRel, $rawVal);
      if ($resolved === null || !is_file($stagingDir . '/' . $resolved)) {
        return $m[0];
      }
      $url = fi_site_preview_url($stagingId, $resolved);
      return 'url(' . $quote . $url . $quote . ')';
    },
    $css
  );
  return is_string($rewritten) ? $rewritten : $css;
}
