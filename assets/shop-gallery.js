/* Fastilie Shop Product Multi-Image Gallery & Storefront Tools (Phase 2) */
(() => {
  const csrf = window.FASTILIE_CSRF || '';
  const grid = document.getElementById('prodGalleryGrid');
  const fileInp = document.getElementById('prodGalleryFiles');
  const pickTarget = document.getElementById('prodGalleryPickTarget');
  let items = [];

  const toast = (msg, isErr = false) => {
    if (window.FastilieUX?.toast) window.FastilieUX.toast(msg, isErr ? 'error' : 'success');
    const n = document.getElementById('shNotice');
    if (n) {
      n.textContent = msg;
      n.className = 'sh-notice ' + (isErr ? 'err' : 'ok');
    }
  };

  const normalize = (list) => {
    const out = [];
    (Array.isArray(list) ? list : []).forEach((u) => {
      const s = String(u || '').trim();
      if (s && !out.includes(s)) out.push(s);
    });
    return out;
  };

  const render = () => {
    if (!grid) return;
    grid.innerHTML = '';
    if (!items.length) {
      const empty = document.createElement('div');
      empty.style.cssText = 'font-size:12px;color:var(--fi-muted);padding:6px 2px';
      empty.textContent = 'هنوز تصویر اضافه‌ای برای گالری ثبت نشده است.';
      grid.appendChild(empty);
      return;
    }
    items.forEach((url, idx) => {
      const card = document.createElement('div');
      card.className = 'sh-gal-item';
      card.style.cssText = 'position:relative;border:1px solid var(--fi-border);border-radius:10px;background:var(--fi-surface);overflow:hidden;display:flex;flex-direction:column';

      const img = document.createElement('img');
      img.src = url;
      img.alt = '';
      img.loading = 'lazy';
      img.style.cssText = 'width:100%;height:78px;object-fit:cover;display:block;background:var(--fi-surface-alt)';
      card.appendChild(img);

      const bar = document.createElement('div');
      bar.style.cssText = 'display:flex;gap:3px;padding:4px;justify-content:center;border-top:1px solid var(--fi-border);background:var(--fi-surface-alt)';

      const mkBtn = (txt, title, onClick, isDanger = false) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.textContent = txt;
        b.title = title;
        b.style.cssText = 'border:1px solid var(--fi-border);background:var(--fi-surface);color:' + (isDanger ? 'var(--fi-err-fg)' : 'var(--fi-text)') + ';border-radius:6px;padding:2px 6px;font:inherit;font-size:11px;cursor:pointer;line-height:1.2';
        b.addEventListener('click', onClick);
        return b;
      };

      if (idx > 0) {
        bar.appendChild(mkBtn('→', 'انتقال به راست', () => {
          [items[idx - 1], items[idx]] = [items[idx], items[idx - 1]];
          render();
        }));
      }
      if (idx < items.length - 1) {
        bar.appendChild(mkBtn('←', 'انتقال به چپ', () => {
          [items[idx + 1], items[idx]] = [items[idx], items[idx + 1]];
          render();
        }));
      }
      bar.appendChild(mkBtn('★', 'تنظیم به عنوان تصویر شاخص', () => {
        const feat = document.getElementById('prodImage');
        if (feat) {
          const prev = feat.value.trim();
          feat.value = url;
          feat.dispatchEvent(new Event('input', { bubbles: true }));
          if (prev && prev !== url && !items.includes(prev)) items.push(prev);
        }
        toast('به عنوان تصویر شاخص تنظیم شد.');
      }));
      bar.appendChild(mkBtn('×', 'حذف از گالری', () => {
        items.splice(idx, 1);
        render();
      }, true));

      card.appendChild(bar);
      grid.appendChild(card);
    });
  };

  window.FastilieShopGallery = {
    set(urls) {
      items = normalize(urls);
      render();
    },
    get() {
      return items.slice();
    },
    add(url) {
      const s = String(url || '').trim();
      if (!s || items.includes(s)) return;
      items.push(s);
      render();
    }
  };

  // Multi-file Drag & Drop + Click direct upload to Media Library
  const dropzone = document.getElementById('prodGalleryDropzone');
  const progEl = document.getElementById('prodGalleryProgress');
  const uploadGalleryBatch = async (fileList) => {
    const files = Array.from(fileList || []).filter((f) => f && (!f.type || f.type.startsWith('image/')));
    if (!files.length) return;
    let added = 0;
    const featInp = document.getElementById('prodImage');
    for (let i = 0; i < files.length; i++) {
      if (progEl) progEl.textContent = `در حال آپلود تصویر ${i + 1} از ${files.length}…`;
      const fd = new FormData();
      fd.append('action', 'upload');
      fd.append('folder', 'shop');
      fd.append('file', files[i]);
      try {
        const j = window.FastilieWidgets?.upload
          ? await window.FastilieWidgets.upload('/modules/media/api.php', fd, { csrf, anchor: dropzone || fileInp, label: `آپلود ${i + 1}/${files.length}…` })
          : await (await fetch('/modules/media/api.php', { method: 'POST', headers: { 'X-CSRF-Token': csrf }, body: fd })).json();
        const uploadedUrl = (j && ((j.item && j.item.url) || j.url)) || '';
        if (j && j.ok && uploadedUrl) {
          if (featInp && !featInp.value.trim()) {
            featInp.value = uploadedUrl;
            featInp.dispatchEvent(new Event('input', { bubbles: true }));
          } else {
            window.FastilieShopGallery.add(uploadedUrl);
          }
          added++;
        } else {
          toast((j && (j.message || j.error)) || 'آپلود تصویر ناموفق بود', true);
        }
      } catch (err) {
        toast(err.message || 'خطا در آپلود گالری', true);
      }
    }
    if (fileInp) fileInp.value = '';
    if (progEl) progEl.textContent = added > 0
      ? `${added} تصویر با موفقیت اضافه شد. برای افزودن تصاویر بیشتر دوباره بکشید یا کلیک کنید.`
      : 'آپلود گروهی سریع در پوشه فروشگاه (در صورت خالی بودن تصویر شاخص، اولین عکس خودکار انتخاب می‌شود)';
    if (added > 0) toast(`${added} تصویر با موفقیت اضافه شد.`);
  };

  fileInp?.addEventListener('change', (e) => uploadGalleryBatch(e.target.files));
  if (dropzone && fileInp) {
    dropzone.addEventListener('click', () => fileInp.click());
    dropzone.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fileInp.click(); }
    });
    ['dragenter', 'dragover'].forEach((ev) => dropzone.addEventListener(ev, (e) => {
      e.preventDefault();
      dropzone.style.borderColor = 'var(--fi-primary)';
      dropzone.style.background = 'var(--fi-primary-soft)';
    }));
    ['dragleave', 'drop'].forEach((ev) => dropzone.addEventListener(ev, (e) => {
      e.preventDefault();
      dropzone.style.borderColor = 'var(--fi-border)';
      dropzone.style.background = 'var(--fi-surface)';
    }));
    dropzone.addEventListener('drop', (e) => {
      const dt = e.dataTransfer;
      if (dt && dt.files && dt.files.length) uploadGalleryBatch(dt.files);
    });
  }

  // Media picker bridge
  const onPick = () => {
    if (!pickTarget) return;
    const u = pickTarget.value.trim();
    if (u) {
      window.FastilieShopGallery.add(u);
      pickTarget.value = '';
    }
  };
  pickTarget?.addEventListener('change', onPick);
  pickTarget?.addEventListener('input', onPick);

  // Storefront tab: click-to-copy route / banner / placeholder
  document.querySelectorAll('[data-copy-text]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const txt = btn.getAttribute('data-copy-text') || '';
      if (!txt) return;
      try {
        await navigator.clipboard.writeText(txt);
        toast('در کلیپ‌بورد کپی شد: ' + txt);
      } catch (_) {
        const ta = document.createElement('textarea');
        ta.value = txt;
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        ta.remove();
        toast('در کلیپ‌بورد کپی شد.');
      }
    });
  });

  // Storefront tab: Rebuild all SSR product pages
  const rebuildBtn = document.getElementById('rebuildSsrBtn');
  rebuildBtn?.addEventListener('click', async () => {
    if (window.FastilieUX?.setBusy) window.FastilieUX.setBusy(rebuildBtn, true, 'در حال بازسازی…');
    else rebuildBtn.disabled = true;
    try {
      const r = await fetch('/modules/shop/api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ action: 'rebuild_ssr' })
      });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'خطا در بازسازی صفحات');
      toast(j.message || 'صفحات محصولات بازسازی شدند.');
    } catch (err) {
      toast(err.message || 'خطا در بازسازی صفحات', true);
    } finally {
      if (window.FastilieUX?.setBusy) window.FastilieUX.setBusy(rebuildBtn, false);
      else rebuildBtn.disabled = false;
    }
  });

  // Storefront brand color picker
  const sfCol = document.getElementById('sfPrimaryColor');
  const sfHex = document.getElementById('sfPrimaryHex');
  sfCol?.addEventListener('input', () => { if (sfHex) sfHex.value = sfCol.value; });
  sfHex?.addEventListener('input', () => { if (sfCol && /^#[0-9a-fA-F]{6}$/.test(sfHex.value.trim())) sfCol.value = sfHex.value.trim(); });
  document.querySelectorAll('[data-sf-preset]').forEach((b) => b.addEventListener('click', () => {
    const v = b.getAttribute('data-sf-preset') || '';
    if (sfCol) sfCol.value = v;
    if (sfHex) sfHex.value = v;
  }));
  const sfSaveBtn = document.getElementById('sfSaveThemeBtn');
  sfSaveBtn?.addEventListener('click', async () => {
    const primary = (sfHex?.value || sfCol?.value || '').trim();
    if (window.FastilieUX?.setBusy) window.FastilieUX.setBusy(sfSaveBtn, true, 'در حال ذخیره…');
    else sfSaveBtn.disabled = true;
    try {
      const r = await fetch('/modules/shop/api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ action: 'save_storefront_theme', primary, show_powered_by: document.getElementById('sfShowPoweredBy') ? document.getElementById('sfShowPoweredBy').checked : true })
      });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'خطا در ذخیره رنگ');
      toast(j.message || 'رنگ برند ویترین ذخیره شد.');
    } catch (err) {
      toast(err.message || 'خطا در ذخیره رنگ', true);
    } finally {
      if (window.FastilieUX?.setBusy) window.FastilieUX.setBusy(sfSaveBtn, false);
      else sfSaveBtn.disabled = false;
    }
  });

  render();
})();
