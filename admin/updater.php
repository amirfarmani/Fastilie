<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';
require_once dirname(__DIR__) . '/updater.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/views/settings-nav.php';

fi_start_session();
if (!fi_logged_in()) { header('Location: /admin/'); exit; }
if (fi_admin_role() !== 'owner') {
  header('Location: /admin/index.php');
  exit;
}

$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$backups = fi_updater_list_backups(FASTILIE_ROOT);
$cached = function_exists('fi_updater_cache_read') ? fi_updater_cache_read(FASTILIE_ROOT) : [];
$hasUpdate = !empty($cached['has_update']);
$isAhead = !empty($cached['is_ahead']);
$latestVer = trim((string)($cached['latest_version'] ?? '')) ?: FASTILIE_VERSION;
$todayJalali = function_exists('fi_jalali_date') ? fi_jalali_date(gmdate('c')) : gmdate('Y-m-d');

fi_admin_shell_start('به‌روزرسانی هسته', 'system', [
  'subtitle' => 'بررسی و نصب خودکار نسخه جدید از مخزن رسمی یا آپلود دستی فایل ZIP از داخل پنل',
]);
?>
<div class="sys-wrap upd-wrap">
  <?php fi_settings_hub_nav('updater', false); ?>

  <div class="upd-grid-v2">
    <section class="fi-card upd-card-v2" aria-label="به‌روزرسانی خودکار از مخزن رسمی">
      <div class="upd-card-hd">
        <div>
          <h2>به‌روزرسانی خودکار از مخزن رسمی</h2>
          <p class="upd-sub">بررسی خودکار نسخه‌های جدید از مخزن رسمی فستی‌لای (<code><?= $e(FASTILIE_GITHUB_REPO) ?></code>) و نصب بدون نیاز به آپلود دستی.</p>
        </div>
        <span class="upd-status-pill<?= $hasUpdate ? ' is-warn' : ' is-ok' ?>" id="updTopBadge">
          <?= $hasUpdate ? ('نسخه <bdi dir="ltr">' . $e($latestVer) . '</bdi> آماده نصب') : ($isAhead ? ('نسخه فعلی (<bdi dir="ltr">' . $e(FASTILIE_VERSION) . '</bdi>) جدیدتر از GitHub است') : ('نسخه <bdi dir="ltr">' . $e(FASTILIE_VERSION) . '</bdi> به‌روز است')) ?>
        </span>
      </div>

      <div class="upd-ver-strip">
        <div class="upd-ver-tile">
          <span>نسخه فعلی</span>
          <strong dir="ltr"><?= $e(FASTILIE_VERSION) ?></strong>
        </div>
        <div class="upd-ver-tile<?= $hasUpdate ? ' is-highlight' : '' ?>" id="updLatestTile">
          <span>آخرین انتشار GitHub</span>
          <strong dir="ltr" id="updLatestVerVal"><?= $e($latestVer) ?></strong>
        </div>
        <div class="upd-ver-tile">
          <span>کانال انتشار</span>
          <strong>پایدار</strong>
        </div>
      </div>

      <div class="upd-notes-box" id="ghResult" aria-live="polite">
        <div class="upd-notes-hd">
          <span class="upd-notes-ico" aria-hidden="true"><?= fi_icon('shield', 15) ?></span>
          <strong>وضعیت نسخه <?= $e(FASTILIE_VERSION) ?></strong>
        </div>
        <p class="upd-notes-text">برای بررسی انتشار جدید از GitHub روی «بررسی مجدد» کلیک کنید. پیش از هر بروزرسانی، بکاپ خودکار از فایل‌های هسته ذخیره می‌شود و دیتابیس و صفحات شما دست‌نخورده می‌ماند.</p>
      </div>

      <label class="upd-check-row">
        <input type="checkbox" id="updAutoBackupGh" checked disabled>
        <span>گرفتن بکاپ خودکار و حفظ کامل داده‌ها پیش از ارتقا</span>
      </label>

      <div class="upd-card-actions">
        <button type="button" id="installGhBtn" class="upd-dark-pill" style="<?= $hasUpdate ? '' : 'display:none' ?>">
          <?= fi_icon('download', 15) ?>
          <span id="installGhLabel">نصب نسخه <?= $e($latestVer) ?></span>
        </button>
        <button type="button" id="checkGhBtn" class="upd-sec-pill">
          <?= fi_icon('refresh-cw', 14) ?>
          <span>بررسی مجدد</span>
        </button>
      </div>
    </section>

    <section class="fi-card upd-card-v2" aria-label="نصب دستی با فایل فشرده">
      <div class="upd-card-hd">
        <div>
          <h2>نصب دستی با فایل فشرده</h2>
          <p class="upd-sub">در صورت اختلال در مخزن آنلاین، بسته به‌روزرسانی (<code>.zip</code>) را مستقیماً بارگذاری و نصب کنید.</p>
        </div>
      </div>

      <form id="manualUpdForm" class="upd-manual-form">
        <div class="upd-dropzone" id="updDropzone" tabindex="0" role="button" aria-label="انتخاب بسته ZIP بروزرسانی">
          <span class="upd-drop-ico" aria-hidden="true"><?= fi_icon('upload-cloud', 22) ?></span>
          <strong id="updFileLabel">فایل بسته (.zip) را انتخاب کنید</strong>
          <span class="upd-drop-sub">فقط فرمت zip — بسته رسمی فستی‌لای</span>
          <button type="button" class="upd-pick-pill" id="updPickFileBtn"><?= fi_icon('file-text', 14) ?><span>انتخاب فایل از دستگاه</span></button>
          <input type="file" id="manualUpdFile" name="update_zip" accept=".zip,application/zip" class="fi-sr-only" data-no-dropzone="1" hidden>
        </div>

        <details class="fi-details-box fi-m-0">
          <summary>تأیید اختیاری سلامت فایل (چک‌سام SHA-256)</summary>
          <label class="fi-field fi-mt-sm fi-m-0">
            <span>چک‌سام SHA-256 بسته (اختیاری — در صورت خالی ماندن، سلامت ZIP خودکار بررسی می‌شود)</span>
            <input type="text" id="manualUpdSha256" name="sha256" dir="ltr" pattern="[a-fA-F0-9]{64}" placeholder="اختیاری — ۶۴ کاراکتر هگز" class="fi-input fi-code-area">
          </label>
        </details>

        <div id="updProgressSlot" class="fi-up-slot"></div>
        <div id="manualUpdMsg" class="upd-msg"></div>

        <label class="upd-check-row">
          <input type="checkbox" id="updAutoBackupZip" checked disabled>
          <span>گرفتن بکاپ خودکار و بررسی سازگاری هاست پیش از نصب</span>
        </label>

        <div class="upd-card-actions">
          <button type="submit" id="manualUpdBtn" class="upd-dark-pill" disabled>
            <?= fi_icon('download', 15) ?>
            <span id="manualUpdBtnLabel">شروع نصب دستی</span>
          </button>
        </div>
      </form>
    </section>
  </div>

  <section class="fi-card upd-card-v2 upd-hist-card" aria-label="تاریخچه نسخه‌های نصب‌شده">
    <div class="upd-card-hd fi-mb-12">
      <div>
        <h2>تاریخچه نسخه‌های نصب‌شده و بکاپ‌ها</h2>
        <p class="upd-sub">گزارش وضعیت نسخه فعلی و آخرین بکاپ‌های خودکار ذخیره‌شده پیش از بروزرسانی هسته.</p>
      </div>
    </div>

    <div class="upd-hist-list">
      <div class="upd-hist-row">
        <div class="upd-hist-main">
          <span class="upd-ver-pill is-cur" dir="ltr"><?= $e(FASTILIE_VERSION) ?> (فعلی)</span>
          <span class="upd-hist-desc">نسخه فعال هسته فستی‌لای روی این هاست</span>
        </div>
        <span class="upd-hist-date"><?= $e($todayJalali) ?></span>
      </div>
      <?php foreach ($backups as $b): ?>
        <div class="upd-hist-row">
          <div class="upd-hist-main">
            <span class="upd-ver-pill" dir="ltr"><?= $e($b['name']) ?></span>
            <span class="upd-hist-desc">بکاپ خودکار پیش از بروزرسانی (<?= number_format($b['size'] / 1024, 1) ?> KB)</span>
          </div>
          <span class="upd-hist-date"><?= $e(fi_jalali_date(gmdate('c', $b['mtime']))) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
</div>

<div class="fi-modal-backdrop" id="updProgressModal" role="dialog" aria-modal="true" aria-labelledby="updModalTitle">
  <div class="fi-modal fi-upd-modal">
    <div class="fi-upd-modal-hd">
      <h2 id="updModalTitle" class="fi-m0">در حال بروزرسانی هسته فستی‌لای</h2>
      <p id="updModalWarn" class="fi-upd-modal-warn">لطفاً تا پایان عملیات این صفحه را نبندید و دکمه دیگری نزنید.</p>
    </div>
    <div class="fi-upd-skel-bar" id="updSkelBar" aria-hidden="true"><span></span></div>
    <ul class="fi-upd-steps" id="updModalSteps">
      <li data-step="1" class="is-active"><span class="fi-upd-step-ico"></span><span>بررسی سلامت بسته و سازگاری هاست</span></li>
      <li data-step="2"><span class="fi-upd-step-ico"></span><span>تهیه نسخه پشتیبان خودکار از فایل‌های فعلی</span></li>
      <li data-step="3"><span class="fi-upd-step-ico"></span><span>نصب فایل‌های هسته جدید و پاکسازی کش</span></li>
    </ul>
    <div id="updModalResult" class="fi-upd-modal-result" hidden></div>
    <div class="fi-upd-modal-foot" id="updModalFoot" hidden>
      <button type="button" class="fi-btn fi-btn--primary" id="updModalActionBtn">تأیید و بارگذاری مجدد صفحه</button>
    </div>
  </div>
</div>

<script nonce="<?= fi_csp_nonce() ?>">
(() => {
  const csrf = window.FASTILIE_CSRF || '';
  const ghRes = document.getElementById('ghResult');
  const installBtn = document.getElementById('installGhBtn');
  const installLbl = document.getElementById('installGhLabel');
  const topBadge = document.getElementById('updTopBadge');
  const latestTile = document.getElementById('updLatestTile');
  const latestVal = document.getElementById('updLatestVerVal');

  const renderMsg = (text, cls = '', notesText = '') => {
    if (!ghRes) return;
    ghRes.textContent = '';
    const p = document.createElement('p');
    p.className = 'upd-notes-text' + (cls ? (' ' + cls) : '');
    p.textContent = String(text ?? '');
    ghRes.appendChild(p);
    if (notesText) {
      const notes = document.createElement('div');
      notes.className = 'upd-notes';
      notes.textContent = String(notesText);
      ghRes.appendChild(notes);
    }
  };

  document.getElementById('checkGhBtn')?.addEventListener('click', async () => {
    renderMsg('در حال بررسی مخزن رسمی GitHub…');
    if (installBtn) installBtn.style.display = 'none';
    try {
      const r = await fetch('/api/updater.php', { headers: { Accept: 'application/json' } });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.message || 'خطا در بررسی GitHub');
      if (latestVal && j.latest_version) latestVal.textContent = String(j.latest_version);
      const curV = String(j.current_version || '');
      const latV = String(j.latest_version || '');
      if (j.has_update) {
        if (topBadge) { topBadge.className = 'upd-status-pill is-warn'; topBadge.textContent = `نسخه ${latV} آماده نصب`; }
        if (latestTile) latestTile.classList.add('is-highlight');
        if (installLbl) installLbl.textContent = `نصب نسخه ${latV}`;
        if (installBtn) installBtn.style.display = 'inline-flex';
        renderMsg(`نسخه جدید ${latV} آماده نصب است.`, 'ok', j.notes || '');
      } else if (j.is_ahead || j.relation === 'ahead') {
        if (topBadge) { topBadge.className = 'upd-status-pill is-ok'; topBadge.textContent = `نسخه فعلی (${curV}) جدیدتر از GitHub است`; }
        if (latestTile) latestTile.classList.remove('is-highlight');
        renderMsg(`نسخه نصب‌شده شما (${curV}) از آخرین انتشار رسمی در GitHub (${latV}) جدیدتر است (نسخه آزمایشی/توسعه). نیازی به به‌روزرسانی نیست ✓`, 'ok');
      } else {
        if (topBadge) { topBadge.className = 'upd-status-pill is-ok'; topBadge.textContent = `نسخه ${curV || latV} به‌روز است`; }
        if (latestTile) latestTile.classList.remove('is-highlight');
        renderMsg(`فستی‌لای شما روی آخرین نسخه رسمی (${curV || latV}) به‌روز است ✓`, 'ok');
      }
    } catch (err) {
      renderMsg(err?.message || 'خطا در بررسی GitHub', 'err');
    }
  });

  // Blocking Install Progress Modal Controller
  const progModal = document.getElementById('updProgressModal');
  const progTitle = document.getElementById('updModalTitle');
  const progWarn = document.getElementById('updModalWarn');
  const progSkel = document.getElementById('updSkelBar');
  const progSteps = [...document.querySelectorAll('#updModalSteps li')];
  const progRes = document.getElementById('updModalResult');
  const progFoot = document.getElementById('updModalFoot');
  const progActBtn = document.getElementById('updModalActionBtn');
  let stepTimer1 = null, stepTimer2 = null, isInstalling = false;

  const setStepState = (activeIdx) => {
    progSteps.forEach((li, i) => {
      li.classList.remove('is-active', 'is-done', 'is-err');
      if (i < activeIdx) li.classList.add('is-done');
      else if (i === activeIdx) li.classList.add('is-active');
    });
  };
  const beforeUnloadGuard = (ev) => { if (isInstalling) { ev.preventDefault(); ev.returnValue = ''; } };
  const openProgressModal = () => {
    isInstalling = true;
    window.addEventListener('beforeunload', beforeUnloadGuard);
    if (progTitle) progTitle.textContent = 'در حال بروزرسانی هسته فستی‌لای';
    if (progWarn) { progWarn.textContent = 'لطفاً تا پایان عملیات این صفحه را نبندید و دکمه دیگری نزنید.'; progWarn.hidden = false; }
    if (progSkel) progSkel.hidden = false;
    if (progRes) { progRes.hidden = true; progRes.className = 'fi-upd-modal-result'; progRes.textContent = ''; }
    if (progFoot) progFoot.hidden = true;
    setStepState(0);
    progModal?.classList.add('is-open');
    clearTimeout(stepTimer1); clearTimeout(stepTimer2);
    stepTimer1 = setTimeout(() => { if (isInstalling) setStepState(1); }, 650);
    stepTimer2 = setTimeout(() => { if (isInstalling) setStepState(2); }, 1600);
  };
  const finishProgressModal = (ok, message) => {
    isInstalling = false;
    window.removeEventListener('beforeunload', beforeUnloadGuard);
    clearTimeout(stepTimer1); clearTimeout(stepTimer2);
    if (progSkel) progSkel.hidden = true;
    if (progWarn) progWarn.hidden = true;
    if (ok) {
      progSteps.forEach((li) => { li.classList.remove('is-active', 'is-err'); li.classList.add('is-done'); });
      if (progTitle) progTitle.textContent = 'بروزرسانی با موفقیت انجام شد';
      if (progRes) { progRes.className = 'fi-upd-modal-result ok'; progRes.textContent = message || 'هسته فستی‌لای با موفقیت بروزرسانی شد.'; progRes.hidden = false; }
      if (progActBtn) {
        progActBtn.className = 'fi-btn fi-btn--primary';
        progActBtn.textContent = 'تأیید و بارگذاری مجدد صفحه';
        progActBtn.onclick = () => location.reload();
      }
    } else {
      const activeLi = progSteps.find((li) => li.classList.contains('is-active')) || progSteps[progSteps.length - 1];
      if (activeLi) { activeLi.classList.remove('is-active'); activeLi.classList.add('is-err'); }
      if (progTitle) progTitle.textContent = 'خطا در نصب بروزرسانی';
      if (progRes) { progRes.className = 'fi-upd-modal-result err'; progRes.textContent = message || 'نصب بروزرسانی ناموفق بود.'; progRes.hidden = false; }
      if (progActBtn) {
        progActBtn.className = 'fi-btn fi-btn--secondary';
        progActBtn.textContent = 'بستن';
        progActBtn.onclick = () => progModal?.classList.remove('is-open');
      }
    }
    if (progFoot) progFoot.hidden = false;
  };

  installBtn?.addEventListener('click', async () => {
    const ok = window.FastilieUX ? await window.FastilieUX.confirm('قبل از بروزرسانی بکاپ خودکار گرفته می‌شود. نسخه جدید از GitHub دانلود و نصب شود؟', { confirmText: 'بله، نصب شود' }) : confirm('نصب شود؟');
    if (!ok) return;
    installBtn.disabled = true;
    openProgressModal();
    try {
      const r = await fetch('/api/updater.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({ action: 'install_github' }) });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.message || 'نصب ناموفق بود');
      finishProgressModal(true, j.message || 'بروزرسانی با موفقیت انجام شد.');
    } catch (err) {
      finishProgressModal(false, err?.message || 'نصب ناموفق بود');
      installBtn.disabled = false;
    }
  });

  // 2-Step Manual ZIP Updater + Dropzone
  let stagedId = '';
  const dropzone = document.getElementById('updDropzone');
  const pickBtn = document.getElementById('updPickFileBtn');
  const fileLabel = document.getElementById('updFileLabel');
  const fileInp = document.getElementById('manualUpdFile');
  const updBtn = document.getElementById('manualUpdBtn');
  const updBtnLbl = document.getElementById('manualUpdBtnLabel');
  const updMsg = document.getElementById('manualUpdMsg');
  const progSlot = document.getElementById('updProgressSlot');

  pickBtn?.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); fileInp?.click(); });
  dropzone?.addEventListener('click', (e) => { if (e.target !== fileInp) fileInp?.click(); });
  dropzone?.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fileInp?.click(); } });
  dropzone?.addEventListener('dragover', (e) => { e.preventDefault(); dropzone.classList.add('is-drag'); });
  dropzone?.addEventListener('dragleave', () => dropzone.classList.remove('is-drag'));
  dropzone?.addEventListener('drop', (e) => {
    e.preventDefault();
    dropzone.classList.remove('is-drag');
    const f = e.dataTransfer?.files?.[0];
    if (f && fileInp) {
      const dt = new DataTransfer();
      dt.items.add(f);
      fileInp.files = dt.files;
      fileInp.dispatchEvent(new Event('change'));
    }
  });

  fileInp?.addEventListener('change', async () => {
    const f = fileInp.files?.[0];
    stagedId = '';
    updBtn.disabled = true;
    updMsg.textContent = '';
    updMsg.className = 'upd-msg';
    if (progSlot) progSlot.textContent = '';
    if (!f) {
      if (fileLabel) fileLabel.textContent = 'فایل بسته (.zip) را انتخاب کنید';
      if (updBtnLbl) updBtnLbl.textContent = 'شروع نصب دستی';
      return;
    }
    if (fileLabel) fileLabel.textContent = f.name;

    if (!/\.zip$/i.test(f.name || '')) {
      if (updBtnLbl) updBtnLbl.textContent = 'شروع نصب دستی';
      updMsg.className = 'upd-msg fi-upd-stage-box err';
      updMsg.textContent = `فرمت فایل «${f.name}» مجاز نیست. فقط فایل‌های فشرده با پسوند .zip قابل قبول هستند.`;
      fileInp.value = '';
      return;
    }
    if (f.size <= 0) {
      if (updBtnLbl) updBtnLbl.textContent = 'شروع نصب دستی';
      updMsg.className = 'upd-msg fi-upd-stage-box err';
      updMsg.textContent = 'فایل انتخاب‌شده خالی است. لطفاً بسته بروزرسانی سالم انتخاب کنید.';
      fileInp.value = '';
      return;
    }

    if (updBtnLbl) updBtnLbl.textContent = 'در حال آپلود و بررسی ساختار ZIP…';
    const fd = new FormData();
    fd.append('action', 'stage_zip');
    fd.append('update_zip', f);
    try {
      const j = await window.FastilieWidgets.upload('/api/updater.php', fd, {
        csrf, container: progSlot, label: `در حال آپلود ${f.name}…`, keepOnSuccess: true
      });
      stagedId = j.stage_id || '';
      updBtn.disabled = !stagedId;
      if (updBtnLbl) updBtnLbl.textContent = stagedId ? 'شروع نصب دستی' : 'فایل معتبر نیست';
      updMsg.className = 'upd-msg fi-upd-stage-box ' + (stagedId ? 'ok' : 'err');
      const kb = (f.size / 1024).toFixed(1);
      updMsg.textContent = j.message || `فایل ${f.name} (${kb} KB — ${j.files_count || 0} فایل) بررسی و تأیید شد. اکنون روی «شروع نصب دستی» کلیک کنید.`;
    } catch (err) {
      updBtn.disabled = true;
      if (updBtnLbl) updBtnLbl.textContent = 'شروع نصب دستی';
      updMsg.className = 'upd-msg fi-upd-stage-box err';
      updMsg.textContent = err.message || 'خطا در آپلود یا اعتبارسنجی فایل ZIP';
    }
  });

  document.getElementById('manualUpdForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const sha256 = (document.getElementById('manualUpdSha256')?.value || '').trim();
    if (!stagedId) { updMsg.className = 'upd-msg fi-upd-stage-box err'; updMsg.textContent = 'ابتدا فایل ZIP را انتخاب کنید و منتظر تکمیل آپلود بمانید.'; return; }
    if (sha256 !== '' && !/^[a-fA-F0-9]{64}$/.test(sha256)) { updMsg.className = 'upd-msg fi-upd-stage-box err'; updMsg.textContent = 'فرمت چک‌سام SHA-256 معتبر نیست (۶۴ کاراکتر هگز وارد کنید یا خالی بگذارید).'; return; }
    const ok = window.FastilieUX ? await window.FastilieUX.confirm('بکاپ خودکار گرفته شده و فایل‌های هسته بروزرسانی می‌شوند (دیتابیس و سایت شما دست‌نخورده می‌ماند). ادامه می‌دهید؟', { confirmText: 'بله، نصب شود' }) : confirm('ادامه؟');
    if (!ok) return;
    updBtn.disabled = true;
    openProgressModal();
    try {
      const r = await fetch('/api/updater.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ action: 'apply_staged', stage_id: stagedId, sha256 }),
      });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.message || 'نصب بروزرسانی ناموفق بود');
      finishProgressModal(true, j.message || 'بروزرسانی با موفقیت نصب شد.');
    } catch (err) {
      updBtn.disabled = false;
      if (updBtnLbl) updBtnLbl.textContent = 'شروع نصب دستی';
      finishProgressModal(false, err.message || 'خطا در نصب بروزرسانی');
    }
  });
})();
</script>
<?php fi_admin_shell_end(); ?>
