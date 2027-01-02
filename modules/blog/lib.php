<?php
declare(strict_types=1);

/**
 * Shared Blog library: Unicode/Persian slug validation and static HTML builder.
 * کتابخانه مشترک وبلاگ: اعتبارسنجی اسلاگ فارسی/یونیکد و ساخت صفحات استاتیک.
 */

function fi_blog_normalize_slug(string $raw): string {
  $s = trim($raw);
  if ($s === '') return '';
  if (str_contains($s, '%')) {
    $decoded = rawurldecode($s);
    if (mb_check_encoding($decoded, 'UTF-8')) {
      $s = trim($decoded);
    }
  }
  return mb_strtolower($s, 'UTF-8');
}

function fi_blog_valid_slug(string $slug): bool {
  if ($slug === '') return false;
  if (!mb_check_encoding($slug, 'UTF-8')) return false;
  if (mb_strlen($slug, 'UTF-8') > 180) return false;
  // Reject control chars, null bytes, whitespace, slashes, backslashes, and traversal
  if (preg_match('/[\x00-\x1F\x7F\s\/\\\\]/u', $slug)) return false;
  if (str_contains($slug, '..')) return false;
  $lower = mb_strtolower($slug, 'UTF-8');
  if (in_array($lower, ['.', '..', 'index', 'index.html', 'index.php', '.htaccess'], true)) {
    return false;
  }
  // Allow Unicode letters/digits with optional internal ZWNJ (U+200C) and single hyphens between segments.
  // Disallow leading/trailing hyphen or ZWNJ.
  $seg = '[\p{L}\p{N}](?:[\p{L}\p{N}\x{200C}]*[\p{L}\p{N}])?';
  return preg_match('/^' . $seg . '(?:-' . $seg . ')*$/u', $slug) === 1;
}

function fi_blog_write_json(string $path, array $value): bool {
  $dir = dirname($path);
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) return false;
  $tmp = $path . '.' . bin2hex(random_bytes(5)) . '.tmp';
  $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
  if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false) return false;
  @chmod($tmp, 0600);
  if (!@rename($tmp, $path)) {
    if (is_file($tmp)) unlink($tmp);
    return false;
  }
  return true;
}

/**
 * Unified Blog data reader backed by Hybrid Repository (repo-manager.php) for posts
 * while keeping blog settings (title, description, categories, generated_files) in data.json.
 */
function fi_blog_data_read(string $root = FASTILIE_ROOT): array {
  $siteRoot = rtrim($root, '/');
  $dir = $siteRoot . '/storage/modules/blog';
  $metaFile = $dir . '/data.json';
  $postsRepoFile = $dir . '/posts.repo.json';
  $meta = (is_file($metaFile) && is_readable($metaFile))
    ? json_decode((string)file_get_contents($metaFile), true)
    : null;
  if (!is_array($meta)) {
    $meta = [
      'title' => 'وبلاگ',
      'description' => 'آخرین نوشته‌ها و مطالب',
      'posts' => [],
      'generated_files' => [],
    ];
  }
  $legacyPosts = is_array($meta['posts'] ?? null) ? array_values(array_filter($meta['posts'], 'is_array')) : [];
  if (function_exists('fi_repo_list')) {
    $repoPosts = fi_repo_list('blog_posts', [], $siteRoot, $postsRepoFile);
    if (!empty($repoPosts)) {
      $meta['posts'] = $repoPosts;
    } elseif (!empty($legacyPosts)) {
      if (function_exists('fi_repo_replace_all')) {
        fi_repo_replace_all('blog_posts', $legacyPosts, $siteRoot, $postsRepoFile, 'id');
      }
      $meta['posts'] = $legacyPosts;
    } else {
      $meta['posts'] = [];
    }
  } else {
    $meta['posts'] = $legacyPosts;
  }
  if (!isset($meta['title']) || !is_string($meta['title'])) $meta['title'] = 'وبلاگ';
  if (!isset($meta['description']) || !is_string($meta['description'])) $meta['description'] = 'آخرین نوشته‌ها و مطالب';
  if (!isset($meta['generated_files']) || !is_array($meta['generated_files'])) $meta['generated_files'] = [];
  if (!isset($meta['generated_root_files']) || !is_array($meta['generated_root_files'])) $meta['generated_root_files'] = [];
  if (!isset($meta['category_slugs']) || !is_array($meta['category_slugs'])) $meta['category_slugs'] = [];
  $meta['permalink_mode'] = fi_blog_valid_permalink_mode((string)($meta['permalink_mode'] ?? 'prefix'));
  return $meta;
}

function fi_blog_valid_permalink_mode(string $mode): string {
  $m = strtolower(trim($mode));
  return in_array($m, ['prefix', 'root', 'category'], true) ? $m : 'prefix';
}

function fi_blog_slugify_segment(string $raw): string {
  $s = trim($raw);
  if ($s === '') return '';
  if (str_contains($s, '%')) {
    $dec = rawurldecode($s);
    if (mb_check_encoding($dec, 'UTF-8')) $s = trim($dec);
  }
  $s = (string)preg_replace('/[\s_]+/u', '-', $s);
  $s = (string)preg_replace('/[^\p{L}\p{N}\x{200C}\-]+/u', '', $s);
  $s = (string)preg_replace('/-+/u', '-', $s);
  $s = trim($s, "-\xE2\x80\x8C");
  $s = fi_blog_normalize_slug($s);
  return fi_blog_valid_slug($s) ? $s : '';
}

function fi_blog_category_slug_map(array $data): array {
  $out = [];
  foreach ((array)($data['category_slugs'] ?? []) as $k => $v) {
    $name = trim((string)$k);
    $slug = fi_blog_slugify_segment((string)$v);
    if ($name !== '' && $slug !== '') $out[$name] = $slug;
  }
  foreach ((array)($data['posts'] ?? []) as $p) {
    if (!is_array($p)) continue;
    $name = trim((string)($p['category'] ?? ''));
    if ($name === '' || isset($out[$name])) continue;
    $ps = fi_blog_slugify_segment((string)($p['category_slug'] ?? ''));
    if ($ps !== '') $out[$name] = $ps;
  }
  return $out;
}

function fi_blog_category_slug(array $post, array $catSlugMap = []): string {
  $raw = trim((string)($post['category_slug'] ?? ''));
  if ($raw !== '') {
    $norm = fi_blog_slugify_segment($raw);
    if ($norm !== '') return $norm;
  }
  $cat = trim((string)($post['category'] ?? ''));
  if ($cat !== '') {
    if (isset($catSlugMap[$cat]) && $catSlugMap[$cat] !== '') {
      $mapped = fi_blog_slugify_segment((string)$catSlugMap[$cat]);
      if ($mapped !== '') return $mapped;
    }
    $norm = fi_blog_slugify_segment($cat);
    if ($norm !== '') return $norm;
  }
  return '';
}

/**
 * Register 301 redirects cleanly via core SEO redirect storage (deduplicated & loop-safe).
 * @param array<int, array{from:string,to:string}> $pairs
 */
function fi_blog_register_redirects(array $pairs, string $root = FASTILIE_ROOT): int {
  if (!$pairs || !function_exists('fi_seo_read') || !function_exists('fi_seo_save_redirects')) {
    return 0;
  }
  $seoState = fi_seo_read($root);
  $existing = is_array($seoState['redirects'] ?? null) ? $seoState['redirects'] : [];
  $canonKey = static function (string $u): string {
    return function_exists('fi_seo_redirect_canonical_key')
      ? fi_seo_redirect_canonical_key($u)
      : strtolower(rtrim($u, '/'));
  };
  $byFrom = [];
  foreach ($existing as $r) {
    $f = (string)($r['from'] ?? '');
    if ($f !== '') $byFrom[$canonKey($f)] = $r;
  }
  $changed = 0;
  foreach ($pairs as $pair) {
    $rawFrom = trim((string)($pair['from'] ?? ''));
    $rawTo = trim((string)($pair['to'] ?? ''));
    if ($rawFrom === '' || $rawTo === '') continue;
    $normFrom = function_exists('fi_seo_normalize_redirect_from') ? fi_seo_normalize_redirect_from($rawFrom) : $rawFrom;
    $normTo = function_exists('fi_seo_normalize_redirect_to') ? fi_seo_normalize_redirect_to($rawTo) : $rawTo;
    if ($normFrom === null || $normTo === null || $normFrom === $normTo || $canonKey($normFrom) === $canonKey($normTo)) {
      continue;
    }
    $fk = $canonKey($normFrom);
    $prev = $byFrom[$fk] ?? null;
    if ($prev !== null && ($prev['to'] ?? '') === $normTo && (int)($prev['code'] ?? 301) === 301) {
      continue;
    }
    $byFrom[$fk] = ['from' => $normFrom, 'to' => $normTo, 'code' => 301];
    if (function_exists('fi_seo_detect_redirect_loop')) {
      $chk = fi_seo_detect_redirect_loop(array_values($byFrom));
      if (!empty($chk['has_loop'])) {
        if ($prev !== null) $byFrom[$fk] = $prev;
        else unset($byFrom[$fk]);
        continue;
      }
    }
    $changed++;
  }
  if ($changed > 0) {
    $saveRes = fi_seo_save_redirects(array_values($byFrom), $root);
    if (empty($saveRes['ok'])) return 0;
  }
  return $changed;
}

function fi_blog_is_reserved_root_slug(string $slug, string $root = FASTILIE_ROOT): bool {
  $low = strtolower(trim($slug, '/'));
  if ($low === '') return true;
  $reserved = function_exists('fi_routes_reserved_slugs')
    ? fi_routes_reserved_slugs()
    : ['admin', 'api', 'assets', 'modules', 'storage', 'config', 'backups', 'uploads', 'cart', 'checkout', 'account', 'track', 'login', 'logout', 'register', 'profile', 'setup', 'maintenance', '404', 'index', 'sitemap', 'robots', 'blog', 'shop', 'product'];
  $blogBase = function_exists('fi_route_base') ? fi_route_base('blog', $root) : 'blog';
  $shopBase = function_exists('fi_route_base') ? fi_route_base('shop', $root) : 'shop';
  $prodBase = function_exists('fi_route_base') ? fi_route_base('product', $root) : 'product';
  $reserved[] = strtolower($blogBase);
  $reserved[] = strtolower($shopBase);
  $reserved[] = strtolower($prodBase);
  return in_array($low, $reserved, true);
}

/**
 * Canonical URL path for a blog post based on permalink_mode:
 *  - 'prefix'   => /{blogBase}/{slug}/
 *  - 'root'     => /{slug}/  (falls back to prefix if slug is a reserved system route)
 *  - 'category' => /{blogBase}/{category_slug}/{slug}/ (falls back to prefix if no category)
 */
function fi_blog_post_path(array $post, string $mode = 'prefix', string $root = FASTILIE_ROOT, bool $encoded = true): string {
  $slug = fi_blog_normalize_slug((string)($post['slug'] ?? ''));
  if (!fi_blog_valid_slug($slug)) return '';
  $mode = fi_blog_valid_permalink_mode($mode);
  $blogBase = function_exists('fi_route_base') ? fi_route_base('blog', $root) : 'blog';
  $segSlug = $encoded ? rawurlencode($slug) : $slug;

  if ($mode === 'root' && !fi_blog_is_reserved_root_slug($slug, $root)) {
    return '/' . $segSlug . '/';
  }
  if ($mode === 'category') {
    $catSlug = fi_blog_category_slug($post);
    if ($catSlug !== '') {
      $segCat = $encoded ? rawurlencode($catSlug) : $catSlug;
      return '/' . $blogBase . '/' . $segCat . '/' . $segSlug . '/';
    }
  }
  return '/' . $blogBase . '/' . $segSlug . '/';
}

/**
 * Unified Blog data writer: persists posts through Hybrid Repository (SQL or atomic JSON)
 * and keeps storage/modules/blog/data.json synced for full backward compatibility.
 */
function fi_blog_data_write(array $data, string $root = FASTILIE_ROOT): bool {
  $siteRoot = rtrim($root, '/');
  $dir = $siteRoot . '/storage/modules/blog';
  $metaFile = $dir . '/data.json';
  $postsRepoFile = $dir . '/posts.repo.json';
  $posts = is_array($data['posts'] ?? null) ? array_values(array_filter($data['posts'], 'is_array')) : [];
  foreach ($posts as &$p) {
    if (empty($p['id']) || !is_string($p['id'])) {
      $p['id'] = 'post_' . bin2hex(random_bytes(5));
    }
  }
  unset($p);
  $data['posts'] = $posts;
  if (function_exists('fi_repo_replace_all')) {
    if (!fi_repo_replace_all('blog_posts', $posts, $siteRoot, $postsRepoFile, 'id')) {
      return false;
    }
  }
  return fi_blog_write_json($metaFile, $data);
}

function fi_blog_remove_tree(string $path): void {
  if (!is_dir($path)) return;
  foreach (scandir($path) ?: [] as $name) {
    if ($name === '.' || $name === '..') continue;
    $p = $path . '/' . $name;
    if (is_link($p)) @unlink($p);
    elseif (is_dir($p)) fi_blog_remove_tree($p);
    else @unlink($p);
  }
  @rmdir($path);
}

function fi_blog_copy_tree(string $src, string $dst): bool {
  if (!is_dir($dst) && !@mkdir($dst, 0755, true)) return false;
  foreach (scandir($src) ?: [] as $name) {
    if ($name === '.' || $name === '..') continue;
    $a = $src . '/' . $name;
    $b = $dst . '/' . $name;
    if (is_link($a)) continue;
    if (is_dir($a)) {
      if (!fi_blog_copy_tree($a, $b)) return false;
    } elseif (!@copy($a, $b)) {
      return false;
    }
  }
  return true;
}

function fi_blog_normalize_rel_urls(string $html): string {
  return (string)preg_replace_callback('/\b(href|src)=(\"|\')([^\"\']+)\2/i', static function (array $m): string {
    $u = trim($m[3]);
    if ($u === '' || preg_match('#^(?:/|https?:|//|\#|mailto:|tel:|data:|javascript:)#i', $u)) return $m[0];
    $clean = preg_replace('#^(?:\./)+#', '', $u);
    if (str_starts_with((string)$clean, '../')) return $m[0];
    return $m[1] . '=' . $m[2] . '/' . ltrim((string)$clean, '/') . $m[2];
  }, $html);
}

function fi_blog_render_slots(string $templateHtml, array $slots, array $publishedPosts = [], string $root = FASTILIE_ROOT): string {
  $e = static fn($s): string => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $html = fi_blog_normalize_rel_urls(strtr($templateHtml, $slots['tokens'] ?? []));
  if (!str_contains($html, 'data-fi-slot') && !str_contains($html, 'data-fi-template')) {
    return $html;
  }
  if (!class_exists(DOMDocument::class)) {
    return $html;
  }
  $dom = new DOMDocument();
  $prev = libxml_use_internal_errors(true);
  $loaded = $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
  libxml_clear_errors();
  libxml_use_internal_errors($prev);
  if (!$loaded) return $html;
  $xp = new DOMXPath($dom);

  $replaceInnerHtml = static function (DOMElement $el, string $fragmentHtml) use ($dom): void {
    while ($el->firstChild) $el->removeChild($el->firstChild);
    if ($fragmentHtml === '') return;
    $tmp = new DOMDocument();
    $p = libxml_use_internal_errors(true);
    $tmp->loadHTML('<?xml encoding="UTF-8"><div id="__fi_wrap">' . $fragmentHtml . '</div>', LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    libxml_use_internal_errors($p);
    $wrap = $tmp->getElementById('__fi_wrap');
    if ($wrap) {
      foreach ($wrap->childNodes as $child) {
        $el->appendChild($dom->importNode($child, true));
      }
    }
  };

  $listNodes = $xp->query('//*[@data-fi-slot="post-list"]');
  if ($listNodes) {
    foreach ($listNodes as $listEl) {
      if (!$listEl instanceof DOMElement) continue;
      $cardTplNodes = $xp->query('.//*[@data-fi-template="post-card"]', $listEl);
      $cardTpl = ($cardTplNodes && $cardTplNodes->length > 0 && $cardTplNodes->item(0) instanceof DOMElement)
        ? $cardTplNodes->item(0)->cloneNode(true)
        : null;

      if ($cardTpl instanceof DOMElement) {
        while ($listEl->firstChild) $listEl->removeChild($listEl->firstChild);
        if (!$publishedPosts) {
          $replaceInnerHtml($listEl, '<div class="empty">هنوز مقاله‌ای منتشر نشده است.</div>');
        } else {
          foreach ($publishedPosts as $post) {
            $slug = fi_blog_normalize_slug((string)($post['slug'] ?? ''));
            if (!fi_blog_valid_slug($slug)) continue;
            $blogBase = function_exists('fi_route_base') ? fi_route_base('blog', $root) : 'blog';
            $url = '/' . $blogBase . '/' . rawurlencode($slug) . '/';
            $card = $cardTpl->cloneNode(true);
            if (!$card instanceof DOMElement) continue;
            $card->removeAttribute('data-fi-template');
            if (strtolower($card->tagName) === 'a') $card->setAttribute('href', $url);
            foreach ($xp->query('.//*[@data-fi-slot]', $card) ?: [] as $sub) {
              if (!$sub instanceof DOMElement) continue;
              $sn = (string)$sub->getAttribute('data-fi-slot');
              if ($sn === 'post-title') $sub->textContent = (string)($post['title'] ?? '');
              elseif ($sn === 'post-excerpt') $sub->textContent = (string)($post['excerpt'] ?? '');
              elseif ($sn === 'post-category') {
                $catVal = trim((string)($post['category'] ?? ''));
                if ($catVal === '') $sub->parentNode?->removeChild($sub);
                else $sub->textContent = $catVal;
              }
              elseif ($sn === 'post-date') $sub->textContent = fi_blog_format_jalali_date($post);
              elseif ($sn === 'post-link') $sub->setAttribute('href', $url);
              elseif ($sn === 'post-cover') {
                $cover = (string)($post['cover'] ?? '');
                if ($cover === '') {
                  $sub->parentNode?->removeChild($sub);
                } elseif (strtolower($sub->tagName) === 'img') {
                  $sub->setAttribute('src', $cover);
                  $sub->setAttribute('alt', (string)($post['title'] ?? ''));
                } else {
                  $replaceInnerHtml($sub, '<img src="' . $e($cover) . '" alt="' . $e($post['title'] ?? '') . '">');
                }
              }
            }
            $listEl->appendChild($card);
          }
        }
      } else {
        $replaceInnerHtml($listEl, (string)($slots['post_list_html'] ?? ''));
      }
    }
  }

  $textSlots = $slots['text'] ?? [];
  $htmlSlots = $slots['html'] ?? [];
  foreach ($xp->query('//*[@data-fi-slot and not(ancestor::*[@data-fi-slot="post-list"])]') ?: [] as $el) {
    if (!$el instanceof DOMElement) continue;
    $name = (string)$el->getAttribute('data-fi-slot');
    if ($name === 'post-list') continue;
    if (array_key_exists($name, $textSlots)) {
      $slotVal = (string)$textSlots[$name];
      if ($name === 'post-category' && trim($slotVal) === '') {
        $el->parentNode?->removeChild($el);
      } else {
        $el->textContent = $slotVal;
      }
    } elseif ($name === 'post-cover' && array_key_exists('cover_url', $slots)) {
      $coverUrl = (string)($slots['cover_url'] ?? '');
      $coverAlt = (string)($slots['cover_alt'] ?? '');
      if ($coverUrl === '') {
        $el->parentNode?->removeChild($el);
      } elseif (strtolower($el->tagName) === 'img') {
        $el->setAttribute('src', $coverUrl);
        $el->setAttribute('alt', $coverAlt);
      } else {
        $replaceInnerHtml($el, '<img src="' . $e($coverUrl) . '" alt="' . $e($coverAlt) . '">');
      }
    } elseif (array_key_exists($name, $htmlSlots)) {
      $replaceInnerHtml($el, (string)$htmlSlots[$name]);
    }
  }

  $docEl = $dom->documentElement;
  $out = $docEl ? ("<!doctype html>\n" . $dom->saveHTML($docEl)) : $dom->saveHTML();
  if ($out === false) return $html;
  return (string)preg_replace('/^<\?xml[^>]*\?>\s*/i', '', $out);
}

function fi_blog_resolve_template(string $kind, string $root = FASTILIE_ROOT): array {
  $siteRoot = rtrim($root, '/');
  $dir = $siteRoot . '/storage/modules/blog';
  $isPost = ($kind === 'post');
  $rootFile = $siteRoot . ($isPost ? '/post.html' : '/blog.html');
  $customFile = $dir . ($isPost ? '/custom-post.html' : '/custom-index.html');
  $defaultFile = __DIR__ . ($isPost ? '/templates/post.html' : '/templates/index.html');
  if (is_file($rootFile)) {
    return ['source' => 'root', 'path' => $rootFile, 'label' => $isPost ? 'قالب ریشه (post.html)' : 'قالب ریشه (blog.html)'];
  }
  if (is_file($customFile)) {
    return ['source' => 'custom', 'path' => $customFile, 'label' => 'آپلود دستی فعال'];
  }
  return ['source' => 'default', 'path' => $defaultFile, 'label' => 'پیش‌فرض'];
}

function fi_blog_render_candidate(array $candidate, string $root = FASTILIE_ROOT): array {
  $siteRoot = rtrim($root, '/');
  $dir = $siteRoot . '/storage/modules/blog';
  $blogBase = function_exists('fi_route_base') ? fi_route_base('blog', $siteRoot) : 'blog';
  $target = $siteRoot . '/' . $blogBase;
  $e = static fn($s): string => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

  if (file_exists($target) && (!is_dir($target) || !is_file($target . '/.fastilie-generated'))) {
    return ['ok' => false, 'error' => 'blog_path_exists'];
  }
  $stage = $siteRoot . '/.fastilie-blog-stage-' . bin2hex(random_bytes(5));
  if (is_dir($target)) {
    if (!fi_blog_copy_tree($target, $stage)) {
      fi_blog_remove_tree($stage);
      return ['ok' => false, 'error' => 'stage_copy_failed'];
    }
  } elseif (!@mkdir($stage, 0755, true)) {
    return ['ok' => false, 'error' => 'stage_create_failed'];
  }

  $previousGenerated = array_values(array_filter(
    (array)($candidate['generated_files'] ?? []),
    static fn($v): bool => is_string($v) && !str_contains($v, '..') && !str_starts_with($v, '/')
  ));
  foreach ($previousGenerated as $relative) {
    $old = $stage . '/' . $relative;
    if (is_file($old)) {
      @unlink($old);
      $parent = dirname($old);
      while ($parent !== $stage && str_starts_with($parent, $stage . '/') && is_dir($parent)) {
        if (!@rmdir($parent)) break;
        $parent = dirname($parent);
      }
    }
  }

  $indexTplInfo = fi_blog_resolve_template('index', $siteRoot);
  $postTplInfo = fi_blog_resolve_template('post', $siteRoot);
  $indexTemplate = (string)@file_get_contents($indexTplInfo['path']);
  $postTemplate = (string)@file_get_contents($postTplInfo['path']);
  if ($indexTemplate === '' || $postTemplate === '') {
    fi_blog_remove_tree($stage);
    return ['ok' => false, 'error' => 'template_missing'];
  }

  if (is_file($siteRoot . '/shop/store-layout.php')) require_once $siteRoot . '/shop/store-layout.php';
  $brandCss = function_exists('fi_store_theme_css') ? fi_store_theme_css($siteRoot) : ':root{--st-pri:#111827;--st-pri-h:#1f2937;--st-pri-soft:rgba(17,24,39,.08);}';
  $poweredHtml = function_exists('fi_store_powered_by_html') ? fi_store_powered_by_html($siteRoot) : '';
  $siteMeta = function_exists('fi_read') ? fi_read($siteRoot) : [];
  $rawSiteName = trim((string)($siteMeta['content']['site_name'] ?? '')) ?: 'Fastilie';
  $siteBrandName = $e($rawSiteName);
  $storeHeaderHtml = function_exists('fi_store_header_html')
    ? fi_store_header_html('blog', $rawSiteName, $siteRoot)
    : '<div class="st-bar"><div class="st-bar-in"><a class="st-brand" href="/"><img src="/assets/logo.svg" alt="" class="st-brand-logo"><span>' . $siteBrandName . '</span></a><nav class="st-site-nav" aria-label="منوی اصلی"><a href="/">صفحه اصلی</a><a href="/shop">فروشگاه</a><a href="/blog/" class="active">وبلاگ</a><a href="/shop/track.php">پیگیری سفارش</a></nav><nav class="st-nav" aria-label="حساب و سبد"><a href="/shop/account.php">حساب کاربری</a><a href="/shop/checkout.php" class="st-cart-link">سبد خرید</a></nav></div></div>';
  $storeFooterHtml = function_exists('fi_store_footer_html')
    ? fi_store_footer_html($siteRoot)
    : '<footer class="st-footer"><div class="st-footer-in"><div class="st-footer-bottom"><p class="st-footer-copy">© ۱۴۰۵ ' . $siteBrandName . ' — تمامی حقوق محفوظ است.</p></div></div></footer>';
  $seoState = function_exists('fi_seo_read') ? fi_seo_read($siteRoot) : [];
  $baseUrl = rtrim((string)($seoState['base_url'] ?? ''), '/');

  $rawTitle = (string)($candidate['title'] ?? 'وبلاگ');
  $rawDesc = (string)($candidate['description'] ?? '');
  $title = $e($rawTitle);
  $description = $e($rawDesc);
  $cards = '';
  $generated = ['index.html'];
  $generatedRoot = [];
  $pendingRootWrites = [];
  $skipped = [];
  $publishedCount = 0;

  $published = array_values(array_filter(
    (array)($candidate['posts'] ?? []),
    static fn($p): bool => is_array($p) && ($p['status'] ?? 'draft') === 'published'
  ));
  usort($published, static function (array $a, array $b): int {
    $da = (string)($a['published_at'] ?? $a['created_at'] ?? '');
    $db = (string)($b['published_at'] ?? $b['created_at'] ?? '');
    return strcmp($db, $da);
  });
  // Promote the newest explicitly featured post to the hero slot
  $featuredIdx = null;
  foreach ($published as $i => $pItem) {
    if (!empty($pItem['is_featured'])) { $featuredIdx = $i; break; }
  }
  if ($featuredIdx !== null && $featuredIdx > 0) {
    $feat = $published[$featuredIdx];
    array_splice($published, $featuredIdx, 1);
    array_unshift($published, $feat);
  }
  $faNum = static fn($v): string => strtr((string)$v, ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']);
  $blogCats = [];
  $cardIndex = 0;

  foreach ($published as $post) {
    $rawSlug = (string)($post['slug'] ?? '');
    $slug = fi_blog_normalize_slug($rawSlug);
    if (!fi_blog_valid_slug($slug)) {
      $skipped[] = $rawSlug !== '' ? $rawSlug : (string)($post['id'] ?? 'unknown');
      continue;
    }
    $permalinkMode = fi_blog_valid_permalink_mode((string)($candidate['permalink_mode'] ?? 'prefix'));
    $encodedUrl = fi_blog_post_path($post, $permalinkMode, $siteRoot, true);
    $rawPostUrl = fi_blog_post_path($post, $permalinkMode, $siteRoot, false);
    $isRootPost = ($permalinkMode === 'root' && !fi_blog_is_reserved_root_slug($slug, $siteRoot));
    $catSlugForDir = ($permalinkMode === 'category') ? fi_blog_category_slug($post) : '';
    $relSubDir = $isRootPost ? $slug : ($catSlugForDir !== '' ? ($catSlugForDir . '/' . $slug) : $slug);
    $seoPages = is_array($seoState['pages'] ?? null) ? $seoState['pages'] : [];
    $postSeo = $seoPages[$encodedUrl] ?? $seoPages[$rawPostUrl] ?? $seoPages[rtrim($rawPostUrl, '/')] ?? [];
    $postSeo = is_array($postSeo) ? $postSeo : [];
    $seoTitle = trim((string)($postSeo['title'] ?? '')) ?: trim((string)($post['meta_title'] ?? ''));
    $seoDesc = trim((string)($postSeo['description'] ?? '')) ?: trim((string)($post['meta_description'] ?? ''));
    $seoCanon = trim((string)($postSeo['canonical'] ?? ''));
    $seoNoindex = !empty($postSeo['noindex']);
    $canonicalHref = $seoCanon !== '' ? $seoCanon : (($baseUrl !== '' ? $baseUrl : '') . $encodedUrl);
    $canonicalTag = '<link rel="canonical" href="' . $e($canonicalHref) . '">';
    $postDate = fi_blog_format_jalali_date($post);

    $cover = trim((string)($post['cover'] ?? ''));
    $postCat = trim((string)($post['category'] ?? ''));
    if ($postCat !== '' && !in_array($postCat, $blogCats, true)) {
      $blogCats[] = $postCat;
    }
    $plainForWords = trim(strip_tags((string)($post['body'] ?? $post['content'] ?? $post['excerpt'] ?? '')));
    $wordCount = $plainForWords !== '' ? count(preg_split('/\s+/u', $plainForWords, -1, PREG_SPLIT_NO_EMPTY)) : 0;
    $readMin = max(1, (int)ceil($wordCount / 200));
    $readLabel = $faNum($readMin) . ' دقیقه مطالعه';
    $dateDisplay = $faNum($postDate);
    $isHero = ($cardIndex === 0);
    $cardIndex++;

    if ($isHero) {
      $heroImgSrc = $cover !== '' ? $cover : '/assets/placeholder.svg';
      $heroImg = '<img class="post-thumb" src="' . $e($heroImgSrc) . '" alt="' . $e($post['title'] ?? '') . '" loading="eager">';
      $badgeText = !empty($post['is_featured']) ? 'مقاله ویژه' : ($postCat !== '' ? $postCat : 'جدیدترین مقاله');
      $metaParts = '<span class="bl-badge">' . $e($badgeText) . '</span>';
      if ($dateDisplay !== '') $metaParts .= '<span>' . $e($dateDisplay) . '</span>';
      $metaParts .= '<span>•</span><span>' . $e($readLabel) . '</span>';
      $cards .= '<a class="post post-featured" data-cat="' . $e($postCat) . '" href="' . $e($encodedUrl) . '">'
        . $heroImg
        . '<div class="post-content">'
        . '<div class="post-meta">' . $metaParts . '</div>'
        . '<h2>' . $e($post['title'] ?? '') . '</h2>'
        . '<p>' . $e($post['excerpt'] ?? '') . '</p>'
        . '<span class="bl-cta">خواندن مقاله ←</span>'
        . '</div></a>';
    } else {
      $thumbHtml = $cover !== ''
        ? '<img class="post-thumb" src="' . $e($cover) . '" alt="' . $e($post['title'] ?? '') . '" loading="lazy">'
        : '';
      $metaHtml = '';
      if ($dateDisplay !== '') $metaHtml .= '<span>' . $e($dateDisplay) . '</span>';
      if ($postCat !== '') {
        if ($metaHtml !== '') $metaHtml .= '<span>•</span>';
        $metaHtml .= '<span>' . $e($postCat) . '</span>';
      }
      $cards .= '<a class="post" data-cat="' . $e($postCat) . '" href="' . $e($encodedUrl) . '">'
        . $thumbHtml
        . '<div class="post-content">'
        . ($metaHtml !== '' ? '<div class="post-meta">' . $metaHtml . '</div>' : '')
        . '<h2>' . $e($post['title'] ?? '') . '</h2>'
        . '<p>' . $e($post['excerpt'] ?? '') . '</p>'
        . '<div class="post-foot"><span class="post-more">مطالعه ‹</span></div>'
        . '</div></a>';
    }
    if ($isRootPost) { $generatedRoot[] = $slug . '/index.html'; } else { $generated[] = $relSubDir . '/index.html'; }

    $rawBody = (string)($post['body'] ?? '');
    $rawContent = (string)($post['content'] ?? '');
    if ($rawBody !== '') {
      $body = function_exists('fi_render_safe_markdown')
        ? fi_render_safe_markdown($rawBody)
        : '<p>' . nl2br($e($rawBody)) . '</p>';
    } elseif ($rawContent !== '') {
      // WP-migrated HTML body (already sanitized on import; strip any stray <script> tags defensively)
      $body = (string)preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $rawContent);
    } else {
      $body = '';
    }
    $coverHtml = $cover !== '' ? '<img class="cover" src="' . $e($cover) . '" alt="' . $e($post['title'] ?? '') . '">' : '';

    $authorName = trim((string)($post['author'] ?? '')) ?: 'مدیر سایت';
    $authorRole = trim((string)($post['author_role'] ?? '')) ?: 'نویسنده';
    $authorInitial = function_exists('mb_substr') ? mb_substr($authorName, 0, 1, 'UTF-8') : substr($authorName, 0, 1);
    $postCatLabel = $postCat !== '' ? $postCat : $rawTitle;

    $html = fi_blog_render_slots($postTemplate, [
      'tokens' => [
        '{{POST_TITLE}}' => $e($post['title'] ?? ''),
        '{{BLOG_TITLE}}' => $title,
        '{{POST_CATEGORY}}' => $e($postCatLabel),
        '{{POST_READ_TIME}}' => $e($readLabel),
        '{{POST_AUTHOR}}' => $e($authorName),
        '{{POST_AUTHOR_INITIAL}}' => $e($authorInitial),
        '{{POST_AUTHOR_ROLE}}' => $e($authorRole),
        '{{POST_EXCERPT}}' => $e($post['excerpt'] ?? ''),
        '{{POST_DATE}}' => $e($dateDisplay),
        '{{POST_COVER}}' => $coverHtml,
        '{{POST_BODY}}' => $body,
        '{{POST_CANONICAL}}' => $canonicalTag,
        '{{BRAND_CSS}}' => $brandCss,
        '{{SITE_NAME}}' => $siteBrandName,
        '{{POWERED_BY}}' => $poweredHtml,
        '{{STORE_HEADER}}' => $storeHeaderHtml,
        '{{STORE_FOOTER}}' => $storeFooterHtml,
      ],
      'text' => [
        'blog-title' => $rawTitle,
        'post-title' => (string)($post['title'] ?? ''),
        'post-excerpt' => (string)($post['excerpt'] ?? ''),
        'post-category' => $postCat,
        'post-date' => $postDate,
      ],
      'html' => [
        'post-body' => $body,
      ],
      'cover_url' => $cover,
      'cover_alt' => (string)($post['title'] ?? ''),
    ]);

    if ($seoTitle !== '' && stripos($html, '</title>') !== false) {
      $html = (string)preg_replace('/<title\b[^>]*>.*?<\/title>/is', '<title>' . $e($seoTitle) . '</title>', $html, 1);
    }
    $extraHead = '';
    if ($seoDesc !== '') {
      $descTag = '<meta name="description" content="' . $e($seoDesc) . '">';
      if (preg_match('/<meta\b[^>]*name=["\']description["\'][^>]*>/i', $html)) {
        $html = (string)preg_replace('/<meta\b[^>]*name=["\']description["\'][^>]*>/i', $descTag, $html, 1);
      } else {
        $extraHead .= $descTag . "\n";
      }
    }
    if ($seoNoindex && stripos($html, 'name="robots"') === false) {
      $extraHead .= '<meta name="robots" content="noindex,nofollow">' . "\n";
    }
    if (!str_contains($html, 'rel="canonical"')) {
      $extraHead .= $canonicalTag . "\n";
    }
    if ($extraHead !== '' && stripos($html, '</head>') !== false) {
      $html = (string)preg_replace('/<\/head>/i', $extraHead . '</head>', $html, 1);
    }

    if ($isRootPost) {
      $pendingRootWrites[$slug] = $html;
    } else {
      $folder = $stage . '/' . $relSubDir;
      if (!is_dir($folder) && !@mkdir($folder, 0755, true)) {
        fi_blog_remove_tree($stage);
        return ['ok' => false, 'error' => 'page_folder_failed'];
      }
      if (@file_put_contents($folder . '/index.html', $html, LOCK_EX) === false) {
        fi_blog_remove_tree($stage);
        return ['ok' => false, 'error' => 'page_write_failed'];
      }
    }
    $publishedCount++;
  }

  $catsHtml = '';
  if (!empty($blogCats)) {
    $catsHtml = '<button type="button" class="bl-cat active" data-cat="" role="tab" aria-selected="true">همه مطالب</button>';
    foreach ($blogCats as $cName) {
      $catsHtml .= '<button type="button" class="bl-cat" data-cat="' . $e($cName) . '" role="tab" aria-selected="false">' . $e($cName) . '</button>';
    }
  }
  if ($cards === '') $cards = '<div class="empty">هنوز مقاله‌ای منتشر نشده است.</div>';
  $html = fi_blog_render_slots($indexTemplate, [
    'tokens' => [
      '{{BLOG_TITLE}}' => $title,
      '{{BLOG_DESCRIPTION}}' => $description,
      '{{BLOG_LABEL}}' => 'وبلاگ',
      '{{BLOG_CATS}}' => $catsHtml,
      '{{POST_LIST}}' => $cards,
      '{{BRAND_CSS}}' => $brandCss,
      '{{SITE_NAME}}' => $siteBrandName,
      '{{POWERED_BY}}' => $poweredHtml,
      '{{STORE_HEADER}}' => $storeHeaderHtml,
      '{{STORE_FOOTER}}' => $storeFooterHtml,
    ],
    'text' => [
      'blog-title' => $rawTitle,
      'blog-description' => $rawDesc,
      'blog-label' => 'وبلاگ',
    ],
    'post_list_html' => $cards,
  ], $published);

  if (@file_put_contents($stage . '/index.html', $html, LOCK_EX) === false) {
    fi_blog_remove_tree($stage);
    return ['ok' => false, 'error' => 'index_write_failed'];
  }
  @file_put_contents($stage . '/.fastilie-generated', "Fastilie Blog Module\n", LOCK_EX);

  $backup = $siteRoot . '/.fastilie-blog-backup-' . bin2hex(random_bytes(5));
  $hadOld = is_dir($target);
  if ($hadOld && !@rename($target, $backup)) {
    fi_blog_remove_tree($stage);
    return ['ok' => false, 'error' => 'backup_rename_failed'];
  }
  if (!@rename($stage, $target)) {
    if ($hadOld) @rename($backup, $target);
    fi_blog_remove_tree($stage);
    return ['ok' => false, 'error' => 'publish_failed'];
  }
  if ($hadOld) fi_blog_remove_tree($backup);

  // Sync root-level generated blog post folders (strictly guarded by .fastilie-generated marker)
  $prevRootFiles = array_values(array_filter(
    (array)($candidate['generated_root_files'] ?? []),
    static fn($v): bool => is_string($v) && !str_contains($v, '..') && !str_starts_with($v, '/')
  ));
  $newRootSet = array_flip($generatedRoot);
  foreach ($prevRootFiles as $relRoot) {
    if (isset($newRootSet[$relRoot])) continue;
    $oldRootFile = $siteRoot . '/' . $relRoot;
    $oldRootDir = dirname($oldRootFile);
    if ($oldRootDir !== $siteRoot && is_file($oldRootDir . '/.fastilie-generated')) {
      if (is_file($oldRootFile)) @unlink($oldRootFile);
      @unlink($oldRootDir . '/.fastilie-generated');
      @rmdir($oldRootDir);
    }
  }
  foreach ($pendingRootWrites as $rSlug => $rHtml) {
    $rDir = $siteRoot . '/' . $rSlug;
    if (file_exists($rDir) && (!is_dir($rDir) || !is_file($rDir . '/.fastilie-generated'))) {
      // Do not overwrite an existing non-blog folder at site root
      $skipped[] = $rSlug;
      $generatedRoot = array_values(array_filter($generatedRoot, static fn($x): bool => $x !== ($rSlug . '/index.html')));
      continue;
    }
    if (!is_dir($rDir) && !@mkdir($rDir, 0755, true)) continue;
    @file_put_contents($rDir . '/index.html', $rHtml, LOCK_EX);
    @file_put_contents($rDir . '/.fastilie-generated', "Fastilie Blog Post
", LOCK_EX);
  }

  $candidate['generated_files'] = $generated;
  $candidate['generated_root_files'] = $generatedRoot;
  return [
    'ok' => true,
    'data' => $candidate,
    'url' => '/' . $blogBase . '/',
    'published_posts' => $publishedCount,
    'skipped' => $skipped,
  ];
}

function fi_blog_rebuild_static(string $root = FASTILIE_ROOT, bool $persistData = true): array {
  $siteRoot = rtrim($root, '/');
  $blogUrl = function_exists('fi_route_path') ? fi_route_path('blog', '', $siteRoot) : '/blog/';
  $dir = $siteRoot . '/storage/modules/blog';
  $file = $dir . '/data.json';
  $hasSql = function_exists('fi_db_is_sql') && fi_db_is_sql($siteRoot);
  if (!is_file($file) && !$hasSql) {
    return ['ok' => true, 'published_posts' => 0, 'skipped' => [], 'url' => $blogUrl];
  }
  if (!is_dir($dir)) @mkdir($dir, 0750, true);
  $lock = @fopen($dir . '/.blog.lock', 'c');
  if ($lock) flock($lock, LOCK_EX);
  try {
    $data = fi_blog_data_read($siteRoot);
    if (empty($data['posts']) && !is_file($file)) {
      return ['ok' => true, 'published_posts' => 0, 'skipped' => [], 'url' => $blogUrl];
    }
    $res = fi_blog_render_candidate($data, $siteRoot);
    if (!empty($res['ok'])) {
      $pubList = array_values(array_filter($data['posts'] ?? [], static fn($p): bool => is_array($p) && ($p['status'] ?? 'draft') === 'published'));
      usort($pubList, static fn($a, $b): int => strcmp((string)($b['published_at'] ?? ($b['created_at'] ?? '')), (string)($a['published_at'] ?? ($a['created_at'] ?? ''))));
      $res['baked_latest_pages'] = fi_blog_bake_site_latest_slots($pubList, $siteRoot);
    }
    if ($persistData && !empty($res['ok']) && is_array($res['data'] ?? null)) {
      fi_blog_data_write($res['data'], $siteRoot);
    }
    return [
      'ok' => !empty($res['ok']),
      'error' => (string)($res['error'] ?? ''),
      'published_posts' => (int)($res['published_posts'] ?? 0),
      'skipped' => is_array($res['skipped'] ?? null) ? $res['skipped'] : [],
      'url' => $blogUrl,
    ];
  } finally {
    if ($lock) {
      @flock($lock, LOCK_UN);
      @fclose($lock);
    }
  }
}

/**
 * Render one post card DOMElement from a template element (shared by blog index & data-fi-blog="latest").
 */
/** Format a blog post date as Jalali (YYYY/MM/DD) using fi_jalali_date(), falling back to raw date. */
function fi_blog_format_jalali_date(array $post): string {
  $rawDate = trim((string)($post['published_at'] ?? substr((string)($post['created_at'] ?? $post['updated_at'] ?? ''), 0, 10)));
  if ($rawDate === '') return '';
  $jalali = function_exists('fi_jalali_date') ? fi_jalali_date($rawDate, false) : '';
  return $jalali !== '' ? $jalali : $rawDate;
}

function fi_blog_populate_card(DOMDocument $dom, DOMXPath $xp, DOMElement $cardTpl, array $post, string $root = FASTILIE_ROOT): ?DOMElement {
  $slug = fi_blog_normalize_slug((string)($post['slug'] ?? ''));
  if (!fi_blog_valid_slug($slug)) return null;
  $bMode = function_exists('fi_blog_data_read') ? fi_blog_valid_permalink_mode((string)(fi_blog_data_read($root)['permalink_mode'] ?? 'prefix')) : 'prefix';
  $url = fi_blog_post_path($post, $bMode, $root, true);
  $card = $cardTpl->cloneNode(true);
  if (!$card instanceof DOMElement) return null;
  $card->removeAttribute('data-fi-template');
  if (strtolower($card->tagName) === 'a') $card->setAttribute('href', $url);
  $e = static fn($s): string => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  foreach ($xp->query('.//*[@data-fi-slot]', $card) ?: [] as $sub) {
    if (!$sub instanceof DOMElement) continue;
    $sn = (string)$sub->getAttribute('data-fi-slot');
    if ($sn === 'post-title') $sub->textContent = (string)($post['title'] ?? '');
    elseif ($sn === 'post-excerpt') $sub->textContent = (string)($post['excerpt'] ?? '');
    elseif ($sn === 'post-category') {
      $catVal = trim((string)($post['category'] ?? ''));
      if ($catVal === '') $sub->parentNode?->removeChild($sub);
      else $sub->textContent = $catVal;
    }
    elseif ($sn === 'post-date') $sub->textContent = fi_blog_format_jalali_date($post);
    elseif ($sn === 'post-link') $sub->setAttribute('href', $url);
    elseif ($sn === 'post-cover') {
      $cover = (string)($post['cover'] ?? '');
      if ($cover === '') {
        $sub->parentNode?->removeChild($sub);
      } elseif (strtolower($sub->tagName) === 'img') {
        $sub->setAttribute('src', $cover);
        $sub->setAttribute('alt', (string)($post['title'] ?? ''));
      } else {
        while ($sub->firstChild) $sub->removeChild($sub->firstChild);
        $img = $dom->createElement('img');
        $img->setAttribute('src', $cover);
        $img->setAttribute('alt', (string)($post['title'] ?? ''));
        $sub->appendChild($img);
      }
    }
  }
  return $card;
}

/**
 * Surgically bake <... data-fi-blog="latest" data-fi-limit="3"> slots inside site HTML pages (e.g. index.html).
 * Preserves an inert <template data-fi-template="post-card" hidden> inside the slot so repeated rebuilds stay 100% idempotent,
 * and patches only the slot inner HTML without touching scripts, styles, or Alpine attributes elsewhere in the page.
 */
function fi_blog_bake_latest_html(string $html, array $publishedPosts, string $root = FASTILIE_ROOT): ?string {
  if (!str_contains($html, 'data-fi-blog') || !class_exists(DOMDocument::class)) return null;
  if (!preg_match_all('/<([a-zA-Z][a-zA-Z0-9:-]*)\b[^>]*\bdata-fi-blog\s*=\s*(["\'])latest\2[^>]*>/i', $html, $matches, PREG_OFFSET_CAPTURE)) {
    return null;
  }
  $changed = false;
  $out = $html;
  // Process matches from end to start so byte offsets remain valid
  for ($i = count($matches[0]) - 1; $i >= 0; $i--) {
    $openTag = $matches[0][$i][0];
    $openPos = (int)$matches[0][$i][1];
    $tagName = strtolower($matches[1][$i][0]);
    $innerStart = $openPos + strlen($openTag);

    // Find matching closing tag using balanced tag depth scan
    $depth = 1;
    $cursor = $innerStart;
    $closePos = -1;
    $pattern = '/<(\/?)' . preg_quote($tagName, '/') . '(?=\s|>|\/)[^>]*>/i';
    while ($depth > 0 && preg_match($pattern, $out, $tm, PREG_OFFSET_CAPTURE, $cursor)) {
      $tok = $tm[0][0];
      $pos = (int)$tm[0][1];
      $isClose = ($tm[1][0] === '/');
      $isSelfClose = (!$isClose && str_ends_with(rtrim($tok), '/>'));
      if ($isClose) {
        $depth--;
        if ($depth === 0) { $closePos = $pos; break; }
      } elseif (!$isSelfClose) {
        $depth++;
      }
      $cursor = $pos + strlen($tok);
    }
    if ($closePos < 0) continue;

    $limit = 3;
    if (preg_match('/\bdata-fi-limit\s*=\s*(["\']?)(\d+)\1/i', $openTag, $lm)) {
      $limit = max(1, min(24, (int)$lm[2]));
    }
    $innerHtml = substr($out, $innerStart, $closePos - $innerStart);

    // Extract pristine card template from <template data-fi-template="post-card"> first, else initial element
    $tplHtml = '';
    if (preg_match('/<template\b[^>]*\bdata-fi-template\s*=\s*(["\'])post-card\1[^>]*>(.*?)<\/template>/is', $innerHtml, $tMatch)) {
      $tplHtml = trim($tMatch[2]);
    } else {
      $dom0 = new DOMDocument();
      $p0 = libxml_use_internal_errors(true);
      $dom0->loadHTML('<?xml encoding="UTF-8"><div id="__fi_b">' . $innerHtml . '</div>', LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
      libxml_clear_errors();
      libxml_use_internal_errors($p0);
      $xp0 = new DOMXPath($dom0);
      $nodes = $xp0->query('//*[@data-fi-template="post-card"]');
      if ($nodes && $nodes->length > 0 && $nodes->item(0) instanceof DOMElement) {
        $tplHtml = trim((string)$dom0->saveHTML($nodes->item(0)));
      }
    }
    if ($tplHtml === '') continue;

    $dom = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="UTF-8"><div id="__fi_tpl">' . $tplHtml . '</div>', LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $xp = new DOMXPath($dom);
    $wrap = $dom->getElementById('__fi_tpl');
    $cardTpl = ($wrap && $wrap->firstChild instanceof DOMElement) ? $wrap->firstChild : null;
    if (!$cardTpl) continue;

    $parts = ["\n  <template data-fi-template=\"post-card\" hidden>" . $tplHtml . "</template>"];
    $slice = array_slice($publishedPosts, 0, $limit);
    if (!$slice) {
      $parts[] = "\n  <div class=\"fi-blog-empty\">هنوز مقاله‌ای منتشر نشده است.</div>";
    } else {
      foreach ($slice as $post) {
        $card = fi_blog_populate_card($dom, $xp, $cardTpl, $post, $root);
        if ($card instanceof DOMElement) {
          $parts[] = "\n  " . (string)$dom->saveHTML($card);
        }
      }
    }
    $newInner = implode('', $parts) . "\n";
    if ($newInner !== $innerHtml) {
      $out = substr($out, 0, $innerStart) . $newInner . substr($out, $closePos);
      $changed = true;
    }
  }
  return $changed ? $out : null;
}

/** Scan root HTML pages for data-fi-blog="latest" and bake latest published posts atomically. */
function fi_blog_bake_site_latest_slots(array $publishedPosts, string $root = FASTILIE_ROOT): int {
  $siteRoot = rtrim($root, '/');
  $updated = 0;
  $files = glob($siteRoot . '/*.html') ?: [];
  foreach ($files as $path) {
    if (!is_file($path)) continue;
    $bn = strtolower(basename($path));
    if ($bn === 'blog.html' || $bn === 'post.html') continue;
    $html = (string)file_get_contents($path);
    if (!str_contains($html, 'data-fi-blog')) continue;
    $baked = fi_blog_bake_latest_html($html, $publishedPosts, $siteRoot);
    if ($baked === null) continue;
    $tmp = $path . '.fi-tmp.' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $baked, LOCK_EX) !== false) {
      @chmod($tmp, 0644);
      if (@rename($tmp, $path)) $updated++;
      else @unlink($tmp);
    }
  }
  return $updated;
}
