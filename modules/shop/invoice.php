<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('shop', 'public', FASTILIE_ROOT);
require_once dirname(__DIR__, 2) . '/admin/layout.php';
require_once __DIR__ . '/orders-core.php';

fi_start_session();
$id = (int)($_GET['id'] ?? 0);
$num = trim((string)($_GET['order'] ?? ''));
$order = $id > 0 ? fi_shop_order_find($id, false, FASTILIE_ROOT) : ($num !== '' ? fi_shop_order_find($num, false, FASTILIE_ROOT) : null);

if ($order === null) {
  http_response_code(404);
  exit('سفارش پیدا نشد.');
}

// IDOR protection: only admins with 'orders' perm OR the logged-in customer who owns this order
$isAdminAllowed = fi_logged_in() && fi_admin_can('orders');
$uid = function_exists('fi_users_current_id') ? (string)(fi_users_current_id() ?? '') : '';
$isOwnerCustomer = $uid !== '' && $order['user_id'] !== '' && hash_equals($order['user_id'], $uid);

if (!$isAdminAllowed && !$isOwnerCustomer) {
  http_response_code(403);
  header('Content-Type: text/plain; charset=utf-8');
  exit('شما اجازه مشاهده این فاکتور را ندارید.');
}
fi_admin_send_security_headers();

header('Cache-Control: private, no-store');
header('Content-Type: text/html; charset=utf-8');
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$seller = function_exists('fi_shop_settings_read') ? fi_shop_settings_read(FASTILIE_ROOT) : [];
$payLabels = [
  'zarinpal' => 'درگاه زرین‌پال',
  'zibal' => 'درگاه زیبال',
  'card_to_card' => 'کارت‌به‌کارت',
  'cod' => 'پرداخت در محل',
];
$payStatusLabels = [
  'pending' => 'در انتظار پرداخت',
  'awaiting_verification' => 'در انتظار تأیید فیش',
  'paid' => 'پرداخت شده',
  'failed' => 'ناموفق',
  'refunded' => 'مسترد شده',
];
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>فاکتور سفارش <?= $e($order['order_number']) ?></title>
  <link rel="stylesheet" href="/assets/fi-tokens.css?v=<?= rawurlencode(defined('FASTILIE_VERSION') ? FASTILIE_VERSION : '0.9.7.3') ?>">
  <style>
    *{box-sizing:border-box}
    body{font-family:var(--fi-font);background:var(--fi-bg);color:var(--fi-text);margin:0;padding:var(--fi-space-6)}
    .inv{max-width:820px;margin:0 auto;background:var(--fi-surface);border:1px solid var(--fi-border);border-radius:var(--fi-radius-md);padding:var(--fi-space-6);box-shadow:var(--fi-shadow-sm)}
    .head{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid var(--fi-border);padding-bottom:var(--fi-space-4);margin-bottom:var(--fi-space-4);gap:var(--fi-space-4)}
    .head h1{margin:0;font-size:var(--fi-text-xl);font-weight:var(--fi-weight-bold);color:var(--fi-text)}
    .grid{display:grid;grid-template-columns:1fr 1fr;gap:var(--fi-space-3);margin-bottom:var(--fi-space-4);font-size:var(--fi-text-base);line-height:var(--fi-leading-relaxed)}
    .box{background:var(--fi-surface-alt);border:1px solid var(--fi-border);border-radius:var(--fi-radius-sm);padding:var(--fi-space-3) var(--fi-space-4)}
    table{width:100%;border-collapse:collapse;font-size:var(--fi-text-base);margin-bottom:var(--fi-space-4)}
    th,td{padding:var(--fi-space-2) var(--fi-space-3);border:1px solid var(--fi-border);text-align:right}
    th{background:var(--fi-surface-alt);font-weight:var(--fi-weight-bold);color:var(--fi-text)}
    .totals{max-width:340px;margin-right:auto;font-size:var(--fi-text-base)}
    .totals div{display:flex;justify-content:space-between;padding:var(--fi-space-2) 0;border-bottom:1px dashed var(--fi-border)}
    .totals .grand{font-size:var(--fi-text-md);font-weight:var(--fi-weight-bold);border-bottom:0;padding-top:var(--fi-space-3)}
    .no-print{display:flex;gap:var(--fi-space-2);margin-bottom:var(--fi-space-4);justify-content:flex-end}
    .btn{border:0;border-radius:var(--fi-radius-sm);padding:var(--fi-space-2) var(--fi-space-4);background:var(--fi-primary);color:#fff;font:inherit;font-size:var(--fi-text-base);font-weight:var(--fi-weight-bold);cursor:pointer;text-decoration:none}
    .btn:hover{background:var(--fi-primary-hover)}
    @media (max-width:640px){.grid{grid-template-columns:1fr}}
    @media (prefers-color-scheme: dark){:root{color-scheme:dark;--fi-bg:#0f111a;--fi-surface:#171a26;--fi-surface-alt:#1e2233;--fi-border:#2a3045;--fi-text:#edf0f8;--fi-muted:#9aa2bc;--fi-primary:#8468f5;--fi-primary-hover:#9880ff}}
    @media print{:root{color-scheme:light;--fi-bg:#fff;--fi-surface:#fff;--fi-surface-alt:#f8f9fb;--fi-border:#d1d5db;--fi-text:#111827;--fi-muted:#4b5563}body{background:#fff;color:#111827;padding:0}.inv{border:0;border-radius:0;box-shadow:none;padding:0}.no-print{display:none}}
  </style>
</head>
<body>
  <div class="inv">
    <div class="no-print">
      <button type="button" class="btn" id="fiPrintInvoiceBtn">چاپ / ذخیره PDF فاکتور</button>
    </div>
    <div class="head">
      <div>
        <h1>فاکتور فروش</h1>
        <div style="font-size:var(--fi-text-sm);color:var(--fi-muted);margin-top:var(--fi-space-1)">تاریخ ثبت: <?= $e(function_exists('fi_jalali_date') ? fi_jalali_date((string)$order['created_at']) : substr((string)$order['created_at'], 0, 16)) ?></div>
      </div>
      <div style="text-align:left;font-size:13px">
        <div>شماره سفارش: <b dir="ltr"><?= $e($order['order_number']) ?></b></div>
        <div>وضعیت پرداخت: <b><?= $e($payStatusLabels[$order['payment_status']] ?? $order['payment_status']) ?></b></div>
      </div>
    </div>

    <?php if (!empty($seller['seller_name']) || !empty($seller['seller_phone']) || !empty($seller['seller_economic_code']) || !empty($seller['seller_address'])): ?>
      <div class="box" style="margin-bottom:14px;font-size:13px;line-height:1.8">
        <b>مشخصات فروشنده</b><br>
        <?php if (!empty($seller['seller_name'])): ?>فروشنده: <b><?= $e($seller['seller_name']) ?></b> &nbsp;|&nbsp; <?php endif; ?>
        <?php if (!empty($seller['seller_economic_code'])): ?>کد اقتصادی/شناسه ملی: <span dir="ltr"><?= $e($seller['seller_economic_code']) ?></span> &nbsp;|&nbsp; <?php endif; ?>
        <?php if (!empty($seller['seller_phone'])): ?>تلفن: <span dir="ltr"><?= $e($seller['seller_phone']) ?></span><br><?php endif; ?>
        <?php if (!empty($seller['seller_address'])): ?>نشانی: <?= $e($seller['seller_address']) ?><?php endif; ?>
        <?php if (!empty($seller['seller_postal_code'])): ?> — کد پستی: <span dir="ltr"><?= $e($seller['seller_postal_code']) ?></span><?php endif; ?>
      </div>
    <?php endif; ?>
    <div class="grid">
      <div class="box">
        <b>مشخصات خریدار</b><br>
        نام: <?= $e($order['customer_name']) ?><br>
        موبایل: <span dir="ltr"><?= $e($order['customer_mobile']) ?></span><br>
        <?php if ($order['customer_email'] !== ''): ?>ایمیل: <span dir="ltr"><?= $e($order['customer_email']) ?></span><br><?php endif; ?>
        <?php if (!empty($order['shipping_province'])): ?>استان: <?= $e($order['shipping_province']) ?><br><?php endif; ?>
        <?php if ($order['shipping_address'] !== ''): ?>آدرس: <?= $e($order['shipping_address']) ?><?php endif; ?>
        <?php if ($order['postal_code'] !== ''): ?><br>کد پستی: <span dir="ltr"><?= $e($order['postal_code']) ?></span><?php endif; ?>
      </div>
      <div class="box">
        <b>اطلاعات ارسال و پرداخت</b><br>
        روش پرداخت: <?= $e($payLabels[$order['payment_method']] ?? $order['payment_method']) ?><br>
        <?php if ($order['shipping_title'] !== ''): ?>روش ارسال: <?= $e($order['shipping_title']) ?><br><?php endif; ?>
        <?php if (!empty($order['total_weight_grams'])): ?>وزن کل مرسوله: <?= number_format((int)$order['total_weight_grams']) ?> گرم<br><?php endif; ?>
        <?php if (!empty($order['tracking_code'])): ?>کد رهگیری پستی: <b dir="ltr"><?= $e($order['tracking_code']) ?></b><br><?php endif; ?>
        <?php if ($order['gateway_ref_id'] !== ''): ?>کد رهگیری بانکی: <span dir="ltr"><?= $e($order['gateway_ref_id']) ?></span><br><?php endif; ?>
        <?php if ($order['note'] !== ''): ?>یادداشت: <?= $e($order['note']) ?><?php endif; ?>
      </div>
    </div>

    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>شرح کالا</th>
          <th>تعداد</th>
          <th>قیمت واحد (تومان)</th>
          <th>مبلغ کل (تومان)</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($order['items'] as $idx => $it): ?>
          <tr>
            <td><?= $idx + 1 ?></td>
            <td>
              <?= $e($it['title']) ?>
              <?php if ($it['variant_title'] !== ''): ?><small style="color:#666"> (<?= $e($it['variant_title']) ?>)</small><?php endif; ?>
            </td>
            <td><?= (int)$it['qty'] ?></td>
            <td><?= number_format((int)$it['unit_price']) ?></td>
            <td><?= number_format((int)$it['line_total']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <div class="totals">
      <div><span>جمع اقلام</span><span><?= number_format((int)$order['subtotal']) ?> تومان</span></div>
      <?php if ((int)$order['discount'] > 0): ?>
        <div><span>تخفیف (<?= $e($order['coupon_code']) ?>)</span><span>-<?= number_format((int)$order['discount']) ?> تومان</span></div>
      <?php endif; ?>
      <div><span>هزینه ارسال</span><span><?= number_format((int)$order['shipping_cost']) ?> تومان</span></div>
      <?php if ((int)($order['tax'] ?? 0) > 0): ?>
        <div><span><?= $e($order['tax_label'] ?: 'مالیات بر ارزش افزوده') ?> (<?= $e((string)$order['tax_rate']) ?>%<?= !empty($order['tax_included']) ? ' — مشمول در قیمت' : '' ?>)</span><span><?= number_format((int)$order['tax']) ?> تومان</span></div>
      <?php endif; ?>
      <div class="grand"><span>مبلغ قابل پرداخت</span><span><?= number_format((int)$order['total']) ?> تومان</span></div>
    </div>
  </div>
<script nonce="<?= fi_csp_nonce() ?>">document.getElementById('fiPrintInvoiceBtn')?.addEventListener('click', () => window.print());</script>
</body>
</html>
