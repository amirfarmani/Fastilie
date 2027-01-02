<?php
declare(strict_types=1);
// View: Shop Shipping (Unified Design System v2)
?>
<section class="sh-pane<?= $activeTab === 'shipping' ? ' active' : '' ?>" id="pane-shipping">
  <div class="fi-card">
    <div class="fi-card-hd">
      <div>
        <h2 class="fi-card-title">روش‌های ارسال و تعرفه‌ها</h2>
        <p class="fi-card-sub">تعریف پست، تیپاکس، پیک شهری، محاسبه وزنی و ارسال رایگان</p>
      </div>
    </div>
    <form id="shippingForm" class="fi-stack-sm">
      <input type="hidden" name="id" id="spId" value="0">
      <div class="fi-grid-2">
        <label class="fi-field"><span>کد انگلیسی روش ارسال *</span>
          <input type="text" name="code" id="spCode" class="fi-input" required dir="ltr" placeholder="tipax">
        </label>
        <label class="fi-field"><span>عنوان نمایشی *</span>
          <input type="text" name="title" id="spTitle" class="fi-input" required placeholder="تیپاکس (پس‌کرایه / ثابت)">
        </label>
        <label class="fi-field"><span>هزینه ارسال (تومان)</span>
          <input type="number" name="cost" id="spPrice" class="fi-input" min="0" value="65000" dir="ltr">
        </label>
      </div>
      <div class="fi-grid-2">
        <label class="fi-field"><span>وزن پایه شامل هزینه ثابت (گرم)</span>
          <input type="number" name="base_weight_grams" id="spBaseWeight" class="fi-input" min="0" value="1000" dir="ltr">
        </label>
        <label class="fi-field"><span>هزینه هر کیلوگرم مازاد (تومان)</span>
          <input type="number" name="per_kg_cost" id="spPerKg" class="fi-input" min="0" value="0" dir="ltr" placeholder="مثلاً 25000">
        </label>
        <label class="fi-field"><span>حداکثر وزن مجاز (گرم، ۰ = نامحدود)</span>
          <input type="number" name="max_weight_grams" id="spMaxWeight" class="fi-input" min="0" value="0" dir="ltr">
        </label>
      </div>
      <div class="fi-grid-2">
        <label class="fi-field"><span>ارسال رایگان بالای مبلغ (تومان، اختیاری)</span>
          <input type="number" name="free_over" id="spFreeOver" class="fi-input" min="0" value="" dir="ltr" placeholder="مثلاً 1500000">
        </label>
        <label class="fi-field"><span>وضعیت</span>
          <select name="enabled" id="spActive">
            <option value="1">فعال</option>
            <option value="0">غیرفعال</option>
          </select>
        </label>
      </div>
      <div class="fi-grid-2">
        <label class="fi-field"><span>محدود به استان‌های خاص (جداشده با ویرگول؛ خالی = کل کشور)</span>
          <input type="text" name="provinces_text" id="spProvinces" class="fi-input" placeholder="مثلاً تهران، البرز">
        </label>
        <label class="fi-field"><span>تعرفه اختصاصی استان (هر خط: استان: مبلغ به تومان)</span>
          <textarea name="province_rates_text" id="spProvRates" class="fi-textarea" placeholder="تهران: 55000&#10;اصفهان: 75000"></textarea>
        </label>
      </div>
      <div class="fi-form-actions">
        <button type="submit" class="fi-btn fi-btn--primary">ذخیره روش ارسال</button>
        <button type="button" class="fi-btn fi-btn--secondary" id="resetShipBtn">جدید</button>
      </div>
    </form>

    <?php if ($shipping): ?>
      <div class="fi-table-wrap fi-mt-md">
        <table class="fi-table fi-zebra" id="shopShippingTable" data-fi-paginate="10">
          <thead><tr><th>کد</th><th>عنوان</th><th>هزینه پایه / مازاد</th><th>استان‌ها</th><th>ارسال رایگان از</th><th>وضعیت</th><th>عملیات</th></tr></thead>
          <tbody>
            <?php foreach ($shipping as $sp): ?>
              <tr>
                <td dir="ltr"><code><?= $e($sp['code']) ?></code></td>
                <td><b><?= $e($sp['title']) ?></b></td>
                <td>
                  <?= $e($fmtPrice((int)$sp['cost'])) ?>
                  <?php if ((int)($sp['per_kg_cost'] ?? 0) > 0): ?>
                    <br><small class="fi-ord-meta-sub">+ <?= $e($fmtPrice((int)$sp['per_kg_cost'])) ?> / کیلوگرم</small>
                  <?php endif; ?>
                </td>
                <td><?= !empty($sp['provinces']) ? $e(implode('، ', $sp['provinces'])) : 'سراسری (۳۱ استان)' ?></td>
                <td><?= $sp['free_over'] !== null ? $e($fmtPrice((int)$sp['free_over'])) : '—' ?></td>
                <td><span class="fi-badge <?= !empty($sp['enabled']) ? 'fi-badge--ok' : 'fi-badge--warn' ?>"><?= !empty($sp['enabled']) ? 'فعال' : 'غیرفعال' ?></span></td>
                <td><div class="fi-row-actions"><button type="button" class="fi-btn fi-btn--secondary fi-btn--sm edit-ship-btn" data-json="<?= $e(json_encode($sp, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">ویرایش</button><button type="button" class="fi-btn fi-btn--danger fi-btn--sm del-ship-btn" data-id="<?= (int)$sp['id'] ?>" data-title="<?= $e($sp['title']) ?>">حذف</button></div></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>
