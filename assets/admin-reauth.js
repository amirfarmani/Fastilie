/**
 * Fastilie Admin Re-Authentication Modal (RTL Persian — Editorial v2).
 * Automatically intercepts any 403 JSON response with error === 'reauth_required',
 * renders the floating-avatar verification modal wired to window.FASTILIE_ADMIN_USER,
 * calls /api/system.php?action=reauth, and seamlessly retries the original request.
 */
(() => {
  'use strict';
  if (window.__fiReauthInstalled) return;
  window.__fiReauthInstalled = true;

  const nativeFetch = window.fetch.bind(window);
  let activePromise = null;

  function resolveAdminProfile() {
    const u = (window.FASTILIE_ADMIN_USER && typeof window.FASTILIE_ADMIN_USER === 'object')
      ? window.FASTILIE_ADMIN_USER
      : {};
    const name = String(u.name || u.username || 'مالک سایت').trim() || 'مالک سایت';
    const avatar = String(u.avatar || '').trim();
    const initial = String(u.initial || name.charAt(0) || 'م').trim() || 'م';
    return { name, avatar, initial };
  }

  function inferTitleFromRequest(urlStr, init, explicitTitle) {
    if (explicitTitle && String(explicitTitle).trim()) return String(explicitTitle).trim();
    const rawUrl = String(urlStr || '');
    const rawBody = (init && typeof init.body === 'string') ? init.body : '';
    if (rawUrl.includes('updater') || rawBody.includes('manual_update') || rawBody.includes('apply_update')) {
      return 'تأیید هویت برای نصب دستی';
    }
    if (rawBody.includes('github_update') || rawBody.includes('install_github')) {
      return 'تأیید هویت برای به‌روزرسانی هسته';
    }
    if (rawBody.includes('module') || rawUrl.includes('module')) {
      return 'تأیید هویت برای مدیریت ماژول‌ها';
    }
    if (rawBody.includes('backup') || rawBody.includes('database') || rawBody.includes('save_db')) {
      return 'تأیید هویت برای تنظیمات سیستم';
    }
    return 'تأیید هویت مالک';
  }

  function buildModal(titleText, descText) {
    const existing = document.getElementById('fiReauthModal');
    if (existing) existing.remove();

    const user = resolveAdminProfile();

    const backdrop = document.createElement('div');
    backdrop.id = 'fiReauthModal';
    backdrop.className = 'fi-reauth-backdrop';
    backdrop.setAttribute('role', 'dialog');
    backdrop.setAttribute('aria-modal', 'true');
    backdrop.setAttribute('aria-labelledby', 'fiReauthTitle');
    backdrop.dir = 'rtl';

    const card = document.createElement('div');
    card.className = 'fi-reauth-card';

    const avatarWrap = document.createElement('div');
    avatarWrap.className = 'fi-reauth-avatar';
    avatarWrap.setAttribute('aria-hidden', 'true');
    if (user.avatar) {
      avatarWrap.classList.add('has-img');
      const img = document.createElement('img');
      img.src = user.avatar;
      img.alt = user.name;
      img.className = 'fi-reauth-avatar-img';
      img.onerror = () => {
        img.remove();
        const fb = document.createElement('span');
        fb.className = 'fi-reauth-avatar-init';
        fb.textContent = user.initial;
        avatarWrap.prepend(fb);
      };
      avatarWrap.appendChild(img);
    } else {
      const fb = document.createElement('span');
      fb.className = 'fi-reauth-avatar-init';
      fb.textContent = user.initial;
      avatarWrap.appendChild(fb);
    }
    const dot = document.createElement('span');
    dot.className = 'fi-reauth-avatar-dot';
    avatarWrap.appendChild(dot);

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'fi-reauth-close';
    closeBtn.setAttribute('aria-label', 'بستن');
    closeBtn.textContent = '×';

    const head = document.createElement('div');
    head.className = 'fi-reauth-head';

    const userNameEl = document.createElement('div');
    userNameEl.className = 'fi-reauth-user';
    userNameEl.textContent = user.name;

    const title = document.createElement('h3');
    title.id = 'fiReauthTitle';
    title.className = 'fi-reauth-title';
    title.textContent = titleText || 'تأیید هویت مالک';

    const desc = document.createElement('p');
    desc.className = 'fi-reauth-desc';
    desc.textContent = descText || 'برای اجرای این عملیات حساس، رمز عبور حساب خود را وارد کنید.';

    head.append(userNameEl, title, desc);

    const form = document.createElement('form');
    form.className = 'fi-reauth-form';

    const body = document.createElement('div');
    body.className = 'fi-reauth-body';

    const passLbl = document.createElement('label');
    passLbl.className = 'fi-reauth-field';
    const passTxt = document.createElement('span');
    passTxt.textContent = 'رمز عبور فعلی';
    const passInp = document.createElement('input');
    passInp.type = 'password';
    passInp.className = 'fi-reauth-input';
    passInp.autocomplete = 'current-password';
    passInp.placeholder = '••••••••';
    passLbl.append(passTxt, passInp);

    const totpLbl = document.createElement('label');
    totpLbl.className = 'fi-reauth-field';
    const totpTxt = document.createElement('span');
    totpTxt.textContent = 'کد تأیید دو مرحله‌ای (در صورت فعال بودن)';
    const totpInp = document.createElement('input');
    totpInp.type = 'text';
    totpInp.className = 'fi-reauth-input fi-reauth-input--otp';
    totpInp.inputMode = 'numeric';
    totpInp.maxLength = 6;
    totpInp.dir = 'ltr';
    totpInp.placeholder = '123456';
    totpLbl.append(totpTxt, totpInp);

    const errBox = document.createElement('div');
    errBox.className = 'fi-reauth-err';
    errBox.setAttribute('role', 'alert');

    body.append(passLbl, totpLbl, errBox);

    const actions = document.createElement('div');
    actions.className = 'fi-reauth-foot';

    const okBtn = document.createElement('button');
    okBtn.type = 'submit';
    okBtn.className = 'fi-reauth-btn-primary';
    okBtn.textContent = 'تأیید و ادامه';

    const cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.className = 'fi-reauth-btn-sec';
    cancelBtn.textContent = 'انصراف';

    actions.append(cancelBtn, okBtn);
    form.append(body, actions);
    card.append(avatarWrap, closeBtn, head, form);
    backdrop.appendChild(card);
    document.body.appendChild(backdrop);

    return { backdrop, desc, form, passInp, totpInp, errBox, closeBtn, cancelBtn, okBtn };
  }

  function promptReauth(message, opts = {}) {
    if (activePromise) return activePromise;
    activePromise = new Promise((resolve) => {
      const titleText = opts && opts.title ? String(opts.title) : 'تأیید هویت مالک';
      const descText = (message && String(message).trim())
        ? String(message).trim()
        : 'برای اجرای این عملیات حساس، رمز عبور حساب خود را وارد کنید.';
      const ui = buildModal(titleText, descText);

      const onKeyDown = (e) => {
        if (e.key === 'Escape') finish(false);
      };
      const finish = (ok) => {
        document.removeEventListener('keydown', onKeyDown);
        ui.backdrop.remove();
        activePromise = null;
        resolve(ok);
      };
      document.addEventListener('keydown', onKeyDown);
      ui.closeBtn.addEventListener('click', () => finish(false));
      ui.cancelBtn.addEventListener('click', () => finish(false));
      ui.backdrop.addEventListener('click', (e) => {
        if (e.target === ui.backdrop) finish(false);
      });
      ui.form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const password = ui.passInp.value || '';
        const totpCode = (ui.totpInp.value || '').trim();
        if (!password && !totpCode) {
          ui.errBox.textContent = 'لطفاً رمز عبور یا کد تأیید دو مرحله‌ای را وارد کنید.';
          return;
        }
        ui.okBtn.disabled = true;
        ui.okBtn.textContent = 'در حال بررسی…';
        ui.errBox.textContent = '';
        try {
          const r = await nativeFetch('/api/system.php', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-Token': window.FASTILIE_CSRF || '',
            },
            body: JSON.stringify({ action: 'reauth', password, totp_code: totpCode }),
          });
          const j = await r.json().catch(() => ({}));
          if (!r.ok || !j.ok) {
            ui.errBox.textContent = j.message || 'رمز عبور یا کد تأیید نادرست است.';
            ui.okBtn.disabled = false;
            ui.okBtn.textContent = 'تأیید و ادامه';
            return;
          }
          finish(true);
        } catch (_) {
          ui.errBox.textContent = 'خطا در ارتباط با سرور. دوباره تلاش کنید.';
          ui.okBtn.disabled = false;
          ui.okBtn.textContent = 'تأیید و ادامه';
        }
      });
      setTimeout(() => ui.passInp.focus(), 20);
    });
    return activePromise;
  }

  window.FastilieReauth = { prompt: promptReauth };

  window.fetch = async function (input, init) {
    const res = await nativeFetch(input, init);
    if (res.status !== 403 || (init && init._fiReauthRetried)) {
      return res;
    }
    const urlStr = typeof input === 'string' ? input : (input && input.url ? input.url : '');
    if (urlStr && urlStr.includes('/api/system.php') && init && typeof init.body === 'string' && init.body.includes('"reauth"')) {
      return res;
    }
    let body = null;
    try {
      const ct = (res.headers.get('content-type') || '').toLowerCase();
      if (ct.includes('application/json')) {
        body = await res.clone().json();
      }
    } catch (_) {}
    if (!body || body.error !== 'reauth_required') {
      return res;
    }
    const modalTitle = inferTitleFromRequest(urlStr, init, body.title || '');
    const ok = await promptReauth(body.message || '', { title: modalTitle });
    if (!ok) return res;
    const retryInit = Object.assign({}, init || {}, { _fiReauthRetried: true });
    return nativeFetch(input, retryInit);
  };
})();
