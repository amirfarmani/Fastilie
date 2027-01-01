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
$cbCss = <<<'CSS'
  .cb-wrap{min-height:calc(100vh - 340px);display:flex;align-items:center;justify-content:center;padding:36px 0 48px}
  .cb-card{width:min(620px,100%);background:#ffffff;border:1px solid #eaecf0;border-radius:24px;padding:36px 32px;box-shadow:0 2px 14px rgba(15,23,42,.04);text-align:center}
  .cb-ico{width:58px;height:58px;border-radius:999px;display:inline-grid;place-items:center;margin-bottom:16px}
  .cb-ico--ok{background:#ecfdf5;border:1px solid #a7f3d0;color:#059669}
  .cb-ico--err{background:#fef2f2;border:1px solid #fecaca;color:#dc2626}
  .cb-ico--wait{background:#fffbeb;border:1px solid #fde68a;color:#d97706}
  .cb-ico svg{width:26px;height:26px}
  .cb-card h1{font-size:22px;font-weight:800;margin:0 0 8px;color:#111827}
  .cb-sub{font-size:13.5px;line-height:1.85;color:#6b7280;margin:0 0 24px}
  .cb-summary-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;background:#f7f8fa;border:1px solid #eceef2;border-radius:16px;padding:16px 18px;margin-bottom:22px;text-align:right}
  @media(max-width:560px){.cb-summary-grid{grid-template-columns:1fr}.cb-card{padding:28px 20px}}
  .cb-sum-item{display:flex;flex-direction:column;gap:4px}
  .cb-sum-lbl{font-size:12px;color:#6b7280;font-weight:600}
  .cb-sum-val{font-size:14.5px;font-weight:800;color:#111827}
  .cb-fail-box{background:#f7f8fa;border:1px solid #eceef2;border-radius:16px;padding:16px 18px;margin-bottom:24px;text-align:right}
  .cb-fail-row{display:flex;justify-content:space-between;align-items:center;gap:12px;padding-bottom:12px;margin-bottom:12px;border-bottom:1px solid #e5e7eb;font-size:13px}
  .cb-fail-row span{color:#6b7280}
  .cb-fail-row b{color:#111827}
  .cb-fail-note{display:flex;align-items:flex-start;gap:8px;font-size:12.5px;line-height:1.8;color:#6b7280}
  .cb-fail-note svg{width:16px;height:16px;flex-shrink:0;margin-top:3px;color:#6b7280}
  .cb-items-hd{text-align:right;font-size:14px;font-weight:800;color:#111827;margin:0 0 10px}
  .cb-items{background:#f7f8fa;border:1px solid #eceef2;border-radius:16px;padding:6px 16px;margin-bottom:22px;text-align:right}
  .cb-item{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid #eaecf0}
  .cb-item:last-child{border-bottom:0}
  .cb-item-title{font-size:13.5px;font-weight:800;color:#111827}
  .cb-item-sub{font-size:12px;color:#6b7280;margin-top:2px}
  .cb-item-price{font-size:13.5px;font-weight:800;color:#111827;white-space:nowrap}
  .cb-divider{height:1px;background:#f1f3f5;margin:0 0 20px}
  .cb-btns{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
  .cb-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:11px 22px;border-radius:999px;text-decoration:none;font-size:13.5px;font-weight:700;transition:background .15s,border-color .15s}
  .cb-btn--pri{background:#18181b;color:#ffffff;border:1px solid #18181b}
  .cb-btn--pri:hover{background:#27272a}
  .cb-btn--sec{background:#ffffff;color:#111827;border:1px solid #e5e7eb}
  .cb-btn--sec:hover{background:#f8fafc;border-color:#d1d5db}
  .cb-dl-link{display:inline-flex;align-items:center;gap:5px;padding:5px 12px;border-radius:999px;background:#18181b;color:#fff;font-size:12px;font-weight:700;text-decoration:none;margin-top:6px}
CSS;

if (function_exists('fi_store_head')) {
  fi_store_head($pageTitle, 'نتیجه تراکنش و وضعیت سفارش', 'shop', $cbCss);
} else {
  echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $e($pageTitle) . ' | ' . $e($siteName) . '</title><link rel="icon" href="' . $e($favicon) . '"><style>' . $themeCss . 'body{font-family:Tahoma,system-ui,sans-serif;background:#f5f6f8;color:#111827;margin:0;padding:24px}' . $cbCss . '</style></head><body>';
}
?>
<div class="cb-wrap">
  <section class="cb-card">
    <?php if ($ok): ?>
      <div class="cb-ico cb-ico--ok" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg></div>
      <h1>سفارش شما با موفقیت ثبت شد</h1>
      <p class="cb-sub">پرداخت شما تایید شد و رسید سفارش در حساب کاربری شما ثبت گردید.</p>
    <?php elseif ($pending): ?>
      <div class="cb-ico cb-ico--wait" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div>
      <h1>پرداخت شما در حال بررسی خودکار است</h1>
      <p class="cb-sub"><?= $e($res['message'] ?? 'ارتباط با درگاه بانکی موقتاً برقرار نشد. نیازی به پرداخت مجدد نیست؛ سیستم به‌صورت خودکار وضعیت تراکنش را بررسی می‌کند.') ?></p>
    <?php else: ?>
      <div class="cb-ico cb-ico--err" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/></svg></div>
      <h1>پرداخت انجام نشد</h1>
      <p class="cb-sub"><?= $e($res['message'] ?? 'تراکنش توسط کاربر لغو شد یا ارتباط با درگاه بانکی برقرار نگردید.') ?></p>
    <?php endif; ?>

    <?php if ($ok && $order): ?>
      <div class="cb-summary-grid">
        <div class="cb-sum-item">
          <span class="cb-sum-lbl">شماره سفارش</span>
          <span class="cb-sum-val" dir="ltr">#<?= $e($order['order_number']) ?></span>
        </div>
        <div class="cb-sum-item">
          <span class="cb-sum-lbl">کد رهگیری بانکی</span>
          <span class="cb-sum-val" dir="ltr"><?= $e(!empty($order['gateway_ref_id']) ? $order['gateway_ref_id'] : ($authority ?: '—')) ?></span>
        </div>
        <div class="cb-sum-item">
          <span class="cb-sum-lbl">مبلغ پرداخت‌شده</span>
          <span class="cb-sum-val"><?= function_exists('fi_store_fmt_price') ? $e(fi_store_fmt_price((int)$order['total'])) : (number_format((int)$order['total']) . ' تومان') ?></span>
        </div>
      </div>

      <?php if (!empty($order['items']) && is_array($order['items'])): ?>
        <h2 class="cb-items-hd">خلاصه اقلام سفارش</h2>
        <div class="cb-items">
          <?php foreach ($order['items'] as $it): ?>
            <div class="cb-item">
              <div>
                <div class="cb-item-title"><?= $e($it['title'] ?? 'محصول') ?></div>
                <div class="cb-item-sub"><?= !empty($it['download_url']) ? 'آماده دانلود در حساب کاربری' : ('تعداد: ' . (int)($it['qty'] ?? 1)) ?></div>
                <?php if (!empty($it['download_url'])): ?>
                  <a class="cb-dl-link" href="<?= $e($it['download_url']) ?>">دانلود فایل</a>
                <?php endif; ?>
              </div>
              <div class="cb-item-price"><?= function_exists('fi_store_fmt_price') ? $e(fi_store_fmt_price((int)($it['line_total'] ?? $it['unit_price'] ?? 0))) : (number_format((int)($it['line_total'] ?? $it['unit_price'] ?? 0)) . ' تومان') ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    <?php elseif (!$ok && !$pending): ?>
      <div class="cb-fail-box">
        <div class="cb-fail-row">
          <span>شماره پیگیری تراکنش</span>
          <b dir="ltr"><?= $e($authority !== '' ? $authority : ($order['order_number'] ?? '—')) ?></b>
        </div>
        <div class="cb-fail-note">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
          <span>در صورتی که مبلغی از حساب بانکی شما کسر شده باشد، طبق قوانین شاپرک حداکثر تا ۷۲ ساعت آینده به صورت خودکار به حساب شما بازگردانده می‌شود.</span>
        </div>
      </div>
    <?php elseif ($pending && $order): ?>
      <div class="cb-fail-box">
        <div class="cb-fail-row" style="margin-bottom:0;padding-bottom:0;border-bottom:0">
          <span>شماره سفارش</span>
          <b dir="ltr">#<?= $e($order['order_number']) ?></b>
        </div>
      </div>
    <?php endif; ?>

    <div class="cb-divider"></div>
    <div class="cb-btns">
      <?php if ($ok || $pending): ?>
        <a class="cb-btn cb-btn--pri" href="/track"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="15" height="15"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg><span>پیگیری وضعیت سفارش</span></a>
        <a class="cb-btn cb-btn--sec" href="/account"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="15" height="15"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg><span>مشاهده و دانلود در حساب کاربری</span></a>
        <?php if ($ok && !empty($order['id'])): ?><a class="cb-btn cb-btn--sec" href="/modules/shop/invoice.php?id=<?= (int)$order['id'] ?>" target="_blank" rel="noopener">مشاهده فاکتور</a><?php endif; ?>
      <?php else: ?>
        <a class="cb-btn cb-btn--pri" href="/checkout"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="15" height="15"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg><span>تلاش مجدد برای پرداخت</span></a>
        <a class="cb-btn cb-btn--sec" href="/shop"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="15" height="15"><path d="m2 7 4.41-4.41A2 2 0 0 1 7.83 2h8.34a2 2 0 0 1 1.42.59L22 7"/><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><path d="M2 7h20"/></svg><span>بازگشت به فروشگاه</span></a>
      <?php endif; ?>
    </div>
  </section>
</div>
<?php
if (function_exists('fi_store_foot')) {
  fi_store_foot();
} else {
  echo '</body></html>';
}
