<?php
declare(strict_types=1);

/**
 * Collections Module Bootstrap — registers SEO sync & sitemap hooks.
 */
if (!function_exists('fi_collections_rebuild_static')) {
  require_once __DIR__ . '/collections-core.php';
}

if (function_exists('fi_on')) {
  fi_on('seo.sync_all', static function (array $ctx): array {
    $root = is_string($ctx['root'] ?? null) && $ctx['root'] !== '' ? $ctx['root'] : FASTILIE_ROOT;
    $res = fi_collections_rebuild_static(null, $root);
    return [
      'module' => 'collections',
      'ok' => !empty($res['ok']),
      'built_pages' => (int)($res['built_pages'] ?? 0),
    ];
  }, 10);
}

if (function_exists('fi_filter_add')) {
  fi_filter_add('seo.sitemap_urls', static function ($urls, array $ctx): array {
    if (!is_array($urls)) $urls = [];
    $root = is_string($ctx['root'] ?? null) && $ctx['root'] !== '' ? $ctx['root'] : FASTILIE_ROOT;
    $baseUrl = rtrim((string)($ctx['base_url'] ?? ''), '/');
    $pageSeo = is_array($ctx['page_seo'] ?? null) ? $ctx['page_seo'] : [];

    foreach (fi_collections_schemas_read($root) as $sc) {
      $cSlug = $sc['slug'];
      $pubItems = fi_collections_items_list($cSlug, ['status' => 'published'], $root);
      if (!$pubItems) continue;

      $idxPath = '/' . rawurlencode($cSlug) . '/';
      if (!isset($urls[$idxPath]) && empty($pageSeo[$idxPath]['noindex'])) {
        $urls[$idxPath] = [
          'loc' => $baseUrl . $idxPath,
          'lastmod' => gmdate('Y-m-d'),
          'priority' => '0.8',
        ];
      }

      if (!empty($sc['has_detail_page'])) {
        foreach ($pubItems as $it) {
          $iSlug = (string)($it['slug'] ?? '');
          if (!fi_collections_valid_item_slug($iSlug)) continue;
          $pPath = '/' . rawurlencode($cSlug) . '/' . rawurlencode($iSlug) . '/';
          if (!empty($pageSeo[$pPath]['noindex'])) continue;
          $lastmod = substr((string)($it['updated_at'] ?? $it['date'] ?? gmdate('Y-m-d')), 0, 10);
          $urls[$pPath] = [
            'loc' => $baseUrl . $pPath,
            'lastmod' => $lastmod !== '' ? $lastmod : gmdate('Y-m-d'),
            'priority' => '0.7',
          ];
        }
      }
    }
    return $urls;
  }, 10);
}
