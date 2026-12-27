# قرارداد رسمی قالب Fastilie (`THEME-CONTRACT`)

این سند مرجع واحد ساخت قالب‌های HTML5 (دستی یا با هوش مصنوعی) برای اتصال بدون خطا به **Fastilie 0.9.7.3+** است. تمام ویژگی‌ها، اسلات‌ها و توکن‌های این سند مستقیماً با کد اجرایی Fastilie تطابق دارند.

---

## ۱. قواعد پایهٔ همهٔ قالب‌ها (الزامی)

- **فرمت تحویل:** HTML5 خالص، راست‌چین (`<html lang="fa" dir="rtl">`) با فایل‌های جداگانه (`index.html`, `about.html`, `contact.html`, `assets/style.css`, `assets/app.js`). بدون `<?php`، بدون Node/React/Build-Step.
- **مسیرهای از ریشه:** تمام لینک‌ها و فایل‌های استاتیک باید با `/` شروع شوند (مثلاً `/assets/style.css` و `/about`).
- **ناوبری نرم (Soft Router):** محتوای اصلی هر صفحه را داخل `<main>...</main>` قرار دهید تا `assets/router.js` جابه‌جایی بین صفحات را بدون چشمک هدر انجام دهد. برای خروج یک لینک خاص از روتر نرم، ویژگی `data-fi-no-router` بگذارید (`assets/router.js:68`).
- **رنگ برند:** در `<head>` تگ `<meta name="theme-color" content="#HEX">` و در CSS متغیر `--primary` را تعریف کنید تا `theme-bridge.php` رنگ برند را خودکار تشخیص دهد.
- **تزریق خودکار اسکریپت‌ها:** اسکریپت‌های هسته (`/assets/client.js`, `/assets/router.js`, `/assets/shop.js`, `/assets/auth.js`) را **دستی اضافه نکنید**؛ سیستم هنگام انتشار یا ذخیرهٔ برگه آن‌ها را بر اساس پروفایل فعال تزریق می‌کند.

### تفکیک پروفایل‌ها (`storage/profile.json`)

| پروفایل | ذخیره‌سازی | ماژول‌های مجاز در قالب | ماژول‌های خاموش (غیرمجاز در قالب) |
|---|---|---|---|
| **شرکتی / شخصی (`corporate`)** | فقط `JSON` | متن/تصویر/لینک، هدر/فوتر مشترک، وبلاگ، فرم‌ها، بنرها، دیدگاه وبلاگ | `shop` و `users` (از `data-fi-shop` و `data-fi-auth` استفاده **نکنید**؛ اسکریپت‌هایشان تزریق نمی‌شود) |
| **فروشگاهی (`ecommerce`)** | `SQLite` / `MySQL` | همهٔ موارد بالا + فروشگاه کامل و حساب کاربری مشتریان | — |

---

## ۲. متن، تصویر، لینک، هدر/فوتر مشترک، فرم و بنر

### الف) متن، تصویر و لینک قابل‌ویرایش در ویرایشگر بصری
اسکنر (`core-scanner.php`) تگ‌های استاندارد (`h1`..`h6`, `p`, `li`, `a`, `button`, `img`, `figcaption`, `blockquote`) را خودکار شناسایی می‌کند و `html-baker.php` تغییرات را مستقیماً در HTML ذخیره می‌کند.
- **توصیهٔ کلیدی پایداری:** به تیترها، دکمه‌ها و تصاویر مهم یک `id` یکتای انگلیسی (مثلاً `id="hero-title"`, `id="hero-cta"`, `id="hero-img"`) بدهید تا حتی پس از تغییر چیدمان، Selector نشکند.
- صفات Alpine.js مانند `x-show="n > 1"` و `@click="..."` و تگ‌های داخل `<script>` هنگام ذخیره دست‌نخورده می‌مانند.

### ب) هدر و فوتر مشترک (Global Partials)
در `assets/client.js` (خطوط ۳۴ تا ۴۳):
```html
<header data-fi-partial="header"></header>
<footer data-fi-partial="footer"></footer>
```

### ج) فرم‌های بدون کد (وقتی ماژول `forms` فعال است)
در `assets/client.js` (خطوط ۱۴۵ تا ۲۰۲):
- روی `<form>` ویژگی `data-fi-form="contact"` (یا هر اسلاگ انگلیسی دلخواه، به‌جز کلمات رزروشدهٔ احراز هویت `register|login|profile|password|forgot|reset`) بگذارید.
- همهٔ ورودی‌ها باید `name` انگلیسی داشته باشند.
- یک کانتینر وضعیت `<div data-fi-form-status></div>` داخل فرم بگذارید.
- برای جلوگیری از اتصال خودکار یک فرم خاص (مثل فرم جستجو)، ویژگی `data-fi-ignore-form` قرار دهید.

### د) بنرها و دیدگاه‌ها (وقتی ماژول‌های `campaigns` / `reviews` فعال‌اند)
- **جایگاه بنر/اسلایدر:** `<div data-fi-banner="hero-slider"></div>` (یا `shop_top`, `shop_product` و هر اسلاگ جایگاه دیگر — `assets/client.js:328-334`).
- **دیدگاه مقاله یا محصول:** `<div data-fi-reviews="post:SLUG"></div>` یا `<div data-fi-reviews="product:SLUG"></div>` (`assets/client.js:211-225`).

---

## ۳. قرارداد وبلاگ (`blog.html` و `post.html`)

اولویت انتخاب قالب در `modules/blog/lib.php` (خطوط ۲۰۵ تا ۲۱۸):
۱) فایل `blog.html` / `post.html` در ریشهٔ قالب ← ۲) قالب آپلودشده در پنل وبلاگ ← ۳) قالب پیش‌فرض.

### الف) روش پیشنهادی: ویژگی‌های `data-fi-slot` و `data-fi-template`

**۱. قالب فهرست مقالات (`blog.html`)** — پردازش در `modules/blog/lib.php` (خطوط ۱۲۳ تا ۱۹۵):
```html
<main>
  <h1 data-fi-slot="blog-title">وبلاگ</h1>
  <p data-fi-slot="blog-description">آخرین نوشته‌ها</p>
  <section data-fi-slot="post-list">
    <article data-fi-template="post-card">
      <a data-fi-slot="post-link" href="#">
        <img data-fi-slot="post-cover" src="" alt="">
        <h2 data-fi-slot="post-title">عنوان نمونه</h2>
        <time data-fi-slot="post-date">۱۴۰۵/۰۱/۰۱</time>
        <p data-fi-slot="post-excerpt">خلاصه نمونه...</p>
      </a>
    </article>
  </section>
</main>
```
> نکته: اگر خود تگ دارای `data-fi-template="post-card"` یک `<a>` باشد، `href` آن نیز خودکار تنظیم می‌شود. اگر مقاله تصویر شاخص نداشته باشد، نود `data-fi-slot="post-cover"` خودکار حذف می‌شود.

**۲. قالب مقالهٔ تکی (`post.html`)**:
- `data-fi-slot="blog-title"` (نام وبلاگ)
- `data-fi-slot="post-title"` (عنوان مقاله — متن ساده)
- `data-fi-slot="post-date"` (تاریخ انتشار)
- `data-fi-slot="post-cover"` (تگ `<img>` یا ظرف تصویر شاخص)
- `data-fi-slot="post-excerpt"` (خلاصهٔ مقاله)
- `data-fi-slot="post-body"` (متن کامل HTML مقاله)

### ب) توکن‌های جایگزینی متنی (`{{TOKEN}}`) در وبلاگ
در `modules/blog/lib.php` (خطوط ۳۲۸–۳۳۷ و ۳۸۹–۳۹۵) نیز این توکن‌ها پشتیبانی می‌شوند:
- برای `blog.html`: `{{BLOG_TITLE}}`, `{{BLOG_DESCRIPTION}}`, `{{BLOG_LABEL}}`, `{{POST_LIST}}`, `{{BRAND_CSS}}`, `{{SITE_NAME}}`, `{{POWERED_BY}}`
- برای `post.html`: `{{POST_TITLE}}`, `{{BLOG_TITLE}}`, `{{POST_EXCERPT}}`, `{{POST_DATE}}`, `{{POST_COVER}}`, `{{POST_BODY}}`, `{{POST_CANONICAL}}`, `{{BRAND_CSS}}`, `{{SITE_NAME}}`, `{{POWERED_BY}}`

---

## ۴. قرارداد فروشگاه و کاربران (فقط در پروفایل `ecommerce`)

### الف) مسیرهای استاندارد قابل‌جایگزینی
مسیرهای `.htaccess` در صورت نبود فایل اختصاصی، صفحات پیش‌فرض `/shop/*.php` را نمایش می‌دهند؛ با قرار دادن فایل‌های زیر در ریشهٔ قالب می‌توانید ظاهر هر بخش را اختصاصی کنید:
- `/shop` ← `shop.html`
- `/product/{slug}/` ← `product.html` (قالب کامپایل SSR برای همهٔ محصولات)
- `/cart` ← `cart.html`
- `/checkout` ← `checkout.html`
- `/account` ← `account.html`
- `/track` ← `track.html`

### ب) قالب صفحهٔ تکی محصول (`product.html`)
موتور SSR (`modules/shop/ssr.php`، خطوط ۲۰۰ تا ۲۲۶) فایل `product.html` را با توکن‌های زیر کامپایل کرده و تگ‌های سئو (`title`, `description`, `og:*`, `robots`, `canonical`, Schema `Product`/`BreadcrumbList`) و اسکریپت‌های فروشگاه را خودکار تزریق می‌کند:

| توکن SSR | خروجی تزریق‌شده |
|---|---|
| `{{TITLE}}` | عنوان محصول |
| `{{PRICE}}` | قیمت مؤثر (با واحد تومان) |
| `{{COMPARE_PRICE}}` | قیمت قبل از تخفیف (در صورت وجود تخفیف) |
| `{{EXCERPT}}` | خلاصهٔ محصول |
| `{{DESCRIPTION}}` | توضیحات کامل (رندر HTML امن) |
| `{{IMAGE}}` | آدرس تصویر اصلی محصول |
| `{{GALLERY}}` | بندانگشتی‌های گالری با `data-fi-gallery` و `data-fi-gallery-thumb` |
| `{{SLUG}}` | اسلاگ محصول (برای `data-fi-product-slug="{{SLUG}}"`) |
| `{{AVAILABILITY}}` | «موجود» یا «ناموجود» |
| `{{CATEGORY}}` | نام دسته‌بندی محصول |
| `{{BREADCRUMB}}` | نوار مسیر `<nav class="fi-bc">` |
| `{{RELATED_PRODUCTS}}` | بخش «محصولات مشابه» |

**نمونهٔ حداقلی و استاندارد `product.html`:**
```html
<main>
  {{BREADCRUMB}}
  <div data-fi-banner="shop_product"></div>
  <article data-fi-shop="product" data-fi-product-slug="{{SLUG}}">
    <img data-fi-slot="product-image" src="{{IMAGE}}" alt="{{TITLE}}">
    {{GALLERY}}
    <h1 data-fi-slot="product-title">{{TITLE}}</h1>
    <p data-fi-slot="product-excerpt">{{EXCERPT}}</p>
    <div data-fi-slot="product-price">{{PRICE}}</div>
    <del data-fi-slot="product-original-price">{{COMPARE_PRICE}}</del>
    <select data-fi-shop="variants"></select>
    <input type="number" data-fi-shop="qty" min="1" value="1">
    <button type="button" data-fi-add-to-cart>افزودن به سبد خرید</button>
    <div data-fi-shop-message></div>
    <div data-fi-slot="product-description">{{DESCRIPTION}}</div>
  </article>
  <div data-fi-reviews="product:{{SLUG}}"></div>
  {{RELATED_PRODUCTS}}
</main>
```

### ج) ویژگی‌های تعاملی فروشگاه (`assets/shop.js` و `assets/shop-checkout.js`)
- **شمارنده و جمع سبد در هدر:** `[data-fi-shop="cart-count"]` و `[data-fi-shop="cart-total"]`
- **کاتالوگ پویا (`shop.html`):** کانتینر `[data-fi-shop="catalog"]` با کارت نمونه `[data-fi-template="product-card"]`، فهرست دسته‌ها `[data-fi-shop="categories"]`، فیلتر مشخصات `[data-fi-shop="filters"]` و جستجو `input[data-fi-shop="search"]`.
- **اسلات‌های کارت/صفحه محصول (`data-fi-slot`):** `product-link`, `product-image`, `product-title`, `product-excerpt`, `product-description`, `product-price`, `product-original-price`, `product-stock`.
- **سبد خرید (`cart.html`):** کانتینر `[data-fi-shop="cart"]` با اسلات‌های `cart-items`, `cart-subtotal`, `cart-discount`, `cart-shipping`, `cart-tax`, `cart-weight`, `cart-total`، انتخاب روش ارسال `select[data-fi-shop="shipping"]` و فرم تخفیف `form[data-fi-shop="coupon-form"]`.
- **تسویه‌حساب (`checkout.html`):** `form[data-fi-shop="checkout"]` شامل `select[data-fi-shop="province"]` (یا `select[name="shipping_province"]`) و `[data-fi-shop="checkout-status"]`.
- **پیگیری سفارش (`track.html`):** `form[data-fi-shop="track-order"]` و `[data-fi-shop="track-result"]`.
- **تب‌ها و گالری:** `[data-fi-tab="<panel-id>"]`، `[data-fi-gallery]` و `[data-fi-gallery-thumb="<url>"]`.

### د) ویژگی‌های حساب کاربری مشتریان (`assets/auth.js`)
- **فرم‌ها:** `form[data-fi-form="register|login|profile|password|forgot|reset"]` (با ویژگی اختیاری `data-fi-redirect="/account"`) و ورود پیامکی OTP با `form[data-fi-auth="otp-login"]` شامل `[data-fi-otp-step="code"]` و `[data-fi-auth-message]`.
- **نمایش شرطی:** `data-fi-show="logged-in|guest|recovery-enabled|recovery-disabled"`.
- **دادهٔ کاربر و سفارش‌ها:** `data-fi-user="name|email|mobile|avatar|meta.<key>"`، `[data-fi-avatar-input]`، `[data-fi-user-orders]`، `[data-fi-action="logout"]` و `[data-fi-message]`.

---

## ۵. نکات یک‌دست‌سازی و موارد ممنوعه

1. **استاندارد واحد دکمهٔ افزودن به سبد:** همیشه از `data-fi-add-to-cart` استفاده کنید (ویژگی `data-fi-add-cart` فقط داخلیِ قالب پیش‌فرض `storefront.js` است و نباید در قالب‌های سفارشی به‌کار رود).
2. **منع نشت فروشگاهی در قالب شرکتی:** در پروفایل `corporate`، تگ‌های `data-fi-shop` و `data-fi-auth` و لینک‌های `/shop`, `/cart`, `/checkout`, `/account`, `/track` را در قالب نگذارید (این مسیرها در حالت شرکتی ۴۰۴ برمی‌گردانند).
3. **عدم دستکاری قیمت در فرانت‌اند:** قیمت‌ها، تخفیف‌ها و موجودی همیشه در سرور (`modules/shop/cart-core.php`) محاسبه می‌شوند؛ هیچ کد JS محاسبه‌گر قیمت ننویسید.

## ۵. اسلات خودکار آخرین مقالات در صفحه اصلی (`data-fi-blog="latest"`)

برای اینکه بخش «آخرین مقالات» در `index.html` (یا هر صفحه HTML ریشه) با انتشار هر مقاله در پنل به‌صورت خودکار و سئوفرندلی (Build-Time Bake) به‌روزرسانی شود، یک کانتینر با `data-fi-blog="latest"` و `data-fi-limit="3"` بسازید و دقیقاً یک کارت نمونه با `data-fi-template="post-card"` داخل آن قرار دهید:

```html
<div data-fi-blog="latest" data-fi-limit="3">
  <article data-fi-template="post-card">
    <a data-fi-slot="post-link">
      <img data-fi-slot="post-cover" src="/assets/sample.jpg" alt="">
      <h3 data-fi-slot="post-title">عنوان نمونه</h3>
    </a>
    <time data-fi-slot="post-date">۱۴۰۴/۰۱/۰۱</time>
    <p data-fi-slot="post-excerpt">خلاصه نمونه</p>
  </article>
</div>
```

## ۶. کلیدهای استاندارد `data-fi-key` برای حفظ محتوا هنگام تعویض قالب

با قرار دادن کلیدهای استاندارد روی عناصر اصلی صفحه، هنگام تعویض قالب، متن‌ها و تصاویر ویرایش‌شده شما خودکار روی قالب جدید می‌نشینند:
`brand-name`, `brand-tagline`, `hero-title`, `hero-subtitle`, `hero-cta`, `hero-image`, `about-title`, `about-body`, `contact-phone`, `contact-email`, `contact-address`, `footer-copyright`.
