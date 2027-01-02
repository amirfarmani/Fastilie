<?php
declare(strict_types=1);

/**
 * WordPress Content, Elementor Pages, Blog, Comments, SEO & 301 Redirects Importer.
 */

if (!function_exists('fi_page_save') && is_file(FASTILIE_ROOT . '/page-manager.php')) {
  require_once FASTILIE_ROOT . '/page-manager.php';
}
if (!function_exists('fi_seo_save_page') && is_file(FASTILIE_ROOT . '/seo-manager.php')) {
  require_once FASTILIE_ROOT . '/seo-manager.php';
}
// reviews-core.php lazy-loaded inside fi_wpm_import_comment() only when reviews module is enabled.

function fi_wpm_import_blog_taxonomy(string $entityType, array $item, array &$job, string $root = FASTILIE_ROOT): array {
  $wpId = trim((string)($item['id'] ?? ''));
  $name = trim((string)($item['name'] ?? ''));
  $siteHash = (string)($job['site_hash'] ?? '');
  $policy = (string)($job['options']['conflict_policy'] ?? 'skip');

  if ($wpId === '' || $name === '') {
    return ['status' => 'failed', 'error' => 'شناسه یا نام دسته‌بندی/برچسب وبلاگ خالی است.'];
  }
  $existing = fi_wpm_map_get($siteHash, $entityType, $wpId, $root);
  if ($existing !== null && $policy === 'skip') {
    return ['status' => 'skipped', 'fastilie_id' => $existing['fastilie_id']];
  }
  $fid = $existing !== null ? (string)$existing['fastilie_id'] : ($entityType . '_' . $wpId);
  fi_wpm_map_set($siteHash, $entityType, $wpId, $fid, [
    'name' => $name,
    'slug' => trim((string)($item['slug'] ?? '')),
  ], $root);
  return ['status' => $existing !== null ? 'updated' : 'created', 'fastilie_id' => $fid];
}

function fi_wpm_import_post(array $item, array &$job, string $root = FASTILIE_ROOT): array {
  $wpId = trim((string)($item['id'] ?? ''));
  $title = trim((string)($item['title'] ?? ''));
  $siteHash = (string)($job['site_hash'] ?? '');
  $policy = (string)($job['options']['conflict_policy'] ?? 'skip');

  if ($wpId === '' || $title === '') {
    return ['status' => 'failed', 'error' => 'شناسه یا عنوان نوشته وبلاگ خالی است.'];
  }
  $blogLib = rtrim($root, '/') . '/modules/blog/lib.php';
  if (!is_file($blogLib)) { $blogLib = FASTILIE_ROOT . '/modules/blog/lib.php'; }
  if (!function_exists('fi_blog_data_read') && is_file($blogLib)) {
    require_once $blogLib;
  }

  $existing = fi_wpm_map_get($siteHash, 'posts', $wpId, $root);
  if ($existing !== null && $policy === 'skip') {
    $mappedFid = (string)($existing['fastilie_id'] ?? '');
    $existsLive = false;
    if ($mappedFid !== '' && function_exists('fi_blog_data_read')) {
      $curBlog = fi_blog_data_read($root);
      foreach (is_array($curBlog['posts'] ?? null) ? $curBlog['posts'] : [] as $cp) {
        if (is_array($cp) && (string)($cp['id'] ?? '') === $mappedFid) {
          $existsLive = true;
          break;
        }
      }
    }
    if ($existsLive) {
      // Heal missing cover or unrewritten WP media URLs on already-imported post
      $healedCover = fi_wpm_resolve_media_url($siteHash, $item['featured_media_id'] ?? '', $root);
      $healMap = is_array($job['url_map'] ?? null) ? $job['url_map'] : [];
      if ($siteHash !== '' && function_exists('fi_wpm_map_list')) {
        foreach (fi_wpm_map_list($siteHash, 'media', $root) as $mRow) {
          $su = trim((string)($mRow['extra']['source_url'] ?? ''));
          $nu = trim((string)($mRow['extra']['url'] ?? ''));
          if ($su !== '' && $nu !== '' && !isset($healMap[$su])) $healMap[$su] = $nu;
        }
      }
      if (($healedCover !== '' || $healMap) && function_exists('fi_blog_data_read') && function_exists('fi_blog_data_write')) {
        $bData = fi_blog_data_read($root);
        $bChanged = false;
        foreach ($bData['posts'] as $bIdx => $bPost) {
          if (!is_array($bPost) || (string)($bPost['id'] ?? '') !== $mappedFid) continue;
          if ($healedCover !== '' && trim((string)($bPost['cover'] ?? '')) === '') {
            $bData['posts'][$bIdx]['cover'] = $healedCover;
            $bChanged = true;
          }
          if ($healMap && !empty($bPost['content']) && is_string($bPost['content'])) {
            $rew = fi_wpm_rewrite_media_urls($bPost['content'], $healMap);
            if ($rew !== $bPost['content']) {
              $bData['posts'][$bIdx]['content'] = $rew;
              $bChanged = true;
            }
          }
          break;
        }
        if ($bChanged) {
          fi_blog_data_write($bData, $root);
        }
      }
      return ['status' => 'skipped', 'fastilie_id' => $mappedFid];
    }
  }

  $urlMap = is_array($job['url_map'] ?? null) ? $job['url_map'] : [];
  $rawHtml = !empty($item['rendered_html']) ? (string)$item['rendered_html'] : (string)($item['content'] ?? '');
  $cleanContent = fi_wpm_rewrite_media_urls(fi_wpm_sanitize_html($rawHtml), $urlMap);
  if (function_exists('fi_wpm_rewrite_internal_links')) {
    $rwCnt = 0;
    $cleanContent = fi_wpm_rewrite_internal_links($cleanContent, is_array($job['link_map'] ?? null) ? $job['link_map'] : [], (string)($job['site_url'] ?? ''), $rwCnt);
    if ($rwCnt > 0) { $job['rewritten_links_count'] = (int)($job['rewritten_links_count'] ?? 0) + $rwCnt; }
  }
  $cleanExcerpt = trim(strip_tags(fi_wpm_sanitize_html((string)($item['excerpt'] ?? ''))));
  $cover = fi_wpm_resolve_media_url($siteHash, $item['featured_media_id'] ?? '', $root);

  $catName = '';
  $catSlug = '';
  if (!empty($item['category_ids']) && is_array($item['category_ids'])) {
    foreach ($item['category_ids'] as $cid) {
      $cm = fi_wpm_map_get($siteHash, 'categories', (string)$cid, $root);
      if ($cm !== null && !empty($cm['extra']['name'])) {
        $catName = (string)$cm['extra']['name'];
        $catSlug = trim((string)($cm['extra']['slug'] ?? ''));
        if ($catSlug !== '' && str_contains($catSlug, '%')) {
          $decCs = rawurldecode($catSlug);
          if (mb_check_encoding($decCs, 'UTF-8')) $catSlug = trim($decCs);
        }
        break;
      }
    }
  }
  $tagNames = [];
  if (!empty($item['tag_ids']) && is_array($item['tag_ids'])) {
    foreach ($item['tag_ids'] as $tid) {
      $tm = fi_wpm_map_get($siteHash, 'tags', (string)$tid, $root);
      if ($tm !== null && !empty($tm['extra']['name'])) {
        $tagNames[] = (string)$tm['extra']['name'];
      }
    }
  }

  $slug = trim((string)($item['slug'] ?? ''));
  if ($slug !== '' && str_contains($slug, '%')) {
    $decSlug = rawurldecode($slug);
    if (mb_check_encoding($decSlug, 'UTF-8')) { $slug = trim($decSlug); }
  }
  if ($slug === '' && function_exists('fi_slugify')) {
    $slug = fi_slugify($title);
  }
  if ($slug === '') {
    $slug = 'post-' . $wpId;
  }
  $rawSt = strtolower(trim((string)($item['status'] ?? 'publish')));
  $status = ($rawSt === 'publish' || $rawSt === 'published') ? 'published' : 'draft';
  $postId = $existing !== null ? (string)$existing['fastilie_id'] : ('wp_' . substr(hash('sha256', $siteHash . '_post_' . $wpId), 0, 12));

  $blogDir = rtrim($root, '/') . '/storage/modules/blog';
  if (!is_dir($blogDir)) {
    @mkdir($blogDir, 0750, true);
  }
  $blogFile = $blogDir . '/data.json';

  $createdAt = (string)($item['created_at'] ?? gmdate('c'));
  $record = [
    'id' => $postId,
    'title' => $title,
    'slug' => $slug,
    'excerpt' => $cleanExcerpt,
    'content' => $cleanContent,
    'cover' => $cover,
    'category' => $catName,
    'category_slug' => $catSlug,
    'source_path' => trim((string)($item['permalink_path'] ?? ($item['permalink'] ?? ($item['url'] ?? '')))),
    'tags' => $tagNames,
    'author' => trim((string)($item['author_name'] ?? 'مدیر سایت')),
    'status' => $status,
    'published_at' => $status === 'published' ? (string)($item['published_at'] ?? $createdAt) : '',
    'created_at' => $createdAt,
    'updated_at' => (string)($item['updated_at'] ?? $createdAt),
  ];

  $writeOk = false;
  $writeFn = static function () use ($blogFile, $record, $postId, $root, &$writeOk): void {
    $data = function_exists('fi_blog_data_read')
      ? fi_blog_data_read($root)
      : (is_file($blogFile) ? json_decode((string)@file_get_contents($blogFile), true) : []);
    if (!is_array($data)) {
      $data = [];
    }
    $data['title'] = (string)($data['title'] ?? 'وبلاگ');
    $data['description'] = (string)($data['description'] ?? '');
    $posts = is_array($data['posts'] ?? null) ? $data['posts'] : [];
    $updated = false;
    foreach ($posts as $idx => $p) {
      if ((string)($p['id'] ?? '') === $postId) {
        $posts[$idx] = $record;
        $updated = true;
        break;
      }
    }
    if (!$updated) {
      array_unshift($posts, $record);
    }
    $data['posts'] = $posts;
    $writeOk = function_exists('fi_blog_data_write')
      ? fi_blog_data_write($data, $root)
      : fi_wpm_write_json($blogFile, $data);
  };

  if (function_exists('fi_with_lock')) {
    fi_with_lock('blog_data', $writeFn, $root);
  } else {
    $writeFn();
  }
  if (!$writeOk) {
    return ['status' => 'failed', 'error' => 'خطا در ذخیره نوشته در پایگاه‌داده وبلاگ.'];
  }

  if (!empty($item['seo']) && is_array($item['seo']) && function_exists('fi_seo_save_page')) {
    $seo = $item['seo'];
    fi_seo_save_page('/blog/' . $slug . '/', [
      'title' => (string)($seo['title'] ?? $title),
      'description' => (string)($seo['description'] ?? $cleanExcerpt),
      'canonical' => (string)($seo['canonical'] ?? ''),
      'og_image' => (string)($seo['og_image'] ?? $cover),
      'noindex' => !empty($seo['noindex']),
    ], $root, true);
  }

  if (strtolower(trim((string)($item['builder'] ?? ''))) === 'elementor' && (!empty($item['layout_tree']) || !empty($item['elementor_blocks']))) {
    $rawTree = is_array($item['layout_tree'] ?? null) ? $item['layout_tree'] : [];
    $rawBlocks = is_array($item['elementor_blocks'] ?? null) ? $item['elementor_blocks'] : [];
    $rawTok = is_array($job['design_tokens'] ?? null) ? $job['design_tokens'] : (is_array($job['manifest']['design_tokens'] ?? null) ? $job['manifest']['design_tokens'] : []);
    $cleanTok = $rawTok !== [] && function_exists('fi_wpm_rewrite_blocks_recursive') ? (array)fi_wpm_rewrite_blocks_recursive($rawTok, $urlMap) : [];
    fi_wpm_save_elementor_record([
      'wp_source_id' => $wpId, 'title' => $title, 'slug' => 'blog/' . $slug,
      'source_url' => rtrim((string)($job['site_url'] ?? ''), '/') . '/' . ltrim((string)($item['permalink_path'] ?? ''), '/'),
      'status' => $status, 'builder' => 'elementor', 'needs_layout_review' => true, 'rendered_html' => $cleanContent,
      'layout_tree' => $rawTree !== [] ? fi_wpm_rewrite_blocks_recursive($rawTree, $urlMap) : [],
      'elementor_blocks' => $rawBlocks !== [] ? fi_wpm_rewrite_blocks_recursive($rawBlocks, $urlMap) : [],
      'design_tokens' => $cleanTok, 'seo' => is_array($item['seo'] ?? null) ? $item['seo'] : [], 'saved_at' => gmdate('c'),
    ], $root);
  }
  fi_wpm_map_set($siteHash, 'posts', $wpId, $postId, ['slug' => $slug], $root);
  return ['status' => $existing !== null ? 'updated' : 'created', 'fastilie_id' => $postId];
}

function fi_wpm_import_comment(array $item, array &$job, string $root = FASTILIE_ROOT): array {
  $wpId = trim((string)($item['id'] ?? ''));
  $siteHash = (string)($job['site_hash'] ?? '');
  $policy = (string)($job['options']['conflict_policy'] ?? 'skip');

  if ($wpId === '') {
    return ['status' => 'failed', 'error' => 'شناسه دیدگاه نوشته خالی است.'];
  }
  $existing = fi_wpm_map_get($siteHash, 'comments', $wpId, $root);
  if ($existing !== null && $policy === 'skip' && trim((string)($existing['fastilie_id'] ?? '')) !== '' && (string)$existing['fastilie_id'] !== '0') {
    return ['status' => 'skipped', 'fastilie_id' => $existing['fastilie_id']];
  }
  $pm = fi_wpm_map_get($siteHash, 'posts', (string)($item['post_id'] ?? ''), $root);
  if ($pm === null) {
    return ['status' => 'skipped', 'warning' => 'نوشته مرتبط با دیدگاه یافت نشد.'];
  }
  $body = trim(strip_tags(fi_wpm_sanitize_html((string)($item['content'] ?? ''))));
  if ($body === '') {
    return ['status' => 'skipped', 'warning' => 'متن دیدگاه خالی است.'];
  }
  if (function_exists('fi_module_enabled') && !fi_module_enabled('reviews', $root)) {
    return ['status' => 'skipped', 'warning' => 'ماژول دیدگاه‌ها غیرفعال است.'];
  }
  if (!function_exists('fi_reviews_submit') && is_file(FASTILIE_ROOT . '/modules/reviews/reviews-core.php')) {
    require_once FASTILIE_ROOT . '/modules/reviews/reviews-core.php';
  }
  $res = fi_reviews_submit([
    'target_type' => 'post',
    'target_id' => (string)$pm['fastilie_id'],
    'author_name' => trim((string)($item['author_name'] ?? 'کاربر')),
    'author_contact' => trim((string)($item['author_email'] ?? '')),
    'rating' => 0,
    'body' => $body,
    'created_at' => (string)($item['created_at'] ?? ''),
  ], $root, true);

  if (empty($res['ok'])) {
    return ['status' => 'failed', 'error' => (string)($res['error'] ?? 'خطا در ثبت دیدگاه نوشته')];
  }
  $rid = (int)($res['id'] ?? ($res['review']['id'] ?? 0));
  if ($rid <= 0) {
    return ['status' => 'failed', 'error' => 'شناسه دیدگاه ثبت‌شده معتبر نیست.'];
  }
  $st = strtolower(trim((string)($item['status'] ?? '')));
  if (($st === 'approved' || $st === '1' || $st === 'approve') && function_exists('fi_reviews_moderate')) {
    fi_reviews_moderate($rid, ['status' => 'approved'], $root);
  }
  fi_wpm_map_set($siteHash, 'comments', $wpId, (string)$rid, [], $root);
  return ['status' => 'created', 'fastilie_id' => (string)$rid];
}

function fi_wpm_wrap_page_html(string $title, string $bodyHtml, array $seo = []): string {
  $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $seoTitle = trim((string)($seo['title'] ?? '')) ?: $title;
  $metaLines = [];
  if (trim((string)($seo['description'] ?? '')) !== '') {
    $metaLines[] = '<meta name="description" content="' . $e(trim((string)$seo['description'])) . '">';
  }
  if (trim((string)($seo['canonical'] ?? '')) !== '') {
    $metaLines[] = '<link rel="canonical" href="' . $e(trim((string)$seo['canonical'])) . '">';
  }
  if (!empty($seo['noindex'])) {
    $metaLines[] = '<meta name="robots" content="noindex,nofollow">';
  }
  $metaBlock = $metaLines ? (implode("\n", $metaLines) . "\n") : '';
  if (stripos($bodyHtml, '<html') !== false) {
    $out = $bodyHtml;
    if (trim((string)($seo['title'] ?? '')) !== '' && stripos($out, '</title>') !== false) {
      $out = preg_replace('#<title\b[^>]*>.*?</title>#is', '<title>' . $e($seoTitle) . '</title>', $out, 1) ?: $out;
    }
    if ($metaBlock !== '' && stripos($out, '</head>') !== false) {
      $out = preg_replace('#</head\s*>#i', $metaBlock . '</head>', $out, 1) ?: $out;
    }
    return $out;
  }
  $safeTitle = $e($seoTitle);
  return "<!doctype html>\n<html lang=\"fa\" dir=\"rtl\">\n<head>\n<meta charset=\"utf-8\">\n<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">\n<title>{$safeTitle}</title>\n{$metaBlock}</head>\n<body>\n<main class=\"fi-wp-imported-page\">\n{$bodyHtml}\n</main>\n</body>\n</html>\n";
}

function fi_wpm_import_page(array $item, array &$job, string $root = FASTILIE_ROOT): array {
  $wpId = trim((string)($item['id'] ?? ''));
  $title = trim((string)($item['title'] ?? ''));
  $siteHash = (string)($job['site_hash'] ?? '');
  $policy = (string)($job['options']['conflict_policy'] ?? 'skip');
  $elementorMode = (string)($job['options']['elementor_mode'] ?? 'draft');

  if ($wpId === '' || $title === '') {
    return ['status' => 'failed', 'error' => 'شناسه یا عنوان برگه خالی است.'];
  }
  $existing = fi_wpm_map_get($siteHash, 'pages', $wpId, $root);
  if ($existing !== null && $policy === 'skip') {
    return ['status' => 'skipped', 'fastilie_id' => $existing['fastilie_id']];
  }

  $builder = strtolower(trim((string)($item['builder'] ?? 'classic')));
  $isElementor = ($builder === 'elementor');
  $urlMap = is_array($job['url_map'] ?? null) ? $job['url_map'] : [];
  $rawHtml = ($isElementor && !empty($item['rendered_html']))
    ? (string)$item['rendered_html']
    : (string)($item['content'] ?? ($item['rendered_html'] ?? ''));
  $cleanHtml = fi_wpm_rewrite_media_urls(fi_wpm_sanitize_html($rawHtml), $urlMap);
  if (function_exists('fi_wpm_rewrite_internal_links')) {
    $rwCnt = 0;
    $cleanHtml = fi_wpm_rewrite_internal_links($cleanHtml, is_array($job['link_map'] ?? null) ? $job['link_map'] : [], (string)($job['site_url'] ?? ''), $rwCnt);
    if ($rwCnt > 0) { $job['rewritten_links_count'] = (int)($job['rewritten_links_count'] ?? 0) + $rwCnt; }
  }

  $rawSlug = trim((string)($item['slug'] ?? ''));
  if ($rawSlug === '' && function_exists('fi_slugify')) {
    $rawSlug = fi_slugify($title);
  }
  if ($rawSlug === '') {
    $rawSlug = 'page-' . $wpId;
  }
  $normSlug = function_exists('fi_page_normalize_slug') ? fi_page_normalize_slug($rawSlug, $root) : null;
  if ($normSlug === null) {
    $normSlug = 'wp-page-' . preg_replace('/[^a-zA-Z0-9_-]/', '', $wpId);
  }

  $rawStatus = strtolower(trim((string)($item['status'] ?? 'publish')));
  $shouldDraft = ($rawStatus !== 'publish' && $rawStatus !== 'published') || ($isElementor && $elementorMode === 'draft');

  $rawBlocks = is_array($item['elementor_blocks'] ?? null) ? $item['elementor_blocks'] : [];
  $rawTree = is_array($item['layout_tree'] ?? null) ? $item['layout_tree'] : [];
  $cleanBlocks = $isElementor && function_exists('fi_wpm_rewrite_blocks_recursive')
    ? fi_wpm_rewrite_blocks_recursive($rawBlocks, $urlMap)
    : $rawBlocks;
  $cleanTree = $isElementor && $rawTree !== [] && function_exists('fi_wpm_rewrite_blocks_recursive')
    ? fi_wpm_rewrite_blocks_recursive($rawTree, $urlMap)
    : [];
  $rawTokens = is_array($job['design_tokens'] ?? null) ? $job['design_tokens']
    : (is_array($job['manifest']['design_tokens'] ?? null) ? $job['manifest']['design_tokens'] : []);
  $cleanTokens = $isElementor && $rawTokens !== [] && function_exists('fi_wpm_rewrite_blocks_recursive')
    ? (array)fi_wpm_rewrite_blocks_recursive($rawTokens, $urlMap)
    : [];
  if ($cleanTokens !== [] && function_exists('fi_wpm_save_design_tokens')) {
    $job['design_tokens'] = $cleanTokens;
    fi_wpm_save_design_tokens($cleanTokens, $root);
  }
  $permPath = trim((string)($item['permalink_path'] ?? ''));
  $siteBase = rtrim((string)($job['site_url'] ?? ''), '/');
  $sourceUrl = ($siteBase !== '' && $permPath !== '') ? ($siteBase . '/' . ltrim($permPath, '/')) : $permPath;

  if ($isElementor) {
    $elRecord = [
      'wp_source_id' => $wpId,
      'title' => $title,
      'slug' => $normSlug,
      'source_url' => $sourceUrl,
      'status' => $shouldDraft ? 'draft' : 'published',
      'builder' => 'elementor',
      'needs_layout_review' => true,
      'rendered_html' => $cleanHtml,
      'layout_tree' => $cleanTree,
      'elementor_blocks' => $cleanBlocks,
      'design_tokens' => $cleanTokens,
      'seo' => is_array($item['seo'] ?? null) ? $item['seo'] : [],
      'saved_at' => gmdate('c'),
    ];
    fi_wpm_save_elementor_record($elRecord, $root);
    $job['elementor_drafts'][] = [
      'id' => $wpId,
      'title' => $title,
      'slug' => $normSlug,
      'source_url' => $sourceUrl,
      'status' => $shouldDraft ? 'draft' : 'published',
      'edit_url' => '/admin/site.php?tab=pages&slug=' . rawurlencode($normSlug),
    ];
  }

  if ($shouldDraft) {
    if (!$isElementor) {
      $draftDir = fi_wpm_draft_pages_dir($root);
      $draftSlug = str_replace('/', '__', $normSlug);
      fi_wpm_write_json($draftDir . '/' . $draftSlug . '.json', [
        'wp_source_id' => $wpId, 'title' => $title, 'slug' => $normSlug, 'source_url' => $sourceUrl,
        'status' => 'draft', 'builder' => $builder, 'needs_layout_review' => false,
        'rendered_html' => $cleanHtml, 'elementor_blocks' => [], 'seo' => is_array($item['seo'] ?? null) ? $item['seo'] : [], 'saved_at' => gmdate('c'),
      ]);
    }
    fi_wpm_map_set($siteHash, 'pages', $wpId, 'draft:' . $normSlug, [
      'slug' => $normSlug, 'draft' => true, 'builder' => $builder, 'needs_layout_review' => $isElementor,
    ], $root);
    return ['status' => $existing !== null ? 'updated' : 'created', 'fastilie_id' => 'draft:' . $normSlug, 'draft' => true];
  }

  $pageSeoIn = (!empty($item['seo']) && is_array($item['seo'])) ? $item['seo'] : [];
  $fullHtml = fi_wpm_wrap_page_html($title, $cleanHtml, $pageSeoIn);
  $res = fi_page_save($normSlug, $fullHtml, $title, false, '/login/', $root);
  if (empty($res['ok'])) {
    return ['status' => 'failed', 'error' => (string)($res['error'] ?? 'خطا در ذخیره برگه')];
  }

  $pageUrl = function_exists('fi_page_url') ? fi_page_url($normSlug) : ('/' . ltrim($normSlug, '/') . '/');
  if ($pageSeoIn && function_exists('fi_seo_save_page')) {
    fi_seo_save_page($pageUrl, [
      'title' => (string)($pageSeoIn['title'] ?? $title),
      'description' => (string)($pageSeoIn['description'] ?? ''),
      'canonical' => (string)($pageSeoIn['canonical'] ?? ''),
      'og_image' => (string)($pageSeoIn['og_image'] ?? ''),
      'noindex' => !empty($pageSeoIn['noindex']),
    ], $root, true);
  }

  fi_wpm_map_set($siteHash, 'pages', $wpId, $normSlug, ['slug' => $normSlug, 'url' => $pageUrl, 'builder' => $builder], $root);
  return ['status' => $existing !== null ? 'updated' : 'created', 'fastilie_id' => $normSlug];
}

function fi_wpm_import_redirects_batch(array $items, array &$job, string $root = FASTILIE_ROOT): array {
  $siteHash = (string)($job['site_hash'] ?? '');
  $policy = (string)($job['options']['conflict_policy'] ?? 'skip');
  if (!function_exists('fi_seo_read') || !function_exists('fi_seo_save_redirects')) {
    return ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => count($items)];
  }
  $seoState = fi_seo_read($root);
  $existingRedirects = is_array($seoState['redirects'] ?? null) ? $seoState['redirects'] : [];
  $canonKey = static function (string $u): string {
    return function_exists('fi_seo_redirect_canonical_key') ? fi_seo_redirect_canonical_key($u) : strtolower(rtrim($u, '/'));
  };
  $byFrom = [];
  foreach ($existingRedirects as $r) {
    $from = (string)($r['from'] ?? '');
    if ($from !== '') {
      $byFrom[$canonKey($from)] = $r;
    }
  }

  $created = 0;
  $updated = 0;
  $skipped = 0;
  $failed = 0;
  $pendingMaps = [];

  foreach ($items as $item) {
    if (!is_array($item)) {
      $failed++;
      continue;
    }
    $oldPath = trim((string)($item['old_path'] ?? ''));
    $newPath = trim((string)($item['new_path'] ?? ''));
    if ($oldPath === '' || $newPath === '') {
      $failed++;
      continue;
    }
    $normFrom = function_exists('fi_seo_normalize_redirect_from') ? fi_seo_normalize_redirect_from($oldPath) : $oldPath;
    $normTo = function_exists('fi_seo_normalize_redirect_to') ? fi_seo_normalize_redirect_to($newPath) : $newPath;
    if ($normFrom === null || $normTo === null || $normFrom === $normTo || $canonKey($normFrom) === $canonKey($normTo)) {
      $skipped++;
      continue;
    }
    $fromKey = $canonKey($normFrom);
    $mapKey = 'redir_' . substr(hash('sha256', $normFrom), 0, 16);
    $wasExisting = isset($byFrom[$fromKey]);
    if ($wasExisting && $policy === 'skip') {
      $skipped++;
      continue;
    }
    $candidate = [
      'from' => $normFrom,
      'to' => $normTo,
      'code' => ((int)($item['type'] ?? 301) === 302) ? 302 : 301,
    ];
    $prevVal = $byFrom[$fromKey] ?? null;
    $byFrom[$fromKey] = $candidate;
    if (function_exists('fi_seo_detect_redirect_loop')) {
      $loopCheck = fi_seo_detect_redirect_loop(array_values($byFrom));
      if (!empty($loopCheck['has_loop'])) {
        if ($prevVal !== null) {
          $byFrom[$fromKey] = $prevVal;
        } else {
          unset($byFrom[$fromKey]);
        }
        $skipped++;
        continue;
      }
    }
    $pendingMaps[] = [$mapKey, $normFrom, $normTo];
    if ($wasExisting) {
      $updated++;
    } else {
      $created++;
    }
  }

  if ($created > 0 || $updated > 0) {
    $saveRes = fi_seo_save_redirects(array_values($byFrom), $root);
    if (empty($saveRes['ok'])) {
      $failed += $created + $updated;
      $created = 0;
      $updated = 0;
      $pendingMaps = [];
    } else {
      foreach ($pendingMaps as [$mKey, $mFrom, $mTo]) {
        fi_wpm_map_set($siteHash, 'redirects', $mKey, $mFrom, ['to' => $mTo], $root);
      }
    }
  }
  return ['created' => $created, 'updated' => $updated, 'skipped' => $skipped, 'failed' => $failed];
}

function fi_wpm_render_blog_static(string $root = FASTILIE_ROOT): void {
  if (function_exists('fi_module_enabled') && !fi_module_enabled('blog', $root)) return;
  $blogLib = rtrim($root, '/') . '/modules/blog/lib.php';
  if (!is_file($blogLib)) $blogLib = FASTILIE_ROOT . '/modules/blog/lib.php';
  if (!function_exists('fi_blog_rebuild_static') && is_file($blogLib)) {
    require_once $blogLib;
  }
  if (function_exists('fi_blog_rebuild_static')) {
    fi_blog_rebuild_static($root);
  }
}
