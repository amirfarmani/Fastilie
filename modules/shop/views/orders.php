<?php
declare(strict_types=1);
// View: Shop Orders (Designer Edition v4.2 — Orders List + Order Detail View + 2-Column Split Status/Tracking Modal)
$orderStatusLabels = [
  'pending_payment' => 'در انتظار پرداخت',
  'verify_pending' => 'در انتظار تأیید نهایی درگاه',
  'processing' => 'در حال پردازش',
  'shipped' => 'در حال ارسال',
  'completed' => 'تحویل‌شده',
  'cancelled' => 'لغو شده',
  'needs_refund' => 'نیازمند استرداد',
];
$payMethodLabels = [
  'card_to_card' => 'کارت به کارت',
  'zarinpal' => 'زرین‌پال',
  'zibal' => 'زیبال',
  'cod' => 'پرداخت در محل',
  'manual' => 'دستی',
];
$payStatusLabels = [
  'paid' => 'پرداخت‌شده',
  'verify_pending' => 'در انتظار تأیید نهایی',
  'awaiting_verification' => 'در انتظار تأیید فیش',
  'unpaid' => 'پرداخت‌نشده',
  'pending' => 'در انتظار پرداخت',
  'failed' => 'ناموفق',
  'refunded' => 'بازپرداخت‌شده',
];
?>
<section class="sh-pane<?= $activeTab === 'orders' ? ' active' : '' ?>" id="pane-orders">
  <?php if ($orderDetail):
    $od = $orderDetail;
    $odSt = (string)($od['order_status'] ?? 'pending_payment');
    $odPaySt = (string)($od['payment_status'] ?? 'pending');
    $odStLbl = $orderStatusLabels[$odSt] ?? $odSt;
    $odPayLbl = $payStatusLabels[$odPaySt] ?? $odPaySt;
    $odPmLbl = $payMethodLabels[(string)($od['payment_method'] ?? '')] ?? (string)($od['payment_method'] ?? '');
    $odDate = function_exists('fi_jalali_date') ? fi_jalali_date((string)($od['created_at'] ?? '')) : substr((string)($od['created_at'] ?? ''), 0, 16);
    $odPaidDate = !empty($od['paid_at']) ? (function_exists('fi_jalali_date') ? fi_jalali_date((string)$od['paid_at']) : substr((string)$od['paid_at'], 0, 16)) : '';
    $odUpdDate = !empty($od['updated_at']) ? (function_exists('fi_jalali_date') ? fi_jalali_date((string)$od['updated_at']) : substr((string)$od['updated_at'], 0, 16)) : $odDate;
    $odItems = is_array($od['items'] ?? null) ? $od['items'] : [];
    $odAddr = trim(implode('، ', array_filter([(string)($od['province'] ?? ''), (string)($od['city'] ?? ''), (string)($od['address'] ?? '')])));
    $odJson = htmlspecialchars(json_encode([
      'id' => (int)$od['id'],
      'order_number' => (string)$od['order_number'],
      'order_status' => $odSt,
      'order_status_label' => $odStLbl,
      'tracking_code' => (string)($od['tracking_code'] ?? ''),
      'customer_name' => (string)($od['customer_name'] ?? ''),
      'customer_mobile' => (string)($od['customer_mobile'] ?? ''),
      'address' => $odAddr,
      'shipping_title' => (string)($od['shipping_title'] ?? ''),
    ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
    $custInitial = mb_substr(trim((string)($od['customer_name'] ?? 'م')), 0, 1) ?: 'م';
  ?>
    <div class="fi-stack-md">
      <div class="fi-toolbar fi-m-0">
        <div>
          <div class="fi-help fi-mb-sm">
            <a href="/modules/shop/admin.php?tab=orders">← بازگشت به سفارش‌ها</a> / <span dir="ltr"><?= $e($od['order_number']) ?></span>
          </div>
          <div class="fi-row-gap">
            <h2 class="fi-card-title">سفارش <span dir="ltr">#<?= $e($od['order_number']) ?></span></h2>
            <span class="fi-badge <?= $odSt === 'completed' ? 'fi-badge--ok' : ($odSt === 'cancelled' ? 'fi-badge--danger' : 'fi-badge--warn') ?>"><?= $e($odStLbl) ?></span>
            <span class="fi-badge <?= $odPaySt === 'paid' ? 'fi-badge--ok' : 'fi-badge--warn' ?>"><?= $e($odPayLbl) ?></span>
          </div>
          <p class="fi-card-sub">ثبت‌شده در <?= $e($odDate) ?> · خریدار: <?= $e($od['customer_name']) ?> · <?= $e($odPmLbl) ?></p>
        </div>
        <div class="fi-row-actions">
          <a class="fi-btn fi-btn--secondary" href="/modules/shop/invoice.php?id=<?= (int)$od['id'] ?>" target="_blank" rel="noopener"><?= fi_icon('file-text', 15) ?><span>مشاهده فاکتور</span></a>
          <?php if ($odPaySt !== 'paid'): ?>
            <button type="button" class="fi-btn fi-btn--secondary approve-ord-btn" data-id="<?= (int)$od['id'] ?>">تأیید پرداخت</button>
          <?php endif; ?>
          <button type="button" class="fi-btn fi-btn--primary open-ord-modal-btn" data-order="<?= $odJson ?>"><?= fi_icon('edit-3', 15) ?><span>تغییر وضعیت و کد رهگیری</span></button>
        </div>
      </div>

      <div class="fi-detail-grid">
        <!-- Right: Order Items & Totals -->
        <div class="fi-card fi-stack-sm">
          <div class="fi-card-hd fi-m-0">
            <h3 class="fi-card-title">اقلام سفارش</h3>
            <span class="fi-badge fi-badge--neutral"><?= count($odItems) ?> کالا</span>
          </div>
          <div class="fi-table-wrap">
            <table class="fi-table">
              <thead>
                <tr>
                  <th>محصول</th>
                  <th>قیمت واحد</th>
                  <th>تعداد</th>
                  <th>جمع</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($odItems as $it): ?>
                  <tr>
                    <td>
                      <div class="fi-cell-title"><?= $e($it['title'] ?? 'کالا') ?></div>
                      <?php if (!empty($it['variant_label'])): ?>
                        <div class="fi-muted-xs"><?= $e($it['variant_label']) ?></div>
                      <?php endif; ?>
                    </td>
                    <td><?= $e($fmtPrice((int)($it['unit_price'] ?? 0))) ?></td>
                    <td><?= (int)($it['qty'] ?? 1) ?> عدد</td>
                    <td><b><?= $e($fmtPrice((int)($it['line_total'] ?? ((int)($it['unit_price'] ?? 0) * (int)($it['qty'] ?? 1))))) ?></b></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <div class="fi-switch-list">
            <div class="fi-switch-item">
              <span class="fi-cell-muted">جمع اقلام</span>
              <span><?= $e($fmtPrice((int)($od['subtotal'] ?? 0))) ?></span>
            </div>
            <?php if ((int)($od['discount'] ?? 0) > 0): ?>
              <div class="fi-switch-item">
                <span class="fi-cell-muted">تخفیف <?= !empty($od['coupon_code']) ? '(' . $e($od['coupon_code']) . ')' : '' ?></span>
                <span>− <?= $e($fmtPrice((int)$od['discount'])) ?></span>
              </div>
            <?php endif; ?>
            <div class="fi-switch-item">
              <span class="fi-cell-muted">هزینه ارسال <?= !empty($od['shipping_title']) ? '(' . $e($od['shipping_title']) . ')' : '' ?></span>
              <span><?= $e($fmtPrice((int)($od['shipping_cost'] ?? 0))) ?></span>
            </div>
            <?php if ((int)($od['tax_amount'] ?? 0) > 0): ?>
              <div class="fi-switch-item">
                <span class="fi-cell-muted">مالیات</span>
                <span><?= $e($fmtPrice((int)$od['tax_amount'])) ?></span>
              </div>
            <?php endif; ?>
            <div class="fi-switch-item">
              <strong>مبلغ کل سفارش</strong>
              <strong><?= $e($fmtPrice((int)($od['total'] ?? 0))) ?></strong>
            </div>
          </div>

          <?php if (!empty($od['has_receipt'])): ?>
            <div class="fi-subpanel fi-flex-between">
              <div>
                <strong>فیش واریزی کارت‌به‌کارت</strong>
                <?php if (!empty($od['receipt_note'])): ?><p class="fi-muted-sm fi-m-0"><?= $e($od['receipt_note']) ?></p><?php endif; ?>
              </div>
              <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/shop/api.php?action=receipt_image&amp;order_id=<?= (int)$od['id'] ?>" target="_blank" rel="noopener">مشاهده فیش ↗</a>
            </div>
          <?php endif; ?>
        </div>

        <!-- Left: Buyer Info, Address, Tracking & Timeline -->
        <aside class="fi-card fi-stack-sm">
          <div class="fi-card-hd fi-m-0">
            <h3 class="fi-card-title">اطلاعات خریدار</h3>
            <?php if (!empty($od['user_id'])): ?>
              <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/users/admin.php?view=<?= $e(rawurlencode((string)$od['user_id'])) ?>">پروفایل</a>
            <?php endif; ?>
          </div>
          <div class="fi-row-gap">
            <div class="fi-logo-preview" aria-hidden="true"><?= $e($custInitial) ?></div>
            <div>
              <div class="fi-cell-title"><?= $e($od['customer_name'] ?? '—') ?></div>
              <a href="tel:<?= $e(preg_replace('/[^0-9+]/', '', (string)($od['customer_mobile'] ?? ''))) ?>" dir="ltr" class="fi-ord-tel"><?= $e($od['customer_mobile'] ?? '—') ?></a>
              <?php if (!empty($od['customer_email'])): ?>
                <div class="fi-muted-xs" dir="ltr"><?= $e($od['customer_email']) ?></div>
              <?php endif; ?>
            </div>
          </div>

          <div class="fi-switch-list">
            <div class="fi-switch-item">
              <div class="fi-switch-meta">
                <span>نشانی تحویل</span>
                <strong><?= $e($odAddr !== '' ? $odAddr : 'ثبت نشده (سفارش دیجیتال یا حضوری)') ?></strong>
                <?php if (!empty($od['postal_code'])): ?><span dir="ltr">کد پستی: <?= $e($od['postal_code']) ?></span><?php endif; ?>
              </div>
            </div>
            <div class="fi-switch-item">
              <div class="fi-switch-meta">
                <span>کد رهگیری پستی</span>
                <strong dir="ltr"><?= !empty($od['tracking_code']) ? $e($od['tracking_code']) : 'ثبت نشده' ?></strong>
              </div>
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm open-ord-modal-btn" data-order="<?= $odJson ?>">ویرایش</button>
            </div>
          </div>

          <div>
            <strong class="fi-card-title">روند سفارش</strong>
            <div class="fi-timeline">
              <div class="fi-timeline-item is-current">
                <span><span class="fi-timeline-dot"></span><?= $e($odStLbl) ?></span>
                <small><?= $e($odUpdDate) ?></small>
              </div>
              <?php if ($odPaySt === 'paid'): ?>
                <div class="fi-timeline-item">
                  <span><span class="fi-timeline-dot"></span>تأیید پرداخت (<?= $e($odPmLbl) ?>)</span>
                  <small><?= $e($odPaidDate ?: $odDate) ?></small>
                </div>
              <?php endif; ?>
              <div class="fi-timeline-item">
                <span><span class="fi-timeline-dot"></span>ثبت سفارش در سایت</span>
                <small><?= $e($odDate) ?></small>
              </div>
            </div>
          </div>
        </aside>
      </div>
    </div>
  <?php else: ?>
    <div class="fi-kpi-strip">
      <div class="fi-kpi-tile">
        <span class="fi-kpi-label">در انتظار تأیید و ارسال</span>
        <div class="fi-kpi-row">
          <strong class="fi-kpi-val"><?= (int)$ordPendingCount ?> سفارش</strong>
          <span class="fi-badge <?= $ordPendingCount > 0 ? 'fi-badge--warn' : 'fi-badge--neutral' ?>">اقدام فوری</span>
        </div>
      </div>
      <div class="fi-kpi-tile">
        <span class="fi-kpi-label">ارسال‌شده امروز</span>
        <div class="fi-kpi-row">
          <strong class="fi-kpi-val"><?= (int)$ordShippedToday ?> سفارش</strong>
          <span class="fi-badge fi-badge--neutral">پست پیشتاز</span>
        </div>
      </div>
      <div class="fi-kpi-tile">
        <span class="fi-kpi-label">تکمیل‌شده این هفته</span>
        <div class="fi-kpi-row">
          <strong class="fi-kpi-val"><?= (int)$ordCompletedWeek ?> سفارش</strong>
          <span class="fi-badge fi-badge--ok">تحویل موفق</span>
        </div>
      </div>
    </div>

    <div class="fi-card">
      <div class="fi-seg-toolbar">
        <div class="fi-seg-pills" role="group" aria-label="فیلتر وضعیت سفارش‌ها">
          <a class="fi-seg-pill<?= $ostatus === '' ? ' active' : '' ?>" href="?tab=orders<?= $oq !== '' ? '&amp;oq=' . urlencode($oq) : '' ?>">همه سفارش‌ها</a>
          <a class="fi-seg-pill<?= $ostatus === 'pending_action' ? ' active' : '' ?>" href="?tab=orders&amp;ostatus=pending_action<?= $oq !== '' ? '&amp;oq=' . urlencode($oq) : '' ?>">در انتظار اقدام (<?= (int)$ordPendingCount ?>)</a>
          <a class="fi-seg-pill<?= $ostatus === 'shipped' ? ' active' : '' ?>" href="?tab=orders&amp;ostatus=shipped<?= $oq !== '' ? '&amp;oq=' . urlencode($oq) : '' ?>">ارسال‌شده</a>
          <a class="fi-seg-pill<?= $ostatus === 'completed' ? ' active' : '' ?>" href="?tab=orders&amp;ostatus=completed<?= $oq !== '' ? '&amp;oq=' . urlencode($oq) : '' ?>">تکمیل‌شده</a>
        </div>
        <div class="fi-row-gap">
          <form method="get" class="fi-pill-search">
            <input type="hidden" name="tab" value="orders">
            <?php if ($ostatus !== ''): ?><input type="hidden" name="ostatus" value="<?= $e($ostatus) ?>"><?php endif; ?>
            <?= fi_icon('search', 15) ?>
            <input type="search" name="oq" value="<?= $e($oq) ?>" class="fi-search" placeholder="جستجوی کد سفارش یا نام مشتری…">
          </form>
          <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/shop/api.php?action=orders_export_csv&amp;q=<?= urlencode($oq) ?>&amp;order_status=<?= urlencode($ostatus) ?>"><?= fi_icon('download', 14) ?><span>خروجی اکسل</span></a>
        </div>
      </div>

      <?php if ($orders): ?>
      <div class="fi-ord-bulk" id="ordBulkBar">
        <label class="fi-toggle-row"><input type="checkbox" id="ordCheckAll"><span>انتخاب همه (<strong id="ordSelCount">0</strong>)</span></label>
        <div class="fi-row-gap">
          <select id="ordBulkStatus" class="fi-input fi-prod-filter-sel" aria-label="تغییر وضعیت گروهی">
            <option value="">تغییر وضعیت گروهی…</option>
            <option value="processing">در حال پردازش</option>
            <option value="shipped">در حال ارسال</option>
            <option value="completed">تحویل‌شده</option>
            <option value="cancelled">لغو شده</option>
          </select>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="ordBulkApply">اعمال گروهی</button>
        </div>
      </div>
      <?php endif; ?>

      <?php if (!$orders): ?>
        <div class="fi-empty">
          <b>هنوز سفارشی ثبت نشده است</b>
        </div>
      <?php else: ?>
        <div class="fi-table-wrap">
          <table class="fi-table fi-zebra fi-mobile-cards">
            <thead>
              <tr>
                <th class="fi-col-chk"></th>
                <th>کد سفارش</th>
                <th>مشتری</th>
                <th>تاریخ ثبت</th>
                <th>مبلغ کل</th>
                <th>وضعیت</th>
                <th class="fi-col-actions">عملیات</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($orders as $o):
                $oSt = (string)($o['order_status'] ?? 'pending_payment');
                $oStLbl = $orderStatusLabels[$oSt] ?? $oSt;
                $oAddr = trim(implode('، ', array_filter([(string)($o['province'] ?? ''), (string)($o['city'] ?? ''), (string)($o['address'] ?? '')])));
                $oJson = htmlspecialchars(json_encode([
                  'id' => (int)$o['id'],
                  'order_number' => (string)$o['order_number'],
                  'order_status' => $oSt,
                  'order_status_label' => $oStLbl,
                  'tracking_code' => (string)($o['tracking_code'] ?? ''),
                  'customer_name' => (string)$o['customer_name'],
                  'customer_mobile' => (string)$o['customer_mobile'],
                  'address' => $oAddr,
                  'shipping_title' => (string)($o['shipping_title'] ?? ''),
                ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                $oItems = is_array($o['items'] ?? null) ? $o['items'] : [];
                $firstItemTitle = !empty($oItems[0]['title']) ? (string)$oItems[0]['title'] : (string)($o['customer_mobile'] ?? '');
                if (count($oItems) > 1) $firstItemTitle .= ' (+' . (count($oItems) - 1) . ')';
                $oDateStr = function_exists('fi_jalali_date') ? trim(explode('—', fi_jalali_date((string)$o['created_at']))[0]) : substr((string)$o['created_at'], 0, 10);
                $badgeCls = $oSt === 'completed' ? 'fi-badge--ok' : ($oSt === 'cancelled' ? 'fi-badge--danger' : ($oSt === 'shipped' ? 'fi-badge--neutral' : 'fi-badge--warn'));
              ?>
                <tr>
                  <td class="fi-mc-check" data-label="انتخاب"><input type="checkbox" class="ord-chk" value="<?= (int)$o['id'] ?>" aria-label="انتخاب سفارش"></td>
                  <td class="fi-mc-title" data-label="کد سفارش">
                    <a href="/modules/shop/admin.php?tab=orders&amp;order_id=<?= (int)$o['id'] ?>"><b dir="ltr"><?= $e($o['order_number']) ?></b></a>
                  </td>
                  <td data-label="مشتری">
                    <div class="fi-cell-title"><?= $e($o['customer_name']) ?></div>
                    <div class="fi-muted-xs"><?= $e($firstItemTitle) ?></div>
                  </td>
                  <td data-label="تاریخ ثبت" class="fi-cell-muted fi-nowrap"><?= $e($oDateStr) ?></td>
                  <td data-label="مبلغ کل" class="fi-nowrap"><b><?= $e($fmtPrice((int)$o['total'])) ?></b></td>
                  <td data-label="وضعیت">
                    <span class="fi-badge <?= $badgeCls ?>"><?= $e($oStLbl) ?></span>
                    <?php if (!empty($o['has_receipt'])): ?>
                      <div class="fi-muted-xs"><a href="/modules/shop/api.php?action=receipt_image&amp;order_id=<?= (int)$o['id'] ?>" target="_blank" rel="noopener">فیش واریزی ↗</a></div>
                    <?php endif; ?>
                  </td>
                  <td class="fi-mc-actions" data-label="عملیات">
                    <div class="fi-row-actions">
                      <a class="fi-btn fi-btn--ghost fi-btn--sm" href="/modules/shop/admin.php?tab=orders&amp;order_id=<?= (int)$o['id'] ?>">جزئیات</a>
                      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm open-ord-modal-btn" data-order="<?= $oJson ?>">وضعیت</button>
                      <?php if ($o['payment_status'] !== 'paid'): ?>
                        <button type="button" class="fi-btn fi-btn--primary fi-btn--sm approve-ord-btn" data-id="<?= (int)$o['id'] ?>">تأیید پرداخت</button>
                      <?php endif; ?>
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
  <?php endif; ?>

  <!-- 2-Column Split Modal: Order Status & Tracking Update -->
  <div class="fi-modal-split-backdrop" id="orderStatusModal" role="dialog" aria-modal="true" aria-labelledby="ordModalTitle">
    <form id="orderStatusModalForm" class="fi-modal-split">
      <input type="hidden" name="order_id" id="omOrderId" value="0">
      <div class="fi-modal-split-hd">
        <div>
          <div class="fi-modal-split-title-row">
            <h3 id="ordModalTitle">تغییر وضعیت و کد رهگیری</h3>
            <span class="fi-badge fi-badge--neutral fi-dir-ltr" id="omOrderBadge" dir="ltr">—</span>
          </div>
          <p id="omOrderSub">وضعیت سفارش و کد رهگیری پستی را به‌روزرسانی کنید.</p>
        </div>
        <button type="button" class="fi-btn fi-btn--secondary fi-modal-split-close" id="closeOrdModalBtn" aria-label="بستن">×</button>
      </div>
      <div class="fi-modal-split-body">
        <div class="fi-modal-split-main">
          <div class="fi-grid-2">
            <label class="fi-field fi-m-0">
              <span>وضعیت سفارش</span>
              <select name="order_status" id="omOrderStatus" class="fi-input">
                <option value="pending_payment">در انتظار پرداخت</option>
                <option value="verify_pending">در انتظار تأیید نهایی درگاه</option>
                <option value="processing">در حال پردازش</option>
                <option value="shipped">در حال ارسال</option>
                <option value="completed">تحویل‌شده</option>
                <option value="cancelled">لغو شده (بازگشت موجودی)</option>
              </select>
            </label>
            <div class="fi-field fi-m-0">
              <span>روش ارسال</span>
              <div class="fi-readonly-pill" id="omShippingMethod">پست پیشتاز</div>
            </div>
          </div>
          <label class="fi-field fi-m-0">
            <span>کد رهگیری مرسوله</span>
            <input type="text" name="tracking_code" id="omTrackingCode" class="fi-input fi-dir-ltr" dir="ltr" placeholder="2489 1034 5123 0912">
            <span class="fi-help">خریدار می‌تواند با این کد وضعیت مرسوله را در سامانه پستی پیگیری کند.</span>
          </label>
          <label class="fi-field fi-m-0">
            <span>توضیح برای مشتری (اختیاری)</span>
            <textarea name="customer_note" id="omCustomerNote" class="fi-textarea fi-textarea-short" rows="3" placeholder="مثلاً: مرسوله شما تحویل پست پیشتاز شد و طی ۲ تا ۳ روز کاری به نشانی ثبت‌شده تحویل داده می‌شود."></textarea>
          </label>
        </div>
        <div class="fi-modal-split-side">
          <div class="fi-flex-between">
            <strong>خلاصه سفارش</strong>
            <span class="fi-badge fi-badge--warn" id="omSummaryBadge">—</span>
          </div>
          <div>
            <div class="fi-cell-title" id="omSummaryName">—</div>
            <div class="fi-muted-sm fi-dir-ltr" dir="ltr" id="omSummaryMobile">—</div>
            <div class="fi-help fi-mt-sm" id="omSummaryAddress">—</div>
          </div>
          <div class="fi-stack-sm fi-divider-top">
            <strong>اطلاع‌رسانی خودکار</strong>
            <label class="fi-switch-row">
              <span class="fi-switch-row-label">ارسال پیامک وضعیت جدید و کد رهگیری به خریدار</span>
              <span class="fi-pill-switch">
                <input type="checkbox" id="omNotifySms" <?= !empty($shopCfg['notifications']['notify_customer_sms']) ? 'checked' : '' ?>>
                <span class="fi-pill-track" aria-hidden="true"></span>
              </span>
            </label>
            <label class="fi-switch-row">
              <span class="fi-switch-row-label">ارسال ایمیل به‌روزرسانی سفارش</span>
              <span class="fi-pill-switch">
                <input type="checkbox" id="omNotifyEmail" <?= !empty($shopCfg['notifications']['notify_customer_email']) ? 'checked' : '' ?>>
                <span class="fi-pill-track" aria-hidden="true"></span>
              </span>
            </label>
          </div>
        </div>
      </div>
      <div class="fi-modal-split-foot">
        <button type="button" class="fi-btn fi-btn--secondary" id="cancelOrdModalBtn">انصراف</button>
        <button type="submit" class="fi-btn fi-btn--primary"><?= fi_icon('check', 15) ?><span>ثبت وضعیت جدید</span></button>
      </div>
    </form>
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
