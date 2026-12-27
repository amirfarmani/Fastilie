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

echo "TEST SUMMARY: {$pass} PASS, {$fail} FAIL\n";
exit($fail > 0 ? 1 : 0);
