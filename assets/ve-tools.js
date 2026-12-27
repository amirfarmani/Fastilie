/* Fastilie Visual Editor — Undo/Redo, Media Picker, Filter & Link Highlight Tools */
(() => {
  const MAX_HISTORY = 40;
  const undoStack = [];
  const redoStack = [];
  let highlightLinks = false;
  let filterKind = 'all';
  let searchTerm = '';

  const NOISE_TEXT = new Set([
    'رفتن به محتوا', 'پرش به محتوا', 'skip to content', 'skip to main content',
    '×', '✕', '✖', '•', '·', '›', '‹', '»', '«', '|', '/', '—', '–', '-', '+', '…',
  ]);

  const isNoiseItem = (item, isDirty) => {
    if (!item || isDirty) return false;
    if (item.kind === 'image') return false;
    const raw = String(item.label || item.value || '').trim();
    const low = raw.toLowerCase();
    if (!raw || NOISE_TEXT.has(low)) return true;
    if (raw.length <= 1 && !/[a-zA-Z0-9\u0600-\u06FF]/.test(raw)) return true;
    if (item.kind === 'link' && /^#(main|content|top)?$/i.test(String(item.value || '').trim()) && NOISE_TEXT.has(low)) return true;
    return false;
  };

  const syncHistoryBtns = () => {
    const uBtn = document.getElementById('veUndoBtn');
    const rBtn = document.getElementById('veRedoBtn');
    if (uBtn) uBtn.disabled = undoStack.length === 0;
    if (rBtn) rBtn.disabled = redoStack.length === 0;
  };

  const pushHistory = (entry) => {
    if (!entry || entry.prev === entry.next) return;
    const top = undoStack[undoStack.length - 1];
    if (top && top.key === entry.key && top.kind === entry.kind && (Date.now() - top.ts) < 900) {
      top.next = entry.next;
      top.ts = Date.now();
    } else {
      undoStack.push({ ...entry, ts: Date.now() });
      if (undoStack.length > MAX_HISTORY) undoStack.shift();
    }
    redoStack.length = 0;
    syncHistoryBtns();
  };

  const clearHistory = () => {
    undoStack.length = 0;
    redoStack.length = 0;
    syncHistoryBtns();
  };

  const popUndo = () => {
    const e = undoStack.pop();
    if (!e) return null;
    redoStack.push(e);
    syncHistoryBtns();
    return e;
  };

  const popRedo = () => {
    const e = redoStack.pop();
    if (!e) return null;
    undoStack.push(e);
    syncHistoryBtns();
    return e;
  };

  const matchesFilter = (item) => {
    const effKind = item.kind === 'image' ? 'image' : ((item.kind === 'link' || item._linkItem) ? 'link' : 'text');
    if (filterKind !== 'all' && effKind !== filterKind) return false;
    if (!searchTerm) return true;
    const hay = [item.label, item.value, item._linkItem?.value, item.key].filter(Boolean).join(' ').toLowerCase();
    return hay.includes(searchTerm);
  };

  const applyLinkHighlight = (doc, activeRegion, getNodeRegion, interactMode) => {
    if (!doc || !doc.body) return;
    doc.querySelectorAll('.fi-ve-link-hl').forEach((n) => n.classList.remove('fi-ve-link-hl'));
    if (!highlightLinks || interactMode || activeRegion === 'seo') return;
    doc.querySelectorAll('a[href]').forEach((a) => {
      if (a.closest('#fi-maint-admin-bar') || a.closest('.fi-ve-region-hide')) return;
      if (getNodeRegion(a) === activeRegion) a.classList.add('fi-ve-link-hl');
    });
  };

  const uploadWithProgress = (url, fd, csrf, onProgress) => new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', url, true);
    if (csrf) xhr.setRequestHeader('X-CSRF-Token', csrf);
    xhr.upload.onprogress = (ev) => {
      if (ev.lengthComputable && ev.total > 0) {
        onProgress(Math.min(99, Math.round((ev.loaded / ev.total) * 100)));
      }
    };
    xhr.onload = () => {
      let j = null;
      try { j = JSON.parse(xhr.responseText || '{}'); } catch (_) {}
      if (xhr.status >= 200 && xhr.status < 300 && j && j.ok) {
        onProgress(100);
        resolve(j);
      } else {
        reject(new Error((j && (j.message || j.error)) || 'آپلود تصویر ناموفق بود'));
      }
    };
    xhr.onerror = () => reject(new Error('خطا در ارتباط با سرور هنگام آپلود'));
    xhr.send(fd);
  });

  const renderImageControls = (container, item, initialUrl, ctx) => {
    const prevUrlBeforeUpload = initialUrl || '';

    const preview = document.createElement('img');
    preview.className = 've-img-preview';
    preview.alt = item.label || '';
    preview.src = initialUrl || '';
    preview.style.display = initialUrl ? 'block' : 'none';
    container.appendChild(preview);

    const row = document.createElement('div');
    row.className = 've-img-actions';

    const pickBtn = document.createElement('button');
    pickBtn.type = 'button';
    pickBtn.className = 've-btn primary';
    pickBtn.textContent = 'انتخاب از کتابخانه رسانه';

    const upBtn = document.createElement('button');
    upBtn.type = 'button';
    upBtn.className = 've-btn';
    upBtn.textContent = 'آپلود تصویر جدید';

    const fileInp = document.createElement('input');
    fileInp.type = 'file';
    fileInp.accept = 'image/jpeg,image/png,image/webp,image/gif';
    fileInp.hidden = true;

    row.append(pickBtn, upBtn, fileInp);
    container.appendChild(row);

    // Inline upload progress bar directly below image buttons
    const progWrap = document.createElement('div');
    progWrap.className = 've-up-prog';
    progWrap.hidden = true;
    const progHd = document.createElement('div');
    progHd.className = 've-up-prog-hd';
    const progLbl = document.createElement('span');
    progLbl.textContent = 'در حال آپلود تصویر…';
    const progPct = document.createElement('span');
    progPct.textContent = '۰٪';
    progHd.append(progLbl, progPct);
    const progTrack = document.createElement('div');
    progTrack.className = 've-up-prog-track';
    const progFill = document.createElement('div');
    progFill.className = 've-up-prog-fill';
    progTrack.appendChild(progFill);
    progWrap.append(progHd, progTrack);
    container.appendChild(progWrap);

    // Inline final confirmation box after upload
    const confirmBox = document.createElement('div');
    confirmBox.className = 've-img-confirm';
    confirmBox.hidden = true;
    const confirmTxt = document.createElement('div');
    confirmTxt.textContent = 'تصویر آپلود و روی صفحه پیش‌نمایش شد. برای اعمال نهایی روی سایت تأیید کنید:';
    const confirmActs = document.createElement('div');
    confirmActs.className = 've-img-confirm-acts';
    const confirmSaveBtn = document.createElement('button');
    confirmSaveBtn.type = 'button';
    confirmSaveBtn.className = 've-btn primary sm';
    confirmSaveBtn.textContent = 'تأیید و ذخیره نهایی تصویر';
    const confirmCancelBtn = document.createElement('button');
    confirmCancelBtn.type = 'button';
    confirmCancelBtn.className = 've-btn sm';
    confirmCancelBtn.textContent = 'انصراف';
    confirmActs.append(confirmSaveBtn, confirmCancelBtn);
    confirmBox.append(confirmTxt, confirmActs);
    container.appendChild(confirmBox);

    const tray = document.createElement('div');
    tray.className = 've-media-tray';
    tray.hidden = true;
    container.appendChild(tray);

    const det = document.createElement('details');
    det.className = 've-adv-url';
    const sum = document.createElement('summary');
    sum.textContent = 'ویرایش دستی آدرس تصویر (پیشرفته)';
    const lbl = document.createElement('label');
    lbl.textContent = 'نشانی تصویر (URL یا مسیر لوکال)';
    const inp = document.createElement('input');
    inp.type = 'text';
    inp.dir = 'ltr';
    inp.value = initialUrl || '';
    lbl.appendChild(inp);
    det.append(sum, lbl);
    container.appendChild(det);

    const applyUrl = (url, saveDirect = false) => {
      inp.value = url;
      preview.src = url || '';
      preview.style.display = url ? 'block' : 'none';
      ctx.onImageChange(url, saveDirect);
    };

    inp.addEventListener('input', () => applyUrl(inp.value, false));
    upBtn.addEventListener('click', () => fileInp.click());

    confirmSaveBtn.addEventListener('click', () => {
      confirmBox.hidden = true;
      if (ctx.onConfirmSave) ctx.onConfirmSave();
    });
    confirmCancelBtn.addEventListener('click', () => {
      confirmBox.hidden = true;
      applyUrl(prevUrlBeforeUpload, false);
    });

    fileInp.addEventListener('change', async () => {
      const file = fileInp.files?.[0];
      if (!file) return;
      confirmBox.hidden = true;
      progWrap.hidden = false;
      progLbl.textContent = 'در حال آپلود تصویر…';
      progPct.textContent = '۰٪';
      progFill.style.width = '0%';
      upBtn.disabled = true;
      pickBtn.disabled = true;
      try {
        const fd = new FormData();
        fd.append('action', 'upload');
        fd.append('folder', 'pages');
        fd.append('file', file);
        const j = await uploadWithProgress('/modules/media/api.php', fd, ctx.csrf, (pct) => {
          progFill.style.width = pct + '%';
          progPct.textContent = pct.toLocaleString('fa-IR') + '٪';
          if (pct >= 100) progLbl.textContent = 'آپلود کامل شد';
        });
        const newUrl = (j && (j.url || (j.item && j.item.url))) || '';
        if (!newUrl) throw new Error('نشانی تصویر از سرور دریافت نشد');
        applyUrl(newUrl, false);
        setTimeout(() => { progWrap.hidden = true; }, 450);
        confirmBox.hidden = false;
      } catch (err) {
        progWrap.hidden = true;
        ctx.showToast(err.message || 'خطا در آپلود تصویر', true);
      } finally {
        upBtn.disabled = false;
        pickBtn.disabled = false;
        fileInp.value = '';
      }
    });

    pickBtn.addEventListener('click', async () => {
      if (!tray.hidden) { tray.hidden = true; return; }
      tray.hidden = false;
      tray.replaceChildren();
      const msg = document.createElement('small');
      msg.className = 've-media-msg';
      msg.textContent = 'در حال بارگذاری تصاویر رسانه…';
      tray.appendChild(msg);
      try {
        const r = await fetch('/modules/media/api.php?type=image&per_page=24');
        const j = await r.json();
        const items = (j.items || []).filter((it) => it && it.url);
        tray.replaceChildren();
        if (!items.length) {
          const empty = document.createElement('small');
          empty.className = 've-media-msg';
          empty.textContent = 'تصویری در کتابخانه رسانه نیست؛ از دکمه «آپلود تصویر جدید» استفاده کنید.';
          tray.appendChild(empty);
          return;
        }
        items.slice(0, 24).forEach((it) => {
          const b = document.createElement('button');
          b.type = 'button';
          b.className = 've-media-thumb';
          b.title = it.alt || it.filename || '';
          const img = document.createElement('img');
          img.src = it.url;
          img.alt = it.alt || '';
          b.appendChild(img);
          b.addEventListener('click', () => {
            applyUrl(it.url, false);
            tray.hidden = true;
            confirmTxt.textContent = 'تصویر انتخاب و روی صفحه پیش‌نمایش شد. برای اعمال نهایی روی سایت تأیید کنید:';
            confirmBox.hidden = false;
          });
          tray.appendChild(b);
        });
      } catch (_) {
        tray.replaceChildren();
        const err = document.createElement('small');
        err.className = 've-media-msg err';
        err.textContent = 'خطا در دریافت کتابخانه رسانه';
        tray.appendChild(err);
      }
    });
  };

  const initToolbar = (hooks) => {
    const uBtn = document.getElementById('veUndoBtn');
    const rBtn = document.getElementById('veRedoBtn');
    const searchInp = document.getElementById('veItemSearch');
    const hlBtn = document.getElementById('veLinkHighlightBtn');

    uBtn?.addEventListener('click', () => hooks.onUndo());
    rBtn?.addEventListener('click', () => hooks.onRedo());

    document.querySelectorAll('#veTypeFilters [data-fkind]').forEach((btn) => {
      btn.addEventListener('click', () => {
        filterKind = btn.dataset.fkind || 'all';
        document.querySelectorAll('#veTypeFilters [data-fkind]').forEach((b) => b.classList.toggle('active', b === btn));
        hooks.onFilterChange();
      });
    });

    searchInp?.addEventListener('input', () => {
      searchTerm = (searchInp.value || '').trim().toLowerCase();
      hooks.onFilterChange();
    });

    hlBtn?.addEventListener('click', () => {
      highlightLinks = !highlightLinks;
      hlBtn.classList.toggle('active', highlightLinks);
      hlBtn.setAttribute('aria-pressed', highlightLinks ? 'true' : 'false');
      hooks.onLinkHighlightToggle();
    });

    document.addEventListener('keydown', (e) => {
      if (!(e.ctrlKey || e.metaKey) || e.altKey) return;
      const tag = (e.target && e.target.tagName) || '';
      if (tag === 'INPUT' || tag === 'TEXTAREA') return;
      const k = e.key.toLowerCase();
      if (k === 'z' && !e.shiftKey) { e.preventDefault(); hooks.onUndo(); }
      else if (k === 'y' || (k === 'z' && e.shiftKey)) { e.preventDefault(); hooks.onRedo(); }
    });

    syncHistoryBtns();
  };

  window.FastilieVeTools = {
    isNoiseItem,
    matchesFilter,
    pushHistory,
    popUndo,
    popRedo,
    clearHistory,
    applyLinkHighlight,
    renderImageControls,
    initToolbar,
  };
})();
