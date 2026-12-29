<?php
declare(strict_types=1);
// View: Shop Payments, Tax & Notifications (Unified Design System v2)
?>
<section class="sh-pane<?= $activeTab === 'payments' ? ' active' : '' ?>" id="pane-payments">
  <div class="fi-set-group-hd">
    <h2 class="fi-set-group-title">درگاه‌های پرداخت، مالیات و اعلان سفارش</h2>
    <span class="fi-set-group-sub">کلیدهای درگاه به‌صورت امن ذخیره می‌شوند؛ برای حفظ کلید قبلی، فیلد آن را خالی بگذارید.</span>
  </div>

  <form id="paySettingsForm" class="fi-stack-md">
    <div class="fi-form-grid-2">
      <div class="fi-form-section">
        <div class="fi-form-section-hd">
          <h3 class="fi-form-section-title"><?= fi_icon('credit-card', 16) ?><span>درگاه زرین‌پال</span></h3>
          <span class="fi-badge <?= !empty($shopCfg['zarinpal']['enabled']) ? 'fi-badge--ok' : 'fi-badge--neutral' ?>"><?= !empty($shopCfg['zarinpal']['enabled']) ? 'فعال' : 'غیرفعال' ?></span>
        </div>
        <label class="fi-toggle-row"><input type="checkbox" name="zp_enabled" <?= !empty($shopCfg['zarinpal']['enabled']) ? 'checked' : '' ?>><span>فعال‌سازی زرین‌پال</span></label>
        <label class="fi-toggle-row"><input type="checkbox" name="zp_sandbox" <?= !empty($shopCfg['zarinpal']['sandbox']) ? 'checked' : '' ?>><span>حالت آزمایشی (تست بدون کسر وجه)</span></label>
        <label class="fi-field"><span>کد پذیرنده <?= !empty($shopCfg['zarinpal']['merchant_id']) ? '(ذخیره‌شده)' : '' ?></span>
          <input type="password" name="zp_merchant" class="fi-input" dir="ltr" autocomplete="new-password" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx">
        </label>
      </div>

      <div class="fi-form-section">
        <div class="fi-form-section-hd">
          <h3 class="fi-form-section-title"><?= fi_icon('credit-card', 16) ?><span>درگاه زیبال</span></h3>
          <span class="fi-badge <?= !empty($shopCfg['zibal']['enabled']) ? 'fi-badge--ok' : 'fi-badge--neutral' ?>"><?= !empty($shopCfg['zibal']['enabled']) ? 'فعال' : 'غیرفعال' ?></span>
        </div>
        <label class="fi-toggle-row"><input type="checkbox" name="zb_enabled" <?= !empty($shopCfg['zibal']['enabled']) ? 'checked' : '' ?>><span>فعال‌سازی زیبال</span></label>
        <label class="fi-toggle-row"><input type="checkbox" name="zb_sandbox" <?= !empty($shopCfg['zibal']['sandbox']) ? 'checked' : '' ?>><span>حالت آزمایشی (تست بدون کسر وجه)</span></label>
        <label class="fi-field"><span>کد پذیرنده <?= !empty($shopCfg['zibal']['merchant']) ? '(ذخیره‌شده)' : '' ?></span>
          <input type="password" name="zb_merchant" class="fi-input" dir="ltr" autocomplete="new-password" placeholder="کد پذیرنده زیبال">
        </label>
      </div>
    </div>

    <div class="fi-form-grid-2">
      <div class="fi-form-section">
        <div class="fi-form-section-hd">
          <h3 class="fi-form-section-title"><?= fi_icon('shopping-bag', 16) ?><span>کارت‌به‌کارت و پرداخت در محل</span></h3>
        </div>
        <label class="fi-toggle-row"><input type="checkbox" name="c2c_enabled" <?= !empty($shopCfg['card_to_card']['enabled']) ? 'checked' : '' ?>><span>فعال‌سازی کارت‌به‌کارت (با آپلود فیش واریزی)</span></label>
        <label class="fi-field"><span>شماره کارت</span>
          <input type="text" name="c2c_number" class="fi-input" dir="ltr" value="<?= $e($shopCfg['card_to_card']['card_number'] ?? '') ?>" placeholder="6037-9975-xxxx-xxxx">
        </label>
        <div class="fi-grid-2">
          <label class="fi-field"><span>نام صاحب کارت</span>
            <input type="text" name="c2c_holder" class="fi-input" value="<?= $e($shopCfg['card_to_card']['card_holder'] ?? '') ?>">
          </label>
          <label class="fi-field"><span>نام بانک</span>
            <input type="text" name="c2c_bank" class="fi-input" value="<?= $e($shopCfg['card_to_card']['bank_name'] ?? '') ?>">
          </label>
        </div>
        <label class="fi-toggle-row"><input type="checkbox" name="cod_enabled" <?= !empty($shopCfg['cod']['enabled']) ? 'checked' : '' ?>><span>فعال‌سازی پرداخت در محل (فقط کالای فیزیکی)</span></label>
      </div>

      <div class="fi-form-section">
        <div class="fi-form-section-hd">
          <h3 class="fi-form-section-title"><?= fi_icon('inbox', 16) ?><span>اعلان سفارش و وب‌هوک</span></h3>
        </div>
        <p class="fi-form-section-sub">از تنظیمات ایمیل و پیامک بخش کاربران برای ارسال اعلان‌ها استفاده می‌شود.</p>
        <label class="fi-field"><span>ایمیل مدیر برای دریافت اعلان سفارش</span>
          <input type="email" name="notif_admin_email" class="fi-input" dir="ltr" value="<?= $e($shopCfg['notifications']['admin_email'] ?? '') ?>" placeholder="orders@example.ir">
        </label>
        <label class="fi-toggle-row"><input type="checkbox" name="notif_cust_email" <?= !empty($shopCfg['notifications']['notify_customer_email']) ? 'checked' : '' ?>><span>ارسال ایمیل تأیید به مشتری</span></label>
        <label class="fi-toggle-row"><input type="checkbox" name="notif_cust_sms" <?= !empty($shopCfg['notifications']['notify_customer_sms']) ? 'checked' : '' ?>><span>ارسال پیامک تأیید به مشتری</span></label>
        <label class="fi-toggle-row"><input type="checkbox" name="wh_enabled" <?= !empty($shopCfg['webhooks']['enabled']) ? 'checked' : '' ?>><span>فعال‌سازی وب‌هوک خودکار سفارش‌ها</span></label>
        <div class="fi-grid-2">
          <label class="fi-field"><span>نشانی وب‌هوک (HTTPS)</span>
            <input type="url" name="wh_url" class="fi-input" dir="ltr" value="<?= $e($shopCfg['webhooks']['url'] ?? '') ?>" placeholder="https://crm.example.ir/webhooks/fastilie">
          </label>
          <label class="fi-field"><span>کلید امنیتی امضا <?= !empty($shopCfg['webhooks']['secret']) ? '(ذخیره‌شده)' : '' ?></span>
            <input type="password" name="wh_secret" class="fi-input" dir="ltr" autocomplete="new-password" placeholder="کلید مخفی وب‌هوک">
          </label>
        </div>
      </div>
    </div>

    <div class="fi-form-grid-2">
      <div class="fi-form-section">
        <div class="fi-form-section-hd">
          <h3 class="fi-form-section-title"><?= fi_icon('tag', 16) ?><span>مالیات بر ارزش افزوده</span></h3>
        </div>
        <label class="fi-toggle-row"><input type="checkbox" name="tax_enabled" <?= !empty($shopCfg['tax']['enabled']) ? 'checked' : '' ?>><span>فعال‌سازی محاسبه مالیات در سبد خرید و فاکتور</span></label>
        <div class="fi-grid-2">
          <label class="fi-field"><span>نرخ مالیات (درصد، مثلاً ۱۰)</span>
            <input type="number" name="tax_rate" class="fi-input" step="0.1" min="0" max="100" dir="ltr" value="<?= $e((string)($shopCfg['tax']['rate'] ?? 10)) ?>">
          </label>
          <label class="fi-field"><span>عنوان در سبد و فاکتور</span>
            <input type="text" name="tax_label" class="fi-input" value="<?= $e($shopCfg['tax']['label'] ?? 'مالیات بر ارزش افزوده') ?>">
          </label>
        </div>
        <label class="fi-toggle-row"><input type="checkbox" name="tax_apply_shipping" <?= !empty($shopCfg['tax']['apply_to_shipping']) ? 'checked' : '' ?>><span>اعمال مالیات روی هزینه ارسال</span></label>
        <label class="fi-toggle-row"><input type="checkbox" name="tax_included" <?= !empty($shopCfg['tax']['included_in_price']) ? 'checked' : '' ?>><span>قیمت محصولات شامل مالیات است (نمایش تفکیکی بدون افزایش مبلغ کل)</span></label>
      </div>

      <div class="fi-form-section">
        <div class="fi-form-section-hd">
          <h3 class="fi-form-section-title"><?= fi_icon('activity', 16) ?><span>مهلت پرداخت سبدهای باز</span></h3>
        </div>
        <p class="fi-form-section-sub">سفارش‌های در انتظار پرداخت پس از پایان این مهلت به‌صورت خودکار لغو و موجودی به انبار بازگردانده می‌شود.</p>
        <label class="fi-field"><span>مهلت پرداخت (دقیقه، بین ۵ تا ۱۴۴۰)</span>
          <input type="number" name="order_expire_minutes" class="fi-input" min="5" max="1440" dir="ltr" value="<?= (int)($shopCfg['order_expire_minutes'] ?? 20) ?>">
        </label>
      </div>
    </div>

    <div class="fi-form-section">
      <div class="fi-form-section-hd">
        <h3 class="fi-form-section-title"><?= fi_icon('file-text', 16) ?><span>مشخصات رسمی فروشنده در فاکتور A4</span></h3>
      </div>
      <p class="fi-form-section-sub">این اطلاعات در بالای فاکتور چاپی و PDF رسمی فروشگاه نمایش داده می‌شود.</p>
      <div class="fi-grid-2">
        <label class="fi-field"><span>نام فروشگاه یا شرکت فروشنده</span>
          <input type="text" name="seller_name" class="fi-input" value="<?= $e($shopCfg['seller_name'] ?? '') ?>" placeholder="فروشگاه اینترنتی …">
        </label>
        <label class="fi-field"><span>تلفن تماس فروشنده</span>
          <input type="text" name="seller_phone" class="fi-input" dir="ltr" value="<?= $e($shopCfg['seller_phone'] ?? '') ?>" placeholder="021-88776655">
        </label>
        <label class="fi-field"><span>کد اقتصادی / شناسه ملی</span>
          <input type="text" name="seller_economic_code" class="fi-input" dir="ltr" value="<?= $e($shopCfg['seller_economic_code'] ?? '') ?>" placeholder="4111...">
        </label>
        <label class="fi-field"><span>کد پستی ۱۰ رقمی</span>
          <input type="text" name="seller_postal_code" class="fi-input" dir="ltr" value="<?= $e($shopCfg['seller_postal_code'] ?? '') ?>" placeholder="1415566778">
        </label>
      </div>
      <label class="fi-field"><span>نشانی کامل فروشنده</span>
        <input type="text" name="seller_address" class="fi-input" value="<?= $e($shopCfg['seller_address'] ?? '') ?>" placeholder="تهران، خیابان …">
      </label>
    </div>

    <div class="fi-form-actions">
      <button type="submit" class="fi-btn fi-btn--primary">ذخیره تنظیمات پرداخت، مالیات و اعلان</button>
    </div>
  </form>
</section>
