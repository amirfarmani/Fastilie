<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';
require_once dirname(__DIR__) . '/fonts-manager.php';
fi_require_perm_page('settings');
require_once __DIR__ . '/layout.php';

$cfg = fi_fonts_read(FASTILIE_ROOT);
$uploaded = fi_fonts_list_uploaded(FASTILIE_ROOT);
$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

fi_admin_shell_start('فونت پنل و سایت', 'system', [
  'subtitle' => 'تغییر فونت پنل مدیریت و صفحات سایت با پشتیبانی از آپلود فونت اختصاصی (WOFF2 / WOFF / TTF)',
]);
?>
<div class="fi-page-wrap fi-page--narrow">
  <?php require_once __DIR__ . '/views/settings-nav.php'; fi_settings_hub_nav('fonts', false); ?>
  <div id="fontNotice" class="fi-notice" role="status" aria-live="polite"></div>

  <div data-fi-tabs="fonts"><form id="fontsForm">
    <div class="fi-grid-2">
      <section class="fi-card">
        <div class="fi-card-hd">
          <div>
            <h2 class="fi-card-title">فونت پنل مدیریت</h2>
            <p class="fi-card-sub">روی تمام صفحات، جدول‌ها و فرم‌های پنل فستیلی اعمال می‌شود.</p>
          </div>
          <span class="fi-badge fi-badge--info">پنل</span>
        </div>

        <label class="fi-field">
          <span>نوع فونت پنل</span>
          <select name="admin_mode" id="adminFontMode" class="fi-input">
            <option value="vazir" <?= $cfg['admin_mode'] === 'vazir' ? 'selected' : '' ?>>وزیرمتن (پیش‌فرض آفلاین فستیلی)</option>
            <option value="system" <?= $cfg['admin_mode'] === 'system' ? 'selected' : '' ?>>فونت پیش‌فرض سیستم (Tahoma / System)</option>
            <option value="custom" <?= $cfg['admin_mode'] === 'custom' ? 'selected' : '' ?>>فونت سفارشی آپلودشده</option>
          </select>
        </label>

        <label class="fi-field" id="adminCustomWrap">
          <span>فایل فونت اختصاصی پنل</span>
          <select name="admin_custom_file" id="adminCustomFile" class="fi-input">
            <option value="">— انتخاب فایل فونت —</option>
            <?php foreach ($uploaded as $u): ?>
              <option value="<?= $e($u['filename']) ?>" <?= $cfg['admin_custom_file'] === $u['filename'] ? 'selected' : '' ?>><?= $e($u['filename']) ?> (<?= round($u['size'] / 1024, 1) ?> KB)</option>
            <?php endforeach; ?>
          </select>
        </label>
      </section>

      <section class="fi-card">
        <div class="fi-card-hd">
          <div>
            <h2 class="fi-card-title">فونت سایت (نمایش به کاربران)</h2>
            <p class="fi-card-sub">بدون تغییر دستی در کدهای قالب روی صفحات استاتیک سایت اعمال می‌شود.</p>
          </div>
          <span class="fi-badge fi-badge--ok">سایت</span>
        </div>

        <label class="fi-field">
          <span>نوع فونت سایت</span>
          <select name="site_mode" id="siteFontMode" class="fi-input">
            <option value="theme" <?= $cfg['site_mode'] === 'theme' ? 'selected' : '' ?>>حفظ فونت اصلی خود قالب (بدون تغییر)</option>
            <option value="vazir" <?= $cfg['site_mode'] === 'vazir' ? 'selected' : '' ?>>وزیرمتن آفلاین فستیلی</option>
            <option value="system" <?= $cfg['site_mode'] === 'system' ? 'selected' : '' ?>>فونت پیش‌فرض سیستم</option>
            <option value="custom" <?= $cfg['site_mode'] === 'custom' ? 'selected' : '' ?>>فونت سفارشی آپلودشده</option>
          </select>
        </label>

        <div id="siteScopeWrap">
          <label class="fi-field">
            <span>محدوده اعمال روی سایت</span>
            <select name="site_scope" id="siteFontScope" class="fi-input">
              <option value="all" <?= $cfg['site_scope'] === 'all' ? 'selected' : '' ?>>کل سایت (تیترها، متن‌ها، دکمه‌ها و فرم‌ها)</option>
              <option value="body" <?= $cfg['site_scope'] === 'body' ? 'selected' : '' ?>>فقط متن‌های بدنه (Body)</option>
              <option value="headings" <?= $cfg['site_scope'] === 'headings' ? 'selected' : '' ?>>فقط تیترها (H1 تا H6)</option>
            </select>
          </label>
        </div>

        <div id="siteCustomWrap" class="fi-grid-2">
          <label class="fi-field">
            <span>فونت متن اصلی سایت</span>
            <select name="site_custom_body" id="siteCustomBody" class="fi-input">
              <option value="">— انتخاب فایل فونت —</option>
              <?php foreach ($uploaded as $u): ?>
                <option value="<?= $e($u['filename']) ?>" <?= $cfg['site_custom_body'] === $u['filename'] ? 'selected' : '' ?>><?= $e($u['filename']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="fi-field">
            <span>فونت تیترها (اختیاری)</span>
            <select name="site_custom_heading" id="siteCustomHeading" class="fi-input">
              <option value="">— همان فونت متن اصلی —</option>
              <?php foreach ($uploaded as $u): ?>
                <option value="<?= $e($u['filename']) ?>" <?= $cfg['site_custom_heading'] === $u['filename'] ? 'selected' : '' ?>><?= $e($u['filename']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        </div>
      </section>
    </div>

    <div class="fi-form-actions fi-mb-md">
      <button type="submit" class="fi-btn fi-btn--primary">ذخیره و اعمال تنظیمات فونت</button>
    </div>
  </form></div>

  <section class="fi-card" id="fontsLibrarySection">
    <div class="fi-card-hd">
      <div>
        <h2 class="fi-card-title">کتابخانه فونت‌های اختصاصی شما</h2>
        <p class="fi-card-sub">فایل فونت خریداری‌شده یا دلخواه خود (مانند ایران‌سنس، یکان‌بخ، کلمه و...) را با فرمت <code>.woff2</code> یا <code>.ttf</code> آپلود کنید تا در لیست‌های بالا قابل انتخاب باشد.</p>
      </div>
      <span class="fi-badge fi-badge--neutral"><?= count($uploaded) ?> فایل</span>
    </div>

    <form id="fontUploadForm" class="fi-mb-12">
      <input type="file" name="font_file" id="fontFileInput" accept=".woff2,.woff,.ttf" required class="fi-input">
      <p class="fi-card-sub fi-mt-sm">بلافاصله پس از انتخاب یا رها کردن فایل فونت، آپلود به‌صورت خودکار انجام می‌شود.</p>
    </form>
    <div id="fontUploadProgress" class="fi-up-slot fi-mb-14"></div>

    <?php if (!$uploaded): ?>
      <div class="fi-empty">
        <b>هنوز فونت اختصاصی آپلود نشده است</b>
        <p>فایل با فرمت WOFF2 (پیشنهادی و سبک) یا TTF را انتخاب و آپلود کنید.</p>
      </div>
    <?php else: ?>
      <div class="fi-table-wrap">
        <table class="fi-table fi-zebra">
          <thead>
            <tr>
              <th>نام فایل فونت</th>
              <th>فرمت</th>
              <th>حجم</th>
              <th>مسیر</th>
              <th>عملیات</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($uploaded as $u): ?>
              <tr>
                <td><b><?= $e($u['filename']) ?></b></td>
                <td><span class="fi-badge fi-badge--neutral"><?= strtoupper($e($u['ext'])) ?></span></td>
                <td><?= round($u['size'] / 1024, 1) ?> KB</td>
                <td dir="ltr" class="fi-cell-muted"><?= $e($u['url']) ?></td>
                <td>
                  <button type="button" class="fi-btn fi-btn--danger fi-btn--sm del-font-btn" data-file="<?= $e($u['filename']) ?>">حذف</button>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>

<script nonce="<?= fi_csp_nonce() ?>">
(() => {
  const csrf = window.FASTILIE_CSRF || '';
  const notice = document.getElementById('fontNotice');
  const showMsg = (txt, err = false) => {
    notice.textContent = txt;
    notice.className = 'fi-notice ' + (err ? 'err' : 'ok');
    if (window.FastilieUX?.toast) window.FastilieUX.toast(txt, err ? 'error' : 'success');
  };

  const syncVisibility = () => {
    const am = document.getElementById('adminFontMode').value;
    const sm = document.getElementById('siteFontMode').value;
    document.getElementById('adminCustomWrap').style.display = am === 'custom' ? '' : 'none';
    document.getElementById('siteScopeWrap').style.display = sm === 'theme' ? 'none' : '';
    document.getElementById('siteCustomWrap').style.display = sm === 'custom' ? '' : 'none';
  };
  document.getElementById('adminFontMode').addEventListener('change', syncVisibility);
  document.getElementById('siteFontMode').addEventListener('change', syncVisibility);
  syncVisibility();

  document.getElementById('fontsForm').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const data = Object.fromEntries(new FormData(ev.currentTarget).entries());
    data.action = 'save';
    try {
      const r = await fetch('/api/fonts.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(data),
      });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'خطا در ذخیره تنظیمات');
      showMsg(j.message || 'تنظیمات فونت ذخیره شد.');
      setTimeout(() => location.reload(), 650);
    } catch (e) { showMsg(e.message, true); }
  });

  const doUploadFont = async () => {
    const inp = document.getElementById('fontFileInput');
    if (!inp.files || !inp.files[0]) return;
    const fd = new FormData();
    fd.append('action', 'upload_font');
    fd.append('font_file', inp.files[0]);
    try {
      const j = await window.FastilieWidgets.upload('/api/fonts.php', fd, {
        csrf,
        container: document.getElementById('fontUploadProgress'),
        label: 'در حال آپلود فایل فونت…',
      });
      showMsg(j.message || 'فونت آپلود شد.');
      setTimeout(() => location.reload(), 600);
    } catch (e) { showMsg(e.message, true); }
  };
  document.getElementById('fontFileInput').addEventListener('change', doUploadFont);
  document.getElementById('fontUploadForm').addEventListener('submit', (ev) => { ev.preventDefault(); doUploadFont(); });

  document.querySelectorAll('.del-font-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const ok = window.FastilieUX
        ? await window.FastilieUX.confirm('این فایل فونت حذف شود؟', { confirmText: 'بله، حذف شود', danger: true })
        : confirm('این فایل فونت حذف شود؟');
      if (!ok) return;
      try {
        const r = await fetch('/api/fonts.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
          body: JSON.stringify({ action: 'delete_font', filename: btn.dataset.file }),
        });
        const j = await r.json();
        if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'خطا در حذف فونت');
        location.reload();
      } catch (e) { showMsg(e.message, true); }
    });
  });
})();
</script>
<?php fi_admin_shell_end(); ?>
