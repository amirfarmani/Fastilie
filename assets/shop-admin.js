/* Fastilie Shop Admin — Products, Tabs, Drawer & Uploads Controller | کنترلر محصولات، تب‌ها و آپلود پنل فروشگاه */
    (() => {
      const csrf = window.FASTILIE_CSRF;
      const notice = document.getElementById('shNotice');
      const showMsg = (msg, isErr = false) => {
        if (window.FastilieUX && window.FastilieUX.toast) {
          window.FastilieUX.toast(msg, isErr ? 'error' : 'success');
        }
        if (!notice) return;
        notice.textContent = msg;
        notice.className = 'sh-notice ' + (isErr ? 'err' : 'ok');
      };

      const askConfirm = async (msg, opts = {}) => {
        if (window.FastilieUX && window.FastilieUX.confirm) {
          return await window.FastilieUX.confirm(msg, opts);
        }
        return window.confirm(msg);
      };

      const withFormBusy = async (form, fn) => {
        const btn = form ? form.querySelector('button[type="submit"], button:not([type])') : null;
        if (window.FastilieUX && window.FastilieUX.setBusy) window.FastilieUX.setBusy(btn, true, 'در حال ذخیره…');
        else if (btn) btn.disabled = true;
        try { return await fn(); }
        finally {
          if (window.FastilieUX && window.FastilieUX.setBusy) window.FastilieUX.setBusy(btn, false);
          else if (btn) btn.disabled = false;
        }
      };

      const apiPost = async (payload) => {
        const r = await fetch('/modules/shop/api.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
          body: JSON.stringify(payload)
        });
        const j = await r.json();
        if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'خطا در انجام عملیات');
        return j;
      };
      // Export shared helpers for modular shop-admin-ops.js | اشتراک‌گذاری توابع پایه با ماژول عملیات فروشگاه
      window.FastilieShopAdmin = { csrf, showMsg, askConfirm, withFormBusy, apiPost };
      // Prevent double-click on any shop admin form while saving
      document.querySelectorAll('.sh-form').forEach((f) => {
        f.addEventListener('submit', () => {
          const b = f.querySelector('button[type="submit"]');
          if (!b || b.disabled) return;
          if (window.FastilieUX && window.FastilieUX.setBusy) window.FastilieUX.setBusy(b, true, 'در حال ذخیره…');
          else b.disabled = true;
          setTimeout(() => {
            if (window.FastilieUX && window.FastilieUX.setBusy) window.FastilieUX.setBusy(b, false);
            else b.disabled = false;
          }, 2500);
        }, true);
      });
      // Tabs with URL state persistence
      const activateTab = (tabName, pushUrl = true) => {
        const targetBtn = document.querySelector(`.sh-tab[data-tab="${tabName}"]`);
        const targetPane = document.getElementById('pane-' + tabName);
        if (!targetBtn || !targetPane) return;
        document.querySelectorAll('.sh-tab').forEach((b) => b.classList.remove('active'));
        document.querySelectorAll('.sh-pane').forEach((p) => p.classList.remove('active'));
        targetBtn.classList.add('active');
        targetPane.classList.add('active');
        if (pushUrl && window.history && history.replaceState) {
          const url = new URL(location.href);
          url.searchParams.set('tab', tabName);
          history.replaceState(null, '', url.toString());
        }
      };
      document.querySelectorAll('.sh-tab').forEach((btn) => {
        btn.addEventListener('click', () => activateTab(btn.dataset.tab, true));
      });
      const initParams = new URLSearchParams(location.search);
      const initTab = initParams.get('tab') || ((initParams.get('oq') || initParams.get('ostatus') || initParams.get('opage')) ? 'orders' : '');
      if (initTab) activateTab(initTab, false);
      // Product Drawer controls
      document.getElementById('openProductDrawerBtn')?.addEventListener('click', () => {
        document.getElementById('resetProdBtn')?.click();
        if (window.FastilieUX && window.FastilieUX.openDrawer) window.FastilieUX.openDrawer('productDrawer');
      });
      document.querySelectorAll('[data-close-drawer]').forEach((b) => {
        b.addEventListener('click', () => {
          if (window.FastilieUX && window.FastilieUX.closeDrawer) window.FastilieUX.closeDrawer(b.dataset.closeDrawer);
        });
      });
      // Product type toggle
      const prodType = document.getElementById('prodType');
      const digitalBox = document.getElementById('digitalBox');
      const variantsBox = document.getElementById('variantsBox');
      const variantsList = document.getElementById('variantsList');
      const prodTaxable = document.getElementById('prodTaxable');
      const prodStatus = document.getElementById('prodStatus');
      const prodTaxableToggle = document.getElementById('prodTaxableToggle');
      const prodStatusToggle = document.getElementById('prodStatusToggle');
      const syncTypeUI = () => {
        if (!prodType) return;
        if (digitalBox) digitalBox.style.display = prodType.value === 'digital' ? 'block' : 'none';
        if (variantsBox) variantsBox.style.display = prodType.value === 'variable' ? 'grid' : 'none';
        document.querySelectorAll('#prodTypeSeg [data-prod-type]').forEach((b) => {
          const on = b.dataset.prodType === prodType.value;
          b.classList.toggle('is-active', on);
          b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        if (prodTaxableToggle && prodTaxable) prodTaxableToggle.checked = prodTaxable.value !== '0';
        if (prodStatusToggle && prodStatus) prodStatusToggle.checked = prodStatus.value !== 'draft';
      };
      document.querySelectorAll('#prodTypeSeg [data-prod-type]').forEach((b) => {
        b.addEventListener('click', () => {
          if (!prodType) return;
          prodType.value = b.dataset.prodType || 'simple';
          syncTypeUI();
      // Products live skeleton transition on filter/search/pagination
      (() => {
        const pane = document.getElementById('pane-products');
        const skel = document.getElementById('prodSkelOverlay');
        if (!pane || !skel) return;
        const showProdSkel = () => {
          Array.from(pane.children).forEach((ch) => {
            if (ch !== skel) ch.style.display = 'none';
          });
          skel.hidden = false;
        };
        pane.querySelectorAll('.fi-seg-pill, .fi-toolbar a.fi-btn').forEach((a) => {
          a.addEventListener('click', (e) => {
            if (e.metaKey || e.ctrlKey || e.shiftKey) return;
            showProdSkel();
          });
        });
        pane.querySelectorAll('form[method="get"]').forEach((f) => {
          f.addEventListener('submit', showProdSkel);
        });
      })();
        });
      });
      prodTaxableToggle?.addEventListener('change', () => {
        if (prodTaxable) prodTaxable.value = prodTaxableToggle.checked ? '1' : '0';
      });
      prodStatusToggle?.addEventListener('change', () => {
        if (prodStatus) prodStatus.value = prodStatusToggle.checked ? 'published' : 'draft';
      });
      prodType?.addEventListener('change', syncTypeUI);

      const addVariantRow = (v = {}) => {
        if (!variantsList) return;
        const row = document.createElement('div');
        row.className = 'sh-vrow';
        const mkInput = (cls, ph, val, type = 'text') => {
          const inp = document.createElement('input');
          inp.type = type;
          inp.className = cls;
          inp.placeholder = ph;
          if (val !== undefined && val !== null) inp.value = String(val);
          if (type === 'number') inp.dir = 'ltr';
          return inp;
        };
        row.appendChild(mkInput('v-title', 'عنوان متغیر (مثلاً مشکی / سایز ۴۲)', v.title || ''));
        row.appendChild(mkInput('v-sku', 'SKU', v.sku || ''));
        row.appendChild(mkInput('v-price', 'قیمت (تومان)', v.price ?? '', 'number'));
        row.appendChild(mkInput('v-sale', 'قیمت تخفیف', v.sale_price ?? '', 'number'));
        row.appendChild(mkInput('v-stock', 'موجودی', v.stock ?? 5, 'number'));
        const rm = document.createElement('button');
        rm.type = 'button';
        rm.className = 'sh-btn danger';
        rm.textContent = '×';
        rm.addEventListener('click', () => row.remove());
        row.appendChild(rm);
        variantsList.appendChild(row);
      };
      document.getElementById('addVariantBtn')?.addEventListener('click', () => addVariantRow());

      const attrsList = document.getElementById('attrsList');
      const addAttrRow = (a = {}) => {
        if (!attrsList) return;
        const row = document.createElement('div');
        row.className = 'sh-vrow';
        row.style.gridTemplateColumns = '1.4fr 1.6fr 0.9fr auto';
        const mk = (cls, ph, val) => {
          const inp = document.createElement('input');
          inp.type = 'text';
          inp.className = cls;
          inp.placeholder = ph;
          inp.value = val || '';
          return inp;
        };
        row.appendChild(mk('a-name', 'نام ویژگی (مثلاً رنگ)', a.name));
        row.appendChild(mk('a-val', 'مقدار (مثلاً مشکی)', a.value));
        const lbl = document.createElement('label');
        lbl.style.cssText = 'display:flex;align-items:center;gap:5px;font-weight:400';
        const chk = document.createElement('input');
        chk.type = 'checkbox';
        chk.className = 'a-filt';
        chk.checked = a.filterable !== false;
        chk.style.width = 'auto';
        lbl.append(chk, document.createTextNode('فیلترپذیر'));
        row.appendChild(lbl);
        const rm = document.createElement('button');
        rm.type = 'button';
        rm.className = 'sh-btn danger';
        rm.textContent = '×';
        rm.addEventListener('click', () => row.remove());
        row.appendChild(rm);
        attrsList.appendChild(row);
      };
      document.getElementById('addAttrBtn')?.addEventListener('click', () => addAttrRow());
      // Shared upload helper (supports FastilieWidgets progress or fallback fetch) | تابع مشترک آپلود با نوار پیشرفت
      const doUpload = (url, fd, anchor, label) => window.FastilieWidgets?.upload
        ? window.FastilieWidgets.upload(url, fd, { csrf, anchor, label })
        : fetch(url, { method: 'POST', headers: { 'X-CSRF-Token': csrf }, body: fd }).then((r) => r.json());
      // Digital file upload | آپلود فایل دیجیتال محصول
      document.getElementById('digitalFileInput')?.addEventListener('change', async (e) => {
        const inp = e.target, file = inp.files?.[0]; if (!file) return;
        const fd = new FormData(); fd.append('action', 'upload_digital'); fd.append('file', file);
        try {
          const j = await doUpload('/modules/shop/api.php', fd, inp, 'آپلود فایل دیجیتال…');
          if (!j.ok) throw new Error(j.message || j.error || 'آپلود ناموفق بود');
          document.getElementById('prodDigitalFile').value = j.digital_file || '';
          showMsg(j.message || 'فایل دانلودی ذخیره شد.');
        } catch (err) { showMsg(err.message, true); }
      });
      // Featured image upload (reads j.item.url from Media API) | آپلود تصویر شاخص محصول
      const syncImgPrev = (u) => {
        const im = document.getElementById('prodImagePreview');
        const ph = document.getElementById('prodImagePlaceholder');
        const dz = document.getElementById('prodImageDropzone');
        const clr = document.getElementById('prodImageClearBtn');
        const has = Boolean(u && String(u).trim() !== '');
        if (im) { im.src = has ? u : ''; im.style.display = has ? 'block' : 'none'; }
        if (ph) ph.style.display = has ? 'none' : 'flex';
        if (dz) dz.classList.toggle('has-img', has);
        if (clr) clr.style.display = has ? '' : 'none';
      };
      document.getElementById('prodImage')?.addEventListener('input', (e) => syncImgPrev(e.target.value.trim()));
      document.getElementById('prodImage')?.addEventListener('change', (e) => syncImgPrev(e.target.value.trim()));
      document.getElementById('prodImageClearBtn')?.addEventListener('click', () => {
        const pi = document.getElementById('prodImage');
        const pf = document.getElementById('prodImageFile');
        if (pi) pi.value = '';
        if (pf) pf.value = '';
        syncImgPrev('');
      });
      (() => {
        const dz = document.getElementById('prodImageDropzone');
        const fi = document.getElementById('prodImageFile');
        if (!dz || !fi) return;
        dz.addEventListener('click', () => fi.click());
        dz.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fi.click(); } });
        dz.addEventListener('dragover', (e) => { e.preventDefault(); dz.classList.add('is-drag'); });
        dz.addEventListener('dragleave', () => dz.classList.remove('is-drag'));
        dz.addEventListener('drop', (e) => {
          e.preventDefault();
          dz.classList.remove('is-drag');
          const file = e.dataTransfer?.files?.[0];
          if (!file) return;
          try { const dt = new DataTransfer(); dt.items.add(file); fi.files = dt.files; fi.dispatchEvent(new Event('change')); } catch (_) {}
        });
      })();
      document.getElementById('prodImageFile')?.addEventListener('change', async (e) => {
        const inp = e.target, f = inp.files?.[0]; if (!f) return;
        const fd = new FormData(); fd.append('action', 'upload'); fd.append('folder', 'shop'); fd.append('file', f);
        try {
          const j = await doUpload('/modules/media/api.php', fd, inp, 'آپلود تصویر محصول…');
          const url = (j && ((j.item && j.item.url) || j.url)) || '';
          if (!j?.ok || !url) throw new Error((j && (j.message || j.error)) || 'آپلود تصویر ناموفق بود');
          document.getElementById('prodImage').value = url; syncImgPrev(url); showMsg('تصویر محصول آپلود و در رسانه ثبت شد.');
        } catch (err) { showMsg(err.message, true); } finally { inp.value = ''; }
      });
      // Product form validation helpers (Designer Edition v3)
      const toFaNum = (n) => String(n).replace(/[0-9]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]);
      const clearProdValidation = () => {
        const bdg = document.getElementById('prodErrBadge');
        const ban = document.getElementById('prodErrBanner');
        if (bdg) { bdg.textContent = ''; bdg.hidden = true; }
        if (ban) ban.hidden = true;
        ['prodTitle', 'prodPrice', 'prodSalePrice'].forEach((id) => {
          document.getElementById(id)?.classList.remove('is-invalid');
          const errEl = document.getElementById(id + 'Err');
          if (errEl) { errEl.textContent = ''; errEl.hidden = true; }
        });
      };
      const validateProdForm = () => {
        clearProdValidation();
        const errs = [];
        const titleEl = document.getElementById('prodTitle');
        const priceEl = document.getElementById('prodPrice');
        const saleEl = document.getElementById('prodSalePrice');
        const pType = prodType?.value || 'simple';
        const titleVal = (titleEl?.value || '').trim();
        if (!titleVal) {
          errs.push([titleEl, 'prodTitleErr', 'وارد کردن عنوان محصول الزامی است.']);
        }
        const priceVal = Number(priceEl?.value || 0);
        if (pType !== 'variable' && (!Number.isFinite(priceVal) || priceVal < 1000)) {
          errs.push([priceEl, 'prodPriceErr', 'مبلغ باید بیشتر از ۱,۰۰۰ تومان باشد.']);
        }
        if (saleEl && saleEl.value !== '') {
          const saleVal = Number(saleEl.value);
          if (!Number.isFinite(saleVal) || saleVal < 0 || (priceVal > 0 && saleVal >= priceVal)) {
            errs.push([saleEl, 'prodSalePriceErr', 'قیمت با تخفیف باید کمتر از قیمت اصلی باشد.']);
          }
        }
        if (errs.length > 0) {
          errs.forEach(([inp, errId, msg]) => {
            inp?.classList.add('is-invalid');
            const el = document.getElementById(errId);
            if (el) { el.textContent = msg; el.hidden = false; }
          });
          const bdg = document.getElementById('prodErrBadge');
          const ban = document.getElementById('prodErrBanner');
          if (bdg) { bdg.textContent = toFaNum(errs.length) + ' خطای اعتبارسنجی'; bdg.hidden = false; }
          if (ban) ban.hidden = false;
          errs[0][0]?.focus();
          return false;
        }
        return true;
      };
      ['prodTitle', 'prodPrice', 'prodSalePrice'].forEach((id) => {
        document.getElementById(id)?.addEventListener('input', () => {
          const inp = document.getElementById(id);
          if (!inp?.classList.contains('is-invalid')) return;
          inp.classList.remove('is-invalid');
          const errEl = document.getElementById(id + 'Err');
          if (errEl) { errEl.textContent = ''; errEl.hidden = true; }
          const rem = document.querySelectorAll('#productForm .is-invalid').length;
          const bdg = document.getElementById('prodErrBadge');
          const ban = document.getElementById('prodErrBanner');
          if (rem === 0) {
            if (bdg) bdg.hidden = true;
            if (ban) ban.hidden = true;
          } else if (bdg) {
            bdg.textContent = toFaNum(rem) + ' خطای اعتبارسنجی';
          }
        });
      });

      // Product form submit
      document.getElementById('productForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!validateProdForm()) return;
        const fd = new FormData(e.currentTarget);
        const variants = [];
        if (prodType.value === 'variable' && variantsList) {
          variantsList.querySelectorAll('.sh-vrow').forEach((row) => {
            const t = row.querySelector('.v-title')?.value?.trim() || '';
            if (!t) return;
            variants.push({
              title: t,
              sku: row.querySelector('.v-sku')?.value?.trim() || '',
              price: Number(row.querySelector('.v-price')?.value || 0),
              sale_price: row.querySelector('.v-sale')?.value !== '' ? Number(row.querySelector('.v-sale').value) : null,
              stock: Number(row.querySelector('.v-stock')?.value || 0)
            });
          });
        }
        const attributes = [];
        if (attrsList) {
          attrsList.querySelectorAll('.sh-vrow').forEach((row) => {
            const n = row.querySelector('.a-name')?.value?.trim() || '';
            const v = row.querySelector('.a-val')?.value?.trim() || '';
            if (!n || !v) return;
            attributes.push({ name: n, value: v, filterable: !!row.querySelector('.a-filt')?.checked });
          });
        }
        try {
          const j = await apiPost({
            action: 'save_product',
            id: Number(fd.get('id') || 0),
            title: fd.get('title') || '',
            slug: fd.get('slug') || '',
            type: fd.get('type') || 'simple',
            category_id: fd.get('category_id') ? Number(fd.get('category_id')) : null,
            price: Number(fd.get('price') || 0),
            sale_price: fd.get('sale_price') !== '' ? Number(fd.get('sale_price')) : null,
            stock: Number(fd.get('stock') || 0),
            weight_grams: Number(fd.get('weight_grams') || 0),
            taxable: fd.get('taxable') !== '0',
            sku: fd.get('sku') || '',
            status: fd.get('status') || 'published',
            image: fd.get('image') || '', gallery: window.FastilieShopGallery?.get() || [],
            excerpt: fd.get('excerpt') || '',
            description: fd.get('description') || '',
            digital_file: fd.get('digital_file') || '',
            attributes,
            variants
          });
          showMsg(j.message || 'محصول ذخیره شد.');
          location.reload();
        } catch (err) {
          showMsg(err.message, true);
        }
      });

      document.getElementById('resetProdBtn')?.addEventListener('click', () => {
        clearProdValidation();
        const pf = document.getElementById('productForm');
        pf?.reset();
        document.getElementById('prodId').value = '0';
        const ft = document.getElementById('prodFormTitle');
        if (ft) ft.textContent = 'افزودن محصول جدید';
        const vl = document.getElementById('prodDrawerViewLink');
        if (vl) { vl.href = '#'; vl.style.display = 'none'; }
        syncImgPrev('');
        if (variantsList) variantsList.innerHTML = '';
        if (attrsList) attrsList.innerHTML = ''; window.FastilieShopGallery?.set([]);
        syncTypeUI();
        window.FastilieWidgets?.syncSelects?.(pf);
      });
      document.querySelectorAll('.edit-prod-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          clearProdValidation();
          const p = JSON.parse(btn.dataset.json || '{}');
          document.getElementById('prodId').value = p.id || 0;
          document.getElementById('prodTitle').value = p.title || '';
          document.getElementById('prodSlug').value = p.slug || '';
          const vl = document.getElementById('prodDrawerViewLink'); if (vl) { vl.href = p.slug ? '/product/' + encodeURIComponent(p.slug) + '/' : '#'; vl.style.display = p.slug ? '' : 'none'; }
          document.getElementById('prodType').value = p.type || 'simple';
          document.getElementById('prodCategory').value = p.category_id || '';
          document.getElementById('prodPrice').value = p.price ?? 0;
          document.getElementById('prodSalePrice').value = p.sale_price ?? '';
          document.getElementById('prodStock').value = p.stock ?? 0;
          document.getElementById('prodWeight').value = p.weight_grams ?? 0;
          document.getElementById('prodTaxable').value = p.taxable === false ? '0' : '1';
          document.getElementById('prodSku').value = p.sku || '';
          document.getElementById('prodStatus').value = p.status || 'published';
          document.getElementById('prodImage').value = p.image || '';
          document.getElementById('prodExcerpt').value = p.excerpt || '';
          document.getElementById('prodDescription').value = p.description || '';
          document.getElementById('prodDigitalFile').value = p.digital_file || '';
          if (variantsList) {
            variantsList.innerHTML = '';
            (p.variants || []).forEach((v) => addVariantRow(v));
          }
          if (attrsList) {
            attrsList.innerHTML = '';
            (p.attributes || []).forEach((a) => addAttrRow(a));
          }
          syncTypeUI(); syncImgPrev(p.image || ''); window.FastilieShopGallery?.set(p.gallery || []);
          const ft = document.getElementById('prodFormTitle'); if (ft) ft.textContent = 'ویرایش محصول: ' + (p.title || '');
          window.FastilieUX?.openDrawer?.('productDrawer');
          window.FastilieWidgets?.syncSelects?.(document.getElementById('productForm'));
        });
      });
      const deepEditId = initParams.get('edit');
      if (deepEditId) {
        for (const btn of document.querySelectorAll('.edit-prod-btn')) {
          try {
            const p = JSON.parse(btn.dataset.prod || btn.dataset.json || '{}');
            if (String(p.id || '') === String(deepEditId)) { activateTab('products', false); btn.click(); break; }
          } catch (_) {}
        }
      }

      document.querySelectorAll('.del-prod-btn').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const prodTitle = (btn.dataset.title || '').trim();
          const qText = prodTitle ? `آیا از حذف «${prodTitle}» مطمئن هستید؟` : 'آیا از حذف این محصول مطمئن هستید؟';
          if (!(await askConfirm(qText, {
            title: 'تایید حذف مورد',
            description: 'این عملیات قابل بازگشت نیست. اطلاعات محصول و لینک آن از ویترین فروشگاه حذف خواهد شد، اما سوابق سفارش‌های قبلی مشتریان حفظ می‌شود.',
            confirmText: 'بله، حذف شود',
            danger: true
          }))) return;
          try {
            await apiPost({ action: 'delete_product', id: Number(btn.dataset.id) });
            location.reload();
          } catch (err) { showMsg(err.message, true); }
        });
      });
      syncTypeUI();
      // Bulk Products
      document.getElementById('prodCheckAll')?.addEventListener('change', (e) => {
        document.querySelectorAll('.prod-chk').forEach((c) => { c.checked = e.currentTarget.checked; });
      });
      document.getElementById('prodBulkApply')?.addEventListener('click', async () => {
        const op = document.getElementById('prodBulkOp')?.value || '';
        const ids = Array.from(document.querySelectorAll('.prod-chk:checked')).map((c) => parseInt(c.value, 10));
        if (!op || !ids.length) { showMsg('محصولات و عملیات مورد نظر را انتخاب کنید.', true); return; }
        if (!(await askConfirm(`عملیات روی ${ids.length} محصول انجام شود؟`, { confirmText: 'اجرا', danger: op === 'delete' }))) return;
        try {
          const payload = { action: 'products_bulk', ids, op };
          if (op === 'set_category') {
            payload.category_id = document.getElementById('prodBulkCat')?.value || '';
          }
          const j = await apiPost(payload);
          showMsg(j.message || 'عملیات گروهی انجام شد.');
          setTimeout(() => location.reload(), 450);
        } catch (err) { showMsg(err.message, true); }
      });
    })();
