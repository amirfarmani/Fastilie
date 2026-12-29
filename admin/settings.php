<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';
require_once __DIR__ . '/layout.php';
fi_start_session();
if (!fi_logged_in()) { header('Location: /admin/'); exit; }

$role = fi_admin_role();
$isOwner = ($role === 'owner');
$modOn = static fn(string $slug): bool => !function_exists('fi_module_enabled') || fi_module_enabled($slug, FASTILIE_ROOT);
$canSite = fi_admin_can('site');
$canSeo = fi_admin_can('seo');
$canContent = fi_admin_can('content');
$canShop = $modOn('shop') && (fi_admin_can('shop') || fi_admin_can('orders'));
$canOrders = $modOn('shop') && fi_admin_can('orders');
$canSettings = $isOwner || fi_admin_can('settings');
$canWpMig = $canSettings && $modOn('wp-migrator');

$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

fi_admin_shell_start('تنظیمات', 'settings', [
  'subtitle' => 'تنظیمات برند، فروشگاه، ابزارهای هوشمند و نگهداری سیستم در چهار بخش منظم',
]);
?>
<main class="fi-page-wrap" style="display:flex;flex-direction:column;gap:18px">
  <?php if ($canSite || $canSeo || $canSettings): ?>
    <section class="fi-card">
      <div class="fi-card-hd" style="margin-bottom:12px">
        <div>
          <h2 class="fi-card-title">۱. برند، ظاهر و سئو</h2>
          <p class="fi-card-sub">تنظیمات یک‌بارمصرف سایت: نام برند، قالب، فونت و موتورهای جستجو</p>
        </div>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px">
        <?php if ($canSite): ?>
          <a class="fi-card" href="/admin/site.php" style="padding:14px;background:var(--fi-surface-alt);text-decoration:none;color:inherit">
            <strong style="display:block;font-size:14px;margin-bottom:4px">قالب، برند و هدر/فوتر</strong>
            <span style="font-size:12px;color:var(--fi-muted)">آپلود قالب ZIP، تنظیم برند و مدیریت بخش‌های مشترک</span>
          </a>
        <?php endif; ?>
        <?php if ($canSettings): ?>
          <a class="fi-card" href="/admin/fonts.php" style="padding:14px;background:var(--fi-surface-alt);text-decoration:none;color:inherit">
            <strong style="display:block;font-size:14px;margin-bottom:4px">فونت سایت و پنل</strong>
            <span style="font-size:12px;color:var(--fi-muted)">انتخاب یا آپلود فونت فارسی دلخواه</span>
          </a>
        <?php endif; ?>
        <?php if ($canSeo): ?>
          <a class="fi-card" href="/admin/seo.php" style="padding:14px;background:var(--fi-surface-alt);text-decoration:none;color:inherit">
            <strong style="display:block;font-size:14px;margin-bottom:4px">سئو، نقشه سایت و ریدایرکت</strong>
            <span style="font-size:12px;color:var(--fi-muted)">عنوان صفحات در گوگل، نقشه سایت و تغییر مسیرها</span>
          </a>
        <?php endif; ?>
      </div>
    </section>
  <?php endif; ?>

  <?php if ($canShop): ?>
    <section class="fi-card" id="shop-settings">
      <div class="fi-card-hd" style="margin-bottom:12px">
        <div>
          <h2 class="fi-card-title">۲. تنظیمات فروشگاه</h2>
          <p class="fi-card-sub">درگاه پرداخت، روش‌های ارسال، کدهای تخفیف و ویترین فروشگاه</p>
        </div>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px">
        <?php if ($canOrders): ?>
          <a class="fi-card" href="/modules/shop/admin.php?tab=payments" style="padding:14px;background:var(--fi-surface-alt);text-decoration:none;color:inherit">
            <strong style="display:block;font-size:14px;margin-bottom:4px">درگاه پرداخت و مالیات</strong>
            <span style="font-size:12px;color:var(--fi-muted)">اتصال زرین‌پال، زیبال، کارت به کارت و مالیات</span>
          </a>
        <?php endif; ?>
        <a class="fi-card" href="/modules/shop/admin.php?tab=shipping" style="padding:14px;background:var(--fi-surface-alt);text-decoration:none;color:inherit">
          <strong style="display:block;font-size:14px;margin-bottom:4px">روش‌های ارسال</strong>
          <span style="font-size:12px;color:var(--fi-muted)">تعرفه پست، پیک شهری و ارسال رایگان</span>
        </a>
        <a class="fi-card" href="/modules/shop/admin.php?tab=coupons" style="padding:14px;background:var(--fi-surface-alt);text-decoration:none;color:inherit">
          <strong style="display:block;font-size:14px;margin-bottom:4px">کدهای تخفیف</strong>
          <span style="font-size:12px;color:var(--fi-muted)">ساخت کوپن درصدی یا مبلغی با محدودیت مصرف</span>
        </a>
        <a class="fi-card" href="/modules/shop/admin.php?tab=storefront" style="padding:14px;background:var(--fi-surface-alt);text-decoration:none;color:inherit">
          <strong style="display:block;font-size:14px;margin-bottom:4px">ویترین و قالب فروشگاه</strong>
          <span style="font-size:12px;color:var(--fi-muted)">چیدمان صفحه فروشگاه و اتصال به قالب اصلی</span>
        </a>
      </div>
    </section>
  <?php endif; ?>

  <?php if ($canContent || $canWpMig): ?>
    <section class="fi-card">
      <div class="fi-card-hd" style="margin-bottom:12px">
        <div>
          <h2 class="fi-card-title">۳. ابزارهای هوشمند و انتقال</h2>
          <p class="fi-card-sub">تولید و بهبود محتوا با هوش مصنوعی یا انتقال داده از سایت قبلی</p>
        </div>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px">
        <?php if ($canContent || $canShop): ?>
          <a class="fi-card" href="/admin/ai-sync.php" style="padding:14px;background:var(--fi-surface-alt);text-decoration:none;color:inherit">
            <strong style="display:block;font-size:14px;margin-bottom:4px">بهینه‌سازی محتوا با هوش مصنوعی</strong>
            <span style="font-size:12px;color:var(--fi-muted)">خروجی سایت یا فروشگاه، ویرایش با AI و بازگشت امن با بکاپ</span>
          </a>
        <?php endif; ?>
        <?php if ($canWpMig): ?>
          <a class="fi-card" href="/modules/wp-migrator/admin.php" style="padding:14px;background:var(--fi-surface-alt);text-decoration:none;color:inherit">
            <strong style="display:block;font-size:14px;margin-bottom:4px">انتقال از وردپرس و ووکامرس</strong>
            <span style="font-size:12px;color:var(--fi-muted)">وارد کردن مقالات، محصولات و تصاویر از سایت وردپرسی</span>
          </a>
        <?php endif; ?>
      </div>
    </section>
  <?php endif; ?>

  <?php if ($canSettings || fi_admin_can('audit_view')): ?>
    <section class="fi-card">
      <div class="fi-card-hd" style="margin-bottom:12px">
        <div>
          <h2 class="fi-card-title">۴. سیستم، امنیت و نگهداری</h2>
          <p class="fi-card-sub">بخش فنی ویژه مالک سایت — دیتابیس، مدیران، سلامت هاست و بروزرسانی</p>
        </div>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px">
        <?php if ($isOwner): ?>
          <a class="fi-card" href="/admin/system.php?tab=db" style="padding:14px;background:var(--fi-surface-alt);text-decoration:none;color:inherit">
            <strong style="display:block;font-size:14px;margin-bottom:4px">دیتابیس و بکاپ</strong>
            <span style="font-size:12px;color:var(--fi-muted)">انتخاب موتور ذخیره‌سازی و پشتیبان‌گیری کامل</span>
          </a>
          <a class="fi-card" href="/admin/system.php?tab=rbac" style="padding:14px;background:var(--fi-surface-alt);text-decoration:none;color:inherit">
            <strong style="display:block;font-size:14px;margin-bottom:4px">مدیران و دسترسی‌ها</strong>
            <span style="font-size:12px;color:var(--fi-muted)">تعریف همکاران، نویسندگان و مدیر فروشگاه</span>
          </a>
          <a class="fi-card" href="/admin/system.php?tab=security" style="padding:14px;background:var(--fi-surface-alt);text-decoration:none;color:inherit">
            <strong style="display:block;font-size:14px;margin-bottom:4px">امنیت و ورود دومرحله‌ای</strong>
            <span style="font-size:12px;color:var(--fi-muted)">تغییر آدرس ورود پنل و فعال‌سازی 2FA</span>
          </a>
          <a class="fi-card" href="/admin/updater.php" style="padding:14px;background:var(--fi-surface-alt);text-decoration:none;color:inherit">
            <strong style="display:block;font-size:14px;margin-bottom:4px">بروزرسانی هسته (نسخه <?= $e(FASTILIE_VERSION) ?>)</strong>
            <span style="font-size:12px;color:var(--fi-muted)">دریافت یک‌کلیکی نسخه جدید از گیت‌هاب</span>
          </a>
        <?php endif; ?>
        <a class="fi-card" href="/admin/system.php?tab=ops" style="padding:14px;background:var(--fi-surface-alt);text-decoration:none;color:inherit">
          <strong style="display:block;font-size:14px;margin-bottom:4px">حالت تعمیر و گزارش خطا</strong>
          <span style="font-size:12px;color:var(--fi-muted)">فعال‌سازی صفحه تعمیرات و بررسی لاگ‌ها</span>
        </a>
        <?php if ($canSettings): ?>
          <a class="fi-card" href="/admin/health.php" style="padding:14px;background:var(--fi-surface-alt);text-decoration:none;color:inherit">
            <strong style="display:block;font-size:14px;margin-bottom:4px">سلامت هاست</strong>
            <span style="font-size:12px;color:var(--fi-muted)">بررسی نسخه PHP، افزونه‌ها و دسترسی پوشه‌ها</span>
          </a>
        <?php endif; ?>
      </div>
    </section>
  <?php endif; ?>
</main>
<?php fi_admin_shell_end(); ?>
