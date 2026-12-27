/* Fastilie Visual Editor — Strict Canvas-Synced Region Isolation | ویرایشگر بصری با همگام‌سازی دقیق سایدبار و بوم */
(() => {
  const BOOT = window.__FI_VE_BOOT__;
  if (!BOOT) return;
  const { csrf: CSRF, mapping: ALL_MAPPING, content: SAVED_CONTENT, images: SAVED_IMAGES } = BOOT;

  const frame = document.getElementById('visualFrame');
  const pageSelect = document.getElementById('pageSelect');
  const inspector = document.getElementById('veInspector');
  const itemList = document.getElementById('veItemList');
  const listTitle = document.getElementById('veListTitle');
  const listPane = document.getElementById('veListPane');
  const seoPane = document.getElementById('veSeoPane');
  const toolsBar = document.getElementById('veToolsBar');
  const saveBtn = document.getElementById('veSaveBtn');
  const toast = document.getElementById('veToast');
  const T = () => window.FastilieVeTools;

  const dirtyContent = {};
  const dirtyImages = {};
  const dirtyMapping = {};
  let activeItem = null;
  let activeRegion = 'body';
  let interactMode = false;
  let pageItems = [];
  let hoveredNode = null;

  const TEXT_TAGS = new Set(['H1','H2','H3','H4','H5','H6','P','SPAN','A','BUTTON','LI','DT','DD','TD','TH','BLOCKQUOTE','LABEL','FIGCAPTION','SMALL','STRONG','EM','TIME','ADDRESS']);
  const BLOCK_TAGS = new Set(['DIV','SECTION','ARTICLE','HEADER','FOOTER','MAIN','ASIDE','FIGURE']);
  const IGNORE_TAGS = new Set(['HTML','BODY','SCRIPT','STYLE','NOSCRIPT','IFRAME','SVG','PATH','G','CIRCLE','RECT','LINE','POLYLINE','POLYGON']);
  const REGION_LABELS = { body: 'محتوای صفحه', header: 'هدر', footer: 'فوتر' };
  const HEADER_SEL = '[data-fi-partial="header"], header, [role="banner"], #header, #site-header, #navbar, .header, .site-header, .main-header, .topbar, .top-bar, .navbar, .nav-bar, .top-nav, .header-wrap, .header-wrapper';
  const FOOTER_SEL = '[data-fi-partial="footer"], footer, [role="contentinfo"], #footer, #site-footer, .footer, .site-footer, .main-footer, .bottom-bar, .footer-wrap, .footer-wrapper';

  const showToast = (msg, err = false) => { toast.textContent = msg; toast.className = 've-toast ' + (err ? 'err' : 'ok'); };
  const updateSaveBtn = () => { const c = Object.keys(dirtyContent).length + Object.keys(dirtyImages).length; saveBtn.disabled = c === 0; saveBtn.textContent = c > 0 ? `ذخیره تغییرات (${c})` : 'ذخیره تغییرات (۰)'; };
  const hashKey = (str) => { let h = 2166136261; for (let i = 0; i < str.length; i++) { h ^= str.charCodeAt(i); h = Math.imul(h, 16777619); } return 've_' + (h >>> 0).toString(16).padStart(8, '0'); };
  const hasOwn = (o, k) => Object.prototype.hasOwnProperty.call(o, k);
  const savedValue = (item) => (item.kind === 'image' ? (hasOwn(SAVED_IMAGES, item.key) ? SAVED_IMAGES[item.key] : (item.value || '')) : (hasOwn(SAVED_CONTENT, item.key) ? SAVED_CONTENT[item.key] : (item.value || '')));
  const currentValue = (item) => (item.kind === 'image' ? (hasOwn(dirtyImages, item.key) ? dirtyImages[item.key] : savedValue(item)) : (hasOwn(dirtyContent, item.key) ? dirtyContent[item.key] : savedValue(item)));
  const isItemDirty = (item) => (item.kind === 'image' ? hasOwn(dirtyImages, item.key) : (hasOwn(dirtyContent, item.key) || !!(item._linkItem && hasOwn(dirtyContent, item._linkItem.key))));
  const currentPageFile = () => pageSelect.options[pageSelect.selectedIndex]?.dataset.file || 'index.html';

  const getNodeRegion = (node) => {
    if (!node || node.nodeType !== 1) return 'body';
    if (node.closest(FOOTER_SEL)) return 'footer';
    if (node.closest(HEADER_SEL)) return 'header';
    const nav = node.closest('nav');
    return (nav && !nav.closest('main, article, footer, [role="main"]')) ? 'header' : 'body';
  };

  const resolveLiveNode = (item, doc) => {
    if (!doc || !doc.body || !item?.selector) return null;
    let node = null;
    try { node = doc.querySelector(item.selector); } catch (_) { return null; }
    if (!node || !doc.body.contains(node) || node.closest('#fi-maint-admin-bar')) return null;
    const win = doc.defaultView;
    for (let cur = node; cur && cur !== doc.body && cur !== doc.documentElement; cur = cur.parentElement) {
      if (cur.hasAttribute('hidden')) return null;
      if (cur.classList.contains('fi-ve-region-hide')) continue;
      if (win && win.getComputedStyle(cur).display === 'none') return null;
    }
    return node;
  };

  const classifyRegion = (item, doc) => { const n = resolveLiveNode(item, doc); return n ? getNodeRegion(n) : null; };
  const getRegionRoots = (doc, sel) => { const raw = Array.from(doc.querySelectorAll(sel)); return raw.filter((el) => !raw.some((o) => o !== el && o.contains(el))); };

  const applyCanvasRegionFilter = (scroll = false) => {
    let doc; try { doc = frame.contentDocument; } catch (_) { return; }
    if (!doc || !doc.body) return;
    doc.querySelectorAll('.fi-ve-region-hide').forEach((n) => n.classList.remove('fi-ve-region-hide'));
    if (interactMode || activeRegion === 'seo') { T()?.applyLinkHighlight(doc, activeRegion, getNodeRegion, interactMode); return; }
    const headerRoots = getRegionRoots(doc, HEADER_SEL);
    const footerRoots = getRegionRoots(doc, FOOTER_SEL);
    Array.from(doc.querySelectorAll('nav')).forEach((nav) => {
      if (!nav.closest('main, article, footer, [role="main"]') && !headerRoots.some((h) => h.contains(nav))) headerRoots.push(nav);
    });
    if (activeRegion === 'body') {
      headerRoots.forEach((el) => el.classList.add('fi-ve-region-hide'));
      footerRoots.forEach((el) => el.classList.add('fi-ve-region-hide'));
      T()?.applyLinkHighlight(doc, activeRegion, getNodeRegion, interactMode);
      return;
    }
    const targets = activeRegion === 'header' ? headerRoots : footerRoots;
    if (!targets.length) return;
    const keep = new Set(targets), ancestors = new Set([doc.body]);
    targets.forEach((t) => { let p = t.parentElement; while (p && p !== doc.documentElement) { ancestors.add(p); p = p.parentElement; } });
    ancestors.forEach((anc) => {
      Array.from(anc.children).forEach((ch) => {
        if (ch.id === 'fi-maint-admin-bar' || ch.tagName === 'SCRIPT' || ch.tagName === 'STYLE') return;
        if (!keep.has(ch) && !ancestors.has(ch)) ch.classList.add('fi-ve-region-hide');
      });
    });
    T()?.applyLinkHighlight(doc, activeRegion, getNodeRegion, interactMode);
    if (scroll) { try { frame.contentWindow.scrollTo({ top: 0, behavior: 'smooth' }); } catch (_) {} }
  };

  const applyValueToDom = (item, val) => {
    const doc = frame.contentDocument;
    if (!doc) return;
    let node = null;
    try { node = doc.querySelector(item.selector); } catch (_) {}
    if (!node) return;
    if (item.kind === 'text') node.textContent = val;
    else if (item.kind === 'image') node.setAttribute('src', val);
    else if (item.kind === 'link') node.setAttribute('href', val);
  };

  const setFieldValue = (item, val, record = true) => {
    const prev = currentValue(item);
    const orig = savedValue(item);
    if (record) T()?.pushHistory({ key: item.key, kind: item.kind, prev, next: val });
    const store = item.kind === 'image' ? dirtyImages : dirtyContent;
    if (val === orig) delete store[item.key]; else store[item.key] = val;
    applyValueToDom(item, val);
    updateSaveBtn();
  };

  const computeSelector = (el, doc) => {
    const parts = []; let cur = el;
    while (cur && cur.nodeType === 1 && cur !== doc.body && cur !== doc.documentElement) {
      if (cur.id && /^[a-zA-Z][\w-]*$/.test(cur.id)) {
        const idSel = '#' + (window.CSS && CSS.escape ? CSS.escape(cur.id) : cur.id);
        try { if (doc.querySelectorAll(idSel).length === 1) { parts.unshift(idSel); return parts.join(' > '); } } catch (_) {}
      }
      const tag = cur.tagName.toLowerCase();
      let idx = 1, sib = cur.previousElementSibling;
      while (sib) { if (sib.tagName === cur.tagName) idx++; sib = sib.previousElementSibling; }
      parts.unshift(`${tag}:nth-of-type(${idx})`);
      cur = cur.parentElement;
    }
    parts.unshift('body');
    return parts.join(' > ');
  };

  const findEditableTarget = (startEl, doc) => {
    if (!startEl || startEl.nodeType !== 1 || startEl.closest('#fi-maint-admin-bar') || startEl.closest('.fi-ve-region-hide')) return null;
    let cur = startEl;
    for (let depth = 0; depth < 7 && cur && cur !== doc.body && cur !== doc.documentElement; depth++, cur = cur.parentElement) {
      const tag = cur.tagName;
      if (IGNORE_TAGS.has(tag)) continue;
      if (tag === 'IMG') return { node: cur, kind: 'image' };
      if (TEXT_TAGS.has(tag)) {
        const hasBlocks = cur.querySelector('h1,h2,h3,h4,h5,h6,p,ul,ol,table,form,section,article');
        const txt = (cur.textContent || '').trim();
        if (!hasBlocks && txt.length > 0 && txt.length <= 2000) return { node: cur, kind: 'text' };
      }
      if (BLOCK_TAGS.has(tag)) {
        const hasDirectText = Array.from(cur.childNodes).some((n) => n.nodeType === 3 && n.textContent.trim().length > 0);
        const txt = (cur.textContent || '').trim();
        if (hasDirectText && txt.length > 0 && txt.length <= 800 && !cur.querySelector('section,article,form,table')) return { node: cur, kind: 'text' };
      }
    }
    return null;
  };

  const pairLinkItems = (items, doc) => {
    const linkByEl = new Map(), absorbed = new Set();
    items.forEach((it) => { it._linkItem = null; it._absorbed = false; if (it.kind === 'link') { const n = resolveLiveNode(it, doc); if (n) linkByEl.set(n, it); } });
    items.forEach((it) => {
      if (it.kind !== 'text') return;
      const n = resolveLiveNode(it, doc);
      const a = n ? (n.tagName === 'A' ? n : n.closest('a')) : null;
      const paired = a ? linkByEl.get(a) : null;
      if (paired && !absorbed.has(paired)) { it._linkItem = paired; paired._absorbed = true; absorbed.add(paired); }
    });
    return items.filter((it) => !absorbed.has(it));
  };

  const findExistingMapping = (targetEl, doc) => {
    let bestItem = null, bestDepth = -1;
    for (const item of pageItems) {
      if (item._absorbed) continue;
      let node = null;
      try { node = doc.querySelector(item.selector); } catch (_) { continue; }
      if (!node || (node !== targetEl && !node.contains(targetEl))) continue;
      let d = 0, p = node; while (p) { d++; p = p.parentElement; }
      if (d > bestDepth) { bestDepth = d; bestItem = item; }
    }
    return bestItem;
  };

  const syncSeoForm = () => window.FastilieVeSeo?.syncSeoForm();

  const renderItemList = () => {
    const doc = (() => { try { return frame.contentDocument; } catch (_) { return null; } })();
    const buckets = { body: [], header: [], footer: [] };
    if (doc && doc.body) {
      pairLinkItems(pageItems, doc).forEach((item) => {
        if (T()?.isNoiseItem(item, isItemDirty(item))) return;
        const reg = classifyRegion(item, doc);
        if (!reg || !buckets[reg]) return;
        item._region = reg; buckets[reg].push(item);
      });
    }
    document.getElementById('veCntBody').textContent = String(buckets.body.length);
    document.getElementById('veCntHeader').textContent = String(buckets.header.length);
    document.getElementById('veCntFooter').textContent = String(buckets.footer.length);
    const rawList = buckets[activeRegion] || [];
    const list = T() ? rawList.filter((it) => T().matchesFilter(it)) : rawList;
    itemList.replaceChildren();
    listTitle.textContent = `عناصر ${REGION_LABELS[activeRegion]} (${list.length})`;
    if (!list.length) {
      const empty = document.createElement('p'); empty.style.cssText = 'font-size:12px;color:var(--fi-muted)';
      empty.textContent = rawList.length ? 'موردی با این فیلتر یا جستجو پیدا نشد.' : 'در این بخش عنصری ثبت نشده؛ مستقیماً روی هر متن یا تصویر همین بخش کلیک کنید تا اضافه شود.';
      itemList.appendChild(empty); return;
    }
    list.forEach((item) => {
      const btn = document.createElement('button'); btn.type = 'button';
      btn.className = 've-list-item' + (activeItem && activeItem.key === item.key ? ' active' : '') + (isItemDirty(item) ? ' is-dirty' : '');
      btn.dataset.key = item.key;
      const b = document.createElement('b'); b.textContent = item.label || item.key;
      const kindLbl = item.kind === 'image' ? 'تصویر' : ((item.kind === 'link' || item._linkItem) ? 'لینک' : 'متن');
      const hrefVal = item._linkItem ? currentValue(item._linkItem) : (item.kind === 'link' ? currentValue(item) : '');
      const sm = document.createElement('small');
      sm.textContent = hrefVal ? `${kindLbl} · ${hrefVal}` : kindLbl;
      btn.append(b, sm); btn.addEventListener('click', () => selectItem(item, true)); itemList.appendChild(btn);
    });
  };

  const setRegion = (region, scrollCanvas = true) => {
    activeRegion = region;
    document.querySelectorAll('#veRegionTabs .ve-rtab').forEach((b) => b.classList.toggle('active', b.dataset.region === region));
    const isSeo = region === 'seo';
    listPane.style.display = isSeo ? 'none' : '';
    if (toolsBar) toolsBar.style.display = isSeo ? 'none' : '';
    inspector.style.display = isSeo ? 'none' : '';
    seoPane.style.display = isSeo ? '' : 'none';
    applyCanvasRegionFilter(scrollCanvas);
    if (isSeo) syncSeoForm();
    else renderItemList();
  };

  const selectItem = (item, scrollIntoView = false) => {
    activeItem = item;
    const doc = frame.contentDocument;
    const reg = classifyRegion(item, doc) || activeRegion;
    if (reg !== activeRegion) setRegion(reg, false);
    if (doc) {
      doc.querySelectorAll('.fi-ve-selected').forEach((n) => n.classList.remove('fi-ve-selected'));
      try {
        const node = doc.querySelector(item.selector);
        if (node) { node.classList.add('fi-ve-selected'); if (scrollIntoView) node.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
      } catch (_) {}
    }
    itemList.querySelectorAll('.ve-list-item').forEach((btn) => btn.classList.toggle('active', btn.dataset.key === item.key));
    const kindFa = item.kind === 'image' ? 'تصویر' : ((item.kind === 'link' || item._linkItem) ? 'لینک' : 'متن');
    const val = currentValue(item);
    inspector.replaceChildren();
    const hd = document.createElement('div'); hd.className = 've-inspector-hd';
    const h2 = document.createElement('h2'); h2.textContent = `ویرایش ${kindFa}: ${item.label || item.key}`;
    hd.appendChild(h2);
    if (isItemDirty(item)) {
      const rev = document.createElement('button'); rev.type = 'button'; rev.className = 've-btn sm'; rev.textContent = 'بازگردانی این مورد';
      rev.addEventListener('click', () => {
        setFieldValue(item, savedValue(item), true);
        if (item._linkItem) setFieldValue(item._linkItem, savedValue(item._linkItem), true);
        renderItemList(); selectItem(item, false);
      });
      hd.appendChild(rev);
    }
    inspector.appendChild(hd);
    const trackAuto = () => { if (item._auto) { delete item._auto; dirtyMapping[item.key] = item; if (!ALL_MAPPING.includes(item)) ALL_MAPPING.push(item); } };
    const renderLinkEditor = (linkIt) => {
      const lv = currentValue(linkIt);
      const lbl = document.createElement('label'); lbl.textContent = 'نشانی مقصد لینک (href)';
      const inp = document.createElement('input'); inp.type = 'text'; inp.dir = 'ltr'; inp.value = lv;
      inp.addEventListener('input', () => { setFieldValue(linkIt, inp.value, true); renderItemList(); });
      lbl.appendChild(inp); inspector.appendChild(lbl);
      const cleanHref = String(lv || '').trim();
      const matchOpt = Array.from(pageSelect.options).find((o) => o.value === cleanHref || o.value === '/' + cleanHref.replace(/^\/+/, ''));
      if (matchOpt) {
        const jump = document.createElement('button'); jump.type = 'button'; jump.className = 've-btn sm'; jump.textContent = 'باز کردن این صفحه برای ویرایش';
        jump.addEventListener('click', () => { pageSelect.value = matchOpt.value; pageSelect.dispatchEvent(new Event('change', { bubbles: true })); });
        inspector.appendChild(jump);
      }
    };
    if (item.kind === 'text') {
      const lbl = document.createElement('label'); lbl.textContent = item._linkItem ? 'متن لینک' : 'متن عنصر';
      const ta = document.createElement('textarea'); ta.value = val;
      ta.addEventListener('input', () => { trackAuto(); setFieldValue(item, ta.value, true); renderItemList(); });
      lbl.appendChild(ta); inspector.appendChild(lbl);
      if (item._linkItem) renderLinkEditor(item._linkItem);
    } else if (item.kind === 'image' && T()?.renderImageControls) {
      T().renderImageControls(inspector, item, val, {
        csrf: CSRF, showToast, onConfirmSave: () => saveBtn.click(),
        onImageChange: (newUrl, saveDirect) => {
          trackAuto();
          if (saveDirect) { SAVED_IMAGES[item.key] = newUrl; delete dirtyImages[item.key]; applyValueToDom(item, newUrl); updateSaveBtn(); }
          else { setFieldValue(item, newUrl, true); }
          renderItemList();
        },
      });
    } else {
      renderLinkEditor(item);
    }
  };

  const applyHistoryEntry = (entry, usePrev) => {
    if (!entry) return;
    const target = pageItems.find((it) => it.key === entry.key) || ALL_MAPPING.find((it) => it.key === entry.key);
    if (!target) return;
    setFieldValue(target, usePrev ? entry.prev : entry.next, false);
    renderItemList();
    const owner = pageItems.find((it) => it === target || it._linkItem === target);
    if (owner) selectItem(owner, false);
    showToast(usePrev ? 'تغییر قبلی بازگردانی شد' : 'تغییر دوباره اعمال شد');
  };

  const attachOverlay = () => {
    const file = currentPageFile().toLowerCase();
    pageItems = ALL_MAPPING.filter((m) => (m.file || '').toLowerCase() === file);
    let doc; try { doc = frame.contentDocument; } catch (_) { showToast('دسترسی به صفحه داخل کادر مسدود شد (احتمالاً ریدایرکت http/https یا www).', true); return; }
    if (!doc || !doc.body) return;
    if (!doc.getElementById('fi-ve-style')) {
      const st = doc.createElement('style'); st.id = 'fi-ve-style';
      st.textContent = '.fi-ve-hover{outline:2px dashed #6548dc!important;outline-offset:2px;cursor:pointer!important}'
        + '.fi-ve-selected{outline:2px solid #6548dc!important;outline-offset:2px;box-shadow:0 0 0 4px rgba(101,72,220,.18)!important}'
        + '.fi-ve-link-hl{outline:2px solid #0ea5e9!important;outline-offset:2px;background:rgba(14,165,233,.08)!important}'
        + '.fi-ve-region-hide{display:none!important}html,body{overflow-x:clip!important}';
      (doc.head || doc.documentElement).appendChild(st);
    }
    const hasReg = { body: false, header: false, footer: false };
    pageItems.forEach((m) => { const r = classifyRegion(m, doc); if (r) hasReg[r] = true; });
    if ((!hasReg.body || !hasReg.header || !hasReg.footer) && window.FastilieVeScanner?.scanLiveDom) {
      const scanned = window.FastilieVeScanner.scanLiveDom(doc, currentPageFile(), { computeSelector, hashKey, getNodeRegion });
      const existingSel = new Set(pageItems.map((m) => m.selector));
      scanned.forEach((it) => { const r = classifyRegion(it, doc); if (r && !hasReg[r] && !existingSel.has(it.selector)) { existingSel.add(it.selector); pageItems.push(it); } });
    }
    applyCanvasRegionFilter(false);
    renderItemList();
    if (doc.body.dataset.fiVeDelegated) return;
    doc.body.dataset.fiVeDelegated = '1';

    doc.body.addEventListener('mouseover', (e) => {
      if (interactMode || activeRegion === 'seo') return;
      const picked = findEditableTarget(e.target, doc);
      const valid = picked && getNodeRegion(picked.node) === activeRegion ? picked : null;
      if (hoveredNode && hoveredNode !== valid?.node) hoveredNode.classList.remove('fi-ve-hover');
      hoveredNode = valid?.node || null;
      if (hoveredNode) hoveredNode.classList.add('fi-ve-hover');
    }, true);

    doc.body.addEventListener('mouseout', () => { if (hoveredNode) { hoveredNode.classList.remove('fi-ve-hover'); hoveredNode = null; } }, true);

    doc.body.addEventListener('click', (e) => {
      if (interactMode || activeRegion === 'seo' || e.target?.closest?.('#fi-maint-admin-bar') || e.target?.closest?.('.fi-ve-region-hide')) return;
      e.preventDefault(); e.stopPropagation();
      const existing = findExistingMapping(e.target, doc);
      if (existing && classifyRegion(existing, doc) === activeRegion) { selectItem(existing, false); return; }
      const picked = findEditableTarget(e.target, doc);
      if (!picked || getNodeRegion(picked.node) !== activeRegion) return;
      const sel = computeSelector(picked.node, doc);
      const already = pageItems.find((m) => m.selector === sel);
      if (already) { selectItem(already, false); return; }
      const pgFile = currentPageFile();
      const key = hashKey(pgFile.toLowerCase() + '|' + sel);
      const rawVal = picked.kind === 'image' ? (picked.node.getAttribute('src') || '') : (picked.node.textContent || '').trim();
      const label = (picked.kind === 'image' ? (picked.node.getAttribute('alt') || 'تصویر صفحه') : rawVal.slice(0, 48)) || 'عنصر صفحه';
      const newItem = { key, file: pgFile, selector: sel, kind: picked.kind, tag: picked.node.tagName.toLowerCase(), label, value: rawVal };
      ALL_MAPPING.push(newItem); pageItems.push(newItem); dirtyMapping[key] = newItem;
      renderItemList(); selectItem(newItem, false);
    }, true);
  };

  T()?.initToolbar({
    onUndo: () => applyHistoryEntry(T().popUndo(), true),
    onRedo: () => applyHistoryEntry(T().popRedo(), false),
    onFilterChange: () => renderItemList(),
    onLinkHighlightToggle: () => { try { T().applyLinkHighlight(frame.contentDocument, activeRegion, getNodeRegion, interactMode); } catch (_) {} },
  });

  document.querySelectorAll('#veRegionTabs .ve-rtab').forEach((btn) => btn.addEventListener('click', () => setRegion(btn.dataset.region, true)));
  frame.addEventListener('load', () => { attachOverlay(); setTimeout(attachOverlay, 350); setTimeout(attachOverlay, 900); });
  if (frame.contentDocument && frame.contentDocument.readyState === 'complete') { attachOverlay(); setTimeout(attachOverlay, 350); }
  pageSelect.addEventListener('change', () => { activeItem = null; hoveredNode = null; T()?.clearHistory(); const u = pageSelect.value || '/'; showToast('در حال بارگذاری صفحه…'); frame.src = u + (u.includes('?') ? '&' : '?') + '_ve=' + Date.now(); try { history.replaceState(null, '', '?url=' + encodeURIComponent(u)); } catch (_) {} if (activeRegion === 'seo') syncSeoForm(); });

  document.querySelectorAll('#veModeGroup [data-mode]').forEach((btn) => btn.addEventListener('click', () => {
    interactMode = btn.dataset.mode === 'interact';
    document.querySelectorAll('#veModeGroup [data-mode]').forEach((b) => b.classList.toggle('active', b === btn));
    const doc = frame.contentDocument;
    if (doc && hoveredNode) { hoveredNode.classList.remove('fi-ve-hover'); hoveredNode = null; }
    applyCanvasRegionFilter(false);
    if (!interactMode) attachOverlay();
    showToast(interactMode ? 'حالت تعامل فعال شد: روی تب‌ها و منوها کلیک کنید.' : 'حالت ویرایش فعال شد: فقط عناصر بخش انتخاب‌شده قابل ویرایش هستند.');
  }));

  const resetFrameScroll = () => { if (frame.parentElement) frame.parentElement.scrollLeft = 0; try { frame.contentWindow?.scrollTo(0, 0); const d = frame.contentDocument; if (d?.documentElement) d.documentElement.scrollLeft = 0; if (d?.body) d.body.scrollLeft = 0; } catch (_) {} };
  document.querySelectorAll('[data-vp]').forEach((btn) => btn.addEventListener('click', () => { document.querySelectorAll('[data-vp]').forEach((b) => b.classList.remove('active')); btn.classList.add('active'); frame.style.width = btn.dataset.vp; resetFrameScroll(); setTimeout(resetFrameScroll, 220); }));

  saveBtn.addEventListener('click', async () => {
    saveBtn.disabled = true; showToast('در حال ذخیره تغییرات…');
    try {
      await window.FastilieAPI.post('/api/save.php', { content: dirtyContent, images: dirtyImages, mapping: Object.values(dirtyMapping) });
      Object.assign(SAVED_CONTENT, dirtyContent); Object.assign(SAVED_IMAGES, dirtyImages);
      Object.keys(dirtyContent).forEach((k) => delete dirtyContent[k]);
      Object.keys(dirtyImages).forEach((k) => delete dirtyImages[k]);
      Object.keys(dirtyMapping).forEach((k) => delete dirtyMapping[k]);
      T()?.clearHistory(); updateSaveBtn(); renderItemList(); showToast('همه تغییرات با موفقیت ذخیره شد');
    } catch (err) { showToast(err.message || 'خطا در ذخیره‌سازی', true); updateSaveBtn(); }
  });
})();
