/* Fastilie Media Hub v2 Controller (Zero innerHTML, Virtual Folders CRUD, Dropzone+Paste, Replace & Usage Guard) */
(() => {
  'use strict';
  const hub = document.getElementById('mediaHub');
  if (!hub) return;

  const Tools = window.FastilieMediaTools || {};
  const csrf = window.FASTILIE_CSRF || '';
  const notice = document.getElementById('mdNotice');
  const folderListEl = document.getElementById('mdFolderList');
  const container = document.getElementById('mdItemsContainer');
  const totalBadge = document.getElementById('mdTotalBadge');
  const pager = document.getElementById('mdPagination');
  const pageInfo = document.getElementById('mdPageInfo');
  const pageNums = document.getElementById('mdPageNums');
  const prevBtn = document.getElementById('mdPrevPage');
  const nextBtn = document.getElementById('mdNextPage');
  const searchInp = document.getElementById('mdSearchInput');
  const typeSel = document.getElementById('mdTypeFilter');
  const sortSel = document.getElementById('mdSortSelect');
  const bulkBar = document.getElementById('mdBulkBar');
  const bulkCount = document.getElementById('mdBulkCount');
  const bulkFolderSel = document.getElementById('mdBulkFolderSel');
  const selectAllChk = document.getElementById('mdSelectAll');
  const uploadFolderSel = document.getElementById('mdUploadFolder');
  const inspFolderSel = document.getElementById('mdInspFolder');
  const altInp = document.getElementById('mdAltInput');
  const dzStatus = document.getElementById('mdDzStatus');

  const state = {
    folder: 'all', q: '', type: '', sort: 'newest', page: 1, perPage: 24, totalPages: 1,
    view: localStorage.getItem('fi_media_view') === 'list' ? 'list' : 'grid',
    items: [], folders: [], selected: new Set(), activeItem: null, pendingFiles: [], cacheBust: 0,
  };

  const showMsg = (txt, err = false) => {
    if (notice) { notice.textContent = txt; notice.className = 'fi-notice ' + (err ? 'err' : 'ok'); }
    if (window.FastilieUX?.toast) window.FastilieUX.toast(txt, err ? 'error' : 'success');
  };

  const folderLabelMap = () => {
    const map = {};
    state.folders.forEach((f) => { map[f.slug] = f.label; });
    return map;
  };

  const apiPost = async (payload) => {
    const r = await fetch('/modules/media/api.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(payload),
    });
    const j = await r.json();
    if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'عملیات ناموفق بود');
    return j;
  };

  const syncFolderDropdowns = () => {
    const opts = state.folders.filter((f) => f.slug !== 'all');
    [uploadFolderSel, bulkFolderSel, inspFolderSel].forEach((sel) => {
      if (!sel) return;
      const prev = sel.value;
      sel.textContent = '';
      opts.forEach((f) => {
        const o = document.createElement('option');
        o.value = f.slug; o.textContent = f.label;
        sel.appendChild(o);
      });
      if (prev && opts.some((f) => f.slug === prev)) sel.value = prev;
      else if (sel === uploadFolderSel && state.folder !== 'all') sel.value = state.folder;
    });
  };

  const renderFolders = () => {
    if (!folderListEl) return;
    folderListEl.textContent = '';
    state.folders.forEach((f) => {
      const row = document.createElement('div');
      row.className = 'md-folder-row';
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'md-folder-btn' + (state.folder === f.slug ? ' active' : '');
      btn.dataset.folder = f.slug;
      const lbl = document.createElement('span');
      lbl.textContent = f.label;
      const cnt = document.createElement('span');
      cnt.className = 'md-folder-cnt';
      cnt.textContent = Number(f.count || 0).toLocaleString('fa-IR');
      btn.append(lbl, cnt);
      btn.addEventListener('click', () => {
        state.folder = f.slug; state.page = 1; state.selected.clear();
        if (uploadFolderSel) uploadFolderSel.value = f.slug !== 'all' ? f.slug : 'general';
        loadMedia();
      });
      row.appendChild(btn);

      if (!f.builtin && f.slug !== 'all') {
        const acts = document.createElement('div');
        acts.className = 'md-folder-acts';
        const renBtn = document.createElement('button');
        renBtn.type = 'button'; renBtn.className = 'md-ficon-btn'; renBtn.title = 'تغییر نام پوشه'; renBtn.textContent = '✎';
        renBtn.addEventListener('click', async (e) => {
          e.stopPropagation();
          const nw = await Tools.promptTextModal('تغییر نام پوشه', 'نام جدید پوشه…', f.label, 'تغییر نام');
          if (!nw || nw === f.label) return;
          try { const j = await apiPost({ action: 'rename_folder', slug: f.slug, label: nw }); showMsg(j.message); loadMedia(); }
          catch (err) { showMsg(err.message, true); }
        });
        const delBtn = document.createElement('button');
        delBtn.type = 'button'; delBtn.className = 'md-ficon-btn is-del'; delBtn.title = 'حذف پوشه'; delBtn.textContent = '×';
        delBtn.addEventListener('click', async (e) => {
          e.stopPropagation();
          const ok = window.FastilieUX?.confirm
            ? await window.FastilieUX.confirm(`پوشه «${f.label}» حذف شود؟ فایل‌های داخل آن پاک نمی‌شوند و به پوشه عمومی منتقل خواهند شد.`, { confirmText: 'حذف پوشه', danger: true })
            : confirm(`پوشه «${f.label}» حذف شود؟`);
          if (!ok) return;
          try {
            const j = await apiPost({ action: 'delete_folder', slug: f.slug });
            if (state.folder === f.slug) state.folder = 'all';
            showMsg(j.message); loadMedia();
          } catch (err) { showMsg(err.message, true); }
        });
        acts.append(renBtn, delBtn);
        row.appendChild(acts);
      }
      folderListEl.appendChild(row);
    });
    syncFolderDropdowns();
  };

  const syncBulkBar = () => {
    const n = state.selected.size;
    if (bulkBar) bulkBar.hidden = n === 0;
    if (bulkCount) bulkCount.textContent = n.toLocaleString('fa-IR') + ' فایل انتخاب شده';
    if (selectAllChk) selectAllChk.checked = state.items.length > 0 && state.items.every((it) => state.selected.has(it.id));
  };

  const openInspector = (it) => {
    state.activeItem = it;
    const prevEl = document.getElementById('mdInspPreview');
    const metaEl = document.getElementById('mdInspMeta');
    const bust = state.cacheBust ? ('?t=' + state.cacheBust) : '';
    if (prevEl) {
      prevEl.textContent = '';
      if (String(it.mime || '').startsWith('image/')) {
        const img = document.createElement('img');
        img.src = (it.url || '') + bust; img.alt = it.alt || '';
        prevEl.appendChild(img);
      } else {
        const b = document.createElement('span');
        b.className = 'fi-badge fi-badge--neutral'; b.textContent = 'فایل PDF';
        prevEl.appendChild(b);
      }
    }
    if (metaEl) {
      metaEl.textContent = '';
      const szTxt = Tools.formatBytes ? Tools.formatBytes(it.size) : ((Number(it.size || 0) / 1024).toFixed(1) + ' KB');
      const dim = (it.width && it.height) ? `${it.width}×${it.height}` : '—';
      [it.filename, szTxt, dim, it.webp_converted ? 'WebP بهینه' : it.mime].forEach((p) => {
        const s = document.createElement('span');
        s.className = 'fi-badge fi-badge--neutral'; s.textContent = String(p || '');
        metaEl.appendChild(s);
      });
    }
    if (inspFolderSel) inspFolderSel.value = it.folder || 'general';
    const altEl = document.getElementById('mdInspAlt');
    if (altEl) altEl.value = it.alt || '';
    const urlEl = document.getElementById('mdInspUrl');
    if (urlEl) urlEl.value = it.url || '';
    const openBtn = document.getElementById('mdInspOpenBtn');
    if (openBtn) openBtn.href = it.url || '#';
    const isTheme = String(it.id || '').startsWith('th_');
    const delBtn = document.getElementById('mdInspDeleteBtn');
    const themeNote = document.getElementById('mdInspThemeNote');
    if (delBtn) {
      delBtn.disabled = isTheme;
      delBtn.title = isTheme ? 'فایل‌های قالب قابل حذف نیستند' : '';
    }
    if (themeNote) themeNote.hidden = !isTheme;
    const usageEl = document.getElementById('mdInspUsage');
    if (usageEl) {
      usageEl.textContent = 'در حال اسکن کامل سایت…';
      fetch('/modules/media/api.php?action=usage&id=' + encodeURIComponent(it.id || ''))
        .then((r) => r.json())
        .then((j) => {
          if (state.activeItem?.id !== it.id) return;
          usageEl.textContent = '';
          const list = Array.isArray(j.usages) ? j.usages : [];
          if (!list.length) {
            const s = document.createElement('small');
            s.style.color = 'var(--fi-muted)';
            s.textContent = 'در محصولات، وبلاگ، کمپین‌ها، برگه‌ها، پارتشال‌ها و تنظیمات سایت ارجاعی پیدا نشد.';
            usageEl.appendChild(s);
            return;
          }
          list.forEach((u) => {
            const a = document.createElement('a');
            a.className = 'md-usage-chip';
            a.href = u.href || '#';
            a.textContent = (u.label ? u.label + ': ' : '') + (u.title || '');
            usageEl.appendChild(a);
          });
        })
        .catch(() => { if (usageEl) usageEl.textContent = 'خطا در بررسی محل‌های استفاده.'; });
    }
    window.FastilieUX?.openDrawer?.('mediaInspector');
  };

  const renderItems = () => {
    if (!container) return;
    container.className = state.view === 'list' ? 'md-list' : 'md-grid';
    container.textContent = '';
    const labels = folderLabelMap();
    const bust = state.cacheBust ? ('?t=' + state.cacheBust) : '';

    if (!state.items.length) {
      const empty = document.createElement('div');
      empty.className = 'fi-empty'; empty.style.gridColumn = '1 / -1';
      const b = document.createElement('b'); b.textContent = 'فایلی در این بخش پیدا نشد';
      const p = document.createElement('p'); p.textContent = 'فیلترها را تغییر دهید یا فایل جدیدی اینجا بکشید و رها کنید.';
      empty.append(b, p);
      container.appendChild(empty);
      syncBulkBar();
      return;
    }

    state.items.forEach((it) => {
      const card = document.createElement('article');
      card.className = 'md-card' + (state.selected.has(it.id) ? ' is-selected' : '');

      const chk = document.createElement('input');
      chk.type = 'checkbox'; chk.className = 'md-card-chk'; chk.checked = state.selected.has(it.id);
      chk.setAttribute('aria-label', 'انتخاب فایل');
      chk.addEventListener('change', (e) => {
        e.stopPropagation();
        if (chk.checked) state.selected.add(it.id); else state.selected.delete(it.id);
        card.classList.toggle('is-selected', chk.checked);
        syncBulkBar();
      });

      const folderLabel = labels[it.folder || 'general'] || (it.folder || 'عمومی');
      const sizeText = Tools.formatBytes ? Tools.formatBytes(it.size) : ((Number(it.size || 0) / 1024).toFixed(1) + ' KB');

      const thumb = document.createElement('div');
      thumb.className = 'md-thumb';
      thumb.addEventListener('click', () => openInspector(it));
      const thumbBadge = document.createElement('span');
      thumbBadge.className = 'md-thumb-badge';
      thumbBadge.textContent = folderLabel;
      thumb.appendChild(thumbBadge);
      if (String(it.mime || '').startsWith('image/')) {
        const img = document.createElement('img');
        const isSvg = String(it.mime || '').includes('svg') || String(it.filename || '').toLowerCase().endsWith('.svg');
        if (isSvg) img.className = 'is-svg';
        img.src = (it.thumb_url || it.url) + bust; img.alt = it.alt || ''; img.loading = 'lazy';
        thumb.appendChild(img);
      } else {
        const pdf = document.createElement('span');
        pdf.className = 'md-thumb-ext'; pdf.textContent = 'PDF';
        thumb.appendChild(pdf);
      }

      const body = document.createElement('div');
      body.className = 'md-body';

      const infoWrap = document.createElement('div');
      infoWrap.className = 'md-info-wrap';
      const headLine = document.createElement('div');
      headLine.className = 'md-head-line';
      const nameRow = document.createElement('div');
      nameRow.className = 'md-name'; nameRow.dir = 'ltr'; nameRow.title = it.filename || ''; nameRow.textContent = it.filename || '';
      const fPillInline = document.createElement('span');
      fPillInline.className = 'md-folder-pill-sm md-only-list';
      fPillInline.textContent = folderLabel;
      headLine.append(nameRow, fPillInline);

      const metaRow = document.createElement('div');
      metaRow.className = 'md-meta-row';
      const sz = document.createElement('small');
      sz.dir = 'ltr';
      sz.textContent = sizeText;
      const fPillGrid = document.createElement('span');
      fPillGrid.className = 'md-folder-pill-sm md-only-grid';
      fPillGrid.textContent = folderLabel;
      metaRow.append(sz, fPillGrid);
      infoWrap.append(headLine, metaRow);

      const altQuick = document.createElement('input');
      altQuick.type = 'text'; altQuick.className = 'md-alt-inline';
      altQuick.placeholder = 'افزودن متن Alt سریع…'; altQuick.value = it.alt || '';
      altQuick.setAttribute('aria-label', 'ویرایش سریع متن Alt');
      const saveQuickAlt = async () => {
        const nv = altQuick.value.trim();
        if (nv === (it.alt || '')) return;
        try { await apiPost({ action: 'update_alt', id: it.id, alt: nv }); it.alt = nv; showMsg('متن Alt ذخیره شد.'); }
        catch (err) { showMsg(err.message, true); }
      };
      altQuick.addEventListener('blur', saveQuickAlt);
      altQuick.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); altQuick.blur(); } });

      const actRow = document.createElement('div');
      actRow.className = 'md-card-actions';
      const copyBtn = document.createElement('button');
      copyBtn.type = 'button'; copyBtn.className = 'md-pill-act'; copyBtn.textContent = 'کپی لینک';
      copyBtn.addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(it.url || ''); showMsg('آدرس فایل کپی شد.'); }
        catch (_) { showMsg('آدرس: ' + (it.url || '')); }
      });
      const detBtn = document.createElement('button');
      detBtn.type = 'button'; detBtn.className = 'md-pill-act'; detBtn.textContent = 'جزئیات';
      detBtn.addEventListener('click', () => openInspector(it));
      actRow.append(copyBtn, detBtn);

      body.append(infoWrap, altQuick, actRow);
      card.append(chk, thumb, body);
      container.appendChild(card);
    });
    syncBulkBar();
  };

  async function loadMedia() {
    const params = new URLSearchParams({
      folder: state.folder === 'all' ? '' : state.folder, q: state.q, type: state.type,
      sort: state.sort, page: String(state.page), per_page: String(state.perPage),
    });
    try {
      if (container && (!state.items || !state.items.length)) {
        container.className = state.view === 'list' ? 'md-list' : 'md-grid';
        container.textContent = '';
        for (let i = 0; i < 8; i++) {
          const card = document.createElement('div');
          card.className = 'fi-skeleton-card';
          card.setAttribute('aria-hidden', 'true');
          const thumb = document.createElement('div');
          thumb.className = 'fi-skeleton';
          thumb.style.height = state.view === 'list' ? '44px' : '110px';
          thumb.style.marginBottom = '10px';
          const l1 = document.createElement('div');
          l1.className = 'fi-skeleton fi-skeleton-line fi-skeleton-line--lg';
          const l2 = document.createElement('div');
          l2.className = 'fi-skeleton fi-skeleton-line fi-skeleton-line--sm';
          card.append(thumb, l1, l2);
          container.appendChild(card);
        }
      }
      const r = await fetch('/modules/media/api.php?' + params.toString());
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.message || 'خطا در بارگذاری رسانه');
      state.items = Array.isArray(j.items) ? j.items : [];
      state.folders = Array.isArray(j.folders) ? j.folders : [];
      state.totalPages = Math.max(1, Number(j.total_pages || 1));
      if (totalBadge) totalBadge.textContent = Number(j.total || 0).toLocaleString('fa-IR') + ' فایل';
      if (j.storage) {
        const sb = document.getElementById('mdStorageBytes');
        const sf = document.getElementById('mdStorageFiles');
        const bar = document.getElementById('mdStorageBar');
        const bytes = Number(j.storage.total_bytes || 0);
        if (sb && Tools.formatBytes) sb.textContent = Tools.formatBytes(bytes) + ' / 5 GB';
        if (sf) sf.textContent = Number(j.storage.total_files || 0).toLocaleString('fa-IR') + ' فایل در کتابخانه رسانه';
        if (bar) {
          const pct = bytes > 0 ? Math.min(100, Math.max(2, (bytes / (5 * 1024 * 1024 * 1024)) * 100)) : 0;
          bar.style.width = pct.toFixed(2) + '%';
        }
      }
      if (pager) pager.hidden = state.totalPages <= 1;
      if (pageInfo) pageInfo.textContent = `صفحه ${state.page.toLocaleString('fa-IR')} از ${state.totalPages.toLocaleString('fa-IR')}`;
      if (prevBtn) prevBtn.disabled = state.page <= 1;
      if (nextBtn) nextBtn.disabled = state.page >= state.totalPages;
      if (Tools.renderPageNumbers) Tools.renderPageNumbers(pageNums, state.page, state.totalPages, (p) => { state.page = p; loadMedia(); });
      renderFolders();
      renderItems();
    } catch (err) { showMsg(err.message || 'خطا در ارتباط با سرور', true); }
  }

  const syncAltMultiState = (count) => {
    if (!altInp) return;
    const isMulti = count > 1;
    altInp.disabled = isMulti;
    if (isMulti) { altInp.value = ''; altInp.placeholder = 'در آپلود چندفایلی غیرفعال است (ویرایش Alt روی هر کارت)'; }
    else altInp.placeholder = 'متن سئو (Alt — فقط برای آپلود تک‌فایل)';
    if (dzStatus) {
      dzStatus.textContent = count > 0
        ? `${count.toLocaleString('fa-IR')} فایل آماده آپلود است`
        : 'پشتیبانی از JPG، PNG، WebP، GIF و PDF (حداکثر ۱۰ مگابایت) — تشخیص خودکار فایل تکراری فعال است';
    }
  };

  const ALLOWED_EXT = new Set(['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf']);
  const ALLOWED_MIME = new Set(['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf']);
  const MAX_FILE_BYTES = 10 * 1024 * 1024;

  const validateMediaFiles = (rawFiles) => {
    const valid = [], badType = [], badSize = [];
    for (const f of rawFiles) {
      const ext = String(f.name || '').split('.').pop().toLowerCase();
      const mime = String(f.type || '').toLowerCase();
      if (!ALLOWED_EXT.has(ext) || (mime && !ALLOWED_MIME.has(mime))) { badType.push(f.name); continue; }
      if (f.size > MAX_FILE_BYTES) { badSize.push(f.name); continue; }
      valid.push(f);
    }
    return { valid, badType, badSize };
  };

  async function uploadBatch(rawFiles) {
    if (!rawFiles.length) { showMsg('ابتدا یک یا چند فایل انتخاب کنید.', true); return; }
    const { valid: files, badType, badSize } = validateMediaFiles(rawFiles);
    if (badType.length || badSize.length) {
      const errs = [];
      if (badType.length) errs.push(`فرمت غیرمجاز (${badType.slice(0, 3).join('، ')}) — فقط JPG، PNG، WebP، GIF و PDF مجاز است`);
      if (badSize.length) errs.push(`حجم بیش از ۱۰ مگابایت (${badSize.slice(0, 3).join('، ')})`);
      showMsg(errs.join(' · '), true);
      if (!files.length) {
        const inp = document.getElementById('mdFileInput');
        if (inp) inp.value = '';
        state.pendingFiles = [];
        syncAltMultiState(0);
        return;
      }
    }
    const btn = document.getElementById('mdUploadBtn');
    const folder = uploadFolderSel?.value || (state.folder !== 'all' ? state.folder : 'general');
    const alt = files.length === 1 ? (altInp?.value || '') : '';
    const webp = document.getElementById('mdWebpCheck')?.checked ? '1' : '0';
    if (btn) btn.disabled = true;
    let okCnt = 0, dupCnt = 0, wasCancelled = false;
    try {
      const progSlot = document.getElementById('mdUploadProgress');
      let idx = 0;
      for (const file of files) {
        idx++;
        const fd = new FormData();
        fd.append('action', 'upload'); fd.append('file', file); fd.append('alt', alt);
        fd.append('convert_webp', webp); fd.append('folder', folder); fd.append('dedup', '1');
        const lbl = `آپلود فایل ${idx.toLocaleString('fa-IR')} از ${files.length.toLocaleString('fa-IR')}: ${file.name}`;
        const j = window.FastilieWidgets?.upload
          ? await window.FastilieWidgets.upload('/modules/media/api.php', fd, { csrf, container: progSlot, label: lbl, cancellable: true })
          : await (async () => { const r = await fetch('/modules/media/api.php', { method: 'POST', headers: { 'X-CSRF-Token': csrf }, body: fd }); const d = await r.json(); if (!r.ok || !d.ok) throw new Error(d.message || d.error || 'آپلود ناموفق بود'); return d; })();
        if (j.duplicate) dupCnt++; else okCnt++;
      }
    } catch (err) {
      if (err && err.aborted) { wasCancelled = true; }
      else { showMsg(err.message, true); }
    } finally {
      const inp = document.getElementById('mdFileInput');
      if (inp) inp.value = '';
      state.pendingFiles = [];
      syncAltMultiState(0);
      if (btn) btn.disabled = false;
      if (wasCancelled) {
        showMsg(okCnt > 0 ? `آپلود لغو شد (${okCnt.toLocaleString('fa-IR')} فایل قبلی ذخیره شد).` : 'آپلود لغو شد.');
      } else if (okCnt > 0 || dupCnt > 0) {
        const parts = [];
        if (okCnt > 0) parts.push(`${okCnt.toLocaleString('fa-IR')} فایل جدید آپلود شد`);
        if (dupCnt > 0) parts.push(`${dupCnt.toLocaleString('fa-IR')} فایل تکراری بود و از نسخه موجود استفاده شد`);
        showMsg(parts.join(' — '));
      }
      if (okCnt > 0 || dupCnt > 0) { state.page = 1; loadMedia(); }
    }
  }

  let searchTimer = null;
  searchInp?.addEventListener('input', () => { clearTimeout(searchTimer); searchTimer = setTimeout(() => { state.q = searchInp.value.trim(); state.page = 1; loadMedia(); }, 220); });
  typeSel?.addEventListener('click', (e) => { const btn = e.target.closest('[data-type]'); if (!btn) return; typeSel.querySelectorAll('[data-type]').forEach((b) => b.classList.toggle('active', b === btn)); state.type = btn.dataset.type || ''; state.page = 1; loadMedia(); });
  sortSel?.addEventListener('change', () => { state.sort = sortSel.value; state.page = 1; loadMedia(); });
  prevBtn?.addEventListener('click', () => { if (state.page > 1) { state.page--; loadMedia(); } });
  nextBtn?.addEventListener('click', () => { if (state.page < state.totalPages) { state.page++; loadMedia(); } });

  document.querySelectorAll('#mdViewSwitch [data-view]').forEach((b) => {
    b.classList.toggle('active', b.dataset.view === state.view);
    b.addEventListener('click', () => {
      state.view = b.dataset.view === 'list' ? 'list' : 'grid';
      localStorage.setItem('fi_media_view', state.view);
      document.querySelectorAll('#mdViewSwitch [data-view]').forEach((x) => x.classList.toggle('active', x === b));
      renderItems();
    });
  });

  selectAllChk?.addEventListener('change', () => {
    state.items.forEach((it) => { if (selectAllChk.checked) state.selected.add(it.id); else state.selected.delete(it.id); });
    renderItems();
  });

  document.getElementById('mdBulkMoveBtn')?.addEventListener('click', async () => {
    const ids = Array.from(state.selected);
    if (!ids.length) return;
    try { const j = await apiPost({ action: 'move', ids, folder: bulkFolderSel?.value || 'general' }); state.selected.clear(); showMsg(j.message); loadMedia(); }
    catch (err) { showMsg(err.message, true); }
  });

  document.getElementById('mdBulkDeleteBtn')?.addEventListener('click', async () => {
    const ids = Array.from(state.selected);
    if (!ids.length) return;
    const ok = await Tools.confirmDeleteWithUsage(ids, apiPost);
    if (!ok) return;
    try { const j = await apiPost({ action: 'bulk_delete', ids, force: 1 }); state.selected.clear(); showMsg(j.message); loadMedia(); }
    catch (err) { showMsg(err.message, true); }
  });

  document.getElementById('mdNewFolderBtn')?.addEventListener('click', async () => {
    const name = await Tools.promptTextModal('ساخت پوشه جدید رسانه', 'مثلاً کاتالوگ‌ها یا لوگوها…', '', 'ساخت پوشه');
    if (!name) return;
    try { const j = await apiPost({ action: 'create_folder', label: name }); showMsg(j.message); loadMedia(); }
    catch (err) { showMsg(err.message, true); }
  });

  document.getElementById('mdAutoOrganizeBtn')?.addEventListener('click', async (e) => {
    const btn = e.currentTarget; btn.disabled = true;
    try { const j = await apiPost({ action: 'auto_organize' }); showMsg(j.message); loadMedia(); }
    catch (err) { showMsg(err.message, true); } finally { btn.disabled = false; }
  });

  const fileInp = document.getElementById('mdFileInput');
  fileInp?.addEventListener('change', () => {
    const picked = fileInp.files ? Array.from(fileInp.files) : [];
    state.pendingFiles = picked;
    syncAltMultiState(picked.length);
    if (picked.length) uploadBatch(picked);
  });
  if (Tools.bindDropzoneAndPaste) {
    Tools.bindDropzoneAndPaste(document.getElementById('mdDropzone'), fileInp, (files, autoStart) => {
      state.pendingFiles = files; syncAltMultiState(files.length);
      if (autoStart) uploadBatch(files);
    });
  }
  if (document.getElementById('mediaUploadForm')) document.getElementById('mediaUploadForm').addEventListener('submit', (ev) => {
    ev.preventDefault();
    const files = state.pendingFiles.length ? state.pendingFiles : (fileInp?.files ? Array.from(fileInp.files) : []);
    if (!files.length && fileInp) { fileInp.click(); return; }
    uploadBatch(files);
  });

  document.getElementById('mdCloseInspector')?.addEventListener('click', () => window.FastilieUX?.closeDrawer?.('mediaInspector'));
  document.getElementById('mdInspCopyBtn')?.addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(state.activeItem?.url || ''); showMsg('آدرس کپی شد.'); } catch (_) {}
  });
  document.getElementById('mdInspSaveBtn')?.addEventListener('click', async () => {
    if (!state.activeItem) return;
    try {
      await apiPost({ action: 'update_alt', id: state.activeItem.id, alt: document.getElementById('mdInspAlt')?.value || '', folder: inspFolderSel?.value || 'general' });
      showMsg('تغییرات ذخیره شد.'); window.FastilieUX?.closeDrawer?.('mediaInspector'); loadMedia();
    } catch (err) { showMsg(err.message, true); }
  });
  document.getElementById('mdInspReplaceBtn')?.addEventListener('click', () => document.getElementById('mdReplaceInput')?.click());
  document.getElementById('mdReplaceInput')?.addEventListener('change', async (e) => {
    const file = e.target.files && e.target.files[0];
    if (!file || !state.activeItem) return;
    const fd = new FormData();
    fd.append('action', 'replace'); fd.append('id', state.activeItem.id); fd.append('file', file);
    try {
      const r = await fetch('/modules/media/api.php', { method: 'POST', headers: { 'X-CSRF-Token': csrf }, body: fd });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'جایگزینی ناموفق بود');
      state.cacheBust = Date.now();
      showMsg(j.message || 'فایل جایگزین شد.');
      if (j.item) openInspector(j.item);
      loadMedia();
    } catch (err) { showMsg(err.message, true); }
    finally { e.target.value = ''; }
  });
  document.getElementById('mdInspDeleteBtn')?.addEventListener('click', async () => {
    if (!state.activeItem) return;
    const ok = await Tools.confirmDeleteWithUsage([state.activeItem.id], apiPost);
    if (!ok) return;
    try {
      await apiPost({ action: 'delete', id: state.activeItem.id, force: 1 });
      showMsg('فایل حذف شد.'); window.FastilieUX?.closeDrawer?.('mediaInspector'); loadMedia();
    } catch (err) { showMsg(err.message, true); }
  });

  loadMedia();
})();
