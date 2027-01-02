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

  /* ===== 2. Visual WYSIWYG + Markdown-Compatible Editor ===== */
  const escapeHtml = (str) => String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const hasBlockHtml = (str) => /<(?:p|div|h[1-6]|ul|ol|li|blockquote|table|pre|section|article|figure|hr)\b/i.test(String(str || ''));
  const looksLikeMarkdown = (str) => {
    const s = String(str || '').trim();
    if (!s || hasBlockHtml(s)) return false;
    return /(^|\n)\s{0,3}(?:#{1,6}\s|[-*+]\s|\d+\.\s|>\s|```|\|.+\|)/.test(s)
      || /\*\*[^*\n]+\*\*/.test(s)
      || /!\[[^\]]*\]\([^)]+\)/.test(s)
      || /\[[^\]]+\]\((?:https?:\/\/|\/)[^)]+\)/.test(s);
  };
  const inlineMd = (line) => {
    let s = escapeHtml(line);
    s = s.replace(/`([^`\n]+)`/g, '<code>$1</code>');
    s = s.replace(/!\[([^\]]*)\]\(([^)\s]+)\)/g, (_, alt, url) => {
      const safe = /^(https?:\/\/|\/)/i.test(url) ? url : '';
      return safe ? `<img src="${safe}" alt="${alt}">` : '';
    });
    s = s.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, (_, txt, url) => {
      const safe = /^(https?:\/\/|\/|#|mailto:|tel:)/i.test(url) ? url : '#';
      return `<a href="${safe}">${txt}</a>`;
    });
    s = s.replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>');
    s = s.replace(/(^|[\s(])_([^_\n]+)_(?=[\s).,!?:;]|$)/g, '$1<em>$2</em>');
    s = s.replace(/(^|[\s(])\*([^*\n]+)\*(?=[\s).,!?:;]|$)/g, '$1<em>$2</em>');
    return s;
  };
  const mdToHtml = (raw) => {
    const srcText = String(raw || '').replace(/\r\n?/g, '\n').trim();
    if (!srcText) return '';
    if (hasBlockHtml(srcText)) return srcText;
    const lines = srcText.split('\n');
    const out = [];
    let i = 0;
    while (i < lines.length) {
      const ln = lines[i];
      if (!ln.trim()) { i++; continue; }
      // Fenced code block
      if (/^```/.test(ln.trim())) {
        const codeLines = [];
        i++;
        while (i < lines.length && !/^```/.test(lines[i].trim())) {
          codeLines.push(escapeHtml(lines[i]));
          i++;
        }
        i++;
        out.push('<pre><code>' + codeLines.join('\n') + '</code></pre>');
        continue;
      }
      // Headings
      const hm = ln.match(/^\s{0,3}(#{1,6})\s+(.+)$/);
      if (hm) {
        const lvl = Math.min(4, Math.max(2, hm[1].length));
        out.push(`<h${lvl}>${inlineMd(hm[2].trim())}</h${lvl}>`);
        i++;
        continue;
      }
      // Horizontal rule
      if (/^\s{0,3}(?:---+|\*\*\*+|___+)\s*$/.test(ln)) {
        out.push('<hr>');
        i++;
        continue;
      }
      // Table
      if (/^\s*\|.+\|\s*$/.test(ln) && i + 1 < lines.length && /^\s*\|[\s:|-]+\|\s*$/.test(lines[i + 1])) {
        const splitCells = (row) => row.trim().replace(/^\||\|$/g, '').split('|').map((c) => inlineMd(c.trim()));
        const headCells = splitCells(ln);
        i += 2;
        const bodyRows = [];
        while (i < lines.length && /^\s*\|.+\|\s*$/.test(lines[i])) {
          bodyRows.push(splitCells(lines[i]));
          i++;
        }
        let tbl = '<table><thead><tr>' + headCells.map((c) => `<th>${c}</th>`).join('') + '</tr></thead><tbody>';
        bodyRows.forEach((r) => { tbl += '<tr>' + r.map((c) => `<td>${c}</td>`).join('') + '</tr>'; });
        tbl += '</tbody></table>';
        out.push(tbl);
        continue;
      }
      // Blockquote
      if (/^\s*>\s?/.test(ln)) {
        const qLines = [];
        while (i < lines.length && /^\s*>\s?/.test(lines[i])) {
          qLines.push(inlineMd(lines[i].replace(/^\s*>\s?/, '')));
          i++;
        }
        out.push('<blockquote><p>' + qLines.join('<br>') + '</p></blockquote>');
        continue;
      }
      // Unordered list
      if (/^\s*[-*+]\s+/.test(ln)) {
        const items = [];
        while (i < lines.length && /^\s*[-*+]\s+/.test(lines[i])) {
          items.push('<li>' + inlineMd(lines[i].replace(/^\s*[-*+]\s+/, '').trim()) + '</li>');
          i++;
        }
        out.push('<ul>' + items.join('') + '</ul>');
        continue;
      }
      // Ordered list
      if (/^\s*\d+\.\s+/.test(ln)) {
        const items = [];
        while (i < lines.length && /^\s*\d+\.\s+/.test(lines[i])) {
          items.push('<li>' + inlineMd(lines[i].replace(/^\s*\d+\.\s+/, '').trim()) + '</li>');
          i++;
        }
        out.push('<ol>' + items.join('') + '</ol>');
        continue;
      }
      // Paragraph
      const pLines = [];
      while (i < lines.length && lines[i].trim() && !/^\s{0,3}(?:#{1,6}\s|[-*+]\s|\d+\.\s|>\s|```|\|.+\|)/.test(lines[i])) {
        pLines.push(inlineMd(lines[i].trim()));
        i++;
      }
      out.push('<p>' + pLines.join('<br>') + '</p>');
    }
    return out.join('\n');
  };
  const sanitizeEditorHtml = (html) => {
    const doc = new DOMParser().parseFromString('<div>' + String(html || '') + '</div>', 'text/html');
    const root = doc.body.firstElementChild;
    if (!root) return '';
    const ALLOWED = new Set(['P','BR','H2','H3','H4','STRONG','B','EM','I','U','S','UL','OL','LI','BLOCKQUOTE','A','IMG','TABLE','THEAD','TBODY','TR','TH','TD','PRE','CODE','HR','DIV','SPAN']);
    const walk = (node) => {
      Array.from(node.childNodes).forEach((ch) => {
        if (ch.nodeType === 8) { ch.remove(); return; }
        if (ch.nodeType !== 1) return;
        const tag = ch.tagName.toUpperCase();
        if (['SCRIPT','STYLE','IFRAME','OBJECT','EMBED','META','LINK'].includes(tag)) { ch.remove(); return; }
        if (tag === 'H1') {
          const h2 = doc.createElement('h2');
          while (ch.firstChild) h2.appendChild(ch.firstChild);
          ch.replaceWith(h2);
          walk(h2);
          return;
        }
        if (!ALLOWED.has(tag)) {
          const frag = doc.createDocumentFragment();
          while (ch.firstChild) frag.appendChild(ch.firstChild);
          ch.replaceWith(frag);
          return;
        }
        Array.from(ch.attributes).forEach((attr) => {
          const n = attr.name.toLowerCase();
          const v = attr.value.trim();
          if (tag === 'A' && n === 'href' && /^(https?:\/\/|\/|#|mailto:|tel:)/i.test(v)) return;
          if (tag === 'IMG' && (n === 'src' && /^(https?:\/\/|\/)/i.test(v) || n === 'alt')) return;
          if (tag === 'BLOCKQUOTE' && n === 'class' && v === 'fi-callout') return;
          ch.removeAttribute(attr.name);
        });
        walk(ch);
      });
    };
    walk(root);
    return root.innerHTML.trim();
  };

  const attachToolbar = (ta) => {
    if (!ta || ta.dataset.fiRtBound) return;
    ta.dataset.fiRtBound = '1';
    injectStyles();

    const shell = document.createElement('div');
    shell.className = 'fi-rt-shell';

    const bar = document.createElement('div');
    bar.className = 'fi-rt-bar';
    const toolsWrap = document.createElement('div');
    toolsWrap.className = 'fi-rt-tools';

    const modeWrap = document.createElement('div');
    modeWrap.className = 'fi-rt-mode';
    modeWrap.setAttribute('role', 'tablist');
    const btnVis = document.createElement('button');
    btnVis.type = 'button';
    btnVis.className = 'fi-rt-mode-btn is-active';
    btnVis.textContent = 'بصری';
    const btnSrc = document.createElement('button');
    btnSrc.type = 'button';
    btnSrc.className = 'fi-rt-mode-btn';
    btnSrc.textContent = 'کد / مارک‌داون';
    modeWrap.append(btnVis, btnSrc);

    const visual = document.createElement('div');
    visual.className = 'fi-rt-visual';
    visual.contentEditable = 'true';
    visual.setAttribute('dir', 'rtl');
    visual.setAttribute('role', 'textbox');
    visual.setAttribute('aria-multiline', 'true');
    visual.dataset.placeholder = ta.getAttribute('placeholder') || 'متن مقاله را بنویسید…';

    let mode = 'visual';
    const syncFromVisual = () => {
      ta.value = sanitizeEditorHtml(visual.innerHTML);
      ta.dispatchEvent(new Event('input', { bubbles: true }));
    };
    const syncToVisual = () => {
      const raw = (ta.value || '').trim();
      if (!raw) { visual.innerHTML = ''; return; }
      visual.innerHTML = sanitizeEditorHtml(hasBlockHtml(raw) ? raw : mdToHtml(raw));
    };

    ta._fiRtSync = (convertMd = false) => {
      if (mode === 'visual') {
        ta.value = sanitizeEditorHtml(visual.innerHTML);
      } else if (convertMd) {
        const raw = (ta.value || '').trim();
        if (raw && !hasBlockHtml(raw)) {
          ta.value = sanitizeEditorHtml(mdToHtml(raw));
        }
      }
      ta.dispatchEvent(new Event('input', { bubbles: true }));
    };

    const setMode = (next) => {
      if (next === mode) return;
      if (next === 'source') {
        ta.value = sanitizeEditorHtml(visual.innerHTML);
        visual.hidden = true;
        ta.hidden = false;
        ta.classList.add('fi-rt-source-open');
      } else {
        syncToVisual();
        ta.hidden = true;
        ta.classList.remove('fi-rt-source-open');
        visual.hidden = false;
        visual.focus();
      }
      mode = next;
      btnVis.classList.toggle('is-active', mode === 'visual');
      btnSrc.classList.toggle('is-active', mode === 'source');
      toolsWrap.classList.toggle('is-muted', mode === 'source');
    };

    btnVis.addEventListener('click', () => setMode('visual'));
    btnSrc.addEventListener('click', () => setMode('source'));

    const execVis = (cmd, val = null) => {
      if (mode !== 'visual') return;
      visual.focus();
      try { document.execCommand(cmd, false, val); } catch (_) {}
      syncFromVisual();
    };
    const insertVisHtml = (html) => {
      if (mode !== 'visual') return;
      visual.focus();
      try { document.execCommand('insertHTML', false, html); } catch (_) { visual.innerHTML += html; }
      syncFromVisual();
    };

    const tools = [
      {
        lbl: 'تیتر ۲',
        ico: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h8"/><path d="M4 18V6"/><path d="M12 18V6"/><path d="M21 18h-4c0-4 4-3 4-6 0-1.5-2-2.5-4-1"/></svg>',
        vis: () => execVis('formatBlock', 'H2'),
        src: () => insertAround(ta, '\n## ', '\n', 'عنوان بخش')
      },
      {
        lbl: 'تیتر ۳',
        ico: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h8"/><path d="M4 18V6"/><path d="M12 18V6"/><path d="M17.5 10.5c1.7-1 3.5 0 3.5 1.5a2 2 0 0 1-2 2"/><path d="M17 17.5c2 1.5 4 .3 4-1.5a2 2 0 0 0-2-2"/></svg>',
        vis: () => execVis('formatBlock', 'H3'),
        src: () => insertAround(ta, '\n### ', '\n', 'زیرعنوان')
      },
      {
        lbl: 'بولد',
        ico: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 4h8a4 4 0 0 1 4 4 4 4 0 0 1-4 4H6z"/><path d="M6 12h9a4 4 0 0 1 4 4 4 4 0 0 1-4 4H6z"/></svg>',
        vis: () => execVis('bold'),
        src: () => insertAround(ta, '**', '**', 'متن مهم')
      },
      {
        lbl: 'ایتالیک',
        ico: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="4" x2="10" y2="4"/><line x1="14" y1="20" x2="5" y2="20"/><line x1="15" y1="4" x2="9" y2="20"/></svg>',
        vis: () => execVis('italic'),
        src: () => insertAround(ta, '_', '_', 'متن')
      },
      {
        lbl: 'زیرخط',
        ico: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3v7a6 6 0 0 0 6 6 6 6 0 0 0 6-6V3"/><line x1="4" y1="21" x2="20" y2="21"/></svg>',
        vis: () => execVis('underline'),
        src: () => insertAround(ta, '<u>', '</u>', 'متن')
      },
      { sep: true },
      {
        lbl: 'لیست بولت',
        ico: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>',
        vis: () => execVis('insertUnorderedList'),
        src: () => insertAround(ta, '\n- ', '\n', 'مورد اول')
      },
      {
        lbl: 'لیست شماره‌دار',
        ico: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="10" y1="6" x2="21" y2="6"/><line x1="10" y1="12" x2="21" y2="12"/><line x1="10" y1="18" x2="21" y2="18"/><path d="M4 6h1v4"/><path d="M4 10h2"/><path d="M6 18H4c0-1 2-2 2-3s-1-1.5-2-1"/></svg>',
        vis: () => execVis('insertOrderedList'),
        src: () => insertAround(ta, '\n1. ', '\n', 'مورد اول')
      },
      {
        lbl: 'نقل‌قول',
        ico: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21c3 0 7-1 7-8V5c0-1.25-.756-2.017-2-2H4c-1.25 0-2 .75-2 1.972V11c0 1.25.75 2 2 2 1 0 1 0 1 1v1c0 1-1 2-2 2s-1 .008-1 1.031V20c0 1 0 1 1 1z"/><path d="M15 21c3 0 7-1 7-8V5c0-1.25-.757-2.017-2-2h-4c-1.25 0-2 .75-2 1.972V11c0 1.25.75 2 2 2h.75c0 2.25.25 4-2.75 4v3c0 1 0 1 1 1z"/></svg>',
        vis: () => execVis('formatBlock', 'BLOCKQUOTE'),
        src: () => insertAround(ta, '\n> ', '\n', 'نقل‌قول')
      },
      {
        lbl: 'کادر نکته',
        ico: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>',
        vis: () => insertVisHtml('<blockquote class="fi-callout"><p><strong>نکته کلیدی:</strong> متن نکته را اینجا بنویسید.</p></blockquote><p><br></p>'),
        src: () => insertAround(ta, '\n> **نکته کلیدی:** ', '\n', 'متن نکته')
      },
      {
        lbl: 'درج جدول',
        ico: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="3" y1="15" x2="21" y2="15"/><line x1="12" y1="3" x2="12" y2="21"/></svg>',
        vis: () => insertVisHtml('<table><thead><tr><th>ستون اول</th><th>ستون دوم</th></tr></thead><tbody><tr><td>مقدار ۱</td><td>مقدار ۲</td></tr><tr><td>مقدار ۳</td><td>مقدار ۴</td></tr></tbody></table><p><br></p>'),
        src: () => insertAround(ta, '\n| ستون اول | ستون دوم |\n| --- | --- |\n| مقدار ۱ | مقدار ۲ |\n', '')
      },
      { sep: true },
      {
        lbl: 'لینک',
        ico: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>',
        vis: async () => {
          const sel = window.getSelection();
          const savedRange = (sel && sel.rangeCount > 0) ? sel.getRangeAt(0).cloneRange() : null;
          const url = await promptDialog('آدرس لینک (مثلاً https://example.ir یا /shop/):', {
            title: 'درج لینک', defaultValue: 'https://', confirmText: 'درج لینک', dir: 'ltr'
          });
          if (url && /^(https?:\/\/|\/|#|mailto:|tel:)/i.test(url.trim())) {
            visual.focus();
            if (savedRange && sel) { sel.removeAllRanges(); sel.addRange(savedRange); }
            if (sel && sel.toString().trim()) {
              execVis('createLink', url.trim());
            } else {
              insertVisHtml(`<a href="${escapeHtml(url.trim())}">متن لینک</a>`);
            }
          }
        },
        src: async () => {
          const url = await promptDialog('آدرس لینک (مثلاً https://example.ir یا /shop/):', {
            title: 'درج لینک', defaultValue: 'https://', confirmText: 'درج لینک', dir: 'ltr'
          });
          if (url && /^(https?:\/\/|\/)/i.test(url.trim())) insertAround(ta, '[', `](${url.trim()})`, 'متن لینک');
        }
      },
      {
        lbl: 'درج تصویر',
        ico: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>',
        vis: () => openMediaPicker((url, item) => {
          const alt = escapeHtml((item && item.alt) ? item.alt : 'تصویر');
          insertVisHtml(`<p><img src="${escapeHtml(url)}" alt="${alt}"></p><p><br></p>`);
        }),
        src: () => openMediaPicker((url, item) => {
          const alt = (item && item.alt) ? item.alt : 'تصویر';
          insertAround(ta, `\n![${alt}](${url})\n`, '');
        })
      },
      { sep: true },
      {
        lbl: 'بازگشت (Undo)',
        ico: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7v6h6"/><path d="M21 17a9 9 0 0 0-9-9 9 9 0 0 0-6 2.3L3 13"/></svg>',
        vis: () => execVis('undo'),
        src: () => {}
      },
      {
        lbl: 'تکرار (Redo)',
        ico: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 7v6h-6"/><path d="M3 17a9 9 0 0 1 9-9 9 9 0 0 1 6 2.3L21 13"/></svg>',
        vis: () => execVis('redo'),
        src: () => {}
      }
    ];

    tools.forEach((t) => {
      if (t.sep) {
        const sp = document.createElement('span');
        sp.className = 'fi-rt-sep';
        sp.setAttribute('aria-hidden', 'true');
        toolsWrap.appendChild(sp);
        return;
      }
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'fi-rt-ico-btn';
      b.title = t.lbl;
      b.setAttribute('aria-label', t.lbl);
      b.innerHTML = t.ico;
      b.addEventListener('click', () => (mode === 'visual' ? t.vis() : t.src()));
      toolsWrap.appendChild(b);
    });

    // Smart Paste: handles Markdown (ChatGPT/Notion/Obsidian) AND Word/Google Docs HTML cleanly
    visual.addEventListener('paste', (e) => {
      const cd = e.clipboardData;
      if (!cd) return;
      const htmlData = cd.getData('text/html') || '';
      const textData = cd.getData('text/plain') || '';
      if (textData && looksLikeMarkdown(textData) && !/<(?:table|img|h[1-6]|ul|ol)\b/i.test(htmlData)) {
        e.preventDefault();
        insertVisHtml(sanitizeEditorHtml(mdToHtml(textData)));
        return;
      }
      if (htmlData) {
        e.preventDefault();
        insertVisHtml(sanitizeEditorHtml(htmlData));
        return;
      }
      if (textData && looksLikeMarkdown(textData)) {
        e.preventDefault();
        insertVisHtml(sanitizeEditorHtml(mdToHtml(textData)));
      }
    });

    visual.addEventListener('input', syncFromVisual);

    bar.append(toolsWrap, modeWrap);
    ta.parentNode?.insertBefore(shell, ta);
    shell.append(bar, visual, ta);
    ta.classList.add('fi-rt-attached');
    ta.hidden = true;
    syncToVisual();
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


  /* ===== 3. Non-Blocking RTL Toast (delegates to unified Designer Edition v3 fiToast) ===== */
  const toast = (message, type = 'success', duration = 4200, subtitle = '') => {
    if (window.fiToast) {
      window.fiToast(message, type, duration, subtitle);
      return;
    }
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
    item.className = 'fi-toast fi-toast--ok';
    item.textContent = String(message);
    stack.appendChild(item);
    setTimeout(() => item.remove(), duration);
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

  /* ===== 4. Custom RTL Confirm Modal (Designer Edition v3) ===== */
  const confirmDialog = (message, opts = {}) => new Promise((resolve) => {
    const danger = opts.danger !== false;
    const title = opts.title || (danger ? 'تایید حذف مورد' : 'تایید عملیات');
    const confirmText = opts.confirmText || (danger ? 'بله، حذف شود' : 'تایید');
    const cancelText = opts.cancelText || 'انصراف';
    const description = opts.description !== undefined ? String(opts.description || '') : (danger ? 'این عملیات قابل بازگشت نیست.' : '');

    const iconSvg = danger
      ? '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>'
      : '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>';
    const okBtnIcon = danger
      ? '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>'
      : '';

    const overlay = document.createElement('div');
    overlay.className = 'fi-confirm-overlay';
    overlay.innerHTML = `
      <div class="fi-confirm-card fi-confirm-v3" role="dialog" aria-modal="true">
        <div class="fi-confirm-hd">
          <h3></h3>
          <button type="button" class="fi-confirm-x" data-fi-close aria-label="بستن">×</button>
        </div>
        <div class="fi-confirm-body">
          <div class="fi-confirm-ico ${danger ? 'is-danger' : 'is-info'}">${iconSvg}</div>
          <div class="fi-confirm-copy">
            <p class="fi-confirm-q"></p>
            <p class="fi-confirm-desc" hidden></p>
          </div>
        </div>
        <div class="fi-confirm-actions">
          <button type="button" class="fi-btn fi-btn--secondary" data-fi-cancel></button>
          <button type="button" class="fi-btn ${danger ? 'fi-confirm-danger-btn' : 'fi-btn--primary'}" data-fi-ok>${okBtnIcon}<span></span></button>
        </div>
      </div>`;
    overlay.querySelector('h3').textContent = title;
    overlay.querySelector('.fi-confirm-q').textContent = String(message || 'آیا مطمئن هستید؟');
    const descEl = overlay.querySelector('.fi-confirm-desc');
    if (description) {
      descEl.textContent = description;
      descEl.hidden = false;
    }
    overlay.querySelector('[data-fi-cancel]').textContent = cancelText;
    overlay.querySelector('[data-fi-ok] span').textContent = confirmText;

    const finish = (val) => {
      document.removeEventListener('keydown', onKey);
      overlay.remove();
      resolve(val);
    };
    const onKey = (e) => { if (e.key === 'Escape') finish(false); };
    overlay.addEventListener('click', (e) => { if (e.target === overlay) finish(false); });
    overlay.querySelector('[data-fi-close]').addEventListener('click', () => finish(false));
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


  /* Unified Designer Edition Pagination Component (v0.9.8.41) */
  const toFaDigits = (n) => Number(n || 0).toLocaleString('fa-IR');

  const buildPageWindow = (cur, total) => {
    if (total <= 7) {
      const out = [];
      for (let i = 1; i <= total; i++) out.push(i);
      return out;
    }
    const pages = [1];
    let start = Math.max(2, cur - 1);
    let end = Math.min(total - 1, cur + 1);
    if (cur <= 3) { start = 2; end = 4; }
    else if (cur >= total - 2) { start = total - 3; end = total - 1; }
    if (start > 2) pages.push('...');
    for (let i = start; i <= end; i++) pages.push(i);
    if (end < total - 1) pages.push('...');
    pages.push(total);
    return pages;
  };

  const renderPager = (container, opts = {}) => {
    if (!container) return;
    const total = Math.max(0, Number(opts.total || 0));
    const pageSizes = Array.isArray(opts.pageSizes) && opts.pageSizes.length ? opts.pageSizes : [10, 20, 50, 100];
    const perPage = Math.max(1, Number(opts.perPage || pageSizes[0] || 10));
    const totalPages = Math.max(1, Math.ceil(total / perPage));
    const page = Math.min(totalPages, Math.max(1, Number(opts.page || 1)));
    const minHide = opts.alwaysShow ? 0 : Math.min(perPage, pageSizes[0] || 10);

    container.classList.add('fi-pager');
    if (total === 0 || (total <= minHide && totalPages <= 1)) {
      container.hidden = true;
      container.textContent = '';
      return;
    }
    container.hidden = false;
    container.textContent = '';

    const from = (page - 1) * perPage + 1;
    const to = Math.min(total, page * perPage);

    const info = document.createElement('div');
    info.className = 'fi-pager-info';
    info.append('نمایش ');
    const sRange = document.createElement('strong');
    sRange.textContent = `${toFaDigits(from)} تا ${toFaDigits(to)}`;
    info.append(sRange, ' از ');
    const sTot = document.createElement('strong');
    sTot.textContent = toFaDigits(total);
    info.append(sTot, ' مورد');

    const controls = document.createElement('div');
    controls.className = 'fi-pager-controls';

    const nav = document.createElement('div');
    nav.className = 'fi-pager-nav';
    nav.setAttribute('role', 'navigation');
    nav.setAttribute('aria-label', 'صفحه‌بندی');

    const mkBtn = (label, targetPage, disabled, active, aria) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'fi-pager-btn' + (active ? ' is-active' : '');
      b.disabled = !!disabled;
      if (aria) b.setAttribute('aria-label', aria);
      if (active) b.setAttribute('aria-current', 'page');
      b.textContent = label;
      if (!disabled && !active && typeof opts.onPageChange === 'function') {
        b.addEventListener('click', () => opts.onPageChange(targetPage));
      }
      return b;
    };

    // RTL: right-pointing chevron (›) goes to previous page, left-pointing (‹) goes to next page
    nav.appendChild(mkBtn('›', page - 1, page <= 1, false, 'صفحه قبلی'));
    buildPageWindow(page, totalPages).forEach((item) => {
      if (item === '...') {
        const sp = document.createElement('span');
        sp.className = 'fi-pager-ellipsis';
        sp.textContent = '...';
        nav.appendChild(sp);
      } else {
        nav.appendChild(mkBtn(toFaDigits(item), item, false, item === page, `صفحه ${toFaDigits(item)}`));
      }
    });
    nav.appendChild(mkBtn('‹', page + 1, page >= totalPages, false, 'صفحه بعدی'));
    controls.appendChild(nav);

    if (typeof opts.onPerPageChange === 'function' && pageSizes.length > 1) {
      const sep = document.createElement('span');
      sep.className = 'fi-pager-sep';
      sep.setAttribute('aria-hidden', 'true');
      controls.appendChild(sep);

      const wrap = document.createElement('label');
      wrap.className = 'fi-pager-size-wrap';
      const sel = document.createElement('select');
      sel.className = 'fi-pager-size';
      sel.setAttribute('aria-label', 'تعداد نمایش در هر صفحه');
      const sizes = pageSizes.includes(perPage) ? pageSizes : [...pageSizes, perPage].sort((a, b) => a - b);
      sizes.forEach((sz) => {
        const o = document.createElement('option');
        o.value = String(sz);
        o.textContent = `${toFaDigits(sz)} در صفحه`;
        if (sz === perPage) o.selected = true;
        sel.appendChild(o);
      });
      sel.addEventListener('change', () => opts.onPerPageChange(Number(sel.value || perPage)));
      const chev = document.createElement('span');
      chev.className = 'fi-pager-size-chev';
      chev.setAttribute('aria-hidden', 'true');
      chev.innerHTML = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>';
      wrap.append(sel, chev);
      controls.appendChild(wrap);
    }

    container.append(info, controls);
  };

  const paginateList = (host, opts = {}) => {
    if (!host) return null;
    const rowSel = opts.rowSelector || (host.tagName === 'TABLE' ? 'tbody > tr' : ':scope > *');
    let perPage = Math.max(1, Number(opts.perPage || host.dataset.fiPaginate || 10));
    let curPage = 1;
    const pageSizes = Array.isArray(opts.pageSizes) ? opts.pageSizes : [10, 20, 50, 100];

    let pagerEl = opts.pagerEl || null;
    if (!pagerEl) {
      pagerEl = document.createElement('div');
      pagerEl.className = 'fi-pager';
      const anchor = host.closest('.fi-table-wrap, .wpm-table-wrap') || host;
      anchor.insertAdjacentElement('afterend', pagerEl);
    }

    const getRows = () => Array.from(host.querySelectorAll(rowSel)).filter((el) => el.dataset.fiFiltered !== '0');

    const apply = (resetPage = false) => {
      if (resetPage) curPage = 1;
      const rows = getRows();
      const total = rows.length;
      const totalPages = Math.max(1, Math.ceil(total / perPage));
      if (curPage > totalPages) curPage = totalPages;
      const start = (curPage - 1) * perPage;
      const end = start + perPage;
      rows.forEach((el, idx) => {
        el.style.display = (idx >= start && idx < end) ? '' : 'none';
      });
      renderPager(pagerEl, {
        page: curPage,
        perPage,
        total,
        pageSizes,
        onPageChange: (p) => { curPage = p; apply(false); },
        onPerPageChange: (sz) => { perPage = sz; curPage = 1; apply(false); },
      });
    };

    const targetNode = host.tagName === 'TABLE' ? (host.tBodies[0] || host) : host;
    const obs = new MutationObserver(() => apply(false));
    obs.observe(targetNode, { childList: true });

    host._fiPager = { refresh: apply, setPage: (p) => { curPage = p; apply(false); } };
    apply(true);
    return host._fiPager;
  };

  const initAutoPagers = () => {
    document.querySelectorAll('[data-fi-paginate]').forEach((el) => {
      if (el._fiPager) return;
      const perPage = Number(el.dataset.fiPaginate || 10) || 10;
      const rowSelector = el.dataset.fiRow || '';
      paginateList(el, { perPage, rowSelector: rowSelector || undefined });
    });
  };

  const init = () => {
    initSidebar();
    initUpdateBadgeCheck();
    initDropdowns();
    initTabKeyboard();
    attachMediaPickers();
    document.querySelectorAll('textarea[data-fi-richtext]').forEach(attachToolbar);
    const api = { openMediaPicker, attachToolbar, attachMediaPickers, toast, confirm: confirmDialog, prompt: promptDialog, copyModal, setBusy, openDrawer, closeDrawer, renderPager, paginateList };
    window.FastilieAdminUX = api;
    window.FastilieUX = api;
    initAutoPagers();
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
  const TOAST_ICONS = {
    ok: '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
    info: '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>',
    warn: '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
    err: '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>'
  };
  const fiToast = (message, kind = 'info', duration = 4200, subtitle = '') => {
    const isObj = message && typeof message === 'object';
    const text = String(isObj ? (message.title || message.message || '') : (message || '')).trim();
    const subText = String(isObj ? (message.subtitle || message.description || '') : (subtitle || '')).trim();
    const rawKind = isObj ? (message.kind || message.type || kind) : kind;
    const dur = isObj && message.duration !== undefined ? Number(message.duration) : duration;
    if (!text || !document.body) return;
    const normKind = ['ok', 'err', 'warn', 'info'].includes(rawKind)
      ? rawKind
      : (rawKind === 'success' ? 'ok' : (rawKind === 'error' ? 'err' : (rawKind === 'warning' ? 'warn' : 'info')));
    const st = getStack();
    const el = document.createElement('div');
    el.className = `fi-toast fi-toast--${normKind}`;
    const ico = document.createElement('span');
    ico.className = 'fi-toast-ico';
    ico.innerHTML = TOAST_ICONS[normKind] || TOAST_ICONS.info;
    const copy = document.createElement('div');
    copy.className = 'fi-toast-copy';
    const titleEl = document.createElement('strong');
    titleEl.className = 'fi-toast-title';
    titleEl.textContent = text;
    copy.appendChild(titleEl);
    if (subText) {
      const subEl = document.createElement('span');
      subEl.className = 'fi-toast-sub';
      subEl.textContent = subText;
      copy.appendChild(subEl);
    }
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
    el.append(ico, copy, close);
    st.appendChild(el);
    while (st.children.length > 4) st.firstElementChild.remove();
    if (dur > 0) setTimeout(dismiss, dur);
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
