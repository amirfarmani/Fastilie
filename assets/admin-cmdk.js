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

  const indexed = commands.map((c) => ({
    item: c,
    haystack: norm([c.title, c.group, c.keywords || '', c.href || ''].join(' ')),
  }));

  let backdrop = null;
  let inputEl = null;
  let listEl = null;
  let countEl = null;
  let activeIndex = 0;
  let visibleItems = [];
  let prevFocus = null;
  let isOpen = false;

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
    inputEl.placeholder = 'جستجوی سریع صفحات، تب‌ها و تنظیمات... (مثلاً: بکاپ، درگاه، فونت، ۲FA)';
    inputEl.setAttribute('autocomplete', 'off');
    inputEl.setAttribute('aria-label', 'عبارت جستجو');

    const escHint = document.createElement('kbd');
    escHint.className = 'fi-cmdk-kbd';
    escHint.textContent = 'Esc';

    head.append(inputEl, escHint);

    listEl = document.createElement('div');
    listEl.className = 'fi-cmdk-list';
    listEl.setAttribute('role', 'listbox');

    const foot = document.createElement('div');
    foot.className = 'fi-cmdk-foot';
    countEl = document.createElement('span');
    const navHint = document.createElement('span');
    navHint.textContent = '↑↓ انتخاب  •  Enter اجرا  •  Esc بستن';
    foot.append(countEl, navHint);

    dialog.append(head, listEl, foot);
    backdrop.appendChild(dialog);
    document.body.appendChild(backdrop);

    backdrop.addEventListener('click', (e) => {
      if (e.target === backdrop) closeModal();
    });
    inputEl.addEventListener('input', () => {
      activeIndex = 0;
      renderList(inputEl.value);
    });
    inputEl.addEventListener('keydown', onKeyNav);
  }

  function executeCommand(cmd) {
    if (!cmd) return;
    closeModal();
    if (cmd.action === 'toggle_theme') {
      const btn = document.getElementById('fiThemeToggle');
      if (btn) btn.click();
      return;
    }
    if (cmd.href) {
      if (cmd.external) {
        window.open(cmd.href, '_blank', 'noopener');
      } else {
        window.location.href = cmd.href;
      }
    }
  }

  function updateActiveClass() {
    const rows = listEl.querySelectorAll('.fi-cmdk-item');
    rows.forEach((el, idx) => {
      const active = idx === activeIndex;
      el.classList.toggle('is-active', active);
      el.setAttribute('aria-selected', active ? 'true' : 'false');
      if (active) el.scrollIntoView({ block: 'nearest' });
    });
  }

  function renderList(query) {
    const q = norm(query);
    const terms = q ? q.split(' ') : [];
    visibleItems = indexed
      .filter((entry) => terms.every((t) => entry.haystack.includes(t)))
      .map((entry) => entry.item);

    listEl.textContent = '';
    if (!visibleItems.length) {
      const empty = document.createElement('div');
      empty.className = 'fi-cmdk-empty';
      empty.textContent = 'موردی با این عبارت پیدا نشد.';
      listEl.appendChild(empty);
      countEl.textContent = '۰ نتیجه';
      return;
    }

    if (activeIndex >= visibleItems.length) activeIndex = 0;
    let lastGroup = '';
    visibleItems.forEach((cmd, idx) => {
      if (cmd.group && cmd.group !== lastGroup) {
        lastGroup = cmd.group;
        const grpEl = document.createElement('div');
        grpEl.className = 'fi-cmdk-group';
        grpEl.textContent = lastGroup;
        listEl.appendChild(grpEl);
      }
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'fi-cmdk-item' + (idx === activeIndex ? ' is-active' : '');
      btn.setAttribute('role', 'option');
      btn.setAttribute('aria-selected', idx === activeIndex ? 'true' : 'false');

      const titleSpan = document.createElement('span');
      titleSpan.className = 'fi-cmdk-item-title';
      titleSpan.textContent = cmd.title || '';

      const metaSpan = document.createElement('span');
      metaSpan.className = 'fi-cmdk-item-meta';
      metaSpan.textContent = cmd.badge || (cmd.external ? 'باز شدن در تب جدید' : '↵');

      btn.append(titleSpan, metaSpan);
      btn.addEventListener('mouseenter', () => {
        activeIndex = idx;
        updateActiveClass();
      });
      btn.addEventListener('click', () => executeCommand(cmd));
      listEl.appendChild(btn);
    });
    countEl.textContent = visibleItems.length.toLocaleString('fa-IR') + ' مورد';
  }

  function onKeyNav(e) {
    if (e.key === 'Escape') {
      e.preventDefault();
      closeModal();
      return;
    }
    if (!visibleItems.length) return;
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      activeIndex = (activeIndex + 1) % visibleItems.length;
      updateActiveClass();
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      activeIndex = (activeIndex - 1 + visibleItems.length) % visibleItems.length;
      updateActiveClass();
    } else if (e.key === 'Enter') {
      e.preventDefault();
      executeCommand(visibleItems[activeIndex]);
    }
  }

  function openModal() {
    buildModal();
    if (isOpen) return;
    prevFocus = document.activeElement;
    isOpen = true;
    backdrop.hidden = false;
    backdrop.classList.add('open');
    document.body.classList.add('fi-cmdk-open');
    inputEl.value = '';
    activeIndex = 0;
    renderList('');
    setTimeout(() => inputEl && inputEl.focus(), 10);
  }

  function closeModal() {
    if (!isOpen || !backdrop) return;
    isOpen = false;
    backdrop.hidden = true;
    backdrop.classList.remove('open');
    document.body.classList.remove('fi-cmdk-open');
    if (prevFocus && typeof prevFocus.focus === 'function') {
      try { prevFocus.focus(); } catch (_) {}
    }
  }

  document.addEventListener('click', (e) => {
    const btn = e.target && e.target.closest ? e.target.closest('#fiCmdkBtn') : null;
    if (!btn) return;
    e.preventDefault();
    if (isOpen) closeModal();
    else openModal();
  });

  document.addEventListener('keydown', (e) => {
    const key = (e.key || '').toLowerCase();
    if ((e.ctrlKey || e.metaKey) && key === 'k') {
      e.preventDefault();
      if (isOpen) closeModal();
      else openModal();
      return;
    }
    if (e.key === 'Escape' && isOpen) {
      e.preventDefault();
      closeModal();
      return;
    }
    if (e.key === '/' && !isOpen && !e.ctrlKey && !e.metaKey && !e.altKey) {
      const tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
      const editable = e.target && e.target.isContentEditable;
      if (tag !== 'input' && tag !== 'textarea' && tag !== 'select' && !editable) {
        e.preventDefault();
        openModal();
      }
    }
  });
})();
