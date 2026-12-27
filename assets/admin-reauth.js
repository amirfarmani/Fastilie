/**
 * Fastilie Admin Re-Authentication Modal (RTL Persian).
 * Automatically intercepts any 403 JSON response with error === 'reauth_required',
 * prompts for current password or TOTP code, calls /api/system.php?action=reauth,
 * and seamlessly retries the original failed fetch request.
 */
(() => {
  'use strict';
  if (window.__fiReauthInstalled) return;
  window.__fiReauthInstalled = true;

  const nativeFetch = window.fetch.bind(window);
  let activePromise = null;

  function buildModal() {
    const existing = document.getElementById('fiReauthModal');
    if (existing) existing.remove();

    const backdrop = document.createElement('div');
    backdrop.id = 'fiReauthModal';
    backdrop.setAttribute('role', 'dialog');
    backdrop.setAttribute('aria-modal', 'true');
    backdrop.setAttribute('aria-labelledby', 'fiReauthTitle');
    backdrop.dir = 'rtl';
    backdrop.style.cssText = 'position:fixed;inset:0;z-index:99999;background:rgba(15,23,42,.58);display:flex;align-items:center;justify-content:center;padding:16px';

    const card = document.createElement('div');
    card.style.cssText = 'width:min(420px,100%);background:var(--fi-surface,#fff);color:var(--fi-text,#111827);border:1px solid var(--fi-border,#e5e7eb);border-radius:16px;padding:22px 24px;box-shadow:0 24px 60px rgba(0,0,0,.28);font-family:inherit';

    const title = document.createElement('h3');
    title.id = 'fiReauthTitle';
    title.style.cssText = 'margin:0 0 8px;font-size:17px;font-weight:800';
    title.textContent = 'تأیید هویت مجدد برای عملیات حساس';

    const desc = document.createElement('p');
    desc.style.cssText = 'margin:0 0 14px;font-size:13px;line-height:1.7;color:var(--fi-muted,#64748b)';
    desc.textContent = 'برای ادامه، رمز عبور فعلی یا کد تأیید دو مرحله‌ای (TOTP) خود را وارد کنید.';

    const form = document.createElement('form');
    form.style.cssText = 'display:grid;gap:10px';

    const passLbl = document.createElement('label');
    passLbl.style.cssText = 'display:grid;gap:4px;font-size:12.5px;font-weight:600';
    passLbl.textContent = 'رمز عبور فعلی';
    const passInp = document.createElement('input');
    passInp.type = 'password';
    passInp.autocomplete = 'current-password';
    passInp.placeholder = 'رمز عبور پنل مدیریت';
    passInp.style.cssText = 'width:100%;padding:9px 12px;border:1px solid var(--fi-border,#cbd5e1);border-radius:9px;font:inherit;background:var(--fi-bg,#fff);color:inherit';
    passLbl.appendChild(passInp);

    const totpLbl = document.createElement('label');
    totpLbl.style.cssText = 'display:grid;gap:4px;font-size:12.5px;font-weight:600';
    totpLbl.textContent = 'کد دو مرحله‌ای TOTP (در صورت فعال بودن)';
    const totpInp = document.createElement('input');
    totpInp.type = 'text';
    totpInp.inputMode = 'numeric';
    totpInp.maxLength = 6;
    totpInp.dir = 'ltr';
    totpInp.placeholder = '123456';
    totpInp.style.cssText = 'width:100%;padding:9px 12px;border:1px solid var(--fi-border,#cbd5e1);border-radius:9px;font:inherit;background:var(--fi-bg,#fff);color:inherit;text-align:center;letter-spacing:3px';
    totpLbl.appendChild(totpInp);

    const errBox = document.createElement('div');
    errBox.setAttribute('role', 'alert');
    errBox.style.cssText = 'font-size:12.5px;color:#b91c1c;min-height:18px';

    const actions = document.createElement('div');
    actions.style.cssText = 'display:flex;gap:8px;justify-content:flex-end;margin-top:6px';

    const cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.className = 'fi-btn fi-btn--secondary';
    cancelBtn.textContent = 'انصراف';

    const okBtn = document.createElement('button');
    okBtn.type = 'submit';
    okBtn.className = 'fi-btn fi-btn--primary';
    okBtn.textContent = 'تأیید و ادامه';

    actions.append(cancelBtn, okBtn);
    form.append(passLbl, totpLbl, errBox, actions);
    card.append(title, desc, form);
    backdrop.appendChild(card);
    document.body.appendChild(backdrop);

    return { backdrop, desc, form, passInp, totpInp, errBox, cancelBtn, okBtn };
  }

  function promptReauth(message) {
    if (activePromise) return activePromise;
    activePromise = new Promise((resolve) => {
      const ui = buildModal();
      if (message && ui.desc) {
        ui.desc.textContent = String(message);
      }
      const finish = (ok) => {
        ui.backdrop.remove();
        activePromise = null;
        resolve(ok);
      };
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
    const ok = await promptReauth(body.message || '');
    if (!ok) return res;
    const retryInit = Object.assign({}, init || {}, { _fiReauthRetried: true });
    return nativeFetch(input, retryInit);
  };
})();
