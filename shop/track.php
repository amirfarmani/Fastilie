<?php
declare(strict_types=1);
/**
 * Default Overridable Guest Order Tracking Page (/track).
 * Features visual 4-stage order progress timeline & Soft Router (fi:navigated) compatibility.
 * صفحه پیگیری سفارش مهمان با تایم‌لاین وضعیت سفارش و سازگاری با روتر نرم.
 */
require dirname(__DIR__) . '/core.php';
fi_require_module_enabled('shop', 'public', FASTILIE_ROOT);
require_once __DIR__ . '/store-layout.php';

$extraCss = <<<'CSS'
  .tr-card{max-width:620px;margin:8px auto 0}
  .tr-tl{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin:16px 0 18px;position:relative}
  .tr-step{text-align:center;font-size:11.5px;font-weight:700;color:var(--st-muted);display:flex;flex-direction:column;align-items:center;gap:6px}
  .tr-dot{width:28px;height:28px;border-radius:999px;display:grid;place-items:center;background:var(--st-card);border:2px solid var(--st-bd);font-size:12px;font-weight:800;color:var(--st-muted)}
  .tr-step.done{color:var(--st-ok)}.tr-step.done .tr-dot{background:var(--st-ok-bg);border-color:var(--st-ok);color:var(--st-ok)}
  .tr-step.now{color:var(--st-pri)}.tr-step.now .tr-dot{background:var(--st-pri);border-color:var(--st-pri);color:#fff}
  @media(max-width:520px){.tr-tl{grid-template-columns:repeat(2,1fr)}}
CSS;

fi_store_head('پیگیری سفارش', 'مشاهده وضعیت سفارش و کد رهگیری پستی با شماره سفارش و موبایل', 'track', $extraCss);
fi_store_breadcrumb([['label' => 'خانه', 'url' => '/'], ['label' => 'فروشگاه', 'url' => '/shop'], ['label' => 'پیگیری سفارش', 'url' => '']]);
?>
<section class="st-card tr-card">
  <h1 style="margin:0 0 6px;font-size:20px;font-weight:800">پیگیری وضعیت سفارش</h1>
  <p style="margin:0 0 18px;font-size:13px;color:var(--st-muted)">شماره سفارش و شماره موبایل ثبت‌شده هنگام خرید را وارد کنید.</p>
  <div id="trNotice" class="st-notice" role="status" aria-live="polite"></div>

  <form id="trackForm">
    <div class="st-grid-2">
      <label class="st-field"><span>شماره سفارش *</span><input type="text" name="order_number" class="st-input" dir="ltr" required placeholder="FI-20260101-1234"></label>
      <label class="st-field"><span>شماره موبایل *</span><input type="tel" name="customer_mobile" class="st-input" dir="ltr" required placeholder="09123456789"></label>
    </div>
    <button type="submit" class="st-btn pri lg" style="width:100%">بررسی وضعیت سفارش</button>
  </form>

  <div id="trResult" style="margin-top:20px;display:none"></div>
</section>

<script>
(() => {
  const initTrackPage = () => {
    const form = document.getElementById('trackForm');
    if (!form || form.dataset.fiInit === '1') return;
    form.dataset.fiInit = '1';
    const store = window.FastilieStore;
    if (!store) return;
    const { esc, fmt, toFa, api } = store;
    const statusFa = { pending:'ثبت‌شده', processing:'در حال آماده‌سازی', shipped:'ارسال‌شده', completed:'تحویل‌شده', cancelled:'لغوشده', refunded:'مستردشده' };
    const payFa = { pending:'پرداخت‌نشده', awaiting_verification:'در انتظار تأیید فیش', paid:'پرداخت‌شده', failed:'ناموفق', refunded:'مستردشده' };
    const stages = [
      { key: 'pending', label: 'ثبت سفارش' },
      { key: 'processing', label: 'آماده‌سازی' },
      { key: 'shipped', label: 'ارسال به پست' },
      { key: 'completed', label: 'تحویل‌شده' }
    ];
    const notice = document.getElementById('trNotice');
    const resEl = document.getElementById('trResult');

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      notice.className = 'st-notice';
      resEl.style.display = 'none';
      const fd = new FormData(e.target);
      try {
        const j = await api({ action: 'track_order', order_number: fd.get('order_number'), customer_mobile: fd.get('customer_mobile') });
        if (!j.order) throw new Error(j.message || 'سفارشی با این مشخصات یافت نشد.');
        const o = j.order;
        const activeIdx = stages.findIndex((s) => s.key === o.order_status);
        const tlHtml = activeIdx >= 0 ? `<div class="tr-tl">${stages.map((st, idx) => {
          const cls = idx < activeIdx ? 'done' : (idx === activeIdx ? 'now' : '');
          const mark = idx < activeIdx ? '✓' : toFa(idx + 1);
          return `<div class="tr-step ${cls}"><span class="tr-dot">${mark}</span><span>${st.label}</span></div>`;
        }).join('')}</div>` : '';
        const itemsHtml = (o.items || []).map((it) => `<div style="display:flex;justify-content:space-between;padding:7px 0;border-bottom:1px dashed var(--st-bd);font-size:13px"><span>${esc(it.title)} × ${toFa(it.qty)}</span><b>${fmt(it.line_total || (it.unit_price * it.qty))}</b></div>`).join('');
        resEl.innerHTML = `<div style="border:1px solid var(--st-bd);border-radius:12px;padding:18px;background:var(--st-alt)">
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:8px">
            <b style="font-size:15px">سفارش #${esc(o.order_number)}</b>
            <div style="display:flex;gap:6px">
              <span class="st-badge ok">${esc(statusFa[o.order_status] || o.order_status)}</span>
              <span class="st-badge">${esc(payFa[o.payment_status] || o.payment_status)}</span>
            </div>
          </div>
          ${tlHtml}
          ${o.tracking_code ? `<div style="padding:10px 12px;border-radius:9px;background:var(--st-ok-bg);color:var(--st-ok);font-size:13px;font-weight:700;margin-bottom:12px">کد رهگیری پستی: <span dir="ltr">${esc(o.tracking_code)}</span></div>` : ''}
          ${itemsHtml}
          <div style="display:flex;justify-content:space-between;padding-top:10px;font-weight:800;font-size:15px;color:var(--st-text)"><span>مبلغ کل سفارش</span><span>${fmt(o.total)}</span></div>
        </div>`;
        resEl.style.display = 'block';
      } catch (err) {
        notice.textContent = err.message;
        notice.className = 'st-notice err';
      }
    });
  };

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initTrackPage);
  else initTrackPage();
  document.addEventListener('fi:navigated', initTrackPage);
})();
</script>
<?php fi_store_foot(); ?>
