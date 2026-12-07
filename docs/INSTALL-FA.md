# راهنمای نصب Fastilie روی هاست cPanel

## پیش‌نیازها
- PHP نسخه 8.1 یا بالاتر
- وب‌سرور Apache با پشتیبانی از .htaccess
- افزونه‌های PHP با نام‌های fileinfo و json
- گواهی SSL و دسترسی HTTPS
- دیتابیس و Node.js لازم نیست.

## ۱. دانلود بسته نصب
از صفحه [آخرین انتشار Fastilie](https://github.com/amirfarmani/Fastilie/releases/latest) فایل ZIP آماده نصب را دریافت کن. برای نصب عادی، ZIP بخش Releases را دانلود کن؛ لازم نیست گزینه Code → Download ZIP را بزنی.

## ۲. آپلود در هاست
1. وارد cPanel شو و File Manager را باز کن.
2. وارد public_html شو.
3. فایل ZIP را Upload و Extract کن.
4. مطمئن شو پوشه نهایی public_html/fastilie/ است.
5. آدرس https://YOUR-DOMAIN/fastilie/admin/setup.php را باز کن.

## ۳. راه‌اندازی مدیر
1. صفحه Setup یک کلید تصادفی مخصوص این نصب ایجاد می‌کند.
2. در cPanel → File Manager فایل fastilie/storage/setup-token.txt را باز کن و کلید را کپی کن.
3. کلید را در صفحه Setup وارد کن.
4. رمز مدیر باید حداقل ۸ کاراکتر و شامل حرف بزرگ، حرف کوچک، عدد و نماد باشد.
5. کلید راه‌اندازی پس از تکمیل نصب حذف می‌شود.
6. وارد https://YOUR-DOMAIN/fastilie/admin/ شو.

رمز را در جای امن نگه دار. بازیابی ایمیلی در این نسخه وجود ندارد.

## ۴. دسترسی نوشتن
پوشه‌های fastilie/storage و fastilie/uploads باید برای PHP قابل نوشتن باشند. ابتدا سطح دسترسی معمول 755 را امتحان کن. از تنظیم 777 خودداری کن.

## ۵. اتصال سایت HTML
در فایل HTML سایت، پیش از </body> اسکریپت زیر را اضافه کن:

```html
<script src="/fastilie/assets/client.js" defer></script>
```

برای اتصال متن:
```html
<h1 data-fastilie="hero_title">عنوان فعلی</h1>
<p data-fastilie="hero_description">توضیح فعلی</p>
```

برای تصویر و لینک:
```html
<img src="/images/hero.jpg" data-fastilie-src="hero_image" alt="تصویر اصلی">
<a href="https://example.com" data-fastilie-href="primary_link">مشاهده</a>
```

کلیدهای استفاده‌شده باید در fastilie/config/site.json تعریف شده باشند.

## ۶. پشتیبان‌گیری و ارتقا
پیش از ارتقا از fastilie/storage، fastilie/uploads و فایل‌های سایت نسخه پشتیبان بگیر. هنگام جایگزینی برنامه، پوشه‌های داده را حذف نکن.
