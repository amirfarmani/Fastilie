<?php
declare(strict_types=1);
/**
 * Fastilie Theme Integration Bridge & Master AI Contract
 * پل یکپارچگی قالب: استخراج امن برند، لوگو، منو، فوتر و رنگ از index.html بدون تداخل CSS
 * + ماتریس وضعیت همه صفحات پویای فرانت (فروشگاه، محصول، سبد، تسویه، وبلاگ) و پرامپت جامع هوش مصنوعی
 */

/** Path to persisted Theme Bridge JSON state. | مسیر فایل ذخیره وضعیت یکپارچگی قالب */
function fi_theme_bridge_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/theme-bridge.json';
}

/** Read saved Theme Bridge configuration safely. | خواندن تنظیمات ذخیره‌شده همگام‌سازی برند و منو */
function fi_theme_bridge_read(string $root = FASTILIE_ROOT): array {
  $file = fi_theme_bridge_path($root);
  if (!is_file($file)) {
    return ['enabled' => false, 'site_name' => '', 'logo_src' => '', 'primary' => '', 'nav_links' => [], 'footer_links' => [], 'footer_text' => '', 'synced_at' => ''];
  }
  $raw = json_decode((string)@file_get_contents($file), true);
  if (!is_array($raw)) {
    return ['enabled' => false, 'site_name' => '', 'logo_src' => '', 'primary' => '', 'nav_links' => [], 'footer_links' => [], 'footer_text' => '', 'synced_at' => ''];
  }
  return [
    'enabled' => !empty($raw['enabled']),
    'site_name' => (string)($raw['site_name'] ?? ''),
    'logo_src' => (string)($raw['logo_src'] ?? ''),
    'primary' => (string)($raw['primary'] ?? ''),
    'nav_links' => is_array($raw['nav_links'] ?? null) ? array_values($raw['nav_links']) : [],
    'footer_links' => is_array($raw['footer_links'] ?? null) ? array_values($raw['footer_links']) : [],
    'footer_text' => (string)($raw['footer_text'] ?? ''),
    'synced_at' => (string)($raw['synced_at'] ?? ''),
  ];
}

/** Sanitize extracted relative or http(s) URL (blocks javascript:/data:). | پاک‌سازی امن نشانی لینک و لوگو */
function fi_theme_bridge_safe_url(string $url): string {
  $u = trim($url);
  if ($u === '' || $u === '#' || str_starts_with($u, '//') || preg_match('/[\x00-\x1F\x7F]/', $u)) return '';
  if (preg_match('/^\s*(javascript|vbscript|data):/i', $u)) return '';
  if (str_starts_with($u, 'http://') || str_starts_with($u, 'https://') || str_starts_with($u, '/') || str_starts_with($u, '#')) {
    return $u;
  }
  return '/' . ltrim($u, './');
}

/**
 * Extract brand name, logo, main nav links, footer links, footer copyright & primary color from HTML & linked local CSS.
 * استخراج امن نام برند، لوگو، لینک‌های منو، فوتر و رنگ اصلی از فایل HTML و فایل‌های CSS محلی قالب
 */
function fi_theme_bridge_extract_from_html(string $html, string $root = ''): array {
  $out = ['site_name' => '', 'logo_src' => '', 'primary' => '', 'nav_links' => [], 'footer_links' => [], 'footer_text' => ''];
  if (trim($html) === '') return $out;

  // Detect brand hex color from inline CSS, linked local stylesheets, or <meta name="theme-color"> (reject white/near-white)
  $candidates = [];
  if (preg_match('/--(?:primary|brand|accent|main-color)\s*:\s*(#[0-9a-fA-F]{6})\b/i', $html, $m1)) $candidates[] = strtolower($m1[1]);
  if ($root !== '' && preg_match_all('/<link[^>]+rel=["\']stylesheet["\'][^>]+href=["\']([^"\']+)["\']/i', $html, $lm)) {
    $rootReal = realpath($root);
    foreach (array_slice($lm[1], 0, 6) as $href) {
      $clean = explode('?', explode('#', trim($href))[0])[0];
      if ($clean === '' || preg_match('#^(https?:)?//#i', $clean) || str_contains($clean, '..')) continue;
      $abs = rtrim($root, '/') . '/' . ltrim($clean, '/');
      $real = realpath($abs);
      if ($rootReal && $real && str_starts_with($real, $rootReal . DIRECTORY_SEPARATOR) && str_ends_with(strtolower($real), '.css') && is_file($real)) {
        $cssChunk = (string)@file_get_contents($real, false, null, 0, 262144);
        if (preg_match('/--(?:primary|brand|accent|main-color)\s*:\s*(#[0-9a-fA-F]{6})\b/i', $cssChunk, $cm)) {
          $candidates[] = strtolower($cm[1]);
        }
      }
    }
  }
  if (preg_match('/<meta[^>]+name=["\']theme-color["\'][^>]+content=["\'](#[0-9a-fA-F]{6})["\']/i', $html, $m2)) $candidates[] = strtolower($m2[1]);
  foreach ($candidates as $hex) {
    $lum = (0.299 * hexdec(substr($hex, 1, 2)) + 0.587 * hexdec(substr($hex, 3, 2)) + 0.114 * hexdec(substr($hex, 5, 2))) / 255;
    if ($lum <= 0.85) { $out['primary'] = $hex; break; }
  }

  $dom = new DOMDocument();
  $prev = libxml_use_internal_errors(true);
  $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
  libxml_clear_errors();
  libxml_use_internal_errors($prev);
  $xp = new DOMXPath($dom);

  // 1. Site name from <title> fallback
  $titleNode = $xp->query('//title')->item(0);
  if ($titleNode) {
    $t = trim(preg_replace('/\s+/', ' ', (string)$titleNode->textContent));
    $parts = preg_split('/\s*[|\-–—]\s*/u', $t);
    $out['site_name'] = mb_substr(trim((string)($parts[0] ?? $t)), 0, 60);
  }

  // 2. Locate <header> or top <nav>
  $header = $xp->query('//header[1]')->item(0) ?: $xp->query('//nav[1]')->item(0);
  if ($header instanceof DOMElement) {
    $logoImg = $xp->query('.//img[@src][1]', $header)->item(0);
    if ($logoImg instanceof DOMElement) {
      $src = fi_theme_bridge_safe_url((string)$logoImg->getAttribute('src'));
      if ($src !== '') $out['logo_src'] = $src;
      $alt = trim((string)$logoImg->getAttribute('alt'));
      if ($alt !== '' && mb_strlen($alt) <= 50) $out['site_name'] = $alt;
    }
    $seen = [];
    foreach ($xp->query('.//a[@href]', $header) as $a) {
      if (!$a instanceof DOMElement) continue;
      $href = fi_theme_bridge_safe_url((string)$a->getAttribute('href'));
      $lbl = trim(preg_replace('/\s+/', ' ', (string)$a->textContent));
      if ($href === '' || $lbl === '' || mb_strlen($lbl) > 36) continue;
      if (isset($seen[$href]) || in_array($href, ['/cart', '/checkout', '/account'], true)) continue;
      $seen[$href] = true;
      $out['nav_links'][] = ['label' => $lbl, 'href' => $href];
      if (count($out['nav_links']) >= 6) break;
    }
  }

  // 3. Locate <footer> for safe links & copyright line
  $footer = $xp->query('//footer[1]')->item(0);
  if ($footer instanceof DOMElement) {
    $seenF = [];
    foreach ($xp->query('.//a[@href]', $footer) as $a) {
      if (!$a instanceof DOMElement) continue;
      $href = fi_theme_bridge_safe_url((string)$a->getAttribute('href'));
      $lbl = trim(preg_replace('/\s+/', ' ', (string)$a->textContent));
      if ($href === '' || $lbl === '' || mb_strlen($lbl) > 40 || isset($seenF[$href])) continue;
      $seenF[$href] = true;
      $out['footer_links'][] = ['label' => $lbl, 'href' => $href];
      if (count($out['footer_links']) >= 6) break;
    }
    foreach ($xp->query('.//p|.//small', $footer) as $p) {
      $txt = trim(preg_replace('/\s+/', ' ', (string)$p->textContent));
      if ($txt !== '' && mb_strlen($txt) >= 8 && mb_strlen($txt) <= 160) {
        $out['footer_text'] = $txt;
        break;
      }
    }
  }
  return $out;
}

/** Sync brand shell from live index.html into storage/theme-bridge.json. | همگام‌سازی خودکار برند و منو از index.html */
function fi_theme_bridge_sync(string $root = FASTILIE_ROOT): array {
  $idx = rtrim($root, '/') . '/index.html';
  if (!is_file($idx)) {
    return ['ok' => false, 'error' => 'missing_index', 'message' => 'فایل index.html در ریشه سایت پیدا نشد؛ ابتدا قالب سایت خود را منتشر کنید.'];
  }
  $ext = fi_theme_bridge_extract_from_html((string)@file_get_contents($idx), $root);
  $data = array_merge($ext, ['enabled' => true, 'synced_at' => gmdate('c')]);
  $tbPath = fi_theme_bridge_path($root);
  if (function_exists('fi_atomic_write_json')) {
    fi_atomic_write_json($tbPath, $data, 0600);
  } else {
    $dir = dirname($tbPath);
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    file_put_contents($tbPath, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
  }

  $shopEnabled = !function_exists('fi_module_enabled') || fi_module_enabled('shop', $root);
  // Sync storefront brand color if detected and store-layout is available
  $sl = rtrim($root, '/') . '/shop/store-layout.php';
  if ($shopEnabled && $data['primary'] !== '' && is_file($sl)) {
    require_once $sl;
    if (function_exists('fi_store_theme_save')) fi_store_theme_save($data['primary'], $root);
  }
  // Recompile SSR product pages so synced header/footer appears immediately
  $ssr = rtrim($root, '/') . '/modules/shop/ssr.php';
  if ($shopEnabled && is_file($ssr)) {
    require_once rtrim($root, '/') . '/modules/shop/shop-core.php';
    require_once rtrim($root, '/') . '/modules/shop/products-core.php';
    require_once $ssr;
    if (function_exists('fi_shop_compile_all_products')) fi_shop_compile_all_products($root);
  }
  return ['ok' => true, 'bridge' => $data, 'message' => 'لوگو، منو و فوتر سایت اصلی با موفقیت روی صفحات پیش‌فرض همگام‌سازی شد.'];
}

/** Reset Theme Bridge back to pure Fastilie default shell. | بازگشت به ظاهر پیش‌فرض فستیلی */
function fi_theme_bridge_reset(string $root = FASTILIE_ROOT): array {
  $file = fi_theme_bridge_path($root);
  if (is_file($file)) @unlink($file);
  $ssr = rtrim($root, '/') . '/modules/shop/ssr.php';
  if ((!function_exists('fi_module_enabled') || fi_module_enabled('shop', $root)) && is_file($ssr)) {
    require_once rtrim($root, '/') . '/modules/shop/shop-core.php';
    require_once rtrim($root, '/') . '/modules/shop/products-core.php';
    require_once $ssr;
    if (function_exists('fi_shop_compile_all_products')) fi_shop_compile_all_products($root);
  }
  return ['ok' => true, 'message' => 'صفحات فروشگاه و وبلاگ به حالت پیش‌فرض فستیلی بازگردانده شدند.'];
}

/**
 * Unified integration status matrix across ALL front-end dynamic routes (Shop + Blog).
 * ماتریس یکپارچه وضعیت همه صفحات پویای فرانت (پیش‌فرض / همگام با برند و منو / قالب اختصاصی)
 */
function fi_theme_bridge_status_matrix(string $root = FASTILIE_ROOT): array {
  $bridge = fi_theme_bridge_read($root);
  $synced = !empty($bridge['enabled']);
  $blogCustomFiles = [
    'list' => rtrim($root, '/') . '/storage/modules/blog/custom-index.html',
    'post' => rtrim($root, '/') . '/storage/modules/blog/custom-post.html',
  ];

  $rows = [
    ['group' => 'فروشگاه', 'title' => 'آرشیو فروشگاه', 'url' => '/shop', 'files' => ['shop.html', 'shop/index.html'], 'focused' => false],
    ['group' => 'فروشگاه', 'title' => 'صفحه تکی محصول', 'url' => '/product/{slug}/', 'files' => ['product.html', 'storage/modules/shop/product-template.html'], 'focused' => false],
    ['group' => 'فروشگاه', 'title' => 'سبد خرید', 'url' => '/cart', 'files' => ['cart.html', 'cart/index.html'], 'focused' => false],
    ['group' => 'فروشگاه', 'title' => 'تسویه‌حساب (تمرکز بر پرداخت)', 'url' => '/checkout', 'files' => ['checkout.html', 'checkout/index.html'], 'focused' => true],
    ['group' => 'فروشگاه', 'title' => 'حساب کاربری و سفارش‌ها', 'url' => '/account', 'files' => ['account.html', 'account/index.html'], 'focused' => false],
    ['group' => 'فروشگاه', 'title' => 'پیگیری سفارش مهمان', 'url' => '/track', 'files' => ['track.html', 'track/index.html'], 'focused' => false],
    ['group' => 'وبلاگ', 'title' => 'آرشیو وبلاگ', 'url' => '/blog/', 'files' => ['blog.html'], 'tpl_key' => 'list', 'focused' => false],
    ['group' => 'وبلاگ', 'title' => 'صفحه تکی مقاله', 'url' => '/blog/{slug}/', 'files' => ['post.html'], 'tpl_key' => 'post', 'focused' => false],
  ];

  $out = [];
  $shopOn = !function_exists('fi_module_enabled') || fi_module_enabled('shop', $root);
  $usersOn = !function_exists('fi_module_enabled') || fi_module_enabled('users', $root);
  $blogOn = !function_exists('fi_module_enabled') || fi_module_enabled('blog', $root);
  foreach ($rows as $r) {
    if ($r['group'] === 'فروشگاه' && !$shopOn) continue;
    if ($r['url'] === '/account' && !$usersOn) continue;
    if ($r['group'] === 'وبلاگ' && !$blogOn) continue;
    $matched = '';
    foreach ($r['files'] as $f) {
      if (is_file(rtrim($root, '/') . '/' . $f)) { $matched = $f; break; }
    }
    if ($matched === '' && !empty($r['tpl_key']) && isset($blogCustomFiles[$r['tpl_key']]) && is_file($blogCustomFiles[$r['tpl_key']])) {
      $matched = 'قالب اختصاصی پنل وبلاگ';
    }
    $mode = $matched !== '' ? 'custom' : ($synced ? 'synced' : 'default');
    $out[] = [
      'group' => $r['group'],
      'title' => $r['title'],
      'url' => $r['url'],
      'override_hint' => $r['files'][0],
      'matched' => $matched,
      'mode' => $mode,
      'focused' => $r['focused'],
    ];
  }
  return $out;
}

/** Standard portable data-fi-key identifiers so core content survives theme switches. */
function fi_theme_bridge_standard_keys(): array {
  return [
    'brand-name', 'brand-tagline',
    'hero-title', 'hero-subtitle', 'hero-cta', 'hero-image',
    'about-title', 'about-body',
    'contact-phone', 'contact-email', 'contact-address',
    'footer-copyright',
  ];
}

/** Master AI Theme Integration Prompts (Shop, Blog, Corporate). | پرامپت‌های جامع اتصال قالب به فستیلی */
function fi_theme_bridge_master_prompts(): array {
  $deliveryRule = "ساختار تحویل (بسیار مهم):\n"
    . "- فایل‌ها را جدا و تمیز بساز (index.html، about.html، contact.html، assets/style.css و assets/app.js) بدون Node/React/Tailwind-CLI.\n"
    . "- تمام مسیرهای داخلی و فایل‌ها را از ریشه (مثل /assets/style.css و /about) بنویس.\n"
    . "- محتوای اصلی هر صفحه را حتماً داخل یک تگ استاندارد <main>...</main> قرار بده تا روتر نرم Fastilie جابه‌جایی بین صفحات را آنی و بدون چشمک هدر انجام دهد.\n"
    . "- اگر ابزار ساخت ZIP داری، کل پروژه را در یک فایل .zip با index.html در ریشه تحویل بده؛ در غیر این صورت هر صفحه را کامل و بدون هیچ خلاصه‌سازی (بدون نوشتن 'بقیه کد مشابه قبل') یکی‌یکی تحویل بده تا در بخش آپلود صفحه‌به‌صفحه بارگذاری شود.";

  return [
    'shop' => "من یک قالب HTML5 راست‌چین (lang=\"fa\" dir=\"rtl\") برای پروفایل فروشگاهی Fastilie (مطابق docs/THEME-CONTRACT.md) می‌سازم یا قالب فعلی‌ام را به آن وصل می‌کنم.\n"
      . $deliveryRule . "\n\n"
      . "قرارداد اتصال فروشگاهی به Fastilie:\n"
      . "1) هدر را داخل <header> با منوی اصلی و فوتر را داخل <footer> قرار بده و رنگ برند را در <meta name=\"theme-color\" content=\"#HEX\"> و متغیر CSS `--primary` تعریف کن. برای شمارنده سبد در هدر از data-fi-shop=\"cart-count\" استفاده کن.\n"
      . "2) برای هدر/فوتر مشترک می‌توانی از <header data-fi-partial=\"header\"></header> و <footer data-fi-partial=\"footer\"></footer> استفاده کنی.\n"
      . "3) برای صفحه تکی محصول (product.html) کانتینر data-fi-shop=\"product\" data-fi-product-slug=\"{{SLUG}}\" بساز و از توکن‌های {{TITLE}}، {{PRICE}}، {{COMPARE_PRICE}}، {{IMAGE}}، {{GALLERY}}، {{EXCERPT}}، {{DESCRIPTION}}، {{AVAILABILITY}}، {{CATEGORY}}، {{BREADCRUMB}} و {{RELATED_PRODUCTS}} به همراه select[data-fi-shop=\"variants\"]، input[data-fi-shop=\"qty\"] و دکمه data-fi-add-to-cart استفاده کن.\n"
      . "4) برای بنرهای تبلیغاتی از <div data-fi-banner=\"shop_top\"></div> و <div data-fi-banner=\"shop_product\"></div> و برای دیدگاه محصول از <div data-fi-reviews=\"product:{{SLUG}}\"></div> استفاده کن.\n"
      . "4-ب) برای حفظ محتوا هنگام تعویض قالب از کلیدهای استاندارد data-fi-key (hero-title، hero-subtitle، hero-cta، contact-phone، footer-copyright) و برای بخش آخرین مقالات صفحه اصلی از data-fi-blog=\"latest\" data-fi-limit=\"3\" با کارت نمونه data-fi-template=\"post-card\" استفاده کن.\n"
      . "5) هیچ فایل PHP یا کد محاسبه قیمت/سبد خرید ننویس؛ اسکریپت‌های client.js، router.js، shop.js و storefront.js خودکار تزریق می‌شوند و مسیرهای /shop، /cart، /checkout، /account و /track به‌صورت استاندارد کار می‌کنند.",
    'blog' => "دو فایل HTML5 کامل و راست‌چین (lang=\"fa\" dir=\"rtl\") برای بخش وبلاگ Fastilie (مطابق docs/THEME-CONTRACT.md) طراحی کن (هماهنگ با رنگ و فونت سایت اصلی):\n"
      . $deliveryRule . "\n\n"
      . "قرارداد اتصال وبلاگ:\n"
      . "1) فایل لیست مقالات (blog.html): شامل data-fi-slot=\"blog-title\"، data-fi-slot=\"blog-description\" و کانتینر data-fi-slot=\"post-list\" با یک کارت نمونه data-fi-template=\"post-card\" شامل data-fi-slot=\"post-cover\"، data-fi-slot=\"post-link\"، data-fi-slot=\"post-title\"، data-fi-slot=\"post-date\" و data-fi-slot=\"post-excerpt\".\n"
      . "2) فایل مقاله تکی (post.html): شامل data-fi-slot=\"blog-title\"، data-fi-slot=\"post-title\"، data-fi-slot=\"post-date\"، data-fi-slot=\"post-cover\"، data-fi-slot=\"post-excerpt\"، data-fi-slot=\"post-body\" و در صورت نیاز <div data-fi-reviews=\"post:slug\"></div>.\n3) برای نمایش خودکار آخرین مقالات در صفحه اصلی (index.html) از کانتینر <div data-fi-blog=\"latest\" data-fi-limit=\"3\"> با همان کارت نمونه data-fi-template=\"post-card\" استفاده کن تا با هر انتشار مقاله، صفحه اصلی خودکار بازسازی شود.",
    'corporate' => "یک قالب HTML5 شرکتی/شخصی کامل، مدرن و راست‌چین (lang=\"fa\" dir=\"rtl\") برای پروفایل شرکتی Fastilie (مطابق docs/THEME-CONTRACT.md) طراحی کن:\n"
      . $deliveryRule . "\n\n"
      . "قرارداد اتصال سایت شرکتی:\n"
      . "1) تعریف رنگ برند در <meta name=\"theme-color\" content=\"#HEX\"> و متغیر `--primary`. برای حفظ خودکار محتوا هنگام تعویض قالب، روی عناصر اصلی ویژگی data-fi-key استاندارد بگذار (brand-name، brand-tagline، hero-title، hero-subtitle، hero-cta، hero-image، about-title، about-body، contact-phone، contact-email، contact-address، footer-copyright).\n"
      . "1-ب) اگر در صفحه اصلی (index.html) بخش «آخرین مقالات وبلاگ» داری، کانتینر را با data-fi-blog=\"latest\" data-fi-limit=\"3\" بساز و یک کارت نمونه با data-fi-template=\"post-card\" شامل data-fi-slot=\"post-link\"، post-cover، post-title، post-date و post-excerpt داخل آن بگذار تا سیستم هنگام انتشار هر مقاله، صفحه اصلی را خودکار و ۱۰۰٪ سئوفرندلی آپدیت کند.\n"
      . "2) برای فرم تماس/مشاوره فقط روی <form> ویژگی data-fi-form=\"contact\" بگذار، به همه فیلدها name انگلیسی بده و یک <div data-fi-form-status></div> داخل فرم قرار بده (بدون PHP یا fetch).\n"
      . "3) متن‌ها و تصاویر را در تگ‌های استاندارد (h1..h3, p, a, img) بگذار و در پروفایل شرکتی از ویژگی‌های فروشگاهی یا کاربری (data-fi-shop، data-fi-auth) و لینک‌های /shop، /cart، /checkout، /account استفاده نکن.\n"
      . "4) هیچ اسکریپت اختصاصی Fastilie را دستی اضافه نکن؛ سیستم هنگام انتشار آن‌ها را خودکار تزریق می‌کند.",
    'module_dev' => "یک ماژول مستقل و امن PHP 8.2+ برای سیستم مدیریت محتوای Fastilie مطابق قرارداد رسمی Fastilie Module Contract v1 (فایل docs/MODULE-CONTRACT.md) با موضوع [نام قابلیت، مثلاً رزرو نوبت] و شناسه انگلیسی [slug، مثلاً booking] بساز.\n\n"
      . "ساختار الزامی بسته ZIP (بدون تغییر در هیچ‌یک از فایل‌های هسته):\n"
      . "modules/<slug>/\n"
      . "├── module.json      (الزامی: slug هم‌نام پوشه، api_version: \"1\"، tier: \"optional\"، name، version، description، bootstrap، admin، api، permissions، admin_menu)\n"
      . "├── bootstrap.php    (ثبت هوک‌ها با fi_on / fi_filter_add و اسلات‌های HTML با fi_register_slot)\n"
      . "├── admin.php        (صفحه مدیریت داخل پنل با fi_admin_shell_start و fi_admin_shell_end)\n"
      . "└── api.php          (اندپوینت JSON با fi_json)\n\n"
      . "قوانین امنیتی غیرقابل‌مذاکره (اسکنر خودکار Fastilie در صورت نقض، نصب را رد می‌کند):\n"
      . "1) ابتدای admin.php حتماً fi_require_module_enabled('<slug>', 'admin')، fi_require_admin_page() و fi_require_perm_page('<perm>') صدا زده شود.\n"
      . "2) ابتدای api.php حتماً fi_require_module_enabled('<slug>', 'api') و برای عملیات مدیریتی fi_require_admin()، fi_require_perm('<perm>') و fi_verify_csrf() صدا زده شود.\n"
      . "3) در permissions فایل module.json هرگز مجوزهای هسته (*، system، settings، admins، security، backup، updater، audit_view، site) تعریف نشود و مسیر admin_menu.href حتماً با /modules/<slug>/ شروع شود.\n"
      . "4) استفاده از توابع پرخطر (eval، exec، shell_exec، system، passthru، popen، proc_open، backtick) و فایل‌های مخفی (.htaccess، .env) مطلقاً ممنوع است.\n"
      . "5) ذخیره‌سازی داده هرگز داخل پوشه کد ماژول انجام نشود؛ فقط در storage/modules/<slug>/ (با fi_module_data_dir('<slug>')) یا جداول SQL با پیشوند fi_db_table('<slug>_...') ذخیره شود.\n"
      . "6) رابط کاربری admin.php باید ۱۰۰٪ فارسی RTL و منطبق با توکن‌های --fi-* و کلاس‌های .fi-card، .fi-btn، .fi-table و .fi-badge باشد (بدون CDN خارجی، بدون backdrop-filter، بدون confirm مرورگر و بدون <style> تکراری).",
  ];
}
