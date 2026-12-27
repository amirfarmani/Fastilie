<?php
declare(strict_types=1);

/**
 * Complete Legacy WordPress/WooCommerce URL Audit:
 * Verifies every legacy URL resolves either to the SAME live URL (200)
 * or via a valid 301 redirect to a live destination in Fastilie.
 */

function fi_wpm_audit_norm_legacy_path(string $raw): string {
  $raw = trim($raw);
  if ($raw === '') return '';
  if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')) {
    $p = @parse_url($raw);
    if (!is_array($p)) return '';
    $path = (string)($p['path'] ?? '/');
    $q = isset($p['query']) && $p['query'] !== '' ? ('?' . $p['query']) : '';
    $raw = $path . $q;
  }
  $hashPos = strpos($raw, '#');
  if ($hashPos !== false) $raw = substr($raw, 0, $hashPos);
  if ($raw === '') return '';
  if (!str_starts_with($raw, '/')) $raw = '/' . ltrim($raw, '/');
  $qPos = strpos($raw, '?');
  $pathPart = $qPos !== false ? substr($raw, 0, $qPos) : $raw;
  $queryPart = $qPos !== false ? substr($raw, $qPos) : '';
  if (str_contains($pathPart, '%')) {
    $dec = rawurldecode($pathPart);
    if (mb_check_encoding($dec, 'UTF-8')) $pathPart = $dec;
  }
  $pathPart = (string)preg_replace('#/{2,}#', '/', $pathPart);
  if ($pathPart !== '/') $pathPart = rtrim($pathPart, '/');
  return ($pathPart === '' ? '/' : $pathPart) . $queryPart;
}

function fi_wpm_collect_item_legacy_urls(string $entity, array $item, array $res, array &$job): void {
  if (!isset($job['legacy_urls']) || !is_array($job['legacy_urls'])) $job['legacy_urls'] = [];
  $add = static function (string $rawUrl, string $ent, string $wpId, bool $isDraft = false) use (&$job): void {
    $norm = fi_wpm_audit_norm_legacy_path($rawUrl);
    if ($norm === '' || $norm === '/') return;
    if (!isset($job['legacy_urls'][$norm])) {
      $job['legacy_urls'][$norm] = ['url' => $norm, 'entity' => $ent, 'wp_id' => $wpId, 'is_draft' => $isDraft];
    } elseif (!$isDraft && !empty($job['legacy_urls'][$norm]['is_draft'])) {
      $job['legacy_urls'][$norm]['is_draft'] = false;
    }
  };

  $wpId = trim((string)($item['id'] ?? ''));
  if ($entity === 'redirects') {
    $add((string)($item['old_path'] ?? ''), 'redirects', $wpId, false);
    if (!empty($item['source_shortlink'])) $add((string)$item['source_shortlink'], 'redirects', $wpId, false);
    return;
  }

  $explicit = '';
  foreach (['permalink_path', 'permalink', 'url', 'old_path'] as $k) {
    $cand = trim((string)($item[$k] ?? ''));
    if ($cand !== '') { $explicit = $cand; break; }
  }
  $slug = trim((string)($item['slug'] ?? ''));
  if ($slug !== '' && str_contains($slug, '%')) {
    $dec = rawurldecode($slug);
    if (mb_check_encoding($dec, 'UTF-8')) $slug = trim($dec);
  }
  $rawSt = strtolower(trim((string)($item['status'] ?? 'publish')));
  $isDraft = ($rawSt !== '' && $rawSt !== 'publish' && $rawSt !== 'published') || !empty($res['draft']);

  if ($entity === 'products') {
    if ($explicit !== '') $add($explicit, 'products', $wpId, $isDraft);
    elseif ($slug !== '') $add('/product/' . $slug . '/', 'products', $wpId, $isDraft);
    if (!empty($item['source_shortlink'])) $add((string)$item['source_shortlink'], 'products', $wpId, $isDraft);
  } elseif ($entity === 'posts') {
    if ($explicit !== '') $add($explicit, 'posts', $wpId, $isDraft);
    elseif ($slug !== '') $add('/blog/' . $slug . '/', 'posts', $wpId, $isDraft);
    if (!empty($item['source_shortlink'])) $add((string)$item['source_shortlink'], 'posts', $wpId, $isDraft);
  } elseif ($entity === 'pages') {
    if ($explicit !== '') $add($explicit, 'pages', $wpId, $isDraft);
    elseif ($slug !== '') $add('/' . ltrim($slug, '/') . '/', 'pages', $wpId, $isDraft);
  } elseif ($entity === 'product_categories' && $explicit !== '') {
    $add($explicit, 'product_categories', $wpId, false);
  }
}

function fi_wpm_build_live_url_cache(string $root): array {
  $siteRoot = rtrim(str_replace('\\', '/', $root), '/');
  $shopOn = !function_exists('fi_module_enabled') || fi_module_enabled('shop', $root);
  $usersOn = !function_exists('fi_module_enabled') || fi_module_enabled('users', $root);
  $blogOn = !function_exists('fi_module_enabled') || fi_module_enabled('blog', $root);

  $pubProducts = [];
  if ($shopOn && function_exists('fi_db_is_sql') && fi_db_is_sql($root)) {
    try {
      $pdo = fi_db($root);
      if ($pdo !== null) {
        $t = fi_db_table('shop_products', $root);
        $rows = $pdo->query("SELECT slug FROM {$t} WHERE status = 'published'")?->fetchAll(PDO::FETCH_COLUMN);
        foreach (is_array($rows) ? $rows : [] as $sl) {
          $sl = trim((string)$sl);
          if ($sl !== '') $pubProducts[$sl] = true;
        }
      }
    } catch (Throwable $e) {}
  }

  $pages = [];
  if (function_exists('fi_pages_read')) {
    foreach (fi_pages_read($root)['pages'] ?? [] as $pg) {
      if (!is_array($pg)) continue;
      $u = fi_wpm_audit_norm_legacy_path((string)($pg['url'] ?? ''));
      $f = trim((string)($pg['file'] ?? ''));
      if ($u !== '' && ($f === '' || is_file($siteRoot . '/' . ltrim($f, '/')))) $pages[$u] = true;
    }
  }

  $redirects = [];
  if (function_exists('fi_seo_read')) {
    foreach (fi_seo_read($root)['redirects'] ?? [] as $r) {
      if (!is_array($r)) continue;
      $from = function_exists('fi_seo_normalize_redirect_from') ? fi_seo_normalize_redirect_from((string)($r['from'] ?? '')) : trim((string)($r['from'] ?? ''));
      $to = function_exists('fi_seo_normalize_redirect_to') ? fi_seo_normalize_redirect_to((string)($r['to'] ?? '')) : trim((string)($r['to'] ?? ''));
      if ($from === null || $to === null || $from === '' || $to === '') continue;
      $key = function_exists('fi_seo_redirect_canonical_key') ? fi_seo_redirect_canonical_key($from) : $from;
      $redirects[$key] = ['from' => $from, 'to' => $to, 'code' => ((int)($r['code'] ?? 301)) === 302 ? 302 : 301];
    }
  }

  return [
    'site_root' => $siteRoot,
    'shop_on' => $shopOn,
    'users_on' => $usersOn,
    'blog_on' => $blogOn,
    'published_products' => $pubProducts,
    'pages' => $pages,
    'redirects' => $redirects,
  ];
}

function fi_wpm_live_url_exists(string $rawUrl, array $cache): bool {
  $rawUrl = trim($rawUrl);
  if ($rawUrl === '') return false;
  if (preg_match('#^https?://#i', $rawUrl)) return true;
  if (preg_match('#^/?\?(?:p|page_id|post_type)=#i', $rawUrl)) return false;

  $pathOnly = explode('?', explode('#', $rawUrl, 2)[0], 2)[0];
  $norm = fi_wpm_audit_norm_legacy_path($pathOnly);
  if ($norm === '' || str_contains($norm, '..')) return false;

  $sr = $cache['site_root'];
  if ($norm === '/') return is_file($sr . '/index.html') || is_file($sr . '/index.php') || isset($cache['pages']['/']);
  if (preg_match('#^/(admin|api|storage|config|backups)(/|$)#i', $norm)) return false;

  if ($cache['shop_on'] && in_array($norm, ['/shop', '/cart', '/checkout', '/track'], true)) return true;
  if ($cache['users_on'] && $norm === '/account') return true;

  if (preg_match('#^/product/([^/]+)$#u', $norm, $m)) {
    return $cache['shop_on'] && (is_file($sr . '/product/' . $m[1] . '/index.html') || isset($cache['published_products'][$m[1]]));
  }
  if ($norm === '/blog') return $cache['blog_on'] && (is_file($sr . '/blog/index.html') || is_file($sr . '/blog.html'));
  if (preg_match('#^/blog/([^/]+)$#u', $norm, $m)) return $cache['blog_on'] && is_file($sr . '/blog/' . $m[1] . '/index.html');

  if (isset($cache['pages'][$norm])) return true;
  $rel = ltrim($norm, '/');
  return is_file($sr . '/' . $rel . '/index.html') || is_file($sr . '/' . $rel . '.html')
    || (str_ends_with(strtolower($rel), '.html') && is_file($sr . '/' . $rel));
}

function fi_wpm_audit_all_legacy_urls(array $job, string $root = FASTILIE_ROOT): array {
  $cache = fi_wpm_build_live_url_cache($root);
  $siteHash = (string)($job['site_hash'] ?? '');
  $entries = [];
  $seenMapped = [];

  $push = static function (string $rawUrl, string $entity, string $wpId = '', bool $isDraft = false) use (&$entries): void {
    $norm = fi_wpm_audit_norm_legacy_path($rawUrl);
    if ($norm === '' || $norm === '/') return;
    if (!isset($entries[$norm])) {
      $entries[$norm] = ['url' => $norm, 'entity' => $entity, 'wp_id' => $wpId, 'is_draft' => $isDraft];
    } elseif (!$isDraft && !empty($entries[$norm]['is_draft'])) {
      $entries[$norm]['is_draft'] = false;
    }
  };

  foreach (is_array($job['legacy_urls'] ?? null) ? $job['legacy_urls'] : [] as $lu) {
    if (!is_array($lu) || empty($lu['url'])) continue;
    $ent = (string)($lu['entity'] ?? 'unknown');
    $wid = (string)($lu['wp_id'] ?? '');
    if ($wid !== '') $seenMapped[$ent . ':' . $wid] = true;
    $push((string)$lu['url'], $ent, $wid, !empty($lu['is_draft']));
  }

  if ($siteHash !== '' && function_exists('fi_wpm_map_list')) {
    foreach (['products' => '/product/', 'posts' => '/blog/', 'pages' => '/'] as $ent => $pfx) {
      foreach (fi_wpm_map_list($siteHash, $ent, $root) as $wid => $rec) {
        if (isset($seenMapped[$ent . ':' . $wid])) continue;
        $sl = trim((string)($rec['extra']['slug'] ?? ''));
        if ($sl !== '') $push($pfx . ltrim($sl, '/') . '/', $ent, (string)$wid, $ent === 'pages' && !empty($rec['extra']['draft']));
      }
    }
    foreach (fi_wpm_map_list($siteHash, 'redirects', $root) as $wid => $rec) {
      $from = trim((string)($rec['fastilie_id'] ?? ''));
      if ($from !== '') $push($from, 'redirects', (string)$wid, false);
    }
  }
  foreach ($cache['redirects'] as $rule) { $push((string)$rule['from'], 'redirects', '', false); }

  $counts = [
    'same_url' => 0, 'redirect_301' => 0, 'draft' => 0,
    'missing_404' => 0, 'broken_target' => 0, 'redirect_loop' => 0, 'redirect_chain' => 0, 'redirect_302' => 0,
  ];
  $broken = [];
  $allItems = [];

  foreach ($entries as $entry) {
    $url = $entry['url'];
    $row = ['url' => $url, 'entity' => $entry['entity'], 'wp_id' => $entry['wp_id'], 'status' => 'missing_404', 'ok' => false, 'http_code' => 404, 'resolved_to' => '', 'hops' => 0, 'issue' => ''];

    if (fi_wpm_live_url_exists($url, $cache)) {
      $row['status'] = 'same_url';
      $row['ok'] = true;
      $row['http_code'] = 200;
      $row['resolved_to'] = $url;
    } else {
      $first = function_exists('fi_seo_resolve_redirect') ? fi_seo_resolve_redirect($url, $root) : null;
      if ($first !== null) {
        $startKey = function_exists('fi_seo_redirect_canonical_key') ? fi_seo_redirect_canonical_key($url) : $url;
        $visited = [$startKey => true];
        $cur = (string)$first['to'];
        $firstCode = (int)($first['code'] ?? 301);
        $hasNon301 = ($firstCode !== 301);
        $hops = 1;
        $loop = false;
        while ($hops <= 6 && str_starts_with($cur, '/')) {
          $ck = function_exists('fi_seo_redirect_canonical_key') ? fi_seo_redirect_canonical_key(explode('?', explode('#', $cur, 2)[0], 2)[0]) : $cur;
          if (isset($visited[$ck])) { $loop = true; break; }
          if (!isset($cache['redirects'][$ck])) break;
          $visited[$ck] = true;
          if ((int)($cache['redirects'][$ck]['code'] ?? 301) !== 301) $hasNon301 = true;
          $cur = (string)$cache['redirects'][$ck]['to'];
          $hops++;
        }
        $row['resolved_to'] = $cur;
        $row['hops'] = $hops;
        if ($loop) {
          $row['status'] = 'redirect_loop'; $row['http_code'] = $firstCode; $row['issue'] = 'حلقه ریدایرکت (Redirect Loop)';
        } elseif ($hops > 3) {
          $row['status'] = 'redirect_chain'; $row['http_code'] = $firstCode; $row['issue'] = 'زنجیره طولانی ریدایرکت (بیش از ۳ گام)';
        } elseif (!fi_wpm_live_url_exists($cur, $cache)) {
          $row['status'] = 'broken_target'; $row['http_code'] = 404; $row['issue'] = 'مقصد ریدایرکت در فستی‌لای وجود ندارد (۴۰۴)';
        } elseif ($hasNon301) {
          $row['status'] = 'redirect_302'; $row['http_code'] = 302; $row['issue'] = 'ریدایرکت موقت ۳۰۲ به‌جای ریدایرکت دائمی ۳۰۱';
        } else {
          $row['status'] = 'redirect_301'; $row['ok'] = true; $row['http_code'] = 301;
        }
      } elseif (!empty($entry['is_draft'])) {
        $row['status'] = 'draft'; $row['ok'] = true; $row['http_code'] = 0; $row['issue'] = 'پیش‌نویس / منتشرنشده';
      } else {
        $row['issue'] = 'آدرس قدیمی در فستی‌لای فعال نیست و ریدایرکت ۳۰۱ ندارد (۴۰۴)';
      }
    }

    $counts[$row['status']] = ($counts[$row['status']] ?? 0) + 1;
    if (!$row['ok']) $broken[] = $row;
    $allItems[] = $row;
  }

  usort($allItems, static fn(array $a, array $b): int => ((int)$a['ok']) <=> ((int)$b['ok']));
  $total = count($allItems);
  return [
    'ok' => (count($broken) === 0),
    'total' => $total,
    'ok_count' => $counts['same_url'] + $counts['redirect_301'],
    'same_url_count' => $counts['same_url'],
    'redirect_301_count' => $counts['redirect_301'],
    'draft_count' => $counts['draft'],
    'broken_count' => count($broken),
    'counts_by_status' => $counts,
    'broken_items' => array_slice($broken, 0, 500),
    'items' => array_slice($allItems, 0, 500),
    'truncated' => ($total > 500),
  ];
}
