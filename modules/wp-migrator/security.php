<?php
declare(strict_types=1);

/**
 * Security utilities for Fastilie WordPress Importer:
 * - Safe ZIP extraction (Zip Slip, Zip Bomb, symlink & forbidden extension guards)
 * - SSRF-safe HTTP client (scheme, DNS IP, pinned resolve, manual redirect validation)
 * - Strict image verification (finfo + getimagesize + PHP-tag polyglot guard)
 * - HTML XSS sanitizer (DOM-based with regex fallback)
 */

const FI_WPM_MAX_ZIP_FILES = 5000;
const FI_WPM_MAX_FILE_BYTES = 20971520;   // 20 MB per file
const FI_WPM_MAX_TOTAL_BYTES = 262144000; // 250 MB total uncompressed
const FI_WPM_MAX_REDIRECTS = 3;
const FI_WPM_CONNECT_TIMEOUT = 5;
const FI_WPM_REQUEST_TIMEOUT = 20;

function fi_wpm_forbidden_exts(): array {
  return [
    'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phar', 'inc',
    'htaccess', 'htpasswd', 'sh', 'bash', 'zsh', 'exe', 'bat', 'cmd', 'com',
    'dll', 'msi', 'js', 'mjs', 'cjs', 'svg', 'svgz', 'cgi', 'pl', 'py', 'rb',
    'jsp', 'asp', 'aspx', 'shtml', 'vbs', 'ps1',
  ];
}

function fi_wpm_check_zip_entry_name(string $rawName): ?string {
  if ($rawName === '' || str_contains($rawName, "\0")) { return 'نام فایل نامعتبر یا حاوی بایت تهی در آرشیو ZIP.'; }
  $norm = str_replace('\\', '/', $rawName);
  if (str_starts_with($norm, '/') || preg_match('#^[a-zA-Z]:#', $norm)) {
    return 'مسیر مطلق در آرشیو ZIP مجاز نیست: ' . $rawName;
  }
  $segments = explode('/', rtrim($norm, '/'));
  foreach ($segments as $seg) {
    if ($seg === '..' || $seg === '.') { return 'مسیر غیرمجاز (Zip Slip) در آرشیو شناسایی شد: ' . $rawName; }
  }
  if (str_ends_with($norm, '/')) { return null; }
  $base = strtolower(basename($norm));
  if ($base === '.htaccess' || $base === '.htpasswd' || $base === '.user.ini') {
    return 'فایل پیکربندی سرور در آرشیو مجاز نیست: ' . $base;
  }
  $forbidden = fi_wpm_forbidden_exts();
  $parts = explode('.', $base);
  if (count($parts) >= 2) {
    $lastExt = end($parts);
    if ($lastExt === 'svg') {
      // Strictly sanitized by fi_wpm_sanitize_svg() before writing on import.
    } elseif (in_array($lastExt, $forbidden, true)) {
      return 'پسوند فایل غیرمجاز در آرشیو ZIP: .' . $lastExt;
    }
    foreach (array_slice($parts, 1) as $subExt) {
      if (in_array($subExt, ['php', 'phtml', 'phar', 'php5', 'php7', 'php8'], true)) {
        return 'پسوند دوگانه مشکوک در آرشیو ZIP: ' . $base;
      }
    }
  }
  return null;
}

function fi_wpm_extract_zip(string $zipPath, string $destDir): array {
  if (!class_exists('ZipArchive')) {
    return ['ok' => false, 'error' => 'zip_ext_missing', 'message' => 'افزونه ZipArchive در PHP فعال نیست.'];
  }
  $probe = is_file($zipPath) ? @fopen($zipPath, 'rb') : false;
  if ($probe === false) {
    return ['ok' => false, 'error' => 'zip_not_found', 'message' => 'فایل ZIP قابل خواندن نیست.'];
  }
  fclose($probe);
  $zip = new ZipArchive();
  if ($zip->open($zipPath) !== true) {
    return ['ok' => false, 'error' => 'zip_invalid', 'message' => 'فایل ZIP خراب است یا فرمت معتبری ندارد.'];
  }
  if ($zip->numFiles > FI_WPM_MAX_ZIP_FILES) {
    $zip->close();
    return ['ok' => false, 'error' => 'zip_too_many_files', 'message' => 'تعداد فایل‌های آرشیو از سقف مجاز (۵۰۰۰ فایل) بیشتر است.'];
  }
  if (!is_dir($destDir) && !@mkdir($destDir, 0750, true)) {
    $zip->close();
    return ['ok' => false, 'error' => 'mkdir_failed', 'message' => 'ساخت پوشه موقت استخراج ناموفق بود.'];
  }
  $destReal = realpath($destDir);
  if ($destReal === false) {
    $zip->close();
    return ['ok' => false, 'error' => 'dest_invalid', 'message' => 'مسیر مقصد استخراج نامعتبر است.'];
  }

  // Pass 1: validate every entry metadata before touching disk
  $declaredTotal = 0;
  for ($i = 0; $i < $zip->numFiles; $i++) {
    $stat = $zip->statIndex($i);
    if (!is_array($stat)) {
      $zip->close();
      return ['ok' => false, 'error' => 'zip_stat_failed', 'message' => 'خواندن مشخصات فایل در آرشیو ناموفق بود.'];
    }
    $name = (string)($stat['name'] ?? '');
    $err = fi_wpm_check_zip_entry_name($name);
    if ($err !== null) {
      $zip->close();
      return ['ok' => false, 'error' => 'zip_unsafe_entry', 'message' => $err];
    }
    $opsys = 0;
    $attr = 0;
    if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX) {
      $mode = ($attr >> 16) & 0170000;
      if ($mode === 0120000) {
        $zip->close();
        return ['ok' => false, 'error' => 'zip_symlink', 'message' => 'فایل پیوند نمادین (Symlink) در آرشیو مجاز نیست.'];
      }
    }
    $size = (int)($stat['size'] ?? 0);
    if ($size < 0 || $size > FI_WPM_MAX_FILE_BYTES) {
      $zip->close();
      return ['ok' => false, 'error' => 'zip_file_too_large', 'message' => 'حجم یکی از فایل‌های آرشیو از سقف ۲۰ مگابایت بیشتر است.'];
    }
    $declaredTotal += $size;
    if ($declaredTotal > FI_WPM_MAX_TOTAL_BYTES) {
      $zip->close();
      return ['ok' => false, 'error' => 'zip_bomb', 'message' => 'حجم کل فایل‌های استخراج‌شده از سقف ۲۵۰ مگابایت بیشتر است.'];
    }
  }

  // Pass 2: stream-extract with real byte counting & realpath confinement
  $actualTotal = 0;
  $extractedFiles = 0;
  for ($i = 0; $i < $zip->numFiles; $i++) {
    $stat = $zip->statIndex($i);
    $name = str_replace('\\', '/', (string)($stat['name'] ?? ''));
    if (str_ends_with($name, '/')) {
      $dirTarget = $destReal . '/' . rtrim($name, '/');
      if (!is_dir($dirTarget)) { @mkdir($dirTarget, 0750, true); }
      continue;
    }
    $targetPath = $destReal . '/' . $name;
    $parentDir = dirname($targetPath);
    if (!is_dir($parentDir) && !@mkdir($parentDir, 0750, true)) {
      $zip->close();
      return ['ok' => false, 'error' => 'mkdir_failed', 'message' => 'ایجاد زیرپوشه مقصد ناموفق بود.'];
    }
    $parentReal = realpath($parentDir);
    if ($parentReal === false || ($parentReal !== $destReal && !str_starts_with($parentReal . DIRECTORY_SEPARATOR, $destReal . DIRECTORY_SEPARATOR))) {
      $zip->close();
      return ['ok' => false, 'error' => 'zip_slip_blocked', 'message' => 'تلاش برای خروج از مسیر مجاز استخراج مسدود شد.'];
    }
    $stream = $zip->getStream($stat['name']);
    if ($stream === false) {
      $zip->close();
      return ['ok' => false, 'error' => 'zip_stream_failed', 'message' => 'خطا در استخراج فایل: ' . basename($name)];
    }
    $out = @fopen($targetPath, 'wb');
    if ($out === false) {
      fclose($stream);
      $zip->close();
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'خطا در نوشتن فایل استخراج‌شده.'];
    }
    $fileBytes = 0;
    while (!feof($stream)) {
      $chunk = fread($stream, 65536);
      if ($chunk === false) { break; }
      $len = strlen($chunk);
      $fileBytes += $len;
      $actualTotal += $len;
      if ($fileBytes > FI_WPM_MAX_FILE_BYTES || $actualTotal > FI_WPM_MAX_TOTAL_BYTES) {
        fclose($stream);
        fclose($out);
        @unlink($targetPath);
        $zip->close();
        return ['ok' => false, 'error' => 'zip_bomb_runtime', 'message' => 'حجم واقعی استخراج از سقف مجاز فراتر رفت و عملیات متوقف شد.'];
      }
      fwrite($out, $chunk);
    }
    fclose($stream);
    fclose($out);
    @chmod($targetPath, 0640);
    $extractedFiles++;
  }
  $zip->close();
  return ['ok' => true, 'files' => $extractedFiles, 'bytes' => $actualTotal, 'dir' => $destReal];
}

function fi_wpm_is_private_ip(string $ip): bool {
  $ip = trim($ip, '[]');
  if (!filter_var($ip, FILTER_VALIDATE_IP)) { return true; }
  // Check IPv4-mapped IPv6 (e.g. ::ffff:127.0.0.1)
  if (str_contains($ip, ':') && preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m)) { $ip = $m[1]; }
  if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
      return true;
    }
    $long = ip2long($ip);
    if ($long === false) { return true; }
    // 0.0.0.0/8, 127.0.0.0/8, 169.254.0.0/16, 100.64.0.0/10 (CGNAT)
    $blocked = [
      ['0.0.0.0', '255.0.0.0'],
      ['127.0.0.0', '255.0.0.0'],
      ['169.254.0.0', '255.255.0.0'],
      ['100.64.0.0', '255.192.0.0'],
    ];
    foreach ($blocked as [$net, $mask]) {
      if (($long & ip2long($mask)) === (ip2long($net) & ip2long($mask))) { return true; }
    }
    return false;
  }
  // IPv6 checks: ::1, fc00::/7, fe80::/10, ::/128
  if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
    return true;
  }
  $bin = @inet_pton($ip);
  if ($bin === false || strlen($bin) !== 16) { return true; }
  $firstByte = ord($bin[0]);
  $secondByte = ord($bin[1]);
  if (($firstByte & 0xfe) === 0xfc) { // fc00::/7
    return true;
  }
  if ($firstByte === 0xfe && ($secondByte & 0xc0) === 0x80) { // fe80::/10
    return true;
  }
  if ($ip === '::1' || $ip === '::') { return true; }
  return false;
}

function fi_wpm_validate_url(string $url): array {
  $url = trim($url);
  if ($url === '' || str_contains($url, "\0") || preg_match('/[\r\n]/', $url)) {
    return ['ok' => false, 'error' => 'invalid_url', 'message' => 'آدرس URL نامعتبر است.'];
  }
  $parts = @parse_url($url);
  if (!is_array($parts)) {
    return ['ok' => false, 'error' => 'invalid_url', 'message' => 'ساختار آدرس URL نامعتبر است.'];
  }
  $scheme = strtolower((string)($parts['scheme'] ?? ''));
  if ($scheme !== 'http' && $scheme !== 'https') {
    return ['ok' => false, 'error' => 'ssrf_scheme', 'message' => 'فقط پروتکل‌های http و https مجاز هستند.'];
  }
  if (isset($parts['user']) || isset($parts['pass'])) {
    return ['ok' => false, 'error' => 'ssrf_auth_in_url', 'message' => 'قرار دادن نام کاربری یا رمز عبور در آدرس مجاز نیست.'];
  }
  $host = strtolower(trim((string)($parts['host'] ?? ''), '.'));
  if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal') || str_ends_with($host, '.localhost')) {
    return ['ok' => false, 'error' => 'ssrf_host', 'message' => 'اتصال به آدرس‌های محلی یا داخلی مجاز نیست.'];
  }
  $port = (int)($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
  if ($port < 1 || $port > 65535) {
    return ['ok' => false, 'error' => 'invalid_port', 'message' => 'شماره پورت نامعتبر است.'];
  }

  $cleanHost = trim($host, '[]');
  $ips = [];
  if (filter_var($cleanHost, FILTER_VALIDATE_IP)) {
    $ips[] = $cleanHost;
  } else {
    $records = @dns_get_record($cleanHost, DNS_A | DNS_AAAA);
    if (is_array($records)) {
      foreach ($records as $rec) {
        if (!empty($rec['ip'])) {
          $ips[] = (string)$rec['ip'];
        } elseif (!empty($rec['ipv6'])) { $ips[] = (string)$rec['ipv6']; }
      }
    }
    if (!$ips) {
      $v4 = @gethostbynamel($cleanHost);
      if (is_array($v4)) { $ips = $v4; }
    }
  }
  if (!$ips) {
    return ['ok' => false, 'error' => 'dns_failed', 'message' => 'امکان تفکیک DNS برای دامنه مقصد وجود ندارد.'];
  }
  foreach ($ips as $ip) {
    if (fi_wpm_is_private_ip($ip)) {
      return ['ok' => false, 'error' => 'ssrf_private_ip', 'message' => 'اتصال به آدرس IP خصوصی، محلی یا رزروشده مسدود شد.'];
    }
  }
  return ['ok' => true, 'url' => $url, 'scheme' => $scheme, 'host' => $cleanHost, 'port' => $port, 'ip' => $ips[0]];
}

function fi_wpm_resolve_redirect_url(string $loc, array $baseCheck, string $currentUrl): string {
  $loc = trim($loc);
  if (str_starts_with($loc, '//')) { return $baseCheck['scheme'] . ':' . $loc; }
  $portPart = ($baseCheck['port'] !== 80 && $baseCheck['port'] !== 443) ? (':' . $baseCheck['port']) : '';
  $origin = $baseCheck['scheme'] . '://' . $baseCheck['host'] . $portPart;
  if (str_starts_with($loc, '/')) { return $origin . $loc; }
  if (preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $loc)) { return $loc; }
  $curPath = (string)(parse_url($currentUrl, PHP_URL_PATH) ?: '/');
  $dir = str_ends_with($curPath, '/') ? $curPath : (dirname($curPath) . '/');
  $dir = '/' . ltrim(str_replace('\\', '/', $dir), '/');
  return $origin . $dir . $loc;
}

function fi_wpm_http_get(string $url, array $headers = [], ?string $saveToFile = null, int $maxBytes = FI_WPM_MAX_FILE_BYTES): array {
  if (!function_exists('curl_init')) {
    return ['ok' => false, 'error' => 'curl_missing', 'message' => 'افزونه cURL در PHP فعال نیست.'];
  }
  $currentUrl = $url;
  for ($hop = 0; $hop <= FI_WPM_MAX_REDIRECTS; $hop++) {
    $check = fi_wpm_validate_url($currentUrl);
    if (!$check['ok']) { return $check; }
    $respHeaders = [];
    $body = '';
    $written = 0;
    $overflow = false;
    $fp = null;
    if ($saveToFile !== null) {
      $fp = @fopen($saveToFile, 'wb');
      if ($fp === false) {
        return ['ok' => false, 'error' => 'file_open_failed', 'message' => 'امکان ذخیره فایل دانلودشده وجود ندارد.'];
      }
    }
    $ch = curl_init($currentUrl);
    $pinIp = str_contains($check['ip'], ':') ? ('[' . $check['ip'] . ']') : $check['ip'];
    curl_setopt_array($ch, [
      CURLOPT_RETURNTRANSFER => false,
      CURLOPT_FOLLOWLOCATION => false,
      CURLOPT_CONNECTTIMEOUT => FI_WPM_CONNECT_TIMEOUT,
      CURLOPT_TIMEOUT => FI_WPM_REQUEST_TIMEOUT,
      CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
      CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
      CURLOPT_RESOLVE => ["{$check['host']}:{$check['port']}:{$pinIp}"],
      CURLOPT_HTTPHEADER => array_merge(['User-Agent: Fastilie-WP-Migrator/1.0'], $headers),
      CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$respHeaders): int {
        $len = strlen($line);
        $pos = strpos($line, ':');
        if ($pos !== false) {
          $k = strtolower(trim(substr($line, 0, $pos)));
          $respHeaders[$k] = trim(substr($line, $pos + 1));
        }
        return $len;
      },
      CURLOPT_WRITEFUNCTION => static function ($ch, string $data) use (&$body, &$written, &$overflow, $fp, $maxBytes): int {
        $len = strlen($data);
        if ($written + $len > $maxBytes) {
          $overflow = true;
          return 0;
        }
        $written += $len;
        if ($fp !== null) {
          fwrite($fp, $data);
        } else { $body .= $data; }
        return $len;
      },
    ]);
    $execOk = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);
    if ($fp !== null) { fclose($fp); }
    if ($overflow) {
      if ($saveToFile !== null) { @unlink($saveToFile); }
      return ['ok' => false, 'error' => 'response_too_large', 'message' => 'حجم پاسخ دریافتی از سقف مجاز بیشتر است.'];
    }
    if ($execOk === false) {
      if ($saveToFile !== null) { @unlink($saveToFile); }
      return ['ok' => false, 'error' => 'http_error', 'message' => 'خطا در برقراری ارتباط با سرور مبدا: ' . $curlErr];
    }
    if (in_array($status, [301, 302, 303, 307, 308], true) && !empty($respHeaders['location'])) {
      if ($saveToFile !== null) { @unlink($saveToFile); }
      if ($hop === FI_WPM_MAX_REDIRECTS) {
        return ['ok' => false, 'error' => 'too_many_redirects', 'message' => 'تعداد تغییرمسیرهای HTTP بیش از حد مجاز است.'];
      }
      $currentUrl = fi_wpm_resolve_redirect_url((string)$respHeaders['location'], $check, $currentUrl);
      continue;
    }
    return ['ok' => true, 'status' => $status, 'body' => $body, 'headers' => $respHeaders, 'bytes' => $written];
  }
  return ['ok' => false, 'error' => 'too_many_redirects', 'message' => 'تعداد تغییرمسیرهای HTTP بیش از حد مجاز است.'];
}

function fi_wpm_sanitize_svg(string $raw): array {
  $raw = trim($raw);
  if ($raw === '' || strlen($raw) > 2097152) {
    return ['ok' => false, 'error' => 'svg_size', 'message' => 'فایل SVG خالی است یا حجم آن بیش از ۲ مگابایت است.'];
  }
  if (preg_match('/<\?(php|=)/i', $raw)) {
    return ['ok' => false, 'error' => 'svg_php', 'message' => 'کد PHP مشکوک داخل فایل SVG شناسایی و مسدود شد.'];
  }
  if (preg_match('/<!\s*(DOCTYPE|ENTITY)/i', $raw)) {
    return ['ok' => false, 'error' => 'svg_xxe', 'message' => 'ساختار غیرمجاز DOCTYPE/ENTITY در فایل SVG مسدود شد.'];
  }
  if (!preg_match('/<svg\b[^>]*>.*<\/svg>/is', $raw)) {
    return ['ok' => false, 'error' => 'svg_invalid', 'message' => 'فایل SVG ساختار معتبر ندارد.'];
  }

  $blockedTags = [
    'script', 'foreignobject', 'iframe', 'object', 'embed', 'applet',
    'meta', 'link', 'base', 'form', 'input', 'textarea', 'button',
    'audio', 'video', 'handler', 'listener', 'set', 'animate',
    'animatetransform', 'animatemotion',
  ];

  if (class_exists('DOMDocument')) {
    $prev = libxml_use_internal_errors(true);
    $dom = new DOMDocument('1.0', 'UTF-8');
    $loaded = @$dom->loadXML($raw, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$loaded || !$dom->documentElement || strtolower((string)$dom->documentElement->localName) !== 'svg') {
      return ['ok' => false, 'error' => 'svg_parse_failed', 'message' => 'فایل SVG معتبر نیست یا قابل خواندن نیست.'];
    }
    $toDelete = [];
    foreach ($dom->getElementsByTagName('*') as $el) {
      $lname = strtolower((string)$el->localName);
      if (in_array($lname, $blockedTags, true)) {
        $toDelete[] = $el;
        continue;
      }
      if ($lname === 'style') {
        $cssTxt = (string)$el->textContent;
        if (preg_match('/(javascript:|vbscript:|expression\s*\(|@import|url\s*\(\s*["\']?(?!#))/i', $cssTxt)) {
          $toDelete[] = $el;
          continue;
        }
      }
      if ($el->hasAttributes()) {
        $rmAttrs = [];
        foreach ($el->attributes as $attr) {
          $aName = strtolower((string)$attr->nodeName);
          $aLocal = strtolower((string)$attr->localName);
          $aVal = html_entity_decode((string)$attr->nodeValue, ENT_QUOTES | ENT_HTML5, 'UTF-8');
          $aNorm = (string)preg_replace('/[\x00-\x20]+/', '', strtolower($aVal));
          if (str_starts_with($aName, 'on') || str_starts_with($aLocal, 'on') || $aLocal === 'srcdoc') {
            $rmAttrs[] = $attr->nodeName;
          } elseif (in_array($aLocal, ['href', 'src', 'action', 'formaction'], true)) {
            if (!preg_match('/^#[a-zA-Z0-9_-]+$/', trim($aVal))) {
              $rmAttrs[] = $attr->nodeName;
            }
          } elseif ($aLocal === 'style') {
            if (preg_match('/(javascript:|vbscript:|expression\s*\(|@import|url\s*\(\s*["\']?(?!#))/i', $aNorm)) {
              $rmAttrs[] = $attr->nodeName;
            }
          } elseif (preg_match('/^(javascript|vbscript|data):/i', $aNorm)) {
            $rmAttrs[] = $attr->nodeName;
          }
        }
        foreach ($rmAttrs as $rn) {
          $el->removeAttribute($rn);
        }
      }
    }
    foreach ($toDelete as $node) {
      if ($node->parentNode) {
        $node->parentNode->removeChild($node);
      }
    }
    $clean = $dom->saveXML($dom->documentElement);
    if (!is_string($clean) || trim($clean) === '') {
      return ['ok' => false, 'error' => 'svg_empty_after_clean', 'message' => 'خروجی فایل SVG پس از پاکسازی خالی بود.'];
    }
    return ['ok' => true, 'svg' => $clean];
  }

  // Strict regex fallback when DOMDocument is unavailable
  $tagAlt = implode('|', $blockedTags);
  $clean = (string)preg_replace('#<(?:' . $tagAlt . ')\b[^>]*>.*?</(?:' . $tagAlt . ')>#is', '', $raw);
  $clean = (string)preg_replace('#<(?:' . $tagAlt . ')\b[^>]*/?>#is', '', $clean);
  $clean = (string)preg_replace('/\s+on[a-z0-9_-]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean);
  $clean = (string)preg_replace('/\s+(?:xlink:)?(?:href|src|action|formaction|srcdoc)\s*=\s*(?:"(?!#[a-zA-Z0-9_-]+")[^"]*"|\'(?!#[a-zA-Z0-9_-]+\')[^\']*\'|(?!#[a-zA-Z0-9_-]+)[^\s>]+)/i', '', $clean);
  $clean = (string)preg_replace('/\s+style\s*=\s*(?:"[^"]*(?:javascript:|vbscript:|expression\s*\(|@import|url\s*\(\s*[\'"]?(?!#))[^"]*"|\'[^\']*(?:javascript:|vbscript:|expression\s*\(|@import|url\s*\(\s*[\'"]?(?!#))[^\']*\')/i', '', $clean);
  $clean = trim($clean);
  if ($clean === '' || !preg_match('/<svg\b/i', $clean)) {
    return ['ok' => false, 'error' => 'svg_empty_after_clean', 'message' => 'خروجی فایل SVG پس از پاکسازی خالی بود.'];
  }
  return ['ok' => true, 'svg' => $clean];
}

function fi_wpm_verify_image(string $filePath): array {
  if (!is_file($filePath) || !is_readable($filePath)) {
    return ['ok' => false, 'error' => 'missing', 'message' => 'فایل تصویر یافت نشد.'];
  }
  $size = (int)@filesize($filePath);
  if ($size <= 0 || $size > FI_WPM_MAX_FILE_BYTES) {
    return ['ok' => false, 'error' => 'size_invalid', 'message' => 'حجم تصویر نامعتبر یا بیش از حد مجاز است.'];
  }
  $allowed = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
    'image/gif' => 'gif',
  ];
  $finfo = finfo_open(FILEINFO_MIME_TYPE);
  $mime = $finfo ? (string)finfo_file($finfo, $filePath) : '';
  if ($finfo) { finfo_close($finfo); }
  $head = (string)@file_get_contents($filePath, false, null, 0, 4096);

  $looksSvg = ($mime === 'image/svg+xml' || $mime === 'image/svg')
    || (in_array($mime, ['text/xml', 'application/xml', 'text/plain', 'text/html'], true) && preg_match('/<svg\b/i', $head));
  if ($looksSvg) {
    $rawSvg = (string)@file_get_contents($filePath);
    $san = fi_wpm_sanitize_svg($rawSvg);
    if (!$san['ok']) {
      return $san;
    }
    $cleanSvg = (string)$san['svg'];
    return [
      'ok' => true,
      'mime' => 'image/svg+xml',
      'ext' => 'svg',
      'width' => 0,
      'height' => 0,
      'size' => strlen($cleanSvg),
      'sanitized_content' => $cleanSvg,
    ];
  }

  if (!isset($allowed[$mime])) {
    $isNonImage = $mime === 'application/json'
      || str_starts_with($mime, 'font/')
      || str_starts_with($mime, 'application/font')
      || str_starts_with($mime, 'video/')
      || str_starts_with($mime, 'audio/')
      || in_array($mime, [
        'application/vnd.ms-fontobject', 'application/pdf', 'application/zip',
        'text/plain', 'text/css', 'application/javascript', 'text/javascript',
      ], true);
    if ($isNonImage) {
      return ['ok' => false, 'skip' => true, 'error' => 'non_image_skipped', 'message' => 'فایل غیرتصویری نادیده گرفته شد: ' . $mime];
    }
    return ['ok' => false, 'error' => 'mime_rejected', 'message' => 'فرمت فایل تصویر معتبر نیست: ' . $mime];
  }
  $info = @getimagesize($filePath);
  if (!is_array($info) || ($info[0] ?? 0) <= 0 || ($info[1] ?? 0) <= 0 || ($info['mime'] ?? '') !== $mime) {
    return ['ok' => false, 'error' => 'getimagesize_failed', 'message' => 'ساختار تصویر توسط getimagesize تایید نشد.'];
  }
  if (preg_match('/<\?(php|=)/i', $head)) {
    return ['ok' => false, 'error' => 'polyglot_php', 'message' => 'کد PHP مشکوک داخل فایل تصویر شناسایی و مسدود شد.'];
  }
  return [
    'ok' => true,
    'mime' => $mime,
    'ext' => $allowed[$mime],
    'width' => (int)$info[0],
    'height' => (int)$info[1],
    'size' => $size,
  ];
}

function fi_wpm_sanitize_html(string $html): string {
  $html = trim($html);
  if ($html === '') { return ''; }
  // Pre-strip dangerous paired tags & comments
  $html = (string)preg_replace('#<(script|iframe|object|embed|applet|style|form|meta|base|link)\b[^>]*>.*?</\1>#is', '', $html);
  $html = (string)preg_replace('#<(script|iframe|object|embed|applet|style|form|meta|base|link)\b[^>]*/?>#is', '', $html);

  if (class_exists('DOMDocument')) {
    $prev = libxml_use_internal_errors(true);
    $dom = new DOMDocument('1.0', 'UTF-8');
    $wrapped = '<!doctype html><html><head><meta charset="utf-8"></head><body><div id="__fi_wpm_root">' . $html . '</div></body></html>';
    $loaded = @$dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);

    if ($loaded) {
      $blockedTags = ['script', 'iframe', 'object', 'embed', 'applet', 'style', 'form', 'meta', 'base', 'link', 'svg', 'math'];
      foreach ($blockedTags as $tag) {
        $nodes = $dom->getElementsByTagName($tag);
        for ($i = $nodes->length - 1; $i >= 0; $i--) {
          $n = $nodes->item($i);
          if ($n && $n->parentNode) { $n->parentNode->removeChild($n); }
        }
      }
      $all = $dom->getElementsByTagName('*');
      foreach ($all as $el) {
        if (!$el->hasAttributes()) { continue; }
        if (strtolower($el->nodeName) === 'img') {
          $curSrc = trim((string)$el->getAttribute('src'));
          if ($curSrc === '' || preg_match('/^data:/i', $curSrc)) {
            foreach (['data-src', 'data-lazy-src', 'data-original', 'data-actualsrc'] as $lazyAttr) {
              $lazyVal = trim((string)$el->getAttribute($lazyAttr));
              if ($lazyVal !== '' && !preg_match('/^(javascript|vbscript|data):/i', $lazyVal)) {
                $el->setAttribute('src', $lazyVal);
                break;
              }
            }
          }
        }
        $toRemove = [];
        foreach ($el->attributes as $attr) {
          $name = strtolower($attr->nodeName);
          $val = html_entity_decode((string)$attr->nodeValue, ENT_QUOTES | ENT_HTML5, 'UTF-8');
          $valNorm = preg_replace('/[\x00-\x20]+/', '', strtolower($val));
          if (str_starts_with($name, 'on') || $name === 'srcdoc') {
            $toRemove[] = $attr->nodeName;
          } elseif (in_array($name, ['href', 'src', 'action', 'formaction', 'xlink:href', 'poster'], true)) {
            if (preg_match('/^(javascript|vbscript|data):/i', (string)$valNorm)) { $toRemove[] = $attr->nodeName; }
          }
        }
        foreach ($toRemove as $rm) { $el->removeAttribute($rm); }
      }
      $root = $dom->getElementById('__fi_wpm_root');
      if ($root) {
        $out = '';
        foreach ($root->childNodes as $child) { $out .= $dom->saveHTML($child); }
        return trim($out);
      }
    }
  }

  // Regex fallback
  $html = (string)preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
  $html = (string)preg_replace('/\b(href|src|action)\s*=\s*["\']?\s*(javascript|vbscript|data):[^"\'>\s]*["\']?/i', '', $html);
  return trim($html);
}
