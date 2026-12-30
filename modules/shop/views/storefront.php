<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/shop/store-layout.php';
$sfTheme = fi_store_theme_read(FASTILIE_ROOT);
// View: Shop Storefront Routes Map, Theme & Banner Slots (Unified Design System v2)
$sfRoutes = [
  ['title' => 'آرشیو فروشگاه (لیست و فیلتر محصولات)', 'url' => '/shop', 'custom' => ['shop.html', 'shop/index.html']],
  ['title' => 'سبد خرید', 'url' => '/cart', 'custom' => ['cart.html', 'cart/index.html']],
  ['title' => 'تسویه‌حساب و پرداخت', 'url' => '/checkout', 'custom' => ['checkout.html', 'checkout/index.html']],
  ['title' => 'پروفایل مشتری (سفارش‌ها و دانلودها)', 'url' => '/account', 'custom' => ['account.html', 'account/index.html']],
  ['title' => 'پیگیری سفارش مهمان', 'url' => '/track', 'custom' => ['track.html', 'track/index.html']],
  ['title' => 'قالب صفحه تکی محصول (/product/{slug}/)', 'url' => '', 'custom' => ['product.html', 'storage/modules/shop/product-template.html']],
];

$sfPlaceholders = [
  ['tag' => '{{TITLE}}', 'desc' => 'عنوان محصول'],
  ['tag' => '{{PRICE}}', 'desc' => 'قیمت فروش (فرمت‌شده با تومان)'],
  ['tag' => '{{COMPARE_PRICE}}', 'desc' => 'قیمت خط‌خورده قبلی (در صورت تخفیف)'],
  ['tag' => '{{EXCERPT}}', 'desc' => 'خلاصه کوتاه محصول'],
  ['tag' => '{{DESCRIPTION}}', 'desc' => 'توضیحات کامل محصول'],
  ['tag' => '{{IMAGE}}', 'desc' => 'آدرس تصویر شاخص محصول'],
  ['tag' => '{{GALLERY}}', 'desc' => 'گالری چندتصویری محصول'],
  ['tag' => '{{SLUG}}', 'desc' => 'نشانی انگلیسی محصول'],
  ['tag' => '{{AVAILABILITY}}', 'desc' => 'وضعیت موجودی انبار'],
  ['tag' => '{{CATEGORY}}', 'desc' => 'نام دسته‌بندی محصول'],
  ['tag' => '{{BREADCRUMB}}', 'desc' => 'مسیر راهنما (خانه / فروشگاه / محصول)'],
  ['tag' => '{{RELATED_PRODUCTS}}', 'desc' => 'کارت محصولات مشابه (تا ۴ محصول)'],
];
?>
<section class="sh-pane<?= $activeTab === 'storefront' ? ' active' : '' ?>" id="pane-storefront">
  <div class="fi-stack-md">
    <div class="fi-card">
      <div class="fi-card-hd">
        <div>
          <h2 class="fi-card-title">نقشه صفحات و لینک‌های ویترین فروشگاه</h2>
          <p class="fi-card-sub">همه صفحات زیر آماده هستند؛ هر زمان فایل HTML اختصاصی هم‌نامش را در ریشه سایت آپلود کنید، خودکار جایگزین می‌شود.</p>
        </div>
        <div class="fi-row-gap">
          <button type="button" class="fi-btn fi-btn--primary fi-btn--sm" id="rebuildSsrBtn">بازسازی صفحات محصولات</button>
          <?php if (fi_admin_can('site')): ?>
            <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/site.php">مدیریت فایل‌های قالب ↗</a>
          <?php endif; ?>
        </div>
      </div>

      <div class="fi-table-wrap">
        <table class="fi-table fi-zebra">
          <thead>
            <tr>
              <th>صفحه فروشگاه</th>
              <th>آدرس عمومی</th>
              <th>فایل قالب جایگزین</th>
              <th>وضعیت فعلی</th>
              <th class="fi-col-160">دسترسی سریع</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($sfRoutes as $rt): ?>
              <?php
                $matchedFile = '';
                foreach ($rt['custom'] as $cf) {
                  if (is_file(FASTILIE_ROOT . '/' . $cf)) { $matchedFile = $cf; break; }
                }
              ?>
              <tr>
                <td><b><?= $e($rt['title']) ?></b></td>
                <td dir="ltr"><?= $rt['url'] !== '' ? '<code>' . $e($rt['url']) . '</code>' : '<code>/product/{slug}/</code>' ?></td>
                <td dir="ltr" class="fi-page-url"><?= $e($rt['custom'][0]) ?></td>
                <td>
                  <?php if ($matchedFile !== ''): ?>
                    <span class="fi-badge fi-badge--ok">قالب اختصاصی (<?= $e($matchedFile) ?>)</span>
                  <?php else: ?>
                    <span class="fi-badge fi-badge--neutral">پیش‌فرض فستی‌لای</span>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="fi-row-actions">
                    <?php if ($rt['url'] !== ''): ?>
                      <a class="fi-btn fi-btn--secondary fi-btn--sm" href="<?= $e($rt['url']) ?>" target="_blank" rel="noopener">مشاهده ↗</a>
                      <button type="button" class="fi-btn fi-btn--ghost fi-btn--sm" data-copy-text="<?= $e($rt['url']) ?>">کپی</button>
                    <?php else: ?>
                      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-copy-text="product.html">کپی نام فایل</button>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="fi-card">
      <div class="fi-card-hd">
        <div>
          <h2 class="fi-card-title">رنگ اصلی ویترین فروشگاه</h2>
          <p class="fi-card-sub">رنگ دکمه‌ها و لینک‌های صفحات فروشگاه را هماهنگ با برند خود انتخاب کنید (مستقل از رنگ پنل مدیریت).</p>
        </div>
      </div>
      <div class="fi-sf-color-row">
        <input type="color" id="sfPrimaryColor" value="<?= $e($sfTheme['primary']) ?>" class="fi-sf-color-picker" aria-label="انتخاب رنگ اصلی ویترین">
        <input type="text" id="sfPrimaryHex" value="<?= $e($sfTheme['primary']) ?>" class="fi-input fi-sf-hex-input" dir="ltr" aria-label="کد رنگ هگز">
        <div class="fi-sf-presets">
          <?php foreach (['#5b3fd9' => 'بنفش فستی‌لای', '#18181b' => 'ذغالی', '#2563eb' => 'آبی', '#059669' => 'زمردی', '#ea580c' => 'نارنجی', '#be123c' => 'زرشکی'] as $hx => $nm): ?>
            <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-sf-preset="<?= $hx ?>"><?= $nm ?></button>
          <?php endforeach; ?>
        </div>
        <button type="button" id="sfSaveThemeBtn" class="fi-btn fi-btn--primary fi-btn--sm">ذخیره ظاهر ویترین</button>
      </div>
      <label class="fi-toggle-row fi-sf-divider-toggle">
        <input type="checkbox" id="sfShowPoweredBy" <?= !empty($sfTheme['show_powered_by']) ? 'checked' : '' ?>>
        <span>نمایش امضای «قدرت‌گرفته از Fastilie» در فوتر و صفحات سیستمی (برای تحویل اختصاصی می‌توانید خاموش کنید)</span>
      </label>
    </div>

    <div class="fi-form-grid-2">
      <div class="fi-card">
        <div class="fi-card-hd">
          <div>
            <h2 class="fi-card-title">جایگاه‌های بنر تبلیغاتی فروشگاه</h2>
            <p class="fi-card-sub">بنرها و اسلایدرهای بخش کمپین‌ها خودکار در این جایگاه‌ها نمایش داده می‌شوند.</p>
          </div>
          <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/campaigns/admin.php">مدیریت بنرها ↗</a>
        </div>
        <div class="fi-stack-sm">
          <div class="fi-sf-banner-slot">
            <div>
              <div class="fi-sf-banner-title">بنر بالای آرشیو فروشگاه</div>
              <div class="fi-sf-banner-code" dir="ltr"><code>&lt;div data-fi-banner="shop_top"&gt;&lt;/div&gt;</code></div>
            </div>
            <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-copy-text='<div data-fi-banner="shop_top"></div>'>کپی کد</button>
          </div>
          <div class="fi-sf-banner-slot">
            <div>
              <div class="fi-sf-banner-title">بنر صفحه تکی محصول</div>
              <div class="fi-sf-banner-code" dir="ltr"><code>&lt;div data-fi-banner="shop_product"&gt;&lt;/div&gt;</code></div>
            </div>
            <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-copy-text='<div data-fi-banner="shop_product"></div>'>کپی کد</button>
          </div>
        </div>
      </div>

      <div class="fi-card">
        <div class="fi-card-hd">
          <div>
            <h2 class="fi-card-title">متغیرهای قالب اختصاصی محصول (product.html)</h2>
            <p class="fi-card-sub">برای کپی کردن هر متغیر روی آن کلیک کنید و پس از آپلود قالب، دکمه «بازسازی صفحات محصولات» را بزنید.</p>
          </div>
        </div>
        <div class="fi-sf-tags">
          <?php foreach ($sfPlaceholders as $ph): ?>
            <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm fi-sf-tag-btn" data-copy-text="<?= $e($ph['tag']) ?>" title="<?= $e($ph['desc']) ?>" dir="ltr">
              <?= $e($ph['tag']) ?>
            </button>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</section>
