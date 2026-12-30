<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('shop', 'public', FASTILIE_ROOT);
require_once __DIR__ . '/orders-core.php';
if (is_file(dirname(__DIR__, 2) . '/shop/store-layout.php')) {
  require_once dirname(__DIR__, 2) . '/shop/store-layout.php';
}

header('Cache-Control: no-store');
header('Content-Type: text/html; charset=utf-8');

// 1. Per-IP rate limiting before auth; per-order quota is consumed ONLY after token/session authorization
$ip = fi_client_ip(FASTILIE_ROOT);
if (!fi_shop_rate_limit('cb_ip_' . $ip, 30, 60, FASTILIE_ROOT)) {
  http_response_code(429);
  echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><title>محدودیت درخواست</title></head><body style="font-family:Tahoma,sans-serif;text-align:center;padding:40px"><h1>درخواست‌های بیش از حد مجاز</h1><p>لطفاً یک دقیقه دیگر مجدداً تلاش کنید.</p></body></html>';
  exit;
}

$gateway = strtolower(trim((string)($_GET['gateway'] ?? '')));
$authority = '';
$okHint = false;
$ctok = trim((string)($_GET['ctok'] ?? ''));

if ($gateway === 'zarinpal') {
  $authority = trim((string)($_GET['Authority'] ?? ''));
  $okHint = strtoupper(trim((string)($_GET['Status'] ?? ''))) === 'OK';
} elseif ($gateway === 'zibal') {
  $authority = trim((string)($_GET['trackId'] ?? ''));
  $okHint = (string)($_GET['success'] ?? '') === '1';
}

$authorized = false;
$res = ['ok' => false, 'state' => 'failed', 'message' => 'درگاه پرداخت نامعتبر است.'];

if (($gateway === 'zarinpal' || $gateway === 'zibal') && $authority !== '') {
  $pdo = fi_shop_orders_pdo(FASTILIE_ROOT);
  $row = null;
  if ($pdo !== null) {
    $tOrders = fi_db_table('shop_orders', FASTILIE_ROOT);
    $st = $pdo->prepare("SELECT * FROM {$tOrders} WHERE gateway_authority = :a AND payment_method = :pm LIMIT 1");
    $st->execute([':a' => $authority, ':pm' => $gateway]);
    $fetched = $st->fetch();
    if (is_array($fetched)) $row = $fetched;
  }

  $isOwnerSession = false;
  if ($row !== null && function_exists('fi_users_current_id')) {
    $uid = (string)(fi_users_current_id() ?? '');
    if ($uid !== '' && $uid === (string)($row['user_id'] ?? '')) {
      $isOwnerSession = true;
    }
  }
  $hasValidToken = ($row !== null) && fi_shop_callback_token_verify($row, $ctok, FASTILIE_ROOT);
  $authorized = $hasValidToken || $isOwnerSession;

  if (!$authorized) {
    // Reject unauthorized callback without revealing order data, download links, or cancelling pending orders
    http_response_code(403);
    $res = ['ok' => false, 'state' => 'failed', 'message' => 'توکن تأیید بازگشت از درگاه نامعتبر است یا منقضی شده است. برای پیگیری سفارش وارد حساب کاربری خود شوید.'];
  } else {
    // Consume per-order rate limit quota ONLY after valid callback token or owner session is proven
    $ordBucket = 'cb_ord_' . (!empty($row['id']) ? (string)$row['id'] : $authority);
    if (!fi_shop_rate_limit($ordBucket, 20, 60, FASTILIE_ROOT)) {
      http_response_code(429);
      echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><title>محدودیت درخواست</title></head><body style="font-family:Tahoma,sans-serif;text-align:center;padding:40px"><h1>درخواست‌های بیش از حد مجاز</h1><p>لطفاً یک دقیقه دیگر مجدداً تلاش کنید.</p></body></html>';
      exit;
    }
    // If hint says failed/NOK, still verify server-to-server before cancelling so spoofed hints never kill paid orders
    $res = fi_shop_gateway_verify($gateway, $authority, $okHint, FASTILIE_ROOT, null, !$okHint);
  }
}

$state = (string)($res['state'] ?? (!empty($res['ok']) ? 'paid' : 'failed'));
$ok = ($state === 'paid' && !empty($res['ok']));
$pending = ($state === 'verify_pending');
$order = ($authorized && is_array($res['order'] ?? null)) ? $res['order'] : null;

$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
try { $data = fi_read(); } catch (Throwable $ex) { $data = []; }
$siteName = trim((string)($data['content']['site_name'] ?? '')) ?: 'Fastilie';
$favicon = trim((string)($data['images']['favicon'] ?? '')) ?: '/assets/favicon.svg';
$themeCss = function_exists('fi_store_theme_css') ? fi_store_theme_css(FASTILIE_ROOT) : ':root{--st-pri:#5b3fd9;--st-pri-h:#4a31b8;--st-pri-fg:#ffffff;--st-pri-bd:#5b3fd9;--st-pri-soft:rgba(91,63,217,.09);}';
$showPowered = function_exists('fi_store_theme_read') ? !empty(fi_store_theme_read(FASTILIE_ROOT)['show_powered_by']) : true;
$pageTitle = $ok ? 'پرداخت موفق' : ($pending ? 'در انتظار تأیید نهایی درگاه' : 'پرداخت ناموفق');
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= $e($pageTitle) ?> | <?= $e($siteName) ?></title>
  <link rel="icon" href="<?= $e($favicon) ?>">
  <link rel="stylesheet" href="/assets/fi-design.css?v=<?= rawurlencode(defined('FASTILIE_VERSION') ? FASTILIE_VERSION : '0.9.7.3') ?>">
  <style>
    <?= $themeCss ?>
    *{box-sizing:border-box}
    body{font-family:var(--fi-font);background:var(--fi-bg);color:var(--fi-text);margin:0;min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:var(--fi-space-6) var(--fi-space-4);-webkit-font-smoothing:antialiased}
    .box{width:min(540px,100%);background:var(--fi-surface);border:1px solid var(--fi-border);border-radius:var(--fi-radius-lg);padding:var(--fi-space-6);box-shadow:var(--fi-shadow-sm)}
    .badge{display:inline-flex;align-items:center;gap:6px;padding:var(--fi-space-1) var(--fi-space-3);border-radius:var(--fi-radius-pill);font-size:var(--fi-text-sm);font-weight:var(--fi-weight-bold);margin-bottom:var(--fi-space-3)}
    .ok{background:var(--fi-ok-bg);color:var(--fi-ok-fg);border:1px solid var(--fi-ok-bd)}
    .wait{background:var(--fi-warn-bg);color:var(--fi-warn-fg);border:1px solid var(--fi-warn-bd)}
    .err{background:var(--fi-err-bg);color:var(--fi-err-fg);border:1px solid var(--fi-err-bd)}
    h1{font-size:var(--fi-text-xl);font-weight:var(--fi-weight-bold);margin:0 0 var(--fi-space-2);color:var(--fi-text)}
    p{font-size:var(--fi-text-base);line-height:var(--fi-leading-relaxed);color:var(--fi-text-secondary);margin:var(--fi-space-2) 0}
    .meta{background:var(--fi-surface-alt);border:1px solid var(--fi-border);border-radius:var(--fi-radius-md);padding:var(--fi-space-4);margin:var(--fi-space-4) 0;font-size:var(--fi-text-base);display:grid;gap:var(--fi-space-2)}
    .meta-row{display:flex;justify-content:space-between;align-items:center;gap:var(--fi-space-3)}
    .meta-row span{color:var(--fi-muted)}.meta-row b{color:var(--fi-text)}
    .dl-item{margin:var(--fi-space-3) 0;padding:var(--fi-space-3) var(--fi-space-4);border-radius:var(--fi-radius-md);background:var(--st-pri-soft,var(--fi-primary-soft));border:1px solid var(--fi-border);display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:var(--fi-space-3);font-size:var(--fi-text-base)}
    .btns{display:flex;gap:var(--fi-space-2);flex-wrap:wrap;margin-top:var(--fi-space-5)}
    .btn{display:inline-flex;align-items:center;justify-content:center;padding:var(--fi-space-2) var(--fi-space-4);min-height:40px;border-radius:var(--fi-radius-sm);background:var(--st-pri,var(--fi-primary));color:var(--st-pri-fg,#fff);border:1px solid var(--st-pri-bd,var(--st-pri,var(--fi-primary)));text-decoration:none;font-size:var(--fi-text-base);font-weight:var(--fi-weight-bold)}
    .btn.sec{background:var(--fi-surface);color:var(--fi-text);border:1px solid var(--fi-border-strong)}
    .btn.sec:hover{background:var(--fi-hover);border-color:var(--fi-primary);color:var(--fi-primary)}
    .powered{margin-top:var(--fi-space-4);display:inline-flex;align-items:center;gap:6px;padding:var(--fi-space-1) var(--fi-space-3);border-radius:var(--fi-radius-sm);background:var(--fi-surface);border:1px solid var(--fi-border);font-size:var(--fi-text-xs);color:var(--fi-muted)}
    @media (prefers-color-scheme: dark){:root{color-scheme:dark;--fi-bg:#0f111a;--fi-surface:#171a26;--fi-surface-alt:#1e2233;--fi-hover:#242942;--fi-border:#2a3045;--fi-border-strong:#3a4260;--fi-text:#edf0f8;--fi-text-secondary:#c5cbe0;--fi-muted:#9aa2bc;--fi-ok-bg:rgba(16,185,129,.14);--fi-ok-fg:#6ee7b7;--fi-ok-bd:rgba(16,185,129,.32);--fi-warn-bg:rgba(245,158,11,.14);--fi-warn-fg:#fcd34d;--fi-warn-bd:rgba(245,158,11,.34);--fi-err-bg:rgba(239,68,68,.15);--fi-err-fg:#fca5a5;--fi-err-bd:rgba(239,68,68,.35)}}
  </style>
</head>
<body>
  <main class="box">
    <?php if ($ok): ?>
      <span class="badge ok">پرداخت با موفقیت تأیید شد ✓</span>
      <h1>سپاس از خرید شما!</h1>
    <?php elseif ($pending): ?>
      <span class="badge wait">در انتظار تأیید نهایی درگاه ⏳</span>
      <h1>پرداخت شما در حال بررسی خودکار است</h1>
      <p><?= $e($res['message'] ?? 'ارتباط با درگاه بانکی موقتاً برقرار نشد. نیازی به پرداخت مجدد نیست؛ سیستم به‌صورت خودکار وضعیت تراکنش را بررسی و سفارش را به‌روزرسانی می‌کند.') ?></p>
    <?php else: ?>
      <span class="badge err">پرداخت انجام نشد ✕</span>
      <h1>تراکنش ناموفق بود</h1>
      <p><?= $e($res['message'] ?? 'پرداخت تأیید نشد.') ?></p>
    <?php endif; ?>

    <?php if ($order): ?>
      <div class="meta">
        <div class="meta-row"><span>شماره سفارش:</span><b dir="ltr"><?= $e($order['order_number']) ?></b></div>
        <div class="meta-row"><span>مبلغ کل:</span><b><?= number_format((int)$order['total']) ?> تومان</b></div>
        <?php if (!empty($order['gateway_ref_id'])): ?>
          <div class="meta-row"><span>کد رهگیری بانکی:</span><b dir="ltr"><?= $e($order['gateway_ref_id']) ?></b></div>
        <?php endif; ?>
      </div>
      <?php if ($ok): ?>
        <?php foreach ($order['items'] as $it): ?>
          <?php if (!empty($it['download_url'])): ?>
            <div class="dl-item"><span>فایل دیجیتال «<?= $e($it['title']) ?>»</span><a class="btn" href="<?= $e($it['download_url']) ?>">دانلود فایل (معتبر تا ۲۴ ساعت)</a></div>
          <?php endif; ?>
        <?php endforeach; ?>
      <?php endif; ?>
    <?php endif; ?>

    <div class="btns">
      <?php if ($ok || $pending): ?>
        <a class="btn" href="/track">پیگیری سفارش</a>
        <?php if ($ok && !empty($order['id'])): ?><a class="btn sec" href="/modules/shop/invoice.php?id=<?= (int)$order['id'] ?>" target="_blank" rel="noopener">مشاهده / چاپ فاکتور</a><?php endif; ?>
        <a class="btn sec" href="/account">سفارش‌های من</a>
      <?php else: ?>
        <a class="btn" href="/cart">بازگشت به سبد خرید</a>
      <?php endif; ?>
      <a class="btn sec" href="/">بازگشت به صفحه اصلی</a>
    </div>
  </main>
  <?php if ($showPowered): ?>
    <div class="powered"><img src="/assets/logo.svg" alt="" width="14" height="14"><span>قدرت‌گرفته از <b>Fastilie</b></span></div>
  <?php endif; ?>
</body>
</html>
