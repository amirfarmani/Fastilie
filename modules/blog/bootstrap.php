<?php
declare(strict_types=1);

/**
 * Blog Module Bootstrap — registers SEO sync & sitemap hooks via hooks.php.
 */
if (!function_exists('fi_blog_rebuild_static')) { require_once __DIR__ . '/lib.php'; }

if (function_exists('fi_on')) {
  fi_on('seo.sync_all', static function (array $ctx): array {
    $root = is_string($ctx['root'] ?? null) && $ctx['root'] !== '' ? $ctx['root'] : FASTILIE_ROOT;
    $res = fi_blog_rebuild_static($root);
    return [
      'module' => 'blog',
      'ok' => !empty($res['ok']),
      'published_posts' => (int)($res['published_posts'] ?? 0),
      'skipped' => is_array($res['skipped'] ?? null) ? $res['skipped'] : [],
      'error' => (string)($res['error'] ?? ''),
    ];
  }, 10);
}

if (function_exists('fi_filter_add')) {
  fi_filter_add('seo.sitemap_urls', static function ($urls, array $ctx): array {
    if (!is_array($urls)) $urls = [];
    $root = is_string($ctx['root'] ?? null) && $ctx['root'] !== '' ? $ctx['root'] : FASTILIE_ROOT;
    $baseUrl = rtrim((string)($ctx['base_url'] ?? ''), '/');
    $pageSeo = is_array($ctx['page_seo'] ?? null) ? $ctx['page_seo'] : [];

    $blogData = fi_blog_data_read($root);
    $posts = is_array($blogData['posts'] ?? null) ? $blogData['posts'] : [];
    if (empty($posts)) return $urls;

    $hasPublished = false;
    foreach ($posts as $post) {
      if (!is_array($post) || ($post['status'] ?? '') !== 'published') continue;
      $pslug = fi_blog_normalize_slug((string)($post['slug'] ?? ''));
      if (!fi_blog_valid_slug($pslug)) continue;
      $hasPublished = true;
      $pMode = fi_blog_valid_permalink_mode((string)($blogData['permalink_mode'] ?? 'prefix'));
      $pPath = fi_blog_post_path($post, $pMode, $root, true);
      $rawPath = fi_blog_post_path($post, $pMode, $root, false);
      if (!empty($pageSeo[$pPath]['noindex']) || !empty($pageSeo[$rawPath]['noindex'])) continue;
      $lastmod = substr((string)($post['updated_at'] ?? $post['published_at'] ?? $post['created_at'] ?? gmdate('c')), 0, 10);
      $urls[$pPath] = [
        'loc' => $baseUrl . $pPath,
        'lastmod' => $lastmod !== '' ? $lastmod : gmdate('Y-m-d'),
        'priority' => '0.7',
      ];
    }

    $blogIdxPath = '/' . (function_exists('fi_route_base') ? fi_route_base('blog', $root) : 'blog') . '/';
    if ($hasPublished && !isset($urls[$blogIdxPath]) && empty($pageSeo[$blogIdxPath]['noindex'])) {
      $urls[$blogIdxPath] = [
        'loc' => $baseUrl . $blogIdxPath,
        'lastmod' => gmdate('Y-m-d'),
        'priority' => '0.8',
      ];
    }

    return $urls;
  }, 10);
}
