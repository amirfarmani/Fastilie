<?php
declare(strict_types=1);
/**
 * Designer Edition Error Page (500)
 */
require_once __DIR__ . '/core.php';
http_response_code(500);
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$data = function_exists('fi_read') ? fi_read() : [];
$siteName = trim((string)($data['content']['site_name'] ?? '')) ?: 'فستی‌لای';
$siteLogo = trim((string)($data['images']['logo'] ?? '')) ?: '/assets/logo.svg';
$favicon = trim((string)($data['images']['favicon'] ?? '')) ?: '/assets/favicon.svg';
$fiShopOn = !function_exists('fi_module_enabled') || fi_module_enabled('shop', FASTILIE_ROOT);
$hasShop = $fiShopOn && function_exists('fi_db_is_sql') && fi_db_is_sql();
$themeCss = function_exists('fi_store_theme_css') ? fi_store_theme_css(FASTILIE_ROOT) : ':root{--st-pri:#18181b;--st-pri-h:#27272a;}';
$showPowered = function_exists('fi_store_theme_read') ? !empty(fi_store_theme_read(FASTILIE_ROOT)['show_powered_by']) : true;
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>خطای داخلی سرور (۵۰۰) | <?= $e($siteName) ?></title>
<link rel="icon" href="<?= $e($favicon) ?>">
<style>
@font-face{font-family:'FiFa';src:url('/assets/fonts/fastilie-fa-regular.woff2') format('woff2');font-weight:400;font-style:normal;font-display:swap}
@font-face{font-family:'FiFa';src:url('/assets/fonts/fastilie-fa-bold.woff2') format('woff2');font-weight:700;font-style:normal;font-display:swap}
<?= $themeCss ?>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px;font-family:'FiFa',Tahoma,sans-serif;background:#f5f6f8;color:#111827}
.card{max-width:460px;width:100%;background:#fff;border:1px solid #eaecf0;border-radius:24px;padding:40px 28px;text-align:center;box-shadow:0 2px 10px rgba(15,23,42,.04)}
.brand{display:inline-flex;align-items:center;gap:8px;margin-bottom:22px;color:#374151;font-size:13.5px;font-weight:700;text-decoration:none}
.brand img{height:28px;width:auto;max-width:120px;object-fit:contain;display:block}
.code{font-size:clamp(56px,11vw,80px);font-weight:800;line-height:1;margin:0 0 12px;color:var(--st-pri,#18181b);letter-spacing:-2px}
h1{font-size:20px;font-weight:800;margin:0 0 8px;color:#111827}
p{margin:0 0 24px;font-size:14px;line-height:1.85;color:#6b7280}
.actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;justify-content:center;padding:11px 22px;border-radius:999px;text-decoration:none;font-size:13.5px;font-weight:700;transition:background .15s,border-color .15s}
.btn-primary{background:var(--st-pri,#18181b);color:#fff}
.btn-primary:hover{background:var(--st-pri-h,#27272a)}
.btn-sec{background:#fff;color:#111827;border:1px solid #e5e7eb}
.btn-sec:hover{background:#f8fafc;border-color:#d1d5db}
.powered{margin-top:20px;display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:999px;background:#fff;border:1px solid #eaecf0;font-size:11.5px;color:#6b7280}
.powered b{color:#111827}
</style>
</head>
<body>
  <main class="card">
    <a class="brand" href="/"><img src="<?= $e($siteLogo) ?>" alt="<?= $e($siteName) ?>"><span><?= $e($siteName) ?></span></a>
    <div class="code">۵۰۰</div>
    <h1>خطای موقت در سرور رخ داد</h1>
    <p>در پردازش درخواست شما مشکلی پیش آمد. لطفاً چند لحظه دیگر صفحه را دوباره بارگذاری کنید یا به صفحه اصلی برگردید.</p>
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
