/*
 * Fastilie Shop Admin — Orders, Categories, Coupons, Shipping & Settings Controller
 * ماژول عملیات فروشگاه در پنل مدیریت: سفارش‌ها، دسته‌بندی‌ها، کد تخفیف، حمل‌ونقل و تنظیمات درگاه/مالیات
 */
(() => {
  const ctx = window.FastilieShopAdmin;
  if (!ctx) return;
  const { showMsg, askConfirm, apiPost } = ctx;

  // ==================== ORDERS (Status, Payment Approval, Tracking, Split Modal & Bulk) ====================
  document.querySelectorAll('.ord-status-sel').forEach((sel) => {
    sel.addEventListener('change', async () => {
      try {
        const j = await apiPost({ action: 'update_order', order_id: Number(sel.dataset.id), order_status: sel.value });
        showMsg(j.message || 'وضعیت سفارش ذخیره شد.');
      } catch (err) { showMsg(err.message, true); }
    });
  });

  document.querySelectorAll('.approve-ord-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      if (!(await askConfirm('پرداخت این سفارش تأیید شود؟', { confirmText: 'بله، تأیید شود', danger: false }))) return;
      try {
        await apiPost({ action: 'update_order', order_id: Number(btn.dataset.id), approve_payment: true });
        location.reload();
      } catch (err) { showMsg(err.message, true); }
    });
  });

  document.querySelectorAll('.ord-track-save').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const id = parseInt(btn.dataset.id, 10);
      const inp = document.querySelector(`.ord-track-inp[data-id="${id}"]`);
      const code = inp ? inp.value.trim() : '';
      try {
        await apiPost({ action: 'update_order', order_id: id, tracking_code: code });
        showMsg('کد رهگیری پستی ذخیره شد.');
      } catch (err) { showMsg(err.message, true); }
    });
  });

  // 2-Column Split Order Status & Tracking Modal
  const ordModal = document.getElementById('orderStatusModal');
  const closeOrdModal = () => ordModal?.classList.remove('open');
  document.getElementById('closeOrdModalBtn')?.addEventListener('click', closeOrdModal);
  document.getElementById('cancelOrdModalBtn')?.addEventListener('click', closeOrdModal);
  ordModal?.addEventListener('click', (e) => { if (e.target === ordModal) closeOrdModal(); });

  document.querySelectorAll('.open-ord-modal-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      let o = {};
      try { o = JSON.parse(btn.dataset.order || '{}'); } catch (_) { o = {}; }
      const idEl = document.getElementById('omOrderId');
      const stEl = document.getElementById('omOrderStatus');
      const trEl = document.getElementById('omTrackingCode');
      const subEl = document.getElementById('omOrderSub');
      const bdgEl = document.getElementById('omSummaryBadge');
      const ordBdgEl = document.getElementById('omOrderBadge');
      const shipEl = document.getElementById('omShippingMethod');
      const nmEl = document.getElementById('omSummaryName');
      const mbEl = document.getElementById('omSummaryMobile');
      const adEl = document.getElementById('omSummaryAddress');
      if (idEl) idEl.value = String(o.id || 0);
      if (stEl) { stEl.value = o.order_status || 'processing'; stEl.dispatchEvent(new Event('change')); }
      if (trEl) trEl.value = o.tracking_code || '';
      if (ordBdgEl) ordBdgEl.textContent = o.order_number ? `#${o.order_number}` : '—';
      if (shipEl) shipEl.textContent = o.shipping_title || 'پست پیشتاز / پیش‌فرض';
      if (subEl) subEl.textContent = `وضعیت سفارش #${o.order_number || ''} و کد رهگیری پستی را به‌روزرسانی کنید.`;
      if (bdgEl) bdgEl.textContent = o.order_status_label || '—';
      if (nmEl) nmEl.textContent = o.customer_name || '—';
      if (mbEl) mbEl.textContent = o.customer_mobile || '—';
      if (adEl) adEl.textContent = o.address || 'نشانی ثبت نشده است.';
      ordModal?.classList.add('open');
    });
  });

  document.getElementById('orderStatusModalForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.currentTarget);
    try {
      const j = await apiPost({
        action: 'update_order',
        order_id: Number(fd.get('order_id') || 0),
        order_status: String(fd.get('order_status') || ''),
        tracking_code: String(fd.get('tracking_code') || '').trim(),
      });
      closeOrdModal();
      showMsg(j.message || 'وضعیت و کد رهگیری سفارش ذخیره شد.');
      setTimeout(() => location.reload(), 450);
    } catch (err) { showMsg(err.message, true); }
  });

  document.getElementById('ordCheckAll')?.addEventListener('change', (e) => {
    document.querySelectorAll('.ord-chk').forEach((c) => { c.checked = e.currentTarget.checked; });
  });

  document.getElementById('ordBulkApply')?.addEventListener('click', async () => {
    const st = document.getElementById('ordBulkStatus')?.value || '';
    const ids = Array.from(document.querySelectorAll('.ord-chk:checked')).map((c) => parseInt(c.value, 10));
    if (!st || !ids.length) { showMsg('سفارش‌ها و وضعیت مورد نظر را انتخاب کنید.', true); return; }
    if (!(await askConfirm(`وضعیت ${ids.length} سفارش تغییر کند؟`, { confirmText: 'اعمال', danger: st === 'cancelled' }))) return;
    try {
      const j = await apiPost({ action: 'orders_bulk', ids, order_status: st });
      showMsg(j.message || 'سفارش‌ها به‌روزرسانی شدند.');
      setTimeout(() => location.reload(), 450);
    } catch (err) { showMsg(err.message, true); }
  });

  // ==================== DIRECT SHOP SETTINGS (Designer Edition v4.2) ====================
  document.getElementById('shopQuickSettingsForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const f = e.currentTarget;
    try {
      const j = await apiPost({
        action: 'save_shop_settings',
        currency_label: f.currency_label?.value || 'تومان',
        active_gateway: f.active_gateway?.value || 'zarinpal',
        online_ordering_enabled: !!f.online_ordering_enabled?.checked,
        flat_shipping_cost: Number(f.flat_shipping_cost?.value || 0),
        free_shipping_threshold: Number(f.free_shipping_threshold?.value || 0),
        free_shipping_enabled: !!f.free_shipping_enabled?.checked,
        local_pickup_enabled: !!f.local_pickup_enabled?.checked,
      });
      showMsg(j.message || 'تنظیمات فروشگاه ذخیره شد.');
    } catch (err) { showMsg(err.message, true); }
  });

  // ==================== PAYMENT, TAX, NOTIFICATIONS & WEBHOOKS ====================
  document.getElementById('paySettingsForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const f = e.currentTarget;
    try {
      const j = await apiPost({
        action: 'save_shop_settings',
        order_expire_minutes: Number(f.order_expire_minutes?.value || 20),
        tax: {
          enabled: !!f.tax_enabled?.checked,
          rate: Number(f.tax_rate?.value || 0),
          label: f.tax_label?.value || 'مالیات بر ارزش افزوده',
          apply_to_shipping: !!f.tax_apply_shipping?.checked,
          included_in_price: !!f.tax_included?.checked,
        },
        zarinpal: { enabled: f.zp_enabled.checked, sandbox: f.zp_sandbox.checked, merchant_id: f.zp_merchant.value },
        zibal: { enabled: f.zb_enabled.checked, sandbox: f.zb_sandbox.checked, merchant: f.zb_merchant.value },
        card_to_card: { enabled: f.c2c_enabled.checked, card_number: f.c2c_number.value, card_holder: f.c2c_holder.value, bank_name: f.c2c_bank.value },
        cod: { enabled: f.cod_enabled.checked },
        notifications: { admin_email: f.notif_admin_email.value, notify_customer_email: f.notif_cust_email.checked, notify_customer_sms: f.notif_cust_sms.checked },
        webhooks: { enabled: f.wh_enabled.checked, url: f.wh_url.value, secret: f.wh_secret.value },
      });
      showMsg(j.message || 'تنظیمات پرداخت و مالیات ذخیره شد.');
    } catch (err) { showMsg(err.message, true); }
  });

  // ==================== CATEGORIES CRUD ====================
  document.getElementById('catForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.currentTarget);
    try {
      await apiPost({
        action: 'save_category',
        id: Number(fd.get('id') || 0),
        name: fd.get('name') || '',
        slug: fd.get('slug') || '',
        sort_order: Number(fd.get('sort_order') || 0),
      });
      location.reload();
    } catch (err) { showMsg(err.message, true); }
  });

  document.getElementById('resetCatBtn')?.addEventListener('click', () => {
    document.getElementById('catForm')?.reset();
    document.getElementById('catId').value = '0';
  });

  document.querySelectorAll('.edit-cat-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.getElementById('catId').value = btn.dataset.id || '0';
      document.getElementById('catTitle').value = btn.dataset.name || '';
      document.getElementById('catSlug').value = btn.dataset.slug || '';
      document.getElementById('catSort').value = btn.dataset.sort || '0';
    });
  });

  document.querySelectorAll('.del-cat-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      if (!(await askConfirm('این دسته‌بندی حذف شود؟', { confirmText: 'بله، حذف شود', danger: true }))) return;
      try {
        await apiPost({ action: 'delete_category', id: Number(btn.dataset.id) });
        location.reload();
      } catch (err) { showMsg(err.message, true); }
    });
  });

  // ==================== COUPONS (Filter + 2-Column Split Modal + Delete) ====================
  const cpModal = document.getElementById('couponModal');
  const cpTypeInp = document.getElementById('cpType');
  const cpAmtLbl = document.getElementById('cpAmountLbl');
  const setCouponKind = (kind) => {
    const k = kind === 'fixed' ? 'fixed' : 'percent';
    if (cpTypeInp) cpTypeInp.value = k;
    document.querySelectorAll('#cpKindSeg .fi-seg-pill').forEach((p) => {
      p.classList.toggle('active', p.dataset.kind === k);
    });
    if (cpAmtLbl) cpAmtLbl.textContent = k === 'fixed' ? 'مبلغ تخفیف (تومان) *' : 'مقدار تخفیف (درصد) *';
  };
  document.querySelectorAll('#cpKindSeg .fi-seg-pill').forEach((p) => {
    p.addEventListener('click', () => setCouponKind(p.dataset.kind || 'percent'));
  });

  const openCouponModal = (cp = null) => {
    const form = document.getElementById('couponForm');
    form?.reset();
    document.getElementById('cpId').value = cp ? String(cp.id || 0) : '0';
    document.getElementById('cpCode').value = cp ? (cp.code || '') : '';
    document.getElementById('cpValue').value = cp ? String(cp.amount || 10) : '15';
    document.getElementById('cpMinOrder').value = cp ? String(cp.min_order || 0) : '0';
    document.getElementById('cpMaxDiscount').value = (cp && cp.max_discount != null) ? String(cp.max_discount) : '';
    document.getElementById('cpMaxUses').value = (cp && cp.max_uses != null) ? String(cp.max_uses) : '';
    document.getElementById('cpExpires').value = cp ? (cp.expires_at || '') : '';
    const stSel = document.getElementById('cpActive');
    if (stSel) { stSel.value = cp ? (cp.status || 'active') : 'active'; stSel.dispatchEvent(new Event('change')); }
    setCouponKind(cp ? (cp.kind || 'percent') : 'percent');
    const titleEl = document.getElementById('couponModalTitle');
    if (titleEl) titleEl.textContent = cp ? 'ویرایش کد تخفیف' : 'افزودن کد تخفیف';
    const subBtn = document.getElementById('saveCouponSubmitBtn');
    if (subBtn) subBtn.textContent = cp ? 'ذخیره تغییرات' : 'ثبت و فعال‌سازی کد';
    cpModal?.classList.add('open');
    document.getElementById('cpCode')?.focus();
  };
  const closeCouponModal = () => cpModal?.classList.remove('open');

  document.getElementById('openAddCouponBtn')?.addEventListener('click', () => openCouponModal(null));
  document.getElementById('emptyAddCouponBtn')?.addEventListener('click', () => openCouponModal(null));
  document.getElementById('closeCouponModalBtn')?.addEventListener('click', closeCouponModal);
  document.getElementById('cancelCouponModalBtn')?.addEventListener('click', closeCouponModal);
  cpModal?.addEventListener('click', (e) => { if (e.target === cpModal) closeCouponModal(); });

  document.getElementById('genRandomCouponBtn')?.addEventListener('click', () => {
    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    let code = 'OFF';
    for (let i = 0; i < 5; i++) code += chars[Math.floor(Math.random() * chars.length)];
    const inp = document.getElementById('cpCode');
    if (inp) inp.value = code;
  });

  document.querySelectorAll('.edit-coupon-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      try { openCouponModal(JSON.parse(btn.dataset.coupon || '{}')); } catch (_) { openCouponModal(null); }
    });
  });

  document.querySelectorAll('.del-coupon-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const code = btn.dataset.code || '';
      if (!(await askConfirm(`کد تخفیف «${code}» حذف شود؟`, { confirmText: 'بله، حذف شود', danger: true }))) return;
      try {
        await apiPost({ action: 'delete_coupon', id: Number(btn.dataset.id) });
        location.reload();
      } catch (err) { showMsg(err.message, true); }
    });
  });

  const filterCoupons = () => {
    const q = (document.getElementById('couponSearch')?.value || '').trim().toLowerCase();
    const st = document.getElementById('couponStatusFilter')?.value || '';
    let vis = 0;
    document.querySelectorAll('#couponsTable tbody tr').forEach((tr) => {
      const ok = (!q || (tr.dataset.code || '').includes(q)) && (!st || tr.dataset.status === st);
      tr.style.display = ok ? '' : 'none';
      if (ok) vis++;
    });
    const lbl = document.getElementById('couponCountLbl');
    if (lbl) lbl.textContent = `نمایش ${vis.toLocaleString('fa-IR')} کد تخفیف`;
  };
  document.getElementById('couponSearch')?.addEventListener('input', filterCoupons);
  document.getElementById('couponStatusFilter')?.addEventListener('change', filterCoupons);

  document.getElementById('couponForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.currentTarget);
    try {
      await apiPost({
        action: 'save_coupon',
        id: Number(fd.get('id') || 0),
        code: fd.get('code') || '',
        kind: fd.get('kind') || 'percent',
        amount: Number(fd.get('amount') || 0),
        min_order: Number(fd.get('min_order') || 0),
        max_discount: fd.get('max_discount') !== '' ? Number(fd.get('max_discount')) : null,
        max_uses: fd.get('max_uses') !== '' ? Number(fd.get('max_uses')) : null,
        expires_at: fd.get('expires_at') || '',
        status: fd.get('status') || 'active',
      });
      closeCouponModal();
      location.reload();
    } catch (err) { showMsg(err.message, true); }
  });

  // ==================== SHIPPING ZONES & PROVINCE RATES ====================
  document.getElementById('shippingForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.currentTarget);
    const provText = (fd.get('provinces_text') || '').toString().trim();
    const provinces = provText ? provText.split(/[،,]+/).map((s) => s.trim()).filter(Boolean) : [];
    const ratesText = (fd.get('province_rates_text') || '').toString().trim();
    const province_rates = {};
    if (ratesText) {
      ratesText.split(/\r?\n/).forEach((line) => {
        const parts = line.split(/[:=]/);
        if (parts.length >= 2) {
          const k = parts[0].trim();
          const v = Number(parts[1].trim().replace(/[^0-9]/g, ''));
          if (k && !Number.isNaN(v)) province_rates[k] = v;
        }
      });
    }
    try {
      await apiPost({
        action: 'save_shipping',
        id: Number(fd.get('id') || 0),
        code: fd.get('code') || '',
        title: fd.get('title') || '',
        cost: Number(fd.get('cost') || 0),
        base_weight_grams: Number(fd.get('base_weight_grams') || 1000),
        per_kg_cost: Number(fd.get('per_kg_cost') || 0),
        max_weight_grams: Number(fd.get('max_weight_grams') || 0),
        free_over: fd.get('free_over') !== '' ? Number(fd.get('free_over')) : null,
        provinces,
        province_rates,
        enabled: fd.get('enabled') === '1',
      });
      location.reload();
    } catch (err) { showMsg(err.message, true); }
  });

  document.getElementById('resetShipBtn')?.addEventListener('click', () => {
    document.getElementById('shippingForm')?.reset();
    document.getElementById('spId').value = '0';
  });

  document.querySelectorAll('.edit-ship-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      const sp = JSON.parse(btn.dataset.json || '{}');
      document.getElementById('spId').value = sp.id || 0;
      document.getElementById('spCode').value = sp.code || '';
      document.getElementById('spTitle').value = sp.title || '';
      document.getElementById('spPrice').value = sp.cost ?? 0;
      document.getElementById('spBaseWeight').value = sp.base_weight_grams ?? 1000;
      document.getElementById('spPerKg').value = sp.per_kg_cost ?? 0;
      document.getElementById('spMaxWeight').value = sp.max_weight_grams ?? 0;
      document.getElementById('spFreeOver').value = sp.free_over ?? '';
      document.getElementById('spActive').value = sp.enabled ? '1' : '0';
      document.getElementById('spProvinces').value = Array.isArray(sp.provinces) ? sp.provinces.join('، ') : '';
      const rObj = sp.province_rates && typeof sp.province_rates === 'object' ? sp.province_rates : {};
      document.getElementById('spProvRates').value = Object.entries(rObj).map(([k, v]) => `${k}: ${v}`).join('\n');
    });
  });

  // 1-Tap Quick Actions
  document.querySelectorAll('.ord-quick-status').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const id = Number(btn.dataset.id);
      const nextStatus = btn.dataset.status || '';
      if (!id || !nextStatus) return;
      btn.disabled = true;
      try {
        const j = await apiPost({ action: 'update_order', order_id: id, order_status: nextStatus });
        showMsg(j.message || 'وضعیت سفارش به‌روزرسانی شد.');
        setTimeout(() => location.reload(), 350);
      } catch (err) {
        btn.disabled = false;
        showMsg(err.message, true);
      }
    });
  });

  document.querySelectorAll('.prod-quick-toggle').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const id = Number(btn.dataset.id);
      const op = btn.dataset.nextOp || '';
      if (!id || !op) return;
      btn.disabled = true;
      try {
        const j = await apiPost({ action: 'products_bulk', ids: [id], op });
        showMsg(j.message || (op === 'publish' ? 'محصول منتشر شد.' : 'محصول به پیش‌نویس منتقل شد.'));
        setTimeout(() => location.reload(), 350);
      } catch (err) {
        btn.disabled = false;
        showMsg(err.message, true);
      }
    });
  });

  document.querySelectorAll('.del-ship-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const title = btn.dataset.title || '';
      if (!(await askConfirm(`روش ارسال «${title}» حذف شود؟`, { confirmText: 'بله، حذف شود', danger: true }))) return;
      try {
        await apiPost({ action: 'delete_shipping', id: Number(btn.dataset.id) });
        location.reload();
      } catch (err) { showMsg(err.message, true); }
    });
  });
})();
