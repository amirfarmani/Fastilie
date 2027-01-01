<?php
declare(strict_types=1);

/**
 * Fastilie Structured Collections Core (SLC V1).
 * Lightweight ACF/CPT alternative backed by config/collections.json + fi_repo_* (JSON/SQLite/MySQL) + Static HTML Baking.
 */

const FI_COLLECTIONS_RESERVED_SLUGS = [
  'admin', 'api', 'assets', 'config', 'modules', 'storage', 'uploads',
  'blog', 'shop', 'product', 'products', 'cart', 'checkout', 'account',
  'login', 'logout', 'setup', 'search', 'tag', 'tags', 'category',
  'categories', 'feed', 'sitemap', 'robots', 'templates', 'tests',
  'vendor', 'wp-admin', 'wp-content', 'wp-includes', 'collections',
];

const FI_COLLECTIONS_FIELD_TYPES = [
  'text', 'textarea', 'html', 'image', 'url', 'tags', 'list',
];

function fi_collections_schema_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/config/collections.json';
}

function fi_collections_valid_slug(string $slug): bool {
  $s = strtolower(trim($slug));
  if (!preg_match('/^[a-z][a-z0-9-]{1,40}$/', $s)) return false;
  if (in_array($s, FI_COLLECTIONS_RESERVED_SLUGS, true)) return false;
  return true;
}

function fi_collections_normalize_item_slug(string $raw, string $fallback = ''): string {
  $s = trim(mb_strtolower($raw));
  $s = preg_replace('/[\s_]+/u', '-', $s) ?? $s;
  $s = preg_replace('/[^a-z0-9\x{0600}-\x{06FF}-]+/u', '', $s) ?? $s;
  $s = trim((string)(preg_replace('/-+/u', '-', $s) ?? $s), '-');
  if ($s === '' && $fallback !== '') {
    $s = fi_collections_normalize_item_slug($fallback);
  }
  if ($s === '') {
    $s = 'item-' . bin2hex(random_bytes(3));
  }
  return mb_substr($s, 0, 80);
}

function fi_collections_valid_item_slug(string $slug): bool {
  return $slug !== ''
    && !str_contains($slug, '..')
    && !str_contains($slug, '/')
    && !str_contains($slug, '\\')
    && preg_match('/^[a-z0-9\x{0600}-\x{06FF}-]{1,80}$/u', $slug) === 1;
}

function fi_collections_safe_url(string $url, bool $allowLocal = true): string {
  $u = trim($url);
  if ($u === '') return '';
  if (preg_match('/^\s*(javascript|vbscript|data):/i', $u)) return '';
  if ($allowLocal && str_starts_with($u, '/') && !str_starts_with($u, '//') && !str_contains($u, '..')) {
    return $u;
  }
  if (preg_match('#^https?://[^\s<>"\']+$#i', $u)) {
    return $u;
  }
  return '';
}

function fi_collections_sanitize_html(string $html): string {
  $s = trim($html);
  if ($s === '') return '';
  $s = (string)preg_replace('#<\s*(script|style|iframe|object|embed|form|meta|link|base)[^>]*>.*?<\s*/\s*\1\s*>#is', '', $s);
  $s = (string)preg_replace('#<\s*(script|style|iframe|object|embed|form|meta|link|base)[^>]*\/?>#is', '', $s);
  $s = (string)preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $s);
  $s = (string)preg_replace('/\s+(?:href|src|srcdoc)\s*=\s*(?:"\s*(?:javascript|vbscript|data):[^"]*"|\'\s*(?:javascript|vbscript|data):[^\']*\')/i', '', $s);
  return trim($s);
}

/** Built-in one-click starter schemas (Persian-ready). */
function fi_collections_starter_presets(): array {
  return [
    'case-studies' => [
      'slug' => 'case-studies',
      'name' => 'کیس‌استادی‌ها',
      'singular' => 'کیس‌استادی',
      'description' => 'گزارش پروژه‌های واقعی، چالش‌ها و نتایج قابل اندازه‌گیری مشتریان',
      'has_detail_page' => true,
      'fields' => [
        ['key' => 'client', 'label' => 'نام مشتری / برند', 'type' => 'text', 'required' => true],
        ['key' => 'summary', 'label' => 'خلاصه کوتاه پروژه', 'type' => 'textarea', 'required' => false],
        ['key' => 'cover', 'label' => 'تصویر شاخص', 'type' => 'image', 'required' => false],
        ['key' => 'result_metric', 'label' => 'نتیجه کلیدی (مثلاً رشد ۲۴۰٪ فروش)', 'type' => 'text', 'required' => false],
        ['key' => 'highlights', 'label' => 'دستاوردها (هر خط یک مورد)', 'type' => 'list', 'required' => false],
        ['key' => 'tags', 'label' => 'دسته‌بندی / برچسب‌ها', 'type' => 'tags', 'required' => false],
        ['key' => 'project_url', 'label' => 'لینک پروژه زنده', 'type' => 'url', 'required' => false],
        ['key' => 'body', 'label' => 'شرح کامل چالش، راهکار و نتیجه', 'type' => 'html', 'required' => false],
      ],
    ],
    'team' => [
      'slug' => 'team',
      'name' => 'اعضای تیم',
      'singular' => 'عضو تیم',
      'description' => 'معرفی اعضای تیم، تخصص‌ها و راه‌های ارتباطی',
      'has_detail_page' => false,
      'fields' => [
        ['key' => 'role', 'label' => 'سمت شغلی', 'type' => 'text', 'required' => true],
        ['key' => 'avatar', 'label' => 'تصویر پروفایل', 'type' => 'image', 'required' => false],
        ['key' => 'bio', 'label' => 'معرفی کوتاه', 'type' => 'textarea', 'required' => false],
        ['key' => 'skills', 'label' => 'تخصص‌ها', 'type' => 'tags', 'required' => false],
        ['key' => 'linkedin', 'label' => 'لینک شبکه اجتماعی یا وب‌سایت', 'type' => 'url', 'required' => false],
      ],
    ],
    'testimonials' => [
      'slug' => 'testimonials',
      'name' => 'نظرات مشتریان',
      'singular' => 'نظر مشتری',
      'description' => 'تجربه واقعی مشتریان و همکاران از همکاری با شما',
      'has_detail_page' => false,
      'fields' => [
        ['key' => 'company', 'label' => 'نام شرکت یا سمت', 'type' => 'text', 'required' => false],
        ['key' => 'avatar', 'label' => 'تصویر یا لوگوی مشتری', 'type' => 'image', 'required' => false],
        ['key' => 'quote', 'label' => 'متن نظر مشتری', 'type' => 'textarea', 'required' => true],
        ['key' => 'tags', 'label' => 'خدمات مرتبط', 'type' => 'tags', 'required' => false],
      ],
    ],
  ];
}

function fi_collections_normalize_schema(array $raw): ?array {
  $slug = strtolower(trim((string)($raw['slug'] ?? '')));
  if (!fi_collections_valid_slug($slug)) return null;
  $name = trim((string)($raw['name'] ?? ''));
  if ($name === '') $name = $slug;
  $singular = trim((string)($raw['singular'] ?? $name));
  $desc = trim((string)($raw['description'] ?? ''));
  $hasDetail = array_key_exists('has_detail_page', $raw) ? (bool)$raw['has_detail_page'] : true;

  $fields = [];
  $seenKeys = [];
  $reservedFieldKeys = ['id', 'title', 'slug', 'status', 'date', 'sort_order', 'seo_title', 'seo_desc', 'created_at', 'updated_at', 'url'];
  foreach ((array)($raw['fields'] ?? []) as $f) {
    if (!is_array($f)) continue;
    $k = strtolower(trim((string)($f['key'] ?? '')));
    if (!preg_match('/^[a-z][a-z0-9_]{0,31}$/', $k)) continue;
    if (in_array($k, $reservedFieldKeys, true) || isset($seenKeys[$k])) continue;
    $type = strtolower(trim((string)($f['type'] ?? 'text')));
    if (!in_array($type, FI_COLLECTIONS_FIELD_TYPES, true)) $type = 'text';
    $label = trim((string)($f['label'] ?? $k));
    $fields[] = [
      'key' => $k,
      'label' => $label !== '' ? $label : $k,
      'type' => $type,
      'required' => !empty($f['required']),
    ];
    $seenKeys[$k] = true;
  }
  return [
    'slug' => $slug,
    'name' => $name,
    'singular' => $singular,
    'description' => $desc,
    'has_detail_page' => $hasDetail,
    'fields' => $fields,
  ];
}

function fi_collections_schemas_read(string $root = FASTILIE_ROOT): array {
  $path = fi_collections_schema_path($root);
  if (!is_file($path)) return [];
  $decoded = json_decode((string)@file_get_contents($path), true);
  if (!is_array($decoded)) return [];
  $list = is_array($decoded['collections'] ?? null) ? $decoded['collections'] : $decoded;
  $out = [];
  foreach ($list as $c) {
    if (!is_array($c)) continue;
    $norm = fi_collections_normalize_schema($c);
    if ($norm !== null) $out[$norm['slug']] = $norm;
  }
  return $out;
}

function fi_collections_schemas_write(array $schemas, string $root = FASTILIE_ROOT): bool {
  $clean = [];
  foreach ($schemas as $c) {
    if (!is_array($c)) continue;
    $norm = fi_collections_normalize_schema($c);
    if ($norm !== null) $clean[] = $norm;
  }
  $path = fi_collections_schema_path($root);
  $dir = dirname($path);
  if (!is_dir($dir)) @mkdir($dir, 0755, true);
  $json = json_encode(['version' => 1, 'collections' => $clean], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
  return @file_put_contents($path, $json, LOCK_EX) !== false;
}

function fi_collections_schema_save(array $raw, string $root = FASTILIE_ROOT): array {
  $norm = fi_collections_normalize_schema($raw);
  if ($norm === null) {
    return ['ok' => false, 'error' => 'invalid_slug', 'message' => 'شناسه انگلیسی مجموعه نامعتبر یا رزروشده است (فقط حروف کوچک انگلیسی، عدد و خط تیره مجاز است).'];
  }
  $all = fi_collections_schemas_read($root);
  $all[$norm['slug']] = $norm;
  if (!fi_collections_schemas_write($all, $root)) {
    return ['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره تنظیمات مجموعه ناموفق بود.'];
  }
  fi_collections_rebuild_static($norm['slug'], $root);
  return ['ok' => true, 'collection' => $norm, 'message' => 'مجموعه «' . $norm['name'] . '» ذخیره شد.'];
}

function fi_collections_schema_delete(string $slug, string $root = FASTILIE_ROOT): array {
  $s = strtolower(trim($slug));
  $all = fi_collections_schemas_read($root);
  if (!isset($all[$s])) {
    return ['ok' => false, 'error' => 'not_found', 'message' => 'مجموعه مورد نظر پیدا نشد.'];
  }
  unset($all[$s]);
  fi_collections_schemas_write($all, $root);
  return ['ok' => true, 'message' => 'مجموعه حذف شد (فایل‌های قبلی در مخزن ذخیره دست‌نخورده باقی ماندند).'];
}

/** Import theme-bundled collections.json without overwriting existing user schemas. */
function fi_collections_sync_theme_schema(string $root = FASTILIE_ROOT): array {
  $themeJson = rtrim($root, '/') . '/collections.json';
  if (!is_file($themeJson)) {
    return ['ok' => false, 'error' => 'no_theme_schema', 'message' => 'فایل collections.json در ریشه قالب فعلی وجود ندارد.'];
  }
  $decoded = json_decode((string)@file_get_contents($themeJson), true);
  if (!is_array($decoded)) {
    return ['ok' => false, 'error' => 'invalid_json', 'message' => 'ساختار فایل collections.json قالب معتبر نیست.'];
  }
  $list = is_array($decoded['collections'] ?? null) ? $decoded['collections'] : $decoded;
  $all = fi_collections_schemas_read($root);
  $added = 0;
  foreach ($list as $c) {
    if (!is_array($c)) continue;
    $norm = fi_collections_normalize_schema($c);
    if ($norm === null || isset($all[$norm['slug']])) continue;
    $all[$norm['slug']] = $norm;
    $added++;
  }
  if ($added > 0) fi_collections_schemas_write($all, $root);
  return ['ok' => true, 'added' => $added, 'message' => $added > 0 ? "{$added} مجموعه جدید از قالب اضافه شد." : 'مجموعه جدیدی در قالب پیدا نشد.'];
}

function fi_collections_repo_key(string $slug): string {
  return 'col_' . str_replace('-', '_', strtolower(trim($slug)));
}

function fi_collections_items_list(string $slug, array $filters = [], string $root = FASTILIE_ROOT): array {
  if (!fi_collections_valid_slug($slug)) return [];
  $repoKey = fi_collections_repo_key($slug);
  $repoFilters = [];
  if (!empty($filters['status']) && in_array($filters['status'], ['published', 'draft'], true)) {
    $repoFilters['status'] = (string)$filters['status'];
  }
  $items = function_exists('fi_repo_list') ? fi_repo_list($repoKey, $repoFilters, $root) : [];
  $q = trim(mb_strtolower((string)($filters['q'] ?? '')));
  if ($q !== '') {
    $items = array_values(array_filter($items, static function ($it) use ($q): bool {
      if (!is_array($it)) return false;
      $hay = mb_strtolower((string)($it['title'] ?? '') . ' ' . (string)($it['slug'] ?? '') . ' ' . json_encode($it['fields'] ?? [], JSON_UNESCAPED_UNICODE));
      return str_contains($hay, $q);
    }));
  }
  usort($items, static function (array $a, array $b): int {
    $so = ((int)($a['sort_order'] ?? 0)) <=> ((int)($b['sort_order'] ?? 0));
    if ($so !== 0) return $so;
    return strcmp((string)($b['date'] ?? $b['created_at'] ?? ''), (string)($a['date'] ?? $a['created_at'] ?? ''));
  });
  return $items;
}

function fi_collections_item_save(string $slug, array $in, string $root = FASTILIE_ROOT): array {
  $schemas = fi_collections_schemas_read($root);
  $schema = $schemas[strtolower(trim($slug))] ?? null;
  if ($schema === null) {
    return ['ok' => false, 'error' => 'unknown_collection', 'message' => 'این مجموعه تعریف نشده است.'];
  }
  $title = trim((string)($in['title'] ?? ''));
  if ($title === '') {
    return ['ok' => false, 'error' => 'missing_title', 'message' => 'عنوان آیتم الزامی است.'];
  }
  $repoKey = fi_collections_repo_key($schema['slug']);
  $existingId = trim((string)($in['id'] ?? ''));
  $existing = ($existingId !== '' && function_exists('fi_repo_get')) ? fi_repo_get($repoKey, $existingId, $root) : null;
  $id = is_array($existing) ? (string)$existing['id'] : ('ci_' . bin2hex(random_bytes(5)));

  $itemSlug = fi_collections_normalize_item_slug((string)($in['slug'] ?? ''), $title);
  if (!fi_collections_valid_item_slug($itemSlug)) {
    return ['ok' => false, 'error' => 'invalid_item_slug', 'message' => 'نشانی آیتم نامعتبر است.'];
  }
  // Ensure unique item slug inside collection
  foreach (fi_collections_items_list($schema['slug'], [], $root) as $other) {
    if (($other['id'] ?? '') !== $id && ($other['slug'] ?? '') === $itemSlug) {
      $itemSlug = mb_substr($itemSlug, 0, 72) . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
      break;
    }
  }

  $status = ((string)($in['status'] ?? 'published')) === 'draft' ? 'draft' : 'published';
  $date = trim((string)($in['date'] ?? ''));
  if ($date === '') $date = gmdate('Y-m-d');
  $sortOrder = (int)($in['sort_order'] ?? 0);
  $seoTitle = trim((string)($in['seo_title'] ?? ''));
  $seoDesc = trim((string)($in['seo_desc'] ?? ''));

  $rawFields = is_array($in['fields'] ?? null) ? $in['fields'] : [];
  $cleanFields = [];
  foreach ($schema['fields'] as $fd) {
    $k = $fd['key'];
    $val = $rawFields[$k] ?? ($in['field_' . $k] ?? '');
    if ($fd['type'] === 'html') {
      $clean = fi_collections_sanitize_html((string)$val);
    } elseif ($fd['type'] === 'image' || $fd['type'] === 'url') {
      $clean = fi_collections_safe_url((string)$val, true);
    } elseif ($fd['type'] === 'tags') {
      $parts = is_array($val) ? $val : preg_split('/[,،\n]+/u', (string)$val);
      $clean = array_values(array_unique(array_filter(array_map(static fn($t) => trim((string)$t), (array)$parts), static fn($t) => $t !== '')));
    } elseif ($fd['type'] === 'list') {
      $parts = is_array($val) ? $val : preg_split('/\r?\n/u', (string)$val);
      $clean = array_values(array_filter(array_map(static fn($t) => trim((string)$t), (array)$parts), static fn($t) => $t !== ''));
    } else {
      $clean = trim((string)$val);
    }
    if (!empty($fd['required']) && ($clean === '' || $clean === [])) {
      return ['ok' => false, 'error' => 'missing_field', 'message' => 'فیلد «' . $fd['label'] . '» الزامی است.'];
    }
    $cleanFields[$k] = $clean;
  }

  $now = gmdate('c');
  $record = [
    'id' => $id,
    'title' => $title,
    'slug' => $itemSlug,
    'status' => $status,
    'date' => $date,
    'sort_order' => $sortOrder,
    'seo_title' => $seoTitle,
    'seo_desc' => $seoDesc,
    'fields' => $cleanFields,
    'created_at' => is_array($existing) ? (string)($existing['created_at'] ?? $now) : $now,
    'updated_at' => $now,
  ];

  $ok = function_exists('fi_repo_save') && fi_repo_save($repoKey, $id, $record, $root);
  if (!$ok) {
    return ['ok' => false, 'error' => 'save_failed', 'message' => 'ذخیره آیتم ناموفق بود.'];
  }

  fi_collections_rebuild_static($schema['slug'], $root);
  if (function_exists('fi_seo_build_sitemap')) fi_seo_build_sitemap($root);
  return ['ok' => true, 'item' => $record, 'message' => 'آیتم ذخیره و صفحات استاتیک بازسازی شدند.'];
}

function fi_collections_item_delete(string $slug, string $id, string $root = FASTILIE_ROOT): array {
  if (!fi_collections_valid_slug($slug) || trim($id) === '') {
    return ['ok' => false, 'error' => 'invalid_args', 'message' => 'شناسه نامعتبر است.'];
  }
  $repoKey = fi_collections_repo_key($slug);
  $ok = function_exists('fi_repo_delete') && fi_repo_delete($repoKey, $id, $root);
  fi_collections_rebuild_static($slug, $root);
  if (function_exists('fi_seo_build_sitemap')) fi_seo_build_sitemap($root);
  return ['ok' => $ok, 'message' => $ok ? 'آیتم حذف و صفحات بازسازی شدند.' : 'حذف آیتم ناموفق بود.'];
}

/** Safe {{...}} template renderer (HTML-escapes all non-html fields; zero eval/PHP). */
function fi_collections_render_tokens(string $tpl, array $schema, ?array $item = null, array $items = []): string {
  $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $htmlKeys = [];
  foreach ($schema['fields'] as $fd) {
    if (($fd['type'] ?? '') === 'html') $htmlKeys[$fd['key']] = true;
  }

  $renderItem = static function (string $block, array $it) use ($schema, $e, $htmlKeys): string {
    $slug = $schema['slug'];
    $itemUrl = '/' . rawurlencode($slug) . '/' . rawurlencode((string)($it['slug'] ?? '')) . '/';
    $fields = is_array($it['fields'] ?? null) ? $it['fields'] : [];

    // Handle {{#item.field}}...{{/item.field}} for list/tags
    $block = (string)preg_replace_callback('/\{\{#item\.([a-z0-9_]+)\}\}(.*?)\{\{\/item\.\1\}\}/is', static function (array $m) use ($fields, $e): string {
      $arr = $fields[$m[1]] ?? [];
      if (!is_array($arr) || !$arr) return '';
      $out = '';
      foreach ($arr as $v) {
        $out .= str_replace('{{.}}', $e($v), $m[2]);
      }
      return $out;
    }, $block);

    $seoTitleVal = trim((string)($it['seo_title'] ?? ''));
    if ($seoTitleVal === '') $seoTitleVal = (string)($it['title'] ?? '');
    $seoDescVal = trim((string)($it['seo_desc'] ?? ''));
    if ($seoDescVal === '') {
      foreach (['excerpt', 'summary', 'subtitle', 'description'] as $fbKey) {
        if (!empty($fields[$fbKey]) && is_scalar($fields[$fbKey])) {
          $seoDescVal = trim(strip_tags((string)$fields[$fbKey]));
          if ($seoDescVal !== '') break;
        }
      }
    }
    $map = [
      '{{item.title}}' => $e($it['title'] ?? ''),
      '{{item.slug}}' => $e($it['slug'] ?? ''),
      '{{item.url}}' => $e($itemUrl),
      '{{item.date}}' => $e($it['date'] ?? ''),
      '{{item.seo_title}}' => $e($seoTitleVal),
      '{{item.seo_desc}}' => $e($seoDescVal),
    ];
    foreach ($schema['fields'] as $fd) {
      $k = $fd['key'];
      $val = $fields[$k] ?? '';
      if (is_array($val)) {
        $map['{{item.' . $k . '}}'] = $e(implode('، ', $val));
      } elseif (isset($htmlKeys[$k])) {
        $map['{{item.' . $k . '}}'] = fi_collections_sanitize_html((string)$val);
      } else {
        $map['{{item.' . $k . '}}'] = $e($val);
      }
    }
    return strtr($block, $map);
  };

  // Handle {{#items}}...{{/items}} loop
  $tpl = (string)preg_replace_callback('/\{\{#items\}\}(.*?)\{\{\/items\}\}/is', static function (array $m) use ($items, $renderItem): string {
    $buf = '';
    foreach ($items as $it) {
      $buf .= $renderItem($m[1], $it);
    }
    return $buf;
  }, $tpl);

  if (is_array($item)) {
    $tpl = $renderItem($tpl, $item);
  }

  return strtr($tpl, [
    '{{collection.name}}' => $e($schema['name']),
    '{{collection.singular}}' => $e($schema['singular']),
    '{{collection.description}}' => $e($schema['description']),
    '{{collection.url}}' => $e('/' . rawurlencode($schema['slug']) . '/'),
  ]);
}

function fi_collections_default_index_html(array $schema, array $items, string $brandName): string {
  $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $allTags = [];
  $cards = '';
  foreach ($items as $it) {
    $fields = is_array($it['fields'] ?? null) ? $it['fields'] : [];
    $img = '';
    $excerpt = '';
    $itemTags = [];
    foreach ($schema['fields'] as $fd) {
      $k = $fd['key'];
      $v = $fields[$k] ?? '';
      if ($fd['type'] === 'image' && $img === '' && is_string($v) && $v !== '') $img = $v;
      if (($fd['type'] === 'textarea' || $fd['type'] === 'text') && $excerpt === '' && is_string($v) && $v !== '') $excerpt = $v;
      if ($fd['type'] === 'tags' && is_array($v)) {
        foreach ($v as $tg) { $itemTags[] = $tg; $allTags[$tg] = true; }
      }
    }
    $url = '/' . rawurlencode($schema['slug']) . '/' . rawurlencode((string)$it['slug']) . '/';
    $tagsAttr = $e(implode('|', $itemTags));
    $imgHtml = $img !== '' ? '<img src="' . $e($img) . '" alt="' . $e($it['title']) . '" loading="lazy" style="width:100%;height:190px;object-fit:cover;border-radius:10px;margin-bottom:12px">' : '';
    $tagHtml = '';
    foreach ($itemTags as $tg) {
      $tagHtml .= '<span style="font-size:11px;padding:2px 8px;border-radius:999px;background:#eef2ff;color:#3730a3">' . $e($tg) . '</span>';
    }
    $titleHtml = !empty($schema['has_detail_page'])
      ? '<a href="' . $e($url) . '" style="color:inherit;text-decoration:none">' . $e($it['title']) . '</a>'
      : $e($it['title']);
    $ctaHtml = !empty($schema['has_detail_page'])
      ? '<a href="' . $e($url) . '" style="display:inline-block;margin-top:10px;font-size:13px;font-weight:700;color:#4f46e5;text-decoration:none">مشاهده جزئیات ←</a>'
      : '';
    $cards .= '<article class="fi-col-card" data-tags="' . $tagsAttr . '" style="background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:18px;display:flex;flex-direction:column;justify-content:space-between">'
      . '<div>' . $imgHtml . '<h2 style="margin:0 0 8px;font-size:18px;line-height:1.5">' . $titleHtml . '</h2>'
      . ($excerpt !== '' ? '<p style="margin:0 0 10px;font-size:14px;color:#4b5563;line-height:1.7">' . $e(mb_substr($excerpt, 0, 180)) . '</p>' : '')
      . ($tagHtml !== '' ? '<div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:6px">' . $tagHtml . '</div>' : '')
      . '</div>' . $ctaHtml . '</article>';
  }
  $filterHtml = '';
  if ($allTags) {
    $filterHtml = '<div id="fiColFilters" style="display:flex;gap:8px;flex-wrap:wrap;margin:0 0 22px"><button type="button" data-tag="" style="padding:6px 14px;border-radius:999px;border:1px solid #4f46e5;background:#4f46e5;color:#fff;font:inherit;font-size:13px;cursor:pointer">همه</button>';
    foreach (array_keys($allTags) as $tg) {
      $filterHtml .= '<button type="button" data-tag="' . $e($tg) . '" style="padding:6px 14px;border-radius:999px;border:1px solid #d1d5db;background:#fff;color:#374151;font:inherit;font-size:13px;cursor:pointer">' . $e($tg) . '</button>';
    }
    $filterHtml .= '</div><script>(()=>{const b=document.querySelectorAll("#fiColFilters button"),c=document.querySelectorAll(".fi-col-card");b.forEach(x=>x.addEventListener("click",()=>{const t=x.dataset.tag||"";b.forEach(y=>{y.style.background=y===x?"#4f46e5":"#fff";y.style.color=y===x?"#fff":"#374151";});c.forEach(el=>{const ts=(el.dataset.tags||"").split("|");el.style.display=(!t||ts.includes(t))?"flex":"none";});}));})();</script>';
  }
  return '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
    . '<title>' . $e($schema['name']) . ' | ' . $e($brandName) . '</title>'
    . '<meta name="description" content="' . $e($schema['description'] ?: $schema['name']) . '">'
    . '</head><body style="margin:0;font-family:system-ui,-apple-system,Tahoma,sans-serif;background:#f9fafb;color:#111827">'
    . '<main style="max-width:1120px;margin:0 auto;padding:40px 20px">'
    . '<div style="margin-bottom:24px"><a href="/" style="font-size:13px;color:#4f46e5;text-decoration:none">→ بازگشت به صفحه اصلی</a>'
    . '<h1 style="margin:10px 0 8px;font-size:30px">' . $e($schema['name']) . '</h1>'
    . ($schema['description'] !== '' ? '<p style="margin:0;color:#4b5563;font-size:15px">' . $e($schema['description']) . '</p>' : '')
    . '</div>' . $filterHtml
    . ($cards !== '' ? '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(290px,1fr));gap:18px">' . $cards . '</div>' : '<p style="color:#6b7280">هنوز موردی منتشر نشده است.</p>')
    . '</main></body></html>';
}

function fi_collections_default_single_html(array $schema, array $item, string $brandName): string {
  $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $fields = is_array($item['fields'] ?? null) ? $item['fields'] : [];
  $seoTitle = trim((string)($item['seo_title'] ?? '')) ?: ((string)$item['title'] . ' | ' . $schema['name'] . ' | ' . $brandName);
  $seoDesc = trim((string)($item['seo_desc'] ?? '')) ?: $schema['description'];
  $bodyParts = '';
  foreach ($schema['fields'] as $fd) {
    $k = $fd['key'];
    $v = $fields[$k] ?? '';
    if ($v === '' || $v === []) continue;
    if ($fd['type'] === 'image') {
      $bodyParts .= '<div style="margin:18px 0"><img src="' . $e($v) . '" alt="' . $e($item['title']) . '" style="max-width:100%;border-radius:14px"></div>';
    } elseif ($fd['type'] === 'html') {
      $bodyParts .= '<section style="margin:20px 0;line-height:1.9;font-size:15px">' . fi_collections_sanitize_html((string)$v) . '</section>';
    } elseif ($fd['type'] === 'url') {
      $bodyParts .= '<p style="margin:14px 0"><a href="' . $e($v) . '" target="_blank" rel="noopener" style="display:inline-block;padding:8px 16px;border-radius:10px;background:#4f46e5;color:#fff;text-decoration:none;font-size:14px">' . $e($fd['label']) . ' ↗</a></p>';
    } elseif ($fd['type'] === 'list' && is_array($v)) {
      $lis = implode('', array_map(static fn($x) => '<li style="margin:6px 0">' . $e($x) . '</li>', $v));
      $bodyParts .= '<div style="margin:18px 0;padding:16px;background:#fff;border:1px solid #e5e7eb;border-radius:12px"><strong style="display:block;margin-bottom:8px">' . $e($fd['label']) . '</strong><ul style="margin:0;padding-right:18px">' . $lis . '</ul></div>';
    } elseif ($fd['type'] === 'tags' && is_array($v)) {
      $pills = implode('', array_map(static fn($x) => '<span style="font-size:12px;padding:3px 10px;border-radius:999px;background:#eef2ff;color:#3730a3">' . $e($x) . '</span>', $v));
      $bodyParts .= '<div style="display:flex;gap:6px;flex-wrap:wrap;margin:14px 0">' . $pills . '</div>';
    } else {
      $bodyParts .= '<div style="margin:12px 0"><strong style="color:#374151;font-size:13px">' . $e($fd['label']) . ':</strong> <span style="font-size:15px">' . nl2br($e($v)) . '</span></div>';
    }
  }
  return '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
    . '<title>' . $e($seoTitle) . '</title><meta name="description" content="' . $e($seoDesc) . '">'
    . '</head><body style="margin:0;font-family:system-ui,-apple-system,Tahoma,sans-serif;background:#f9fafb;color:#111827">'
    . '<main style="max-width:860px;margin:0 auto;padding:40px 20px">'
    . '<div style="margin-bottom:18px"><a href="/' . $e(rawurlencode($schema['slug'])) . '/" style="font-size:13px;color:#4f46e5;text-decoration:none">→ بازگشت به ' . $e($schema['name']) . '</a></div>'
    . '<article style="background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:28px">'
    . '<h1 style="margin:0 0 12px;font-size:28px;line-height:1.4">' . $e($item['title']) . '</h1>'
    . $bodyParts . '</article></main></body></html>';
}

/** Bake static HTML files for a collection (or all collections if $slug === null). */
function fi_collections_rebuild_static(?string $slug = null, string $root = FASTILIE_ROOT): array {
  $schemas = fi_collections_schemas_read($root);
  if ($slug !== null) {
    $s = strtolower(trim($slug));
    $schemas = isset($schemas[$s]) ? [$s => $schemas[$s]] : [];
  }
  $siteJson = rtrim($root, '/') . '/config/site.json';
  $cfg = is_file($siteJson) ? (json_decode((string)@file_get_contents($siteJson), true) ?: []) : (function_exists('fi_config') ? fi_config() : []);
  $brandName = trim((string)($cfg['brand']['name'] ?? 'Fastilie')) ?: 'Fastilie';
  $built = 0;
  $cleaned = 0;

  foreach ($schemas as $sc) {
    $cSlug = $sc['slug'];
    if (!fi_collections_valid_slug($cSlug)) continue;
    $pubItems = fi_collections_items_list($cSlug, ['status' => 'published'], $root);
    $baseDir = rtrim($root, '/') . '/' . $cSlug;
    if (!is_dir($baseDir)) @mkdir($baseDir, 0755, true);

    $customIdx = rtrim($root, '/') . '/templates/collections/' . $cSlug . '-index.html';
    $idxHtml = is_file($customIdx)
      ? fi_collections_render_tokens((string)@file_get_contents($customIdx), $sc, null, $pubItems)
      : fi_collections_default_index_html($sc, $pubItems, $brandName);
    @file_put_contents($baseDir . '/index.html', $idxHtml, LOCK_EX);
    $built++;

    if (!empty($sc['has_detail_page'])) {
      $customSingle = rtrim($root, '/') . '/templates/collections/' . $cSlug . '-single.html';
      $singleTpl = is_file($customSingle) ? (string)@file_get_contents($customSingle) : '';
      $publishedSlugs = [];
      foreach ($pubItems as $it) {
        $iSlug = (string)($it['slug'] ?? '');
        if (!fi_collections_valid_item_slug($iSlug)) continue;
        $publishedSlugs[$iSlug] = true;
        $itDir = $baseDir . '/' . $iSlug;
        if (!is_dir($itDir)) @mkdir($itDir, 0755, true);
        $html = $singleTpl !== ''
          ? fi_collections_render_tokens($singleTpl, $sc, $it, $pubItems)
          : fi_collections_default_single_html($sc, $it, $brandName);
        @file_put_contents($itDir . '/index.html', $html, LOCK_EX);
        $built++;
      }
      // Clean up stale detail directories for deleted or drafted items
      $entries = @scandir($baseDir) ?: [];
      foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..' || isset($publishedSlugs[$entry])) continue;
        if (!fi_collections_valid_item_slug($entry)) continue;
        $staleDir = $baseDir . '/' . $entry;
        $staleIdx = $staleDir . '/index.html';
        if (is_dir($staleDir) && is_file($staleIdx)) {
          @unlink($staleIdx);
          $rem = array_diff(@scandir($staleDir) ?: [], ['.', '..']);
          if (empty($rem)) @rmdir($staleDir);
          $cleaned++;
        }
      }
    }
  }
  return ['ok' => true, 'built_pages' => $built, 'cleaned_pages' => $cleaned];
}

/**
 * Import theme/starter seed items from data/*-seed.json without coupling to any specific theme.
 * Supports both {"collection":"slug","items":[...]} and plain [...] (slug inferred from filename).
 */
function fi_collections_import_seed(string $root = FASTILIE_ROOT, ?string $onlyCollection = null, bool $overwrite = false): array {
  $dataDir = rtrim($root, '/') . '/data';
  if (!is_dir($dataDir)) {
    return ['ok' => false, 'error' => 'no_data_dir', 'message' => 'پوشه data/ در ریشه سایت پیدا نشد.'];
  }
  $files = glob($dataDir . '/*-seed.json') ?: [];
  if (empty($files)) {
    return ['ok' => false, 'error' => 'no_seed_files', 'message' => 'فایل نمونه‌ای با الگوی data/*-seed.json پیدا نشد.'];
  }

  // Ensure any theme-bundled collections.json schemas are registered first
  if (is_file(rtrim($root, '/') . '/collections.json')) {
    fi_collections_sync_theme_schema($root);
  }
  $schemas = fi_collections_schemas_read($root);
  $onlyNorm = ($onlyCollection !== null && trim($onlyCollection) !== '') ? strtolower(trim($onlyCollection)) : null;

  $imported = 0;
  $skipped = 0;
  $touchedCollections = [];

  foreach ($files as $file) {
    $base = basename($file);
    if (!preg_match('/^([a-z0-9][a-z0-9_-]*)-seed\.json$/i', $base, $m)) continue;
    $inferredSlug = strtolower(str_replace('_', '-', $m[1]));
    $decoded = json_decode((string)@file_get_contents($file), true);
    if (!is_array($decoded)) continue;

    $cSlug = $inferredSlug;
    $items = $decoded;
    if (isset($decoded['items']) && is_array($decoded['items'])) {
      if (!empty($decoded['collection']) && is_string($decoded['collection'])) {
        $cSlug = strtolower(trim($decoded['collection']));
      }
      $items = $decoded['items'];
    }
    if ($onlyNorm !== null && $cSlug !== $onlyNorm) continue;
    if (!isset($schemas[$cSlug])) continue;

    $existingBySlug = [];
    foreach (fi_collections_items_list($cSlug, [], $root) as $ex) {
      if (!empty($ex['slug'])) $existingBySlug[(string)$ex['slug']] = $ex;
    }

    foreach ($items as $rawIt) {
      if (!is_array($rawIt) || trim((string)($rawIt['title'] ?? '')) === '') continue;
      $itSlug = fi_collections_normalize_item_slug((string)($rawIt['slug'] ?? ''), (string)$rawIt['title']);
      if (isset($existingBySlug[$itSlug])) {
        if (!$overwrite) {
          $skipped++;
          continue;
        }
        $rawIt['id'] = (string)$existingBySlug[$itSlug]['id'];
      }
      $saved = fi_collections_item_save($cSlug, $rawIt, $root);
      if (!empty($saved['ok'])) {
        $imported++;
        $touchedCollections[$cSlug] = true;
        $existingBySlug[$itSlug] = $saved['item'] ?? ['slug' => $itSlug];
      }
    }
  }

  foreach (array_keys($touchedCollections) as $cs) {
    fi_collections_rebuild_static($cs, $root);
  }
  if ($imported > 0 && function_exists('fi_seo_build_sitemap')) {
    fi_seo_build_sitemap($root);
  }

  return [
    'ok' => true,
    'imported' => $imported,
    'skipped' => $skipped,
    'collections' => array_keys($touchedCollections),
    'message' => $imported > 0
      ? "{$imported} آیتم نمونه با موفقیت درون‌ریزی شد" . ($skipped > 0 ? " ({$skipped} مورد تکراری رد شد)." : '.')
      : ($skipped > 0 ? "همه {$skipped} آیتم نمونه از قبل وجود داشتند." : 'آیتم معتبری برای درون‌ریزی پیدا نشد.'),
  ];
}
