<?php
declare(strict_types=1);
/**
 * View Partial: 4-Step Custom Theme, Cloner, Module & AI Connection Hub (admin/site.php?tab=integration)
 */
$tbBridge = fi_theme_bridge_read(FASTILIE_ROOT);
$tbMatrix = fi_theme_bridge_status_matrix(FASTILIE_ROOT);
$tbPrompts = fi_theme_bridge_master_prompts();
$tbHasIndex = is_file(FASTILIE_ROOT . '/index.html');
$tbShopEnabled = function_exists('fi_module_enabled') && fi_module_enabled('shop');
$tbWpmEnabled = function_exists('fi_module_enabled') && fi_module_enabled('wp-migrator');
$tbDefaultPromptKey = $tbShopEnabled ? 'shop' : 'corporate';
$tbDefaultPrompt = $tbPrompts[$tbDefaultPromptKey] ?? ($tbPrompts['corporate'] ?? '');
$tbActiveMods = [];
if (function_exists('fi_modules_discover')) {
  foreach (fi_modules_discover(FASTILIE_ROOT, true) as $m) {
    $tbActiveMods[] = (string)($m['name'] ?? $m['slug'] ?? '');
  }
}
?>
<section class="panel fi-card" id="theme-integration">
  <div class="fi-ti-head">
    <div class="fi-flex-between fi-mb-8">
      <h2 class="fi-m-0">مسیر ۴گامه ساخت قالب اختصاصی و اتصال به بک‌اند</h2>
      <div class="fi-guide-actions">
        <a class="fi-btn fi-btn--primary fi-btn--sm" href="/admin/site.php?tab=upload">آپلود و پیش‌نمایش امن ZIP</a>
        <?php if (function_exists('fi_admin_role') && fi_admin_role() === 'owner'): ?>
          <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/site.php?tab=module-dev">ساخت ماژول PHP سفارشی</a>
        <?php endif; ?>
      </div>
    </div>
    <p class="fi-ti-sub">در فستی‌لای محدود به قالب آماده نیستید؛ ظاهر سایت را هرطور دوست دارید بسازید و تیکه‌تیکه یا یکجا به بک‌اند متصل کنید.</p>
  </div>

  <div class="fi-guide-grid">
    <div class="fi-guide-step">
      <span class="fi-badge fi-badge--neutral">گام ۱ — آماده کردن ظاهر</span>
      <h4 class="fi-guide-step-title">طراحی، کلون یا قالب پایه</h4>
      <p class="fi-muted-xs fi-guide-step-text">طراحی در فیگما، <b>کلون کردن ظاهر هر سایت آنلاین با کلونر</b> و ریفاین با هوش مصنوعی، یا شروع از قالب پایه. نیازی به مسترپرامپت سنگین نیست.</p>
    </div>

    <div class="fi-guide-step">
      <span class="fi-badge fi-badge--neutral">گام ۲ — فیچر خارج از هسته؟</span>
      <h4 class="fi-guide-step-title">اول ماژول، بعد فرانت</h4>
      <p class="fi-muted-xs fi-guide-step-text">
        ماژول‌های فعال فعلی: <b><?= $e($tbActiveMods ? implode('، ', array_slice($tbActiveMods, 0, 6)) : 'وبلاگ، فرم‌ها، فروشگاه') ?></b>.
        فیچر دیگری می‌خواهید؟
        <?php if (function_exists('fi_admin_role') && fi_admin_role() === 'owner'): ?>
          <a href="/admin/site.php?tab=module-dev">ماژولش را بسازید</a> و در <a href="/admin/system.php?tab=db#moduleInstallBox">نصب ماژول</a> اضافه کنید تا توکن‌هایش آماده شود.
        <?php else: ?>
          مالک سایت می‌تواند هر ماژول PHP دلخواهی به سیستم اضافه کند.
        <?php endif; ?>
      </p>
    </div>

    <div class="fi-guide-step">
      <span class="fi-badge fi-badge--neutral">گام ۳ — اتصال تیکه‌تیکه HTML</span>
      <h4 class="fi-guide-step-title">هدر و فوتر یکسان، بقیه آزاد</h4>
      <p class="fi-muted-xs fi-guide-step-text">هر صفحه (صفحه اصلی، لندینگ، وبلاگ، فرم) را می‌توانید جداگانه با پرامپت‌های سبک زیر به ویرایشگر بصری و بک‌اند وصل کنید؛ فقط <a href="#global-partials">هدر و فوتر سراسری</a> را یکسان نگه دارید.</p>
    </div>

    <div class="fi-guide-step">
      <span class="fi-badge fi-badge--neutral">گام ۴ — پیش‌نمایش امن و انتشار</span>
      <h4 class="fi-guide-step-title">بررسی خودکار پیش از انتشار</h4>
      <p class="fi-muted-xs fi-guide-step-text">فایل ZIP را در <a href="/admin/site.php?tab=upload">تب قالب و نسخه‌ها</a> آپلود کنید؛ سیستم لینک‌های شکسته و تداخل هدر/فوتر را بررسی می‌کند و پیش‌نمایش زنده می‌دهد.</p>
    </div>
  </div>

  <div id="wp-theme-guide" class="fi-guide-banner">
    <div class="fi-guide-banner-text">
      <b>سایت فعلی‌تان وردپرسی است؟</b>
      برای ظاهر سایت از همین گام‌های بالا (کلون صفحات ← تمیزکاری HTML ← اتصال به بک‌اند) استفاده کنید؛ و مزیت اضافه شما این است که کل دیتا (مقالات، محصولات، رسانه‌ها و کاربران) را مستقیم می‌توانید منتقل کنید.
    </div>
    <?php if ($tbWpmEnabled): ?>
      <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/wp-migrator/admin.php">رفتن به مهاجرت از وردپرس</a>
    <?php endif; ?>
  </div>

  <h3 class="fi-guide-heading">پرامپت‌های سبک اتصال تکه‌تکه برای هوش مصنوعی</h3>
  <div class="prompt-tabs" id="tbPromptTabs" role="tablist">
    <button type="button" class="prompt-tab<?= $tbDefaultPromptKey === 'corporate' ? ' active' : '' ?>" data-tb-prompt="corporate">قالب شرکتی و شخصی</button>
    <button type="button" class="prompt-tab" data-tb-prompt="blog">قالب وبلاگ و مقاله</button>
    <?php if ($tbShopEnabled): ?>
      <button type="button" class="prompt-tab<?= $tbDefaultPromptKey === 'shop' ? ' active' : '' ?>" data-tb-prompt="shop">قالب فروشگاهی کامل</button>
    <?php endif; ?>
    <button type="button" class="prompt-tab" data-tb-prompt="snippet_page">تک‌صفحه (لندینگ / خدمات)</button>
    <button type="button" class="prompt-tab" data-tb-prompt="snippet_form">فرم تماس و مشاوره</button>
    <button type="button" class="prompt-tab" data-tb-prompt="snippet_auth">ورود، ثبت‌نام و حساب کاربری</button>
  </div>

  <textarea id="tbPromptBox" class="fi-textarea fi-ti-prompt prompt-box" readonly><?= $e($tbDefaultPrompt) ?></textarea>
  <script type="application/json" id="tbPromptsJson" nonce="<?= fi_csp_nonce() ?>"><?= str_replace('</', '<\/', (string)json_encode($tbPrompts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></script>

  <div class="actions fi-row-actions fi-ti-actions">
    <button type="button" class="fi-btn fi-btn--primary" id="tbCopyBtn">کپی پرامپت انتخاب‌شده</button>
    <a class="fi-btn fi-btn--secondary" href="/admin/site.php?tab=upload">آپلود و پیش‌نمایش امن ZIP</a>
  </div>

  <?php if ($tbShopEnabled): ?>
  <details class="fi-details-box fi-details-gap">
    <summary>کد اتصال آخرین محصولات فروشگاه در صفحه اصلی قالب اختصاصی (<code>data-fi-shop="latest"</code>)</summary>
    <p class="fi-muted-xs fi-details-hint">این بلوک را در هر فایل HTML ریشه (مثل <code>index.html</code>) قرار دهید؛ با هر بار ذخیره یا آپدیت CSV محصولات، کارت‌ها به‌صورت خودکار و استاتیک به‌روز می‌شوند (ویژگی <code>data-fi-category</code> اختیاری است):</p>
    <pre dir="ltr" class="fi-code-area fi-code-pre">&lt;div data-fi-shop="latest" data-fi-limit="4"&gt;
  &lt;article data-fi-template="product-card"&gt;
    &lt;a data-fi-slot="product-link" href="#"&gt;
      &lt;img data-fi-slot="product-image" src="/assets/placeholder.svg" alt=""&gt;
      &lt;span data-fi-slot="product-category"&gt;&lt;/span&gt;
      &lt;h3 data-fi-slot="product-title"&gt;&lt;/h3&gt;
      &lt;del data-fi-slot="product-compare-price"&gt;&lt;/del&gt;
      &lt;strong data-fi-slot="product-price"&gt;&lt;/strong&gt;
      &lt;span data-fi-slot="product-stock"&gt;&lt;/span&gt;
    &lt;/a&gt;
  &lt;/article&gt;
&lt;/div&gt;</pre>
  </details>
  <?php endif; ?>

  <div class="fi-table-wrap fi-ti-table-wrap">
    <table class="fi-table fi-zebra">
      <thead>
        <tr>
          <th>بخش</th>
          <th>صفحه</th>
          <th>نشانی</th>
          <th>فایل قالب اختصاصی</th>
          <th>وضعیت فعلی</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($tbMatrix as $row): ?>
          <tr>
            <td><span class="fi-badge fi-badge--neutral"><?= $e($row['group']) ?></span></td>
            <td><b><?= $e($row['title']) ?></b></td>
            <td dir="ltr" class="fi-dir-ltr"><code><?= $e($row['url']) ?></code></td>
            <td dir="ltr" class="fi-dir-ltr fi-ti-override"><?= $e($row['override_hint']) ?></td>
            <td class="fi-nowrap-actions">
              <?php if ($row['mode'] === 'custom'): ?>
                <span class="fi-badge fi-badge--ok">قالب اختصاصی (<?= $e($row['matched']) ?>)</span>
              <?php elseif ($row['mode'] === 'synced'): ?>
                <span class="fi-badge fi-badge--ok"><?= $row['focused'] ? 'پیش‌فرض متمرکز + رنگ برند' : 'پیش‌فرض + همگام با برند و منو' ?></span>
              <?php else: ?>
                <span class="fi-badge fi-badge--neutral">پیش‌فرض فستی‌لای</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div id="tbNotice" class="msg-box" role="status" aria-live="polite"></div>

  <?php if (!empty($tbBridge['enabled'])): ?>
    <div class="fi-band-ok">
      <div class="fi-band-ok-row">
        <div>
          <b>همگام‌سازی برند و منو برای صفحات پیش‌فرض فعال است</b>
          <?php if (!empty($tbBridge['synced_at'])): ?>
            <span class="fi-muted-sm fi-tabular"> (آخرین بروزرسانی: <?= $e($fmtDate($tbBridge['synced_at'])) ?>)</span>
          <?php endif; ?>
        </div>
        <div class="actions fi-row-actions fi-nowrap-actions">
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="tbSyncBtn"<?= $tbHasIndex ? '' : ' disabled' ?>>بروزرسانی از صفحه اصلی</button>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="tbResetBtn">بازگشت به پیش‌فرض</button>
        </div>
      </div>
      <div class="fi-band-meta">
        <span class="fi-badge fi-badge--neutral">برند: <b><?= $e($tbBridge['site_name'] ?: '—') ?></b></span>
        <span class="fi-badge fi-badge--neutral fi-tabular">لینک‌های منو: <b><?= count($tbBridge['nav_links']) ?></b></span>
        <span class="fi-badge fi-badge--neutral fi-tabular">لینک‌های فوتر: <b><?= count($tbBridge['footer_links']) ?></b></span>
        <?php if (!empty($tbBridge['primary'])): ?>
          <span class="fi-badge fi-badge--neutral">رنگ برند: <code dir="ltr"><?= $e($tbBridge['primary']) ?></code></span>
        <?php endif; ?>
      </div>
    </div>
  <?php else: ?>
    <details class="fi-ti-details">
      <summary>همگام‌سازی اختیاری هدر و فوتر روی صفحات پیش‌فرض (در صورت نیاز)</summary>
      <p>اگر صفحات سایت شما به‌درستی نمایش داده می‌شوند، نیازی به این گزینه نیست. این ابزار زمانی کاربرد دارد که بخواهید لوگو، منو و فوتر صفحه اصلی را روی صفحات پیش‌فرض وبلاگ<?= $tbShopEnabled ? ' و فروشگاه' : '' ?> اعمال کنید.</p>
      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="tbSyncBtn"<?= $tbHasIndex ? '' : ' disabled' ?>>همگام‌سازی هدر، منو و فوتر</button>
    </details>
  <?php endif; ?>
</section>
