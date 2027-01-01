<?php
declare(strict_types=1);
/**
 * Default Overridable Storefront Checkout Page (/checkout).
 * Uses PHP-side initial cart hydration (zero redundant cart GET), 3-step stepper,
 * skeleton loaders & shared window.FastilieStore helper.
 */
require dirname(__DIR__) . '/core.php';
fi_require_module_enabled('shop', 'public', FASTILIE_ROOT);
require_once __DIR__ . '/store-layout.php';
$initCart = fi_store_initial_cart(FASTILIE_ROOT);

$extraCss = <<<'CSS'
  .co-grid{display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:20px;align-items:start}
  @media(max-width:880px){.co-grid{grid-template-columns:1fr}}
  .co-opt{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:12px 14px;border:1px solid var(--st-bd);border-radius:10px;margin-bottom:8px;cursor:pointer;background:var(--st-alt);transition:all .15s}
  .co-opt:has(input:checked){border-color:var(--st-pri);background:var(--st-pri-soft)}
  .co-row{display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px dashed var(--st-bd);font-size:13.5px}
  .co-row.tot{border-bottom:0;font-size:16.5px;font-weight:800;color:var(--st-text);padding-top:12px}
CSS;

fi_store_head('تسویه‌حساب و ثبت سفارش', 'تکمیل اطلاعات ارسال و پرداخت آنلاین سفارش', 'checkout', $extraCss);
fi_store_breadcrumb([['label' => 'خانه', 'url' => '/'], ['label' => 'فروشگاه', 'url' => '/shop'], ['label' => 'سبد خرید', 'url' => '/cart'], ['label' => 'تسویه‌حساب', 'url' => '']]);
fi_store_stepper(2);
?>
<div id="coNotice" class="st-notice" role="status" aria-live="polite"></div>

<form id="coForm" class="co-grid">
  <section class="st-card">
    <h1 style="margin:0 0 14px;font-size:19px;font-weight:800">اطلاعات گیرنده و ارسال</h1>
    <div class="st-grid-2">
      <label class="st-field"><span>نام و نام خانوادگی *</span><input type="text" name="customer_name" class="st-input" required placeholder="مثلاً علی رضایی"></label>
      <label class="st-field"><span>شماره موبایل *</span><input type="tel" name="customer_mobile" class="st-input" dir="ltr" required placeholder="09123456789"></label>
    </div>
    <div class="st-grid-2">
      <label class="st-field"><span>ایمیل (اختیاری)</span><input type="email" name="customer_email" class="st-input" dir="ltr" placeholder="you@example.com"></label>
      <label class="st-field"><span>استان *</span><select name="province" id="coProvince" class="st-select" required><option value="">انتخاب استان…</option></select></label>
    </div>
    <div class="st-grid-2">
      <label class="st-field"><span>شهر *</span><input type="text" name="city" class="st-input" required placeholder="مثلاً تهران"></label>
      <label class="st-field"><span>کد پستی</span><input type="text" name="postal_code" class="st-input" dir="ltr" placeholder="1234567890"></label>
    </div>
    <label class="st-field"><span>نشانی کامل پستی *</span><textarea name="address" class="st-textarea" rows="2" required placeholder="خیابان، کوچه، پلاک، واحد"></textarea></label>
    <label class="st-field"><span>یادداشت سفارش (اختیاری)</span><input type="text" name="customer_note" class="st-input" placeholder="توضیحات تحویل یا زمان مناسب ارسال"></label>

    <h2 style="margin:18px 0 10px;font-size:15.5px;font-weight:800">روش ارسال</h2>
    <div id="coShippingBox"><div class="st-skel"></div><div class="st-skel"></div></div>

    <h2 style="margin:18px 0 10px;font-size:15.5px;font-weight:800">روش پرداخت</h2>
    <div id="coGatewayBox"><div class="st-skel"></div></div>
  </section>

  <aside class="st-card" style="position:sticky;top:72px">
    <h2 style="margin:0 0 12px;font-size:16px;font-weight:800">فاکتور نهایی</h2>
    <div id="coSummary"><div class="st-skel"></div><div class="st-skel"></div></div>
    <button type="submit" id="coSubmitBtn" class="st-btn pri lg" style="width:100%;margin-top:14px">ثبت نهایی سفارش و پرداخت</button>
    <a href="/cart" class="st-btn" style="width:100%;margin-top:8px">ویرایش سبد خرید</a>
  </aside>
</form>

<section id="coDone" class="st-card" style="display:none;max-width:640px;margin:0 auto"></section>

<div id="coMobilePaybar" class="st-mobile-paybar" aria-label="پرداخت امن موبایل">
  <div class="st-mobile-paybar-meta">
    <span class="st-mobile-paybar-lbl">مبلغ قابل پرداخت</span>
    <span class="st-mobile-paybar-amt" id="coMobileTotal">—</span>
  </div>
  <button type="button" id="coMobileSubmitBtn" class="st-mobile-paybar-btn">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
    <span>پرداخت امن</span>
  </button>
</div>

<script>
window.__FI_INIT_CART__ = <?= json_encode($initCart, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
document.addEventListener('DOMContentLoaded', () => {
  const { esc, fmt, toFa, api, toast, syncCartBadge } = window.FastilieStore;
  const notice = document.getElementById('coNotice');
  const showMsg = (m, err = false) => {
    notice.textContent = m;
    notice.className = 'st-notice ' + (err ? 'err' : 'ok');
    toast(m, err ? 'err' : 'ok');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const renderSummary = (cart) => {
    syncCartBadge(cart);
    const items = cart?.items || [];
    if (!items.length) {
      document.getElementById('coForm').style.display = 'none'; const _mb = document.getElementById('coMobilePaybar'); if (_mb) _mb.style.display = 'none';
      const done = document.getElementById('coDone');
      done.style.display = 'block';
      done.innerHTML = '<h2 style="margin-top:0">سبد خرید شما خالی است</h2><p style="color:var(--st-muted)">برای ثبت سفارش ابتدا محصولی به سبد خرید اضافه کنید.</p><a class="st-btn pri lg" href="/shop">بازگشت به فروشگاه</a>';
      return;
    }
    const rows = items.map((it) => `<div class="co-row"><span>${esc(it.title)} × ${toFa(it.qty)}</span><b>${fmt(it.line_total || (it.unit_price * it.qty))}</b></div>`).join('');
    const ship = Number(cart.shipping_cost || 0);
    const disc = Number(cart.discount || 0);
    const tax = Number(cart.tax_amount || 0);
    document.getElementById('coSummary').innerHTML = rows
      + `<div class="co-row"><span>جمع کالاها</span><b>${fmt(cart.subtotal)}</b></div>`
      + (disc > 0 ? `<div class="co-row" style="color:var(--st-ok)"><span>تخفیف</span><b>− ${fmt(disc)}</b></div>` : '')
      + `<div class="co-row"><span>هزینه ارسال</span><b>${ship > 0 ? fmt(ship) : 'رایگان / پس‌کرایه'}</b></div>`
      + (tax > 0 ? `<div class="co-row"><span>مالیات</span><b>${fmt(tax)}</b></div>` : '')
      + `<div class="co-row tot"><span>مبلغ قابل پرداخت</span><span>${fmt(cart.total)}</span></div>`;
    const mAmt = document.getElementById('coMobileTotal');
    const mBar = document.getElementById('coMobilePaybar');
    if (mAmt) mAmt.textContent = fmt(cart.total);
    if (mBar) { mBar.style.display = ''; document.body.classList.add('st-has-mobile-paybar'); }
  };

  // Immediate first-paint hydration from PHP session (zero extra GET ?action=cart)
  renderSummary(window.__FI_INIT_CART__ || {});

  fetch('/modules/shop/api.php?action=checkout_config').then((r) => r.json()).then((cfg) => {
    const provSel = document.getElementById('coProvince');
    (cfg.provinces || []).forEach((p) => { const o = document.createElement('option'); o.value = p; o.textContent = p; provSel.appendChild(o); });

    const ships = cfg.shipping_methods || [];
    const shipBox = document.getElementById('coShippingBox');
    shipBox.innerHTML = ships.length ? ships.map((s, idx) => `<label class="co-opt"><span><input type="radio" name="shipping_method_id" value="${s.id}" ${idx === 0 ? 'checked' : ''}> <b>${esc(s.title)}</b></span><span>${Number(s.base_cost || 0) > 0 ? fmt(s.base_cost) : 'رایگان'}</span></label>`).join('') : '<p style="font-size:12.5px;color:var(--st-muted)">ارسال استاندارد فروشگاه اعمال می‌شود.</p>';

    const gwNames = { zarinpal: 'پرداخت آنلاین (زرین‌پال)', zibal: 'پرداخت آنلاین (زیبال)', card_to_card: 'کارت‌به‌کارت (ثبت فیش واریزی)', cod: 'پرداخت در محل هنگام تحویل' };
    const gws = cfg.gateways || ['card_to_card'];
    document.getElementById('coGatewayBox').innerHTML = gws.map((g, idx) => `<label class="co-opt"><span><input type="radio" name="payment_method" value="${esc(g)}" ${idx === 0 ? 'checked' : ''}> <b>${esc(gwNames[g] || g)}</b></span></label>`).join('');

    shipBox.querySelectorAll('input[name="shipping_method_id"]').forEach((r) => r.addEventListener('change', async () => {
      try { const j = await api({ action: 'cart_shipping', shipping_method_id: Number(r.value) }); if (j.cart) renderSummary(j.cart); } catch (e) { showMsg(e.message, true); }
    }));
    provSel.addEventListener('change', async () => {
      try { const j = await api({ action: 'cart_province', province: provSel.value }); if (j.cart) renderSummary(j.cart); } catch (e) { showMsg(e.message, true); }
    });
  }).catch(() => showMsg('خطا در دریافت تنظیمات تسویه‌حساب', true));

  document.getElementById('coMobileSubmitBtn')?.addEventListener('click', () => {
    const f = document.getElementById('coForm');
    if (f) f.requestSubmit ? f.requestSubmit() : document.getElementById('coSubmitBtn')?.click();
  });
  document.getElementById('coForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = document.getElementById('coSubmitBtn');
    btn.disabled = true; btn.textContent = 'در حال ثبت سفارش…';
    const fd = new FormData(e.target);
    const payload = { action: 'checkout' };
    fd.forEach((v, k) => { payload[k] = v; });
    try {
      const j = await api(payload);
      if (j.payment_url) { location.href = j.payment_url; return; }
      document.getElementById('coForm').style.display = 'none'; const _mb = document.getElementById('coMobilePaybar'); if (_mb) _mb.style.display = 'none';
      const done = document.getElementById('coDone');
      done.style.display = 'block';
      done.innerHTML = `<h2 style="color:var(--st-ok);margin-top:0">سفارش شما با موفقیت ثبت شد ✓</h2>
        <p>شماره سفارش: <b dir="ltr">${esc(j.order?.order_number || '')}</b></p>
        <p style="font-size:13px;color:var(--st-muted)">${esc(j.message || 'می‌توانید وضعیت سفارش را از صفحه پیگیری سفارش یا حساب کاربری دنبال کنید.')}</p>
        <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:16px">
          <a class="st-btn pri" href="/account">مشاهده در حساب کاربری</a>
          <a class="st-btn" href="/track">پیگیری سفارش</a>
          <a class="st-btn" href="/shop">بازگشت به فروشگاه</a>
        </div>`;
    } catch (err) {
      showMsg(err.message, true);
      btn.disabled = false; btn.textContent = 'ثبت نهایی سفارش و پرداخت';
    }
  });
});
</script>
<?php fi_store_foot(); ?>
