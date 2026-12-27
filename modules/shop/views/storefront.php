<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/shop/store-layout.php';
$sfTheme = fi_store_theme_read(FASTILIE_ROOT);
// View: Shop Storefront Routes Map, Banner Slots & Custom product.html Guide (Phase 2)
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
  ['tag' => '{{DESCRIPTION}}', 'desc' => 'توضیحات کامل (HTML امن)'],
  ['tag' => '{{IMAGE}}', 'desc' => 'آدرس تصویر شاخص محصول'],
  ['tag' => '{{GALLERY}}', 'desc' => 'گالری چندتصویری محصول (بندانگشتی‌های قابل کلیک)'],
  ['tag' => '{{SLUG}}', 'desc' => 'نامک انگلیسی محصول'],
  ['tag' => '{{AVAILABILITY}}', 'desc' => 'وضعیت موجودی انبار'],
  ['tag' => '{{CATEGORY}}', 'desc' => 'نام دسته‌بندی محصول'],
  ['tag' => '{{BREADCRUMB}}', 'desc' => 'بردکرامب بصری آماده (خانه / فروشگاه / محصول)'],
  ['tag' => '{{RELATED_PRODUCTS}}', 'desc' => 'کارت محصولات مشابه (تا ۴ محصول)'],
];
?>
<section class="sh-pane<?= $activeTab === 'storefront' ? ' active' : '' ?>" id="pane-storefront">
  <div class="fi-card">
    <div class="fi-card-hd">
      <div>
        <h2 class="fi-card-title">نقشه صفحات و لینک‌های ویترین فروشگاه</h2>
        <p class="fi-card-sub">همه صفحات زیر به‌صورت پیش‌فرض آماده هستند؛ هر زمان فایل HTML اختصاصی هم‌نامش را در ریشه سایت آپلود کنید، خودکار جایگزین می‌شود.</p>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <button type="button" class="fi-btn fi-btn--primary fi-btn--sm" id="rebuildSsrBtn">بازسازی صفحات محصولات (SSR)</button>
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
            <th style="width:160px">دسترسی سریع</th>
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
              <td dir="ltr" style="font-size:11px;color:var(--fi-muted)"><?= $e($rt['custom'][0]) ?></td>
              <td>
                <?php if ($matchedFile !== ''): ?>
                  <span class="fi-badge fi-badge--ok">قالب اختصاصی (<?= $e($matchedFile) ?>)</span>
                <?php else: ?>
                  <span class="fi-badge fi-badge--neutral">پیش‌فرض فستیلی</span>
                <?php endif; ?>
              </td>
              <td>
                <div style="display:flex;gap:6px">
                  <?php if ($rt['url'] !== ''): ?>
                    <a class="fi-btn fi-btn--secondary fi-btn--sm" href="<?= $e($rt['url']) ?>" target="_blank" rel="noopener">مشاهده ↗</a>
                    <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-copy-text="<?= $e($rt['url']) ?>">کپی</button>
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
        <p class="fi-card-sub">رنگ دکمه‌ها، لینک‌ها و المان‌های صفحات پیش‌فرض فروشگاه و صفحه محصول را هماهنگ با هویت برند سایت خود انتخاب کنید (مستقل از رنگ پنل مدیریت).</p>
      </div>
    </div>
    <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
      <input type="color" id="sfPrimaryColor" value="<?= $e($sfTheme['primary']) ?>" style="width:48px;height:40px;padding:2px;border:1px solid var(--fi-border);border-radius:10px;background:var(--fi-surface);cursor:pointer">
      <input type="text" id="sfPrimaryHex" value="<?= $e($sfTheme['primary']) ?>" class="fi-input" dir="ltr" style="width:120px;font-family:monospace">
      <div style="display:flex;gap:6px;flex-wrap:wrap">
        <?php foreach (['#5b3fd9' => 'بنفش فستی‌لای', '#18181b' => 'ذغالی', '#2563eb' => 'آبی', '#059669' => 'زمردی', '#ea580c' => 'نارنجی', '#be123c' => 'زرشکی'] as $hx => $nm): ?>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-sf-preset="<?= $hx ?>" style="display:inline-flex;align-items:center;gap:5px">
            <span style="width:12px;height:12px;border-radius:999px;background:<?= $hx ?>;display:inline-block"></span><?= $nm ?>
          </button>
        <?php endforeach; ?>
      </div>
      <button type="button" id="sfSaveThemeBtn" class="fi-btn fi-btn--primary fi-btn--sm">ذخیره تنظیمات ظاهر</button>
    </div>
    <label style="display:inline-flex;align-items:center;gap:8px;margin-top:14px;padding-top:12px;border-top:1px solid var(--fi-border);font-size:13px;font-weight:600;cursor:pointer;color:var(--fi-text)">
      <input type="checkbox" id="sfShowPoweredBy" <?= !empty($sfTheme['show_powered_by']) ? 'checked' : '' ?> style="width:16px;height:16px;accent-color:var(--fi-primary)">
      <span>نمایش امضای «قدرت‌گرفته از Fastilie» در فوتر و صفحات سیستمی (برای تحویل کاملاً وایت‌لیبل به کارفرما می‌توانید خاموش کنید)</span>
    </label>
  </div>

  <div class="sh-grid-2">
    <div class="fi-card">
      <div class="fi-card-hd">
        <div>
          <h2 class="fi-card-title">جایگاه‌های بنر تبلیغاتی فروشگاه</h2>
          <p class="fi-card-sub">بنرها و اسلایدرهای ساخته‌شده در بخش کمپین‌ها به‌صورت خودکار در این جایگاه‌ها نمایش داده می‌شوند.</p>
        </div>
        <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/campaigns/admin.php">مدیریت بنرها ↗</a>
      </div>
      <div style="display:grid;gap:10px">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 12px;border:1px solid var(--fi-border);border-radius:10px;background:var(--fi-surface-alt)">
          <div>
            <b style="font-size:13px">بنر بالای آرشیو فروشگاه</b>
            <div style="font-size:11px;color:var(--fi-muted);margin-top:3px" dir="ltr"><code>&lt;div data-fi-banner="shop_top"&gt;&lt;/div&gt;</code></div>
          </div>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-copy-text='<div data-fi-banner="shop_top"></div>'>کپی کد</button>
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 12px;border:1px solid var(--fi-border);border-radius:10px;background:var(--fi-surface-alt)">
          <div>
            <b style="font-size:13px">بنر صفحه تکی محصول</b>
            <div style="font-size:11px;color:var(--fi-muted);margin-top:3px" dir="ltr"><code>&lt;div data-fi-banner="shop_product"&gt;&lt;/div&gt;</code></div>
          </div>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-copy-text='<div data-fi-banner="shop_product"></div>'>کپی کد</button>
        </div>
      </div>
    </div>

    <div class="fi-card">
      <div class="fi-card-hd">
        <div>
          <h2 class="fi-card-title">تگ‌های قالب اختصاصی محصول (product.html)</h2>
          <p class="fi-card-sub">برای کپی کردن هر متغیر در قالب اختصاصی روی آن کلیک کنید؛ پس از آپلود قالب، دکمه «بازسازی صفحات محصولات» را بزنید.</p>
        </div>
      </div>
      <div style="display:flex;flex-wrap:wrap;gap:6px">
        <?php foreach ($sfPlaceholders as $ph): ?>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-copy-text="<?= $e($ph['tag']) ?>" title="<?= $e($ph['desc']) ?>" dir="ltr" style="font-family:monospace;font-size:11px">
            <?= $e($ph['tag']) ?>
          </button>
        <?php endforeach; ?>
      </div>
      <p class="fi-help" style="margin-top:10px">تگ‌های <code>{{GALLERY}}</code>، <code>{{BREADCRUMB}}</code> و <code>{{RELATED_PRODUCTS}}</code> به‌صورت خودکار بردکرامب بصری و بخش «محصولات مشابه» را در هر کجای قالب شما تزریق می‌کنند.</p>
    </div>
  </div>
</section>
