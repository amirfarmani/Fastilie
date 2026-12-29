<?php
declare(strict_types=1);
// View: Shop Coupons (Unified Design System v2)
?>
<section class="sh-pane<?= $activeTab === 'coupons' ? ' active' : '' ?>" id="pane-coupons">
  <div class="fi-card">
    <div class="fi-card-hd">
      <div>
        <h2 class="fi-card-title">کدهای تخفیف</h2>
        <p class="fi-card-sub">ساخت کوپن درصدی یا مبلغی با حداقل خرید و محدودیت تعداد مصرف</p>
      </div>
    </div>
    <form id="couponForm" class="fi-stack-sm">
      <input type="hidden" name="id" id="cpId" value="0">
      <div class="fi-grid-3">
        <label class="fi-field"><span>کد تخفیف (مثلاً OFF20) *</span>
          <input type="text" name="code" id="cpCode" class="fi-input" required dir="ltr" placeholder="OFF20">
        </label>
        <label class="fi-field"><span>نوع تخفیف</span>
          <select name="kind" id="cpType">
            <option value="percent">درصدی (%)</option>
            <option value="fixed">مبلغ ثابت (تومان)</option>
          </select>
        </label>
        <label class="fi-field"><span>مقدار تخفیف *</span>
          <input type="number" name="amount" id="cpValue" class="fi-input" min="1" value="10" required dir="ltr">
        </label>
      </div>
      <div class="fi-grid-3">
        <label class="fi-field"><span>حداقل مبلغ سبد (تومان)</span>
          <input type="number" name="min_order" id="cpMinOrder" class="fi-input" min="0" value="0" dir="ltr">
        </label>
        <label class="fi-field"><span>سقف تخفیف (تومان، برای درصدی)</span>
          <input type="number" name="max_discount" id="cpMaxDiscount" class="fi-input" min="0" value="" dir="ltr" placeholder="بدون سقف">
        </label>
        <label class="fi-field"><span>حداکثر تعداد استفاده</span>
          <input type="number" name="max_uses" id="cpMaxUses" class="fi-input" min="1" value="" dir="ltr" placeholder="نامحدود">
        </label>
      </div>
      <div class="fi-grid-2">
        <label class="fi-field"><span>تاریخ انقضا (میلادی، اختیاری)</span>
          <input type="text" name="expires_at" id="cpExpires" class="fi-input" dir="ltr" placeholder="2027-01-01T00:00:00Z">
        </label>
        <label class="fi-field"><span>وضعیت</span>
          <select name="status" id="cpActive">
            <option value="active">فعال</option>
            <option value="disabled">غیرفعال</option>
          </select>
        </label>
      </div>
      <div class="fi-form-actions fi-form-actions--start">
        <button type="submit" class="fi-btn fi-btn--primary">ذخیره کد تخفیف</button>
      </div>
    </form>

    <?php if ($coupons): ?>
      <div class="fi-table-wrap fi-mt-md">
        <table class="fi-table fi-zebra">
          <thead><tr><th>کد</th><th>نوع و مقدار</th><th>حداقل خرید</th><th>استفاده</th><th>وضعیت</th></tr></thead>
          <tbody>
            <?php foreach ($coupons as $cp): ?>
              <tr>
                <td dir="ltr"><b><?= $e($cp['code']) ?></b></td>
                <td><?= $cp['kind'] === 'percent' ? ((int)$cp['amount'] . '%') : $e($fmtPrice((int)$cp['amount'])) ?></td>
                <td><?= $e($fmtPrice((int)$cp['min_order'])) ?></td>
                <td><?= (int)$cp['used_count'] ?><?= $cp['max_uses'] !== null ? (' / ' . (int)$cp['max_uses']) : '' ?></td>
                <td><span class="fi-badge <?= ($cp['status'] ?? '') === 'active' ? 'fi-badge--ok' : 'fi-badge--warn' ?>"><?= ($cp['status'] ?? '') === 'active' ? 'فعال' : 'غیرفعال' ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>
