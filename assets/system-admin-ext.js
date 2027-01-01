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
      const curPerms = Array.isArray(d.perms) ? d.perms : [];
      editForm.querySelectorAll('.edit-rbac-perm-cb').forEach((cb) => {
        cb.checked = curPerms.includes('*') || curPerms.includes(cb.value);
      });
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
      perms: Array.from(editForm.querySelectorAll('.edit-rbac-perm-cb:checked')).map((el) => el.value),
    };
    const pw = (fd.get('password') || '').toString();
    if (pw !== '') payload.password = pw;
    try {
      const j = await post(payload);
      showMsg(j.message || 'اطلاعات مدیر به‌روزرسانی شد.');
      setTimeout(() => location.reload(), 650);
    } catch (err) { showMsg(err.message, true); }
  });

  // Owner Profile, 3D Avatar Picker, Custom Upload & Login URL
  const avInput = document.getElementById('secAvatarInput');
  const avPreview = document.getElementById('secAvatarPreview');
  const avBadge = document.getElementById('secAvatarBadge');
  const avPicker = document.getElementById('secAvatarPicker');
  const avUploadBtn = document.getElementById('secAvatarUploadBtn');
  const avFileInp = document.getElementById('secAvatarFileInp');
  const slugInp = document.getElementById('secLoginSlugInp');
  const urlPrev = document.getElementById('secLoginUrlPreview');

  const syncLiveUserChrome = (name, avatarUrl) => {
    if (window.FASTILIE_ADMIN_USER) {
      if (name) window.FASTILIE_ADMIN_USER.name = name;
      if (typeof avatarUrl === 'string') window.FASTILIE_ADMIN_USER.avatar = avatarUrl;
    }
    const topName = document.querySelector('.fi-topbar-user-name');
    if (topName && name) topName.textContent = name;
    const topAv = document.querySelector('.fi-profile-avatar');
    if (topAv && avatarUrl) {
      const m = avatarUrl.match(/^\/assets\/avatars\/(cat|panda|whale|penguin|octopus|fox|owl|bunny)\.webp$/);
      if (m) {
        topAv.innerHTML = '<span class="fi-profile-avatar-sprite fl-avatar-anim fl-avatar-anim--' + m[1] + '" aria-hidden="true"></span>';
      } else {
        topAv.innerHTML = '<img src="' + avatarUrl.replace(/"/g, '&quot;') + '" alt="" class="fi-profile-avatar-img">';
      }
    }
  };

  const setSelectedAvatar = (url, label, id = '') => {
    if (avInput) avInput.value = url;
    if (avBadge && label) avBadge.textContent = label;
    if (avPreview) {
      avPreview.dataset.avatarId = id || '';
      avPreview.innerHTML = '<img src="' + url.replace(/"/g, '&quot;') + '" alt="آواتار مالک" class="sec-v2-preview-img" id="secAvatarPreviewImg">';
    }
    avPicker?.querySelectorAll('.sec-v2-av-item[data-avatar-url]').forEach((b) => {
      const sel = b.dataset.avatarUrl === url;
      b.classList.toggle('is-selected', sel);
      b.setAttribute('aria-pressed', sel ? 'true' : 'false');
    });
  };

  avPicker?.querySelectorAll('.sec-v2-av-item[data-avatar-url]').forEach((btn) => {
    btn.addEventListener('click', () => {
      setSelectedAvatar(btn.dataset.avatarUrl || '', btn.dataset.avatarLabel || '', btn.dataset.avatarId || '');
    });
  });

  avUploadBtn?.addEventListener('click', () => avFileInp?.click());
  avFileInp?.addEventListener('change', async () => {
    const file = avFileInp.files && avFileInp.files[0];
    if (!file) return;
    if (file.size > 2 * 1024 * 1024) {
      showMsg('حداکثر حجم مجاز برای آواتار ۲ مگابایت است.', true);
      avFileInp.value = '';
      return;
    }
    const fd = new FormData();
    fd.append('action', 'owner_avatar_upload');
    fd.append('csrf', csrf);
    fd.append('avatar_file', file);
    try {
      const r = await fetch('/api/system.php', { method: 'POST', headers: { 'X-CSRF-Token': csrf }, body: fd });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.message || 'بارگذاری آواتار ناموفق بود');
      setSelectedAvatar(j.avatar, 'سفارشی', '');
      syncLiveUserChrome('', j.avatar);
      showMsg(j.message || 'آواتار سفارشی ذخیره شد.');
    } catch (err) {
      showMsg(err.message || 'خطا در بارگذاری آواتار', true);
    } finally {
      avFileInp.value = '';
    }
  });

  slugInp?.addEventListener('input', () => {
    if (!urlPrev) return;
    const host = urlPrev.dataset.host || window.location.host || 'site.ir';
    const v = slugInp.value.trim().replace(/^\/+|\/+$/g, '');
    const bdi = urlPrev.querySelector('bdi');
    if (bdi) bdi.textContent = host + '/' + (v || 'admin') + '/';
  });

  document.getElementById('securityGateForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.currentTarget);
    const payload = {
      action: 'owner_profile_save',
      owner_display_name: (fd.get('owner_display_name') || '').toString().trim(),
      admin_avatar: (fd.get('admin_avatar') || '').toString().trim(),
      owner_username: (fd.get('owner_username') || '').toString().trim(),
      admin_login_slug: (fd.get('admin_login_slug') || '').toString().trim(),
    };
    try {
      const j = await post(payload);
      syncLiveUserChrome(payload.owner_display_name, payload.admin_avatar);
      showMsg(j.message || 'پروفایل مالک و تنظیمات مسیر ورود ذخیره شد.');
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


  // Module ZIP Dropzone interactions
  const modDrop = document.getElementById('modZipDropzone');
  const modPick = document.getElementById('modZipPickBtn');
  const modInp = document.getElementById('moduleZipInput');
  const modNameEl = document.getElementById('modZipFileName');
  const syncModFile = () => {
    const f = modInp?.files?.[0];
    if (modNameEl) modNameEl.textContent = f ? f.name : 'فایل را اینجا بکشید یا کلیک کنید';
  };
  modPick?.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); modInp?.click(); });
  modDrop?.addEventListener('click', (e) => { if (e.target !== modInp) modInp?.click(); });
  modDrop?.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); modInp?.click(); } });
  modInp?.addEventListener('change', syncModFile);
  modDrop?.addEventListener('dragover', (e) => { e.preventDefault(); modDrop.classList.add('is-drag'); });
  modDrop?.addEventListener('dragleave', () => modDrop.classList.remove('is-drag'));
  modDrop?.addEventListener('drop', (e) => {
    e.preventDefault();
    modDrop.classList.remove('is-drag');
    const f = e.dataTransfer?.files?.[0];
    if (f && modInp) {
      const dt = new DataTransfer();
      dt.items.add(f);
      modInp.files = dt.files;
      syncModFile();
    }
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
        el.classList.toggle('fi-tab-hidden', !String(el.dataset.fiTabPanel || '').split(/\s+/).includes(target));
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
