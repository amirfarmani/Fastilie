(() => {
  'use strict';
  const app = document.getElementById('wpmApp');
  if (!app) return;
  const csrf = app.dataset.csrf || '';
  const apiUrl = app.dataset.api || '/modules/wp-migrator/api.php';

  const ENTITY_GROUPS = [
    // Content, Pages & SEO
    { key: 'blog', cat: 'content', label: 'نوشته‌های وبلاگ و دیدگاه‌ها', entities: ['categories', 'tags', 'posts', 'comments'] },
    { key: 'pages', cat: 'content', label: 'برگه‌ها (شامل المنتور)', entities: ['pages'] },
    { key: 'forms', cat: 'content', label: 'انتقال فرم‌های تماس (Contact Form 7 / WPForms)', entities: ['forms'] },
    { key: 'site_identity', cat: 'content', label: 'انتقال هویت سایت (نام، لوگو، فاوآیکون) و منوها', entities: ['site_identity', 'menus'] },
    { key: 'redirects', cat: 'content', label: 'سئو و ریدایرکت‌های ۳۰۱', entities: ['redirects'] },
    // Media
    {
      key: 'media',
      cat: 'media',
      label: 'رسانه‌ها و تصاویر',
      sub: 'برای جلوگیری از انتقال تصاویر اضافی کتابخانه رسانه، فیلترهای زیر را تنظیم کنید.',
      entities: ['media'],
    },
    // Shop & Customers (2-col grid order matching Stitch Step 2)
    { key: 'products', cat: 'shop', label: 'محصولات و متغیرها', entities: ['products'] },
    { key: 'tax', cat: 'shop', label: 'دسته‌بندی‌ها و برندها', entities: ['product_categories', 'product_tags', 'product_brands'] },
    { key: 'orders', cat: 'shop', label: 'سفارش‌ها', entities: ['orders'] },
    { key: 'customers', cat: 'shop', label: 'مشتریان', entities: ['customers'] },
    { key: 'coupons', cat: 'shop', label: 'کدهای تخفیف', entities: ['coupons'] },
    { key: 'reviews', cat: 'shop', label: 'دیدگاه‌های محصول', entities: ['reviews'] },
    { key: 'shipping', cat: 'shop', label: 'انتقال روش‌های ارسال فروشگاه', entities: ['shipping'] },
  ];

  const PRESET_LABELS = {
    all: 'انتقال کامل سایت',
    shop: 'فقط فروشگاه و محصولات',
    blog: 'فقط وبلاگ و برگه‌ها',
    custom: 'انتخاب دستی',
  };

  const state = {
    step: 1,
    jobId: '',
    manifest: null,
    paused: false,
    running: false,
    batchTimer: null,
    activePreset: 'all',
    runStartedAt: 0,
    pausedAt: 0,
    totalPausedMs: 0,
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
  const pasteTokenBtn = document.getElementById('wpmPasteTokenBtn');
  const testRestBtn = document.getElementById('wpmTestRestBtn');
  const manifestCard = document.getElementById('wpmManifestCard');
  const manifestKpis = document.getElementById('wpmManifestKpis');
  const toStep2Btn = document.getElementById('wpmToStep2Btn');
  const entityChecks = document.getElementById('wpmEntityChecks');
  const catBodyContent = document.getElementById('wpmCatBodyContent');
  const catBodyMedia = document.getElementById('wpmCatBodyMedia');
  const catBodyShop = document.getElementById('wpmCatBodyShop');
  const catCountContent = document.getElementById('wpmCatCountContent');
  const catCountMedia = document.getElementById('wpmCatCountMedia');
  const catCountShop = document.getElementById('wpmCatCountShop');
  const runDryBtn = document.getElementById('wpmRunDryBtn');
  const dryHighlights = document.getElementById('wpmDryHighlights');
  const dryTableBody = document.getElementById('wpmDryTableBody');
  const startImportBtn = document.getElementById('wpmStartImportBtn');
  const runStatusText = document.getElementById('wpmRunStatusText');
  const progressWrap = document.getElementById('wpmProgressWrap');
  const progressFill = document.getElementById('wpmProgressFill');
  const progressPct = document.getElementById('wpmProgressPct');
  const progressCount = document.getElementById('wpmProgressCount');
  const progressEta = document.getElementById('wpmProgressEta');
  const autoBackupCb = document.getElementById('wpmAutoBackup');
  const pauseBtn = document.getElementById('wpmPauseBtn');
  const retryBtn = document.getElementById('wpmRetryBtn');
  const jumpAttentionBtn = document.getElementById('wpmJumpAttentionBtn');
  const downloadReportBtn = document.getElementById('wpmDownloadReportBtn');
  const logBox = document.getElementById('wpmLogBox');
  const logDetails = document.getElementById('wpmLogDetails');
  const finalReport = document.getElementById('wpmFinalReport');
  const finalElSection = document.getElementById('wpmFinalElSection');
  const savedElCard = document.getElementById('wpmSavedElCard');
  const savedElBody = document.getElementById('wpmSavedElBody');
  const presetsWrap = document.getElementById('wpmPresets');
  const depWarn = document.getElementById('wpmDepWarn');
  const sumDepWarn = document.getElementById('wpmSumDepWarn');
  const enableMediaBtn = document.getElementById('wpmEnableMediaBtn');
  const productFilters = document.getElementById('wpmProductFilters');
  const pubProductsOnly = document.getElementById('wpmPubProductsOnly');
  const mediaFilters = document.getElementById('wpmMediaFilters');
  const mediaUsedOnly = document.getElementById('wpmMediaUsedOnly');
  const includeSvgCb = document.getElementById('wpmIncludeSvg');
  const catFilterWrap = document.getElementById('wpmCatFilterWrap');
  const catChecks = document.getElementById('wpmCatChecks');
  const runStateBadge = document.getElementById('wpmRunStateBadge');
  const runStateText = document.getElementById('wpmRunStateText');
  const sumGroupsEl = document.getElementById('wpmSumGroups');
  const sumItemsEl = document.getElementById('wpmSumItems');
  const sumPresetEl = document.getElementById('wpmSumPreset');
  const sumTagsEl = document.getElementById('wpmSumTags');
  const dryKpis = document.getElementById('wpmDryKpis');
  const dryFilterBar = document.getElementById('wpmDryFilterBar');

  const EL_INTRO = 'برای حفظ ظاهر مدرن سایت قبلی بدون کدهای سنگین المنتور، پرامپت آماده هر برگه را کپی کرده و به هوش مصنوعی دلخواهتان (Gemini، ChatGPT یا Claude) بدهید. فایل HTML تمیز و راست‌چین خروجی را مستقیماً در ویرایشگر برگه‌های فستی‌لای جایگزین کنید.';
  const EL_TIP = 'نکته برای دقت بالای ۹۵٪: هنگام ارسال این پرامپت به هوش مصنوعی، اسکرین‌شات صفحه قبلی را هم ضمیمه کنید (برای صفحات بلند مثل صفحه اصلی، اسکرین‌شات را در ۲ تا ۳ تکه بالا، وسط و پایین بفرستید تا جزئیات تار نشود).';

  function getEntityCheckboxes(onlyChecked = false) {
    if (!entityChecks) return [];
    const sel = onlyChecked
      ? 'input[type="checkbox"][data-entity-group]:checked'
      : 'input[type="checkbox"][data-entity-group]';
    return Array.from(entityChecks.querySelectorAll(sel));
  }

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
    app.querySelectorAll('.wpm-step-line').forEach((ln) => {
      ln.classList.toggle('done', Number(ln.dataset.stepLine) < num);
    });
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function fmtNum(n) {
    return Number(n || 0).toLocaleString('fa-IR');
  }

  function formatEtaFa(sec) {
    if (!Number.isFinite(sec) || sec <= 0) return '';
    if (sec < 10) return 'کمتر از ۱۰ ثانیه باقی‌مانده';
    if (sec < 60) return `حدود ${fmtNum(Math.round(sec))} ثانیه باقی‌مانده`;
    const mins = Math.floor(sec / 60);
    const remSec = Math.round(sec % 60);
    if (mins < 60) {
      return (mins < 5 && remSec >= 5)
        ? `حدود ${fmtNum(mins)} دقیقه و ${fmtNum(remSec)} ثانیه باقی‌مانده`
        : `حدود ${fmtNum(mins)} دقیقه باقی‌مانده`;
    }
    const hrs = Math.floor(mins / 60);
    const remMin = mins % 60;
    return remMin > 0
      ? `حدود ${fmtNum(hrs)} ساعت و ${fmtNum(remMin)} دقیقه باقی‌مانده`
      : `حدود ${fmtNum(hrs)} ساعت باقی‌مانده`;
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
    if (!res.ok || !data.ok) {
      throw new Error(data.message || data.error || 'خطای غیرمنتظره در ارتباط با سرور.');
    }
    return data;
  }

  function buildEntityRow(grp, cnt) {
    const label = document.createElement('label');
    label.className = 'wpm-row-item';

    const left = document.createElement('span');
    left.className = 'wpm-row-left';

    const cb = document.createElement('input');
    cb.type = 'checkbox';
    cb.value = grp.key;
    cb.dataset.entityGroup = grp.key;
    cb.checked = cnt > 0 && grp.key !== 'redirects';

    const txtWrap = document.createElement('span');
    txtWrap.className = 'wpm-row-text';
    const strong = document.createElement('strong');
    strong.textContent = grp.label;
    txtWrap.appendChild(strong);
    if (grp.sub) {
      const small = document.createElement('small');
      small.textContent = grp.sub;
      txtWrap.appendChild(small);
    }

    left.append(cb, txtWrap);

    const badge = document.createElement('span');
    badge.className = 'wpm-pill';
    badge.textContent = fmtNum(cnt) + ' مورد';

    cb.addEventListener('change', () => {
      state.activePreset = 'custom';
      if (presetsWrap) {
        presetsWrap.querySelectorAll('[data-preset]').forEach((b) => {
          b.classList.toggle('active', b.dataset.preset === 'custom');
        });
      }
      syncStep2Helpers();
    });

    label.append(left, badge);
    return label;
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

    const containers = {
      content: catBodyContent,
      media: catBodyMedia,
      shop: catBodyShop,
    };
    Object.values(containers).forEach((el) => { if (el) el.innerHTML = ''; });

    const catSums = { content: 0, media: 0, shop: 0 };
    ENTITY_GROUPS.forEach((grp) => {
      const cnt = grp.entities.reduce((sum, e) => sum + Number(counts[e] || 0), 0);
      catSums[grp.cat] = (catSums[grp.cat] || 0) + cnt;
      const target = containers[grp.cat];
      if (target) target.appendChild(buildEntityRow(grp, cnt));
    });

    if (catCountContent) {
      catCountContent.textContent = fmtNum(catSums.content) + ' مورد آماده';
      catCountContent.className = 'wpm-pill' + (catSums.content > 0 ? ' wpm-pill--success' : '');
    }
    if (catCountMedia) {
      catCountMedia.textContent = fmtNum(catSums.media) + ' مورد';
    }
    if (catCountShop) {
      catCountShop.textContent = fmtNum(catSums.shop) + ' مورد شناسایی‌شده در سایت مبدأ';
    }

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

    state.activePreset = 'all';
    if (presetsWrap) {
      presetsWrap.querySelectorAll('[data-preset]').forEach((b) => {
        b.classList.toggle('active', b.dataset.preset === 'all');
      });
    }
    syncStep2Helpers();
  }

  function syncStep2Helpers() {
    const getCb = (key) => entityChecks.querySelector(`input[type="checkbox"][data-entity-group="${key}"]`);
    const prodCb = getCb('products');
    const blogCb = getCb('blog');
    const pagesCb = getCb('pages');
    const mediaCb = getCb('media');
    const hasProd = !!(prodCb && prodCb.checked);
    const hasBlog = !!(blogCb && blogCb.checked);
    const hasPages = !!(pagesCb && pagesCb.checked);
    const hasMedia = !!(mediaCb && mediaCb.checked);
    const mediaCount = Number(((state.manifest || {}).counts || {}).media || 0);
    const showDep = (hasProd || hasBlog || hasPages) && !hasMedia && mediaCount > 0;

    if (depWarn) depWarn.hidden = !showDep;
    if (sumDepWarn) sumDepWarn.hidden = !showDep;
    if (productFilters) productFilters.hidden = !hasProd;
    if (mediaFilters) mediaFilters.hidden = !hasMedia;

    if (sumGroupsEl && sumItemsEl) {
      const counts = (state.manifest && state.manifest.counts) || {};
      let grpCnt = 0;
      let itemCnt = 0;
      if (sumTagsEl) sumTagsEl.textContent = '';
      getEntityCheckboxes(true).forEach((cb) => {
        const grp = ENTITY_GROUPS.find((g) => g.key === cb.value);
        if (!grp) return;
        grpCnt += 1;
        itemCnt += grp.entities.reduce((s, e) => s + Number(counts[e] || 0), 0);
        if (sumTagsEl) {
          const li = document.createElement('li');
          li.className = 'wpm-summary-tag';
          li.textContent = grp.label.split('(')[0].trim();
          sumTagsEl.appendChild(li);
        }
      });
      sumGroupsEl.textContent = `${fmtNum(grpCnt)} از ${fmtNum(ENTITY_GROUPS.length)} بخش`;
      sumItemsEl.textContent = fmtNum(itemCnt) + ' مورد';
      if (sumPresetEl) {
        sumPresetEl.textContent = PRESET_LABELS[state.activePreset] || PRESET_LABELS.custom;
      }
    }
  }

  function applyPreset(presetKey) {
    if (!presetsWrap) return;
    state.activePreset = presetKey;
    presetsWrap.querySelectorAll('[data-preset]').forEach((b) => {
      b.classList.toggle('active', b.dataset.preset === presetKey);
    });
    if (presetKey === 'custom') {
      syncStep2Helpers();
      return;
    }
    const counts = (state.manifest && state.manifest.counts) || {};
    const allowList = PRESET_MAP[presetKey];
    getEntityCheckboxes(false).forEach((cb) => {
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
      const mediaCb = entityChecks.querySelector('input[type="checkbox"][data-entity-group="media"]');
      if (mediaCb) {
        mediaCb.checked = true;
        syncStep2Helpers();
      }
    });
  }

  if (pasteTokenBtn && restTokenInput) {
    pasteTokenBtn.addEventListener('click', async () => {
      try {
        if (navigator.clipboard && navigator.clipboard.readText) {
          const txt = await navigator.clipboard.readText();
          if (txt && txt.trim()) {
            restTokenInput.value = txt.trim();
            restTokenInput.focus();
            return;
          }
        }
      } catch (_) {}
      restTokenInput.focus();
      showAlert('دسترسی خودکار به کلیپ‌بورد فعال نبود؛ کلید را با Ctrl+V در کادر جای‌گذاری کنید.', 'warn');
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
      if (!res.ok || !data.ok) {
        throw new Error(data.message || data.error || 'آپلود بسته ZIP ناموفق بود.');
      }
      state.jobId = data.job_id;
      zipStatus.textContent = 'بسته مهاجرت با موفقیت بررسی و تایید شد.';
      renderManifest(data.manifest);
    } catch (err) {
      zipStatus.hidden = true;
      showAlert(err.message);
    }
  }

  // Source method cards (Step 1)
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

  async function runRestConnectionTest(autoAdvance = false) {
    showAlert('');
    const siteUrl = restUrlInput.value.trim();
    const token = restTokenInput.value.trim();
    if (!siteUrl || !token) {
      showAlert('لطفاً نشانی سایت وردپرسی و کلید اتصال افزونه را وارد کنید.');
      return false;
    }
    testRestBtn.disabled = true;
    if (toStep2Btn) toStep2Btn.disabled = true;
    const orig = testRestBtn.textContent;
    testRestBtn.textContent = 'در حال برقراری اتصال...';
    try {
      const data = await postJson({
        action: 'test_connection',
        site_url: siteUrl,
        token: token,
      });
      state.jobId = data.job_id;
      renderManifest(data.manifest);
      if (autoAdvance) {
        gotoStep(2);
      } else {
        showAlert('اتصال به سایت وردپرس با موفقیت برقرار شد.', 'success');
      }
      return true;
    } catch (err) {
      showAlert(err.message);
      return false;
    } finally {
      testRestBtn.disabled = false;
      if (toStep2Btn) toStep2Btn.disabled = false;
      testRestBtn.textContent = orig;
    }
  }

  testRestBtn.addEventListener('click', () => runRestConnectionTest(false));

  toStep2Btn.addEventListener('click', async () => {
    if (state.jobId && state.manifest) {
      gotoStep(2);
      return;
    }
    const activeTab = app.querySelector('[data-source-tab].active');
    const tabKey = activeTab ? activeTab.dataset.sourceTab : 'rest';
    if (tabKey === 'rest') {
      await runRestConnectionTest(true);
    } else {
      showAlert('ابتدا فایل خروجی ZIP وردپرس را انتخاب و بارگذاری کنید.');
    }
  });

  // Step 2 -> Step 3 Dry Run
  runDryBtn.addEventListener('click', async () => {
    showAlert('');
    const selectedEntities = [];
    getEntityCheckboxes(true).forEach((cb) => {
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
      const rows = data.rows || [];
      let sumCreate = 0, sumUpdate = 0, sumSkip = 0;
      rows.forEach((r) => {
        sumCreate += Number(r.create || 0);
        sumUpdate += Number(r.update || 0);
        sumSkip += Number(r.skip || 0);
      });
      if (dryKpis) {
        dryKpis.innerHTML = '';
        [
          ['کل موارد انتخابی', fmtNum(data.total || 0), ''],
          ['ایجاد جدید', fmtNum(sumCreate), 'wpm-kpi--success'],
          ['به‌روزرسانی', fmtNum(sumUpdate), ''],
          ['ردشده (تکراری)', fmtNum(sumSkip), sumSkip > 0 ? 'wpm-kpi--warn' : ''],
        ].forEach(([k, v, cls]) => {
          const box = document.createElement('div');
          box.className = 'wpm-kpi' + (cls ? ' ' + cls : '');
          const sp = document.createElement('span'); sp.textContent = k;
          const st = document.createElement('strong'); st.textContent = v;
          box.append(sp, st);
          dryKpis.appendChild(box);
        });
      }
      const polEl = document.getElementById('wpmDryPolicyLabel');
      if (polEl) polEl.textContent = policy === 'update' ? 'جایگزینی با نسخه جدید' : 'رد کردن مشابه';
      const elLbl = document.getElementById('wpmDryElLabel');
      if (elLbl) elLbl.textContent = elMode === 'publish' ? 'انتشار مستقیم' : 'ذخیره به‌عنوان پیش‌نویس';
      dryTableBody.innerHTML = '';
      rows.forEach((r) => {
        const tr = document.createElement('tr');
        tr.dataset.dryMainRow = '1';
        const hasWarn = (r.warnings || []).length > 0;
        tr.dataset.hasWarn = hasWarn ? '1' : '0';
        const samples = Array.isArray(r.samples) ? r.samples : [];
        let sampleTr = null;

        const tdLabel = document.createElement('td');
        if (samples.length) {
          const wrap = document.createElement('div');
          wrap.className = 'wpm-cell-expand';
          const toggleBtn = document.createElement('button');
          toggleBtn.type = 'button';
          toggleBtn.className = 'wpm-expand-btn';
          toggleBtn.setAttribute('aria-expanded', 'false');
          toggleBtn.setAttribute('aria-label', 'نمایش نمونه‌های ' + (r.label || ''));
          toggleBtn.textContent = '‹';
          const lblSpan = document.createElement('span');
          lblSpan.textContent = r.label || '';
          wrap.append(toggleBtn, lblSpan);
          tdLabel.appendChild(wrap);

          sampleTr = document.createElement('tr');
          sampleTr.className = 'wpm-sample-row';
          sampleTr.hidden = true;
          const std = document.createElement('td');
          std.colSpan = 6;
          const sbox = document.createElement('div');
          sbox.className = 'wpm-sample-box';
          const shead = document.createElement('div');
          shead.className = 'wpm-sample-head';
          shead.textContent = `نمونه‌های شناسایی‌شده در «${r.label || ''}» (${fmtNum(samples.length)} مورد اول):`;
          const slist = document.createElement('ul');
          slist.className = 'wpm-sample-list';
          samples.forEach((sp) => {
            const li = document.createElement('li');
            li.className = 'wpm-sample-item';
            const st = document.createElement('strong');
            st.textContent = sp.title || '—';
            li.appendChild(st);
            if (sp.meta) {
              const sm = document.createElement('span');
              sm.textContent = sp.meta;
              li.appendChild(sm);
            }
            slist.appendChild(li);
          });
          sbox.append(shead, slist);
          std.appendChild(sbox);
          sampleTr.appendChild(std);

          toggleBtn.addEventListener('click', () => {
            const expanded = toggleBtn.getAttribute('aria-expanded') === 'true';
            toggleBtn.setAttribute('aria-expanded', expanded ? 'false' : 'true');
            sampleTr.hidden = expanded;
          });
        } else {
          tdLabel.textContent = r.label || '';
        }
        tr.appendChild(tdLabel);

        [fmtNum(r.total), fmtNum(r.create), fmtNum(r.update), fmtNum(r.skip), (r.warnings || []).join(' | ') || '—'].forEach((val) => {
          const td = document.createElement('td');
          td.textContent = val;
          tr.appendChild(td);
        });
        dryTableBody.appendChild(tr);
        if (sampleTr) dryTableBody.appendChild(sampleTr);
      });
      if (dryFilterBar) {
        dryFilterBar.querySelectorAll('[data-dry-filter]').forEach((b) => b.classList.toggle('active', b.dataset.dryFilter === 'all'));
      }
      gotoStep(3);
    } catch (err) {
      showAlert(err.message);
    } finally {
      runDryBtn.disabled = false;
    }
  });

  if (dryFilterBar) {
    dryFilterBar.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-dry-filter]');
      if (!btn) return;
      const mode = btn.dataset.dryFilter || 'all';
      dryFilterBar.querySelectorAll('[data-dry-filter]').forEach((b) => b.classList.toggle('active', b.dataset.dryFilter === mode));
      const oldEmpty = dryTableBody.querySelector('tr.wpm-empty-filter-row');
      if (oldEmpty) oldEmpty.remove();
      let shown = 0;
      dryTableBody.querySelectorAll('tr[data-dry-main-row="1"]').forEach((tr) => {
        const vis = mode === 'all' || tr.dataset.hasWarn === '1';
        tr.hidden = !vis;
        const next = tr.nextElementSibling;
        if (next && next.classList.contains('wpm-sample-row') && !vis) {
          next.hidden = true;
          const tbtn = tr.querySelector('.wpm-expand-btn');
          if (tbtn) tbtn.setAttribute('aria-expanded', 'false');
        }
        if (vis) shown += 1;
      });
      if (shown === 0) {
        const tr = document.createElement('tr');
        tr.className = 'wpm-empty-filter-row';
        const td = document.createElement('td');
        td.colSpan = 6;
        td.textContent = 'هیچ بخشی دارای هشدار نیست.';
        tr.appendChild(td);
        dryTableBody.appendChild(tr);
      }
    });
  }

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
      copyBtn.className = 'fi-btn fi-btn--primary wpm-pill-btn';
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
      dlLink.className = 'fi-btn fi-btn--secondary wpm-pill-btn wpm-btn-white';
      dlLink.href = `${apiUrl}?action=elementor_prompt&download=1&slug=${encodeURIComponent(slug)}`;
      dlLink.textContent = 'دانلود فایل پرامپت (.txt)';
      const editLink = document.createElement('a');
      editLink.className = 'fi-btn fi-btn--secondary wpm-pill-btn wpm-btn-white';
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
    } else {
      finalElSection.hidden = true;
    }

    const s4Kpis = document.getElementById('wpmStep4Kpis');
    const warnPill = document.getElementById('wpmRunWarnPill');
    const rec = rep.reconciliation || {};
    const audit = rep.url_audit || {};
    const totalSrc = Number(rec.total_source || 0);
    const totalLive = Number(rec.total_live_verified || 0);
    const mismatchCnt = Number(rec.mismatch_count || 0);
    const broken404 = Number(audit.broken_count || 0);

    if (s4Kpis) {
      s4Kpis.innerHTML = '';
      [
        ['کل موارد پردازش‌شده', `${fmtNum(totalLive)} از ${fmtNum(totalSrc)}`, ''],
        ['تطبیق کامل در مقصد', `${fmtNum(totalLive)} مورد`, 'wpm-kpi--success'],
        ['اختلاف تعداد / جامانده', mismatchCnt > 0 ? `${fmtNum(mismatchCnt)} بخش` : 'صفر', mismatchCnt > 0 ? 'wpm-kpi--warn' : 'wpm-kpi--success'],
        ['آدرس‌های ۴۰۴ شناسایی‌شده', broken404 > 0 ? `${fmtNum(broken404)} آدرس` : 'صفر', broken404 > 0 ? 'wpm-kpi--warn' : 'wpm-kpi--success'],
      ].forEach(([k, v, cls]) => {
        const box = document.createElement('div');
        box.className = 'wpm-kpi' + (cls ? ' ' + cls : '');
        const sp = document.createElement('span'); sp.textContent = k;
        const st = document.createElement('strong'); st.textContent = v;
        box.append(sp, st);
        s4Kpis.appendChild(box);
      });
      s4Kpis.hidden = false;
    }

    if (warnPill) {
      const wParts = [];
      if (broken404 > 0) wParts.push(`${fmtNum(broken404)} آدرس`);
      if (mismatchCnt > 0) wParts.push(`${fmtNum(mismatchCnt)} بخش`);
      if (wParts.length) {
        warnPill.textContent = 'نیازمند بررسی ' + wParts.join(' و ');
        warnPill.hidden = false;
      } else {
        warnPill.hidden = true;
      }
    }

    if (jumpAttentionBtn) {
      jumpAttentionBtn.hidden = !(broken404 > 0 || mismatchCnt > 0);
    }

    if (window.FastilieWpmV2) {
      await window.FastilieWpmV2.initDeltaSync({ apiUrl, postJson, showAlert, onDeltaReady });
    }
    const v2Box = document.getElementById('wpmStep4V2Cards');
    if (window.FastilieWpmV2 && v2Box) {
      window.FastilieWpmV2.renderStep4Cards(v2Box, rep, { apiUrl, postJson, showAlert });
    }
    loadSavedElementorPages();
  }

  if (jumpAttentionBtn) {
    jumpAttentionBtn.addEventListener('click', () => {
      const v2Box = document.getElementById('wpmStep4V2Cards');
      if (window.FastilieWpmV2 && typeof window.FastilieWpmV2.switchStep4Tab === 'function') {
        window.FastilieWpmV2.switchStep4Tab('urls');
      }
      if (v2Box) v2Box.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }

  function setRunBadge(text, kind) {
    if (!runStateBadge) return;
    if (runStateText) {
      runStateText.textContent = text;
    } else {
      runStateBadge.textContent = text;
    }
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
      if (progressEta) {
        const remaining = Math.max(0, Number(prog.total || 0) - Number(prog.processed || 0));
        if (!data.done && remaining > 0 && Number(prog.processed || 0) > 0 && state.runStartedAt > 0) {
          const elapsedSec = Math.max(0.5, (Date.now() - state.runStartedAt - state.totalPausedMs) / 1000);
          const rate = Number(prog.processed) / elapsedSec;
          const etaTxt = rate > 0 ? formatEtaFa(remaining / rate) : '';
          progressEta.textContent = etaTxt;
          progressEta.hidden = !etaTxt;
        } else {
          progressEta.hidden = true;
        }
      }
      (data.logs || []).forEach(appendLog);
      if (data.done) {
        pauseBtn.hidden = true;
        if (progressWrap) progressWrap.hidden = true;
        if (logDetails) {
          logDetails.open = false;
          logDetails.hidden = true;
        }
        const h4 = document.getElementById('wpmStep4Headline');
        if (h4) h4.textContent = 'گزارش نهایی انتقال و وضعیت سلامت سایت';
        runStatusText.textContent = 'داده‌های اصلی منتقل شدند؛ پیش از تغییر دامنه، موارد نیازمند توجه را در تب‌های زیر بررسی و برطرف کنید.';
        setRunBadge('انتقال با موفقیت انجام شد', 'ok');
        syncStep4Url(state.jobId);
        if (backToStartBtn) backToStartBtn.hidden = false;
        await renderFinalReport();
        loadHistory();
        return;
      }
      if (state.paused) {
        runStatusText.textContent = 'عملیات به‌صورت موقت متوقف شد. برای ادامه روی «ادامه انتقال» کلیک کنید.';
        setRunBadge('متوقف‌شده', 'warn');
        return;
      }
      const h4r = document.getElementById('wpmStep4Headline');
      if (h4r && data.current_label) h4r.textContent = `در حال انتقال داده‌ها: ${data.current_label}`;
      runStatusText.textContent = 'می‌توانید این صفحه را باز نگه دارید یا در صورت نیاز عملیات را متوقف کنید؛ پیشرفت به‌صورت خودکار ذخیره می‌شود.';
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

  function resetStep4ForRun(headlineText) {
    clearBatchTimer();
    gotoStep(4);
    logBox.innerHTML = '';
    finalReport.hidden = true;
    if (progressWrap) progressWrap.hidden = false;
    if (logDetails) {
      logDetails.hidden = false;
      logDetails.open = true;
    }
    const s4k = document.getElementById('wpmStep4Kpis'); if (s4k) s4k.hidden = true;
    const wp = document.getElementById('wpmRunWarnPill'); if (wp) wp.hidden = true;
    if (jumpAttentionBtn) jumpAttentionBtn.hidden = true;
    const h4s = document.getElementById('wpmStep4Headline'); if (h4s) h4s.textContent = headlineText;
    const v2BoxStart = document.getElementById('wpmStep4V2Cards');
    if (v2BoxStart) {
      if (finalElSection && v2BoxStart.contains(finalElSection) && v2BoxStart.parentNode) {
        v2BoxStart.parentNode.appendChild(finalElSection);
      }
      v2BoxStart.hidden = true;
    }
    if (finalElSection) finalElSection.hidden = true;
    downloadReportBtn.hidden = true;
    retryBtn.hidden = true;
    pauseBtn.hidden = false;
    pauseBtn.textContent = 'توقف موقت';
    state.paused = false;
    state.running = false;
    state.runStartedAt = Date.now();
    state.pausedAt = 0;
    state.totalPausedMs = 0;
    if (progressEta) {
      progressEta.textContent = '';
      progressEta.hidden = true;
    }
    setRunBadge('در حال انتقال', 'ok');
  }

  startImportBtn.addEventListener('click', async () => {
    const wantBackup = !!(autoBackupCb && autoBackupCb.checked);
    resetStep4ForRun(wantBackup ? 'در حال تهیه نسخه پشتیبان خودکار...' : 'در حال انتقال داده‌ها...');
    if (wantBackup) {
      pauseBtn.disabled = true;
      runStatusText.textContent = 'در حال تهیه نسخه پشتیبان خودکار قبل از شروع انتقال...';
      appendLog('در حال ایجاد نسخه پشتیبان خودکار قبل از انتقال...');
      try {
        const bRes = await postJson({ action: 'create_backup', job_id: state.jobId });
        appendLog(bRes.message || ('نسخه پشتیبان خودکار ذخیره شد: ' + (bRes.backup_id || '')));
        state.runStartedAt = Date.now();
      } catch (err) {
        pauseBtn.disabled = false;
        pauseBtn.hidden = true;
        setRunBadge('خطا در پشتیبان‌گیری', 'warn');
        runStatusText.textContent = 'ایجاد نسخه پشتیبان خودکار ناموفق بود؛ برای جلوگیری از ریسک، انتقال متوقف شد.';
        appendLog('خطای پشتیبان‌گیری خودکار: ' + err.message);
        showAlert(err.message || 'ایجاد نسخه پشتیبان خودکار ناموفق بود.');
        return;
      } finally {
        pauseBtn.disabled = false;
      }
    }
    const h4s = document.getElementById('wpmStep4Headline');
    if (h4s) h4s.textContent = 'در حال انتقال داده‌ها...';
    syncStep4Url(state.jobId);
    appendLog('شروع عملیات مهاجرت دسته‌ای...');
    runNextBatch();
  });

  pauseBtn.addEventListener('click', () => {
    state.paused = !state.paused;
    pauseBtn.textContent = state.paused ? 'ادامه انتقال' : 'توقف موقت';
    if (state.paused) {
      clearBatchTimer();
      state.pausedAt = Date.now();
      if (progressEta) progressEta.hidden = true;
      runStatusText.textContent = 'عملیات به‌صورت موقت متوقف شد. برای ادامه روی «ادامه انتقال» کلیک کنید.';
      setRunBadge('متوقف‌شده', 'warn');
      appendLog('عملیات توسط مدیر به‌صورت موقت متوقف شد.');
    } else {
      if (state.pausedAt > 0) {
        state.totalPausedMs += (Date.now() - state.pausedAt);
        state.pausedAt = 0;
      }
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
    } finally {
      retryBtn.disabled = false;
    }
  });

  function onDeltaReady(resp) {
    state.jobId = resp.job_id;
    state.manifest = resp.manifest || null;
    resetStep4ForRun('در حال همگام‌سازی تغییرات جدید...');
    progressFill.style.width = '0%';
    progressPct.textContent = '۰٪';
    progressCount.textContent = '۰ از ۰ مورد';
    appendLog('شروع همگام‌سازی نهایی تغییرات جدید...');
    runNextBatch();
  }

  loadSavedElementorPages();
  if (window.FastilieWpmV2) {
    window.FastilieWpmV2.initDeltaSync({ apiUrl, postJson, showAlert, onDeltaReady });
  }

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
  const resumeCard = document.getElementById('wpmResumeCard');
  const resumeMeta = document.getElementById('wpmResumeMeta');
  const resumeRunBtn = document.getElementById('wpmResumeRunBtn');
  const resumeReportBtn = document.getElementById('wpmResumeReportBtn');
  const backToStartBtn = document.getElementById('wpmBackToStartBtn');
  const STATUS_FA = { completed: 'تکمیل‌شده', running: 'ناتمام / در حال اجرا', dry_run_ok: 'پیش‌نمایش', error: 'متوقف با خطا', init: 'شروع‌شده' };

  function syncStep4Url(jobId) {
    try {
      const u = new URL(window.location.href);
      if (jobId) {
        u.searchParams.set('job_id', jobId);
        u.searchParams.set('step', '4');
      } else {
        u.searchParams.delete('job_id');
        u.searchParams.delete('step');
      }
      window.history.replaceState(null, '', u.pathname + (u.search ? u.search : ''));
    } catch (_) {}
  }

  async function openJobInStep4(jobId, opts = {}) {
    if (!jobId) return;
    clearBatchTimer();
    state.jobId = jobId;
    state.paused = false;
    state.running = false;
    syncStep4Url(jobId);
    gotoStep(4);
    pauseBtn.hidden = true;
    if (progressWrap) progressWrap.hidden = true;
    if (logDetails) {
      logDetails.open = false;
      logDetails.hidden = true;
    }
    if (backToStartBtn) backToStartBtn.hidden = false;
    const h4 = document.getElementById('wpmStep4Headline');
    if (h4) h4.textContent = opts.incomplete ? 'گزارش مهاجرت ناتمام و تنظیم لینک‌ها' : 'گزارش نهایی انتقال و وضعیت سلامت سایت';
    runStatusText.textContent = opts.incomplete
      ? 'این مهاجرت هنوز کامل نشده است؛ می‌توانید ساختار آدرس وبلاگ و ریدایرکت‌ها را بررسی کنید یا انتقال را ادامه دهید.'
      : 'گزارش ذخیره‌شده مهاجرت بازیابی شد؛ می‌توانید ساختار آدرس وبلاگ، لینک‌های ۴۰۴، همگام‌سازی و چک‌لیست را در تب‌های زیر مدیریت کنید.';
    setRunBadge(opts.incomplete ? 'مهاجرت ناتمام' : 'انتقال با موفقیت انجام شد', opts.incomplete ? 'warn' : 'ok');
    await renderFinalReport();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async function resumeJobInStep4(jobId) {
    if (!jobId) return;
    state.jobId = jobId;
    syncStep4Url(jobId);
    resetStep4ForRun('در حال ادامه انتقال ناتمام...');
    if (backToStartBtn) backToStartBtn.hidden = false;
    try {
      const res = await fetch(`${apiUrl}?action=status&job_id=${encodeURIComponent(jobId)}`);
      const st = await res.json().catch(() => null);
      if (st && st.ok && st.progress) {
        const prog = st.progress;
        const pct = prog.total > 0 ? Math.min(100, Math.round((prog.processed / prog.total) * 100)) : 0;
        progressFill.style.width = pct + '%';
        progressPct.textContent = fmtNum(pct) + '٪';
        progressCount.textContent = `${fmtNum(prog.processed || 0)} از ${fmtNum(prog.total || 0)} مورد`;
      }
    } catch (_) {}
    appendLog('ادامه انتقال ناتمام از آخرین نقطه ذخیره‌شده...');
    runNextBatch();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  if (backToStartBtn) {
    backToStartBtn.addEventListener('click', () => {
      clearBatchTimer();
      state.paused = true;
      state.running = false;
      syncStep4Url('');
      backToStartBtn.hidden = true;
      gotoStep(1);
      loadHistory();
      window.scrollTo({ top: 0, behavior: 'smooth' });
    });
  }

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
      const unfinishedJob = data.jobs.find((j) => j.status === 'running' || j.status === 'error');
      if (resumeCard) {
        if (unfinishedJob) {
          const dt = (unfinishedJob.updated_at || unfinishedJob.created_at || '').replace('T', ' ').slice(0, 16);
          const srcLbl = unfinishedJob.site_url || (unfinishedJob.source_type === 'zip' ? 'فایل فشرده' : 'اتصال مستقیم');
          const tot = unfinishedJob.totals || {};
          if (resumeMeta) {
            resumeMeta.textContent = `مبدا: ${srcLbl} · آخرین وضعیت: ${STATUS_FA[unfinishedJob.status] || unfinishedJob.status} (${dt}) · ایجاد: ${fmtNum(tot.created || 0)}، بروز: ${fmtNum(tot.updated || 0)}`;
          }
          if (resumeRunBtn) resumeRunBtn.onclick = () => resumeJobInStep4(unfinishedJob.job_id);
          if (resumeReportBtn) resumeReportBtn.onclick = () => openJobInStep4(unfinishedJob.job_id, { incomplete: true });
          resumeCard.hidden = false;
        } else {
          resumeCard.hidden = true;
        }
      }

      histBody.innerHTML = '';
      data.jobs.forEach((j) => {
        const tr = document.createElement('tr');
        const tdDate = document.createElement('td');
        tdDate.textContent = (j.updated_at || j.created_at || '').replace('T', ' ').slice(0, 16);
        tdDate.dir = 'ltr';
        const tdSrc = document.createElement('td');
        tdSrc.textContent = j.site_url || (j.source_type === 'zip' ? 'فایل فشرده' : 'اتصال مستقیم');
        const tdSt = document.createElement('td');
        tdSt.textContent = STATUS_FA[j.status] || j.status;
        const tdStat = document.createElement('td');
        const t = j.totals || {};
        tdStat.textContent = `${fmtNum(t.created || 0)} / ${fmtNum(t.updated || 0)} / ${fmtNum(t.skipped || 0)} / ${fmtNum(t.failed || 0)}`;
        const tdAct = document.createElement('td');
        const actWrap = document.createElement('div');
        actWrap.className = 'wpm-hist-actions';

        if (j.status === 'running' || j.status === 'error') {
          const resBtn = document.createElement('button');
          resBtn.type = 'button';
          resBtn.className = 'fi-btn fi-btn--primary fi-btn--sm wpm-pill-btn';
          resBtn.textContent = 'ادامه انتقال';
          resBtn.addEventListener('click', () => resumeJobInStep4(j.job_id));
          actWrap.appendChild(resBtn);

          const repBtn = document.createElement('button');
          repBtn.type = 'button';
          repBtn.className = 'fi-btn fi-btn--secondary fi-btn--sm wpm-pill-btn wpm-btn-white';
          repBtn.textContent = 'گزارش و لینک‌ها';
          repBtn.addEventListener('click', () => openJobInStep4(j.job_id, { incomplete: true }));
          actWrap.appendChild(repBtn);
        } else if (j.status === 'completed') {
          const openBtn = document.createElement('button');
          openBtn.type = 'button';
          openBtn.className = 'fi-btn fi-btn--primary fi-btn--sm wpm-pill-btn';
          openBtn.textContent = 'باز کردن مرحله ۴ (گزارش و لینک‌ها)';
          openBtn.addEventListener('click', () => openJobInStep4(j.job_id));
          actWrap.appendChild(openBtn);
        }

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'fi-btn fi-btn--secondary fi-btn--sm wpm-pill-btn wpm-btn-white';
        btn.textContent = 'مشاهده لاگ';
        btn.addEventListener('click', () => openHistoryDetail(j.job_id));
        const dl = document.createElement('a');
        dl.className = 'fi-btn fi-btn--ghost fi-btn--sm wpm-pill-btn';
        dl.href = `${apiUrl}?action=report&download=1&job_id=${encodeURIComponent(j.job_id)}`;
        dl.textContent = 'دانلود گزارش';
        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'fi-btn fi-btn--danger fi-btn--sm wpm-pill-btn';
        delBtn.textContent = 'حذف';
        delBtn.addEventListener('click', async () => {
          const ok = window.FastilieUX?.confirm
            ? await window.FastilieUX.confirm('این رکورد از تاریخچه مهاجرت حذف شود؟ (داده‌های منتقل‌شده سایت پاک نمی‌شوند.)', { confirmText: 'بله، حذف شود', danger: true })
            : confirm('این رکورد از تاریخچه مهاجرت حذف شود؟');
          if (!ok) return;
          try {
            await postJson({ action: 'delete_job', job_id: j.job_id });
            showAlert('رکورد مهاجرت از تاریخچه حذف شد.', 'success');
            loadHistory();
          } catch (err) {
            showAlert(err.message);
          }
        });
        actWrap.append(btn, dl, delBtn);
        tdAct.appendChild(actWrap);
        tr.append(tdDate, tdSrc, tdSt, tdStat, tdAct);
        histBody.appendChild(tr);
      });
      histCard.hidden = false;
    } catch (_) {}
  }

  if (histClose && histDetail) histClose.addEventListener('click', () => { histDetail.hidden = true; });
  if (histRefresh) histRefresh.addEventListener('click', loadHistory);
  loadHistory().then(() => {
    try {
      const sp = new URLSearchParams(window.location.search);
      const urlJobId = (sp.get('job_id') || '').trim();
      const urlStep = (sp.get('step') || '').trim();
      if (urlJobId && urlStep === '4') {
        openJobInStep4(urlJobId);
      }
    } catch (_) {}
  });
})();
