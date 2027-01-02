<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('blog', 'api', FASTILIE_ROOT);
require_once __DIR__ . '/lib.php';

fi_require_admin();
fi_require_perm('blog');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') fi_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
fi_verify_csrf();

$contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
if (str_contains($contentType, 'application/json')) {
  $input = fi_read_json_body(1048576, true);
  if (!is_array($input)) fi_json(['ok' => false, 'error' => 'invalid_json'], 400);
} else {
  $input = $_POST;
}

$dir = fi_module_data_dir('blog');
$file = $dir . '/data.json';
$action = (string)($input['action'] ?? '');
$blogLock = fopen($dir . '/.blog.lock', 'c');
if ($blogLock) flock($blogLock, LOCK_EX);
$data = fi_blog_data_read(FASTILIE_ROOT);
$original = $data;

$cleanText = static function ($v, int $max): string {
  if (!is_string($v)) throw new InvalidArgumentException('invalid_field');
  $v = trim($v);
  if (strlen($v) > $max) throw new InvalidArgumentException('field_too_long');
  return $v;
};

$cleanTags = static function ($raw): array {
  $arr = is_array($raw) ? $raw : (is_string($raw) && trim($raw) !== '' ? explode(',', $raw) : []);
  $out = [];
  foreach ($arr as $t) {
    $s = mb_substr(trim((string)$t), 0, 50);
    if ($s !== '' && !in_array($s, $out, true)) $out[] = $s;
    if (count($out) >= 20) break;
  }
  return $out;
};

try {
  $pendingRedirects = [];
  $customMessage = null;
  if ($action === 'save_settings') {
    if (function_exists('fi_admin_can') && !fi_admin_can('site')) fi_json(['ok' => false, 'error' => 'forbidden', 'message' => 'تغییر تنظیمات وبلاگ فقط برای مالک یا مدیر کل مجاز است.'], 403);
    $oldPMode = fi_blog_valid_permalink_mode((string)($data['permalink_mode'] ?? 'prefix'));
    $data['title'] = $cleanText($input['title'] ?? 'وبلاگ', 160);
    $data['description'] = $cleanText($input['description'] ?? '', 500);
    $newPMode = $oldPMode;
    if (isset($input['permalink_mode'])) {
      $newPMode = fi_blog_valid_permalink_mode((string)$input['permalink_mode']);
      $data['permalink_mode'] = $newPMode;
    }
    $autoRedirects = array_key_exists('auto_redirects', $input)
      ? filter_var($input['auto_redirects'], FILTER_VALIDATE_BOOLEAN)
      : false;
    if ($autoRedirects) {
      $catSlugMap = fi_blog_category_slug_map($data);
      foreach ((array)($data['posts'] ?? []) as $p) {
        if (!is_array($p) || ($p['status'] ?? '') !== 'published') continue;
        $postForPath = $p;
        if (empty($postForPath['category_slug']) && !empty($postForPath['category']) && isset($catSlugMap[$postForPath['category']])) {
          $postForPath['category_slug'] = $catSlugMap[$postForPath['category']];
        }
        $newPath = fi_blog_post_path($postForPath, $newPMode, FASTILIE_ROOT, false);
        if ($newPath === '') continue;
        if ($newPMode !== $oldPMode) {
          $oldPath = fi_blog_post_path($postForPath, $oldPMode, FASTILIE_ROOT, false);
          if ($oldPath !== '' && rtrim($oldPath, '/') !== rtrim($newPath, '/')) {
            $pendingRedirects[] = ['from' => $oldPath, 'to' => $newPath];
          }
        }
        $srcPath = trim((string)($p['source_path'] ?? ''));
        if ($srcPath !== '') {
          $srcPathClean = '/' . ltrim(explode('?', $srcPath, 2)[0], '/');
          if ($srcPathClean !== '/' && rtrim($srcPathClean, '/') !== rtrim($newPath, '/')) {
            $pendingRedirects[] = ['from' => $srcPathClean, 'to' => $newPath];
          }
        }
      }
    }
  } elseif ($action === 'save_template') {
    if (function_exists('fi_admin_can') && !fi_admin_can('site')) fi_json(['ok' => false, 'error' => 'forbidden', 'message' => 'تغییر قالب وبلاگ فقط برای مالک یا مدیر کل مجاز است.'], 403);
    $kind = (string)($input['kind'] ?? '');
    if (!in_array($kind, ['index', 'post'], true)) fi_json(['ok' => false, 'error' => 'invalid_template_kind'], 422);
    $html = '';
    if (isset($_FILES['template_file']) && is_array($_FILES['template_file']) && (int)($_FILES['template_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
      if (!is_uploaded_file((string)$_FILES['template_file']['tmp_name'])) fi_json(['ok' => false, 'error' => 'invalid_upload'], 400);
      $html = (string)@file_get_contents((string)$_FILES['template_file']['tmp_name']);
    } else {
      $html = (string)($input['html'] ?? '');
    }
    if (trim($html) === '' || strlen($html) > 2 * 1024 * 1024) fi_json(['ok' => false, 'error' => 'invalid_template_size'], 422);
    if (preg_match('/<\?(php|=)/i', $html)) fi_json(['ok' => false, 'error' => 'embedded_php_detected'], 422);
    $tplPath = $dir . '/custom-' . $kind . '.html';
    if (file_put_contents($tplPath, $html, LOCK_EX) === false) fi_json(['ok' => false, 'error' => 'template_write_failed'], 500);
    @chmod($tplPath, 0600);
    $result = fi_blog_render_candidate($data, FASTILIE_ROOT);
    if (!$result['ok']) fi_json($result, 409);
    $data = $result['data'];
    fi_blog_data_write($data, FASTILIE_ROOT);
    $activeTpl = fi_blog_resolve_template($kind, FASTILIE_ROOT);
    $tplMsg = ($activeTpl['source'] === 'root')
      ? 'قالب دستی ذخیره شد، اما به دلیل وجود فایل ریشه (' . ($kind === 'post' ? 'post.html' : 'blog.html') . ')، هم‌اکنون قالب ریشه در اولویت است.'
      : 'قالب اختصاصی وبلاگ ذخیره و منتشر شد.';
    fi_json(['ok' => true, 'message' => $tplMsg, 'kind' => $kind, 'active_source' => $activeTpl['source']]);
  } elseif ($action === 'reset_template') {
    if (function_exists('fi_admin_can') && !fi_admin_can('site')) fi_json(['ok' => false, 'error' => 'forbidden', 'message' => 'تغییر قالب وبلاگ فقط برای مالک یا مدیر کل مجاز است.'], 403);
    $kind = (string)($input['kind'] ?? '');
    if (!in_array($kind, ['index', 'post'], true)) fi_json(['ok' => false, 'error' => 'invalid_template_kind'], 422);
    $tplPath = $dir . '/custom-' . $kind . '.html';
    if (is_file($tplPath)) @unlink($tplPath);
    $result = fi_blog_render_candidate($data, FASTILIE_ROOT);
    if (!$result['ok']) fi_json($result, 409);
    $data = $result['data'];
    fi_blog_data_write($data, FASTILIE_ROOT);
    fi_json(['ok' => true, 'message' => 'قالب وبلاگ به حالت پیش‌فرض بازگشت.', 'kind' => $kind]);
  } elseif ($action === 'save_post') {
    $id = (string)($input['id'] ?? '');
    $title = $cleanText($input['title'] ?? '', 180);
    $slug = fi_blog_normalize_slug((string)($input['slug'] ?? ''));
    $excerpt = $cleanText($input['excerpt'] ?? '', 500);
    $hasHtmlContent = array_key_exists('content', $input) && !array_key_exists('body', $input);
    $body = $hasHtmlContent ? '' : $cleanText($input['body'] ?? '', 50000);
    $sanitizedContent = null;
    if ($hasHtmlContent) {
      $rawHtml = $cleanText($input['content'] ?? '', 200000);
      $rawHtml = (string)preg_replace('/<(?:script|iframe|object|embed)\b[^>]*>.*?<\/(?:script|iframe|object|embed)>/is', '', $rawHtml);
      $rawHtml = (string)preg_replace('/<(?:script|iframe|object|embed)\b[^>]*\/?>/is', '', $rawHtml);
      $rawHtml = (string)preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $rawHtml);
      $rawHtml = (string)preg_replace('/(href|src)\s*=\s*(["\'])\s*(?:javascript|vbscript):/i', '$1=$2#', $rawHtml);
      $sanitizedContent = $rawHtml;
    }
    $cover = $cleanText($input['cover'] ?? '', 1000);
    $category = $cleanText($input['category'] ?? '', 80);
    $catSlugMapNow = fi_blog_category_slug_map($data);
    $resolvedCatSlug = ($category !== '' && isset($catSlugMapNow[$category])) ? $catSlugMapNow[$category] : '';
    $tags = $cleanTags($input['tags'] ?? []);
    $metaTitle = $cleanText($input['meta_title'] ?? '', 180);
    $metaDesc = $cleanText($input['meta_description'] ?? '', 360);
    $allowComments = array_key_exists('allow_comments', $input) ? filter_var($input['allow_comments'], FILTER_VALIDATE_BOOLEAN) : true;
    $isFeatured = array_key_exists('is_featured', $input) ? filter_var($input['is_featured'], FILTER_VALIDATE_BOOLEAN) : false;
    $status = (string)($input['status'] ?? 'draft');
    if ($title === '' || !fi_blog_valid_slug($slug) || !in_array($status, ['draft', 'published'], true)) {
      fi_json(['ok' => false, 'error' => 'invalid_post'], 422);
    }
    if ($cover !== '' && !preg_match('#^(https?://|/)[^\s]+$#i', $cover)) fi_json(['ok' => false, 'error' => 'invalid_cover_url'], 422);
    foreach ($data['posts'] as $p) {
      $existingSlug = fi_blog_normalize_slug((string)($p['slug'] ?? ''));
      if ($existingSlug === $slug && ($p['id'] ?? '') !== $id) fi_json(['ok' => false, 'error' => 'duplicate_slug'], 422);
    }
    $savedPost = null;
    $found = false;
    foreach ($data['posts'] as &$p) {
      if (($p['id'] ?? '') === $id && $id !== '') {
        $upd = [
          'title' => $title,
          'slug' => $slug,
          'excerpt' => $excerpt,
          'body' => $body,
          'cover' => $cover,
          'category' => $category,
          'category_slug' => $resolvedCatSlug,
          'tags' => $tags,
          'meta_title' => $metaTitle,
          'meta_description' => $metaDesc,
          'allow_comments' => $allowComments,
          'is_featured' => $isFeatured,
          'status' => $status,
          'updated_at' => gmdate('Y-m-d'),
        ];
        if ($sanitizedContent !== null) {
          $upd['content'] = $sanitizedContent;
        } elseif ($body !== '') {
          unset($p['content']);
        }
        $p = array_merge($p, $upd);
        if ($status === 'published' && !($p['published_at'] ?? '')) $p['published_at'] = gmdate('Y-m-d');
        $savedPost = $p;
        $found = true;
        break;
      }
    }
    unset($p);
    if (!$found) {
      $newPost = [
        'id' => bin2hex(random_bytes(8)),
        'title' => $title,
        'slug' => $slug,
        'excerpt' => $excerpt,
        'body' => $body,
        'cover' => $cover,
        'category' => $category,
        'category_slug' => $resolvedCatSlug,
        'tags' => $tags,
        'meta_title' => $metaTitle,
        'meta_description' => $metaDesc,
        'allow_comments' => $allowComments,
        'is_featured' => $isFeatured,
        'status' => $status,
        'created_at' => gmdate('Y-m-d'),
        'published_at' => $status === 'published' ? gmdate('Y-m-d') : '',
      ];
      if ($sanitizedContent !== null) $newPost['content'] = $sanitizedContent;
      $data['posts'][] = $newPost;
      $savedPost = $newPost;
    }
    if ($category !== '') {
      $cats = array_values(array_unique(array_filter(array_map('strval', (array)($data['categories'] ?? [])))));
      if (!in_array($category, $cats, true)) {
        $cats[] = $category;
        $data['categories'] = $cats;
      }
    }
    if ($tags) {
      $allTags = array_values(array_unique(array_filter(array_merge(array_map('strval', (array)($data['tags'] ?? [])), $tags))));
      $data['tags'] = $allTags;
    }
  } elseif ($action === 'save_category') {
    $cat = $cleanText($input['name'] ?? '', 80);
    if ($cat === '') fi_json(['ok' => false, 'error' => 'invalid_category'], 422);
    $rawSlug = trim((string)($input['slug'] ?? ''));
    $catSlug = '';
    if ($rawSlug !== '') {
      $catSlug = fi_blog_slugify_segment($rawSlug);
      if ($catSlug === '') fi_json(['ok' => false, 'error' => 'invalid_category_slug', 'message' => 'اسلاگ دسته‌بندی معتبر نیست (فقط حروف، عدد و خط تیره).'], 422);
    }
    $cats = array_values(array_unique(array_filter(array_map('strval', (array)($data['categories'] ?? [])))));
    if (!in_array($cat, $cats, true)) $cats[] = $cat;
    $data['categories'] = $cats;
    if (!isset($data['category_slugs']) || !is_array($data['category_slugs'])) $data['category_slugs'] = [];
    if ($catSlug !== '') {
      $data['category_slugs'][$cat] = $catSlug;
    }
    fi_blog_data_write($data, FASTILIE_ROOT);
    fi_json(['ok' => true, 'categories' => $cats, 'category_slugs' => fi_blog_category_slug_map($data)]);
  } elseif ($action === 'rename_category') {
    $oldName = $cleanText($input['old_name'] ?? '', 80);
    $newName = $cleanText($input['new_name'] ?? '', 80);
    if ($oldName === '' || $newName === '') {
      fi_json(['ok' => false, 'error' => 'invalid_category', 'message' => 'نام دسته‌بندی نمی‌تواند خالی باشد.'], 422);
    }
    $rawSlug = trim((string)($input['slug'] ?? ''));
    $newSlug = '';
    if ($rawSlug !== '') {
      $newSlug = fi_blog_slugify_segment($rawSlug);
      if ($newSlug === '') {
        fi_json(['ok' => false, 'error' => 'invalid_category_slug', 'message' => 'اسلاگ دسته‌بندی معتبر نیست (فقط حروف، عدد و خط تیره مجاز است).'], 422);
      }
    }
    $autoRedirects = array_key_exists('auto_redirects', $input)
      ? filter_var($input['auto_redirects'], FILTER_VALIDATE_BOOLEAN)
      : true;
    $curPMode = fi_blog_valid_permalink_mode((string)($data['permalink_mode'] ?? 'prefix'));
    $oldCatSlugMap = fi_blog_category_slug_map($data);

    $cats = [];
    $replaced = false;
    foreach ((array)($data['categories'] ?? []) as $c) {
      $cs = trim((string)$c);
      if ($cs === '') continue;
      if ($cs === $oldName) {
        if (!in_array($newName, $cats, true)) $cats[] = $newName;
        $replaced = true;
      } else {
        if (!in_array($cs, $cats, true)) $cats[] = $cs;
      }
    }
    if (!$replaced && !in_array($newName, $cats, true)) {
      $cats[] = $newName;
    }
    $data['categories'] = $cats;

    if (!isset($data['category_slugs']) || !is_array($data['category_slugs'])) $data['category_slugs'] = [];
    if ($oldName !== $newName) {
      unset($data['category_slugs'][$oldName]);
    }
    if ($newSlug !== '') {
      $data['category_slugs'][$newName] = $newSlug;
    } else {
      unset($data['category_slugs'][$newName]);
    }

    $updatedPosts = 0;
    $catRedirects = [];
    foreach ($data['posts'] as &$p) {
      if (!is_array($p) || trim((string)($p['category'] ?? '')) !== $oldName) continue;
      $oldPostCopy = $p;
      if (empty($oldPostCopy['category_slug']) && isset($oldCatSlugMap[$oldName])) {
        $oldPostCopy['category_slug'] = $oldCatSlugMap[$oldName];
      }
      $oldPostPath = (($p['status'] ?? '') === 'published') ? fi_blog_post_path($oldPostCopy, $curPMode, FASTILIE_ROOT, false) : '';

      $p['category'] = $newName;
      if ($newSlug !== '') {
        $p['category_slug'] = $newSlug;
      } else {
        unset($p['category_slug']);
      }
      $updatedPosts++;

      if ($autoRedirects && $oldPostPath !== '') {
        $newPostPath = fi_blog_post_path($p, $curPMode, FASTILIE_ROOT, false);
        if ($newPostPath !== '' && rtrim($oldPostPath, '/') !== rtrim($newPostPath, '/')) {
          $catRedirects[] = ['from' => $oldPostPath, 'to' => $newPostPath];
        }
      }
    }
    unset($p);

    if (!empty($data['generated_files']) || array_filter($data['posts'], fn($p) => ($p['status'] ?? '') === 'published')) {
      $resCat = fi_blog_render_candidate($data, FASTILIE_ROOT);
      if (empty($resCat['ok'])) fi_json($resCat, 409);
      if (is_array($resCat['data'] ?? null)) $data = $resCat['data'];
    }
    if (!fi_blog_data_write($data, FASTILIE_ROOT)) {
      fi_json(['ok' => false, 'error' => 'storage_write_failed'], 500);
    }
    $redirectsCreated = $catRedirects ? fi_blog_register_redirects($catRedirects, FASTILIE_ROOT) : 0;
    if (function_exists('fi_seo_build_sitemap')) {
      fi_seo_build_sitemap(FASTILIE_ROOT);
    }
    $msg = 'دسته‌بندی «' . $newName . '» ذخیره شد';
    if ($updatedPosts > 0) $msg .= ' و ' . $updatedPosts . ' مقاله به‌روزرسانی شد';
    if ($redirectsCreated > 0) $msg .= ' (' . $redirectsCreated . ' ریدایرکت ۳۰۱ ثبت شد)';
    $msg .= '.';
    fi_json([
      'ok' => true,
      'message' => $msg,
      'categories' => $cats,
      'category_slugs' => fi_blog_category_slug_map($data),
      'updated_posts' => $updatedPosts,
      'redirects_created' => $redirectsCreated,
    ]);
  } elseif ($action === 'delete_category') {
    $cat = $cleanText($input['name'] ?? '', 80);
    $cats = array_values(array_filter(array_map('strval', (array)($data['categories'] ?? [])), fn($x) => $x !== $cat));
    $data['categories'] = $cats;
    if (isset($data['category_slugs']) && is_array($data['category_slugs'])) {
      unset($data['category_slugs'][$cat]);
    }
    foreach ($data['posts'] as &$p) {
      if (($p['category'] ?? '') === $cat) {
        $p['category'] = '';
        unset($p['category_slug']);
      }
    }
    unset($p);
    if (!empty($data['generated_files']) || array_filter($data['posts'], fn($p) => ($p['status'] ?? '') === 'published')) {
      $resCat = fi_blog_render_candidate($data, FASTILIE_ROOT);
      if (!empty($resCat['ok']) && is_array($resCat['data'] ?? null)) $data = $resCat['data'];
    }
    fi_blog_data_write($data, FASTILIE_ROOT);
    fi_json(['ok' => true, 'categories' => $cats]);
  } elseif ($action === 'save_tag') {
    $tag = $cleanText($input['name'] ?? '', 50);
    if ($tag === '') fi_json(['ok' => false, 'error' => 'invalid_tag'], 422);
    $allTags = array_values(array_unique(array_filter(array_map('strval', (array)($data['tags'] ?? [])))));
    if (!in_array($tag, $allTags, true)) $allTags[] = $tag;
    $data['tags'] = $allTags;
    fi_blog_data_write($data, FASTILIE_ROOT);
    fi_json(['ok' => true, 'tags' => $allTags]);
  } elseif ($action === 'rename_tag') {
    $oldTag = $cleanText($input['old_name'] ?? '', 50);
    $newTag = $cleanText($input['new_name'] ?? '', 50);
    if ($oldTag === '' || $newTag === '') fi_json(['ok' => false, 'error' => 'invalid_tag', 'message' => 'نام برچسب نمی‌تواند خالی باشد.'], 422);
    $allTags = [];
    foreach ((array)($data['tags'] ?? []) as $t) {
      $ts = trim((string)$t);
      if ($ts === '') continue;
      $mapped = ($ts === $oldTag) ? $newTag : $ts;
      if (!in_array($mapped, $allTags, true)) $allTags[] = $mapped;
    }
    if (!in_array($newTag, $allTags, true)) $allTags[] = $newTag;
    $data['tags'] = $allTags;
    $updatedPosts = 0;
    foreach ($data['posts'] as &$p) {
      if (!is_array($p['tags'] ?? null)) continue;
      $changed = false;
      $next = [];
      foreach ($p['tags'] as $pt) {
        $pts = trim((string)$pt);
        if ($pts === '') continue;
        if ($pts === $oldTag) { $pts = $newTag; $changed = true; }
        if (!in_array($pts, $next, true)) $next[] = $pts;
      }
      if ($changed) { $p['tags'] = $next; $updatedPosts++; }
    }
    unset($p);
    if ($updatedPosts > 0 && (!empty($data['generated_files']) || array_filter($data['posts'], fn($p) => ($p['status'] ?? '') === 'published'))) {
      $resTag = fi_blog_render_candidate($data, FASTILIE_ROOT);
      if (!empty($resTag['ok']) && is_array($resTag['data'] ?? null)) $data = $resTag['data'];
    }
    fi_blog_data_write($data, FASTILIE_ROOT);
    fi_json(['ok' => true, 'tags' => $allTags, 'updated_posts' => $updatedPosts, 'message' => 'برچسب به «' . $newTag . '» تغییر یافت' . ($updatedPosts > 0 ? ' (' . $updatedPosts . ' مقاله به‌روز شد).' : '.')]);
  } elseif ($action === 'delete_tag') {
    $tag = $cleanText($input['name'] ?? '', 50);
    $allTags = array_values(array_filter(array_map('strval', (array)($data['tags'] ?? [])), fn($x) => $x !== $tag));
    $data['tags'] = $allTags;
    foreach ($data['posts'] as &$p) {
      if (is_array($p['tags'] ?? null)) {
        $p['tags'] = array_values(array_filter($p['tags'], fn($x) => (string)$x !== $tag));
      }
    }
    unset($p);
    fi_blog_data_write($data, FASTILIE_ROOT);
    fi_json(['ok' => true, 'tags' => $allTags]);
  } elseif ($action === 'delete_post') {
    $id = (string)($input['id'] ?? '');
    $data['posts'] = array_values(array_filter($data['posts'], fn($p) => ($p['id'] ?? '') !== $id));
  } elseif ($action !== 'publish') {
    fi_json(['ok' => false, 'error' => 'unknown_action'], 400);
  }

  $publishedCount = 0;
  if ($action === 'publish') {
    $result = fi_blog_render_candidate($data, FASTILIE_ROOT);
    if (!$result['ok']) fi_json($result, 409);
    $data = $result['data'];
    $publishedCount = (int)($result['published_posts'] ?? 0);
  } elseif ($action === 'save_settings' || !empty($data['generated_files']) || array_filter($data['posts'], fn($p) => ($p['status'] ?? '') === 'published')) {
    $result = fi_blog_render_candidate($data, FASTILIE_ROOT);
    if (!$result['ok']) fi_json($result, 409);
    $data = $result['data'];
    $publishedCount = (int)($result['published_posts'] ?? 0);
  }

  if (!fi_blog_data_write($data, FASTILIE_ROOT)) {
    $blogBaseDir = FASTILIE_ROOT . '/' . (function_exists('fi_route_base') ? fi_route_base('blog', FASTILIE_ROOT) : 'blog');
      if (is_file($blogBaseDir . '/.fastilie-generated')) fi_blog_render_candidate($original, FASTILIE_ROOT);
    fi_json(['ok' => false, 'error' => 'storage_write_failed'], 500);
  }
  $redirectsCreated = 0;
  if ($pendingRedirects) {
    $redirectsCreated = fi_blog_register_redirects($pendingRedirects, FASTILIE_ROOT);
  }
  if ($action === 'save_settings') {
    if (function_exists('fi_seo_build_sitemap')) {
      fi_seo_build_sitemap(FASTILIE_ROOT);
    }
    $customMessage = 'تنظیمات وبلاگ ذخیره و ' . $publishedCount . ' مقاله منتشر بازسازی شد';
    if ($redirectsCreated > 0) {
      $customMessage .= ' (' . $redirectsCreated . ' ریدایرکت ۳۰۱ ثبت شد)';
    }
    $customMessage .= '.';
  }
  $resp = [
    'ok' => true,
    'message' => $customMessage ?? 'ذخیره شد',
    'published_url' => (function_exists('fi_route_path') ? fi_route_path('blog', '', FASTILIE_ROOT) : '/blog/'),
    'posts' => count($data['posts']),
    'published_posts' => $publishedCount,
    'redirects_created' => $redirectsCreated,
  ];
  if (isset($savedPost) && is_array($savedPost)) {
    $resp['post'] = $savedPost;
    $resp['post_url'] = fi_blog_post_path($savedPost, (string)($data['permalink_mode'] ?? 'prefix'), FASTILIE_ROOT, true);
  }
  fi_json($resp);
} catch (InvalidArgumentException $ex) {
  fi_json(['ok' => false, 'error' => $ex->getMessage()], 422);
} catch (Throwable $ex) {
  fi_json(['ok' => false, 'error' => 'module_error'], 500);
} finally {
  if ($blogLock) {
    @flock($blogLock, LOCK_UN);
    @fclose($blogLock);
  }
}
