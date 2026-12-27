<?php
declare(strict_types=1);
// View: Shop Shipping
?>
      <section class="sh-pane<?= $activeTab === 'shipping' ? ' active' : '' ?>" id="pane-shipping">
        <div class="sh-card">
          <h2>مدیریت روش‌های ارسال</h2>
          <form id="shippingForm" class="sh-form">
            <input type="hidden" name="id" id="spId" value="0">
            <div class="sh-grid">
              <label>کد انگلیسی روش ارسال *
                <input type="text" name="code" id="spCode" required dir="ltr" placeholder="tipax">
              </label>
              <label>عنوان نمایشی *
                <input type="text" name="title" id="spTitle" required placeholder="تیپاکس (پس‌کرایه / ثابت)">
              </label>
              <label>هزینه ارسال (تومان)
                <input type="number" name="cost" id="spPrice" min="0" value="65000" dir="ltr">
              </label>
            </div>
            <div class="sh-grid">
              <label>وزن پایه شامل هزینه ثابت (گرم)
                <input type="number" name="base_weight_grams" id="spBaseWeight" min="0" value="1000" dir="ltr">
              </label>
              <label>هزینه هر کیلوگرم مازاد (تومان)
                <input type="number" name="per_kg_cost" id="spPerKg" min="0" value="0" dir="ltr" placeholder="مثلاً 25000">
              </label>
              <label>حداکثر وزن مجاز (گرم، ۰ = نامحدود)
                <input type="number" name="max_weight_grams" id="spMaxWeight" min="0" value="0" dir="ltr">
              </label>
            </div>
            <div class="sh-grid-2">
              <label>ارسال رایگان بالای مبلغ (تومان، اختیاری)
                <input type="number" name="free_over" id="spFreeOver" min="0" value="" dir="ltr" placeholder="مثلاً 1500000">
              </label>
              <label>وضعیت
                <select name="enabled" id="spActive">
                  <option value="1">فعال</option>
                  <option value="0">غیرفعال</option>
                </select>
              </label>
            </div>
            <div class="sh-grid-2">
              <label>محدود به استان‌های خاص (جداشده با ویرگول؛ خالی = هر ۳۱ استان)
                <input type="text" name="provinces_text" id="spProvinces" placeholder="مثلاً تهران، البرز">
              </label>
              <label>تعرفه اختصاصی استان (هر خط: استان: مبلغ به تومان)
                <textarea name="province_rates_text" id="spProvRates" placeholder="تهران: 55000&#10;اصفهان: 75000"></textarea>
              </label>
            </div>
            <div class="sh-actions">
              <button type="submit" class="sh-btn">ذخیره روش ارسال</button>
              <button type="button" class="sh-btn sec" id="resetShipBtn">جدید</button>
            </div>
          </form>

          <?php if ($shipping): ?>
            <div class="fi-table-wrap"><table class="sh-table">
              <thead><tr><th>کد</th><th>عنوان</th><th>هزینه پایه / مازاد</th><th>استان‌ها</th><th>ارسال رایگان از</th><th>وضعیت</th><th>عملیات</th></tr></thead>
              <tbody>
                <?php foreach ($shipping as $sp): ?>
                  <tr>
                    <td dir="ltr"><code><?= $e($sp['code']) ?></code></td>
                    <td><b><?= $e($sp['title']) ?></b></td>
                    <td>
                      <?= $e($fmtPrice((int)$sp['cost'])) ?>
                      <?php if ((int)($sp['per_kg_cost'] ?? 0) > 0): ?>
                        <br><small style="color:var(--fi-muted)">+ <?= $e($fmtPrice((int)$sp['per_kg_cost'])) ?> / کیلوگرم</small>
                      <?php endif; ?>
                    </td>
                    <td><?= !empty($sp['provinces']) ? $e(implode('، ', $sp['provinces'])) : 'سراسری (۳۱ استان)' ?></td>
                    <td><?= $sp['free_over'] !== null ? $e($fmtPrice((int)$sp['free_over'])) : '—' ?></td>
                    <td><span class="sh-pill <?= !empty($sp['enabled']) ? 'ok' : 'warn' ?>"><?= !empty($sp['enabled']) ? 'فعال' : 'غیرفعال' ?></span></td>
                    <td><div class="fi-row-actions"><button type="button" class="sh-btn sec edit-ship-btn" data-json="<?= $e(json_encode($sp, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">ویرایش</button></div></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table></div>
          <?php endif; ?>
        </div>
      </section>
