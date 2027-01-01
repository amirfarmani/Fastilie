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
body{margin:0;min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px;font-family:'FiFa',Tahoma,sans-serif;background:#fafafa;color:#111827;-webkit-font-smoothing:antialiased}
.card{max-width:460px;width:100%;background:#fff;border:1px solid #e5e7eb;border-radius:24px;padding:38px 28px;text-align:center;box-shadow:0 1px 2px rgba(15,23,42,.04),0 12px 32px rgba(15,23,42,.05)}
.brand{display:inline-flex;align-items:center;gap:8px;margin-bottom:22px;color:#374151;font-size:13.5px;font-weight:700;text-decoration:none}
.brand img{height:28px;width:auto;max-width:120px;object-fit:contain;display:block}
.code{font-size:clamp(56px,11vw,80px);font-weight:800;line-height:1;margin:0 0 12px;color:var(--st-pri);letter-spacing:-2px}
h1{font-size:20px;font-weight:800;margin:0 0 8px;color:#111827}
p{margin:0 0 24px;font-size:14px;line-height:1.85;color:#6b7280}
.actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;justify-content:center;padding:10px 20px;border-radius:999px;text-decoration:none;font-size:13.5px;font-weight:700;transition:all .15s}
.btn-primary{background:var(--st-pri);color:#fff}
.btn-primary:hover{background:var(--st-pri-h)}
.btn-sec{background:#fff;color:#111827;border:1px solid #e5e7eb}
.btn-sec:hover{background:#f8fafc;border-color:#d1d5db}
.powered{margin-top:20px;display:inline-flex;align-items:center;gap:6px;padding:4px 11px;border-radius:999px;background:#fff;border:1px solid #e5e7eb;font-size:11.5px;color:#6b7280}
.powered b{color:#111827}
</style>
</head>
<body>
  <main class="card">
    <a class="brand" href="/"><img src="<?= $e($siteLogo) ?>" alt="<?= $e($siteName) ?>"><span><?= $e($siteName) ?></span></a>
    <div class="code">۴۰۴</div>
    <h1>صفحه مورد نظر پیدا نشد</h1>
    <p>آدرسی که وارد کرده‌اید وجود ندارد یا به مسیر دیگری منتقل شده است.</p>
    <div class="actions">
      <a class="btn btn-primary" href="/">بازگشت به صفحه اصلی</a>
      <?php if ($hasShop): ?><a class="btn btn-sec" href="<?= $e(function_exists('fi_route_path') ? fi_route_path('shop') : '/shop') ?>">مشاهده فروشگاه</a><?php endif; ?>
    </div>
  </main>
  <?php if ($showPowered): ?>
    <div class="powered"><img src="/assets/logo.svg" alt="" width="14" height="14"><span>قدرت‌گرفته از <b>Fastilie</b></span></div>
  <?php endif; ?>
</body>
</html>
