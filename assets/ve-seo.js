/*
 * Fastilie Visual Editor — Page SEO & OG Media Module
 * ماژول سئوی صفحه‌ای، پیش‌نمایش گوگل (SERP) و انتخاب/آپلود تصویر OG در ویرایشگر بصری
 */
(() => {
  const BOOT = window.__FI_VE_BOOT__;
  if (!BOOT) return;
  const { csrf: CSRF, seo: SEO_STORE } = BOOT;

  const frame = document.getElementById('visualFrame');
  const pageSelect = document.getElementById('pageSelect');
  const toast = document.getElementById('veToast');

  // Show status toast in Visual Editor toolbar | نمایش پیام وضعیت در نوار ویرایشگر
  const showToast = (msg, err = false) => {
    if (!toast) return;
    toast.textContent = msg;
    toast.className = 've-toast ' + (err ? 'err' : 'ok');
  };

  // Update live Google SERP snippet preview & character counters | به‌روزرسانی پیش‌نمایش زنده گوگل
  const updateSerp = () => {
    const titleEl = document.getElementById('veSeoTitle');
    const descEl = document.getElementById('veSeoDesc');
    if (!titleEl || !descEl) return;
    const t = titleEl.value.trim();
    const d = descEl.value.trim();
    const base = (SEO_STORE.base_url || location.origin).replace(/\/$/, '');
    document.getElementById('veSerpUrl').textContent = base + (pageSelect?.value || '/');
    document.getElementById('veSerpTitle').textContent = t || (frame?.contentDocument?.title || 'عنوان صفحه در گوگل');
    document.getElementById('veSerpDesc').textContent = d || 'توضیحات متا در نتایج جست‌وجوی گوگل اینجا نمایش داده می‌شود.';
    document.getElementById('veSeoTitleCnt').textContent = `${t.length}/60`;
    document.getElementById('veSeoDescCnt').textContent = `${d.length}/160`;
  };

  // Sync OG image input & thumbnail preview | همگام‌سازی ورودی و پیش‌نمایش تصویر OG
  const setOgImg = (url) => {
    const inp = document.getElementById('veSeoOgImg');
    const pv = document.getElementById('veSeoOgPreview');
    if (inp) inp.value = url || '';
    if (pv) {
      pv.src = url || '';
      pv.style.display = url ? 'block' : 'none';
    }
  };

  // Load saved SEO metadata for the currently selected page | بارگذاری متادیتای سئوی صفحه فعلی
  const syncSeoForm = () => {
    const u = pageSelect?.value || '/';
    const pages = SEO_STORE.pages || {};
    const m = pages[u] || pages[u.replace(/\/$/, '') || '/'] || {};
    const titleEl = document.getElementById('veSeoTitle');
    if (!titleEl) return;
    titleEl.value = m.title || '';
    document.getElementById('veSeoDesc').value = m.description || '';
    setOgImg(m.og_image || '');
    document.getElementById('veSeoCanon').value = m.canonical || '';
    document.getElementById('veSeoNoindex').checked = !!m.noindex;
    updateSerp();
  };

  // OG Image manual input & Media Library tray | انتخاب تصویر OG از کتابخانه رسانه
  document.getElementById('veSeoOgImg')?.addEventListener('input', (e) => setOgImg(e.target.value.trim()));
  document.getElementById('veSeoPickMedia')?.addEventListener('click', async () => {
    const tray = document.getElementById('veSeoMediaTray');
    if (!tray) return;
    if (tray.style.display === 'grid') { tray.style.display = 'none'; return; }
    tray.style.display = 'grid';
    tray.innerHTML = '<small style="grid-column:1/-1;color:var(--fi-muted)">در حال بارگذاری تصاویر رسانه…</small>';
    try {
      const j = await window.FastilieAPI.get('/modules/media/api.php', { type: 'image', per_page: 24 });
      const items = (j.items || []).filter((it) => it && it.url);
      if (!items.length) {
        tray.innerHTML = '<small style="grid-column:1/-1;color:var(--fi-muted)">تصویری در کتابخانه رسانه نیست.</small>';
        return;
      }
      tray.innerHTML = '';
      items.slice(0, 24).forEach((it) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.style.cssText = 'border:1px solid var(--fi-border);border-radius:6px;padding:2px;background:var(--fi-surface);cursor:pointer;overflow:hidden';
        const img = document.createElement('img');
        img.src = it.url;
        img.alt = it.alt || '';
        img.style.cssText = 'width:100%;height:52px;object-fit:cover;display:block;border-radius:4px';
        b.appendChild(img);
        b.addEventListener('click', () => { setOgImg(it.url); tray.style.display = 'none'; });
        tray.appendChild(b);
      });
    } catch (_) {
      tray.innerHTML = '<small style="grid-column:1/-1;color:var(--fi-err-fg)">خطا در دریافت رسانه</small>';
    }
  });

  // Direct OG image upload to Media Library (unified url/item.url contract) | آپلود مستقیم تصویر OG
  document.getElementById('veSeoUploadBtn')?.addEventListener('click', () => document.getElementById('veSeoUploadInp')?.click());
  document.getElementById('veSeoUploadInp')?.addEventListener('change', async (e) => {
    const inp = e.target;
    const file = inp.files?.[0];
    if (!file) return;
    showToast('در حال آپلود تصویر OG…');
    try {
      const fd = new FormData();
      fd.append('action', 'upload');
      fd.append('folder', 'pages');
      fd.append('file', file);
      const j = await window.FastilieAPI.upload('/modules/media/api.php', fd);
      const url = (j && (j.url || (j.item && j.item.url))) || '';
      if (!url) throw new Error('آپلود ناموفق بود');
      setOgImg(url);
      showToast('تصویر در کتابخانه رسانه آپلود و انتخاب شد');
    } catch (err) {
      showToast(err.message || 'خطا در آپلود تصویر', true);
    } finally {
      inp.value = '';
    }
  });

  // Live SERP updates & SEO form save | ذخیره تنظیمات سئوی صفحه در /api/seo.php
  ['veSeoTitle', 'veSeoDesc'].forEach((id) => document.getElementById(id)?.addEventListener('input', updateSerp));
  document.getElementById('veSeoForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const pageUrl = pageSelect?.value || '/';
    const meta = {
      title: document.getElementById('veSeoTitle').value.trim(),
      description: document.getElementById('veSeoDesc').value.trim(),
      og_image: document.getElementById('veSeoOgImg').value.trim(),
      canonical: document.getElementById('veSeoCanon').value.trim(),
      noindex: document.getElementById('veSeoNoindex').checked,
    };
    showToast('در حال ذخیره سئوی صفحه…');
    try {
      await window.FastilieAPI.post('/api/seo.php', { action: 'save_page_seo', page_url: pageUrl, meta });
      SEO_STORE.pages = SEO_STORE.pages || {};
      SEO_STORE.pages[pageUrl] = meta;
      showToast('سئوی این صفحه با موفقیت ذخیره شد');
    } catch (err) {
      showToast(err.message || 'خطا در ذخیره سئو', true);
    }
  });

  window.FastilieVeSeo = { syncSeoForm, updateSerp, setOgImg };
})();
  // Searchable Grouped Page Switcher (Ctrl+P)
  (() => {
    const pageSelect = document.getElementById('pageSelect'); if (!pageSelect) return;
    const wrap = document.getElementById('vePagePicker'), btn = document.getElementById('vePageBtn'), pop = document.getElementById('vePagePop');
    const search = document.getElementById('vePageSearch'), list = document.getElementById('vePageList'), cats = document.getElementById('vePageCats');
    const titleEl = document.getElementById('vePageTitle'), urlEl = document.getElementById('vePageUrl');
    if (!wrap || !btn || !pop || !list) return;
    let curCat = 'all', kbdIdx = -1, filtered = [];
    const catOf = (u) => (u.startsWith('/blog') ? 'blog' : (/^\/(shop|product|cart|checkout)/.test(u) ? 'shop' : 'pages'));
    const allPages = Array.from(pageSelect.options).map((o) => ({ url: o.value, title: (o.textContent || '').trim() || o.value, cat: catOf(o.value) }));
    const syncBtn = () => {
      const cur = allPages.find((p) => p.url === pageSelect.value) || allPages[0];
      if (!cur) return;
      if (titleEl) titleEl.textContent = cur.title;
      if (urlEl) urlEl.textContent = cur.url;
    };
    const render = () => {
      const q = (search?.value || '').trim().toLowerCase();
      filtered = allPages.filter((p) => (curCat === 'all' || p.cat === curCat) && (!q || p.title.toLowerCase().includes(q) || p.url.toLowerCase().includes(q)));
      kbdIdx = filtered.findIndex((p) => p.url === pageSelect.value);
      list.innerHTML = '';
      if (!filtered.length) { const e = document.createElement('div'); e.className = 've-pp-empty'; e.textContent = 'صفحه‌ای یافت نشد.'; list.appendChild(e); return; }
      filtered.forEach((p, idx) => {
        const it = document.createElement('button'); it.type = 'button'; it.className = 've-pp-item' + (p.url === pageSelect.value ? ' active' : ''); it.dataset.idx = String(idx);
        const box = document.createElement('div'); box.style.minWidth = '0'; box.style.flex = '1';
        const b = document.createElement('b'); b.textContent = p.title;
        const sm = document.createElement('small'); sm.dir = 'ltr'; sm.textContent = p.url;
        box.append(b, sm); it.appendChild(box);
        if (p.url === pageSelect.value) { const ck = document.createElement('span'); ck.textContent = '✓'; ck.style.fontWeight = '800'; it.appendChild(ck); }
        it.addEventListener('click', () => choose(p.url));
        list.appendChild(it);
      });
    };
    const choose = (url) => {
      const idx = Array.from(pageSelect.options).findIndex((o) => o.value === url);
      if (idx >= 0) pageSelect.selectedIndex = idx;
      else pageSelect.value = url;
      syncBtn(); close();
      pageSelect.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const open = () => { pop.hidden = false; btn.setAttribute('aria-expanded', 'true'); render(); setTimeout(() => { search?.focus(); search?.select(); }, 20); };
    const close = () => { pop.hidden = true; btn.setAttribute('aria-expanded', 'false'); };
    btn.addEventListener('click', () => (pop.hidden ? open() : close()));
    search?.addEventListener('input', render);
    cats?.addEventListener('click', (e) => { const c = e.target.closest('[data-cat]'); if (!c) return; curCat = c.dataset.cat; cats.querySelectorAll('[data-cat]').forEach((b) => b.classList.toggle('active', b === c)); render(); });
    search?.addEventListener('keydown', (e) => {
      if (!filtered.length) return;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        kbdIdx = e.key === 'ArrowDown' ? (kbdIdx + 1) % filtered.length : (kbdIdx <= 0 ? filtered.length - 1 : kbdIdx - 1);
        list.querySelectorAll('.ve-pp-item').forEach((el, i) => { el.classList.toggle('kbd', i === kbdIdx); if (i === kbdIdx) el.scrollIntoView({ block: 'nearest' }); });
      } else if (e.key === 'Enter' && kbdIdx >= 0 && filtered[kbdIdx]) { e.preventDefault(); choose(filtered[kbdIdx].url); }
      else if (e.key === 'Escape') close();
    });
    document.addEventListener('click', (e) => { if (!pop.hidden && !wrap.contains(e.target)) close(); });
    document.addEventListener('keydown', (e) => { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'p') { e.preventDefault(); pop.hidden ? open() : close(); } else if (e.key === 'Escape' && !pop.hidden) close(); });
    pageSelect.addEventListener('change', syncBtn);
    syncBtn();
  })();

  // Auto-discover visible editable DOM elements when a page has no pre-built mapping (v0.9.7.2)
  window.FastilieVeScanner = {
    scanLiveDom(doc, pgFile, helpers) {
      if (!doc || !doc.body || !helpers) return [];
      const { computeSelector, hashKey, getNodeRegion } = helpers;
      const win = doc.defaultView;
      const isVis = (el) => {
        if (!el || el.closest('#fi-maint-admin-bar') || el.closest('script,style,noscript,template,svg')) return false;
        for (let cur = el; cur && cur !== doc.body && cur !== doc.documentElement; cur = cur.parentElement) {
          if (cur.hasAttribute('hidden')) return false;
          if (cur.classList.contains('fi-ve-region-hide')) continue;
          if (win) {
            const cs = win.getComputedStyle(cur);
            if (cs.display === 'none') return false;
          }
        }
        return true;
      };
      const seen = new Set();
      const buckets = { header: [], body: [], footer: [] };
      const caps = { header: 30, body: 65, footer: 30 };
      const nodes = doc.body.querySelectorAll('h1,h2,h3,h4,h5,h6,p,a,button,img,blockquote,figcaption,li,span,div');
      for (const el of nodes) {
        const reg = getNodeRegion(el);
        if (!buckets[reg] || buckets[reg].length >= caps[reg]) continue;
        if (!isVis(el)) continue;
        const tag = el.tagName;
        let kind = 'text', val = '', label = '';
        if (tag === 'IMG') {
          const src = (el.getAttribute('src') || '').trim();
          if (!src) continue;
          kind = 'image'; val = src;
          label = (el.getAttribute('alt') || 'تصویر صفحه').trim().slice(0, 48);
        } else {
          if (el.querySelector('h1,h2,h3,h4,h5,h6,p,ul,ol,table,form,section,article,div')) continue;
          const txt = (el.textContent || '').replace(/\s+/g, ' ').trim();
          if (txt.length < 2 || txt.length > 600) continue;
          val = txt; label = txt.slice(0, 48);
        }
        const sel = computeSelector(el, doc);
        if (!sel || seen.has(sel)) continue;
        seen.add(sel);
        const key = hashKey(pgFile.toLowerCase() + '|' + sel);
        buckets[reg].push({ key, file: pgFile, selector: sel, kind, tag: tag.toLowerCase(), label: label || 'عنصر صفحه', value: val, _auto: true });
      }
      return [...buckets.header, ...buckets.body, ...buckets.footer];
    },
  };
