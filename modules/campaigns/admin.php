<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('campaigns', 'admin', FASTILIE_ROOT);
require_once __DIR__ . '/campaigns-core.php';
fi_require_perm_page('campaigns');

$items = fi_campaigns_list(null, false, null, FASTILIE_ROOT);
$detectedSlots = fi_campaigns_detect_template_slots(FASTILIE_ROOT);
$hasTemplateSlots = !empty($detectedSlots);
$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$kindLabels = [
  'announcement_bar' => 'نوار اطلاع‌رسانی بالا',
  'announcement' => 'نوار اطلاع‌رسانی بالا',
  'popup' => 'پاپ‌آپ تبلیغاتی',
  'hero_slider' => 'اسلایدر اصلی (فروشگاهی)',
  'banner' => 'بنر تبلیغاتی (فروشگاهی)',
];
$stateLabels = [
  'active' => ['فعال', 'fi-badge--ok'],
  'scheduled' => ['زمان‌بندی‌شده', 'fi-badge--info'],
  'expired' => ['منقضی‌شده', 'fi-badge--neutral'],
  'disabled' => ['غیرفعال', 'fi-badge--danger'],
];
$aiPromptText = "در قالب HTML سایت من، جایگاه اسلایدر اصلی و بنر تبلیغاتی فستی‌لای را بدون تغییر در ظاهر کلی اضافه کن:\n"
  . "1. بالای بخش اصلی صفحه تگ <div data-fi-banner=\"hero-slider\"></div> قرار بده.\n"
  . "2. بین بخش‌های صفحه تگ <div data-fi-banner=\"promo-banner\"></div> قرار بده.\n"
  . "فایل را به‌صورت HTML استاندارد و تمیز تحویل بده.";

require_once dirname(__DIR__, 2) . '/admin/layout.php';
fi_admin_shell_start('بنرها، اسلایدرها و کمپین‌ها', 'campaigns', [
  'subtitle' => 'مدیریت نوار اطلاع‌رسانی، پاپ‌آپ، اسلایدر و بنرهای فروشگاهی با زمان‌بندی شمسی و آمار کلیک',
]);
?>
<div class="fi-page-wrap fi-page--narrow">
  <?php require_once dirname(__DIR__, 2) . '/admin/views/content-tabs.php'; fi_render_content_tabs('campaigns'); ?>
  <div id="cmNotice" class="fi-notice" role="status" aria-live="polite"></div>

  <!-- TAB 1: Campaigns Zebra Table -->
  <section class="fi-card" id="cm-tab-list">
    <div class="fi-card-hd fi-flex-between">
      <h2 class="fi-card-title">کمپین‌های ثبت‌شده</h2>
      <button type="button" class="fi-btn fi-btn--primary fi-btn--sm" data-ctab="form" id="cmFormTabBtn"><?= fi_icon('plus', 15) ?><span>ساخت کمپین جدید</span></button>
    </div>

    <?php if (!$items): ?>
      <div class="fi-empty">
        <b>هنوز کمپین یا بنری ثبت نشده است</b>
        <button type="button" class="fi-btn fi-btn--primary fi-mt-sm" id="emptyNewCmBtn"><?= fi_icon('plus', 15) ?><span>ساخت کمپین جدید</span></button>
      </div>
    <?php else: ?>
      <div class="fi-table-wrap">
        <table class="fi-table fi-zebra">
          <thead>
            <tr>
              <th class="fi-col-70">پیش‌نمایش</th>
              <th>عنوان و جایگاه</th>
              <th>نوع</th>
              <th>وضعیت و زمان‌بندی</th>
              <th>کلیک</th>
              <th class="fi-col-155">عملیات</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $it):
              $stInfo = $stateLabels[$it['schedule_state'] ?? 'active'] ?? ['فعال', 'fi-badge--ok'];
            ?>
              <tr>
                <td>
                  <?php if (!empty($it['image_desktop'])): ?>
                    <img class="fi-table-thumb" src="<?= $e($it['image_desktop']) ?>" alt="" loading="lazy">
                  <?php else: ?>
                    <div class="fi-table-thumb-empty fi-cm-thumb-text">متنی</div>
                  <?php endif; ?>
                </td>
                <td>
                  <b><?= $e($it['title']) ?></b>
                  <div class="fi-muted-xs" dir="ltr"><?= $e($it['placement']) ?></div>
                </td>
                <td><span class="fi-badge fi-badge--neutral"><?= $e($kindLabels[$it['kind']] ?? $it['kind']) ?></span></td>
                <td>
                  <span class="fi-badge <?= $e($stInfo[1]) ?>"><?= $e($stInfo[0]) ?></span>
                  <?php if (!empty($it['start_at']) || !empty($it['end_at'])): ?>
                    <div class="fi-muted-xs">
                      <?= $e(!empty($it['start_at']) ? fi_jalali_date((string)$it['start_at']) : '—') ?> ← <?= $e(!empty($it['end_at']) ? fi_jalali_date((string)$it['end_at']) : '—') ?>
                    </div>
                  <?php endif; ?>
                </td>
                <td class="fi-tabular"><b><?= (int)($it['clicks'] ?? 0) ?></b></td>
                <td>
                  <div class="fi-row-actions fi-nowrap-actions">
                    <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm edit-cm-btn" data-json="<?= $e(json_encode($it, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"><?= fi_icon('edit-3', 14) ?><span>ویرایش</span></button>
                    <button type="button" class="fi-btn fi-btn--danger fi-btn--sm del-cm-btn" data-id="<?= $e($it['id']) ?>">حذف</button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <!-- TAB 2: Structured Conditional Campaign Form -->
  <section class="fi-card fi-tab-hidden" id="cm-tab-form">
    <div class="fi-card-hd">
      <div>
        <h2 class="fi-card-title" id="cmFormTitle">ساخت کمپین یا بنر جدید</h2>
        <p class="fi-card-sub">ابتدا نوع کمپین را انتخاب کنید تا فقط فیلدهای مرتبط با همان نوع نمایش داده شوند.</p>
      </div>
      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="cmResetBtn">پاک کردن فرم</button>
    </div>

    <form id="cmForm">
      <input type="hidden" name="id" id="cmId" value="">

      <!-- Step 1: Type & Template Capability -->
      <div class="fi-grid-2">
        <label class="fi-field">
          <span>۱. نوع نمایش کمپین</span>
          <select name="kind" id="cmKind" class="fi-input">
            <option value="announcement_bar">نوار اطلاع‌رسانی بالا (فعال روی همه سایت‌ها)</option>
            <option value="popup">پاپ‌آپ تبلیغاتی (فعال روی همه سایت‌ها)</option>
            <option value="hero_slider">اسلایدر اصلی — مخصوص قالب فروشگاهی <?= $hasTemplateSlots ? '✓' : '(قفل — جایگاه در قالب نیست)' ?></option>
            <option value="banner">بنر تبلیغاتی — مخصوص قالب فروشگاهی <?= $hasTemplateSlots ? '✓' : '(قفل — جایگاه در قالب نیست)' ?></option>
          </select>
        </label>

        <label class="fi-field">
          <span>عنوان کمپین *</span>
          <input type="text" name="title" id="cmTitle" class="fi-input" required placeholder="مثلاً جشنواره فروش ویژه یلدا">
        </label>
      </div>

      <!-- Locked Template Warning + Copyable Code & AI Prompt -->
      <div id="cmSlotLockedBox" class="fi-locked-box fi-is-hidden">
        <div class="fi-locked-hd">
          <?= function_exists('fi_icon') ? fi_icon('lock', 18) : '' ?>
          <span>این بخش مخصوص سایت‌های فروشگاهی است و در قالب فعلی شما قفل شده</span>
        </div>
        <p class="fi-muted-sm fi-mb-12">
          اسکنر فستی‌لای در فایل‌های قالب فعلی شما هیچ جایگاه بنری (<code>data-fi-banner</code>) پیدا نکرد. برای فعال شدن اسلایدر یا بنر، یکی از دو روش زیر را انجام دهید:
        </p>
        <div class="fi-grid-2">
          <div class="fi-locked-card">
            <div class="fi-flex-between fi-mb-sm">
              <b>کد آماده برای قرار دادن در قالب</b>
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm copy-snippet-btn" data-copy='<div data-fi-banner="hero-slider"></div>'>کپی کد</button>
            </div>
            <code class="fi-locked-code">&lt;div data-fi-banner="hero-slider"&gt;&lt;/div&gt;</code>
          </div>
          <div class="fi-locked-card">
            <div class="fi-flex-between fi-mb-sm">
              <b>پرامپت آماده برای هوش مصنوعی</b>
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm copy-snippet-btn" data-copy="<?= $e($aiPromptText) ?>">کپی پرامپت</button>
            </div>
            <div class="fi-muted-sm">این پرامپت را همراه فایل قالبتان به هوش مصنوعی بدهید تا جایگاه بنرها را دقیق اضافه کند.</div>
          </div>
        </div>
      </div>

      <div id="cmSlotFieldWrap" class="fi-is-hidden">
        <label class="fi-field">
          <span>جایگاه نمایش در قالب</span>
          <input type="text" name="placement" id="cmPlacement" class="fi-input" dir="ltr" value="<?= $e($hasTemplateSlots ? array_key_first($detectedSlots) : 'announcement-bar') ?>">
        </label>
      </div>

      <!-- Step 2: Content & CTA -->
      <div class="fi-grid-2">
        <label class="fi-field"><span>زیرعنوان / توضیح کوتاه (اختیاری)</span><input type="text" name="subtitle" id="cmSubtitle" class="fi-input" placeholder="تا ۴۰٪ تخفیف روی تمامی محصولات"></label>
        <label class="fi-field"><span>برچسب ویژه (اختیاری)</span><input type="text" name="badge" id="cmBadge" class="fi-input" placeholder="پیشنهاد ویژه"></label>
      </div>

      <div class="fi-grid-2">
        <label class="fi-field"><span>متن دکمه فراخوان</span><input type="text" name="cta_text" id="cmCtaText" class="fi-input" placeholder="مشاهده تخفیف‌ها"></label>
        <label class="fi-field"><span>نشانی مقصد دکمه</span><input type="text" name="cta_url" id="cmCtaUrl" class="fi-input" dir="ltr" placeholder="/shop/ یا https://example.ir/sale"></label>
      </div>

      <!-- Live Banner Preview -->
      <div id="cmLivePreviewWrap" class="fi-live-preview-wrap">
        <div class="fi-live-preview-label">پیش‌نمایش زنده بنر</div>
        <div id="cmLivePreview" class="fi-live-preview-bar">
          <span id="cmPvBadge" class="fi-live-preview-badge fi-is-hidden"></span>
          <span id="cmPvTitle">عنوان کمپین اینجا نمایش داده می‌شود</span>
          <span id="cmPvSub" class="fi-live-preview-sub fi-is-hidden"></span>
          <span id="cmPvCta" class="fi-live-preview-cta fi-is-hidden"></span>
        </div>
      </div>

      <!-- Conditional: Colors (for Announcement Bar & Popup) -->
      <div id="cmColorsSection" class="fi-grid-2">
        <label class="fi-field"><span>رنگ پس‌زمینه</span>
          <div class="fi-flex">
            <input type="color" name="bg_color" id="cmBgColor" value="#18181b" class="fi-input fi-color-swatch-inp">
            <input type="text" id="cmBgHex" value="#18181b" class="fi-input fi-flex-1" dir="ltr" maxlength="7" placeholder="#18181b">
          </div>
        </label>
        <label class="fi-field"><span>رنگ متن</span>
          <div class="fi-flex">
            <input type="color" name="text_color" id="cmTextColor" value="#ffffff" class="fi-input fi-color-swatch-inp">
            <input type="text" id="cmTextHex" value="#ffffff" class="fi-input fi-flex-1" dir="ltr" maxlength="7" placeholder="#ffffff">
          </div>
        </label>
      </div>

      <!-- Conditional: Media Upload (for Slider, Banner, Popup) -->
      <div id="cmMediaSection" class="fi-is-hidden">
        <div class="fi-grid-2">
          <div class="fi-field">
            <span>تصویر دسکتاپ (بکشید و رها کنید)</span>
            <div class="fi-flex-sm fi-mb-sm"><input type="text" name="image_desktop" id="cmImgDesktop" class="fi-input fi-flex-1" dir="ltr" placeholder="/uploads/campaigns/hero.webp"><button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-fi-media-picker="#cmImgDesktop">رسانه</button></div>
            <input type="file" id="upDesktop" accept="image/*">
            <div id="upDesktopProg" class="fi-up-slot"></div>
          </div>
          <div class="fi-field">
            <span>تصویر موبایل (اختیاری)</span>
            <div class="fi-flex-sm fi-mb-sm"><input type="text" name="image_mobile" id="cmImgMobile" class="fi-input fi-flex-1" dir="ltr" placeholder="/uploads/campaigns/hero-mobile.webp"><button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-fi-media-picker="#cmImgMobile">رسانه</button></div>
            <input type="file" id="upMobile" accept="image/*">
            <div id="upMobileProg" class="fi-up-slot"></div>
          </div>
        </div>
      </div>

      <!-- Step 3: Jalali Schedule & Publish -->
      <div class="fi-grid-2">
        <label class="fi-field"><span>شروع نمایش (زمان‌بندی شمسی، اختیاری)</span><input type="text" name="start_at" id="cmStartAt" class="fi-input" data-fi-jalali-picker="datetime" placeholder="انتخاب تاریخ و ساعت شروع…"></label>
        <label class="fi-field"><span>پایان نمایش (زمان‌بندی شمسی، اختیاری)</span><input type="text" name="end_at" id="cmEndAt" class="fi-input" data-fi-jalali-picker="datetime" placeholder="انتخاب تاریخ و ساعت پایان…"></label>
      </div>

      <div class="fi-grid-2">
        <label class="fi-field"><span>ترتیب نمایش</span><input type="number" name="sort_order" id="cmSort" class="fi-input" value="0" dir="ltr"></label>
        <div class="fi-field">
          <span>وضعیت نمایش کمپین</span>
          <div class="fi-inner-band">
            <label class="fi-switch-row">
              <span class="fi-switch-row-label">فعال و قابل نمایش در سایت</span>
              <span class="fi-pill-switch">
                <input type="checkbox" id="cmEnabledSwitch" role="switch" checked>
                <span class="fi-pill-track" aria-hidden="true"></span>
              </span>
            </label>
            <input type="hidden" name="enabled" id="cmEnabled" value="1">
          </div>
        </div>
      </div>

      <div class="fi-form-actions">
        <button type="button" class="fi-btn fi-btn--secondary" id="cmBackListBtn">بازگشت به لیست</button>
        <button type="submit" class="fi-btn fi-btn--primary" id="cmSubmitBtn">ذخیره کمپین / بنر</button>
      </div>
    </form>
  </section>
</div>

<script nonce="<?= fi_csp_nonce() ?>">
(() => {
  const csrf = window.FASTILIE_CSRF || '';
  const HAS_SLOTS = <?= $hasTemplateSlots ? 'true' : 'false' ?>;
  const DEFAULT_SLOT = <?= json_encode($hasTemplateSlots ? (string)array_key_first($detectedSlots) : 'hero-slider') ?>;
  const notice = document.getElementById('cmNotice');
  const showMsg = (txt, err = false) => {
    notice.textContent = txt;
    notice.className = 'fi-notice ' + (err ? 'err' : 'ok');
    if (window.FastilieUX?.toast) window.FastilieUX.toast(txt, err ? 'error' : 'success');
  };

  const switchTab = (name) => {
    document.getElementById('cm-tab-list').classList.toggle('fi-tab-hidden', name !== 'list');
    document.getElementById('cm-tab-form').classList.toggle('fi-tab-hidden', name !== 'form');
    document.querySelectorAll('#cmTabBar .fi-tab').forEach((b) => b.classList.toggle('active', b.dataset.ctab === name));
  };
  document.querySelectorAll('#cmTabBar .fi-tab').forEach((b) => b.addEventListener('click', () => switchTab(b.dataset.ctab)));
  document.getElementById('openNewCmBtn')?.addEventListener('click', () => switchTab('form'));
  document.getElementById('cmFormTabBtn')?.addEventListener('click', () => switchTab('form'));
  document.getElementById('emptyNewCmBtn')?.addEventListener('click', () => switchTab('form'));
  document.getElementById('cmBackListBtn')?.addEventListener('click', () => switchTab('list'));

  const kindSel = document.getElementById('cmKind');
  const syncKindUI = () => {
    const k = kindSel.value;
    const needsSlot = (k === 'hero_slider' || k === 'banner');
    const locked = needsSlot && !HAS_SLOTS;
    document.getElementById('cmSlotLockedBox').style.display = locked ? 'block' : 'none';
    document.getElementById('cmSlotFieldWrap').style.display = (needsSlot && HAS_SLOTS) ? 'block' : 'none';
    document.getElementById('cmColorsSection').style.display = (k === 'announcement_bar' || k === 'popup') ? 'grid' : 'none';
    document.getElementById('cmMediaSection').style.display = (k !== 'announcement_bar') ? 'block' : 'none';
    document.getElementById('cmSubmitBtn').disabled = locked;
    const pl = document.getElementById('cmPlacement');
    if (k === 'announcement_bar') pl.value = 'announcement-bar';
    else if (k === 'popup') pl.value = 'popup';
    else if (!pl.value || pl.value === 'announcement-bar' || pl.value === 'popup') pl.value = DEFAULT_SLOT;
  };
  const syncPreview = () => {
    const pv = document.getElementById('cmLivePreview');
    if (!pv) return;
    const bg = document.getElementById('cmBgColor')?.value || '#18181b';
    const fg = document.getElementById('cmTextColor')?.value || '#ffffff';
    pv.style.background = bg;
    pv.style.color = fg;
    const t = (document.getElementById('cmTitle')?.value || '').trim();
    const sub = (document.getElementById('cmSubtitle')?.value || '').trim();
    const bd = (document.getElementById('cmBadge')?.value || '').trim();
    const cta = (document.getElementById('cmCtaText')?.value || '').trim();
    document.getElementById('cmPvTitle').textContent = t || 'عنوان کمپین اینجا نمایش داده می‌شود';
    const subEl = document.getElementById('cmPvSub'); subEl.textContent = sub; subEl.style.display = sub ? '' : 'none';
    const bdEl = document.getElementById('cmPvBadge'); bdEl.textContent = bd; bdEl.style.display = bd ? '' : 'none';
    const ctaEl = document.getElementById('cmPvCta'); ctaEl.textContent = cta; ctaEl.style.display = cta ? '' : 'none';
  };
  const bindHex = (colId, hexId) => {
    const c = document.getElementById(colId), h = document.getElementById(hexId);
    if (!c || !h) return;
    c.addEventListener('input', () => { h.value = c.value; syncPreview(); });
    h.addEventListener('input', () => {
      const v = h.value.trim();
      if (/^#[0-9a-f]{6}$/i.test(v)) { c.value = v; syncPreview(); }
    });
  };
  bindHex('cmBgColor', 'cmBgHex');
  bindHex('cmTextColor', 'cmTextHex');
  ['cmTitle', 'cmSubtitle', 'cmBadge', 'cmCtaText'].forEach((id) => document.getElementById(id)?.addEventListener('input', syncPreview));
  kindSel.addEventListener('change', () => { syncKindUI(); syncPreview(); });
  document.getElementById('cmEnabledSwitch')?.addEventListener('change', (e) => {
    const h = document.getElementById('cmEnabled');
    if (h) h.value = e.currentTarget.checked ? '1' : '0';
  });
  syncKindUI();
  syncPreview();

  document.querySelectorAll('.copy-snippet-btn').forEach((b) => {
    b.addEventListener('click', async () => {
      try { await navigator.clipboard.writeText(b.dataset.copy || ''); showMsg('کپی شد.'); }
      catch (_) { showMsg('کپی دستی انجام دهید.'); }
    });
  });

  const bindUpload = (fileId, targetId, progId) => {
    const inp = document.getElementById(fileId);
    inp?.addEventListener('change', async () => {
      if (!inp.files || !inp.files[0]) return;
      const fd = new FormData();
      fd.append('action', 'upload_image');
      fd.append('image', inp.files[0]);
      try {
        const j = await window.FastilieWidgets.upload('/modules/campaigns/api.php', fd, {
          csrf,
          container: document.getElementById(progId),
          label: 'در حال آپلود تصویر کمپین…',
        });
        document.getElementById(targetId).value = j.url;
        showMsg(j.message || 'تصویر آپلود شد.');
      } catch (err) { showMsg(err.message, true); }
    });
  };
  bindUpload('upDesktop', 'cmImgDesktop', 'upDesktopProg');
  bindUpload('upMobile', 'cmImgMobile', 'upMobileProg');

  document.getElementById('cmForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.currentTarget);
    try {
      const r = await fetch('/modules/campaigns/api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({
          action: 'save',
          id: fd.get('id') || '',
          title: fd.get('title') || '',
          kind: fd.get('kind') || 'announcement_bar',
          placement: fd.get('placement') || 'announcement-bar',
          subtitle: fd.get('subtitle') || '',
          badge: fd.get('badge') || '',
          cta_text: fd.get('cta_text') || '',
          cta_url: fd.get('cta_url') || '',
          image_desktop: fd.get('image_desktop') || '',
          image_mobile: fd.get('image_mobile') || '',
          bg_color: fd.get('bg_color') || '#18181b',
          text_color: fd.get('text_color') || '#ffffff',
          start_at: fd.get('start_at') || '',
          end_at: fd.get('end_at') || '',
          sort_order: Number(fd.get('sort_order') || 0),
          enabled: fd.get('enabled') === '1',
        }),
      });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'خطا در ذخیره');
      location.reload();
    } catch (err) { showMsg(err.message, true); }
  });

  document.getElementById('cmResetBtn').addEventListener('click', () => {
    document.getElementById('cmForm').reset();
    document.getElementById('cmId').value = '';
    document.getElementById('cmFormTitle').textContent = 'ساخت کمپین یا بنر جدید';
    window.FastilieWidgets?.syncSelects?.(document.getElementById('cmForm'));
    document.getElementById('cmEnabled').value = '1';
    const enSwR = document.getElementById('cmEnabledSwitch'); if (enSwR) enSwR.checked = true;
    document.getElementById('cmBgHex').value = '#18181b';
    document.getElementById('cmTextHex').value = '#ffffff';
    syncKindUI();
    syncPreview();
  });

  document.querySelectorAll('.edit-cm-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      const it = JSON.parse(btn.dataset.json || '{}');
      document.getElementById('cmId').value = it.id || '';
      document.getElementById('cmTitle').value = it.title || '';
      document.getElementById('cmKind').value = it.kind || 'announcement_bar';
      document.getElementById('cmPlacement').value = it.placement || 'announcement-bar';
      document.getElementById('cmSubtitle').value = it.subtitle || '';
      document.getElementById('cmBadge').value = it.badge || '';
      document.getElementById('cmCtaText').value = it.cta_text || '';
      document.getElementById('cmCtaUrl').value = it.cta_url || '';
      document.getElementById('cmImgDesktop').value = it.image_desktop || '';
      document.getElementById('cmImgMobile').value = it.image_mobile || '';
      document.getElementById('cmBgColor').value = it.bg_color || '#18181b';
      document.getElementById('cmBgHex').value = it.bg_color || '#18181b';
      document.getElementById('cmTextColor').value = it.text_color || '#ffffff';
      document.getElementById('cmTextHex').value = it.text_color || '#ffffff';
      const stEl = document.getElementById('cmStartAt'); stEl.value = (it.start_at || '').slice(0, 16); stEl.dispatchEvent(new Event('fi:sync'));
      const enEl = document.getElementById('cmEndAt'); enEl.value = (it.end_at || '').slice(0, 16); enEl.dispatchEvent(new Event('fi:sync'));
      document.getElementById('cmSort').value = it.sort_order ?? 0;
      document.getElementById('cmEnabled').value = it.enabled ? '1' : '0';
      const enSwE = document.getElementById('cmEnabledSwitch'); if (enSwE) enSwE.checked = !!it.enabled;
      document.getElementById('cmFormTitle').textContent = 'ویرایش کمپین: ' + (it.title || '');
      window.FastilieWidgets?.syncSelects?.(document.getElementById('cmForm'));
      syncKindUI();
      syncPreview();
      switchTab('form');
    });
  });

  document.querySelectorAll('.del-cm-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const ok = window.FastilieUX
        ? await window.FastilieUX.confirm('این کمپین/بنر حذف شود؟', { confirmText: 'بله، حذف شود', danger: true })
        : confirm('این کمپین/بنر حذف شود؟');
      if (!ok) return;
      try {
        const r = await fetch('/modules/campaigns/api.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
          body: JSON.stringify({ action: 'delete', id: btn.dataset.id }),
        });
        const j = await r.json();
        if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'خطا در حذف');
        location.reload();
      } catch (err) { showMsg(err.message, true); }
    });
  });
})();
  const cmDeepEdit = new URLSearchParams(location.search).get('edit');
  if (cmDeepEdit) {
    for (const btn of document.querySelectorAll('.edit-cm-btn')) {
      try {
        const d = JSON.parse(btn.dataset.json || '{}');
        if (String(d.id || '') === String(cmDeepEdit)) { btn.click(); break; }
      } catch (_) {}
    }
  }
</script>
<?php fi_admin_shell_end(); ?>
