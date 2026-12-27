<?php
declare(strict_types=1);

const FASTILIE_MAX_BACKUP_RESTORE_BYTES = 100 * 1024 * 1024; // 100 MB

function fi_backup_dir(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/backups';
}

function fi_backup_list(string $root = FASTILIE_ROOT): array {
  $dir = fi_backup_dir($root);
  if (!is_dir($dir)) return [];
  $files = glob($dir . '/fastilie-full-*.zip') ?: [];
  rsort($files);
  $out = [];
  foreach ($files as $f) {
    $base = basename($f);
    $out[] = [
      'id' => $base,
      'size' => (int)@filesize($f),
      'created_at' => gmdate('c', (int)@filemtime($f)),
    ];
  }
  return $out;
}

/** Create a complete ZIP backup of storage/ (including SQLite DB) and uploads/ with SHA-256 manifest. */
function fi_backup_create(string $root = FASTILIE_ROOT, string $label = 'manual'): array {
  if (!class_exists('ZipArchive')) {
    return ['ok' => false, 'error' => 'zip_missing', 'message' => 'افزونه PHP ZipArchive روی سرور فعال نیست.'];
  }
  $rootTrim = rtrim($root, '/');
  $dir = fi_backup_dir($rootTrim);
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
    return ['ok' => false, 'error' => 'mkdir_failed', 'message' => 'امکان ایجاد پوشه بکاپ وجود ندارد.'];
  }

  $safeLabel = preg_replace('/[^a-z0-9_-]/', '', strtolower($label)) ?: 'manual';
  $id = 'fastilie-full-' . gmdate('Ymd_His') . '-' . $safeLabel . '-' . bin2hex(random_bytes(3)) . '.zip';
  $zipPath = $dir . '/' . $id;

  $zip = new ZipArchive();
  if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    return ['ok' => false, 'error' => 'zip_open_failed', 'message' => 'ساخت فایل ZIP بکاپ ناموفق بود.'];
  }

  $excludePrefixes = [
    'storage/backups/',
    'storage/site/staging/',
    'storage/site/backups/',
    'storage/locks/',
    'storage/.locks/',
    'storage/sessions/',
  ];
  $hashes = [];
  $fileCount = 0;
  $sqliteSnap = null;
  if (function_exists('fi_db_driver') && fi_db_driver($rootTrim) === 'sqlite' && function_exists('fi_db_atomic_sqlite_snapshot')) {
    $sqliteSnap = fi_db_atomic_sqlite_snapshot($rootTrim);
  }

  foreach (['storage', 'uploads'] as $top) {
    $absTop = $rootTrim . '/' . $top;
    if (!is_dir($absTop)) continue;
    $it = new RecursiveIteratorIterator(
      new RecursiveDirectoryIterator($absTop, FilesystemIterator::SKIP_DOTS),
      RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $fi) {
      if (!$fi->isFile() || $fi->isLink()) continue;
      $abs = $fi->getPathname();
      $rel = str_replace('\\', '/', substr($abs, strlen($rootTrim) + 1));
      foreach ($excludePrefixes as $ex) {
        if (str_starts_with($rel, $ex)) continue 2;
      }
      if (str_ends_with($rel, '.tmp') || str_ends_with($rel, '.lock')) continue;
      if ($sqliteSnap !== null && in_array($rel, ['storage/fastilie.sqlite', 'storage/fastilie.sqlite-wal', 'storage/fastilie.sqlite-shm'], true)) continue;
      if (preg_match('/\.(php\d*|phtml|phar)$/i', $rel)) continue;
      $sha = @hash_file('sha256', $abs);
      if ($sha === false) continue;
      if (!$zip->addFile($abs, $rel)) continue;
      $hashes[$rel] = $sha;
      $fileCount++;
    }
  }

  if ($sqliteSnap !== null && is_file($sqliteSnap)) {
    $sha = @hash_file('sha256', $sqliteSnap);
    if ($sha !== false && $zip->addFile($sqliteSnap, 'storage/fastilie.sqlite')) {
      $hashes['storage/fastilie.sqlite'] = $sha;
      $fileCount++;
    }
  }

  // If active DB is MySQL, include a pure-PHP SQL logical dump inside the ZIP
  if (function_exists('fi_db_driver') && fi_db_driver($rootTrim) === 'mysql' && function_exists('fi_db_dump_sql')) {
    $pdo = fi_db($rootTrim);
    $cfg = fi_db_config_read($rootTrim);
    if ($pdo !== null) {
      $sqlDump = fi_db_dump_sql($pdo, 'mysql', (string)($cfg['prefix'] ?? 'fi_'));
      $zip->addFromString('storage/mysql-dump.sql', $sqlDump);
      $hashes['storage/mysql-dump.sql'] = hash('sha256', $sqlDump);
      $fileCount++;
    }
  }

  $manifest = [
    'app' => 'Fastilie',
    'created_at' => gmdate('c'),
    'db_driver' => function_exists('fi_db_driver') ? fi_db_driver($rootTrim) : 'json',
    'file_count' => $fileCount,
    'sha256' => $hashes,
  ];
  $zip->addFromString('manifest.json', (string)json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
  $zip->close();
  if ($sqliteSnap !== null) @unlink($sqliteSnap);
  @chmod($zipPath, 0600);

  if (function_exists('fi_audit_log')) {
    fi_audit_log('backup_created', $id, ['files' => $fileCount], $rootTrim);
  }
  return ['ok' => true, 'id' => $id, 'path' => $zipPath, 'file_count' => $fileCount, 'size' => (int)@filesize($zipPath), 'message' => 'بکاپ کامل سایت و دیتابیس با موفقیت ساخته شد.'];
}

/** Validate and restore a Fastilie full backup ZIP into storage/ and uploads/ with strict security checks. */
function fi_backup_restore_zip(string $zipPath, string $root = FASTILIE_ROOT): array {
  if (!class_exists('ZipArchive')) {
    return ['ok' => false, 'error' => 'zip_missing', 'message' => 'افزونه ZipArchive فعال نیست.'];
  }
  if (!is_file($zipPath) || (int)@filesize($zipPath) > FASTILIE_MAX_BACKUP_RESTORE_BYTES) {
    return ['ok' => false, 'error' => 'invalid_zip', 'message' => 'فایل بکاپ نامعتبر یا بزرگ‌تر از ۱۰۰ مگابایت است.'];
  }

  $zip = new ZipArchive();
  if ($zip->open($zipPath) !== true) {
    return ['ok' => false, 'error' => 'zip_corrupt', 'message' => 'فایل ZIP بکاپ خراب یا نامعتبر است.'];
  }

  try {
    $manifestRaw = $zip->getFromName('manifest.json');
    $manifest = is_string($manifestRaw) ? json_decode($manifestRaw, true) : null;
    if (!is_array($manifest) || ($manifest['app'] ?? '') !== 'Fastilie' || !is_array($manifest['sha256'] ?? null)) {
      return ['ok' => false, 'error' => 'invalid_manifest', 'message' => 'فایل manifest.json معتبر Fastilie در آرشیو پیدا نشد.'];
    }

    $entries = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
      $name = (string)$zip->getNameIndex($i);
      if ($name === 'manifest.json' || str_ends_with($name, '/')) continue;

      // Reject symlinks
      $opsys = 0; $extAttr = 0;
      if ($zip->getExternalAttributesIndex($i, $opsys, $extAttr) && $opsys === ZipArchive::OPSYS_UNIX) {
        if ((($extAttr >> 16) & 0170000) === 0120000) {
          return ['ok' => false, 'error' => 'symlink_blocked', 'message' => 'فایل بکاپ شامل symlink غیرمجاز است.'];
        }
      }

      // Reject path traversal & absolute paths
      $norm = str_replace('\\', '/', $name);
      if (str_starts_with($norm, '/') || str_contains($norm, '../') || str_contains($norm, '/..') || $norm === '..') {
        return ['ok' => false, 'error' => 'path_traversal', 'message' => 'مسیر ناامن در فایل بکاپ شناسایی شد.'];
      }

      // Whitelist only storage/ and uploads/ (never restore raw session files)
      if ((!str_starts_with($norm, 'storage/') && !str_starts_with($norm, 'uploads/')) || str_starts_with($norm, 'storage/sessions/')) {
        return ['ok' => false, 'error' => 'disallowed_path', 'message' => 'مسیر خارج از storage/uploads یا پوشه نشست‌ها در فایل بکاپ مجاز نیست.'];
      }

      // Reject PHP executable files
      if (preg_match('/\.(php\d*|phtml|phar|cgi|pl|py|sh|exe)$/i', $norm)) {
        return ['ok' => false, 'error' => 'executable_blocked', 'message' => 'فایل اجرایی در بکاپ مجاز نیست.'];
      }

      $data = $zip->getFromIndex($i);
      if (!is_string($data)) {
        return ['ok' => false, 'error' => 'read_error', 'message' => 'خواندن محتوای بکاپ ناموفق بود.'];
      }

      // Verify SHA-256 integrity against manifest
      $expectedHash = (string)($manifest['sha256'][$norm] ?? '');
      if ($expectedHash === '' || !hash_equals($expectedHash, hash('sha256', $data))) {
        return ['ok' => false, 'error' => 'checksum_mismatch', 'message' => 'عدم تطابق امضای SHA-256 فایل بکاپ: ' . $norm];
      }

      $entries[$norm] = $data;
    }

    // Create a pre-restore safety snapshot before writing
    fi_backup_create($root, 'pre-restore');

    $rootTrim = rtrim($root, '/');
    foreach ($entries as $rel => $data) {
      $abs = $rootTrim . '/' . $rel;
      $dir = dirname($abs);
      if (!is_dir($dir)) @mkdir($dir, str_starts_with($rel, 'storage/') ? 0750 : 0755, true);
      $tmp = $abs . '.' . bin2hex(random_bytes(4)) . '.tmp';
      if (@file_put_contents($tmp, $data, LOCK_EX) === false || !@rename($tmp, $abs)) {
        @unlink($tmp);
        return ['ok' => false, 'error' => 'restore_write_failed', 'message' => 'خطا در نوشتن فایل هنگام بازیابی.'];
      }
      @chmod($abs, str_starts_with($rel, 'storage/') ? 0600 : 0644);
    }

    if (function_exists('fi_db_reset')) {
      fi_db_reset($rootTrim);
    }
    if (isset($entries['storage/mysql-dump.sql']) && function_exists('fi_db_driver') && fi_db_driver($rootTrim) === 'mysql' && function_exists('fi_db_restore_sql')) {
      $pdo = fi_db($rootTrim);
      $cfg = fi_db_config_read($rootTrim);
      if ($pdo !== null) {
        $sqlRes = fi_db_restore_sql($pdo, $entries['storage/mysql-dump.sql'], (string)($cfg['prefix'] ?? 'fi_'));
        if (empty($sqlRes['ok'])) {
          return $sqlRes;
        }
      }
    }
    if (function_exists('fi_audit_log')) {
      fi_audit_log('backup_restored', basename($zipPath), ['files' => count($entries)], $rootTrim);
    }
    return ['ok' => true, 'restored_files' => count($entries), 'message' => 'بکاپ با موفقیت بازیابی شد (بکاپ ایمنی پیش از بازیابی نیز ذخیره شد).'];
  } finally {
    $zip->close();
  }
}
