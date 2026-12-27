<?php
declare(strict_types=1);

/**
 * Fastilie Hardened Module Package Manager (ZIP Installer, Static Security Scanner & Safe Remover).
 *
 * Security model:
 * - Caller (API layer) MUST enforce owner-only RBAC + fresh Re-Auth + CSRF.
 * - Rejects Zip Slip, Unix symlinks, Zip Bombs, disallowed extensions, hidden server configs (.htaccess/.user.ini/.env).
 * - Validates module.json strictly against Fastilie Module Contract v1 (slug, api_version="1", tier="optional", safe paths, non-core permissions).
 * - Parses every PHP file with token_get_all(..., TOKEN_PARSE) to catch syntax errors without exec(), blocks dangerous RCE/shell calls, and enforces required contract guards.
 * - Extracts into isolated staging directory and swaps into modules/<slug>/ atomically under fi_with_lock('modules').
 * - Protects default modules from overwrite or deletion, preserves storage/modules/<slug>/ data on removal, and invalidates OPcache.
 */

const FASTILIE_MOD_ZIP_MAX_BYTES = 5242880;      // 5 MB compressed
const FASTILIE_MOD_ZIP_MAX_UNPACKED = 15728640;  // 15 MB uncompressed
const FASTILIE_MOD_ZIP_MAX_FILES = 200;

function fi_module_default_slugs(): array {
  return ['blog', 'campaigns', 'forms', 'media', 'reviews', 'users'];
}

function fi_module_reserved_slugs(): array {
  return array_merge(
    fi_module_default_slugs(),
    ['admin', 'api', 'assets', 'storage', 'uploads', 'docs', 'tests', 'core', 'system', 'modules', 'vendor']
  );
}

function fi_module_allowed_extensions(): array {
  return ['php', 'json', 'css', 'js', 'html', 'htm', 'svg', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'txt', 'md', 'woff2'];
}

function fi_module_reserved_permissions(): array {
  return ['*', 'system', 'settings', 'admins', 'security', 'backup', 'updater', 'audit_view', 'site'];
}

function fi_module_forbidden_php_functions(): array {
  return [
    'eval', 'exec', 'shell_exec', 'system', 'passthru', 'popen', 'proc_open',
    'pcntl_exec', 'pcntl_fork', 'assert', 'create_function', 'dl', 'phpinfo',
    'posix_kill', 'posix_mkfifo', 'posix_setpgid', 'posix_setsid', 'posix_setuid',
  ];
}

function fi_module_invalidate_opcache(?string $dir = null): void {
  if (!function_exists('opcache_invalidate') && !function_exists('opcache_reset')) {
    return;
  }
  if ($dir !== null && is_dir($dir) && function_exists('opcache_invalidate')) {
    $it = new RecursiveIteratorIterator(
      new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
      RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $f) {
      if ($f->isFile() && strtolower($f->getExtension()) === 'php') {
        @opcache_invalidate($f->getPathname(), true);
      }
    }
  } elseif (function_exists('opcache_reset')) {
    @opcache_reset();
  }
}

function fi_module_rrmdir_safe(string $dir, string $allowedParent): bool {
  if (!is_dir($dir) || is_link($dir)) return false;
  $parentReal = realpath($allowedParent);
  $dirReal = realpath($dir);
  if ($parentReal === false || $dirReal === false) return false;
  $prefix = rtrim($parentReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
  if (!str_starts_with($dirReal, $prefix) || $dirReal === $parentReal) {
    return false;
  }
  $items = scandir($dirReal);
  if ($items === false) return false;
  foreach ($items as $item) {
    if ($item === '.' || $item === '..') continue;
    $path = $dirReal . DIRECTORY_SEPARATOR . $item;
    if (is_link($path) || is_file($path)) {
      if (!@unlink($path)) return false;
    } elseif (is_dir($path)) {
      if (!fi_module_rrmdir_safe($path, $dirReal)) return false;
    }
  }
  return @rmdir($dirReal);
}

/**
 * Static PHP syntax + security scanner using PHP's native tokenizer (TOKEN_PARSE).
 * Returns list of Persian violation strings (empty array = passed).
 */
function fi_module_scan_php_source(string $code, string $relPath, array $manifest): array {
  $violations = [];
  try {
    $tokens = token_get_all($code, TOKEN_PARSE);
  } catch (Throwable $e) {
    return ["خطای نحوی PHP در {$relPath}: " . $e->getMessage()];
  }

  $forbidden = array_flip(fi_module_forbidden_php_functions());
  $superglobals = ['$_GET' => true, '$_POST' => true, '$_REQUEST' => true, '$_COOKIE' => true];
  $count = count($tokens);
  $nextSignificant = static function (int $idx) use ($tokens, $count) {
    for ($j = $idx + 1; $j < $count; $j++) {
      $tk = $tokens[$j];
      if (is_array($tk) && in_array($tk[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
        continue;
      }
      return [$j, $tk];
    }
    return [-1, null];
  };
  $prevSignificant = static function (int $idx) use ($tokens) {
    for ($j = $idx - 1; $j >= 0; $j--) {
      $tk = $tokens[$j];
      if (is_array($tk) && in_array($tk[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
        continue;
      }
      return [$j, $tk];
    }
    return [-1, null];
  };

  for ($i = 0; $i < $count; $i++) {
    $t = $tokens[$i];
    // Backtick shell execution operator
    if ($t === '`') {
      $violations[] = "عملگر اجرای دستور سیستم (Backtick) در {$relPath} مجاز نیست.";
      break;
    }
    if (!is_array($t)) continue;
    $id = $t[0];
    $text = $t[1];

    if ($id === T_EVAL) {
      $violations[] = "استفاده از eval() در {$relPath} مجاز نیست.";
      continue;
    }

    if ($id === T_STRING) {
      $lower = strtolower($text);
      if (isset($forbidden[$lower])) {
        [, $next] = $nextSignificant($i);
        [, $prev] = $prevSignificant($i);
        $isMethod = is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true);
        if ($next === '(' && !$isMethod) {
          $violations[] = "تابع پرخطر {$lower}() در {$relPath} مجاز نیست.";
        }
      }
      // Block preg_replace with deprecated/unsafe /e pattern
      if ($lower === 'preg_replace') {
        [$ni, $next] = $nextSignificant($i);
        if ($next === '(') {
          [, $arg] = $nextSignificant($ni);
          if (is_array($arg) && $arg[0] === T_CONSTANT_ENCAPSED_STRING) {
            $rawPat = trim($arg[1], "\"'");
            if (preg_match('/[\/#~!%][a-zA-Z]*e[a-zA-Z]*$/', $rawPat)) {
              $violations[] = "استفاده از preg_replace با پرچم /e در {$relPath} مجاز نیست.";
            }
          }
        }
      }
    }

    // Block dynamic superglobal execution like $_GET['fn'](...)
    if ($id === T_VARIABLE && isset($superglobals[$text])) {
      $j = $i + 1;
      $depth = 0;
      $sawBracket = false;
      while ($j < $count) {
        $tk = $tokens[$j];
        if (is_array($tk) && in_array($tk[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
          $j++;
          continue;
        }
        if ($tk === '[') { $depth++; $sawBracket = true; $j++; continue; }
        if ($tk === ']' && $depth > 0) { $depth--; $j++; continue; }
        if ($depth > 0) { $j++; continue; }
        if ($sawBracket && $tk === '(') {
          $violations[] = "اجرای پویا از ورودی کاربر ({$text}[...]()) در {$relPath} مجاز نیست.";
        }
        break;
      }
    }
  }

  // Enforce Module Contract v1 guards on declared admin.php and api.php
  $adminFile = ltrim(str_replace('\\', '/', (string)($manifest['admin'] ?? 'admin.php')), '/');
  $apiFile = ltrim(str_replace('\\', '/', (string)($manifest['api'] ?? 'api.php')), '/');
  $normRel = ltrim(str_replace('\\', '/', $relPath), '/');

  if ($normRel === $adminFile) {
    if (!str_contains($code, 'fi_require_module_enabled(')) {
      $violations[] = "فایل {$normRel} باید گارد fi_require_module_enabled() را داشته باشد.";
    }
    if (!str_contains($code, 'fi_require_admin_page(') && !str_contains($code, 'fi_require_perm_page(')) {
      $violations[] = "فایل {$normRel} باید احراز هویت ادمین (fi_require_admin_page یا fi_require_perm_page) را داشته باشد.";
    }
  }
  if ($normRel === $apiFile) {
    if (!str_contains($code, 'fi_require_module_enabled(')) {
      $violations[] = "فایل {$normRel} باید گارد fi_require_module_enabled() را داشته باشد.";
    }
    $handlesMutation = (bool)preg_match('/(\$_POST\b|fi_read_json_body\s*\(|php:\/\/input|[\'"](POST|PUT|DELETE|PATCH)[\'"])/', $code);
    if ($handlesMutation && !str_contains($code, 'fi_verify_csrf(')) {
      $violations[] = "فایل {$normRel} درخواست تغییر داده (POST/PUT/DELETE) می‌پذیرد اما گارد fi_verify_csrf() ندارد.";
    }
  }

  return array_values(array_unique($violations));
}

/**
 * Validate parsed module.json against Fastilie Module Contract v1.
 */
function fi_module_validate_manifest(array $m, string $expectedSlug, string $stageModDir): array {
  $errors = [];
  $slug = trim((string)($m['slug'] ?? ''));
  if ($slug === '' || !preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $slug)) {
    $errors[] = 'فیلد slug در module.json نامعتبر است (فقط حروف کوچک انگلیسی، عدد، خط تیره و زیرخط، ۲ تا ۴۰ کاراکتر).';
  } elseif ($slug !== $expectedSlug) {
    $errors[] = "عدم تطابق slug در module.json ({$slug}) با نام پوشه ({$expectedSlug}).";
  }

  if (in_array($slug, fi_module_reserved_slugs(), true)) {
    $errors[] = "نام ماژول '{$slug}' رزرو شده یا جزو ماژول‌های پیش‌فرض هسته است و قابل نصب/بازنویسی از طریق ZIP نیست.";
  }

  $apiVer = (string)($m['api_version'] ?? ($m['fastilie_api'] ?? ''));
  if ($apiVer !== FASTILIE_MODULE_API_VERSION) {
    $errors[] = 'نسخه قرارداد ماژول (api_version) باید دقیقاً "' . FASTILIE_MODULE_API_VERSION . '" باشد.';
  }

  $tier = (string)($m['tier'] ?? 'optional');
  if ($tier !== 'optional') {
    $errors[] = 'ماژول‌های قابل نصب از ZIP فقط می‌توانند tier: "optional" داشته باشند.';
  }

  $name = trim((string)($m['name'] ?? ''));
  if ($name === '') {
    $errors[] = 'فیلد name در module.json الزامی است.';
  }

  // Validate declared relative file entrypoints
  foreach (['bootstrap', 'admin', 'api'] as $field) {
    if (!isset($m[$field]) || $m[$field] === '' || $m[$field] === null) continue;
    $rel = (string)$m[$field];
    if (str_contains($rel, '..') || str_contains($rel, '\\') || str_starts_with($rel, '/') || str_contains($rel, "\0")) {
      $errors[] = "مسیر {$field} در module.json نامعتبر است.";
      continue;
    }
    if (fi_module_safe_file($stageModDir, $rel) === null) {
      $errors[] = "فایل معرفی‌شده در {$field} ({$rel}) داخل بسته یافت نشد یا خارج از پوشه ماژول است.";
    }
  }

  // Must provide at least bootstrap OR admin+api
  $hasBoot = !empty($m['bootstrap']) && fi_module_safe_file($stageModDir, (string)$m['bootstrap']) !== null;
  $hasAdminApi = fi_module_safe_file($stageModDir, (string)($m['admin'] ?? 'admin.php')) !== null
    && fi_module_safe_file($stageModDir, (string)($m['api'] ?? 'api.php')) !== null;
  if (!$hasBoot && !$hasAdminApi) {
    $errors[] = 'ماژول باید حداقل bootstrap.php یا هر دو فایل admin.php و api.php را داشته باشد.';
  }

  // Validate admin_menu.href if declared
  if (isset($m['admin_menu'])) {
    if (!is_array($m['admin_menu'])) {
      $errors[] = 'فیلد admin_menu در module.json باید آبجکت باشد.';
    } else {
      $href = trim((string)($m['admin_menu']['href'] ?? ''));
      if ($href !== '' && (str_contains($href, '..') || str_contains($href, '\\') || !preg_match('#^/(modules/' . preg_quote($slug, '#') . '/|admin/)[a-zA-Z0-9._/\-?=&%]*$#', $href))) {
        $errors[] = 'مسیر admin_menu.href در module.json فقط می‌تواند مسیر داخلی همان ماژول (/modules/' . $slug . '/...) باشد.';
      }
    }
  }

  // Validate permissions: never allow escalating core reserved permissions
  if (isset($m['permissions']) && is_array($m['permissions'])) {
    $reservedPerms = array_flip(fi_module_reserved_permissions());
    foreach ($m['permissions'] as $entry) {
      if (!is_array($entry)) continue;
      $pKey = trim((string)($entry['key'] ?? ''));
      if ($pKey === '' || isset($reservedPerms[$pKey])) {
        $errors[] = "ماژول مجاز به تعریف یا تغییر مجوز هسته ('{$pKey}') نیست.";
      }
    }
  }

  return $errors;
}

/**
 * Validate, statically scan, and atomically install a Fastilie module ZIP into modules/<slug>/.
 */
function fi_module_install_zip(string $zipPath, string $root = FASTILIE_ROOT, bool $allowOverwrite = false): array {
  if (!class_exists(ZipArchive::class)) {
    return ['ok' => false, 'error' => 'zip_missing', 'message' => 'افزونه PHP ZipArchive روی سرور فعال نیست.'];
  }
  if (!is_file($zipPath) || !is_readable($zipPath)) {
    return ['ok' => false, 'error' => 'zip_not_found', 'message' => 'فایل ZIP آپلودشده قابل خواندن نیست.'];
  }
  $zipSize = is_file($zipPath) ? (int)(filesize($zipPath) ?: 0) : 0;
  if ($zipSize <= 0 || $zipSize > FASTILIE_MOD_ZIP_MAX_BYTES) {
    return ['ok' => false, 'error' => 'zip_size_limit', 'message' => 'حجم فایل ZIP باید بین ۱ بایت تا ۵ مگابایت باشد.'];
  }

  $zip = new ZipArchive();
  if ($zip->open($zipPath) !== true) {
    return ['ok' => false, 'error' => 'zip_corrupt', 'message' => 'فایل ارسال‌شده یک آرشیو ZIP معتبر نیست.'];
  }

  $numFiles = (int)$zip->numFiles;
  if ($numFiles <= 0 || $numFiles > FASTILIE_MOD_ZIP_MAX_FILES) {
    $zip->close();
    return ['ok' => false, 'error' => 'zip_file_limit', 'message' => 'تعداد فایل‌های داخل ZIP نامعتبر است (حداکثر ۲۰۰ فایل مجاز است).'];
  }

  $allowedExt = array_flip(fi_module_allowed_extensions());
  $entries = [];
  $topDirs = [];
  $hasRootManifest = false;
  $totalUnpacked = 0;

  for ($i = 0; $i < $numFiles; $i++) {
    $rawName = (string)$zip->getNameIndex($i);
    $stat = $zip->statIndex($i);
    if ($rawName === '' || !is_array($stat)) continue;

    // Normalize slashes and block Zip Slip / traversal / drive letters / null bytes
    if (str_contains($rawName, "\0") || str_contains($rawName, '\\') || preg_match('#^[a-zA-Z]:#', $rawName) || str_starts_with($rawName, '/')) {
      $zip->close();
      return ['ok' => false, 'error' => 'zip_slip', 'message' => 'بسته ZIP حاوی مسیر ناامن (Zip Slip) است و مسدود شد.'];
    }
    $norm = trim($rawName, '/');
    if ($norm === '') continue;

    // Ignore macOS metadata entries
    if (str_starts_with($norm, '__MACOSX/') || $norm === '__MACOSX' || str_ends_with($norm, '/.DS_Store') || $norm === '.DS_Store') {
      continue;
    }

    $parts = explode('/', $norm);
    foreach ($parts as $seg) {
      if ($seg === '..' || $seg === '.' || $seg === '') {
        $zip->close();
        return ['ok' => false, 'error' => 'zip_slip', 'message' => 'بسته ZIP حاوی پیمایش مسیر (..) است و مسدود شد.'];
      }
    }

    // Block Unix symlinks inside ZIP
    $opsys = 0;
    $extAttr = 0;
    if ($zip->getExternalAttributesIndex($i, $opsys, $extAttr) && $opsys === ZipArchive::OPSYS_UNIX) {
      $mode = ($extAttr >> 16) & 0170000;
      if ($mode === 0120000) {
        $zip->close();
        return ['ok' => false, 'error' => 'zip_symlink', 'message' => 'وجود پیوند نمادین (Symlink) داخل بسته ماژول مجاز نیست.'];
      }
    }

    $isDir = str_ends_with($rawName, '/');
    if ($isDir) {
      $topDirs[$parts[0]] = true;
      continue;
    }

    $base = end($parts);
    // Block hidden server config files (.htaccess, .user.ini, .env, etc.)
    if (str_starts_with($base, '.')) {
      $zip->close();
      return ['ok' => false, 'error' => 'hidden_file', 'message' => "فایل مخفی یا پیکربندی سرور ({$base}) داخل بسته ماژول مجاز نیست."];
    }

    $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
    if ($ext === '' || !isset($allowedExt[$ext])) {
      $zip->close();
      return ['ok' => false, 'error' => 'disallowed_ext', 'message' => "پسوند فایل '{$base}' در بسته ماژول مجاز نیست."];
    }

    $unpackedSize = max(0, (int)($stat['size'] ?? 0));
    $totalUnpacked += $unpackedSize;
    if ($totalUnpacked > FASTILIE_MOD_ZIP_MAX_UNPACKED) {
      $zip->close();
      return ['ok' => false, 'error' => 'zip_bomb', 'message' => 'حجم بازشده بسته از سقف مجاز (۱۵ مگابایت) بیشتر است.'];
    }

    if ($norm === 'module.json') {
      $hasRootManifest = true;
    } else {
      $topDirs[$parts[0]] = true;
    }
    $entries[] = ['index' => $i, 'norm' => $norm, 'ext' => $ext];
  }

  if (!$entries) {
    $zip->close();
    return ['ok' => false, 'error' => 'empty_zip', 'message' => 'بسته ZIP هیچ فایل معتبری ندارد.'];
  }

  // Determine strip prefix and expected slug
  $stripPrefix = '';
  $expectedSlug = '';
  if ($hasRootManifest) {
    $rawManifest = (string)$zip->getFromName('module.json');
    $parsed = json_decode($rawManifest, true);
    if (!is_array($parsed) || empty($parsed['slug'])) {
      $zip->close();
      return ['ok' => false, 'error' => 'invalid_manifest', 'message' => 'فایل module.json در ریشه بسته نامعتبر است یا slug ندارد.'];
    }
    $expectedSlug = trim((string)$parsed['slug']);
  } else {
    $topKeys = array_keys($topDirs);
    if (count($topKeys) !== 1) {
      $zip->close();
      return ['ok' => false, 'error' => 'invalid_structure', 'message' => 'بسته ZIP باید یا یک پوشه واحد به نام slug ماژول داشته باشد یا module.json مستقیم در ریشه باشد.'];
    }
    $expectedSlug = $topKeys[0];
    $stripPrefix = $expectedSlug . '/';
  }

  if (!preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $expectedSlug)) {
    $zip->close();
    return ['ok' => false, 'error' => 'invalid_slug', 'message' => "نام پوشه/شناسه ماژول ('{$expectedSlug}') مطابق قرارداد نیست."];
  }
  if (in_array($expectedSlug, fi_module_reserved_slugs(), true)) {
    $zip->close();
    return ['ok' => false, 'error' => 'reserved_slug', 'message' => "امکان نصب یا بازنویسی ماژول پیش‌فرض/رزروشده '{$expectedSlug}' وجود ندارد."];
  }

  // Extract into isolated staging directory inside storage/tmp/
  $rootPath = rtrim($root, '/');
  $tmpBase = $rootPath . '/storage/tmp';
  if (!is_dir($tmpBase) && !@mkdir($tmpBase, 0755, true)) {
    $zip->close();
    return ['ok' => false, 'error' => 'stage_mkdir_failed', 'message' => 'ساخت پوشه موقت برای بررسی امنیتی ماژول ممکن نشد.'];
  }
  $stageDir = $tmpBase . '/mod-stage-' . bin2hex(random_bytes(8));
  if (!@mkdir($stageDir, 0755, true)) {
    $zip->close();
    return ['ok' => false, 'error' => 'stage_mkdir_failed', 'message' => 'ایجاد فضای قرنطینه موقت ناموفق بود.'];
  }

  $cleanupStage = static function () use ($stageDir, $tmpBase): void {
    if (is_dir($stageDir)) fi_module_rrmdir_safe($stageDir, $tmpBase);
  };

  $phpFiles = [];
  foreach ($entries as $ent) {
    $rel = $stripPrefix !== ''
      ? (str_starts_with($ent['norm'], $stripPrefix) ? substr($ent['norm'], strlen($stripPrefix)) : '')
      : $ent['norm'];
    if ($rel === '') continue;

    $dest = $stageDir . '/' . $rel;
    $destDir = dirname($dest);
    if (!is_dir($destDir) && !@mkdir($destDir, 0755, true)) {
      $zip->close();
      $cleanupStage();
      return ['ok' => false, 'error' => 'extract_failed', 'message' => 'استخراج ساختار پوشه‌های ماژول ناموفق بود.'];
    }
    $content = $zip->getFromIndex($ent['index']);
    if ($content === false || @file_put_contents($dest, $content) === false) {
      $zip->close();
      $cleanupStage();
      return ['ok' => false, 'error' => 'extract_failed', 'message' => "استخراج فایل {$rel} ناموفق بود."];
    }
    if ($ent['ext'] === 'php') {
      $phpFiles[$rel] = $content;
    }
  }
  $zip->close();

  // Validate manifest in staging
  $manifestPath = $stageDir . '/module.json';
  if (!is_file($manifestPath)) {
    $cleanupStage();
    return ['ok' => false, 'error' => 'missing_manifest', 'message' => 'فایل الزامی module.json داخل بسته ماژول پیدا نشد.'];
  }
  $manifest = is_readable($manifestPath) ? json_decode((string)file_get_contents($manifestPath), true) : null;
  if (!is_array($manifest)) {
    $cleanupStage();
    return ['ok' => false, 'error' => 'invalid_manifest_json', 'message' => 'فایل module.json ساختار JSON معتبری ندارد.'];
  }

  $manifestErrors = fi_module_validate_manifest($manifest, $expectedSlug, $stageDir);
  if ($manifestErrors) {
    $cleanupStage();
    return [
      'ok' => false,
      'error' => 'manifest_validation_failed',
      'message' => $manifestErrors[0],
      'violations' => $manifestErrors,
    ];
  }

  // Static security & syntax scan on every extracted PHP file
  $scanViolations = [];
  foreach ($phpFiles as $rel => $code) {
    $v = fi_module_scan_php_source($code, $rel, $manifest);
    if ($v) $scanViolations = array_merge($scanViolations, $v);
  }
  if ($scanViolations) {
    $cleanupStage();
    return [
      'ok' => false,
      'error' => 'security_scan_failed',
      'message' => 'بسته ماژول در اسکن امنیتی رد شد: ' . $scanViolations[0],
      'violations' => $scanViolations,
    ];
  }

  // Atomic swap under lock
  $modRoot = fi_modules_root_dir($rootPath);
  if (!is_dir($modRoot) && !@mkdir($modRoot, 0755, true)) {
    $cleanupStage();
    return ['ok' => false, 'error' => 'modules_dir_missing', 'message' => 'پوشه modules روی سرور قابل دسترسی نیست.'];
  }

  $installOp = static function () use ($modRoot, $expectedSlug, $stageDir, $tmpBase, $allowOverwrite, $rootPath, $manifest, $cleanupStage): array {
    $targetDir = $modRoot . '/' . $expectedSlug;
    $backupDir = null;
    if (is_dir($targetDir)) {
      if (!$allowOverwrite) {
        $cleanupStage();
        return ['ok' => false, 'error' => 'module_exists', 'message' => "ماژول '{$expectedSlug}' از قبل نصب است. برای به‌روزرسانی، تیک «جایگزینی نسخه قبلی» را بزنید."];
      }
      // Double-check existing target is not a default module
      $existingManifest = is_file($targetDir . '/module.json')
        ? (is_readable($targetDir . '/module.json') ? json_decode((string)file_get_contents($targetDir . '/module.json'), true) : null)
        : null;
      if (is_array($existingManifest) && (($existingManifest['tier'] ?? 'optional') === 'default')) {
        $cleanupStage();
        return ['ok' => false, 'error' => 'default_protected', 'message' => 'بازنویسی ماژول‌های پیش‌فرض هسته مجاز نیست.'];
      }
      $backupDir = $tmpBase . '/mod-bak-' . $expectedSlug . '-' . bin2hex(random_bytes(4));
      if (!@rename($targetDir, $backupDir)) {
        $cleanupStage();
        return ['ok' => false, 'error' => 'swap_failed', 'message' => 'امکان پشتیبان‌گیری موقت از نسخه قبلی ماژول نبود.'];
      }
    }

    if (!@rename($stageDir, $targetDir)) {
      if ($backupDir !== null && is_dir($backupDir)) {
        @rename($backupDir, $targetDir);
      }
      $cleanupStage();
      return ['ok' => false, 'error' => 'install_move_failed', 'message' => 'انتقال ماژول به پوشه modules ناموفق بود.'];
    }

    if ($backupDir !== null && is_dir($backupDir)) {
      fi_module_rrmdir_safe($backupDir, $tmpBase);
    }

    fi_module_invalidate_opcache($targetDir);
    fi_modules_discover($rootPath, true);
    if (function_exists('fi_audit_log')) {
      fi_audit_log('module_installed', $expectedSlug, [
        'version' => (string)($manifest['version'] ?? '1.0.0'),
        'overwrite' => $allowOverwrite,
      ], $rootPath);
    }

    return [
      'ok' => true,
      'slug' => $expectedSlug,
      'name' => (string)($manifest['name'] ?? $expectedSlug),
      'version' => (string)($manifest['version'] ?? '1.0.0'),
      'message' => "ماژول «" . (string)($manifest['name'] ?? $expectedSlug) . "» پس از عبور از اسکن امنیتی با موفقیت نصب شد.",
      'modules_catalog' => fi_modules_catalog($rootPath),
    ];
  };

  if (function_exists('fi_with_lock')) {
    return fi_with_lock('modules', $installOp, $rootPath);
  }
  return $installOp();
}

/**
 * Safely delete an optional module folder (modules/<slug>/) while preserving storage/modules/<slug>/.
 */
function fi_module_delete(string $slug, string $root = FASTILIE_ROOT): array {
  $slug = trim($slug);
  if (!preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $slug)) {
    return ['ok' => false, 'error' => 'invalid_slug', 'message' => 'شناسه ماژول نامعتبر است.'];
  }
  if (in_array($slug, fi_module_reserved_slugs(), true)) {
    return ['ok' => false, 'error' => 'default_protected', 'message' => 'حذف ماژول‌های پیش‌فرض هسته مجاز نیست.'];
  }

  $rootPath = rtrim($root, '/');
  $modRoot = fi_modules_root_dir($rootPath);
  $targetDir = $modRoot . '/' . $slug;
  if (!is_dir($targetDir) || is_link($targetDir)) {
    return ['ok' => false, 'error' => 'module_not_found', 'message' => 'ماژول مورد نظر پیدا نشد.'];
  }

  // Block deleting shop when ecommerce profile is active
  if ($slug === 'shop' && function_exists('fi_profile_read')) {
    $prof = fi_profile_read($rootPath);
    if (($prof['profile'] ?? 'corporate') === 'ecommerce') {
      return ['ok' => false, 'error' => 'shop_active_in_ecommerce', 'message' => 'تا زمانی که پروفایل سایت روی «فروشگاهی» است، امکان حذف ماژول فروشگاه وجود ندارد.'];
    }
  }

  $manifestPath = $targetDir . '/module.json';
  $manifest = (is_file($manifestPath) && is_readable($manifestPath)) ? json_decode((string)file_get_contents($manifestPath), true) : null;
  if (is_array($manifest) && (($manifest['tier'] ?? 'optional') === 'default')) {
    return ['ok' => false, 'error' => 'default_protected', 'message' => 'حذف ماژول‌های پیش‌فرض هسته مجاز نیست.'];
  }

  $deleteOp = static function () use ($slug, $targetDir, $modRoot, $rootPath, $manifest): array {
    fi_module_invalidate_opcache($targetDir);
    if (!fi_module_rrmdir_safe($targetDir, $modRoot)) {
      return ['ok' => false, 'error' => 'delete_failed', 'message' => 'حذف پوشه ماژول روی سرور ناموفق بود.'];
    }

    // Remove disabled/enabled flag from site-profile.json if present (non-fatal)
    if (function_exists('fi_profile_read') && function_exists('fi_profile_path')) {
      $profPath = fi_profile_path($rootPath);
      if (is_file($profPath)) {
        $prof = fi_profile_read($rootPath);
        if (isset($prof['modules'][$slug])) {
          unset($prof['modules'][$slug]);
          @file_put_contents($profPath, json_encode($prof, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        }
      }
    }

    fi_modules_discover($rootPath, true);
    if (function_exists('fi_audit_log')) {
      fi_audit_log('module_deleted', $slug, ['name' => (string)($manifest['name'] ?? $slug)], $rootPath);
    }

    return [
      'ok' => true,
      'slug' => $slug,
      'message' => "ماژول «" . (string)($manifest['name'] ?? $slug) . "» حذف شد. داده‌های ذخیره‌شده در storage/modules/{$slug} برای ایمنی حفظ شده‌اند.",
      'modules_catalog' => fi_modules_catalog($rootPath),
    ];
  };

  if (function_exists('fi_with_lock')) {
    return fi_with_lock('modules', $deleteOp, $rootPath);
  }
  return $deleteOp();
}
