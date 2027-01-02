(() => {
  'use strict';

  const CHECKLIST_KEY = 'fi_wpm_golive_checklist_v2';
  const CHECKLIST_ITEMS = [
    { id: 'merchant', label: 'تنظیم کلید مرچنت درگاه پرداخت بانکی' },
    { id: 'otp', label: 'تست ورود پیامکی (کد یکبارمصرف) با یک شماره مشتری مهاجرت‌شده' },
    { id: 'pages', label: 'بررسی چند صفحه محصول و مقاله' },
    { id: 'delta', label: 'اجرای «همگام‌سازی تغییرات جدید» پیش از تغییر دامنه' },
  ];
  const CLONER_TEXT = 'دیتای فروشگاه، وبلاگ، مشتریان و سئو کامل منتقل شد. برای انتقال دقیق ظاهر و صفحات طراحی‌شده (مثل صفحه اصلی المنتور) بدون دردسر، پیشنهاد می‌کنیم از ابزار «کلون‌ساز فستی‌لای» (نسخه ویندوز یا افزونه کروم) استفاده کرده و بسته فشرده آن را در بخش «قالب و صفحات سایت» آپلود کنید.';

  let activeTabSwitcher = null;
  let latestDeltaHistory = [];

  function fmtFa(n) {
    return Number(n || 0).toLocaleString('fa-IR');
  }

  function fmtJalali(iso) {
    if (!iso) return '—';
    try {
      const d = new Date(iso);
      if (Number.isNaN(d.getTime())) return iso;
      return new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
        year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit',
      }).format(d);
    } catch (_) {
      return iso;
    }
  }

  function el(tag, cls, text) {
    const node = document.createElement(tag);
    if (cls) node.className = cls;
    if (text !== undefined && text !== null) node.textContent = String(text);
    return node;
  }

  function loadChecklistState() {
    try {
      const raw = localStorage.getItem(CHECKLIST_KEY);
      const parsed = raw ? JSON.parse(raw) : {};
      return parsed && typeof parsed === 'object' ? parsed : {};
    } catch (_) {
      return {};
    }
  }

  function saveChecklistState(map) {
    try { localStorage.setItem(CHECKLIST_KEY, JSON.stringify(map)); } catch (_) {}
  }

  function countChecklistDone(map) {
    return CHECKLIST_ITEMS.reduce((sum, item) => sum + (map[item.id] ? 1 : 0), 0);
  }

  function renderCurrencyBanner(manifest) {
    const box = document.getElementById('wpmCurrencyBanner');
    const cb = document.getElementById('wpmConvertCurrency');
    const lbl = document.getElementById('wpmCurrencyBannerText');
    if (!box || !cb || !lbl) return;
    const info = manifest && manifest.currency_info ? manifest.currency_info : null;
    if (info && info.mismatch && info.banner_text) {
      lbl.textContent = info.banner_text;
      cb.checked = true;
      box.hidden = false;
    } else {
      cb.checked = false;
      box.hidden = true;
    }
  }

  function renderReconciliationCard(rep) {
    const card = el('div', 'wpm-v2-card');
    card.appendChild(el('h3', 'wpm-v2-title', 'تطبیق خودکار تعداد داده‌ها (وردپرس در برابر مقصد زنده فستی‌لای)'));
    const rec = rep.reconciliation || null;
    if (rec) {
      const sum = el('p', 'wpm-muted', rec.all_matched
        ? `تطبیق کامل: ${fmtFa(rec.total_live_verified)} از ${fmtFa(rec.total_source)} رکورد در دیتابیس/فایل‌های زنده فستی‌لای تأیید شد.`
        : `هشدار: ${fmtFa(rec.mismatch_count)} بخش دارای اختلاف تعداد یا خطا است (${fmtFa(rec.total_live_verified)} از ${fmtFa(rec.total_source)} تأییدشده).`);
      card.appendChild(sum);
    }
    const wrap = el('div', 'wpm-table-wrap');
    const tbl = el('table', 'wpm-table');
    const thead = el('thead');
    const htr = el('tr');
    ['بخش', 'تعداد در وردپرس', 'تأییدشده در فستی‌لای', 'وضعیت'].forEach((t) => htr.appendChild(el('th', '', t)));
    thead.appendChild(htr);

    const tbody = el('tbody');
    if (rec && Array.isArray(rec.rows) && rec.rows.length) {
      rec.rows.forEach((row) => {
        const tr = el('tr');
        tr.appendChild(el('td', '', row.label || row.entity));
        tr.appendChild(el('td', '', fmtFa(row.source_count)));
        tr.appendChild(el('td', '', fmtFa(row.live_verified_count)));
        const tdSt = el('td');
        const isOk = row.status === 'matched';
        const stLabel = row.status === 'matched' ? 'تطبیق کامل'
          : (row.status === 'module_disabled' ? 'ماژول خاموش'
            : (row.status === 'not_selected' ? 'انتخاب‌نشده' : (row.note || 'اختلاف / خطا')));
        tdSt.appendChild(el('span', 'wpm-status-badge ' + (isOk ? 'ok' : 'warn'), stLabel));
        tr.appendChild(tdSt);
        tbody.appendChild(tr);
      });
    } else {
      const src = rep.source_counts || {};
      const stats = rep.stats || {};
      [['products', 'محصولات'], ['orders', 'سفارش‌ها'], ['customers', 'مشتریان'], ['posts', 'نوشته‌ها'], ['forms', 'فرم‌ها'], ['redirects', 'ریدایرکت‌ها']].forEach(([key, label]) => {
        const srcCnt = Number(src[key] || 0);
        const st = stats[key] || {};
        const impCnt = Number(st.created || 0) + Number(st.updated || 0) + Number(st.skipped || 0);
        const failCnt = Number(st.failed || 0);
        const matched = failCnt === 0 && (srcCnt === 0 || impCnt >= srcCnt);
        const tr = el('tr');
        tr.appendChild(el('td', '', label));
        tr.appendChild(el('td', '', fmtFa(srcCnt)));
        tr.appendChild(el('td', '', fmtFa(impCnt)));
        const tdSt = el('td');
        tdSt.appendChild(el('span', 'wpm-status-badge ' + (matched ? 'ok' : 'warn'), matched ? 'تطبیق کامل' : `${fmtFa(failCnt)} خطا / ناقص`));
        tr.appendChild(tdSt);
        tbody.appendChild(tr);
      });
    }

    const rwTr = el('tr');
    rwTr.appendChild(el('td', '', 'لینک‌های داخلی بازنویسی‌شده'));
    rwTr.appendChild(el('td', '', '—'));
    rwTr.appendChild(el('td', '', fmtFa(rep.rewritten_links_count || 0)));
    const rwTd = el('td');
    rwTd.appendChild(el('span', 'wpm-status-badge ok', 'بازنویسی خودکار'));
    rwTr.appendChild(rwTd);
    tbody.appendChild(rwTr);

    tbl.append(thead, tbody);
    wrap.appendChild(tbl);
    card.appendChild(wrap);
    return card;
  }

  function renderUrlAuditBody(out, audit) {
    out.textContent = '';
    if (!audit || !audit.total) {
      out.appendChild(el('p', 'wpm-muted', 'آدرس قدیمی ثبت‌شده‌ای برای بررسی یافت نشد.'));
      return;
    }
    const summaryText = `بررسی کامل ${fmtFa(audit.total)} آدرس قدیمی: ${fmtFa(audit.same_url_count)} همان آدرس فعال (۲۰۰)، ${fmtFa(audit.redirect_301_count)} تغییرمسیر ۳۰۱ معتبر`
      + (audit.draft_count ? `، ${fmtFa(audit.draft_count)} پیش‌نویس` : '')
      + `، ${fmtFa(audit.broken_count)} آدرس مشکل‌دار.`;
    out.appendChild(el('p', 'wpm-verify-summary', summaryText));

    const list = el('ul', 'wpm-verify-list');
    const items = Array.isArray(audit.items) ? audit.items.slice(0, 60) : [];
    const statusText = {
      same_url: 'همان آدرس (۲۰۰)',
      redirect_301: 'تغییرمسیر ۳۰۱ سالم',
      draft: 'پیش‌نویس',
      missing_404: '۴۰۴ گمشده',
      broken_target: 'مقصد ۴۰۴',
      redirect_loop: 'حلقه تغییرمسیر',
      redirect_chain: 'زنجیره طولانی',
      redirect_302: '۳۰۲ به‌جای ۳۰۱',
    };
    items.forEach((r) => {
      const li = el('li', 'wpm-verify-item');
      const arrow = r.resolved_to && r.resolved_to !== r.url ? ` → ${r.resolved_to}` : '';
      li.appendChild(el('span', 'wpm-verify-path', `${r.url}${arrow}`));
      li.appendChild(el('span', 'wpm-status-badge ' + (r.ok ? 'ok' : 'warn'), r.issue || statusText[r.status] || r.status));
      list.appendChild(li);
    });
    out.appendChild(list);
    if (audit.total > items.length) {
      out.appendChild(el('p', 'wpm-muted', `نمایش ${fmtFa(items.length)} مورد اول (موارد خطادار در ابتدا) — فهرست کامل در فایل گزارش قابل دانلود موجود است.`));
    }
  }

  function renderRedirectVerifyCard(ctx, rep) {
    const card = el('div', 'wpm-v2-card');
    card.appendChild(el('h3', 'wpm-v2-title', 'بررسی خودکار همه‌ی آدرس‌های قدیمی (همان آدرس یا تغییرمسیر ۳۰۱)'));
    card.appendChild(el('p', 'wpm-muted', 'تأیید خودکار تمام آدرس‌های محصولات، نوشته‌ها، برگه‌ها و قوانین تغییرمسیر سایت مبدا برای جلوگیری از افت سئو و خطای ۴۰۴.'));
    const actions = el('div', 'wpm-actions-row');
    const btn = el('button', 'fi-btn fi-btn--secondary wpm-pill-btn wpm-btn-white', 'بررسی مجدد همه‌ی آدرس‌های قدیمی');
    btn.type = 'button';
    btn.id = 'wpmVerifyRedirectsBtn';
    actions.appendChild(btn);
    const out = el('div', 'wpm-verify-out');
    card.append(actions, out);
    if (rep && rep.url_audit) renderUrlAuditBody(out, rep.url_audit);

    btn.addEventListener('click', async () => {
      btn.disabled = true;
      const orig = btn.textContent;
      btn.textContent = 'در حال بررسی آدرس‌های قدیمی...';
      try {
        const data = await ctx.postJson({ action: 'verify_redirects', job_id: (rep && rep.job_id) || '', limit: 20 });
        if (data.url_audit) {
          renderUrlAuditBody(out, data.url_audit);
        } else if (!data.results || !data.results.length) {
          out.textContent = '';
          out.appendChild(el('p', 'wpm-muted', 'هنوز هیچ قانون تغییرمسیری در سئوی فستی‌لای ثبت نشده است.'));
        } else {
          out.textContent = '';
          out.appendChild(el('p', 'wpm-verify-summary', `${fmtFa(data.passed)} از ${fmtFa(data.tested)} تغییرمسیر بدون خطا و حلقه تأیید شد.`));
          const list = el('ul', 'wpm-verify-list');
          data.results.forEach((r) => {
            const li = el('li', 'wpm-verify-item');
            li.append(el('span', 'wpm-verify-path', `${r.from} → ${r.to} (${r.code})`), el('span', 'wpm-status-badge ' + (r.ok ? 'ok' : 'warn'), r.ok ? 'سالم' : (r.issue || 'خطا')));
            list.appendChild(li);
          });
          out.appendChild(list);
        }
      } catch (err) {
        out.textContent = '';
        out.appendChild(el('p', 'wpm-alert error', err.message || 'خطا در بررسی آدرس‌ها'));
      } finally {
        btn.disabled = false;
        btn.textContent = orig;
      }
    });
    return card;
  }

  function renderGoLiveCard(onProgressChange) {
    const card = el('div', 'wpm-v2-card');
    card.appendChild(el('h3', 'wpm-v2-title', 'چک‌لیست آماده انتقال دامنه'));
    const saved = loadChecklistState();
    const list = el('div', 'wpm-golive-list');
    CHECKLIST_ITEMS.forEach((item) => {
      const lbl = el('label', 'wpm-golive-item');
      const cb = document.createElement('input');
      cb.type = 'checkbox';
      cb.checked = !!saved[item.id];
      cb.addEventListener('change', () => {
        saved[item.id] = cb.checked;
        saveChecklistState(saved);
        if (typeof onProgressChange === 'function') {
          onProgressChange(countChecklistDone(saved), CHECKLIST_ITEMS.length);
        }
      });
      lbl.append(cb, el('span', '', item.label));
      list.appendChild(lbl);
    });
    const callout = el('div', 'wpm-cloner-callout');
    callout.appendChild(el('strong', '', 'پیشنهاد انتقال ظاهر و صفحات المنتور با کلون‌ساز فستی‌لای'));
    callout.appendChild(el('p', '', CLONER_TEXT));
    card.append(list, callout);
    return card;
  }

  function renderDeltaTabCard(ctx) {
    const card = el('div', 'wpm-v2-card');
    card.appendChild(el('h3', 'wpm-v2-title', 'همگام‌سازی تغییرات جدید سایت قدیمی'));
    const topCard = document.getElementById('wpmDeltaCard');
    const siteUrl = topCard ? (topCard.dataset.siteUrl || '') : '';
    const lastSynced = topCard ? (topCard.dataset.lastSynced || '') : '';
    if (!siteUrl || !lastSynced) {
      card.appendChild(el('p', 'wpm-muted', 'اگر پیش از تغییر دامنه، سفارش یا نوشته جدیدی در وردپرس ثبت شد، پس از اتصال مستقیم به سایت قدیمی می‌توانید تنها تغییرات جدید را همگام‌سازی کنید.'));
      return card;
    }
    card.appendChild(el('p', 'wpm-muted', `سایت مبدأ: ${siteUrl} • آخرین همگام‌سازی: ${fmtJalali(lastSynced)}`));
    const bar = el('div', 'wpm-delta-tab-bar');
    const tokInput = document.createElement('input');
    tokInput.type = 'password';
    tokInput.className = 'fi-input wpm-pill-input';
    tokInput.placeholder = 'کلید اتصال (در صورت نیاز به احراز مجدد)';
    tokInput.dir = 'ltr';
    tokInput.autocomplete = 'off';
    const btn = el('button', 'fi-btn fi-btn--primary wpm-pill-btn', 'دریافت تغییرات جدید');
    btn.type = 'button';
    btn.addEventListener('click', () => {
      const topTok = document.getElementById('wpmDeltaToken');
      const topBtn = document.getElementById('wpmDeltaBtn');
      if (topTok && tokInput.value.trim()) topTok.value = tokInput.value.trim();
      if (topBtn) topBtn.click();
    });
    bar.append(tokInput, btn);
    card.appendChild(bar);

    const histWrap = el('div', 'wpm-table-wrap wpm-delta-history-wrap');
    const tbl = el('table', 'wpm-table');
    const thead = el('thead');
    const htr = el('tr');
    ['زمان اجرا', 'دامنه تغییرات', 'تعداد موارد همگام‌شده', 'وضعیت'].forEach((t) => htr.appendChild(el('th', '', t)));
    thead.appendChild(htr);
    const tbody = el('tbody');
    if (!latestDeltaHistory.length) {
      const tr = el('tr');
      const td = el('td', 'wpm-muted', 'هنوز همگام‌سازی افزایشی ثبت نشده است.');
      td.colSpan = 4;
      tr.appendChild(td);
      tbody.appendChild(tr);
    } else {
      latestDeltaHistory.forEach((row) => {
        const tr = el('tr');
        tr.appendChild(el('td', '', fmtJalali(row.completed_at || row.started_at || '')));
        tr.appendChild(el('td', '', row.scope || 'محصولات، سفارش‌ها، مشتریان و نوشته‌ها'));
        tr.appendChild(el('td', '', `${fmtFa(row.synced_count || 0)} مورد`));
        const tdSt = el('td');
        const st = String(row.status || 'completed');
        const ok = st === 'completed' && Number(row.failed_count || 0) === 0;
        const lbl = st === 'running' ? 'در حال اجرا' : (st === 'error' ? 'خطا' : (ok ? 'موفق' : `موفق (${fmtFa(row.failed_count)} خطا)`));
        tdSt.appendChild(el('span', 'wpm-status-badge ' + (ok ? 'ok' : 'warn'), lbl));
        tr.appendChild(tdSt);
        tbody.appendChild(tr);
      });
    }
    tbl.append(thead, tbody);
    histWrap.appendChild(tbl);
    card.appendChild(histWrap);
    return card;
  }

  async function initDeltaSync(ctx) {
    const card = document.getElementById('wpmDeltaCard');
    const metaEl = document.getElementById('wpmDeltaMeta');
    const tokenEl = document.getElementById('wpmDeltaToken');
    const btn = document.getElementById('wpmDeltaBtn');
    if (!card || !metaEl || !btn) return;
    try {
      const res = await fetch(`${ctx.apiUrl}?action=sync_state`);
      const data = await res.json().catch(() => null);
      latestDeltaHistory = (data && data.ok && Array.isArray(data.delta_history)) ? data.delta_history : [];
      const latest = data && data.ok ? (data.latest_rest || data.latest) : null;
      if (!latest || !latest.source_site_url || !latest.last_synced_at) {
        card.hidden = true;
        return;
      }
      metaEl.textContent = `سایت مبدأ: ${latest.source_site_url} • آخرین همگام‌سازی: ${fmtJalali(latest.last_synced_at)}`;
      card.dataset.siteUrl = latest.source_site_url;
      card.dataset.lastSynced = latest.last_synced_at;
      card.hidden = false;

      if (!btn.dataset.bound) {
        btn.dataset.bound = '1';
        btn.addEventListener('click', async () => {
          const restToken = (tokenEl && tokenEl.value.trim()) || (document.getElementById('wpmRestToken') || {}).value || '';
          btn.disabled = true;
          const orig = btn.textContent;
          btn.textContent = 'در حال بررسی تغییرات جدید...';
          try {
            const resp = await ctx.postJson({
              action: 'delta_sync',
              site_url: card.dataset.siteUrl,
              token: restToken.trim(),
              updated_after: card.dataset.lastSynced,
            });
            ctx.onDeltaReady(resp);
          } catch (err) {
            ctx.showAlert(err.message || 'همگام‌سازی تغییرات جدید ناموفق بود.');
          } finally {
            btn.disabled = false;
            btn.textContent = orig;
          }
        });
      }
    } catch (_) {}
  }

  function renderBlogUrlChoiceCard(ctx, rep) {
    const info = rep && rep.blog_url_analysis;
    if (!info || !info.imported_posts_count) return null;
    const base = info.blog_base || 'blog';
    const modeMeta = {
      prefix: { label: `کوتاه با پیشوند وبلاگ — /${base}/نام-مقاله/ (پیشنهادی)`, short: `/${base}/نام-مقاله/` },
      root: { label: `مستقیم روی دامنه اصلی (بدون /${base}/) — /نام-مقاله/`, short: '/نام-مقاله/' },
      category: { label: `همراه با نام دسته‌بندی — /${base}/دسته‌بندی/نام-مقاله/`, short: `/${base}/دسته‌بندی/نام-مقاله/` },
    };
    const detected = modeMeta[info.detected_mode] ? info.detected_mode : 'prefix';
    const current = modeMeta[info.current_mode] ? info.current_mode : 'prefix';

    const card = el('div', 'wpm-v2-card');
    card.appendChild(el('h3', 'wpm-v2-title', 'تنظیم ساختار لینک مقالات وبلاگ (اختیاری)'));
    const intro = el(
      'p',
      'wpm-muted',
      `${fmtFa(info.imported_posts_count)} مقاله منتقل شد. الگوی لینک شناسایی‌شده در وردپرس شما: ${modeMeta[detected].short}`
      + (info.sample_old_url ? ` (نمونه: ${info.sample_old_url})` : '')
      + ' — می‌توانید دقیقاً همین ساختار قبلی را بدون نیاز به ریدایرکت حفظ کنید یا ساختار جدیدی انتخاب کنید.'
    );
    card.appendChild(intro);

    const quickRow = el('div', 'wpm-actions-row');
    const keepBtn = el('button', 'fi-btn fi-btn--primary wpm-pill-btn', `حفظ دقیق ساختار لینک قبلی (${modeMeta[detected].short}) — بدون ریدایرکت`);
    keepBtn.type = 'button';
    quickRow.appendChild(keepBtn);
    card.appendChild(quickRow);

    const formBox = el('div', 'wpm-url-choice-box');
    formBox.style.cssText = 'margin-top:12px;padding:14px 16px;border:1px solid var(--fi-border,#e5e7eb);border-radius:16px;display:flex;flex-direction:column;gap:10px;';
    formBox.appendChild(el('strong', '', 'یا انتخاب ساختار لینک جدید در فستی‌لای:'));

    const select = document.createElement('select');
    select.className = 'fi-select';
    select.id = 'wpmBlogPermalinkMode';
    ['prefix', 'root', 'category'].forEach((m) => {
      const opt = document.createElement('option');
      opt.value = m;
      opt.textContent = modeMeta[m].label;
      if (m === current) opt.selected = true;
      select.appendChild(opt);
    });
    formBox.appendChild(select);

    const redirWrap = el('label', 'wpm-golive-item');
    const redirCb = document.createElement('input');
    redirCb.type = 'checkbox';
    redirCb.id = 'wpmBlogEnableRedirects';
    redirCb.checked = (select.value !== detected);
    const redirTxt = el('span', '', 'فعال‌سازی تغییرمسیر ۳۰۱ فقط برای مقالات منتقل‌شده (برای جلوگیری از ۴۰۴ شدن لینک‌های قدیمی در گوگل)');
    redirWrap.append(redirCb, redirTxt);
    const syncRedirVis = () => {
      const changed = select.value !== detected;
      redirWrap.hidden = !changed;
      if (!changed) redirCb.checked = false;
    };
    syncRedirVis();
    select.addEventListener('change', syncRedirVis);
    formBox.appendChild(redirWrap);

    const applyRow = el('div', 'wpm-actions-row');
    const applyBtn = el('button', 'fi-btn fi-btn--secondary wpm-pill-btn wpm-btn-white', 'اعمال ساختار لینک انتخاب‌شده');
    applyBtn.type = 'button';
    applyRow.appendChild(applyBtn);
    formBox.appendChild(applyRow);

    const statusOut = el('div', 'wpm-verify-out');
    card.append(formBox, statusOut);

    const runApply = async (targetMode, withRedirects, btnEl) => {
      keepBtn.disabled = true;
      applyBtn.disabled = true;
      const orig = btnEl.textContent;
      btnEl.textContent = 'در حال اعمال و بازسازی وبلاگ...';
      try {
        const res = await ctx.postJson({
          action: 'apply_blog_url_structure',
          job_id: (rep && rep.job_id) || '',
          mode: targetMode,
          enable_redirects: !!withRedirects,
        });
        select.value = targetMode;
        syncRedirVis();
        statusOut.textContent = '';
        statusOut.appendChild(el('p', 'wpm-alert ok', res.message || 'ساختار لینک وبلاگ اعمال شد.'));
      } catch (err) {
        statusOut.textContent = '';
        statusOut.appendChild(el('p', 'wpm-alert error', err.message || 'خطا در اعمال ساختار لینک وبلاگ'));
      } finally {
        keepBtn.disabled = false;
        applyBtn.disabled = false;
        btnEl.textContent = orig;
      }
    };

    keepBtn.addEventListener('click', () => runApply(detected, false, keepBtn));
    applyBtn.addEventListener('click', () => runApply(select.value, redirCb.checked && select.value !== detected, applyBtn));
    return card;
  }

  window.FastilieWpmV2 = {
    renderCurrencyBanner,
    initDeltaSync,
    switchStep4Tab(targetKey) {
      if (typeof activeTabSwitcher === 'function') {
        activeTabSwitcher(targetKey);
      }
    },
    renderStep4Cards(container, rep, ctx) {
      if (!container) return;
      const elSection = document.getElementById('wpmFinalElSection');
      const panel4 = container.closest('.wpm-panel');
      if (elSection && container.contains(elSection) && panel4) {
        panel4.appendChild(elSection);
      }
      container.textContent = '';

      const rec = (rep && rep.reconciliation) || {};
      const audit = (rep && rep.url_audit) || {};
      const recRowsCount = Array.isArray(rec.rows) ? rec.rows.length : Object.keys((rep && rep.stats) || {}).length;
      const savedChecklist = loadChecklistState();
      const doneChecklist = countChecklistDone(savedChecklist);

      const tabsDef = [
        {
          key: 'summary',
          label: 'خلاصه و تطبیق داده‌ها',
          badge: recRowsCount > 0 ? fmtFa(recRowsCount) : '',
          warn: Number(rec.mismatch_count || 0) > 0,
        },
        {
          key: 'urls',
          label: 'آدرس‌های قدیمی و ۴۰۴',
          badge: Number(audit.broken_count || 0) > 0 ? fmtFa(audit.broken_count) : (Number(audit.total || 0) > 0 ? fmtFa(audit.total) : ''),
          warn: Number(audit.broken_count || 0) > 0,
        },
        {
          key: 'delta',
          label: 'همگام‌سازی تغییرات جدید',
          badge: '',
          warn: false,
        },
        {
          key: 'golive',
          label: 'چک‌لیست انتقال دامنه',
          badge: `${fmtFa(doneChecklist)} از ${fmtFa(CHECKLIST_ITEMS.length)}`,
          warn: false,
        },
      ];

      const tabsWrap = el('div', 'wpm-v2-tabs-wrap');
      const tabBar = el('div', 'wpm-tabs');
      tabBar.setAttribute('role', 'tablist');
      const panesWrap = el('div', 'wpm-v2-panes-wrap');
      const panes = {};
      let goliveBadgeEl = null;

      tabsDef.forEach((t, idx) => {
        const btn = el('button', 'wpm-tab' + (idx === 0 ? ' active' : ''));
        btn.type = 'button';
        btn.dataset.s4Tab = t.key;
        btn.setAttribute('role', 'tab');
        btn.setAttribute('aria-selected', idx === 0 ? 'true' : 'false');
        btn.appendChild(el('span', '', t.label));
        if (t.badge) {
          const bdg = el('span', 'wpm-tab-badge' + (t.warn ? ' wpm-tab-badge--warn' : ''), t.badge);
          if (t.key === 'golive') goliveBadgeEl = bdg;
          btn.appendChild(bdg);
        }
        tabBar.appendChild(btn);

        const pane = el('div', 'wpm-s4-pane' + (idx === 0 ? ' active' : ''));
        pane.dataset.s4Pane = t.key;
        panes[t.key] = pane;
      });
      tabsWrap.appendChild(tabBar);

      // Tab 1: Summary & Reconciliation (+ Elementor pages if present)
      panes.summary.appendChild(renderReconciliationCard(rep));
      if (elSection && !elSection.hidden) {
        panes.summary.appendChild(elSection);
      }

      // Tab 2: Blog URL Structure + Redirect/404 Audit
      const blogUrlCard = renderBlogUrlChoiceCard(ctx, rep);
      if (blogUrlCard) panes.urls.appendChild(blogUrlCard);
      panes.urls.appendChild(renderRedirectVerifyCard(ctx, rep));

      // Tab 3: Incremental Sync (wide pill input + black pill button)
      panes.delta.appendChild(renderDeltaTabCard(ctx));

      // Tab 4: Go-Live Checklist with live badge sync
      panes.golive.appendChild(renderGoLiveCard((done, total) => {
        if (goliveBadgeEl) goliveBadgeEl.textContent = `${fmtFa(done)} از ${fmtFa(total)}`;
      }));

      const switchTo = (target) => {
        if (!panes[target]) return;
        tabBar.querySelectorAll('[data-s4-tab]').forEach((b) => {
          const active = b.dataset.s4Tab === target;
          b.classList.toggle('active', active);
          b.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        Object.entries(panes).forEach(([k, p]) => {
          p.classList.toggle('active', k === target);
        });
      };
      activeTabSwitcher = switchTo;

      tabBar.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-s4-tab]');
        if (!btn) return;
        switchTo(btn.dataset.s4Tab);
      });

      panesWrap.append(panes.summary, panes.urls, panes.delta, panes.golive);
      container.append(tabsWrap, panesWrap);
      container.hidden = false;
    },
  };
})();
