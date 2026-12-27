<?php
declare(strict_types=1);

/**
 * WordPress Brand Identity, Menus, Shipping Methods Importer & 301 Redirect Verifier.
 */

if (!function_exists('fi_seo_read') && is_file(FASTILIE_ROOT . '/seo-manager.php')) {
  require_once FASTILIE_ROOT . '/seo-manager.php';
}

function fi_wpm_import_site_identity(array $profile, array &$job, string $root = FASTILIE_ROOT): array {
  $siteHash = (string)($job['site_hash'] ?? '');
  $policy = (string)($job['options']['conflict_policy'] ?? 'skip');
  $existing = fi_wpm_map_get($siteHash, 'site_identity', 'profile', $root);
  if ($existing !== null && $policy === 'skip') {
    return ['status' => 'skipped', 'fastilie_id' => 'site_identity'];
  }

  $siteName = fi_wpm_sanitize_plain((string)($profile['site_name'] ?? ($profile['name'] ?? '')), 120);
  $tagline = fi_wpm_sanitize_plain((string)($profile['tagline'] ?? ($profile['description'] ?? '')), 200);
  $logoUrl = trim((string)($profile['logo_url'] ?? ''));
  $faviconUrl = trim((string)($profile['favicon_url'] ?? ''));

  $importedLogo = '';
  $importedFavicon = '';
  $warnings = [];

  if ($logoUrl !== '') {
    $check = fi_wpm_validate_url($logoUrl);
    if (!$check['ok']) {
      return ['status' => 'failed', 'error' => 'آدرس لوگو ناامن یا مسدود است: ' . (string)($check['message'] ?? 'SSRF')];
    }
    $mRes = fi_wpm_import_media_item([
      'id' => 'site_logo',
      'source_url' => $logoUrl,
      'alt_text' => $siteName !== '' ? $siteName : 'لوگو سایت',
    ], $job, $root);
    if (($mRes['status'] ?? '') === 'failed') {
      $warnings[] = 'لوگو دانلود نشد: ' . (string)($mRes['error'] ?? '');
    } else {
      $importedLogo = (string)($mRes['url'] ?? '');
    }
  }

  if ($faviconUrl !== '') {
    $checkFav = fi_wpm_validate_url($faviconUrl);
    if (!$checkFav['ok']) {
      return ['status' => 'failed', 'error' => 'آدرس فاوآیکون ناامن یا مسدود است: ' . (string)($checkFav['message'] ?? 'SSRF')];
    }
    $fRes = fi_wpm_import_media_item([
      'id' => 'site_favicon',
      'source_url' => $faviconUrl,
      'alt_text' => 'فاوآیکون',
    ], $job, $root);
    if (($fRes['status'] ?? '') === 'failed') {
      $warnings[] = 'فاوآیکون دانلود نشد: ' . (string)($fRes['error'] ?? '');
    } else {
      $importedFavicon = (string)($fRes['url'] ?? '');
    }
  }

  $identity = [
    'site_name' => $siteName,
    'tagline' => $tagline,
    'logo_url' => $importedLogo,
    'favicon_url' => $importedFavicon,
    'currency' => strtoupper(trim((string)($profile['currency'] ?? ''))),
    'updated_at' => gmdate('c'),
  ];
  fi_wpm_write_json(fi_wpm_data_dir($root) . '/site-identity.json', $identity);

  // Sync into Fastilie core storage/content.json when running against active root
  if (function_exists('fi_update_content')) {
    fi_update_content(static function (array $d) use ($siteName, $tagline, $importedLogo, $importedFavicon): array {
      $d['content'] = is_array($d['content'] ?? null) ? $d['content'] : [];
      $d['images'] = is_array($d['images'] ?? null) ? $d['images'] : [];
      if ($siteName !== '') $d['content']['site_name'] = $siteName;
      if ($tagline !== '') $d['content']['site_tagline'] = $tagline;
      if ($importedLogo !== '') { $d['images']['logo'] = $importedLogo; $d['images']['site_logo'] = $importedLogo; }
      if ($importedFavicon !== '') { $d['images']['favicon'] = $importedFavicon; $d['images']['site_favicon'] = $importedFavicon; }
      return $d;
    }, $root);
  }

  $shopOn = !function_exists('fi_module_enabled') || fi_module_enabled('shop', $root);
  if ($siteName !== '' && $shopOn) {
    if (!function_exists('fi_shop_settings_read') && is_file(FASTILIE_ROOT . '/modules/shop/settings.php')) require_once FASTILIE_ROOT . '/modules/shop/settings.php';
    if (function_exists('fi_shop_settings_read') && function_exists('fi_shop_settings_save')) {
      $shopCfg = fi_shop_settings_read($root);
      if (trim((string)($shopCfg['seller_name'] ?? '')) === '') {
        fi_shop_settings_save(['seller_name' => $siteName], $root);
      }
    }
  }

  fi_wpm_map_set($siteHash, 'site_identity', 'profile', 'site_identity', $identity, $root);
  return [
    'status' => $existing !== null ? 'updated' : 'created',
    'fastilie_id' => 'site_identity',
    'warnings' => $warnings,
  ];
}

function fi_wpm_sanitize_menu_items(array $items, array $linkMap, string $sourceSiteUrl, int &$rewritten): array {
  $out = [];
  foreach ($items as $it) {
    if (!is_array($it)) {
      continue;
    }
    $title = fi_wpm_sanitize_plain((string)($it['title'] ?? ($it['label'] ?? '')), 100);
    if ($title === '') {
      continue;
    }
    $rawUrl = trim((string)($it['url'] ?? ($it['href'] ?? '#')));
    $changed = false;
    $newUrl = fi_wpm_rewrite_single_url($rawUrl, $linkMap, $sourceSiteUrl, $changed);
    if ($newUrl === '') {
      $newUrl = '#';
    } elseif ($changed) {
      $rewritten++;
    }
    $children = is_array($it['children'] ?? null)
      ? fi_wpm_sanitize_menu_items($it['children'], $linkMap, $sourceSiteUrl, $rewritten)
      : [];
    $out[] = [
      'id' => fi_wpm_sanitize_plain((string)($it['id'] ?? ''), 48),
      'title' => $title,
      'url' => $newUrl,
      'target' => ((string)($it['target'] ?? '') === '_blank') ? '_blank' : '',
      'children' => $children,
    ];
  }
  return $out;
}

function fi_wpm_import_menu_item(array $menu, array &$job, string $root = FASTILIE_ROOT): array {
  $wpId = trim((string)($menu['id'] ?? ($menu['slug'] ?? ($menu['location'] ?? ''))));
  $name = fi_wpm_sanitize_plain((string)($menu['name'] ?? ($menu['title'] ?? $wpId)), 100);
  $siteHash = (string)($job['site_hash'] ?? '');
  $policy = (string)($job['options']['conflict_policy'] ?? 'skip');

  if ($wpId === '' || $name === '') {
    return ['status' => 'failed', 'error' => 'شناسه یا عنوان منو خالی است.'];
  }
  $existing = fi_wpm_map_get($siteHash, 'menus', $wpId, $root);
  if ($existing !== null && $policy === 'skip') {
    return ['status' => 'skipped', 'fastilie_id' => $existing['fastilie_id']];
  }

  $linkMap = fi_wpm_build_internal_link_map($job, $root);
  $rewritten = 0;
  $rawItems = is_array($menu['items'] ?? null) ? $menu['items'] : [];
  $cleanItems = fi_wpm_sanitize_menu_items($rawItems, $linkMap, (string)($job['site_url'] ?? ''), $rewritten);
  if ($rewritten > 0) {
    $job['rewritten_links_count'] = (int)($job['rewritten_links_count'] ?? 0) + $rewritten;
  }

  $location = fi_wpm_sanitize_plain((string)($menu['location'] ?? 'primary'), 48) ?: 'primary';
  $slug = preg_replace('/[^a-zA-Z0-9_-]/', '-', strtolower((string)($menu['slug'] ?? $wpId))) ?? $wpId;
  $slug = trim($slug, '-') ?: ('menu-' . substr(hash('sha256', $wpId), 0, 8));

  $record = [
    'id' => $slug,
    'name' => $name,
    'location' => $location,
    'items' => $cleanItems,
    'updated_at' => gmdate('c'),
  ];

  $menuFile = fi_wpm_data_dir($root) . '/menus.json';
  $saveFn = static function () use ($menuFile, $slug, $record, $root): void {
    $all = is_file($menuFile) ? json_decode((string)@file_get_contents($menuFile), true) : [];
    if (!is_array($all)) {
      $all = [];
    }
    $all[$slug] = $record;
    fi_wpm_write_json($menuFile, $all);

    if (function_exists('fi_update_content')) {
      fi_update_content(static function (array $d) use ($all): array {
        $d['content'] = is_array($d['content'] ?? null) ? $d['content'] : [];
        $d['content']['menus'] = array_values($all);
        return $d;
      }, $root);
    }
  };

  if (function_exists('fi_with_lock')) {
    fi_with_lock('wpm_menus', $saveFn, $root);
  } else {
    $saveFn();
  }

  fi_wpm_map_set($siteHash, 'menus', $wpId, $slug, ['name' => $name, 'location' => $location, 'count' => count($cleanItems)], $root);
  return ['status' => $existing !== null ? 'updated' : 'created', 'fastilie_id' => $slug];
}

function fi_wpm_import_shipping_item(array $item, array &$job, string $root = FASTILIE_ROOT): array {
  if (function_exists('fi_module_enabled') && !fi_module_enabled('shop', $root)) {
    return ['status' => 'skipped', 'warning' => 'ماژول فروشگاه غیرفعال است.'];
  }
  if (!function_exists('fi_shop_shipping_save') && is_file(FASTILIE_ROOT . '/modules/shop/coupons-shipping.php')) require_once FASTILIE_ROOT . '/modules/shop/coupons-shipping.php';
  $wpId = trim((string)($item['id'] ?? ($item['instance_id'] ?? '')));
  $title = fi_wpm_sanitize_plain((string)($item['title'] ?? ''), 120);
  $siteHash = (string)($job['site_hash'] ?? '');
  $policy = (string)($job['options']['conflict_policy'] ?? 'skip');

  if ($wpId === '' || $title === '') {
    return ['status' => 'failed', 'error' => 'شناسه یا عنوان روش ارسال خالی است.'];
  }
  $existing = fi_wpm_map_get($siteHash, 'shipping', $wpId, $root);
  if ($existing !== null && $policy === 'skip') {
    return ['status' => 'skipped', 'fastilie_id' => $existing['fastilie_id']];
  }

  $methodType = strtolower(trim((string)($item['method_id'] ?? ($item['type'] ?? 'flat_rate'))));
  $isFree = ($methodType === 'free_shipping');
  $cost = $isFree ? 0 : fi_wpm_convert_price($item['cost'] ?? 0, $job);
  $minAmountRaw = $item['min_amount'] ?? ($item['free_over'] ?? null);
  $freeOver = ($minAmountRaw !== null && $minAmountRaw !== '') ? fi_wpm_convert_price($minAmountRaw, $job) : null;
  $enabled = array_key_exists('enabled', $item) ? (bool)$item['enabled'] : true;

  $safeCode = 'wp-' . preg_replace('/[^a-z0-9-]+/', '-', strtolower($methodType . '-' . $wpId));
  $safeCode = substr(trim((string)preg_replace('/-+/', '-', $safeCode), '-'), 0, 46);
  if (function_exists('fi_shop_slug')) {
    $normCode = fi_shop_slug($safeCode, 48);
    if ($normCode !== null) $safeCode = $normCode;
  }
  if ($safeCode === '' || $safeCode === 'wp') {
    $safeCode = 'wp-ship-' . substr(hash('sha256', $wpId), 0, 8);
  }

  if (function_exists('fi_shop_pdo') && fi_shop_pdo($root) !== null && function_exists('fi_shop_shipping_save')) {
    $res = fi_shop_shipping_save([
      'code' => $safeCode,
      'title' => $title,
      'cost' => $cost,
      'free_over' => $freeOver,
      'enabled' => $enabled,
      'sort_order' => (int)($item['sort_order'] ?? 0),
    ], $root);
    if (empty($res['ok'])) {
      return ['status' => 'failed', 'error' => (string)($res['message'] ?? ($res['error'] ?? 'خطا در ذخیره روش ارسال'))];
    }
  }

  fi_wpm_map_set($siteHash, 'shipping', $wpId, $safeCode, [
    'title' => $title,
    'type' => $methodType,
    'cost' => $cost,
    'free_over' => $freeOver,
  ], $root);
  return ['status' => $existing !== null ? 'updated' : 'created', 'fastilie_id' => $safeCode];
}

function fi_wpm_verify_sample_redirects(int $limit = 5, string $root = FASTILIE_ROOT): array {
  $limit = max(1, min(20, $limit));
  if (!function_exists('fi_seo_read')) {
    return ['ok' => false, 'error' => 'seo_unavailable', 'message' => 'ماژول سئو در دسترس نیست.'];
  }
  $seo = fi_seo_read($root);
  $redirects = is_array($seo['redirects'] ?? null) ? $seo['redirects'] : [];
  $byFrom = [];
  foreach ($redirects as $r) {
    if (!is_array($r)) continue;
    $f = trim((string)($r['from'] ?? ''));
    $t = trim((string)($r['to'] ?? ''));
    if ($f !== '' && $t !== '') {
      $byFrom[$f] = ['from' => $f, 'to' => $t, 'code' => (int)($r['code'] ?? 301)];
    }
  }
  $sample = array_slice(array_values($byFrom), 0, $limit);
  $results = [];
  $passed = 0;
  foreach ($sample as $rule) {
    $visited = [$rule['from'] => true];
    $cur = $rule['to'];
    $hops = 1;
    $loop = false;
    while (isset($byFrom[$cur]) && $hops <= 6) {
      if (isset($visited[$cur])) {
        $loop = true;
        break;
      }
      $visited[$cur] = true;
      $cur = $byFrom[$cur]['to'];
      $hops++;
    }
    $ok = !$loop && $hops <= 3 && $rule['from'] !== $rule['to'] && str_starts_with($rule['to'], '/');
    if ($ok) {
      $passed++;
    }
    $results[] = [
      'from' => $rule['from'],
      'to' => $rule['to'],
      'code' => $rule['code'],
      'ok' => $ok,
      'hops' => $hops,
      'issue' => $loop ? 'حلقه ریدایرکت (Redirect Loop)' : ($hops > 3 ? 'زنجیره طولانی ریدایرکت' : ($ok ? '' : 'مسیر مقصد نامعتبر')),
    ];
  }
  return [
    'ok' => true,
    'total_redirects' => count($byFrom),
    'tested' => count($results),
    'passed' => $passed,
    'results' => $results,
  ];
}
