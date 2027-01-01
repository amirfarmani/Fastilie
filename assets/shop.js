/* Fastilie Shop Connector for AI-generated HTML pages (data-fi-shop) */
(() => {
  const API = '/modules/shop/api.php';
  const fmt = (n) => Number(n || 0).toLocaleString('fa-IR') + ' تومان';
  let cartState = null;

  const post = async (payload) => {
    const r = await fetch(API, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await r.json();
    if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'عملیات فروشگاه ناموفق بود');
    return j;
  };

  let toastTimer = null;
  const showToast = (msg, err = false) => {
    if (!msg || !document.body) return;
    let el = document.getElementById('fi-shop-toast');
    if (!el) {
      el = document.createElement('div');
      el.id = 'fi-shop-toast';
      el.setAttribute('role', 'status');
      el.setAttribute('aria-live', 'polite');
      el.style.cssText = 'position:fixed;bottom:20px;left:20px;z-index:99999;max-width:340px;padding:12px 16px;border-radius:12px;font-family:tahoma,system-ui,sans-serif;font-size:13px;font-weight:700;color:#fff;box-shadow:0 10px 28px rgba(17,24,39,.22);opacity:0;transform:translateY(10px);transition:opacity .2s ease,transform .2s ease;direction:rtl;pointer-events:none';
      document.body.appendChild(el);
    }
    el.textContent = msg;
    el.style.background = err ? '#b91c1c' : '#18181b';
    el.style.borderRight = err ? '4px solid #fca5a5' : '4px solid #22c55e';
    requestAnimationFrame(() => {
      el.style.opacity = '1';
      el.style.transform = 'translateY(0)';
    });
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
      el.style.opacity = '0';
      el.style.transform = 'translateY(10px)';
    }, 3200);
  };

  const setNotice = (msg, err = false) => {
    const box = document.querySelector('[data-fi-shop-message]');
    if (box) {
      box.textContent = msg;
      box.dataset.fiState = err ? 'error' : 'success';
    }
    showToast(msg, err);
  };

  const updateCartBadges = () => {
    const count = cartState?.item_count || 0;
    document.querySelectorAll('[data-fi-shop="cart-count"]').forEach((el) => {
      el.textContent = String(count);
    });
    document.querySelectorAll('[data-fi-shop="cart-total"]').forEach((el) => {
      el.textContent = fmt(cartState?.total || 0);
    });
  };

  const renderCart = () => {
    updateCartBadges();
    const wrap = document.querySelector('[data-fi-shop="cart"]');
    if (!wrap || !cartState) return;
    const listEl = wrap.querySelector('[data-fi-slot="cart-items"]') || wrap;
    listEl.innerHTML = '';

    if (!cartState.items || !cartState.items.length) {
      const p = document.createElement('p');
      p.textContent = 'سبد خرید شما خالی است.';
      listEl.appendChild(p);
    } else {
      cartState.items.forEach((it) => {
        const row = document.createElement('div');
        row.className = 'fi-cart-item';
        row.style.cssText = 'display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid #eee';

        const info = document.createElement('div');
        const title = document.createElement('b');
        title.textContent = it.title + (it.variant_title ? ' (' + it.variant_title + ')' : '');
        const price = document.createElement('div');
        price.style.fontSize = '12px';
        price.textContent = `${fmt(it.unit_price)} × ${it.qty} = ${fmt(it.line_total)}`;
        info.append(title, price);

        const ctrls = document.createElement('div');
        ctrls.style.cssText = 'display:flex;gap:6px;align-items:center';
        const mkBtn = (txt, fn) => {
          const b = document.createElement('button');
          b.type = 'button';
          b.textContent = txt;
          b.addEventListener('click', fn);
          return b;
        };
        ctrls.append(
          mkBtn('−', () => mutateCart('cart_update', { product_id: it.product_id, variant_id: it.variant_id, qty: it.qty - 1 })),
          mkBtn('+', () => mutateCart('cart_update', { product_id: it.product_id, variant_id: it.variant_id, qty: it.qty + 1 })),
          mkBtn('حذف', () => mutateCart('cart_remove', { product_id: it.product_id, variant_id: it.variant_id }))
        );
        row.append(info, ctrls);
        listEl.appendChild(row);
      });
    }

    const setSlot = (name, val) => {
      wrap.querySelectorAll(`[data-fi-slot="${name}"]`).forEach((el) => { el.textContent = val; });
    };
    setSlot('cart-subtotal', fmt(cartState.subtotal));
    setSlot('cart-discount', fmt(cartState.discount));
    setSlot('cart-shipping', cartState.shipping_cost > 0 ? fmt(cartState.shipping_cost) : 'رایگان');
    setSlot('cart-tax', cartState.tax > 0 ? fmt(cartState.tax) : '۰ تومان');
    setSlot('cart-weight', cartState.total_weight_grams > 0 ? `${Number(cartState.total_weight_grams).toLocaleString('fa-IR')} گرم` : '—');
    setSlot('cart-total', fmt(cartState.total));

    const shipSelect = wrap.querySelector('select[data-fi-shop="shipping"]') || document.querySelector('select[data-fi-shop="shipping"]');
    if (shipSelect && Array.isArray(cartState.shipping_methods)) {
      shipSelect.innerHTML = '';
      cartState.shipping_methods.forEach((m) => {
        const opt = document.createElement('option');
        opt.value = m.code;
        const c = m.calculated_cost !== undefined ? m.calculated_cost : m.cost;
        const eligible = m.eligible !== false;
        opt.textContent = eligible ? `${m.title} (${c > 0 ? fmt(c) : 'رایگان'})` : `${m.title} (غیرقابل ارسال)`;
        opt.disabled = !eligible;
        opt.selected = eligible && m.code === cartState.shipping_code;
        shipSelect.appendChild(opt);
      });
    }
  };

  const mutateCart = async (action, payload = {}) => {
    try {
      const res = await post({ action, ...payload });
      cartState = res.cart;
      renderCart();
      setNotice('سبد خرید به‌روزرسانی شد.');
      document.dispatchEvent(new CustomEvent('fastilie:cart', { detail: cartState }));
      return res;
    } catch (err) {
      setNotice(err.message, true);
      throw err;
    }
  };

  const loadCart = async () => {
    try {
      const r = await fetch(API + '?action=cart', { credentials: 'same-origin', cache: 'no-store' });
      const j = await r.json();
      if (j.ok) {
        cartState = j.cart;
        renderCart();
      }
    } catch (_) {}
  };

  const fillProductNode = (root, prod) => {
    root.querySelectorAll('[data-fi-slot]').forEach((el) => {
      const slot = el.getAttribute('data-fi-slot');
      if (slot === 'product-title') el.textContent = prod.title || '';
      else if (slot === 'product-excerpt') el.textContent = prod.excerpt || '';
      else if (slot === 'product-description') { if (!el.innerHTML.trim()) el.textContent = prod.description || ''; }
      else if (slot === 'product-price') el.textContent = fmt(prod.effective_price);
      else if (slot === 'product-original-price') {
        el.textContent = prod.sale_price ? fmt(prod.price) : '';
        el.style.display = prod.sale_price ? '' : 'none';
      } else if (slot === 'product-image' && el.tagName === 'IMG' && prod.image) {
        el.setAttribute('src', prod.image);
        el.setAttribute('alt', prod.title || '');
      } else if (slot === 'product-link' && el.tagName === 'A') {
        el.setAttribute('href', '/product/' + encodeURIComponent(prod.slug) + '/');
      } else if (slot === 'product-stock') {
        el.textContent = (!prod.manage_stock || prod.stock > 0 || (prod.variants || []).some((v) => v.stock > 0)) ? 'موجود' : 'ناموجود';
      }
    });
  };

  const loadCatalog = async (params = {}) => {
    const grid = document.querySelector('[data-fi-shop="catalog"]');
    if (!grid) return;
    if (!grid._fiTemplate) {
      const tpl = grid.querySelector('[data-fi-template="product-card"]');
      if (tpl) {
        grid._fiTemplate = tpl.cloneNode(true);
        grid._fiTemplate.removeAttribute('data-fi-template');
      }
    }
    const qs = new URLSearchParams({ action: 'catalog' });
    Object.entries(params || {}).forEach(([k, v]) => {
      if (v === undefined || v === null || v === '') return;
      if (k === 'attributes' && typeof v === 'object') {
        Object.entries(v).forEach(([ak, av]) => { if (av) qs.append(`attr[${ak}]`, String(av)); });
      } else {
        qs.set(k, String(v));
      }
    });
    const r = await fetch(API + '?' + qs.toString(), { credentials: 'same-origin', cache: 'no-store' });
    const j = await r.json();
    if (!j.ok) return;

    const filterWrap = document.querySelector('[data-fi-shop="filters"]');
    if (filterWrap && Array.isArray(j.facets) && !filterWrap.dataset.fiRendered) {
      filterWrap.dataset.fiRendered = '1';
      filterWrap.innerHTML = '';
      const activeAttrs = {};
      j.facets.forEach((f) => {
        const grp = document.createElement('div');
        grp.className = 'fi-filter-group';
        const lbl = document.createElement('label');
        lbl.textContent = f.name + ': ';
        const sel = document.createElement('select');
        const allOpt = document.createElement('option');
        allOpt.value = '';
        allOpt.textContent = 'همه';
        sel.appendChild(allOpt);
        (f.values || []).forEach((fv) => {
          const o = document.createElement('option');
          o.value = fv.value;
          o.textContent = `${fv.value} (${fv.count})`;
          sel.appendChild(o);
        });
        sel.addEventListener('change', () => {
          if (sel.value) activeAttrs[f.name] = sel.value;
          else delete activeAttrs[f.name];
          loadCatalog({ ...params, attributes: { ...activeAttrs } });
        });
        lbl.appendChild(sel);
        grp.appendChild(lbl);
        filterWrap.appendChild(grp);
      });
    }

    const catWrap = document.querySelector('[data-fi-shop="categories"]');
    if (catWrap && !catWrap.dataset.fiRendered) {
      catWrap.dataset.fiRendered = '1';
      catWrap.innerHTML = '';
      const allBtn = document.createElement('button');
      allBtn.type = 'button';
      allBtn.textContent = 'همه محصولات';
      allBtn.addEventListener('click', () => loadCatalog({}));
      catWrap.appendChild(allBtn);
      (j.categories || []).forEach((c) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.textContent = c.name;
        b.addEventListener('click', () => loadCatalog({ category: c.slug }));
        catWrap.appendChild(b);
      });
    }

    const lim = parseInt(grid.getAttribute('data-fi-limit') || '0', 10);
    const list = (j.products || []).slice(0, lim > 0 ? lim : undefined);
    grid.classList.remove('fi-st-loading');
    if (!list.length) {
      grid.innerHTML = '<div class="fi-st-empty"><strong>هنوز محصولی منتشر نشده است</strong><span>اولین محصول خود را از پنل مدیریت ثبت کنید تا در این بخش نمایش داده شود.</span></div>';
      return;
    }
    grid.innerHTML = '';
    list.forEach((prod) => {
      const card = grid._fiTemplate ? grid._fiTemplate.cloneNode(true) : document.createElement('article');
      if (!grid._fiTemplate) {
        card.innerHTML = '<a data-fi-slot="product-link"><img data-fi-slot="product-image"><h3 data-fi-slot="product-title"></h3></a><p data-fi-slot="product-price"></p><button type="button" data-fi-add-to-cart>افزودن به سبد</button>';
      }
      fillProductNode(card, prod);
      const addBtn = card.querySelector('[data-fi-add-to-cart]');
      if (addBtn) {
        addBtn.addEventListener('click', () => {
          const firstVar = (prod.variants || []).find((v) => v.stock > 0);
          mutateCart('cart_add', { product_id: prod.id, variant_id: firstVar ? firstVar.id : null, qty: 1 });
        });
      }
      grid.appendChild(card);
    });
  };

  const loadSingleProduct = async () => {
    const box = document.querySelector('[data-fi-shop="product"]');
    if (!box) return;
    const slug = box.getAttribute('data-fi-product-slug') || new URLSearchParams(location.search).get('slug') || '';
    if (!slug) return;
    const r = await fetch(API + '?action=product&slug=' + encodeURIComponent(slug), { credentials: 'same-origin', cache: 'no-store' });
    const j = await r.json();
    if (!j.ok || !j.product) return;
    const prod = j.product;
    fillProductNode(box, prod);

    const varSelect = box.querySelector('select[data-fi-shop="variants"]');
    if (varSelect && Array.isArray(prod.variants) && prod.variants.length) {
      varSelect.innerHTML = '';
      prod.variants.forEach((v) => {
        const opt = document.createElement('option');
        opt.value = String(v.id);
        opt.textContent = `${v.title} — ${fmt(v.effective_price)}` + (v.stock <= 0 ? ' (ناموجود)' : '');
        opt.disabled = v.stock <= 0;
        varSelect.appendChild(opt);
      });
    }

    const addBtn = box.querySelector('[data-fi-add-to-cart]');
    if (addBtn) {
      addBtn.addEventListener('click', () => {
        const qtyEl = box.querySelector('input[data-fi-shop="qty"]');
        const qty = Math.max(1, parseInt(qtyEl?.value || '1', 10));
        const vid = varSelect && varSelect.value ? parseInt(varSelect.value, 10) : null;
        mutateCart('cart_add', { product_id: prod.id, variant_id: vid, qty });
      });
    }
  };

  const bindControls = () => {
    const search = document.querySelector('input[data-fi-shop="search"]');
    if (search) {
      let timer;
      search.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(() => loadCatalog({ q: search.value.trim() }), 250);
      });
    }

    const couponForm = document.querySelector('form[data-fi-shop="coupon-form"]');
    if (couponForm) {
      couponForm.addEventListener('submit', (e) => {
        e.preventDefault();
        const code = (new FormData(couponForm).get('code') || '').toString().trim();
        mutateCart('cart_coupon', { code });
      });
    }

    document.querySelector('select[data-fi-shop="shipping"]')?.addEventListener('change', (e) => {
      mutateCart('cart_shipping', { shipping_code: e.currentTarget.value });
    });
  };


  const bindGallery = () => {
    document.querySelectorAll('[data-fi-gallery-thumb]').forEach((btn) => {
      if (btn.dataset.fiBound) return;
      btn.dataset.fiBound = '1';
      btn.addEventListener('click', () => {
        const url = btn.getAttribute('data-fi-gallery-thumb');
        const mainImg = document.querySelector('[data-fi-slot="product-image"]');
        if (url && mainImg && mainImg.tagName === 'IMG') {
          mainImg.setAttribute('src', url);
        }
        const wrap = btn.closest('[data-fi-gallery]');
        if (wrap) wrap.querySelectorAll('[data-fi-gallery-thumb]').forEach((b) => b.classList.toggle('is-active', b === btn));
      });
    });
  };


  const ensureCheckoutModule = () => {
    if (!document.querySelector('form[data-fi-shop="checkout"], form[data-fi-shop="track-order"]')) return;
    if (window.FastilieShopCheckout || document.querySelector('script[src*="/assets/shop-checkout.js"]')) return;
    const s = document.createElement('script');
    s.src = '/assets/shop-checkout.js';
    s.defer = true;
    document.body.appendChild(s);
  };

  const init = () => {
    bindControls();
    bindGallery();
    loadCart();
    loadCatalog();
    loadSingleProduct();
    window.FastilieShop = {
      API,
      loadCatalog,
      loadCart,
      mutateCart,
      showToast,
      formatPrice: fmt,
      getCartState: () => cartState,
    };
    document.dispatchEvent(new CustomEvent('fastilie:shop-ready'));
    ensureCheckoutModule();
  };

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
  else init();
})();
