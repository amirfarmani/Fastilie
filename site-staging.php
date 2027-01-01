<?php
declare(strict_types=1);

/** ZIP Staging & Validation Pipeline (split from site-manager.php). */

/** Validate and extract an uploaded ZIP archive into a secluded staging directory for Preview. */
function fi_site_stage_zip(
  string $zipFilePath,
  string $originalName,
  string $root = FASTILIE_ROOT,
  array $limits = []
): array {
  if (!class_exists(ZipArchive::class)) {
    return [
      'ok' => false,
      'error' => 'php_zip_missing',
      'message' => 'افزونه ZipArchive در PHP فعال نیست. آن را از بخش PHP Extensions هاست فعال کنید.',
    ];
  }
  if (!is_file($zipFilePath) || !is_readable($zipFilePath)) {
    return [
      'ok' => false,
      'error' => 'zip_not_readable',
      'message' => 'فایل ZIP آپلودشده قابل خواندن نیست.',
    ];
  }

  $maxZipBytes = (int)($limits['max_zip_bytes'] ?? FASTILIE_MAX_ZIP_BYTES);
  $maxUnzipBytes = (int)($limits['max_unzip_bytes'] ?? FASTILIE_MAX_UNZIP_BYTES);
  $maxSingleBytes = (int)($limits['max_single_file_bytes'] ?? FASTILIE_MAX_SINGLE_FILE_BYTES);
  $maxFiles = (int)($limits['max_files'] ?? FASTILIE_MAX_ZIP_FILES);

  $zipSize = (int)@filesize($zipFilePath);
  if ($zipSize <= 0) {
    return ['ok' => false, 'error' => 'empty_zip', 'message' => 'فایل ZIP خالی است.'];
  }
  if ($zipSize > $maxZipBytes) {
    $mb = round($maxZipBytes / (1024 * 1024), 1);
    return ['ok' => false, 'error' => 'zip_too_large', 'message' => "حجم فایل ZIP بیش از حد مجاز ({$mb} مگابایت) است."];
  }

  // Verify ZIP magic bytes
  $fh = @fopen($zipFilePath, 'rb');
  $magic = $fh ? (string)@fread($fh, 4) : '';
  if ($fh) {
    fclose($fh);
  }
  if (!in_array($magic, ["PK\x03\x04", "PK\x05\x06", "PK\x07\x08"], true)) {
    return ['ok' => false, 'error' => 'invalid_zip_signature', 'message' => 'فایل انتخاب‌شده یک آرشیو ZIP معتبر نیست.'];
  }

  $zip = new ZipArchive();
  $openRes = $zip->open($zipFilePath);
  if ($openRes !== true) {
    return ['ok' => false, 'error' => 'zip_open_failed', 'message' => 'فایل ZIP خراب است یا قابل بازکردن نیست.'];
  }

  try {
    $numEntries = $zip->numFiles;
    if ($numEntries <= 0) {
      return ['ok' => false, 'error' => 'empty_zip', 'message' => 'آرشیو ZIP هیچ فایلی ندارد.'];
    }

    // Pass 1: Collect raw file entries, reject traversal & symlinks, and detect single top-level wrapper folder.
    $rawEntries = [];
    $topFolders = [];
    $hasRootFile = false;

    for ($i = 0; $i < $numEntries; $i++) {
      $stat = $zip->statIndex($i);
      if (!is_array($stat)) {
        continue;
      }
      $rawName = (string)($stat['name'] ?? '');
      if (fi_site_is_ignored_zip_entry($rawName)) {
        continue;
      }

      // Check Unix symlink bit via getExternalAttributesIndex()
      $opsys = 0;
      $extAttr = 0;
      if ($zip->getExternalAttributesIndex($i, $opsys, $extAttr) && $opsys === ZipArchive::OPSYS_UNIX) {
        $unixMode = ($extAttr >> 16) & 0170000;
      } else {
        $unixMode = 0;
      }
      if ($unixMode === 0120000) {
        return [
          'ok' => false,
          'error' => 'symlink_not_allowed',
          'message' => 'فایل ZIP شامل پیوند نمادین (Symlink) غیرمجاز است و به دلایل امنیتی رد شد.',
          'details' => [$rawName],
        ];
      }

      $isDir = str_ends_with($rawName, '/') || str_ends_with($rawName, '\\');
      $checkName = rtrim($rawName, '/\\');
      if ($checkName === '') {
        continue;
      }

      $norm = fi_site_normalize_rel_path($checkName);
      if ($norm === null) {
        return [
          'ok' => false,
          'error' => 'path_traversal_detected',
          'message' => 'مسیر ناامن (Path Traversal) در فایل ZIP شناسایی شد و عملیات متوقف گردید.',
          'details' => [$rawName],
        ];
      }

      if ($isDir) {
        continue;
      }

      $parts = explode('/', $norm);
      if (count($parts) === 1) {
        $hasRootFile = true;
      } else {
        $topFolders[$parts[0]] = true;
      }

      $rawEntries[] = [
        'index' => $i,
        'raw_name' => $rawName,
        'norm' => $norm,
        'size' => (int)($stat['size'] ?? 0),
        'comp_size' => (int)($stat['comp_size'] ?? 0),
      ];
    }

    if (!$rawEntries) {
      return ['ok' => false, 'error' => 'empty_zip', 'message' => 'هیچ فایل معتبری در آرشیو ZIP پیدا نشد.'];
    }

    // Unwrap single top-level directory if all files live under it (e.g. my-site/index.html -> index.html)
    $stripPrefix = '';
    if (!$hasRootFile && count($topFolders) === 1) {
      $onlyFolder = array_key_first($topFolders);
      if (is_string($onlyFolder) && $onlyFolder !== '') {
        $stripPrefix = $onlyFolder . '/';
      }
    }

    $allowedExts = array_flip(fi_site_allowed_extensions());
    $blockedExts = array_flip(fi_site_blocked_extensions());

    $validatedEntries = [];
    $seenPaths = [];
    $totalUnzipBytes = 0;
    $htmlFiles = [];
    $blockedFiles = [];
    $unsupportedFiles = [];
    $reservedConflicts = [];
    $hasPackageJson = false;
    $hasWpConfig = false;

    foreach ($rawEntries as $entry) {
      $rel = $entry['norm'];
      if ($stripPrefix !== '' && str_starts_with($rel, $stripPrefix)) {
        $rel = substr($rel, strlen($stripPrefix));
      }
      if ($rel === '') {
        continue;
      }

      $segments = explode('/', $rel);
      if (count($segments) > FASTILIE_MAX_ZIP_DEPTH) {
        return [
          'ok' => false,
          'error' => 'max_depth_exceeded',
          'message' => 'عمق پوشه‌های داخل فایل ZIP بیش از حد مجاز است.',
          'details' => [$rel],
        ];
      }

      // Check for hidden/dot segments (e.g. .htaccess, .env, .git)
      foreach ($segments as $seg) {
        if (str_starts_with($seg, '.')) {
          $blockedFiles[] = $rel;
          continue 2;
        }
      }

      $base = strtolower(end($segments));
      if ($base === 'package.json') {
        $hasPackageJson = true;
      }
      if ($base === 'wp-config.php' || $base === 'wp-config-sample.php') {
        $hasWpConfig = true;
      }

      // Check reserved Fastilie paths
      if (fi_site_is_reserved_path($rel, $root)) {
        $reservedConflicts[] = $rel;
        continue;
      }

      // Extension & double-extension checks
      $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
      if ($ext === '' || isset($blockedExts[$ext])) {
        $blockedFiles[] = $rel;
        continue;
      }
      // Reject dangerous double extensions like shell.php.jpg or file.phtml.html
      if (preg_match('/\.(php\d*|phtml|phar|cgi|pl|py|sh|exe|jsp|asp|aspx)\./i', $base)) {
        $blockedFiles[] = $rel;
        continue;
      }
      if (!isset($allowedExts[$ext])) {
        $unsupportedFiles[] = $rel;
        continue;
      }

      // Size & ZIP bomb checks
      $fileSize = $entry['size'];
      $compSize = $entry['comp_size'];
      if ($fileSize > $maxSingleBytes) {
        $mb = round($maxSingleBytes / (1024 * 1024), 1);
        return [
          'ok' => false,
          'error' => 'file_too_large',
          'message' => "حجم فایل «{$rel}» بیش از حد مجاز ({$mb} مگابایت) است.",
          'details' => [$rel],
        ];
      }
      if ($fileSize > 1024 * 1024 && $compSize > 0 && ($fileSize / $compSize) > FASTILIE_MAX_COMPRESSION_RATIO) {
        return [
          'ok' => false,
          'error' => 'zip_bomb_detected',
          'message' => 'نسبت فشرده‌سازی غیرعادی (احتمال ZIP Bomb) شناسایی شد و آپلود متوقف گردید.',
          'details' => [$rel],
        ];
      }

      $totalUnzipBytes += $fileSize;
      if ($totalUnzipBytes > $maxUnzipBytes) {
        $mb = round($maxUnzipBytes / (1024 * 1024), 1);
        return [
          'ok' => false,
          'error' => 'unzipped_too_large',
          'message' => "حجم کل فایل‌های استخراج‌شده بیش از حد مجاز ({$mb} مگابایت) است.",
        ];
      }

      $lowerRel = strtolower($rel);
      if (isset($seenPaths[$lowerRel])) {
        return [
          'ok' => false,
          'error' => 'duplicate_path',
          'message' => "مسیر تکراری «{$rel}» در فایل ZIP وجود دارد.",
          'details' => [$rel],
        ];
      }
      $seenPaths[$lowerRel] = true;

      if (in_array($ext, ['html', 'htm'], true)) {
        $htmlFiles[] = $rel;
      }

      $validatedEntries[] = [
        'index' => $entry['index'],
        'rel' => $rel,
        'ext' => $ext,
        'size' => $fileSize,
      ];
    }

    if (count($validatedEntries) > $maxFiles) {
      return [
        'ok' => false,
        'error' => 'too_many_files',
        'message' => "تعداد فایل‌های داخل ZIP بیش از حد مجاز ({$maxFiles} فایل) است.",
      ];
    }

    if ($reservedConflicts) {
      $sample = array_slice($reservedConflicts, 0, 5);
      return [
        'ok' => false,
        'error' => 'reserved_path_conflict',
        'message' => 'فایل ZIP شامل مسیرهای رزروشده سیستم Fastilie است و برای حفظ یکپارچگی رد شد: ' . implode('، ', $sample),
        'details' => $reservedConflicts,
      ];
    }

    if ($blockedFiles) {
      $sample = array_slice($blockedFiles, 0, 5);
      $hint = $hasWpConfig ? ' (پروژه‌های PHP/WordPress پشتیبانی نمی‌شوند؛ فقط سایت استاتیک HTML/CSS/JS آپلود کنید.)' : '';
      return [
        'ok' => false,
        'error' => 'disallowed_file_type',
        'message' => 'فایل‌های غیرمجاز یا اجرایی در ZIP شناسایی شد: ' . implode('، ', $sample) . $hint,
        'details' => $blockedFiles,
      ];
    }

    if ($unsupportedFiles) {
      $sample = array_slice($unsupportedFiles, 0, 5);
      return [
        'ok' => false,
        'error' => 'unsupported_file_type',
        'message' => 'فایل‌های با پسوند پشتیبانی‌نشده در ZIP وجود دارد: ' . implode('، ', $sample),
        'details' => $unsupportedFiles,
      ];
    }

    if (!$htmlFiles) {
      $hint = $hasPackageJson
        ? ' به نظر می‌رسد سورس خام پروژه Node.js آپلود شده است؛ ابتدا خروجی استاتیک (Build) شامل index.html بسازید.'
        : '';
      return [
        'ok' => false,
        'error' => 'no_html_files',
        'message' => 'هیچ فایل HTML در آرشیو ZIP پیدا نشد.' . $hint,
      ];
    }

    $hasRootIndex = in_array('index.html', $htmlFiles, true) || in_array('index.htm', $htmlFiles, true);
    if (!$hasRootIndex) {
      return [
        'ok' => false,
        'error' => 'missing_index_html',
        'message' => 'فایل index.html در ریشه سایت پیدا نشد. ساختار ZIP باید شامل index.html در ریشه (یا داخل یک پوشه اصلی) باشد.',
        'details' => $htmlFiles,
      ];
    }

    // Pass 2: Stream-extract validated entries into a secluded staging directory, scanning content for embedded PHP tags.
    $stagingId = 'stg_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(4));
    $stagingBase = fi_site_storage_dir($root) . '/staging';
    $stagingDir = $stagingBase . '/' . $stagingId;
    if (!is_dir($stagingDir) && !@mkdir($stagingDir, 0750, true) && !is_dir($stagingDir)) {
      return ['ok' => false, 'error' => 'staging_dir_failed', 'message' => 'امکان ایجاد پوشه موقت پیش‌نمایش در storage وجود ندارد.'];
    }

    $actualTotalBytes = 0;
    $extractedFiles = [];
    $textInspectExts = ['html', 'htm', 'svg', 'xml', 'js', 'mjs', 'css', 'json', 'txt'];

    foreach ($validatedEntries as $item) {
      $rel = $item['rel'];
      $dest = $stagingDir . '/' . $rel;
      $destDir = dirname($dest);
      if (!is_dir($destDir) && !@mkdir($destDir, 0750, true) && !is_dir($destDir)) {
        fi_site_remove_tree($stagingDir);
        return ['ok' => false, 'error' => 'extract_mkdir_failed', 'message' => "ایجاد پوشه برای «{$rel}» ناموفق بود."];
      }

      $entryName = $zip->getNameIndex($item['index']);
      $inStream = method_exists($zip, 'getStreamIndex')
        ? $zip->getStreamIndex($item['index'])
        : ($entryName !== false ? $zip->getStream($entryName) : false);
      if ($inStream === false) {
        fi_site_remove_tree($stagingDir);
        return ['ok' => false, 'error' => 'extract_read_failed', 'message' => "خواندن فایل «{$rel}» از ZIP ناموفق بود."];
      }

      $outStream = @fopen($dest, 'wb');
      if ($outStream === false) {
        fclose($inStream);
        fi_site_remove_tree($stagingDir);
        return ['ok' => false, 'error' => 'extract_write_failed', 'message' => "نوشتن فایل «{$rel}» ناموفق بود."];
      }

      $written = 0;
      $bufferInspect = '';
      $inspectText = in_array($item['ext'], $textInspectExts, true);
      while (!feof($inStream)) {
        $chunk = fread($inStream, 65536);
        if ($chunk === false) {
          fclose($inStream);
          fclose($outStream);
          fi_site_remove_tree($stagingDir);
          return ['ok' => false, 'error' => 'extract_stream_failed', 'message' => "خطا در استخراج فایل «{$rel}»."];
        }
        $len = strlen($chunk);
        $written += $len;
        $actualTotalBytes += $len;
        if ($written > $maxSingleBytes || $actualTotalBytes > $maxUnzipBytes) {
          fclose($inStream);
          fclose($outStream);
          fi_site_remove_tree($stagingDir);
          return ['ok' => false, 'error' => 'unzipped_too_large', 'message' => 'حجم واقعی فایل‌های استخراج‌شده بیش از حد مجاز است.'];
        }
        if ($inspectText) {
          // Check across chunk boundaries for embedded PHP tags
          $window = substr($bufferInspect, -8) . $chunk;
          if (preg_match('/<\?(php|=)/i', $window)) {
            fclose($inStream);
            fclose($outStream);
            fi_site_remove_tree($stagingDir);
            return [
              'ok' => false,
              'error' => 'embedded_php_detected',
              'message' => "کد اجرایی PHP داخل فایل «{$rel}» شناسایی شد و به دلایل امنیتی رد شد.",
              'details' => [$rel],
            ];
          }
          $bufferInspect = substr($window, -16);
        }
        if (fwrite($outStream, $chunk) === false) {
          fclose($inStream);
          fclose($outStream);
          fi_site_remove_tree($stagingDir);
          return ['ok' => false, 'error' => 'extract_write_failed', 'message' => "ذخیره فایل «{$rel}» ناموفق بود."];
        }
      }
      fclose($inStream);
      fclose($outStream);
      @chmod($dest, 0640);
      $extractedFiles[] = $rel;
    }

    // Run read-only preview scan on the staged site to verify compatibility with scanner/mapping
    $scanPreview = fi_scan_site($stagingDir);
    $scanCount = !empty($scanPreview['ok']) ? (int)($scanPreview['count'] ?? 0) : 0;
    $scanWarning = empty($scanPreview['ok']) ? (string)($scanPreview['message'] ?? '') : '';

    // Replace any previous unconfirmed staging directory
    $state = fi_site_read_state($root);
    if (!empty($state['staging']['id'])) {
      $oldStagingDir = $stagingBase . '/' . basename((string)$state['staging']['id']);
      if ($oldStagingDir !== $stagingDir && is_dir($oldStagingDir)) {
        fi_site_remove_tree($oldStagingDir);
      }
    }

    sort($extractedFiles);
    sort($htmlFiles);
    $entryHtml = in_array('index.html', $htmlFiles, true) ? 'index.html' : 'index.htm';

    $contractReport = fi_site_validate_theme_contract($stagingDir, $htmlFiles, $extractedFiles, $root);
    $stagingMeta = [
      'id' => $stagingId,
      'created_at' => gmdate('c'),
      'source_name' => basename($originalName) ?: 'site.zip',
      'file_count' => count($extractedFiles),
      'total_size' => $actualTotalBytes,
      'entry_html' => $entryHtml,
      'html_files' => $htmlFiles,
      'files' => $extractedFiles,
      'scan_count' => $scanCount,
      'scan_warning' => $scanWarning,
      'contract_report' => $contractReport,
    ];
    $state['staging'] = $stagingMeta;

    if (!fi_site_write_state($state, $root)) {
      fi_site_remove_tree($stagingDir);
      return ['ok' => false, 'error' => 'state_write_failed', 'message' => 'ذخیره وضعیت پیش‌نمایش ناموفق بود.'];
    }

    return [
      'ok' => true,
      'message' => 'فایل ZIP با موفقیت بررسی و برای پیش‌نمایش آماده شد. تا پیش از تأیید شما، سایت اصلی تغییری نمی‌کند.',
      'staging' => $stagingMeta,
    ];
  } finally {
    $zip->close();
  }
}

/** Validate staged HTML files against THEME-CONTRACT.md and allow modules to extend via theme.validate_staging. */
function fi_site_validate_theme_contract(
  string $stagingDir,
  array $htmlFiles,
  array $extractedFiles,
  string $root = FASTILIE_ROOT
): array {
  $fileSet = array_flip($extractedFiles);
  $shopActive = !function_exists('fi_module_enabled') || fi_module_enabled('shop', $root);
  $prof = function_exists('fi_profile_read') ? (string)(fi_profile_read($root)['profile'] ?? 'corporate') : 'corporate';
  $isCorporate = ($prof === 'corporate') || !$shopActive;

  $missingMain = [];
  $shopLeaks = [];
  $brokenLinks = [];
  $unmarkedForms = [];
  $headerFooterConflicts = [];

  foreach ($htmlFiles as $rel) {
    $html = (string)@file_get_contents($stagingDir . '/' . $rel);
    if ($html === '') continue;
    $isRootPage = !str_contains($rel, '/');
    if ($isRootPage && !preg_match('/<main\b/i', $html)) {
      $missingMain[] = $rel;
    }
    if ($isCorporate && (preg_match('/\bdata-fi-shop\b/i', $html) || preg_match('/href\s*=\s*["\']\/shop(?:[\/"\'?#]|$)/i', $html))) {
      $shopLeaks[] = $rel;
    }
    if (preg_match_all('/\bhref\s*=\s*["\']([^"\'#?]+\.html?)["\']/i', $html, $lm)) {
      foreach ($lm[1] as $href) {
        if (preg_match('#^(?:https?:|//|mailto:|tel:)#i', $href)) continue;
        $target = ltrim(preg_replace('#^(?:\./)+#', '', $href), '/');
        if ($target !== '' && !str_contains($target, '..') && !isset($fileSet[$target])) {
          $brokenLinks[] = $rel . ' -> ' . $target;
        }
      }
    }
    if (preg_match_all('/<form\b([^>]*)>/i', $html, $fm)) {
      foreach ($fm[1] as $attrs) {
        if (!preg_match('/data-fi-(?:form|shop|auth|ignore-form)/i', $attrs)) {
          $unmarkedForms[] = $rel;
          break;
        }
      }
    }
    $hdrCount = preg_match_all('/<header\b/i', $html);
    $ftrCount = preg_match_all('/<footer\b/i', $html);
    $hasHdrPartial = (bool)preg_match('/data-fi-partial\s*=\s*["\']header["\']/i', $html);
    $hasFtrPartial = (bool)preg_match('/data-fi-partial\s*=\s*["\']footer["\']/i', $html);
    if ($hdrCount > 1 || ($hasHdrPartial && preg_match('/<header\b(?![^>]*data-fi-partial)[^>]*>\s*\S/i', $html))) {
      $headerFooterConflicts[] = $rel . ' (هدر دوتایی)';
    }
    if ($ftrCount > 1 || ($hasFtrPartial && preg_match('/<footer\b(?![^>]*data-fi-partial)[^>]*>\s*\S/i', $html))) {
      $headerFooterConflicts[] = $rel . ' (فوتر دوتایی)';
    }
  }

  $checks = [
    [
      'id' => 'main_landmark',
      'status' => $missingMain === [] ? 'ok' : 'warn',
      'message' => $missingMain === []
        ? 'تمام برگه‌های اصلی دارای تگ <main> هستند.'
        : 'تگ <main> در این برگه‌ها پیدا نشد: ' . implode('، ', array_slice($missingMain, 0, 5)),
      'items' => $missingMain,
    ],
    [
      'id' => 'profile_shop_leak',
      'status' => $shopLeaks === [] ? 'ok' : 'warn',
      'message' => $shopLeaks === []
        ? 'تداخل اسلات یا لینک فروشگاه با پروفایل فعلی مشاهده نشد.'
        : 'سایت در حالت شرکتی است اما این برگه‌ها دارای data-fi-shop یا لینک /shop هستند: ' . implode('، ', array_slice($shopLeaks, 0, 5)),
      'items' => $shopLeaks,
    ],
    [
      'id' => 'broken_local_links',
      'status' => $brokenLinks === [] ? 'ok' : 'warn',
      'message' => $brokenLinks === []
        ? 'همه لینک‌های داخلی HTML معتبر هستند.'
        : 'لینک داخلی به فایل ناموجود: ' . implode('، ', array_slice(array_unique($brokenLinks), 0, 5)),
      'items' => array_values(array_unique($brokenLinks)),
    ],
    [
      'id' => 'form_contract',
      'status' => $unmarkedForms === [] ? 'ok' : 'info',
      'message' => $unmarkedForms === []
        ? 'فرم‌های HTML دارای صفت استاندارد data-fi-form هستند.'
        : 'برخی فرم‌ها بدون data-fi-form هستند (فستی‌لای خودکار متصل می‌کند): ' . implode('، ', array_slice($unmarkedForms, 0, 5)),
      'items' => $unmarkedForms,
    ],
    [
      'id' => 'header_footer_conflict',
      'status' => $headerFooterConflicts === [] ? 'ok' : 'warn',
      'message' => $headerFooterConflicts === []
        ? 'تداخل یا تکرار هدر و فوتر در برگه‌های قالب مشاهده نشد.'
        : 'احتمال هدر یا فوتر دوتایی در این برگه‌ها: ' . implode('، ', array_slice($headerFooterConflicts, 0, 5)),
      'items' => $headerFooterConflicts,
    ],
  ];

  $warnings = array_values(array_filter($checks, static fn(array $c): bool => ($c['status'] ?? '') === 'warn'));
  $report = [
    'ok' => $warnings === [],
    'warning_count' => count($warnings),
    'profile' => $prof,
    'checks' => $checks,
  ];
  if (function_exists('fi_filter')) {
    $filtered = fi_filter('theme.validate_staging', $report, [
      'staging_dir' => $stagingDir,
      'html_files' => $htmlFiles,
      'files' => $extractedFiles,
      'root' => $root,
    ]);
    if (is_array($filtered) && isset($filtered['checks'])) {
      $report = $filtered;
    }
  }
  return $report;
}

/** Discard the currently staged preview version without touching the live site. */
function fi_site_discard_staging(string $root = FASTILIE_ROOT): array {
  $state = fi_site_read_state($root);
  if (empty($state['staging']['id'])) {
    return ['ok' => true, 'message' => 'نسخه پیش‌نمایشی برای لغو وجود ندارد.'];
  }
  $stagingId = basename((string)$state['staging']['id']);
  $stagingDir = fi_site_storage_dir($root) . '/staging/' . $stagingId;
  if (is_dir($stagingDir)) {
    fi_site_remove_tree($stagingDir);
  }
  $state['staging'] = null;
  if (!fi_site_write_state($state, $root)) {
    return ['ok' => false, 'error' => 'state_write_failed', 'message' => 'به‌روزرسانی وضعیت ناموفق بود.'];
  }
  return ['ok' => true, 'message' => 'نسخه پیش‌نمایش حذف شد و سایت اصلی بدون تغییر باقی ماند.'];
}

