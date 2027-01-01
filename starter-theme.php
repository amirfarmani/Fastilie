<?php
declare(strict_types=1);
/**
 * Default Minimalist Persian HTML/CSS Starter Theme for Fastilie (Storefront V3 Unified).
 * Installs clean overridable index.html, about.html, contact.html, and assets/starter.css
 * unified with shop/store-layout.php & assets/storefront.css.
 */

function fi_starter_css(string $primary = '#111827'): string {
  if (!preg_match('/^#[0-9a-fA-F]{6}$/', $primary)) $primary = '#111827';
  $r = hexdec(substr($primary, 1, 2));
  $g = hexdec(substr($primary, 3, 2));
  $b = hexdec(substr($primary, 5, 2));
  $priH = sprintf('#%02x%02x%02x', max(0, (int)round($r * 0.84)), max(0, (int)round($g * 0.84)), max(0, (int)round($b * 0.84)));
  $soft = "rgba({$r},{$g},{$b},0.08)";
  return <<<CSS
@font-face{font-family:'FiStarter';src:url('/assets/fonts/fastilie-fa-regular.woff2') format('woff2');font-weight:400;font-style:normal;font-display:block}
@font-face{font-family:'FiStarter';src:url('/assets/fonts/fastilie-fa-bold.woff2') format('woff2');font-weight:700;font-style:normal;font-display:block}
:root{--fi-pri:{$primary};--fi-pri-h:{$priH};--fi-pri-soft:{$soft};--fi-bg:#f3f4f6;--fi-card:#ffffff;--fi-bd:#e5e7eb;--fi-text:#111827;--fi-muted:#6b7280}
*{box-sizing:border-box}
body{margin:0;font-family:'FiStarter',Tahoma,sans-serif;background:var(--fi-bg);color:var(--fi-text);line-height:1.8;direction:rtl;-webkit-font-smoothing:antialiased}
.fi-home-wrap{max-width:1180px;margin:0 auto;padding:24px 20px 48px;display:flex;flex-direction:column;gap:34px}
.fi-home-hero{background:var(--fi-card);border:1px solid var(--fi-bd);border-radius:24px;padding:34px 36px;display:grid;grid-template-columns:minmax(0,1.1fr) minmax(0,0.9fr);gap:32px;align-items:center}
.fi-home-hero-copy{display:flex;flex-direction:column;align-items:flex-start;gap:14px}
.fi-eyebrow{display:inline-flex;align-items:center;gap:6px;padding:5px 14px;border-radius:999px;background:#f3f4f6;color:#374151;border:1px solid var(--fi-bd);font-size:12px;font-weight:700}
.fi-home-hero h1{margin:0;font-size:clamp(24px,3.2vw,36px);line-height:1.38;letter-spacing:-.3px;font-weight:800;color:var(--fi-text)}
.fi-home-hero p{margin:0;max-width:520px;color:var(--fi-muted);font-size:14.5px;line-height:1.9}
.fi-btns{display:flex;gap:10px;flex-wrap:wrap;margin-top:6px}
.fi-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:10px 22px;border-radius:999px;text-decoration:none;font-weight:700;font-size:13.5px;border:1px solid var(--fi-bd);background:#fff;color:var(--fi-text);cursor:pointer;transition:background .15s,border-color .15s}
.fi-btn:hover{border-color:#d1d5db;background:#f8fafc}
.fi-btn.primary{background:var(--fi-pri);color:#fff;border-color:var(--fi-pri)}
.fi-btn.primary:hover{background:var(--fi-pri-h);border-color:var(--fi-pri-h)}
.fi-home-hero-media{width:100%;aspect-ratio:16/10;border-radius:18px;overflow:hidden;background:#e5e7eb;border:1px solid var(--fi-bd)}
.fi-home-hero-media img{width:100%;height:100%;object-fit:cover;display:block}
.fi-sec-hd{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;margin-bottom:18px;flex-wrap:wrap}
.fi-sec-hd h2{margin:0;font-size:20px;font-weight:800;color:var(--fi-text)}
.fi-sec-hd p{margin:4px 0 0;font-size:13px;color:var(--fi-muted)}
.fi-sec-link{font-size:13px;font-weight:700;color:var(--fi-muted);text-decoration:none;display:inline-flex;align-items:center;gap:4px}
.fi-sec-link:hover{color:var(--fi-text)}
.fi-home-prod-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}
.fi-home-prod-card{background:var(--fi-card);border:1px solid var(--fi-bd);border-radius:20px;overflow:hidden;display:flex;flex-direction:column;transition:transform .16s,border-color .16s}
.fi-home-prod-card:hover{transform:translateY(-2px);border-color:#d1d5db}
.fi-home-prod-img{display:block;width:100%;aspect-ratio:4/3;background:#f3f4f6;overflow:hidden}
.fi-home-prod-img img{width:100%;height:100%;object-fit:cover;display:block}
.fi-home-prod-body{padding:16px 18px 18px;display:flex;flex-direction:column;gap:8px;flex:1}
.fi-home-prod-cat{font-size:11.5px;font-weight:700;color:var(--fi-muted)}
.fi-home-prod-title{margin:0;font-size:15px;font-weight:800;color:var(--fi-text);line-height:1.5}
.fi-home-prod-title a{color:inherit;text-decoration:none}
.fi-home-prod-foot{margin-top:auto;padding-top:10px;display:flex;align-items:center;justify-content:space-between;gap:10px}
.fi-home-prod-price{font-size:14px;font-weight:800;color:var(--fi-text)}
.fi-home-prod-btn{display:inline-flex;align-items:center;justify-content:center;padding:6px 16px;border-radius:999px;border:1px solid var(--fi-bd);background:#f9fafb;color:var(--fi-text);font-size:12.5px;font-weight:700;text-decoration:none;transition:background .15s,border-color .15s}
.fi-home-prod-btn:hover{background:#111827;color:#fff;border-color:#111827}
.fi-home-blog-box{background:var(--fi-card);border:1px solid var(--fi-bd);border-radius:24px;padding:24px 26px}
.fi-home-blog-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.fi-home-blog-card{display:flex;flex-direction:column;gap:6px;padding:18px 20px;border-radius:16px;background:#f7f8fa;border:1px solid var(--fi-bd);text-decoration:none;color:var(--fi-text);transition:border-color .15s,background .15s}
.fi-home-blog-card:hover{border-color:#d1d5db;background:#fff}
.fi-home-blog-meta{font-size:11.5px;color:var(--fi-muted);font-weight:600}
.fi-home-blog-card h3{margin:0;font-size:14.5px;font-weight:800;line-height:1.6;color:var(--fi-text)}
.fi-page-card{background:var(--fi-card);border:1px solid var(--fi-bd);border-radius:24px;padding:34px 36px;max-width:760px;margin:0 auto;width:100%}
.fi-page-card h1{margin:10px 0 12px;font-size:clamp(22px,3vw,32px);font-weight:800}
.fi-page-card p{margin:0;color:var(--fi-muted);font-size:14.5px;line-height:1.9}
.fi-form{max-width:560px;margin:0 auto;width:100%;background:#fff;border:1px solid var(--fi-bd);border-radius:24px;padding:28px;display:grid;gap:14px}
.fi-form label{display:grid;gap:6px;font-size:12.5px;font-weight:700}
.fi-form input,.fi-form textarea{border:1px solid var(--fi-bd);border-radius:14px;padding:10px 14px;font:inherit;font-size:14px;background:#fff}
.fi-form input:focus,.fi-form textarea:focus{outline:1px solid var(--fi-pri);outline-offset:2px}
.fi-form textarea{min-height:110px;resize:vertical}
@media(max-width:900px){.fi-home-hero{grid-template-columns:1fr;padding:24px}.fi-home-prod-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
.fi-st-empty{grid-column:1/-1;background:var(--fi-card);border:1px dashed var(--fi-bd);border-radius:18px;padding:28px 20px;text-align:center;color:var(--fi-muted);font-size:13.5px;line-height:1.8}
.fi-st-empty strong{display:block;color:var(--fi-text);font-size:15px;margin-bottom:4px}
.fi-st-loading{opacity:.6;pointer-events:none;transition:opacity .2s ease}
@media(max-width:620px){html,body{overflow-x:hidden}.fi-home-prod-grid,.fi-home-blog-grid{grid-template-columns:1fr}.fi-home-wrap{padding:16px 14px 36px;gap:22px}.fi-home-hero,.fi-page-card,.fi-form,.fi-home-blog-box{padding:20px 16px;border-radius:18px}.fi-btns .fi-btn{width:100%}}
CSS;
}

function fi_starter_shell(string $title, string $siteName, string $bodyHtml, bool $withShop, bool $showPowered = true, string $activeNav = 'home', string $root = FASTILIE_ROOT): string {
  $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $headerHtml = '';
  $footerHtml = '';
  $storeLayoutPath = rtrim($root, '/') . '/shop/store-layout.php';
  if (!is_file($storeLayoutPath)) $storeLayoutPath = __DIR__ . '/shop/store-layout.php';
  if (is_file($storeLayoutPath)) {
    require_once $storeLayoutPath;
    if (function_exists('fi_store_header_html')) {
      $headerHtml = fi_store_header_html($activeNav, $siteName, $root);
    }
    if (function_exists('fi_store_footer_html')) {
      $footerHtml = fi_store_footer_html($root);
    }
  }
  if ($headerHtml === '') {
    $shopLink = $withShop ? '<a href="/shop">فروشگاه</a>' : '';
    $navLinks = "<a href=\"/\">صفحه اصلی</a>{$shopLink}<a href=\"/blog\">وبلاگ</a><a href=\"/about.html\">درباره ما</a><a href=\"/contact.html\">تماس با ما</a>";
    $headerHtml = "<header class=\"st-header\"><div class=\"st-header-in\"><a class=\"st-brand\" href=\"/\"><img src=\"/assets/logo.svg\" alt=\"{$e($siteName)}\"><span>{$e($siteName)}</span></a><nav class=\"st-nav\">{$navLinks}</nav></div></header>";
  }
  if ($footerHtml === '') {
    $footerHtml = "<footer class=\"st-footer\"><div class=\"st-footer-in\"><span>© {$e($siteName)}</span></div></footer>";
  }
  $shopScripts = $withShop
    ? "<script src=\"/assets/shop.js\" defer></script>\n<script src=\"/assets/storefront.js\" defer></script>\n"
    : '';
  return "<!doctype html>\n<html lang=\"fa\" dir=\"rtl\">\n<head>\n"
    . "<meta charset=\"utf-8\">\n<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">\n"
    . "<title>{$e($title)} | {$e($siteName)}</title>\n"
    . "<link rel=\"icon\" href=\"/assets/favicon.svg\">\n"
    . "<link rel=\"stylesheet\" href=\"/assets/storefront.css\">\n"
    . "<link rel=\"stylesheet\" href=\"/assets/starter.css\">\n"
    . "</head>\n<body>\n"
    . $headerHtml . "\n"
    . "<main class=\"fi-home-wrap\">\n{$bodyHtml}\n</main>\n"
    . $footerHtml . "\n"
    . "<script src=\"/assets/client.js\" defer></script>\n"
    . $shopScripts
    . "<script src=\"/assets/router.js\" defer></script>\n</body>\n</html>\n";
}

function fi_install_starter_theme(string $root = FASTILIE_ROOT, string $siteName = 'سایت من', bool $withShop = false, bool $overwrite = false): array {
  $root = rtrim($root, '/');
  $siteName = trim($siteName) ?: 'سایت من';
  $written = [];

  $primary = '#111827';
  $showPowered = true;
  if (is_file($root . '/shop/store-layout.php')) {
    require_once $root . '/shop/store-layout.php';
    if (function_exists('fi_store_theme_read')) {
      $th = fi_store_theme_read($root);
      $primary = (string)($th['primary'] ?? '#111827');
      $showPowered = !empty($th['show_powered_by']);
    }
  }

  $cssPath = $root . '/assets/starter.css';
  if ($overwrite || !is_file($cssPath)) {
    @file_put_contents($cssPath, fi_starter_css($primary), LOCK_EX);
    $written[] = 'assets/starter.css';
  }

  $heroCta = $withShop
    ? '<a class="fi-btn primary" href="/shop" data-fi-key="hero-cta">مشاهده همه محصولات ←</a><a class="fi-btn" href="/track">پیگیری سفارش</a>'
    : '<a class="fi-btn primary" href="/contact.html" data-fi-key="hero-cta">شروع همکاری و تماس ←</a><a class="fi-btn" href="/about.html">درباره ما</a>';

  $productsSection = $withShop ? (
      "<section aria-label=\"محصولات پرفروش\">\n"
    . "  <div class=\"fi-sec-hd\">\n"
    . "    <div><h2>محصولات پرفروش</h2><p>محبوب‌ترین محصولات، دوره‌ها و فایل‌های آماده فروشگاه</p></div>\n"
    . "    <a class=\"fi-sec-link\" href=\"/shop\">همه محصولات ←</a>\n"
    . "  </div>\n"
    . "  <div class=\"fi-home-prod-grid\" data-fi-shop=\"catalog\" data-fi-limit=\"3\">\n"
    . "    <article class=\"fi-home-prod-card\" data-fi-template=\"product-card\">\n"
    . "      <a class=\"fi-home-prod-img\" data-fi-slot=\"product-link\" href=\"/shop\"><img data-fi-slot=\"product-image\" src=\"/assets/placeholder.svg\" alt=\"تصویر محصول\" loading=\"lazy\"></a>\n"
    . "      <div class=\"fi-home-prod-body\">\n"
    . "        <span class=\"fi-home-prod-cat\" data-fi-slot=\"product-category\">محصولات فروشگاه</span>\n"
    . "        <h3 class=\"fi-home-prod-title\"><a data-fi-slot=\"product-link\" href=\"/shop\"><span data-fi-slot=\"product-title\">عنوان محصول نمونه</span></a></h3>\n"
    . "        <div class=\"fi-home-prod-foot\">\n"
    . "          <span class=\"fi-home-prod-price\" data-fi-slot=\"product-price\">۰ تومان</span>\n"
    . "          <a class=\"fi-home-prod-btn\" data-fi-slot=\"product-link\" href=\"/shop\">مشاهده</a>\n"
    . "        </div>\n"
    . "      </div>\n"
    . "    </article>\n"
    . "  </div>\n"
    . "</section>\n"
  ) : '';

  $blogSection =
      "<section class=\"fi-home-blog-box\" aria-label=\"تازه‌ترین نوشته‌های وبلاگ\">\n"
    . "  <div class=\"fi-sec-hd\" style=\"margin-bottom:14px\">\n"
    . "    <h2>تازه‌ترین نوشته‌های وبلاگ</h2>\n"
    . "    <a class=\"fi-sec-link\" href=\"/blog\">آرشیو مقالات</a>\n"
    . "  </div>\n"
    . "  <div class=\"fi-home-blog-grid\" data-fi-blog=\"latest\" data-fi-limit=\"2\">\n"
    . "    <a class=\"fi-home-blog-card\" data-fi-template=\"post-card\" data-fi-slot=\"post-link\" href=\"/blog\">\n"
    . "      <span class=\"fi-home-blog-meta\" data-fi-slot=\"post-date\">تازه‌ترین مقاله</span>\n"
    . "      <h3 data-fi-slot=\"post-title\">اولین نوشته وبلاگ شما پس از انتشار اینجا نمایش داده می‌شود</h3>\n"
    . "    </a>\n"
    . "  </div>\n"
    . "</section>";

  $indexBody =
      "<section class=\"fi-home-hero\" id=\"hero\">\n"
    . "  <div class=\"fi-home-hero-copy\">\n"
    . "    <span class=\"fi-eyebrow\" data-fi-key=\"hero-eyebrow\">خوش آمدید به {$siteName}</span>\n"
    . "    <h1 data-fi-key=\"hero-title\">تجربه‌ای سریع، تمیز و حرفه‌ای برای مخاطبان شما</h1>\n"
    . "    <p data-fi-key=\"hero-subtitle\">این قالب پیش‌فرض و یکپارچه فستی‌لای است. تمام متن‌ها، تصاویر و بخش‌ها را می‌توانید مستقیم از ویرایشگر بصری پنل تغییر دهید.</p>\n"
    . "    <div class=\"fi-btns\">{$heroCta}</div>\n"
    . "  </div>\n"
    . "  <div class=\"fi-home-hero-media\"><img src=\"/assets/placeholder.svg\" alt=\"{$siteName}\"></div>\n"
    . "</section>\n"
    . $productsSection
    . $blogSection;

  $pages = [
    'index.html' => fi_starter_shell('صفحه اصلی', $siteName, $indexBody, $withShop, $showPowered, 'home', $root),
    'about.html' => fi_starter_shell('درباره ما', $siteName,
      "<section class=\"fi-page-card\" id=\"about\">\n"
      . "  <span class=\"fi-eyebrow\">معرفی برند</span>\n"
      . "  <h1>درباره {$siteName}</h1>\n"
      . "  <p>اینجا داستان برند، خدمات اصلی و ارزش‌هایی که به مشتریان ارائه می‌دهید را معرفی کنید. تمام این متن‌ها از پنل مدیریت قابل ویرایش هستند.</p>\n"
      . "</section>", $withShop, $showPowered, 'about', $root),
    'contact.html' => fi_starter_shell('تماس با ما', $siteName,
      "<section class=\"fi-page-card\" id=\"contact-head\">\n"
      . "  <span class=\"fi-eyebrow\">ارتباط مستقیم</span>\n"
      . "  <h1>تماس با {$siteName}</h1>\n"
      . "  <p>پیام خود را از طریق فرم زیر ارسال کنید؛ پیام شما مستقیماً در بخش «فرم‌ها» در پنل مدیریت ثبت می‌شود.</p>\n"
      . "</section>\n"
      . "<form class=\"fi-form\" data-fi-form=\"contact\" method=\"post\">\n"
      . "  <label>نام و نام خانوادگی<input type=\"text\" name=\"name\" required placeholder=\"نام شما\"></label>\n"
      . "  <label>شماره تماس یا ایمیل<input type=\"text\" name=\"contact\" required placeholder=\"0912... یا email@example.com\"></label>\n"
      . "  <label>متن پیام<textarea name=\"message\" required placeholder=\"پیام خود را بنویسید…\"></textarea></label>\n"
      . "  <button type=\"submit\" class=\"fi-btn primary\">ارسال پیام</button>\n"
      . "  <div data-fi-form-status></div>\n"
      . "</form>", $withShop, $showPowered, 'contact', $root),
  ];

  foreach ($pages as $rel => $html) {
    $dest = $root . '/' . $rel;
    if ($overwrite || !is_file($dest)) {
      @file_put_contents($dest, $html, LOCK_EX);
      $written[] = $rel;
    }
  }

  $scan = fi_scan_site($root);
  if (!empty($scan['ok'])) {
    fi_update_content(static function (array $d) use ($scan, $siteName): array {
      $d['mapping'] = $scan['items'];
      $d['content']['site_name'] = $siteName;
      return $d;
    }, $root);
  }

  return ['ok' => true, 'written' => $written, 'scan_count' => (int)($scan['count'] ?? 0)];
}
