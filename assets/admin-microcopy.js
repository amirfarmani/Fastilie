/* Fastilie Human-Friendly 3-Part Persian Microcopy & Actionable Toast Layer (v0.9.7.0) */
(() => {
  'use strict';

  const ERROR_MAP = {
    invalid_post: 'اطلاعات ارسال‌شده کامل یا معتبر نیست؛ برخی فیلدهای الزامی خالی یا نادرست هستند. لطفاً مقادیر فرم را بررسی کرده و دوباره ذخیره کنید.',
    publish_failed: 'انتشار محتوا یا قالب انجام نشد؛ ممکن است فایل مقصد قابل نوشتن نباشد یا مرحله پیش‌نیاز ناقص باشد. لطفاً دسترسی پوشه هاست را بررسی و مجدداً تلاش کنید.',
    slug_exists: 'اسلاگ واردشده تکراری است؛ این آدرس قبلاً برای مورد دیگری ثبت شده است. لطفاً یک آدرس یکتا وارد کنید.',
    invalid_csrf: 'نشست امنیتی صفحه منقضی شده است؛ این خطا معمولاً پس از باز ماندن طولانی تب رخ می‌دهد. صفحه را یک‌بار تازه کنید و دوباره تلاش کنید.',
    csrf_invalid: 'نشست امنیتی صفحه منقضی شده است؛ این خطا معمولاً پس از باز ماندن طولانی تب رخ می‌دهد. صفحه را یک‌بار تازه کنید و دوباره تلاش کنید.',
    unauthorized: 'ورود شما به پنل منقضی شده است؛ به دلیل حفظ امنیت، نشست قبلی بسته شده است. لطفاً دوباره وارد پنل مدیریت شوید.',
    forbidden: 'شما مجوز انجام این عملیات را ندارید؛ این بخش فقط برای نقش‌های مجاز یا مالک سایت فعال است. در صورت نیاز از مالک سایت دسترسی بگیرید.',
    not_found: 'مورد درخواستی پیدا نشد؛ ممکن است قبلاً حذف شده یا آدرس آن تغییر کرده باشد. فهرست را تازه کنید و دوباره بررسی کنید.',
    rate_limited: 'تعداد درخواست‌های پیاپی بیش از حد مجاز بوده است؛ این محدودیت برای حفاظت از سایت فعال شده است. چند دقیقه صبر کرده و دوباره تلاش کنید.',
    sha256_required: 'چک‌سام SHA-256 بسته وارد نشده یا نادرست است؛ برای جلوگیری از نصب فایل آسیب‌دیده، کد ۶۴ کاراکتری الزامی است. چک‌سام معتبر بسته را وارد کنید.',
    reauth_required: 'برای انجام این عملیات حساس تأیید هویت مجدد لازم است؛ بیش از ۳۰ دقیقه از آخرین تأیید شما گذشته است. رمز عبور یا کد دومرحله‌ای خود را وارد کنید.',
    reauth_failed: 'تأیید هویت انجام نشد؛ رمز عبور یا کد دومرحله‌ای واردشده نادرست است. صفحه کلید را بررسی کرده و دوباره وارد کنید.',
    sql_required: 'این بخش نیازمند دیتابیس فعال است؛ در حال حاضر اتصال SQLite یا MySQL تنظیم نشده است. از بخش تنظیمات > دیتابیس، پایگاه داده را فعال کنید.',
    content_storage_corrupted: 'فایل ذخیره‌سازی محتوا دچار خرابی شده است؛ برای جلوگیری از از دست رفتن داده‌ها، ذخیره متوقف شد. از بخش بکاپ آخرین نسخه سالم را بازیابی کنید.',
    '400': 'درخواست ارسالی معتبر نیست؛ بخشی از اطلاعات فرم ناقص ارسال شده است. ورودی‌ها را بررسی کرده و دوباره تلاش کنید.',
    '403': 'دسترسی به این عملیات مجاز نیست؛ ممکن است مجوز نقش شما کافی نباشد یا تأیید هویت نیاز باشد. دسترسی خود را بررسی کنید.',
    '404': 'آدرس یا مورد درخواستی یافت نشد؛ احتمالاً حذف شده یا مسیر تغییر کرده است. صفحه را تازه کرده و دوباره بررسی کنید.',
    '422': 'مقادیر واردشده قابل ثبت نیستند؛ یک یا چند فیلد با قالب مجاز همخوانی ندارد. فیلدهای مشخص‌شده را اصلاح و دوباره ارسال کنید.',
    '429': 'تعداد درخواست‌ها بیش از حد مجاز شد؛ سیستم به‌صورت موقت محدودیت اعمال کرده است. یک دقیقه دیگر دوباره تلاش کنید.',
    '500': 'خطای غیرمنتظره در سرور رخ داد؛ عملیات کامل نشد. چند لحظه دیگر تلاش کنید و در صورت تکرار گزارش خطا را در بخش سلامت سیستم ببینید.',
  };

  function humanError(codeOrMsg, fallbackMsg) {
    const raw = String(codeOrMsg || '').trim();
    if (raw && Object.prototype.hasOwnProperty.call(ERROR_MAP, raw)) {
      return ERROR_MAP[raw];
    }
    const lower = raw.toLowerCase();
    if (lower && Object.prototype.hasOwnProperty.call(ERROR_MAP, lower)) {
      return ERROR_MAP[lower];
    }
    const statusMatch = raw.match(/\b(400|403|404|422|429|500)\b/);
    if (statusMatch && (!fallbackMsg || /^[a-z0-9_\-\s:]+$/i.test(raw))) {
      return ERROR_MAP[statusMatch[1]];
    }
    if (fallbackMsg && String(fallbackMsg).trim() !== '') {
      const fb = String(fallbackMsg).trim();
      if (Object.prototype.hasOwnProperty.call(ERROR_MAP, fb.toLowerCase())) {
        return ERROR_MAP[fb.toLowerCase()];
      }
      return fb;
    }
    if (raw !== '' && !/^[a-z0-9_.-]+$/i.test(raw)) {
      return raw;
    }
    return 'عملیات انجام نشد؛ خطای غیرمنتظره‌ای رخ داده است. لطفاً ورودی‌ها را بررسی کرده و دوباره تلاش کنید.';
  }

  function showActionToast(msg, type, opts) {
    const isErr = type === 'err' || type === 'error';
    const text = isErr ? humanError(opts && opts.code ? opts.code : msg, msg) : String(msg || '');
    const action = opts && opts.action && opts.action.href && opts.action.label ? opts.action : null;

    if (!action && window.FastilieUX && typeof window.FastilieUX._origToast === 'function') {
      return window.FastilieUX._origToast(text, type);
    }

    let wrap = document.getElementById('fiActionToastWrap');
    if (!wrap) {
      wrap = document.createElement('div');
      wrap.id = 'fiActionToastWrap';
      wrap.style.cssText = 'position:fixed;bottom:20px;left:20px;z-index:10020;display:grid;gap:8px;max-width:420px;direction:rtl';
      document.body.appendChild(wrap);
    }
    const el = document.createElement('div');
    el.setAttribute('role', 'status');
    const bg = isErr ? 'var(--fi-danger-bg,#fef2f2)' : 'var(--fi-ok-bg,#ecfdf5)';
    const fg = isErr ? 'var(--fi-danger-fg,#991b1b)' : 'var(--fi-ok-fg,#065f46)';
    const bd = isErr ? 'var(--fi-danger-bd,#fecaca)' : 'var(--fi-ok-bd,#a7f3d0)';
    el.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 14px;border-radius:12px;border:1px solid ' + bd + ';background:' + bg + ';color:' + fg + ';font-size:13px;line-height:1.7;box-shadow:0 8px 24px rgba(15,23,42,.12)';
    const span = document.createElement('span');
    span.textContent = text;
    el.appendChild(span);

    if (action) {
      const a = document.createElement('a');
      a.href = String(action.href);
      if (action.external) { a.target = '_blank'; a.rel = 'noopener noreferrer'; }
      a.textContent = String(action.label);
      a.style.cssText = 'white-space:nowrap;padding:5px 10px;border-radius:8px;background:var(--fi-surface,#fff);color:var(--fi-text,#111827);border:1px solid var(--fi-border,#e5e7eb);text-decoration:none;font-size:12px;font-weight:700';
      el.appendChild(a);
    }
    wrap.appendChild(el);
    setTimeout(() => el.remove(), action ? 6500 : 4200);
  }

  window.FastilieMicrocopy = { humanError, showActionToast, ERROR_MAP };

  const attach = () => {
    window.FastilieUX = window.FastilieUX || {};
    window.FastilieUX.humanError = humanError;
    if (typeof window.FastilieUX.toast === 'function' && !window.FastilieUX._origToast) {
      window.FastilieUX._origToast = window.FastilieUX.toast;
      window.FastilieUX.toast = (msg, type, opts) => showActionToast(msg, type, opts);
    } else if (typeof window.FastilieUX.toast !== 'function') {
      window.FastilieUX.toast = (msg, type, opts) => showActionToast(msg, type, opts);
    }
  };
  attach();
  document.addEventListener('DOMContentLoaded', attach);
})();
