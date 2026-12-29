<?php
declare(strict_types=1);

/**
 * Fastilie Health Check, Jalali Calendar & XSS-Safe Markdown Helpers.
 * Extracted from core.php to keep core bootstrap focused and maintainable.
 */

function fi_detect_htaccess_php_override(string $root = FASTILIE_ROOT, int $maxParentLevels = 3): array {
  $hits = [];
  $targets = [];
  $cleanRoot = rtrim($root, '/\\');
  if ($cleanRoot !== '') {
    $targets[] = ['path' => $cleanRoot . '/admin/.htaccess', 'label' => 'admin/.htaccess'];
  }
  $dir = $cleanRoot;
  for ($lvl = 0; $lvl <= $maxParentLevels; $lvl++) {
    if ($dir === '' || $dir === '/' || $dir === '.') break;
    $targets[] = [
      'path' => $dir . '/.htaccess',
      'label' => $lvl === 0 ? '.htaccess ریشه سایت' : str_repeat('../', $lvl) . '.htaccess',
    ];
    $parent = dirname($dir);
    if ($parent === $dir) break;
    $dir = $parent;
  }
  foreach ($targets as $t) {
    $ht = $t['path'];
    if (@is_file($ht) && @is_readable($ht)) {
      $lines = @file($ht, FILE_IGNORE_NEW_LINES);
      if (is_array($lines)) {
        foreach ($lines as $idx => $line) {
          $trim = ltrim((string)$line);
          if ($trim === '' || str_starts_with($trim, '#')) continue;
          if (preg_match('/^(AddHandler|SetHandler|AddType|Action)\s+.*(php|lsphp|ea-php|alt-php)/i', $trim)) {
            $hits[] = [
              'file' => $t['label'],
              'line' => $idx + 1,
              'directive' => mb_substr($trim, 0, 140),
            ];
          }
        }
      }
    }
  }
  return $hits;
}

function fi_health_check(string $root = FASTILIE_ROOT): array {
  $root = rtrim($root, '/');
  $checks = [];
  $add = static function (string $id, string $title, string $status, string $detail) use (&$checks): void {
    $checks[] = ['id' => $id, 'title' => $title, 'status' => $status, 'detail' => $detail];
  };

  $phpOk = version_compare(PHP_VERSION, '8.2.0', '>=');
  $sapi = PHP_SAPI;
  $iniPath = function_exists('php_ini_loaded_file') ? (string)(php_ini_loaded_file() ?: '') : '';
  $hostName = (string)($_SERVER['HTTP_HOST'] ?? '');
  $phpMeta = ' (SAPI: ' . $sapi . ($iniPath !== '' ? ' | ini: ' . $iniPath : '') . ($hostName !== '' ? ' | میزبان: ' . $hostName : '') . ')';
  $htOverrides = fi_detect_htaccess_php_override($root);
  if ($phpOk) {
    $phpDetail = 'نسخه فعلی: PHP ' . PHP_VERSION . ' (سازگار با Fastilie)' . $phpMeta;
  } else {
    $phpDetail = 'نسخه فعلی در حال اجرا: PHP ' . PHP_VERSION . $phpMeta . ' — حداقل PHP 8.2 لازم است.';
    if ($htOverrides) {
      $first = $htOverrides[0];
      $phpDetail .= ' تداخل احتمالی در ' . $first['file'] . ' (خط ' . $first['line'] . '): «' . $first['directive'] . '» ممکن است نسخه PHP انتخاب‌شده در هاست را خنثی کرده باشد.';
    } else {
      $phpDetail .= ' اگر در دایرکت‌ادمین یا سی‌پنل نسخه را به ۸.۲+ تغییر داده‌اید، مطمئن شوید تغییر روی همین ساب‌دامین اعمال شده، فایل .htaccess پوشه والد دستور AddHandler قدیمی ندارد و ۱ دقیقه برای ری‌لود PHP-FPM/LiteSpeed صبر کرده و «بررسی مجدد» را بزنید.';
    }
  }
  $add(
    'php_version',
    'نسخه PHP سرور',
    $phpOk ? 'ok' : 'err',
    $phpDetail
  );

  $reqExts = ['dom', 'mbstring', 'json', 'fileinfo'];
  $missingReq = array_values(array_filter($reqExts, static fn($e) => !extension_loaded($e)));
  $zipOk = class_exists(ZipArchive::class);
  if ($missingReq) {
    $add('php_exts', 'افزونه‌های ضروری PHP', 'err', 'افزونه‌های غیرفعال: ' . implode(', ', $missingReq) . ' (از بخش Select PHP Version هاست فعال کنید).');
  } elseif (!$zipOk) {
    $add('php_exts', 'افزونه‌های ضروری PHP', 'warn', 'افزونه‌های اصلی فعال‌اند، اما ZipArchive غیرفعال است (آپلود سایت با ZIP نیاز به افزونه zip دارد).');
  } else {
    $add('php_exts', 'افزونه‌های ضروری PHP', 'ok', 'تمام افزونه‌های dom، mbstring، json، fileinfo و zip فعال هستند.');
  }

  $storageDir = $root . '/storage';
  $storageWritable = is_dir($storageDir) && is_writable($storageDir);
  $add(
    'storage_writable',
    'دسترسی نوشتن پوشه storage/',
    $storageWritable ? 'ok' : 'err',
    $storageWritable ? 'پوشه storage قابل نوشتن است.' : 'پوشه storage وجود ندارد یا دسترسی نوشتن (0750/0755) ندارد.'
  );

  $rootHt = is_file($root . '/.htaccess');
  $storageHt = is_file($storageDir . '/.htaccess');
  $testsHt = !is_dir($root . '/tests') || is_file($root . '/tests/.htaccess');
  if ($rootHt && $storageHt && $testsHt) {
    $add('htaccess_guard', 'محافظت فایل‌های .htaccess', 'ok', 'فایل‌های امنیتی .htaccess در ریشه و storage/ (و tests/) برقرار هستند.');
  } else {
    $missing = [];
    if (!$rootHt) $missing[] = '.htaccess ریشه';
    if (!$storageHt) $missing[] = 'storage/.htaccess';
    if (!$testsHt) $missing[] = 'tests/.htaccess';
    $add('htaccess_guard', 'محافظت فایل‌های .htaccess', 'warn', 'موارد زیر یافت نشدند: ' . implode('، ', $missing));
  }

  $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
  $add(
    'https',
    'اتصال امن HTTPS (SSL)',
    $isHttps ? 'ok' : 'warn',
    $isHttps ? 'سایت روی HTTPS اجرا می‌شود و کوکی‌ها امن هستند.' : 'درخواست فعلی روی HTTP است؛ روی هاست واقعی حتماً SSL (HTTPS) را فعال کنید.'
  );

  $adminFile = $storageDir . '/admin.json';
  $tokenFile = $storageDir . '/setup-token.txt';
  $hasAdmin = is_file($adminFile);
  $hasToken = is_file($tokenFile);
  if ($hasAdmin && !$hasToken) {
    $add('setup_locked', 'قفل شدن صفحه راه‌اندازی اول‌بار', 'ok', 'حساب مدیر ساخته شده و فایل setup-token.txt پاک شده است.');
  } elseif ($hasAdmin && $hasToken) {
    $add('setup_locked', 'قفل شدن صفحه راه‌اندازی اول‌بار', 'warn', 'فایل storage/setup-token.txt هنوز باقی مانده؛ آن را حذف کنید.');
  } else {
    $add('setup_locked', 'قفل شدن صفحه راه‌اندازی اول‌بار', 'warn', 'راه‌اندازی اولیه هنوز تکمیل نشده است.');
  }

  if (!function_exists('fi_module_enabled') || fi_module_enabled('users', $root)) {
    $uCore = (function_exists('fi_modules_root_dir') ? fi_modules_root_dir($root) : ($root . '/modules')) . '/users/users-core.php';
    if (!function_exists('fi_users_settings_read') && is_file($uCore)) {
      require_once $uCore;
    }
    if (function_exists('fi_users_settings_read') && function_exists('fi_users_recovery_channels')) {
      $ch = fi_users_recovery_channels(fi_users_settings_read($root));
      $add(
        'users_recovery',
        'کانال بازیابی رمز عبور کاربران',
        !empty($ch['any']) ? 'ok' : 'warn',
        !empty($ch['any'])
          ? 'حداقل یک کانال بازیابی خودکار (ایمیل یا پیامک) فعال است.'
          : 'هیچ کانال ایمیل یا پیامکی تنظیم نشده؛ بازیابی رمز فقط به‌صورت دستی از پنل کاربران ممکن است.'
      );
    }
  }

  $hasSitemap = is_file($root . '/sitemap.xml');
  $hasRobots = is_file($root . '/robots.txt');
  $add(
    'seo_files',
    'فایل‌های sitemap.xml و robots.txt',
    ($hasSitemap && $hasRobots) ? 'ok' : 'warn',
    ($hasSitemap && $hasRobots)
      ? 'هر دو فایل sitemap.xml و robots.txt تولید شده‌اند.'
      : 'از بخش سئو و نقشه سایت دکمه تولید sitemap.xml و robots.txt را بزنید.'
  );

  if (function_exists('fi_db_driver') && function_exists('fi_db_available_drivers')) {
    $drv = fi_db_driver($root);
    $av = fi_db_available_drivers();
    $add(
      'db_status',
      'موتور دیتابیس و PDO',
      'ok',
      'درایور فعال: ' . strtoupper($drv) . ' (pdo_sqlite: ' . (!empty($av['sqlite']) ? 'فعال' : 'غیرفعال') . ' · pdo_mysql: ' . (!empty($av['mysql']) ? 'فعال' : 'غیرفعال') . ')'
    );
  }

  $summary = ['ok' => 0, 'warn' => 0, 'err' => 0];
  foreach ($checks as $c) {
    $st = $c['status'];
    if (isset($summary[$st])) {
      $summary[$st]++;
    }
  }
  return ['ok' => $summary['err'] === 0, 'summary' => $summary, 'checks' => $checks];
}

/** Convert Gregorian date (Y, M, D) to Iranian Jalali (Shamsi) calendar [jy, jm, jd]. */
function fi_gregorian_to_jalali(int $gy, int $gm, int $gd): array {
  $g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
  $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
  $days = 355666 + (365 * $gy) + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100) + intdiv($gy2 + 399, 400) + $gd + $g_d_m[$gm - 1];
  $jy = -1595 + (33 * intdiv($days, 12053));
  $days %= 12053;
  $jy += 4 * intdiv($days, 1461);
  $days %= 1461;
  if ($days > 365) {
    $jy += intdiv($days - 1, 365);
    $days = ($days - 1) % 365;
  }
  if ($days < 186) {
    $jm = 1 + intdiv($days, 31);
    $jd = 1 + ($days % 31);
  } else {
    $jm = 7 + intdiv($days - 186, 30);
    $jd = 1 + (($days - 186) % 30);
  }
  return [$jy, $jm, $jd];
}

/** Format an ISO-8601 string or Unix timestamp into an Asia/Tehran Jalali string (e.g. 1405/09/29 — 03:32). */
function fi_jalali_datetime(string|int $tsOrIso): string {
  return fi_jalali_date($tsOrIso, true);
}

function fi_jalali_date(string|int $tsOrIso, bool $withTime = true): string {
  if (is_int($tsOrIso)) {
    $ts = $tsOrIso;
  } else {
    $s = trim($tsOrIso);
    if ($s === '') {
      return '';
    }
    $ts = strtotime($s);
    if ($ts === false) {
      return '';
    }
  }
  try {
    $dt = (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone('Asia/Tehran'));
  } catch (Throwable $e) {
    return '';
  }
  [$jy, $jm, $jd] = fi_gregorian_to_jalali((int)$dt->format('Y'), (int)$dt->format('n'), (int)$dt->format('j'));
  $date = sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
  return $withTime ? ($date . ' — ' . $dt->format('H:i')) : $date;
}

/**
 * Convert lightweight Markdown (produced by Fastilie RTL toolbar) into strictly XSS-safe HTML.
 * All raw HTML is escaped FIRST; only whitelisted Markdown constructs and safe URLs are rendered.
 */
function fi_render_safe_markdown(string $raw): string {
  $text = str_replace(["\r\n", "\r"], "\n", trim($raw));
  if ($text === '') {
    return '';
  }

  $safeUrl = static function (string $u): string {
    $u = html_entity_decode(trim($u), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    if ($u === '' || str_starts_with($u, '//') || preg_match('/[\x00-\x1F\x7F]/', $u)) {
      return '';
    }
    if (!preg_match('#^(https?://|/)#i', $u)) {
      return '';
    }
    return htmlspecialchars($u, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  };

  $inline = static function (string $line) use ($safeUrl): string {
    $esc = htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $esc = preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]+)\)/u', static function (array $m) use ($safeUrl): string {
      $u = $safeUrl($m[2]);
      if ($u === '') return $m[0];
      return '<img src="' . $u . '" alt="' . $m[1] . '" loading="lazy" style="max-width:100%;border-radius:10px;margin:8px 0">';
    }, $esc) ?? $esc;
    $esc = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/u', static function (array $m) use ($safeUrl): string {
      $u = $safeUrl($m[2]);
      if ($u === '') return $m[1];
      return '<a href="' . $u . '" rel="noopener noreferrer">' . $m[1] . '</a>';
    }, $esc) ?? $esc;
    $esc = preg_replace('/`([^`]+)`/u', '<code>$1</code>', $esc) ?? $esc;
    $esc = preg_replace('/\*\*([^*]+)\*\*/u', '<strong>$1</strong>', $esc) ?? $esc;
    $esc = preg_replace('/(?<![a-zA-Z0-9_])_([^_]+)_(?![a-zA-Z0-9_])/u', '<em>$1</em>', $esc) ?? $esc;
    return $esc;
  };

  $lines = explode("\n", $text);
  $html = [];
  $inList = false;
  $para = [];

  $flushPara = static function () use (&$para, &$html, $inline): void {
    if (!$para) return;
    $html[] = '<p>' . implode('<br>', array_map($inline, $para)) . '</p>';
    $para = [];
  };
  $closeList = static function () use (&$inList, &$html): void {
    if ($inList) {
      $html[] = '</ul>';
      $inList = false;
    }
  };

  foreach ($lines as $ln) {
    $tr = trim($ln);
    if ($tr === '') {
      $flushPara();
      $closeList();
      continue;
    }
    if (preg_match('/^###\s+(.+)$/u', $tr, $m)) {
      $flushPara();
      $closeList();
      $html[] = '<h3>' . $inline($m[1]) . '</h3>';
    } elseif (preg_match('/^##\s+(.+)$/u', $tr, $m)) {
      $flushPara();
      $closeList();
      $html[] = '<h2>' . $inline($m[1]) . '</h2>';
    } elseif (preg_match('/^>\s*(.+)$/u', $tr, $m)) {
      $flushPara();
      $closeList();
      $html[] = '<blockquote style="border-right:3px solid #5b3fd9;margin:10px 0;padding:6px 14px;background:#fafbfe;border-radius:6px">' . $inline($m[1]) . '</blockquote>';
    } elseif (preg_match('/^[-*]\s+(.+)$/u', $tr, $m)) {
      $flushPara();
      if (!$inList) {
        $html[] = '<ul>';
        $inList = true;
      }
      $html[] = '<li>' . $inline($m[1]) . '</li>';
    } else {
      $closeList();
      $para[] = $tr;
    }
  }
  $flushPara();
  $closeList();
  return implode("\n", $html);
}
