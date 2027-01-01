/* Fastilie Global Admin UI Widgets: Custom Select, Upload Progress Bar, Jalali Date/Time Picker */
(() => {
  'use strict';

  const J_MONTHS = ['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'];
  const J_WDS = ['ش','ی','د','س','چ','پ','ج'];

  const div = (a, b) => Math.trunc(a / b);
  const gregorianToJalali = (gy, gm, gd) => {
    const gdm = [0,31,59,90,120,151,181,212,243,273,304,334];
    let gy2 = gm > 2 ? gy + 1 : gy;
    let days = 355666 + (365 * gy) + div(gy2 + 3, 4) - div(gy2 + 99, 100) + div(gy2 + 399, 400) + gd + gdm[gm - 1];
    let jy = -1595 + (33 * div(days, 12053));
    days %= 12053;
    jy += 4 * div(days, 1461);
    days %= 1461;
    if (days > 365) { jy += div(days - 1, 365); days = (days - 1) % 365; }
    const jm = days < 186 ? 1 + div(days, 31) : 7 + div(days - 186, 30);
    const jd = 1 + (days < 186 ? (days % 31) : ((days - 186) % 30));
    return [jy, jm, jd];
  };
  const jalaliToGregorian = (jy, jm, jd) => {
    jy += 1595;
    let days = -355668 + (365 * jy) + (div(jy, 33) * 8) + div((jy % 33) + 3, 4) + jd + (jm < 7 ? (jm - 1) * 31 : ((jm - 7) * 30) + 186);
    let gy = 400 * div(days, 146097);
    days %= 146097;
    if (days > 36524) { gy += 100 * div(--days, 36524); days %= 36524; if (days >= 365) days++; }
    gy += 4 * div(days, 1461);
    days %= 1461;
    if (days > 365) { gy += div(days - 1, 365); days = (days - 1) % 365; }
    let gd = days + 1;
    const sal = [0, 31, ((gy % 4 === 0 && gy % 100 !== 0) || (gy % 400 === 0)) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    let gm = 0;
    for (gm = 1; gm <= 12 && gd > sal[gm]; gm++) gd -= sal[gm];
    return [gy, gm, gd];
  };
  const isJalaliLeap = (jy) => {
    const [g1] = jalaliToGregorian(jy, 12, 30);
    const [j1, jm1] = gregorianToJalali(g1, jalaliToGregorian(jy, 12, 30)[1], jalaliToGregorian(jy, 12, 30)[2]);
    return j1 === jy && jm1 === 12;
  };
  const jalaliMonthDays = (jy, jm) => (jm <= 6 ? 31 : (jm <= 11 ? 30 : (isJalaliLeap(jy) ? 30 : 29)));
  const pad2 = (n) => String(n).padStart(2, '0');
  const isoToJalaliStr = (iso) => {
    const m = String(iso || '').match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/);
    if (!m) return '';
    const [jy, jm, jd] = gregorianToJalali(+m[1], +m[2], +m[3]);
    return `${jy}/${pad2(jm)}/${pad2(jd)}${m[4] ? ' ' + m[4] + ':' + m[5] : ''}`;
  };

  /* 1. Global Custom Select / Dropdown */
  const closeAllMenus = (except = null) => {
    document.querySelectorAll('.fi-csel-wrap.open, .fi-jdp-wrap.open').forEach((w) => {
      if (w !== except) w.classList.remove('open');
    });
  };
  document.addEventListener('click', (e) => {
    if (!e.target.closest('.fi-csel-wrap') && !e.target.closest('.fi-jdp-wrap')) closeAllMenus();
  });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeAllMenus(); });

  const renderSelectOptions = (sel, wrap) => {
    const btnLbl = wrap.querySelector('.fi-csel-label');
    const menu = wrap.querySelector('.fi-csel-menu');
    const opts = Array.from(sel.options || []);
    const active = opts[sel.selectedIndex] || opts[0];
    if (btnLbl) btnLbl.textContent = active ? active.textContent.trim() : 'انتخاب کنید…';
    menu.innerHTML = '';

    let searchInp = null;
    if (opts.length >= 8) {
      searchInp = document.createElement('input');
      searchInp.type = 'search';
      searchInp.className = 'fi-csel-search';
      searchInp.placeholder = 'جستجو در لیست…';
      searchInp.addEventListener('click', (e) => e.stopPropagation());
      menu.appendChild(searchInp);
    }

    const listBox = document.createElement('div');
    const buildItems = (q = '') => {
      listBox.innerHTML = '';
      const needle = q.trim().toLowerCase();
      opts.forEach((opt, idx) => {
        const txt = (opt.textContent || '').trim();
        const sub = opt.dataset.sub || '';
        if (needle && !txt.toLowerCase().includes(needle) && !sub.toLowerCase().includes(needle)) return;
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'fi-csel-opt' + (idx === sel.selectedIndex ? ' selected' : '') + (opt.disabled ? ' disabled' : '');
        const sp = document.createElement('span');
        sp.textContent = txt;
        b.appendChild(sp);
        if (sub) {
          const sm = document.createElement('small');
          sm.textContent = sub;
          b.appendChild(sm);
        }
        b.addEventListener('click', (e) => {
          e.stopPropagation();
          if (opt.disabled) return;
          sel.selectedIndex = idx;
          sel.dispatchEvent(new Event('change', { bubbles: true }));
          wrap.classList.remove('open');
          renderSelectOptions(sel, wrap);
        });
        listBox.appendChild(b);
      });
    };
    buildItems();
    if (searchInp) searchInp.addEventListener('input', () => buildItems(searchInp.value));
    menu.appendChild(listBox);
  };

  const enhanceSelect = (sel) => {
    if (!sel || sel.dataset.fiCselInit === '1' || sel.hidden || sel.hasAttribute('data-fi-native') || sel.hasAttribute('data-fi-native-select') || sel.multiple) return;
    sel.dataset.fiCselInit = '1';
    const wrap = document.createElement('div');
    wrap.className = 'fi-csel-wrap';
    if (sel.style.width) wrap.style.width = sel.style.width;
    if (sel.style.minWidth) wrap.style.minWidth = sel.style.minWidth;

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'fi-csel-btn';
    btn.setAttribute('aria-haspopup', 'listbox');
    btn.innerHTML = '<span class="fi-csel-label"></span><svg class="fi-csel-caret" viewBox="0 0 20 20" fill="currentColor"><path d="M5.23 7.21a.75.75 0 011.06.02L10 11.17l3.71-3.94a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z"/></svg>';

    const menu = document.createElement('div');
    menu.className = 'fi-csel-menu';
    menu.setAttribute('role', 'listbox');

    sel.parentNode.insertBefore(wrap, sel);
    wrap.appendChild(sel);
    sel.classList.add('fi-csel-native');
    wrap.appendChild(btn);
    wrap.appendChild(menu);

    btn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      const willOpen = !wrap.classList.contains('open');
      closeAllMenus(wrap);
      if (willOpen) {
        renderSelectOptions(sel, wrap);
        wrap.classList.add('open');
        const srch = menu.querySelector('.fi-csel-search');
        if (srch) setTimeout(() => srch.focus(), 10);
      } else {
        wrap.classList.remove('open');
      }
    });

    sel.addEventListener('change', () => renderSelectOptions(sel, wrap));
    renderSelectOptions(sel, wrap);
  };

  const enhanceSelects = (root = document) => {
    root.querySelectorAll('select').forEach(enhanceSelect);
  };
  const syncSelects = (root = document) => {
    root.querySelectorAll('select[data-fi-csel-init="1"]').forEach((sel) => {
      const wrap = sel.closest('.fi-csel-wrap');
      if (wrap) renderSelectOptions(sel, wrap);
    });
  };

  /* 2. Global Upload With Live Progress Bar */
  const fmtBytes = (b) => {
    if (!b || b < 1024) return `${b || 0} B`;
    if (b < 1048576) return `${(b / 1024).toFixed(1)} KB`;
    return `${(b / 1048576).toFixed(2)} MB`;
  };

  const upload = (url, formData, opts = {}) => new Promise((resolve, reject) => {
    const csrf = opts.csrf || window.FASTILIE_CSRF || '';
    const box = document.createElement('div');
    box.className = 'fi-up-box';
    box.innerHTML = '<div class="fi-up-head"><span class="fi-up-title"></span><span style="display:inline-flex;align-items:center;gap:8px"><span class="fi-up-pct">0%</span><button type="button" class="fi-btn fi-btn--danger fi-btn--sm fi-up-cancel" style="padding:2px 8px;font-size:11px">لغو</button></span></div><div class="fi-up-track"><div class="fi-up-fill"></div></div><div class="fi-up-meta"><span class="fi-up-bytes">آماده‌سازی…</span><span class="fi-up-state">در حال ارسال</span></div>';
    box.querySelector('.fi-up-title').textContent = opts.label || 'در حال آپلود فایل…';
    const cancelBtn = box.querySelector('.fi-up-cancel');
    if (opts.cancellable === false && cancelBtn) cancelBtn.remove();
    const host = typeof opts.container === 'string' ? document.querySelector(opts.container) : opts.container;
    if (host) {
      host.innerHTML = '';
      host.appendChild(box);
    } else if (opts.anchor && opts.anchor.insertAdjacentElement) {
      opts.anchor.insertAdjacentElement('afterend', box);
    } else {
      const fb = document.activeElement?.closest?.('form, .fi-card, .panel') || document.querySelector('main') || document.body;
      fb.appendChild(box);
    }
    const pctEl = box.querySelector('.fi-up-pct');
    const fillEl = box.querySelector('.fi-up-fill');
    const bytesEl = box.querySelector('.fi-up-bytes');
    const stateEl = box.querySelector('.fi-up-state');

    const cleanup = (delay = 900) => setTimeout(() => box.remove(), delay);
    const xhr = new XMLHttpRequest();
    xhr.open('POST', url, true);
    xhr.setRequestHeader('Accept', 'application/json');
    if (csrf) xhr.setRequestHeader('X-CSRF-Token', csrf);

    xhr.upload.onprogress = (ev) => {
      if (!ev.lengthComputable) return;
      const pct = Math.min(99, Math.round((ev.loaded / ev.total) * 100));
      pctEl.textContent = `${pct}%`;
      fillEl.style.width = `${pct}%`;
      bytesEl.textContent = `${fmtBytes(ev.loaded)} / ${fmtBytes(ev.total)}`;
      if (pct >= 99) stateEl.textContent = 'در حال پردازش روی سرور…';
    };
    let aborted = false;
    if (cancelBtn) cancelBtn.addEventListener('click', () => { aborted = true; cancelBtn.disabled = true; xhr.abort(); });
    xhr.onabort = () => {
      stateEl.textContent = 'آپلود لغو شد';
      cleanup(700);
      const err = new Error('آپلود لغو شد.');
      err.aborted = true;
      reject(err);
    };
    xhr.onerror = () => {
      stateEl.textContent = 'خطا در اتصال به سرور';
      cleanup(1500);
      reject(new Error('خطا در ارتباط با سرور هنگام آپلود.'));
    };
    xhr.onload = () => {
      if (aborted) return;
      if (cancelBtn) cancelBtn.remove();
      pctEl.textContent = '100%';
      fillEl.style.width = '100%';
      let data = null;
      try { data = JSON.parse(xhr.responseText || '{}'); } catch (_) {
        cleanup(1500);
        return reject(new Error('پاسخ نامعتبر از سرور: ' + (xhr.responseText || '').slice(0, 140)));
      }
      if (xhr.status === 403 && data && data.error === 'reauth_required' && !opts._fiReauthRetried && window.FastilieReauth?.prompt) {
        stateEl.textContent = 'در انتظار تأیید هویت…';
        cleanup(300);
        return window.FastilieReauth.prompt(data.message || '').then((ok) => ok ? upload(url, formData, { ...opts, _fiReauthRetried: true }).then(resolve, reject) : reject(new Error(data.message || data.error)));
      }
      if (xhr.status < 200 || xhr.status >= 300 || !data.ok) {
        stateEl.textContent = 'ناموفق';
        cleanup(1500);
        return reject(new Error(data.message || data.error || `خطای سرور (${xhr.status})`));
      }
      stateEl.textContent = 'آپلود کامل شد ✓';
      if (!opts.keepOnSuccess) cleanup(700);
      resolve(data);
    };
    xhr.send(formData);
  });

  /* 3. Global Jalali Date/Time Picker */
  const enhanceJalaliPicker = (inp) => {
    if (!inp || inp.dataset.fiJdpInit === '1') return;
    inp.dataset.fiJdpInit = '1';
    const withTime = inp.dataset.fiJalaliPicker !== 'date';
    const wrap = document.createElement('div');
    wrap.className = 'fi-jdp-wrap';
    const disp = document.createElement('input');
    disp.type = 'text';
    disp.className = 'fi-jdp-display';
    disp.readOnly = true;
    disp.placeholder = inp.placeholder || (withTime ? 'انتخاب تاریخ و ساعت شمسی…' : 'انتخاب تاریخ شمسی…');
    const pop = document.createElement('div');
    pop.className = 'fi-jdp-pop';

    inp.type = 'hidden';
    inp.parentNode.insertBefore(wrap, inp);
    wrap.append(inp, disp, pop);

    const now = new Date();
    const [ty, tm, td] = gregorianToJalali(now.getFullYear(), now.getMonth() + 1, now.getDate());
    let viewY = ty, viewM = tm, selY = ty, selM = tm, selD = td, selH = pad2(now.getHours()), selMin = pad2(now.getMinutes());

    const syncFromIso = () => {
      const m = String(inp.value || '').match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/);
      if (m) {
        [selY, selM, selD] = gregorianToJalali(+m[1], +m[2], +m[3]);
        viewY = selY; viewM = selM;
        selH = m[4] || '00'; selMin = m[5] || '00';
        disp.value = isoToJalaliStr(inp.value);
      } else {
        disp.value = '';
      }
    };

    const commit = () => {
      const [gy, gm, gd] = jalaliToGregorian(selY, selM, selD);
      inp.value = `${gy}-${pad2(gm)}-${pad2(gd)}` + (withTime ? `T${pad2(selH)}:${pad2(selMin)}` : '');
      disp.value = `${selY}/${pad2(selM)}/${pad2(selD)}` + (withTime ? ` ${pad2(selH)}:${pad2(selMin)}` : '');
      inp.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const render = () => {
      const [gy1, gm1, gd1] = jalaliToGregorian(viewY, viewM, 1);
      const firstDow = (new Date(gy1, gm1 - 1, gd1).getDay() + 1) % 7; // Saturday = 0
      const daysCount = jalaliMonthDays(viewY, viewM);
      pop.innerHTML = '';

      const nav = document.createElement('div');
      nav.className = 'fi-jdp-nav';
      const prevBtn = document.createElement('button'); prevBtn.type = 'button'; prevBtn.textContent = '‹ ماه قبل';
      const nextBtn = document.createElement('button'); nextBtn.type = 'button'; nextBtn.textContent = 'ماه بعد ›';
      const title = document.createElement('span'); title.className = 'fi-jdp-title'; title.textContent = `${J_MONTHS[viewM - 1]} ${viewY}`;
      prevBtn.onclick = (e) => { e.stopPropagation(); viewM--; if (viewM < 1) { viewM = 12; viewY--; } render(); };
      nextBtn.onclick = (e) => { e.stopPropagation(); viewM++; if (viewM > 12) { viewM = 1; viewY++; } render(); };
      nav.append(prevBtn, title, nextBtn);
      pop.appendChild(nav);

      const grid = document.createElement('div');
      grid.className = 'fi-jdp-grid';
      J_WDS.forEach((w) => { const d = document.createElement('div'); d.className = 'fi-jdp-wd'; d.textContent = w; grid.appendChild(d); });
      for (let i = 0; i < firstDow; i++) grid.appendChild(document.createElement('div'));
      for (let d = 1; d <= daysCount; d++) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'fi-jdp-day' + (viewY === selY && viewM === selM && d === selD ? ' active' : '') + (viewY === ty && viewM === tm && d === td ? ' today' : '');
        b.textContent = String(d);
        b.onclick = (e) => { e.stopPropagation(); selY = viewY; selM = viewM; selD = d; commit(); render(); };
        grid.appendChild(b);
      }
      pop.appendChild(grid);

      if (withTime) {
        const trow = document.createElement('div');
        trow.className = 'fi-jdp-time';
        trow.innerHTML = '<span>ساعت و دقیقه:</span>';
        const hInp = document.createElement('input'); hInp.type = 'number'; hInp.min = 0; hInp.max = 23; hInp.value = Number(selH);
        const mInp = document.createElement('input'); mInp.type = 'number'; mInp.min = 0; mInp.max = 59; mInp.value = Number(selMin);
        const syncTime = () => { selH = pad2(Math.max(0, Math.min(23, +hInp.value || 0))); selMin = pad2(Math.max(0, Math.min(59, +mInp.value || 0))); if (inp.value) commit(); };
        hInp.oninput = syncTime; mInp.oninput = syncTime;
        const box = document.createElement('div'); box.style.cssText = 'display:flex;align-items:center;gap:4px;direction:ltr';
        box.append(hInp, document.createTextNode(':'), mInp);
        trow.appendChild(box);
        pop.appendChild(trow);
      }

      const foot = document.createElement('div');
      foot.className = 'fi-jdp-foot';
      const todayBtn = document.createElement('button'); todayBtn.type = 'button'; todayBtn.textContent = 'امروز';
      const clearBtn = document.createElement('button'); clearBtn.type = 'button'; clearBtn.textContent = 'پاک کردن';
      const doneBtn = document.createElement('button'); doneBtn.type = 'button'; doneBtn.className = 'primary'; doneBtn.textContent = 'تأیید';
      todayBtn.onclick = (e) => { e.stopPropagation(); viewY = selY = ty; viewM = selM = tm; selD = td; commit(); render(); };
      clearBtn.onclick = (e) => { e.stopPropagation(); inp.value = ''; disp.value = ''; wrap.classList.remove('open'); };
      doneBtn.onclick = (e) => { e.stopPropagation(); if (!inp.value) commit(); wrap.classList.remove('open'); };
      foot.append(todayBtn, clearBtn, doneBtn);
      pop.appendChild(foot);
    };

    disp.addEventListener('click', (e) => {
      e.stopPropagation();
      const willOpen = !wrap.classList.contains('open');
      closeAllMenus(wrap);
      if (willOpen) { syncFromIso(); render(); wrap.classList.add('open'); }
      else wrap.classList.remove('open');
    });
    inp.addEventListener('fi:sync', syncFromIso);
    syncFromIso();
  };

  const enhanceJalaliPickers = (root = document) => {
    root.querySelectorAll('input[data-fi-jalali-picker]').forEach(enhanceJalaliPicker);
  };


  /* 4. Global Drag & Drop File Dropzone (eliminates raw browser Choose File everywhere) */
  const enhanceFileInput = (inp) => {
    if (!inp || inp.dataset.fiDzInit === '1' || inp.hasAttribute('data-fi-raw-file')) return;
    if (inp.hidden || inp.style.display === 'none' || inp.dataset.noDropzone === '1' || inp.closest('.fi-dropzone, .fi-mod-dropzone, #mdDropzone, .md-dropzone')) return;
    inp.dataset.fiDzInit = '1';
    const dz = document.createElement('div');
    dz.className = 'fi-dropzone';
    dz.tabIndex = 0;
    dz.setAttribute('role', 'button');
    dz.innerHTML = '<div class="fi-dz-icon"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg></div><div class="fi-dz-text"><span class="fi-dz-title">فایل را اینجا بکشید یا کلیک کنید</span><span class="fi-dz-sub"></span></div><span class="fi-dz-btn">انتخاب فایل</span>';
    const fmtAccept = (a) => {
      const s = String(a || '').toLowerCase();
      if (!s) return 'انتخاب فایل از دستگاه';
      if (s.includes('image/')) return 'فرمت مجاز: تصاویر (JPG، PNG، WebP)';
      if (s.includes('.zip') || s.includes('zip')) return 'فرمت مجاز: فایل فشرده ZIP';
      if (s.includes('.woff') || s.includes('.ttf') || s.includes('font')) return 'فرمت مجاز: فونت (WOFF2 / TTF)';
      if (s.includes('.json') || s.includes('json')) return 'فرمت مجاز: فایل JSON';
      return 'انتخاب فایل از دستگاه';
    };
    dz.querySelector('.fi-dz-sub').textContent = fmtAccept(inp.accept);
    inp.parentNode.insertBefore(dz, inp);
    inp.classList.add('fi-dz-native');
    dz.appendChild(inp);

    const titleEl = dz.querySelector('.fi-dz-title');
    const subEl = dz.querySelector('.fi-dz-sub');
    const iconEl = dz.querySelector('.fi-dz-icon');
    const updatePreview = () => {
      const f = inp.files && inp.files[0];
      if (!f) return;
      titleEl.textContent = f.name;
      subEl.textContent = fmtBytes(f.size);
      if (f.type && f.type.startsWith('image/')) {
        const u = URL.createObjectURL(f);
        iconEl.textContent = ''; const img = document.createElement('img'); img.src = u; img.alt = ''; iconEl.appendChild(img);
      }
    };
    dz.addEventListener('click', (e) => { if (e.target !== inp) inp.click(); });
    dz.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); inp.click(); } });
    inp.addEventListener('change', updatePreview);
    ['dragenter', 'dragover'].forEach((ev) => dz.addEventListener(ev, (e) => { e.preventDefault(); dz.classList.add('dragover'); }));
    ['dragleave', 'drop'].forEach((ev) => dz.addEventListener(ev, (e) => { e.preventDefault(); dz.classList.remove('dragover'); }));
    dz.addEventListener('drop', (e) => {
      const files = e.dataTransfer?.files;
      if (!files || !files.length) return;
      try {
        const dt = new DataTransfer();
        Array.from(files).forEach((f) => dt.items.add(f));
        inp.files = dt.files;
      } catch (_) {}
      updatePreview();
      inp.dispatchEvent(new Event('change', { bubbles: true }));
    });
  };
  const enhanceFileInputs = (root = document) => {
    root.querySelectorAll('input[type="file"]:not([data-fi-raw-file])').forEach(enhanceFileInput);
  };


  /* 5. Dark / Light Theme Switcher (persisted in localStorage) */
  const toggleTheme = () => {
    const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    if (next === 'dark') document.documentElement.dataset.theme = 'dark';
    else delete document.documentElement.dataset.theme;
    try { localStorage.setItem('fi_admin_theme', next); } catch (_) {}
  };
  const initThemeToggle = () => {
    document.querySelectorAll('#fiThemeToggle, [data-fi-theme-toggle]').forEach((btn) => {
      if (btn.dataset.fiThemeInit === '1') return;
      btn.dataset.fiThemeInit = '1';
      btn.addEventListener('click', toggleTheme);
    });
  };
  window.FastilieWidgets = { enhanceSelects, syncSelects, upload, enhanceJalaliPickers, enhanceFileInputs, toggleTheme, gregorianToJalali, jalaliToGregorian, isoToJalaliStr };

  /* 6. Global Declarative Tabs ([data-fi-tabs]) */
  const initTabs = (root = document) => {
    root.querySelectorAll('[data-fi-tabs]').forEach((bar) => {
      if (bar.dataset.fiTabsInit === '1') return;
      bar.dataset.fiTabsInit = '1';
      const grp = bar.getAttribute('data-fi-tabs');
      const btns = Array.from(bar.querySelectorAll('[data-fi-tab-target]'));
      const activate = (target) => {
        btns.forEach((b) => b.classList.toggle('active', b.getAttribute('data-fi-tab-target') === target));
        document.querySelectorAll(`[data-fi-tab-group="${grp}"]`).forEach((el) => {
          el.classList.toggle('fi-tab-hidden', !String(el.getAttribute('data-fi-tab-panel') || '').split(/\s+/).includes(target));
        });
      };
      btns.forEach((b) => b.addEventListener('click', () => activate(b.getAttribute('data-fi-tab-target'))));
    });
  };
  const boot = () => { enhanceSelects(document); enhanceJalaliPickers(document); enhanceFileInputs(document); initThemeToggle(); initTabs(document); };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();

  // Compact sidebar profile popover menu
  function bindProfileMenu() {
    const btn = document.getElementById('fiProfileBtn');
    const menu = document.getElementById('fiProfileMenu');
    if (!btn || !menu || btn.dataset.fiProfileBound) return;
    btn.dataset.fiProfileBound = '1';
    const close = () => { menu.hidden = true; btn.setAttribute('aria-expanded', 'false'); };
    btn.addEventListener('click', (e) => {
      e.stopPropagation();
      const willOpen = menu.hidden;
      menu.hidden = !willOpen;
      btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    });
    document.addEventListener('click', (e) => { if (!menu.hidden && !menu.contains(e.target) && e.target !== btn) close(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !menu.hidden) close(); });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bindProfileMenu); else bindProfileMenu();

  // Convert displayed numeric text nodes in admin UI to Persian digits (including dynamic DOM updates)
  let faRunning = false;
  const faKeep = /(https?:\/\/\S+|[\w.-]+@[\w.-]+|\b[\w.-]+\.(?:html|php|js|css|json|log|webp|png|jpg|svg|zip)\b|\b2FA\b|\bv\d+(?:\.\d+)+\b|\bPHP\s*\d+(?:\.\d+)*|\bSQLite\d*\b)/gi;
  function fiApplyPersianDigits(root) {
    if (faRunning || !document.body) return;
    faRunning = true;
    try {
      const skip = new Set(['SCRIPT', 'STYLE', 'CODE', 'PRE', 'INPUT', 'TEXTAREA', 'SELECT', 'OPTION', 'KBD']);
      const fa = '۰۱۲۳۴۵۶۷۸۹';
      const walker = document.createTreeWalker(root || document.body, NodeFilter.SHOW_TEXT);
      let node;
      while ((node = walker.nextNode())) {
        const p = node.parentElement;
        if (!p || skip.has(p.tagName) || p.closest('code,pre,kbd,[dir="ltr"]')) continue;
        const v = node.nodeValue;
        if (!v || !/\d/.test(v)) continue;
        const next = v.split(faKeep).map((part, i) => (i % 2 === 1 ? part : part.replace(/\d/g, (d) => fa[d]))).join('');
        if (next !== v) node.nodeValue = next;
      }
    } finally { faRunning = false; }
  }
  window.fiApplyPersianDigits = fiApplyPersianDigits;
  const startFa = () => {
    fiApplyPersianDigits(document.body);
    let t = 0;
    const obs = new MutationObserver(() => {
      if (faRunning) return;
      clearTimeout(t);
      t = setTimeout(() => fiApplyPersianDigits(document.body), 40);
    });
    obs.observe(document.body, { childList: true, subtree: true });
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', startFa);
  else startFa();
})();
