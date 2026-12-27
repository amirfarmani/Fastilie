<?php
declare(strict_types=1);
/**
 * Default Overridable Storefront Cart Page (/cart).
 * Uses unified storefront.css, FastilieStore JS helper, 3-step stepper & skeleton loading.
 */
require dirname(__DIR__) . '/core.php';
fi_require_module_enabled('shop', 'public', FASTILIE_ROOT);
require_once __DIR__ . '/store-layout.php';
$initCart = fi_store_initial_cart(FASTILIE_ROOT);

$extraCss = <<<'CSS'
  .ct-grid{display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:20px;align-items:start}
  @media(max-width:860px){.ct-grid{grid-template-columns:1fr}}
  .ct-item{display:grid;grid-template-columns:80px minmax(0,1fr) auto;gap:16px;align-items:center;padding:16px 0;border-bottom:1px solid var(--st-bd)}
  .ct-item:last-child{border-bottom:0}
  .ct-item img{width:80px;height:80px;border-radius:12px;object-fit:cover;background:var(--st-alt);border:1px solid var(--st-bd)}
  .ct-qty{display:inline-flex;align-items:center;gap:6px;border:1px solid var(--st-bd);border-radius:10px;padding:3px;background:var(--st-alt)}
  .ct-qty button{width:30px;height:30px;border:0;border-radius:7px;background:#fff;font:inherit;font-weight:800;cursor:pointer;box-shadow:0 1px 2px rgba(0,0,0,.06)}
  .ct-qty span{min-width:26px;text-align:center;font-weight:800;font-size:13.5px}
  .ct-row{display:flex;justify-content:space-between;align-items:center;padding:9px 0;font-size:13.5px;border-bottom:1px dashed var(--st-bd)}
  .ct-row.tot{border-bottom:0;font-size:17px;font-weight:800;color:var(--st-text);padding-top:14px}
CSS;

fi_store_head('سبد خرید', 'مشاهده و مدیریت اقلام سبد خرید و اعمال کد تخفیف', 'cart', $extraCss);
fi_store_breadcrumb([['label' => 'خانه', 'url' => '/'], ['label' => 'فروشگاه', 'url' => '/shop'], ['label' => 'سبد خرید', 'url' => '']]);
fi_store_stepper(1);
?>
<div id="ctNotice" class="st-notice" role="status" aria-live="polite"></div>

<div id="ctWrap" class="ct-grid">
  <section class="st-card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
      <h1 style="margin:0;font-size:19px;font-weight:800">سبد خرید شما</h1>
      <button type="button" class="st-btn sm danger" id="ctClearBtn" style="display:none">خالی کردن سبد</button>
    </div>
    <div id="ctItems">
      <div class="st-skel lg"></div>
      <div class="st-skel lg"></div>
    </div>
  </section>

  <aside class="st-card" id="ctSummaryCard" style="position:sticky;top:72px">
    <h2 style="margin:0 0 12px;font-size:16px;font-weight:800">خلاصه سفارش</h2>
    <div id="ctSummary"><div class="st-skel"></div><div class="st-skel"></div></div>
    <form id="ctCouponForm" style="display:flex;gap:8px;margin:16px 0">
      <input type="text" id="ctCouponInp" class="st-input" placeholder="کد تخفیف دارید؟" dir="ltr">
      <button type="submit" class="st-btn">اعمال</button>
    </form>
    <a href="/checkout" id="ctCheckoutBtn" class="st-btn pri lg" style="width:100%">ادامه و تکمیل خرید ←</a>
    <a href="/shop" class="st-btn" style="width:100%;margin-top:8px">ادامه خرید از فروشگاه</a>
  </aside>
</div>

<script>
window.__FI_INIT_CART__ = <?= json_encode($initCart, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
document.addEventListener('DOMContentLoaded', () => {
  const { esc, fmt, toFa, api, toast, syncCartBadge } = window.FastilieStore;
  const notice = document.getElementById('ctNotice');
  const showMsg = (m, err = false) => {
    notice.textContent = m;
    notice.className = 'st-notice ' + (err ? 'err' : 'ok');
    toast(m, err ? 'err' : 'ok');
  };

  const render = (cart) => {
    syncCartBadge(cart);
    const items = cart?.items || [];
    const list = document.getElementById('ctItems');
    const clearBtn = document.getElementById('ctClearBtn');
    const sumEl = document.getElementById('ctSummary');
    const chkBtn = document.getElementById('ctCheckoutBtn');

    if (!items.length) {
      clearBtn.style.display = 'none';
      chkBtn.style.display = 'none';
      list.innerHTML = '<div style="text-align:center;padding:38px 12px"><p style="color:var(--st-muted);margin:0 0 16px;font-size:14.5px">سبد خرید شما در حال حاضر خالی است.</p><a class="st-btn pri lg" href="/shop">مشاهده محصولات فروشگاه</a></div>';
      sumEl.innerHTML = '<div class="ct-row tot"><span>مبلغ قابل پرداخت</span><span>۰ تومان</span></div>';
      return;
    }
    clearBtn.style.display = '';
    chkBtn.style.display = '';
    list.innerHTML = items.map((it) => {
      const pUrl = it.slug ? ('/product/' + encodeURIComponent(it.slug) + '/') : '/shop';
      const img = it.image ? `<img src="${esc(it.image)}" alt="">` : `<div style="width:80px;height:80px;border-radius:12px;background:var(--st-alt);border:1px solid var(--st-bd);display:grid;place-items:center;font-size:11px;color:var(--st-muted)">تصویر</div>`;
      return `<div class="ct-item">
        <a href="${pUrl}">${img}</a>
        <div>
          <a href="${pUrl}" style="font-weight:800;color:var(--st-text);font-size:14.5px">${esc(it.title)}</a>
          ${it.variant_label ? `<div style="font-size:12px;color:var(--st-muted);margin-top:2px">${esc(it.variant_label)}</div>` : ''}
          <div style="font-size:13.5px;color:var(--st-pri);font-weight:800;margin-top:6px">${fmt(it.unit_price)}</div>
        </div>
        <div style="display:flex;flex-direction:column;align-items:flex-end;gap:8px">
          <div class="ct-qty">
            <button type="button" data-q="-1" data-pid="${it.product_id}" data-vid="${it.variant_id || ''}">−</button>
            <span>${toFa(it.qty)}</span>
            <button type="button" data-q="1" data-pid="${it.product_id}" data-vid="${it.variant_id || ''}">+</button>
          </div>
          <button type="button" class="st-btn sm danger" data-rm="1" data-pid="${it.product_id}" data-vid="${it.variant_id || ''}">حذف</button>
        </div>
      </div>`;
    }).join('');

    list.querySelectorAll('[data-q]').forEach((b) => b.addEventListener('click', async () => {
      const cur = items.find((x) => String(x.product_id) === b.dataset.pid && String(x.variant_id || '') === b.dataset.vid);
      const next = (cur ? Number(cur.qty) : 1) + Number(b.dataset.q);
      try {
        const j = await api(next <= 0
          ? { action: 'cart_remove', product_id: Number(b.dataset.pid), variant_id: b.dataset.vid || null }
          : { action: 'cart_update', product_id: Number(b.dataset.pid), variant_id: b.dataset.vid || null, qty: next });
        render(j.cart);
      } catch (err) { showMsg(err.message, true); }
    }));

    list.querySelectorAll('[data-rm]').forEach((b) => b.addEventListener('click', async () => {
      try {
        const j = await api({ action: 'cart_remove', product_id: Number(b.dataset.pid), variant_id: b.dataset.vid || null });
        render(j.cart);
      } catch (err) { showMsg(err.message, true); }
    }));

    const sub = Number(cart.subtotal || 0);
    const disc = Number(cart.discount || 0);
    const tot = Number(cart.total ?? Math.max(0, sub - disc));
    sumEl.innerHTML = `<div class="ct-row"><span>جمع کل کالاها</span><b>${fmt(sub)}</b></div>`
      + (disc > 0 ? `<div class="ct-row" style="color:var(--st-ok)"><span>تخفیف (${esc(cart.coupon_code || '')})</span><b>− ${fmt(disc)}</b></div>` : '')
      + `<div class="ct-row tot"><span>جمع فعلی</span><span>${fmt(tot)}</span></div>`;
  };

  document.getElementById('ctClearBtn')?.addEventListener('click', async () => {
    try { const j = await api({ action: 'cart_clear' }); render(j.cart); showMsg('سبد خرید خالی شد.'); }
    catch (err) { showMsg(err.message, true); }
  });

  document.getElementById('ctCouponForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const code = document.getElementById('ctCouponInp').value.trim();
    if (!code) return;
    try { const j = await api({ action: 'cart_coupon', code }); render(j.cart); showMsg('کد تخفیف با موفقیت اعمال شد.'); }
    catch (err) { showMsg(err.message, true); }
  });

  render(window.__FI_INIT_CART__ || {});
});
</script>
<?php fi_store_foot(); ?>
