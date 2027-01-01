<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';
require_once __DIR__ . '/layout.php';
fi_start_session();
if (!fi_logged_in()) { header('Location: /admin/'); exit; }

$role = fi_admin_role();
$isOwner = ($role === 'owner');
$canSite = fi_admin_can('site');
$canSettings = $isOwner || fi_admin_can('settings');

$cfg = fi_config();
$brandName = trim((string)($cfg['brand']['name'] ?? 'فستی‌لای'));
$tagline = trim((string)($cfg['brand']['tagline'] ?? ''));
$logoUrl = trim((string)($cfg['brand']['logo'] ?? ''));
$currency = trim((string)($cfg['brand']['currency'] ?? 'تومان'));
$showFooterContact = array_key_exists('show_footer_contact', (array)($cfg['brand'] ?? [])) ? !empty($cfg['brand']['show_footer_contact']) : true;
$curFavicon = trim((string)((fi_read()['images']['favicon'] ?? '') ?: '/assets/favicon.svg'));
$maintOn = function_exists('fi_maintenance_read') && !empty(fi_maintenance_read(FASTILIE_ROOT)['enabled']);
$canOps = $isOwner || fi_admin_can('audit_view');

$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

fi_admin_shell_start('تنظیمات سایت', 'settings', [
  'subtitle' => 'مدیریت نام برند، دامنه، شبکه‌های اجتماعی، حالت تعمیر و تنظیمات عمومی سایت',
  'topbar_actions' => $canSite ? '<button type="button" class="fi-btn fi-btn--primary fi-btn--sm" id="fiSaveSiteGeneral"><span>ذخیره تغییرات</span></button>' : '',
]);
?>
<div class="fi-page-wrap fi-page--narrow fi-stack-md">
  <?php require_once __DIR__ . '/views/settings-nav.php'; fi_settings_hub_nav('general', false); ?>
  <?php if ($canSite): ?>
    <form id="fiSiteGeneralForm" class="fi-stack-md" autocomplete="off">
      <section class="fi-card" aria-label="هویت و مشخصات پایه">
        <div class="fi-card-hd">
          <div>
            <h2 class="fi-card-title">هویت و مشخصات پایه</h2>
            <p class="fi-card-sub">نام، توضیح کوتاه، لوگو و فاوآیکون رسمی سایت (منبع واحد هویت برند).</p>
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

          <div class="fi-stack-sm">
            <div class="fi-stack-xs">
              <span class="fi-field-lbl">نشان و لوگو</span>
              <div class="fi-logo-box">
                <div class="fi-logo-preview" id="fiLogoPreview">
                  <?php if ($logoUrl !== ''): ?>
                    <img src="<?= $e($logoUrl) ?>" alt="لوگوی سایت">
                  <?php else: ?>
                    <img src="/assets/logo.svg" alt="لوگوی پیش‌فرض فستی‌لای">
                  <?php endif; ?>
                </div>
                <strong>لوگوی اصلی ویترین</strong>
                <span class="fi-muted-xs">نمایش در بالای صفحه و برگه فاکتور</span>
                <input type="hidden" id="fiBrandLogo" name="logo_url" value="<?= $e($logoUrl) ?>">
                <input type="file" id="fiLogoFile" accept="image/png,image/jpeg,image/webp,image/svg+xml" hidden>
                <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="fiLogoUploadBtn"><?= fi_icon('upload-cloud', 14) ?><span>تغییر لوگو</span></button>
              </div>
            </div>

            <div class="fi-favicon-box">
              <img id="fiFavPreview" src="<?= $e($curFavicon) ?>" alt="فاوآیکون سایت" class="fi-favicon-img">
              <div class="fi-favicon-meta">
                <strong>فاوآیکون سایت</strong>
                <span class="fi-muted-xs">آیکون تب مرورگر</span>
              </div>
              <input type="file" id="fiFavFile" accept="image/png,image/webp,image/x-icon,image/vnd.microsoft.icon,image/jpeg,image/gif,image/svg+xml" hidden>
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="fiFavUploadBtn"><?= fi_icon('upload-cloud', 14) ?><span>تغییر</span></button>
            </div>
          </div>
        </div>
      </section>

      <section class="fi-card" aria-label="نمایش ویترین">
        <div class="fi-card-hd">
          <div>
            <h2 class="fi-card-title">نمایش ویترین</h2>
            <p class="fi-card-sub">تنظیم اطلاعات تماس پایین صفحه و مشاهده وضعیت انتشار سایت.</p>
          </div>
          <span class="fi-badge <?= $maintOn ? 'fi-badge--warn' : 'fi-badge--ok' ?>" id="fiStoreStatusBadge"><?= $maintOn ? 'حالت تعمیر فعال' : 'ویترین فعال' ?></span>
        </div>
        <div class="fi-switch-list">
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
          <?php if ($canOps): ?>
            <div class="fi-switch-item">
              <div class="fi-switch-meta">
                <strong>حالت تعمیر و نگهداری سایت</strong>
                <span>مدیریت فعال‌سازی و متن پیام تعمیرات از بخش ابزارها و سیستم انجام می‌شود</span>
              </div>
              <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/system.php?tab=ops">تنظیم در تعمیرات و لاگ ←</a>
            </div>
          <?php endif; ?>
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
            <span>زغالی</span>
          </button>
          <button type="button" class="fi-accent-pill<?= $curAccent === 'coral' ? ' is-active' : '' ?>" data-set-accent="coral">
            <span class="fi-accent-dot fi-dot-coral"></span>
            <span>مرجانی</span>
          </button>
        </div>
      </div>
    </div>
  <?php endif; ?>
</div>
<script nonce="<?= fi_csp_nonce() ?>">
(() => {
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

  const favBtn = document.getElementById('fiFavUploadBtn');
  const favInp = document.getElementById('fiFavFile');
  favBtn?.addEventListener('click', () => favInp?.click());
  favInp?.addEventListener('change', async () => {
    const file = favInp.files?.[0];
    if (!file) return;
    favBtn.disabled = true;
    try {
      const fd = new FormData();
      fd.append('key', 'favicon');
      fd.append('file', file);
      fd.append('csrf', window.FASTILIE_CSRF || '');
      const r = await fetch('/api/upload.php', { method: 'POST', headers: { 'X-CSRF-Token': window.FASTILIE_CSRF || '' }, body: fd });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.error || 'آپلود فاوآیکون ناموفق بود.');
      const img = document.getElementById('fiFavPreview');
      if (img && j.url) img.src = j.url + '?t=' + Date.now();
      if (window.FastilieUX?.toast) window.FastilieUX.toast('فاوآیکون سایت با موفقیت بروزرسانی شد.', 'ok');
    } catch (err) {
      if (window.FastilieUX?.toast) window.FastilieUX.toast(err.message || 'خطا در آپلود فاوآیکون', 'err');
    } finally {
      favBtn.disabled = false;
      favInp.value = '';
    }
  });

  document.querySelectorAll('[data-set-accent]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const acc = btn.getAttribute('data-set-accent') || 'coral';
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
