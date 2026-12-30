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
            <option value="shipped" <?= $ostatus === 'shipped' ? 'selected' : '' ?>>در حال ارسال</option>
            <option value="completed" <?= $ostatus === 'completed' ? 'selected' : '' ?>>تحویل‌شده</option>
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
                <th>وضعیت سفارش</th>
                <th>عملیات</th>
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
                  'customer_name' => (string)($o['customer_name'] ?? ''),
                  'customer_mobile' => (string)($o['customer_mobile'] ?? ''),
                  'address' => $oAddr,
                ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                $pmLbl = $payMethodLabels[(string)$o['payment_method']] ?? (string)$o['payment_method'];
                $psLbl = $payStatusLabels[(string)$o['payment_status']] ?? (string)$o['payment_status'];
              ?>
                <tr>
                  <td class="fi-mc-check" data-label="انتخاب"><input type="checkbox" class="ord-chk" value="<?= (int)$o['id'] ?>" aria-label="انتخاب سفارش"></td>
                  <td class="fi-mc-title" data-label="شماره سفارش">
                    <div>
                      <a href="/modules/shop/admin.php?tab=orders&amp;order_id=<?= (int)$o['id'] ?>"><b dir="ltr"><?= $e($o['order_number']) ?></b></a><br>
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
                      <span class="fi-badge <?= $o['payment_status'] === 'paid' ? 'fi-badge--ok' : 'fi-badge--warn' ?>"><?= $e($pmLbl) ?> · <?= $e($psLbl) ?></span>
                      <?php if (!empty($o['has_receipt'])): ?>
                        <br><a href="/modules/shop/api.php?action=receipt_image&amp;order_id=<?= (int)$o['id'] ?>" target="_blank" rel="noopener" class="fi-ord-tel">مشاهده فیش واریزی ↗</a>
                      <?php endif; ?>
                    </div>
                  </td>
                  <td data-label="وضعیت سفارش">
                    <div>
                      <span class="fi-badge <?= $oSt === 'completed' ? 'fi-badge--ok' : ($oSt === 'cancelled' ? 'fi-badge--danger' : 'fi-badge--warn') ?>"><?= $e($oStLbl) ?></span>
                      <?php if (!empty($o['tracking_code'])): ?>
                        <div class="fi-muted-xs" dir="ltr"><?= $e($o['tracking_code']) ?></div>
                      <?php endif; ?>
                    </div>
                  </td>
                  <td class="fi-mc-actions" data-label="عملیات">
                    <div class="fi-row-actions">
                      <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/shop/admin.php?tab=orders&amp;order_id=<?= (int)$o['id'] ?>">جزئیات</a>
                      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm open-ord-modal-btn" data-order="<?= $oJson ?>">وضعیت و رهگیری</button>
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
          <h3 id="ordModalTitle">تغییر وضعیت و کد رهگیری سفارش</h3>
          <p id="omOrderSub">وضعیت سفارش و کد رهگیری پستی را به‌روزرسانی کنید.</p>
        </div>
        <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="closeOrdModalBtn" aria-label="بستن">×</button>
      </div>
      <div class="fi-modal-split-body">
        <div class="fi-modal-split-main">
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
          <label class="fi-field fi-m-0">
            <span>کد رهگیری مرسوله</span>
            <input type="text" name="tracking_code" id="omTrackingCode" class="fi-input" dir="ltr" placeholder="2489 1034 5123 0912">
            <span class="fi-help">خریدار می‌تواند با این کد وضعیت مرسوله را در سامانه رهگیری پستی پیگیری کند.</span>
          </label>
          <label class="fi-field fi-m-0">
            <span>توضیح برای مشتری (اختیاری)</span>
            <textarea name="customer_note" id="omCustomerNote" class="fi-textarea fi-textarea-short" rows="3" placeholder="مثلاً: مرسوله شما تحویل پست پیشتاز شد و طی ۲ تا ۳ روز کاری تحویل داده می‌شود."></textarea>
          </label>
        </div>
        <div class="fi-modal-split-side">
          <div class="fi-flex-between">
            <strong>خلاصه سفارش</strong>
            <span class="fi-badge fi-badge--warn" id="omSummaryBadge">—</span>
          </div>
          <div>
            <div class="fi-cell-title" id="omSummaryName">—</div>
            <div class="fi-muted-sm" dir="ltr" id="omSummaryMobile">—</div>
            <div class="fi-help fi-mt-sm" id="omSummaryAddress">—</div>
          </div>
          <div class="fi-stack-sm fi-mt-sm">
            <strong>اطلاع‌رسانی خودکار</strong>
            <label class="fi-toggle-row">
              <input type="checkbox" id="omNotifySms" <?= !empty($shopCfg['notifications']['notify_customer_sms']) ? 'checked' : '' ?>>
              <span>ارسال پیامک وضعیت جدید و کد رهگیری به خریدار</span>
            </label>
            <label class="fi-toggle-row">
              <input type="checkbox" id="omNotifyEmail" <?= !empty($shopCfg['notifications']['notify_customer_email']) ? 'checked' : '' ?>>
              <span>ارسال ایمیل به‌روزرسانی سفارش</span>
            </label>
          </div>
        </div>
      </div>
      <div class="fi-modal-split-foot">
        <button type="button" class="fi-btn fi-btn--secondary" id="cancelOrdModalBtn">انصراف</button>
        <button type="submit" class="fi-btn fi-btn--primary">ذخیره تغییرات</button>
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
