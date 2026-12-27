# قرارداد رسمی ساخت ماژول در فستی‌لای (Fastilie Module Contract v1)

فستی‌لای یک هستهٔ سبک PHP 8.2+ است که برای اتصال سریع قالب‌های HTML ساخته‌شده با هوش مصنوعی طراحی شده است. هر قابلیت خارج از هسته (مانند فروشگاه، مهاجرت وردپرس، یا ماژول‌های آینده مانند **رزرو نوبت**) باید به‌صورت یک **ماژول مستقل و ایزوله** زیر پوشهٔ `modules/<slug>/` ساخته شود؛ به‌طوری که نصب، فعال‌سازی یا حذف آن نیاز به **صفر تغییر در فایل‌های هسته** داشته باشد.

## ۱. دسته‌بندی ماژول‌ها (`tier`)

- **`default` (پیش‌فرض همراه فستی‌لای):** `blog`، `campaigns`، `forms`، `media`، `reviews`، `users`.
- **`optional` (اختیاری / قابل نصب مستقل):** `shop`، `wp-migrator` و تمام ماژول‌های جدید تیم یا توسعه‌دهندگان بیرونی (مثل `booking`).

هسته موظف است در صورت نبودن فیزیکی یک ماژول `optional` روی دیسک، بدون هیچ خطایی (Zero-Crash) به کار خود ادامه دهد.

## ۲. ساختار پوشهٔ یک ماژول استاندارد

```text
modules/booking/
├── module.json      # شناسه و قرارداد ماژول (الزامی)
├── bootstrap.php    # ثبت هوک‌ها، اسلات‌ها و رویدادها (اختیاری، Lazy)
├── admin.php        # صفحهٔ مدیریت ماژول در پنل ادمین (اختیاری)
└── api.php          # اندپوینت JSON ماژول (اختیاری)
```

> **قانون طلایی ایزوله‌سازی:** ماژول هرگز نباید داخل پوشهٔ خودش دادهٔ زمان اجرا (Runtime Data) ذخیره کند. تمام فایل‌های JSON/لاگ ماژول باید فقط در `storage/modules/<slug>/` (از طریق `fi_module_data_dir('<slug>')`) و تمام جداول SQL فقط با پیشوند `fi_db_table('<slug>_...')` ایجاد شوند.

## ۳. اسکیمای رسمی `module.json` (نسخهٔ API = `"1"`)

```json
{
  "slug": "booking",
  "name": "رزرو نوبت",
  "description": "مدیریت زمان‌بندی و رزرو آنلاین نوبت برای سایت‌های خدماتی",
  "version": "1.0.0",
  "api_version": "1",
  "tier": "optional",
  "perm": "booking_manage",
  "icon": "calendar",
  "bootstrap": "bootstrap.php",
  "admin": "admin.php",
  "api": "api.php",
  "storage": "storage/modules/booking",
  "requires": {
    "storage": "json",
    "modules": []
  },
  "permissions": [
    {
      "key": "booking_manage",
      "label": "مدیریت رزرو نوبت",
      "roles": ["owner", "admin"]
    }
  ],
  "admin_menu": {
    "id": "booking",
    "group": "ماژول‌های اضافی",
    "label": "رزرو نوبت",
    "href": "/modules/booking/admin.php",
    "perm": "booking_manage",
    "icon": "calendar"
  }
}
```

### قواعد امنیتی `module.json`
1. `slug` باید دقیقاً برابر با نام پوشه و مطابق الگوی `^[a-z][a-z0-9_-]{1,39}$` باشد.
2. مسیر `bootstrap`، `admin` و `api` هرگز نمی‌تواند شامل `..` یا خارج از پوشهٔ همان ماژول باشد (`fi_module_safe_file`).
3. `admin_menu.href` فقط مسیر داخلی همان ماژول (`/modules/<slug>/...`) یا `/admin/...` را می‌پذیرد و هر طرح ناامن (`javascript:`، `http://`، `..`) رد می‌شود.
4. `permissions` هرگز نمی‌تواند دسترسی‌های هسته (`settings`، `*` و...) را به نقش‌های پایین‌تر اعطا کند.

## ۴. قوانین اجرا، امنیت و بارگذاری تنبل (Lazy-Load)

1. **گارد فعال بودن ماژول:** ابتدای `admin.php` و `api.php` حتماً `fi_require_module_enabled('<slug>', 'admin' | 'api')` صدا زده شود تا در حالت غیرفعال، HTTP 404 تمیز برگردد و منطق ماژول اجرا نشود.
2. **احراز هویت و CSRF:**
   - در `admin.php`: فراخوانی `fi_require_admin_page()` و `fi_require_perm_page('<perm>')`.
   - در `api.php` (برای عملیات مدیریتی): `fi_require_admin()`، `fi_require_perm('<perm>')` و `fi_verify_csrf()`.
3. **طراحی یکپارچه (`fastilie-ui`):** در `admin.php` از `fi_admin_shell_start()` و `fi_admin_shell_end()` همراه با کلاس‌های `.fi-card`، `.fi-btn`، `.fi-table` و متغیرهای رنگی `--fi-*` استفاده کنید (بدون `<style>` تکراری، بدون CDN خارجی و بدون `backdrop-filter`).
4. **اتصال به هسته فقط از طریق هوک و اسلات:**
   - رویدادها: `fi_on('...', fn($p) => ...)`
   - فیلترها: `fi_filter_add('...', fn($v) => ...)`
   - اسلات‌های HTML: `fi_register_slot('booking-widget', fn($ctx) => ...)`

## ۵. قرارداد امنیتی نصب و حذف ماژول از طریق ZIP (فعال در پنل)

نصب‌کننده و حذف‌کننده امن ماژول (`module-manager.php` + `/api/system.php`) در بخش **تنظیمات ← پایگاه‌داده و ماژول‌ها** فعال است و این الزامات غیرقابل‌مذاکره را اعمال می‌کند:
- مجاز فقط برای نقش `owner` همراه با **Re-Auth** معتبر و توکن CSRF.
- بررسی وجود و اعتبار `module.json` (تطابق `slug`، `api_version === "1"`، نبود symlink یا Zip Slip).
- جلوگیری از بازنویسی ماژول‌های `default` یا فایل‌های هسته (`fi_site_is_reserved_path`).
- حذف ماژول فقط پوشهٔ `modules/<slug>/` را پاک می‌کند و داده‌های `storage/modules/<slug>/` را بدون تأیید صریح حذف نمی‌کند.

## ۶. شروع سریع با الگوی آماده

برای ساخت ماژول جدید، پوشهٔ `docs/starter-module/` را در `modules/<your-slug>/` کپی کرده و `slug` را تغییر دهید؛ منوی پنل، Ctrl+K، دسترسی RBAC و بوت ماژول به‌صورت خودکار فعال می‌شوند.
