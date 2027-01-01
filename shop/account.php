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

$fiSiteData = function_exists('fi_read') ? fi_read() : [];
$fiSiteName = trim((string)($fiSiteData['content']['site_name'] ?? '')) ?: 'فستی‌لای';
$fiSiteLogo = trim((string)($fiSiteData['images']['logo'] ?? '')) ?: '/assets/logo.svg';

$extraCss = <<<'CSS'
  /* Designer Edition Auth Card | کارت ورود و کد تایید */
  .ac-shell{max-width:440px;margin:28px auto 36px;padding:34px 30px;border-radius:24px;border:1px solid #eaecf0;box-shadow:0 2px 14px rgba(15,23,42,.04)}
  .ac-brand-box{width:46px;height:46px;border-radius:14px;background:#18181b;display:grid;place-items:center;margin:0 auto 16px;overflow:hidden}
  .ac-brand-box img{width:28px;height:28px;object-fit:contain;display:block}
  .ac-auth-hd{text-align:center;margin-bottom:22px}
  .ac-auth-hd h1{margin:0 0 8px;font-size:21px;font-weight:800;letter-spacing:-.2px;color:#111827}
  .ac-auth-hd p{margin:0 auto;max-width:320px;font-size:13px;line-height:1.85;color:#6b7280}
  .ac-shell .st-input{border-radius:999px;min-height:46px;padding:0 18px}
  .ac-shell .st-input.is-invalid{border-color:#b91c1c;box-shadow:0 0 0 3px rgba(185,28,28,.08)}
  .ac-field-err{display:block;margin-top:6px;font-size:12px;font-weight:700;color:#b91c1c}
  .ac-field-err[hidden]{display:none}
  .ac-cta{width:100%;min-height:48px;border-radius:999px;margin-top:6px;background:#18181b;color:#fff;font-size:14px;font-weight:700;display:inline-flex;align-items:center;justify-content:center;gap:8px}
  .ac-cta:hover{background:#27272a}
  .ac-terms{margin:16px 0 0;text-align:center;font-size:12px;line-height:1.8;color:#6b7280}
  .ac-terms a{color:#111827;font-weight:700;text-decoration:underline;text-underline-offset:3px}
  .ac-alt-links{display:flex;align-items:center;justify-content:center;gap:14px;flex-wrap:wrap;margin-top:14px;padding-top:14px;border-top:1px solid #eef0f4}
  .ac-alt-btn{border:0;background:transparent;padding:0;font:inherit;font-size:12.5px;font-weight:700;color:#6b7280;cursor:pointer;transition:color .15s}
  .ac-alt-btn:hover,.ac-alt-btn.active{color:#111827}
  .ac-otp-meta{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px;font-size:12.5px;color:#6b7280}
  .ac-otp-edit{border:0;background:transparent;padding:0;font:inherit;font-size:12px;font-weight:700;color:#111827;text-decoration:underline;cursor:pointer}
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

<!-- Designer Edition Guest Auth View | فرم ورود یا ثبت‌نام -->
<section id="acGuest" class="st-card ac-shell" style="display:none">
  <div class="ac-brand-box"><img src="<?= htmlspecialchars($fiSiteLogo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" alt="<?= htmlspecialchars($fiSiteName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></div>
  <div class="ac-auth-hd">
    <h1>ورود یا ثبت‌نام</h1>
    <p>برای دسترسی به سفارش‌ها و دانلودها، شماره موبایل یا ایمیل خود را وارد کنید.</p>
  </div>

  <form id="acOtpForm" class="ac-pane active" data-apane="otp" novalidate>
    <div id="acOtpStep1">
      <label class="st-field">
        <span>شماره موبایل یا ایمیل</span>
        <input type="text" name="mobile" id="acOtpMobile" class="st-input" dir="ltr" required autocomplete="tel" placeholder="09123456789">
        <span class="ac-field-err" id="acOtpMobileErr" hidden></span>
      </label>
    </div>
    <div id="acOtpCodeWrap" style="display:none">
      <div class="ac-otp-meta">
        <span>کد تایید ارسال‌شده به <strong id="acOtpSentTo" dir="ltr"></strong></span>
        <button type="button" class="ac-otp-edit" id="acOtpEditBtn">ویرایش شماره</button>
      </div>
      <label class="st-field">
        <span>کد تایید پیامکی</span>
        <input type="text" name="code" id="acOtpCode" class="st-input" dir="ltr" maxlength="8" autocomplete="one-time-code" placeholder="کد ۶ رقمی">
        <span class="ac-field-err" id="acOtpCodeErr" hidden></span>
      </label>
    </div>
    <button type="submit" id="acOtpBtn" class="st-btn pri ac-cta">
      <span>دریافت کد تایید</span>
      <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
    </button>
  </form>

  <form id="acLoginForm" class="ac-pane" data-apane="login">
    <label class="st-field"><span>ایمیل یا شماره موبایل</span><input type="text" name="identifier" id="acLoginId" class="st-input" dir="ltr" required autocomplete="username" placeholder="you@example.com"></label>
    <label class="st-field"><span>رمز عبور</span><input type="password" name="password" class="st-input" dir="ltr" required autocomplete="current-password" placeholder="••••••••"></label>
    <button type="submit" class="st-btn pri ac-cta">ورود با رمز عبور</button>
  </form>

  <form id="acRegForm" class="ac-pane" data-apane="register">
    <label class="st-field"><span>نام و نام خانوادگی</span><input type="text" name="name" class="st-input" required placeholder="مثلاً سارا محمدی"></label>
    <label class="st-field"><span>ایمیل</span><input type="email" name="email" class="st-input" dir="ltr" required placeholder="you@example.com"></label>
    <label class="st-field"><span>شماره موبایل (اختیاری)</span><input type="tel" name="mobile" class="st-input" dir="ltr" placeholder="09123456789"></label>
    <label class="st-field"><span>رمز عبور (حداقل ۸ کاراکتر)</span><input type="password" name="password" class="st-input" dir="ltr" required minlength="8" placeholder="••••••••"></label>
    <button type="submit" class="st-btn pri ac-cta">ایجاد حساب کاربری</button>
  </form>

  <p class="ac-terms">ورود شما به معنای پذیرش <a href="/terms.html">قوانین و حریم خصوصی</a> <?= htmlspecialchars($fiSiteName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?> است.</p>
  <div class="ac-alt-links" role="tablist" aria-label="روش ورود">
    <button type="button" class="ac-alt-btn active" data-atab="otp" role="tab">ورود با کد تایید</button>
    <button type="button" class="ac-alt-btn" data-atab="login" role="tab">ورود با رمز عبور</button>
    <button type="button" class="ac-alt-btn" data-atab="register" role="tab">ثبت‌نام با ایمیل</button>
  </div>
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
        oBox.innerHTML = `<div class="sh-empty-card" style="border:0;box-shadow:none;padding:42px 16px">
          <div class="sh-empty-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 17.5v-11"/></svg></div>
          <h2>هنوز سفارشی ثبت نکرده‌اید</h2>
          <p>پس از ثبت اولین خرید، جزئیات سفارش، فاکتور و وضعیت ارسال در این بخش نمایش داده می‌شود.</p>
          <a class="st-btn pri" href="/shop"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16" aria-hidden="true"><path d="m2 7 4.41-4.41A2 2 0 0 1 7.83 2h8.34a2 2 0 0 1 1.42.59L22 7"/><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><path d="M15 22v-4a2 2 0 0 0-2-2h-2a2 2 0 0 0-2 2v4"/><path d="M2 7h20"/></svg><span>شروع خرید از فروشگاه</span></a>
        </div>`;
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
    const otpMobileEl = document.getElementById('acOtpMobile');
    const otpCodeEl = document.getElementById('acOtpCode');
    const otpMobileErr = document.getElementById('acOtpMobileErr');
    const otpCodeErr = document.getElementById('acOtpCodeErr');
    const otpBtn = document.getElementById('acOtpBtn');
    const setOtpErr = (inp, errEl, msg) => {
      if (inp) inp.classList.toggle('is-invalid', Boolean(msg));
      if (errEl) { errEl.textContent = msg || ''; errEl.hidden = !msg; }
    };
    document.getElementById('acOtpEditBtn')?.addEventListener('click', () => {
      otpSent = false;
      document.getElementById('acOtpStep1').style.display = 'block';
      document.getElementById('acOtpCodeWrap').style.display = 'none';
      if (otpBtn) otpBtn.querySelector('span').textContent = 'دریافت کد تایید';
      setOtpErr(otpCodeEl, otpCodeErr, '');
      otpMobileEl?.focus();
    });
    document.getElementById('acOtpForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      const val = String(fd.get('mobile') || '').trim();
      setOtpErr(otpMobileEl, otpMobileErr, '');
      setOtpErr(otpCodeEl, otpCodeErr, '');
      if (!otpSent) {
        if (!val) { setOtpErr(otpMobileEl, otpMobileErr, 'وارد کردن شماره موبایل یا ایمیل الزامی است.'); return; }
        if (val.includes('@')) {
          const loginTab = document.querySelector('[data-atab="login"]');
          if (loginTab) loginTab.click();
          const lid = document.getElementById('acLoginId');
          if (lid) { lid.value = val; lid.focus(); }
          return;
        }
        try {
          await uApi({ action: 'request_otp', mobile: val });
          otpSent = true;
          document.getElementById('acOtpStep1').style.display = 'none';
          document.getElementById('acOtpCodeWrap').style.display = 'block';
          const sentTo = document.getElementById('acOtpSentTo');
          if (sentTo) sentTo.textContent = val;
          if (otpBtn) otpBtn.querySelector('span').textContent = 'تایید کد و ورود';
          otpCodeEl?.focus();
          showMsg('کد تایید به شماره موبایل شما ارسال شد.');
        } catch (err) {
          setOtpErr(otpMobileEl, otpMobileErr, err.message);
          showMsg(err.message, true);
        }
      } else {
        const code = String(fd.get('code') || '').trim();
        if (!code) { setOtpErr(otpCodeEl, otpCodeErr, 'لطفاً کد تایید پیامکی را وارد کنید.'); return; }
        try {
          await uApi({ action: 'verify_otp', mobile: val, code });
          showMsg('ورود با موفقیت انجام شد.');
          loadMe();
        } catch (err) {
          setOtpErr(otpCodeEl, otpCodeErr, err.message || 'کد تایید واردشده نامعتبر است.');
          showMsg(err.message, true);
        }
      }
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
