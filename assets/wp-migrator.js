(() => {
  'use strict';
  const app = document.getElementById('wpmApp');
  if (!app) return;
  const csrf = app.dataset.csrf || '';
  const apiUrl = app.dataset.api || '/modules/wp-migrator/api.php';
  const ENTITY_GROUPS = [
    { key: 'media', label: 'رسانه‌ها و تصاویر', entities: ['media'] },
    { key: 'tax', label: 'دسته‌بندی‌ها و برندها', entities: ['product_categories', 'product_tags', 'product_brands'] },
    { key: 'products', label: 'محصولات و متغیرها', entities: ['products'] },
    { key: 'coupons', label: 'کدهای تخفیف', entities: ['coupons'] },
    { key: 'customers', label: 'مشتریان', entities: ['customers'] },
    { key: 'orders', label: 'سفارش‌ها', entities: ['orders'] },
    { key: 'reviews', label: 'دیدگاه‌های محصول', entities: ['reviews'] },
    { key: 'blog', label: 'نوشته‌های وبلاگ و دیدگاه‌ها', entities: ['categories', 'tags', 'posts', 'comments'] },
    { key: 'site_identity', label: 'انتقال هویت سایت (نام، لوگو، فاوآیکون) و منوها', entities: ['site_identity', 'menus'] },
    { key: 'shipping', label: 'انتقال روش‌های ارسال فروشگاه', entities: ['shipping'] },
    { key: 'pages', label: 'برگه‌ها (شامل المنتور)', entities: ['pages'] },
    { key: 'forms', label: 'انتقال فرم‌های تماس (Contact Form 7 / WPForms)', entities: ['forms'] },
    { key: 'redirects', label: 'ریدایرکت‌های ۳۰۱ قدیمی وردپرس (اختیاری — بهتر است بعد از انتقال تنظیم شود)', entities: ['redirects'] },
  ];
  const state = {
    step: 1,
    jobId: '',
    manifest: null,
    paused: false,
    running: false,
    batchTimer: null,
  };
  const PRESET_MAP = {
    all: null,
    shop: ['media', 'tax', 'products', 'coupons', 'customers', 'orders', 'reviews', 'shipping', 'site_identity'],
    blog: ['media', 'blog', 'pages', 'forms', 'site_identity'],
  };
  const alertBox = document.getElementById('wpmGlobalAlert');
  const dropzone = document.getElementById('wpmDropzone');
  const zipInput = document.getElementById('wpmZipInput');
  const zipStatus = document.getElementById('wpmZipStatus');
  const restUrlInput = document.getElementById('wpmRestUrl');
  const restTokenInput = document.getElementById('wpmRestToken');
  const testRestBtn = document.getElementById('wpmTestRestBtn');
  const manifestCard = document.getElementById('wpmManifestCard');
  const manifestKpis = document.getElementById('wpmManifestKpis');
  const toStep2Btn = document.getElementById('wpmToStep2Btn');
  const entityChecks = document.getElementById('wpmEntityChecks');
  const runDryBtn = document.getElementById('wpmRunDryBtn');
  const dryHighlights = document.getElementById('wpmDryHighlights');
  const dryTableBody = document.getElementById('wpmDryTableBody');
  const startImportBtn = document.getElementById('wpmStartImportBtn');
  const runStatusText = document.getElementById('wpmRunStatusText');
  const progressFill = document.getElementById('wpmProgressFill');
  const progressPct = document.getElementById('wpmProgressPct');
  const progressCount = document.getElementById('wpmProgressCount');
  const pauseBtn = document.getElementById('wpmPauseBtn');
  const retryBtn = document.getElementById('wpmRetryBtn');
  const downloadReportBtn = document.getElementById('wpmDownloadReportBtn');
  const logBox = document.getElementById('wpmLogBox');
  const finalReport = document.getElementById('wpmFinalReport');
  const finalElSection = document.getElementById('wpmFinalElSection');
  const savedElCard = document.getElementById('wpmSavedElCard');
  const savedElBody = document.getElementById('wpmSavedElBody');
  const presetsWrap = document.getElementById('wpmPresets');
  const depWarn = document.getElementById('wpmDepWarn');
  const enableMediaBtn = document.getElementById('wpmEnableMediaBtn');
  const productFilters = document.getElementById('wpmProductFilters');
  const pubProductsOnly = document.getElementById('wpmPubProductsOnly');
  const mediaFilters = document.getElementById('wpmMediaFilters');
  const mediaUsedOnly = document.getElementById('wpmMediaUsedOnly');
  const includeSvgCb = document.getElementById('wpmIncludeSvg');
  const catFilterWrap = document.getElementById('wpmCatFilterWrap');
  const catChecks = document.getElementById('wpmCatChecks');
  const runStateBadge = document.getElementById('wpmRunStateBadge');
  const EL_INTRO = 'برای حفظ ظاهر مدرن سایت قبلی بدون کدهای سنگین المنتور، پرامپت آماده هر برگه را کپی کرده و به هوش مصنوعی دلخواهتان (Gemini، ChatGPT یا Claude) بدهید. فایل HTML تمیز و راست‌چین خروجی را مستقیماً در ویرایشگر برگه‌های فستی‌لای جایگزین کنید.';
  const EL_TIP = 'نکته برای دقت بالای ۹۵٪: هنگام ارسال این پرامپت به هوش مصنوعی، اسکرین‌شات صفحه قبلی را هم ضمیمه کنید (برای صفحات بلند مثل صفحه اصلی، اسکرین‌شات را در ۲ تا ۳ تکه بالا، وسط و پایین بفرستید تا جزئیات تار نشود).';
  function showAlert(msg, type = 'error') {
    if (!msg) {
      alertBox.hidden = true;
      return;
    }
    alertBox.textContent = msg;
    alertBox.className = 'wpm-alert ' + type;
    alertBox.hidden = false;
  }
  function gotoStep(num) {
    state.step = num;
    showAlert('');
    app.querySelectorAll('.wpm-panel').forEach((p) => {
      p.classList.toggle('active', Number(p.dataset.panel) === num);
    });
    app.querySelectorAll('.wpm-step').forEach((s) => {
      const sn = Number(s.dataset.step);
      s.classList.toggle('active', sn === num);
      s.classList.toggle('done', sn < num);
    });
  }
  function fmtNum(n) {
    return Number(n || 0).toLocaleString('fa-IR');
  }
  function appendLog(line) {
    const div = document.createElement('div');
    div.className = 'wpm-log-line';
    const time = new Date().toLocaleTimeString('fa-IR');
    div.textContent = `[${time}] ${line}`;
    logBox.appendChild(div);
    logBox.scrollTop = logBox.scrollHeight;
  }
  async function postJson(payload) {
    const res = await fetch(apiUrl, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrf,
      },
      body: JSON.stringify(payload),
    });
    const data = await res.json().catch(() => ({ ok: false, message: 'پاسخ سرور نامعتبر بود.' }));
    if (!res.ok || !data.ok) { throw new Error(data.message || data.error || 'خطای غیرمنتظره در ارتباط با سرور.'); }
    return data;
  }
  function renderManifest(manifest) {
    state.manifest = manifest;
    const counts = manifest.counts || {};
    const totalItems = Object.values(counts).reduce((a, b) => a + Number(b || 0), 0);
    const elCount = Number(manifest.elementor_pages_count || 0);
    const kpis = [
      ['آدرس سایت مبدا', manifest.site_url || '—'],
      ['نسخه وردپرس', manifest.wp_version || 'نامشخص'],
      ['تعداد کل موارد', fmtNum(totalItems)],
      ['تعداد برگه‌های المنتور', fmtNum(elCount)],
    ];
    manifestKpis.innerHTML = '';
    kpis.forEach(([k, v]) => {
      const box = document.createElement('div');
      box.className = 'wpm-kpi';
      const sp = document.createElement('span');
      sp.textContent = k;
      const st = document.createElement('strong');
      st.textContent = v;
      box.append(sp, st);
      manifestKpis.appendChild(box);
    });
    manifestCard.hidden = false;
    if (window.FastilieWpmV2) window.FastilieWpmV2.renderCurrencyBanner(manifest);
    entityChecks.innerHTML = '';
    ENTITY_GROUPS.forEach((grp) => {
      const cnt = grp.entities.reduce((sum, e) => sum + Number(counts[e] || 0), 0);
      const label = document.createElement('label');
      label.className = 'wpm-check-item';
      const left = document.createElement('span');
      left.className = 'wpm-check-left';
      const cb = document.createElement('input');
      cb.type = 'checkbox';
      cb.value = grp.key;
      cb.checked = cnt > 0;
      const txt = document.createElement('span');
      txt.textContent = grp.label;
      left.append(cb, txt);
      const badge = document.createElement('span');
      badge.className = 'wpm-badge';
      badge.textContent = fmtNum(cnt) + ' مورد';
      cb.addEventListener('change', () => {
        if (presetsWrap) {
          presetsWrap.querySelectorAll('[data-preset]').forEach((b) => b.classList.toggle('active', b.dataset.preset === 'custom'));
        }
        syncStep2Helpers();
      });
      label.append(left, badge);
      entityChecks.appendChild(label);
    });
    if (catChecks && catFilterWrap) {
      catChecks.innerHTML = '';
      const cats = Array.isArray(manifest.product_categories_preview) ? manifest.product_categories_preview : [];
      if (cats.length) {
        cats.forEach((c) => {
          const chip = document.createElement('label');
          chip.className = 'wpm-cat-chip';
          const ccb = document.createElement('input');
          ccb.type = 'checkbox';
          ccb.value = String(c.id || '');
          const sp = document.createElement('span');
          sp.textContent = String(c.name || c.id || '');
          chip.append(ccb, sp);
          catChecks.appendChild(chip);
        });
        catFilterWrap.hidden = false;
      } else {
        catFilterWrap.hidden = true;
      }
    }
    if (presetsWrap) {
      presetsWrap.querySelectorAll('[data-preset]').forEach((b) => b.classList.toggle('active', b.dataset.preset === 'all'));
    }
    syncStep2Helpers();
  }
  function syncStep2Helpers() {
    const getCb = (key) => entityChecks.querySelector(`input[type="checkbox"][value="${key}"]`);
    const prodCb = getCb('products');
    const mediaCb = getCb('media');
    const hasProd = !!(prodCb && prodCb.checked);
    const hasMedia = !!(mediaCb && mediaCb.checked);
    if (depWarn) {
      const mediaCount = Number(((state.manifest || {}).counts || {}).media || 0);
      depWarn.hidden = !(hasProd && !hasMedia && mediaCount > 0);
    }
    if (productFilters) {
      productFilters.hidden = !hasProd;
    }
    if (mediaFilters) {
      mediaFilters.hidden = !hasMedia;
    }
  }
  function applyPreset(presetKey) {
    if (!presetsWrap) return;
    presetsWrap.querySelectorAll('[data-preset]').forEach((b) => b.classList.toggle('active', b.dataset.preset === presetKey));
    if (presetKey === 'custom') return;
    const counts = (state.manifest && state.manifest.counts) || {};
    const allowList = PRESET_MAP[presetKey];
    entityChecks.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
      const grp = ENTITY_GROUPS.find((g) => g.key === cb.value);
      const cnt = grp ? grp.entities.reduce((sum, e) => sum + Number(counts[e] || 0), 0) : 0;
      if (allowList === null) {
        cb.checked = cnt > 0 && cb.value !== 'redirects';
      } else {
        cb.checked = allowList.includes(cb.value) && cnt > 0;
      }
    });
    syncStep2Helpers();
  }
  if (presetsWrap) {
    presetsWrap.querySelectorAll('[data-preset]').forEach((btn) => {
      btn.addEventListener('click', () => applyPreset(btn.dataset.preset || 'all'));
    });
  }
  if (enableMediaBtn) {
    enableMediaBtn.addEventListener('click', () => {
      const mediaCb = entityChecks.querySelector('input[type="checkbox"][value="media"]');
      if (mediaCb) {
        mediaCb.checked = true;
        syncStep2Helpers();
      }
    });
  }
  async function handleZipFile(file) {
    if (!file) return;
    showAlert('');
    zipStatus.hidden = false;
    zipStatus.textContent = 'در حال آپلود و بررسی امنیتی بسته ZIP...';
    const fd = new FormData();
    fd.append('action', 'upload');
    fd.append('csrf', csrf);
    fd.append('file', file);
    try {
      const res = await fetch(apiUrl, {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf },
        body: fd,
      });
      const data = await res.json().catch(() => ({ ok: false, message: 'خطا در پردازش پاسخ سرور.' }));
      if (!res.ok || !data.ok) { throw new Error(data.message || data.error || 'آپلود بسته ZIP ناموفق بود.'); }
      state.jobId = data.job_id;
      zipStatus.textContent = 'بسته مهاجرت با موفقیت بررسی و تایید شد.';
      renderManifest(data.manifest);
    } catch (err) {
      zipStatus.hidden = true;
      showAlert(err.message);
    }
  }
  // Source tabs
  app.querySelectorAll('[data-source-tab]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const tab = btn.dataset.sourceTab;
      app.querySelectorAll('[data-source-tab]').forEach((b) => {
        const active = b.dataset.sourceTab === tab;
        b.classList.toggle('active', active);
        b.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      app.querySelectorAll('[data-source-pane]').forEach((p) => {
        p.classList.toggle('active', p.dataset.sourcePane === tab);
      });
    });
  });
  // Back buttons
  app.querySelectorAll('[data-goto]').forEach((btn) => {
    btn.addEventListener('click', () => gotoStep(Number(btn.dataset.goto)));
  });
  // Drag & Drop ZIP
  dropzone.addEventListener('dragover', (e) => { e.preventDefault(); dropzone.classList.add('dragover'); });
  dropzone.addEventListener('dragleave', () => dropzone.classList.remove('dragover'));
  dropzone.addEventListener('drop', (e) => {
    e.preventDefault();
    dropzone.classList.remove('dragover');
    if (e.dataTransfer && e.dataTransfer.files[0]) handleZipFile(e.dataTransfer.files[0]);
  });
  zipInput.addEventListener('change', () => {
    if (zipInput.files[0]) handleZipFile(zipInput.files[0]);
  });
  // REST API connection test
  testRestBtn.addEventListener('click', async () => {
    showAlert('');
    testRestBtn.disabled = true;
    const orig = testRestBtn.textContent;
    testRestBtn.textContent = 'در حال برقراری اتصال...';
    try {
      const data = await postJson({
        action: 'test_connection',
        site_url: restUrlInput.value.trim(),
        token: restTokenInput.value.trim(),
      });
      state.jobId = data.job_id;
      renderManifest(data.manifest);
      showAlert('اتصال به سایت وردپرس با موفقیت برقرار شد.', 'success');
    } catch (err) {
      showAlert(err.message);
    } finally {
      testRestBtn.disabled = false;
      testRestBtn.textContent = orig;
    }
  });
  toStep2Btn.addEventListener('click', () => gotoStep(2));
  // Step 2 -> Step 3 Dry Run
  runDryBtn.addEventListener('click', async () => {
    showAlert('');
    const selectedEntities = [];
    entityChecks.querySelectorAll('input[type="checkbox"]:checked').forEach((cb) => {
      const grp = ENTITY_GROUPS.find((g) => g.key === cb.value);
      if (grp) selectedEntities.push(...grp.entities);
    });
    if (!selectedEntities.length) {
      showAlert('حداقل یک مورد را برای انتقال انتخاب کنید.');
      return;
    }
    const policy = (app.querySelector('input[name="conflict_policy"]:checked') || {}).value || 'skip';
    const elMode = (app.querySelector('input[name="elementor_mode"]:checked') || {}).value || 'draft';
    runDryBtn.disabled = true;
    try {
      const convCb = document.getElementById('wpmConvertCurrency');
      const selectedCats = [];
      if (catChecks && productFilters && !productFilters.hidden) {
        catChecks.querySelectorAll('input[type="checkbox"]:checked').forEach((c) => {
          if (c.value) selectedCats.push(c.value);
        });
      }
      const data = await postJson({
        action: 'dry_run',
        job_id: state.jobId,
        entities: selectedEntities,
        conflict_policy: policy,
        elementor_mode: elMode,
        convert_currency: !!(convCb && !convCb.closest('[hidden]') && convCb.checked),
        published_products_only: !!(pubProductsOnly && productFilters && !productFilters.hidden && pubProductsOnly.checked),
        product_category_ids: selectedCats,
        media_scope: (mediaUsedOnly && mediaFilters && !mediaFilters.hidden && mediaUsedOnly.checked) ? 'used' : 'all',
        include_svg: !(includeSvgCb && mediaFilters && !mediaFilters.hidden && !includeSvgCb.checked),
      });
      dryHighlights.innerHTML = '';
      if (data.currency_info && data.currency_info.mismatch) {
        const cn = document.createElement('div');
        cn.className = 'wpm-note';
        cn.textContent = data.convert_currency
          ? 'تبدیل خودکار ارز فعال است: تمامی قیمت‌ها، تخفیف‌های مبلغ ثابت، سفارش‌ها و ارسال به‌صورت خودکار تبدیل می‌شوند (تخفیف‌های درصدی بدون تغییر می‌مانند).'
          : data.currency_info.banner_text;
        dryHighlights.appendChild(cn);
      }
      if (data.elementor_pages && data.elementor_pages.length) {
        const note = document.createElement('div');
        note.className = 'wpm-note';
        note.textContent = `توجه: ${fmtNum(data.elementor_pages.length)} برگه المنتور شناسایی شد که برای بازبینی طراحی علامت‌گذاری شده‌اند.`;
        dryHighlights.appendChild(note);
      }
      if (data.password_reset_customers > 0) {
        const note = document.createElement('div');
        note.className = 'wpm-note';
        note.textContent = `امنیت حساب‌ها: ${fmtNum(data.password_reset_customers)} مشتری جدید با رمز غیرقابل‌حدس ثبت می‌شوند و در اولین ورود نیاز به بازیابی رمز عبور یا ورود با کد یکبارمصرف دارند.`;
        dryHighlights.appendChild(note);
      }
      (data.warnings || []).forEach((w) => {
        const note = document.createElement('div');
        note.className = 'wpm-note';
        note.textContent = w;
        dryHighlights.appendChild(note);
      });
      dryTableBody.innerHTML = '';
      (data.rows || []).forEach((r) => {
        const tr = document.createElement('tr');
        [r.label, fmtNum(r.total), fmtNum(r.create), fmtNum(r.update), fmtNum(r.skip), (r.warnings || []).join(' | ') || '—'].forEach((val) => {
          const td = document.createElement('td');
          td.textContent = val;
          tr.appendChild(td);
        });
        dryTableBody.appendChild(tr);
      });
      gotoStep(3);
    } catch (err) {
      showAlert(err.message);
    } finally { runDryBtn.disabled = false; }
  });
  async function copyTextSafe(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) { await navigator.clipboard.writeText(text); return; }
    const ta = document.createElement('textarea');
    ta.value = text; ta.style.cssText = 'position:fixed;opacity:0';
    document.body.appendChild(ta); ta.select(); document.execCommand('copy'); ta.remove();
  }
  function renderElementorList(container, pages) {
    container.innerHTML = '';
    if (!pages || !pages.length) return false;
    const h = document.createElement('h3');
    h.className = 'wpm-el-title';
    h.textContent = 'برگه‌های المنتور آماده بازسازی با هوش مصنوعی';
    const intro = document.createElement('div');
    intro.className = 'wpm-el-intro';
    const p1 = document.createElement('p');
    p1.textContent = EL_INTRO;
    const p2 = document.createElement('p');
    p2.textContent = EL_TIP;
    intro.append(p1, p2);
    const list = document.createElement('div');
    list.className = 'wpm-el-list';
    pages.forEach((pg) => {
      const slug = pg.slug || '';
      const row = document.createElement('div');
      row.className = 'wpm-el-item';
      const meta = document.createElement('div');
      meta.className = 'wpm-el-meta';
      const titleEl = document.createElement('strong');
      titleEl.textContent = pg.title || slug;
      const slugEl = document.createElement('span');
      slugEl.className = 'wpm-el-slug';
      slugEl.textContent = '/' + slug.replace(/^\/+/, '') + '/';
      meta.append(titleEl, slugEl);
      const acts = document.createElement('div');
      acts.className = 'wpm-el-actions';
      const copyBtn = document.createElement('button');
      copyBtn.type = 'button';
      copyBtn.className = 'fi-btn fi-btn-primary';
      copyBtn.textContent = 'کپی پرامپت آماده برای هوش مصنوعی';
      copyBtn.addEventListener('click', async () => {
        const orig = copyBtn.textContent;
        copyBtn.disabled = true;
        try {
          const r = await fetch(`${apiUrl}?action=elementor_prompt&slug=${encodeURIComponent(slug)}`);
          const d = await r.json();
          if (!r.ok || !d.ok) throw new Error(d.message || 'خطا در تولید پرامپت');
          await copyTextSafe(d.prompt || '');
          copyBtn.textContent = 'پرامپت کپی شد!';
          setTimeout(() => { copyBtn.textContent = orig; copyBtn.disabled = false; }, 2200);
        } catch (e) {
          showAlert(e.message || 'کپی پرامپت ناموفق بود.');
          copyBtn.textContent = orig;
          copyBtn.disabled = false;
        }
      });
      const dlLink = document.createElement('a');
      dlLink.className = 'fi-btn';
      dlLink.href = `${apiUrl}?action=elementor_prompt&download=1&slug=${encodeURIComponent(slug)}`;
      dlLink.textContent = 'دانلود فایل پرامپت (.txt)';
      const editLink = document.createElement('a');
      editLink.className = 'fi-btn';
      editLink.href = pg.edit_url || ('/admin/site.php?tab=pages&slug=' + encodeURIComponent(slug));
      editLink.textContent = 'ویرایش / جایگزینی در فستیلی';
      acts.append(copyBtn, dlLink, editLink);
      row.append(meta, acts);
      list.appendChild(row);
    });
    container.append(h, intro, list);
    return true;
  }
  async function loadSavedElementorPages() {
    try {
      const r = await fetch(`${apiUrl}?action=elementor_pages`);
      const d = await r.json();
      if (d && d.ok && Array.isArray(d.pages) && d.pages.length) {
        renderElementorList(savedElBody, d.pages);
        savedElCard.hidden = false;
      }
    } catch (_) {}
  }
  async function renderFinalReport() {
    const res = await fetch(`${apiUrl}?action=report&job_id=${encodeURIComponent(state.jobId)}`);
    const data = await res.json().catch(() => null);
    if (!data || !data.ok) return;
    const rep = data.report;
    const labels = rep.entity_labels || {};
    finalReport.textContent = '';
    const h3 = document.createElement('h3');
    h3.textContent = 'خلاصه گزارش نهایی مهاجرت';
    const wrap = document.createElement('div');
    wrap.className = 'wpm-table-wrap';
    const tbl = document.createElement('table');
    tbl.className = 'wpm-table';
    const thead = document.createElement('thead');
    const htr = document.createElement('tr');
    ['بخش', 'ایجادشده', 'به‌روزشده', 'ردشده', 'خطادار'].forEach((t) => {
      const th = document.createElement('th'); th.textContent = t; htr.appendChild(th);
    });
    thead.appendChild(htr);
    const tbody = document.createElement('tbody');
    const entries = Object.entries(rep.stats || {});
    if (!entries.length) {
      const tr = document.createElement('tr');
      const td = document.createElement('td'); td.colSpan = 5; td.textContent = 'موردی پردازش نشد.';
      tr.appendChild(td); tbody.appendChild(tr);
    } else {
      entries.forEach(([ent, st]) => {
        const tr = document.createElement('tr');
        [labels[ent] || ent, fmtNum(st.created), fmtNum(st.updated), fmtNum(st.skipped), fmtNum(st.failed)].forEach((v) => {
          const td = document.createElement('td'); td.textContent = v; tr.appendChild(td);
        });
        tbody.appendChild(tr);
      });
    }
    tbl.append(thead, tbody);
    wrap.appendChild(tbl);
    const metaP = document.createElement('p');
    metaP.className = 'wpm-muted';
    metaP.textContent = `برگه‌های المنتور در وضعیت پیش‌نویس: ${fmtNum((rep.elementor_drafts || []).length)} | مشتریان نیازمند بازیابی رمز: ${fmtNum(rep.password_reset_customers)}`;
    finalReport.append(h3, wrap, metaP);
    finalReport.hidden = false;
    downloadReportBtn.href = `${apiUrl}?action=report&download=1&job_id=${encodeURIComponent(state.jobId)}`;
    downloadReportBtn.hidden = false;
    retryBtn.hidden = !(rep.failed_count > 0);
    if (Array.isArray(rep.elementor_drafts) && rep.elementor_drafts.length) {
      renderElementorList(finalElSection, rep.elementor_drafts);
      finalElSection.hidden = false;
    } else { finalElSection.hidden = true; }
    const v2Box = document.getElementById('wpmStep4V2Cards');
    if (window.FastilieWpmV2 && v2Box) {
      window.FastilieWpmV2.renderStep4Cards(v2Box, rep, { apiUrl, postJson, showAlert });
    }
    loadSavedElementorPages();
    if (window.FastilieWpmV2) { window.FastilieWpmV2.initDeltaSync({ apiUrl, postJson, showAlert, onDeltaReady }); }
  }
  function setRunBadge(text, kind) {
    if (!runStateBadge) return;
    runStateBadge.textContent = text;
    runStateBadge.className = 'wpm-status-badge ' + (kind === 'warn' ? 'warn' : 'ok');
  }
  function clearBatchTimer() {
    if (state.batchTimer !== null) {
      clearTimeout(state.batchTimer);
      state.batchTimer = null;
    }
  }
  async function runNextBatch() {
    clearBatchTimer();
    if (state.paused || state.running) return;
    state.running = true;
    setRunBadge('در حال انتقال', 'ok');
    let shouldSchedule = false;
    try {
      const data = await postJson({ action: 'run_batch', job_id: state.jobId });
      const prog = data.progress || { processed: 0, total: 0 };
      const pct = prog.total > 0 ? Math.min(100, Math.round((prog.processed / prog.total) * 100)) : 100;
      progressFill.style.width = pct + '%';
      progressPct.textContent = fmtNum(pct) + '٪';
      progressCount.textContent = `${fmtNum(prog.processed)} از ${fmtNum(prog.total)} مورد`;
      (data.logs || []).forEach(appendLog);
      if (data.done) {
        pauseBtn.hidden = true;
        runStatusText.textContent = 'عملیات مهاجرت با موفقیت به پایان رسید.';
        setRunBadge('تکمیل‌شده', 'ok');
        await renderFinalReport();
        return;
      }
      if (state.paused) {
        runStatusText.textContent = 'عملیات به‌صورت موقت متوقف شد. برای ادامه روی «ادامه انتقال» کلیک کنید.';
        setRunBadge('متوقف‌شده', 'warn');
        return;
      }
      runStatusText.textContent = `در حال انتقال: ${data.current_label || ''}`;
      shouldSchedule = true;
    } catch (err) {
      showAlert(err.message);
      appendLog('خطا: ' + err.message);
      setRunBadge('متوقف با خطا', 'warn');
    } finally {
      state.running = false;
    }
    if (shouldSchedule && !state.paused) {
      state.batchTimer = setTimeout(runNextBatch, 120);
    }
  }
  startImportBtn.addEventListener('click', () => {
    clearBatchTimer();
    gotoStep(4);
    logBox.innerHTML = '';
    finalReport.hidden = true;
    downloadReportBtn.hidden = true;
    retryBtn.hidden = true;
    pauseBtn.hidden = false;
    pauseBtn.textContent = 'توقف موقت';
    state.paused = false;
    state.running = false;
    setRunBadge('در حال انتقال', 'ok');
    appendLog('شروع عملیات مهاجرت دسته‌ای...');
    runNextBatch();
  });
  pauseBtn.addEventListener('click', () => {
    state.paused = !state.paused;
    pauseBtn.textContent = state.paused ? 'ادامه انتقال' : 'توقف موقت';
    if (state.paused) {
      clearBatchTimer();
      runStatusText.textContent = 'عملیات به‌صورت موقت متوقف شد. برای ادامه روی «ادامه انتقال» کلیک کنید.';
      setRunBadge('متوقف‌شده', 'warn');
      appendLog('عملیات توسط مدیر به‌صورت موقت متوقف شد.');
    } else {
      runStatusText.textContent = 'در حال ادامه انتقال...';
      setRunBadge('در حال انتقال', 'ok');
      appendLog('ادامه عملیات مهاجرت...');
      if (!state.running) runNextBatch();
    }
  });
  retryBtn.addEventListener('click', async () => {
    retryBtn.disabled = true;
    appendLog('در حال تلاش مجدد برای موارد خطادار...');
    try {
      const data = await postJson({ action: 'run_batch', job_id: state.jobId, retry_failed: true });
      (data.logs || []).forEach(appendLog);
      await renderFinalReport();
    } catch (err) {
      showAlert(err.message);
    } finally { retryBtn.disabled = false; }
  });
  function onDeltaReady(resp) {
    state.jobId = resp.job_id; state.manifest = resp.manifest || null;
    gotoStep(4); logBox.innerHTML = ''; finalReport.hidden = true;
    const v2Box = document.getElementById('wpmStep4V2Cards'); if (v2Box) v2Box.hidden = true;
    pauseBtn.hidden = false; state.paused = false;
    appendLog('شروع همگام‌سازی نهایی تغییرات جدید (Delta Sync)...'); runNextBatch();
  }
  loadSavedElementorPages();
  if (window.FastilieWpmV2) { window.FastilieWpmV2.initDeltaSync({ apiUrl, postJson, showAlert, onDeltaReady }); }

  // Saved connection clear + Persistent Migration History & Logs
  const clearConnBtn = document.getElementById('wpmClearConnBtn');
  if (clearConnBtn) {
    clearConnBtn.addEventListener('click', async () => {
      try {
        await postJson({ action: 'clear_connection' });
        if (restUrlInput) restUrlInput.value = '';
        if (restTokenInput) restTokenInput.value = '';
        clearConnBtn.hidden = true;
        showAlert('اطلاعات اتصال ذخیره‌شده پاک شد.', 'success');
      } catch (err) {
        showAlert(err.message);
      }
    });
  }

  const histCard = document.getElementById('wpmHistoryCard');
  const histBody = document.getElementById('wpmHistoryBody');
  const histDetail = document.getElementById('wpmHistoryDetail');
  const histDetailTitle = document.getElementById('wpmHistoryDetailTitle');
  const histErrors = document.getElementById('wpmHistoryErrors');
  const histLogs = document.getElementById('wpmHistoryLogs');
  const histClose = document.getElementById('wpmHistoryDetailClose');
  const histRefresh = document.getElementById('wpmRefreshHistoryBtn');
  const STATUS_FA = { completed: 'تکمیل‌شده', running: 'در حال اجرا', dry_run_ok: 'پیش‌نمایش', error: 'خطا', init: 'شروع‌شده' };

  async function openHistoryDetail(jobId) {
    if (!histDetail || !jobId) return;
    try {
      const res = await fetch(`${apiUrl}?action=get_job&job_id=${encodeURIComponent(jobId)}`);
      const data = await res.json();
      if (!data.ok || !data.job) throw new Error(data.message || 'خطا در خواندن گزارش');
      const j = data.job;
      histDetailTitle.textContent = `گزارش مهاجرت ${j.site_url || j.source_type} (${STATUS_FA[j.status] || j.status})`;
      histErrors.innerHTML = '';
      if (j.failed && j.failed.length) {
        const ul = document.createElement('ul');
        ul.style.cssText = 'margin:0;padding-right:18px;color:#b91c1c;font-size:13px;line-height:1.8';
        j.failed.slice(0, 40).forEach((f) => {
          const li = document.createElement('li');
          li.textContent = `[${f.entity}${f.id ? ' #' + f.id : ''}] ${f.error}`;
          ul.appendChild(li);
        });
        histErrors.appendChild(ul);
      } else {
        const okP = document.createElement('p');
        okP.className = 'wpm-muted';
        okP.style.margin = '0';
        okP.textContent = 'هیچ خطای ثبت‌شده‌ای در این مهاجرت وجود ندارد.';
        histErrors.appendChild(okP);
      }
      const statLines = Object.entries(j.stats || {}).map(([k, v]) =>
        `• ${k}: ایجاد ${fmtNum(v.created || 0)} | بروز ${fmtNum(v.updated || 0)} | رد ${fmtNum(v.skipped || 0)} | خطا ${fmtNum(v.failed || 0)}`
      );
      const logLines = (j.logs || []).length ? j.logs : ['(لاگی ثبت نشده است)'];
      histLogs.textContent = (statLines.length ? '--- آمار بخش‌ها ---\n' + statLines.join('\n') + '\n\n--- لاگ اجرا ---\n' : '') + logLines.join('\n');
      histDetail.hidden = false;
    } catch (err) {
      showAlert(err.message);
    }
  }

  async function loadHistory() {
    if (!histCard || !histBody) return;
    try {
      const res = await fetch(`${apiUrl}?action=list_jobs`);
      const data = await res.json();
      if (!data.ok || !Array.isArray(data.jobs) || !data.jobs.length) {
        histCard.hidden = true;
        return;
      }
      histBody.innerHTML = '';
      data.jobs.forEach((j) => {
        const tr = document.createElement('tr');
        const tdDate = document.createElement('td');
        tdDate.textContent = (j.updated_at || j.created_at || '').replace('T', ' ').slice(0, 16);
        tdDate.dir = 'ltr';
        const tdSrc = document.createElement('td');
        tdSrc.textContent = j.site_url || (j.source_type === 'zip' ? 'فایل ZIP' : 'REST');
        const tdSt = document.createElement('td');
        tdSt.textContent = STATUS_FA[j.status] || j.status;
        const tdStat = document.createElement('td');
        const t = j.totals || {};
        tdStat.textContent = `${fmtNum(t.created || 0)} / ${fmtNum(t.updated || 0)} / ${fmtNum(t.skipped || 0)} / ${fmtNum(t.failed || 0)}`;
        const tdAct = document.createElement('td');
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'fi-btn fi-btn--secondary fi-btn--sm';
        btn.textContent = 'مشاهده لاگ';
        btn.addEventListener('click', () => openHistoryDetail(j.job_id));
        const dl = document.createElement('a');
        dl.className = 'fi-btn fi-btn--ghost fi-btn--sm';
        dl.href = `${apiUrl}?action=report&download=1&job_id=${encodeURIComponent(j.job_id)}`;
        dl.textContent = 'دانلود JSON';
        tdAct.append(btn, ' ', dl);
        tr.append(tdDate, tdSrc, tdSt, tdStat, tdAct);
        histBody.appendChild(tr);
      });
      histCard.hidden = false;
    } catch (_) {}
  }

  if (histClose && histDetail) histClose.addEventListener('click', () => { histDetail.hidden = true; });
  if (histRefresh) histRefresh.addEventListener('click', loadHistory);
  loadHistory();

})();
