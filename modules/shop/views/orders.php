<?php
declare(strict_types=1);
// View: Shop Orders (Unified Design System v2)
?>
<section class="sh-pane<?= $activeTab === 'orders' ? ' active' : '' ?>" id="pane-orders">
  <div class="fi-card">
    <div class="fi-card-hd">
      <div>
        <h2 class="fi-card-title">مدیریت سفارش‌ها</h2>
        <p class="fi-card-sub">بررسی پرداخت‌ها، تغییر وضعیت ارسال، ثبت کد رهگیری و چاپ فاکتور</p>
      </div>
      <div class="fi-row-gap">
        <span class="fi-badge fi-badge--neutral"><?= $ordTotal ?> سفارش</span>
        <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/shop/api.php?action=orders_export_csv&amp;q=<?= urlencode($oq) ?>&amp;order_status=<?= urlencode($ostatus) ?>"><?= fi_icon('download', 14) ?><span>خروجی اکسل</span></a>
      </div>
    </div>

    <form method="get" class="fi-toolbar">
      <input type="hidden" name="tab" value="orders">
      <div class="fi-toolbar-group">
        <input type="search" name="oq" value="<?= $e($oq) ?>" class="fi-search" placeholder="جست‌وجو در شماره سفارش، نام یا موبایل…">
        <select name="ostatus" class="fi-input fi-prod-filter-sel" aria-label="فیلتر وضعیت سفارش">
          <option value="">همه وضعیت‌ها</option>
          <option value="pending_payment" <?= $ostatus === 'pending_payment' ? 'selected' : '' ?>>در انتظار پرداخت</option>
          <option value="verify_pending" <?= $ostatus === 'verify_pending' ? 'selected' : '' ?>>در انتظار تأیید نهایی درگاه</option>
          <option value="processing" <?= $ostatus === 'processing' ? 'selected' : '' ?>>در حال پردازش</option>
          <option value="shipped" <?= $ostatus === 'shipped' ? 'selected' : '' ?>>ارسال شده</option>
          <option value="completed" <?= $ostatus === 'completed' ? 'selected' : '' ?>>تکمیل شده</option>
          <option value="cancelled" <?= $ostatus === 'cancelled' ? 'selected' : '' ?>>لغو شده</option>
        </select>
        <button type="submit" class="fi-btn fi-btn--secondary">اعمال فیلتر</button>
      </div>
    </form>

    <?php if ($orders): ?>
    <div class="fi-ord-bulk" id="ordBulkBar">
      <label class="fi-toggle-row"><input type="checkbox" id="ordCheckAll"><span>انتخاب همه (<strong id="ordSelCount">0</strong>)</span></label>
      <div class="fi-row-gap">
        <select id="ordBulkStatus" class="fi-input fi-prod-filter-sel" aria-label="تغییر وضعیت گروهی">
          <option value="">تغییر وضعیت گروهی…</option>
          <option value="processing">در حال پردازش</option>
          <option value="shipped">ارسال شده</option>
          <option value="completed">تکمیل شده</option>
          <option value="cancelled">لغو شده</option>
        </select>
        <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="ordBulkApply">اعمال گروهی</button>
      </div>
    </div>
    <?php endif; ?>

    <?php if (!$orders): ?>
      <div class="fi-empty">
        <b>هنوز سفارشی ثبت نشده است</b>
        <p>به محض ثبت اولین سفارش در فروشگاه، جزئیات پرداخت و وضعیت ارسال اینجا نمایش داده می‌شود.</p>
      </div>
    <?php else: ?>
      <div class="fi-table-wrap">
        <table class="fi-table fi-zebra fi-mobile-cards">
          <thead>
            <tr>
              <th class="fi-col-chk"></th>
              <th>شماره سفارش</th>
              <th>مشتری</th>
              <th>مبلغ کل</th>
              <th>پرداخت / فیش</th>
              <th>وضعیت و رهگیری</th>
              <th>عملیات</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($orders as $o): ?>
              <tr>
                <td class="fi-mc-check" data-label="انتخاب"><input type="checkbox" class="ord-chk" value="<?= (int)$o['id'] ?>" aria-label="انتخاب سفارش"></td>
                <td class="fi-mc-title" data-label="شماره سفارش">
                  <div>
                    <b dir="ltr"><?= $e($o['order_number']) ?></b><br>
                    <small class="fi-ord-meta-sub"><?= $e(function_exists('fi_jalali_date') ? fi_jalali_date((string)$o['created_at']) : substr((string)$o['created_at'], 0, 16)) ?></small>
                  </div>
                </td>
                <td data-label="مشتری">
                  <div>
                    <?= $e($o['customer_name']) ?><br>
                    <a href="tel:<?= $e(preg_replace('/[^0-9+]/', '', (string)$o['customer_mobile'])) ?>" dir="ltr" class="fi-ord-tel"><?= $e($o['customer_mobile']) ?></a>
                  </div>
                </td>
                <td data-label="مبلغ کل"><b><?= $e($fmtPrice((int)$o['total'])) ?></b></td>
                <td data-label="پرداخت / فیش">
                  <div>
                    <?php
                    $pmLbl = ['card_to_card' => 'کارت به کارت', 'zarinpal' => 'زرین‌پال', 'zibal' => 'زیبال', 'cod' => 'پرداخت در محل', 'manual' => 'دستی'][(string)$o['payment_method']] ?? (string)$o['payment_method'];
                    $psLbl = ['paid' => 'پرداخت‌شده', 'verify_pending' => 'در انتظار تأیید نهایی', 'awaiting_verification' => 'در انتظار تأیید فیش', 'unpaid' => 'پرداخت‌نشده', 'pending' => 'در انتظار پرداخت', 'failed' => 'ناموفق', 'refunded' => 'بازپرداخت‌شده'][(string)$o['payment_status']] ?? (string)$o['payment_status'];
                    ?><span class="fi-badge <?= $o['payment_status'] === 'paid' ? 'fi-badge--ok' : 'fi-badge--warn' ?>"><?= $e($pmLbl) ?> · <?= $e($psLbl) ?></span>
                    <?php if (!empty($o['has_receipt'])): ?>
                      <br><a href="/modules/shop/api.php?action=receipt_image&order_id=<?= (int)$o['id'] ?>" target="_blank" rel="noopener" class="fi-ord-tel">مشاهده فیش واریزی ↗</a>
                    <?php endif; ?>
                  </div>
                </td>
                <td data-label="وضعیت و رهگیری">
                  <div>
                    <select class="fi-input ord-status-sel" data-id="<?= (int)$o['id'] ?>" aria-label="وضعیت سفارش">
                      <?php foreach (['pending_payment' => 'در انتظار پرداخت', 'verify_pending' => 'در انتظار تأیید نهایی درگاه', 'processing' => 'در حال پردازش', 'shipped' => 'ارسال شده', 'completed' => 'تکمیل شده', 'cancelled' => 'لغو شده (بازگشت موجودی)'] as $sk => $sl): ?>
                        <option value="<?= $e($sk) ?>" <?= $o['order_status'] === $sk ? 'selected' : '' ?>><?= $e($sl) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <div class="fi-ord-track-row">
                      <input type="text" class="fi-input fi-ord-track-inp ord-track-inp" data-id="<?= (int)$o['id'] ?>" value="<?= $e($o['tracking_code'] ?? '') ?>" placeholder="کد رهگیری پستی" dir="ltr">
                      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm ord-track-save" data-id="<?= (int)$o['id'] ?>">ثبت</button>
                    </div>
                  </div>
                </td>
                <td class="fi-mc-actions" data-label="عملیات">
                  <div class="fi-row-actions">
                    <?php if ($o['payment_status'] !== 'paid'): ?>
                      <button type="button" class="fi-btn fi-btn--primary fi-btn--sm approve-ord-btn" data-id="<?= (int)$o['id'] ?>">تأیید پرداخت</button>
                    <?php endif; ?>
                    <?php if ($o['order_status'] === 'processing' || $o['order_status'] === 'pending_payment' || $o['order_status'] === 'verify_pending'): ?>
                      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm ord-quick-status" data-id="<?= (int)$o['id'] ?>" data-status="shipped">ارسال شد ✓</button>
                    <?php elseif ($o['order_status'] === 'shipped'): ?>
                      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm ord-quick-status" data-id="<?= (int)$o['id'] ?>" data-status="completed">تکمیل سفارش ✓</button>
                    <?php endif; ?>
                    <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/shop/invoice.php?id=<?= (int)$o['id'] ?>" target="_blank" rel="noopener">فاکتور</a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($ordTotalPages > 1): ?>
        <div class="fi-toolbar fi-mt-sm">
          <span class="fi-help">صفحه <?= $opage ?> از <?= $ordTotalPages ?> (کل: <?= $ordTotal ?>)</span>
          <div class="fi-row-gap">
            <?php if ($opage > 1): ?><a class="fi-btn fi-btn--secondary fi-btn--sm" href="?tab=orders&amp;oq=<?= urlencode($oq) ?>&amp;ostatus=<?= urlencode($ostatus) ?>&amp;opage=<?= $opage - 1 ?>">قبلی</a><?php endif; ?>
            <?php if ($opage < $ordTotalPages): ?><a class="fi-btn fi-btn--secondary fi-btn--sm" href="?tab=orders&amp;oq=<?= urlencode($oq) ?>&amp;ostatus=<?= urlencode($ostatus) ?>&amp;opage=<?= $opage + 1 ?>">بعدی</a><?php endif; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
<?php if ($orders): ?>
<script nonce="<?= fi_csp_nonce() ?>">
(() => {
  const bar = document.getElementById('ordBulkBar');
  const cnt = document.getElementById('ordSelCount');
  if (!bar) return;
  const syncOrdBulk = () => {
    const n = document.querySelectorAll('.ord-chk:checked').length;
    if (cnt) cnt.textContent = String(n);
    bar.classList.toggle('is-active', n > 0);
  };
  document.addEventListener('change', (ev) => {
    if (ev.target && (ev.target.classList?.contains('ord-chk') || ev.target.id === 'ordCheckAll')) {
      setTimeout(syncOrdBulk, 0);
    }
  });
  syncOrdBulk();
})();
</script>
<?php endif; ?>
</section>
