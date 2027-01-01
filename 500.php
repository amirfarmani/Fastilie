<?php
declare(strict_types=1);
/**
 * Designer Edition Error Page (500)
 */
require_once __DIR__ . '/core.php';
if (is_file(__DIR__ . '/shop/store-layout.php')) require_once __DIR__ . '/shop/store-layout.php';
http_response_code(500);
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$data = function_exists('fi_read') ? fi_read() : [];
$siteName = trim((string)($data['content']['site_name'] ?? '')) ?: 'فستی‌لای';
$favicon = trim((string)($data['images']['favicon'] ?? '')) ?: '/assets/favicon.svg';
$themeCss = function_exists('fi_store_theme_css') ? fi_store_theme_css(FASTILIE_ROOT) : ':root{--st-pri:#18181b;--st-pri-h:#27272a;}';
$showPowered = function_exists('fi_store_theme_read') ? !empty(fi_store_theme_read(FASTILIE_ROOT)['show_powered_by']) : true;
$errRef = 'SRV-500-' . str_pad((string)((time() + (int)crc32((string)($_SERVER['REQUEST_URI'] ?? '/'))) % 900 + 100), 3, '0', STR_PAD_LEFT);
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>خطای موقت سرور (۵۰۰) | <?= $e($siteName) ?></title>
<link rel="icon" href="<?= $e($favicon) ?>">
<style>
@font-face{font-family:'FiFa';src:url('/assets/fonts/fastilie-fa-regular.woff2') format('woff2');font-weight:400;font-style:normal;font-display:swap}
@font-face{font-family:'FiFa';src:url('/assets/fonts/fastilie-fa-bold.woff2') format('woff2');font-weight:700;font-style:normal;font-display:swap}
<?= $themeCss ?>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px;font-family:'FiFa',Tahoma,system-ui,sans-serif;background:#f5f6f8;color:#111827;-webkit-font-smoothing:antialiased}
.card{max-width:560px;width:100%;background:#ffffff;border:1px solid #eaecf0;border-radius:24px;padding:38px 32px 32px;text-align:center;box-shadow:0 2px 14px rgba(15,23,42,.04)}
.pill-code{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:6px 16px;border-radius:999px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:13.5px;font-weight:800;margin-bottom:18px}
.pill-code svg{width:15px;height:15px}
h1{font-size:23px;font-weight:800;margin:0 0 10px;color:#111827;letter-spacing:-.015em}
.sub{margin:0 auto 24px;max-width:440px;font-size:14px;line-height:1.9;color:#6b7280}
.ref-box{display:flex;align-items:center;justify-content:space-between;gap:12px;background:#f7f8fa;border:1px solid #eceef2;border-radius:14px;padding:13px 18px;margin-bottom:24px;font-size:13.5px}
.ref-lbl{color:#6b7280;font-weight:500}
.ref-pill{display:inline-flex;align-items:center;padding:5px 12px;border-radius:999px;background:#ffffff;border:1px solid #e5e7eb;color:#111827;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12.5px;font-weight:700;letter-spacing:.02em;direction:ltr}
.divider{height:1px;background:#eef0f4;margin:0 0 22px}
.actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:44px;padding:0 22px;border-radius:999px;text-decoration:none;font-family:inherit;font-size:13.5px;font-weight:700;cursor:pointer;border:0;transition:background .15s,border-color .15s}
.btn svg{width:16px;height:16px}
.btn-primary{background:#18181b;color:#ffffff}
.btn-primary:hover{background:#27272a}
.btn-sec{background:#ffffff;color:#111827;border:1px solid #e5e7eb}
.btn-sec:hover{background:#f8fafc;border-color:#d1d5db}
.powered{margin-top:20px;display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:999px;background:#fff;border:1px solid #eaecf0;font-size:11.5px;color:#6b7280}
.powered b{color:#111827}
@media(max-width:480px){
  .card{padding:28px 20px 24px}
  h1{font-size:20px}
}
</style>
</head>
<body>
  <main class="card">
    <div class="pill-code">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle cx="12" cy="12" r="10"/>
        <line x1="12" y1="8" x2="12" y2="12"/>
        <line x1="12" y1="16" x2="12.01" y2="16"/>
      </svg>
      <span>۵۰۰</span>
    </div>
    <h1>خطای موقت در پردازش درخواست</h1>
    <p class="sub">متاسفانه در حال حاضر امکان نمایش این صفحه وجود ندارد. تیم فنی در حال بررسی و رفع مشکل است.</p>
    <div class="ref-box">
      <span class="ref-lbl">کد پیگیری خطا</span>
      <span class="ref-pill"><?= $e($errRef) ?></span>
    </div>
    <div class="divider"></div>
    <div class="actions">
      <button type="button" class="btn btn-primary" onclick="location.reload()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M21 12a9 9 0 1 1-2.64-6.36"/>
          <polyline points="21 3 21 9 15 9"/>
        </svg>
        <span>تلاش مجدد</span>
      </button>
      <a class="btn btn-sec" href="/">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
          <polyline points="9 22 9 12 15 12 15 22"/>
        </svg>
        <span>بازگشت به صفحه اصلی</span>
      </a>
    </div>
  </main>
  <?php if ($showPowered): ?>
    <div class="powered"><img src="/assets/logo.svg" alt="" width="14" height="14"><span>قدرت‌گرفته از <b>Fastilie</b></span></div>
  <?php endif; ?>
</body>
</html>
