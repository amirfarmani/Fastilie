## [0.9.8.39] - 2027-01-01
### Fixed
- **رفع کامل باگ عدم انتقال/نمایش تصاویر در مهاجرت وبلاگ (فقط بلاگ)**:
  - ارتقای `fi_wpm_rewrite_media_urls()` برای بازنویسی آدرس تصاویر تغییراندازه‌داده‌شده وردپرس (`-1024x683.jpg`، `-scaled.jpg` و نام‌های فارسی کدگذاری‌شده) و حذف `srcset`های شکسته دامنه قدیمی تا مرورگر تصویر محلی `/uploads/wp-import/` را بارگذاری کند.
  - ارتقای `fi_wpm_sanitize_html()` برای انتقال خودکار `data-src` / `data-lazy-src` به `src` در تصاویر Lazy-Load پیش از حذف placeholderهای `data:`.
  - افزودن اسکن `rendered_html` و `data-lazy-src` و `featured_image_url` در `fi_wpm_collect_referenced_media()` (رفع حذف شدن عکس‌های داخل متن وبلاگ در حالت «فقط تصاویر استفاده‌شده» بسته ZIP).
  - بررسی وجود فیزیکی فایل روی دیسک قبل از رد کردن رسانه‌های تکراری، ادغام نقشه رسانه‌های قبلی در `fi_wpm_backfill_deferred_media()`، و ترمیم خودکار کاور خالی یا لینک‌های قدیمی نوشته‌های قبلاً منتقل‌شده حتی در حالت `conflict_policy=skip`.
  - گسترش هشدار وابستگی رسانه در مرحله ۲ به وبلاگ و برگه‌ها (علاوه بر محصولات) در صورت تیک‌نخوردن «رسانه‌ها و تصاویر».

## [0.9.8.38] - 2027-01-01
### Changed
- بازطراحی کامل مودال سه‌حالته پیشرفت نصب/به‌روزرسانی هسته در `admin/updater.php` و `assets/fi-design.css` (حالت در حال نصب ۳ مرحله‌ای با نوار پیشرفت و نشانگر مرحله، حالت موفقیت با خلاصه تعداد فایل‌ها و نام فایل بکاپ، و حالت خطا/بازگشت خودکار با نمایش وضعیت سالم نسخه فعلی، بکاپ بازیابی‌شده، کد خطا و دکمه «مشاهده لاگ خطا») به‌همراه بازگرداندن `backup_file` و `current_version` در پاسخ بازگشت خودکار `updater.php`.

## [0.9.8.37] - 2027-01-01
### Added
- **پشتیبان‌گیری خودکار قبل از انتقال (مرحله ۳)**: افزودن سوئیچ `#wpmAutoBackup` و اندپوینت `action=create_backup` متصل به موتور بکاپ کامل فستی‌لای (`fi_backup_create`) با fallback خودکار به اسنپ‌شات JSON (`fi_ai_sync_create_snapshot`).
- **ردیف‌های نمونه بازشونده در جدول پیش‌نمایش (مرحله ۳)**: بازگرداندن تا ۵ نمونه واقعی (`samples`) از هر بخش در خروجی `fi_wpm_dry_run()` و نمایش بازشونده آن‌ها در جدول مرحله ۳.
- **تخمین زمان باقی‌مانده حین انتقال (مرحله ۴)**: محاسبه میانگین سرعت پردازش دسته‌ها (با حذف زمان توقف موقت) و نمایش زمان تقریبی پایان کار در کنار درصد پیشرفت (`#wpmProgressEta`).
- **جدول تاریخچه اختصاصی همگام‌سازی‌های افزایشی (مرحله ۴ تب ۳)**: ثبت مستقل هر اجرای `delta_sync` در `delta-history.json`، بازگرداندن آن در `action=sync_state` و نمایش جدول ۴ ستونه تاریخچه همگام‌سازی در تب ۳.

## [0.9.8.36] - 2027-01-01
### Changed
- بازطراحی کامل رابط کاربری ۴ مرحله‌ای ماژول «مهاجرت از وردپرس» (`modules/wp-migrator/admin.php`, `assets/wp-migrator.css`, `assets/wp-migrator.js`, `assets/wp-migrator-v2.js`) دقیقاً مطابق طرح نهایی Designer Edition (استپر متصل با تیک سبز، کارت‌های انتخاب روش اتصال و دکمه چسباندن کلید در مرحله ۱، سه کارت مستقل دسته‌بندی‌شده با فیلترهای داخلی و خلاصه چسبان در مرحله ۲، نمای پیش‌نمایش و کارت‌های KPI در مرحله ۳، و کارت گزارش نهایی + تب‌بندی ۴تایی با شمارنده زنده در مرحله ۴) بدون تغییر در هسته و منطق بک‌اند.

## [0.9.8.35] - 2027-01-01
### Improved (WordPress Migrator UI Polish & Core Copy Cleanup)
- **WordPress Migrator 4-Step UX (`modules/wp-migrator/admin.php`, `assets/wp-migrator.css`, `assets/wp-migrator.js`, `assets/wp-migrator-v2.js`)**:
  - Added Step 1 security & trust sidebar alongside the existing ZIP and direct REST connection tabs (using native `--fi-*` tokens, zero external CDN).
  - Grouped the 13 `ENTITY_GROUPS` in Step 2 into 3 logical categories (`فروشگاه و سفارش‌ها`, `وبلاگ، برگه‌ها و رسانه`, `ساختار سایت، فرم‌ها و ریدایرکت`) with a live sticky selection summary panel.
  - Added 4 summary KPI cards and a client-side row filter (`همه بخش‌ها` / `فقط موارد دارای هشدار`) to Step 3 dry-run preview.
  - Organized Step 4 final report cards into 4 hairline-underline tabs (`خلاصه و تطبیق`, `آدرس‌ها و لینک وبلاگ`, `همگام‌سازی تغییرات جدید`, `چک‌لیست انتقال دامنه`) while preserving returning-user access to `#wpmDeltaCard`.
  - Fixed duplicate `class` attribute on `#wpmProgressFill` and replaced English jargon (`Delta Sync`, `Go-Live Checklist`, `JSON`, `REST`) with plain Persian UX copy.
- **Core Copy Cleanup (`admin/views/setup-checklist.php`, `rbac.php`, `api/system.php`, `assets/admin-reauth.js`)**: Simplified technical jargon in setup checklist and unified role label from `مالک کل` to `مالک سایت`.
- **Release Sync**: Bumped `VERSION`, `core.php`, `release-manifest.json`, and `tests/run-tests.php` to `0.9.8.35`.

## [0.9.8.34] - 2027-01-01
### Improved (WordPress Migrator Media Scope & Icon Polish)
- **Smart Media Scope (`modules/wp-migrator/engine.php`, `modules/wp-migrator/importer-media.php`, `modules/wp-migrator/admin.php`)**: Added «فقط تصاویر استفاده‌شده در بخش‌های انتخاب‌شده» filter to avoid importing unused gallery media in both ZIP and REST modes.
- **Admin Topbar Icon (`admin/layout.php`, `icons.php`)**: Verified and wired the `user` icon definition for profile settings link.

## [0.9.8.33] - 2027-01-01
### Fixed (WordPress Migrator Media Dependency & Blog URL Modes)
- **Media Dependency UX (`assets/wp-migrator.js`)**: Fixed media dependency warning toggle and button wiring when selecting products alongside media.
- **3-Mode Blog URL Structure (`modules/wp-migrator/report-audit.php`, `modules/wp-migrator/api.php`, `assets/wp-migrator-v2.js`)**: Added post-migration blog permalink structure selector (`/slug/`, `/blog/slug/`, `/blog/category/slug/`) with optional 301 redirects.

## [0.9.8.32] - 2027-01-01
### Fixed (WordPress Migrator Reliability & SEO Decoupling)
- **Blog Import & Comments (`modules/wp-migrator/importer-content.php`)**: Fixed post deletion/overwrite bug during blog migration and stabilized comment import.
- **SEO Decoupling (`modules/wp-migrator/admin.php`, `assets/wp-migrator.js`)**: Decoupled automatic 301 redirects from default migration presets so users opt in explicitly after review.

## [0.9.8.31] - 2027-01-01
### Improved & Added (Figma Designer Edition Storefront, Status Pages & Admin v3 UX)
- **Settings & System Tabs (`admin/system.php`, `assets/fi-design.css`)**: Unified hairline-underline tab navigation across all 8 Settings/System sections including `تیم و دسترسی‌ها` (`?tab=rbac`), removing legacy boxed-tab overrides.
- **Contact & Legal Storefront Pages (`starter-theme.php`)**: Redesigned `contact.html` (2-column direct message form + 4-tile editable contact info & quick links) and `terms.html` (5-section sticky-TOC terms & privacy page with editable `data-fi-key` blocks).
- **Storefront Empty States & Auth (`shop/index.php`, `shop/account.php`, `shop/cart.php`, `assets/storefront.css`)**: Added Figma empty search results with removable active-filter chips, OTP-first customer login/verification card + empty orders state, and full-width empty cart card.
- **Payment Callback & Error/Maintenance Pages (`modules/shop/callback.php`, `403.php`, `404.php`, `500.php`, `maintenance.php`, `core-maintenance.php`, `api/system.php`)**: Wrapped payment success/failed views inside unified storefront header/footer; updated 403, 404 (with store search), 500 (with dynamic `SRV-500-XXX` reference code), and 503 maintenance page (preserving logo, maintenance badge, admin login & adding editable `eta` return time in admin settings).
- **Admin v3 Validation, Confirm Delete & Semantic Toasts (`modules/shop/views/products.php`, `assets/shop-admin.js`, `assets/admin-ux.js`, `assets/fi-design.css`)**: Added inline product form validation with error-count badge & banner, live products table skeleton state, Designer Edition v3 delete confirmation modal (`FastilieUX.confirm`), and unified bottom-left 4-tone semantic toast stack.

## [0.9.8.30] - 2027-01-01
### رفع باگ‌های UX/UI گزارش‌شده در تست زنده (رسانه، سئو، رنگ برند مشکی، هاب راه‌اندازی و هدر ویترین)
- **رفع خطای `grid is not defined` در کتابخانه رسانه (`assets/media-admin.js`):** اصلاح رفرنس کانتینر (`container`) در بارگذاری اسکلتون بدون `innerHTML` تا لیست فایل‌ها و تغییر نمای کارتی/لیستی بدون خطا کار کنند.
- **اصلاحات صفحه سئو (`admin/seo.php`):**
  - تشخیص داینامیک دامنه واقعی سایت به‌جای `https://example.ir` هاردکد در پیش‌نمایش گوگل و ساختار آدرس‌ها.
  - رفع شکستن سه‌خطی لیبل `(پیش‌فرض: blog/shop/product)` با قرار دادن متن لیبل داخل `<span>` و `display: inline` روی `<code>`.
  - یکدست‌سازی تمام دکمه‌های قدیمی `.s-btn` با کلاس استاندارد و قرصی `.fi-btn`.
- **رنگ پیش‌فرض برند = زغالی/مشکی (`fonts-manager.php`، `admin/settings.php`، `admin/layout.php`، `admin/index.php`):** بازگرداندن پیش‌فرض پنل به `charcoal` (`#18181B`) و تمیز کردن برچسب انتخابگر پالت به «زغالی» و «مرجانی».
- **آواتار هدر و دسترسی مستقیم پروفایل (`admin/layout.php`، `assets/fi-design.css`):** فعال‌سازی انیمیشن پیوسته آواتار هدر و افزودن لینک مستقیم «تنظیمات پروفایل و آواتار» در ابتدای منوی آواتار.
- **هاب راه‌اندازی و هدر ویترین (`assets/fi-design.css`، `shop/store-layout.php`):** چپ‌چین شدن دکمه‌های کارت‌های مسیر راه‌اندازی (RTL `justify-content: flex-end`)، افزایش کنتراست بج‌های `مسیر ۱/۲/۳` با پس‌زمینه سفید، و یکپارچه‌سازی هر ۴ لینک ناوبری ویترین فروشگاه در منوی میانی برای حذف فاصله اضافی هدر.

## [0.9.8.29] - 2027-01-01
### تکمیل پنل مدیریت (Toast، بازیابی رمز، اسکلتون زنده) + صفحات خطای ۴۰۳/۵۰۰ و یکدست‌سازی ویترین فروشگاه با فیگما
- **پنل مدیریت:**
  - افزودن سیستم اعلان لحظه‌ای شناور (`window.fiToast`) در `assets/admin-ux.js` و `assets/fi-design.css` با اتصال خودکار به `.fi-notice` در کل صفحات پنل.
  - افزودن جریان امن بازیابی رمز عبور مدیر (`?view=forgot`) در `admin/index.php` با کد ۶ رقمی هش‌شده (معتبر تا ۱۵ دقیقه، حداکثر ۵ تلاش) و ثبت در لاگ ممیزی.
  - اتصال بارگذاری اسکلتون زنده (`.fi-skeleton-card` / `.fi-skeleton-row`) به کتابخانه رسانه (`assets/media-admin.js`) و پیش‌نمایش CSV محصولات (`modules/shop/views/products.php`).
- **صفحات خطای اختصاصی:** ساخت `403.php` و `500.php` و یکدست‌سازی `404.php` با کارت ۲۴px و دکمه‌های قرصی + ثبت `ErrorDocument 403/500` در `.htaccess`.
- **ویترین فروشگاه (`assets/storefront.css`، `shop/checkout.php`):** یکدست‌سازی کامل با اسکرین‌های فیگما (بوم `#f5f6f8`، کارت‌های ۲۴px، گرید ۲ستونه فروشگاه کنار سایدبار فیلتر، دکمه قرصی حساب کاربری و سبد خرید زغالی، و نوار پرداخت ثابت پایین صفحه در موبایل تسویه‌حساب).

## [0.9.8.28] - 2027-01-01
### یکدست‌سازی کامل پنل مدیریت با دیزاین سیستم Designer Edition
- **یکپارچه‌سازی ۶ صفحه قدیمی پنل روی الگوی واحد `.fi-card` (`admin/health.php`، `admin/seo.php`، `admin/system.php`، `admin/updater.php`، `admin/site.php`، `modules/wp-migrator/admin.php`):**
  - نرمال‌سازی هندسه کارت‌ها (شعاع ۲۴px، حاشیه و سایه یکسان Designer Edition) بدون شکستن سلکتورهای جاوااسکریپت و ارتقای دکمه‌های قدیمی `btn-secondary` در `admin/site.php` به `fi-btn fi-btn--secondary fi-btn--sm`.
  - حذف کامل کارت‌های تودرتو (`.fi-card` داخل `.fi-card`) در هاب راه‌اندازی (`admin/views/setup-checklist.php`) و جایگزینی با زیرکارت‌های تخت `.fi-launch-card`.
- **حذف استایل‌های اینلاین و استانداردسازی کامپوننت‌های مشترک (`assets/fi-design.css`):**
  - انتقال استایل‌های اینلاین از مودال آپدیت گروهی CSV محصولات، راهنمای اتصال قالب (`theme-integration.php`)، نوار پیشرفت AI Sync، ماتریس دسترسی‌های RBAC، فرم‌های برگه و تاریخچه مهاجرت وردپرس به کلاس‌های تمیز و قابل استفاده مجدد در `fi-design.css`.
  - یکسان‌سازی تب‌های پرامپت (`.prompt-tabs`) با الگوی خط زیرین (Hairline Underline) پنل مدیریت.
  - افزودن کلاس‌های استاندارد بارگذاری اسکلتون (`.fi-skeleton`، `.fi-skeleton-line`، `.fi-skeleton-row`، `.fi-skeleton-card`) با پشتیبانی از `prefers-reduced-motion`.
- **تکمیل هدر صفحات مدیریت:** افزودن زیرعنوان فارسی هماهنگ (`subtitle`) به صفحات `admin/settings.php` و `modules/forms/admin.php`.

## [0.9.8.27] - 2027-01-01
### فاز فروشگاه — آپدیت گروهی قیمت/موجودی با CSV و اسلات `data-fi-shop="latest"` برای قالب‌های اختصاصی
- **آپدیت گروهی قیمت و موجودی با CSV/اکسل (`modules/shop/orders-tools.php`، `api.php`، `views/products.php`):**
  - خروجی کامل UTF-8 BOM از همه محصولات بدون سقف ۱۰۰تایی (`products_export_csv`).
  - پیش‌نمایش دقیق تغییرات (`products_csv_preview`) با پشتیبانی از اعداد فارسی/عربی، جداکننده کاما یا سمیکالن اکسل فارسی، و تطبیق خودکار بر اساس `id`، `sku` یا `slug`.
  - اعمال اتمیک (`products_csv_apply`) در یک تراکنش SQL (بدون دست زدن به تنوع‌ها و توضیحات) همراه با بازسازی صفحات SSR و اسلات‌های صفحه اصلی.
- **اسلات استاندارد `data-fi-shop="latest"` برای قالب‌های اختصاصی (`modules/shop/ssr.php`، `products-core.php`، `admin/views/theme-integration.php`):**
  - پخت خودکار و idempotent کارت‌های آخرین محصولات در فایل‌های HTML ریشه (با پشتیبانی از `data-fi-limit`، `data-fi-category` و اسلات‌های `product-title`، `product-price`، `product-compare-price`، `product-category`، `product-stock`، `product-image` و `product-link`).
  - رفع سقف ۱۰۰ محصول در `fi_shop_compile_all_products()` با استفاده از `fi_shop_products_list_all()`.

## [0.9.8.26] - 2027-01-01
### یکدست‌سازی کامل دسته‌بندی و تاریخ شمسی در تمام بخش‌های وبلاگ
- **کارت‌های `data-fi-blog="latest"` (`fi_blog_populate_card` در `modules/blog/lib.php`):** پر کردن اسلات `data-fi-slot="post-category"` (با حذف خودکار برچسب در صورت خالی بودن دسته‌بندی) و تبدیل تاریخ `post-date` به شمسی با `fi_jalali_date()`.
- **صفحه تکی مقاله (`post.html`) و لیست `/blog/` (`modules/blog/lib.php`):** همگام‌سازی کامل اسلات `post-category` (با حذف تمیز هنگام خالی بودن) و تاریخ شمسی (`fi_blog_format_jalali_date()`) در همه قالب‌های وبلاگ.

## [0.9.8.25] - 2027-01-01
### بهبودهای عمومی کالکشن‌ها، وبلاگ و اسکوپ `collections` در AI Sync
- **کالکشن‌ها (`modules/collections/collections-core.php` و `api.php`):**
  - افزودن توکن‌های سئو `{{item.seo_title}}` و `{{item.seo_desc}}` (با fallback هوشمند) در `fi_collections_render_tokens()`.
  - پاک‌سازی خودکار پوشه و `index.html` قدیمی هنگام حذف یا تبدیل آیتم به `draft` در `fi_collections_rebuild_static()`.
  - افزودن اکشن عمومی و امن `import_seed` برای درون‌ریزی فایل‌های `data/*-seed.json` در قالب‌های دارای اسکیمای کالکشن.
- **وبلاگ (`modules/blog/lib.php`):** پر کردن اسلات `data-fi-slot="post-category"` و نمایش خودکار تاریخ شمسی (`fi_jalali_date`) در حلقه کارت‌های وبلاگ.
- **AI Sync (`ai-sync-manager.php`، `api/ai-sync.php`، `admin/ai-sync.php`، `assets/ai-sync.js`):** افزودن اسکوپ کامل `collections` (خروجی، پیش‌نمایش، بکاپ/بازگردانی و اجرای مرحله‌ای).

## [0.9.8.24] - 2027-01-01
### پایدارسازی کامل AI Sync، رفع ۶ باگ هسته و اجرای مرحله‌ای با نوار پیشرفت
- **رفع خطای مرگبار روی هاست بدون `php-mbstring` (`core.php`):** افزودن polyfill امن `mb_check_encoding()`.
- **رفع سقف پنهان ۱۰۰ محصول (`ai-sync-manager.php`):** افزودن `fi_ai_sync_load_all_shop_products()` با صفحه‌بندی حلقه‌ای برای خروجی، شمارش و اسنپ‌شات.
- **امن‌سازی کامل آپدیت محتوایی فروشگاه (`modules/shop/products-core.php` و `ai-sync-manager.php`):** افزودن `fi_shop_product_update_content()` که صرفاً فیلدهای متنی/رسانه‌ای/ویژگی‌ها را به‌روزرسانی می‌کند و هرگز به قیمت، موجودی و تنوع‌ها (`shop_variants`) دست نمی‌زند؛ ذخیره متای سئوی محصول در مسیر استاندارد `seo.json`.
- **تکمیل فیلدهای کمپین‌ها و ذخیره استاندارد (`ai-sync-manager.php`):** خروجی و همگام‌سازی کامل فیلدهای کمپین (`kind`، رنگ‌ها، زمان‌بندی، تصاویر دسکتاپ/موبایل) و ذخیره از طریق `fi_campaigns_save()`.
- **حذف آپلود دوگانه و استریم امن ZIP (`ai-sync-manager.php`، `api/ai-sync.php`، `admin/ai-sync.php`، `assets/ai-sync.js`):** ذخیره یک‌باره بسته با `job_id`، استریم ۶۴ کیلوبایتی با شمارش بایت‌های واقعیِ بازشده، قفل هم‌زمانی، اجرای مرحله‌ای (`apply_chunk`) با `idempotency_key`، نوار پیشرفت ساده فارسی و تلاش مجدد خودکار.

## [0.9.8.23] - 2027-01-01
### رفع باگ‌های پروفایل/آواتار هدر، به‌روزرسانی GitHub و ویرایش ماتریس دسترسی
- **رفع باگ عدم نمایش آواتار و نام مالک در هدر (`admin/layout.php`، `assets/fi-design.css`، `assets/system-admin-ext.js`):** مقداردهی صحیح `$siteCfg` در `fi_admin_shell_start()` و رندر مستقیم اسپرایت ۴‌فریمی کاراکتر انتخاب‌شده در هدر بالا با حرکت نرم دوره‌ای (Idle Wiggle هر ۱۲ ثانیه) + انیمیشن روان روی هاور.
- **رفع باگ مقایسه نسخه GitHub و پیام اشتباه (`updater.php`، `api/updater.php`، `admin/updater.php`):** افزودن وضعیت `is_ahead` و `relation` (`update_available | up_to_date | ahead`) تا وقتی نسخه نصب‌شده جدیدتر از انتشار رسمی GitHub است، پیام شفاف و دقیق نمایش داده شود.
- **حذف نوار تب تکراری بالای صفحه به‌روزرسانی (`admin/updater.php:28`).**
- **تکمیل فرم ویرایش مدیر موجود (`admin/system.php` و `assets/system-admin-ext.js`):** افزودن نقش `seo` و چک‌باکس‌های قابل ویرایش ماتریس دسترسی.

## [0.9.8.22] - 2026-12-31
### Phase 3 — یکپارچه‌سازی JSON اسکنر بصری با AI Sync و استانداردسازی قالب پیش‌فرض
- **یکپارچه‌سازی کامل `AI Sync` با اسکنر بصری و HTML Baker (`ai-sync-manager.php`):**
  - در `fi_ai_sync_build_pack()`، فایل‌های HTML جدید به‌صورت خودکار با `fi_scan_site()` اسکن و بدون بازنویسی مقادیر قبلی وارد خروجی JSON می‌شوند (بدون نیاز به باز کردن دستی ویرایشگر بصری).
  - در `fi_ai_sync_apply_pack()`، پس از ذخیره `content.json`، تغییرات متنی و تصویری بلافاصله با `fi_bake_content_into_html()` درون فایل‌های HTML استاتیک پخت می‌شوند.
- **استانداردسازی قالب پیش‌فرض (`starter-theme.php` و `assets/shop.js`):** افزودن حالت خالی استاندارد فارسی (`.fi-st-empty`) به‌جای کارت مصنوعی «۰ تومان»، وضعیت لودینگ (`.fi-st-loading`) و بهینه‌سازی ریسپانسیو موبایل بدون سرریز افقی (`overflow-x: hidden`).

## [0.9.8.21] - 2026-12-31
### Phase 2 — داشبورد دو‌حالته شروع، مسیر ۴گامه ساخت قالب/ماژول و ماتریس دسترسی‌ها
- **ماتریس دسترسی‌ها و نقش متخصص سئو (`rbac.php` و `admin/system.php`):** افزودن نقش پیش‌فرض `seo` (متخصص سئو و بهینه‌سازی) + امکان شخصی‌سازی تک‌تک مجوزها با چک‌باکس ماتریسی برای هر مدیر (ذخیره‌سازی امن در `storage/admin-perms.json` بدون اجازه ارتقای دسترسی به کلیدهای سیستمی).
- **داشبورد دو‌حالته (`admin/index.php` و `admin/views/setup-checklist.php`):** نمایش مرکز شروع ۳‌مسیره (ادامه با قالب پیش‌فرض، ساخت قالب اختصاصی با فیگما/AI/کلونر، و مهاجرت از وردپرس) در سایت‌های تازه‌نصب به‌جای کارت‌های صفر، همراه با دکمه ورود به داشبورد عملیاتی و بازگشایی مجدد.
- **مرکز ۴گامه ساخت قالب و ماژول (`admin/views/theme-integration.php`):** بازطراحی جریان اتصال قالب در ۴ گام شفاف (طراحی/کلونر ← ساخت ماژول PHP پیش از فرانت ← اتصال تیکه‌تیکه HTML با هدر/فوتر یکسان ← پیش‌نمایش امن و انتشار) همراه با راهنمای اختصاصی مهاجرت وردپرس.

## [0.9.8.20] - 2026-12-31
### Phase 1 — پاک‌سازی کدهای مرده، رفع باگ CSS و تثبیت هدر/فوتر ۳‌حالته
- **حذف کامل ۶ فایل مرده و بازمانده معماری قبلی:** حذف `onboarding-helper.php`، `admin/onboarding.php`، `admin/audience.php`، `admin/views/content-tabs.php`، `admin/views/audience-tabs.php` و `admin/views/settings-tabs.php` همراه با پاک‌سازی ارجاعات قدیمی.
- **رفع باگ ۴۰۴ استایل در `hooks.php`:** جایگزینی لینک‌های ناموجود `/assets/fi-tokens.css` و `/assets/fi-ui.css` با `/assets/fi-design.css` در صفحه ماژول غیرفعال.
- **حل ریشه‌ای باگ هدر/فوتر دوتایی و برگشت Fallback:** افزودن وضعیت صریح `slot_modes` (`auto | partial | theme | none`) در `partials-manager.php`، `api/partials.php` و `shop/store-layout.php` (حذف هدر/فوتر دیگر Fallback پیش‌فرض را برنمی‌گرداند) و افزودن بررسی `header_footer_conflict` در اعتبارسنجی پیش‌نمایش امن (`site-staging.php`).

## [0.9.8.19] - 2026-12-31
- **Removed Mandatory Onboarding Wizard**: `admin/setup.php` now auto-installs the starter theme if absent, writes `onboarding-done.flag`, and redirects straight into `/admin/index.php`; `/admin/onboarding.php` redirects directly to Dashboard and onboarding banners were removed from `admin/views/setup-checklist.php`.
- **Restored Clean 0.9.7.3 Explicit IA (4 Groups, Zero 2-Layer Tabs)**: Rebuilt `fi_admin_nav_items()` in `admin/layout.php` into 4 explicit sidebar groups (`سایت و صفحات`, `محتوا و مخاطبان`, `فروشگاه`, `سئو و سیستم`) with direct sidebar items for every module (including `برگه‌ها` and `مجموعه‌ها`); removed overlapping `content-tabs.php`, `audience-tabs.php`, and duplicate `settings-tabs.php` layers in favor of a single unified `admin/views/settings-nav.php` bar.
- **WordPress Migrator Persistence & History Logs**: Persisted `site_url` + `rest_token` securely in `storage/modules/wp-migrator/connection.json` (auto-loaded in Step 1 and Delta Sync with a clear button); added `list_jobs` / `get_job` API endpoints and an interactive «تاریخچه و گزارش‌های مهاجرت قبلی» viewer in `modules/wp-migrator/admin.php` + `assets/wp-migrator.js`; persisted REST fetch errors and per-batch created/updated/skipped/failed counts into job logs.
- **Release Sync**: Bumped `VERSION`, `core.php`, `release-manifest.json`, and `tests/run-tests.php` to `0.9.8.19`.

## [0.9.8.18] - 2026-12-31
- **Admin Navigation & Module Installer**: Unified system breadcrumbs (`ابزارها و سیستم`) and sub-nav tabs across `wp-migrator`, `updater`, and `health`; fixed duplicate dropzone and checkbox styling in the ZIP module installer (`admin/views/profile-card.php`, `assets/admin-widgets.js`).
- **Product Modal V3 & Blog Cover Media Picker**: Rebuilt `#productDrawer` into the 2-column V3 split layout preserving all existing fields/IDs (`modules/shop/views/products.php`, `assets/shop-admin.js`, `assets/fi-design.css`); wired `#postCoverEmptyHint` and `#postCoverPreview` directly to the global media picker (`modules/blog/admin.php`).
- **Storefront V3 Starter Theme & Blog Templates**: Unified Home Page starter theme (`starter-theme.php`, `assets/shop.js` with `data-fi-limit`), Blog Index (`modules/blog/templates/index.html` with category filter pills, featured hero card, reading time, and conditional cover thumbnails), and Blog Single Post (`modules/blog/templates/post.html` 2-column layout with author row and related product sidebar) with `shop/store-layout.php` header/footer and `#111827` palette.
- **WordPress Migrator (SVG & Media Scope Filter)**: Fixed `.svg` import rejection for `text/xml`/`application/xml` MIME types and non-`media/` ZIP paths while retaining `fi_wpm_sanitize_svg()`; added Step 2 Media Filters (`media_scope: 'used' | 'all'` and `include_svg`) across `admin.php`, `wp-migrator.js`, `api.php`, `engine.php`, and `importer-media.php`.
- **Release Sync**: Bumped `VERSION`, `core.php`, `release-manifest.json`, and `tests/run-tests.php` to `0.9.8.18`.

## [0.9.8.17] - 2026-12-31
### Changed — Complete Tier C Visual Redesign (7/7 Pages, V3 Light-Mode)
- **Batch 2 (Remaining 4 Tier C Pages):**
  - **`admin/setup.php`**: Locked to V3 light-mode centered card (`472px`), removed dark-mode anti-flash script, `#fiThemeToggle`, `data-accent`, and inline styles; cleaned copy to plain Persian («مدیریت سایت»).
  - **`admin/views/setup-checklist.php`**: Removed all 12 inline `style="..."` declarations using `.fi-cl-*` token classes in `assets/fi-design.css`, moved progress bar width to `data-pct` + JS, added `tabular-nums`, and simplified copy.
  - **`admin/visual-editor.php`**: Locked toolbar/sidebar chrome to V3 light-mode tokens (`#f3f4f6` / `#ffffff` / `#f5f6f8` / `#18181b` / `#e5e7eb`), removed dark-mode script, `#fiThemeToggle`, `data-accent`, `#4f7cff` purple SERP title, and inline `style="..."` attributes; upgraded `#veSeoNoindex` to a `role="switch"` pill toggle while preserving 100% of JS IDs and iframe canvas logic.
  - **`admin/onboarding.php`**: Locked to V3 light-mode tokens (`24px` master cards, `999px` pill buttons/inputs, `14px` inner bands, semantic success/warning/danger alerts), replaced dark-purple `.ob-term` (`#161427`/`#2a2744`) with light `#f5f6f8`, removed dark-mode script, `#fiThemeToggle`, `data-accent`, and all inline `style="..."` attributes (progress fills and brand swatch dot initialized via `data-*` + JS), and cleaned copy to plain Persian.
- **Batch 1 (First 3 Tier C Pages — re-audited clean):**
  - **`modules/campaigns/admin.php`**: Removed inline `style="..."` attributes and hardcoded purple `#6548dc` fallbacks (replaced with neutral charcoal `#18181b` / `.fi-cm-thumb-text`), upgraded campaign enabled toggle to a `role="switch"` pill switch wired to hidden `#cmEnabled`, added `tabular-nums` on clicks and `nowrap` on row actions, and removed raw HTML jargon.
  - **`admin/views/theme-integration.php`**: Removed all 16 inline `style="..."` declarations, replaced nested bordered boxes with clean `#f5f6f8` inner bands and semantic status badges (`fi-band-ok`, `fi-ti-*` token classes), switched prompt textarea to crisp `14px` radius, locked explicit `dir="ltr"` on URLs/override hints, and replaced internal `.js` filenames in copy with plain Persian.
  - **`modules/wp-migrator/admin.php` & `assets/wp-migrator.css`**: Upgraded panels to `24px` V3 master cards, replaced boxed rounded tabs with pure hairline underline tabs, upgraded `#wpmConvertCurrency` and `#wpmPubProductsOnly` to `role="switch"` pill toggles, removed inline `style="width:0%"` from `#wpmProgressFill`, added `tabular-nums` on KPIs/progress/tables, and cleaned raw technical jargon (`REST API`, `Delta Sync`, `JSON`).
- **Release & Docs Sync**: Bumped `VERSION`, `core.php` (`FASTILIE_VERSION`), `release-manifest.json`, and `tests/run-tests.php` to `0.9.8.17` with all 12 core `.md` docs retained.

## [0.9.8.16] - 2026-12-31
### Changed — Figma Screen Polish Batch 1
- **Order Status & Tracking modal** (`modules/shop/views/orders.php`, `assets/shop-admin-ops.js`): Split modal header badge, read-only shipping method, `dir="ltr"` tracking/mobile fields, `14px` note textarea, and `.fi-pill-switch` auto-notify SMS/email toggles.
- **Blog Post Editor** (`modules/blog/admin.php`, `modules/blog/api.php`): Breadcrumb back arrow + status badge, excerpt helper text, cover hint, explicit `dir="ltr"` slug wrap/input, and optional backward-compatible `allow_comments` / `is_featured` toggles.
- **Page Editor** (`admin/site.php`, `admin/layout.php`, `assets/fi-design.css`): 2-column editor layout with breadcrumb back arrow, `dir="ltr"` `fastilie.ir/` slug wrap/input, `14px` textarea radius, pill switches for `auto_inject` / `auth_required`, and SEO title/meta description fields.

## [0.9.8.11] - 2026-12-30
### Fixed
- **Global Custom Dropdown Reset (`.fi-csel-opt`)**: Added full `<button>` reset (`display: flex`, `width: 100%`, `border: 0`, `background: transparent`, right-aligned text, `font-family: inherit`) and vertical flex stacking in `.fi-csel-menu > div` so all custom `<select>` dropdowns across Shop, Blog, Media, Campaigns, Users, SEO, Fonts, and System render as crisp stacked rows instead of bordered inline buttons.
- **System Tab Link Consistency**: Unified Cmd+K quick-search links in `admin/layout.php` (`?tab=db`, `?tab=rbac`, `?tab=ops`) with `admin/settings.php` and `admin/system.php`.
- **Brand & Persian UX Polish**: Standardized «فستی‌لای» spelling across sidebar, updater, fonts, and setup; localized default `owner` display label in topbar; removed unfinished dark-mode toggle pills from `admin/settings.php` and cleaned English technical jargon from navigation labels.

### Changed
- **1-Click Unified Audience Inbox**: Removed the extra intermediate hub click on `مخاطبان` (`admin/audience.php` routes directly to the first active module) and added a shared 1-click top-level hairline switcher (`admin/views/audience-tabs.php`) across Forms, Reviews, and Users.
- **Two-Layer Calm Settings (`admin/settings.php`)**: Removed duplicated Shop settings (already inside Shop) and duplicated AI Sync (already inside Content); kept everyday Brand/Fonts/SEO settings upfront and placed Technical & Maintenance items in a clean collapsible `<details class="fi-set-advanced">` section with live update/maintenance status badges.
- **Pages-First Content Hub (`admin/content.php`)**: Promoted Site Pages (with 1-click Visual Editor) above module rows with clearer plain-Persian descriptions.

## [0.9.8.10] - 2026-12-30
### Full Dark Mode, UI/UX Polish & Populated-Data Audit
- **Full Dark Mode (Charcoal & Brand Violet)**: Restored anti-flash dark-mode script and `#fiThemeToggle` across admin topbar, login, setup, onboarding, and visual editor; added complete `[data-theme="dark"]` neutral charcoal and `[data-theme="dark"] [data-accent="violet"]` high-contrast palettes (`#7c3aed` with crisp white text) in `assets/fi-design.css`; fixed dark-mode surfaces on popovers, drawers, modals, dropzones, media folder badges, and orders bulk bar.
- **UI/UX Overhaul (Sections 1 & 2)**: Crisp `1px` offset focus rings (zero double border or blurred glow), equal-height content hub cards, restored `.sys-card` styling & `.fi-hidden` helper, centered confirmation modals, single-line blog/order row actions, single-line orders bulk capsule (`fi-csel-wrap`), inline storefront color row, plain-Persian payment/form/shop/system copy, and updated `admin/setup.php` & `admin/onboarding.php` styling.
- **Bug Fixes**: Fixed custom-owner login loop in `core.php` (`fi_logged_in()`), fixed mobile sidebar drawer toggle (`body.fi-sidebar-open` + `.is-open`), fixed `Ctrl+K` command palette visibility (`open` class on `.fi-cmdk-backdrop`), fixed `toast()` error/success class mapping and `confirm()`/`copyModal()` canonical button classes in `assets/admin-ux.js`, and replaced external `<image>` wrappers in `assets/logo.svg` & `assets/favicon.svg` with a self-contained pure-vector monogram.
- **Security Guard**: Added `tests/.htaccess` guard flagged by `admin/health.php`.

## [0.9.8.6] - 2026-12-29
### Unified Designer Edition Admin UI (Single CSS Architecture)
- **Zero Legacy CSS Sprawl**: Deleted all 5 overlapping legacy admin stylesheets (`fi-tokens.css`, `admin.css`, `admin-widgets.css`, `fi-ui.css`, `admin-pages.css`) and consolidated the entire admin panel into a single clean semantic stylesheet (`assets/fi-design.css`).
- **Designer Edition Shell & Visual Language**: Floating full-pill topbar with Jalali date badge, airy full-height white sidebar with 4px right-edge active indicator bar, 24px master cards, full-pill inputs and buttons, hairline underline tabs, and Light-first high-contrast surfaces.
- **Switchable Panel Accent (Charcoal Default / Brand Violet)**: Added persisted `admin_accent` setting (`charcoal` default, `violet` optional) via `fonts-manager.php` + `/api/fonts.php` with a live 1-click switcher in Settings Hub (`admin/settings.php`).
- **Dashboard Overhaul (`admin/index.php`)**: Added 2-column Hero Showcase + Master Performance Card with SVG Donut Ring and Soft Peach/Mint borderless stat tiles driven by live RBAC-filtered metrics.
- **Targeted UX Bug Fixes**: Auto-upload on font drop/selection in `admin/fonts.php` (eliminating redundant bottom upload button); contextual dark-capsule bulk bar in `modules/shop/views/orders.php` (hidden at 0 orders and until 1+ row checked); symmetric 2-column form grid in `modules/shop/views/shipping.php`; independent hairline underline tabs + real 3-step horizontal Stepper inside Import in `admin/ai-sync.php`.

## 0.9.8.2 (2026-12-29)
- **Unified Design System v2 (Benchmarked on Settings Page)**:
  - Centered symmetric `.fi-content` (`max-width: 1400px; margin-inline: auto`), eliminated stray sidebar scrollbar (`.fi-sidebar { overflow: hidden }`), replaced the legacy 3-section profile popover with a clean single-row sidebar footer (avatar + name + Persian role without `(Owner)/(Admin)` + direct CSRF logout icon button).
  - Calmed `.fi-btn--ghost` hover/text tokens, added thin modal scrollbars, balanced Dashboard KPI grid to 4 columns on desktop, added Persian file-accept labels in `assets/admin-widgets.js`, and placed a direct **همگام‌سازی هوش مصنوعی** row in `admin/content.php` while removing topbar clutter from Shop.
  - Rewrote all 6 Shop internal views (`payments`, `orders`, `storefront`, `categories`, `coupons`, `shipping`), `admin/audience.php`, `admin/content.php`, `admin/index.php`, all 7 Content & Audience module pages (`blog`, `campaigns`, `collections`, `forms`, `media`, `reviews`, `users`), and all Settings/Tools internal pages (`ai-sync`, `site`, `system`, `seo`, `fonts`, `health`, `updater`, `wp-migrator`, `admin/views/*`) with flat Settings-benchmark cards, global horizontal `.fi-toggle-row` checkboxes, zero nested `<main>` tags, and zero technical English jargon in visible Persian UI.
- **Automated GitHub Release CI (`.github/workflows/build-release.yml`)**: Added automatic `push` trigger on `main` when `VERSION` changes (in addition to `workflow_dispatch`) with `concurrency` protection and excluded `config/site.json` and `storage/updater-cache.json` from release archives.
- **Ghazi Audit & Immutable Version Bump**: Added automated Design System v2 & CI Release gates to `tests/verify-audit.php` and `tests/run-tests.php`, bumping all manifests to `0.9.8.2`.

## 0.9.8.1 (2026-12-29)

- **Automatic Update Badge & 12-Hour Local Cache (`updater.php`, `api/updater.php`, `admin/layout.php`, `admin/settings.php`, `assets/admin-ux.js`)**:
  - Added `fi_updater_cache_read()`, `fi_updater_cache_write()`, `fi_updater_cache_clear()`, and `fi_updater_check_cached()` storing lightweight release check results in `storage/updater-cache.json` with a 12-hour TTL (and 1-hour error backoff) plus automatic invalidation after successful core updates or manual version changes.
  - Added `GET /api/updater.php?mode=cached` and non-blocking idle background polling (`initUpdateBadgeCheck()` in `assets/admin-ux.js`) for `owner` accounts so the admin panel never stalls on GitHub network latency.
  - Surfaced a warning badge (`۱`) on the **تنظیمات** sidebar item and a **`نسخه جدید vX.Y.Z`** pill on the **بروزرسانی هسته** row in `admin/settings.php` whenever a newer GitHub release is available.
- **Immutable Release Version Bump (`core.php`, `VERSION`, `release-manifest.json`, `README.md`, `README-FA.md`, `docs/RELEASE.md`)**: Bumped Fastilie to `0.9.8.1` to keep cache-busting and updater version comparisons exact.

## 0.9.8.0 (2026-12-29)

- **Admin UI/UX Polish — Phases 1–3 (`admin/layout.php`, `admin/settings.php`, `admin/content.php`, `modules/shop/views/products.php`, `modules/shop/admin.php`, `assets/admin.css`, `assets/fi-ui.css`, `assets/shop-admin.js`, `icons.php`)**:
  - **Sidebar & Profile Popover**: Unified sidebar label `خانه` → `داشبورد`, fixed collapsed-sidebar profile popover clipping (`overflow: visible` + side flyout), replaced generic 2-people icon with monogram avatar + Persian role subtitle, tamed sidebar scrollbar, and removed redundant site link from the popover.
  - **Flat Settings & Clean Content Hubs**: Redesigned `admin/settings.php` into flat Apple HIG/Linear grouped rows with icons, live status pills, and trailing arrows (zero inline `style=`); cleaned `admin/content.php` tiles (`مجموعه‌ها`), sanitized raw `{{SEO_TITLE}}` template tokens with a `قالب داینامیک` badge, and calmed repeated primary row buttons to secondary/ghost.
  - **Centered 2-Column Product Editor Modal**: Replaced the cramped left-edge legacy drawer with a centered Shopify-style 2-column modal (`.fi-drawer.fi-product-modal`) with a sticky footer, Persian product type badges (`فیزیکی ساده`, `متغیر`, `فایل دانلودی`), and complete modal state reset on new product creation.
  - **Offline Icon Pack (`icons.php`)**: Added `credit-card`, `truck`, `sparkles`, `layers`, and `download` SVG icons so zero admin views fall back to generic document icons.
- **Direct GitHub Releases Updater — Zero API 403 (`updater.php`, `api/updater.php`, `.github/workflows/build-release.yml`)**: Removed `api.github.com` dependency (which triggered HTTP 403 rate limits on shared hosting) and switched version checks and downloads to direct `releases/latest` redirect + `Fastilie-latest.zip` (+ optional `Fastilie-latest.zip.sha256`).
- **cPanel MultiPHP `.htaccess` Preservation (`updater.php`)**: Added `fi_updater_extract_htaccess_php_handler()` and `fi_updater_merge_htaccess()` so core updates preserve `# php -- BEGIN cPanel-generated handler` blocks instead of resetting host PHP versions.
- **Unified Dashboard Setup Checklist (`admin/index.php`, `admin/views/setup-checklist.php`)**: Removed the duplicate `#dashQuickStart` inline block and consolidated all onboarding steps into the single RBAC-aware `#fiSetupChecklist` component.
- **Clean Single-Package Version Bump (`core.php`, `VERSION`, `release-manifest.json`, `README.md`, `README-FA.md`)**: Bumped Fastilie to `0.9.8.0` under the single unified release package model (`single-unified-github-release`).

## 0.9.7.8 (2026-12-28)

- **AI Content Sync Full Shop Support (`ai-sync-manager.php`)**: Added Shop product `image`, `gallery`, and in-description local image extraction into ZIP exports and safe import/ZIP-mapping (blocking unsafe `javascript:`/`data:` URLs while keeping `price`, `sale_price`, `stock`, `variants`, and `orders` strictly locked), added `shop.categories` (`name`, `description`) export/plan/apply, and extended automatic snapshot & 1-click rollback to cover Shop products and categories.
- **Sequential AI Sync UX & Shop Preset (`admin/ai-sync.php`, `assets/ai-sync.js`)**: Redesigned AI Sync into a clear sequential flow with 4 one-click presets including a dedicated Shop preset (`فقط فروشگاه و محصولات`), explained disabled states (`#aiApplyHint` and SQL activation link when Shop is off), collapsible raw JSON paste, and human-readable Jalali backup timestamps.
- **Admin Language Cleanup (`admin/ai-sync.php`, `admin/site.php`, `admin/index.php`)**: Replaced raw engineering jargon (`اسکیما 1.2`, `Dry-Run`, `Patch`, `XSS-Safe`, `Slug`) with clear Persian labels and removed the technical `موتور: JSON` pill from the Dashboard hero header.

## 0.9.7.7 (2026-12-28)

- **WP Migrator Pause/Resume Fix (`assets/wp-migrator.js`, `modules/wp-migrator/admin.php`)**: Fixed stuck `state.running` flag on Pause → Resume by clearing `batchTimer`, resetting `state.running` in `finally`, and adding a live status badge.
- **Safe SVG Sanitization & Non-Image Skip (`modules/wp-migrator/security.php`, `modules/wp-migrator/importer-media.php`)**: Added `fi_wpm_sanitize_svg()` (DOM + strict regex fallback; blocks PHP polyglots, XXE `DOCTYPE`/`ENTITY`, scripts, `foreignObject`, `on*` handlers, and unsafe URIs) so valid WordPress SVGs import cleanly, while non-image attachments (`application/json`, `font/sfnt`, fonts, PDFs, videos) are skipped cleanly without red error spam.
- **PHP Version & `.htaccess` Override Diagnostics (`core-utils.php`, `admin/setup.php`, `admin/health.php`)**: Added `fi_detect_htaccess_php_override()` to scan current and parent `.htaccess` files for legacy `AddHandler`/`SetHandler` PHP directives, surfaced `PHP_SAPI` and active `php.ini`, and added cache-busting "بررسی مجدد" buttons in Setup and Health.
- **Simplified Migrator UX & Product Filters (`modules/wp-migrator/admin.php`, `assets/wp-migrator.js`, `assets/wp-migrator.css`, `modules/wp-migrator/api.php`, `modules/wp-migrator/engine.php`, `modules/wp-migrator/importer-shop.php`)**: Added 1-click selection presets, live product→media dependency warning, collapsible advanced settings, `published_products_only` filter, and optional product category filtering.

## 0.9.7.6 (2026-12-27)

- **Admin Anti-Cache Headers & Live RBAC Reload (`admin/layout.php`, `admin/system.php`)**: Added `Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0`, `Pragma: no-cache`, `Expires: 0`, and `X-LiteSpeed-Cache-Control: no-cache` to all `/admin/*.php` responses, and switched post-mutation admin redirects to cache-busting `/admin/system.php?tab=rbac&_t=...` so staff lists stay fresh across browsers and LiteSpeed hosts.
- **Zero-Loss JSON → SQL Admin Sync (`rbac.php`)**: Added idempotent `fi_rbac_sync_json_admins_to_sql()` inside `fi_rbac_ensure_sql_ready()` so staff accounts created in JSON mode (`storage/admins.json`) automatically migrate into SQL `fi_admins` when SQLite/MySQL is enabled.
- **Shop Manager Dashboard & Clarity (`admin/index.php`, `admin/system.php`)**: Added Shop & Orders dashboard shortcuts for `shop_manager` and explicit warnings when the `shop` module or SQL engine is inactive.
- **GitHub CI & Release Hygiene (`VERSION`, `.gitignore`, `storage/.htaccess`, `storage/modules/.htaccess`, `tests/`)**: Synced version metadata across `VERSION`, `README.md`, `README-FA.md`, and `CHANGELOG.md`, preserved storage `.htaccess` guards, and updated `tests/verify-audit.php` and `tests/run-tests.php` for `0.9.7.6`.

## 0.9.7.5 (2026-12-27)

- **Real Page SEO Sync & HTML Baking (`seo-manager.php`, `ai-sync-manager.php`)**: Connected `pages.*.seo` directly to `storage/seo.json` via `fi_seo_save_page()` (ending `content.json['seo']` split-brain), baked `<title>`, `<meta name="description">`, and `<link rel="canonical">` atomically into root `.html` files, and added `seo.json` + unified reviews snapshot/rollback.
- **Blog Tags, In-Body Images & Safe Video Allowlist (`ai-sync-manager.php`)**: Added `tags` support on blog posts, automatic extraction of local in-body `<img src="/...">` into ZIP exports, and strict allowlist sanitization preserving `<a href>`, `<video>`, and HTTPS Aparat/YouTube `<iframe>` embeds while stripping malicious frames and event handlers.
- **Scheduled Drip-Feed Reviews & Persian Slugs (`modules/reviews/reviews-core.php`, `assets/client.js`, `admin/ai-sync.php`)**: Enabled Persian/Unicode `target_id` slugs, staggered `created_at` and `reply_at` timestamps with idempotent SQL migration `002_reviews_reply_at`, Drip-Feed hiding of future reviews/replies on public endpoints, `created_at DESC` ordering, and safe Persian date rendering in `assets/client.js` (schema `1.2`, backward-compatible with `1.0` and `1.1`).

## 0.9.7.4 (2026-12-27)

- **Safe Updater Ordering & Guard (`core.php`, `updater.php`)**: Guarded `repo-manager.php` with `is_file()` in `core.php` and ordered `updater.php` to always write `core.php` last.
- **AI Content Pack Sync Phase 2 & UI Polish (`ai-sync-manager.php`, `api/ai-sync.php`, `admin/ai-sync.php`, `assets/ai-sync.js`, `admin/site.php`, `assets/admin-pages.css`, `assets/site-admin.js`)**: Added `reviews`, `campaigns`, and text/SEO-only `shop` scopes (strictly locking prices/stock/orders), fixed staging preview dropdown overlap, and added instant copy confirmation + clipboard fallback on all AI prompt buttons.

## 0.9.7.3 (2026-12-23)

- **Minimal Setup, 2-Step Onboarding UX, Starter Seeder & Optional Manual Updater SHA-256 (`admin/setup.php`, `admin/onboarding.php`, `onboarding-helper.php`, `updater.php`, `api/updater.php`, `admin/updater.php`)**: Redesigned `admin/setup.php` into a single centered matte card with a 1-line token guide and compact 5-chip password strength bar; streamlined `admin/onboarding.php` into a 2-step flow with icon radio cards (site type + theme source, zero tabs), amber contract confirmation checkbox, tabbed desktop/mobile preview, and idempotent starter content seeding (1 blog post + 1 shop product when empty); made SHA-256 optional in manual ZIP updater uploads while keeping GitHub release verification strict.
- **Declarative Homepage Blog Slot & Portable Theme Keys (`modules/blog/lib.php`, `site-publish.php`, `theme-bridge.php`, `docs/THEME-CONTRACT.md`)**: Added idempotent build-time baking for `data-fi-blog="latest"` (`data-fi-limit`, preserving `<template data-fi-template="post-card" hidden>` and non-slot Alpine/script bytes verbatim) triggered on post publish and theme publish, and added 12 standard portable `data-fi-key` keys (`fi_theme_bridge_standard_keys()`) to AI master prompts.
- **P1 & P2 Hardening (`hooks.php`, `site-manager.php`, `assets/fi-ui.css`, `assets/storefront.css`, `assets/admin.css`, `assets/admin-pages.css`, `admin/{health,updater,seo}.php`)**: Surfaced module `bootstrap.php` runtime exceptions in `fi_modules_diagnostics()`, encapsulated hook state via `fi_hooks_state()`, audited all 8 remaining JS files for zero dynamic `innerHTML`, enforced `:focus-visible`, `overscroll-behavior: contain`, `prefers-reduced-motion`, and zero `transition: all`, reduced unnecessary `@` suppressions, unified flat matte buttons, and eliminated inline `style=` sprawl in Health, Updater, and SEO screens.
- **Module Contract v1 & Tier Separation (`docs/MODULE-CONTRACT.md`, `docs/starter-module/`, `modules/*/module.json`, `admin/layout.php`)**: Standardized all 8 modules on `api_version: "1"` (6 default: `blog`, `campaigns`, `forms`, `media`, `reviews`, `users`; 2 optional: `shop`, `wp-migrator`), unlocked `users` in `corporate` profile, added auto-grouped third-party sidebar sections, and shipped a copy-pasteable `starter-module` template.
- **Core Cleanup & Staging Theme Contract (`core.php`, `core-scanner.php`, `site-staging.php`, `site-manager.php`, `assets/client.js`)**: Lazy-loaded 5 admin-only subsystems off public requests, added explicit `data-fi-key` content-binding seam, implemented `fi_site_validate_theme_contract()` with `theme.validate_staging` hook, tightened reserved publish paths, and preserved `storage/modules/.htaccess` in release builds.
- **Admin UX, IA & UI Unification (`admin/site.php`, `admin/views/profile-card.php`, `admin/views/settings-nav.php`, `admin/health.php`, `admin/updater.php`, `assets/fi-ui.css`, `assets/admin-pages.css`)**: Added the Staging Theme Contract Report Card, `fi_modules_diagnostics()` manifest mismatch warnings, grouped settings tabs, unified card/button/tab geometry, and replaced hardcoded light colors and inline styles with dark-safe `--fi-*` semantic primitives.
- **Frontend Hardening & CI Sync (`assets/admin-ux.js`, `assets/storefront.js`, `.github/workflows/validate.yml`)**: Replaced the last native `window.prompt()` with a custom RTL `promptDialog` modal (`FastilieUX.prompt`), hardened mini-cart attribute escaping and tab pane lookups in `storefront.js`, and synced `validate.yml` with `verify-audit.php`, `modules/` JS linting, and design-hygiene gates.
- **Storage Contract & Unified Content Lock (`core.php`, `starter-theme.php`, `admin/onboarding.php`)**: Fixed `fi_write(array $data, ?string $root = null)` to respect alternate roots (matching `fi_read()`); added `fi_update_content()` wrapping `fi_with_lock('content_json')` and migrated `starter-theme.php` and `admin/onboarding.php` onto it.
- **Core Service Decomposition & Readability (`core.php`, `core-scanner.php`, `core-utils.php`, `core-maintenance.php`, `api/save.php`, `site-manager.php`)**: Extracted HTML scanning, health/Jalali/Markdown utilities, and Maintenance Mode into dedicated protected files; reformatted `core.php` and `api/save.php` cleanly without crammed one-liners.
- **Cart Concurrency & Atomic UPSERT (`modules/shop/cart-core.php`)**: Wrapped `fi_shop_cart_mutate()` in per-cart `fi_with_lock` + `fi_db_transaction` and replaced SELECT-then-INSERT/UPDATE in `fi_shop_cart_persist()` with atomic `ON CONFLICT` / `ON DUPLICATE KEY UPDATE`.
- **Reliable Release Workflow & Docs (`.github/workflows/build-release.yml`, `MODULES.md`, `README-FA.md`)**: Read release tag/archive name dynamically from `VERSION`, fixed broken multiline `zip -x` quote, verified zero leaked runtime files, updated `MODULES.md` for all 8 real modules, and aligned `README-FA.md` to PHP 8.2+.
- **Core Asset Publish Protection (`site-manager.php`)**: Protected all Fastilie core `assets/*` (`visual-editor.js`, `media-admin*.js`, `wp-migrator*.js/.css`) and extracted root core files from theme-publish deletion.

## 0.9.7.1 (2026-12-23)

- **Custom Blog Templates Priority & Auto-Rebuild (`modules/blog/lib.php`, `modules/blog/admin.php`, `site-publish.php`)**: Added `fi_blog_resolve_template()` prioritizing root `blog.html` / `post.html` first, then `storage/modules/blog/custom-index.html` / `custom-post.html`, then module defaults; displayed active template source in Blog Admin; auto-run `fi_blog_rebuild_static()` after `fi_site_publish()`.
- **Onboarding RBAC & Re-Auth (`admin/onboarding.php`)**: Enforced `fi_admin_can('site')` (403 for restricted sub-admins) and owner-only guard for destructive/DB actions; loaded `assets/admin-reauth.js` so Step 2 ZIP upload intercepts `403 reauth_required` and retries seamlessly.
- **Live Master AI Contract Prompt (`admin/onboarding.php`, `onboarding-helper.php`)**: Powered `fi_onboarding_ai_prompt()` from `fi_theme_bridge_master_prompts()` and wired live JS updates on `site_type` / `site_name` changes.
- **Onboarding Sync Publish Fixes (`onboarding-helper.php`)**: Replaced nonexistent `modules/blog/blog-core.php` with `modules/blog/lib.php` + real published post counting, invoked `fi_theme_bridge_sync()`, and made staging publish failures abort fail-closed without writing `storage/onboarding-done.flag`.
- **WP Migrator Tool Links (`modules/wp-migrator/admin.php`)**: Rendered `wp_migrator_plugin`, `site_cloner` (with recommended badge), and `chrome_extension` via `fi_tools_render_button()`.
- **Zero Glassmorphism**: Removed all 5 remaining `backdrop-filter` rules from `assets/admin-reauth.js`, `assets/fi-ui.css`, and `assets/storefront.css`.

## 0.9.7.0 (2026-12-23)

- **Guided Day-1 Onboarding Wizard (`admin/onboarding.php`, `onboarding-helper.php`)**: Two-path guided launch flow (AI-generated HTML site & WordPress migration), read-only Auto Theme Health Check (verifying `index.html`, `<main>`, header/footer, `data-fi-form`, and broken local `.html` links with 1-click AI fix prompt), and 1-click Sync & Publish (`fi_onboarding_sync_publish`).
- **Centralized External Tool Links (`config/tools-links.php`)**: Single config for `wp_migrator_plugin`, `site_cloner`, and `chrome_extension` with automatic disabled + «به‌زودی» rendering when empty (zero dead 404 links) and Just-in-Time placement inside Onboarding steps.
- **Auto-Collapsing Dashboard Day-1 Banner (`admin/views/setup-checklist.php`)**: Shows a 2-path quick-launch banner on fresh installs and hides automatically once `storage/onboarding-done.flag` is written.
- **Human-Friendly 3-Part Persian Microcopy & Actionable Toasts (`assets/admin-microcopy.js`)**: Centralized 3-part Persian error translator (what happened + why + next step) and contextual post-save toast action links (e.g., «مشاهده مقاله ↗» in `modules/blog/admin.php`) while keeping the 12-item sidebar and all existing API error codes intact.
- **Verification**: Added Test Suite 20 (`tests/suites/20-ux-onboarding-microcopy.php`) and Audit Check #66 (`66/66`).

## 0.9.6.5 (2026-12-23)
- **Surgical In-Place HTML Baker (`html-baker.php`)**: Replaced full-document `DOMDocument::saveHTML()` round-trip with a quote-aware, raw-text-aware (`<script>`/`<style>`) byte-offset patcher that edits only the matched target element in place—preserving Alpine.js expressions like `x-show="n > 1"`, `@click`, `:class`, and `<script>` blocks containing `"</div>"` byte-for-byte.
- **Cancelled-Order Payment Approval Stock Re-Deduction (`modules/shop/orders-ops.php`)**: Approving payment on a cancelled/restored order (`stock_deducted = 0`) now atomically re-deducts inventory via `fi_shop_order_rededuct_stock_tx()`; if stock is insufficient, prevents overselling and transitions the order to `needs_refund`.
- **Post-Auth Per-Order Callback Quota (`modules/shop/callback.php`)**: Per-order rate limiting (`cb_ord_`) is now consumed strictly after valid callback token (`ctok`) or owner session verification so unauthenticated floods cannot DoS a customer's order return.
- **Non-Blocking Abandoned Order Expiration (`modules/shop/orders-ops.php`)**: Added `fi_shop_orders_schedule_async_sweep()` using post-response shutdown (`fastcgi_finish_request`) so abandoned gateway orders expire even on shared hosts without cron, without blocking customer checkouts.
- **Hardened Re-Auth (`reauth.php`, `api/system.php`)**: Added 5-attempt locked brute-force rate limiting (HTTP `429`), TOTP anti-replay via `fi_owner_totp_verify_or_recover()` / `fi_admin_totp_verify_or_recover()` (reading sub-admin TOTP from `storage/admin-totp.json`), and enforced `fi_require_reauth()` on `security_gate_save` and `owner_username_save`.
- **Corrupt `content.json` Resilience & Sidebar Badge (`modules/shop/callback.php`, `404.php`, `admin/layout.php`)**: Caught `fi_read()` corruption exceptions in `callback.php` and `404.php` so they never throw HTTP `500`, and fixed the admin sidebar shop badge SQL query to count `verify_pending` and `pending_payment` orders.

## 0.9.6.4 (2026-12-23)
- **Callback Rate Limiting**: Implemented real locked `fi_shop_rate_limit()` on `modules/shop/callback.php` (no `function_exists` bypass), strictly enforcing per-IP (`30/60s`) and per-order (`20/60s`) HTTP `429` rejections.
- **Admin UI Re-Auth Modal**: Added `assets/admin-reauth.js` (loaded via `admin/layout.php`) with a Persian RTL Re-Authentication modal intercepting `403 reauth_required` responses, submitting password/TOTP to `/api/system.php`, and seamlessly retrying failed requests.
- **Full `verify_pending` Support**: Added `verify_pending` («در انتظار تأیید نهایی درگاه») to order state transitions (`verify_pending -> paid` and `verify_pending -> cancelled` with stock handling), Persian badges, and filters in `modules/shop/views/orders.php` and `assets/shop-checkout.js`.
- **Race-Free Callback Tokens**: Added `callback_token` column directly on `shop_orders` (migration `006_order_callback_token`) instead of shared `cb-nonces.json`, verified `60/60` concurrent `proc_open` persistence.
- **Strict Terminal-Only Failure List**: Restricted `fi_shop_gateway_classify_response()` so HTTP `429`, Zarinpal `-12`, Zibal `103`, timeouts, network errors, and unknown codes stay `verify_pending`; isolated `verify_pending` gateway re-queries strictly to `modules/shop/cron.php`.
- **Non-Destructive HTML Baking**: Preserved `@*` and `:*` (Alpine.js/Vue) directive attributes verbatim in `html-baker.php`, added mandatory backup creation in `storage/bake-backups/`, and wired `fi_bake_content_into_html()` into `api/upload.php`.
- **Mandatory Updater SHA-256**: Enforced 64-hex SHA-256 checksum verification on manual ZIP uploads in `updater.php` and `api/updater.php` (`422 sha256_required`) and added a required Persian SHA-256 input in `admin/updater.php`.

## 0.9.6.3
- **3-State Payment Verification & Signed Callback Tokens (`modules/shop/gateways.php`, `callback.php`, `orders-ops.php`)**: Added explicit `paid | failed | verify_pending` verification so gateway timeouts/5xx never cancel paid orders or restore stock; cron re-verifies `verify_pending` and queries gateway before expiring abandoned orders. Added HMAC-SHA256 per-order `ctok` binding, callback rate limiting, zero-trust rejection of missing/invalid `ctok` (`403`), and blocking fake `?success=0` cancellations.
- **Fail-Closed Core Storage & Hardened Updater (`core.php`, `updater.php`, `api/updater.php`)**: `fi_read()` now fails closed on unreadable/corrupt `content.json` and prevents `fi_write()` overwrite; `fi_with_lock()` fails closed when lock acquisition fails. Locked updater to official repo (`403` for arbitrary `repo`), added SHA-256 verification, preserved `.htaccess` `# BEGIN FASTILIE REDIRECTS` block across updates, and deleted newly created files on rollback.
- **Static HTML Baking, Zero Guest Sessions & Same-Origin Defense (`html-baker.php`, `api/save.php`, `api/content.php`, `reauth.php`, `api/site.php`, `api/pages.php`, `api/system.php`)**: Visual Editor edits now bake directly into target static `.html` files via `DOMDocument`; anonymous `GET` to `api/content.php` emits zero `Set-Cookie` and serves `ETag` + `Cache-Control: public, max-age=60` (`304`); restricted raw HTML/ZIP upload to `owner`; added 5-minute Re-Auth gate on sensitive operations; added Suite 17 + Audit Check #63 (`63/63` audit, `135/135` tests).

## 0.9.6.2
- **Full Persian/Unicode Blog Slugs (`modules/blog/lib.php`, `api.php`, `admin.php`, `templates/post.html`)**: Added `fi_blog_normalize_slug()`, `fi_blog_valid_slug()` (Persian/Arabic/Latin + digits + hyphens + internal ZWNJ `U+200C`, up to 180 Unicode chars, traversal-safe), and `fi_blog_rebuild_static()` supporting both Markdown `body` and WP-migrated HTML `content`, with `rawurlencode` links and `<link rel="canonical">`.
- **UTF-8, Long & `/?p=ID` 301 Redirect Engine (`seo-redirects.php`, `seo-manager.php`, `404.php`, `.htaccess`, `nginx.conf.example`)**: Raised redirect path limit to 1000 bytes (up to 2000 rules), unified raw & percent-encoded UTF-8 normalization, added multi-hop redirect loop detection (`A -> B -> A`), RFC 3986-safe `Location` encoding in `404.php` (`X-Fastilie-Redirect: 1`), and `.htaccess`/Nginx routing for `/?p=<id>`.
- **Modular Sitemap & 1-Click SEO Link Sync (`modules/blog/bootstrap.php`, `modules/shop/bootstrap.php`, `api/seo.php`, `admin/seo.php`, `modules/wp-migrator/`)**: Added `fi_seo_sync_all_links()` (`seo.sync_all` + `seo.sitemap_urls` hooks), prominent Persian RTL 1-click sync card in `/admin/seo.php`, automatic post-migration sync at the end of WP Migrator Step 4, and Suite 16 + Audit Check #62 (`62/62` audit, `129/129` tests).

## 0.9.6.1
- **Lightweight Extensibility Layer (`hooks.php`)**: Added event/action hooks (`fi_on`, `fi_emit` with priority ordering and exception isolation), filter hooks (`fi_filter_add`, `fi_filter`), service registry (`fi_service_register`, `fi_service`), and manifest-driven module bootstrap (`fi_modules_discover`, `fi_modules_boot`) supporting `bootstrap.php`, `api_version`/`fastilie_api`, `enabled: false`, and strict `realpath` path-traversal protection.
- **DOM-Safe HTML Slot Registry (`slot-registry.php`)**: Added `fi_register_slot`, `fi_registered_slots`, and `fi_render_registered_slots` using `DOMDocument` with XSS-safe default escaping, trusted `['html' => ...]` support, zero-overhead empty fast-path, and SSR product hook integration in `modules/shop/ssr.php`.
- **Dynamic RBAC & Admin Menu Merge**: Extended `rbac.php` (`fi_rbac_module_perms_map`) to merge non-core module permissions safely without allowing core privilege escalation, merged validated module `admin_menu` items into `admin/layout.php` sidebar & `Ctrl+K` Command Palette, protected `hooks.php` and `slot-registry.php` in `site-manager.php`, and added Suite 15 (`tests/suites/15-extensibility.php`) + Audit Check #61.

## 0.9.6.0
- **Version Unification & Release Hygiene**: Unified version `0.9.6.0` across `VERSION`, `core.php`, `README.md`, `README-FA.md`, `docs/INSTALL-FA.md`, `docs/USER-GUIDE-FA.md`, `nginx.conf.example`, and `CHANGELOG.md`; replaced outdated snapshot warning in `SECURITY.md` with production runtime matrix and shared-hosting checklist.
- **Zero Lock Pollution**: Fixed lock scoping in `modules/shop/orders-core.php` (`fi_with_lock('shop_checkout_rl', $run, $root)`), removed 148 stale `_tmp_fastilie_test_*` lock files from `storage/.locks/`, and added `register_shutdown_function` cleanup in `tests/run-tests.php`.
- **Endpoint Security Audit & RBAC Hardening**: Added factual 48-endpoint security matrix in `docs/audit/security-endpoints.md`; tightened RBAC page guards on `admin/health.php` (`audit_view`), `admin/seo.php` (`seo`), `modules/blog/admin.php` (`blog`), and `modules/users/admin.php` (`users`); hardened `.htaccess` and `nginx.conf.example` to hard-deny `/storage/`, `/config/`, and `/backups/`.
- **Tiered Storage & DB Hardening**: Added `fi_atomic_write_json()` (`fopen` + `flock` + `fwrite` + `fflush` + atomic `rename`) backing `fi_write()`, explicit Persian RTL JSON/SQLite/MySQL driver selection in `admin/setup.php`, non-blocking Shop-on-JSON advisory banners in `admin/health.php` and `modules/shop/admin.php`, `fi_db_migrations_list()` helper, and Suite 14 adversarial/storage/backup-restore verification tests.

## 0.9.2.16
- **Fixed 404 Storefront Font Path**: Replaced nonexistent `Vazirmatn-Variable.woff2` with the real bundled `fastilie-fa-regular.woff2` & `fastilie-fa-bold.woff2` (added automated disk-existence verification in `tests/verify-audit.php` Check 32).
- **Eliminated Duplicate Header Bar**: `fi_store_utility_bar()` now renders `.st-bar--slim` without repeating the site name when a custom `header` partial is configured.
- **Configurable Storefront Brand Color**: Added Storefront Brand Color picker + 6 presets in Shop Admin («ویترین و قالب») and `save_storefront_theme` API endpoint (auto-rebuilds SSR product pages).
- **Mini-Cart Drawer & Mobile Filter Drawer**: Added slide-over Mini-Cart Drawer (`#stMiniCart`) in `assets/storefront.js` and slide-over Mobile Filter Drawer (`#shFilterAside`) on `/shop`.
- **PHP Initial Cart Hydration & Unified Storefront JS**: Eliminated redundant initial `GET ?action=cart` roundtrip on `/cart` and `/checkout` via `fi_store_initial_cart()`, and unified `checkout.php`, `account.php`, and `track.php` on `window.FastilieStore` + skeleton loaders.

## 0.9.2.15
- **Unified Storefront Design System**: Extracted shared cacheable `assets/storefront.css` and `assets/storefront.js` (protected in `site-manager.php`) unifying `/shop`, `/cart`, `/checkout`, `/account`, `/track`, and SSR `/product/{slug}/` into one cohesive RTL storefront experience.
- **Server-Side Global Font Injection (Zero FOUT)**: Added `fi_store_font_css()` reading `fi_fonts_public_payload()` directly in `<head>` for both default PHP storefront pages and compiled SSR product pages.
- **Shop Archive Pure SQL Pagination**: Removed the 200-product PHP slice cap in `shop/index.php` by adding SQL `'discount'` sorting in `modules/shop/products-core.php` and pairing `fi_shop_products_count()` with sidebar filters.
- **Upgraded Product Buy Box & Checkout Stepper**: Added compact shop utility bar with live cart badge on SSR product pages, Buy Box with discount/savings & trust badges, tabbed details/specs/reviews, sticky mobile buy bar, 3-step checkout stepper, skeleton loaders, and unified Persian numerals (`fi_store_fa_num()`).

## 0.9.2.14
- **Phase 1 Complete Storefront UX**: Added shared responsive RTL storefront layout (`shop/store-layout.php`) and 4 new default overridable storefront pages (`/cart`, `/checkout`, `/account`, `/track`) routed cleanly via `.htaccess` and protected in `site-manager.php`.
- **Upgraded Shop Archive & Product SSR**: Visual breadcrumbs (`.st-bc`/`.fi-bc`), campaign banner slots (`data-fi-banner="shop_top"` & `shop_product`), auto-populated Related Products («محصولات مشابه»), and automatic custom `product.html` template override support with `{{BREADCRUMB}}` & `{{RELATED_PRODUCTS}}`.
- **Phase 2 Shop Admin UX**: Added multi-image Product Gallery uploader/picker/reorder widget (`assets/shop-gallery.js`), new «ویترین و قالب» Storefront Routes Map tab (`modules/shop/views/storefront.php`), and one-click `rebuild_ssr` API endpoint.

## 0.9.2.13
- **رفع خطای حیاتی آنبوردینگ در نصب جدید:** پشتیبانی از فیلد فرم `$_POST['csrf']` در `fi_verify_csrf()` (`core.php`)، ایمن‌سازی راه‌اندازی SQLite و قالب پیش‌فرض با `try/catch` در `admin/onboarding.php`، و افزودن تست HTTP E2E شماره ۷۳ برای کل مسیر نصب.
- **بازطراحی داشبورد با تفکیک دقیق RBAC:** حذف فرم‌های کور ویرایش متن، تصاویر و تنظیمات تکراری سئو از داشبورد؛ تبدیل به اتاق فرمان عملیاتی با شاخص‌های واقعی، دسترسی سریع، صندوق پیگیری سفارش/پیام/دیدگاه و جدول سریع صفحات (با رعایت کامل سطوح دسترسی برای هر نقش).
- **ریشه‌کنی کامل رنگ‌های هاردکد روشن در دارک‌مود:** انتقال تمام دکمه‌های ثانویه، بج‌ها، نوتیس‌ها و صفحه ورود به توکن‌های معنایی `fi-ui.css` (چک ممیزی شماره ۳۰) و شامل‌شدن کامل تمام فایل‌های `modules/` در بسته Hotfix.
- **اصلاح ویرایشگر بصری:** انتقال پنل کنترل به سمت راست (هماهنگ با سایدبار RTL)، تفکیک دقیق هدر و فوتر، ایزوله‌سازی واقعی بوم در هر تب (`assets/visual-editor.js`) و افزودن انتخابگر کتابخانه رسانه و آپلودر مستقیم برای OG Image در تب سئو.
- **فاوآیکون سایت و لینک‌های مستقیم فروشگاه:** افزودن آپلودر فاوآیکون (PNG/WebP/ICO) در تب اول سئو، افزودن دکمه «مشاهده فروشگاه ↗» (`/shop`) و لینک مستقیم `/product/{slug}/` در جدول و پنجره ویرایش محصولات.

## 0.9.2.12
- **Engineered Dark / Light Theme System**: Added full `[data-theme="dark"]` palette in `assets/fi-ui.css`, migrated hardcoded light colors across `admin.css`, `admin-widgets.css`, and 19 admin/module PHP views (zero white-box leaks), added zero-flicker `<head>` theme bootstrap, and wired Sun/Moon toggle button in topbar & Visual Editor.
- **Visual Editor 4-Tab Architecture**: Separated editable elements into **Body (Canvas)**, **Header**, and **Footer** tabs with automatic DOM region classification, plus a 4th **Page SEO** tab with live Google SERP preview and character counters.
- **Sidebar Branding, Logout Button & 3-Zone IA**: Added `fastilie-logo.webp`, bilingual `فستیلی · Fastilie` header + version pill, equal-height `مشاهده سایت` and `خروج` buttons with SVG icons, and 3-zone navigation separating daily content, commerce, and site-wide template/system settings.
- **Tabbed IA & Strict RBAC Template Lock**: Added declarative global tabs (`[data-fi-tabs]`) to `admin/seo.php`, `admin/system.php`, `admin/fonts.php`, and `modules/users/admin.php`; locked blog templates/settings (`save_template`, `reset_template`, `save_settings`) behind `site` permission (403 for editors/shop managers) and locked technical SEO actions behind `seo` permission.
- **2-Step Manual ZIP Updater & Onboarding Fix**: Added `stage_zip` + `apply_staged` in `api/updater.php` with live upload progress bar and conditional install button in `admin/updater.php`; fixed missing `layout.php` require in `admin/onboarding.php`.

## 0.9.2.11
- **Fix Fatal 500 & Panel Error Log Link**: Fixed undefined `fi_jalali_datetime()` in `admin/updater.php` and `modules/campaigns/admin.php`, added alias in `core.php`, and upgraded `error-log.php` 500 page with direct link to `/admin/health.php#error-logs`.
- **Global Styled Drag & Drop File Uploader**: Replaced native browser `Choose File` appearance across the entire admin panel with a unified styled Dropzone (`.fi-dropzone`) supporting both click-to-browse and Drag & Drop with instant preview.
- **Offline SVG Icon Pack (`icons.php`)**: Replaced all raw sidebar and Visual Editor emojis with crisp offline Lucide-style SVG icons (`fi_icon()`).
- **Shop & Campaigns Redesign + Template-Aware Locking**: Redesigned `modules/shop/views/products.php` (zebra table, contextual bulk bar, 2-col drawer) and `modules/campaigns/admin.php` (2 tabs, conditional fields, auto-detection of `data-fi-banner` slots with copyable HTML snippet & Persian AI prompt when locked).
- **Security Gate, Login Redesign, RBAC Admin Edit & 2-Layer Maintenance**: Redesigned `admin/index.php` login (visible logo, required username, password toggle), added custom secret login URL (`security-gate.php`), added full RBAC admin editing + owner username edit in `admin/system.php`, removed DB Engine KPI card from dashboard, and hardened Maintenance Mode across `.htaccess` + `api/content.php` + `assets/client.js`.
- **Visual Editor Dynamic `<body>` Editing**: Clicking any text, heading, button, link, or image inside `<body>` now works directly in `admin/visual-editor.php` with automatic CSS selector generation and dynamic mapping persistence in `api/save.php`.

## 0.9.2.10
- Added unified Design System stylesheet (`assets/fi-ui.css`: Polaris/Linear + M3 tonal surfaces, zebra tables, unified tabs, semantic badges, RTL-first).
- Redesigned Blog Admin UX (`modules/blog/admin.php`) with 3 tabs: zebra-striped Articles table with search/status pills/Jalali dates, 2-column CMS Editor, and tucked-away Settings & Templates.
- Added Panel & Public Site Font Manager (`fonts-manager.php`, `api/fonts.php`, `admin/fonts.php`) with custom `.woff2`/`.woff`/`.ttf` upload and live application.
- Fixed Media Library client JS (upload, Alt edit, copy URL, delete), removed floating upload progress popups in favor of strictly inline progress bars, eliminated 966-item infinite scroll dump on `admin/site.php`, and hid orphan legacy fields on `admin/index.php`.

## 0.9.2.09
- Fixed Visual Editor `<body>` selection (`fi_dom_selector` `#id` prepend + inline-formatted text scanning).
- Added global custom Admin Widgets (`assets/admin-widgets.js` / `.css`): custom dropdowns, offline Jalali date/time picker, and XHR upload progress bar.
- Fixed Campaigns Jalali dates, Shop product direct image upload + edit drawer, Favicon live cache-busting, and static-HTML Maintenance Mode.
- Added overridable default `/shop` storefront (`shop/index.php`), floating-logo `404.php`, and minimal Persian Starter Theme (`starter-theme.php`).
- Added 3-Step Onboarding Wizard (`admin/onboarding.php`), tabbed `admin/site.php`, filtered/paginated `admin/index.php`, Visual Editor Edit/Interact 2-mode toggle, blog root-relative URL normalization, and smart form auto-capture.
- Added Dual-Mode Core Auto-Updater (`updater.php`, `api/updater.php`, `admin/updater.php`) supporting GitHub Releases and in-panel manual ZIP uploads with automatic pre-update backups.

## [0.9.7.9] — SLC V1 (Structured Collections + Hotfix Guards)
- **Bugfix (`admin/ai-sync.php`)**: Added `is_file()` guard before loading `ai-sync-manager.php` so incomplete updates show a clean recovery message instead of a fatal error.
- **Bugfix (`admin/health.php`, `core-utils.php`)**: Added `clearstatcache(true)`, `opcache_reset()`, and strict `Cache-Control` / `X-LiteSpeed-Cache-Control` headers on `_recheck`; extended `.htaccess` override scanner to include `admin/.htaccess` and `Action`/`lsphp`/`ea-php`/`alt-php` handlers, plus full `php.ini` & `HTTP_HOST` runtime diagnostics.
- **New Default Module (`modules/collections/` — SLC V1)**: Lightweight structured content collections (Case Studies, Team, Testimonials, Portfolio) defined in `config/collections.json` (with theme `collections.json` import & 3 one-click starter presets), 7 safe field types (`text`, `textarea`, `html`, `image`, `url`, `tags`, `list`), unified `fi_repo_*` storage (JSON/SQLite/MySQL with zero new SQL tables), reserved-slug security guard, safe `{{...}}` token renderer, static HTML baking (`/<slug>/` and `/<slug>/<item>/`), and automatic `sitemap.xml` integration.

## [0.9.7.2] - 2026-12-23
### Fixed & Improved (Live User-Testing UX Overhaul)
- **Fresh Install Routing (`.htaccess`)**: Route `/` automatically to `/setup.php` when neither `index.html` nor `index.htm` exists yet (eliminates 403 Forbidden on fresh cPanel/Apache installs).
- **First-Time Setup (`admin/setup.php`)**: Removed storage engine picker clutter (defaults silently to JSON), added high-contrast `storage/setup-token.txt` callout box, fixed RTL wrapping of English password rule ranges, and auto-granted initial Re-Auth window on setup completion.
- **Quick Onboarding Wizard (`admin/onboarding.php`, `onboarding-helper.php`)**: Full matte RTL visual overhaul (`max-width: 920px`) with continuous progress bar, single-line 3-step stepper, post-upload success hero card with full page inventory and live `/admin/preview.php?id=...&path=...` links, Step 3 live staged publish loader (`#obPubProgress`), and clean 100% completion screen without duplicate CTAs.
- **Dashboard Checklist Guided Navigation (`admin/views/setup-checklist.php`, `admin/layout.php`)**: Added `?from=checklist` context and a top guided bar with direct «بازگشت به چک‌لیست داشبورد» and «گام بعدی» buttons across target pages.
- **HTML-First SEO & Sitemap (`seo-manager.php`, `admin/seo.php`)**: Auto-discover all public root `*.html` pages (with extracted `<title>` and meta description) in `sitemap.xml` and `#seoPageSelect`, and moved the WordPress/blog/301 sync card into Tab 3 with honest messaging for HTML-only sites.
- **Visual Editor (`admin/visual-editor.php`, `assets/admin-widgets.js`, `assets/ve-seo.js`, `assets/visual-editor.js`)**: Eliminated duplicate native page dropdown, added root HTML page discovery + reliable cache-busted page switching, and added automatic live DOM element discovery (`FastilieVeScanner`) so Body, Header, and Footer populate immediately even on unmapped/cloned HTML pages.

## [0.9.2.02] — Dynamic Cache Busting, TOTP Anti-Replay, Setup/Invoice CSP & Owner Account Controls
- **Dynamic Cache Busting (`FASTILIE_VERSION`)**: Replaced all hardcoded `?v=0.8.2` / `?v=0.9.0` / `?v=0.9.2` asset queries in `admin/layout.php`, `admin/index.php`, `admin/site.php`, and `modules/shop/admin.php` with `rawurlencode(FASTILIE_VERSION)`.
- **TOTP Anti-Replay & Concurrency Lock (`totp.php`)**: Added `fi_totp_verify_step()` + `totp_last_step` persistence so a 6-digit TOTP code cannot be replayed within the 90s window, and wrapped all owner TOTP/recovery/password mutations inside `fi_with_lock('owner_totp')`.
- **Owner Self-Service Security (`admin/system.php`, `api/system.php`)**: Added one-click **Regenerate 8 Recovery Codes** (`totp_regenerate_recovery`) and **Change Owner Password** (`owner_change_password`) with strong password enforcement and audit logging.
- **Full Admin/Invoice CSP & Error Visibility**: Added strict nonce-based CSP headers to `admin/setup.php` and `modules/shop/invoice.php` (removing inline `onclick="window.print()"`), and wired Dashboard KPI exceptions in `admin/index.php` into `fi_log_error()`.
- **Automated Verification**: Expanded test suite to **62 passing tests** (0 failures) while maintaining `<= 500 lines` across all non-test PHP files.

## [0.9.2.01] — 2FA Recovery Codes, Strict Nonce-Based Admin CSP & Updated Docs
- **Owner 2FA Recovery Codes**: `fi_owner_totp_enable()` now generates **8 cryptographically random one-time recovery codes** (`XXXX-XXXX`), stores only `password_hash()` digests in `storage/admin.json`, displays them once in `admin/system.php` with a remaining-count indicator, and burns each code atomically upon use via `fi_owner_totp_verify_or_recover()` in `admin/index.php`.
- **Strict Nonce-Based Admin CSP**: Removed `'unsafe-inline'` from `script-src` in `admin/layout.php`, replaced with per-request cryptographic `fi_csp_nonce()` (`script-src 'self' 'nonce-...'`), attached nonces to all inline admin/module `<script>` tags, and removed the last inline `onerror` attribute in `admin/index.php`.
- **Documentation Sync**: Updated `docs/INSTALL-FA.md` and `docs/USER-GUIDE-FA.md` for `0.9.2.01` covering SQLite/MySQL setup, Nginx hardening, Shop/VAT/Torob/Official Invoices, OTP Login, Maintenance Mode, 2FA + Recovery Codes, and Cron setup.
- **Automated Verification**: Expanded test suite to **60 passing tests** (0 failures) while maintaining the `<= 500 lines` gate across all non-test PHP files.

## [0.9.2] — Modular Architecture Cleanup, Complete v0.9.1 Hardening & Owner 2FA
- **Hard Modularity Gate (`<= 500 lines` across ALL non-test PHP files)**: Refactored all 6 monolithic PHP files into focused modules with 100% backward compatibility (`site-staging.php`, `site-publish.php`, `db-dump.php`, `modules/users/recovery-otp.php`, `modules/users/otp-login.php`, `modules/shop/orders-ops.php`, `modules/shop/orders-tools.php`, `modules/shop/products-core.php`, and extracted `assets/site-admin.js`). Every non-test PHP file is now `<= 476 lines` and enforced automatically by Test 55.
- **Security & Auth**: Added pure-PHP RFC 6238 TOTP 2FA (`totp.php`) for the `owner` account (setup/enable/disable in `admin/system.php`, enforced at login in `admin/index.php`), added base `Content-Security-Policy` + `X-Frame-Options` + `X-Content-Type-Options` headers in `admin/layout.php`, and hardened passwordless Mobile OTP with `fi_with_lock('users_otp')` + per-IP anti-SMS-pumping rate limit + `<form data-fi-auth="otp-login">` binding in `assets/auth.js`.
- **Operations & Iranian Compliance**: Extended Maintenance Mode (HTTP 503) across all public write endpoints (`shop/checkout`, `shop/upload_receipt`, `users/register`, `users/otp_login_request`, `forms/submit`, `reviews/submit`), added centralized redacted error logging (`error-log.php` -> `storage/logs/app.log` + viewer in `admin/health.php`), and added Official Seller Info (`seller_name`, `seller_phone`, `seller_economic_code`, `seller_postal_code`, `seller_address`) to Shop Settings and A4 Invoices.
- **Automated Verification**: Expanded test suite to **58 passing tests** (0 failures).

## [0.9.1] — Production Hardening, Iranian E-Commerce Growth & DevOps Readiness (Phase L)
- **Security & DevOps**: Blocked `.sqlite`, `.sqlite3`, `.db`, `.sql`, `.lock`, `.zip` in root `.htaccess`, added production `nginx.conf.example`, implemented Maintenance Mode (`fi_maintenance_read`/`fi_maintenance_set` + `admin/system.php` toggle blocking checkout with HTTP 503), and refactored `backup-manager.php` to O(1)-RAM streaming via `hash_file()` + `$zip->addFile()`.
- **Database & Performance**: Added migration `005_order_indexes_and_tracking` creating 6 SQL indexes on `shop_orders` & `shop_order_items` plus `tracking_code` column.
- **Iranian E-Commerce & SEO**: Added `AggregateRating` (from approved reviews) + `BreadcrumbList` JSON-LD to SSR product pages, postal `tracking_code` on orders & A4 invoices, rate-limited Guest Order Tracking (`action=track_order` + zero-code `data-fi-shop="track-order"`), UTF-8 BOM formula-safe CSV Orders Export (`action=orders_export_csv`), and Passwordless Mobile OTP Login/Registration (`action=otp_login_request` / `otp_login_verify`).
- **Admin UX & Accessibility**: Added Focus Trap for modals/drawers in `assets/admin-ux.js` and Bulk Actions (`products_bulk`, `orders_bulk`) in Shop Admin.
- **Automated Verification**: Expanded test suite to **54 passing tests**.

# Changelog

## 0.9.8.9 — Zero-FOUT Font Preload, Unified Hairline Shop Tabs & Single-Line Table Actions
- Eliminated FOUT font flash & 404 font delay: replaced nonexistent `Vazirmatn-Variable.woff2` in `assets/fi-design.css` with bundled `fastilie-fa-regular.woff2` / `fastilie-fa-bold.woff2` (`font-display: block`), added `<link rel="preload" as="font">` in `admin/layout.php`, and added 1-year immutable `.woff2` cache headers in `.htaccess`.
- Unified `.sh-tabs`/`.sh-tab` (Shop) and `.site-tabs`/`.site-tab` (Site) to pure hairline underline tabs (eliminating the legacy rounded-box + bottom-border collision).
- Fixed table row action buttons (e.g. Blog `مشاهده` / `ویرایش` / `حذف`) to stay compact on a single horizontal row (`flex-wrap: nowrap`).
- Switched Settings hub `.fi-set-grid` to balanced 2-column masonry flow (`column-count: 2`) to eliminate empty vertical gaps between cards.

## 0.9.8.8 — Mizgerd & Ghazi Audit Fixes (Zero Undefined CSS Vars, Toast Contrast & Full-Width Parity)
- Defined all 31 previously undefined CSS variables in `:root` of `assets/fi-design.css` (fixes invisible white-on-white error toasts, pitch-black page subtitles, and modal z-index) and enforced an automated zero-undefined-CSS-vars gate in `tests/verify-audit.php`.
- Aligned `fonts`, `seo`, `forms`, `blog`, and module pages to full container width matching the `1120px` floating pill topbar; fixed Blog filter toolbar to sit on a single row and raised tab count badge contrast.
- Replaced hardcoded purple `fastilie-logo.webp` in login, setup, onboarding, and visual-editor pages with the adaptive `.fi-brand-mark` and removed the dead `toggle_theme` item from the `Ctrl+K` command palette.

## 0.9.8.7 — Unified Designer Edition Parity & Zero-Dropped-CSS Fix
- Restored and modernized all 350 legacy PHP/JS component classes into `assets/fi-design.css` (zero dropped CSS classes across Shop, Media, Blog, Forms, Campaigns, Collections, SEO, System, Health, and Reviews; fixes `.fi-drawer` product modal bleeding into shop settings).
- Aligned `admin/layout.php` 1-to-1 with the approved Designer Edition shell: adaptive `.fi-brand-mark` (Charcoal/Violet), moved user profile dropdown into the floating pill topbar, removed duplicate sidebar user footer and redundant topbar site link, and placed page title/subtitle below the floating topbar.
- Rebuilt `admin/ai-sync.php` with hairline underline tabs inside the full-width master card, visible pill borders on preset and secondary buttons, dashed dropzone in Import, and RTL left-aligned (`justify-content: flex-end`) form action bars.
- Upgraded input/select/textarea `:focus` to a crisp `1px` offset accent ring (`outline: 1px solid var(--fi-primary); outline-offset: 2px`) with zero muddy neutral browser outline; preserved centered alignment on confirmation modals.

## 0.9.8.4 (2026-12-29)
- **Host Compatibility (`mb_*` Polyfills):** Added safe UTF-8 polyfills for `mb_substr`, `mb_strlen`, `mb_strtoupper`, `mb_strtolower`, and `mb_strpos` in `core.php` so shared hosts without `php-mbstring` never crash with a Fatal Error.
- **Unified `<select>` Chevrons & Zero Nested Cards:** Enforced global RTL `<select>` chevron across all pages (fixing missing arrows in `admin/seo.php` and `admin/system.php`), flattened nested Favicon & System module cards into hairline dividers, stripped English module slugs and jargon from `admin/views/profile-card.php`, aligned `admin/views/settings-nav.php` and `admin/ai-sync.php` back-bars, and visually verified all 6 Shop internal views (`settings`, `products`, `payments`, `shipping`, `coupons`, `storefront`) in headless Chromium.

## 0.9.8.3 (2026-12-29)
- **Fastilie UI v3 (High-Contrast Light/Dark Tokens & Hard Width Tiers):** Upgraded Light-mode canvas (`#eef0f4`), crisp hairline borders (`#d0d5dd`), strong interactive control borders (`#b4bcc8`), and unified Light+Dark styling with RTL chevron across all `<input>`, `<select>`, and `<textarea>` elements.
- **Eliminated Stretch Syndrome & Nested Cards:** Introduced `.fi-page--narrow` (`840px`), `.fi-page--hub` (`1120px`), and `.fi-page--wide` (`1180px`); converted `admin/content.php` to a balanced 2-column `.fi-set-grid` matching `admin/settings.php`; converted `.fi-tabs` to a compact segmented control (`width: fit-content`); removed outer card nesting in `modules/collections/admin.php` and nested dashed empty-state borders inside cards; fixed mobile topbar wrapping (`<= 640px`).
- **Focused Shop Settings Hub:** Clicking «تنظیمات فروشگاه» inside Shop now opens a dedicated focused `/modules/shop/admin.php?tab=settings` hub (4 shop settings cards) instead of jumping out to general site settings.

## [0.9.2.06] - 2026-12-20 (فاز ۴ نهایی ممیزی: ریفکتور فرانت‌اند و راستی‌آزمایی مستقل)
- **تفکیک `assets/shop.js` به زیر ۵۰۰ خط**: انتقال منطق تسویه‌حساب و پیگیری سفارش به `assets/shop-checkout.js` با بارگذاری خودکار و ثبت در فهرست فایل‌های محافظت‌شده `site-manager.php`.
- **پاک‌سازی دفاعی DOM در `assets/client.js`**: جایگزینی `el.innerHTML = html` با پاک‌سازی مبتنی بر `DOMParser` برای حذف `<script>`، `<iframe>`، رویدادهای `on*` و لینک‌های `javascript:` پیش از تزریق Partialها.
- **اسکریپت ممیزی مستقل (`tests/verify-audit.php`) و تست ۷۲**: بررسی خودکار هر ۱۲ بند نقشه راه (سقف ۵۰۰ خط روی کل PHP و JS، صفر `php://input` خام، صفر پیشوند جدول هاردکد، صفر کش قدیمی و Lint کامل) با مجموع **۷۲ تست خودکار**.

## [0.9.2.05] - 2026-12-20 (فاز ۳ ممیزی: 2FA برای همه نقش‌ها، QR آفلاین و دانلود استریم)
- **تولیدکننده QR Code ۱۰۰٪ آفلاین (`qr-svg.php`)**: پیاده‌سازی استاندارد ISO/IEC 18004 (Byte Mode, ECC-L, نسخه‌های ۱ تا ۱۰) با PHP خالص بدون هیچ کتابخانه یا درخواست اینترنتی و نمایش مستقیم تصویر SVG در `admin/system.php` به همراه سیم‌کشی کامل هندلرهای جاوااسکریپت 2FA و تغییر رمز مالک.
- **ورود دومرحله‌ای (2FA) برای تمام نقش‌های RBAC (`totp.php`, `admin/index.php`, `api/system.php`)**: امکان فعال‌سازی مستقل TOTP با کدهای بازیابی یک‌بارمصرف و ضد-Replay برای `owner`، `admin`، `shop_manager` و `editor`.
- **دانلود استریم با مصرف حافظه O(1) و پشتیبانی `HTTP Range 206` (`modules/shop/download.php`)**: پاک‌سازی Output Buffer، ارسال `Accept-Ranges: bytes`، پاسخ `206 Partial Content` / `416` و ارسال قطعه‌ای ۶۴ کیلوبایتی برای فایل‌های حجیم دیجیتال.
- **افزودن تست‌های ۶۹ تا ۷۱ در `tests/suites/07-audit-hardening.php`**: مجموع ۷۱ تست خودکار.

## [0.9.2.04] - 2026-12-20 (فاز ۲ ممیزی: سخت‌سازی نشست، API و پروکسی)
- **اصلاح کوکی نشست به `SameSite=Lax` (`core.php`)**: جلوگیری از پریدن نشست مشتری هنگام بازگشت Cross-Site از درگاه‌های بانکی (زرین‌پال/زیبال).
- **بستن آسیب‌پذیری Logout CSRF (`admin/logout.php` و `admin/layout.php`)**: رد درخواست `GET` با کد `405` و الزام ارسال `POST` به همراه توکن CSRF معتبر از فرم خروج پنل مدیریت.
- **سقف ۱ مگابایتی بدنه JSON در تمام ۱۳ API (`fi_read_json_body()` در `core.php`)**: جایگزینی تمام خوانش‌های مستقیم `php://input` در `api/` و `modules/` و برگرداندن سریع HTTP `413 Payload Too Large` پیش از `json_decode`.
- **پشتیبانی از `trusted_proxies` با CIDR و ضد-IP-Spoofing (`fi_client_ip()` در `core.php`)**: جایگزینی تمام ۷ محل خواندن `REMOTE_ADDR` در Rate Limiterها و لاگ ممیزی برای سازگاری ایمن با ابرآروان و Cloudflare.
- **افزودن مجموعه تست `tests/suites/07-audit-hardening.php` (تست‌های ۶۶ تا ۶۸)**: مجموع ۶۸ تست خودکار.

## [0.9.2.03] - 2026-12-20 (فاز ۱ ممیزی: مالی، انبارداری و داشبورد)
- **اصلاح پیشوند جداول در KPIهای داشبورد مدیریت (`admin/index.php`)**: جایگزینی نام ثابت `shop_orders` و `shop_products` با `fi_db_table()` برای نمایش دقیق فروش و سفارش‌ها در نصب‌های دارای پیشوند جدول (مثل `fi_`).
- **ضد-Race Condition و ضد-Overselling در تأیید درگاه (`modules/shop/gateways.php`)**: اجرای کل فاز تأیید داخل قفل `fi_with_lock('shop_verify_<id>')` و تراکنش اتمی با شرط `AND payment_status != 'paid'` و بررسی `rowCount() === 1`؛ در صورت بازگشت پرداخت پس از انقضای سبد و اتمام موجودی، سفارش به‌جای `processing` روی وضعیت `needs_refund` قرار گرفته و هشدار `shop_payment_oversell_alert` ثبت می‌شود.
- **بازگرداندن ظرفیت کوپن تخفیف (`modules/shop/orders-ops.php`)**: کاهش اتمی `used_count` کوپن در `fi_shop_order_restore_stock_tx()` هنگام لغو، شکست پرداخت یا انقضای سفارش.
- **ماژولار شدن کامل تست‌ها و افزودن تست‌های ۶۳ تا ۶۵**: شکستن `tests/run-tests.php` به `tests/lib.php` و ۶ مجموعه مستقل در `tests/suites/` (همگی زیر ۵۰۰ خط) با پشتیبانی از `--list`، `--suite=` و `--filter=` و ۶۵ تست خودکار.

## 0.7.0-dev — Unreleased

This is the current development build on the `main` branch. It is not yet a published GitHub Release.

- Added **Page-by-Page HTML Manager** (`page-manager.php`, `api/pages.php`, `admin/site.php`) for uploading individual AI-generated HTML pages with custom URL slugs, independent per-page backups/rollback, and optional auth protection (`auth_required`) for private pages.
- Added **Custom AI HTML Blog Templates** (`modules/blog/api.php`, `modules/blog/admin.php`) supporting uploaded `blog.html` and `post.html` templates with declarative `data-fi-slot` and `data-fi-template="post-card"` attributes alongside classic `{{PLACEHOLDER}}` tokens.
- Added **Users & Complete Profile Module** (`modules/users/`, `assets/auth.js`) with two-tier JSON storage (no database required), registration/login via email and/or normalized Iranian mobile number, full profile editing (name, email, mobile, bio, avatar upload, custom `meta` fields), password change, built-in pure-PHP SMTP + PHP `mail()` + SMS presets/webhook recovery, admin warning banner when recovery channels are skipped, and manual 1-hour one-time reset link fallback.
- Added secure ZIP site upload and import (`site-manager.php`, `api/site.php`, `admin/site.php`) with automatic single-folder unwrapping and strict structure/security validation (Path Traversal, Symlink, executable/PHP, double-extension, embedded `<?php`, reserved Fastilie path, and size/file-count limits).
- Added isolated authenticated preview (`admin/preview.php`) with relative HTML/CSS URL rewriting so new site versions can be inspected before publishing without affecting the live site.
- Added safe site version replacement with automatic pre-replace backups, atomic-style recovery on mid-operation failure, and preservation of user `index.html`, Fastilie content, SEO, users, settings, and module data.
- Added version history and one-click rollback (`storage/site/backups/`) with automatic safety snapshots before rollback.
- Improved client connector (`assets/client.js`) with page-path matching for multi-page sites and clean `<script src="/assets/client.js">` injection without altering DOCTYPE or user markup.
- Added **Zero-Code Forms Module** (`modules/forms/`, `assets/client.js`) that automatically binds any `<form data-fi-form="contact">` with hidden Honeypot anti-spam, per-IP rate limiting, `flock` file locking, optional admin email alerts, and formula-injection-safe UTF-8 CSV export.
- Added **AI Prompt Helper** in `admin/site.php` with one-click copyable Persian prompts for standard pages, contact forms, custom blog templates, and user auth/profile pages, plus an opt-out toggle for automatic `client.js`/`auth.js` script injection.
- Added **Global Partials** (`partials-manager.php`, `api/partials.php`) so shared components like `<header data-fi-partial="header">` and `<footer data-fi-partial="footer">` can be edited once and applied across all pages with strict HTML safety validation.
- Added **Visual Click-to-Edit Editor** (`admin/visual-editor.php`) with desktop/tablet/mobile preview, click-to-edit inspector for texts, links, and direct image uploads (`api/upload.php`), and batch CSRF-protected saving.
- Added **SEO, Auto `sitemap.xml`/`robots.txt` & WordPress 301 Redirects** (`seo-manager.php`, `api/seo.php`, `admin/seo.php`) with per-page Title/Description/Open Graph/Canonical/`noindex` controls and safe `.htaccess` 301/302 redirect syncing.
- Added **System & Security Health Check** (`fi_health_check`, `admin/health.php`, plus pre-install host checks in `admin/setup.php`) and hardened concurrency (`fi_with_lock`), server-side private page gating, CSP sandboxed preview, anti-SSRF/anti-Header-Injection, and `tests/.htaccess`.
- Added **Hybrid Database Layer (JSON / SQLite / MySQL)** (`db.php`, `api/system.php`, `admin/system.php`) with strict PDO prepared statements (`ATTR_EMULATE_PREPARES => false`), ACID transactions, idempotent schema migrations, and sanitized error handling.
- Added **Multi-Admin RBAC & Audit Log** (`rbac.php`, `admin/system.php`) with `owner`, `admin`, `shop_manager`, and `editor` roles, mid-session revocation on disable, and security audit logging.
- Added **Core Shop & Iranian Checkout Module** (`modules/shop/`, `assets/shop.js`, `assets/auth.js`) supporting simple, variable, and digital products, categories, coupons, shipping rules, zero-trust server-side cart, ACID transactional inventory deduction & automatic restock on cancel/failed payment, Iranian payment gateways (**ZarinPal v4**, **Zibal**, **Card-to-Card** with secure receipt upload & admin approval, **COD**), A4 printable IDOR-safe invoice (`modules/shop/invoice.php`), HMAC-SHA256 signed digital download links (`modules/shop/download.php`), user profile order history (`data-fi-user-orders`), email/SMS order alerts, and SSRF-safe HMAC-signed order webhooks (`modules/shop/webhooks.php`).
- Added **Media Library Module** (`modules/media/`) with strict MIME/extension validation, automatic WebP conversion & 400px thumbnail generation (when GD is available), `uploads/.htaccess` script blocking, and Alt-text management.
- Added **Reviews & Ratings Module** (`modules/reviews/`) for products and blog posts (SQLite/MySQL & JSON fallback) with honeypot/rate-limit anti-spam, moderation queue, admin replies, verified-buyer detection, and zero-code `data-fi-reviews` widget.
- Added **Full Backup & Restore** (`backup-manager.php`, `api/system.php`, `admin/system.php`) creating SHA-256 verified full ZIP archives of `storage/` (including SQLite DB) and `uploads/` with strict anti-symlink/anti-traversal/anti-PHP restore validation and automatic pre-restore safety snapshots.
- Added **Static/SSR Product Pages, JSON-LD Schema & Torob/Emalls Feed** (`modules/shop/ssr.php`, `modules/shop/torob.php`, `seo-manager.php`) automatically compiling `/product/<slug>/index.html` with Open Graph, canonical URLs, Schema.org `Product` JSON-LD, specs table, `sitemap.xml` integration, and a paginated Torob/Emalls JSON feed.
- Added **Abandoned Checkout Auto-Expiration & Pure-PHP MySQL Dump/Restore** (`modules/shop/orders-core.php`, `modules/shop/cron.php`, `db.php`, `backup-manager.php`) with throttled lazy sweep + `hash_equals` token-protected cron endpoint, SQLite `PRAGMA synchronous = NORMAL` tuning, and prefix-whitelisted pure-PHP SQL dump/restore.
- Added **31-Province & Weight-Based Shipping, Tax/VAT Engine & Filterable Product Attributes** (`modules/shop/shop-core.php`, `orders-core.php`, `invoice.php`, `admin.php`, `assets/shop.js`) supporting per-province rates, per-kg surcharges, max-weight limits, server-side checkout enforcement, exclusive/inclusive VAT itemized on cart and A4 invoice, and structured filterable attribute facets.
- Added **Banners, Sliders & Campaigns Manager** (`modules/campaigns/`, `assets/client.js`, `rbac.php`) with hero sliders, promo banners, dismissible announcement bars, campaign popups, desktop/mobile image uploads, start/end scheduling, click tracking, and zero-code `data-fi-banner="..."` rendering.
- Added **Admin UX & Scale Upgrades** (`assets/admin-ux.js`, `modules/shop/admin.php`, `modules/campaigns/admin.php`, `modules/blog/admin.php`, `site-manager.php`) including a shared Direct Media Picker modal, lightweight RTL rich-text toolbar, server-side search & pagination for products and orders, and reserved-asset protection for `assets/shop.js` and `assets/admin-ux.js`.
- Expanded automated functional, security, and HTTP integration test suite (`tests/run-tests.php`) to **44 test cases** (0 failures).

**Remaining before tagging `v0.7.0`:** real shared-hosting cPanel/DirectAdmin installation and end-to-end verification.

## 0.6.0 — Published

- Initial published Fastilie package with the modular PHP core and blog module.
- This release predates the automatic HTML scanner, page-by-page manager, custom blog templates, users/profile module, ZIP site import/replacement, preview, and rollback features now present on `main`.

- **Phase K — Complete Admin Unification, Executive KPI Dashboard & Core Modularization**:
  - Unified all 6 remaining admin & module pages (`admin/index.php`, `admin/site.php`, `admin/seo.php`, `modules/blog/admin.php`, `modules/forms/admin.php`, `modules/users/admin.php`) with the persistent RBAC sidebar shell (`admin/layout.php`), eliminating Split-Brain UI completely.
  - Added a live **Executive KPI Dashboard** on `admin/index.php` (paid revenue, pending/awaiting-verification orders, published & low-stock products, active campaigns, and active DB engine).
  - Replaced all remaining native `confirm()` and `prompt()` dialogs with custom RTL `FastilieUX.confirm` and `FastilieUX.copyModal`, converted remaining `UTC` dates in `admin/site.php` and `modules/forms/admin.php` to Jalali (Asia/Tehran), added double-submit button locking (`FastilieUX.setBusy` & checkout submit lock in `assets/shop.js`), and added keyboard `ArrowLeft`/`ArrowRight` accessibility on tablists.
  - Split `modules/shop/shop-core.php` into `coupons-shipping.php`, `cart-core.php`, and `shop-core.php` (100% backward compatible), and added a 60-second catalog attribute facets micro-cache with automatic invalidation on product/category updates.
  - Expanded automated & security test suite to **50 passing tests**.
- **Phase I — Engineering, Security, Performance & Persian Content**:
  - Jalali date/time converter (`fi_gregorian_to_jalali`, `fi_jalali_date`, Asia/Tehran) wired into printable A4 invoices, shop orders, and system audit logs.
  - XSS-safe Markdown renderer (`fi_render_safe_markdown`) wired into SSR product pages and blog posts (strips raw HTML and `javascript:` URIs).
  - Eliminated N+1 queries in `fi_shop_products_list` and `fi_shop_orders_list` via single batch `WHERE ... IN (...)` hydration.
  - Modularized `modules/shop/orders-core.php` into `settings.php`, `gateways.php`, and `orders-core.php` (100% backward compatible).
  - Added per-IP checkout rate limiter (`fi_shop_checkout_rate_limit`), `fi_with_lock` concurrency lock on campaign click tracking, interactive multi-image product gallery thumbnails, and non-blocking RTL storefront cart Toasts (`assets/shop.js`).
- **Phase J — Unified Admin UI/UX Overhaul & Modular Shop Admin**:
  - Shared persistent RTL sidebar & topbar shell (`admin/layout.php`) with RBAC-aware navigation and mobile drawer toggle across Shop, Campaigns, Media, Reviews, System, and Health panels.
  - Unified Design System in `assets/admin.css` with bundled offline Persian WOFF2 fonts (`assets/fonts/fastilie-fa-regular.woff2`, `assets/fonts/fastilie-fa-bold.woff2`) and mobile-safe `.fi-table-wrap` responsive tables.
  - Upgraded `assets/admin-ux.js` (`FastilieUX`) with non-blocking RTL Toasts, custom RTL Confirm Modal (replacing native `window.confirm`), and slide-over Drawers.
  - Split `modules/shop/admin.php` (~1,020 lines) into a lean ~121-line controller, 6 modular views (`modules/shop/views/*.php`) with a slide-over Product Editor Drawer, and external `assets/shop-admin.js` with URL `?tab=` state persistence and instant DOM row updates.
  - Protected `assets/shop-admin.js` and `assets/fonts/fastilie-fa-*.woff2` in `site-manager.php`.

## 0.9.8.5 (2026-12-29)
- **Default Storefront Theme Overhaul (`shop/store-layout.php`, `assets/storefront.css`, `modules/shop/ssr.php`)**:
  - Eliminated duplicate header/footer collisions when users build a custom homepage with global partials (`fi_store_header_html()` / `fi_store_footer_html()`).
  - Fixed undefined `$root` variable bug in `fi_store_foot()` (`FASTILIE_ROOT`) and resolved real site brand name via `fi_store_site_name()` (`fi_config()` -> Theme Bridge -> Persian fallback instead of raw `"Fastilie"`).
  - Upgraded `assets/storefront.css` to Fastilie UI v3 high-contrast Light tokens (`#eef0f4` / `#ffffff` / `#d0d5dd` / `#b4bcc8`), sticky-footer flex layout (eliminating floating mid-page footers), readable cart counter badge, focused Checkout header with trust indicator, and a clean 3-column responsive standalone footer.
- **Global Admin Panel Breadcrumbs (`admin/layout.php`, `assets/fi-ui.css`)**:
  - Added automatic hierarchical breadcrumb navigation (`fi_admin_resolve_breadcrumbs()` / `fi_admin_render_breadcrumbs()`) across all admin hubs, modules, and deep settings/shop tabs in Light & Dark modes and mobile.
  - Cleaned up redundant back-only `.fi-subbar` bars across settings and shop setup views.
