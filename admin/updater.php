<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';
require_once dirname(__DIR__) . '/updater.php';
require_once __DIR__ . '/layout.php';

fi_start_session();
if (!fi_logged_in()) { header('Location: /admin/'); exit; }
if (fi_admin_role() !== 'owner') {
  header('Location: /admin/index.php');
  exit;
}

$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$backups = fi_updater_list_backups(FASTILIE_ROOT);


fi_admin_shell_start('بروزرسانی هسته فستیلی', 'system', [
  'subtitle' => 'بررسی و نصب خودکار نسخه جدید از GitHub یا آپلود دستی فایل ZIP از داخل پنل (بدون نیاز به ورود به هاست)',
]);
?>
<?php require_once __DIR__ . '/views/settings-nav.php'; fi_settings_hub_nav('updater', false); ?>
<div class="upd-grid">
  <section class="upd-card">
    <div class="fi-row-between fi-mb-sm">
      <h2 class="fi-m0">۱. بروزرسانی خودکار از GitHub</h2>
      <span class="upd-pill">نسخه فعلی: <?= $e(FASTILIE_VERSION) ?></span>
    </div>
    <p class="upd-muted">آخرین نسخه منتشرشده در مخزن رسمی <code><?= $e(FASTILIE_GITHUB_REPO) ?></code> را بررسی می‌کند، پیش از تغییر بکاپ خودکار می‌گیرد و بدون دست زدن به دیتابیس، تنظیمات و صفحات سایت شما هسته را آپدیت می‌کند.</p>
    <div class="fi-row-gap">
      <button type="button" id="checkGhBtn" class="fi-btn fi-btn--primary">بررسی نسخه جدید از GitHub</button>
      <button type="button" id="installGhBtn" class="fi-btn fi-btn--secondary" style="display:none">دانلود و نصب خودکار نسخه جدید</button>
    </div>
    <div id="ghResult" class="fi-mt-sm"></div>
  </section>

  <section class="upd-card">
    <h2>۲. آپلود دستی بسته بروزرسانی (ZIP)</h2>
    <p class="upd-muted">فایل بسته بروزرسانی (<code>hotfix.zip</code> یا <code>complete.zip</code>) را بکشید و رها کنید یا انتخاب کنید؛ بلافاصله آپلود شروع می‌شود و پس از تکمیل ۱۰۰٪ دکمه «نصب بروزرسانی» فعال می‌گردد.</p>
    <form id="manualUpdForm" class="fi-grid-form">
      <input type="file" id="manualUpdFile" name="update_zip" accept=".zip,application/zip">
      <details class="fi-subbox fi-m0">
        <summary style="cursor:pointer;font-size:12.5px;font-weight:700;color:var(--fi-muted)">تأیید اختیاری سلامت فایل (چک‌سام SHA-256)</summary>
        <label class="fi-field-label fi-mt-sm">چک‌سام SHA-256 بسته (اختیاری — در صورت خالی ماندن، سلامت ZIP خودکار بررسی می‌شود)
          <input type="text" id="manualUpdSha256" name="sha256" dir="ltr" pattern="[a-fA-F0-9]{64}" placeholder="اختیاری — ۶۴ کاراکتر هگز" class="fi-mono-input">
        </label>
      </details>
      <div id="updProgressSlot" class="fi-up-slot"></div>
      <div>
        <button type="submit" id="manualUpdBtn" class="fi-btn fi-btn--primary" disabled>نصب بروزرسانی (ابتدا فایل را آپلود کنید)</button>
      </div>
    </form>
    <div id="manualUpdMsg" class="upd-msg"></div>
  </section>
</div>

<section class="upd-card">
  <h2>بکاپ‌های خودکار قبل از بروزرسانی (storage/core-backups)</h2>
  <?php if (!$backups): ?>
    <p class="upd-muted fi-m0">هنوز بروزرسانی‌ای از این بخش انجام نشده است. پیش از اولین بروزرسانی، یک بکاپ خودکار اینجا ثبت می‌شود.</p>
  <?php else: ?>
    <div class="fi-table-wrap">
      <table class="fi-table fi-zebra">
        <thead><tr><th>فایل بکاپ</th><th>حجم</th><th>زمان</th></tr></thead>
        <tbody>
          <?php foreach ($backups as $b): ?>
            <tr>
              <td dir="ltr"><?= $e($b['name']) ?></td>
              <td><?= number_format($b['size'] / 1024, 1) ?> KB</td>
              <td><?= $e(fi_jalali_date(gmdate('c', $b['mtime']))) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<script nonce="<?= fi_csp_nonce() ?>">
(() => {
  const csrf = window.FASTILIE_CSRF || '';
  const ghRes = document.getElementById('ghResult');
  const installBtn = document.getElementById('installGhBtn');
  const renderMsg = (text, cls = '', style = '') => {
    ghRes.textContent = '';
    const sp = document.createElement('span');
    if (cls) sp.className = cls;
    if (style) sp.style.cssText = style;
    sp.textContent = String(text ?? '');
    ghRes.appendChild(sp);
  };

  document.getElementById('checkGhBtn')?.addEventListener('click', async () => {
    renderMsg('در حال بررسی GitHub…', '', 'color:var(--fi-muted);font-size:13px');
    installBtn.style.display = 'none';
    try {
      const r = await fetch('/api/updater.php', { headers: { Accept: 'application/json' } });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.message || 'خطا در بررسی GitHub');
      if (j.has_update) {
        renderMsg(`نسخه جدید موجود است: ${j.latest_version || ''}`, 'upd-pill ok');
        if (j.notes) {
          const notes = document.createElement('div');
          notes.className = 'upd-notes';
          notes.textContent = String(j.notes);
          ghRes.appendChild(notes);
        }
        installBtn.style.display = 'inline-flex';
      } else {
        renderMsg(`فستیلی شما به‌روز است (آخرین نسخه: ${j.latest_version || ''}) ✓`, 'upd-pill ok');
      }
    } catch (err) {
      renderMsg(err?.message || 'خطا در بررسی GitHub', '', 'color:var(--fi-err-fg);font-size:13px');
    }
  });

  installBtn?.addEventListener('click', async () => {
    const ok = window.FastilieUX ? await window.FastilieUX.confirm('قبل از بروزرسانی بکاپ خودکار گرفته می‌شود. نسخه جدید از GitHub دانلود و نصب شود؟', { confirmText: 'بله، نصب شود' }) : confirm('نصب شود؟');
    if (!ok) return;
    installBtn.disabled = true;
    renderMsg('در حال دانلود، بکاپ‌گیری و نصب بروزرسانی… لطفاً صفحه را نبندید.', '', 'color:var(--fi-text);font-size:13px');
    try {
      const r = await fetch('/api/updater.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({ action: 'install_github' }) });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.message || 'نصب ناموفق بود');
      renderMsg(j.message || 'بروزرسانی انجام شد.', 'upd-pill ok');
      setTimeout(() => location.reload(), 1400);
    } catch (err) {
      renderMsg(err?.message || 'نصب ناموفق بود', '', 'color:var(--fi-err-fg);font-size:13px');
      installBtn.disabled = false;
    }
  });

  // 2-Step Manual ZIP Updater: Auto-upload with live progress bar -> Enable Install button
  let stagedId = '';
  const fileInp = document.getElementById('manualUpdFile');
  const updBtn = document.getElementById('manualUpdBtn');
  const updMsg = document.getElementById('manualUpdMsg');
  const progSlot = document.getElementById('updProgressSlot');

  fileInp?.addEventListener('change', async () => {
    const f = fileInp.files?.[0];
    stagedId = '';
    updBtn.disabled = true;
    updMsg.textContent = '';
    updMsg.className = 'upd-msg';
    if (progSlot) progSlot.textContent = '';
    if (!f) { updBtn.textContent = 'نصب بروزرسانی (ابتدا فایل را آپلود کنید)'; return; }

    if (!/\.zip$/i.test(f.name || '')) {
      updBtn.textContent = 'نصب بروزرسانی (ابتدا فایل ZIP معتبر انتخاب کنید)';
      updMsg.className = 'upd-msg fi-upd-stage-box err';
      updMsg.textContent = `فرمت فایل «${f.name}» مجاز نیست. فقط فایل‌های فشرده با پسوند .zip قابل قبول هستند.`;
      fileInp.value = '';
      return;
    }
    if (f.size <= 0) {
      updBtn.textContent = 'نصب بروزرسانی (فایل خالی است)';
      updMsg.className = 'upd-msg fi-upd-stage-box err';
      updMsg.textContent = 'فایل انتخاب‌شده خالی است. لطفاً بسته بروزرسانی سالم انتخاب کنید.';
      fileInp.value = '';
      return;
    }

    updBtn.textContent = 'در حال آپلود و بررسی ساختار ZIP…';
    const fd = new FormData();
    fd.append('action', 'stage_zip');
    fd.append('update_zip', f);
    try {
      const j = await window.FastilieWidgets.upload('/api/updater.php', fd, {
        csrf, container: progSlot, label: `در حال آپلود ${f.name}…`, keepOnSuccess: true
      });
      stagedId = j.stage_id || '';
      updBtn.disabled = !stagedId;
      updBtn.textContent = stagedId ? 'تأیید و نصب بروزرسانی' : 'نصب بروزرسانی (فایل معتبر نیست)';
      updMsg.className = 'upd-msg fi-upd-stage-box ' + (stagedId ? 'ok' : 'err');
      updMsg.style.color = stagedId ? 'var(--fi-ok-fg)' : 'var(--fi-err-fg)';
      const kb = (f.size / 1024).toFixed(1);
      updMsg.textContent = j.message || `فایل ${f.name} (${kb} KB — ${j.files_count || 0} فایل) بررسی و تأیید شد. اکنون می‌توانید روی «تأیید و نصب بروزرسانی» کلیک کنید.`;
    } catch (err) {
      updBtn.disabled = true;
      updBtn.textContent = 'نصب بروزرسانی (ابتدا فایل معتبر آپلود کنید)';
      updMsg.className = 'upd-msg fi-upd-stage-box err';
      updMsg.style.color = 'var(--fi-err-fg)';
      updMsg.textContent = err.message || 'خطا در آپلود یا اعتبارسنجی فایل ZIP';
    }
  });

  document.getElementById('manualUpdForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const sha256 = (document.getElementById('manualUpdSha256')?.value || '').trim();
    if (!stagedId) { updMsg.style.color = 'var(--fi-err-fg)'; updMsg.textContent = 'ابتدا فایل ZIP را انتخاب کنید و منتظر تکمیل آپلود بمانید.'; return; }
    if (sha256 !== '' && !/^[a-fA-F0-9]{64}$/.test(sha256)) { updMsg.style.color = 'var(--fi-err-fg)'; updMsg.textContent = 'فرمت چک‌سام SHA-256 معتبر نیست (۶۴ کاراکتر هگز وارد کنید یا خالی بگذارید).'; return; }
    const ok = window.FastilieUX ? await window.FastilieUX.confirm('بکاپ خودکار گرفته شده و فایل‌های هسته بروزرسانی می‌شوند (دیتابیس و سایت شما دست‌نخورده می‌ماند). ادامه می‌دهید؟', { confirmText: 'بله، نصب شود' }) : confirm('ادامه؟');
    if (!ok) return;
    updBtn.disabled = true;
    updBtn.textContent = 'در حال بکاپ‌گیری و نصب…';
    updMsg.style.color = 'var(--fi-primary)';
    updMsg.textContent = 'در حال نصب بروزرسانی… لطفاً صفحه را نبندید.';
    try {
      const r = await fetch('/api/updater.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ action: 'apply_staged', stage_id: stagedId, sha256 }),
      });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.message || 'نصب بروزرسانی ناموفق بود');
      updMsg.style.color = 'var(--fi-ok-fg)';
      updMsg.textContent = j.message || 'بروزرسانی با موفقیت نصب شد!';
      setTimeout(() => location.reload(), 1400);
    } catch (err) {
      updBtn.disabled = false;
      updBtn.textContent = 'تلاش مجدد برای نصب';
      updMsg.style.color = 'var(--fi-err-fg)';
      updMsg.textContent = err.message || 'خطا در نصب بروزرسانی';
    }
  });
})();
</script>
<?php fi_admin_shell_end(); ?>
