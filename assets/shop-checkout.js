/* Fastilie Shop Checkout & Order Tracking Module (modular companion to assets/shop.js) */
(() => {
  const initCheckoutModule = () => {
    const shop = window.FastilieShop;
    if (!shop || window.FastilieShopCheckout) return;
    const { API, loadCart, mutateCart, showToast, formatPrice: fmt } = shop;

    const postJson = async (payload) => {
      const r = await fetch(API, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'عملیات ناموفق بود');
      return j;
    };

    const bindCheckout = async () => {
      const form = document.querySelector('form[data-fi-shop="checkout"]');
      if (!form || form.dataset.fiCheckoutBound) return;
      form.dataset.fiCheckoutBound = '1';
      const statusBox = form.querySelector('[data-fi-shop="checkout-status"]') || document.querySelector('[data-fi-shop="checkout-status"]');
      const pmSelect = form.querySelector('select[name="payment_method"]');
      try {
        const r = await fetch(API + '?action=checkout_config', { credentials: 'same-origin', cache: 'no-store' });
        const cfg = await r.json();
        if (cfg.ok && pmSelect && Array.isArray(cfg.payment_methods)) {
          pmSelect.innerHTML = '';
          cfg.payment_methods.forEach((m) => {
            const opt = document.createElement('option');
            opt.value = m.code;
            opt.textContent = m.title;
            pmSelect.appendChild(opt);
          });
        }
        const provSelect = form.querySelector('select[name="shipping_province"], select[data-fi-shop="province"]') || document.querySelector('select[data-fi-shop="province"]');
        const cartState = typeof shop.getCartState === 'function' ? shop.getCartState() : null;
        if (cfg.ok && provSelect && Array.isArray(cfg.provinces)) {
          provSelect.innerHTML = '<option value="">انتخاب استان…</option>';
          cfg.provinces.forEach((pr) => {
            const opt = document.createElement('option');
            opt.value = pr;
            opt.textContent = pr;
            if (cartState && cartState.province === pr) opt.selected = true;
            provSelect.appendChild(opt);
          });
          provSelect.addEventListener('change', () => {
            mutateCart('cart_province', { province: provSelect.value });
          });
        }
      } catch (_) {}

      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
        if (submitBtn && submitBtn.disabled) return;
        const origBtnText = submitBtn ? submitBtn.textContent : '';
        if (submitBtn) {
          submitBtn.disabled = true;
          if (submitBtn.tagName === 'BUTTON') submitBtn.textContent = 'در حال ثبت سفارش…';
        }
        const fd = new FormData(form);
        const cartState = typeof shop.getCartState === 'function' ? shop.getCartState() : null;
        const payload = {
          action: 'checkout',
          customer_name: (fd.get('customer_name') || '').toString().trim(),
          customer_mobile: (fd.get('customer_mobile') || '').toString().trim(),
          customer_email: (fd.get('customer_email') || '').toString().trim(),
          shipping_province: (fd.get('shipping_province') || '').toString().trim(),
          shipping_address: (fd.get('shipping_address') || '').toString().trim(),
          postal_code: (fd.get('postal_code') || '').toString().trim(),
          shipping_code: (fd.get('shipping_code') || (cartState && cartState.shipping_code) || '').toString().trim(),
          note: (fd.get('note') || '').toString().trim(),
          payment_method: (fd.get('payment_method') || '').toString().trim(),
        };
        if (statusBox) statusBox.textContent = 'در حال ثبت سفارش…';
        try {
          const j = await postJson(payload);
          if (j.payment_url) {
            location.href = j.payment_url;
            return;
          }
          loadCart();
          if (statusBox) {
            statusBox.innerHTML = '';
            const p = document.createElement('p');
            p.textContent = `سفارش ${j.order.order_number} با موفقیت ثبت شد. مبلغ کل: ${fmt(j.order.total)}`;
            statusBox.appendChild(p);
            if (j.card_info && j.order.payment_method === 'card_to_card') {
              const info = document.createElement('p');
              info.textContent = `شماره کارت: ${j.card_info.card_number || '—'} (${j.card_info.card_holder || ''} - ${j.card_info.bank_name || ''})`;
              statusBox.appendChild(info);
              const rf = document.createElement('form');
              const inp = document.createElement('input');
              inp.type = 'file';
              inp.name = 'receipt';
              inp.accept = 'image/jpeg,image/png,image/webp';
              inp.required = true;
              const btn = document.createElement('button');
              btn.type = 'submit';
              btn.textContent = 'ارسال تصویر فیش واریزی';
              const msg = document.createElement('span');
              rf.appendChild(inp);
              rf.appendChild(btn);
              rf.appendChild(msg);
              rf.addEventListener('submit', async (ev) => {
                ev.preventDefault();
                const ufd = new FormData();
                ufd.append('action', 'upload_receipt');
                ufd.append('order_number', j.order.order_number);
                ufd.append('customer_mobile', payload.customer_mobile);
                if (inp.files && inp.files[0]) ufd.append('receipt', inp.files[0]);
                const ur = await fetch(API, { method: 'POST', credentials: 'same-origin', body: ufd });
                const uj = await ur.json();
                msg.textContent = uj.message || (uj.ok ? 'فیش ثبت شد.' : 'خطا در آپلود فیش');
              });
              statusBox.appendChild(rf);
            }
          }
        } catch (err) {
          if (statusBox) statusBox.textContent = err.message || 'خطا در ثبت سفارش';
          showToast(err.message || 'خطا در ثبت سفارش', true);
        } finally {
          if (submitBtn) {
            submitBtn.disabled = false;
            if (submitBtn.tagName === 'BUTTON' && origBtnText) submitBtn.textContent = origBtnText;
          }
        }
      });
    };

    const bindOrderTracking = () => {
      const form = document.querySelector('form[data-fi-shop="track-order"]');
      if (!form || form.dataset.fiTrackBound) return;
      form.dataset.fiTrackBound = '1';
      const out = form.querySelector('[data-fi-shop="track-result"]') || document.querySelector('[data-fi-shop="track-result"]');
      const statusMap = {
        pending_payment: 'در انتظار پرداخت',
        verify_pending: 'در انتظار تأیید نهایی درگاه',
        processing: 'در حال پردازش',
        shipped: 'ارسال شده',
        completed: 'تکمیل شده',
        cancelled: 'لغو شده',
        needs_refund: 'نیازمند بررسی و استرداد',
      };
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(form);
        const btn = form.querySelector('button[type="submit"]');
        if (btn) btn.disabled = true;
        try {
          const j = await postJson({
            action: 'track_order',
            order_number: (fd.get('order_number') || '').toString().trim(),
            customer_mobile: (fd.get('customer_mobile') || '').toString().trim(),
          });
          const o = j.order;
          if (out) {
            out.innerHTML = '';
            const box = document.createElement('div');
            box.style.cssText = 'padding:14px;border:1px solid #e5e7f0;border-radius:12px;background:#fafbfe;line-height:1.9';
            const lines = [
              `شماره سفارش: ${o.order_number}`,
              `تاریخ ثبت: ${o.created_at_jalali || o.created_at}`,
              `وضعیت سفارش: ${statusMap[o.order_status] || o.order_status}`,
              `مبلغ کل: ${fmt(o.total)}`,
            ];
            if (o.shipping_title) lines.push(`روش ارسال: ${o.shipping_title}`);
            if (o.tracking_code) lines.push(`کد رهگیری پستی: ${o.tracking_code}`);
            lines.forEach((ln) => { const d = document.createElement('div'); d.textContent = ln; box.appendChild(d); });
            out.appendChild(box);
          }
          showToast('وضعیت سفارش دریافت شد.');
        } catch (err) {
          if (out) out.textContent = err.message || 'سفارش پیدا نشد.';
          showToast(err.message || 'سفارش پیدا نشد.', true);
        } finally {
          if (btn) btn.disabled = false;
        }
      });
    };

    bindCheckout();
    bindOrderTracking();
    window.FastilieShopCheckout = { bindCheckout, bindOrderTracking };
  };

  if (window.FastilieShop) initCheckoutModule();
  else document.addEventListener('fastilie:shop-ready', initCheckoutModule, { once: true });
})();
