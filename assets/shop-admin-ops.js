/*
 * Fastilie Shop Admin — Orders, Categories, Coupons, Shipping & Settings Controller
 * ماژول عملیات فروشگاه در پنل مدیریت: سفارش‌ها، دسته‌بندی‌ها، کد تخفیف، حمل‌ونقل و تنظیمات درگاه/مالیات
 */
(() => {
  const ctx = window.FastilieShopAdmin;
  if (!ctx) return;
  const { showMsg, askConfirm, apiPost } = ctx;

  // ==================== ORDERS (Status, Payment Approval, Tracking & Bulk) ====================
  // مدیریت وضعیت سفارش، تأیید پرداخت کارت‌به‌کارت، کد رهگیری پستی و عملیات گروهی سفارش‌ها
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

  // ==================== PAYMENT, TAX, NOTIFICATIONS & WEBHOOKS ====================
  // ذخیره تنظیمات درگاه‌های پرداخت، مالیات، اعلان‌ها و وب‌هوک سفارش‌ها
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
  // ایجاد، ویرایش و حذف دسته‌بندی‌های فروشگاه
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

  // ==================== COUPONS ====================
  // ایجاد و ذخیره کدهای تخفیف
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
      location.reload();
    } catch (err) { showMsg(err.message, true); }
  });

  // ==================== SHIPPING ZONES & PROVINCE RATES ====================
  // مدیریت روش‌های ارسال، تعرفه وزنی و نرخ اختصاصی استان‌ها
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

  // 1-Tap Quick Actions (Mobile & Desktop) for Orders & Products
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
})();
