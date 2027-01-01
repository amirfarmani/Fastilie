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
.fi-bc{display:flex;align-items:center;gap:6px;font-size:12.5px;color:var(--fi-muted);margin:0 0 8px}
.fi-bc a{color:var(--fi-muted);text-decoration:none}
.fi-bc a:hover{color:var(--fi-text)}
.fi-terms-head{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;flex-wrap:wrap;margin:28px 0 22px}
.fi-terms-head h1{margin:6px 0 8px;font-size:28px;font-weight:800;letter-spacing:-.02em;color:#111827}
.fi-terms-head p{margin:0;font-size:14px;color:#6b7280;line-height:1.8}
.fi-terms-updated{display:inline-flex;align-items:center;gap:7px;padding:8px 16px;border-radius:999px;background:#ffffff;border:1px solid #eaecf0;font-size:12.5px;font-weight:600;color:#4b5563;box-shadow:0 1px 4px rgba(15,23,42,.03)}
.fi-terms-updated svg{width:15px;height:15px;color:#6b7280}
.fi-terms-grid{display:grid;grid-template-columns:280px minmax(0,1fr);gap:22px;align-items:start;margin-bottom:44px}
.fi-terms-toc{position:sticky;top:92px;background:#ffffff;border:1px solid #eaecf0;border-radius:22px;padding:22px;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.fi-terms-toc h2{margin:0 0 14px;font-size:15.5px;font-weight:800;color:#111827}
.fi-terms-nav{display:flex;flex-direction:column;gap:4px;margin:0 0 18px;padding:0;list-style:none}
.fi-terms-nav a{display:block;padding:9px 12px;border-radius:12px;font-size:13px;font-weight:600;color:#4b5563;text-decoration:none;transition:background .15s,color .15s}
.fi-terms-nav a:hover,.fi-terms-nav a.is-active{background:#f3f4f6;color:#111827;font-weight:700}
.fi-terms-toc-foot{border-top:1px solid #eef0f4;padding-top:16px}
.fi-terms-toc-foot p{margin:0 0 12px;font-size:12.5px;line-height:1.8;color:#6b7280}
.fi-terms-support-btn{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;min-height:40px;padding:0 16px;border-radius:999px;background:#f7f8fa;border:1px solid #e5e7eb;color:#111827;font-size:13px;font-weight:700;text-decoration:none;transition:background .15s,border-color .15s}
.fi-terms-support-btn:hover{background:#eef0f4;border-color:#d1d5db}
.fi-terms-support-btn svg{width:15px;height:15px}
.fi-terms-main{background:#ffffff;border:1px solid #eaecf0;border-radius:24px;padding:8px 30px;box-shadow:0 2px 12px rgba(15,23,42,.03)}
.fi-terms-sec{padding:24px 0;scroll-margin-top:96px}
.fi-terms-sec + .fi-terms-sec{border-top:1px solid #eef0f4}
.fi-terms-sec h2{margin:0 0 10px;font-size:18px;font-weight:800;color:#111827}
.fi-terms-sec p{margin:0;font-size:14px;line-height:2;color:#4b5563}
@media(max-width:860px){.fi-terms-grid{grid-template-columns:1fr}.fi-terms-toc{position:static}.fi-terms-main{padding:6px 20px}}
.fi-contact-head{margin-bottom:4px}
.fi-contact-head h1{margin:0 0 8px;font-size:clamp(22px,3vw,30px);font-weight:800;letter-spacing:-.2px;color:var(--fi-text)}
.fi-contact-head p{margin:0;font-size:14px;color:var(--fi-muted);line-height:1.85}
.fi-contact-grid{display:grid;grid-template-columns:minmax(0,1.45fr) minmax(0,1fr);gap:20px;align-items:start}
.fi-contact-card{background:var(--fi-card);border:1px solid var(--fi-bd);border-radius:24px;padding:28px 30px;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.fi-contact-card h2{margin:0 0 6px;font-size:17.5px;font-weight:800;color:var(--fi-text)}
.fi-contact-sub{margin:0 0 22px;font-size:13px;color:var(--fi-muted);line-height:1.8}
.fi-contact-form{display:grid;gap:16px}
.fi-contact-row-2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.fi-contact-form label{display:grid;gap:7px;font-size:12.5px;font-weight:700;color:var(--fi-text)}
.fi-contact-form input,.fi-contact-form textarea{border:1px solid var(--fi-bd);border-radius:999px;padding:11px 16px;font:inherit;font-size:13.5px;background:#fff;color:var(--fi-text);transition:border-color .15s,box-shadow .15s}
.fi-contact-form textarea{border-radius:18px;min-height:132px;resize:vertical;padding:13px 16px}
.fi-contact-form input:focus,.fi-contact-form textarea:focus{outline:none;border-color:var(--fi-pri);box-shadow:0 0 0 3px rgba(24,24,27,.07)}
.fi-contact-actions{display:flex;justify-content:flex-end;margin-top:4px}
.fi-contact-side{display:flex;flex-direction:column;gap:18px}
.fi-contact-tiles{display:flex;flex-direction:column;gap:12px;margin-top:16px}
.fi-contact-tile{display:flex;align-items:center;gap:13px;padding:14px 16px;border-radius:16px;background:#f7f8fa;border:1px solid #eceef2}
.fi-contact-ico{width:38px;height:38px;border-radius:999px;background:#fff;border:1px solid #e5e7eb;display:grid;place-items:center;flex-shrink:0;color:var(--fi-text)}
.fi-contact-ico svg{width:17px;height:17px}
.fi-contact-tile-meta{display:flex;flex-direction:column;gap:2px;min-width:0}
.fi-contact-tile-lbl{font-size:12px;color:var(--fi-muted);font-weight:600}
.fi-contact-tile-val{font-size:13.5px;font-weight:800;color:var(--fi-text);line-height:1.65;word-break:break-word}
.fi-contact-quick{display:flex;flex-wrap:wrap;gap:10px;margin-top:14px}
.fi-contact-pill{display:inline-flex;align-items:center;gap:7px;padding:9px 15px;border-radius:999px;background:#f7f8fa;border:1px solid #e5e7eb;color:var(--fi-text);text-decoration:none;font-size:12.5px;font-weight:700;transition:background .15s,border-color .15s}
.fi-contact-pill:hover{background:#eef0f4;border-color:#d1d5db}
.fi-contact-pill svg{width:15px;height:15px}
@media(max-width:860px){.fi-contact-grid,.fi-contact-row-2{grid-template-columns:1fr}.fi-contact-card{padding:22px 20px}}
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
    'contact.html' => fi_starter_shell('تماس با ما و پشتیبانی', $siteName,
      "<header class=\"fi-contact-head\" id=\"contact-head\">\n"
      . "  <nav class=\"fi-bc\" aria-label=\"مسیر صفحه\"><a href=\"/\">خانه</a><span>/</span><span aria-current=\"page\">تماس با ما</span></nav>\n"
      . "  <h1 data-fi-key=\"contact-title\">تماس با ما و پشتیبانی</h1>\n"
      . "  <p data-fi-key=\"contact-sub\">سوال، پیشنهاد یا نیاز به پیگیری سفارش دارید؟ تیم پشتیبانی {$siteName} در کمترین زمان پاسخ‌گوی شماست.</p>\n"
      . "</header>\n"
      . "<div class=\"fi-contact-grid\">\n"
      . "  <section class=\"fi-contact-card\" aria-label=\"ارسال پیام مستقیم\">\n"
      . "    <h2>ارسال پیام مستقیم</h2>\n"
      . "    <p class=\"fi-contact-sub\">پاسخ پیام‌ها به‌طور میانگین در کمتر از ۲ ساعت کاری از طریق پیامک یا ایمیل ارسال می‌شود.</p>\n"
      . "    <form class=\"fi-contact-form\" data-fi-form=\"contact\" method=\"post\">\n"
      . "      <div class=\"fi-contact-row-2\">\n"
      . "        <label>نام و نام خانوادگی<input type=\"text\" name=\"name\" required placeholder=\"مثلاً: علی محمدی\"></label>\n"
      . "        <label>شماره موبایل یا ایمیل<input type=\"text\" name=\"contact\" dir=\"ltr\" required placeholder=\"09123456789\"></label>\n"
      . "      </div>\n"
      . "      <label>موضوع پیام<input type=\"text\" name=\"subject\" placeholder=\"پیگیری سفارش و ارسال\"></label>\n"
      . "      <label>متن پیام<textarea name=\"message\" required placeholder=\"توضیحات یا شماره سفارش خود را بنویسید...\"></textarea></label>\n"
      . "      <div class=\"fi-contact-actions\"><button type=\"submit\" class=\"fi-btn primary\"><svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" width=\"15\" height=\"15\" aria-hidden=\"true\"><path d=\"M22 2 11 13\"/><path d=\"m22 2-7 20-4-9-9-4 20-7z\"/></svg><span>ارسال پیام</span></button></div>\n"
      . "      <div data-fi-form-status></div>\n"
      . "    </form>\n"
      . "  </section>\n"
      . "  <aside class=\"fi-contact-side\">\n"
      . "    <section class=\"fi-contact-card\" aria-label=\"راه‌های ارتباطی مستقیم\">\n"
      . "      <h2>راه‌های ارتباطی مستقیم</h2>\n"
      . "      <div class=\"fi-contact-tiles\">\n"
      . "        <div class=\"fi-contact-tile\"><span class=\"fi-contact-ico\" aria-hidden=\"true\"><svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\"><path d=\"M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z\"/></svg></span><div class=\"fi-contact-tile-meta\"><span class=\"fi-contact-tile-lbl\">تلفن پشتیبانی</span><span class=\"fi-contact-tile-val\" dir=\"ltr\" data-fi-key=\"contact-phone\">۰۲۱-۸۸۴۴۱۲۰۰</span></div></div>\n"
      . "        <div class=\"fi-contact-tile\"><span class=\"fi-contact-ico\" aria-hidden=\"true\"><svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\"><rect x=\"2\" y=\"4\" width=\"20\" height=\"16\" rx=\"2\"/><path d=\"m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7\"/></svg></span><div class=\"fi-contact-tile-meta\"><span class=\"fi-contact-tile-lbl\">ایمیل رسمی</span><span class=\"fi-contact-tile-val\" dir=\"ltr\" data-fi-key=\"contact-email\">support@fastilie.ir</span></div></div>\n"
      . "        <div class=\"fi-contact-tile\"><span class=\"fi-contact-ico\" aria-hidden=\"true\"><svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\"><circle cx=\"12\" cy=\"12\" r=\"10\"/><polyline points=\"12 6 12 12 16 14\"/></svg></span><div class=\"fi-contact-tile-meta\"><span class=\"fi-contact-tile-lbl\">ساعات پاسخ‌گویی</span><span class=\"fi-contact-tile-val\" data-fi-key=\"contact-hours\">شنبه تا پنج‌شنبه، ۹:۰۰ تا ۱۸:۰۰</span></div></div>\n"
      . "        <div class=\"fi-contact-tile\"><span class=\"fi-contact-ico\" aria-hidden=\"true\"><svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\"><path d=\"M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z\"/><circle cx=\"12\" cy=\"10\" r=\"3\"/></svg></span><div class=\"fi-contact-tile-meta\"><span class=\"fi-contact-tile-lbl\">نشانی دفتر مرکزی</span><span class=\"fi-contact-tile-val\" data-fi-key=\"contact-address\">تهران، خیابان ولیعصر، بالاتر از پارک ساعی، پلاک ۲۴۱۲، واحد ۴</span></div></div>\n"
      . "      </div>\n"
      . "    </section>\n"
      . "    <section class=\"fi-contact-card\" aria-label=\"دسترسی سریع پیش از تماس\">\n"
      . "      <h2>دسترسی سریع پیش از تماس</h2>\n"
      . "      <p class=\"fi-contact-sub\" style=\"margin-bottom:0\">برای پیگیری وضعیت مرسوله یا بررسی شرایط بازگشت کالا می‌توانید از لینک‌های زیر استفاده کنید:</p>\n"
      . "      <div class=\"fi-contact-quick\">\n"
      . "        <a class=\"fi-contact-pill\" href=\"/track\"><svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\"><rect x=\"1\" y=\"3\" width=\"15\" height=\"13\"/><polygon points=\"16 8 20 8 23 11 23 16 16 16 16 8\"/><circle cx=\"5.5\" cy=\"18.5\" r=\"2.5\"/><circle cx=\"18.5\" cy=\"18.5\" r=\"2.5\"/></svg><span>پیگیری سفارش</span></a>\n"
      . "        <a class=\"fi-contact-pill\" href=\"/terms.html\"><svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\"><path d=\"M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z\"/><polyline points=\"14 2 14 8 20 8\"/><line x1=\"16\" y1=\"13\" x2=\"8\" y2=\"13\"/><line x1=\"16\" y1=\"17\" x2=\"8\" y2=\"17\"/></svg><span>قوانین و حریم خصوصی</span></a>\n"
      . "      </div>\n"
      . "    </section>\n"
      . "  </aside>\n"
      . "</div>", $withShop, $showPowered, 'contact', $root),
    'terms.html' => fi_starter_shell('قوانین استفاده و حریم خصوصی', $siteName,
      "<header class=\"fi-terms-head\">\n"
      . "  <div>\n"
      . "    <nav class=\"fi-bc\" aria-label=\"مسیر صفحه\"><a href=\"/\">خانه</a><span>/</span><span aria-current=\"page\">قوانین و حریم خصوصی</span></nav>\n"
      . "    <h1 data-fi-key=\"terms-title\">قوانین استفاده و حریم خصوصی</h1>\n"
      . "    <p data-fi-key=\"terms-sub\">ضوابط خرید، شرایط ارسال و بازگشت کالا و نحوه حفاظت از اطلاعات کاربران در فروشگاه {$siteName}.</p>\n"
      . "  </div>\n"
      . "  <div class=\"fi-terms-updated\"><svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><circle cx=\"12\" cy=\"12\" r=\"10\"/><polyline points=\"12 6 12 12 16 14\"/></svg><span data-fi-key=\"terms-updated\">آخرین به‌روزرسانی: دی ۱۴۰۵</span></div>\n"
      . "</header>\n"
      . "<div class=\"fi-terms-grid\">\n"
      . "  <aside class=\"fi-terms-toc\" aria-label=\"فهرست بخش‌ها\">\n"
      . "    <h2>فهرست بخش‌ها</h2>\n"
      . "    <ul class=\"fi-terms-nav\">\n"
      . "      <li><a class=\"is-active\" href=\"#sec-1\">۱. شرایط عمومی استفاده</a></li>\n"
      . "      <li><a href=\"#sec-2\">۲. ثبت سفارش و پرداخت امن</a></li>\n"
      . "      <li><a href=\"#sec-3\">۳. ارسال و ضمانت بازگشت ۷ روزه</a></li>\n"
      . "      <li><a href=\"#sec-4\">۴. حریم خصوصی و امنیت داده‌ها</a></li>\n"
      . "      <li><a href=\"#sec-5\">۵. مالکیت فکری آثار دیجیتال</a></li>\n"
      . "    </ul>\n"
      . "    <div class=\"fi-terms-toc-foot\">\n"
      . "      <p>در صورت هرگونه ابهام درباره بندهای قانونی می‌توانید با تیم پشتیبانی گفتگو کنید.</p>\n"
      . "      <a class=\"fi-terms-support-btn\" href=\"/contact.html\"><svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M3 18v-6a9 9 0 0 1 18 0v6\"/><path d=\"M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z\"/></svg><span>تماس با پشتیبانی</span></a>\n"
      . "    </div>\n"
      . "  </aside>\n"
      . "  <article class=\"fi-terms-main\" id=\"terms-body\">\n"
      . "    <section class=\"fi-terms-sec\" id=\"sec-1\">\n"
      . "      <h2 data-fi-key=\"terms-s1-title\">۱. شرایط عمومی استفاده از {$siteName}</h2>\n"
      . "      <p data-fi-key=\"terms-s1-body\">تمامی خدمات، فروش محصولات فیزیکی و عرضه محتوای دیجیتال در فروشگاه {$siteName} مطابق با قوانین تجارت الکترونیک جمهوری اسلامی ایران انجام می‌شود. ثبت سفارش در سایت به منزله مطالعه و پذیرش کامل این ضوابط از سوی خریدار است.</p>\n"
      . "    </section>\n"
      . "    <section class=\"fi-terms-sec\" id=\"sec-2\">\n"
      . "      <h2 data-fi-key=\"terms-s2-title\">۲. ثبت سفارش، پرداخت و صدور فاکتور</h2>\n"
      . "      <p data-fi-key=\"terms-s2-body\">پرداخت هزینه سفارش‌ها منحصراً از طریق درگاه‌های بانکی عضو شبکه شاپرک انجام می‌گیرد. بلافاصله پس از تایید تراکنش، شماره پیگیری سفارش از طریق پیامک ارسال شده و فاکتور رسمی در بخش حساب کاربری در دسترس خواهد بود.</p>\n"
      . "    </section>\n"
      . "    <section class=\"fi-terms-sec\" id=\"sec-3\">\n"
      . "      <h2 data-fi-key=\"terms-s3-title\">۳. ارسال مرسوله و ضمانت بازگشت ۷ روزه</h2>\n"
      . "      <p data-fi-key=\"terms-s3-body\">سفارش‌های فیزیکی تهران طی ۱ تا ۲ روز کاری و سفارش‌های سایر شهرها طی ۲ تا ۴ روز کاری ارسال می‌شوند. کالاهای فیزیکی در صورت داشتن ایراد فنی یا مغایرت با مشخصات درج‌شده تا ۷ روز پس از تحویل مشمول ضمانت بازگشت وجه هستند. محصولات دیجیتال بلافاصله پس از پرداخت از طریق حساب کاربری قابل دانلود خواهند بود.</p>\n"
      . "    </section>\n"
      . "    <section class=\"fi-terms-sec\" id=\"sec-4\">\n"
      . "      <h2 data-fi-key=\"terms-s4-title\">۴. حریم خصوصی و حفاظت از اطلاعات کاربران</h2>\n"
      . "      <p data-fi-key=\"terms-s4-body\">اطلاعات هویتی، شماره تماس و نشانی پستی مشتریان صرفاً برای پردازش سفارش، ارسال مرسوله و اطلاع‌رسانی وضعیت خرید استفاده می‌شود. {$siteName} متعهد است اطلاعات کاربران را در اختیار هیچ شخص یا نهاد ثالثی قرار ندهد و تمام ارتباطات را با رمزنگاری امن محافظت کند.</p>\n"
      . "    </section>\n"
      . "    <section class=\"fi-terms-sec\" id=\"sec-5\">\n"
      . "      <h2 data-fi-key=\"terms-s5-title\">۵. مالکیت فکری و حقوق آثار دیجیتال</h2>\n"
      . "      <p data-fi-key=\"terms-s5-body\">تمامی دوره‌های آموزشی، کتاب‌های الکترونیکی و قالب‌های طراحی ارائه‌شده در {$siteName} دارای مجوز استفاده شخصی یا تجاری مطابق صفحه هر محصول هستند. بازنشر، فروش مجدد یا اشتراک‌گذاری عمومی فایل‌های خریداری‌شده بدون مجوز کتبی ممنوع است.</p>\n"
      . "    </section>\n"
      . "  </article>\n"
      . "</div>\n"
      . "<script>(function(){var links=document.querySelectorAll('.fi-terms-nav a');links.forEach(function(a){a.addEventListener('click',function(){links.forEach(function(x){x.classList.remove('is-active');});a.classList.add('is-active');});});})();</script>", $withShop, $showPowered, 'terms', $root),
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
