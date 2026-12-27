/* Fastilie Media Hub v2 Helper Tools (Modals, Dropzone+Paste, Delete Usage Guard & Numbered Pagination) */
(() => {
  'use strict';

  const formatBytes = (bytes) => {
    const b = Math.max(0, Number(bytes || 0));
    if (b >= 1073741824) return (b / 1073741824).toFixed(2) + ' GB';
    if (b >= 1048576) return (b / 1048576).toFixed(2) + ' MB';
    return (b / 1024).toFixed(1) + ' KB';
  };

  /** Accessible RTL text-input modal replacing native window.prompt (zero innerHTML). */
  const promptTextModal = (title, placeholder = '', defaultValue = '', confirmText = 'ذخیره') => new Promise((resolve) => {
    const ov = document.createElement('div');
    ov.className = 'fi-confirm-overlay';
    const card = document.createElement('div');
    card.className = 'fi-confirm-card';
    card.setAttribute('role', 'dialog');
    card.setAttribute('aria-modal', 'true');
    const h3 = document.createElement('h3');
    h3.textContent = title || 'ورود عنوان';
    const inp = document.createElement('input');
    inp.type = 'text';
    inp.className = 'fi-input';
    inp.placeholder = placeholder;
    inp.value = defaultValue;
    inp.style.marginBottom = '14px';
    const acts = document.createElement('div');
    acts.className = 'fi-confirm-actions';
    const cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.className = 'fi-btn fi-btn--secondary';
    cancelBtn.textContent = 'انصراف';
    const okBtn = document.createElement('button');
    okBtn.type = 'button';
    okBtn.className = 'fi-btn fi-btn--primary';
    okBtn.textContent = confirmText;
    acts.append(cancelBtn, okBtn);
    card.append(h3, inp, acts);
    ov.appendChild(card);

    const done = (val) => { document.removeEventListener('keydown', onKey); ov.remove(); resolve(val); };
    const onKey = (e) => {
      if (e.key === 'Escape') done(null);
      else if (e.key === 'Enter') { e.preventDefault(); done(inp.value.trim() || null); }
    };
    ov.addEventListener('click', (e) => { if (e.target === ov) done(null); });
    cancelBtn.addEventListener('click', () => done(null));
    okBtn.addEventListener('click', () => done(inp.value.trim() || null));
    document.addEventListener('keydown', onKey);
    document.body.appendChild(ov);
    inp.focus();
    inp.select();
  });

  /** Check live usage across all 8 site sources before confirming single or bulk delete. */
  const confirmDeleteWithUsage = async (ids, apiPost) => {
    let msg = ids.length > 1
      ? `${ids.length.toLocaleString('fa-IR')} فایل انتخاب‌شده برای همیشه حذف شوند؟`
      : 'این فایل برای همیشه حذف شود؟';
    let confirmLabel = ids.length > 1 ? 'حذف گروهی' : 'حذف فایل';
    try {
      const chk = await apiPost({ action: 'check_usage', ids });
      const inUse = Array.isArray(chk.items) ? chk.items : [];
      if (inUse.length > 0) {
        const samples = inUse.slice(0, 3).map((x) => {
          const firstRef = (x.usages && x.usages[0]) ? `${x.usages[0].label}: ${x.usages[0].title}` : `${x.count} ارجاع`;
          return `«${x.filename}» (${firstRef})`;
        }).join('، ');
        msg = `هشدار جدی: ${inUse.length.toLocaleString('fa-IR')} فایل در سایت زنده در حال استفاده است (${samples}). با حذف آن، تصاویر یا لینک‌ها در سایت می‌شکنند! آیا مطمئن هستید؟`;
        confirmLabel = 'بله، با آگاهی حذف شود';
      }
    } catch (_) {}
    if (window.FastilieUX?.confirm) {
      return window.FastilieUX.confirm(msg, { confirmText: confirmLabel, danger: true });
    }
    return confirm(msg);
  };

  /** Bind drag-and-drop zone + global Ctrl+V clipboard image paste. */
  const bindDropzoneAndPaste = (dzEl, fileInp, onFiles) => {
    if (!dzEl || !fileInp) return;
    dzEl.addEventListener('click', () => fileInp.click());
    dzEl.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fileInp.click(); }
    });
    ['dragenter', 'dragover'].forEach((ev) => dzEl.addEventListener(ev, (e) => {
      e.preventDefault();
      dzEl.classList.add('is-drag');
    }));
    ['dragleave', 'drop'].forEach((ev) => dzEl.addEventListener(ev, (e) => {
      e.preventDefault();
      dzEl.classList.remove('is-drag');
    }));
    dzEl.addEventListener('drop', (e) => {
      const list = e.dataTransfer?.files ? Array.from(e.dataTransfer.files) : [];
      if (list.length) onFiles(list, true);
    });
    document.addEventListener('paste', (e) => {
      const tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
      if (tag === 'input' || tag === 'textarea') return;
      const items = e.clipboardData?.items ? Array.from(e.clipboardData.items) : [];
      const imgs = [];
      items.forEach((it) => {
        if (it.kind === 'file' && String(it.type || '').startsWith('image/')) {
          const f = it.getAsFile();
          if (f) {
            const ext = (f.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
            imgs.push(new File([f], `paste-${Date.now()}.${ext}`, { type: f.type }));
          }
        }
      });
      if (imgs.length) onFiles(imgs, true);
    });
  };

  /** Render numbered pagination buttons with smart ellipsis. */
  const renderPageNumbers = (wrapEl, page, totalPages, onPage) => {
    if (!wrapEl) return;
    wrapEl.textContent = '';
    if (totalPages <= 1) return;
    const pages = new Set([1, totalPages, page - 1, page, page + 1]);
    const sorted = Array.from(pages).filter((p) => p >= 1 && p <= totalPages).sort((a, b) => a - b);
    let prev = 0;
    sorted.forEach((p) => {
      if (prev && p - prev > 1) {
        const dots = document.createElement('span');
        dots.className = 'md-page-dots';
        dots.textContent = '…';
        wrapEl.appendChild(dots);
      }
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'fi-btn fi-btn--sm ' + (p === page ? 'fi-btn--primary' : 'fi-btn--secondary');
      b.textContent = p.toLocaleString('fa-IR');
      b.disabled = p === page;
      b.addEventListener('click', () => onPage(p));
      wrapEl.appendChild(b);
      prev = p;
    });
  };

  window.FastilieMediaTools = { formatBytes, promptTextModal, confirmDeleteWithUsage, bindDropzoneAndPaste, renderPageNumbers };
})();
