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
$canSettings = $isOwner || fi_admin_can('settings');
$canWpMig = $canSettings && $modOn('wp-migrator');

$cfg = fi_config();
$brandName = trim((string)($cfg['brand']['name'] ?? 'فستی‌لای'));
$tagline = trim((string)($cfg['brand']['tagline'] ?? ''));
$logoUrl = trim((string)($cfg['brand']['logo'] ?? ''));
$currency = trim((string)($cfg['brand']['currency'] ?? 'تومان'));
$showFooterContact = array_key_exists('show_footer_contact', (array)($cfg['brand'] ?? [])) ? !empty($cfg['brand']['show_footer_contact']) : true;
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
$dbDriver = ['json' => 'حالت سبک', 'sqlite' => 'پایگاه داده داخلی', 'mysql' => 'پایگاه داده سرور'][$dbDriverRaw] ?? 'پایگاه داده';
$totpOn = function_exists('fi_admin_totp_any_enabled') && fi_admin_totp_any_enabled(FASTILIE_ROOT);
$maintOn = function_exists('fi_maintenance_read') && !empty(fi_maintenance_read(FASTILIE_ROOT)['enabled']);

$updCache = [];
$updHasNew = false;
if ($isOwner) {
  if (!function_exists('fi_updater_cache_read') && is_file(dirname(__DIR__) . '/updater.php')) {
    require_once dirname(__DIR__) . '/updater.php';
  }
  $updCache = function_exists('fi_updater_cache_read') ? fi_updater_cache_read(FASTILIE_ROOT) : [];
  $updHasNew = !empty($updCache['has_update']) && !empty($updCache['latest_version']);
}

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

fi_admin_shell_start('تنظیمات سایت', 'settings', [
  'subtitle' => 'مدیریت هویت برند، مشخصات پایه و وضعیت انتشار ویترین آنلاین',
  'topbar_actions' => $canSite ? '<button type="button" class="fi-btn fi-btn--primary fi-btn--sm" id="fiSaveSiteGeneral"><span>ذخیره تغییرات</span></button>' : '',
]);
?>
<div class="fi-page-wrap fi-page--narrow fi-stack-md">
  <?php require_once __DIR__ . '/views/settings-tabs.php'; fi_render_settings_tabs('general'); ?>
  <?php if ($canSite): ?>
    <form id="fiSiteGeneralForm" class="fi-stack-md" autocomplete="off">
      <section class="fi-card" aria-label="هویت و مشخصات پایه">
        <div class="fi-card-hd">
          <div>
            <h2 class="fi-card-title">هویت و مشخصات پایه</h2>
            <p class="fi-card-sub">نام، توضیح کوتاه و نشان رسمی که در بالای ویترین آنلاین نمایش داده می‌شود.</p>
          </div>
        </div>
        <div class="fi-site-id-grid">
          <div class="fi-stack-sm">
            <label class="fi-field">
              <span>نام سایت</span>
              <input type="text" class="fi-input" id="fiBrandName" name="brand_name" value="<?= $e($brandName) ?>" placeholder="مثلاً: فروشگاه فستی‌لای">
            </label>
            <label class="fi-field">
              <span>توضیح کوتاه سایت</span>
              <textarea class="fi-textarea" id="fiBrandTagline" name="tagline" rows="3" placeholder="معرفی کوتاه کسب‌وکار یا فروشگاه شما..."><?= $e($tagline) ?></textarea>
            </label>
            <div class="fi-grid-2">
              <label class="fi-field">
                <span>زبان و تقویم</span>
                <select class="fi-input" id="fiSiteLocale" disabled>
                  <option value="fa" selected>فارسی — تقویم شمسی</option>
                </select>
              </label>
              <label class="fi-field">
                <span>واحد پول</span>
                <select class="fi-input" id="fiBrandCurrency" name="currency">
                  <option value="تومان" <?= $currency === 'تومان' ? 'selected' : '' ?>>تومان</option>
                  <option value="ریال" <?= $currency === 'ریال' ? 'selected' : '' ?>>ریال</option>
                </select>
              </label>
            </div>
          </div>

          <div class="fi-stack-xs">
            <span class="fi-field-lbl">نشان و لوگو</span>
            <div class="fi-logo-box">
              <div class="fi-logo-preview" id="fiLogoPreview">
                <?php if ($logoUrl !== ''): ?>
                  <img src="<?= $e($logoUrl) ?>" alt="لوگوی سایت">
                <?php else: ?>
                  <span>ف</span>
                <?php endif; ?>
              </div>
              <strong>لوگوی اصلی ویترین</strong>
              <span class="fi-muted-xs">نمایش در بالای صفحه و برگه فاکتور</span>
              <input type="hidden" id="fiBrandLogo" name="logo_url" value="<?= $e($logoUrl) ?>">
              <input type="file" id="fiLogoFile" accept="image/png,image/jpeg,image/webp,image/svg+xml" hidden>
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="fiLogoUploadBtn"><?= fi_icon('upload-cloud', 14) ?><span>تغییر تصویر</span></button>
            </div>
          </div>
        </div>
      </section>

      <section class="fi-card" aria-label="دسترسی و نمایش ویترین">
        <div class="fi-card-hd">
          <div>
            <h2 class="fi-card-title">دسترسی و نمایش ویترین</h2>
            <p class="fi-card-sub">تنظیم وضعیت آنلاین بودن سایت و نمایش اطلاعات پشتیبانی.</p>
          </div>
          <span class="fi-badge <?= $maintOn ? 'fi-badge--warn' : 'fi-badge--ok' ?>" id="fiStoreStatusBadge"><?= $maintOn ? 'حالت به‌روزرسانی' : 'ویترین فعال' ?></span>
        </div>
        <div class="fi-switch-list">
          <div class="fi-switch-item">
            <div class="fi-switch-meta">
              <strong>وضعیت نمایش سایت</strong>
              <span>سایت و فروشگاه برای همه بازدیدکنندگان و مشتریان در دسترس باشد</span>
            </div>
            <label class="fi-pill-switch">
              <input type="checkbox" id="fiSiteLiveToggle" <?= !$maintOn ? 'checked' : '' ?>>
              <span class="fi-pill-track" aria-hidden="true"></span>
            </label>
          </div>
          <div class="fi-switch-item">
            <div class="fi-switch-meta">
              <strong>حالت به‌روزرسانی موقت</strong>
              <span>نمایش پیام کوتاه «به‌زودی برمی‌گردیم» هنگام تغییرات کلی</span>
            </div>
            <label class="fi-pill-switch">
              <input type="checkbox" id="fiMaintToggle" name="maintenance_enabled" <?= $maintOn ? 'checked' : '' ?>>
              <span class="fi-pill-track" aria-hidden="true"></span>
            </label>
          </div>
          <div class="fi-switch-item">
            <div class="fi-switch-meta">
              <strong>نمایش اطلاعات تماس در پایین صفحه</strong>
              <span>شماره پشتیبانی و نشانی ایمیل در فوتر سایت نمایش داده شود</span>
            </div>
            <label class="fi-pill-switch">
              <input type="checkbox" id="fiFooterContactToggle" name="show_footer_contact" <?= $showFooterContact ? 'checked' : '' ?>>
              <span class="fi-pill-track" aria-hidden="true"></span>
            </label>
          </div>
        </div>
      </section>
    </form>
  <?php endif; ?>

  <?php $curAccent = function_exists('fi_admin_accent_read') ? fi_admin_accent_read(FASTILIE_ROOT) : 'charcoal'; ?>
  <?php if ($canSettings): ?>
    <div class="fi-accent-bar" id="fiAccentBar">
      <div>
        <strong class="fi-set-group-title">پالت رنگی پنل مدیریت</strong>
        <div class="fi-set-group-sub">رنگ تاکیدی دکمه‌ها و نشانگر منوی فعال را انتخاب کنید</div>
      </div>
      <div class="fi-accent-bar-controls">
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

  <?php if ($canSite || $canSeo || $canSettings): ?>
    <section class="fi-set-group" aria-label="ظاهر، فونت و سئو">
      <div class="fi-set-group-hd">
        <h2 class="fi-set-group-title">ظاهر، فونت و سئو</h2>
        <span class="fi-set-group-sub">قالب سایت، فونت فارسی و تنظیمات موتورهای جستجو</span>
      </div>
      <div class="fi-set-list">
        <?php
          if ($canSite) {
            $renderRow('/admin/site.php', 'palette', 'قالب و اجزای مشترک هدر/فوتر', 'بارگذاری بسته قالب، منوی بالا و تاریخچه نسخه‌ها', $hasBrand ? $brandName : 'پیش‌فرض', $hasBrand ? 'fi-badge--ok' : 'fi-badge--neutral');
          }
          if ($canSettings) {
            $renderRow('/admin/fonts.php', 'type', 'فونت سایت و پنل', 'انتخاب یا بارگذاری فونت فارسی دلخواه برای سایت و پنل', $fontLabel, 'fi-badge--neutral');
          }
          if ($canSeo) {
            $renderRow('/admin/seo.php', 'search', 'سئو، نقشه سایت و تغییر مسیر', 'عنوان صفحات در گوگل، نقشه سایت و تغییر مسیرهای ۳۰۱', $seoPagesCount > 0 ? ($seoPagesCount . ' صفحه') : 'پایه', $seoPagesCount > 0 ? 'fi-badge--ok' : 'fi-badge--neutral');
          }
        ?>
      </div>
    </section>
  <?php endif; ?>

  <?php if ($canSettings || fi_admin_can('audit_view')): ?>
    <details class="fi-set-advanced"<?= ($updHasNew || $maintOn) ? ' open' : '' ?>>
      <summary class="fi-set-advanced-sum">
        <span class="fi-set-advanced-hd">
          <strong>تنظیمات فنی و نگهداری</strong>
          <span>دیتابیس، امنیت، دسترسی همکاران، سلامت هاست، بروزرسانی و انتقال از وردپرس</span>
        </span>
        <span class="fi-set-trail">
          <?php if ($updHasNew): ?>
            <span class="fi-badge fi-badge--warn">نسخه جدید v<?= $e($updCache['latest_version']) ?></span>
          <?php endif; ?>
          <?php if ($maintOn): ?>
            <span class="fi-badge fi-badge--warn">حالت به‌روزرسانی فعال</span>
          <?php endif; ?>
          <span class="fi-set-advanced-chev" aria-hidden="true"><?= fi_icon('chevron-down', 16) ?></span>
        </span>
      </summary>
      <div class="fi-set-list">
        <?php
          if ($isOwner) {
            $renderRow('/admin/system.php?tab=db', 'database', 'ذخیره‌سازی و پشتیبان‌گیری', 'انتخاب روش ذخیره اطلاعات و دریافت فایل پشتیبان کامل', $dbDriver, 'fi-badge--neutral');
            $renderRow('/admin/system.php?tab=rbac', 'users', 'مدیران و دسترسی‌ها', 'تعریف همکاران، نویسندگان و مدیر فروشگاه');
            $renderRow('/admin/system.php?tab=security', 'shield', 'امنیت و ورود دومرحله‌ای', 'تغییر نشانی ورود پنل و فعال‌سازی تایید دومرحله‌ای', $totpOn ? 'فعال' : 'غیرفعال', $totpOn ? 'fi-badge--ok' : 'fi-badge--warn');
            $renderRow(
              '/admin/updater.php',
              'refresh-cw',
              'بروزرسانی هسته فستی‌لای',
              'دریافت خودکار و ایمن نسخه جدید هسته',
              $updHasNew ? ('نسخه جدید v' . $updCache['latest_version']) : ('نسخه ' . FASTILIE_VERSION),
              $updHasNew ? 'fi-badge--warn' : 'fi-badge--ok'
            );
          }
          $renderRow('/admin/system.php?tab=ops', 'activity', 'حالت تعمیر و گزارش خطا', 'بررسی رویدادهای سیستم و گزارش‌های امنیتی', $maintOn ? 'تعمیر فعال' : 'عادی', $maintOn ? 'fi-badge--warn' : 'fi-badge--neutral');
          if ($canSettings) {
            $renderRow('/admin/health.php', 'check-circle', 'سلامت هاست', 'بررسی سازگاری سرور، افزونه‌ها و دسترسی پوشه‌ها');
          }
          if ($canWpMig) {
            $renderRow('/modules/wp-migrator/admin.php', 'download', 'انتقال از وردپرس و ووکامرس', 'وارد کردن مقالات، محصولات و تصاویر از سایت وردپرسی');
          }
        ?>
      </div>
    </details>
  <?php endif; ?>
</div>
<script nonce="<?= fi_csp_nonce() ?>">
(() => {
  const liveT = document.getElementById('fiSiteLiveToggle');
  const maintT = document.getElementById('fiMaintToggle');
  const badge = document.getElementById('fiStoreStatusBadge');
  const syncMaint = (isMaint) => {
    if (liveT) liveT.checked = !isMaint;
    if (maintT) maintT.checked = isMaint;
    if (badge) {
      badge.textContent = isMaint ? 'حالت به‌روزرسانی' : 'ویترین فعال';
      badge.className = 'fi-badge ' + (isMaint ? 'fi-badge--warn' : 'fi-badge--ok');
    }
  };
  liveT?.addEventListener('change', () => syncMaint(!liveT.checked));
  maintT?.addEventListener('change', () => syncMaint(maintT.checked));

  const saveBtn = document.getElementById('fiSaveSiteGeneral');
  saveBtn?.addEventListener('click', async () => {
    saveBtn.disabled = true;
    try {
      const payload = {
        action: 'site_general_save',
        brand_name: document.getElementById('fiBrandName')?.value || '',
        tagline: document.getElementById('fiBrandTagline')?.value || '',
        currency: document.getElementById('fiBrandCurrency')?.value || 'تومان',
        logo_url: document.getElementById('fiBrandLogo')?.value || '',
        maintenance_enabled: !!maintT?.checked,
        show_footer_contact: !!document.getElementById('fiFooterContactToggle')?.checked
      };
      const r = await fetch('/api/site.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.FASTILIE_CSRF || '' },
        body: JSON.stringify(payload)
      });
      const j = await r.json();
      if (window.FastilieUX?.toast) window.FastilieUX.toast(j.message || (j.ok ? 'تنظیمات ذخیره شد' : 'خطا در ذخیره تنظیمات'), j.ok ? 'ok' : 'err');
    } catch (_) {
      if (window.FastilieUX?.toast) window.FastilieUX.toast('خطا در ارتباط با سرور', 'err');
    } finally {
      saveBtn.disabled = false;
    }
  });

  const logoBtn = document.getElementById('fiLogoUploadBtn');
  const logoInp = document.getElementById('fiLogoFile');
  logoBtn?.addEventListener('click', () => logoInp?.click());
  logoInp?.addEventListener('change', async () => {
    const file = logoInp.files?.[0];
    if (!file) return;
    const fd = new FormData();
    fd.append('file', file);
    fd.append('csrf', window.FASTILIE_CSRF || '');
    try {
      const r = await fetch('/api/upload.php', { method: 'POST', headers: { 'X-CSRF-Token': window.FASTILIE_CSRF || '' }, body: fd });
      const j = await r.json();
      const url = j.url || j.path || '';
      if (j.ok && url) {
        const hid = document.getElementById('fiBrandLogo');
        if (hid) hid.value = url;
        const prev = document.getElementById('fiLogoPreview');
        if (prev) {
          prev.innerHTML = '';
          const img = document.createElement('img');
          img.src = url;
          img.alt = 'لوگوی سایت';
          prev.appendChild(img);
        }
        if (window.FastilieUX?.toast) window.FastilieUX.toast('لوگو بارگذاری شد؛ برای اعمال «ذخیره تغییرات» را بزنید.', 'ok');
      }
    } catch (_) {}
  });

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
})();
</script>
<?php fi_admin_shell_end(); ?>
