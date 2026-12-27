<?php
declare(strict_types=1);
// View: Shop Orders
?>
      <section class="sh-pane<?= $activeTab === 'orders' ? ' active' : '' ?>" id="pane-orders">
        <div class="sh-card">
          <h2>مدیریت سفارش‌ها (<?= $ordTotal ?>)</h2><form method="get" class="sh-actions" style="margin-bottom:10px"><input type="search" name="oq" value="<?= $e($oq) ?>" placeholder="جستجو در شماره سفارش، نام یا موبایل…" style="flex:1;min-width:200px;border:1px solid var(--fi-border);border-radius:9px;padding:8px 11px;font:inherit;font-size:12px"><select name="ostatus" style="border:1px solid var(--fi-border);border-radius:9px;padding:8px 10px;font:inherit;font-size:12px"><option value="">همه وضعیت‌ها</option><option value="pending_payment" <?= $ostatus==='pending_payment'?'selected':'' ?>>در انتظار پرداخت</option><option value="verify_pending" <?= $ostatus==='verify_pending'?'selected':'' ?>>در انتظار تأیید نهایی درگاه</option><option value="processing" <?= $ostatus==='processing'?'selected':'' ?>>در حال پردازش</option><option value="shipped" <?= $ostatus==='shipped'?'selected':'' ?>>ارسال شده</option><option value="completed" <?= $ostatus==='completed'?'selected':'' ?>>تکمیل شده</option><option value="cancelled" <?= $ostatus==='cancelled'?'selected':'' ?>>لغو شده</option></select><button type="submit" class="sh-btn sec">فیلتر</button><a class="sh-btn" href="/modules/shop/api.php?action=orders_export_csv&amp;q=<?= urlencode($oq) ?>&amp;order_status=<?= urlencode($ostatus) ?>">خروجی اکسل (CSV)</a></form>
          <div class="sh-actions" style="margin-bottom:10px;background:var(--fi-surface-alt);padding:8px 12px;border-radius:10px"><label style="display:flex;align-items:center;gap:6px;font-size:12px"><input type="checkbox" id="ordCheckAll" style="width:auto"> انتخاب همه</label><select id="ordBulkStatus" style="border:1px solid var(--fi-border);border-radius:8px;padding:6px 10px;font-size:12px"><option value="">تغییر وضعیت گروهی…</option><option value="processing">در حال پردازش</option><option value="shipped">ارسال شده</option><option value="completed">تکمیل شده</option><option value="cancelled">لغو شده</option></select><button type="button" class="sh-btn sec" id="ordBulkApply">اعمال گروهی</button></div>
          <?php if (!$orders): ?>
            <p class="sh-muted">هنوز سفارشی ثبت نشده است.</p>
          <?php else: ?>
            <div class="fi-table-wrap"><table class="sh-table fi-mobile-cards">
              <thead>
                <tr>
                  <th style="width:32px"></th><th>شماره سفارش</th>
                  <th>مشتری</th>
                  <th>مبلغ کل</th>
                  <th>پرداخت / فیش</th>
                  <th>وضعیت سفارش</th>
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
                        <small style="color:var(--fi-muted)"><?= $e(function_exists('fi_jalali_date') ? fi_jalali_date((string)$o['created_at']) : substr((string)$o['created_at'], 0, 16)) ?></small>
                      </div>
                    </td>
                    <td data-label="مشتری">
                      <div>
                        <?= $e($o['customer_name']) ?><br>
                        <a href="tel:<?= $e(preg_replace('/[^0-9+]/', '', (string)$o['customer_mobile'])) ?>" dir="ltr" style="font-size:11.5px;color:var(--fi-primary);text-decoration:none"><?= $e($o['customer_mobile']) ?></a>
                      </div>
                    </td>
                    <td data-label="مبلغ کل"><b><?= $e($fmtPrice((int)$o['total'])) ?></b></td>
                    <td data-label="پرداخت / فیش">
                      <div>
                        <span class="sh-pill <?= $o['payment_status'] === 'paid' ? 'ok' : 'warn' ?>"><?= $e($o['payment_method']) ?> · <?= $e($o['payment_status'] === 'verify_pending' ? 'در انتظار تأیید نهایی درگاه' : $o['payment_status']) ?></span>
                        <?php if (!empty($o['has_receipt'])): ?>
                          <br><a href="/modules/shop/api.php?action=receipt_image&order_id=<?= (int)$o['id'] ?>" target="_blank" rel="noopener" style="font-size:11px">مشاهده فیش واریزی ↗</a>
                        <?php endif; ?>
                      </div>
                    </td>
                    <td data-label="وضعیت و رهگیری">
                      <div>
                        <select class="ord-status-sel" data-id="<?= (int)$o['id'] ?>" style="padding:5px 8px;border-radius:7px;border:1px solid var(--fi-border);font-size:12px">
                          <?php foreach (['pending_payment' => 'در انتظار پرداخت', 'verify_pending' => 'در انتظار تأیید نهایی درگاه', 'processing' => 'در حال پردازش', 'shipped' => 'ارسال شده', 'completed' => 'تکمیل شده', 'cancelled' => 'لغو شده (بازگشت موجودی)'] as $sk => $sl): ?>
                            <option value="<?= $e($sk) ?>" <?= $o['order_status'] === $sk ? 'selected' : '' ?>><?= $e($sl) ?></option>
                          <?php endforeach; ?>
                        </select>
                        <div style="display:flex;gap:4px;margin-top:6px"><input type="text" class="ord-track-inp" data-id="<?= (int)$o['id'] ?>" value="<?= $e($o['tracking_code'] ?? '') ?>" placeholder="کد رهگیری پستی" dir="ltr" style="width:130px;padding:4px 7px;border:1px solid var(--fi-border);border-radius:6px;font-size:11px"><button type="button" class="sh-btn sec ord-track-save" data-id="<?= (int)$o['id'] ?>" style="padding:4px 8px;font-size:11px">ثبت</button></div>
                      </div>
                    </td>
                    <td class="sh-actions fi-mc-actions" data-label="عملیات"><div class="fi-row-actions">
                      <?php if ($o['payment_status'] !== 'paid'): ?>
                        <button type="button" class="sh-btn approve-ord-btn" data-id="<?= (int)$o['id'] ?>">تأیید پرداخت</button>
                      <?php endif; ?>
                      <?php if ($o['order_status'] === 'processing' || $o['order_status'] === 'pending_payment' || $o['order_status'] === 'verify_pending'): ?>
                        <button type="button" class="sh-btn sec ord-quick-status" data-id="<?= (int)$o['id'] ?>" data-status="shipped">ارسال شد ✓</button>
                      <?php elseif ($o['order_status'] === 'shipped'): ?>
                        <button type="button" class="sh-btn sec ord-quick-status" data-id="<?= (int)$o['id'] ?>" data-status="completed">تکمیل سفارش ✓</button>
                      <?php endif; ?>
                      <a class="sh-btn sec" href="/modules/shop/invoice.php?id=<?= (int)$o['id'] ?>" target="_blank" rel="noopener">فاکتور</a></div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table></div>
            <?php if ($ordTotalPages > 1): ?>
              <div class="sh-actions" style="margin-top:12px;justify-content:space-between">
                <span class="sh-muted" style="margin:0">صفحه <?= $opage ?> از <?= $ordTotalPages ?> (کل: <?= $ordTotal ?>)</span>
                <div class="sh-actions">
                  <?php if ($opage > 1): ?><a class="sh-btn sec" href="?oq=<?= urlencode($oq) ?>&ostatus=<?= urlencode($ostatus) ?>&opage=<?= $opage - 1 ?>#pane-orders">قبلی</a><?php endif; ?>
                  <?php if ($opage < $ordTotalPages): ?><a class="sh-btn sec" href="?oq=<?= urlencode($oq) ?>&ostatus=<?= urlencode($ostatus) ?>&opage=<?= $opage + 1 ?>#pane-orders">بعدی</a><?php endif; ?>
                </div>
              </div>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </section>

      <!-- 6. PAYMENT GATEWAYS & NOTIFICATIONS -->
