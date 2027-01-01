<?php
declare(strict_types=1);
/**
 * Default Minimalist 404 Page + Authoritative UTF-8 / ?p=ID 301 Redirect Fallback.
 * صفحه ۴۰۴ مینیمال + موتور ریدایرکت ۳۰۱ برای آدرس‌های فارسی (UTF-8) و ?p=ID وردپرس.
 */
require_once __DIR__ . '/core.php';

// 1. Authoritative PHP 301/302 Redirect Fallback (works on Apache, Nginx, UTF-8 Persian & ?p=ID)
if (function_exists('fi_seo_resolve_redirect')) {
  $reqUri = (string)($_SERVER['REQUEST_URI'] ?? '/');
  $redir = fi_seo_resolve_redirect($reqUri, FASTILIE_ROOT);
  if ($redir === null && function_exists('fi_routes_resolve_prefix_redirect')) {
    $redir = fi_routes_resolve_prefix_redirect($reqUri, FASTILIE_ROOT);
  }
  if ($redir !== null && (int)($redir['code'] ?? 0) === 410) {
    http_response_code(410);
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Fastilie-Redirect: 410');
    echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>۴۱۰ — صفحه حذف شده است</title></head><body style="font-family:Tahoma,sans-serif;text-align:center;padding:48px 20px;color:#111827"><h1>۴۱۰ — این صفحه برای همیشه حذف شده است</h1><p><a href="/">بازگشت به صفحه اصلی</a></p></body></html>';
    exit;
  }
  if ($redir !== null && !empty($redir['location'])) {
    $code = ((int)($redir['code'] ?? 301)) === 302 ? 302 : 301;
    http_response_code($code);
    header('Location: ' . (string)$redir['location'], true, $code);
    header('X-Fastilie-Redirect: 1');
    exit;
  }
  // If routed here solely due to /?p=<id> with no matching redirect, serve homepage instead of 404
  $rawPath = (string)parse_url($reqUri, PHP_URL_PATH);
  if (($rawPath === '/' || $rawPath === '' || $rawPath === '/404.php') && isset($_GET['p']) && preg_match('/^[0-9]+$/', (string)$_GET['p'])) {
    $homeHtml = FASTILIE_ROOT . '/index.html';
    if (is_file($homeHtml)) {
      http_response_code(200);
      header('Content-Type: text/html; charset=utf-8');
      readfile($homeHtml);
      exit;
    }
  }
}

$fiShopOn = !function_exists('fi_module_enabled') || fi_module_enabled('shop', FASTILIE_ROOT);
if ($fiShopOn && is_file(__DIR__ . '/shop/store-layout.php')) require_once __DIR__ . '/shop/store-layout.php';

http_response_code(404);
header('X-Robots-Tag: noindex, nofollow');

// Allow user's custom 404.html in site root to override the default page
$custom404 = FASTILIE_ROOT . '/404.html';
if (is_file($custom404)) {
  header('Content-Type: text/html; charset=utf-8');
  readfile($custom404);
  exit;
}

$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
try { $data = fi_read(); } catch (Throwable $ex) { $data = []; }
$siteName = trim((string)($data['content']['site_name'] ?? '')) ?: 'Fastilie';
$siteLogo = trim((string)($data['images']['logo'] ?? '')) ?: '/assets/logo.svg';
$favicon = trim((string)($data['images']['favicon'] ?? '')) ?: '/assets/favicon.svg';
$hasShop = $fiShopOn && function_exists('fi_db_is_sql') && fi_db_is_sql();
$themeCss = function_exists('fi_store_theme_css') ? fi_store_theme_css(FASTILIE_ROOT) : ':root{--st-pri:#5b3fd9;--st-pri-h:#4a31b8;--st-pri-soft:rgba(91,63,217,.09);}';
$showPowered = function_exists('fi_store_theme_read') ? !empty(fi_store_theme_read(FASTILIE_ROOT)['show_powered_by']) : true;
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>صفحه پیدا نشد (۴۰۴) | <?= $e($siteName) ?></title>
<link rel="icon" href="<?= $e($favicon) ?>">
<style>
@font-face{font-family:'FiFa';src:url('/assets/fonts/fastilie-fa-regular.woff2') format('woff2');font-weight:400;font-style:normal;font-display:swap}
@font-face{font-family:'FiFa';src:url('/assets/fonts/fastilie-fa-bold.woff2') format('woff2');font-weight:700;font-style:normal;font-display:swap}
<?= $themeCss ?>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px;font-family:'FiFa',Tahoma,sans-serif;background:#f5f6f8;color:#111827}
.card{max-width:560px;width:100%;background:#fff;border:1px solid #eaecf0;border-radius:24px;padding:38px 32px;text-align:center;box-shadow:0 2px 12px rgba(15,23,42,.04)}
.code-pill{display:inline-flex;align-items:center;justify-content:center;padding:6px 18px;border-radius:999px;background:#f3f4f6;border:1px solid #eaecf0;color:#18181b;font-size:15px;font-weight:800;margin-bottom:16px}
h1{font-size:22px;font-weight:800;margin:0 0 8px;color:#111827}
p{margin:0 0 22px;font-size:13.5px;line-height:1.85;color:#6b7280}
.search-bar{display:flex;align-items:center;gap:8px;max-width:440px;margin:0 auto 24px}
.search-inp-wrap{position:relative;flex:1 1 auto}
.search-inp-wrap svg{position:absolute;inset-inline-start:14px;top:50%;transform:translateY(-50%);color:#9ca3af;width:16px;height:16px;pointer-events:none}
.search-inp{width:100%;border:1px solid #e5e7eb;border-radius:999px;padding:10px 16px;padding-inline-start:38px;font:inherit;font-size:13px;background:#f8f9fb;color:#111827}
.search-inp:focus{outline:none;border-color:#18181b;background:#fff}
.search-btn{border:1px solid #e5e7eb;border-radius:999px;background:#f3f4f6;color:#111827;padding:10px 18px;font:inherit;font-size:13px;font-weight:700;cursor:pointer;flex-shrink:0}
.search-btn:hover{background:#e5e7eb}
.divider{height:1px;background:#f1f3f5;margin:0 0 22px}
.actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:11px 22px;border-radius:999px;text-decoration:none;font-size:13.5px;font-weight:700;transition:background .15s,border-color .15s}
.btn-primary{background:#18181b;color:#fff}
.btn-primary:hover{background:#27272a}
.btn-sec{background:#fff;color:#111827;border:1px solid #e5e7eb}
.btn-sec:hover{background:#f8fafc;border-color:#d1d5db}
.powered{margin-top:20px;display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:999px;background:#fff;border:1px solid #eaecf0;font-size:11.5px;color:#6b7280}
.powered b{color:#111827}
</style>
</head>
<body>
  <main class="card">
    <div class="code-pill">۴۰۴</div>
    <h1>صفحه مورد نظر پیدا نشد</h1>
    <p>ممکن است نشانی صفحه تغییر کرده باشد یا این محصول و نوشته دیگر در دسترس نباشد.</p>
    <form class="search-bar" method="get" action="<?= $e($hasShop ? (function_exists('fi_route_path') ? fi_route_path('shop') : '/shop') : '/blog') ?>">
      <div class="search-inp-wrap">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
        <input type="search" name="q" class="search-inp" placeholder="جستجو در محصولات و مقالات...">
      </div>
      <button type="submit" class="search-btn">جستجو</button>
    </form>
    <div class="divider"></div>
    <div class="actions">
      <a class="btn btn-primary" href="/"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="15" height="15"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg><span>بازگشت به صفحه اصلی</span></a>
      <?php if ($hasShop): ?><a class="btn btn-sec" href="<?= $e(function_exists('fi_route_path') ? fi_route_path('shop') : '/shop') ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="15" height="15"><path d="m2 7 4.41-4.41A2 2 0 0 1 7.83 2h8.34a2 2 0 0 1 1.42.59L22 7"/><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><path d="M2 7h20"/></svg><span>مشاهده فروشگاه</span></a><?php endif; ?>
    </div>
  </main>
  <?php if ($showPowered): ?>
    <div class="powered"><img src="/assets/logo.svg" alt="" width="14" height="14"><span>قدرت‌گرفته از <b>Fastilie</b></span></div>
  <?php endif; ?>
</body>
</html>
