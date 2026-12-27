<?php
declare(strict_types=1);
// View: Shop Payments
?>
      <section class="sh-pane<?= $activeTab === 'payments' ? ' active' : '' ?>" id="pane-payments">
        <div class="sh-card">
          <h2>تنظیمات درگاه‌های پرداخت ایرانی و اعلان سفارش</h2>
          <p class="sh-muted">کلیدهای درگاه با دسترسی <code>0600</code> در مسیر امن ذخیره می‌شوند و هرگز در خروجی عمومی نمایش داده نمی‌شوند. برای حفظ کلید قبلی، فیلد آن را خالی بگذارید.</p>
          <form id="paySettingsForm" class="sh-form">
            <div class="sh-grid-2">
              <div class="sh-card" style="margin:0">
                <h2>زرین‌پال (ZarinPal v4)</h2>
                <label><input type="checkbox" name="zp_enabled" <?= !empty($shopCfg['zarinpal']['enabled']) ? 'checked' : '' ?>> فعال‌سازی زرین‌پال</label>
                <label><input type="checkbox" name="zp_sandbox" <?= !empty($shopCfg['zarinpal']['sandbox']) ? 'checked' : '' ?>> حالت آزمایشی (Sandbox)</label>
                <label>کد پذیرنده (Merchant ID) <?= !empty($shopCfg['zarinpal']['merchant_id']) ? '(ذخیره شده)' : '' ?>
                  <input type="password" name="zp_merchant" dir="ltr" autocomplete="new-password" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx">
                </label>
              </div>
              <div class="sh-card" style="margin:0">
                <h2>زیبال (Zibal)</h2>
                <label><input type="checkbox" name="zb_enabled" <?= !empty($shopCfg['zibal']['enabled']) ? 'checked' : '' ?>> فعال‌سازی زیبال</label>
                <label><input type="checkbox" name="zb_sandbox" <?= !empty($shopCfg['zibal']['sandbox']) ? 'checked' : '' ?>> حالت آزمایشی (Sandbox)</label>
                <label>کد پذیرنده (Merchant) <?= !empty($shopCfg['zibal']['merchant']) ? '(ذخیره شده)' : '' ?>
                  <input type="password" name="zb_merchant" dir="ltr" autocomplete="new-password" placeholder="zibal merchant">
                </label>
              </div>
            </div>
            <div class="sh-grid-2">
              <div class="sh-card" style="margin:0">
                <h2>کارت‌به‌کارت و پرداخت در محل</h2>
                <label><input type="checkbox" name="c2c_enabled" <?= !empty($shopCfg['card_to_card']['enabled']) ? 'checked' : '' ?>> فعال‌سازی کارت‌به‌کارت (با آپلود فیش)</label>
                <label>شماره کارت
                  <input type="text" name="c2c_number" dir="ltr" value="<?= $e($shopCfg['card_to_card']['card_number'] ?? '') ?>" placeholder="6037-9975-xxxx-xxxx">
                </label>
                <label>نام صاحب کارت
                  <input type="text" name="c2c_holder" value="<?= $e($shopCfg['card_to_card']['card_holder'] ?? '') ?>">
                </label>
                <label>نام بانک
                  <input type="text" name="c2c_bank" value="<?= $e($shopCfg['card_to_card']['bank_name'] ?? '') ?>">
                </label>
                <label style="margin-top:8px"><input type="checkbox" name="cod_enabled" <?= !empty($shopCfg['cod']['enabled']) ? 'checked' : '' ?>> فعال‌سازی پرداخت در محل (فقط کالای فیزیکی)</label>
              </div>
              <div class="sh-card" style="margin:0">
                <h2>اعلان ایمیل و پیامک سفارش</h2>
                <p class="sh-muted">از تنظیمات SMTP و پیامک ماژول کاربران استفاده می‌شود.</p>
                <label>ایمیل مدیر برای دریافت اعلان سفارش
                  <input type="email" name="notif_admin_email" dir="ltr" value="<?= $e($shopCfg['notifications']['admin_email'] ?? '') ?>" placeholder="orders@example.ir">
                </label>
                <label><input type="checkbox" name="notif_cust_email" <?= !empty($shopCfg['notifications']['notify_customer_email']) ? 'checked' : '' ?>> ارسال ایمیل تأیید به مشتری</label>
                <label><input type="checkbox" name="notif_cust_sms" <?= !empty($shopCfg['notifications']['notify_customer_sms']) ? 'checked' : '' ?>> ارسال پیامک تأیید به مشتری</label>
                <h2 style="margin-top:12px">وب‌هوک سفارش‌ها (HMAC-SHA256)</h2>
                <label><input type="checkbox" name="wh_enabled" <?= !empty($shopCfg['webhooks']['enabled']) ? 'checked' : '' ?>> فعال‌سازی وب‌هوک سفارش‌ها</label>
                <label>آدرس Webhook (فقط URL عمومی HTTPS)
                  <input type="url" name="wh_url" dir="ltr" value="<?= $e($shopCfg['webhooks']['url'] ?? '') ?>" placeholder="https://crm.example.ir/webhooks/fastilie">
                </label>
                <label>کلید امضای HMAC <?= !empty($shopCfg['webhooks']['secret']) ? '(ذخیره شده)' : '' ?>
                  <input type="password" name="wh_secret" dir="ltr" autocomplete="new-password" placeholder="webhook-secret">
                </label>
              </div>
            </div>
            <div class="sh-grid-2">
              <div class="sh-card" style="margin:0">
                <h2>مالیات بر ارزش افزوده (VAT / Tax)</h2>
                <label><input type="checkbox" name="tax_enabled" <?= !empty($shopCfg['tax']['enabled']) ? 'checked' : '' ?>> فعال‌سازی محاسبه مالیات در سبد و فاکتور</label>
                <label>نرخ مالیات (درصد، مثلاً 10)
                  <input type="number" name="tax_rate" step="0.1" min="0" max="100" dir="ltr" value="<?= $e((string)($shopCfg['tax']['rate'] ?? 10)) ?>">
                </label>
                <label>عنوان در سبد و فاکتور
                  <input type="text" name="tax_label" value="<?= $e($shopCfg['tax']['label'] ?? 'مالیات بر ارزش افزوده') ?>">
                </label>
                <label><input type="checkbox" name="tax_apply_shipping" <?= !empty($shopCfg['tax']['apply_to_shipping']) ? 'checked' : '' ?>> اعمال مالیات روی هزینه ارسال</label>
                <label><input type="checkbox" name="tax_included" <?= !empty($shopCfg['tax']['included_in_price']) ? 'checked' : '' ?>> قیمت محصولات شامل مالیات است (نمایش تفکیکی بدون افزایش مبلغ کل)</label>
              </div>
              <div class="sh-card" style="margin:0">
                <h2>انقضای سبدهای پرداخت‌نشده</h2>
                <p class="sh-muted">سفارش‌های در انتظار پرداخت پس از این مدت به صورت خودکار لغو و موجودی به انبار بازگردانده می‌شود.</p>
                <label>مهلت پرداخت (دقیقه، بین ۵ تا ۱۴۴۰)
                  <input type="number" name="order_expire_minutes" min="5" max="1440" dir="ltr" value="<?= (int)($shopCfg['order_expire_minutes'] ?? 20) ?>">
                </label>
              </div>
            </div>
            <div class="sh-card" style="margin:0">
              <h2>مشخصات رسمی فروشنده در فاکتور A4</h2>
              <p class="sh-muted">این اطلاعات در بالای فاکتور چاپی/PDF رسمی فروشگاه نمایش داده می‌شود.</p>
              <div class="sh-grid-2">
                <label>نام فروشگاه / شرکت فروشنده
                  <input type="text" name="seller_name" value="<?= $e($shopCfg['seller_name'] ?? '') ?>" placeholder="فروشگاه اینترنتی ...">
                </label>
                <label>تلفن تماس فروشنده
                  <input type="text" name="seller_phone" dir="ltr" value="<?= $e($shopCfg['seller_phone'] ?? '') ?>" placeholder="021-88776655">
                </label>
                <label>کد اقتصادی / شناسه ملی
                  <input type="text" name="seller_economic_code" dir="ltr" value="<?= $e($shopCfg['seller_economic_code'] ?? '') ?>" placeholder="4111...">
                </label>
                <label>کد پستی ۱۰ رقمی
                  <input type="text" name="seller_postal_code" dir="ltr" value="<?= $e($shopCfg['seller_postal_code'] ?? '') ?>" placeholder="1415566778">
                </label>
              </div>
              <label style="margin-top:8px">نشانی کامل فروشنده
                <input type="text" name="seller_address" value="<?= $e($shopCfg['seller_address'] ?? '') ?>" placeholder="تهران، خیابان ...">
              </label>
            </div>
            <div class="sh-actions">
              <button type="submit" class="sh-btn">ذخیره تنظیمات پرداخت، مالیات و اعلان</button>
            </div>
          </form>
        </div>
      </section>
