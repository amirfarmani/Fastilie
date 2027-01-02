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
$assert('Version 0.9.8.41 sync: core.php, VERSION & release-manifest.json match 0.9.8.41',
  FASTILIE_VERSION === '0.9.8.41'
  && trim((string)file_get_contents($root . '/VERSION')) === '0.9.8.41'
  && ($manJson['version'] ?? '') === '0.9.8.41'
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
  fi_fonts_save(['admin_accent' => 'coral'], $tmpAccDir);
  $savedCoral = fi_admin_accent_read($tmpAccDir);
  fi_fonts_save(['admin_accent' => 'violet'], $tmpAccDir);
  $mappedLegacyViolet = fi_admin_accent_read($tmpAccDir);
  fi_fonts_save(['admin_accent' => 'hacked_color'], $tmpAccDir);
  $fallbackCharcoal = fi_admin_accent_read($tmpAccDir);
  $assert('0.9.8.30 admin_accent persistence: defaults to charcoal, saves coral, maps legacy violet->charcoal, rejects invalid',
    $defAcc === 'charcoal' && $savedCoral === 'coral' && $mappedLegacyViolet === 'charcoal' && $fallbackCharcoal === 'charcoal');
  @unlink($tmpAccDir . '/storage/fonts.json');
  @rmdir($tmpAccDir . '/storage');
  @rmdir($tmpAccDir);
}


// 0.9.8.11 UX & Dropdown Regression Tests (negative + positive)
$css11 = (string)file_get_contents($root . '/assets/fi-design.css');
$lay11 = (string)file_get_contents($root . '/admin/layout.php');
$set11 = (string)file_get_contents($root . '/admin/settings.php');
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


// 0.9.8.20 Phase 1: Dead code removal, hooks.php CSS fix & 3-state Header/Footer SSOT
$hooks20 = (string)file_get_contents($root . '/hooks.php');
$assert('0.9.8.20 Dead code removed & hooks.php disabled-module CSS fixed',
  !is_file($root . '/onboarding-helper.php')
  && !is_file($root . '/admin/onboarding.php')
  && !is_file($root . '/admin/audience.php')
  && !is_file($root . '/admin/views/content-tabs.php')
  && !is_file($root . '/admin/views/audience-tabs.php')
  && !is_file($root . '/admin/views/settings-tabs.php')
  && !str_contains($hooks20, 'fi-tokens.css')
  && !str_contains($hooks20, 'fi-ui.css')
  && str_contains($hooks20, '/assets/fi-design.css')
);

$pTmp = sys_get_temp_dir() . '/fi_p1_partials_' . bin2hex(random_bytes(4));
@mkdir($pTmp . '/storage', 0755, true);
require_once $root . '/shop/store-layout.php';
$saveH = fi_partials_save('header', '<nav>Custom Header</nav>', 'هدر سفارشی', $pTmp);
$hasAfterSave = fi_store_has_partial('header', $pTmp) && fi_partials_slot_mode('header', $pTmp) === 'partial';
$delH = fi_partials_delete('header', $pTmp);
$modeAfterDel = fi_partials_slot_mode('header', $pTmp);
$hdrHtmlAfterDel = fi_store_header_html('shop', 'تست', $pTmp);
$delF = fi_partials_delete('footer', $pTmp);
$ftrHtmlAfterDel = fi_store_footer_html($pTmp);
$assert('0.9.8.20 3-state Header/Footer: deleting header/footer sets mode=none and suppresses fallback',
  !empty($saveH['ok']) && $hasAfterSave
  && !empty($delH['ok']) && $modeAfterDel === 'none' && $hdrHtmlAfterDel === ''
  && !empty($delF['ok']) && $ftrHtmlAfterDel === ''
);

$stgTmp = sys_get_temp_dir() . '/fi_p1_stg_' . bin2hex(random_bytes(4));
@mkdir($stgTmp, 0755, true);
file_put_contents($stgTmp . '/index.html', '<html><body><header>Static</header><header data-fi-partial="header"></header><main>Hi</main><footer>A</footer><footer>B</footer></body></html>');
$rep20 = fi_site_validate_theme_contract($stgTmp, ['index.html'], ['index.html'], $pTmp);
$hfCheck = null;
foreach ($rep20['checks'] as $c20) {
  if (($c20['id'] ?? '') === 'header_footer_conflict') $hfCheck = $c20;
}
$assert('0.9.8.20 Staging contract detects duplicate header/footer before publish',
  is_array($hfCheck) && ($hfCheck['status'] ?? '') === 'warn' && count((array)($hfCheck['items'] ?? [])) === 2
);
@unlink($stgTmp . '/index.html'); @rmdir($stgTmp);
@unlink($pTmp . '/storage/partials.json'); @rmdir($pTmp . '/storage'); @rmdir($pTmp);


// 0.9.8.21 Phase 2: RBAC SEO preset + custom permission matrix, Dual-mode Dashboard & 4-step Theme Hub
$rbacTmp = sys_get_temp_dir() . '/fi_p2_rbac_' . bin2hex(random_bytes(4));
@mkdir($rbacTmp . '/storage', 0755, true);
$seoCreate = fi_rbac_create_admin([
  'username' => 'seo_ali',
  'name' => 'علی سئو',
  'role' => 'seo',
  'password' => 'Strong@1234',
  'perms' => ['seo', 'blog', 'shop', '*', 'settings', 'system'],
], $rbacTmp);
$seoPerms = fi_rbac_get_admin_perms('seo_ali', 'seo', $rbacTmp);
$assert('0.9.8.21 RBAC SEO preset & granular matrix: saves custom perms and blocks privilege escalation (*, settings, system)',
  !empty($seoCreate['ok'])
  && fi_rbac_role_has_perm('seo', 'seo')
  && in_array('seo', $seoPerms, true)
  && in_array('shop', $seoPerms, true)
  && !in_array('*', $seoPerms, true)
  && !in_array('settings', $seoPerms, true)
  && !in_array('system', $seoPerms, true)
);
@unlink($rbacTmp . '/storage/admins.json');
@unlink($rbacTmp . '/storage/admin-perms.json');
@unlink($rbacTmp . '/storage/audit-log.json');
@rmdir($rbacTmp . '/storage');
@rmdir($rbacTmp);

$scSrc21 = (string)file_get_contents($root . '/admin/views/setup-checklist.php');
$tiSrc21 = (string)file_get_contents($root . '/admin/views/theme-integration.php');
$sysSrc21 = (string)file_get_contents($root . '/admin/system.php');
$assert('0.9.8.21 Launch Hub, 4-step Theme Hub & RBAC Matrix UI wired cleanly',
  str_contains($scSrc21, 'fi_dashboard_render_launch_hub')
  && str_contains($scSrc21, 'launch_mode=dismiss')
  && str_contains($tiSrc21, 'گام ۱ — آماده کردن ظاهر')
  && str_contains($tiSrc21, 'گام ۲ — فیچر خارج از هسته؟')
  && str_contains($tiSrc21, 'id="wp-theme-guide"')
  && str_contains($sysSrc21, 'id="rbacPermMatrix"')
  && str_contains($sysSrc21, 'value="seo"')
);


// 0.9.8.22 Phase 3: AI Sync auto-scans HTML keys & bakes static HTML + Starter Theme empty/loading states
$aiTmp = sys_get_temp_dir() . '/fi_p3_aisync_' . bin2hex(random_bytes(4));
@mkdir($aiTmp . '/storage', 0755, true);
file_put_contents($aiTmp . '/promo.html', '<!doctype html><html lang="fa" dir="rtl"><head><title>قدیمی</title></head><body><main><h1 data-fi-key="promo-title">تیتر اولیه</h1></main></body></html>');
$built22Wrap = fi_ai_sync_build_pack(['include_pages' => true, 'include_blog' => false], $aiTmp);
$built22 = is_array($built22Wrap['pack'] ?? null) ? $built22Wrap['pack'] : [];
$hasScannedKey = isset($built22['pages']['promo.html']['content']['promo-title'])
  && $built22['pages']['promo.html']['content']['promo-title'] === 'تیتر اولیه';
$built22['pages']['promo.html']['content']['promo-title'] = 'تیتر جدید از جیسون';
$applied22 = fi_ai_sync_apply_pack($built22, [], [], $aiTmp);
$bakedHtml22 = (string)@file_get_contents($aiTmp . '/promo.html');
$assert('0.9.8.22 AI Sync auto-scans fresh HTML & bakes JSON updates directly into static HTML',
  $hasScannedKey
  && !empty($applied22['ok'])
  && str_contains($bakedHtml22, 'تیتر جدید از جیسون')
);

require_once $root . '/starter-theme.php';
$stCss22 = fi_starter_css();
$sjSrc22 = (string)file_get_contents($root . '/assets/shop.js');
$assert('0.9.8.22 Starter Theme has clean empty-state, loading-state & mobile overflow guard',
  str_contains($stCss22, '.fi-st-empty')
  && str_contains($stCss22, '.fi-st-loading')
  && str_contains($stCss22, 'overflow-x:hidden')
  && str_contains($sjSrc22, 'fi-st-empty')
);


// 0.9.8.24 Bugfixes: Topbar avatar $siteCfg + sprite, Updater is_ahead + single nav, Edit Admin matrix
$lay23 = (string)file_get_contents($root . '/admin/layout.php');
$upd23 = (string)file_get_contents($root . '/admin/updater.php');
$sys23 = (string)file_get_contents($root . '/admin/system.php');
$css23 = (string)file_get_contents($root . '/assets/fi-design.css');
$assert('0.9.8.24 Topbar avatar reads $siteCfg, renders animated sprite & has idle+hover CSS',
  str_contains($lay23, "\$siteCfg = function_exists('fi_config')")
  && str_contains($lay23, 'fi-profile-avatar-sprite')
  && str_contains($css23, 'fi-avatar-topbar-idle')
);
$assert('0.9.8.24 Updater has single nav bar, handles is_ahead cleanly & Edit Admin has RBAC matrix',
  substr_count($upd23, "fi_settings_hub_nav('updater', false)") === 1
  && str_contains($upd23, "j.is_ahead")
  && str_contains($sys23, 'id="editRbacPermMatrix"')
  && str_contains($sys23, 'id="editAdmRoleSelect"')
);


// 0.9.8.24 AI Sync Hardening (6 Bugfixes + Single-Upload Job Staging + Chunked Apply + Auto-Retry)
$core24 = (string)file_get_contents($root . '/core.php');
$assert('0.9.8.24 core.php defines mb_check_encoding polyfill & version 0.9.8.24',
  str_contains($core24, "if (!function_exists('mb_check_encoding'))")
  && FASTILIE_VERSION === '0.9.8.41'
);

$aiSrc24 = (string)file_get_contents($root . '/ai-sync-manager.php');
$assert('0.9.8.24 AI Sync removes hardcoded 500-limit & streams ZIP with actual byte counting',
  !str_contains($aiSrc24, "fi_shop_products_list(['limit' => 500]")
  && str_contains($aiSrc24, 'function fi_ai_sync_load_all_shop_products(')
  && str_contains($aiSrc24, 'function fi_ai_sync_stream_zip_entry(')
  && str_contains($aiSrc24, 'fi_shop_product_update_content')
);

// End-to-end test: single-upload job staging + chunked apply + idempotency + campaign full fields
$jobTmp = sys_get_temp_dir() . '/fi_aisync24_' . bin2hex(random_bytes(4));
@mkdir($jobTmp . '/storage', 0755, true);
file_put_contents($jobTmp . '/index.html', '<!doctype html><html lang="fa" dir="rtl"><head><title>قدیمی</title></head><body><h1 data-fi-key="hero-h1">سلام قدیم</h1></body></html>');
fi_ai_sync_build_pack(['include_pages' => true, 'include_blog' => false], $jobTmp);
$pack24 = [
  'schema_version' => '1.2',
  'pages' => [
    'index.html' => [
      'content' => ['hero-h1' => 'سلام جدید چانک‌شده'],
      'seo' => ['title' => 'عنوان سئو جدید', 'description' => 'توضیح متای جدید'],
    ],
  ],
  'campaigns' => [
    [
      'id' => 'cmp_test24',
      'kind' => 'announcement',
      'title' => 'تخفیف ویژه ۲۴',
      'subtitle' => 'زیرعنوان',
      'placement' => 'announcement-bar',
      'bg_color' => '#112233',
      'text_color' => '#ffffff',
      'enabled' => true,
    ],
  ],
];
$stage24 = fi_ai_sync_create_stage_dir($jobTmp);
$parsed24 = fi_ai_sync_parse_upload((string)json_encode($pack24, JSON_UNESCAPED_UNICODE), 'pack.json', true, $stage24['job_dir'] ?? null);
$an24 = !empty($parsed24['ok']) ? fi_ai_sync_analyze_pack($parsed24['pack'], $parsed24['images'], [], $jobTmp) : ['ok' => false];
$staged24 = (!empty($stage24['ok']) && !empty($an24['ok']))
  ? fi_ai_sync_stage_job($stage24['job_id'], $stage24['job_dir'], $parsed24, $an24, [], $jobTmp)
  : ['ok' => false];
$chunk1 = !empty($staged24['ok']) ? fi_ai_sync_apply_job_chunk($staged24['job_id'], ['idempotency_key' => 'k24', 'chunk_size' => 5], $jobTmp) : ['ok' => false];
$chunkRepeat = !empty($staged24['ok']) ? fi_ai_sync_apply_job_chunk($staged24['job_id'], ['idempotency_key' => 'k24', 'chunk_size' => 5], $jobTmp) : ['ok' => false];
$baked24 = (string)@file_get_contents($jobTmp . '/index.html');
$camps24 = fi_ai_sync_load_campaigns_lib($jobTmp) ? fi_campaigns_read_all($jobTmp) : [];
$camp24Ok = false;
foreach ($camps24 as $c24) {
  if (($c24['title'] ?? '') === 'تخفیف ویژه ۲۴' && ($c24['kind'] ?? '') === 'announcement' && ($c24['bg_color'] ?? '') === '#112233') {
    $camp24Ok = true;
  }
}
$assert('0.9.8.24 Staged job chunked apply, idempotency & full campaign fields work end-to-end',
  !empty($staged24['ok'])
  && !empty($chunk1['ok']) && !empty($chunk1['done'])
  && !empty($chunkRepeat['ok']) && !empty($chunkRepeat['done'])
  && ($chunk1['snapshot_id'] ?? '') === ($chunkRepeat['snapshot_id'] ?? '')
  && str_contains($baked24, 'سلام جدید چانک‌شده')
  && $camp24Ok
);

// Test shop attributes normalizer preserves filterable flag & accepts both map and structured forms
$normAttrs24 = fi_ai_sync_normalize_shop_attributes(
  ['رنگ' => 'آبی', 'جنس' => 'کتان'],
  [['name' => 'رنگ', 'value' => 'قرمز', 'filterable' => false]]
);
$assert('0.9.8.24 Shop attribute normalizer handles key=>val & preserves existing filterable flags',
  count($normAttrs24) === 2
  && $normAttrs24[0]['name'] === 'رنگ' && $normAttrs24[0]['value'] === 'آبی' && $normAttrs24[0]['filterable'] === false
  && $normAttrs24[1]['name'] === 'جنس' && $normAttrs24[1]['filterable'] === true
);

// Test UI & JS wiring for single-upload apply_chunk + progress bar + auto-retry
$js24 = (string)file_get_contents($root . '/assets/ai-sync.js');
$adm24 = (string)file_get_contents($root . '/admin/ai-sync.php');
$api24 = (string)file_get_contents($root . '/api/ai-sync.php');
$assert('0.9.8.24 Frontend & API wire apply_chunk, job_id, Persian progress bar & auto-retry',
  str_contains($api24, "\$action === 'apply_chunk'")
  && str_contains($adm24, 'id="aiSyncProgressWrap"')
  && str_contains($js24, 'postChunkWithRetry')
  && str_contains($js24, "action: 'apply_chunk'")
  && str_contains($js24, 'lastAnalyzedJobId')
);


// 0.9.8.25 Collections SEO tokens, stale static cleanup, seed import, blog Jalali/category, AI Sync collections, CHANGELOG
require_once $root . '/modules/collections/collections-core.php';
$colTmp = sys_get_temp_dir() . '/fi_col25_' . bin2hex(random_bytes(4));
@mkdir($colTmp . '/storage', 0755, true);
@mkdir($colTmp . '/data', 0755, true);
@mkdir($colTmp . '/templates/collections', 0755, true);

// 1 & 2. Schema + custom single template with {{item.seo_title}} / {{item.seo_desc}} + stale cleanup on draft
fi_collections_schema_save([
  'slug' => 'projects',
  'name' => 'پروژه‌ها',
  'singular' => 'پروژه',
  'has_detail_page' => true,
  'fields' => [
    ['key' => 'summary', 'label' => 'خلاصه', 'type' => 'text'],
  ],
], $colTmp);
file_put_contents($colTmp . '/templates/collections/projects-single.html', '<title>{{item.seo_title}}</title><meta name="description" content="{{item.seo_desc}}"><h1>{{item.title}}</h1>');
$sv1 = fi_collections_item_save('projects', [
  'title' => 'پروژه آلفا',
  'slug' => 'alpha',
  'status' => 'published',
  'seo_title' => 'سئو اختصاصی آلفا',
  'seo_desc' => 'توضیح سئو آلفا',
  'fields' => ['summary' => 'خلاصه آلفا'],
], $colTmp);
fi_collections_rebuild_static('projects', $colTmp);
$alphaHtml = (string)@file_get_contents($colTmp . '/projects/alpha/index.html');
$seoTokensOk = str_contains($alphaHtml, '<title>سئو اختصاصی آلفا</title>')
  && str_contains($alphaHtml, 'content="توضیح سئو آلفا"');

// Turn alpha to draft & rebuild -> stale /projects/alpha/index.html must be cleaned
$sv1Item = $sv1['item'] ?? [];
$sv1Item['status'] = 'draft';
fi_collections_item_save('projects', $sv1Item, $colTmp);
$rbClean = fi_collections_rebuild_static('projects', $colTmp);
$staleCleanedOk = !is_file($colTmp . '/projects/alpha/index.html') && !is_dir($colTmp . '/projects/alpha');
$assert('0.9.8.25 Collections renders {{item.seo_title}}/{{item.seo_desc}} & cleans stale static HTML on draft/delete',
  $seoTokensOk && $staleCleanedOk
);

// 3. Import data/*-seed.json
file_put_contents($colTmp . '/data/projects-seed.json', json_encode([
  'collection' => 'projects',
  'items' => [
    ['title' => 'پروژه بتا', 'slug' => 'beta', 'status' => 'published', 'fields' => ['summary' => 'از سید']],
  ],
], JSON_UNESCAPED_UNICODE));
$seedRes = fi_collections_import_seed($colTmp);
$seedResDup = fi_collections_import_seed($colTmp);
$assert('0.9.8.25 Collections import_seed loads data/*-seed.json idempotently & builds static page',
  !empty($seedRes['ok']) && (int)($seedRes['imported'] ?? 0) === 1
  && !empty($seedResDup['ok']) && (int)($seedResDup['imported'] ?? 0) === 0 && (int)($seedResDup['skipped'] ?? 0) === 1
  && is_file($colTmp . '/projects/beta/index.html')
);

// 4. Blog card post-category slot + Jalali date
$blogLib25 = (string)file_get_contents($root . '/modules/blog/lib.php');
$assert('0.9.8.25 Blog cards render post-category slot & Jalali date via fi_jalali_date()',
  str_contains($blogLib25, "\$sn === 'post-category'")
  && str_contains($blogLib25, 'fi_blog_format_jalali_date(')
);

// 5. AI Sync collections scope end-to-end (export -> modify -> staged chunked apply)
$colPackWrap = fi_ai_sync_build_pack(['include_pages' => false, 'include_blog' => false, 'include_collections' => true], $colTmp);
$colPack = is_array($colPackWrap['pack'] ?? null) ? $colPackWrap['pack'] : [];
$exportedBeta = isset($colPack['collections']['projects']['items']) && count($colPack['collections']['projects']['items']) >= 1;
foreach ($colPack['collections']['projects']['items'] as &$pi25) {
  if (($pi25['slug'] ?? '') === 'beta') {
    $pi25['title'] = 'پروژه بتا آپدیت‌شده با AI';
    $pi25['seo_title'] = 'سئو بتا از AI';
  }
}
unset($pi25);
$colStage = fi_ai_sync_create_stage_dir($colTmp);
$colParsed = fi_ai_sync_parse_upload((string)json_encode($colPack, JSON_UNESCAPED_UNICODE), 'pack.json', true, $colStage['job_dir'] ?? null);
$colAn = !empty($colParsed['ok']) ? fi_ai_sync_analyze_pack($colParsed['pack'], [], [], $colTmp) : ['ok' => false];
$colStaged = (!empty($colStage['ok']) && !empty($colAn['ok'])) ? fi_ai_sync_stage_job($colStage['job_id'], $colStage['job_dir'], $colParsed, $colAn, [], $colTmp) : ['ok' => false];
$colChunk = !empty($colStaged['ok']) ? fi_ai_sync_apply_job_chunk($colStaged['job_id'], ['chunk_size' => 10], $colTmp) : ['ok' => false];
$betaHtmlAfter = (string)@file_get_contents($colTmp . '/projects/beta/index.html');
$assert('0.9.8.25 AI Sync exports, analyzes & chunk-applies collections items + rebuilds static HTML',
  $exportedBeta
  && !empty($colChunk['ok']) && !empty($colChunk['done'])
  && str_contains($betaHtmlAfter, 'پروژه بتا آپدیت‌شده با AI')
  && str_contains($betaHtmlAfter, 'سئو بتا از AI')
);

// 6. CHANGELOG.md synced with 0.9.8.24 and 0.9.8.25
$cl25 = (string)file_get_contents($root . '/CHANGELOG.md');
$assert('0.9.8.25 CHANGELOG.md synced with 0.9.8.24 & 0.9.8.25',
  str_contains($cl25, '## [0.9.8.25]') && str_contains($cl25, '## [0.9.8.24]')
);


// 0.9.8.26 Unified Blog Jalali date & post-category (latest cards + single post.html)
$blTmp = sys_get_temp_dir() . '/fi_bl26_' . bin2hex(random_bytes(4));
@mkdir($blTmp . '/storage', 0755, true);
file_put_contents($blTmp . '/post.html', '<!doctype html><html lang="fa" dir="rtl"><body><span data-fi-slot="post-category">دسته</span><time data-fi-slot="post-date">2020-01-01</time><h1 data-fi-slot="post-title">عنوان</h1><div data-fi-slot="post-body"></div></body></html>');
file_put_contents($blTmp . '/index.html', '<!doctype html><html lang="fa" dir="rtl"><body><div data-fi-blog="latest" data-fi-limit="2"><article data-fi-template="post-card"><span data-fi-slot="post-category">نمونه</span><time data-fi-slot="post-date">2020-01-01</time><a data-fi-slot="post-link"><h3 data-fi-slot="post-title">تایتل</h3></a></article></div></body></html>');
fi_blog_data_write([
  'title' => 'وبلاگ تست',
  'description' => 'توضیح',
  'posts' => [
    ['id' => 'p1', 'slug' => 'with-cat', 'title' => 'مقاله اول', 'category' => 'آموزش سئو', 'published_at' => '2026-03-21', 'status' => 'published', 'body' => '<p>متن اول</p>'],
    ['id' => 'p2', 'slug' => 'no-cat', 'title' => 'مقاله دوم', 'category' => '', 'published_at' => '2026-03-22', 'status' => 'published', 'body' => '<p>متن دوم</p>'],
  ],
], $blTmp);
fi_blog_rebuild_static($blTmp, true);
$homeHtml26 = (string)@file_get_contents($blTmp . '/index.html');
$singleWithCat26 = (string)@file_get_contents($blTmp . '/blog/with-cat/index.html');
$singleNoCat26 = (string)@file_get_contents($blTmp . '/blog/no-cat/index.html');
$jalaliCheck26 = fi_blog_format_jalali_date(['published_at' => '2026-03-21']) === '1405/01/01';
$domCheck26 = !class_exists('DOMDocument') || (
  str_contains($homeHtml26, 'آموزش سئو')
  && str_contains($homeHtml26, '1405/01/')
  && !str_contains($homeHtml26, '2026-03-21')
  && str_contains($singleWithCat26, 'آموزش سئو')
  && str_contains($singleWithCat26, '1405/01/')
  && !str_contains($singleNoCat26, 'data-fi-slot="post-category"')
);
$assert('0.9.8.26 Blog latest cards & single post.html render post-category, hide empty badge & format Jalali date',
  $jalaliCheck26
  && $domCheck26
  && str_contains($blogLib25, "'post-category' => \$postCat,")
  && substr_count($blogLib25, "elseif (\$sn === 'post-category')") >= 2
  && substr_count($blogLib25, "fi_blog_format_jalali_date(\$post)") >= 3
);


// 0.9.8.27 Shop Bulk CSV Price/Stock Update + data-fi-shop="latest" Custom Theme Slot
require_once $root . '/modules/shop/orders-core.php';
$assert('0.9.8.27 Shop CSV int parser normalizes Persian/Arabic digits & thousand separators',
  fi_shop_csv_parse_int('۱,۲۵۰,۰۰۰ تومان') === 1250000
  && fi_shop_csv_parse_int('٤٥٠،٠٠٠') === 450000
  && fi_shop_csv_parse_int('') === null
  && fi_shop_csv_parse_int('-') === null
);
$csvRows27 = fi_shop_csv_parse_rows("\xEF\xBB\xBFsku;price;stock\nSKU-1;150000;12\n");
$assert('0.9.8.27 Shop CSV row parser handles UTF-8 BOM & semicolon-delimited Excel files',
  count($csvRows27) === 2 && ($csvRows27[0][0] ?? '') === 'sku' && ($csvRows27[1][1] ?? '') === '150000'
);

$shopApi27 = (string)file_get_contents($root . '/modules/shop/api.php');
$shopView27 = (string)file_get_contents($root . '/modules/shop/views/products.php');
$shopSsr27 = (string)file_get_contents($root . '/modules/shop/ssr.php');
$ti27 = (string)file_get_contents($root . '/admin/views/theme-integration.php');
$assert('0.9.8.27 Shop API, Products CSV modal, SSR latest slot baker & Theme Hub docs wired cleanly',
  str_contains($shopApi27, "\$action === 'products_export_csv'")
  && str_contains($shopApi27, "\$action === 'products_csv_preview'")
  && str_contains($shopView27, 'id="priceCsvModal"')
  && str_contains($shopSsr27, 'function fi_shop_bake_latest_html(')
  && str_contains($shopSsr27, 'function fi_shop_bake_site_latest_slots(')
  && str_contains($ti27, 'data-fi-shop="latest"')
);


// 0.9.8.28 Designer Edition Unified Admin Panel Pass
$css28 = (string)file_get_contents($root . '/assets/fi-design.css');
$assert('0.9.8.28 fi-design.css defines unified legacy cards, hairline prompt-tabs & skeleton classes',
  str_contains($css28, 'Designer Edition Unified Admin Panel Pass (v0.9.8.28)')
  && str_contains($css28, '.fi-skeleton-shimmer') === false
  && str_contains($css28, '@keyframes fi-skeleton-shimmer')
  && str_contains($css28, '.fi-skeleton-row')
  && str_contains($css28, '.fi-modal-backdrop--csv')
  && str_contains($css28, '.fi-launch-card')
);

$legacyPages28 = [
  'admin/health.php',
  'admin/seo.php',
  'admin/system.php',
  'admin/updater.php',
  'admin/site.php',
  'modules/wp-migrator/admin.php',
];
$allFiCard28 = true;
foreach ($legacyPages28 as $lp) {
  if (!str_contains((string)file_get_contents($root . '/' . $lp), 'fi-card')) {
    $allFiCard28 = false;
  }
}
$assert('0.9.8.28 All 6 previously legacy admin pages use unified .fi-card containers', $allFiCard28);

$setupChecklist28 = (string)file_get_contents($root . '/admin/views/setup-checklist.php');
$themeInt28 = (string)file_get_contents($root . '/admin/views/theme-integration.php');
$settings28 = (string)file_get_contents($root . '/admin/settings.php');
$forms28 = (string)file_get_contents($root . '/modules/forms/admin.php');
$wpm28 = (string)file_get_contents($root . '/modules/wp-migrator/admin.php');
$assert('0.9.8.28 Launch hub removes nested fi-card, views drop inline styles & subtitles added',
  substr_count($setupChecklist28, 'fi-launch-card') >= 3
  && !str_contains($setupChecklist28, 'style="padding:18px')
  && !str_contains($themeInt28, 'style="padding:14px')
  && !str_contains($wpm28, 'style="margin-top:20px"')
  && str_contains($settings28, "'subtitle' =>")
  && str_contains($forms28, "'subtitle' =>")
);


// 0.9.8.29 Admin Toast, Password Recovery, Live Skeletons, 403/500 Error Pages & Figma Storefront Polish
$aux29 = (string)file_get_contents($root . '/assets/admin-ux.js');
$admIdx29 = (string)file_get_contents($root . '/admin/index.php');
$medJs29 = (string)file_get_contents($root . '/assets/media-admin.js');
$hta29 = (string)file_get_contents($root . '/.htaccess');
$sfc29 = (string)file_get_contents($root . '/assets/storefront.css');
$co29 = (string)file_get_contents($root . '/shop/checkout.php');
$assert('0.9.8.29 Admin Toast, Password Recovery & Live Skeletons wired cleanly',
  str_contains($aux29, 'window.fiToast')
  && str_contains($admIdx29, 'value="forgot_request"')
  && str_contains($admIdx29, 'value="forgot_reset"')
  && str_contains($medJs29, 'fi-skeleton-card')
);
$assert('0.9.8.29 Error pages 403/500 exist, registered in .htaccess & Storefront Figma mobile paybar wired',
  is_file($root . '/403.php')
  && is_file($root . '/500.php')
  && str_contains($hta29, 'ErrorDocument 403 /403.php')
  && str_contains($hta29, 'ErrorDocument 500 /500.php')
  && str_contains($sfc29, '.st-mobile-paybar')
  && str_contains($co29, 'id="coMobilePaybar"')
);


// 0.9.8.30 Live QA Fixes: Media container skeleton, SEO dynamic host/buttons/labels, Charcoal default, Header nav & Avatar profile link
$medJs30 = (string)file_get_contents($root . '/assets/media-admin.js');
$seo30 = (string)file_get_contents($root . '/admin/seo.php');
$lay30 = (string)file_get_contents($root . '/admin/layout.php');
$sl30 = (string)file_get_contents($root . '/shop/store-layout.php');
$set30 = (string)file_get_contents($root . '/admin/settings.php');
$assert('0.9.8.30 Media skeleton uses container (no undefined grid), SEO has dynamic host, inline label span & fi-btn',
  !str_contains($medJs30, 'if (grid &&')
  && str_contains($medJs30, 'if (container &&')
  && str_contains($seo30, '$liveOrigin')
  && str_contains($seo30, '<label><span>پیشوند آدرس وبلاگ')
  && !str_contains($seo30, 'class="s-btn"')
);
$assert('0.9.8.30 Topbar has direct Profile link, Settings uses زغالی/مرجانی & Storefront header unifies center nav',
  str_contains($lay30, 'تنظیمات پروفایل و آواتار')
  && !str_contains($set30, 'مرجانی برند (پیش‌فرض)')
  && str_contains($sl30, 'منوی کاربری فروشگاه')
);


// 0.9.8.31 Figma Designer Edition Storefront, Status Pages & Admin v3 UX
$sysSrc31 = (string)file_get_contents($root . '/admin/system.php');
$maintSrc31 = (string)file_get_contents($root . '/maintenance.php');
$cbSrc31 = (string)file_get_contents($root . '/modules/shop/callback.php');
$prodView31 = (string)file_get_contents($root . '/modules/shop/views/products.php');
$uxJs31 = (string)file_get_contents($root . '/assets/admin-ux.js');
$starter31 = (string)file_get_contents($root . '/starter-theme.php');
$assert('0.9.8.31 System tabs unified, Maintenance has logo/badge/eta & Callback uses store header/footer',
  strpos($sysSrc31, 'data-fi-tabs="system"') === false
  && strpos($sysSrc31, 'name="eta"') !== false
  && strpos($maintSrc31, 'بروزرسانی و نگهداری') !== false
  && strpos($maintSrc31, 'زمان تقریبی بازگشت') !== false
  && strpos($cbSrc31, 'fi_store_head') !== false
  && strpos($cbSrc31, 'fi_store_foot') !== false
);
$assert('0.9.8.31 Admin v3 validation/skeleton/confirm-modal/toasts & Starter contact/terms wired',
  strpos($prodView31, 'prodErrBadge') !== false
  && strpos($prodView31, 'prodSkelOverlay') !== false
  && strpos($uxJs31, 'fi-confirm-v3') !== false
  && strpos($uxJs31, 'TOAST_ICONS') !== false
  && strpos($starter31, 'ارسال پیام مستقیم') !== false
  && strpos($starter31, 'fi-terms-toc') !== false
);


// 0.9.8.32 Blog WYSIWYG+Markdown, Audit Fixes, 3-Mode Blog URL & WP Migrator Fix
$blogLibSrc32 = (string)file_get_contents($root . '/modules/blog/lib.php');
$blogAdmSrc32 = (string)file_get_contents($root . '/modules/blog/admin.php');
$wpmImpSrc32 = (string)file_get_contents($root . '/modules/wp-migrator/importer-content.php');
$wpmEngSrc32 = (string)file_get_contents($root . '/modules/wp-migrator/engine.php');
$wpmApiSrc32 = (string)file_get_contents($root . '/modules/wp-migrator/api.php');
$wpmV2Src32 = (string)file_get_contents($root . '/assets/wp-migrator-v2.js');
$iconsSrc32 = (string)file_get_contents($root . '/icons.php');

$assert('0.9.8.32 Icons has user icon, Blog has 3-mode permalink & WYSIWYG/Markdown editor',
  str_contains($iconsSrc32, "'user' =>")
  && str_contains($blogLibSrc32, 'function fi_blog_post_path(')
  && str_contains($blogAdmSrc32, 'name="permalink_mode"')
  && str_contains($blogAdmSrc32, 'data-fi-richtext')
);

$assert('0.9.8.32 WP Migrator uses fi_blog_data_write, fixes review id & exposes apply_blog_url_structure',
  str_contains($wpmImpSrc32, 'fi_blog_data_write($data, $root)')
  && str_contains($wpmImpSrc32, "\$res['id'] ?? (\$res['review']['id'] ?? 0)")
  && str_contains($wpmEngSrc32, 'function fi_wpm_apply_blog_url_structure(')
  && str_contains($wpmApiSrc32, "action === 'apply_blog_url_structure'")
  && str_contains($wpmV2Src32, 'renderBlogUrlChoiceCard')
);


// --- 0.9.8.39 WP Migrator UX Enhancements (Pre-migration Backup, Dry-Run Samples, ETA, Delta History) ---
require_once FASTILIE_ROOT . '/modules/wp-migrator/engine.php';
$wpmTmpRoot = sys_get_temp_dir() . '/fi_wpm_37_' . bin2hex(random_bytes(4));
@mkdir($wpmTmpRoot . '/storage/wp-migrator/jobs', 0750, true);
@mkdir($wpmTmpRoot . '/config', 0750, true);
copy(FASTILIE_ROOT . '/config/site.default.json', $wpmTmpRoot . '/config/site.default.json');

$bRes = fi_wpm_create_pre_migration_backup($wpmTmpRoot);
$assert('0.9.8.39 Pre-migration auto-backup creates real backup or snapshot', !empty($bRes['ok']) && !empty($bRes['backup_id']));

$j37 = fi_wpm_job_create([
  'source_type' => 'zip',
  'site_url' => 'https://example-wp.test',
  'site_hash' => fi_wpm_site_hash('https://example-wp.test'),
  'manifest' => [
    'schema_version' => '1.0',
    'site_url' => 'https://example-wp.test',
    'counts' => ['posts' => 2],
  ],
], $wpmTmpRoot);
$ext37 = fi_wpm_job_dir($j37['job_id'], $wpmTmpRoot) . '/extracted/data';
@mkdir($ext37, 0750, true);
file_put_contents($ext37 . '/posts.json', json_encode([
  'items' => [
    ['id' => '10', 'title' => 'مقاله اول تست', 'slug' => 'first-post'],
    ['id' => '11', 'title' => 'مقاله دوم تست', 'slug' => 'second-post'],
  ],
], JSON_UNESCAPED_UNICODE));
$j37['extract_dir'] = dirname($ext37);
fi_wpm_job_write($j37['job_id'], $j37, $wpmTmpRoot);
$dry37 = fi_wpm_dry_run($j37['job_id'], ['posts'], 'skip', 'draft', $wpmTmpRoot);
$postRow37 = $dry37['rows'][0] ?? [];
$assert('0.9.8.39 Dry-run returns real expandable sample items per entity',
  !empty($dry37['ok']) && !empty($postRow37['samples']) && count($postRow37['samples']) === 2 && ($postRow37['samples'][0]['title'] ?? '') === 'مقاله اول تست'
);

fi_wpm_delta_history_upsert([
  'job_id' => 'delta_test_01',
  'site_url' => 'https://example-wp.test',
  'started_at' => '2027-01-01T10:00:00Z',
  'scope' => 'محصولات و سفارش‌ها',
  'synced_count' => 14,
  'status' => 'completed',
], $wpmTmpRoot);
$dh37 = fi_wpm_delta_history_read($wpmTmpRoot, 10);
$assert('0.9.8.39 Delta sync history persists and reads cleanly', count($dh37) === 1 && (int)$dh37[0]['synced_count'] === 14 && $dh37[0]['status'] === 'completed');

// Clean up temp test dir
$it37 = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($wpmTmpRoot, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it37 as $f37) { $f37->isDir() ? @rmdir($f37->getPathname()) : @unlink($f37->getPathname()); }
@rmdir($wpmTmpRoot);


// --- 0.9.8.39 Core Updater 3-State Progress Modal & Rollback Payload ---
$updAdm38 = file_get_contents(FASTILIE_ROOT . '/admin/updater.php');
$updCore38 = file_get_contents(FASTILIE_ROOT . '/updater.php');
$fiCss38 = file_get_contents(FASTILIE_ROOT . '/assets/fi-design.css');
$assert('0.9.8.39 Updater 3-state progress modal, error log toggle & rollback metadata wired cleanly',
  str_contains($updAdm38, 'fi-upd-modal--v3')
  && str_contains($updAdm38, 'id="updModalPill"')
  && str_contains($updAdm38, 'id="updModalMeta"')
  && str_contains($updAdm38, 'id="updModalLogBtn"')
  && str_contains($updCore38, "'backup_file' => (string)(\$bkp['file'] ?? '')")
  && str_contains($fiCss38, '.fi-upd-modal--v3')
);


// --- 0.9.8.39 Blog-Only Media Import & Rewrite Fixes ---
$lazyHtml39 = fi_wpm_sanitize_html('<p><img src="data:image/svg+xml;base64,PHN2Zz4=" data-lazy-src="https://old-wp.test/wp-content/uploads/2025/01/hero-1024x683.jpg" srcset="https://old-wp.test/wp-content/uploads/2025/01/hero-300x200.jpg 300w, https://old-wp.test/wp-content/uploads/2025/01/hero-1024x683.jpg 1024w" alt="test"></p>');
$rewHtml39 = fi_wpm_rewrite_media_urls($lazyHtml39, [
  'https://old-wp.test/wp-content/uploads/2025/01/hero.jpg' => '/uploads/wp-import/2027/01/wp_hero.jpg',
]);
$assert('0.9.8.39 Blog media sanitizer & rewriter promotes data-lazy-src, rewrites -WxH thumbnails & strips stale srcset',
  str_contains($rewHtml39, 'src="/uploads/wp-import/2027/01/wp_hero.jpg"')
  && !str_contains($rewHtml39, 'srcset=')
  && !str_contains($rewHtml39, 'old-wp.test')
);

$zipTmp39 = sys_get_temp_dir() . '/fi_wpm_39_' . bin2hex(random_bytes(4));
@mkdir($zipTmp39 . '/data', 0750, true);
file_put_contents($zipTmp39 . '/data/posts.json', json_encode([
  'items' => [[
    'id' => '55',
    'title' => 'پست تست تصویر',
    'featured_media_id' => '701',
    'rendered_html' => '<p><img data-lazy-src="https://old-wp.test/wp-content/uploads/2025/01/inline-768x512.webp"></p>',
  ]],
], JSON_UNESCAPED_UNICODE));
$refs39 = fi_wpm_collect_referenced_media(['extract_dir' => $zipTmp39], ['posts']);
$assert('0.9.8.39 ZIP media_scope=used scans rendered_html & data-lazy-src in blog posts',
  !empty($refs39['ids']['701']) && !empty($refs39['basenames']['inline.webp'])
);
@unlink($zipTmp39 . '/data/posts.json'); @rmdir($zipTmp39 . '/data'); @rmdir($zipTmp39);


// --- 0.9.8.40 WP Migrator Resume/Step4 + Blog Permalink & Category Edit ---
require_once FASTILIE_ROOT . '/modules/blog/lib.php';
$assert('0.9.8.40 Blog slugify & category_slug handle Persian spaces and custom slug map',
  fi_blog_slugify_segment('سئو و محتوا') === 'سئو-و-محتوا'
  && fi_blog_category_slug(['category' => 'سئو و محتوا'], ['سئو و محتوا' => 'seo-content']) === 'seo-content'
  && fi_blog_post_path(['slug' => 'my-post', 'category' => 'سئو و محتوا', 'category_slug' => 'seo-content'], 'category', FASTILIE_ROOT, false) === '/blog/seo-content/my-post/'
  && fi_blog_post_path(['slug' => 'my-post'], 'root', FASTILIE_ROOT, false) === '/my-post/'
);

$redirTmp40 = sys_get_temp_dir() . '/fi_blog_40_' . bin2hex(random_bytes(4));
@mkdir($redirTmp40 . '/storage', 0750, true);
$rCount40 = fi_blog_register_redirects([
  ['from' => '/blog/old-cat/post-1/', 'to' => '/blog/new-cat/post-1/'],
  ['from' => '/blog/old-cat/post-1/', 'to' => '/blog/new-cat/post-1/'],
  ['from' => '/same/', 'to' => '/same/'],
], $redirTmp40);
$seo40 = fi_seo_read($redirTmp40);
$assert('0.9.8.40 Blog fi_blog_register_redirects saves deduplicated 301s and skips self-loops',
  $rCount40 === 1 && count($seo40['redirects'] ?? []) === 1 && (int)($seo40['redirects'][0]['code'] ?? 0) === 301
);
$it40 = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($redirTmp40, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it40 as $f40) { $f40->isDir() ? @rmdir($f40->getPathname()) : @unlink($f40->getPathname()); }
@rmdir($redirTmp40);

$blogAdm40 = file_get_contents(FASTILIE_ROOT . '/modules/blog/admin.php');
$blogApi40 = file_get_contents(FASTILIE_ROOT . '/modules/blog/api.php');
$assert('0.9.8.40 Blog Admin & API wire prominent permalink card, auto-301s, dynamic post URLs & category edit',
  str_contains($blogAdm40, 'id="blogPermalinkCard"')
  && str_contains($blogAdm40, 'id="blogAutoRedirects"')
  && str_contains($blogAdm40, 'id="taxEditCatBox"')
  && str_contains($blogAdm40, 'data-edit-cat=')
  && str_contains($blogAdm40, 'fi_blog_post_path($pViewRow')
  && !str_contains($blogAdm40, 'href="/blog/<?= $e(rawurlencode($slug)) ?>/"')
  && str_contains($blogApi40, "\$action === 'rename_category'")
  && str_contains($blogApi40, 'fi_blog_register_redirects')
);

$wpmAdm40 = file_get_contents(FASTILIE_ROOT . '/modules/wp-migrator/admin.php');
$wpmJs40 = file_get_contents(FASTILIE_ROOT . '/assets/wp-migrator.js');
$assert('0.9.8.40 WP Migrator wires interrupted-job recovery banner, Step 4 reopen & URL state persistence',
  str_contains($wpmAdm40, 'id="wpmResumeCard"')
  && str_contains($wpmAdm40, 'id="wpmResumeRunBtn"')
  && str_contains($wpmAdm40, 'id="wpmBackToStartBtn"')
  && str_contains($wpmJs40, 'function openJobInStep4(')
  && str_contains($wpmJs40, 'function resumeJobInStep4(')
  && str_contains($wpmJs40, 'function syncStep4Url(')
  && str_contains($wpmJs40, 'باز کردن مرحله ۴ (گزارش و لینک‌ها)')
);


// --- 0.9.8.41 Unified Pill Pagination (.fi-pager) & Full CRUD Completions ---
$css41 = file_get_contents(FASTILIE_ROOT . '/assets/fi-design.css');
$ux41 = file_get_contents(FASTILIE_ROOT . '/assets/admin-ux.js');
$assert('0.9.8.41 Unified Designer Edition pill pagination (.fi-pager) defined in CSS & admin-ux.js',
  str_contains($css41, '.fi-pager {')
  && str_contains($css41, '.fi-pager-size {')
  && str_contains($ux41, 'const renderPager =')
  && str_contains($ux41, 'const paginateList =')
  && str_contains($ux41, 'initAutoPagers();')
);

$pagedFiles41 = [
  'admin/seo.php', 'admin/content.php', 'admin/system.php',
  'modules/blog/admin.php', 'modules/users/admin.php', 'modules/reviews/admin.php',
  'modules/collections/admin.php', 'modules/campaigns/admin.php',
  'modules/shop/views/coupons.php', 'modules/shop/views/categories.php',
  'modules/shop/views/shipping.php', 'modules/wp-migrator/admin.php',
];
$allPaged41 = true;
foreach ($pagedFiles41 as $pf41) {
  $c41 = (string)file_get_contents(FASTILIE_ROOT . '/' . $pf41);
  if (!str_contains($c41, 'data-fi-paginate=')) { $allPaged41 = false; break; }
}
$assert('0.9.8.41 All 12 admin tables/lists wire unified data-fi-paginate pagination', $allPaged41);

$assert('0.9.8.41 All 6 CRUD gaps closed (rename_tag, delete_shipping, delete_job, admin_update_user, rename_form, review edit)',
  str_contains((string)file_get_contents(FASTILIE_ROOT . '/modules/blog/api.php'), "\$action === 'rename_tag'")
  && str_contains((string)file_get_contents(FASTILIE_ROOT . '/modules/shop/api.php'), "\$action === 'delete_shipping'")
  && str_contains((string)file_get_contents(FASTILIE_ROOT . '/modules/shop/coupons-shipping.php'), 'function fi_shop_shipping_delete(')
  && str_contains((string)file_get_contents(FASTILIE_ROOT . '/modules/wp-migrator/api.php'), "\$action === 'delete_job'")
  && str_contains((string)file_get_contents(FASTILIE_ROOT . '/modules/users/api.php'), "\$action === 'admin_update_user'")
  && str_contains((string)file_get_contents(FASTILIE_ROOT . '/modules/forms/api.php'), "\$action === 'rename_form'")
  && str_contains((string)file_get_contents(FASTILIE_ROOT . '/modules/reviews/admin.php'), 'rv-edit-toggle')
);

echo "TEST SUMMARY: {$pass} PASS, {$fail} FAIL\n";
exit($fail > 0 ? 1 : 0);
