<?php
declare(strict_types=1);

/**
 * Fastilie Automated Functional & Adversarial Regression Suite (CI Gate: .github/workflows/validate.yml)
 */

// CLI polyfills if ext-mbstring is unavailable in minimal environments
if (!function_exists('mb_strtolower')) {
  function mb_strtolower(string $s, string $enc = 'UTF-8'): string { return strtolower($s); }
}
if (!function_exists('mb_strlen')) {
  function mb_strlen(string $s, string $enc = 'UTF-8'): int { return preg_match_all('/./u', $s) ?: strlen($s); }
}
if (!function_exists('mb_substr')) {
  function mb_substr(string $s, int $start, ?int $len = null, string $enc = 'UTF-8'): string {
    $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($chars)) return $len === null ? substr($s, $start) : substr($s, $start, $len);
    return implode('', array_slice($chars, $start, $len));
  }
}
if (!function_exists('mb_check_encoding')) {
  function mb_check_encoding(string $s, string $enc = 'UTF-8'): bool { return preg_match('//u', $s) === 1; }
}

$root = dirname(__DIR__);
require_once $root . '/core.php';
require_once $root . '/ai-sync-manager.php';

$pass = 0;
$fail = 0;
$assert = static function (string $name, bool $cond) use (&$pass, &$fail): void {
  if ($cond) {
    $pass++;
    echo "PASS: {$name}\n";
  } else {
    $fail++;
    echo "FAIL: {$name}\n";
  }
};

$tmpRoot = sys_get_temp_dir() . '/fi_ci_test_' . bin2hex(random_bytes(5));
mkdir($tmpRoot . '/storage/modules/blog', 0755, true);
mkdir($tmpRoot . '/storage/modules/reviews', 0755, true);
mkdir($tmpRoot . '/uploads', 0755, true);

register_shutdown_function(static function () use ($tmpRoot): void {
  if (!is_dir($tmpRoot)) return;
  $it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($tmpRoot, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
  );
  foreach ($it as $f) {
    if ($f->isDir()) @rmdir($f->getPathname());
    else @unlink($f->getPathname());
  }
  @rmdir($tmpRoot);
});

// Seed isolated test site
file_put_contents($tmpRoot . '/storage/admin.json', json_encode([
  'username' => 'owner',
  'password_hash' => password_hash('Owner@1234', PASSWORD_DEFAULT),
]));
file_put_contents($tmpRoot . '/index.html', "<!doctype html><html lang=\"fa\"><head><title>خانه</title><meta name=\"description\" content=\"توضیح خانه\"></head><body><h1>سلام</h1></body></html>");
file_put_contents($tmpRoot . '/landing.html', "<!doctype html><html lang=\"fa\"><head><title>لندینگ قدیم</title></head><body><h1>خدمات</h1></body></html>");
file_put_contents($tmpRoot . '/storage/content.json', json_encode([
  'content' => ['hero_title' => 'عنوان اولیه'],
  'images' => [],
  'seo' => ['robots' => 'index,follow', 'google_analytics_id' => 'G-TEST1234'],
  'mapping' => [['key' => 'hero_title', 'page' => 'index.html']],
], JSON_UNESCAPED_UNICODE));
file_put_contents($tmpRoot . '/storage/seo.json', json_encode([
  'base_url' => 'https://example.ir',
  'pages' => [
    '/' => ['title' => 'خانه', 'description' => 'توضیح خانه', 'og_title' => '', 'og_description' => '', 'og_image' => '', 'canonical' => '', 'noindex' => false],
  ],
], JSON_UNESCAPED_UNICODE));

// --- 1. RBAC Multi-Admin & Permissions ---
$c1 = fi_rbac_create_admin(['username' => 'sara_shop', 'name' => 'سارا', 'role' => 'shop_manager', 'password' => 'Strong@1234'], $tmpRoot);
$c2 = fi_rbac_create_admin(['username' => 'ali_edit', 'name' => 'علی', 'role' => 'editor', 'password' => 'Strong@5678'], $tmpRoot);
$assert('RBAC: two staff admins created', !empty($c1['ok']) && !empty($c2['ok']));

$admins = fi_rbac_list_admins($tmpRoot);
$usernames = array_column($admins, 'username');
$assert('RBAC: list returns both created admins', count($admins) === 2 && in_array('sara_shop', $usernames, true) && in_array('ali_edit', $usernames, true));

$a1 = fi_rbac_authenticate('sara_shop', 'Strong@1234', $tmpRoot);
$a2 = fi_rbac_authenticate('ali_edit', 'Strong@5678', $tmpRoot);
$assert('RBAC: staff authentication & role binding', ($a1['role'] ?? '') === 'shop_manager' && ($a2['role'] ?? '') === 'editor');

$dup = fi_rbac_create_admin(['username' => 'sara_shop', 'name' => 'تکراری', 'role' => 'editor', 'password' => 'Strong@9999'], $tmpRoot);
$assert('RBAC negative: duplicate username rejected', empty($dup['ok']) && ($dup['error'] ?? '') === 'duplicate_username');

$weak = fi_rbac_create_admin(['username' => 'weakuser', 'name' => 'ضعیف', 'role' => 'editor', 'password' => '123456'], $tmpRoot);
$assert('RBAC negative: weak password rejected', empty($weak['ok']) && ($weak['error'] ?? '') === 'weak_password');

$assert('RBAC: shop_manager has shop & orders permissions', fi_rbac_role_has_perm('shop_manager', 'shop') && fi_rbac_role_has_perm('shop_manager', 'orders'));

// --- 2. AI Content Pack Sync: HTML Sanitization & Video Allowlist ---
$dirtyHtml = '<p>متن با <a href="/services">لینک داخلی</a> و <a href="javascript:alert(1)">لینک مخرب</a></p>'
  . '<iframe src="https://www.aparat.com/video/video/embed/videohash/xyz99/vt/frame" onload="alert(1)"></iframe>'
  . '<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ"></iframe>'
  . '<iframe src="https://evil.example/hack.html"></iframe>'
  . '<iframe srcdoc="<script>alert(1)</script>"></iframe>'
  . '<video src="/uploads/demo.mp4" controls onerror="alert(1)"></video>';
$cleanHtml = fi_ai_sync_sanitize_html($dirtyHtml);
$assert('AI Sync HTML: safe internal <a> preserved', str_contains($cleanHtml, 'href="/services"'));
$assert('AI Sync HTML negative: javascript: stripped', !str_contains(strtolower($cleanHtml), 'javascript:'));
$assert('AI Sync HTML: allowlisted Aparat & YouTube iframes preserved', str_contains($cleanHtml, 'aparat.com/video/video/embed/videohash/xyz99/vt/frame') && str_contains($cleanHtml, 'youtube.com/embed/dQw4w9WgXcQ'));
$assert('AI Sync HTML negative: evil iframe, srcdoc & inline events stripped', !str_contains($cleanHtml, 'evil.example') && !str_contains($cleanHtml, 'srcdoc') && !str_contains($cleanHtml, 'onload') && !str_contains($cleanHtml, 'onerror'));
$assert('AI Sync HTML: safe <video> preserved', str_contains($cleanHtml, '<video src="/uploads/demo.mp4" controls'));

// --- 3. AI Content Pack Sync: Export, Real SEO Bake, Blog Tags, Drip-Feed Reviews & Rollback ---
$built = fi_ai_sync_build_pack(['include_pages' => true, 'include_blog' => true, 'include_reviews' => true], $tmpRoot);
$assert('AI Sync Export: discovers landing.html without prior seo.json entry', ($built['pack']['pages']['landing.html']['seo']['title'] ?? '') === 'لندینگ قدیم');

$past10 = gmdate('c', time() - 10 * 86400);
$past9  = gmdate('c', time() - 9 * 86400);
$past5  = gmdate('c', time() - 5 * 86400);
$fut5   = gmdate('c', time() + 5 * 86400);
$fut7   = gmdate('c', time() + 7 * 86400);

$importPack = [
  'schema_version' => '1.2',
  'pages' => [
    'landing.html' => [
      'seo' => [
        'title' => 'خدمات طراحی سایت حرفه‌ای',
        'description' => 'بهترین خدمات طراحی سایت با سرعت بالا',
        'canonical' => 'https://example.ir/landing',
        'og_image' => 'javascript:alert(9)',
      ],
    ],
  ],
  'blog' => [
    'posts' => [
      [
        'title' => 'راهنمای جامع سئو ۱۴۰۵',
        'slug' => 'راهنمای-سئو-۱۴۰۵',
        'status' => 'published',
        'tags' => ['سئو', 'طراحی سایت', '<b>سئو</b>'],
        'content' => '<p>متن با <img src="/uploads/in-body.webp" alt="عکس"> و <a href="/landing">لینک</a></p>',
      ],
    ],
  ],
  'reviews' => [
    ['target_type' => 'post', 'target_id' => 'راهنمای-سئو-۱۴۰۵', 'author_name' => 'مریم رضایی', 'rating' => 5, 'body' => 'مقاله بسیار کاربردی و کامل بود.', 'status' => 'approved', 'created_at' => $past10, 'admin_reply' => 'ممنون مریم جان!', 'reply_at' => $past9],
    ['target_type' => 'post', 'target_id' => 'راهنمای-سئو-۱۴۰۵', 'author_name' => 'علی کریمی', 'rating' => 4, 'body' => 'بخش لینک‌سازی داخلی عالی توضیح داده شده.', 'status' => 'approved', 'created_at' => $past5, 'admin_reply' => 'پاسخ زمان‌بندی‌شده آینده', 'reply_at' => $fut5],
    ['target_type' => 'post', 'target_id' => 'راهنمای-سئو-۱۴۰۵', 'author_name' => 'سارا محمدی', 'rating' => 5, 'body' => 'دیدگاه آینده که نباید الان دیده شود.', 'status' => 'approved', 'created_at' => $fut7],
    ['target_type' => 'post', 'target_id' => 'راهنمای-سئو-۱۴۰۵', 'author_name' => 'حسین نوری', 'rating' => 5, 'body' => 'تست تاریخ خراب.', 'status' => 'approved', 'created_at' => 'not-a-date; DROP TABLE'],
  ],
];

$res = fi_ai_sync_apply_pack($importPack, [], [], $tmpRoot);
$assert('AI Sync Apply: succeeded with automatic snapshot', !empty($res['ok']) && !empty($res['snapshot_id']));
$assert('AI Sync negative: invalid og_image & date warned', count($res['warnings']) >= 2);

$seoAfter = fi_seo_read($tmpRoot);
$contentAfter = fi_read($tmpRoot);
$landingHtml = (string)file_get_contents($tmpRoot . '/landing.html');
$assert('SEO Sync: storage/seo.json updated for /landing', ($seoAfter['pages']['/landing']['title'] ?? '') === 'خدمات طراحی سایت حرفه‌ای');
$assert('SEO Bake: landing.html contains baked <title> & <meta description>', str_contains($landingHtml, '<title>خدمات طراحی سایت حرفه‌ای</title>') && str_contains($landingHtml, 'content="بهترین خدمات طراحی سایت با سرعت بالا"'));
$assert('SEO negative: content.json[seo] NOT polluted (no split-brain)', !isset($contentAfter['seo']['landing.html']) && ($contentAfter['seo']['google_analytics_id'] ?? '') === 'G-TEST1234');

$built2 = fi_ai_sync_build_pack(['include_pages' => false, 'include_blog' => true, 'include_reviews' => true], $tmpRoot);
$assert('Blog: tags sanitized & deduplicated', ($built2['pack']['blog']['posts'][0]['tags'] ?? []) === ['سئو', 'طراحی سایت']);
$assert('Blog ZIP: in-body local <img> extracted to referenced_images', in_array('/uploads/in-body.webp', $built2['referenced_images'], true));

$pubRev = fi_reviews_list(['target_type' => 'post', 'target_id' => 'راهنمای-سئو-۱۴۰۵'], true, $tmpRoot);
$admRev = fi_reviews_list(['target_type' => 'post', 'target_id' => 'راهنمای-سئو-۱۴۰۵'], false, $tmpRoot);
$assert('Reviews: admin sees all 4 Persian-slug reviews', $admRev['count'] === 4);
$assert('Reviews Drip-Feed: public hides future review', $pubRev['count'] === 3);

$byAuthor = [];
foreach ($pubRev['items'] as $it) $byAuthor[$it['author_name']] = $it;
$assert('Reviews Drip-Feed: public shows past reply with reply_at', ($byAuthor['مریم رضایی']['admin_reply'] ?? '') === 'ممنون مریم جان!' && ($byAuthor['مریم رضایی']['reply_at'] ?? '') !== '');
$assert('Reviews Drip-Feed: public hides future admin_reply', ($byAuthor['علی کریمی']['admin_reply'] ?? 'ERR') === '' && ($byAuthor['علی کریمی']['reply_at'] ?? 'ERR') === '');

$order = array_map(static fn($x) => $x['author_name'], $pubRev['items']);
$assert('Reviews ordering: sorted by created_at DESC', array_search('علی کریمی', $order, true) < array_search('مریم رضایی', $order, true));

$pubSpoof = fi_reviews_submit(['target_type' => 'post', 'target_id' => 'راهنمای-سئو-۱۴۰۵', 'author_name' => 'مهمان', 'body' => 'تست جعل تاریخ توسط کاربر عادی', 'created_at' => '2020-01-01T00:00:00Z'], $tmpRoot, false);
$spoofRow = null;
foreach (fi_reviews_list([], false, $tmpRoot)['items'] as $r) {
  if ($r['id'] === ($pubSpoof['id'] ?? -1)) $spoofRow = $r;
}
$assert('Reviews security: public caller cannot spoof created_at', $spoofRow !== null && !str_starts_with($spoofRow['created_at'], '2020-'));
$trav = fi_reviews_submit(['target_type' => 'post', 'target_id' => '../etc/passwd', 'author_name' => 'هکر', 'body' => 'تست نفوذ'], $tmpRoot, false);
$assert('Reviews security: path traversal target_id rejected', empty($trav['ok']));

$rb = fi_ai_sync_rollback_snapshot((string)$res['snapshot_id'], $tmpRoot);
$assert('Rollback: restores seo.json & reviews cleanly', !empty($rb['ok']) && !isset(fi_seo_read($tmpRoot)['pages']['/landing']) && fi_reviews_list([], false, $tmpRoot)['count'] === 0);

// --- v0.9.7.7 Behavioral & Security Tests ---
require_once $root . '/modules/wp-migrator/security.php';
require_once $root . '/modules/wp-migrator/importer-media.php';
require_once $root . '/modules/wp-migrator/importer-shop.php';

$goodSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M1 1h22v22H1z"/></svg>';
$sanGood = fi_wpm_sanitize_svg($goodSvg);
$assert('SVG sanitizer: valid SVG accepted', !empty($sanGood['ok']) && str_contains((string)$sanGood['svg'], '<path'));

$evilSvg = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><foreignObject><div>x</div></foreignObject><a href="javascript:alert(3)"><rect width="10" height="10"/></a></svg>';
$sanEvil = fi_wpm_sanitize_svg($evilSvg);
$assert('SVG sanitizer: strips script, onload, foreignObject & javascript href',
  !empty($sanEvil['ok'])
  && !str_contains((string)$sanEvil['svg'], '<script')
  && !str_contains((string)$sanEvil['svg'], 'onload')
  && !str_contains((string)$sanEvil['svg'], 'foreignObject')
  && !str_contains((string)$sanEvil['svg'], 'javascript:')
);

$xxeSvg = '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><svg>&xxe;</svg>';
$assert('SVG security: rejects DOCTYPE/ENTITY (XXE)', empty(fi_wpm_sanitize_svg($xxeSvg)['ok']));
$phpSvg = '<svg><?php system("id"); ?></svg>';
$assert('SVG security: rejects embedded PHP tags', empty(fi_wpm_sanitize_svg($phpSvg)['ok']));

$assert('Media pre-filter: skips application/json & font/sfnt without download',
  fi_wpm_is_non_image_media(['mime_type' => 'application/json', 'source_url' => 'https://example.com/a.json']) === 'application/json'
  && fi_wpm_is_non_image_media(['mime_type' => 'font/sfnt', 'source_url' => 'https://example.com/a.ttf']) === 'font/sfnt'
  && fi_wpm_is_non_image_media(['mime_type' => 'image/svg+xml', 'source_url' => 'https://example.com/icon.svg']) === null
);

$tmpJsonFile = $tmpRoot . '/lottie.json';
file_put_contents($tmpJsonFile, '{"v":"5.7.4","layers":[]}');
$verJson = fi_wpm_verify_image($tmpJsonFile);
$assert('Media verify: application/json returns skip=true (not hard failure)', empty($verJson['ok']) && !empty($verJson['skip']));

$tmpSvgFile = $tmpRoot . '/icon.svg';
file_put_contents($tmpSvgFile, $goodSvg);
$verSvg = fi_wpm_verify_image($tmpSvgFile);
$assert('Media verify: valid SVG verified with sanitized_content', !empty($verSvg['ok']) && ($verSvg['ext'] ?? '') === 'svg' && !empty($verSvg['sanitized_content']));

$htParent = $tmpRoot . '/ht_test';
$htChild = $htParent . '/sub';
mkdir($htChild, 0755, true);
file_put_contents($htParent . '/.htaccess', "# AddHandler application/x-httpd-ea-php74 .php
AddHandler application/x-httpd-ea-php81 .php
");
$htHits = fi_detect_htaccess_php_override($htChild, 2);
$assert('PHP diagnostics: detects uncommented AddHandler in parent .htaccess & ignores comments',
  count($htHits) === 1 && ($htHits[0]['line'] ?? 0) === 2 && str_contains((string)$htHits[0]['directive'], 'ea-php81')
);

$pPub = ['id' => '1', 'status' => 'publish', 'category_ids' => ['10', '20']];
$pDraft = ['id' => '2', 'status' => 'draft', 'category_ids' => ['10']];
$pOtherCat = ['id' => '3', 'status' => 'publish', 'category_ids' => ['30']];
$fOpts = ['published_products_only' => true, 'product_category_ids' => ['10']];
$assert('Product filters: matches published product in selected category', fi_wpm_product_matches_filters($pPub, $fOpts) === true);
$assert('Product filters: skips draft product when published_products_only=true', fi_wpm_product_matches_filters($pDraft, $fOpts) === false);
$assert('Product filters: skips product outside selected categories', fi_wpm_product_matches_filters($pOtherCat, $fOpts) === false);

// --- v0.9.7.8 Behavioral & Security Tests: AI Sync Shop Images, Categories & Security Locks ---
$shopStore = [
  'products' => [
    101 => [
      'id' => 101, 'slug' => 'coffee-maker', 'title' => 'قهوه‌ساز کلاسیک',
      'short_desc' => 'توضیح کوتاه', 'description' => '<p>متن <img src="/uploads/desc-shot.webp"></p>',
      'seo_title' => 'قهوه‌ساز', 'seo_desc' => 'خرید قهوه‌ساز',
      'image' => '/uploads/prod-main.webp', 'gallery' => ['/uploads/prod-g1.webp'],
      'price' => 2500000, 'stock' => 12, 'attributes' => ['رنگ' => 'مشکی'],
    ],
  ],
  'categories' => [
    10 => ['id' => 10, 'slug' => 'kitchen', 'name' => 'لوازم آشپزخانه', 'description' => 'توضیح قدیمی دسته'],
  ],
];
if (!function_exists('fi_db_is_sql')) {
  function fi_db_is_sql(string $root = FASTILIE_ROOT): bool { return true; }
}
// Verify shop image URL validation & ZIP image extraction helpers directly
$assert('AI Sync Shop security: accepts valid local /uploads/ product image', fi_ai_sync_safe_image_url('/uploads/prod-new.webp') === '/uploads/prod-new.webp');
$assert('AI Sync Shop security: rejects javascript: & data: product image URLs',
  fi_ai_sync_safe_image_url('javascript:alert(1)') === null
  && fi_ai_sync_safe_image_url('data:image/svg+xml,<svg/>') === null
);
$assert('AI Sync Shop helper: extracts in-body product description local images',
  in_array('/uploads/desc-shot.webp', fi_ai_sync_extract_local_images_from_html($shopStore['products'][101]['description']), true)
);

// End-to-end analyze/apply/rollback test for shop products + categories using an isolated PHP subprocess with mock SQL/shop functions
$shopSubCode = <<<'PHPCODE'
<?php
declare(strict_types=1);
define('FASTILIE_ROOT', $argv[1]);
$tmpRoot = $argv[2] . '/shop_sub';
@mkdir($tmpRoot . '/storage', 0775, true);
@mkdir($tmpRoot . '/config', 0775, true);
file_put_contents($tmpRoot . '/storage/database.json', json_encode(['driver' => 'sqlite']));
file_put_contents($tmpRoot . '/config/site.json', json_encode(['brand' => ['name' => 'Shop Test']]));
$GLOBALS['__mock_shop'] = [
  'products' => [
    101 => [
      'id' => 101, 'slug' => 'coffee-maker', 'title' => 'قهوه‌ساز کلاسیک',
      'short_desc' => 'کوتاه', 'description' => '<p><img src="/uploads/desc-shot.webp"></p>',
      'seo_title' => 'قدیمی', 'seo_desc' => 'قدیمی',
      'image' => '/uploads/prod-main.webp', 'gallery' => ['/uploads/prod-g1.webp'],
      'price' => 2500000, 'stock' => 12, 'attributes' => ['رنگ' => 'مشکی'],
    ],
  ],
  'categories' => [
    10 => ['id' => 10, 'slug' => 'kitchen', 'name' => 'لوازم آشپزخانه', 'description' => 'توضیح قدیم'],
  ],
];
if (!function_exists('mb_substr')) {
  function mb_substr(string $s, int $start, ?int $len = null): string { return $len === null ? substr($s, $start) : substr($s, $start, $len); }
}
if (!function_exists('mb_strlen')) { function mb_strlen(string $s): int { return strlen($s); } }
if (!function_exists('mb_strtolower')) { function mb_strtolower(string $s): string { return strtolower($s); } }
function fi_blog_data_read(string $r = FASTILIE_ROOT): array { return ['posts' => [], 'categories' => []]; }
function fi_blog_data_write(array $d, string $r = FASTILIE_ROOT): bool { return true; }
function fi_blog_rebuild_all(string $r = FASTILIE_ROOT): array { return ['ok' => true]; }
function fi_blog_rebuild_static(string $r = FASTILIE_ROOT): array { return ['ok' => true]; }
function fi_reviews_list(array $f = [], string $r = FASTILIE_ROOT): array { return []; }
function fi_campaigns_read_all(string $r = FASTILIE_ROOT): array { return []; }
function fi_campaigns_write_all(array $d, string $r = FASTILIE_ROOT): bool { return true; }
function fi_shop_pdo(string $r = FASTILIE_ROOT): bool { return true; }
function fi_shop_products_list(array $f = [], bool $pub = false, string $r = FASTILIE_ROOT): array { return array_values($GLOBALS['__mock_shop']['products']); }
function fi_shop_product_find(mixed $idOrSlug, bool $pub = false, string $r = FASTILIE_ROOT): ?array {
  foreach ($GLOBALS['__mock_shop']['products'] as $p) {
    if ($p['id'] === (int)$idOrSlug || $p['slug'] === (string)$idOrSlug) return $p;
  }
  return null;
}
function fi_shop_product_save(array $in, string $r = FASTILIE_ROOT): array {
  $GLOBALS['__mock_shop']['products'][(int)$in['id']] = $in;
  return ['ok' => true, 'id' => (int)$in['id']];
}
function fi_shop_categories_list(string $r = FASTILIE_ROOT): array { return array_values($GLOBALS['__mock_shop']['categories']); }
function fi_shop_category_save(array $in, string $r = FASTILIE_ROOT): array {
  $GLOBALS['__mock_shop']['categories'][(int)$in['id']] = $in;
  return ['ok' => true, 'id' => (int)$in['id']];
}
require FASTILIE_ROOT . '/core.php';
require FASTILIE_ROOT . '/ai-sync-manager.php';

$built = fi_ai_sync_build_pack(['include_pages' => false, 'include_blog' => false, 'include_shop' => true], $tmpRoot);
$okExport = count($built['pack']['shop']['products'] ?? []) === 1
  && count($built['pack']['shop']['categories'] ?? []) === 1
  && in_array('/uploads/prod-main.webp', $built['referenced_images'], true)
  && in_array('/uploads/prod-g1.webp', $built['referenced_images'], true)
  && in_array('/uploads/desc-shot.webp', $built['referenced_images'], true);

$packIn = [
  'schema_version' => '1.2',
  'shop' => [
    'products' => [[
      'id' => 101,
      'title' => 'قهوه‌ساز حرفه‌ای اسپرسو',
      'image' => '/uploads/prod-new.webp',
      'gallery' => ['/uploads/prod-g2.webp', 'javascript:alert(1)'],
      'price' => 1,
      'stock' => 9999,
    ]],
    'categories' => [[
      'id' => 10,
      'name' => 'تجهیزات تخصصی آشپزخانه',
      'description' => 'توضیح سئوشده جدید دسته‌بندی',
    ]],
  ],
];
$applied = fi_ai_sync_apply_pack($packIn, [], [], $tmpRoot);
$pAfter = $GLOBALS['__mock_shop']['products'][101];
$cAfter = $GLOBALS['__mock_shop']['categories'][10];
$okApply = !empty($applied['ok'])
  && $pAfter['title'] === 'قهوه‌ساز حرفه‌ای اسپرسو'
  && $pAfter['image'] === '/uploads/prod-new.webp'
  && $pAfter['gallery'] === ['/uploads/prod-g2.webp']
  && $pAfter['price'] === 2500000
  && $pAfter['stock'] === 12
  && $cAfter['name'] === 'تجهیزات تخصصی آشپزخانه'
  && $cAfter['description'] === 'توضیح سئوشده جدید دسته‌بندی';

$rb = fi_ai_sync_rollback_snapshot((string)$applied['snapshot_id'], $tmpRoot);
$pBack = $GLOBALS['__mock_shop']['products'][101];
$cBack = $GLOBALS['__mock_shop']['categories'][10];
$okRollback = !empty($rb['ok'])
  && $pBack['title'] === 'قهوه‌ساز کلاسیک'
  && $pBack['image'] === '/uploads/prod-main.webp'
  && $cBack['name'] === 'لوازم آشپزخانه';

echo json_encode(['export' => $okExport, 'apply' => $okApply, 'rollback' => $okRollback]);
PHPCODE;
$subScript = $tmpRoot . '/shop_sync_sub.php';
file_put_contents($subScript, $shopSubCode);
$subOut = (string)shell_exec('php ' . escapeshellarg($subScript) . ' ' . escapeshellarg($root) . ' ' . escapeshellarg($tmpRoot));
$subRes = json_decode(trim($subOut), true) ?: [];
$assert('AI Sync Shop Export: includes products, categories & extracts main/gallery/in-body images for ZIP', !empty($subRes['export']));
$assert('AI Sync Shop Apply: updates text/images/categories, strips evil gallery URL & locks price/stock', !empty($subRes['apply']));
$assert('AI Sync Shop Rollback: restores previous shop products & categories cleanly', !empty($subRes['rollback']));


// --- 0.9.7.9 SLC V1: Structured Collections Tests ---
require_once $root . '/modules/collections/collections-core.php';
$colRoot = $tmpRoot . '/col_test';
@mkdir($colRoot . '/config', 0775, true);
@mkdir($colRoot . '/storage', 0775, true);
file_put_contents($colRoot . '/config/site.json', json_encode(['brand' => ['name' => 'ProducTito']]));

$assert('Collections security: rejects reserved slug "admin" & "blog"',
  !fi_collections_valid_slug('admin') && !fi_collections_valid_slug('blog') && !fi_collections_valid_slug('../hack')
);
$presets = fi_collections_starter_presets();
$savedCol = fi_collections_schema_save($presets['case-studies'], $colRoot);
$assert('Collections schema: saves case-studies preset to config/collections.json',
  !empty($savedCol['ok']) && is_file($colRoot . '/config/collections.json')
);
$savedIt = fi_collections_item_save('case-studies', [
  'title' => 'رشد ۲۴۰ درصدی فروش آنلاین',
  'slug' => 'online-sales-growth',
  'status' => 'published',
  'fields' => [
    'client' => 'فروشگاه نمونه',
    'summary' => 'بازطراحی کامل فروشگاه با فستی‌لای',
    'cover' => '/uploads/case-1.webp',
    'project_url' => 'javascript:alert(1)',
    'tags' => 'سئو، فروشگاه',
    'highlights' => "سرعت زیر ۱۰ میلی‌ثانیه\nافزایش نرخ تبدیل",
    'body' => '<p>نتیجه عالی</p><script>alert(1)</script>',
  ],
], $colRoot);
$assert('Collections item save: stores via fi_repo, strips XSS & blocks javascript: URL',
  !empty($savedIt['ok'])
  && ($savedIt['item']['fields']['project_url'] ?? 'bad') === ''
  && !str_contains((string)($savedIt['item']['fields']['body'] ?? ''), '<script>')
  && count($savedIt['item']['fields']['tags'] ?? []) === 2
  && count($savedIt['item']['fields']['highlights'] ?? []) === 2
);
$idxHtmlFile = $colRoot . '/case-studies/index.html';
$detHtmlFile = $colRoot . '/case-studies/online-sales-growth/index.html';
$assert('Collections static bake: generates /case-studies/index.html & detail page',
  is_file($idxHtmlFile) && is_file($detHtmlFile)
  && str_contains((string)file_get_contents($idxHtmlFile), 'رشد ۲۴۰ درصدی فروش آنلاین')
  && str_contains((string)file_get_contents($detHtmlFile), 'فروشگاه نمونه')
);
$tokRendered = fi_collections_render_tokens(
  '<h1>{{collection.name}}</h1>{{#items}}<li>{{item.title}} - {{item.client}}</li>{{/items}}',
  $presets['case-studies'],
  null,
  [$savedIt['item']]
);
$assert('Collections token engine: renders {{collection.*}} & {{#items}} loop safely',
  str_contains($tokRendered, '<h1>کیس‌استادی‌ها</h1>')
  && str_contains($tokRendered, '<li>رشد ۲۴۰ درصدی فروش آنلاین - فروشگاه نمونه</li>')
);
$delIt = fi_collections_item_delete('case-studies', (string)$savedIt['item']['id'], $colRoot);
$assert('Collections delete: removes item cleanly from repo',
  !empty($delIt['ok']) && count(fi_collections_items_list('case-studies', [], $colRoot)) === 0
);


// --- Single-Package Release & Preflight Updater Tests ---
require_once $root . '/updater.php';
$freshRoot = $tmpRoot . '/fresh_cfg_test';
@mkdir($freshRoot . '/config', 0775, true);
copy($root . '/config/site.default.json', $freshRoot . '/config/site.default.json');
$freshCfg = fi_config(true, $freshRoot);
$assert('Fresh install: fi_config() auto-bootstraps config/site.json from site.default.json',
  is_file($freshRoot . '/config/site.json') && ($freshCfg['direction'] ?? '') === 'rtl'
);
$preFail = fi_updater_preflight_check($freshRoot, ['min_php' => '8.2.0', 'required_extensions' => []], '8.1.34');
$assert('Updater preflight negative: blocks update when host PHP 8.1.34 < min_php 8.2.0',
  empty($preFail['ok']) && ($preFail['error'] ?? '') === 'preflight_failed'
);
$preOk = fi_updater_preflight_check($freshRoot, ['min_php' => '8.2.0', 'required_extensions' => []], '8.3.10');
$assert('Updater preflight: passes when host PHP 8.3.10 >= min_php 8.2.0 & root writable',
  !empty($preOk['ok'])
);
$assert('Updater core paths: protects config/site.json & storage/* while allowing site.default.json & collections',
  !fi_updater_is_core_path('config/site.json')
  && !fi_updater_is_core_path('storage/content.json')
  && fi_updater_is_core_path('config/site.default.json')
  && fi_updater_is_core_path('modules/collections/collections-core.php')
);


// --- 0.9.8.0: Unified Dashboard Setup Checklist & Version Sync Tests ---
require_once $root . '/admin/views/setup-checklist.php';
$chkRoot = $tmpRoot . '/chk_test';
@mkdir($chkRoot . '/config', 0775, true);
@mkdir($chkRoot . '/storage/modules/blog', 0775, true);
file_put_contents($chkRoot . '/config/site.json', json_encode(['brand' => ['name' => 'Fastilie']]));
file_put_contents($chkRoot . '/storage/modules/blog/data.json', json_encode(['posts' => [['id' => 'p1', 'status' => 'draft', 'title' => 'پیش‌نویس']]]));

$prevSess = $_SESSION ?? [];
$_SESSION = [];
$chkAnon = fi_dashboard_setup_checklist($chkRoot);
$assert('Unified checklist RBAC negative: unauthenticated session sees 0 checklist items',
  ($chkAnon['total'] ?? -1) === 0
);

$_SESSION = ['fi_admin' => true, 'fi_admin_role' => 'owner', 'fi_admin_username' => 'owner'];
$chkFresh = fi_dashboard_setup_checklist($chkRoot);
$chkMap = [];
foreach ($chkFresh['items'] as $ci) { $chkMap[$ci['id']] = $ci; }
$assert('Unified checklist fresh: default brand, missing home & draft-only blog are incomplete',
  isset($chkMap['brand_info'], $chkMap['site_home'], $chkMap['blog_post'], $chkMap['seo'])
  && empty($chkMap['brand_info']['done'])
  && empty($chkMap['site_home']['done'])
  && empty($chkMap['blog_post']['done'])
  && empty($chkFresh['all_done'])
);

file_put_contents($chkRoot . '/config/site.json', json_encode(['brand' => ['name' => 'ProducTito']]));
fi_config(true, $chkRoot);
file_put_contents($chkRoot . '/index.html', '<!doctype html><html><head><title>Home</title></head><body>' . str_repeat('<p>Content</p>', 25) . '</body></html>');
file_put_contents($chkRoot . '/storage/modules/blog/data.json', json_encode(['posts' => [['id' => 'p1', 'status' => 'published', 'title' => 'مقاله اول']]]));
$chkAfter = fi_dashboard_setup_checklist($chkRoot);
$chkMap2 = [];
foreach ($chkAfter['items'] as $ci) { $chkMap2[$ci['id']] = $ci; }
$assert('Unified checklist progress: brand, homepage & published blog post flip to done',
  !empty($chkMap2['brand_info']['done'])
  && !empty($chkMap2['site_home']['done'])
  && !empty($chkMap2['blog_post']['done'])
  && $chkAfter['done'] > $chkFresh['done']
);
$_SESSION = $prevSess;
$assert('Unified checklist param helper: appends &from=checklist cleanly and is idempotent',
  fi_checklist_append_param('/admin/site.php') === '/admin/site.php?from=checklist'
  && fi_checklist_append_param('/admin/site.php?tab=upload') === '/admin/site.php?tab=upload&from=checklist'
  && fi_checklist_append_param('/admin/site.php?from=checklist') === '/admin/site.php?from=checklist'
);
$manJson = json_decode((string)file_get_contents($root . '/release-manifest.json'), true) ?: [];
$assert('Version 0.9.8.17 sync: core.php, VERSION & release-manifest.json match 0.9.8.17',
  FASTILIE_VERSION === '0.9.8.17'
  && trim((string)file_get_contents($root . '/VERSION')) === '0.9.8.17'
  && ($manJson['version'] ?? '') === '0.9.8.17'
);

$cpanelHt = "Options -Indexes\n# php -- BEGIN cPanel-generated handler, do not edit\n<IfModule mime_module>\n  AddHandler application/x-httpd-ea-php82 .php .php8 .phtml\n</IfModule>\n# php -- END cPanel-generated handler, do not edit\n";
$extractedPhp = fi_updater_extract_htaccess_php_handler($cpanelHt);
$mergedCpanel = fi_updater_merge_htaccess("Options -Indexes\n", '', $extractedPhp);
$assert('Updater .htaccess merge: preserves cPanel MultiPHP AddHandler block across updates',
  str_contains($extractedPhp, 'AddHandler application/x-httpd-ea-php82')
  && str_contains($mergedCpanel, '# php -- BEGIN cPanel-generated handler, do not edit')
  && str_contains($mergedCpanel, 'AddHandler application/x-httpd-ea-php82')
);

$ghJson = fi_updater_parse_github_latest_release('{"tag_name":"v0.9.8.0","release_name":"Fastilie v0.9.8.0"}', 'https://github.com/amirfarmani/Fastilie/releases/tag/v0.9.8.0', 'amirfarmani/Fastilie');
$ghRedir = fi_updater_parse_github_latest_release('<html></html>', 'https://github.com/amirfarmani/Fastilie/releases/tag/v0.9.8.0', 'amirfarmani/Fastilie');
$ghBad = fi_updater_parse_github_latest_release('not found', 'https://github.com/amirfarmani/Fastilie/releases', 'amirfarmani/Fastilie');
$assert('Updater direct releases/latest: parses JSON & redirect URL without api.github.com & rejects invalid',
  !empty($ghJson['ok']) && $ghJson['latest_version'] === '0.9.8.0'
  && $ghJson['download_url'] === 'https://github.com/amirfarmani/Fastilie/releases/latest/download/Fastilie-latest.zip'
  && !empty($ghRedir['ok']) && $ghRedir['latest_version'] === '0.9.8.0'
  && empty($ghBad['ok'])
);


require_once $root . '/icons.php';
$fallbackSvg = fi_icon('file-text', 16);
$newIconNames = ['credit-card', 'truck', 'sparkles', 'layers', 'download'];
$allDistinctIcons = true;
foreach ($newIconNames as $nic) {
  $svg = fi_icon($nic, 16);
  if (!str_contains($svg, '<svg') || $svg === $fallbackSvg) {
    $allDistinctIcons = false;
  }
}
$assert('Offline icon pack: credit-card, truck, sparkles, layers & download render distinct SVGs (no fallback)',
  $allDistinctIcons
);


// --- 0.9.8.1: Updater 12h Cache, TTL, Dynamic Version Compare & Clear ---
$nowTest = 1767000000;
fi_updater_cache_clear($root);
$cEmpty = fi_updater_cache_read($root, $nowTest);
$wOk = fi_updater_cache_write(['ok' => true, 'latest_version' => '0.9.9.0', 'html_url' => 'https://github.com/amirfarmani/Fastilie/releases/tag/v0.9.9.0'], $root, $nowTest);
$cFresh = fi_updater_cache_read($root, $nowTest + 3600);
$cExpired = fi_updater_cache_read($root, $nowTest + FASTILIE_UPDATER_CACHE_TTL + 1);
$wSame = fi_updater_cache_write(['ok' => true, 'latest_version' => FASTILIE_VERSION], $root, $nowTest);
$cNoUpd = fi_updater_cache_read($root, $nowTest + 60);
$wErr = fi_updater_cache_write(['ok' => false, 'error' => 'network'], $root, $nowTest);
$cErrFresh = fi_updater_cache_read($root, $nowTest + 600);
$cErrStale = fi_updater_cache_read($root, $nowTest + FASTILIE_UPDATER_ERROR_TTL + 1);
fi_updater_cache_clear($root);
$cCleared = fi_updater_cache_read($root, $nowTest);
$assert('Updater 12h cache: fresh hit, 12h expiry, same-version false, 1h error backoff & clean clear',
  $cEmpty['stale'] === true && $cEmpty['has_update'] === false
  && $wOk === true
  && $cFresh['stale'] === false && $cFresh['has_update'] === true && $cFresh['latest_version'] === '0.9.9.0'
  && $cExpired['stale'] === true
  && $wSame === true && $cNoUpd['has_update'] === false && $cNoUpd['stale'] === false
  && $wErr === true && $cErrFresh['stale'] === false && $cErrFresh['has_update'] === false && $cErrStale['stale'] === true
  && $cCleared['stale'] === true && !is_file(fi_updater_cache_path($root))
);


// --- 0.9.8.5: Default Storefront Overhaul & Admin Panel Breadcrumbs ---
require_once $root . '/shop/store-layout.php';
require_once $root . '/admin/layout.php';
$stLayoutSrc = (string)file_get_contents($root . '/shop/store-layout.php');
$stCssSrc = (string)file_get_contents($root . '/assets/storefront.css');
$ssrSrc = (string)file_get_contents($root . '/modules/shop/ssr.php');
$assert('0.9.8.5 Storefront: no undefined $root, real site_name helper, conditional partial header/footer & sticky-footer v3 CSS',
  function_exists('fi_store_site_name')
  && function_exists('fi_store_header_html')
  && function_exists('fi_store_footer_html')
  && str_contains($stLayoutSrc, "fi_route_path('shop', '', FASTILIE_ROOT)")
  && str_contains($stCssSrc, 'min-height:100vh;display:flex;flex-direction:column')
  && str_contains($stCssSrc, '--st-bg:#eef0f4')
  && str_contains($stCssSrc, '.st-footer-grid')
  && !str_contains($ssrSrc, '<header data-fi-partial="header"></header>')
  && !str_contains($ssrSrc, '<footer data-fi-partial="footer"></footer>')
);

$_SERVER['SCRIPT_NAME'] = '/modules/shop/admin.php';
$_GET['tab'] = 'payments';
$shopPayCrumbs = fi_admin_resolve_breadcrumbs('فروشگاه و سفارش‌ها', 'shop', 'shop');
$_SERVER['SCRIPT_NAME'] = '/admin/index.php';
$_GET['tab'] = '';
$dashCrumbs = fi_admin_resolve_breadcrumbs('داشبورد', 'dashboard', 'dashboard');
$assert('0.9.8.5 Admin Breadcrumbs: deep 4-level shop settings trail & clean empty trail on dashboard',
  count($shopPayCrumbs) === 4
  && $shopPayCrumbs[0]['label'] === 'داشبورد'
  && $shopPayCrumbs[1]['label'] === 'فروشگاه'
  && $shopPayCrumbs[2]['label'] === 'تنظیمات فروشگاه'
  && $shopPayCrumbs[3]['label'] === 'درگاه پرداخت و مالیات'
  && count($dashCrumbs) === 0
  && str_contains(fi_admin_render_breadcrumbs($shopPayCrumbs), 'class="fi-bc-bar"')
);


// 0.9.8.6 Behavioral test: admin_accent persistence (happy path + invalid fallback)
if (is_file($root . '/fonts-manager.php')) {
  require_once $root . '/fonts-manager.php';
  $tmpAccDir = sys_get_temp_dir() . '/fi_acc_test_' . bin2hex(random_bytes(4));
  @mkdir($tmpAccDir . '/storage', 0755, true);
  $defAcc = fi_admin_accent_read($tmpAccDir);
  fi_fonts_save(['admin_accent' => 'charcoal'], $tmpAccDir);
  $savedCharcoal = fi_admin_accent_read($tmpAccDir);
  fi_fonts_save(['admin_accent' => 'violet'], $tmpAccDir);
  $mappedLegacyViolet = fi_admin_accent_read($tmpAccDir);
  fi_fonts_save(['admin_accent' => 'hacked_color'], $tmpAccDir);
  $fallbackCoral = fi_admin_accent_read($tmpAccDir);
  $assert('0.9.8.13 admin_accent persistence: defaults to coral, saves charcoal, maps legacy violet->coral, rejects invalid',
    $defAcc === 'coral' && $savedCharcoal === 'charcoal' && $mappedLegacyViolet === 'coral' && $fallbackCoral === 'coral');
  @unlink($tmpAccDir . '/storage/fonts.json');
  @rmdir($tmpAccDir . '/storage');
  @rmdir($tmpAccDir);
}


// 0.9.8.11 UX & Dropdown Regression Tests (negative + positive)
$css11 = (string)file_get_contents($root . '/assets/fi-design.css');
$lay11 = (string)file_get_contents($root . '/admin/layout.php');
$set11 = (string)file_get_contents($root . '/admin/settings.php');
$aud11 = (string)file_get_contents($root . '/admin/audience.php');
$assert('0.9.8.11 Custom dropdown CSS reset: .fi-csel-opt resets button border/bg/width & stacks vertically',
  str_contains($css11, '.fi-csel-menu > div { display: flex; flex-direction: column;')
  && str_contains($css11, 'width: 100%; border: 0; background: transparent;')
  && str_contains($css11, 'appearance: none;')
);
$assert('0.9.8.11 IA & Links: no stale system.php?tab=database/admins/maintenance, no duplicate shop settings or dark toggle in settings.php',
  !str_contains($lay11, 'system.php?tab=database')
  && !str_contains($lay11, 'system.php?tab=admins')
  && !str_contains($lay11, 'system.php?tab=maintenance')
  && !str_contains($set11, 'data-set-theme')
  && !str_contains($set11, 'id="shop-settings"')
  && str_contains($aud11, "header('Location: /modules/forms/admin.php')")
  && is_file($root . '/admin/views/audience-tabs.php')
);


// 0.9.8.13 SSOT, Topbar View-Site & Dashboard Dedup Regression Tests
$seo13 = (string)file_get_contents($root . '/admin/seo.php');
$idx13 = (string)file_get_contents($root . '/admin/index.php');
$mu13 = (string)file_get_contents($root . '/modules/media/media-usage.php');
$apiSite13 = (string)file_get_contents($root . '/api/site.php');
$assert('0.9.8.13 SSOT & UI Polish: topbar view-site icon, single favicon in settings, single maintenance in system, deduped dashboard KPIs',
  !str_contains($lay11, 'fi-sidebar-store')
  && str_contains($lay11, 'id="fiViewSiteBtn"')
  && !str_contains($seo13, 'id="seoFavCard"')
  && str_contains($set11, 'id="fiFavUploadBtn"')
  && !str_contains($set11, 'id="fiMaintToggle"')
  && str_contains($apiSite13, "array_key_exists('maintenance_enabled'")
  && !str_contains($mu13, 'system.php?tab=seo')
  && str_contains($idx13, '$secondaryKpis')
  && !str_contains($css11, '#6d28d9')
  && !str_contains($css11, '#7c3aed')
  && str_contains($css11, '[data-accent="coral"]')
  && str_contains((string)file_get_contents($root . '/assets/logo.svg'), '#FF5A1F')
  && str_contains((string)file_get_contents($root . '/assets/favicon.svg'), '#FF5A1F')
  && is_file($root . '/favicon.ico')
  && !str_contains($lay11, '>ف<')
);


// 0.9.8.13 Theme Media Auto-Indexing & Delete Protection
require_once $root . '/modules/media/media-core.php';
$tmRoot = sys_get_temp_dir() . '/fi_tmedia_' . bin2hex(random_bytes(4));
@mkdir($tmRoot . '/images', 0755, true);
@mkdir($tmRoot . '/assets', 0755, true);
@mkdir($tmRoot . '/storage/modules/media', 0755, true);
$tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
file_put_contents($tmRoot . '/images/hero.png', $tinyPng);
file_put_contents($tmRoot . '/assets/core-ignore.png', $tinyPng);
$sync1 = fi_media_sync_theme_assets($tmRoot);
$idx1 = fi_media_read_index($tmRoot);
$heroItem = $idx1[0] ?? null;
$delRes = $heroItem ? fi_media_delete((string)$heroItem['id'], $tmRoot) : ['ok' => true];
@unlink($tmRoot . '/images/hero.png');
$sync2 = fi_media_sync_theme_assets($tmRoot);
$idx2 = fi_media_read_index($tmRoot);
$tmOk = !empty($sync1['ok'])
  && (int)$sync1['added'] === 1
  && (int)$sync1['total'] === 1
  && is_array($heroItem)
  && ($heroItem['folder'] ?? '') === 'theme'
  && ($heroItem['url'] ?? '') === '/images/hero.png'
  && empty($delRes['ok']) && ($delRes['error'] ?? '') === 'theme_protected'
  && (int)$sync2['removed'] === 1
  && count($idx2) === 0;
$assert('0.9.8.13 Theme Media Auto-Indexing: indexes theme images, ignores core assets, blocks delete & prunes stale', $tmOk);

echo "TEST SUMMARY: {$pass} PASS, {$fail} FAIL\n";
exit($fail > 0 ? 1 : 0);
