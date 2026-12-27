<?php
declare(strict_types=1);
/**
 * Default Overridable Customer Account & Profile Page (/account).
 * Minimalist segmented auth form + customer dashboard + Soft Router (fi:navigated) compatible.
 * صفحه حساب کاربری و ورود مینیمال مشتری با پشتیبانی از ناوبری نرم روتر.
 */
require dirname(__DIR__) . '/core.php';
fi_require_module_enabled('shop', 'public', FASTILIE_ROOT);
fi_require_module_enabled('users', 'public', FASTILIE_ROOT);
require_once __DIR__ . '/store-layout.php';

$extraCss = <<<'CSS'
  /* Minimalist Auth Card & Segmented Control | کارت ورود مینیمال و سگمنتد کنترل */
  .ac-shell{max-width:420px;margin:12px auto 0}
  .ac-auth-hd{text-align:center;margin-bottom:20px}
  .ac-auth-hd h1{margin:0 0 6px;font-size:19px;font-weight:800;letter-spacing:-.2px}
  .ac-auth-hd p{margin:0;font-size:12.5px;color:var(--st-muted)}
  .ac-seg{display:grid;grid-template-columns:repeat(3,1fr);gap:4px;padding:4px;border-radius:11px;background:var(--st-alt);border:1px solid var(--st-bd);margin-bottom:20px}
  .ac-seg button{padding:8px 6px;border-radius:8px;border:0;background:transparent;color:var(--st-muted);font:inherit;font-size:12.5px;font-weight:700;cursor:pointer;transition:all .15s}
  .ac-seg button.active{background:var(--st-card);color:var(--st-text);box-shadow:0 1px 3px rgba(15,23,42,.08)}
  .ac-tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:18px;border-bottom:1px solid var(--st-bd);padding-bottom:12px}
  .ac-tab{padding:8px 14px;border-radius:9px;border:1px solid transparent;background:transparent;color:var(--st-muted);font:inherit;font-size:13px;font-weight:700;cursor:pointer;transition:all .15s}
  .ac-tab:hover{background:var(--st-alt);color:var(--st-text)}
  .ac-tab.active{background:var(--st-pri-soft);color:var(--st-pri);border-color:color-mix(in srgb,var(--st-pri) 22%,transparent)}
  .ac-pane{display:none}.ac-pane.active{display:block}
  .ac-ord{border:1px solid var(--st-bd);border-radius:12px;padding:15px 17px;margin-bottom:12px;background:var(--st-alt)}
  .ac-user-bar{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px}
CSS;

fi_store_head('حساب کاربری', 'ورود، سفارش‌های من، فایل‌های دانلودی و تنظیمات پروفایل', 'account', $extraCss);
fi_store_breadcrumb([['label' => 'خانه', 'url' => '/'], ['label' => 'فروشگاه', 'url' => '/shop'], ['label' => 'حساب کاربری', 'url' => '']]);
?>
<div id="acNotice" class="st-notice" role="status" aria-live="polite"></div>

<section id="acLoading" class="st-card ac-shell">
  <div class="st-skel"></div>
  <div class="st-skel lg"></div>
</section>

<!-- Minimalist Guest Auth View | فرم ورود و ثبت‌نام مینیمال -->
<section id="acGuest" class="st-card ac-shell" style="display:none">
  <div class="ac-auth-hd">
    <h1>حساب کاربری</h1>
    <p>برای پیگیری سفارش‌ها و دانلود فایل‌ها وارد شوید</p>
  </div>
  <div class="ac-seg" role="tablist">
    <button type="button" class="active" data-atab="login" role="tab">ورود</button>
    <button type="button" data-atab="otp" role="tab">پیامکی (OTP)</button>
    <button type="button" data-atab="register" role="tab">ثبت‌نام</button>
  </div>

  <form id="acLoginForm" class="ac-pane active" data-apane="login">
    <label class="st-field"><span>ایمیل یا شماره موبایل</span><input type="text" name="identifier" class="st-input" dir="ltr" required autocomplete="username" placeholder="you@example.com"></label>
    <label class="st-field"><span>رمز عبور</span><input type="password" name="password" class="st-input" dir="ltr" required autocomplete="current-password" placeholder="••••••••"></label>
    <button type="submit" class="st-btn pri lg" style="width:100%;margin-top:4px">ورود به حساب</button>
  </form>

  <form id="acOtpForm" class="ac-pane" data-apane="otp">
    <label class="st-field"><span>شماره موبایل</span><input type="tel" name="mobile" id="acOtpMobile" class="st-input" dir="ltr" required placeholder="09123456789"></label>
    <div id="acOtpCodeWrap" style="display:none">
      <label class="st-field"><span>کد تأیید پیامکی</span><input type="text" name="code" class="st-input" dir="ltr" maxlength="8" autocomplete="one-time-code" placeholder="کد ۶ رقمی"></label>
    </div>
    <button type="submit" id="acOtpBtn" class="st-btn pri lg" style="width:100%;margin-top:4px">ارسال کد تأیید</button>
  </form>

  <form id="acRegForm" class="ac-pane" data-apane="register">
    <label class="st-field"><span>نام و نام خانوادگی</span><input type="text" name="name" class="st-input" required placeholder="مثلاً سارا محمدی"></label>
    <label class="st-field"><span>ایمیل</span><input type="email" name="email" class="st-input" dir="ltr" required placeholder="you@example.com"></label>
    <label class="st-field"><span>شماره موبایل (اختیاری)</span><input type="tel" name="mobile" class="st-input" dir="ltr" placeholder="09123456789"></label>
    <label class="st-field"><span>رمز عبور (حداقل ۸ کاراکتر)</span><input type="password" name="password" class="st-input" dir="ltr" required minlength="8" placeholder="••••••••"></label>
    <button type="submit" class="st-btn pri lg" style="width:100%;margin-top:4px">ایجاد حساب کاربری</button>
  </form>
</section>

<!-- Logged-In Customer Dashboard | داشبورد مشتری -->
<section id="acUser" style="display:none">
  <div class="st-card ac-user-bar">
    <div>
      <h1 id="acUserName" style="margin:0;font-size:19px;font-weight:800">حساب کاربری</h1>
      <small id="acUserMeta" style="color:var(--st-muted);font-size:12.5px" dir="ltr"></small>
    </div>
    <button type="button" id="acLogoutBtn" class="st-btn danger sm">خروج از حساب</button>
  </div>

  <div class="ac-tabs">
    <button type="button" class="ac-tab active" data-utab="orders">سفارش‌های من</button>
    <button type="button" class="ac-tab" data-utab="downloads">فایل‌های دانلودی</button>
    <button type="button" class="ac-tab" data-utab="profile">ویرایش اطلاعات</button>
  </div>

  <div class="st-card ac-pane active" data-upane="orders" id="acOrdersList"><div class="st-skel lg"></div><div class="st-skel lg"></div></div>
  <div class="st-card ac-pane" data-upane="downloads" id="acDownloadsList"><div class="st-empty"><p>فایل دانلودی ثبت نشده است.</p></div></div>
  <form class="st-card ac-pane" data-upane="profile" id="acProfileForm" style="max-width:520px">
    <h2 style="margin:0 0 12px;font-size:16px;font-weight:800">اطلاعات حساب</h2>
    <label class="st-field"><span>نام و نام خانوادگی</span><input type="text" name="name" id="acProfName" class="st-input" required></label>
    <label class="st-field"><span>شماره موبایل</span><input type="tel" name="mobile" id="acProfMobile" class="st-input" dir="ltr"></label>
    <button type="submit" class="st-btn pri">ذخیره تغییرات پروفایل</button>
  </form>
</section>

<script>
(() => {
  const initAccountPage = () => {
    const guestEl = document.getElementById('acGuest');
    if (!guestEl || guestEl.dataset.fiInit === '1') return;
    guestEl.dataset.fiInit = '1';
    const store = window.FastilieStore;
    if (!store) return;
    const { esc, fmt, toast } = store;
    const statusFa = { pending:'در انتظار بررسی', processing:'در حال آماده‌سازی', shipped:'ارسال‌شده', completed:'تحویل‌شده', cancelled:'لغوشده', refunded:'مستردشده' };
    const notice = document.getElementById('acNotice');
    const showMsg = (m, err = false) => { notice.textContent = m; notice.className = 'st-notice ' + (err ? 'err' : 'ok'); toast(m, err ? 'err' : 'ok'); };
    let csrf = '';

    const uApi = async (payload) => {
      const r = await fetch('/modules/users/api.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify(payload) });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.message || 'عملیات ناموفق بود');
      return j;
    };

    document.querySelectorAll('[data-atab]').forEach((b) => b.addEventListener('click', () => {
      document.querySelectorAll('[data-atab]').forEach((x) => x.classList.toggle('active', x === b));
      document.querySelectorAll('[data-apane]').forEach((p) => p.classList.toggle('active', p.dataset.apane === b.dataset.atab));
    }));
    document.querySelectorAll('[data-utab]').forEach((b) => b.addEventListener('click', () => {
      document.querySelectorAll('[data-utab]').forEach((x) => x.classList.toggle('active', x === b));
      document.querySelectorAll('[data-upane]').forEach((p) => p.classList.toggle('active', p.dataset.upane === b.dataset.utab));
    }));

    const loadOrders = async () => {
      const r = await fetch('/modules/shop/api.php?action=my_orders');
      const j = await r.json();
      const orders = j.orders || [];
      const oBox = document.getElementById('acOrdersList');
      const dBox = document.getElementById('acDownloadsList');
      if (!orders.length) {
        oBox.innerHTML = '<div class="st-empty"><p>هنوز سفارشی ثبت نکرده‌اید.</p><a class="st-btn pri sm" href="/shop">مشاهده فروشگاه</a></div>';
        return;
      }
      const downloads = [];
      oBox.innerHTML = orders.map((o) => {
        (o.downloads || []).forEach((d) => downloads.push(d));
        return `<div class="ac-ord">
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:8px">
            <b>سفارش #${esc(o.order_number)}</b>
            <span class="st-badge ok">${esc(statusFa[o.order_status] || o.order_status)}</span>
          </div>
          <div style="display:flex;justify-content:space-between;font-size:13px;color:var(--st-muted)">
            <span>${esc(o.created_at || '')}</span>
            <b style="color:var(--st-text)">${fmt(o.total)}</b>
          </div>
          ${o.tracking_code ? `<div style="margin-top:8px;font-size:12.5px;color:var(--st-ok);font-weight:700">کد رهگیری پستی: <span dir="ltr">${esc(o.tracking_code)}</span></div>` : ''}
        </div>`;
      }).join('');
      if (downloads.length) {
        dBox.innerHTML = downloads.map((d) => `<div class="ac-ord" style="display:flex;justify-content:space-between;align-items:center;gap:10px">
          <b>${esc(d.title || 'فایل دانلودی')}</b>
          <a class="st-btn pri sm" href="/modules/shop/download.php?token=${encodeURIComponent(d.token)}">دانلود فایل</a>
        </div>`).join('');
      }
    };

    const loadMe = async () => {
      try {
        const r = await fetch('/modules/users/api.php?action=me');
        const j = await r.json();
        csrf = j.csrf || '';
        document.getElementById('acLoading').style.display = 'none';
        if (j.user) {
          guestEl.style.display = 'none';
          document.getElementById('acUser').style.display = 'block';
          document.getElementById('acUserName').textContent = j.user.name || 'کاربر عزیز';
          document.getElementById('acUserMeta').textContent = [j.user.email, j.user.mobile].filter(Boolean).join(' • ');
          document.getElementById('acProfName').value = j.user.name || '';
          document.getElementById('acProfMobile').value = j.user.mobile || '';
          loadOrders();
        } else {
          guestEl.style.display = 'block';
          document.getElementById('acUser').style.display = 'none';
        }
      } catch (e) { showMsg('خطا در بارگذاری وضعیت حساب', true); }
    };

    document.getElementById('acLoginForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      try { await uApi({ action: 'login', identifier: fd.get('identifier'), password: fd.get('password') }); showMsg('خوش آمدید!'); loadMe(); }
      catch (err) { showMsg(err.message, true); }
    });

    document.getElementById('acRegForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      try { await uApi({ action: 'register', name: fd.get('name'), email: fd.get('email'), mobile: fd.get('mobile'), password: fd.get('password') }); showMsg('حساب شما با موفقیت ایجاد شد.'); loadMe(); }
      catch (err) { showMsg(err.message, true); }
    });

    let otpSent = false;
    document.getElementById('acOtpForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      try {
        if (!otpSent) {
          await uApi({ action: 'request_otp', mobile: fd.get('mobile') });
          otpSent = true;
          document.getElementById('acOtpCodeWrap').style.display = 'block';
          document.getElementById('acOtpBtn').textContent = 'تأیید کد و ورود';
          showMsg('کد تأیید به شماره موبایل شما ارسال شد.');
        } else {
          await uApi({ action: 'verify_otp', mobile: fd.get('mobile'), code: fd.get('code') });
          showMsg('ورود با موفقیت انجام شد.');
          loadMe();
        }
      } catch (err) { showMsg(err.message, true); }
    });

    document.getElementById('acProfileForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      try { await uApi({ action: 'update_profile', name: fd.get('name'), mobile: fd.get('mobile') }); showMsg('اطلاعات پروفایل ذخیره شد.'); loadMe(); }
      catch (err) { showMsg(err.message, true); }
    });

    document.getElementById('acLogoutBtn').addEventListener('click', async () => {
      try { await uApi({ action: 'logout' }); showMsg('از حساب کاربری خارج شدید.'); loadMe(); }
      catch (err) { showMsg(err.message, true); }
    });

    loadMe();
  };

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initAccountPage);
  else initAccountPage();
  document.addEventListener('fi:navigated', initAccountPage);
})();
</script>
<?php fi_store_foot(); ?>
