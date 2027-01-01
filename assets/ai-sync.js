(() => {
  'use strict';

  const noticeEl = document.getElementById('aiSyncNotice');
  const btnExport = document.getElementById('btnExportPack');
  const btnCopyPrompt = document.getElementById('btnCopyAiPrompt');
  const promptBox = document.getElementById('aiSyncPromptBox');
  const btnToggleAll = document.getElementById('btnToggleAllPages');
  const fileInput = document.getElementById('impPackFile');
  const rawInput = document.getElementById('impRawJson');
  const btnAnalyze = document.getElementById('btnAnalyzePack');
  const btnApply = document.getElementById('btnApplyPack');
  const previewBox = document.getElementById('diffPreviewBox');
  const summaryGrid = document.getElementById('diffSummaryGrid');
  const warningsBox = document.getElementById('diffWarningsBox');
  const diffTbody = document.getElementById('diffTableBody');
  const snapBody = document.getElementById('snapshotsBody');
  const snapCountBadge = document.getElementById('snapCountBadge');
  const applyHint = document.getElementById('aiApplyHint');
  const presetsWrap = document.getElementById('aiSyncPresets');

  function setApplyReady(ready, hintText) {
    lastAnalyzedReady = !!ready;
    if (btnApply) btnApply.disabled = !lastAnalyzedReady;
    if (applyHint && hintText) applyHint.textContent = hintText;
  }

  if (presetsWrap) {
    presetsWrap.querySelectorAll('[data-ai-preset]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const mode = btn.dataset.aiPreset || 'all';
        presetsWrap.querySelectorAll('[data-ai-preset]').forEach((b) => {
          b.classList.toggle('fi-btn--primary', b === btn);
          b.classList.toggle('fi-btn--secondary', b !== btn && b.dataset.aiPreset !== 'custom');
        });
        if (mode === 'custom') return;
        const setCb = (id, val) => {
          const el = document.getElementById(id);
          if (el && !el.disabled) el.checked = val;
        };
        if (mode === 'all') {
          setCb('expIncludePages', true);
          setCb('expIncludeBlog', true);
          setCb('expIncludeShop', true);
          setCb('expIncludeReviews', true);
          setCb('expIncludeCampaigns', true);
          setCb('expIncludeCollections', true);
        } else if (mode === 'shop') {
          setCb('expIncludePages', false);
          setCb('expIncludeBlog', false);
          setCb('expIncludeShop', true);
          setCb('expIncludeReviews', false);
          setCb('expIncludeCampaigns', false);
          setCb('expIncludeCollections', false);
          setCb('expIncludeImages', true);
        } else if (mode === 'content') {
          setCb('expIncludePages', true);
          setCb('expIncludeBlog', true);
          setCb('expIncludeShop', false);
          setCb('expIncludeReviews', false);
          setCb('expIncludeCampaigns', false);
          setCb('expIncludeCollections', false);
        }
      });
    });
  }

  let lastAnalyzedReady = false;
  let lastAnalyzedJobId = null;
  let applyInProgress = false;
  const progressWrap = document.getElementById('aiSyncProgressWrap');
  const progressBar = document.getElementById('aiSyncProgressBar');
  const progressLabel = document.getElementById('aiSyncProgressLabel');
  const progressPct = document.getElementById('aiSyncProgressPct');

  function setProgress(visible, pct, label) {
    if (!progressWrap) return;
    progressWrap.style.display = visible ? '' : 'none';
    const clamped = Math.max(0, Math.min(100, Math.round(Number(pct || 0))));
    if (progressBar) progressBar.style.width = clamped + '%';
    if (progressPct) progressPct.textContent = clamped + '%';
    if (progressLabel && label) progressLabel.textContent = label;
  }

  async function postChunkWithRetry(payload, maxRetries = 3) {
    let lastErr = null;
    for (let attempt = 0; attempt <= maxRetries; attempt++) {
      try {
        const res = await window.FastilieAPI.post('/api/ai-sync.php', payload);
        if (res && typeof res === 'object') return res;
        throw new Error('پاسخ نامعتبر از سرور دریافت شد.');
      } catch (err) {
        lastErr = err;
        const msg = String(err?.message || '');
        const status = Number(err?.status || 0);
        const retryable = status === 0 || status === 429 || status === 502 || status === 503 || status === 504 || /network|timeout|fetch|502|503|504/i.test(msg);
        if (!retryable || attempt >= maxRetries) throw err;
        const waitMs = 1000 * Math.pow(2, attempt);
        setProgress(true, progressBar ? parseInt(progressBar.style.width, 10) || 10 : 10, `اتصال موقتاً قطع شد؛ تلاش مجدد خودکار (${attempt + 1} از ${maxRetries})...`);
        await new Promise((r) => setTimeout(r, waitMs));
      }
    }
    throw lastErr || new Error('خطا در ارتباط با سرور.');
  }

  function showNotice(msg, type = 'info') {
    if (noticeEl) {
      noticeEl.textContent = msg;
      noticeEl.className = 'fi-notice is-show fi-notice--' + (type === 'error' ? 'err' : (type === 'ok' ? 'ok' : 'info'));
    }
    if (window.FastilieUX && typeof window.FastilieUX.toast === 'function') {
      window.FastilieUX.toast(msg, type === 'error' ? 'error' : (type === 'ok' ? 'success' : 'info'));
    }
  }

  async function copyTextSafe(text) {
    try {
      if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(text);
        return true;
      }
    } catch (_) {}
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.cssText = 'position:fixed;top:-9999px;opacity:0;';
    document.body.appendChild(ta);
    ta.select();
    let ok = false;
    try { ok = document.execCommand('copy'); } catch (_) {}
    document.body.removeChild(ta);
    return ok;
  }

  function buildFormData(action) {
    const fd = new FormData();
    fd.append('action', action);
    if (fileInput && fileInput.files && fileInput.files[0]) {
      fd.append('pack_file', fileInput.files[0]);
    } else if (rawInput && rawInput.value.trim() !== '') {
      fd.append('raw_json', rawInput.value.trim());
    }
    return fd;
  }

  function renderSnapshots(list) {
    if (!snapBody) return;
    if (snapCountBadge) snapCountBadge.textContent = `${list.length} نسخه`;
    snapBody.textContent = '';
    if (!list.length) {
      const tr = document.createElement('tr');
      const td = document.createElement('td');
      td.colSpan = 4;
      td.style.textAlign = 'center';
      td.style.color = 'var(--fi-muted)';
      td.textContent = 'هنوز اسنپ‌شاتی ثبت نشده است.';
      tr.appendChild(td);
      snapBody.appendChild(tr);
      return;
    }
    list.forEach((s) => {
      const tr = document.createElement('tr');
      const tdId = document.createElement('td');
      const code = document.createElement('code');
      code.dir = 'ltr';
      code.textContent = s.id || '';
      tdId.appendChild(code);

      const tdDate = document.createElement('td');
      tdDate.dir = 'ltr';
      tdDate.textContent = s.created_at || '';

      const tdSize = document.createElement('td');
      tdSize.textContent = `${Math.round(((s.size || 0) / 1024) * 10) / 10} KB`;

      const tdAct = document.createElement('td');
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'fi-btn fi-btn--ghost fi-btn--sm btn-rollback-snap';
      btn.dataset.snap = s.id || '';
      btn.textContent = 'بازگشت به این نسخه';
      tdAct.appendChild(btn);

      tr.append(tdId, tdDate, tdSize, tdAct);
      snapBody.appendChild(tr);
    });
  }

  function renderPreview(data) {
    if (!previewBox || !summaryGrid || !diffTbody) return;
    const s = data.summary || {};
    previewBox.style.display = 'block';
    summaryGrid.textContent = '';
    const metrics = [
      ['تغییر متن', s.content_changed || 0],
      ['تغییر سئو', s.seo_changed || 0],
      ['وبلاگ', (s.blog_updated || 0) + (s.blog_created || 0)],
      ['دیدگاه‌ها', s.reviews_changed || 0],
      ['کمپین‌ها', s.campaigns_changed || 0],
      ['محصولات', s.shop_changed || 0],
      ['تصویر ZIP', s.media_files || 0],
    ];
    metrics.forEach(([label, val]) => {
      const card = document.createElement('div');
      card.style.cssText = 'border:1px solid var(--fi-border);border-radius:8px;padding:8px;text-align:center;background:var(--fi-surface);';
      const num = document.createElement('div');
      num.style.cssText = 'font-size:18px;font-weight:700;';
      num.textContent = String(val);
      const cap = document.createElement('div');
      cap.style.cssText = 'font-size:11px;color:var(--fi-muted);margin-top:2px;';
      cap.textContent = label;
      card.append(num, cap);
      summaryGrid.appendChild(card);
    });

    const warns = Array.isArray(data.warnings) ? data.warnings : [];
    if (warningsBox) {
      if (warns.length) {
        warningsBox.style.display = 'block';
        warningsBox.textContent = 'هشدارهای امنیتی / اعتبارسنجی: ' + warns.join(' | ');
      } else {
        warningsBox.style.display = 'none';
        warningsBox.textContent = '';
      }
    }

    diffTbody.textContent = '';
    const diffs = Array.isArray(data.diffs) ? data.diffs : [];
    if (!diffs.length) {
      const tr = document.createElement('tr');
      const td = document.createElement('td');
      td.colSpan = 5;
      td.style.textAlign = 'center';
      td.style.color = 'var(--fi-muted)';
      td.textContent = 'هیچ تغییری نسبت به محتوای فعلی سایت شناسایی نشد.';
      tr.appendChild(td);
      diffTbody.appendChild(tr);
    } else {
      diffs.forEach((d) => {
        const tr = document.createElement('tr');
        [d.section, d.target, d.action, d.before || '—', d.after || '—'].forEach((txt) => {
          const td = document.createElement('td');
          td.textContent = String(txt ?? '');
          tr.appendChild(td);
        });
        diffTbody.appendChild(tr);
      });
    }
  }

  if (btnToggleAll) {
    btnToggleAll.addEventListener('click', () => {
      const cbs = Array.from(document.querySelectorAll('.exp-page-cb'));
      const allChecked = cbs.length > 0 && cbs.every((c) => c.checked);
      cbs.forEach((c) => { c.checked = !allChecked; });
    });
  }

  if (btnExport) {
    btnExport.addEventListener('click', () => {
      const params = new URLSearchParams({
        action: 'export',
        include_pages: document.getElementById('expIncludePages')?.checked ? '1' : '0',
        include_blog: document.getElementById('expIncludeBlog')?.checked ? '1' : '0',
        include_reviews: document.getElementById('expIncludeReviews')?.checked ? '1' : '0',
        include_campaigns: document.getElementById('expIncludeCampaigns')?.checked ? '1' : '0',
        include_shop: document.getElementById('expIncludeShop')?.checked ? '1' : '0',
        include_collections: document.getElementById('expIncludeCollections')?.checked ? '1' : '0',
        include_images: document.getElementById('expIncludeImages')?.checked ? '1' : '0',
      });
      const selPages = Array.from(document.querySelectorAll('.exp-page-cb:checked')).map((c) => c.value);
      if (selPages.length) params.set('pages', selPages.join(','));
      window.location.href = '/api/ai-sync.php?' + params.toString();
      showNotice('دانلود بسته محتوایی آغاز شد.', 'ok');
    });
  }

  if (btnCopyPrompt && promptBox) {
    btnCopyPrompt.addEventListener('click', async () => {
      await copyTextSafe(promptBox.value);
      const labelSpan = btnCopyPrompt.querySelector('span');
      const prev = labelSpan ? labelSpan.textContent : btnCopyPrompt.textContent;
      if (labelSpan) labelSpan.textContent = 'کپی شد ✓';
      else btnCopyPrompt.textContent = 'کپی شد ✓';
      showNotice('پرامپت راهنمای AI با موفقیت کپی شد ✓', 'ok');
      setTimeout(() => {
        if (labelSpan) labelSpan.textContent = prev;
        else btnCopyPrompt.textContent = prev;
      }, 2000);
    });
  }

  [fileInput, rawInput].forEach((el) => {
    if (!el) return;
    const onDirty = () => {
      lastAnalyzedJobId = null;
      setProgress(false, 0, '');
      setApplyReady(false, 'فایل یا متن تغییر کرد؛ ابتدا «بررسی و پیش‌نمایش تغییرات» را بزنید.');
    };
    el.addEventListener('change', onDirty);
    el.addEventListener('input', onDirty);
  });

  if (btnAnalyze) {
    btnAnalyze.addEventListener('click', async () => {
      btnAnalyze.disabled = true;
      try {
        const res = await window.FastilieAPI.upload('/api/ai-sync.php', buildFormData('analyze'));
        if (!res || !res.ok) {
          showNotice(res?.message || 'خطا در بررسی بسته محتوایی.', 'error');
          return;
        }
        renderPreview(res);
        lastAnalyzedJobId = res.job_id || null;
        setProgress(false, 0, '');
        const total = Number(res.summary?.total_changes || 0) + Number(res.summary?.media_files || 0);
        setApplyReady(
          total > 0,
          total > 0
            ? `پیش‌نمایش آماده شد (${total} تغییر). فایل یک‌بار ذخیره شد و برای اعمال نهایی نیازی به آپلود دوباره نیست.`
            : 'تغییری برای اعمال وجود ندارد؛ فایل جدیدی انتخاب کنید.'
        );
        showNotice(total > 0
          ? `پیش‌نمایش آماده شد: ${total} تغییر شناسایی شد. پس از بررسی روی «تایید و اعمال نهایی» کلیک کنید.`
          : 'فایل معتبر است اما هیچ تغییری نسبت به وضعیت فعلی ندارد.', total > 0 ? 'ok' : 'info');
      } catch (e) {
        showNotice(e?.message || 'خطا در ارتباط با سرور.', 'error');
      } finally {
        btnAnalyze.disabled = false;
      }
    });
  }

  if (btnApply) {
    btnApply.addEventListener('click', async () => {
      if (!lastAnalyzedReady || applyInProgress) return;
      applyInProgress = true;
      btnApply.disabled = true;
      if (btnAnalyze) btnAnalyze.disabled = true;
      try {
        let finalRes = null;
        if (lastAnalyzedJobId) {
          const idempKey = 'idemp_' + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
          setProgress(true, 5, 'در حال ساخت نسخه پشتیبان خودکار و شروع اعمال...');
          for (let step = 0; step < 300; step++) {
            const chunkRes = await postChunkWithRetry({
              action: 'apply_chunk',
              job_id: lastAnalyzedJobId,
              idempotency_key: idempKey,
              chunk_size: 15,
            }, 3);
            if (!chunkRes || !chunkRes.ok) {
              showNotice(chunkRes?.message || 'اعمال تغییرات ناموفق بود.', 'error');
              setProgress(false, 0, '');
              btnApply.disabled = false;
              return;
            }
            const pct = Number(chunkRes.percent ?? (chunkRes.done ? 100 : 10));
            const lbl = chunkRes.done
              ? 'تغییرات با موفقیت اعمال شد ✓'
              : `${chunkRes.stage_label || 'در حال اعمال تغییرات'} (${chunkRes.cursor || 0} از ${chunkRes.total_tasks || 0})...`;
            setProgress(true, pct, lbl);
            finalRes = chunkRes;
            if (chunkRes.done) break;
          }
        } else {
          setProgress(true, 20, 'در حال اعمال تغییرات...');
          finalRes = await window.FastilieAPI.upload('/api/ai-sync.php', buildFormData('apply'));
          if (!finalRes || !finalRes.ok) {
            showNotice(finalRes?.message || 'اعمال تغییرات ناموفق بود.', 'error');
            setProgress(false, 0, '');
            btnApply.disabled = false;
            return;
          }
          setProgress(true, 100, 'تغییرات با موفقیت اعمال شد ✓');
        }
        if (finalRes && Array.isArray(finalRes.snapshots)) renderSnapshots(finalRes.snapshots);
        lastAnalyzedJobId = null;
        setApplyReady(false, 'تغییرات با موفقیت اعمال شد و نسخه پشتیبان در جدول پایین ذخیره گردید.');
        showNotice((finalRes && finalRes.message) || 'تغییرات با موفقیت اعمال شد.', 'ok');
      } catch (e) {
        showNotice(e?.message || 'خطا در اعمال تغییرات. می‌توانید دوباره روی دکمه اعمال کلیک کنید تا از ادامه کار پیش برود.', 'error');
        btnApply.disabled = false;
      } finally {
        applyInProgress = false;
        if (btnAnalyze) btnAnalyze.disabled = false;
      }
    });
  }

  if (snapBody) {
    snapBody.addEventListener('click', async (ev) => {
      const btn = ev.target.closest('.btn-rollback-snap');
      if (!btn) return;
      const snapId = btn.dataset.snap || '';
      if (!snapId) return;
      if (!window.confirm(`آیا مطمئن هستید که می‌خواهید محتوای سایت به اسنپ‌شات ${snapId} برگردد؟`)) return;
      btn.disabled = true;
      try {
        const res = await window.FastilieAPI.post('/api/ai-sync.php', { action: 'rollback', snapshot_id: snapId });
        if (!res || !res.ok) showNotice(res?.message || 'بازگردانی ناموفق بود.', 'error');
        else showNotice(res.message || 'نسخه قبلی با موفقیت بازگردانی شد.', 'ok');
      } catch (e) {
        showNotice(e?.message || 'خطا در بازگردانی اسنپ‌شات.', 'error');
      } finally {
        btn.disabled = false;
      }
    });
  }
})();
