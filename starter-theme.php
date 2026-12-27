<?php
declare(strict_types=1);
/**
 * Default Minimalist Persian HTML/CSS Starter Theme for Fastilie.
 * Installs clean overridable index.html, about.html, contact.html, and assets/starter.css
 * synced with unified brand color, mobile menu, opt-out Fastilie credit, and Soft Router.
 * قالب پیش‌فرض مدرن، ریسپانسیو و مینیمال فستی‌لای با منوی موبایل، رنگ برند واحد و روتر نرم.
 */

function fi_starter_css(string $primary = '#5b3fd9'): string {
  if (!preg_match('/^#[0-9a-fA-F]{6}$/', $primary)) $primary = '#5b3fd9';
  $r = hexdec(substr($primary, 1, 2));
  $g = hexdec(substr($primary, 3, 2));
  $b = hexdec(substr($primary, 5, 2));
  $priH = sprintf('#%02x%02x%02x', max(0, (int)round($r * 0.84)), max(0, (int)round($g * 0.84)), max(0, (int)round($b * 0.84)));
  $soft = "rgba({$r},{$g},{$b},0.09)";
  return <<<CSS
@font-face{font-family:'FiStarter';src:url('/assets/fonts/fastilie-fa-regular.woff2') format('woff2');font-weight:400;font-style:normal;font-display:swap}
@font-face{font-family:'FiStarter';src:url('/assets/fonts/fastilie-fa-bold.woff2') format('woff2');font-weight:700;font-style:normal;font-display:swap}
:root{--fi-pri:{$primary};--fi-pri-h:{$priH};--fi-pri-soft:{$soft};--fi-bg:#fafafa;--fi-card:#ffffff;--fi-bd:#e5e7eb;--fi-text:#111827;--fi-muted:#6b7280}
*{box-sizing:border-box}
body{margin:0;font-family:'FiStarter',Tahoma,sans-serif;background:var(--fi-bg);color:var(--fi-text);line-height:1.85;direction:rtl;-webkit-font-smoothing:antialiased}
.wrap{max-width:1100px;margin:0 auto;padding:0 20px}
header.fi-hd{background:rgba(255,255,255,.92);backdrop-filter:blur(10px);border-bottom:1px solid var(--fi-bd);position:sticky;top:0;z-index:30}
.fi-hd-in{display:flex;align-items:center;justify-content:space-between;gap:16px;min-height:66px;padding:10px 0}
.fi-brand{display:inline-flex;align-items:center;gap:10px;text-decoration:none;color:var(--fi-text);font-weight:800;font-size:16.5px;letter-spacing:-.2px}
.fi-brand img{height:30px;width:auto;display:block}
nav.fi-nav{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
nav.fi-nav a{color:var(--fi-muted);text-decoration:none;font-size:13.5px;font-weight:700;padding:7px 12px;border-radius:9px;transition:all .15s}
nav.fi-nav a:hover{color:var(--fi-pri);background:var(--fi-pri-soft)}
.fi-mob-menu{display:none}
.fi-mob-menu summary{list-style:none;cursor:pointer;padding:7px 11px;border:1px solid var(--fi-bd);border-radius:9px;font-size:13px;font-weight:700;background:#fff}
.fi-mob-menu summary::-webkit-details-marker{display:none}
.fi-mob-panel{position:absolute;top:100%;left:0;right:0;background:#fff;border-bottom:1px solid var(--fi-bd);padding:12px 20px;display:grid;gap:6px;box-shadow:0 12px 28px rgba(15,23,42,.08)}
.fi-mob-panel a{padding:9px 12px;border-radius:9px;text-decoration:none;color:var(--fi-text);font-size:14px;font-weight:700}
.fi-mob-panel a:hover{background:var(--fi-pri-soft);color:var(--fi-pri)}
.fi-hero{padding:64px 0 48px;text-align:center}
.fi-eyebrow{display:inline-flex;align-items:center;gap:6px;padding:5px 13px;border-radius:999px;background:var(--fi-pri-soft);color:var(--fi-pri);font-size:12px;font-weight:700;margin-bottom:16px}
.fi-hero h1{font-size:clamp(28px,4.6vw,46px);margin:0 auto 14px;max-width:740px;line-height:1.32;letter-spacing:-.4px;font-weight:800}
.fi-hero p{max-width:580px;margin:0 auto 28px;color:var(--fi-muted);font-size:15.5px;line-height:1.9}
.fi-btns{display:flex;gap:12px;justify-content:center;flex-wrap:wrap}
.fi-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:11px 22px;border-radius:11px;text-decoration:none;font-weight:700;font-size:14px;border:1px solid var(--fi-bd);background:#fff;color:var(--fi-text);cursor:pointer;transition:all .15s}
.fi-btn:hover{border-color:#d1d5db;background:#f8fafc}
.fi-btn.primary{background:var(--fi-pri);color:#fff;border-color:var(--fi-pri)}
.fi-btn.primary:hover{background:var(--fi-pri-h);border-color:var(--fi-pri-h)}
.fi-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:18px;padding:12px 0 64px}
.fi-card{background:var(--fi-card);border:1px solid var(--fi-bd);border-radius:16px;padding:24px;box-shadow:0 1px 2px rgba(15,23,42,.04);transition:transform .16s,border-color .16s}
.fi-card:hover{transform:translateY(-2px);border-color:#d1d5db}
.fi-ic{width:38px;height:38px;border-radius:10px;background:var(--fi-pri-soft);color:var(--fi-pri);display:grid;place-items:center;margin-bottom:14px}
.fi-card h3{margin:0 0 8px;font-size:16.5px;font-weight:800}
.fi-card p{margin:0;color:var(--fi-muted);font-size:13.5px;line-height:1.8}
.fi-form{max-width:540px;margin:0 auto 64px;background:#fff;border:1px solid var(--fi-bd);border-radius:16px;padding:28px;display:grid;gap:14px;box-shadow:0 1px 2px rgba(15,23,42,.04)}
.fi-form label{display:grid;gap:6px;font-size:12.5px;font-weight:700}
.fi-form input,.fi-form textarea{border:1px solid var(--fi-bd);border-radius:10px;padding:10px 13px;font:inherit;font-size:14px;transition:border-color .15s,box-shadow .15s}
.fi-form input:focus,.fi-form textarea:focus{outline:none;border-color:var(--fi-pri);box-shadow:0 0 0 3px var(--fi-pri-soft)}
.fi-form textarea{min-height:110px;resize:vertical}
footer.fi-ft{border-top:1px solid var(--fi-bd);background:#fff;padding:24px 0;color:var(--fi-muted);font-size:13px}
.fi-ft-in{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap}
.fi-ft-links{display:flex;gap:16px;flex-wrap:wrap}
.fi-ft-links a{color:var(--fi-muted);text-decoration:none;font-weight:600}
.fi-ft-links a:hover{color:var(--fi-pri)}
.fi-powered{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;background:#f8fafc;border:1px solid var(--fi-bd);font-size:11.5px;color:var(--fi-muted)}
.fi-powered b{color:var(--fi-text)}
@media(max-width:720px){nav.fi-nav{display:none}.fi-mob-menu{display:block}.fi-hero{padding:44px 0 34px}}
CSS;
}

function fi_starter_shell(string $title, string $siteName, string $bodyHtml, bool $withShop, bool $showPowered = true): string {
  $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $shopLink = $withShop ? '<a href="/shop">فروشگاه</a>' : '';
  $navLinks = "<a href=\"/\">صفحه اصلی</a>{$shopLink}<a href=\"/about.html\">درباره ما</a><a href=\"/contact.html\">تماس با ما</a>";
  $poweredBadge = $showPowered ? '<span class="fi-powered"><img src="/assets/logo.svg" alt="" width="14" height="14"><span>قدرت‌گرفته از <b>Fastilie</b></span></span>' : '';
  return "<!doctype html>\n<html lang=\"fa\" dir=\"rtl\">\n<head>\n"
    . "<meta charset=\"utf-8\">\n<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">\n"
    . "<title>{$e($title)} | {$e($siteName)}</title>\n"
    . "<link rel=\"icon\" href=\"/assets/favicon.svg\">\n"
    . "<link rel=\"stylesheet\" href=\"/assets/starter.css\">\n"
    . "</head>\n<body>\n"
    . "<header class=\"fi-hd\"><div class=\"wrap fi-hd-in\">\n"
    . "  <a class=\"fi-brand\" href=\"/\"><img src=\"/assets/logo.svg\" alt=\"{$e($siteName)}\"><span>{$e($siteName)}</span></a>\n"
    . "  <nav class=\"fi-nav\" aria-label=\"منوی اصلی\">{$navLinks}</nav>\n"
    . "  <details class=\"fi-mob-menu\"><summary>منو ☰</summary><div class=\"fi-mob-panel\">{$navLinks}</div></details>\n"
    . "</div></header>\n<main class=\"wrap\">\n{$bodyHtml}\n</main>\n"
    . "<footer class=\"fi-ft\"><div class=\"wrap fi-ft-in\"><div class=\"fi-ft-links\">{$navLinks}</div><div style=\"display:flex;align-items:center;gap:12px;flex-wrap:wrap\"><span>© {$e($siteName)}</span>{$poweredBadge}</div></div></footer>\n"
    . "<script src=\"/assets/client.js\" defer></script>\n<script src=\"/assets/router.js\" defer></script>\n</body>\n</html>\n";
}

function fi_install_starter_theme(string $root = FASTILIE_ROOT, string $siteName = 'سایت من', bool $withShop = false, bool $overwrite = false): array {
  $root = rtrim($root, '/');
  $siteName = trim($siteName) ?: 'سایت من';
  $written = [];

  $primary = '#5b3fd9';
  $showPowered = true;
  if (is_file($root . '/shop/store-layout.php')) {
    require_once $root . '/shop/store-layout.php';
    if (function_exists('fi_store_theme_read')) {
      $th = fi_store_theme_read($root);
      $primary = (string)($th['primary'] ?? '#5b3fd9');
      $showPowered = !empty($th['show_powered_by']);
    }
  }

  $cssPath = $root . '/assets/starter.css';
  if ($overwrite || !is_file($cssPath)) {
    @file_put_contents($cssPath, fi_starter_css($primary), LOCK_EX);
    $written[] = 'assets/starter.css';
  }

  $shopCta = $withShop
    ? '<a class="fi-btn primary" href="/shop">مشاهده محصولات فروشگاه</a><a class="fi-btn" href="/contact.html">تماس با ما</a>'
    : '<a class="fi-btn primary" href="/contact.html">شروع همکاری و تماس</a><a class="fi-btn" href="/about.html">درباره ما</a>';

  $pages = [
    'index.html' => fi_starter_shell('صفحه اصلی', $siteName,
      "<section class=\"fi-hero\" id=\"hero\">\n"
      . "  <span class=\"fi-eyebrow\">سریع، سبک و آماده رشد</span>\n"
      . "  <h1>به {$siteName} خوش آمدید</h1>\n"
      . "  <p>این قالب پیش‌فرض و مینیمال Fastilie است. هر متنی را با ویرایشگر بصری تغییر دهید یا هر زمان خواستید قالب اختصاصی خودتان را جایگزین کنید.</p>\n"
      . "  <div class=\"fi-btns\">{$shopCta}</div>\n"
      . "</section>\n"
      . "<section class=\"fi-grid\" id=\"features\">\n"
      . "  <article class=\"fi-card\"><div class=\"fi-ic\" aria-hidden=\"true\"><svg width=\"18\" height=\"18\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\"><polygon points=\"13 2 3 14 12 14 11 22 21 10 12 10 13 2\"/></svg></div><h3>سرعت بالا و سئو استاندارد</h3><p>صفحات کاملاً سبک با HTML و CSS خالص بدون وابستگی‌های سنگین و آماده ایندکس گوگل.</p></article>\n"
      . "  <article class=\"fi-card\"><div class=\"fi-ic\" aria-hidden=\"true\"><svg width=\"18\" height=\"18\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\"><path d=\"M12 20h9\"/><path d=\"M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z\"/></svg></div><h3>ویرایش آسان بدون کدنویسی</h3><p>از طریق ویرایشگر بصری پنل روی هر عنوان، متن یا تصویر کلیک کرده و آن را به‌سرعت ویرایش کنید.</p></article>\n"
      . "  <article class=\"fi-card\"><div class=\"fi-ic\" aria-hidden=\"true\"><svg width=\"18\" height=\"18\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\"><path d=\"M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z\"/><line x1=\"3\" y1=\"6\" x2=\"21\" y2=\"6\"/><path d=\"M16 10a4 4 0 0 1-8 0\"/></svg></div><h3>آماده رشد و فروش آنلاین</h3><p>هر زمان نیاز داشتید با یک کلیک ماژول فروشگاه، وبلاگ و فرم‌های هوشمند را فعال کنید.</p></article>\n"
      . "</section>", $withShop, $showPowered),
    'about.html' => fi_starter_shell('درباره ما', $siteName,
      "<section class=\"fi-hero\" id=\"about\">\n"
      . "  <span class=\"fi-eyebrow\">معرفی برند</span>\n"
      . "  <h1>درباره {$siteName}</h1>\n"
      . "  <p>اینجا داستان برند، خدمات اصلی و ارزش‌هایی که به مشتریان ارائه می‌دهید را معرفی کنید. تمام این متن‌ها از پنل مدیریت قابل ویرایش هستند.</p>\n"
      . "</section>", $withShop, $showPowered),
    'contact.html' => fi_starter_shell('تماس با ما', $siteName,
      "<section class=\"fi-hero\" id=\"contact-head\">\n"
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
      . "</form>", $withShop, $showPowered),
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
