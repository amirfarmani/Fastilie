/* Fastilie Admin UX Helpers: Direct Media Picker Modal + Lightweight RTL Rich-Text Toolbar (Phase H) */
(() => {
  const MEDIA_API = '/modules/media/api.php';
  const getCsrf = () => window.FASTILIE_CSRF || document.querySelector('meta[name="fi-csrf"]')?.content || '';

  const injectStyles = () => { /* Consolidated into assets/fi-ui.css using --fi-* tokens */ };

  const detectMediaFolder = (el) => {
    const attr = el?.getAttribute?.('data-fi-media-folder');
    if (attr) return attr;
    const p = location.pathname || '';
    if (p.includes('/modules/blog/')) return 'blog';
    if (p.includes('/modules/shop/')) return 'shop';
    if (p.includes('/modules/campaigns/')) return 'campaigns';
    if (p.includes('visual-editor') || p.includes('/admin/site')) return 'pages';
    return 'all';
  };

  const openMediaPicker = (onSelect, opts = {}) => {
    injectStyles();
    const ov = document.createElement('div');
    ov.className = 'fi-ux-modal-ov';
    const modal = document.createElement('div');
    modal.className = 'fi-ux-modal fi-mp-modal';

    const head = document.createElement('div');
    head.className = 'fi-ux-mhead';
    const title = document.createElement('b');
    title.textContent = 'انتخاب تصویر از کتابخانه رسانه';
    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'fi-ux-btn';
    closeBtn.textContent = 'بستن ×';
    const close = () => { document.removeEventListener('keydown', onKey); document.removeEventListener('paste', onPaste); ov.remove(); };
    const onKey = (e) => { if (e.key === 'Escape') close(); };
    document.addEventListener('keydown', onKey);
    closeBtn.addEventListener('click', close);
    ov.addEventListener('click', (e) => { if (e.target === ov) close(); });
    head.append(title, closeBtn);

    const folderBar = document.createElement('div');
    folderBar.className = 'fi-mp-folders';

    const bar = document.createElement('div');
    bar.className = 'fi-ux-mbar';
    const search = document.createElement('input');
    search.type = 'search';
    search.placeholder = 'جستجو در نام فایل یا متن جایگزین…';
    const upLabel = document.createElement('label');
    upLabel.className = 'fi-ux-btn pri';
    upLabel.textContent = '+ آپلود تصویر جدید';
    const upInp = document.createElement('input');
    upInp.type = 'file';
    upInp.accept = 'image/*';
    upInp.style.display = 'none';
    upLabel.appendChild(upInp);
    const status = document.createElement('span');
    status.style.cssText = 'font-size:12px;color:var(--fi-muted,#6f7387)';
    bar.append(search, upLabel, status);

    const grid = document.createElement('div');
    grid.className = 'fi-ux-mgrid';

    const foot = document.createElement('div');
    foot.className = 'fi-mp-foot';
    const pageLbl = document.createElement('span');
    const prevB = document.createElement('button');
    prevB.type = 'button'; prevB.className = 'fi-ux-btn'; prevB.textContent = 'قبلی';
    const nextB = document.createElement('button');
    nextB.type = 'button'; nextB.className = 'fi-ux-btn'; nextB.textContent = 'بعدی';
    const navWrap = document.createElement('div');
    navWrap.style.cssText = 'display:flex;gap:6px';
    navWrap.append(prevB, nextB);
    foot.append(pageLbl, navWrap);

    const st = { folder: opts.folder || detectMediaFolder(), q: '', page: 1, perPage: 18, totalPages: 1 };

    const renderFolders = (folders) => {
      folderBar.textContent = '';
      (folders || []).forEach((f) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'fi-mp-fpill' + (st.folder === f.slug ? ' active' : '');
        b.textContent = `${f.label} (${Number(f.count || 0).toLocaleString('fa-IR')})`;
        b.addEventListener('click', () => { st.folder = f.slug; st.page = 1; load(); });
        folderBar.appendChild(b);
      });
    };

    const renderGrid = (items) => {
      grid.textContent = '';
      if (!items.length) {
        const empty = document.createElement('p');
        empty.style.cssText = 'grid-column:1/-1;color:var(--fi-muted,#6f7387);font-size:13px;text-align:center;margin:20px 0';
        empty.textContent = 'تصویری در این پوشه پیدا نشد. می‌توانید پوشه «همه فایل‌ها» را بزنید یا تصویر جدید آپلود کنید.';
        grid.appendChild(empty);
        return;
      }
      items.forEach((it) => {
        const card = document.createElement('button');
        card.type = 'button';
        card.className = 'fi-ux-mcard';
        const img = document.createElement('img');
        img.src = it.thumb_url || it.url || '';
        img.alt = it.alt || it.filename || '';
        img.loading = 'lazy';
        const lbl = document.createElement('span');
        lbl.textContent = it.alt || it.filename || it.url;
        card.append(img, lbl);
        card.addEventListener('click', () => { if (typeof onSelect === 'function') onSelect(it.url, it); close(); });
        grid.appendChild(card);
      });
    };

    const load = async () => {
      status.textContent = 'در حال بارگذاری…';
      const qs = new URLSearchParams({
        type: 'image',
        folder: st.folder === 'all' ? '' : st.folder,
        q: st.q,
        page: String(st.page),
        per_page: String(st.perPage),
      });
      try {
        const r = await fetch(MEDIA_API + '?' + qs.toString(), { credentials: 'same-origin', cache: 'no-store' });
        const j = await r.json();
        if (!r.ok || !j.ok) throw new Error(j.message || 'خطا در دریافت کتابخانه رسانه');
        st.totalPages = Math.max(1, Number(j.total_pages || 1));
        status.textContent = `${Number(j.total || 0).toLocaleString('fa-IR')} تصویر`;
        pageLbl.textContent = `صفحه ${st.page.toLocaleString('fa-IR')} از ${st.totalPages.toLocaleString('fa-IR')}`;
        prevB.disabled = st.page <= 1;
        nextB.disabled = st.page >= st.totalPages;
        foot.style.display = st.totalPages > 1 ? 'flex' : 'none';
        renderFolders(j.folders || []);
        renderGrid(Array.isArray(j.items) ? j.items : []);
      } catch (err) { status.textContent = err.message; }
    };

    let tmr = null;
    search.addEventListener('input', () => { clearTimeout(tmr); tmr = setTimeout(() => { st.q = search.value.trim(); st.page = 1; load(); }, 220); });
    prevB.addEventListener('click', () => { if (st.page > 1) { st.page--; load(); } });
    nextB.addEventListener('click', () => { if (st.page < st.totalPages) { st.page++; load(); } });
    const uploadOne = async (file) => {
      if (!file) return;
      status.textContent = 'در حال آپلود…';
      const fd = new FormData();
      fd.append('action', 'upload'); fd.append('file', file); fd.append('dedup', '1');
      fd.append('folder', st.folder && st.folder !== 'all' ? st.folder : 'general');
      try {
        const r = await fetch(MEDIA_API, { method: 'POST', headers: { 'X-CSRF-Token': getCsrf() }, body: fd });
        const j = await r.json();
        if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'آپلود ناموفق بود');
        if (j.duplicate) toast(j.message || 'از نسخه موجود استفاده شد.');
        if (j.item && j.item.url && typeof onSelect === 'function') { onSelect(j.item.url, j.item); close(); return; }
        await load();
      } catch (err) { status.textContent = err.message; }
    };
    upInp.addEventListener('change', () => uploadOne(upInp.files && upInp.files[0]));
    ['dragenter', 'dragover'].forEach((ev) => modal.addEventListener(ev, (e) => { e.preventDefault(); modal.classList.add('is-drag'); }));
    ['dragleave', 'drop'].forEach((ev) => modal.addEventListener(ev, (e) => { e.preventDefault(); modal.classList.remove('is-drag'); }));
    modal.addEventListener('drop', (e) => { const f = e.dataTransfer?.files?.[0]; if (f) uploadOne(f); });
    const onPaste = (e) => {
      const it = Array.from(e.clipboardData?.items || []).find((x) => x.kind === 'file' && String(x.type || '').startsWith('image/'));
      if (it) { const f = it.getAsFile(); if (f) uploadOne(new File([f], `paste-${Date.now()}.png`, { type: f.type })); }
    };
    document.addEventListener('paste', onPaste);

    modal.append(head, folderBar, bar, grid, foot);
    ov.appendChild(modal);
    document.body.appendChild(ov);
    load();
  };

  const insertAround = (ta, before, after = '', placeholder = '') => {
    const start = ta.selectionStart ?? ta.value.length;
    const end = ta.selectionEnd ?? ta.value.length;
    const sel = ta.value.slice(start, end) || placeholder;
    ta.value = ta.value.slice(0, start) + before + sel + after + ta.value.slice(end);
    ta.focus();
    const pos = start + before.length + sel.length + after.length;
    ta.setSelectionRange(pos, pos);
    ta.dispatchEvent(new Event('input', { bubbles: true }));
  };

  const attachToolbar = (ta) => {
    if (!ta || ta.dataset.fiRtBound) return;
    ta.dataset.fiRtBound = '1';
    injectStyles();
    const bar = document.createElement('div');
    bar.className = 'fi-rt-bar';
    const tools = [
      { lbl: 'تیتر ۲', fn: () => insertAround(ta, '\n## ', '\n', 'عنوان بخش') },
      { lbl: 'تیتر ۳', fn: () => insertAround(ta, '\n### ', '\n', 'زیرعنوان') },
      { lbl: 'بولد', fn: () => insertAround(ta, '**', '**', 'متن مهم') },
      { lbl: 'ایتالیک', fn: () => insertAround(ta, '_', '_', 'متن') },
      { lbl: 'لیست', fn: () => insertAround(ta, '\n- ', '\n', 'مورد اول') },
      { lbl: 'نقل‌قول', fn: () => insertAround(ta, '\n> ', '\n', 'نقل‌قول') },
      {
        lbl: 'لینک',
        fn: async () => {
          const url = await promptDialog('آدرس لینک (مثلاً https://example.ir یا /shop/):', {
            title: 'درج لینک',
            defaultValue: 'https://',
            confirmText: 'درج لینک',
            dir: 'ltr'
          });
          if (url && /^(https?:\/\/|\/)/i.test(url.trim())) {
            insertAround(ta, '[', `](${url.trim()})`, 'متن لینک');
          }
        }
      },
      {
        lbl: 'درج تصویر',
        fn: () => openMediaPicker((url, item) => {
          const alt = (item && item.alt) ? item.alt : 'تصویر';
          insertAround(ta, `\n![${alt}](${url})\n`, '');
        })
      }
    ];
    tools.forEach((t) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.textContent = t.lbl;
      b.addEventListener('click', t.fn);
      bar.appendChild(b);
    });
    ta.parentNode?.insertBefore(bar, ta);
  };

  // Bind Media Library pickers for both inputs and explicit trigger buttons | اتصال انتخابگر کتابخانه رسانه به ورودی‌ها و دکمه‌ها
  const attachMediaPickers = () => {
    const applyPickedUrl = (target, url) => {
      if (!target) return;
      target.value = url;
      target.dispatchEvent(new Event('input', { bubbles: true }));
      target.dispatchEvent(new Event('change', { bubbles: true }));
    };
    document.querySelectorAll('input[data-fi-media-picker]').forEach((inp) => {
      if (inp.dataset.fiMpBound) return;
      inp.dataset.fiMpBound = '1';
      injectStyles();
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'fi-ux-btn';
      btn.textContent = 'رسانه';
      btn.title = 'انتخاب از کتابخانه رسانه';
      btn.addEventListener('click', () => openMediaPicker((url) => applyPickedUrl(inp, url)));
      if (inp.parentElement && inp.parentElement.classList.contains('cm-upload-row')) {
        inp.parentElement.appendChild(btn);
      } else {
        const wrap = document.createElement('div');
        wrap.className = 'fi-ux-picker-wrap';
        inp.parentNode?.insertBefore(wrap, inp);
        wrap.append(inp, btn);
      }
    });
    // Support <button data-fi-media-picker="#targetInput"> used in Products, Gallery & Campaigns
    document.querySelectorAll('[data-fi-media-picker]:not(input)').forEach((btn) => {
      if (btn.dataset.fiMpBound) return;
      btn.dataset.fiMpBound = '1';
      injectStyles();
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        const sel = (btn.getAttribute('data-fi-media-picker') || '').trim();
        const target = sel ? document.querySelector(sel) : null;
        openMediaPicker((url) => applyPickedUrl(target, url));
      });
    });
  };


  /* ===== 3. Non-Blocking RTL Toast ===== */
  const toast = (message, type = 'success', duration = 3200) => {
    if (!message || !document.body) return;
    let stack = document.getElementById('fiToastStack');
    if (!stack) {
      stack = document.createElement('div');
      stack.id = 'fiToastStack';
      stack.className = 'fi-toast-stack';
      stack.setAttribute('aria-live', 'polite');
      document.body.appendChild(stack);
    }
    const item = document.createElement('div');
    item.className = 'fi-toast' + ((type === 'error' || type === 'err') ? ' error' : ((type === 'warn' || type === 'warning') ? ' warn' : (type === 'info' ? ' info' : ' ok')));
    item.textContent = String(message);
    stack.appendChild(item);
    setTimeout(() => {
      item.style.opacity = '0';
      item.style.transform = 'translateY(8px)';
      item.style.transition = 'opacity .2s, transform .2s';
      setTimeout(() => item.remove(), 220);
    }, duration);
  };


  /* ===== Focus Trap for Modals & Drawers ===== */
  const trapFocus = (container) => {
    if (!container) return () => {};
    const onKey = (e) => {
      if (e.key !== 'Tab') return;
      const focusable = Array.from(container.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])')).filter((el) => el.offsetParent !== null);
      if (!focusable.length) return;
      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    };
    container.addEventListener('keydown', onKey);
    return () => container.removeEventListener('keydown', onKey);
  };

  /* ===== 4. Custom RTL Confirm Modal (replaces native window.confirm) ===== */
  const confirmDialog = (message, opts = {}) => new Promise((resolve) => {
    const title = opts.title || 'تأیید عملیات';
    const confirmText = opts.confirmText || 'تأیید';
    const cancelText = opts.cancelText || 'انصراف';
    const danger = opts.danger !== false;

    const overlay = document.createElement('div');
    overlay.className = 'fi-confirm-overlay';
    overlay.innerHTML = `
      <div class="fi-confirm-card" role="dialog" aria-modal="true">
        <h3></h3>
        <p></p>
        <div class="fi-confirm-actions">
          <button type="button" class="fi-btn fi-btn--secondary" data-fi-cancel></button>
          <button type="button" class="fi-btn ${danger ? 'fi-btn--danger' : 'fi-btn--primary'}" data-fi-ok></button>
        </div>
      </div>`;
    overlay.querySelector('h3').textContent = title;
    overlay.querySelector('p').textContent = String(message || 'آیا مطمئن هستید؟');
    overlay.querySelector('[data-fi-cancel]').textContent = cancelText;
    overlay.querySelector('[data-fi-ok]').textContent = confirmText;

    const finish = (val) => {
      document.removeEventListener('keydown', onKey);
      overlay.remove();
      resolve(val);
    };
    const onKey = (e) => { if (e.key === 'Escape') finish(false); };
    overlay.addEventListener('click', (e) => { if (e.target === overlay) finish(false); });
    overlay.querySelector('[data-fi-cancel]').addEventListener('click', () => finish(false));
    overlay.querySelector('[data-fi-ok]').addEventListener('click', () => finish(true));
    document.addEventListener('keydown', onKey);
    document.body.appendChild(overlay);
    trapFocus(overlay.querySelector('.fi-confirm-card'));
    overlay.querySelector('[data-fi-ok]').focus();
  });

  /* ===== 5. Slide-Over Drawer Controller ===== */
  const ensureDrawerBackdrop = () => {
    let bd = document.getElementById('fiDrawerBackdrop');
    if (!bd) {
      bd = document.createElement('div');
      bd.id = 'fiDrawerBackdrop';
      bd.className = 'fi-drawer-backdrop';
      bd.addEventListener('click', () => closeDrawer());
      document.body.appendChild(bd);
    }
    return bd;
  };
  const openDrawer = (id) => {
    const el = typeof id === 'string' ? document.getElementById(id) : id;
    if (!el) return;
    ensureDrawerBackdrop().classList.add('is-open');
    el.classList.add('is-open');
    document.body.style.overflow = 'hidden';
    if (!el._fiFocusTrapped) { el._fiFocusTrapped = true; trapFocus(el); }
  };
  const closeDrawer = (id) => {
    if (id) { const el = typeof id === 'string' ? document.getElementById(id) : id; if (el) el.classList.remove('is-open'); }
    else document.querySelectorAll('.fi-drawer.is-open').forEach((d) => d.classList.remove('is-open'));
    if (!document.querySelector('.fi-drawer.is-open')) {
      const bd = document.getElementById('fiDrawerBackdrop'); if (bd) bd.classList.remove('is-open');
      document.body.style.overflow = '';
    }
  };

  /* ===== 6. Mobile Sidebar Drawer & Desktop Mini Sidebar ===== */
  const initSidebar = () => {
    const sb = document.getElementById('fiSidebar'), bd = document.querySelector('.fi-sidebar-backdrop');
    if (!sb) return;
    const toggle = (open) => { sb.classList.toggle('is-open', open); if (bd) bd.classList.toggle('is-open', open); document.body.classList.toggle('fi-sidebar-open', open); };
    document.querySelectorAll('[data-fi-sidebar-toggle]').forEach((b) => b.addEventListener('click', () => toggle(!sb.classList.contains('is-open'))));
    document.querySelectorAll('[data-fi-sidebar-close]').forEach((b) => b.addEventListener('click', () => toggle(false)));
    document.querySelectorAll('[data-fi-sidebar-collapse]').forEach((b) => {
      const sync = () => b.setAttribute('aria-expanded', document.documentElement.dataset.sidebar === 'collapsed' ? 'false' : 'true');
      sync();
      b.addEventListener('click', () => {
        const next = document.documentElement.dataset.sidebar !== 'collapsed';
        if (next) document.documentElement.dataset.sidebar = 'collapsed';
        else delete document.documentElement.dataset.sidebar;
        try { localStorage.setItem('fi_sidebar_collapsed', next ? '1' : '0'); } catch (_) {}
        sync();
      });
    });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { toggle(false); closeDrawer(); } });
  };


  /* ===== 7. Custom RTL Copy-Link Modal (replaces native window.prompt) ===== */
  const copyModal = (title, value, hint = '') => {
    const overlay = document.createElement('div');
    overlay.className = 'fi-confirm-overlay';
    overlay.innerHTML = `
      <div class="fi-confirm-card" role="dialog" aria-modal="true">
        <h3></h3>
        <p style="margin-bottom:10px"></p>
        <input type="text" readonly dir="ltr" style="width:100%;box-sizing:border-box;padding:9px 11px;border:1px solid var(--fi-border-strong,#d5d8e6);border-radius:8px;font-size:12px;background:var(--fi-input-bg,#f7f8fc);color:var(--fi-ink,#18181b);margin-bottom:14px">
        <div class="fi-confirm-actions">
          <button type="button" class="fi-btn fi-btn--secondary" data-fi-close>بستن</button>
          <button type="button" class="fi-btn fi-btn--primary" data-fi-copy>کپی لینک</button>
        </div>
      </div>`;
    overlay.querySelector('h3').textContent = title || 'کپی لینک';
    overlay.querySelector('p').textContent = hint || 'لینک زیر را کپی کنید:';
    const inp = overlay.querySelector('input');
    inp.value = String(value || '');
    const close = () => { document.removeEventListener('keydown', onKey); overlay.remove(); };
    const onKey = (e) => { if (e.key === 'Escape') close(); };
    overlay.addEventListener('click', (e) => { if (e.target === overlay) close(); });
    overlay.querySelector('[data-fi-close]').addEventListener('click', close);
    overlay.querySelector('[data-fi-copy]').addEventListener('click', async () => {
      inp.select();
      try { await navigator.clipboard.writeText(inp.value); toast('لینک با موفقیت کپی شد.'); }
      catch (_) { document.execCommand('copy'); toast('لینک کپی شد.'); }
    });
    document.addEventListener('keydown', onKey);
    document.body.appendChild(overlay);
    inp.select();
  };

  /* ===== 7b. Custom RTL Input Modal (replaces native window.prompt) ===== */
  const promptDialog = (message, opts = {}) => new Promise((resolve) => {
    const overlay = document.createElement('div');
    overlay.className = 'fi-confirm-overlay';
    overlay.innerHTML = `
      <div class="fi-confirm-card" role="dialog" aria-modal="true">
        <h3></h3>
        <p style="margin-bottom:10px"></p>
        <input type="text" style="width:100%;box-sizing:border-box;padding:9px 11px;border:1px solid var(--fi-border-strong,#d5d8e6);border-radius:8px;font-size:13px;background:var(--fi-input-bg,#f8fafc);color:var(--fi-text,#18192a);margin-bottom:14px">
        <div class="fi-confirm-actions">
          <button type="button" class="fi-btn fi-btn-secondary" data-fi-cancel></button>
          <button type="button" class="fi-btn fi-btn-primary" data-fi-ok></button>
        </div>
      </div>`;
    overlay.querySelector('h3').textContent = opts.title || 'ورود مقدار';
    overlay.querySelector('p').textContent = String(message || '');
    overlay.querySelector('[data-fi-cancel]').textContent = opts.cancelText || 'انصراف';
    overlay.querySelector('[data-fi-ok]').textContent = opts.confirmText || 'تأیید';
    const inp = overlay.querySelector('input');
    inp.value = String(opts.defaultValue ?? '');
    if (opts.placeholder) inp.placeholder = String(opts.placeholder);
    if (opts.dir) inp.dir = opts.dir;
    const finish = (val) => { document.removeEventListener('keydown', onKey); overlay.remove(); resolve(val); };
    const onKey = (e) => { if (e.key === 'Escape') finish(null); else if (e.key === 'Enter' && document.activeElement === inp) { e.preventDefault(); finish(inp.value); } };
    overlay.addEventListener('click', (e) => { if (e.target === overlay) finish(null); });
    overlay.querySelector('[data-fi-cancel]').addEventListener('click', () => finish(null));
    overlay.querySelector('[data-fi-ok]').addEventListener('click', () => finish(inp.value));
    document.addEventListener('keydown', onKey);
    document.body.appendChild(overlay);
    trapFocus(overlay.querySelector('.fi-confirm-card'));
    inp.focus();
    inp.select();
  });

  /* ===== 8. Double-Submit Lock / Loading Button Helper ===== */
  const setBusy = (btn, busy, busyLabel = 'در حال انجام…') => {
    if (!btn) return;
    if (busy) {
      if (!btn.dataset.fiOrigText) btn.dataset.fiOrigText = btn.textContent || '';
      btn.disabled = true;
      btn.setAttribute('aria-busy', 'true');
      btn.textContent = busyLabel;
    } else {
      btn.disabled = false;
      btn.removeAttribute('aria-busy');
      if (btn.dataset.fiOrigText !== undefined) btn.textContent = btn.dataset.fiOrigText;
    }
  };

  /* ===== 9. Keyboard Accessibility for [role="tablist"] ===== */
  const initTabKeyboard = () => {
    document.querySelectorAll('[role="tablist"]').forEach((list) => {
      const tabs = Array.from(list.querySelectorAll('button, [role="tab"]'));
      tabs.forEach((t, idx) => {
        t.setAttribute('role', 'tab');
        t.setAttribute('aria-selected', t.classList.contains('active') ? 'true' : 'false');
        t.addEventListener('click', () => {
          tabs.forEach((x) => x.setAttribute('aria-selected', x === t ? 'true' : 'false'));
        });
        t.addEventListener('keydown', (e) => {
          if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight' && e.key !== 'Home' && e.key !== 'End') return;
          e.preventDefault();
          let next = idx;
          if (e.key === 'ArrowLeft') next = (idx + 1) % tabs.length;
          else if (e.key === 'ArrowRight') next = (idx - 1 + tabs.length) % tabs.length;
          else if (e.key === 'Home') next = 0;
          else if (e.key === 'End') next = tabs.length - 1;
          tabs[next].focus();
          tabs[next].click();
        });
      });
    });
  };

  /* ===== Accessible Dropdown Controller ([data-fi-dropdown]) ===== */
  const initDropdowns = () => {
    const closeAll = (except = null) => {
      document.querySelectorAll('.fi-dropdown.is-open').forEach((dd) => {
        if (dd === except) return;
        dd.classList.remove('is-open');
        const tr = dd.querySelector('[data-fi-dropdown-trigger]');
        if (tr) tr.setAttribute('aria-expanded', 'false');
      });
    };
    document.addEventListener('click', (e) => {
      const trigger = e.target.closest('[data-fi-dropdown-trigger]');
      if (trigger) {
        const dd = trigger.closest('.fi-dropdown');
        if (!dd) return;
        e.preventDefault();
        const willOpen = !dd.classList.contains('is-open');
        closeAll(dd);
        dd.classList.toggle('is-open', willOpen);
        trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        return;
      }
      if (!e.target.closest('.fi-dropdown')) closeAll();
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') closeAll();
    });
  };

  const initUpdateBadgeCheck = () => {
    const sb = document.getElementById('fiSidebar');
    if (!sb || sb.dataset.fiUpdateCheck !== '1') return;
    const run = async () => {
      try {
        const res = await fetch('/api/updater.php?mode=cached', { credentials: 'same-origin' });
        if (!res.ok) return;
        const j = await res.json();
        if (!j || !j.ok || !j.has_update) return;
        const link = sb.querySelector('a[data-fi-nav-id="settings"]');
        if (!link || link.querySelector('[data-fi-badge="settings"]')) return;
        const b = document.createElement('span');
        b.className = 'fi-nav-badge fi-nav-badge--warn';
        b.dataset.fiBadge = 'settings';
        b.title = 'نسخه جدید موجود است';
        b.textContent = '۱';
        link.appendChild(b);
      } catch (_) {}
    };
    if (typeof window.requestIdleCallback === 'function') window.requestIdleCallback(() => run(), { timeout: 2500 });
    else setTimeout(run, 1200);
  };

  const init = () => {
    initSidebar();
    initUpdateBadgeCheck();
    initDropdowns();
    initTabKeyboard();
    attachMediaPickers();
    document.querySelectorAll('textarea[data-fi-richtext]').forEach(attachToolbar);
    const api = { openMediaPicker, attachToolbar, attachMediaPickers, toast, confirm: confirmDialog, prompt: promptDialog, copyModal, setBusy, openDrawer, closeDrawer };
    window.FastilieAdminUX = api;
    window.FastilieUX = api;
  };

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
  else init();
})();

/* Global Designer Edition Toast Notifications (v0.9.8.29) */
(() => {
  if (window.fiToast) return;
  let stack = null;
  const getStack = () => {
    if (stack && document.body.contains(stack)) return stack;
    stack = document.createElement('div');
    stack.className = 'fi-toast-stack';
    stack.setAttribute('aria-live', 'polite');
    stack.setAttribute('role', 'status');
    document.body.appendChild(stack);
    return stack;
  };
  const fiToast = (message, kind = 'info', duration = 4200) => {
    const text = String(message || '').trim();
    if (!text || !document.body) return;
    const normKind = ['ok', 'err', 'warn', 'info'].includes(kind) ? kind : (kind === 'success' ? 'ok' : (kind === 'error' ? 'err' : 'info'));
    const st = getStack();
    const el = document.createElement('div');
    el.className = `fi-toast fi-toast--${normKind}`;
    const dot = document.createElement('span');
    dot.className = 'fi-toast-dot';
    dot.setAttribute('aria-hidden', 'true');
    const msg = document.createElement('span');
    msg.className = 'fi-toast-msg';
    msg.textContent = text;
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'fi-toast-close';
    close.setAttribute('aria-label', 'بستن اعلان');
    close.textContent = '×';
    const dismiss = () => {
      if (el.classList.contains('is-leaving')) return;
      el.classList.add('is-leaving');
      setTimeout(() => el.remove(), 200);
    };
    close.addEventListener('click', dismiss);
    el.append(dot, msg, close);
    st.appendChild(el);
    while (st.children.length > 4) st.firstElementChild.remove();
    if (duration > 0) setTimeout(dismiss, duration);
  };
  window.fiToast = fiToast;

  // Auto-surface inline .fi-notice updates as floating toasts for instant feedback
  const lastSeen = new WeakMap();
  const watchNotices = () => {
    document.querySelectorAll('.fi-notice').forEach((n) => {
      if (n.dataset.fiToastWatched) return;
      n.dataset.fiToastWatched = '1';
      const mo = new MutationObserver(() => {
        const txt = (n.textContent || '').trim();
        if (!txt) return;
        const isVis = n.classList.contains('ok') || n.classList.contains('err') || n.classList.contains('show');
        if (!isVis) return;
        const prev = lastSeen.get(n);
        if (prev === txt) return;
        lastSeen.set(n, txt);
        const kind = n.classList.contains('err') ? 'err' : (n.classList.contains('ok') ? 'ok' : 'info');
        fiToast(txt, kind);
      });
      mo.observe(n, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
    });
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', watchNotices);
  else watchNotices();
})();
