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

<div class="fi-modal-backdrop" id="updProgressModal" role="dialog" aria-modal="true" aria-labelledby="updModalTitle" data-cur-ver="<?= $e(FASTILIE_VERSION) ?>">
  <div class="fi-modal fi-upd-modal fi-upd-modal--v3">
    <div class="fi-upd-v3-hd">
      <div>
        <h2 id="updModalTitle">نصب بسته دستی هسته</h2>
        <p id="updModalWarn" class="fi-upd-v3-sub">لطفاً تا پایان مراحل نصب، این پنجره را نبندید.</p>
      </div>
      <span class="fi-upd-v3-pill" id="updModalPill">مرحله ۱ از ۳</span>
    </div>

    <div class="fi-upd-v3-bar" id="updSkelBar" aria-hidden="true"><span id="updModalBarFill"></span></div>

    <ul class="fi-upd-v3-steps" id="updModalSteps">
      <li data-step="1" data-active-sub="در حال اعتبارسنجی فایل‌ها و سازگاری نسخه PHP...">
        <div class="fi-upd-v3-step-main">
          <span class="fi-upd-v3-ico" aria-hidden="true">
            <span class="ico-num">۱</span>
            <span class="ico-spin"><?= fi_icon('refresh-cw', 15) ?></span>
            <span class="ico-ok"><?= fi_icon('check', 15) ?></span>
            <span class="ico-err"><?= fi_icon('alert-circle', 15) ?></span>
          </span>
          <div class="fi-upd-v3-step-txt">
            <span class="fi-upd-v3-step-title">۱. بررسی سلامت بسته و سازگاری هاست</span>
            <span class="fi-upd-v3-step-sub" hidden></span>
          </div>
        </div>
        <span class="fi-upd-v3-step-st">در انتظار</span>
      </li>
      <li data-step="2" data-active-sub="در حال فشرده‌سازی و ذخیره بکاپ در سرور...">
        <div class="fi-upd-v3-step-main">
          <span class="fi-upd-v3-ico" aria-hidden="true">
            <span class="ico-num">۲</span>
            <span class="ico-spin"><?= fi_icon('refresh-cw', 15) ?></span>
            <span class="ico-ok"><?= fi_icon('check', 15) ?></span>
            <span class="ico-err"><?= fi_icon('alert-circle', 15) ?></span>
          </span>
          <div class="fi-upd-v3-step-txt">
            <span class="fi-upd-v3-step-title">۲. تهیه نسخه پشتیبان خودکار از فایل‌های فعلی</span>
            <span class="fi-upd-v3-step-sub" hidden></span>
          </div>
        </div>
        <span class="fi-upd-v3-step-st">در انتظار</span>
      </li>
      <li data-step="3" data-active-sub="در حال جایگزینی فایل‌های هسته و پاکسازی کش...">
        <div class="fi-upd-v3-step-main">
          <span class="fi-upd-v3-ico" aria-hidden="true">
            <span class="ico-num">۳</span>
            <span class="ico-spin"><?= fi_icon('refresh-cw', 15) ?></span>
            <span class="ico-ok"><?= fi_icon('check', 15) ?></span>
            <span class="ico-err"><?= fi_icon('alert-circle', 15) ?></span>
          </span>
          <div class="fi-upd-v3-step-txt">
            <span class="fi-upd-v3-step-title">۳. جایگزینی فایل‌های هسته و پاکسازی کش</span>
            <span class="fi-upd-v3-step-sub" hidden></span>
          </div>
        </div>
        <span class="fi-upd-v3-step-st">در انتظار</span>
      </li>
    </ul>

    <div class="fi-upd-v3-meta" id="updModalMeta" hidden></div>
    <pre class="fi-upd-v3-log" id="updModalLog" hidden></pre>

    <div class="fi-upd-v3-foot" id="updModalFoot">
      <button type="button" class="fi-upd-v3-btn fi-upd-v3-btn--secondary" id="updModalLogBtn" hidden>
        <?= fi_icon('file-text', 15) ?>
        <span>مشاهده لاگ خطا</span>
      </button>
      <button type="button" class="fi-upd-v3-btn fi-upd-v3-btn--primary" id="updModalActionBtn" disabled>
        <span class="is-spin" id="updModalBtnSpin"><?= fi_icon('refresh-cw', 15) ?></span>
        <span id="updModalBtnText">در حال نصب...</span>
      </button>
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

  // 3-State Install Progress Modal Controller (Progress, Success, Error + Auto-Rollback)
  const progModal = document.getElementById('updProgressModal');
  const progTitle = document.getElementById('updModalTitle');
  const progWarn = document.getElementById('updModalWarn');
  const progPill = document.getElementById('updModalPill');
  const progBar = document.getElementById('updSkelBar');
  const progBarFill = document.getElementById('updModalBarFill');
  const progSteps = [...document.querySelectorAll('#updModalSteps li')];
  const progMeta = document.getElementById('updModalMeta');
  const progLog = document.getElementById('updModalLog');
  const progLogBtn = document.getElementById('updModalLogBtn');
  const progActBtn = document.getElementById('updModalActionBtn');
  const progBtnSpin = document.getElementById('updModalBtnSpin');
  const progBtnText = document.getElementById('updModalBtnText');
  const curHostVer = progModal?.dataset?.curVer || '';
  const fmtFa = (n) => Number(n || 0).toLocaleString('fa-IR');
  let stepTimer1 = null, stepTimer2 = null, isInstalling = false, activeMode = 'manual', currentStepIdx = 0;

  const setStepState = (activeIdx) => {
    currentStepIdx = activeIdx;
    const widths = ['32%', '66%', '90%'];
    if (progBarFill) progBarFill.style.width = widths[activeIdx] || '32%';
    if (progPill) {
      progPill.className = 'fi-upd-v3-pill';
      progPill.textContent = `مرحله ${fmtFa(activeIdx + 1)} از ۳`;
    }
    progSteps.forEach((li, i) => {
      li.classList.remove('is-active', 'is-done', 'is-err');
      const sub = li.querySelector('.fi-upd-v3-step-sub');
      const st = li.querySelector('.fi-upd-v3-step-st');
      if (i < activeIdx) {
        li.classList.add('is-done');
        if (sub) { sub.textContent = ''; sub.hidden = true; }
        if (st) st.textContent = 'تکمیل شد';
      } else if (i === activeIdx) {
        li.classList.add('is-active');
        if (sub) { sub.textContent = li.dataset.activeSub || ''; sub.hidden = !sub.textContent; }
        if (st) st.textContent = 'در حال انجام...';
      } else {
        if (sub) { sub.textContent = ''; sub.hidden = true; }
        if (st) st.textContent = 'در انتظار';
      }
    });
  };

  const addMetaRow = (label, value, extraCls = '') => {
    if (!progMeta) return;
    const row = document.createElement('div');
    row.className = 'fi-upd-v3-meta-row';
    const sp = document.createElement('span');
    sp.textContent = label;
    const st = document.createElement('strong');
    st.textContent = value;
    if (extraCls) st.className = extraCls;
    row.append(sp, st);
    progMeta.appendChild(row);
  };

  const beforeUnloadGuard = (ev) => { if (isInstalling) { ev.preventDefault(); ev.returnValue = ''; } };

  const openProgressModal = (mode = 'manual') => {
    activeMode = mode;
    isInstalling = true;
    window.addEventListener('beforeunload', beforeUnloadGuard);
    if (progTitle) progTitle.textContent = mode === 'github' ? 'به‌روزرسانی خودکار هسته' : 'نصب بسته دستی هسته';
    if (progWarn) progWarn.textContent = 'لطفاً تا پایان مراحل نصب، این پنجره را نبندید.';
    if (progBar) progBar.className = 'fi-upd-v3-bar';
    if (progMeta) { progMeta.textContent = ''; progMeta.hidden = true; }
    if (progLog) { progLog.textContent = ''; progLog.hidden = true; }
    if (progLogBtn) progLogBtn.hidden = true;
    if (progActBtn) {
      progActBtn.disabled = true;
      progActBtn.onclick = null;
    }
    if (progBtnSpin) progBtnSpin.hidden = false;
    if (progBtnText) progBtnText.textContent = 'در حال نصب...';
    setStepState(0);
    progModal?.classList.add('is-open');
    clearTimeout(stepTimer1); clearTimeout(stepTimer2);
    stepTimer1 = setTimeout(() => { if (isInstalling) setStepState(1); }, 650);
    stepTimer2 = setTimeout(() => { if (isInstalling) setStepState(2); }, 1550);
  };

  const finishProgressModal = (ok, payload = {}) => {
    isInstalling = false;
    window.removeEventListener('beforeunload', beforeUnloadGuard);
    clearTimeout(stepTimer1); clearTimeout(stepTimer2);
    const data = (typeof payload === 'string') ? { message: payload } : (payload || {});
    if (progBtnSpin) progBtnSpin.hidden = true;
    if (progMeta) { progMeta.textContent = ''; }

    if (ok) {
      if (progBar) progBar.className = 'fi-upd-v3-bar is-ok';
      if (progBarFill) progBarFill.style.width = '100%';
      if (progPill) { progPill.className = 'fi-upd-v3-pill is-ok'; progPill.textContent = 'تکمیل‌شده (۳/۳)'; }
      if (progTitle) progTitle.textContent = activeMode === 'github' ? 'به‌روزرسانی با موفقیت انجام شد' : 'نصب دستی با موفقیت انجام شد';
      const newVer = data.new_version || '';
      if (progWarn) {
        progWarn.textContent = newVer
          ? `هسته سایت به نسخه ${newVer} ارتقا یافت و حالت تعمیر غیرفعال شد.`
          : (data.message || 'هسته فستی‌لای با موفقیت به‌روزرسانی شد.');
      }
      progSteps.forEach((li) => {
        li.classList.remove('is-active', 'is-err');
        li.classList.add('is-done');
        const sub = li.querySelector('.fi-upd-v3-step-sub');
        const st = li.querySelector('.fi-upd-v3-step-st');
        if (sub) { sub.textContent = ''; sub.hidden = true; }
        if (st) st.textContent = 'تکمیل شد';
      });
      if (data.updated_files !== undefined) {
        addMetaRow('تغییرات اعمال‌شده:', `${fmtFa(data.updated_files)} فایل هسته به‌روزرسانی شد`);
      }
      if (data.backup_file) {
        addMetaRow('فایل بکاپ قبلی:', String(data.backup_file), 'is-mono');
      }
      if (progMeta && progMeta.childNodes.length) progMeta.hidden = false;
      if (progActBtn) {
        progActBtn.disabled = false;
        if (progBtnText) progBtnText.textContent = 'تأیید و بارگذاری مجدد صفحه';
        progActBtn.onclick = () => location.reload();
      }
    } else {
      const rolledBack = !!data.rolled_back;
      const errCode = String(data.error || 'update_failed').toUpperCase();
      const errMsg = String(data.message || 'نصب بروزرسانی با خطا مواجه شد.');
      const failIdx = rolledBack ? 2 : Math.min(currentStepIdx, 2);

      if (progBar) progBar.className = 'fi-upd-v3-bar is-err';
      if (progBarFill) progBarFill.style.width = failIdx === 0 ? '33%' : (failIdx === 1 ? '66%' : '100%');
      if (progPill) {
        progPill.className = 'fi-upd-v3-pill is-err';
        progPill.textContent = rolledBack ? 'متوقف‌شده (بازگشت موفق)' : 'متوقف‌شده با خطا';
      }
      if (progTitle) {
        progTitle.textContent = rolledBack
          ? (activeMode === 'github' ? 'خطا در به‌روزرسانی و بازگشت خودکار' : 'خطا در نصب دستی و بازگشت خودکار')
          : (activeMode === 'github' ? 'خطا در به‌روزرسانی هسته' : 'خطا در نصب دستی هسته');
      }
      if (progWarn) {
        progWarn.textContent = rolledBack
          ? 'جایگزینی فایل‌ها با خطا متوقف شد و سیستم به نسخه قبلی بازگردانده شد.'
          : errMsg;
      }

      progSteps.forEach((li, i) => {
        li.classList.remove('is-active', 'is-done', 'is-err');
        const sub = li.querySelector('.fi-upd-v3-step-sub');
        const st = li.querySelector('.fi-upd-v3-step-st');
        if (i < failIdx) {
          li.classList.add('is-done');
          if (sub) { sub.textContent = ''; sub.hidden = true; }
          if (st) st.textContent = 'تکمیل شد';
        } else if (i === failIdx) {
          li.classList.add('is-err');
          if (sub) { sub.textContent = errMsg; sub.hidden = false; }
          if (st) st.textContent = rolledBack ? 'بازگشت به بکاپ' : 'خطا';
        } else {
          if (sub) { sub.textContent = ''; sub.hidden = true; }
          if (st) st.textContent = 'لغو شد';
        }
      });

      addMetaRow('وضعیت فعلی هسته:', `نسخه ${data.current_version || curHostVer} (سالم و فعال)`);
      if (data.backup_file) {
        addMetaRow('بکاپ بازیابی‌شده:', String(data.backup_file), 'is-mono');
      }
      addMetaRow('کد خطا:', 'ERR_' + errCode.replace(/^ERR_/, ''), 'is-mono is-err-code');
      if (progMeta) progMeta.hidden = false;

      if (progLog) {
        const logLines = [
          `error_code: ${errCode}`,
          `rolled_back: ${rolledBack ? 'true' : 'false'}`,
          data.failed_file ? `failed_file: ${data.failed_file}` : null,
          data.backup_file ? `backup_file: ${data.backup_file}` : null,
          `message: ${errMsg}`,
        ].filter(Boolean);
        progLog.textContent = logLines.join('\n');
        progLog.hidden = true;
      }
      if (progLogBtn && progLog) {
        progLogBtn.hidden = false;
        progLogBtn.onclick = () => { progLog.hidden = !progLog.hidden; };
      }
      if (progActBtn) {
        progActBtn.disabled = false;
        if (progBtnText) progBtnText.textContent = 'بازگشت و تلاش مجدد';
        progActBtn.onclick = () => progModal?.classList.remove('is-open');
      }
    }
  };

  installBtn?.addEventListener('click', async () => {
    const ok = window.FastilieUX ? await window.FastilieUX.confirm('قبل از بروزرسانی بکاپ خودکار گرفته می‌شود. نسخه جدید از GitHub دانلود و نصب شود؟', { confirmText: 'بله، نصب شود' }) : confirm('نصب شود؟');
    if (!ok) return;
    installBtn.disabled = true;
    openProgressModal('github');
    try {
      const r = await fetch('/api/updater.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({ action: 'install_github' }) });
      const j = await r.json().catch(() => ({ ok: false, error: 'invalid_response', message: 'پاسخ سرور نامعتبر بود.' }));
      if (!r.ok || !j.ok) {
        finishProgressModal(false, j);
        installBtn.disabled = false;
        return;
      }
      finishProgressModal(true, j);
    } catch (err) {
      finishProgressModal(false, { error: 'network_error', message: err?.message || 'نصب ناموفق بود' });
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
    openProgressModal('manual');
    try {
      const r = await fetch('/api/updater.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ action: 'apply_staged', stage_id: stagedId, sha256 }),
      });
      const j = await r.json().catch(() => ({ ok: false, error: 'invalid_response', message: 'پاسخ سرور نامعتبر بود.' }));
      if (!r.ok || !j.ok) {
        updBtn.disabled = false;
        if (updBtnLbl) updBtnLbl.textContent = 'شروع نصب دستی';
        finishProgressModal(false, j);
        return;
      }
      finishProgressModal(true, j);
    } catch (err) {
      updBtn.disabled = false;
      if (updBtnLbl) updBtnLbl.textContent = 'شروع نصب دستی';
      finishProgressModal(false, { error: 'network_error', message: err?.message || 'خطا در نصب بروزرسانی' });
    }
  });
})();
</script>
<?php fi_admin_shell_end(); ?>
