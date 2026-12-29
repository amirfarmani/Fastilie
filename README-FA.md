# فستیلی (Fastilie)

**نسخه فعلی:** `0.9.7.9`  
**وضعیت:** نسخه پایدارسازی و ایمن‌سازی‌شده پیش از انتشار 1.0 با پشتیبانی از ذخیره‌سازی لایه‌ای (JSON / SQLite / MySQL)، کنترل دسترسی RBAC، محافظت CSRF و مجموعه کامل تست‌های خودکار.

Fastilie یک هسته سبک PHP برای مدیریت محتوای سایت‌های استاتیک HTML، CSS و JavaScript است که برای هاست لینوکسی (cPanel و DirectAdmin) بدون نیاز اجباری به دیتابیس و بدون Node.js طراحی شده است.

## دانلود آخرین نسخه

- **دانلود مستقیم آخرین نسخه فستیلی:** [Fastilie-latest.zip](https://github.com/amirfarmani/Fastilie/releases/latest/download/Fastilie-latest.zip)
- **دانلود افزونه مهاجرت وردپرس:** [fastilie-migrator.zip](https://github.com/amirfarmani/fastilie-migrator/releases/latest/download/fastilie-migrator.zip)
- **صفحه همه نسخه‌ها:** [GitHub Releases](https://github.com/amirfarmani/Fastilie/releases)

## امکانات کلیدی (نسخه `0.9.7.9`)

- **راه‌اندازی سریع و مدیریت صفحه‌به‌صفحه HTML:** ویزارد دو مرحله‌ای شروع کار، آپلود مستقل هر صفحه HTML با Slug دلخواه (`/`, `/about`, `/login`, `/profile`)، بکاپ و بازگردانی مستقل هر صفحه و امکان محافظت صفحات خصوصی برای کاربران واردشده.
- **آپلود یکجای سایت با ZIP، پیش‌نمایش ایزوله و بازگشت (Rollback):** بررسی کامل امنیت بسته ZIP (جلوگیری از Path Traversal، Symlink، فایل‌های PHP/اجرایی و تداخل با مسیرهای سیستمی)، مشاهده پیش‌نمایش در `/admin/preview.php` پیش از انتشار و Rollback یک‌کلیکی بدون حذف محتوا، کاربران و تنظیمات.
- **ویرایشگر بصری روی صفحه (`/admin/visual-editor.php`) و اجزای مشترک:** ویرایش مستقیم متن، تصویر و لینک روی نمای زنده سایت با پخت دقیق در HTML، مدیریت هدر و فوتر مشترک (`data-fi-partial`) و اسکن خودکار صفحات (`client.js`).
- **همگام‌سازی محتوا با هوش مصنوعی (`/admin/ai-sync.php`):** خروجی و ورودی امن JSON/ZIP برای صفحات، سئو، وبلاگ، دیدگاه‌ها، کمپین‌ها و متن محصولات با پیش‌نمایش تغییرات، پاکسازی XSS/PHP، اسنپ‌شات خودکار و بازگشت یک‌کلیکی.
- **مهاجرت از وردپرس و ووکامرس (`modules/wp-migrator/`):** انتقال تمیز محتوا، محصولات، سفارش‌ها، کاربران، فرم‌ها و ریدایرکت‌های ۳۰۱ با کمک افزونه [Fastilie Migrator](https://github.com/amirfarmani/fastilie-migrator).
- **ماژول وبلاگ با قالب اختصاصی HTML (`modules/blog/`):** آپلود فایل‌های `blog.html` و `post.html` اختصاصی با `data-fi-slot` و `data-fi-template="post-card"`، پشتیبانی کامل از اسلاگ فارسی و تولید صفحات استاتیک سریع در `/blog/`.
- **ماژول فروشگاه و درگاه‌های ایرانی (`modules/shop/`):** محصولات ساده، متغیر و دیجیتال، کد تخفیف، روش‌های ارسال، سبد خرید امن سمت سرور، کسر تراکنشی موجودی، درگاه‌های **زرین‌پال v4**، **زیبال**، **کارت‌به‌کارت با آپلود فیش** و **پرداخت در محل**، فاکتور چاپی A4، دانلود امضاشده HMAC، پیگیری سفارش مهمان و وب‌هوک.
- **کاربران، فرم‌ها، کتابخانه رسانه، دیدگاه‌ها و کمپین‌ها:** ورود و ثبت‌نام با ایمیل/موبایل/OTP و پروفایل کامل (`modules/users/`)، فرم بدون کد (`data-fi-form`)، آپلود رسانه با تبدیل خودکار به WebP (`modules/media/`)، دیدگاه و امتیازدهی با انتشار زمان‌بندی‌شده (`modules/reviews/`) و مدیریت کمپین‌ها (`modules/campaigns/`).
- **سئو، بررسی سلامت هاست و بکاپ کامل:** تنظیمات سئو و Open Graph برای هر صفحه، تولید خودکار `sitemap.xml` و `robots.txt`، مدیریت ریدایرکت ۳۰۱ UTF-8 (`/admin/seo.php`)، بررسی سلامت امنیتی هاست (`/admin/health.php`) و بکاپ/بازیابی کامل با امضای SHA-256.
- **ذخیره‌سازی ترکیبی و چندمدیره RBAC (`/admin/system.php`):** انتخاب بین JSON (سبک بدون دیتابیس)، SQLite و MySQL/MariaDB؛ تعریف مدیران با نقش‌های `owner`، `admin`، `shop_manager` و `editor` همراه با تأیید دو مرحله‌ای (TOTP)، احراز هویت مجدد و Audit Log.

## پیش‌نیازها

- PHP نسخه 8.2 یا بالاتر
- Apache با پشتیبانی از `.htaccess` (یا Nginx با الگوی [nginx.conf.example](nginx.conf.example))
- افزونه‌های PHP: `DOM`، `mbstring`، `fileinfo`، `json` و `zip` (`ZipArchive`)
- دسترسی نوشتن برای پوشه‌های `storage` و `uploads` (استفاده از SQLite یا MySQL اختیاری است)

## مستندات

- [راهنمای نصب](docs/INSTALL-FA.md)
- [راهنمای استفاده](docs/USER-GUIDE-FA.md)
- [راهنمای مهاجرت از وردپرس](docs/WP-MIGRATION-FA.md)
- [ساختار ماژول‌ها](MODULES.md) و [قرارداد ماژول‌ها](docs/MODULE-CONTRACT.md)
- [قرارداد قالب‌ها](docs/THEME-CONTRACT.md)
- [تغییرات نسخه‌ها](CHANGELOG.md)
- [سیاست امنیتی](SECURITY.md)

## مجوز

MIT؛ جزئیات در فایل [LICENSE](LICENSE).
