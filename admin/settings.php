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

// Live status badges (read-only, fast local reads)
$cfg = fi_config();
$brandName = trim((string)($cfg['brand']['name'] ?? ''));
$hasBrand = ($brandName !== '' && mb_strtolower($brandName) !== 'fastilie' && $brandName !== 'فستی‌لای');

$fontLabel = 'پیش‌فرض';
if ($canSettings) {
  if (!function_exists('fi_fonts_read') && is_file(dirname(__DIR__) . '/fonts-manager.php')) {
    require_once dirname(__DIR__) . '/fonts-manager.php';
  }
  if (function_exists('fi_fonts_read')) {
    $fc = fi_fonts_read(FASTILIE_ROOT);
    $sf = trim((string)($fc['site_font'] ?? ''));
    if ($sf !== '') $fontLabel = $sf;
  }
}

$seoPagesCount = 0;
if ($canSeo && function_exists('fi_seo_read')) {
  $seoData = fi_seo_read(FASTILIE_ROOT);
  $seoPagesCount = is_array($seoData['pages'] ?? null) ? count($seoData['pages']) : 0;
}

$dbDriverRaw = strtolower((string)(function_exists('fi_db_config_public') ? (fi_db_config_public(FASTILIE_ROOT)['driver'] ?? 'json') : 'json'));
$dbDriver = ['json'=>'حالت سبک','sqlite'=>'پایگاه داده','mysql'=>'پایگاه داده'][$dbDriverRaw] ?? 'پایگاه داده';
$totpOn = function_exists('fi_admin_totp_any_enabled') && fi_admin_totp_any_enabled(FASTILIE_ROOT);
$maintOn = function_exists('fi_maintenance_read') && !empty(fi_maintenance_read(FASTILIE_ROOT)['enabled']);

$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$renderRow = static function (string $href, string $icon, string $title, string $desc, string $badgeText = '', string $badgeClass = 'fi-badge--neutral') use ($e): void {
  echo '<a class="fi-set-row" href="' . $e($href) . '">';
  echo '<span class="fi-set-ico" aria-hidden="true">' . (function_exists('fi_icon') ? fi_icon($icon, 16) : '') . '</span>';
  echo '<span class="fi-set-meta"><strong>' . $e($title) . '</strong><span>' . $e($desc) . '</span></span>';
  echo '<span class="fi-set-trail">';
  if ($badgeText !== '') {
    echo '<span class="fi-badge ' . $e($badgeClass) . '">' . $e($badgeText) . '</span>';
  }
  echo '<span class="fi-set-arrow" aria-hidden="true">←</span>';
  echo '</span></a>' . "\n";
};

fi_admin_shell_start('تنظیمات', 'settings', [
  'subtitle' => 'تنظیمات برند، فروشگاه، ابزارهای هوشمند و نگهداری سیستم',
]);
?>
<div class="fi-page-wrap">
  <?php $curAccent = function_exists('fi_admin_accent_read') ? fi_admin_accent_read(FASTILIE_ROOT) : 'charcoal'; ?>
  <?php if ($canSettings): ?>
    <div class="fi-accent-bar" id="fiAccentBar">
      <div>
        <strong class="fi-set-group-title">پالت رنگی پنل مدیریت</strong>
        <div class="fi-set-group-sub">رنگ تاکیدی دکمه‌ها، نشانگر منو و نمودارها را انتخاب کنید</div>
      </div>
      <div class="fi-accent-bar-controls">
        <div class="fi-accent-pills" role="group" aria-label="انتخاب حالت روشن یا تاریک">
          <button type="button" class="fi-accent-pill" data-set-theme="light">
            <span>حالت روشن</span>
          </button>
          <button type="button" class="fi-accent-pill" data-set-theme="dark">
            <span>حالت تاریک</span>
          </button>
        </div>
        <div class="fi-accent-pills" role="group" aria-label="انتخاب پالت رنگی پنل">
          <button type="button" class="fi-accent-pill<?= $curAccent === 'charcoal' ? ' is-active' : '' ?>" data-set-accent="charcoal">
            <span class="fi-accent-dot fi-dot-charcoal"></span>
            <span>خنثی ذغالی (پیش‌فرض)</span>
          </button>
          <button type="button" class="fi-accent-pill<?= $curAccent === 'violet' ? ' is-active' : '' ?>" data-set-accent="violet">
            <span class="fi-accent-dot fi-dot-violet"></span>
            <span>تاکید بنفش برند</span>
          </button>
        </div>
      </div>
    </div>
  <?php endif; ?>
  <div class="fi-settings-grid">
    <?php if ($canSite || $canSeo || $canSettings): ?>
      <section class="fi-set-group" aria-label="برند، ظاهر و سئو">
        <div class="fi-set-group-hd">
          <h2 class="fi-set-group-title">برند، ظاهر و سئو</h2>
          <span class="fi-set-group-sub">هویت بصری و موتورهای جستجو</span>
        </div>
        <div class="fi-set-list">
          <?php
            if ($canSite) {
              $renderRow('/admin/site.php', 'palette', 'قالب، برند و هدر/فوتر', 'آپلود قالب ZIP، نام برند و بخش‌های مشترک سایت', $hasBrand ? $brandName : 'تنظیم‌نشده', $hasBrand ? 'fi-badge--ok' : 'fi-badge--warn');
            }
            if ($canSettings) {
              $renderRow('/admin/fonts.php', 'type', 'فونت سایت و پنل', 'انتخاب یا آپلود فونت فارسی دلخواه (WOFF2/TTF)', $fontLabel, 'fi-badge--neutral');
            }
            if ($canSeo) {
              $renderRow('/admin/seo.php', 'search', 'سئو، نقشه سایت و ریدایرکت', 'عنوان صفحات در گوگل، نقشه سایت و تغییر مسیرهای ۳۰۱', $seoPagesCount > 0 ? ($seoPagesCount . ' صفحه') : 'پایه', $seoPagesCount > 0 ? 'fi-badge--ok' : 'fi-badge--neutral');
            }
          ?>
        </div>
      </section>
    <?php endif; ?>

    <?php if ($canShop): ?>
      <section class="fi-set-group" id="shop-settings" aria-label="تنظیمات فروشگاه">
        <div class="fi-set-group-hd">
          <h2 class="fi-set-group-title">تنظیمات فروشگاه</h2>
          <span class="fi-set-group-sub">پرداخت، ارسال، تخفیف و ویترین</span>
        </div>
        <div class="fi-set-list">
          <?php
            if ($canOrders) {
              $renderRow('/modules/shop/admin.php?tab=payments', 'credit-card', 'درگاه پرداخت و مالیات', 'اتصال زرین‌پال، زیبال، کارت به کارت و مالیات');
            }
            $renderRow('/modules/shop/admin.php?tab=shipping', 'truck', 'روش‌های ارسال', 'تعرفه پست، پیک شهری و ارسال رایگان');
            $renderRow('/modules/shop/admin.php?tab=coupons', 'tag', 'کدهای تخفیف', 'ساخت کوپن درصدی یا مبلغی با محدودیت مصرف');
            $renderRow('/modules/shop/admin.php?tab=storefront', 'shopping-bag', 'ویترین و قالب فروشگاه', 'چیدمان صفحه فروشگاه و اتصال به قالب اصلی');
          ?>
        </div>
      </section>
    <?php endif; ?>

    <?php if ($canContent || $canWpMig): ?>
      <section class="fi-set-group" aria-label="ابزارهای هوشمند و انتقال">
        <div class="fi-set-group-hd">
          <h2 class="fi-set-group-title">ابزارهای هوشمند و انتقال</h2>
          <span class="fi-set-group-sub">هوش مصنوعی و مهاجرت داده</span>
        </div>
        <div class="fi-set-list">
          <?php
            if ($canContent || $canShop) {
              $renderRow('/admin/ai-sync.php', 'sparkles', 'بهینه‌سازی محتوا با هوش مصنوعی', 'خروجی سایت یا فروشگاه، ویرایش با AI و بازگشت امن با بکاپ');
            }
            if ($canWpMig) {
              $renderRow('/modules/wp-migrator/admin.php', 'download', 'انتقال از وردپرس و ووکامرس', 'وارد کردن مقالات، محصولات و تصاویر از سایت وردپرسی');
            }
          ?>
        </div>
      </section>
    <?php endif; ?>

    <?php if ($canSettings || fi_admin_can('audit_view')): ?>
      <section class="fi-set-group" aria-label="سیستم، امنیت و نگهداری">
        <div class="fi-set-group-hd">
          <h2 class="fi-set-group-title">سیستم، امنیت و نگهداری</h2>
          <span class="fi-set-group-sub">تنظیمات فنی و سلامت هاست</span>
        </div>
        <div class="fi-set-list">
          <?php
            if ($isOwner) {
              $renderRow('/admin/system.php?tab=db', 'database', 'دیتابیس و بکاپ', 'انتخاب موتور ذخیره‌سازی و پشتیبان‌گیری کامل', $dbDriver, 'fi-badge--neutral');
              $renderRow('/admin/system.php?tab=rbac', 'users', 'مدیران و دسترسی‌ها', 'تعریف همکاران، نویسندگان و مدیر فروشگاه');
              $renderRow('/admin/system.php?tab=security', 'shield', 'امنیت و ورود دومرحله‌ای', 'تغییر آدرس ورود پنل و فعال‌سازی 2FA', $totpOn ? '2FA فعال' : '2FA غیرفعال', $totpOn ? 'fi-badge--ok' : 'fi-badge--warn');
              if (!function_exists('fi_updater_cache_read') && is_file(dirname(__DIR__) . '/updater.php')) {
                require_once dirname(__DIR__) . '/updater.php';
              }
              $updCache = function_exists('fi_updater_cache_read') ? fi_updater_cache_read(FASTILIE_ROOT) : [];
              $updHasNew = !empty($updCache['has_update']) && !empty($updCache['latest_version']);
              $renderRow(
                '/admin/updater.php',
                'refresh-cw',
                'بروزرسانی هسته',
                'دریافت یک‌کلیکی نسخه جدید از گیت‌هاب',
                $updHasNew ? ('نسخه جدید v' . $updCache['latest_version']) : ('v' . FASTILIE_VERSION),
                $updHasNew ? 'fi-badge--warn' : 'fi-badge--ok'
              );
            }
            $renderRow('/admin/system.php?tab=ops', 'activity', 'حالت تعمیر و گزارش خطا', 'فعال‌سازی صفحه تعمیرات و بررسی لاگ‌ها', $maintOn ? 'تعمیر فعال' : 'عادی', $maintOn ? 'fi-badge--warn' : 'fi-badge--neutral');
            if ($canSettings) {
              $renderRow('/admin/health.php', 'check-circle', 'سلامت هاست', 'بررسی نسخه PHP، افزونه‌ها و دسترسی پوشه‌ها');
            }
          ?>
        </div>
      </section>
    <?php endif; ?>
  </div>
</div>
<?php if ($canSettings): ?>
<script nonce="<?= fi_csp_nonce() ?>">
document.querySelectorAll('[data-set-accent]').forEach((btn) => {
  btn.addEventListener('click', async () => {
    const acc = btn.getAttribute('data-set-accent') || 'charcoal';
    document.body.dataset.accent = acc;
    document.querySelectorAll('[data-set-accent]').forEach((b) => b.classList.toggle('is-active', b === btn));
    try {
      const r = await fetch('/api/fonts.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.FASTILIE_CSRF || '' },
        body: JSON.stringify({ action: 'save_accent', admin_accent: acc })
      });
      const j = await r.json();
      if (j.ok && window.FastilieUX?.toast) window.FastilieUX.toast(j.message || 'پالت رنگی پنل ذخیره شد', 'ok');
    } catch (_) {}
  });
});
const syncThemePills = () => {
  const cur = document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
  document.querySelectorAll('[data-set-theme]').forEach((b) => {
    const active = b.getAttribute('data-set-theme') === cur;
    b.classList.toggle('is-active', active);
    b.setAttribute('aria-pressed', active ? 'true' : 'false');
  });
};
syncThemePills();
document.querySelectorAll('[data-set-theme]').forEach((btn) => {
  btn.addEventListener('click', () => {
    const mode = btn.getAttribute('data-set-theme') === 'dark' ? 'dark' : 'light';
    if (mode === 'dark') document.documentElement.dataset.theme = 'dark';
    else delete document.documentElement.dataset.theme;
    try { localStorage.setItem('fi_admin_theme', mode); } catch (_) {}
    syncThemePills();
    if (window.FastilieUX?.toast) window.FastilieUX.toast(mode === 'dark' ? 'حالت تاریک فعال شد' : 'حالت روشن فعال شد', 'ok');
  });
});
document.getElementById('fiThemeToggle')?.addEventListener('click', () => setTimeout(syncThemePills, 0));
</script>
<?php endif; ?>
<?php fi_admin_shell_end(); ?>
