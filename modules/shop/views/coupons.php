<?php
declare(strict_types=1);
// View: Shop Coupons (Designer Edition v4.2 — Searchable Table + 2-Column Split Modal)
?>
<section class="sh-pane<?= $activeTab === 'coupons' ? ' active' : '' ?>" id="pane-coupons">
  <div class="fi-toolbar fi-mb-12">
    <div>
      <h2 class="fi-card-title">تخفیف‌ها و کدهای تخفیف</h2>
      <p class="fi-card-sub">ساخت و مدیریت کدهای تخفیف، کمپین‌های فصلی و سقف استفاده مشتریان</p>
    </div>
    <button type="button" class="fi-btn fi-btn--primary" id="openAddCouponBtn"><?= fi_icon('plus', 15) ?><span>افزودن کد تخفیف</span></button>
  </div>

  <div class="fi-card">
    <div class="fi-toolbar">
      <div class="fi-toolbar-group">
        <input type="search" id="couponSearch" class="fi-search" placeholder="جستجوی کد تخفیف…">
        <select id="couponStatusFilter" class="fi-input fi-select-sm" aria-label="فیلتر وضعیت کد تخفیف">
          <option value="">همه وضعیت‌ها</option>
          <option value="active">فعال</option>
          <option value="expired">منقضی‌شده</option>
          <option value="disabled">غیرفعال</option>
        </select>
      </div>
      <span class="fi-help" id="couponCountLbl">نمایش <?= count($coupons) ?> کد تخفیف</span>
    </div>

    <?php if (!$coupons): ?>
      <div class="fi-empty">
        <b>هنوز کد تخفیفی نساخته‌اید</b>
        <p>با ساخت کد تخفیف درصدی یا مبلغی، فروش کمپین‌های خود را افزایش دهید.</p>
        <button type="button" class="fi-btn fi-btn--primary" id="emptyAddCouponBtn">ساخت اولین کد تخفیف</button>
      </div>
    <?php else: ?>
      <div class="fi-table-wrap">
        <table class="fi-table fi-zebra" id="couponsTable">
          <thead>
            <tr>
              <th>کد تخفیف</th>
              <th>مقدار تخفیف</th>
              <th>حداقل خرید</th>
              <th>میزان استفاده</th>
              <th>تاریخ انقضا</th>
              <th>وضعیت</th>
              <th>عملیات</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($coupons as $cp):
              $isExp = !empty($cp['expires_at']) && strtotime((string)$cp['expires_at']) !== false && strtotime((string)$cp['expires_at']) < time();
              $rowSt = ($cp['status'] ?? '') !== 'active' ? 'disabled' : ($isExp ? 'expired' : 'active');
              $stLabel = $rowSt === 'active' ? 'فعال' : ($rowSt === 'expired' ? 'منقضی‌شده' : 'غیرفعال');
              $stClass = $rowSt === 'active' ? 'fi-badge--ok' : ($rowSt === 'expired' ? 'fi-badge--danger' : 'fi-badge--warn');
              $expFmt = !empty($cp['expires_at']) ? (function_exists('fi_jalali_date') ? fi_jalali_date((string)$cp['expires_at']) : substr((string)$cp['expires_at'], 0, 10)) : 'نامحدود';
              $cpJson = htmlspecialchars(json_encode([
                'id' => (int)$cp['id'],
                'code' => (string)$cp['code'],
                'kind' => (string)$cp['kind'],
                'amount' => (int)$cp['amount'],
                'min_order' => (int)$cp['min_order'],
                'max_discount' => $cp['max_discount'],
                'max_uses' => $cp['max_uses'],
                'expires_at' => (string)($cp['expires_at'] ?? ''),
                'status' => (string)($cp['status'] ?? 'active'),
              ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
            ?>
              <tr data-code="<?= $e(mb_strtolower((string)$cp['code'])) ?>" data-status="<?= $e($rowSt) ?>">
                <td><span class="fi-coupon-pill"><?= $e($cp['code']) ?></span></td>
                <td><b><?= $cp['kind'] === 'percent' ? ((int)$cp['amount'] . '% تخفیف') : $e($fmtPrice((int)$cp['amount'])) ?></b></td>
                <td><?= (int)$cp['min_order'] > 0 ? $e($fmtPrice((int)$cp['min_order'])) : '—' ?></td>
                <td><?= (int)$cp['used_count'] ?> از <?= $cp['max_uses'] !== null ? (int)$cp['max_uses'] : 'نامحدود' ?></td>
                <td class="fi-cell-muted"><?= $e($expFmt) ?></td>
                <td><span class="fi-badge <?= $stClass ?>"><?= $stLabel ?></span></td>
                <td>
                  <div class="fi-row-actions">
                    <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm edit-coupon-btn" data-coupon="<?= $cpJson ?>">ویرایش</button>
                    <button type="button" class="fi-btn fi-btn--danger fi-btn--sm del-coupon-btn" data-id="<?= (int)$cp['id'] ?>" data-code="<?= $e($cp['code']) ?>">حذف</button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <!-- 2-Column Split Modal: Add / Edit Coupon -->
  <div class="fi-modal-split-backdrop" id="couponModal" role="dialog" aria-modal="true" aria-labelledby="couponModalTitle">
    <form id="couponForm" class="fi-modal-split">
      <input type="hidden" name="id" id="cpId" value="0">
      <input type="hidden" name="kind" id="cpType" value="percent">
      <div class="fi-modal-split-hd">
        <div>
          <h3 id="couponModalTitle">افزودن کد تخفیف</h3>
          <p>شرایط، مقدار تخفیف و بازه اعتبار کد جدید را مشخص کنید.</p>
        </div>
        <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="closeCouponModalBtn" aria-label="بستن">×</button>
      </div>
      <div class="fi-modal-split-body">
        <div class="fi-modal-split-main">
          <div class="fi-field fi-m-0">
            <div class="fi-flex-between">
              <span>کد تخفیف *</span>
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="genRandomCouponBtn">ساخت کد تصادفی</button>
            </div>
            <input type="text" name="code" id="cpCode" class="fi-input" required dir="ltr" placeholder="SPRING25">
          </div>

          <div class="fi-field fi-m-0">
            <span>نوع تخفیف</span>
            <div class="fi-seg-pills" id="cpKindSeg" role="radiogroup" aria-label="نوع تخفیف">
              <button type="button" class="fi-seg-pill active" data-kind="percent">درصدی (%)</button>
              <button type="button" class="fi-seg-pill" data-kind="fixed">مبلغ ثابت (تومان)</button>
            </div>
          </div>

          <div class="fi-grid-2">
            <label class="fi-field fi-m-0">
              <span id="cpAmountLbl">مقدار تخفیف (درصد) *</span>
              <input type="number" name="amount" id="cpValue" class="fi-input" min="1" value="15" required dir="ltr">
            </label>
            <label class="fi-field fi-m-0">
              <span>حداقل مبلغ سبد (تومان)</span>
              <input type="number" name="min_order" id="cpMinOrder" class="fi-input" min="0" value="0" dir="ltr">
            </label>
          </div>
        </div>

        <div class="fi-modal-split-side">
          <label class="fi-field fi-m-0">
            <span>سقف تعداد استفاده</span>
            <input type="number" name="max_uses" id="cpMaxUses" class="fi-input" min="1" value="" dir="ltr" placeholder="نامحدود">
          </label>
          <label class="fi-field fi-m-0">
            <span>سقف تخفیف (تومان، برای درصدی)</span>
            <input type="number" name="max_discount" id="cpMaxDiscount" class="fi-input" min="0" value="" dir="ltr" placeholder="بدون سقف">
          </label>
          <label class="fi-field fi-m-0">
            <span>تاریخ انقضا (میلادی، اختیاری)</span>
            <input type="text" name="expires_at" id="cpExpires" class="fi-input" dir="ltr" placeholder="2027-01-01T00:00:00Z">
          </label>
          <label class="fi-field fi-m-0">
            <span>وضعیت کد</span>
            <select name="status" id="cpActive" class="fi-input">
              <option value="active">فعال</option>
              <option value="disabled">غیرفعال</option>
            </select>
          </label>
        </div>
      </div>
      <div class="fi-modal-split-foot">
        <button type="button" class="fi-btn fi-btn--secondary" id="cancelCouponModalBtn">انصراف</button>
        <button type="submit" class="fi-btn fi-btn--primary" id="saveCouponSubmitBtn">ثبت و فعال‌سازی کد</button>
      </div>
    </form>
  </div>
</section>
