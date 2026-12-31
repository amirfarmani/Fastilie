(() => {
  'use strict';

  const dataEl = document.getElementById('fiCmdkData');
  const triggerBtn = document.getElementById('fiCmdkBtn');
  if (!dataEl) return;

  let commands = [];
  try {
    const parsed = JSON.parse(dataEl.textContent || '[]');
    if (Array.isArray(parsed)) commands = parsed;
  } catch (_) {
    return;
  }

  const norm = (str) => String(str || '')
    .toLowerCase()
    .replace(/[\u064A\u0649]/g, '\u06CC')
    .replace(/\u0643/g, '\u06A9')
    .replace(/\u200C/g, ' ')
    .replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))
    .replace(/\s+/g, ' ')
    .trim();

  const inferCat = (c) => {
    const h = String(c.href || '');
    if (h.includes('tab=products') || h.includes('tab=coupons')) return 'products';
    if (h.includes('tab=orders')) return 'orders';
    if (h.includes('/blog/') || h.includes('/content.php')) return 'posts';
    if (h.includes('/users/') || h.includes('/forms/') || h.includes('/reviews/') || h.includes('/audience.php')) return 'customers';
    return 'quick';
  };

  const quickActions = [
    { title: 'افزودن محصول جدید', sub: 'ثبت سریع کالا یا فایل دانلودی در فروشگاه', group: 'دسترسی سریع', cat: 'products', href: '/modules/shop/admin.php?tab=products&new=1', keywords: 'افزودن محصول جدید کالا add product' },
    { title: 'نوشتن مقاله جدید', sub: 'نگارش و انتشار نوشته جدید در وبلاگ سایت', group: 'دسترسی سریع', cat: 'posts', href: '/modules/blog/admin.php?tab=editor', keywords: 'نوشتن مقاله جدید وبلاگ new post' },
  ];

  const indexed = [...quickActions, ...commands].map((c) => ({
    item: { ...c, cat: c.cat || inferCat(c) },
    haystack: norm([c.title, c.sub || '', c.group, c.keywords || '', c.href || ''].join(' ')),
  }));

  const CHIPS = [
    { id: 'all', label: 'همه نتایج' },
    { id: 'products', label: 'محصولات' },
    { id: 'orders', label: 'سفارش‌ها' },
    { id: 'posts', label: 'مقالات' },
    { id: 'customers', label: 'مخاطبان' },
  ];

  let backdrop = null;
  let inputEl = null;
  let chipsEl = null;
  let listEl = null;
  let countEl = null;
  let activeIndex = 0;
  let activeCat = 'all';
  let liveItems = [];
  let visibleItems = [];
  let prevFocus = null;
  let isOpen = false;
  let fetchTimer = null;
  let fetchSeq = 0;

  function fetchLive(q) {
    const seq = ++fetchSeq;
    const url = `/api/admin-search.php?q=${encodeURIComponent(q)}&cat=${encodeURIComponent(activeCat)}`;
    fetch(url, { credentials: 'same-origin' })
      .then((r) => (r.ok ? r.json() : null))
      .then((j) => {
        if (seq !== fetchSeq || !isOpen) return;
        liveItems = (j && j.ok && Array.isArray(j.items)) ? j.items : [];
        renderList(inputEl ? inputEl.value : '');
      })
      .catch(() => {});
  }

  function scheduleLive(q) {
    clearTimeout(fetchTimer);
    fetchTimer = setTimeout(() => fetchLive(q), 140);
  }

  function buildModal() {
    if (backdrop) return;
    backdrop = document.createElement('div');
    backdrop.className = 'fi-cmdk-backdrop';
    backdrop.id = 'fiCmdkModal';
    backdrop.setAttribute('role', 'dialog');
    backdrop.setAttribute('aria-modal', 'true');
    backdrop.setAttribute('aria-label', 'جستجوی سریع پنل مدیریت');
    backdrop.hidden = true;

    const dialog = document.createElement('div');
    dialog.className = 'fi-cmdk-dialog';

    const head = document.createElement('div');
    head.className = 'fi-cmdk-head';

    inputEl = document.createElement('input');
    inputEl.type = 'search';
    inputEl.className = 'fi-cmdk-input';
    inputEl.placeholder = 'جستجوی محصولات، سفارش‌ها، مقالات، مخاطبان یا تنظیمات...';
    inputEl.setAttribute('autocomplete', 'off');
    inputEl.setAttribute('aria-label', 'عبارت جستجو');

    const escHint = document.createElement('kbd');
    escHint.className = 'fi-cmdk-esc';
    escHint.textContent = 'Esc';
    escHint.title = 'بستن (Esc)';
    escHint.addEventListener('click', close);

    head.appendChild(inputEl);
    head.appendChild(escHint);

    chipsEl = document.createElement('div');
    chipsEl.className = 'fi-cmdk-chips';
    chipsEl.setAttribute('role', 'tablist');
    CHIPS.forEach((ch) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'fi-cmdk-chip' + (ch.id === activeCat ? ' active' : '');
      b.dataset.cat = ch.id;
      b.textContent = ch.label;
      b.addEventListener('click', () => {
        activeCat = ch.id;
        chipsEl.querySelectorAll('.fi-cmdk-chip').forEach((el) => el.classList.toggle('active', el.dataset.cat === activeCat));
        renderList(inputEl.value);
        fetchLive(inputEl.value);
        inputEl.focus();
      });
      chipsEl.appendChild(b);
    });

    listEl = document.createElement('div');
    listEl.className = 'fi-cmdk-list';
    listEl.setAttribute('role', 'listbox');

    const foot = document.createElement('div');
    foot.className = 'fi-cmdk-foot';
    const keys = document.createElement('span');
    keys.textContent = '↑↓ جابه‌جایی در فهرست · Enter باز کردن مورد';
    countEl = document.createElement('span');
    foot.appendChild(keys);
    foot.appendChild(countEl);

    dialog.appendChild(head);
    dialog.appendChild(chipsEl);
    dialog.appendChild(listEl);
    dialog.appendChild(foot);
    backdrop.appendChild(dialog);
    document.body.appendChild(backdrop);

    backdrop.addEventListener('click', (e) => {
      if (e.target === backdrop) close();
    });
    inputEl.addEventListener('input', () => {
      renderList(inputEl.value);
      scheduleLive(inputEl.value);
    });
    inputEl.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        moveActive(1);
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        moveActive(-1);
      } else if (e.key === 'Enter') {
        e.preventDefault();
        selectActive();
      } else if (e.key === 'Escape') {
        e.preventDefault();
        close();
      }
    });
  }

  function renderList(rawQuery) {
    const q = norm(rawQuery);
    const terms = q ? q.split(' ') : [];

    // Filter live DB/file items first
    const matchedLive = liveItems.filter((it) => activeCat === 'all' || it.cat === activeCat);

    // Filter local menu & quick-action catalog
    const matchedLocal = indexed
      .filter((entry) => {
        if (activeCat !== 'all' && entry.item.cat !== activeCat) return false;
        return terms.every((t) => entry.haystack.includes(t));
      })
      .map((entry) => entry.item);

    const seenHref = new Set();
    const combined = [];
    for (const it of [...matchedLive, ...matchedLocal]) {
      const k = (it.href || '') + '|' + (it.title || '');
      if (seenHref.has(k)) continue;
      seenHref.add(k);
      combined.push(it);
      if (combined.length >= 24) break;
    }

    visibleItems = combined;
    activeIndex = 0;
    listEl.innerHTML = '';

    if (visibleItems.length === 0) {
      const empty = document.createElement('div');
      empty.className = 'fi-cmdk-empty';
      empty.textContent = 'موردی با این عبارت پیدا نشد. کلمه کوتاه‌تری امتحان کنید.';
      listEl.appendChild(empty);
      if (countEl) countEl.textContent = '۰ نتیجه';
      return;
    }

    const groups = new Map();
    visibleItems.forEach((item, idx) => {
      const g = item.group || 'سایر';
      if (!groups.has(g)) groups.set(g, []);
      groups.get(g).push({ item, idx });
    });

    groups.forEach((entries, groupName) => {
      const gEl = document.createElement('div');
      gEl.className = 'fi-cmdk-group';
      gEl.textContent = groupName;
      listEl.appendChild(gEl);

      entries.forEach(({ item, idx }) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'fi-cmdk-item' + (idx === activeIndex ? ' active' : '');
        btn.setAttribute('role', 'option');
        btn.setAttribute('aria-selected', idx === activeIndex ? 'true' : 'false');
        btn.dataset.idx = String(idx);

        const textWrap = document.createElement('span');
        textWrap.className = 'fi-cmdk-item-text';
        const title = document.createElement('span');
        title.className = 'fi-cmdk-item-title';
        title.textContent = item.title;
        textWrap.appendChild(title);
        if (item.sub) {
          const sub = document.createElement('small');
          sub.className = 'fi-cmdk-item-sub';
          sub.textContent = item.sub;
          textWrap.appendChild(sub);
        }

        const go = document.createElement('span');
        go.className = 'fi-cmdk-item-go';
        go.textContent = item.external ? '↗' : '↵';

        btn.appendChild(textWrap);
        btn.appendChild(go);

        btn.addEventListener('mouseenter', () => setActive(idx));
        btn.addEventListener('click', () => navigate(item));
        listEl.appendChild(btn);
      });
    });

    const faNum = String(visibleItems.length).replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]);
    if (countEl) countEl.textContent = `${faNum} نتیجه یافت شد`;
  }

  function setActive(idx) {
    if (!visibleItems.length) return;
    activeIndex = (idx + visibleItems.length) % visibleItems.length;
    const btns = listEl.querySelectorAll('.fi-cmdk-item');
    btns.forEach((b) => {
      const isAct = Number(b.dataset.idx) === activeIndex;
      b.classList.toggle('active', isAct);
      b.setAttribute('aria-selected', isAct ? 'true' : 'false');
      if (isAct) b.scrollIntoView({ block: 'nearest' });
    });
  }

  function moveActive(delta) {
    setActive(activeIndex + delta);
  }

  function navigate(item) {
    close();
    if (!item || !item.href) return;
    if (item.external) {
      window.open(item.href, '_blank', 'noopener');
    } else {
      window.location.href = item.href;
    }
  }

  function selectActive() {
    if (visibleItems[activeIndex]) navigate(visibleItems[activeIndex]);
  }

  function open() {
    buildModal();
    if (isOpen) return;
    prevFocus = document.activeElement;
    isOpen = true;
    backdrop.hidden = false;
    backdrop.classList.add('open', 'is-open');
    document.body.classList.add('fi-cmdk-open');
    inputEl.value = '';
    renderList('');
    fetchLive('');
    requestAnimationFrame(() => inputEl.focus());
  }

  function close() {
    if (!isOpen || !backdrop) return;
    isOpen = false;
    backdrop.classList.remove('open', 'is-open');
    backdrop.hidden = true;
    document.body.classList.remove('fi-cmdk-open');
    if (prevFocus && typeof prevFocus.focus === 'function') prevFocus.focus();
  }

  if (triggerBtn) {
    triggerBtn.addEventListener('click', open);
  }

  document.addEventListener('keydown', (e) => {
    const key = String(e.key || '').toLowerCase();
    const isK = key === 'k' || key === 'ن' || e.code === 'KeyK';
    if ((e.ctrlKey || e.metaKey) && !e.altKey && isK) {
      e.preventDefault();
      if (isOpen) close();
      else open();
      return;
    }
    if (e.key === 'Escape' && isOpen) {
      e.preventDefault();
      close();
    }
  });
})();
