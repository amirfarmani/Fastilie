<?php
declare(strict_types=1);

/**
 * Fastilie Core Auto-Updater (GitHub Releases + Manual Admin Panel ZIP Upload).
 * Strictly protects storage/, config/, uploads/, user live HTML pages, and .htaccess redirects.
 */

const FASTILIE_GITHUB_REPO = 'amirfarmani/Fastilie';
const FASTILIE_UPDATER_CACHE_TTL = 43200; // 12 hours
const FASTILIE_UPDATER_ERROR_TTL = 3600;  // 1 hour backoff on network errors

function fi_updater_allowed_repo(): string {
  if (defined('FASTILIE_ALLOWED_UPDATE_REPO') && is_string(FASTILIE_ALLOWED_UPDATE_REPO) && FASTILIE_ALLOWED_UPDATE_REPO !== '') {
    return FASTILIE_ALLOWED_UPDATE_REPO;
  }
  return FASTILIE_GITHUB_REPO;
}

function fi_updater_is_allowed_repo(string $repo): bool {
  return strtolower(trim($repo)) === strtolower(fi_updater_allowed_repo());
}

function fi_updater_verify_sha256(string $filePath, string $expectedSha256): bool {
  $expected = strtolower(trim($expectedSha256));
  if ($expected === '' || !preg_match('/^[a-f0-9]{64}$/', $expected)) return false;
  if (!is_file($filePath)) return false;
  $actual = strtolower((string)@hash_file('sha256', $filePath));
  return $actual !== '' && hash_equals($expected, $actual);
}

function fi_updater_extract_htaccess_redirects(string $htaccess): string {
  if (preg_match('/# BEGIN FASTILIE REDIRECTS.*?# END FASTILIE REDIRECTS/s', $htaccess, $m)) {
    return $m[0];
  }
  return '';
}

function fi_updater_extract_htaccess_php_handler(string $htaccess): string {
  if (preg_match('/# php -- BEGIN cPanel-generated handler.*?# php -- END cPanel-generated handler[^\r\n]*/s', $htaccess, $m)) {
    return trim($m[0]);
  }
  if (preg_match('/<IfModule\s+mime_module>.*?AddHandler\s+application\/x-httpd-[^\r\n]*php[^\r\n]*.*?<\/IfModule>/is', $htaccess, $m)) {
    return trim($m[0]);
  }
  return '';
}

function fi_updater_merge_htaccess(string $newHtaccess, string $oldRedirectsBlock, string $oldPhpHandlerBlock = ''): string {
  $out = $newHtaccess;
  if ($oldRedirectsBlock !== '') {
    $out = (string)preg_replace('/\r?\n?# BEGIN FASTILIE REDIRECTS.*?# END FASTILIE REDIRECTS\r?\n?/s', "\n", $out);
    $out = rtrim($out) . "\n\n" . trim($oldRedirectsBlock) . "\n";
  }
  if ($oldPhpHandlerBlock !== '') {
    $out = (string)preg_replace('/\r?\n?# php -- BEGIN cPanel-generated handler.*?# php -- END cPanel-generated handler[^\r\n]*\r?\n?/s', "\n", $out);
    $out = rtrim($out) . "\n\n" . trim($oldPhpHandlerBlock) . "\n";
  }
  return $out;
}

function fi_updater_http_get(string $url, int $timeout = 25, string $accept = 'application/json'): array {
  $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
  $scheme = strtolower((string)(parse_url($url, PHP_URL_SCHEME) ?? ''));
  $allowed = ['github.com', 'codeload.github.com', 'objects.githubusercontent.com', 'release-assets.githubusercontent.com'];
  if ($scheme !== 'https' || !in_array($host, $allowed, true)) {
    return ['ok' => false, 'error' => 'disallowed_host', 'message' => 'نشانی دانلود مجاز نیست (فقط GitHub HTTPS مجاز است).'];
  }
  if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_MAXREDIRS => 5,
      CURLOPT_TIMEOUT => $timeout,
      CURLOPT_CONNECTTIMEOUT => 10,
      CURLOPT_SSL_VERIFYPEER => true,
      CURLOPT_USERAGENT => 'Fastilie-Updater/' . (defined('FASTILIE_VERSION') ? FASTILIE_VERSION : '0.9.8.5'),
      CURLOPT_HTTPHEADER => ['Accept: ' . $accept],
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $finalUrl = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false || $code < 200 || $code >= 300) {
      return ['ok' => false, 'error' => 'http_failed', 'message' => 'ارتباط با GitHub برقرار نشد (' . ($err ?: ('HTTP ' . $code)) . '). می‌توانید بسته ZIP را دستی آپلود کنید.'];
    }
    return ['ok' => true, 'status' => $code, 'body' => (string)$body, 'final_url' => $finalUrl];
  }
  $ctx = stream_context_create([
    'http' => ['method' => 'GET', 'timeout' => $timeout, 'header' => "User-Agent: Fastilie-Updater\r\nAccept: {$accept}\r\n"],
  ]);
  $body = @file_get_contents($url, false, $ctx);
  if ($body === false) {
    return ['ok' => false, 'error' => 'http_failed', 'message' => 'ارتباط با GitHub روی این هاست مسدود یا ناموفق است. از آپلود دستی ZIP استفاده کنید.'];
  }
  $finalUrl = $url;
  if (isset($http_response_header) && is_array($http_response_header)) {
    foreach ($http_response_header as $hdr) {
      if (stripos($hdr, 'Location:') === 0) $finalUrl = trim(substr($hdr, 9));
    }
  }
  return ['ok' => true, 'status' => 200, 'body' => $body, 'final_url' => $finalUrl];
}

function fi_updater_parse_github_latest_release(string $body, string $finalUrl, string $repo): array {
  $tagRaw = '';
  $releaseName = '';
  $data = json_decode($body, true);
  if (is_array($data) && !empty($data['tag_name'])) {
    $tagRaw = trim((string)$data['tag_name']);
    $releaseName = trim((string)($data['release_name'] ?? ($data['name'] ?? '')));
  } elseif (preg_match('#/releases/tag/([^/?\#\s]+)#', $finalUrl, $m)) {
    $tagRaw = rawurldecode(trim($m[1]));
  } elseif (preg_match('#/releases/tag/(v?[0-9]+\.[0-9]+\.[0-9]+(?:\.[0-9]+)?)#', $body, $m)) {
    $tagRaw = trim($m[1]);
  }
  $tag = ltrim($tagRaw, 'vV');
  if ($tag === '' || !preg_match('/^[0-9]+\.[0-9]+\.[0-9]+(\.[0-9]+)?$/', $tag)) {
    return ['ok' => false, 'error' => 'invalid_response', 'message' => 'شماره نسخه آخرین انتشار GitHub قابل تشخیص نبود.'];
  }
  $base = 'https://github.com/' . $repo . '/releases';
  return [
    'ok' => true,
    'tag_raw' => $tagRaw,
    'latest_version' => $tag,
    'release_name' => $releaseName !== '' ? $releaseName : ('Fastilie v' . $tag),
    'download_url' => $base . '/latest/download/Fastilie-latest.zip',
    'sha256_url' => $base . '/latest/download/Fastilie-latest.zip.sha256',
    'html_url' => $base . '/tag/' . rawurlencode($tagRaw),
  ];
}

function fi_updater_check_github(string $repo = FASTILIE_GITHUB_REPO): array {
  $repo = trim($repo);
  if (!fi_updater_is_allowed_repo($repo)) {
    return ['ok' => false, 'error' => 'disallowed_repo', 'message' => 'مخزن درخواستی مجاز نیست؛ فقط مخزن رسمی فستی‌لای مجاز است.'];
  }
  $allowedRepo = fi_updater_allowed_repo();
  $res = fi_updater_http_get('https://github.com/' . $allowedRepo . '/releases/latest', 15, 'application/json');
  if (empty($res['ok'])) return $res;

  $parsed = fi_updater_parse_github_latest_release((string)($res['body'] ?? ''), (string)($res['final_url'] ?? ''), $allowedRepo);
  if (empty($parsed['ok'])) return $parsed;

  $current = defined('FASTILIE_VERSION') ? FASTILIE_VERSION : '0.9.8.5';
  $tag = (string)$parsed['latest_version'];
  return [
    'ok' => true,
    'repo' => $allowedRepo,
    'current_version' => $current,
    'latest_version' => $tag,
    'has_update' => version_compare($tag, $current, '>'),
    'is_ahead' => version_compare($current, $tag, '>'),
    'relation' => version_compare($tag, $current, '>') ? 'update_available' : (version_compare($current, $tag, '>') ? 'ahead' : 'up_to_date'),
    'release_name' => (string)$parsed['release_name'],
    'published_at' => '',
    'notes' => '',
    'download_url' => (string)$parsed['download_url'],
    'sha256' => '',
    'sha256_url' => (string)$parsed['sha256_url'],
    'html_url' => (string)$parsed['html_url'],
  ];
}


function fi_updater_cache_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/updater-cache.json';
}

function fi_updater_cache_read(string $root = FASTILIE_ROOT, ?int $now = null): array {
  $nowTs = $now ?? time();
  $current = defined('FASTILIE_VERSION') ? FASTILIE_VERSION : '0.9.8.5';
  $empty = [
    'ok' => false,
    'cached' => false,
    'stale' => true,
    'checked_at' => 0,
    'current_version' => $current,
    'latest_version' => '',
    'has_update' => false,
    'release_name' => '',
    'download_url' => '',
    'html_url' => '',
  ];
  $p = fi_updater_cache_path($root);
  if (!is_file($p)) return $empty;
  $raw = json_decode((string)@file_get_contents($p), true);
  if (!is_array($raw)) return $empty;

  $checkedAt = (int)($raw['checked_at'] ?? 0);
  $ok = !empty($raw['ok']);
  $latest = trim((string)($raw['latest_version'] ?? ''));
  $cachedCur = trim((string)($raw['current_version'] ?? ''));
  $ttl = $ok ? FASTILIE_UPDATER_CACHE_TTL : FASTILIE_UPDATER_ERROR_TTL;
  $age = $nowTs - $checkedAt;
  $stale = ($checkedAt <= 0) || ($age < 0) || ($age >= $ttl) || ($cachedCur !== '' && $cachedCur !== $current);
  $hasUpdate = $ok && $latest !== '' && version_compare($latest, $current, '>');
  $isAhead = $ok && $latest !== '' && version_compare($current, $latest, '>');

  return [
    'ok' => $ok,
    'cached' => true,
    'stale' => $stale,
    'checked_at' => $checkedAt,
    'current_version' => $current,
    'latest_version' => $latest,
    'has_update' => $hasUpdate,
    'is_ahead' => $isAhead,
    'relation' => $hasUpdate ? 'update_available' : ($isAhead ? 'ahead' : 'up_to_date'),
    'release_name' => (string)($raw['release_name'] ?? ''),
    'download_url' => (string)($raw['download_url'] ?? ''),
    'html_url' => (string)($raw['html_url'] ?? ''),
  ];
}

function fi_updater_cache_write(array $res, string $root = FASTILIE_ROOT, ?int $now = null): bool {
  $p = fi_updater_cache_path($root);
  $dir = dirname($p);
  if (!is_dir($dir)) @mkdir($dir, 0750, true);
  $current = defined('FASTILIE_VERSION') ? FASTILIE_VERSION : '0.9.8.5';
  $ok = !empty($res['ok']);
  $latest = $ok ? trim((string)($res['latest_version'] ?? '')) : '';
  $payload = [
    'ok' => $ok,
    'checked_at' => $now ?? time(),
    'current_version' => $current,
    'latest_version' => $latest,
    'has_update' => $ok && $latest !== '' && version_compare($latest, $current, '>'),
    'release_name' => $ok ? (string)($res['release_name'] ?? '') : '',
    'download_url' => $ok ? (string)($res['download_url'] ?? '') : '',
    'html_url' => $ok ? (string)($res['html_url'] ?? '') : '',
  ];
  $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
  if ($json === false) return false;
  return file_put_contents($p, $json, LOCK_EX) !== false;
}

function fi_updater_cache_clear(string $root = FASTILIE_ROOT): void {
  $p = fi_updater_cache_path($root);
  if (is_file($p)) @unlink($p);
}

function fi_updater_check_cached(string $root = FASTILIE_ROOT, bool $force = false): array {
  if (!$force) {
    $c = fi_updater_cache_read($root);
    if (!$c['stale'] && $c['checked_at'] > 0) {
      return $c;
    }
  }
  $res = fi_updater_check_github(fi_updater_allowed_repo());
  fi_updater_cache_write($res, $root);
  $res['cached'] = false;
  $res['checked_at'] = time();
  return $res;
}

function fi_updater_is_core_path(string $rel): bool {
  $rel = ltrim(str_replace('\\', '/', $rel), '/');
  if ($rel === '' || str_contains($rel, '..') || str_starts_with($rel, '.git/')) return false;
  if ($rel === 'config/site.default.json') return true;
  if (preg_match('#^(storage|config|uploads)/#i', $rel)) return false;
  $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
  if (!str_contains($rel, '/') && in_array($ext, ['html', 'htm'], true)) return false;
  if ($rel === 'shop/index.html') return false;
  return true;
}

function fi_updater_create_backup(string $root = FASTILIE_ROOT): array {
  if (!class_exists(ZipArchive::class)) return ['ok' => false, 'error' => 'zip_missing', 'message' => 'افزونه ZipArchive در PHP فعال نیست.'];
  $dir = rtrim($root, '/') . '/storage/core-backups';
  if (!is_dir($dir)) @mkdir($dir, 0750, true);
  $ver = defined('FASTILIE_VERSION') ? FASTILIE_VERSION : 'unknown';
  $name = 'core-pre-' . preg_replace('/[^0-9A-Za-z._-]/', '_', $ver) . '-' . gmdate('Ymd-His') . '.zip';
  $dest = $dir . '/' . $name;

  $zip = new ZipArchive();
  if ($zip->open($dest, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    return ['ok' => false, 'error' => 'backup_open_failed', 'message' => 'ایجاد فایل بکاپ قبل از بروزرسانی ناموفق بود.'];
  }
  $baseLen = strlen(rtrim($root, '/')) + 1;
  $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(rtrim($root, '/'), FilesystemIterator::SKIP_DOTS));
  foreach ($it as $f) {
    if (!$f->isFile() || $f->isLink()) continue;
    $rel = str_replace('\\', '/', substr($f->getPathname(), $baseLen));
    if (!fi_updater_is_core_path($rel) || str_starts_with($rel, 'tests/')) continue;
    $zip->addFile($f->getPathname(), $rel);
  }
  $zip->close();
  return ['ok' => true, 'file' => $name, 'path' => $dest, 'size' => (int)@filesize($dest)];
}

function fi_updater_list_backups(string $root = FASTILIE_ROOT): array {
  $dir = rtrim($root, '/') . '/storage/core-backups';
  if (!is_dir($dir)) return [];
  $out = [];
  foreach (glob($dir . '/*.zip') ?: [] as $p) {
    $out[] = ['name' => basename($p), 'size' => (int)@filesize($p), 'mtime' => (int)@filemtime($p)];
  }
  usort($out, static fn($a, $b) => $b['mtime'] <=> $a['mtime']);
  return array_slice($out, 0, 10);
}

/** Preflight compatibility check before touching any core file on disk. */
function fi_updater_preflight_check(string $root = FASTILIE_ROOT, array $manifest = [], ?string $phpVersionOverride = null): array {
  $issues = [];
  $minPhp = trim((string)($manifest['min_php'] ?? '8.2.0')) ?: '8.2.0';
  $curPhp = $phpVersionOverride ?? PHP_VERSION;
  if (version_compare($curPhp, $minPhp, '<')) {
    $issues[] = "نسخه PHP فعلی هاست ({$curPhp}) با این نسخه سازگار نیست؛ حداقل PHP {$minPhp} لازم است.";
  }
  $reqExts = is_array($manifest['required_extensions'] ?? null)
    ? $manifest['required_extensions']
    : ['dom', 'mbstring', 'json', 'fileinfo'];
  $missingExts = [];
  foreach ($reqExts as $ext) {
    $e = trim((string)$ext);
    if ($e !== '' && !extension_loaded($e)) $missingExts[] = $e;
  }
  if ($missingExts) {
    $issues[] = 'افزونه‌های ضروری PHP روی هاست فعال نیستند: ' . implode(', ', $missingExts);
  }
  $cleanRoot = rtrim($root, '/');
  if (!is_dir($cleanRoot) || !is_writable($cleanRoot)) {
    $issues[] = 'پوشه ریشه سایت قابل نوشتن نیست (دسترسی فایل‌ها را بررسی کنید).';
  }
  $stDir = $cleanRoot . '/storage';
  if (is_dir($stDir) && !is_writable($stDir)) {
    $issues[] = 'پوشه storage/ قابل نوشتن نیست و امکان ذخیره بکاپ پیش از آپدیت وجود ندارد.';
  }
  if ($issues) {
    return [
      'ok' => false,
      'error' => 'preflight_failed',
      'issues' => $issues,
      'message' => 'پیش‌بررسی سازگاری متوقف شد: ' . implode(' | ', $issues),
    ];
  }
  return ['ok' => true, 'issues' => [], 'min_php' => $minPhp];
}

function fi_updater_apply_zip(string $zipPath, string $root = FASTILIE_ROOT, string $expectedSha256 = '', bool $requireSha256 = true): array {
  if (!class_exists(ZipArchive::class)) return ['ok' => false, 'error' => 'zip_missing', 'message' => 'افزونه zip در PHP فعال نیست.'];
  if (!is_file($zipPath) || (int)@filesize($zipPath) < 100) return ['ok' => false, 'error' => 'invalid_zip', 'message' => 'فایل بسته بروزرسانی معتبر نیست.'];

  $expectedTrimmed = trim($expectedSha256);
  if ($requireSha256 || $expectedTrimmed !== '') {
    if ($expectedTrimmed === '' || !preg_match('/^[a-fA-F0-9]{64}$/', $expectedTrimmed)) {
      return ['ok' => false, 'error' => 'sha256_required', 'message' => 'وارد کردن چک‌سام معتبر SHA-256 (۶۴ کاراکتر هگز) برای نصب بسته بروزرسانی الزامی است.'];
    }
    if (!fi_updater_verify_sha256($zipPath, $expectedTrimmed)) {
      return ['ok' => false, 'error' => 'sha256_mismatch', 'message' => 'امضای SHA-256 بسته بروزرسانی مطابقت ندارد؛ نصب متوقف شد.'];
    }
  }

  $zip = new ZipArchive();
  if ($zip->open($zipPath) !== true) return ['ok' => false, 'error' => 'zip_open_failed', 'message' => 'باز کردن فایل ZIP ناموفق بود.'];

  try {
    $topDirs = [];
    $entries = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
      $raw = (string)$zip->getNameIndex($i);
      if ($raw === '' || str_ends_with($raw, '/')) continue;
      $norm = ltrim(str_replace('\\', '/', $raw), '/');
      if (str_contains($norm, '..') || str_contains($norm, "\0")) return ['ok' => false, 'error' => 'unsafe_zip_path', 'message' => 'مسیر ناامن در فایل ZIP شناسایی شد.'];
      $st = $zip->statIndex($i);
      if (is_array($st) && (((int)($st['external_attributes'] ?? 0) >> 16) & 0170000) === 0120000) {
        return ['ok' => false, 'error' => 'symlink_blocked', 'message' => 'لینک سمبولیک در فایل ZIP مجاز نیست.'];
      }
      $parts = explode('/', $norm);
      if (count($parts) > 1) $topDirs[$parts[0]] = true;
      else $topDirs['__root__'] = true;
      $entries[] = ['index' => $i, 'raw' => $raw, 'norm' => $norm];
    }
    $stripPrefix = (count($topDirs) === 1 && !isset($topDirs['__root__'])) ? (array_key_first($topDirs) . '/') : '';

    $validCore = false;
    $planned = [];
    foreach ($entries as $e) {
      $rel = ($stripPrefix !== '' && str_starts_with($e['norm'], $stripPrefix)) ? substr($e['norm'], strlen($stripPrefix)) : $e['norm'];
      if (!fi_updater_is_core_path($rel)) continue;
      if ($rel === 'core.php' || $rel === 'site-staging.php' || str_starts_with($rel, 'admin/') || str_starts_with($rel, 'modules/')) $validCore = true;
      $planned[] = ['index' => $e['index'], 'raw' => $e['raw'], 'rel' => $rel];
    }
    if (!$validCore || !$planned) return ['ok' => false, 'error' => 'not_fastilie_pkg', 'message' => 'این فایل ZIP بسته بروزرسانی معتبر Fastilie نیست.'];

    $htPath = rtrim($root, '/') . '/.htaccess';
    $oldHtRaw = is_file($htPath) ? (string)@file_get_contents($htPath) : '';
    $oldRedirectsBlock = $oldHtRaw !== '' ? fi_updater_extract_htaccess_redirects($oldHtRaw) : '';
    $oldPhpHandlerBlock = $oldHtRaw !== '' ? fi_updater_extract_htaccess_php_handler($oldHtRaw) : '';

    $pkgManifest = [];
    foreach ($planned as $pItem) {
      if ($pItem['rel'] === 'release-manifest.json') {
        $mRaw = $zip->getFromIndex($pItem['index']);
        $mDec = is_string($mRaw) ? json_decode($mRaw, true) : null;
        if (is_array($mDec)) $pkgManifest = $mDec;
        break;
      }
    }
    $pre = fi_updater_preflight_check($root, $pkgManifest);
    if (empty($pre['ok'])) return $pre;

    $bkp = fi_updater_create_backup($root);
    if (empty($bkp['ok'])) return $bkp;

    $updated = 0;
    $createdFiles = [];
    $newVersion = defined('FASTILIE_VERSION') ? FASTILIE_VERSION : '';
    $failedRel = '';

    // Ensure core.php is always written LAST so newly added root files (e.g. repo-manager.php) exist first
    usort($planned, static fn(array $a, array $b): int => ($a['rel'] === 'core.php' ? 1 : 0) <=> ($b['rel'] === 'core.php' ? 1 : 0));

    foreach ($planned as $item) {
      $dest = rtrim($root, '/') . '/' . $item['rel'];
      $existed = is_file($dest);
      $dir = dirname($dest);
      if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) { $failedRel = $item['rel']; break; }
      $in = method_exists($zip, 'getStreamIndex') ? $zip->getStreamIndex($item['index']) : $zip->getStream($item['raw']);
      if ($in === false) { $failedRel = $item['rel']; break; }
      $tmp = $dest . '.fi_upd_' . bin2hex(random_bytes(3));
      $out = @fopen($tmp, 'wb');
      if ($out === false) { fclose($in); $failedRel = $item['rel']; break; }
      $buf = '';
      $writeOk = true;
      while (!feof($in)) {
        $chunk = fread($in, 65536);
        if ($chunk === false) { $writeOk = false; break; }
        if ($item['rel'] === '.htaccess' || ($item['rel'] === 'core.php' && strlen($buf) < 4096)) $buf .= $chunk;
        if ($item['rel'] !== '.htaccess' && fwrite($out, $chunk) === false) { $writeOk = false; break; }
      }
      fclose($in);
      if ($item['rel'] === '.htaccess' && $writeOk) {
        $mergedHt = fi_updater_merge_htaccess($buf, $oldRedirectsBlock, $oldPhpHandlerBlock);
        if (fwrite($out, $mergedHt) === false) $writeOk = false;
      }
      fclose($out);
      @chmod($tmp, 0644);
      if (!$writeOk || !@rename($tmp, $dest)) {
        @unlink($tmp);
        $failedRel = $item['rel'];
        break;
      }
      if (!$existed) $createdFiles[] = $item['rel'];
      $updated++;
      if ($item['rel'] === 'core.php' && preg_match("/FASTILIE_VERSION\s*=\s*'([^']+)'/", $buf, $vm)) $newVersion = $vm[1];
    }

    if ($failedRel !== '') {
      $bkpPath = rtrim($root, '/') . '/storage/core-backups/' . basename((string)($bkp['file'] ?? ''));
      $rbOk = fi_updater_restore_backup($bkpPath, $root, $createdFiles);
      if (function_exists('fi_log_error')) fi_log_error('UPDATER_ROLLBACK', 'Core update failed on ' . $failedRel, ['rolled_back' => $rbOk, 'backup' => $bkp['file'] ?? ''], $root);
      return ['ok' => false, 'error' => 'apply_failed_rolled_back', 'failed_file' => $failedRel, 'rolled_back' => $rbOk, 'backup_file' => (string)($bkp['file'] ?? ''), 'current_version' => defined('FASTILIE_VERSION') ? FASTILIE_VERSION : '', 'message' => 'خطا در جایگزینی فایل ' . $failedRel . '؛ ' . ($rbOk ? 'نسخه قبلی به‌صورت خودکار بازگردانی شد.' : 'بازگردانی خودکار با خطا مواجه شد.')];
    }

    fi_updater_cache_clear($root);
    clearstatcache(true);
    if (function_exists('opcache_reset')) @opcache_reset();
    $postNotes = [];
    if (function_exists('fi_db_is_sql') && fi_db_is_sql($root)) {
      if (function_exists('fi_db_run_migrations')) {
        try { fi_db_run_migrations($root); $postNotes[] = 'db_migrated'; } catch (\Throwable $e) {}
      }
      if (function_exists('fi_rbac_sync_json_admins_to_sql')) {
        try { fi_rbac_sync_json_admins_to_sql($root); } catch (\Throwable $e) {}
      }
    }
    if (function_exists('fi_emit')) {
      try { fi_emit('seo.sync_all', ['root' => $root]); $postNotes[] = 'seo_synced'; } catch (\Throwable $e) {}
    }
    if (function_exists('fi_db_is_sql') && fi_db_is_sql($root) && is_file(rtrim($root, '/') . '/modules/shop/ssr.php')) {
      try {
        require_once rtrim($root, '/') . '/modules/shop/ssr.php';
        if (function_exists('fi_shop_bake_all_products')) { fi_shop_bake_all_products($root); $postNotes[] = 'shop_rebaked'; }
      } catch (\Throwable $e) {}
    }
    if (is_file(rtrim($root, '/') . '/modules/blog/lib.php')) {
      try {
        require_once rtrim($root, '/') . '/modules/blog/lib.php';
        if (function_exists('blog_bake_all')) { blog_bake_all($root); $postNotes[] = 'blog_rebaked'; }
      } catch (\Throwable $e) {}
    }
    if (function_exists('fi_audit_log')) {
      try { fi_audit_log('core_update', 'updated ' . $updated . ' files', ['new_version' => $newVersion, 'backup' => $bkp['file'], 'created_count' => count($createdFiles), 'post' => $postNotes], $root); } catch (\Throwable $e) {}
    }
    return ['ok' => true, 'updated_files' => $updated, 'created_files' => $createdFiles, 'new_version' => $newVersion, 'backup_file' => $bkp['file'], 'message' => "بروزرسانی با موفقیت انجام شد ({$updated} فایل به‌روز شد؛ بکاپ قبلی در {$bkp['file']} ذخیره شد)."];
  } finally {
    $zip->close();
  }
}

function fi_updater_restore_backup(string $backupZip, string $root = FASTILIE_ROOT, array $removeCreated = []): bool {
  $ok = true;
  foreach ($removeCreated as $rel) {
    $clean = ltrim(str_replace('\\', '/', $rel), '/');
    if ($clean === '' || str_contains($clean, '..')) continue;
    $p = rtrim($root, '/') . '/' . $clean;
    if (is_file($p)) @unlink($p);
  }
  if (!is_file($backupZip) || !class_exists(ZipArchive::class)) return false;
  $bz = new ZipArchive();
  if ($bz->open($backupZip) !== true) return false;
  try {
    for ($i = 0; $i < $bz->numFiles; $i++) {
      $rel = str_replace('\\', '/', (string)$bz->getNameIndex($i));
      if ($rel === '' || str_ends_with($rel, '/') || str_contains($rel, '..')) continue;
      $dest = rtrim($root, '/') . '/' . ltrim($rel, '/');
      $dir = dirname($dest);
      if (!is_dir($dir)) @mkdir($dir, 0755, true);
      $data = $bz->getFromIndex($i);
      if ($data === false || file_put_contents($dest, $data, LOCK_EX) === false) $ok = false;
    }
  } finally {
    $bz->close();
  }
  if (function_exists('opcache_reset')) @opcache_reset();
  return $ok;
}
