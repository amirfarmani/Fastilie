<?php
declare(strict_types=1);

/**
 * Shop Module Bootstrap — contributes published /product/<slug>/ URLs to sitemap.xml via hooks.php.
 */
if (function_exists('fi_filter_add')) {
  fi_filter_add('seo.sitemap_urls', static function ($urls, array $ctx): array {
    if (!is_array($urls)) $urls = [];
    $root = is_string($ctx['root'] ?? null) && $ctx['root'] !== '' ? $ctx['root'] : FASTILIE_ROOT;
    $baseUrl = rtrim((string)($ctx['base_url'] ?? ''), '/');
    $pageSeo = is_array($ctx['page_seo'] ?? null) ? $ctx['page_seo'] : [];

    // 1. SQL-backed Shop products (SQLite / MySQL)
    if (function_exists('fi_db_is_sql') && fi_db_is_sql($root)) {
      $pdo = fi_db($root);
      if ($pdo !== null) {
        $tProd = fi_db_table('shop_products', $root);
        try {
          $st = $pdo->query("SELECT slug, updated_at FROM {$tProd} WHERE status = 'published' ORDER BY id DESC LIMIT 2000");
          foreach ($st->fetchAll() ?: [] as $pr) {
            $ps = trim((string)($pr['slug'] ?? ''));
            if ($ps === '') continue;
            $pp = '/' . (function_exists('fi_route_base') ? fi_route_base('product', $root) : 'product') . '/' . rawurlencode($ps) . '/';
            $rawPp = '/' . (function_exists('fi_route_base') ? fi_route_base('product', $root) : 'product') . '/' . $ps . '/';
            if (!empty($pageSeo[$pp]['noindex']) || !empty($pageSeo[$rawPp]['noindex'])) continue;
            $urls[$pp] = [
              'loc' => $baseUrl . $pp,
              'lastmod' => !empty($pr['updated_at']) ? substr((string)$pr['updated_at'], 0, 10) : gmdate('Y-m-d'),
              'priority' => '0.8',
            ];
          }
        } catch (Throwable $e) {
          // Table may not exist yet on fresh install
        }
      }
      return $urls;
    }

    // 2. JSON-backed fallback (if storage/modules/shop/products.json exists)
    $jsonFile = rtrim($root, '/') . '/storage/modules/shop/products.json';
    if (is_file($jsonFile)) {
      $raw = json_decode((string)@file_get_contents($jsonFile), true);
      $items = is_array($raw['products'] ?? null) ? $raw['products'] : (is_array($raw) ? $raw : []);
      foreach ($items as $pr) {
        if (!is_array($pr) || (string)($pr['status'] ?? '') !== 'published') continue;
        $ps = trim((string)($pr['slug'] ?? ''));
        if ($ps === '') continue;
        $pp = '/' . (function_exists('fi_route_base') ? fi_route_base('product', $root) : 'product') . '/' . rawurlencode($ps) . '/';
        $rawPp = '/' . (function_exists('fi_route_base') ? fi_route_base('product', $root) : 'product') . '/' . $ps . '/';
        if (!empty($pageSeo[$pp]['noindex']) || !empty($pageSeo[$rawPp]['noindex'])) continue;
        $urls[$pp] = [
          'loc' => $baseUrl . $pp,
          'lastmod' => !empty($pr['updated_at']) ? substr((string)$pr['updated_at'], 0, 10) : gmdate('Y-m-d'),
          'priority' => '0.8',
        ];
      }
    }

    return $urls;
  }, 20);
}
