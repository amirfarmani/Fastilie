<?php
declare(strict_types=1);
/**
 * Default Minimalist 503 Maintenance Page — synced with unified brand color & opt-out Fastilie credit.
 * صفحه در دست تعمیر مینیمال هماهنگ با رنگ برند سایت و گزینه نمایش/مخفی‌سازی نشان فستی‌لای.
 */
require_once __DIR__ . '/core.php';
if (is_file(__DIR__ . '/shop/store-layout.php')) require_once __DIR__ . '/shop/store-layout.php';

$m = fi_maintenance_read(FASTILIE_ROOT);
if (empty($m['enabled']) || fi_logged_in()) {
  header('Location: /', true, 302);
  exit;
}

http_response_code(503);
header('Retry-After: 1800');
header('Cache-Control: no-store, no-cache, must-revalidate');

// Allow user's custom maintenance.html in site root to override the default page
$customMaint = FASTILIE_ROOT . '/maintenance.html';
if (is_file($customMaint)) {
  header('Content-Type: text/html; charset=utf-8');
  readfile($customMaint);
  exit;
}

$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$data = fi_read();
$siteName = trim((string)($data['content']['site_name'] ?? '')) ?: 'Fastilie';
$siteLogo = trim((string)($data['images']['logo'] ?? '')) ?: '/assets/logo.svg';
$favicon = trim((string)($data['images']['favicon'] ?? '')) ?: '/assets/favicon.svg';
$msg = trim((string)($m['message'] ?? '')) ?: 'سایت در حال بروزرسانی و تعمیر است. لطفاً دقایقی دیگر دوباره سر بزنید.';
$themeCss = function_exists('fi_store_theme_css') ? fi_store_theme_css(FASTILIE_ROOT) : ':root{--st-pri:#5b3fd9;--st-pri-h:#4a31b8;--st-pri-soft:rgba(91,63,217,.09);}';
$showPowered = function_exists('fi_store_theme_read') ? !empty(fi_store_theme_read(FASTILIE_ROOT)['show_powered_by']) : true;
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>در حال بروزرسانی | <?= $e($siteName) ?></title>
<link rel="icon" href="<?= $e($favicon) ?>">
<style>
@font-face{font-family:'FiFa';src:url('/assets/fonts/fastilie-fa-regular.woff2') format('woff2');font-weight:400;font-style:normal;font-display:swap}
@font-face{font-family:'FiFa';src:url('/assets/fonts/fastilie-fa-bold.woff2') format('woff2');font-weight:700;font-style:normal;font-display:swap}
<?= $themeCss ?>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px;font-family:'FiFa',Tahoma,sans-serif;background:#fafafa;color:#111827;-webkit-font-smoothing:antialiased}
.card{max-width:460px;width:100%;background:#fff;border:1px solid #e5e7eb;border-radius:18px;padding:38px 28px;text-align:center;box-shadow:0 1px 2px rgba(15,23,42,.04),0 12px 32px rgba(15,23,42,.05)}
.logo{height:34px;width:auto;max-width:140px;object-fit:contain;margin:0 auto 18px;display:block}
.badge{display:inline-flex;align-items:center;gap:6px;padding:5px 13px;border-radius:999px;background:var(--st-pri-soft);color:var(--st-pri);font-size:12px;font-weight:700;margin-bottom:14px}
h1{font-size:20px;font-weight:800;margin:0 0 10px}
p{margin:0 0 22px;font-size:14.5px;line-height:1.85;color:#6b7280}
.admin-link{font-size:12px;color:#9ca3af;text-decoration:none;font-weight:600;transition:color .15s}
.admin-link:hover{color:var(--st-pri)}
.powered{margin-top:20px;display:inline-flex;align-items:center;gap:6px;padding:4px 11px;border-radius:999px;background:#fff;border:1px solid #e5e7eb;font-size:11.5px;color:#6b7280}
.powered b{color:#111827}
</style>
</head>
<body>
  <main class="card">
    <img class="logo" src="<?= $e($siteLogo) ?>" alt="<?= $e($siteName) ?>">
    <div class="badge">بروزرسانی و نگهداری</div>
    <h1>سایت در حال بروزرسانی است</h1>
    <p><?= $e($msg) ?></p>
    <a class="admin-link" href="/admin/">ورود مدیران</a>
  </main>
  <?php if ($showPowered): ?>
    <div class="powered"><img src="/assets/logo.svg" alt="" width="14" height="14"><span>قدرت‌گرفته از <b>Fastilie</b></span></div>
  <?php endif; ?>
</body>
</html>
