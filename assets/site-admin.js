/* Fastilie Site Manager Admin Controller */
(() => {
  const token = window.FASTILIE_CSRF;
  const pageNotice = document.getElementById('pageNotice');
  const siteNotice = document.getElementById('siteNotice');
  const status = document.getElementById('status');

  const showBox = (el, msg, isErr = false) => {
    if (!el) return;
    el.textContent = msg;
    el.className = 'msg-box ' + (isErr ? 'err' : 'ok');
  };

  // Drawer toggles (Add Page & Replace Theme ZIP)
  const newPageDrawer = document.getElementById('newPageDrawer');
  const toggleNewPageBtn = document.getElementById('toggleNewPageBtn');
  if (toggleNewPageBtn && newPageDrawer) {
    toggleNewPageBtn.addEventListener('click', () => {
      const opening = newPageDrawer.hidden;
      newPageDrawer.hidden = !opening;
      toggleNewPageBtn.setAttribute('aria-expanded', opening ? 'true' : 'false');
      toggleNewPageBtn.textContent = opening ? 'بستن فرم افزودن برگه' : '+ افزودن یا ویرایش برگه (HTML)';
      if (opening) document.getElementById('pageSlug')?.focus();
    });
  }

  const zipUploadModal = document.getElementById('zipUploadModal');
  const toggleZipUploadBtn = document.getElementById('toggleZipUploadBtn');
  const closeZipModalBtn = document.getElementById('closeZipModalBtn');
  const zipModalProgress = document.getElementById('zipModalProgress');
  const zipSkelBar = document.getElementById('zipSkelBar');
  const zipModalSteps = document.getElementById('zipModalSteps');
  const zipModalResult = document.getElementById('zipModalResult');
  const zipModalDoneActions = document.getElementById('zipModalDoneActions');
  const zipModalPreviewBtn = document.getElementById('zipModalPreviewBtn');
  const zipModalPublishBtn = document.getElementById('zipModalPublishBtn');
  let zipModalBusy = false;

  const resetZipModal = () => {
    const formEl = document.getElementById('zipUploadForm');
    if (formEl) formEl.hidden = false;
    if (zipModalProgress) zipModalProgress.hidden = true;
    if (zipSkelBar) zipSkelBar.hidden = false;
    if (zipModalResult) { zipModalResult.hidden = true; zipModalResult.className = 'fi-upd-modal-result'; zipModalResult.textContent = ''; }
    if (zipModalDoneActions) zipModalDoneActions.hidden = true;
    if (closeZipModalBtn) closeZipModalBtn.hidden = false;
    zipModalSteps?.querySelectorAll('li').forEach((li) => li.classList.remove('is-active', 'is-done', 'is-err'));
  };
  const setZipStep = (activeNum) => {
    zipModalSteps?.querySelectorAll('li').forEach((li) => {
      const n = Number(li.dataset.step || 0);
      li.classList.toggle('is-done', n < activeNum);
      li.classList.toggle('is-active', n === activeNum);
      li.classList.remove('is-err');
    });
  };
  const openZipModal = () => {
    resetZipModal();
    zipUploadModal?.classList.add('is-open');
  };
  const closeZipModal = () => {
    if (zipModalBusy) return;
    zipUploadModal?.classList.remove('is-open');
  };
  toggleZipUploadBtn?.addEventListener('click', openZipModal);
  closeZipModalBtn?.addEventListener('click', closeZipModal);
  zipUploadModal?.addEventListener('click', (e) => { if (e.target === zipUploadModal) closeZipModal(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && zipUploadModal?.classList.contains('is-open')) closeZipModal(); });

  // 0. Single-page HTML Paste + Sandboxed Live Preview & Upload
  const singlePageForm = document.getElementById('singlePageForm');
  const pageHtmlCode = document.getElementById('pageHtmlCode');
  const pageHtmlFile = document.getElementById('pageHtmlFile');
  const pagePasteWrap = document.getElementById('pagePasteWrap');
  const pageFileWrap = document.getElementById('pageFileWrap');
  const pagePreviewFrame = document.getElementById('pagePreviewFrame');
  const pagePreviewMeta = document.getElementById('pagePreviewMeta');
  let pageInputMode = 'paste';
  let previewTimer = null;

  const setPageMode = (mode) => {
    pageInputMode = mode === 'file' ? 'file' : 'paste';
    if (pagePasteWrap) pagePasteWrap.hidden = pageInputMode !== 'paste';
    if (pageFileWrap) pageFileWrap.hidden = pageInputMode !== 'file';
    document.querySelectorAll('#pageSourceMode [data-page-mode]').forEach((b) => {
      const active = b.dataset.pageMode === pageInputMode;
      b.classList.toggle('active', active);
      b.setAttribute('aria-selected', active ? 'true' : 'false');
    });
  };
  document.querySelectorAll('#pageSourceMode [data-page-mode]').forEach((b) => {
    b.addEventListener('click', () => setPageMode(b.dataset.pageMode));
  });

  const renderLivePreview = (rawHtml, label) => {
    if (!pagePreviewFrame) return;
    const txt = (rawHtml || '').trim();
    if (!txt) {
      pagePreviewFrame.srcdoc = '<!doctype html><html lang="fa" dir="rtl"><body style="font-family:sans-serif;color:#64748b;display:grid;place-items:center;min-height:220px;margin:0;text-align:center;padding:24px"><p>کد HTML برگه را بالا پیست کنید یا یک فایل .html انتخاب نمایید تا پیش‌نمایش امن اینجا نمایش داده شود.</p></body></html>';
      if (pagePreviewMeta) pagePreviewMeta.textContent = 'بدون اجرای اسکریپت — آماده دریافت کد HTML';
      return;
    }
    pagePreviewFrame.srcdoc = txt;
    if (pagePreviewMeta) pagePreviewMeta.textContent = (label || 'پیش‌نمایش زنده امن') + ' · ' + txt.length.toLocaleString('fa-IR') + ' کاراکتر (اسکریپت غیرفعال)';
  };
  if (pagePreviewFrame) renderLivePreview('');

  pageHtmlCode?.addEventListener('input', () => {
    clearTimeout(previewTimer);
    previewTimer = setTimeout(() => renderLivePreview(pageHtmlCode.value, 'کد پیست‌شده'), 180);
  });
  pageHtmlFile?.addEventListener('change', () => {
    const f = pageHtmlFile.files?.[0];
    if (!f) { renderLivePreview(''); return; }
    const reader = new FileReader();
    reader.onload = () => renderLivePreview(String(reader.result || ''), 'فایل ' + f.name);
    reader.readAsText(f, 'utf-8');
  });

  document.querySelectorAll('.fi-vp-btn[data-vp]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const isMob = btn.dataset.vp === 'mobile';
      pagePreviewFrame?.classList.toggle('is-mobile', isMob);
      document.querySelectorAll('.fi-vp-btn[data-vp]').forEach((b) => b.classList.toggle('active', b === btn));
    });
  });

  if (singlePageForm) {
    singlePageForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const btn = document.getElementById('savePageBtn');
      const hasFile = Boolean(pageHtmlFile?.files?.length);
      const pasted = (pageHtmlCode?.value || '').trim();
      if (pageInputMode === 'paste' && !pasted) {
        showBox(pageNotice, 'لطفاً ابتدا کد HTML برگه را در کادر بالا پیست کنید یا حالت «آپلود فایل .html» را بزنید.', true);
        pageHtmlCode?.focus();
        return;
      }
      if (pageInputMode === 'file' && !hasFile) {
        showBox(pageNotice, 'لطفاً یک فایل .html یا .htm انتخاب کنید.', true);
        return;
      }
      btn.disabled = true;
      btn.textContent = 'در حال ذخیره برگه…';
      try {
        const fd = new FormData(singlePageForm);
        fd.append('action', 'save');
        if (pageInputMode === 'paste') { fd.delete('html_file'); fd.set('html', pageHtmlCode.value); }
        else { fd.delete('html'); }
        const autoInj = document.getElementById('autoInjectCheck');
        fd.set('auto_inject', autoInj && autoInj.checked ? '1' : '0');
        const j = await window.FastilieAPI.upload('/api/pages.php', fd);
        showBox(pageNotice, j.message || 'برگه ذخیره و منتشر شد.');
        location.href = '/admin/site.php?tab=pages';
      } catch (err) {
        showBox(pageNotice, err.message || 'خطا در ذخیره برگه', true);
        btn.disabled = false;
        btn.textContent = 'ذخیره و انتشار برگه';
      }
    });
  }

  document.querySelectorAll('.page-toggle-auth').forEach((btn) => {
    btn.addEventListener('click', async () => {
      try {
        const j = await window.FastilieAPI.post('/api/pages.php', { action: 'toggle_auth', slug: btn.dataset.slug, auth_required: btn.dataset.nextAuth === '1' });
        location.reload();
      } catch (err) { showBox(pageNotice, err.message, true); }
    });
  });

  document.querySelectorAll('.page-rollback-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      if (!(window.FastilieUX ? await window.FastilieUX.confirm('نسخه قبلی این صفحه بازگردانی شود؟', { confirmText: 'تأیید', danger: true }) : confirm('نسخه قبلی این صفحه بازگردانی شود؟'))) return;
      try {
        const j = await window.FastilieAPI.post('/api/pages.php', { action: 'rollback', slug: btn.dataset.slug, backup_id: btn.dataset.backupId });
        location.reload();
      } catch (err) { showBox(pageNotice, err.message, true); }
    });
  });

  document.querySelectorAll('.page-delete-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      if (!(window.FastilieUX ? await window.FastilieUX.confirm('این صفحه حذف شود؟ (بکاپ خودکار گرفته می‌شود)', { confirmText: 'حذف برگه', danger: true }) : confirm('این صفحه حذف شود؟ (بکاپ خودکار گرفته می‌شود)'))) return;
      try {
        const j = await window.FastilieAPI.post('/api/pages.php', { action: 'delete', slug: btn.dataset.slug });
        location.reload();
      } catch (err) { showBox(pageNotice, err.message, true); }
    });
  });

  // 0.6. Smart Page Duplicate -> open directly in Visual Editor
  const dupForm = document.getElementById('duplicatePageForm');
  const dupNotice = document.getElementById('dupNotice');
  const dupSrc = document.getElementById('dupSourceSelect');
  const dupSlug = document.getElementById('dupTargetSlug');
  const dupDetails = document.getElementById('dupDetails');
  document.querySelectorAll('.page-dup-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      const srcFile = btn.dataset.source || '';
      if (dupDetails) dupDetails.open = true;
      if (dupSrc && srcFile) dupSrc.value = srcFile;
      if (dupSlug) { dupSlug.focus(); dupSlug.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
    });
  });
  if (dupForm) {
    dupForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const btn = document.getElementById('dupPageBtn');
      if (btn) { btn.disabled = true; btn.textContent = 'در حال تکثیر و اسکن صفحه…'; }
      try {
        const fd = new FormData(dupForm);
        const j = await window.FastilieAPI.post('/api/pages.php', {
            action: 'duplicate',
            source: String(fd.get('source') || '').trim(),
            slug: String(fd.get('slug') || '').trim(),
            title: String(fd.get('title') || '').trim(),
          });
        showBox(dupNotice, j.message || 'صفحه تکثیر شد.');
        if (j.visual_editor_url) { location.href = j.visual_editor_url; return; }
        location.reload();
      } catch (err) {
        showBox(dupNotice, err.message || 'خطا در تکثیر صفحه', true);
        if (btn) { btn.disabled = false; btn.textContent = 'تکثیر و باز کردن در ویرایشگر بصری ←'; }
      }
    });
  }

  // 1. Step-by-Step ZIP Upload inside Modal
  const uploadForm = document.getElementById('zipUploadForm');
  if (uploadForm) {
    uploadForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const input = document.getElementById('siteZipInput');
      const btn = document.getElementById('uploadZipBtn');
      const file = input?.files?.[0];
      if (!file) {
        if (zipModalResult) {
          zipModalResult.className = 'fi-upd-modal-result err';
          zipModalResult.textContent = 'لطفاً یک فایل ZIP انتخاب کنید.';
          zipModalResult.hidden = false;
        }
        return;
      }
      zipModalBusy = true;
      if (btn) btn.disabled = true;
      if (closeZipModalBtn) closeZipModalBtn.hidden = true;
      if (zipModalResult) { zipModalResult.hidden = true; zipModalResult.textContent = ''; }
      if (zipModalDoneActions) zipModalDoneActions.hidden = true;
      uploadForm.hidden = true;
      if (zipModalProgress) zipModalProgress.hidden = false;
      if (zipSkelBar) zipSkelBar.hidden = false;
      setZipStep(1);
      const stepTimer = setTimeout(() => setZipStep(2), 900);

      try {
        const fd = new FormData();
        fd.append('action', 'upload');
        fd.append('site_zip', file);
        const j = await window.FastilieAPI.upload('/api/site.php', fd);
        clearTimeout(stepTimer);
        setZipStep(4); // All 3 steps done
        if (zipSkelBar) zipSkelBar.hidden = true;
        const fCount = j?.staging?.file_count ? ` (${j.staging.file_count} فایل بررسی شد)` : '';
        if (zipModalResult) {
          zipModalResult.className = 'fi-upd-modal-result ok';
          zipModalResult.textContent = (j.message || 'قالب با موفقیت آپلود و آماده انتشار شد.') + fCount;
          zipModalResult.hidden = false;
        }
        if (zipModalDoneActions) zipModalDoneActions.hidden = false;
        if (closeZipModalBtn) closeZipModalBtn.hidden = false;
        zipModalBusy = false;
      } catch (err) {
        clearTimeout(stepTimer);
        if (zipSkelBar) zipSkelBar.hidden = true;
        const cur = zipModalSteps?.querySelector('li.is-active');
        if (cur) { cur.classList.remove('is-active'); cur.classList.add('is-err'); }
        if (zipModalResult) {
          zipModalResult.className = 'fi-upd-modal-result err';
          zipModalResult.textContent = err.message || 'خطا در آپلود فایل ZIP';
          zipModalResult.hidden = false;
        }
        uploadForm.hidden = false;
        if (btn) btn.disabled = false;
        if (closeZipModalBtn) closeZipModalBtn.hidden = false;
        zipModalBusy = false;
      }
    });
  }

  zipModalPreviewBtn?.addEventListener('click', () => {
    location.href = '/admin/site.php?tab=upload#site-preview';
  });

  zipModalPublishBtn?.addEventListener('click', async () => {
    if (!zipModalPublishBtn || zipModalBusy) return;
    zipModalBusy = true;
    zipModalPublishBtn.disabled = true;
    if (zipModalPreviewBtn) zipModalPreviewBtn.disabled = true;
    if (closeZipModalBtn) closeZipModalBtn.hidden = true;
    zipModalPublishBtn.textContent = 'در حال بکاپ‌گیری و انتشار…';
    if (zipSkelBar) zipSkelBar.hidden = false;
    try {
      const j = await window.FastilieAPI.post('/api/site.php', { action: 'publish' });
      if (zipSkelBar) zipSkelBar.hidden = true;
      if (zipModalResult) {
        zipModalResult.className = 'fi-upd-modal-result ok';
        zipModalResult.textContent = j.message || 'قالب جدید با موفقیت منتشر شد.';
        zipModalResult.hidden = false;
      }
      setTimeout(() => { location.href = '/admin/site.php?tab=upload'; }, 600);
    } catch (err) {
      zipModalBusy = false;
      if (zipSkelBar) zipSkelBar.hidden = true;
      if (zipModalResult) {
        zipModalResult.className = 'fi-upd-modal-result err';
        zipModalResult.textContent = err.message || 'خطا در انتشار قالب جدید';
        zipModalResult.hidden = false;
      }
      zipModalPublishBtn.disabled = false;
      zipModalPublishBtn.textContent = 'تأیید و انتشار قالب';
      if (zipModalPreviewBtn) zipModalPreviewBtn.disabled = false;
      if (closeZipModalBtn) closeZipModalBtn.hidden = false;
    }
  });

  // 2. Preview page switcher, Publish & Discard
  const pageSelect = document.getElementById('previewPageSelect');
  const previewFrame = document.getElementById('previewFrame');
  const previewNewTab = document.getElementById('previewNewTab');
  if (pageSelect && previewFrame) {
    pageSelect.addEventListener('change', () => {
      const opt = pageSelect.selectedOptions && pageSelect.selectedOptions[0];
      const tok = window.FASTILIE_PREVIEW_TOKEN ? '&ptok=' + encodeURIComponent(window.FASTILIE_PREVIEW_TOKEN) : '';
      const url = (opt && opt.dataset && opt.dataset.previewUrl)
        || (window.FASTILIE_STAGING_ID ? '/admin/preview.php?id=' + encodeURIComponent(window.FASTILIE_STAGING_ID) + '&path=' + encodeURIComponent(pageSelect.value) + tok : '');
      if (!url) return;
      previewFrame.src = 'about:blank';
      setTimeout(() => { previewFrame.src = url; }, 35);
      if (previewNewTab) previewNewTab.href = url;
    });
  }

  const publishBtn = document.getElementById('publishStagingBtn');
  if (publishBtn) {
    publishBtn.addEventListener('click', async () => {
      if (!(window.FastilieUX ? await window.FastilieUX.confirm('آیا مطمئن هستید که نسخه جدید منتشر شود؟ از نسخه فعلی سایت بکاپ خودکار گرفته می‌شود.', { confirmText: 'تأیید', danger: true }) : confirm('آیا مطمئن هستید که نسخه جدید منتشر شود؟ از نسخه فعلی سایت بکاپ خودکار گرفته می‌شود.'))) return;
      publishBtn.disabled = true;
      publishBtn.textContent = 'در حال بکاپ‌گیری و انتشار…';
      try {
        const j = await window.FastilieAPI.post('/api/site.php', { action: 'publish' });
        showBox(siteNotice, j.message || 'نسخه جدید منتشر شد.');
        location.reload();
      } catch (err) {
        showBox(siteNotice, err.message || 'خطا در انتشار نسخه جدید', true);
        publishBtn.disabled = false;
        publishBtn.textContent = 'تأیید و انتشار نسخه جدید';
      }
    });
  }

  const discardBtn = document.getElementById('discardStagingBtn');
  if (discardBtn) {
    discardBtn.addEventListener('click', async () => {
      if (!(window.FastilieUX ? await window.FastilieUX.confirm('نسخه پیش‌نمایش حذف شود؟ سایت اصلی تغییری نخواهد کرد.', { confirmText: 'تأیید', danger: true }) : confirm('نسخه پیش‌نمایش حذف شود؟ سایت اصلی تغییری نخواهد کرد.'))) return;
      discardBtn.disabled = true;
      try {
        const j = await window.FastilieAPI.post('/api/site.php', { action: 'discard' });
        location.reload();
      } catch (err) {
        showBox(siteNotice, err.message || 'خطا در لغو پیش‌نمایش', true);
        discardBtn.disabled = false;
      }
    });
  }

  // 3. Rollback buttons
  document.querySelectorAll('.rollback-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const backupId = btn.dataset.backupId;
      if (!backupId) return;
      if (!(window.FastilieUX ? await window.FastilieUX.confirm('آیا این نسخه از سایت بازگردانی شود؟ محتوا، کاربران، تنظیمات و ماژول‌های Fastilie حفظ خواهند شد.', { confirmText: 'تأیید', danger: true }) : confirm('آیا این نسخه از سایت بازگردانی شود؟ محتوا، کاربران، تنظیمات و ماژول‌های Fastilie حفظ خواهند شد.'))) return;
      btn.disabled = true;
      btn.textContent = 'در حال بازگردانی…';
      try {
        const j = await window.FastilieAPI.post('/api/site.php', { action: 'rollback', backup_id: backupId });
        showBox(siteNotice, j.message || 'نسخه قبلی بازگردانی شد.');
        location.reload();
      } catch (err) {
        showBox(siteNotice, err.message || 'خطا در بازگردانی نسخه قبلی', true);
        btn.disabled = false;
        btn.textContent = 'بازگردانی این نسخه';
      }
    });
  });

  // 4. Scanner button
  document.getElementById('scan')?.addEventListener('click', async () => {
    const b = document.getElementById('scan');
    b.disabled = true;
    b.textContent = 'در حال تحلیل…';
    try {
      const j = await window.FastilieAPI.post('/api/scan.php', {});
      if (status) status.textContent = j.files + ' صفحه و ' + j.count + ' مورد شناسایی شد';
      location.reload();
    } catch (e) {
      if (status) status.textContent = e.message;
      b.disabled = false;
      b.textContent = 'بروزرسانی اسکن محتوا';
    }
  });

  // 5. Global Partials CRUD
  const partialForm = document.getElementById('partialForm');
  const partialNotice = document.getElementById('partialNotice');
  if (partialForm) {
    partialForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const btn = document.getElementById('savePartialBtn');
      btn.disabled = true;
      try {
        const fd = new FormData(partialForm);
        const j = await window.FastilieAPI.post('/api/partials.php', {
            action: 'save',
            slug: fd.get('slug') || '',
            title: fd.get('title') || '',
            html: fd.get('html') || ''
          });
        showBox(partialNotice, j.message || 'ذخیره شد.');
        location.reload();
      } catch (err) {
        showBox(partialNotice, err.message, true);
        btn.disabled = false;
      }
    });
  }
  document.querySelectorAll('.partial-edit-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      const det = document.getElementById('globalPartialsDetails');
      if (det) det.open = true;
      document.getElementById('partialSlugInput').value = btn.dataset.slug || '';
      document.getElementById('partialTitleInput').value = btn.dataset.title || '';
      document.getElementById('partialHtmlInput').value = btn.dataset.html || '';
      document.getElementById('global-partials')?.scrollIntoView({ behavior: 'smooth' });
    });
  });
  document.querySelectorAll('.partial-delete-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      if (!(window.FastilieUX ? await window.FastilieUX.confirm('این بخش مشترک حذف شود؟', { confirmText: 'تأیید', danger: true }) : confirm('این بخش مشترک حذف شود؟'))) return;
      try {
        const j = await window.FastilieAPI.post('/api/partials.php', { action: 'delete', slug: btn.dataset.slug });
        location.reload();
      } catch (err) { showBox(partialNotice, err.message, true); }
    });
  });

  // 6. Theme Integration Hub (Brand Sync & Unified AI Prompt)
  const tbNotice = document.getElementById('tbNotice');
  const runBridgeAction = async (action, btn, busyText) => {
    if (!btn) return;
    const orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = busyText;
    try {
      const j = await window.FastilieAPI.post('/api/site.php', { action });
      showBox(tbNotice, j.message || 'انجام شد.');
      setTimeout(() => { location.href = '/admin/site.php?tab=integration'; }, 550);
    } catch (err) {
      showBox(tbNotice, err.message || 'خطا در ارتباط با سرور', true);
      btn.disabled = false;
      btn.textContent = orig;
    }
  };
  document.getElementById('tbSyncBtn')?.addEventListener('click', (e) => runBridgeAction('sync_brand_shell', e.currentTarget, 'در حال استخراج و همگام‌سازی…'));
  document.getElementById('tbResetBtn')?.addEventListener('click', (e) => runBridgeAction('reset_brand_shell', e.currentTarget, 'در حال بازگشت به پیش‌فرض…'));

  const snippetPrompts = {
    snippet_page: `یک فایل HTML5 کامل، واکنش‌گرا و راست‌چین (lang="fa" dir="rtl") برای [موضوع صفحه] طراحی کن.
قوانین اتصال به Fastilie:
1) استایل‌ها داخل تگ <style> باشند و هیچ کد PHP نداشته باشد.
2) از تگ‌های استاندارد HTML (h1, h2, p, img با alt و a با href) استفاده کن تا ویرایشگر بصری Fastilie همه متن‌ها، تصاویر و لینک‌ها را شناسایی کند.
3) نیازی به افزودن دستی اسکریپت‌های client.js نیست؛ Fastilie هنگام انتشار آن را خودکار اضافه می‌کند.`,
    snippet_form: `یک صفحه HTML5 کامل و راست‌چین (lang="fa" dir="rtl") شامل فرم تماس / درخواست مشاوره طراحی کن.
قوانین اتصال فرم بدون کد به Fastilie:
1) روی تگ <form> ویژگی data-fi-form="contact" بگذار (یا نام دلخواه انگلیسی مثل consult).
2) همه ورودی‌ها (input, textarea, select) ویژگی name انگلیسی معتبر داشته باشند (مثل name، mobile، email، message).
3) داخل فرم یک تگ <div data-fi-form-status></div> قرار بده تا پیام موفقیت یا خطا خودکار نمایش داده شود.
4) هیچ کد fetch یا PHP ننویس؛ Fastilie فرم را با ضداسپم به پنل مدیریت وصل می‌کند.`,
    snippet_auth: `یک فایل HTML5 کامل و راست‌چین (lang="fa" dir="rtl") برای صفحه ورود، ثبت‌نام و پروفایل کاربری در Fastilie طراحی کن.
قوانین اتصال به ماژول کاربران (auth.js خودکار تزریق می‌شود):
1) فرم ثبت‌نام: <form data-fi-form="register"> با فیلدهای name، email، mobile، password.
2) فرم ورود: <form data-fi-form="login"> با فیلدهای identifier (ایمیل یا موبایل) و password.
3) فرم ویرایش پروفایل: <form data-fi-form="profile"> با فیلدهای name، email، mobile، bio.
4) نمایش نام کاربر با data-fi-user="name"، بخش اعضای واردشده با data-fi-show="logged-in"، مهمان با data-fi-show="guest"، دکمه خروج با data-fi-action="logout" و محل پیام‌ها با data-fi-message.`,
  };

  const tbPromptBox = document.getElementById('tbPromptBox');
  const tbPromptsRaw = document.getElementById('tbPromptsJson');
  if (tbPromptBox && tbPromptsRaw) {
    let tbPrompts = {};
    try { tbPrompts = JSON.parse(tbPromptsRaw.textContent || '{}'); } catch (_) {}
    const allPrompts = { ...tbPrompts, ...snippetPrompts };
    document.querySelectorAll('#tbPromptTabs [data-tb-prompt]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const k = btn.dataset.tbPrompt;
        if (!allPrompts[k]) return;
        tbPromptBox.value = allPrompts[k];
        document.querySelectorAll('#tbPromptTabs [data-tb-prompt]').forEach((b) => b.classList.toggle('active', b === btn));
      });
    });
    const tbCopyBtn = document.getElementById('tbCopyPromptBtn');
    tbCopyBtn?.addEventListener('click', async () => {
      await fiCopyTextSafe(tbPromptBox.value);
      const prev = tbCopyBtn.textContent;
      tbCopyBtn.textContent = 'کپی شد ✓';
      window.FastilieUX?.toast?.('پرامپت آماده با موفقیت کپی شد ✓', 'success');
      setTimeout(() => { tbCopyBtn.textContent = prev; }, 2000);
    });
  }

  async function fiCopyTextSafe(text) {
    try {
      if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(text);
        return true;
      }
    } catch (_) {}
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.cssText = 'position:fixed;top:-9999px;opacity:0;';
    document.body.appendChild(ta);
    ta.select();
    let ok = false;
    try { ok = document.execCommand('copy'); } catch (_) {}
    document.body.removeChild(ta);
    return ok;
  }

  const devCopyBtn = document.getElementById('devCopyModulePromptBtn');
  const devBox = document.getElementById('devModulePromptBox');
  devCopyBtn?.addEventListener('click', async () => {
    if (!devBox) return;
    await fiCopyTextSafe(devBox.value);
    const prev = devCopyBtn.textContent;
    devCopyBtn.textContent = 'کپی شد ✓';
    window.FastilieUX?.toast?.('پرامپت ساخت ماژول با موفقیت کپی شد ✓', 'success');
    setTimeout(() => { devCopyBtn.textContent = prev; }, 2000);
  });
})();
