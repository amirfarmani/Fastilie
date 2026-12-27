/* Fastilie Unified Storefront JS | اسکریپت یکپارچه ویترین (مینی‌سبد، فیلتر موبایل، تب محصول، مرتب‌سازی خودکار) */
(() => {
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fmt = (n) => Number(n || 0).toLocaleString('fa-IR') + ' تومان';
  const toFa = (n) => String(n ?? '').replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);

  let toastTimer = null;
  const toast = (msg, type = 'ok', actionUrl = '', actionLabel = '') => {
    let el = document.getElementById('stToast');
    if (!el) {
      el = document.createElement('div');
      el.id = 'stToast';
      el.className = 'st-toast';
      el.setAttribute('role', 'status');
      document.body.appendChild(el);
    }
    el.className = 'st-toast ' + (type === 'err' ? 'err' : 'ok');
    el.innerHTML = '<span>' + esc(msg) + '</span>'
      + (actionUrl && actionLabel ? '<a href="' + esc(actionUrl) + '">' + esc(actionLabel) + '</a>' : '');
    requestAnimationFrame(() => el.classList.add('show'));
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => el.classList.remove('show'), 3600);
  };

  const api = async (payload) => {
    const r = await fetch('/modules/shop/api.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const j = await r.json();
    if (!r.ok || !j.ok) throw new Error(j.message || 'خطا در ارتباط با سرور');
    return j;
  };

  let latestCart = window.__FI_INIT_CART__ || null;

  const updateBadges = (c) => {
    const cnt = (c && typeof c.item_count === 'number')
      ? c.item_count
      : ((c?.items || []).reduce((a, b) => a + (Number(b.qty) || 0), 0));
    document.querySelectorAll('#stCartBadge,[data-fi-shop="cart-count"]').forEach((el) => {
      el.textContent = toFa(cnt || 0);
    });
  };

  const ensureMiniCart = () => {
    let bg = document.getElementById('stMiniCartBg');
    if (bg) return bg;
    bg = document.createElement('div');
    bg.id = 'stMiniCartBg';
    bg.className = 'st-drawer-bg';
    bg.innerHTML = `<aside id="stMiniCart" class="st-drawer" aria-label="سبد خرید">
      <div class="st-drawer-hd">
        <b>سبد خرید شما</b>
        <button type="button" class="st-btn sm" id="stMiniCartClose" aria-label="بستن">بستن ✕</button>
      </div>
      <div class="st-drawer-body" id="stMiniCartBody"><div class="st-skel lg"></div></div>
      <div class="st-drawer-ft" id="stMiniCartFoot"></div>
    </aside>`;
    document.body.appendChild(bg);
    bg.addEventListener('click', (e) => { if (e.target === bg) closeMiniCart(); });
    bg.querySelector('#stMiniCartClose')?.addEventListener('click', closeMiniCart);
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeMiniCart(); });
    return bg;
  };

  const renderMiniCart = (cart) => {
    latestCart = cart || { items: [], subtotal: 0, total: 0 };
    updateBadges(latestCart);
    const body = document.getElementById('stMiniCartBody');
    const foot = document.getElementById('stMiniCartFoot');
    if (!body || !foot) return;
    const items = latestCart.items || [];
    if (!items.length) {
      body.innerHTML = '<div style="text-align:center;padding:42px 12px;color:var(--st-muted)"><p style="margin:0 0 14px">سبد خرید شما خالی است.</p><a class="st-btn pri" href="/shop">مشاهده محصولات</a></div>';
      foot.innerHTML = '';
      return;
    }
    body.innerHTML = items.map((it) => {
      const stSc = document.querySelector('script[src*="storefront.js"]');
        const shopBase = (stSc && stSc.dataset && stSc.dataset.shopBase) || '/shop';
        const prodBase = (stSc && stSc.dataset && stSc.dataset.productBase) || '/product/';
        const safeHref = (u) => { const s = String(u || '').trim(); return /^(?:\/|https?:\/\/)/i.test(s) ? s : ''; };
        const pUrl = safeHref(it.slug ? (prodBase + encodeURIComponent(it.slug) + '/') : shopBase) || '/shop';
        const imgUrl = safeHref(it.image);
      const img = imgUrl ? `<img src="${esc(imgUrl)}" alt="">` : '<div class="st-mc-ph">تصویر</div>';
      return `<div class="st-mc-item">
        <a href="${esc(pUrl)}">${img}</a>
        <div style="min-width:0">
          <a href="${esc(pUrl)}" class="st-mc-title">${esc(it.title)}</a>
          ${it.variant_label ? `<div style="font-size:11.5px;color:var(--st-muted)">${esc(it.variant_label)}</div>` : ''}
          <div style="font-size:12.5px;font-weight:800;color:var(--st-pri);margin-top:4px">${fmt(it.unit_price)}</div>
          <div style="display:flex;align-items:center;gap:8px;margin-top:6px">
            <div class="st-mc-qty">
              <button type="button" data-mcq="-1" data-pid="${esc(it.product_id)}" data-vid="${esc(it.variant_id || '')}">−</button>
              <span>${toFa(it.qty)}</span>
              <button type="button" data-mcq="1" data-pid="${esc(it.product_id)}" data-vid="${esc(it.variant_id || '')}">+</button>
            </div>
            <button type="button" class="st-btn sm danger" data-mcrm="1" data-pid="${esc(it.product_id)}" data-vid="${esc(it.variant_id || '')}">حذف</button>
          </div>
        </div>
      </div>`;
    }).join('');

    body.querySelectorAll('[data-mcq]').forEach((b) => b.addEventListener('click', async () => {
      const cur = items.find((x) => String(x.product_id) === b.dataset.pid && String(x.variant_id || '') === b.dataset.vid);
      const next = (cur ? Number(cur.qty) : 1) + Number(b.dataset.mcq);
      try {
        const j = await api(next <= 0
          ? { action: 'cart_remove', product_id: Number(b.dataset.pid), variant_id: b.dataset.vid || null }
          : { action: 'cart_update', product_id: Number(b.dataset.pid), variant_id: b.dataset.vid || null, qty: next });
        renderMiniCart(j.cart);
      } catch (err) { toast(err.message, 'err'); }
    }));

    body.querySelectorAll('[data-mcrm]').forEach((b) => b.addEventListener('click', async () => {
      try {
        const j = await api({ action: 'cart_remove', product_id: Number(b.dataset.pid), variant_id: b.dataset.vid || null });
        renderMiniCart(j.cart);
      } catch (err) { toast(err.message, 'err'); }
    }));

    foot.innerHTML = `<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;font-size:14.5px"><span>جمع کل:</span><b style="font-size:16px">${fmt(latestCart.total ?? latestCart.subtotal)}</b></div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
        <a href="/cart" class="st-btn">مشاهده سبد</a>
        <a href="/checkout" class="st-btn pri">تسویه‌حساب ←</a>
      </div>`;
  };

  const openMiniCart = async () => {
    const bg = ensureMiniCart();
    bg.classList.add('open');
    document.body.style.overflow = 'hidden';
    if (latestCart) renderMiniCart(latestCart);
    try {
      const r = await fetch('/modules/shop/api.php?action=cart');
      const j = await r.json();
      if (j.cart) renderMiniCart(j.cart);
    } catch (_) {}
  };

  const closeMiniCart = () => {
    document.getElementById('stMiniCartBg')?.classList.remove('open');
    document.body.style.overflow = '';
  };

  const syncCartBadge = (cart) => {
    if (cart) { latestCart = cart; updateBadges(cart); return; }
    if (latestCart) { updateBadges(latestCart); return; }
    fetch('/modules/shop/api.php?action=cart')
      .then((r) => r.json())
      .then((j) => { latestCart = j.cart || {}; updateBadges(latestCart); })
      .catch(() => {});
  };

  window.FastilieStore = { esc, fmt, toFa, toast, api, syncCartBadge, openMiniCart, closeMiniCart };

  // Open Mini-Cart Drawer on utility bar cart click (except when already on /cart or /checkout)
  document.addEventListener('click', (e) => {
    const cartLink = e.target.closest?.('[data-st-open-cart]');
    if (cartLink && !/^\/(cart|checkout|shop\/cart|shop\/checkout)/i.test(location.pathname)) {
      e.preventDefault();
      openMiniCart();
      return;
    }
    const addBtn = e.target.closest?.('[data-fi-add-cart]');
    if (addBtn) {
      const orig = addBtn.textContent;
      addBtn.disabled = true;
      addBtn.textContent = 'در حال افزودن…';
      setTimeout(() => {
        addBtn.disabled = false;
        addBtn.textContent = 'افزوده شد ✓';
        openMiniCart();
        setTimeout(() => { addBtn.textContent = orig; }, 1400);
      }, 420);
    }
  });

  // Re-bindable UI hooks for both initial load and Soft Router (<main>) swaps | اتصال مجدد المان‌های پویا پس از ناوبری نرم
  const initDynamicUI = () => {
    const filterAside = document.getElementById('shFilterAside');
    const filterBg = document.getElementById('shFilterBg');
    const setFilterOpen = (open) => {
      filterAside?.classList.toggle('open', open);
      filterBg?.classList.toggle('open', open);
      document.body.style.overflow = open ? 'hidden' : '';
    };
    const ft = document.getElementById('shFilterToggle');
    if (ft && !ft.dataset.fiBound) { ft.dataset.fiBound = '1'; ft.addEventListener('click', () => setFilterOpen(true)); }
    const fc = document.getElementById('shFilterClose');
    if (fc && !fc.dataset.fiBound) { fc.dataset.fiBound = '1'; fc.addEventListener('click', () => setFilterOpen(false)); }
    if (filterBg && !filterBg.dataset.fiBound) { filterBg.dataset.fiBound = '1'; filterBg.addEventListener('click', () => setFilterOpen(false)); }

    document.querySelectorAll('[data-fi-tab]').forEach((btn) => {
      if (btn.dataset.fiBound) return; btn.dataset.fiBound = '1';
      btn.addEventListener('click', () => {
        const id = btn.getAttribute('data-fi-tab');
        const card = btn.closest('.fi-tabs-card');
        if (!card || !id) return;
        card.querySelectorAll('.fi-tab-btn').forEach((b) => b.classList.remove('active'));
        card.querySelectorAll('.fi-tab-pane').forEach((p) => p.classList.remove('active'));
        btn.classList.add('active');
        const pane = document.getElementById(id); if (pane && card.contains(pane)) pane.classList.add('active');
      });
    });

    document.querySelectorAll('[data-fi-gallery-thumb]').forEach((btn) => {
      if (btn.dataset.fiBound) return; btn.dataset.fiBound = '1';
      btn.addEventListener('click', () => {
        const url = btn.getAttribute('data-fi-gallery-thumb');
        const mainImg = document.querySelector('.fi-prod-img');
        if (mainImg && url) mainImg.src = url;
        document.querySelectorAll('[data-fi-gallery-thumb]').forEach((b) => b.classList.remove('is-active'));
        btn.classList.add('is-active');
      });
    });

    const sticky = document.getElementById('fiStickyBuyBtn');
    if (sticky && !sticky.dataset.fiBound) {
      sticky.dataset.fiBound = '1';
      sticky.addEventListener('click', () => document.querySelector('[data-fi-add-to-cart]')?.click());
    }

    document.querySelectorAll('[data-auto-submit="1"]').forEach((el) => {
      if (el.dataset.fiBound) return; el.dataset.fiBound = '1';
      el.addEventListener('change', () => el.form && el.form.submit());
    });
  };
  initDynamicUI();
  document.addEventListener('fi:navigated', () => { initDynamicUI(); syncCartBadge(); });
  syncCartBadge();
})();
