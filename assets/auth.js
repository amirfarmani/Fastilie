/* Fastilie Auth & Profile Connector for custom HTML pages */
(() => {
  const endpoint = '/modules/users/api.php';
  let state = { authenticated: false, user: null, csrf: '', recovery: { enabled: false, support_note: '' } };

  const getPathValue = (obj, path) => {
    if (!obj || !path) return '';
    return path.split('.').reduce((acc, key) => (acc && Object.prototype.hasOwnProperty.call(acc, key) ? acc[key] : ''), obj);
  };

  const setNotice = (scope, msg, isErr = false) => {
    const box = scope?.querySelector?.('[data-fi-message]') || document.querySelector('[data-fi-message]');
    if (!box) return;
    box.textContent = msg;
    box.dataset.fiState = isErr ? 'error' : 'success';
  };

  const render = () => {
    document.querySelectorAll('[data-fi-show]').forEach((el) => {
      const rule = el.getAttribute('data-fi-show');
      let show = true;
      if (rule === 'logged-in') show = state.authenticated;
      else if (rule === 'guest') show = !state.authenticated;
      else if (rule === 'recovery-enabled') show = !!state.recovery?.enabled;
      else if (rule === 'recovery-disabled') show = !state.recovery?.enabled;
      el.hidden = !show;
      el.style.display = show ? '' : 'none';
    });

    document.querySelectorAll('[data-fi-recovery-note]').forEach((el) => {
      if (state.recovery?.support_note) el.textContent = state.recovery.support_note;
    });

    if (state.user) {
      document.querySelectorAll('[data-fi-user]').forEach((el) => {
        const key = el.getAttribute('data-fi-user');
        const val = getPathValue(state.user, key);
        if (el.tagName === 'IMG') {
          if (typeof val === 'string' && val) el.setAttribute('src', val);
        } else if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' || el.tagName === 'SELECT') {
          if (el.type !== 'file' && el.type !== 'password') el.value = val == null ? '' : String(val);
        } else {
          el.textContent = val == null ? '' : String(val);
        }
      });
    }

    // Auto-fill reset token from query string (?token=...)
    const params = new URLSearchParams(location.search);
    const urlToken = params.get('token');
    if (urlToken) {
      document.querySelectorAll('[data-fi-form="reset"]').forEach((form) => {
        let input = form.querySelector('input[name="token"]');
        if (!input) {
          input = document.createElement('input');
          input.type = 'hidden';
          input.name = 'token';
          form.appendChild(input);
        }
        input.value = urlToken;
      });
    }
  };

  const formToPayload = (form) => {
    const payload = { meta: {} };
    let hasMeta = false;
    new FormData(form).forEach((v, k) => {
      if (typeof v !== 'string') return;
      const m = k.match(/^meta\[([^\]]+)\]$/);
      if (m) {
        payload.meta[m[1]] = v;
        hasMeta = true;
      } else {
        payload[k] = v;
      }
    });
    if (!hasMeta) delete payload.meta;
    return payload;
  };

  const postJson = async (body) => {
    const r = await fetch(endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': state.csrf },
      body: JSON.stringify(body),
    });
    const j = await r.json();
    if (j.csrf) state.csrf = j.csrf;
    if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'عملیات ناموفق بود');
    return j;
  };

  const bindEvents = () => {
    const authFormMap = {
      register: 'register',
      login: 'login',
      profile: 'update_profile',
      password: 'change_password',
      forgot: 'forgot_password',
      reset: 'reset_password',
    };
    document.querySelectorAll('form[data-fi-form]').forEach((form) => {
      const kind = (form.getAttribute('data-fi-form') || '').trim().toLowerCase();
      const action = authFormMap[kind];
      if (!action || form.dataset.fiBound) return;
      form.dataset.fiBound = '1';
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const payload = formToPayload(form);
        payload.action = action;
        try {
          const res = await postJson(payload);
          if (res.user) {
            state.authenticated = true;
            state.user = res.user;
            render();
          }
          setNotice(form, res.message || 'انجام شد.', false);
          if (action === 'change_password') form.reset();
          const redirect = form.getAttribute('data-fi-redirect');
          if (redirect && redirect.startsWith('/')) {
            location.href = redirect;
          }
        } catch (err) {
          setNotice(form, err.message || 'خطا در ارتباط با سرور', true);
        }
      });
    });

    document.querySelectorAll('[data-fi-avatar-input]').forEach((input) => {
      if (input.dataset.fiBound) return;
      input.dataset.fiBound = '1';
      input.addEventListener('change', async () => {
        const file = input.files?.[0];
        if (!file) return;
        const fd = new FormData();
        fd.append('action', 'upload_avatar');
        fd.append('avatar', file);
        try {
          const r = await fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-Token': state.csrf },
            body: fd,
          });
          const j = await r.json();
          if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'آپلود ناموفق بود');
          if (j.user) state.user = j.user;
          render();
          setNotice(input.closest('form') || document, j.message || 'آواتار ذخیره شد.', false);
        } catch (err) {
          setNotice(input.closest('form') || document, err.message || 'خطا در آپلود تصویر', true);
        } finally {
          input.value = '';
        }
      });
    });

    document.querySelectorAll('[data-fi-action="logout"]').forEach((btn) => {
      if (btn.dataset.fiBound) return;
      btn.dataset.fiBound = '1';
      btn.addEventListener('click', async (e) => {
        e.preventDefault();
        try {
          await postJson({ action: 'logout' });
          state.authenticated = false;
          state.user = null;
          render();
          const redirect = btn.getAttribute('data-fi-redirect') || '/';
          if (redirect.startsWith('/')) location.href = redirect;
        } catch (err) {
          setNotice(document, err.message || 'خطا در خروج', true);
        }
      });
    });
  };


  async function renderUserOrders() {
    const box = document.querySelector('[data-fi-user-orders]');
    if (!box || !state.authenticated) return;
    try {
      const r = await fetch('/modules/shop/api.php?action=my_orders', { credentials: 'same-origin', cache: 'no-store' });
      const j = await r.json();
      if (!r.ok || !j.ok) return;
      box.innerHTML = '';
      if (!j.orders || !j.orders.length) {
        const p = document.createElement('p');
        p.textContent = 'هنوز سفارشی ثبت نکرده‌اید.';
        box.appendChild(p);
        return;
      }
      j.orders.forEach((o) => {
        const card = document.createElement('div');
        card.className = 'fi-order-card';
        const title = document.createElement('strong');
        title.textContent = `${o.order_number} — ${Number(o.total || 0).toLocaleString('fa-IR')} تومان (${o.order_status})`;
        card.appendChild(title);
        const inv = document.createElement('a');
        inv.href = '/modules/shop/invoice.php?id=' + encodeURIComponent(String(o.id));
        inv.target = '_blank';
        inv.rel = 'noopener';
        inv.textContent = ' مشاهده فاکتور ';
        card.appendChild(inv);
        (o.items || []).forEach((it) => {
          if (it.download_url) {
            const dl = document.createElement('a');
            dl.href = it.download_url;
            dl.textContent = ` دانلود ${it.title} `;
            card.appendChild(dl);
          }
        });
        box.appendChild(card);
      });
    } catch (_) {}
  }

  async function init() {
    const currentScript = document.querySelector('script[src*="/assets/auth.js"]');
    const requireAuthRedirect = currentScript?.getAttribute('data-fi-require-auth') || document.body?.getAttribute('data-fi-require-auth') || '';
    try {
      const r = await fetch(endpoint, { credentials: 'same-origin', cache: 'no-store' });
      const data = await r.json();
      if (data.ok) {
        state = {
          authenticated: !!data.authenticated,
          user: data.user || null,
          csrf: data.csrf || '',
          recovery: data.recovery || { enabled: false, support_note: '' },
        };
      }
    } catch (e) {
      console.error('[Fastilie Auth]', e);
    }

    if (requireAuthRedirect && !state.authenticated) {
      location.href = requireAuthRedirect;
      return;
    }

    render();
    renderUserOrders();
    bindEvents();
    window.FastilieAuth = { getState: () => state, refresh: init };
    document.dispatchEvent(new CustomEvent('fastilie:auth-ready', { detail: state }));
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
  else init();

  // Passwordless Mobile OTP Login (<form data-fi-auth="otp-login">)
  document.querySelectorAll('form[data-fi-auth="otp-login"]').forEach((form) => {
    const stepCode = form.querySelector('[data-fi-otp-step="code"]');
    const msgEl = form.querySelector('[data-fi-auth-message]') || document.querySelector('[data-fi-auth-message]');
    let phase = 'request';
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(form);
      const mobile = (fd.get('mobile') || '').toString().trim();
      const code = (fd.get('code') || '').toString().trim();
      const name = (fd.get('name') || '').toString().trim();
      const btn = form.querySelector('button[type="submit"]');
      if (btn) btn.disabled = true;
      try {
        if (phase === 'request' || !code) {
          const r = await fetch('/modules/users/api.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'otp_login_request', mobile }) });
          const j = await r.json();
          if (!r.ok || !j.ok) throw new Error(j.message || 'ارسال کد ناموفق بود');
          phase = 'verify';
          if (stepCode) stepCode.style.display = '';
          if (msgEl) msgEl.textContent = j.message || 'کد تأیید ارسال شد.';
        } else {
          const r = await fetch('/modules/users/api.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'otp_login_verify', mobile, code, name }) });
          const j = await r.json();
          if (!r.ok || !j.ok) throw new Error(j.message || 'کد نادرست است');
          if (msgEl) msgEl.textContent = j.message || 'ورود انجام شد.';
          if (typeof loadMe === 'function') await loadMe();
        }
      } catch (err) {
        if (msgEl) msgEl.textContent = err.message;
      } finally {
        if (btn) btn.disabled = false;
      }
    });
  });

})();
