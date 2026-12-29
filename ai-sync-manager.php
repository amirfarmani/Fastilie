<?php
declare(strict_types=1);

/**
 * Fastilie AI Content Pack Export / Import (Round-Trip Sync) — Phase 1 + Phase 2 (v0.9.7.4)
 * - Scopes: Pages/Landings (content, seo, images), Blog (Hybrid Repo), Reviews, Campaigns (Hybrid Repo),
 *   and Shop Products (strictly text/SEO/attributes — NEVER price, stock, or orders)
 * - Zero API keys required: Export clean JSON/ZIP -> optimize in any AI -> Dry-Run Diff -> Atomic Apply
 * - Truncation-safe Upsert/Patch by default (omitted items are NEVER deleted)
 * - Strict P0 security: XSS/PHP sanitization, allowlist merge, ZIP Zip-Slip/Symlink/Zip-Bomb/PHP/SVG
 *   defenses, real image magic-byte verification, automatic pre-import snapshot & 1-click Rollback
 */

const FASTILIE_AI_SYNC_SCHEMA_VERSION = '1.2';
const FASTILIE_AI_SYNC_SUPPORTED_SCHEMAS = ['1.0', '1.1', '1.2'];
const FASTILIE_AI_SYNC_MAX_JSON_BYTES = 10 * 1024 * 1024;   // 10 MB
const FASTILIE_AI_SYNC_MAX_ZIP_BYTES = 30 * 1024 * 1024;    // 30 MB
const FASTILIE_AI_SYNC_MAX_UNZIP_BYTES = 60 * 1024 * 1024;  // 60 MB
const FASTILIE_AI_SYNC_MAX_IMAGES = 100;
const FASTILIE_AI_SYNC_MAX_SINGLE_IMAGE = 5 * 1024 * 1024;  // 5 MB
const FASTILIE_AI_SYNC_MAX_SNAPSHOTS = 15;

/** Ready-to-copy Persian prompt guiding any AI to optimize exported pack.json safely. */
function fi_ai_sync_default_prompt(): string {
  return <<<'TXT'
تو متخصص سئو، کپی‌رایتینگ و ویراستاری وب فارسی هستی. فایل `pack.json` که برایت فرستادم خروجی رسمی محتوای سایت فستی‌لای (نسخه 1.2) است.

قوانین اجباری هنگام ویرایش:
1. ساختار JSON، فیلد `schema_version`، و کلیدها/شناسه‌ها (`key`، `page`، `id`، `slug`) را به هیچ وجه تغییر نده یا ترجمه نکن؛ مگر آنکه صراحتاً بخواهم پست یا دیدگاه جدید بسازی.
2. مقادیر قابل ویرایش:
   - در `pages`: فیلدهای `content`، `seo` (`title`، `description`، `og_title`، `og_description`، `canonical`) و `images.*.alt` (لینک‌های `<a href="...">` داخل متن حفظ می‌شوند).
   - در `blog.posts`: فیلدهای `title`، `excerpt`، `body`/`content`، `category`، `tags` (آرایه‌ای از برچسب‌ها)، `seo_title`، `seo_description` (ویدیوهای امن `<video>` و embed آپارات/یوتیوب حفظ می‌شوند).
   - در `reviews`: فیلدهای `target_type` (`post` یا `product`)، `target_id` (اسلاگ مقاله، فارسی یا انگلیسی)، `author_name`، `body`، `rating` (۱ تا ۵)، `status` (`approved`)، `created_at` (تاریخ پراکنده ISO-8601 مثل `2026-10-14T11:20:00+03:30`)، `admin_reply` و `reply_at` (تاریخ پاسخ مدیر با فاصله زمانی بعد از `created_at`). تاریخ‌های آینده به‌صورت خودکار و تدریجی منتشر می‌شوند.
   - در `campaigns`: فیلدهای `title`، `subtitle`، `cta_text`، `badge`
   - در `shop.products`: فقط `title`، `short_desc`، `description`، `seo_title`، `seo_desc`، `image`، `gallery` و `attributes` (قیمت، موجودی و سفارش‌ها قفل امنیتی دارند)
   - در `shop.categories`: فقط `name` و `description` (سئوی دسته‌بندی‌های فروشگاه)
3. از قرار دادن تگ‌های `<script>`، کد PHP، `javascript:` یا رویدادهای `onclick`/`onerror` خودداری کن.
4. اگر فقط بخشی از صفحات، مقالات یا دیدگاه‌ها را تغییر دادی یا فقط فایل دیدگاه‌ها را می‌فرستی، سیستم در حالت Patch کار می‌کند و موارد غایب را پاک نمی‌کند.
5. خروجی نهایی را دقیقاً به‌صورت یک فایل JSON معتبر (UTF-8) با همین ساختار تحویل بده تا مستقیم در پنل فستی‌لای بارگذاری کنم.

درخواست من برای این بسته:
[اینجا بنویس چه تغییری می‌خواهی؛ مثلاً: متن لندینگ‌ها را حرفه‌ای‌تر و فروش‌محور کن، عنوان و توضیحات سئو را بهینه کن، و برای دیدگاه‌ها پاسخ محترمانه بنویس.]
TXT;
}

/** Strict plain-text sanitizer for content/SEO/title fields (blocks scripts & event handlers). */
function fi_ai_sync_sanitize_text(mixed $val, int $maxLen = 20000): string {
  if (!is_string($val) && !is_numeric($val)) {
    return '';
  }
  $s = str_replace("\0", '', (string)$val);
  $s = (string)preg_replace('/<\s*(script|iframe|object|embed|style|link|meta)\b[^>]*>.*?<\s*\/\s*\1\s*>/is', '', $s);
  $s = (string)preg_replace('/<\s*(script|iframe|object|embed|style|link|meta)\b[^>]*\/?>/is', '', $s);
  $s = (string)preg_replace('/\bon[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $s);
  $s = (string)preg_replace('/(?:javascript|vbscript|data\s*:\s*text\/html)\s*:/i', '', $s);
  $s = trim($s);
  if (strlen($s) > $maxLen) {
    $s = substr($s, 0, $maxLen);
  }
  return $s;
}

/** Strict single-line plain text (no HTML tags) for SEO titles, descriptions, categories, replies. */
function fi_ai_sync_sanitize_plain(mixed $val, int $maxLen = 500): string {
  $s = fi_ai_sync_sanitize_text($val, $maxLen * 2);
  $s = strip_tags($s);
  $s = trim((string)preg_replace('/\s+/u', ' ', $s));
  if (strlen($s) > $maxLen) {
    $s = substr($s, 0, $maxLen);
  }
  return $s;
}

/** Safe HTML sanitizer for blog post / product HTML content (preserves safe <a>, <video>, and allowlisted Aparat/YouTube <iframe> embeds). */
function fi_ai_sync_sanitize_html(mixed $val, int $maxLen = 100000): string {
  if (!is_string($val) && !is_numeric($val)) {
    return '';
  }
  $raw = str_replace("\0", '', (string)$val);
  $allowedFrames = [];
  $raw = (string)preg_replace_callback('/<\s*iframe\b([^>]*)>(?:.*?<\s*\/\s*iframe\s*>)?/is', static function (array $m) use (&$allowedFrames): string {
    $attrs = (string)($m[1] ?? '');
    if (preg_match('/\bsrc\s*=\s*(?:"([^"]+)"|\'([^\']+)\')/i', $attrs, $sm)) {
      $src = trim((string)($sm[1] !== '' ? $sm[1] : ($sm[2] ?? '')));
      if (preg_match('#^https://(?:www\.)?(?:aparat\.com/video/video/embed/|youtube\.com/embed/|youtube-nocookie\.com/embed/)[a-zA-Z0-9._/?=&%-]+$#i', $src)) {
        $tok = '__FI_SAFE_IFRAME_' . count($allowedFrames) . '__';
        $safeSrc = htmlspecialchars($src, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $allowedFrames[$tok] = '<iframe src="' . $safeSrc . '" allowfullscreen loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>';
        return $tok;
      }
    }
    return '';
  }, $raw);

  $s = fi_ai_sync_sanitize_text($raw, $maxLen);
  $s = (string)preg_replace('/<\?(?:php|=)?.*?\?>/is', '', $s);
  $s = str_replace(['<?php', '<?='], '', $s);
  if (!empty($allowedFrames)) {
    $s = strtr($s, $allowedFrames);
  }
  return $s;
}

/** Convert a page filename or route (e.g. index.html, services.html, /about) to canonical seo.json URL key. */
function fi_ai_sync_page_to_seo_url(string $pg): string {
  $p = trim($pg);
  if ($p === '' || strtolower($p) === 'index.html' || $p === '/') return '/';
  if (function_exists('fi_seo_clean_url')) {
    return fi_seo_clean_url($p);
  }
  if (!str_starts_with($p, '/')) $p = '/' . $p;
  $p = (string)preg_replace('#\.html$#i', '', $p);
  return $p === '' ? '/' : rtrim($p, '/');
}

/** Sanitize blog post tags array (up to 20 unique short plain tags). */
function fi_ai_sync_sanitize_tags(mixed $raw): array {
  if (!is_array($raw)) {
    if (is_string($raw) && trim($raw) !== '') {
      $raw = preg_split('/[,،]+/u', $raw) ?: [];
    } else {
      return [];
    }
  }
  $out = [];
  $seen = [];
  foreach ($raw as $t) {
    $clean = fi_ai_sync_sanitize_plain($t, 40);
    if ($clean === '') continue;
    $k = mb_strtolower($clean, 'UTF-8');
    if (isset($seen[$k])) continue;
    $seen[$k] = true;
    $out[] = $clean;
    if (count($out) >= 20) break;
  }
  return $out;
}

/** Extract local /... image URLs embedded inside HTML content (<img src="/...">) for ZIP export. */
function fi_ai_sync_extract_local_images_from_html(string $html): array {
  if ($html === '' || !str_contains(strtolower($html), '<img')) return [];
  $out = [];
  if (preg_match_all('/<\s*img\b[^>]*\bsrc\s*=\s*(?:"([^"]+)"|\'([^\']+)\')/i', $html, $matches)) {
    foreach ($matches[1] as $i => $u1) {
      $u = trim($u1 !== '' ? $u1 : (string)($matches[2][$i] ?? ''));
      if ($u !== '' && str_starts_with($u, '/') && !str_starts_with($u, '//')) {
        $out[$u] = true;
      }
    }
  }
  return array_keys($out);
}

/** Validate image or CTA URLs (only safe relative/root paths or https/http URLs). */
function fi_ai_sync_safe_image_url(mixed $val): ?string {
  if (!is_string($val)) return null;
  $u = trim(str_replace("\0", '', $val));
  if ($u === '') return '';
  if (strlen($u) > 1000) return null;
  if (preg_match('/^\s*(?:javascript|vbscript|data):/i', $u)) return null;
  if (str_contains($u, '..')) return null;
  if (str_starts_with($u, '/') || str_starts_with($u, '#') || preg_match('/^https?:\/\/[^\s"\'<>]+$/i', $u)) {
    return $u;
  }
  if (preg_match('/^[a-zA-Z0-9._\/-]+$/', $u)) {
    return $u;
  }
  return null;
}

/** Inspect binary image bytes and return canonical extension (jpg/png/webp/gif) or null if invalid/spoofed. */
function fi_ai_sync_verify_image_bytes(string $bytes): ?string {
  if ($bytes === '' || strlen($bytes) > FASTILIE_AI_SYNC_MAX_SINGLE_IMAGE) {
    return null;
  }
  if (preg_match('/<\?(?:php|=)|<svg\b|<script\b/i', substr($bytes, 0, 4096))) {
    return null;
  }
  $info = @getimagesizefromstring($bytes);
  if (!is_array($info) || empty($info['mime'])) {
    return null;
  }
  $map = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'image/gif'  => 'gif',
  ];
  return $map[strtolower((string)$info['mime'])] ?? null;
}

/** Module library loaders (work both under FASTILIE_ROOT and isolated test roots). */
function fi_ai_sync_load_module_file(string $relPath, string $checkFn, string $root = FASTILIE_ROOT): bool {
  if (function_exists($checkFn)) return true;
  foreach ([rtrim($root, '/') . '/' . ltrim($relPath, '/'), rtrim(FASTILIE_ROOT, '/') . '/' . ltrim($relPath, '/')] as $cand) {
    if (is_file($cand)) {
      require_once $cand;
      if (function_exists($checkFn)) return true;
    }
  }
  return false;
}

function fi_ai_sync_load_blog_lib(string $root = FASTILIE_ROOT): bool {
  return fi_ai_sync_load_module_file('modules/blog/lib.php', 'fi_blog_data_read', $root);
}
function fi_ai_sync_load_reviews_lib(string $root = FASTILIE_ROOT): bool {
  return fi_ai_sync_load_module_file('modules/reviews/reviews-core.php', 'fi_reviews_list', $root);
}
function fi_ai_sync_load_campaigns_lib(string $root = FASTILIE_ROOT): bool {
  return fi_ai_sync_load_module_file('modules/campaigns/campaigns-core.php', 'fi_campaigns_read_all', $root);
}
function fi_ai_sync_load_shop_lib(string $root = FASTILIE_ROOT): bool {
  fi_ai_sync_load_module_file('modules/shop/shop-core.php', 'fi_shop_pdo', $root);
  return fi_ai_sync_load_module_file('modules/shop/products-core.php', 'fi_shop_products_list', $root);
}

/** Group storage/content.json keys into readable pages/routes using mapping + seo keys. */
function fi_ai_sync_list_pages(string $root = FASTILIE_ROOT): array {
  $d = fi_read($root);
  $content = is_array($d['content'] ?? null) ? $d['content'] : [];
  $images = is_array($d['images'] ?? null) ? $d['images'] : [];
  $seo = is_array($d['seo'] ?? null) ? $d['seo'] : [];
  $mapping = is_array($d['mapping'] ?? null) ? $d['mapping'] : [];

  $pages = [];
  $keyToPage = [];

  foreach ($mapping as $m) {
    if (!is_array($m)) continue;
    $k = (string)($m['key'] ?? '');
    $pg = trim((string)($m['page'] ?? ($m['file'] ?? 'index.html')));
    if ($pg === '') $pg = 'index.html';
    if ($k !== '') $keyToPage[$k] = $pg;
    if (!isset($pages[$pg])) $pages[$pg] = ['page' => $pg, 'content_keys' => [], 'image_keys' => [], 'has_seo' => false];
  }

  foreach (array_keys($content) as $k) {
    $ks = (string)$k;
    $pg = $keyToPage[$ks] ?? (str_contains($ks, '::') ? explode('::', $ks, 2)[0] : 'index.html');
    if ($pg === '') $pg = 'index.html';
    if (!isset($pages[$pg])) $pages[$pg] = ['page' => $pg, 'content_keys' => [], 'image_keys' => [], 'has_seo' => false];
    $pages[$pg]['content_keys'][] = $ks;
  }

  foreach (array_keys($images) as $k) {
    $ks = (string)$k;
    $pg = $keyToPage[$ks] ?? (str_contains($ks, '::') ? explode('::', $ks, 2)[0] : 'index.html');
    if ($pg === '') $pg = 'index.html';
    if (!isset($pages[$pg])) $pages[$pg] = ['page' => $pg, 'content_keys' => [], 'image_keys' => [], 'has_seo' => false];
    $pages[$pg]['image_keys'][] = $ks;
  }

  $seoStatePages = function_exists('fi_seo_read') ? (array)(fi_seo_read($root)['pages'] ?? []) : [];
  if (function_exists('fi_seo_discover_html_pages')) {
    foreach (fi_seo_discover_html_pages($root) as $hp) {
      $pg = basename((string)($hp['file'] ?? ''));
      if ($pg === '') continue;
      if (!isset($pages[$pg])) $pages[$pg] = ['page' => $pg, 'content_keys' => [], 'image_keys' => [], 'has_seo' => false];
    }
  }
  foreach ($pages as $pg => &$infoRef) {
    $seoUrl = fi_ai_sync_page_to_seo_url((string)$pg);
    $meta = $seoStatePages[$seoUrl] ?? $seoStatePages['/' . ltrim((string)$pg, '/')] ?? null;
    if (is_array($meta) && (trim((string)($meta['title'] ?? '')) !== '' || trim((string)($meta['description'] ?? '')) !== '')) {
      $infoRef['has_seo'] = true;
    }
  }
  unset($infoRef);

  ksort($pages);
  $out = [];
  foreach ($pages as $pg => $info) {
    $out[] = [
      'page' => $pg,
      'content_count' => count($info['content_keys']),
      'image_count' => count($info['image_keys']),
      'has_seo' => (bool)$info['has_seo'],
    ];
  }
  return $out;
}

/** Return counts of all syncable scopes for the admin dashboard. */
function fi_ai_sync_scope_counts(string $root = FASTILIE_ROOT): array {
  $counts = [
    'pages' => count(fi_ai_sync_list_pages($root)),
    'blog' => 0,
    'reviews' => 0,
    'campaigns' => 0,
    'shop' => 0,
    'shop_categories' => 0,
    'shop_available' => false,
  ];
  if (fi_ai_sync_load_blog_lib($root)) {
    $counts['blog'] = count((array)(fi_blog_data_read($root)['posts'] ?? []));
  }
  if (fi_ai_sync_load_reviews_lib($root)) {
    try {
      $rv = fi_reviews_list([], false, $root);
      $counts['reviews'] = is_array($rv['items'] ?? null) ? count($rv['items']) : 0;
    } catch (Throwable $e) {}
  }
  if (fi_ai_sync_load_campaigns_lib($root)) {
    try {
      $counts['campaigns'] = count(fi_campaigns_read_all($root));
    } catch (Throwable $e) {}
  }
  if (function_exists('fi_db_is_sql') && fi_db_is_sql($root) && fi_ai_sync_load_shop_lib($root)) {
    try {
      $counts['shop_available'] = true;
      $prods = fi_shop_products_list(['limit' => 500], false, $root);
      $counts['shop'] = is_array($prods) ? count($prods) : 0;
      $cats = function_exists('fi_shop_categories_list') ? fi_shop_categories_list($root) : [];
      $counts['shop_categories'] = is_array($cats) ? count($cats) : 0;
    } catch (Throwable $e) {}
  }
  return $counts;
}

/** Build exportable AI Content Pack array (schema_version 1.1). */
function fi_ai_sync_build_pack(array $opts = [], string $root = FASTILIE_ROOT): array {
  $includePages = !array_key_exists('include_pages', $opts) || !empty($opts['include_pages']);
  $includeBlog = !array_key_exists('include_blog', $opts) || !empty($opts['include_blog']);
  $includeReviews = !empty($opts['include_reviews']);
  $includeCampaigns = !empty($opts['include_campaigns']);
  $includeShop = !empty($opts['include_shop']);

  $selectedPages = is_array($opts['pages'] ?? null)
    ? array_values(array_filter(array_map('strval', $opts['pages']), static fn($v): bool => $v !== ''))
    : [];
  $selectedSet = !empty($selectedPages) ? array_flip($selectedPages) : null;

  $cfg = fi_config();
  $pack = [
    'schema_version' => FASTILIE_AI_SYNC_SCHEMA_VERSION,
    'exported_at' => gmdate('c'),
    'site' => [
      'name' => (string)($cfg['site_name'] ?? 'Fastilie Site'),
      'base_url' => (string)($cfg['base_url'] ?? ''),
    ],
    'ai_instructions' => [
      'mode' => 'patch_upsert',
      'rules' => [
        'Keep schema_version, page names, content keys, image keys, post/review/campaign/product ids and slugs intact.',
        'Omitted items are NEVER deleted on import (truncation-safe).',
        'For shop.products, only text/SEO/attributes are writable; price, stock, and orders are strictly read-only.',
        'Do not inject <script>, <iframe>, PHP tags, or inline on*= event handlers.',
      ],
    ],
  ];

  $referencedImages = [];

  if ($includePages) {
    $d = fi_read($root);
    $content = is_array($d['content'] ?? null) ? $d['content'] : [];
    $images = is_array($d['images'] ?? null) ? $d['images'] : [];
    $seo = is_array($d['seo'] ?? null) ? $d['seo'] : [];
    $mapping = is_array($d['mapping'] ?? null) ? $d['mapping'] : [];

    $keyToPage = [];
    foreach ($mapping as $m) {
      if (is_array($m) && !empty($m['key'])) {
        $pg = trim((string)($m['page'] ?? ($m['file'] ?? 'index.html')));
        $keyToPage[(string)$m['key']] = $pg !== '' ? $pg : 'index.html';
      }
    }

    $grouped = [];
    $ensure = static function (string $pg) use (&$grouped): void {
      if (!isset($grouped[$pg])) {
        $grouped[$pg] = ['seo' => [], 'content' => [], 'images' => []];
      }
    };

    foreach ($content as $k => $v) {
      $ks = (string)$k;
      $pg = $keyToPage[$ks] ?? (str_contains($ks, '::') ? explode('::', $ks, 2)[0] : 'index.html');
      if ($pg === '') $pg = 'index.html';
      if ($selectedSet !== null && !isset($selectedSet[$pg])) continue;
      $ensure($pg);
      $grouped[$pg]['content'][$ks] = is_scalar($v) ? (string)$v : '';
    }

    foreach ($images as $k => $v) {
      $ks = (string)$k;
      $pg = $keyToPage[$ks] ?? (str_contains($ks, '::') ? explode('::', $ks, 2)[0] : 'index.html');
      if ($pg === '') $pg = 'index.html';
      if ($selectedSet !== null && !isset($selectedSet[$pg])) continue;
      $ensure($pg);
      $grouped[$pg]['images'][$ks] = is_array($v) ? $v : (is_scalar($v) ? (string)$v : '');
      $src = is_array($v) ? (string)($v['src'] ?? '') : (is_scalar($v) ? (string)$v : '');
      if ($src !== '' && str_starts_with($src, '/')) {
        $referencedImages[$src] = true;
      }
    }

    $discoveredMeta = [];
    if (function_exists('fi_seo_discover_html_pages')) {
      foreach (fi_seo_discover_html_pages($root) as $hp) {
        $pg = basename((string)($hp['file'] ?? ''));
        if ($pg === '') continue;
        $discoveredMeta[$pg] = $hp;
        if ($selectedSet !== null && !isset($selectedSet[$pg])) continue;
        $ensure($pg);
      }
    }
    $seoStatePages = function_exists('fi_seo_read') ? (array)(fi_seo_read($root)['pages'] ?? []) : [];
    foreach ($grouped as $pg => &$pgData) {
      $seoUrl = fi_ai_sync_page_to_seo_url((string)$pg);
      $savedSeo = is_array($seoStatePages[$seoUrl] ?? null)
        ? $seoStatePages[$seoUrl]
        : (is_array($seoStatePages['/' . ltrim((string)$pg, '/')] ?? null) ? $seoStatePages['/' . ltrim((string)$pg, '/')] : []);
      $htmlMeta = $discoveredMeta[$pg] ?? [];
      $pgData['seo'] = [
        'title' => (string)($savedSeo['title'] ?? ($htmlMeta['title'] ?? '')),
        'description' => (string)($savedSeo['description'] ?? ($htmlMeta['description'] ?? '')),
        'og_title' => (string)($savedSeo['og_title'] ?? ''),
        'og_description' => (string)($savedSeo['og_description'] ?? ''),
        'og_image' => (string)($savedSeo['og_image'] ?? ''),
        'canonical' => (string)($savedSeo['canonical'] ?? ''),
        'noindex' => !empty($savedSeo['noindex']),
      ];
    }
    unset($pgData);

    ksort($grouped);
    $pack['pages'] = $grouped;
  }

  if ($includeBlog && fi_ai_sync_load_blog_lib($root)) {
    $blog = fi_blog_data_read($root);
    $postsOut = [];
    foreach ((array)($blog['posts'] ?? []) as $p) {
      if (!is_array($p)) continue;
      $item = [
        'id' => (string)($p['id'] ?? ''),
        'title' => (string)($p['title'] ?? ''),
        'slug' => (string)($p['slug'] ?? ''),
        'status' => (string)($p['status'] ?? 'draft'),
        'category' => (string)($p['category'] ?? ''),
        'excerpt' => (string)($p['excerpt'] ?? ''),
      ];
      $item['tags'] = fi_ai_sync_sanitize_tags($p['tags'] ?? []);
      if (array_key_exists('body', $p)) {
        $item['body'] = (string)$p['body'];
        foreach (fi_ai_sync_extract_local_images_from_html($item['body']) as $imgUrl) $referencedImages[$imgUrl] = true;
      }
      if (array_key_exists('content', $p)) {
        $item['content'] = (string)$p['content'];
        foreach (fi_ai_sync_extract_local_images_from_html($item['content']) as $imgUrl) $referencedImages[$imgUrl] = true;
      }
      if (array_key_exists('seo_title', $p)) $item['seo_title'] = (string)$p['seo_title'];
      if (array_key_exists('seo_description', $p)) $item['seo_description'] = (string)$p['seo_description'];
      if (array_key_exists('cover', $p)) {
        $item['cover'] = (string)$p['cover'];
        if (str_starts_with($item['cover'], '/')) $referencedImages[$item['cover']] = true;
      }
      $postsOut[] = $item;
    }
    $pack['blog'] = [
      'title' => (string)($blog['title'] ?? 'وبلاگ'),
      'description' => (string)($blog['description'] ?? ''),
      'posts' => $postsOut,
    ];
  }

  if ($includeReviews && fi_ai_sync_load_reviews_lib($root)) {
    try {
      $rv = fi_reviews_list([], false, $root);
      $items = [];
      foreach ((array)($rv['items'] ?? []) as $r) {
        if (!is_array($r)) continue;
        $items[] = [
          'id' => (int)($r['id'] ?? 0),
          'target_type' => (string)($r['target_type'] ?? 'page'),
          'target_id' => (string)($r['target_id'] ?? 'index.html'),
          'author_name' => (string)($r['author_name'] ?? ''),
          'rating' => (int)($r['rating'] ?? 5),
          'body' => (string)($r['body'] ?? ''),
          'status' => (string)($r['status'] ?? 'approved'),
          'created_at' => (string)($r['created_at'] ?? ''),
          'admin_reply' => (string)($r['admin_reply'] ?? ''),
          'reply_at' => (string)($r['reply_at'] ?? ''),
        ];
      }
      $pack['reviews'] = $items;
    } catch (Throwable $e) {
      $pack['reviews'] = [];
    }
  }

  if ($includeCampaigns && fi_ai_sync_load_campaigns_lib($root)) {
    try {
      $camps = fi_campaigns_read_all($root);
      $outCamps = [];
      foreach ($camps as $c) {
        if (!is_array($c)) continue;
        $outCamps[] = [
          'id' => (string)($c['id'] ?? ''),
          'title' => (string)($c['title'] ?? ''),
          'subtitle' => (string)($c['subtitle'] ?? ''),
          'badge' => (string)($c['badge'] ?? ''),
          'cta_text' => (string)($c['cta_text'] ?? ''),
          'cta_url' => (string)($c['cta_url'] ?? ''),
          'placement' => (string)($c['placement'] ?? 'top_bar'),
          'enabled' => !empty($c['enabled']),
        ];
      }
      $pack['campaigns'] = $outCamps;
    } catch (Throwable $e) {
      $pack['campaigns'] = [];
    }
  }

  if ($includeShop && function_exists('fi_db_is_sql') && fi_db_is_sql($root) && fi_ai_sync_load_shop_lib($root)) {
    try {
      $prods = fi_shop_products_list(['limit' => 500], false, $root);
      $outProds = [];
      foreach ($prods as $pr) {
        if (!is_array($pr)) continue;
        $pImg = (string)($pr['image'] ?? '');
        $pGal = is_array($pr['gallery'] ?? null) ? array_values(array_filter(array_map('strval', $pr['gallery']), static fn($u) => $u !== '')) : [];
        $pDesc = (string)($pr['description'] ?? '');
        if ($pImg !== '' && str_starts_with($pImg, '/')) $referencedImages[$pImg] = true;
        foreach ($pGal as $gu) {
          if (str_starts_with($gu, '/')) $referencedImages[$gu] = true;
        }
        foreach (fi_ai_sync_extract_local_images_from_html($pDesc) as $imgUrl) {
          $referencedImages[$imgUrl] = true;
        }
        $outProds[] = [
          'id' => (int)($pr['id'] ?? 0),
          'slug' => (string)($pr['slug'] ?? ''),
          'title' => (string)($pr['title'] ?? ''),
          'short_desc' => (string)($pr['short_desc'] ?? ($pr['excerpt'] ?? '')),
          'description' => $pDesc,
          'seo_title' => (string)($pr['seo_title'] ?? ''),
          'seo_desc' => (string)($pr['seo_desc'] ?? ''),
          'image' => $pImg,
          'gallery' => $pGal,
          'attributes' => is_array($pr['attributes'] ?? null) ? $pr['attributes'] : [],
        ];
      }
      $outCats = [];
      if (function_exists('fi_shop_categories_list')) {
        foreach (fi_shop_categories_list($root) as $ct) {
          if (!is_array($ct)) continue;
          $outCats[] = [
            'id' => (int)($ct['id'] ?? 0),
            'slug' => (string)($ct['slug'] ?? ''),
            'name' => (string)($ct['name'] ?? ''),
            'description' => (string)($ct['description'] ?? ''),
          ];
        }
      }
      $pack['shop'] = ['products' => $outProds, 'categories' => $outCats];
    } catch (Throwable $e) {
      $pack['shop'] = ['products' => [], 'categories' => []];
    }
  }

  return ['pack' => $pack, 'referenced_images' => array_keys($referencedImages)];
}

/** Build a ZIP archive containing pack.json + validated local referenced images. */
function fi_ai_sync_export_zip(array $opts, string $root = FASTILIE_ROOT): array {
  if (!class_exists(ZipArchive::class)) {
    return ['ok' => false, 'error' => 'php_zip_missing', 'message' => 'افزونه ZipArchive روی سرور فعال نیست؛ از خروجی JSON استفاده کنید.'];
  }
  $built = fi_ai_sync_build_pack($opts, $root);
  $json = json_encode($built['pack'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
  if ($json === false) {
    return ['ok' => false, 'error' => 'json_encode_failed', 'message' => 'خطا در تولید JSON بسته محتوایی.'];
  }

  $tmpDir = rtrim($root, '/') . '/storage/tmp';
  if (!is_dir($tmpDir)) @mkdir($tmpDir, 0750, true);
  $zipPath = $tmpDir . '/ai-pack-' . bin2hex(random_bytes(6)) . '.zip';

  $zip = new ZipArchive();
  if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    return ['ok' => false, 'error' => 'zip_create_failed', 'message' => 'امکان ساخت فایل ZIP روی سرور وجود ندارد.'];
  }
  $zip->addFromString('pack.json', $json);

  $rootReal = realpath($root);
  $addedBytes = 0;
  $addedCount = 0;
  if ($rootReal !== false && !empty($opts['include_images'])) {
    foreach ($built['referenced_images'] as $relUrl) {
      if ($addedCount >= FASTILIE_AI_SYNC_MAX_IMAGES) break;
      $cleanRel = ltrim((string)parse_url($relUrl, PHP_URL_PATH), '/');
      if ($cleanRel === '' || str_contains($cleanRel, '..') || str_starts_with($cleanRel, 'storage/') || str_starts_with($cleanRel, 'config/')) {
        continue;
      }
      $abs = realpath($rootReal . '/' . $cleanRel);
      if ($abs === false || !is_file($abs) || !str_starts_with($abs, $rootReal . DIRECTORY_SEPARATOR)) {
        continue;
      }
      $sz = (int)(filesize($abs) ?: 0);
      if ($sz <= 0 || $sz > FASTILIE_AI_SYNC_MAX_SINGLE_IMAGE || ($addedBytes + $sz) > FASTILIE_AI_SYNC_MAX_ZIP_BYTES) {
        continue;
      }
      $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
      if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
        continue;
      }
      $zip->addFile($abs, 'images/' . basename($abs));
      $addedBytes += $sz;
      $addedCount++;
    }
  }
  $zip->close();
  return ['ok' => true, 'zip_path' => $zipPath, 'image_count' => $addedCount];
}

/** Parse and validate an uploaded .json or .zip file (or raw JSON string). */
function fi_ai_sync_parse_upload(string $filePath, string $originalName, bool $isRawJsonString = false): array {
  $warnings = [];
  $images = [];
  $rawJson = '';

  if ($isRawJsonString) {
    if (strlen($filePath) > FASTILIE_AI_SYNC_MAX_JSON_BYTES) {
      return ['ok' => false, 'error' => 'json_too_large', 'message' => 'حجم متن JSON بیش از حد مجاز (۱۰ مگابایت) است.'];
    }
    $rawJson = $filePath;
  } else {
    if (!is_file($filePath) || !is_readable($filePath)) {
      return ['ok' => false, 'error' => 'file_unreadable', 'message' => 'فایل آپلودشده قابل خواندن نیست.'];
    }
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $size = (int)(filesize($filePath) ?: 0);
    if ($ext === 'zip') {
      if (!class_exists(ZipArchive::class)) {
        return ['ok' => false, 'error' => 'php_zip_missing', 'message' => 'افزونه ZipArchive در PHP فعال نیست؛ فایل pack.json را مستقیم آپلود کنید.'];
      }
      if ($size <= 0 || $size > FASTILIE_AI_SYNC_MAX_ZIP_BYTES) {
        return ['ok' => false, 'error' => 'zip_size_invalid', 'message' => 'حجم فایل ZIP نامعتبر یا بیش از سقف مجاز (۳۰ مگابایت) است.'];
      }
      $zip = new ZipArchive();
      if ($zip->open($filePath) !== true) {
        return ['ok' => false, 'error' => 'zip_corrupt', 'message' => 'فایل ZIP خراب است یا قابل باز کردن نیست.'];
      }
      $totalUnzipped = 0;
      $imgCount = 0;
      try {
        for ($i = 0; $i < $zip->numFiles; $i++) {
          $stat = $zip->statIndex($i);
          if (!is_array($stat)) continue;
          $entry = (string)($stat['name'] ?? '');
          if ($entry === '' || str_ends_with($entry, '/')) continue;
          if (str_contains($entry, '..') || str_contains($entry, '\\') || str_contains($entry, "\0") || str_starts_with($entry, '/')) {
            return ['ok' => false, 'error' => 'zip_slip_detected', 'message' => 'مسیر غیرمجاز (Zip Slip) داخل فایل ZIP شناسایی و مسدود شد.'];
          }
          $opsys = 0;
          $attr = 0;
          if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX) {
            $mode = ($attr >> 16) & 0170000;
            if ($mode === 0120000) {
              return ['ok' => false, 'error' => 'zip_symlink_detected', 'message' => 'فایل Symlink داخل ZIP به دلایل امنیتی مسدود شد.'];
            }
          }
          $entrySize = (int)($stat['size'] ?? 0);
          $totalUnzipped += $entrySize;
          if ($totalUnzipped > FASTILIE_AI_SYNC_MAX_UNZIP_BYTES) {
            return ['ok' => false, 'error' => 'zip_bomb_detected', 'message' => 'حجم بازشده فایل ZIP بیش از سقف امنیتی (۶۰ مگابایت) است.'];
          }

          $baseLower = strtolower(basename($entry));
          $entryExt = strtolower(pathinfo($baseLower, PATHINFO_EXTENSION));
          if (in_array($entryExt, ['php', 'phtml', 'phar', 'htaccess', 'sh', 'exe', 'js', 'html', 'htm', 'svg'], true) || str_contains($baseLower, '.php.')) {
            return ['ok' => false, 'error' => 'forbidden_file_in_zip', 'message' => 'فایل غیرمجاز (' . basename($entry) . ') داخل ZIP شناسایی و کل بسته رد شد.'];
          }

          if ($entry === 'pack.json' || $baseLower === 'pack.json') {
            if ($entrySize > FASTILIE_AI_SYNC_MAX_JSON_BYTES) {
              return ['ok' => false, 'error' => 'json_too_large', 'message' => 'فایل pack.json داخل ZIP بیش از ۱۰ مگابایت است.'];
            }
            $rawJson = (string)$zip->getFromIndex($i);
          } elseif (str_starts_with($entry, 'images/')) {
            if ($imgCount >= FASTILIE_AI_SYNC_MAX_IMAGES) {
              $warnings[] = 'بیش از ' . FASTILIE_AI_SYNC_MAX_IMAGES . ' تصویر در ZIP وجود داشت؛ تصاویر اضافه نادیده گرفته شدند.';
              continue;
            }
            $bytes = (string)$zip->getFromIndex($i);
            $realExt = fi_ai_sync_verify_image_bytes($bytes);
            if ($realExt === null) {
              return ['ok' => false, 'error' => 'invalid_image_in_zip', 'message' => 'فایل تصویری نامعتبر یا جعلی در ZIP شناسایی شد: ' . basename($entry)];
            }
            $origBase = basename($entry);
            $stem = preg_replace('/[^a-zA-Z0-9_-]/', '-', pathinfo($origBase, PATHINFO_FILENAME)) ?: 'img';
            $safeName = substr($stem, 0, 60) . '.' . $realExt;
            $images[$origBase] = ['bytes' => $bytes, 'ext' => $realExt, 'safe_name' => $safeName];
            $imgCount++;
          }
        }
      } finally {
        $zip->close();
      }
      if ($rawJson === '') {
        return ['ok' => false, 'error' => 'missing_pack_json', 'message' => 'فایل pack.json داخل آرشیو ZIP پیدا نشد.'];
      }
    } elseif ($ext === 'json') {
      if ($size <= 0 || $size > FASTILIE_AI_SYNC_MAX_JSON_BYTES) {
        return ['ok' => false, 'error' => 'json_size_invalid', 'message' => 'حجم فایل JSON نامعتبر یا بیش از ۱۰ مگابایت است.'];
      }
      $rawJson = (string)file_get_contents($filePath);
    } else {
      return ['ok' => false, 'error' => 'invalid_extension', 'message' => 'فقط فایل‌های .json یا .zip مجاز هستند.'];
    }
  }

  $trimmed = trim($rawJson);
  if (str_starts_with($trimmed, '```')) {
    $trimmed = (string)preg_replace('/^```(?:json)?\s*/i', '', $trimmed);
    $trimmed = (string)preg_replace('/\s*```$/', '', $trimmed);
  }
  $pack = json_decode($trimmed, true);
  if (!is_array($pack)) {
    return [
      'ok' => false,
      'error' => 'invalid_json',
      'message' => 'ساختار JSON نامعتبر یا ناقص است (احتمالاً خروجی هوش مصنوعی وسط کار قطع شده است): ' . json_last_error_msg(),
    ];
  }
  $ver = (string)($pack['schema_version'] ?? '');
  if (!in_array($ver, FASTILIE_AI_SYNC_SUPPORTED_SCHEMAS, true)) {
    return [
      'ok' => false,
      'error' => 'unsupported_schema_version',
      'message' => 'نسخه اسکیما (' . ($ver !== '' ? $ver : 'نامشخص') . ') پشتیبانی نمی‌شود؛ نسخه‌های معتبر 1.0، 1.1 و 1.2 هستند.',
    ];
  }
  if (!isset($pack['pages']) && !isset($pack['blog']) && !isset($pack['reviews']) && !isset($pack['campaigns']) && !isset($pack['shop'])) {
    return [
      'ok' => false,
      'error' => 'empty_pack',
      'message' => 'بسته ارسالی هیچ بخش معتبری (pages، blog، reviews، campaigns یا shop) برای اعمال ندارد.',
    ];
  }

  return ['ok' => true, 'pack' => $pack, 'images' => $images, 'warnings' => $warnings];
}

/** Pure read-only Dry-Run Diff analyzer (zero disk mutations). */
function fi_ai_sync_analyze_pack(array $pack, array $uploadedImages = [], array $opts = [], string $root = FASTILIE_ROOT): array {
  $allowDeletes = !empty($opts['allow_deletes']);
  $d = fi_read($root);
  $curContent = is_array($d['content'] ?? null) ? $d['content'] : [];
  $curImages = is_array($d['images'] ?? null) ? $d['images'] : [];
  $curSeoPages = function_exists('fi_seo_read') ? (array)(fi_seo_read($root)['pages'] ?? []) : [];

  $plan = [
    'content_updates' => [],
    'seo_updates' => [],
    'image_updates' => [],
    'blog_settings' => null,
    'blog_upserts' => [],
    'blog_deletes' => [],
    'reviews_updates' => [],
    'reviews_creates' => [],
    'campaigns_upserts' => [],
    'shop_product_updates' => [],
    'shop_category_updates' => [],
    'media_files' => array_keys($uploadedImages),
  ];
  $diffs = [];
  $warnings = [];
  $rejected = 0;

  $pushDiff = static function (string $section, string $target, string $action, string $before, string $after) use (&$diffs): void {
    if (count($diffs) >= 100) return;
    $diffs[] = [
      'section' => $section,
      'target' => $target,
      'action' => $action,
      'before' => strlen($before) > 160 ? substr($before, 0, 160) . '…' : $before,
      'after' => strlen($after) > 160 ? substr($after, 0, 160) . '…' : $after,
    ];
  };

  // 1. Pages (content, seo, images)
  if (isset($pack['pages']) && is_array($pack['pages'])) {
    foreach ($pack['pages'] as $pgName => $pgObj) {
      if (!is_string($pgName) || trim($pgName) === '' || !is_array($pgObj)) { $rejected++; continue; }
      $pg = trim($pgName);
      if (str_contains($pg, '..') || str_contains($pg, "\0")) { $warnings[] = "نام صفحه غیرمجاز رد شد: {$pg}"; $rejected++; continue; }

      if (isset($pgObj['content']) && is_array($pgObj['content'])) {
        foreach ($pgObj['content'] as $k => $rawVal) {
          if (!is_string($k) || trim($k) === '' || strlen($k) > 200) { $rejected++; continue; }
          $clean = fi_ai_sync_sanitize_text($rawVal, 30000);
          if (is_string($rawVal) && $clean !== trim($rawVal)) $warnings[] = "کد یا تگ ناامن در کلید «{$k}» پاکسازی شد.";
          $old = isset($curContent[$k]) && is_scalar($curContent[$k]) ? (string)$curContent[$k] : '';
          if ($clean !== $old) {
            $plan['content_updates'][$k] = $clean;
            $pushDiff('متن صفحه', "{$pg} → {$k}", $old === '' ? 'جدید' : 'ویرایش', $old, $clean);
          }
        }
      }

      if (isset($pgObj['seo']) && is_array($pgObj['seo'])) {
        $seoUrl = fi_ai_sync_page_to_seo_url($pg);
        $allowedSeoFields = ['title', 'description', 'og_title', 'og_description', 'og_image', 'canonical', 'noindex'];
        $existingSeo = is_array($curSeoPages[$seoUrl] ?? null) ? $curSeoPages[$seoUrl] : [];
        $nextSeo = [
          'title' => (string)($existingSeo['title'] ?? ''),
          'description' => (string)($existingSeo['description'] ?? ''),
          'og_title' => (string)($existingSeo['og_title'] ?? ''),
          'og_description' => (string)($existingSeo['og_description'] ?? ''),
          'og_image' => (string)($existingSeo['og_image'] ?? ''),
          'canonical' => (string)($existingSeo['canonical'] ?? ''),
          'noindex' => !empty($existingSeo['noindex']),
        ];
        $changedSeo = false;
        foreach ($pgObj['seo'] as $sf => $sv) {
          $sfStr = (string)$sf;
          if (!in_array($sfStr, $allowedSeoFields, true)) continue;
          if ($sfStr === 'noindex') {
            $cleanBool = !empty($sv);
            if ($cleanBool !== (bool)$nextSeo['noindex']) {
              $nextSeo['noindex'] = $cleanBool;
              $changedSeo = true;
              $pushDiff('سئو صفحه', "{$seoUrl} → noindex", 'ویرایش', $nextSeo['noindex'] ? 'false' : 'true', $cleanBool ? 'true' : 'false');
            }
            continue;
          }
          if ($sfStr === 'og_image' || $sfStr === 'canonical') {
            $safeU = fi_ai_sync_safe_image_url($sv);
            if ($safeU === null) {
              $warnings[] = "آدرس نامعتبر در سئوی «{$seoUrl} → {$sfStr}» رد شد.";
              continue;
            }
            $cleanS = $safeU;
          } else {
            $maxS = in_array($sfStr, ['title', 'og_title'], true) ? 160 : 320;
            $cleanS = fi_ai_sync_sanitize_plain($sv, $maxS);
          }
          $oldS = (string)($nextSeo[$sfStr] ?? '');
          if ($cleanS !== $oldS) {
            $nextSeo[$sfStr] = $cleanS;
            $changedSeo = true;
            $pushDiff('سئو صفحه', "{$seoUrl} → {$sfStr}", $oldS === '' ? 'جدید' : 'ویرایش', $oldS, $cleanS);
          }
        }
        if ($changedSeo) $plan['seo_updates'][$seoUrl] = $nextSeo;
      }

      if (isset($pgObj['images']) && is_array($pgObj['images'])) {
        foreach ($pgObj['images'] as $ik => $iv) {
          if (!is_string($ik) || trim($ik) === '' || strlen($ik) > 200) { $rejected++; continue; }
          $oldVal = $curImages[$ik] ?? null;
          $oldSrc = is_array($oldVal) ? (string)($oldVal['src'] ?? '') : (is_scalar($oldVal) ? (string)$oldVal : '');
          if (is_array($iv)) {
            $safeSrc = fi_ai_sync_safe_image_url($iv['src'] ?? '');
            if ($safeSrc === null) { $warnings[] = "آدرس تصویر غیرمجاز در کلید «{$ik}» رد شد."; $rejected++; continue; }
            if ($safeSrc !== '' && isset($uploadedImages[basename($safeSrc)])) $safeSrc = '/uploads/ai-sync/' . $uploadedImages[basename($safeSrc)]['safe_name'];
            $newVal = ['src' => $safeSrc, 'alt' => fi_ai_sync_sanitize_plain($iv['alt'] ?? '', 300)];
            $newSrc = $safeSrc;
          } else {
            $safeSrc = fi_ai_sync_safe_image_url($iv);
            if ($safeSrc === null) { $warnings[] = "آدرس تصویر غیرمجاز در کلید «{$ik}» رد شد."; $rejected++; continue; }
            if ($safeSrc !== '' && isset($uploadedImages[basename($safeSrc)])) $safeSrc = '/uploads/ai-sync/' . $uploadedImages[basename($safeSrc)]['safe_name'];
            $newVal = $safeSrc;
            $newSrc = $safeSrc;
          }
          if ($newVal !== $oldVal) {
            $plan['image_updates'][$ik] = $newVal;
            $pushDiff('تصویر صفحه', "{$pg} → {$ik}", $oldSrc === '' ? 'جدید' : 'ویرایش', $oldSrc, $newSrc);
          }
        }
      }
    }
  }

  // 2. Blog
  $blogUpdatedCount = 0;
  $blogCreatedCount = 0;
  if (isset($pack['blog']) && is_array($pack['blog']) && fi_ai_sync_load_blog_lib($root)) {
    $curBlog = fi_blog_data_read($root);
    $curPosts = is_array($curBlog['posts'] ?? null) ? $curBlog['posts'] : [];
    $byId = [];
    $bySlug = [];
    foreach ($curPosts as $cp) {
      if (!is_array($cp)) continue;
      if (!empty($cp['id'])) $byId[(string)$cp['id']] = $cp;
      if (!empty($cp['slug'])) $bySlug[fi_blog_normalize_slug((string)$cp['slug'])] = $cp;
    }

    $newTitle = isset($pack['blog']['title']) ? fi_ai_sync_sanitize_plain($pack['blog']['title'], 160) : null;
    $newDesc = isset($pack['blog']['description']) ? fi_ai_sync_sanitize_plain($pack['blog']['description'], 500) : null;
    if (($newTitle !== null && $newTitle !== (string)($curBlog['title'] ?? '')) || ($newDesc !== null && $newDesc !== (string)($curBlog['description'] ?? ''))) {
      $plan['blog_settings'] = ['title' => $newTitle ?? (string)($curBlog['title'] ?? 'وبلاگ'), 'description' => $newDesc ?? (string)($curBlog['description'] ?? '')];
      $pushDiff('تنظیمات وبلاگ', 'عنوان/توضیحات وبلاگ', 'ویرایش', (string)($curBlog['title'] ?? ''), $plan['blog_settings']['title']);
    }

    if (isset($pack['blog']['posts']) && is_array($pack['blog']['posts'])) {
      foreach ($pack['blog']['posts'] as $rp) {
        if (!is_array($rp)) { $rejected++; continue; }
        $pid = trim((string)($rp['id'] ?? ''));
        $rawSlug = fi_blog_normalize_slug((string)($rp['slug'] ?? ''));
        $existing = ($pid !== '' && isset($byId[$pid])) ? $byId[$pid] : ($rawSlug !== '' && isset($bySlug[$rawSlug]) ? $bySlug[$rawSlug] : null);

        if (!empty($rp['_delete'])) {
          if ($existing !== null) {
            if ($allowDeletes) {
              $plan['blog_deletes'][] = (string)$existing['id'];
              $pushDiff('وبلاگ', (string)($existing['slug'] ?? $existing['id']), 'حذف', (string)($existing['title'] ?? ''), 'حذف صریح');
            } else {
              $warnings[] = 'درخواست حذف مقاله «' . (string)($existing['title'] ?? $existing['slug']) . '» به دلیل غیرفعال بودن مجوز حذف نادیده گرفته شد.';
            }
          }
          continue;
        }

        $title = fi_ai_sync_sanitize_plain($rp['title'] ?? ($existing['title'] ?? ''), 180);
        $slug = $rawSlug !== '' ? $rawSlug : fi_blog_normalize_slug((string)($existing['slug'] ?? ''));
        if ($title === '' || !fi_blog_valid_slug($slug)) {
          $warnings[] = 'مقاله با عنوان یا اسلاگ نامعتبر رد شد: ' . ($slug !== '' ? $slug : $title);
          $rejected++;
          continue;
        }

        $status = in_array((string)($rp['status'] ?? ($existing['status'] ?? 'draft')), ['draft', 'published'], true)
          ? (string)($rp['status'] ?? ($existing['status'] ?? 'draft')) : 'draft';

        $merged = is_array($existing) ? $existing : ['id' => $pid !== '' ? $pid : ('post_' . bin2hex(random_bytes(5))), 'created_at' => gmdate('c')];
        $merged['title'] = $title;
        $merged['slug'] = $slug;
        $merged['status'] = $status;
        if (array_key_exists('excerpt', $rp)) $merged['excerpt'] = fi_ai_sync_sanitize_plain($rp['excerpt'], 500);
        if (array_key_exists('category', $rp)) $merged['category'] = fi_ai_sync_sanitize_plain($rp['category'], 80);
        if (array_key_exists('tags', $rp)) $merged['tags'] = fi_ai_sync_sanitize_tags($rp['tags']);
        if (array_key_exists('body', $rp)) $merged['body'] = fi_ai_sync_sanitize_text($rp['body'], 50000);
        if (array_key_exists('content', $rp)) $merged['content'] = fi_ai_sync_sanitize_html($rp['content'], 100000);
        if (array_key_exists('seo_title', $rp)) $merged['seo_title'] = fi_ai_sync_sanitize_plain($rp['seo_title'], 180);
        if (array_key_exists('seo_description', $rp)) $merged['seo_description'] = fi_ai_sync_sanitize_plain($rp['seo_description'], 320);
        if (array_key_exists('cover', $rp)) {
          $safeCover = fi_ai_sync_safe_image_url($rp['cover']);
          if ($safeCover !== null) {
            if ($safeCover !== '' && isset($uploadedImages[basename($safeCover)])) $safeCover = '/uploads/ai-sync/' . $uploadedImages[basename($safeCover)]['safe_name'];
            $merged['cover'] = $safeCover;
          }
        }
        if ($status === 'published' && empty($merged['published_at'])) $merged['published_at'] = gmdate('c');
        $merged['updated_at'] = gmdate('c');

        if ($existing === null) {
          $blogCreatedCount++;
          $plan['blog_upserts'][] = $merged;
          $pushDiff('وبلاگ', $slug, 'جدید', '', $title);
        } else {
          $changed = false;
          foreach (['title', 'slug', 'status', 'excerpt', 'category', 'body', 'content', 'seo_title', 'seo_description', 'cover'] as $f) {
            if ((string)($merged[$f] ?? '') !== (string)($existing[$f] ?? '')) { $changed = true; break; }
          }
          if (!$changed && array_key_exists('tags', $rp)) {
            if (($merged['tags'] ?? []) !== fi_ai_sync_sanitize_tags($existing['tags'] ?? [])) $changed = true;
          }
          if ($changed) {
            $blogUpdatedCount++;
            $plan['blog_upserts'][] = $merged;
            $pushDiff('وبلاگ', $slug, 'ویرایش', (string)($existing['title'] ?? ''), $title);
          }
        }
      }
    }
  }

  // 3. Reviews (Phase 2)
  if (isset($pack['reviews']) && is_array($pack['reviews']) && fi_ai_sync_load_reviews_lib($root)) {
    $existingReviews = [];
    try {
      foreach ((array)(fi_reviews_list([], false, $root)['items'] ?? []) as $er) {
        if (is_array($er) && isset($er['id'])) $existingReviews[(int)$er['id']] = $er;
      }
    } catch (Throwable $e) {}

    foreach ($pack['reviews'] as $rr) {
      if (!is_array($rr)) { $rejected++; continue; }
      $rid = (int)($rr['id'] ?? 0);
      $body = fi_ai_sync_sanitize_plain($rr['body'] ?? '', 2000);
      $reply = fi_ai_sync_sanitize_plain($rr['admin_reply'] ?? '', 1500);
      $status = in_array((string)($rr['status'] ?? 'approved'), ['pending', 'approved', 'rejected'], true)
        ? (string)($rr['status'] ?? 'approved') : 'approved';

      $createdAt = '';
      if (isset($rr['created_at']) && trim((string)$rr['created_at']) !== '') {
        $createdAt = function_exists('fi_reviews_normalize_iso_date') ? fi_reviews_normalize_iso_date($rr['created_at']) : '';
        if ($createdAt === '') $warnings[] = 'فرمت تاریخ created_at نامعتبر بود و نادیده گرفته شد.';
      }
      $replyAt = '';
      if (isset($rr['reply_at']) && trim((string)$rr['reply_at']) !== '') {
        $replyAt = function_exists('fi_reviews_normalize_iso_date') ? fi_reviews_normalize_iso_date($rr['reply_at']) : '';
        if ($replyAt === '') $warnings[] = 'فرمت تاریخ reply_at نامعتبر بود و نادیده گرفته شد.';
      }

      if ($rid > 0 && isset($existingReviews[$rid])) {
        $ex = $existingReviews[$rid];
        $changed = ($reply !== (string)($ex['admin_reply'] ?? ''))
          || ($status !== (string)($ex['status'] ?? ''))
          || ($body !== '' && $body !== (string)($ex['body'] ?? ''))
          || ($createdAt !== '' && $createdAt !== (string)($ex['created_at'] ?? ''))
          || ($replyAt !== '' && $replyAt !== (string)($ex['reply_at'] ?? ''));
        if ($changed) {
          $plan['reviews_updates'][] = [
            'id' => $rid, 'status' => $status, 'admin_reply' => $reply,
            'body' => $body !== '' ? $body : (string)($ex['body'] ?? ''),
            'created_at' => $createdAt, 'reply_at' => $replyAt,
          ];
          $pushDiff('دیدگاه', "#{$rid} (" . (string)($ex['author_name'] ?? '') . ')', 'ویرایش', (string)($ex['admin_reply'] ?? ($ex['body'] ?? '')), $reply !== '' ? $reply : $body);
        }
      } else {
        $author = fi_ai_sync_sanitize_plain($rr['author_name'] ?? '', 80);
        $tType = in_array((string)($rr['target_type'] ?? 'post'), ['post', 'product'], true) ? (string)($rr['target_type'] ?? 'post') : 'post';
        $rawTid = trim(fi_ai_sync_sanitize_plain($rr['target_id'] ?? '', 180));
        if (str_contains($rawTid, '%')) {
          $decTid = rawurldecode($rawTid);
          if (mb_check_encoding($decTid, 'UTF-8')) $rawTid = trim($decTid);
        }
        $tId = trim((string)preg_replace('/[^\p{L}\p{N}\x{200C}_-]+/u', '-', $rawTid), '-');
        $rating = max(1, min(5, (int)($rr['rating'] ?? 5)));
        if ($author === '' || $body === '' || $tId === '' || (function_exists('fi_reviews_valid_target_id') && !fi_reviews_valid_target_id($tId))) {
          $rejected++;
          continue;
        }
        $plan['reviews_creates'][] = [
          'target_type' => $tType, 'target_id' => $tId, 'author_name' => $author,
          'rating' => $rating, 'body' => $body, 'status' => $status,
          'admin_reply' => $reply, 'created_at' => $createdAt, 'reply_at' => $replyAt,
        ];
        $dateNote = $createdAt !== '' ? (' [' . substr($createdAt, 0, 10) . ']') : '';
        $pushDiff('دیدگاه', "{$author} ({$tId}){$dateNote}", 'جدید', '', $body);
      }
    }
  }

  // 4. Campaigns (Phase 2 — Hybrid Repository)
  if (isset($pack['campaigns']) && is_array($pack['campaigns']) && fi_ai_sync_load_campaigns_lib($root)) {
    $curCamps = fi_campaigns_read_all($root);
    $campById = [];
    foreach ($curCamps as $cc) {
      if (is_array($cc) && !empty($cc['id'])) $campById[(string)$cc['id']] = $cc;
    }
    foreach ($pack['campaigns'] as $rc) {
      if (!is_array($rc)) { $rejected++; continue; }
      $cid = trim((string)($rc['id'] ?? ''));
      $title = fi_ai_sync_sanitize_plain($rc['title'] ?? '', 180);
      if ($title === '') { $rejected++; continue; }
      $ctaUrl = fi_ai_sync_safe_image_url($rc['cta_url'] ?? '');
      if ($ctaUrl === null) { $warnings[] = "لینک غیرمجاز در کمپین «{$title}» پاکسازی شد."; $ctaUrl = ''; }
      $ex = ($cid !== '' && isset($campById[$cid])) ? $campById[$cid] : null;
      $merged = is_array($ex) ? $ex : [
        'id' => $cid !== '' ? $cid : ('cmp_' . bin2hex(random_bytes(5))),
        'placement' => fi_ai_sync_sanitize_plain($rc['placement'] ?? 'top_bar', 40) ?: 'top_bar',
        'enabled' => !array_key_exists('enabled', $rc) || !empty($rc['enabled']),
        'created_at' => gmdate('c'),
      ];
      $merged['title'] = $title;
      if (array_key_exists('subtitle', $rc)) $merged['subtitle'] = fi_ai_sync_sanitize_plain($rc['subtitle'], 300);
      if (array_key_exists('badge', $rc)) $merged['badge'] = fi_ai_sync_sanitize_plain($rc['badge'], 60);
      if (array_key_exists('cta_text', $rc)) $merged['cta_text'] = fi_ai_sync_sanitize_plain($rc['cta_text'], 80);
      if (array_key_exists('cta_url', $rc)) $merged['cta_url'] = $ctaUrl;
      if (array_key_exists('enabled', $rc)) $merged['enabled'] = !empty($rc['enabled']);
      $merged['updated_at'] = gmdate('c');

      $changed = $ex === null;
      if (!$changed) {
        foreach (['title', 'subtitle', 'badge', 'cta_text', 'cta_url'] as $f) {
          if ((string)($merged[$f] ?? '') !== (string)($ex[$f] ?? '')) { $changed = true; break; }
        }
        if ((bool)($merged['enabled'] ?? false) !== (bool)($ex['enabled'] ?? false)) $changed = true;
      }
      if ($changed) {
        $plan['campaigns_upserts'][] = $merged;
        $pushDiff('کمپین', (string)$merged['id'], $ex === null ? 'جدید' : 'ویرایش', (string)($ex['title'] ?? ''), $title);
      }
    }
  }

  // 5. Shop Products (Phase 2 — STRICT TEXT/SEO/ATTRIBUTES ONLY; NEVER price/stock/orders!)
  if (isset($pack['shop']['products']) && is_array($pack['shop']['products'])) {
    if (!function_exists('fi_db_is_sql') || !fi_db_is_sql($root) || !fi_ai_sync_load_shop_lib($root)) {
      $warnings[] = 'بخش فروشگاه فقط زمانی قابل همگام‌سازی است که دیتابیس SQL و ماژول فروشگاه فعال باشند.';
    } else {
      foreach ($pack['shop']['products'] as $rp) {
        if (!is_array($rp)) { $rejected++; continue; }
        foreach (['price', 'sale_price', 'stock', 'variants', 'orders'] as $forbiddenField) {
          if (array_key_exists($forbiddenField, $rp)) {
            $warnings[] = "فیلد مالی/موجودی «{$forbiddenField}» در فروشگاه به‌طور خودکار نادیده گرفته شد (فقط متن و سئو مجاز است).";
          }
        }
        $idOrSlug = !empty($rp['id']) ? (int)$rp['id'] : trim((string)($rp['slug'] ?? ''));
        if ($idOrSlug === 0 || $idOrSlug === '') { $rejected++; continue; }
        $existing = fi_shop_product_find($idOrSlug, false, $root);
        if (!is_array($existing)) { $warnings[] = "محصول «{$idOrSlug}» در فروشگاه پیدا نشد (ساخت محصول جدید از AI مجاز نیست)."; $rejected++; continue; }

        $upd = ['id' => (int)$existing['id'], 'slug' => (string)$existing['slug']];
        $changed = false;
        $textMap = [
          'title' => ['plain', 200],
          'short_desc' => ['plain', 500],
          'description' => ['html', 50000],
          'seo_title' => ['plain', 180],
          'seo_desc' => ['plain', 320],
        ];
        foreach ($textMap as $field => [$mode, $max]) {
          if (!array_key_exists($field, $rp)) continue;
          $clean = $mode === 'html' ? fi_ai_sync_sanitize_html($rp[$field], $max) : fi_ai_sync_sanitize_plain($rp[$field], $max);
          if ($clean !== (string)($existing[$field] ?? '')) {
            $upd[$field] = $clean;
            $changed = true;
          }
        }
        if (isset($rp['attributes']) && is_array($rp['attributes'])) {
          $cleanAttrs = [];
          foreach ($rp['attributes'] as $ak => $av) {
            $ck = fi_ai_sync_sanitize_plain($ak, 80);
            $cv = fi_ai_sync_sanitize_plain($av, 240);
            if ($ck !== '') $cleanAttrs[$ck] = $cv;
          }
          if ($cleanAttrs !== (array)($existing['attributes'] ?? [])) {
            $upd['attributes'] = $cleanAttrs;
            $changed = true;
          }
        }
        if (array_key_exists('image', $rp)) {
          $rawImg = trim((string)$rp['image']);
          if ($rawImg === '') {
            if ((string)($existing['image'] ?? '') !== '') {
              $upd['image'] = '';
              $changed = true;
            }
          } else {
            $safeImg = fi_ai_sync_safe_image_url($rawImg);
            if ($safeImg === null) {
              $warnings[] = "نشانی تصویر محصول «{$existing['slug']}» نامعتبر و مسدود شد.";
              $rejected++;
            } else {
              if (isset($uploadedImages[basename($safeImg)])) {
                $safeImg = '/uploads/ai-sync/' . $uploadedImages[basename($safeImg)]['safe_name'];
              }
              if ($safeImg !== (string)($existing['image'] ?? '')) {
                $upd['image'] = $safeImg;
                $changed = true;
              }
            }
          }
        }
        if (isset($rp['gallery']) && is_array($rp['gallery'])) {
          $cleanGal = [];
          foreach ($rp['gallery'] as $rg) {
            $safeG = fi_ai_sync_safe_image_url($rg);
            if ($safeG === null) {
              $warnings[] = "یکی از تصاویر گالری محصول «{$existing['slug']}» نامعتبر و حذف شد.";
              $rejected++;
              continue;
            }
            if (isset($uploadedImages[basename($safeG)])) {
              $safeG = '/uploads/ai-sync/' . $uploadedImages[basename($safeG)]['safe_name'];
            }
            if ($safeG !== '' && !in_array($safeG, $cleanGal, true)) $cleanGal[] = $safeG;
          }
          $curGal = is_array($existing['gallery'] ?? null) ? array_values($existing['gallery']) : [];
          if ($cleanGal !== $curGal) {
            $upd['gallery'] = $cleanGal;
            $changed = true;
          }
        }
        if ($changed) {
          $plan['shop_product_updates'][] = $upd;
          $actLbl = (isset($upd['image']) || isset($upd['gallery'])) ? 'ویرایش متن/تصویر/سئو' : 'ویرایش متن/سئو';
          $pushDiff('محصول فروشگاه', (string)$existing['slug'], $actLbl, (string)($existing['title'] ?? ''), (string)($upd['title'] ?? $existing['title'] ?? ''));
        }
      }
    }
  }

  // 5b. Shop Categories (Name & SEO Description)
  if (isset($pack['shop']['categories']) && is_array($pack['shop']['categories'])) {
    if (!function_exists('fi_db_is_sql') || !fi_db_is_sql($root) || !fi_ai_sync_load_shop_lib($root) || !function_exists('fi_shop_categories_list')) {
      $warnings[] = 'دسته‌بندی‌های فروشگاه فقط با دیتابیس SQL و ماژول فروشگاه فعال قابل همگام‌سازی هستند.';
    } else {
      $allCats = fi_shop_categories_list($root);
      $catById = [];
      $catBySlug = [];
      foreach ($allCats as $ec) {
        if (!is_array($ec)) continue;
        $catById[(int)($ec['id'] ?? 0)] = $ec;
        $sl = strtolower(trim((string)($ec['slug'] ?? '')));
        if ($sl !== '') $catBySlug[$sl] = $ec;
      }
      foreach ($pack['shop']['categories'] as $rc) {
        if (!is_array($rc)) { $rejected++; continue; }
        $exCat = null;
        if (!empty($rc['id']) && isset($catById[(int)$rc['id']])) {
          $exCat = $catById[(int)$rc['id']];
        } elseif (!empty($rc['slug']) && isset($catBySlug[strtolower(trim((string)$rc['slug']))])) {
          $exCat = $catBySlug[strtolower(trim((string)$rc['slug']))];
        }
        if ($exCat === null) { $rejected++; continue; }
        $cUpd = ['id' => (int)$exCat['id'], 'slug' => (string)$exCat['slug']];
        $cChanged = false;
        if (array_key_exists('name', $rc)) {
          $cn = fi_ai_sync_sanitize_plain($rc['name'], 120);
          if ($cn !== '' && $cn !== (string)($exCat['name'] ?? '')) {
            $cUpd['name'] = $cn;
            $cChanged = true;
          }
        }
        if (array_key_exists('description', $rc)) {
          $cd = fi_ai_sync_sanitize_plain($rc['description'], 1000);
          if ($cd !== (string)($exCat['description'] ?? '')) {
            $cUpd['description'] = $cd;
            $cChanged = true;
          }
        }
        if ($cChanged) {
          $plan['shop_category_updates'][] = $cUpd;
          $pushDiff('دسته‌بندی فروشگاه', (string)$exCat['slug'], 'ویرایش متن/سئو', (string)($exCat['name'] ?? ''), (string)($cUpd['name'] ?? $exCat['name'] ?? ''));
        }
      }
    }
  }

  $reviewsChanged = count($plan['reviews_updates']) + count($plan['reviews_creates']);
  $campaignsChanged = count($plan['campaigns_upserts']);
  $shopChanged = count($plan['shop_product_updates']) + count($plan['shop_category_updates']);

  $summary = [
    'content_changed' => count($plan['content_updates']),
    'seo_changed' => count($plan['seo_updates']),
    'images_changed' => count($plan['image_updates']),
    'blog_updated' => $blogUpdatedCount,
    'blog_created' => $blogCreatedCount,
    'blog_deleted' => count($plan['blog_deletes']),
    'reviews_changed' => $reviewsChanged,
    'campaigns_changed' => $campaignsChanged,
    'shop_changed' => $shopChanged,
    'media_files' => count($uploadedImages),
    'rejected_items' => $rejected,
    'total_changes' => count($plan['content_updates']) + count($plan['seo_updates']) + count($plan['image_updates'])
      + $blogUpdatedCount + $blogCreatedCount + count($plan['blog_deletes']) + ($plan['blog_settings'] !== null ? 1 : 0)
      + $reviewsChanged + $campaignsChanged + $shopChanged,
  ];

  return [
    'ok' => true,
    'summary' => $summary,
    'diffs' => $diffs,
    'warnings' => array_values(array_unique($warnings)),
    'plan' => $plan,
  ];
}

function fi_ai_sync_snapshot_dir(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/ai-sync-snapshots';
}

function fi_ai_sync_create_snapshot(string $root = FASTILIE_ROOT, string $note = 'pre-import'): ?string {
  $dir = fi_ai_sync_snapshot_dir($root);
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) return null;
  $id = 'snap-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3));
  $payload = [
    'id' => $id,
    'created_at' => gmdate('c'),
    'note' => $note,
    'content_data' => fi_read($root),
    'seo_data' => function_exists('fi_seo_read') ? fi_seo_read($root) : null,
    'blog_data' => fi_ai_sync_load_blog_lib($root) ? fi_blog_data_read($root) : null,
    'campaigns_data' => fi_ai_sync_load_campaigns_lib($root) ? fi_campaigns_read_all($root) : null,
    'reviews_raw' => (fi_ai_sync_load_reviews_lib($root) && function_exists('fi_reviews_export_raw')) ? fi_reviews_export_raw($root) : null,
    'shop_products' => (function_exists('fi_db_is_sql') && fi_db_is_sql($root) && fi_ai_sync_load_shop_lib($root)) ? fi_shop_products_list(['limit' => 500], false, $root) : null,
    'shop_categories' => (function_exists('fi_db_is_sql') && fi_db_is_sql($root) && fi_ai_sync_load_shop_lib($root) && function_exists('fi_shop_categories_list')) ? fi_shop_categories_list($root) : null,
  ];
  $path = $dir . '/' . $id . '.json';
  if (!fi_atomic_write_json($path, $payload, 0600)) return null;
  $all = glob($dir . '/snap-*.json') ?: [];
  rsort($all);
  foreach (array_slice($all, FASTILIE_AI_SYNC_MAX_SNAPSHOTS) as $oldFile) {
    if (is_file($oldFile)) unlink($oldFile);
  }
  return $id;
}

function fi_ai_sync_list_snapshots(string $root = FASTILIE_ROOT): array {
  $dir = fi_ai_sync_snapshot_dir($root);
  if (!is_dir($dir)) return [];
  $files = glob($dir . '/snap-*.json') ?: [];
  rsort($files);
  $out = [];
  foreach ($files as $f) {
    $raw = is_readable($f) ? json_decode((string)file_get_contents($f), true) : null;
    if (!is_array($raw)) continue;
    $out[] = [
      'id' => (string)($raw['id'] ?? basename($f, '.json')),
      'created_at' => (string)($raw['created_at'] ?? ''),
      'note' => (string)($raw['note'] ?? ''),
      'size' => (int)(filesize($f) ?: 0),
    ];
  }
  return $out;
}

function fi_ai_sync_rollback_snapshot(string $snapId, string $root = FASTILIE_ROOT): array {
  if (!preg_match('/^snap-[0-9]{8}-[0-9]{6}-[a-f0-9]{6}$/', $snapId)) {
    return ['ok' => false, 'error' => 'invalid_snapshot_id', 'message' => 'شناسه اسنپ‌شات نامعتبر است.'];
  }
  $path = fi_ai_sync_snapshot_dir($root) . '/' . $snapId . '.json';
  if (!is_file($path) || !is_readable($path)) {
    return ['ok' => false, 'error' => 'snapshot_not_found', 'message' => 'اسنپ‌شات مورد نظر پیدا نشد.'];
  }
  $snap = json_decode((string)file_get_contents($path), true);
  if (!is_array($snap) || !is_array($snap['content_data'] ?? null)) {
    return ['ok' => false, 'error' => 'snapshot_corrupt', 'message' => 'فایل اسنپ‌شات خراب است.'];
  }

  $okContent = (bool)fi_with_lock('content_json', static fn(): bool => fi_write($snap['content_data'], $root), $root);
  if (!$okContent) return ['ok' => false, 'error' => 'restore_failed', 'message' => 'بازگردانی content.json ناموفق بود.'];

  if (is_array($snap['blog_data'] ?? null) && fi_ai_sync_load_blog_lib($root)) {
    fi_blog_data_write($snap['blog_data'], $root);
    fi_blog_rebuild_static($root, true);
  }
  if (is_array($snap['campaigns_data'] ?? null) && fi_ai_sync_load_campaigns_lib($root)) {
    fi_campaigns_write_all($snap['campaigns_data'], $root);
  }
  if (is_array($snap['seo_data'] ?? null) && function_exists('fi_seo_write')) {
    fi_with_lock('seo_json', static fn(): bool => fi_seo_write($snap['seo_data'], $root), $root);
    if (function_exists('fi_seo_bake_canonical_html')) fi_seo_bake_canonical_html($root);
    if (function_exists('fi_seo_build_sitemap')) fi_seo_build_sitemap($root);
  }
  if (is_array($snap['reviews_raw'] ?? null) && fi_ai_sync_load_reviews_lib($root) && function_exists('fi_reviews_restore_raw')) {
    fi_reviews_restore_raw($snap['reviews_raw'], $root);
  } elseif (is_array($snap['reviews_json'] ?? null) && fi_ai_sync_load_reviews_lib($root) && (!function_exists('fi_db_is_sql') || !fi_db_is_sql($root))) {
    fi_reviews_write_json($snap['reviews_json'], $root);
  }
  if (function_exists('fi_db_is_sql') && fi_db_is_sql($root) && fi_ai_sync_load_shop_lib($root)) {
    if (is_array($snap['shop_categories'] ?? null) && function_exists('fi_shop_category_save')) {
      foreach ($snap['shop_categories'] as $sc) {
        if (is_array($sc) && !empty($sc['id'])) fi_shop_category_save($sc, $root);
      }
    }
    if (is_array($snap['shop_products'] ?? null) && function_exists('fi_shop_product_save')) {
      foreach ($snap['shop_products'] as $sp) {
        if (is_array($sp) && !empty($sp['id'])) fi_shop_product_save($sp, $root);
      }
    }
  }
  if (function_exists('fi_emit')) fi_emit('seo.sync_all', ['root' => $root]);
  return ['ok' => true, 'snapshot_id' => $snapId, 'message' => 'نسخه قبلی با موفقیت بازگردانی و صفحات بازسازی شدند.'];
}

/** Apply a validated AI Content Pack atomically with automatic pre-import snapshot & static re-bake. */
function fi_ai_sync_apply_pack(array $pack, array $uploadedImages = [], array $opts = [], string $root = FASTILIE_ROOT): array {
  $analysis = fi_ai_sync_analyze_pack($pack, $uploadedImages, $opts, $root);
  if (empty($analysis['ok'])) return $analysis;
  $plan = $analysis['plan'];
  $summary = $analysis['summary'];

  if ($summary['total_changes'] === 0 && empty($uploadedImages)) {
    return ['ok' => true, 'snapshot_id' => null, 'summary' => $summary, 'warnings' => $analysis['warnings'], 'message' => 'هیچ تغییری نسبت به محتوای فعلی سایت وجود نداشت.'];
  }

  $snapId = fi_ai_sync_create_snapshot($root, 'auto-before-ai-sync');
  if ($snapId === null) {
    return ['ok' => false, 'error' => 'snapshot_failed', 'message' => 'ساخت بکاپ خودکار پیش از اعمال ناموفق بود؛ عملیات برای حفظ امنیت داده متوقف شد.'];
  }

  // 1. Validated images
  $savedImages = 0;
  if (!empty($uploadedImages)) {
    $upDir = rtrim($root, '/') . '/uploads/ai-sync';
    if (!is_dir($upDir) && !@mkdir($upDir, 0755, true) && !is_dir($upDir)) {
      return ['ok' => false, 'error' => 'upload_dir_failed', 'message' => 'امکان ساخت پوشه uploads/ai-sync وجود ندارد.'];
    }
    foreach ($uploadedImages as $imgMeta) {
      $dest = $upDir . '/' . $imgMeta['safe_name'];
      if (file_put_contents($dest, $imgMeta['bytes'], LOCK_EX) !== false) { @chmod($dest, 0644); $savedImages++; }
    }
  }

  // 2. Pages content & images (Allowlist merge into content.json — NEVER pollute content.json['seo'])
  if (!empty($plan['content_updates']) || !empty($plan['image_updates'])) {
    $okWrite = (bool)fi_with_lock('content_json', static function () use ($plan, $root): bool {
      $d = fi_read($root);
      $d['content'] = is_array($d['content'] ?? null) ? $d['content'] : [];
      $d['images'] = is_array($d['images'] ?? null) ? $d['images'] : [];
      foreach ($plan['content_updates'] as $k => $v) $d['content'][$k] = $v;
      foreach ($plan['image_updates'] as $ik => $iv) $d['images'][$ik] = $iv;
      return fi_write($d, $root);
    }, $root);
    if (!$okWrite) return ['ok' => false, 'error' => 'content_write_failed', 'message' => 'ذخیره تغییرات در content.json ناموفق بود.'];
  }

  // 2b. Per-page SEO (Single Source of Truth: storage/seo.json via seo-manager.php + HTML Bake + Sitemap)
  if (!empty($plan['seo_updates']) && function_exists('fi_seo_save_page')) {
    foreach ($plan['seo_updates'] as $seoUrl => $seoObj) {
      fi_seo_save_page((string)$seoUrl, $seoObj, $root);
    }
  }

  // 3. Blog (Hybrid Repository + static re-bake)
  $blogRebuilt = false;
  if (($plan['blog_settings'] !== null || !empty($plan['blog_upserts']) || !empty($plan['blog_deletes'])) && fi_ai_sync_load_blog_lib($root)) {
    $blog = fi_blog_data_read($root);
    if ($plan['blog_settings'] !== null) {
      $blog['title'] = $plan['blog_settings']['title'];
      $blog['description'] = $plan['blog_settings']['description'];
    }
    $posts = is_array($blog['posts'] ?? null) ? $blog['posts'] : [];
    $delSet = array_flip($plan['blog_deletes']);
    if (!empty($delSet)) $posts = array_values(array_filter($posts, static fn($p): bool => !isset($delSet[(string)($p['id'] ?? '')])));
    foreach ($plan['blog_upserts'] as $up) {
      $found = false;
      foreach ($posts as $idx => $ep) {
        if ((string)($ep['id'] ?? '') === (string)$up['id'] || fi_blog_normalize_slug((string)($ep['slug'] ?? '')) === fi_blog_normalize_slug((string)$up['slug'])) {
          $posts[$idx] = $up; $found = true; break;
        }
      }
      if (!$found) $posts[] = $up;
    }
    $blog['posts'] = $posts;
    if (!fi_blog_data_write($blog, $root)) return ['ok' => false, 'error' => 'blog_write_failed', 'message' => 'ذخیره تغییرات وبلاگ ناموفق بود.'];
    fi_blog_rebuild_static($root, true);
    $blogRebuilt = true;
  }

  // 4. Reviews (Phase 2 + Staggered Dates & Drip-Feed)
  if ((!empty($plan['reviews_updates']) || !empty($plan['reviews_creates'])) && fi_ai_sync_load_reviews_lib($root)) {
    foreach ($plan['reviews_updates'] as $ru) {
      $modPayload = ['status' => $ru['status'], 'admin_reply' => $ru['admin_reply'], 'body' => $ru['body']];
      if (!empty($ru['created_at'])) $modPayload['created_at'] = $ru['created_at'];
      if (!empty($ru['reply_at'])) $modPayload['reply_at'] = $ru['reply_at'];
      fi_reviews_moderate((int)$ru['id'], $modPayload, $root);
    }
    foreach ($plan['reviews_creates'] as $rc) {
      $subPayload = [
        'target_type' => $rc['target_type'], 'target_id' => $rc['target_id'],
        'author_name' => $rc['author_name'], 'rating' => $rc['rating'], 'body' => $rc['body'],
      ];
      if (!empty($rc['created_at'])) $subPayload['created_at'] = $rc['created_at'];
      $sub = fi_reviews_submit($subPayload, $root, true);
      if (!empty($sub['ok']) && !empty($sub['id'])) {
        $modPayload = ['status' => $rc['status'], 'admin_reply' => $rc['admin_reply']];
        if (!empty($rc['reply_at'])) $modPayload['reply_at'] = $rc['reply_at'];
        fi_reviews_moderate((int)$sub['id'], $modPayload, $root);
      }
    }
  }

  // 5. Campaigns (Phase 2 — Hybrid Repository)
  if (!empty($plan['campaigns_upserts']) && fi_ai_sync_load_campaigns_lib($root)) {
    $camps = fi_campaigns_read_all($root);
    foreach ($plan['campaigns_upserts'] as $cu) {
      $found = false;
      foreach ($camps as $idx => $ec) {
        if ((string)($ec['id'] ?? '') === (string)$cu['id']) { $camps[$idx] = $cu; $found = true; break; }
      }
      if (!$found) $camps[] = $cu;
    }
    fi_campaigns_write_all($camps, $root);
  }

  // 6. Shop Products & Categories (STRICT TEXT/IMAGE/SEO ONLY — price/stock locked)
  if ((!empty($plan['shop_product_updates']) || !empty($plan['shop_category_updates'])) && function_exists('fi_db_is_sql') && fi_db_is_sql($root) && fi_ai_sync_load_shop_lib($root)) {
    foreach ($plan['shop_product_updates'] as $pu) {
      $existing = fi_shop_product_find((int)$pu['id'], false, $root);
      if (!is_array($existing)) continue;
      if (isset($pu['short_desc']) && !isset($pu['excerpt'])) $pu['excerpt'] = $pu['short_desc'];
      $merged = array_merge($existing, $pu);
      fi_shop_product_save($merged, $root);
    }
    if (!empty($plan['shop_category_updates']) && function_exists('fi_shop_categories_list') && function_exists('fi_shop_category_save')) {
      $catById = [];
      foreach (fi_shop_categories_list($root) as $ec) {
        if (is_array($ec)) $catById[(int)($ec['id'] ?? 0)] = $ec;
      }
      foreach ($plan['shop_category_updates'] as $cu) {
        $ex = $catById[(int)($cu['id'] ?? 0)] ?? null;
        if (!is_array($ex)) continue;
        $merged = array_merge($ex, $cu);
        fi_shop_category_save($merged, $root);
      }
    }
  }

  if (function_exists('fi_emit')) fi_emit('seo.sync_all', ['root' => $root]);
  if (function_exists('fi_audit_log')) {
    try { fi_audit_log('ai_sync_apply', (string)$snapId, ['summary' => $summary, 'saved_images' => $savedImages], $root); } catch (\Throwable $e) {}
  }

  return [
    'ok' => true,
    'snapshot_id' => $snapId,
    'summary' => $summary,
    'saved_images' => $savedImages,
    'blog_rebuilt' => $blogRebuilt,
    'warnings' => $analysis['warnings'],
    'message' => 'تغییرات با موفقیت اعمال و صفحات بازسازی شدند (بکاپ خودکار ذخیره شد).',
  ];
}
