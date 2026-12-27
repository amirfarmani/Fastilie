<?php
declare(strict_types=1);
// View: Shop Coupons
?>
      <section class="sh-pane<?= $activeTab === 'coupons' ? ' active' : '' ?>" id="pane-coupons">
        <div class="sh-card">
          <h2>افزودن / ویرایش کد تخفیف</h2>
          <form id="couponForm" class="sh-form">
            <input type="hidden" name="id" id="cpId" value="0">
            <div class="sh-grid">
              <label>کد تخفیف (انگلیسی، مثلاً OFF20) *
                <input type="text" name="code" id="cpCode" required dir="ltr" placeholder="OFF20">
              </label>
              <label>نوع تخفیف
                <select name="kind" id="cpType">
                  <option value="percent">درصدی (%)</option>
                  <option value="fixed">مبلغ ثابت (تومان)</option>
                </select>
              </label>
              <label>مقدار تخفیف *
                <input type="number" name="amount" id="cpValue" min="1" value="10" required dir="ltr">
              </label>
            </div>
            <div class="sh-grid">
              <label>حداقل مبلغ سبد (تومان)
                <input type="number" name="min_order" id="cpMinOrder" min="0" value="0" dir="ltr">
              </label>
              <label>سقف تخفیف (تومان، برای درصدی)
                <input type="number" name="max_discount" id="cpMaxDiscount" min="0" value="" dir="ltr" placeholder="بدون سقف">
              </label>
              <label>حداکثر تعداد استفاده
                <input type="number" name="max_uses" id="cpMaxUses" min="1" value="" dir="ltr" placeholder="نامحدود">
              </label>
            </div>
            <div class="sh-grid-2">
              <label>تاریخ انقضا (ISO، مثلاً 2027-01-01T00:00:00Z، اختیاری)
                <input type="text" name="expires_at" id="cpExpires" dir="ltr" placeholder="2027-01-01T00:00:00Z">
              </label>
              <label>وضعیت
                <select name="status" id="cpActive">
                  <option value="active">فعال</option>
                  <option value="disabled">غیرفعال</option>
                </select>
              </label>
            </div>
            <div class="sh-actions">
              <button type="submit" class="sh-btn">ذخیره کد تخفیف</button>
            </div>
          </form>

          <?php if ($coupons): ?>
            <div class="fi-table-wrap"><table class="sh-table">
              <thead><tr><th>کد</th><th>نوع و مقدار</th><th>حداقل خرید</th><th>استفاده</th><th>وضعیت</th></tr></thead>
              <tbody>
                <?php foreach ($coupons as $cp): ?>
                  <tr>
                    <td dir="ltr"><b><?= $e($cp['code']) ?></b></td>
                    <td><?= $cp['kind'] === 'percent' ? ((int)$cp['amount'] . '%') : $e($fmtPrice((int)$cp['amount'])) ?></td>
                    <td><?= $e($fmtPrice((int)$cp['min_order'])) ?></td>
                    <td><?= (int)$cp['used_count'] ?><?= $cp['max_uses'] !== null ? (' / ' . (int)$cp['max_uses']) : '' ?></td>
                    <td><span class="sh-pill <?= ($cp['status'] ?? '') === 'active' ? 'ok' : 'warn' ?>"><?= ($cp['status'] ?? '') === 'active' ? 'فعال' : 'غیرفعال' ?></span></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table></div>
          <?php endif; ?>
        </div>
      </section>

      <!-- 4. SHIPPING -->
