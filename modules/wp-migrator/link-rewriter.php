<?php
declare(strict_types=1);

/**
 * Fastilie WP Migrator v2 helpers:
 * - Iranian mobile normalization (OTP login compatible)
 * - Currency mismatch detection & IRR <-> IRT conversion
 * - Strict ISO-8601 validator for Delta Sync (updated_after)
 * - Internal link rewriter for imported HTML (posts, pages, products, menus)
 */

function fi_wpm_normalize_iran_mobile(string $raw): string {
  $raw = trim($raw);
  if ($raw === '') {
    return '';
  }
  if (function_exists('fi_users_normalize_mobile')) {
    return fi_users_normalize_mobile($raw);
  }
  $map = [
    '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
    '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
    '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
  ];
  $v = strtr($raw, $map);
  $v = preg_replace('/[\s\-().]+/', '', $v) ?? '';
  if ($v === '') {
    return '';
  }
  if (str_starts_with($v, '+98')) {
    $v = '0' . substr($v, 3);
  } elseif (str_starts_with($v, '0098')) {
    $v = '0' . substr($v, 4);
  } elseif (preg_match('/^98(9\d{9})$/', $v, $m)) {
    $v = '0' . $m[1];
  } elseif (preg_match('/^(9\d{9})$/', $v, $m)) {
    $v = '0' . $m[1];
  }
  return $v;
}

function fi_wpm_validate_iso8601(string $raw): ?string {
  $raw = trim($raw);
  if ($raw === '' || strlen($raw) > 40 || preg_match('/[\r\n\0\s]/', $raw)) {
    return null;
  }
  if (!preg_match('/^\d{4}-\d{2}-\d{2}(?:[T]\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:?\d{2})?)?$/', $raw)) {
    return null;
  }
  try {
    $dt = new DateTimeImmutable($raw);
  } catch (Throwable $e) {
    return null;
  }
  $y = (int)$dt->format('Y');
  $m = (int)$dt->format('m');
  $d = (int)$dt->format('d');
  if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $raw, $p)) {
    return null;
  }
  if (!checkdate((int)$p[2], (int)$p[3], (int)$p[1]) || $y !== (int)$p[1] || $m !== (int)$p[2] || $d !== (int)$p[3]) {
    return null;
  }
  return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
}

function fi_wpm_store_currency_code(string $root = FASTILIE_ROOT): string {
  $shopOn = !function_exists('fi_module_enabled') || fi_module_enabled('shop', $root);
  if ($shopOn && !function_exists('fi_shop_settings_read') && is_file(FASTILIE_ROOT . '/modules/shop/settings.php')) {
    require_once FASTILIE_ROOT . '/modules/shop/settings.php';
  }
  $label = 'تومان';
  if ($shopOn && function_exists('fi_shop_settings_read')) {
    $cfg = fi_shop_settings_read($root);
    $label = trim((string)($cfg['currency_label'] ?? 'تومان'));
  }
  if (str_contains($label, 'ریال') || strtoupper($label) === 'IRR') {
    return 'IRR';
  }
  return 'IRT';
}

function fi_wpm_detect_currency_info(array $manifest, string $root = FASTILIE_ROOT): array {
  $profile = is_array($manifest['site_profile'] ?? null) ? $manifest['site_profile'] : [];
  $srcRaw = strtoupper(trim((string)($profile['currency'] ?? '')));
  $target = fi_wpm_store_currency_code($root);
  $mult = isset($profile['currency_multiplier_to_irt']) && is_numeric($profile['currency_multiplier_to_irt'])
    ? (float)$profile['currency_multiplier_to_irt']
    : 0.0;

  if ($srcRaw === '' && $mult > 0 && abs($mult - 0.1) < 0.0001) {
    $srcRaw = 'IRR';
  }
  $mismatch = false;
  $effectiveMult = 1.0;
  $bannerText = '';

  if ($srcRaw === 'IRR' && $target === 'IRT') {
    $mismatch = true;
    $effectiveMult = ($mult > 0 && $mult < 1) ? $mult : 0.1;
    $bannerText = 'واحد پول سایت وردپرسی شما «ریال» شناسایی شد. قیمت محصولات، تخفیف‌ها، سفارش‌ها و ارسال به‌صورت خودکار به «تومان» (تقسیم بر ۱۰) تبدیل شوند؟';
  } elseif ($srcRaw === 'IRT' && $target === 'IRR') {
    $mismatch = true;
    $effectiveMult = 10.0;
    $bannerText = 'واحد پول سایت وردپرسی شما «تومان» و فروشگاه فستی‌لای «ریال» است. قیمت‌ها به‌صورت خودکار به «ریال» (ضرب در ۱۰) تبدیل شوند؟';
  }

  return [
    'source_currency' => $srcRaw !== '' ? $srcRaw : $target,
    'target_currency' => $target,
    'mismatch' => $mismatch,
    'multiplier' => $effectiveMult,
    'banner_text' => $bannerText,
  ];
}

function fi_wpm_convert_price(mixed $raw, array $job): int {
  if ($raw === null || $raw === '') {
    return 0;
  }
  $num = (float)str_replace([',', ' '], '', (string)$raw);
  if ($num <= 0) {
    return 0;
  }
  $opts = is_array($job['options'] ?? null) ? $job['options'] : [];
  if (!empty($opts['convert_currency'])) {
    $mult = (float)($opts['currency_multiplier'] ?? 1.0);
    if ($mult > 0 && abs($mult - 1.0) > 0.00001) {
      $num *= $mult;
    }
  }
  return max(0, (int)round($num));
}

function fi_wpm_sanitize_plain(string $raw, int $maxLen = 200): string {
  $clean = trim(strip_tags(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
  $clean = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $clean) ?? $clean;
  return mb_substr(trim($clean), 0, $maxLen);
}

function fi_wpm_norm_path_key(string $raw): string {
  $raw = trim($raw);
  if ($raw === '') {
    return '';
  }
  if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')) {
    $p = @parse_url($raw);
    if (!is_array($p)) {
      return '';
    }
    $path = (string)($p['path'] ?? '/');
    $query = isset($p['query']) && $p['query'] !== '' ? ('?' . $p['query']) : '';
    $raw = $path . $query;
  }
  if (!str_starts_with($raw, '/')) {
    $raw = '/' . ltrim($raw, '/');
  }
  if (str_contains($raw, '?')) {
    [$path, $q] = explode('?', $raw, 2);
    $path = $path === '/' ? '/' : rtrim($path, '/');
    return ($path === '' ? '/' : $path) . '?' . $q;
  }
  $trimmed = rtrim($raw, '/');
  return $trimmed === '' ? '/' : $trimmed;
}

function fi_wpm_build_internal_link_map(array $job, string $root = FASTILIE_ROOT): array {
  $map = is_array($job['link_map'] ?? null) ? $job['link_map'] : [];
  $defaults = [
    '/my-account' => '/account',
    '/cart' => '/cart',
    '/checkout' => '/checkout',
    '/shop' => '/shop',
    '/blog' => '/blog/',
  ];
  foreach ($defaults as $k => $v) {
    if (!isset($map[$k])) {
      $map[$k] = $v;
    }
  }

  // Load redirects.json directly from ZIP extract dir when available
  $extDir = (string)($job['extract_dir'] ?? '');
  if ($extDir !== '' && function_exists('fi_wpm_load_zip_entity')) {
    $redirs = fi_wpm_load_zip_entity($extDir, 'redirects');
    foreach ($redirs as $r) {
      if (!is_array($r)) continue;
      $to = trim((string)($r['new_path'] ?? ''));
      if ($to === '' || !str_starts_with($to, '/')) continue;
      $oldKey = fi_wpm_norm_path_key((string)($r['old_path'] ?? ''));
      if ($oldKey !== '' && $oldKey !== '/') {
        $map[$oldKey] = $to;
      }
      $shortKey = fi_wpm_norm_path_key((string)($r['source_shortlink'] ?? ''));
      if ($shortKey !== '' && $shortKey !== '/') {
        $map[$shortKey] = $to;
      }
    }
  }

  // Merge mapped entities from mapping-store
  $siteHash = (string)($job['site_hash'] ?? '');
  if ($siteHash !== '' && function_exists('fi_wpm_map_list')) {
    foreach (fi_wpm_map_list($siteHash, 'redirects', $root) as $rec) {
      $fromKey = fi_wpm_norm_path_key((string)($rec['fastilie_id'] ?? ''));
      $to = trim((string)($rec['extra']['to'] ?? ''));
      if ($fromKey !== '' && $fromKey !== '/' && str_starts_with($to, '/')) {
        $map[$fromKey] = $to;
      }
    }
    foreach (fi_wpm_map_list($siteHash, 'products', $root) as $wpId => $rec) {
      $slug = trim((string)($rec['extra']['slug'] ?? ''));
      if ($slug !== '') {
        $dest = '/product/' . $slug . '/';
        $map['/product/' . $slug] = $dest;
        $map['/shop/product/' . $slug] = $dest;
        $map['/?p=' . $wpId] = $dest;
        $map['/?post_type=product&p=' . $wpId] = $dest;
      }
    }
    foreach (fi_wpm_map_list($siteHash, 'posts', $root) as $wpId => $rec) {
      $slug = trim((string)($rec['extra']['slug'] ?? ''));
      if ($slug !== '') {
        $dest = '/blog/' . $slug . '/';
        $map['/' . $slug] = $dest;
        $map['/?p=' . $wpId] = $dest;
      }
    }
    foreach (fi_wpm_map_list($siteHash, 'pages', $root) as $wpId => $rec) {
      $slug = trim((string)($rec['extra']['slug'] ?? ''));
      if ($slug !== '') {
        $dest = '/' . ltrim($slug, '/') . '/';
        $map['/' . ltrim($slug, '/')] = $dest;
        $map['/?page_id=' . $wpId] = $dest;
      }
    }
  }

  return $map;
}

function fi_wpm_rewrite_single_url(string $href, array $linkMap, string $sourceSiteUrl, bool &$changed = false): string {
  $changed = false;
  $href = trim($href);
  if ($href === '' || str_starts_with($href, '#') || str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:')) {
    return $href;
  }
  $normScheme = preg_replace('/[\x00-\x20]+/', '', strtolower(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) ?? '';
  if (preg_match('/^(javascript|vbscript|data):/i', $normScheme)) {
    $changed = true;
    return '';
  }

  $srcHost = strtolower((string)(@parse_url($sourceSiteUrl, PHP_URL_HOST) ?? ''));
  $srcHostBare = preg_replace('/^www\./', '', $srcHost) ?? $srcHost;

  $isAbsolute = str_starts_with($href, 'http://') || str_starts_with($href, 'https://');
  $fragment = '';
  $work = $href;
  $hashPos = strpos($work, '#');
  if ($hashPos !== false) {
    $fragment = substr($work, $hashPos);
    $work = substr($work, 0, $hashPos);
  }

  if ($isAbsolute) {
    $host = strtolower((string)(@parse_url($work, PHP_URL_HOST) ?? ''));
    $hostBare = preg_replace('/^www\./', '', $host) ?? $host;
    if ($srcHostBare === '' || $hostBare !== $srcHostBare) {
      return $href; // External link — leave untouched
    }
    $path = (string)(@parse_url($work, PHP_URL_PATH) ?? '/');
    $query = (string)(@parse_url($work, PHP_URL_QUERY) ?? '');
    $key = fi_wpm_norm_path_key($path . ($query !== '' ? '?' . $query : ''));
    if (isset($linkMap[$key])) {
      $changed = true;
      return $linkMap[$key] . $fragment;
    }
    $pathOnlyKey = fi_wpm_norm_path_key($path);
    if ($query === '' && isset($linkMap[$pathOnlyKey])) {
      $changed = true;
      return $linkMap[$pathOnlyKey] . $fragment;
    }
    // Rewrite same-domain root-relative path even if not in explicit redirect map
    $rel = ($path === '' ? '/' : $path) . ($query !== '' ? '?' . $query : '') . $fragment;
    if ($rel !== $href) {
      $changed = true;
      return $rel;
    }
    return $href;
  }

  if (str_starts_with($work, '/')) {
    $key = fi_wpm_norm_path_key($work);
    if (isset($linkMap[$key]) && $linkMap[$key] !== $work) {
      $changed = true;
      return $linkMap[$key] . $fragment;
    }
  }
  return $href;
}

function fi_wpm_rewrite_internal_links(string $html, array $linkMap, string $sourceSiteUrl, int &$rewrittenCount = 0): string {
  if ($html === '' || stripos($html, 'href') === false) {
    return $html;
  }
  return (string)preg_replace_callback(
    '/<a\b([^>]*?)\bhref\s*=\s*(["\'])([^"\']*)\2([^>]*)>/i',
    static function (array $m) use ($linkMap, $sourceSiteUrl, &$rewrittenCount): string {
      $before = $m[1];
      $quote = $m[2];
      $rawHref = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
      $after = $m[4];
      $changed = false;
      $newHref = fi_wpm_rewrite_single_url($rawHref, $linkMap, $sourceSiteUrl, $changed);
      if ($newHref === '' && $changed) {
        return '<a' . $before . $after . '>';
      }
      if ($changed) {
        $rewrittenCount++;
        $esc = htmlspecialchars($newHref, ENT_QUOTES, 'UTF-8');
        return '<a' . $before . 'href=' . $quote . $esc . $quote . $after . '>';
      }
      return $m[0];
    },
    $html
  );
}
