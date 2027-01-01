<?php
declare(strict_types=1);
/**
 * Default Minimalist 503 Maintenance Page — Designer Edition.
 * صفحه در دست تعمیر هماهنگ با هویت برند سایت، بج بروزرسانی و نگهداری، اطلاعات بازگشت و دکمه بررسی مجدد.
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
$siteName = trim((string)($data['content']['site_name'] ?? '')) ?: 'فستی‌لای';
$siteLogo = trim((string)($data['images']['logo'] ?? '')) ?: '/assets/logo.svg';
$favicon = trim((string)($data['images']['favicon'] ?? '')) ?: '/assets/favicon.svg';
$msg = trim((string)($m['message'] ?? '')) ?: 'در حال انجام بهبودهای فنی و ارتقای خدمات هستیم. لطفاً چند دقیقه دیگر دوباره سر بزنید.';
$eta = trim((string)($m['eta'] ?? '')) ?: 'حدود ۳۰ دقیقه دیگر';
$supportPhone = trim((string)($data['content']['support_phone'] ?? $data['content']['phone'] ?? $data['content']['contact_phone'] ?? ''));
$supportTelHref = preg_replace('/[^0-9+]/', '', strtr($supportPhone, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']));
$themeCss = function_exists('fi_store_theme_css') ? fi_store_theme_css(FASTILIE_ROOT) : ':root{--st-pri:#18181b;--st-pri-h:#27272a;--st-pri-fg:#ffffff;--st-pri-soft:rgba(24,24,27,.07);}';
$showPowered = function_exists('fi_store_theme_read') ? !empty(fi_store_theme_read(FASTILIE_ROOT)['show_powered_by']) : true;
$faYear = strtr((string)((int)date('Y') - 621), ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']);
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>سایت در حال بروزرسانی است | <?= $e($siteName) ?></title>
<link rel="icon" href="<?= $e($favicon) ?>">
<style>
@font-face{font-family:'FiFa';src:url('/assets/fonts/fastilie-fa-regular.woff2') format('woff2');font-weight:400;font-style:normal;font-display:swap}
@font-face{font-family:'FiFa';src:url('/assets/fonts/fastilie-fa-bold.woff2') format('woff2');font-weight:700;font-style:normal;font-display:swap}
<?= $themeCss ?>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px;font-family:'FiFa',Tahoma,system-ui,sans-serif;background:#f5f6f8;color:#111827;-webkit-font-smoothing:antialiased}
.card{max-width:520px;width:100%;background:#ffffff;border:1px solid #eaecf0;border-radius:24px;padding:36px 32px 32px;text-align:center;box-shadow:0 2px 14px rgba(15,23,42,.04)}
.brand-row{display:inline-flex;align-items:center;justify-content:center;gap:10px;margin:0 auto 14px}
.logo{height:34px;width:auto;max-width:140px;object-fit:contain;display:block}
.brand-name{font-size:16px;font-weight:800;color:#111827;letter-spacing:-.01em}
.badge-wrap{margin-bottom:18px}
.badge{display:inline-flex;align-items:center;gap:6px;padding:5px 13px;border-radius:999px;background:var(--st-pri-soft, rgba(24,24,27,.07));color:var(--st-pri, #18181b);font-size:12px;font-weight:700}
.m-ico{width:62px;height:62px;border-radius:999px;display:inline-grid;place-items:center;background:#fefce8;border:1px solid #fde68a;color:#92400e;margin:0 auto 18px}
.m-ico svg{width:26px;height:26px}
h1{font-size:23px;font-weight:800;margin:0 0 10px;color:#111827;letter-spacing:-.015em}
.sub{margin:0 auto 24px;max-width:410px;font-size:14px;line-height:1.9;color:#6b7280}
.m-info{background:#f7f8fa;border:1px solid #eceef2;border-radius:16px;padding:4px 18px;margin-bottom:24px;text-align:right}
.m-row{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:13px 0;font-size:13.5px}
.m-row + .m-row{border-top:1px solid #e7eaef}
.m-lbl{color:#6b7280;font-weight:500}
.m-val{color:#111827;font-weight:800}
.m-val a{color:inherit;text-decoration:none}
.m-val a:hover{text-decoration:underline}
.m-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:46px;padding:0 26px;border-radius:999px;border:0;background:#18181b;color:#ffffff;font-family:inherit;font-size:14px;font-weight:700;cursor:pointer;transition:background .15s,transform .12s}
.m-btn:hover{background:#27272a}
.m-btn:active{transform:scale(.98)}
.m-btn svg{width:16px;height:16px}
.m-admin{margin-top:18px}
.admin-link{font-size:12px;color:#9ca3af;text-decoration:none;font-weight:600;transition:color .15s}
.admin-link:hover{color:#18181b}
.m-foot{margin-top:20px;display:flex;flex-direction:column;align-items:center;gap:10px;text-align:center}
.m-copy{font-size:12.5px;color:#6b7280;margin:0}
.powered{display:inline-flex;align-items:center;gap:6px;padding:4px 11px;border-radius:999px;background:#fff;border:1px solid #e5e7eb;font-size:11.5px;color:#6b7280}
.powered b{color:#111827}
@media(max-width:480px){
  .card{padding:28px 20px 24px}
  h1{font-size:20px}
  .m-row{font-size:13px}
}
</style>
</head>
<body>
  <main class="card">
    <div class="brand-row">
      <img class="logo" src="<?= $e($siteLogo) ?>" alt="<?= $e($siteName) ?>">
      <span class="brand-name"><?= $e($siteName) ?></span>
    </div>
    <div class="badge-wrap">
      <span class="badge">بروزرسانی و نگهداری</span>
    </div>
    <div class="m-ico" aria-hidden="true">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>
      </svg>
    </div>
    <h1>سایت در حال بروزرسانی است</h1>
    <p class="sub"><?= $e($msg) ?></p>
    <div class="m-info">
      <div class="m-row">
        <span class="m-lbl">زمان تقریبی بازگشت</span>
        <span class="m-val"><?= $e($eta) ?></span>
      </div>
      <?php if ($supportPhone !== ''): ?>
      <div class="m-row">
        <span class="m-lbl">پشتیبانی فوری تلفنی</span>
        <span class="m-val"><?php if ($supportTelHref !== ''): ?><a href="tel:<?= $e($supportTelHref) ?>" dir="ltr"><?= $e($supportPhone) ?></a><?php else: ?><span dir="ltr"><?= $e($supportPhone) ?></span><?php endif; ?></span>
      </div>
      <?php endif; ?>
    </div>
    <button type="button" class="m-btn" onclick="location.reload()">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M21 12a9 9 0 1 1-2.64-6.36"/>
        <polyline points="21 3 21 9 15 9"/>
      </svg>
      <span>بررسی مجدد وضعیت سایت</span>
    </button>
    <div class="m-admin">
      <a class="admin-link" href="/admin/">ورود مدیران</a>
    </div>
  </main>
  <footer class="m-foot">
    <p class="m-copy">© <?= $e($faYear) ?> <?= $e($siteName) ?> — تمامی حقوق محفوظ است.</p>
    <?php if ($showPowered): ?>
      <div class="powered"><img src="/assets/logo.svg" alt="" width="14" height="14"><span>قدرت‌گرفته از <b>Fastilie</b></span></div>
    <?php endif; ?>
  </footer>
</body>
</html>
