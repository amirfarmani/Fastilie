(() => {
  const csrf = window.FASTILIE_CSRF || '';
  const notice = document.getElementById('sysNotice');
  const showMsg = (txt, err = false) => {
    if (notice) {
      notice.textContent = txt;
      notice.className = 'sys-notice ' + (err ? 'err' : 'ok');
    }
    if (window.FastilieUX?.toast) window.FastilieUX.toast(txt, err ? 'error' : 'success');
  };
  const post = async (payload) => {
    if (window.FastilieAPI?.post) return window.FastilieAPI.post('/api/system.php', payload);
    const r = await fetch('/api/system.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(payload),
    });
    const j = await r.json();
    if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'خطا در انجام عملیات');
    return j;
  };

  // Edit Admin inline panel
  const editCard = document.getElementById('editAdminBox');
  const editForm = document.getElementById('editAdminForm');
  document.querySelectorAll('.edit-adm-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (!editCard || !editForm) return;
      const d = JSON.parse(btn.dataset.json || '{}');
      editForm.querySelector('[name="username"]').value = d.username || '';
      editForm.querySelector('[name="name"]').value = d.name || '';
      editForm.querySelector('[name="role"]').value = d.role || 'editor';
      editForm.querySelector('[name="status"]').value = d.status || 'active';
      editForm.querySelector('[name="password"]').value = '';
      document.getElementById('editAdmTitle').textContent = 'ویرایش مدیر: ' + (d.username || '');
      editCard.style.display = 'block';
      window.FastilieWidgets?.syncSelects?.(editForm);
      editCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
  });
  document.getElementById('cancelEditAdmBtn')?.addEventListener('click', () => {
    if (editCard) editCard.style.display = 'none';
  });
  editForm?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(editForm);
    const payload = {
      action: 'admin_update',
      username: (fd.get('username') || '').toString(),
      name: (fd.get('name') || '').toString(),
      role: (fd.get('role') || 'editor').toString(),
      status: (fd.get('status') || 'active').toString(),
    };
    const pw = (fd.get('password') || '').toString();
    if (pw !== '') payload.password = pw;
    try {
      const j = await post(payload);
      showMsg(j.message || 'اطلاعات مدیر به‌روزرسانی شد.');
      setTimeout(() => location.reload(), 650);
    } catch (err) { showMsg(err.message, true); }
  });

  // Custom Admin Login URL & Owner Username
  document.getElementById('securityGateForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.currentTarget);
    const slug = (fd.get('admin_login_slug') || '').toString().trim();
    const ownerUser = (fd.get('owner_username') || '').toString().trim();
    try {
      if (ownerUser !== '') await post({ action: 'owner_username_save', username: ownerUser });
      const j = await post({ action: 'security_gate_save', admin_login_slug: slug });
      showMsg(j.message || 'تنظیمات امنیتی ورود ذخیره شد.');
    } catch (err) { showMsg(err.message, true); }
  });

  // Site Profile & Independent Auto-Saving Module Switcher
  const profileSelect = document.getElementById('siteProfileSelect');
  const modStatusPill = document.getElementById('modAutoSaveStatus');
  const collectModules = () => {
    const modules = {};
    document.querySelectorAll('.profile-mod-cb').forEach((cb) => {
      const slug = cb.dataset.modSlug || '';
      if (slug) modules[slug] = !!cb.checked;
    });
    return modules;
  };
  const syncProfileCheckboxes = () => {
    const prof = (profileSelect?.value || 'corporate').toString();
    document.querySelectorAll('.profile-mod-cb').forEach((cb) => {
      const slug = cb.dataset.modSlug || '';
      const lockedCorp = cb.dataset.lockedCorp === '1';
      if (prof === 'corporate' && lockedCorp) {
        cb.checked = false;
        cb.disabled = true;
      } else if (prof === 'ecommerce' && slug === 'shop') {
        cb.checked = true;
        cb.disabled = true;
      } else {
        cb.disabled = false;
        if (prof === 'ecommerce' && slug === 'users') cb.checked = true;
      }
    });
  };
  profileSelect?.addEventListener('change', syncProfileCheckboxes);
  document.getElementById('profileForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const prof = (profileSelect?.value || 'corporate').toString();
    try {
      const j = await post({ action: 'profile_save', profile: prof, modules: collectModules() });
      showMsg(j.message || 'پروفایل سایت ذخیره شد.');
      setTimeout(() => location.reload(), 650);
    } catch (err) { showMsg(err.message, true); }
  });
  document.querySelectorAll('.profile-mod-cb').forEach((cb) => {
    cb.addEventListener('change', async () => {
      const prof = (profileSelect?.value || 'corporate').toString();
      if (modStatusPill) { modStatusPill.textContent = 'در حال ذخیره...'; modStatusPill.className = 'sys-pill'; }
      cb.disabled = true;
      try {
        const j = await post({ action: 'profile_save', profile: prof, modules: collectModules() });
        if (modStatusPill) { modStatusPill.textContent = 'ذخیره شد ✓'; modStatusPill.className = 'sys-pill ok'; }
        showMsg(j.message || 'وضعیت ماژول ذخیره شد.');
        setTimeout(() => location.reload(), 550);
      } catch (err) {
        cb.checked = !cb.checked;
        cb.disabled = false;
        if (modStatusPill) { modStatusPill.textContent = 'خطا در ذخیره'; modStatusPill.className = 'sys-pill'; }
        showMsg(err.message, true);
      }
    });
  });

  // Owner-only Module ZIP Installer & Safe Remover
  const modInstallForm = document.getElementById('moduleInstallForm');
  const modInstallBtn = document.getElementById('moduleInstallBtn');
  const modInstallRes = document.getElementById('moduleInstallResult');
  const renderInstallResult = (ok, message, violations = []) => {
    if (!modInstallRes) return;
    modInstallRes.style.display = 'block';
    modInstallRes.textContent = '';
    const box = document.createElement('div');
    box.style.cssText = ok
      ? 'padding:10px 14px;border:1px solid var(--fi-ok-bd);background:var(--fi-ok-bg);color:var(--fi-ok-fg);border-radius:10px;font-size:12.5px;line-height:1.8'
      : 'padding:10px 14px;border:1px solid var(--fi-danger-bd);background:var(--fi-danger-bg);color:var(--fi-danger-fg);border-radius:10px;font-size:12.5px;line-height:1.8';
    const strong = document.createElement('strong');
    strong.textContent = message;
    box.appendChild(strong);
    if (Array.isArray(violations) && violations.length > 0) {
      const ul = document.createElement('ul');
      ul.style.cssText = 'margin:6px 0 0;padding-right:18px';
      violations.forEach((v) => {
        const li = document.createElement('li');
        li.textContent = String(v);
        ul.appendChild(li);
      });
      box.appendChild(ul);
    }
    modInstallRes.appendChild(box);
  };

  modInstallForm?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fileInp = document.getElementById('moduleZipInput');
    const file = fileInp?.files?.[0];
    if (!file) { showMsg('لطفاً ابتدا یک فایل ZIP انتخاب کنید.', true); return; }
    const fd = new FormData();
    fd.append('action', 'module_install');
    fd.append('module_zip', file);
    if (document.getElementById('moduleOverwriteCb')?.checked) fd.append('overwrite', '1');
    const prevTxt = modInstallBtn ? modInstallBtn.textContent : '';
    if (modInstallBtn) { modInstallBtn.disabled = true; modInstallBtn.textContent = 'در حال اسکن امنیتی و نصب...'; }
    try {
      const j = window.FastilieAPI?.upload
        ? await window.FastilieAPI.upload('/api/system.php', fd)
        : await (async () => {
            const r = await fetch('/api/system.php', { method: 'POST', headers: { 'X-CSRF-Token': csrf }, body: fd });
            const d = await r.json().catch(() => ({}));
            if (!r.ok || !d.ok) { const er = new Error(d.message || d.error || 'نصب ماژول ناموفق بود.'); er.violations = d.violations || []; throw er; }
            return d;
          })();
      renderInstallResult(true, j.message || 'ماژول با موفقیت نصب شد.');
      showMsg(j.message || 'ماژول با موفقیت نصب شد.');
      setTimeout(() => location.reload(), 900);
    } catch (err) {
      renderInstallResult(false, err.message || 'نصب ماژول ناموفق بود.', err.violations || []);
      showMsg(err.message || 'نصب ماژول ناموفق بود.', true);
    } finally {
      if (modInstallBtn) { modInstallBtn.disabled = false; modInstallBtn.textContent = prevTxt; }
    }
  });

  document.querySelectorAll('.mod-delete-btn').forEach((btn) => {
    btn.addEventListener('click', async (e) => {
      e.preventDefault();
      e.stopPropagation();
      const slug = btn.dataset.modSlug || '';
      const name = btn.dataset.modName || slug;
      if (!slug) return;
      const askMsg = `آیا از حذف کامل پوشه کد ماژول «${name}» (${slug}) مطمئن هستید؟\nداده‌های ذخیره‌شده در storage/modules/${slug} برای ایمنی حذف نمی‌شوند.`;
      let confirmed = false;
      if (window.FastilieUX?.confirm) {
        confirmed = await window.FastilieUX.confirm({
          title: 'حذف ماژول اختیاری',
          message: askMsg,
          confirmText: 'بله، حذف ماژول',
          danger: true,
        });
      } else {
        confirmed = window.confirm(askMsg);
      }
      if (!confirmed) return;
      btn.disabled = true;
      try {
        const j = await post({ action: 'module_delete', slug });
        showMsg(j.message || 'ماژول حذف شد.');
        setTimeout(() => location.reload(), 700);
      } catch (err) {
        btn.disabled = false;
        showMsg(err.message, true);
      }
    });
  });

  // One-click copy for 2FA Secret & otpauth URI
  document.querySelectorAll('[data-copy-target]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const inp = document.getElementById(btn.dataset.copyTarget || '');
      const val = inp?.value || '';
      if (!val) return;
      try {
        await navigator.clipboard.writeText(val);
        const orig = btn.textContent;
        btn.textContent = 'کپی شد ✓';
        setTimeout(() => { btn.textContent = orig; }, 1400);
        if (window.FastilieUX?.toast) window.FastilieUX.toast('در حافظه کپی شد.');
      } catch (_) {
        inp.select();
      }
    });
  });

  // Deep-link URL sync for system tabs (?tab=db|rbac|security|ops)
  const sysTabBar = document.querySelector('[data-fi-tabs="system"]');
  if (sysTabBar) {
    const tabMap = { db: 'db', database: 'db', backup: 'db', rbac: 'rbac', admins: 'rbac', users: 'rbac', security: 'security', '2fa': 'security', totp: 'security', ops: 'ops', maintenance: 'ops', audit: 'ops', logs: 'ops' };
    const activateTab = (key) => {
      const target = tabMap[(key || '').toLowerCase()] || '';
      if (!target) return;
      sysTabBar.querySelectorAll('[data-fi-tab-target]').forEach((b) => {
        const active = b.dataset.fiTabTarget === target;
        b.classList.toggle('active', active);
        b.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      document.querySelectorAll('[data-fi-tab-group="system"][data-fi-tab-panel]').forEach((el) => {
        el.classList.toggle('fi-tab-hidden', el.dataset.fiTabPanel !== target);
      });
    };
    const qTab = new URLSearchParams(window.location.search).get('tab');
    if (qTab) activateTab(qTab);
    sysTabBar.querySelectorAll('[data-fi-tab-target]').forEach((b) => {
      b.addEventListener('click', () => {
        const t = b.dataset.fiTabTarget || 'db';
        activateTab(t);
        try {
          const u = new URL(window.location.href);
          u.searchParams.set('tab', t);
          history.replaceState(null, '', u.toString());
        } catch (_) {}
      });
    });
  }
})();
