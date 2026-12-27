<?php
declare(strict_types=1);

/**
 * Fastilie Media Hub v2 — Comprehensive Usage Scanner (8 Sources), Deep-Links & Orphan Detection.
 */

/** List all user-editable static HTML pages (root + 1-level subdirs, excluding system/runtime dirs). */
function fi_media_list_html_pages(string $root): array {
  $root = rtrim($root, '/');
  $skip = ['admin', 'api', 'assets', 'modules', 'storage', 'uploads', 'tests', 'vendor', '.git', 'node_modules'];
  $pages = [];
  foreach (glob($root . '/*.html') ?: [] as $f) {
    if (is_file($f)) $pages[] = ['path' => $f, 'rel' => basename($f), 'slug' => preg_replace('/\.html$/i', '', basename($f))];
  }
  foreach (glob($root . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
    $base = basename($dir);
    if (in_array(strtolower($base), $skip, true) || str_starts_with($base, '.')) continue;
    foreach (glob($dir . '/*.html') ?: [] as $f) {
      if (!is_file($f)) continue;
      $rel = $base . '/' . basename($f);
      $pages[] = ['path' => $f, 'rel' => $rel, 'slug' => preg_replace('/\.html$/i', '', $rel)];
    }
  }
  return $pages;
}

/** Collect all site CSS files that may reference media URLs. */
function fi_media_list_css_files(string $root): array {
  $root = rtrim($root, '/');
  $out = [];
  foreach (glob($root . '/*.css') ?: [] as $f) { if (is_file($f)) $out[] = $f; }
  foreach (glob($root . '/assets/custom*.css') ?: [] as $f) { if (is_file($f)) $out[] = $f; }
  return $out;
}

/** Build a single normalized reference blob across all 8 site sources (O(1) disk scan for orphan filtering). */
function fi_media_build_reference_corpus(string $root = FASTILIE_ROOT): string {
  $root = rtrim($root, '/');
  $parts = [];

  if (function_exists('fi_db_is_sql') && fi_db_is_sql($root)) {
    try {
      $pdo = fi_db($root);
      if ($pdo !== null) {
        $tProd = fi_db_table('shop_products', $root);
        foreach ($pdo->query("SELECT image, gallery_json, description FROM {$tProd}")->fetchAll() as $r) {
          $parts[] = (string)($r['image'] ?? '') . ' ' . (string)($r['gallery_json'] ?? '') . ' ' . (string)($r['description'] ?? '');
        }
      }
    } catch (Throwable $e) {}
  }

  foreach (glob($root . '/storage/modules/blog/*.json') ?: [] as $bf) { $parts[] = (string)@file_get_contents($bf); }
  foreach (glob($root . '/storage/modules/campaigns/*.json') ?: [] as $cf) { $parts[] = (string)@file_get_contents($cf); }
  foreach (fi_media_list_html_pages($root) as $pg) { $parts[] = (string)@file_get_contents($pg['path']); }
  foreach (glob($root . '/storage/partials/*') ?: [] as $pf) { if (is_file($pf)) $parts[] = (string)@file_get_contents($pf); }
  if (is_file($root . '/storage/settings.json')) $parts[] = (string)@file_get_contents($root . '/storage/settings.json');
  if (is_file($root . '/storage/content.json')) $parts[] = (string)@file_get_contents($root . '/storage/content.json');
  foreach (fi_media_list_css_files($root) as $cs) { $parts[] = (string)@file_get_contents($cs); }

  return str_replace('\\/', '/', implode("\n", $parts));
}

/** Return map [media_id => true] for items currently referenced anywhere across all 8 site sources. */
function fi_media_used_ids_map(array $items, string $root = FASTILIE_ROOT): array {
  if (!$items) return [];
  $corpus = fi_media_build_reference_corpus($root);
  if ($corpus === '') return [];
  $used = [];
  foreach ($items as $it) {
    $id = (string)($it['id'] ?? '');
    $url = (string)($it['url'] ?? '');
    $thumb = (string)($it['thumb_url'] ?? '');
    if ($id === '' || $url === '') continue;
    if (str_contains($corpus, $url) || ($thumb !== '' && $thumb !== $url && str_contains($corpus, $thumb))) {
      $used[$id] = true;
    }
  }
  return $used;
}

/** Inspect where a media file (by ID or URL) is referenced across all 8 site sources with real deep-links. */
function fi_media_usage(string $idOrUrl, string $root = FASTILIE_ROOT): array {
  $root = rtrim($root, '/');
  $q = trim($idOrUrl);
  if ($q === '') return ['ok' => false, 'error' => 'missing_id', 'usages' => []];
  $url = str_starts_with($q, '/') ? $q : '';
  $thumb = '';
  if ($url === '') {
    foreach (fi_media_read_index($root) as $it) {
      if ((string)($it['id'] ?? '') === $q) {
        $url = (string)($it['url'] ?? '');
        $thumb = (string)($it['thumb_url'] ?? '');
        break;
      }
    }
  }
  if ($url === '') return ['ok' => false, 'error' => 'not_found', 'usages' => []];

  $refs = [];
  $has = static function (string $hay) use ($url, $thumb): bool {
    if ($hay === '') return false;
    $norm = str_replace('\\/', '/', $hay);
    return str_contains($norm, $url) || ($thumb !== '' && $thumb !== $url && str_contains($norm, $thumb));
  };

  // 1. Shop products (deep-link to exact product drawer)
  if (function_exists('fi_db_is_sql') && fi_db_is_sql($root)) {
    try {
      $pdo = fi_db($root);
      if ($pdo !== null) {
        $tProd = fi_db_table('shop_products', $root);
        $rows = $pdo->query("SELECT id, title, image, gallery_json, description FROM {$tProd}")->fetchAll();
        foreach ($rows as $r) {
          if ($has((string)($r['image'] ?? '') . ' ' . (string)($r['gallery_json'] ?? '') . ' ' . (string)($r['description'] ?? ''))) {
            $pid = urlencode((string)$r['id']);
            $refs[] = [
              'type' => 'shop',
              'label' => 'محصول فروشگاه',
              'title' => (string)($r['title'] ?? ('#' . $r['id'])),
              'href' => '/modules/shop/admin.php?tab=products&edit=' . $pid,
            ];
          }
        }
      }
    } catch (Throwable $e) {}
  }

  // 2. Blog posts (deep-link to exact post editor)
  foreach (glob($root . '/storage/modules/blog/*.json') ?: [] as $bf) {
    $raw = (string)@file_get_contents($bf);
    if (!$has($raw)) continue;
    $dec = json_decode($raw, true);
    $posts = is_array($dec['posts'] ?? null) ? $dec['posts'] : (is_array($dec) ? $dec : []);
    $matched = false;
    foreach ($posts as $p) {
      if (!is_array($p)) continue;
      if ($has(json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '')) {
        $editId = (string)($p['id'] ?? $p['slug'] ?? '');
        $refs[] = [
          'type' => 'blog',
          'label' => 'مقاله وبلاگ',
          'title' => (string)($p['title'] ?? basename($bf)),
          'href' => '/modules/blog/admin.php' . ($editId !== '' ? ('?edit=' . urlencode($editId)) : ''),
        ];
        $matched = true;
      }
    }
    if (!$matched) $refs[] = ['type' => 'blog', 'label' => 'وبلاگ', 'title' => basename($bf), 'href' => '/modules/blog/admin.php'];
  }

  // 3. Campaigns (deep-link to exact campaign editor)
  foreach (glob($root . '/storage/modules/campaigns/*.json') ?: [] as $cf) {
    $raw = (string)@file_get_contents($cf);
    if (!$has($raw)) continue;
    $dec = json_decode($raw, true);
    $list = is_array($dec['campaigns'] ?? null) ? $dec['campaigns'] : (is_array($dec) ? $dec : []);
    $matched = false;
    foreach ($list as $c) {
      if (!is_array($c)) continue;
      if ($has(json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '')) {
        $cid = (string)($c['id'] ?? '');
        $refs[] = [
          'type' => 'campaigns',
          'label' => 'بنر / کمپین',
          'title' => (string)($c['title'] ?? basename($cf)),
          'href' => '/modules/campaigns/admin.php' . ($cid !== '' ? ('?edit=' . urlencode($cid)) : ''),
        ];
        $matched = true;
      }
    }
    if (!$matched) $refs[] = ['type' => 'campaigns', 'label' => 'کمپین', 'title' => basename($cf), 'href' => '/modules/campaigns/admin.php'];
  }

  // 4. ALL static HTML pages (deep-link to page slug)
  foreach (fi_media_list_html_pages($root) as $pg) {
    if ($has((string)@file_get_contents($pg['path']))) {
      $refs[] = [
        'type' => 'pages',
        'label' => 'برگه سایت',
        'title' => $pg['rel'],
        'href' => '/admin/site.php?tab=pages&slug=' . urlencode($pg['slug']),
      ];
    }
  }

  // 5. Global Partials
  foreach (glob($root . '/storage/partials/*') ?: [] as $pf) {
    if (is_file($pf) && $has((string)@file_get_contents($pf))) {
      $refs[] = ['type' => 'partials', 'label' => 'بخش سراسری', 'title' => basename($pf), 'href' => '/admin/site.php?tab=partials'];
    }
  }

  // 6. Site Settings (logo, favicon, OG image)
  if (is_file($root . '/storage/settings.json') && $has((string)@file_get_contents($root . '/storage/settings.json'))) {
    $refs[] = ['type' => 'settings', 'label' => 'تنظیمات سایت', 'title' => 'لوگو / فاوآیکون / سئو', 'href' => '/admin/system.php?tab=seo'];
  }

  // 7. Visual Editor content.json
  if (is_file($root . '/storage/content.json') && $has((string)@file_get_contents($root . '/storage/content.json'))) {
    $refs[] = ['type' => 'pages', 'label' => 'محتوای بصری', 'title' => 'ویرایشگر بصری سایت', 'href' => '/admin/visual-editor.php'];
  }

  // 8. Site CSS files
  foreach (fi_media_list_css_files($root) as $cs) {
    if ($has((string)@file_get_contents($cs))) {
      $refs[] = ['type' => 'css', 'label' => 'استایل سایت', 'title' => basename($cs), 'href' => '/admin/site.php?tab=pages'];
    }
  }

  return ['ok' => true, 'url' => $url, 'count' => count($refs), 'usages' => $refs];
}

/** Check usage for a batch of media IDs before bulk delete. */
function fi_media_usage_bulk(array $ids, string $root = FASTILIE_ROOT): array {
  $cleanIds = array_values(array_unique(array_filter(array_map(static fn($x) => trim((string)$x), $ids))));
  if (!$cleanIds) return ['ok' => true, 'in_use_count' => 0, 'items' => []];
  $all = fi_media_read_index($root);
  $byId = [];
  foreach ($all as $it) { $byId[(string)($it['id'] ?? '')] = $it; }
  $targets = [];
  foreach ($cleanIds as $id) { if (isset($byId[$id])) $targets[] = $byId[$id]; }
  $usedMap = fi_media_used_ids_map($targets, $root);
  $inUse = [];
  foreach ($targets as $it) {
    $id = (string)$it['id'];
    if (!isset($usedMap[$id])) continue;
    $u = fi_media_usage($id, $root);
    $inUse[] = ['id' => $id, 'filename' => (string)($it['filename'] ?? $id), 'count' => (int)($u['count'] ?? 0), 'usages' => $u['usages'] ?? []];
  }
  return ['ok' => true, 'in_use_count' => count($inUse), 'items' => $inUse];
}
