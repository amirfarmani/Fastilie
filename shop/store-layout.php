<?php
declare(strict_types=1);
/**
 * Shared Storefront Layout for Default Fastilie Shop Pages (/shop, /cart, /checkout, /account, /track)
 * and compiled SSR product pages (modules/shop/ssr.php).
 * لایوت یکپارچه ویترین فروشگاه (نسخه 0.9.8.5): سازگار با صفحه اصلی سفارشی بدون هدر/فوتر دوبل، و کامل در حالت مستقل.
 */

function fi_store_esc(mixed $v): string {
  return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fi_store_fa_num(int|float|string $val): string {
  return strtr((string)$val, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
}

function fi_store_fmt_price(int $amount): string {
  return fi_store_fa_num(str_replace(',', '٬', number_format($amount))) . ' تومان';
}

/** Resolve real site brand name (Theme Bridge -> fi_config -> content.json -> Persian fallback). */
function fi_store_site_name(string $root = FASTILIE_ROOT): string {
  $bridge = function_exists('fi_theme_bridge_read') ? fi_theme_bridge_read($root) : ['enabled' => false];
  if (!empty($bridge['enabled']) && trim((string)($bridge['site_name'] ?? '')) !== '') {
    return trim((string)$bridge['site_name']);
  }
  if (function_exists('fi_config')) {
    $cfg = fi_config(false, $root);
    $cfgName = trim((string)($cfg['site_name'] ?? ''));
    if ($cfgName !== '' && strcasecmp($cfgName, 'Fastilie') !== 0) {
      return $cfgName;
    }
  }
  $d = function_exists('fi_read') ? fi_read() : [];
  $cName = trim((string)($d['content']['site_name'] ?? ''));
  if ($cName !== '' && strcasecmp($cName, 'Fastilie') !== 0) {
    return $cName;
  }
  if (function_exists('fi_config')) {
    $cfgName = trim((string)(fi_config(false, $root)['site_name'] ?? ''));
    if ($cfgName !== '') return $cfgName;
  }
  return 'فروشگاه آنلاین';
}

/** Check whether user has defined global header/footer partials (e.g. from custom homepage). */
function fi_store_has_partial(string $slot, string $root = FASTILIE_ROOT): bool {
  if (!function_exists('fi_partials_public_map')) return false;
  $map = fi_partials_public_map($root);
  return trim((string)($map[$slot] ?? '')) !== '';
}

/** Read unified brand theme tokens (default Fastilie signature #5b3fd9 + opt-out powered-by). | خواندن توکن‌های برند واحد */
function fi_store_theme_read(string $root = FASTILIE_ROOT): array {
  $file = rtrim($root, '/') . '/storage/modules/shop/storefront-theme.json';
  $raw = is_file($file) ? (json_decode((string)@file_get_contents($file), true) ?: []) : [];
  $pri = strtolower(trim((string)($raw['primary'] ?? '')));
  if (!preg_match('/^#[0-9a-f]{6}$/', $pri) || $pri === '#5b3fd9') $pri = '#111827';
  $showPowered = array_key_exists('show_powered_by', $raw) ? (bool)$raw['show_powered_by'] : true;
  return ['primary' => strtolower($pri), 'show_powered_by' => $showPowered];
}

/** Save brand primary color & optional powered-by visibility. | ذخیره رنگ برند و وضعیت نمایش نشان فستی‌لای */
function fi_store_theme_save(string $primary, string $root = FASTILIE_ROOT, ?bool $showPoweredBy = null): array {
  $primary = strtolower(trim($primary));
  if (!preg_match('/^#[0-9a-fA-F]{6}$/', $primary)) {
    return ['ok' => false, 'error' => 'invalid_color', 'message' => 'کد رنگ باید به فرمت معتبر هگز (مثلاً #5b3fd9) باشد.'];
  }
  $prev = fi_store_theme_read($root);
  $powered = $showPoweredBy === null ? (bool)$prev['show_powered_by'] : $showPoweredBy;
  $dir = rtrim($root, '/') . '/storage/modules/shop';
  if (!is_dir($dir)) @mkdir($dir, 0750, true);
  file_put_contents(
    $dir . '/storefront-theme.json',
    json_encode(['primary' => $primary, 'show_powered_by' => $powered], JSON_UNESCAPED_SLASHES)
  );
  return ['ok' => true, 'primary' => $primary, 'show_powered_by' => $powered, 'message' => 'تنظیمات هویت بصری ویترین ذخیره شد.'];
}

/** Generate CSS variables for the active brand color. | تولید متغیرهای CSS رنگ برند */
function fi_store_theme_css(string $root = FASTILIE_ROOT): string {
  $pri = fi_store_theme_read($root)['primary'];
  $r = hexdec(substr($pri, 1, 2));
  $g = hexdec(substr($pri, 3, 2));
  $b = hexdec(substr($pri, 5, 2));
  $hr = max(0, (int)round($r * 0.84));
  $hg = max(0, (int)round($g * 0.84));
  $hb = max(0, (int)round($b * 0.84));
  $priH = sprintf('#%02x%02x%02x', $hr, $hg, $hb);
  $lum = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
  $priFg = $lum > 0.62 ? '#111827' : '#ffffff';
  $priBd = $lum > 0.88 ? '#b4bcc8' : $pri;
  $soft = $lum > 0.88 ? '#eef0f4' : "rgba({$r},{$g},{$b},0.10)";
  $badgeBg = $lum > 0.62 ? '#111827' : '#ffffff';
  $badgeFg = $lum > 0.62 ? '#ffffff' : $pri;
  return ":root{--st-pri:{$pri};--st-pri-h:{$priH};--st-pri-fg:{$priFg};--st-pri-bd:{$priBd};--st-pri-soft:{$soft};--st-badge-bg:{$badgeBg};--st-badge-fg:{$badgeFg};}";
}

/** Tasteful optional Fastilie credit badge (opt-out via show_powered_by). | نشان ظریف و قابل مخفی‌سازی فستی‌لای */
function fi_store_powered_by_html(string $root = FASTILIE_ROOT): string {
  if (empty(fi_store_theme_read($root)['show_powered_by'])) return '';
  return '<span class="st-powered"><img src="/assets/favicon.svg" alt="" width="16" height="16" style="border-radius:4px"><span>قدرت‌گرفته از <b>فستی‌لای</b></span></span>';
}

/** Generate server-side @font-face CSS from Fastilie Font Manager using REAL bundled font files. */
function fi_store_font_css(string $root = FASTILIE_ROOT): string {
  if (!function_exists('fi_fonts_public_payload')) {
    $fm = rtrim($root, '/') . '/fonts-manager.php';
    if (!is_file($fm)) $fm = dirname(__DIR__) . '/fonts-manager.php';
    if (is_file($fm)) require_once $fm;
  }
  $css = "@font-face{font-family:'FastilieStoreFA';src:url('/assets/fonts/fastilie-fa-regular.woff2') format('woff2');font-weight:400;font-display:swap;}"
    . "@font-face{font-family:'FastilieStoreFA';src:url('/assets/fonts/fastilie-fa-bold.woff2') format('woff2');font-weight:700;font-display:swap;}";
  $t = function_exists('fi_fonts_public_payload') ? fi_fonts_public_payload($root) : ['mode' => 'theme'];
  $mode = (string)($t['mode'] ?? 'theme');
  $scope = (string)($t['scope'] ?? 'all');
  $bodySel = 'body,p,li,a,span,div,input,textarea,select,button,label,td,th,small,strong,b,nav,header,footer,section,article';
  if ($mode === 'vazir' && !empty($t['body_url'])) {
    $b = fi_store_esc($t['body_url']);
    $css .= "@font-face{font-family:'FiSiteFont';src:url('{$b}') format('woff2');font-weight:400;font-display:swap;}";
    if (!empty($t['bold_url'])) {
      $bd = fi_store_esc($t['bold_url']);
      $css .= "@font-face{font-family:'FiSiteFont';src:url('{$bd}') format('woff2');font-weight:700;font-display:swap;}";
    }
    $css .= ":root{--st-font:'FiSiteFont','FastilieStoreFA',Tahoma,system-ui,sans-serif;}";
    if ($scope === 'all' || $scope === 'body') $css .= "{$bodySel}{font-family:var(--st-font)!important;}";
    if ($scope === 'all' || $scope === 'headings') $css .= "h1,h2,h3,h4,h5,h6{font-family:var(--st-font)!important;}";
  } elseif ($mode === 'custom') {
    $bodyFam = '';
    $headFam = '';
    if (!empty($t['body_url'])) {
      $bu = fi_store_esc($t['body_url']);
      $bf = fi_store_esc($t['body_format'] ?? 'woff2');
      $css .= "@font-face{font-family:'FiSiteBody';src:url('{$bu}') format('{$bf}');font-weight:100 900;font-display:swap;}";
      $bodyFam = "'FiSiteBody','FastilieStoreFA',Tahoma,sans-serif";
      $css .= ":root{--st-font:{$bodyFam};}";
    }
    if (!empty($t['heading_url'])) {
      $hu = fi_store_esc($t['heading_url']);
      $hf = fi_store_esc($t['heading_format'] ?? 'woff2');
      $css .= "@font-face{font-family:'FiSiteHead';src:url('{$hu}') format('{$hf}');font-weight:100 900;font-display:swap;}";
      $headFam = "'FiSiteHead'," . ($bodyFam ?: "'FastilieStoreFA',Tahoma,sans-serif");
    } else {
      $headFam = $bodyFam;
    }
    if ($bodyFam !== '' && ($scope === 'all' || $scope === 'body')) $css .= "{$bodySel}{font-family:{$bodyFam}!important;}";
    if ($headFam !== '' && ($scope === 'all' || $scope === 'headings')) $css .= "h1,h2,h3,h4,h5,h6{font-family:{$headFam}!important;}";
  } elseif ($mode === 'system') {
    $sysFam = 'Tahoma,system-ui,-apple-system,sans-serif';
    $css .= ":root{--st-font:{$sysFam};}";
    if ($scope === 'all' || $scope === 'body') $css .= "{$bodySel}{font-family:{$sysFam}!important;}";
    if ($scope === 'all' || $scope === 'headings') $css .= "h1,h2,h3,h4,h5,h6{font-family:{$sysFam}!important;}";
  }
  return $css;
}

/** Hydrate current cart server-side in PHP to eliminate redundant initial GET ?action=cart roundtrip. */
function fi_store_initial_cart(string $root = FASTILIE_ROOT): array {
  if (!function_exists('fi_db_is_sql') || !fi_db_is_sql($root)) return ['items' => [], 'item_count' => 0, 'subtotal' => 0, 'total' => 0];
  $cartCore = rtrim($root, '/') . '/modules/shop/cart-core.php';
  if (!is_file($cartCore)) return ['items' => [], 'item_count' => 0, 'subtotal' => 0, 'total' => 0];
  require_once rtrim($root, '/') . '/modules/shop/shop-core.php';
  require_once $cartCore;
  try {
    $tok = fi_shop_cart_token_hash();
    $raw = fi_shop_cart_load_raw((string)$tok['hash'], $root);
    return fi_shop_cart_calculate($raw, $root);
  } catch (Throwable) {
    return ['items' => [], 'item_count' => 0, 'subtotal' => 0, 'total' => 0];
  }
}

/**
 * Smart storefront header/utility bar:
 * - When user has a global header partial: renders a slim, non-duplicate store quick-bar only.
 * - When standalone (no header partial): renders a complete, clean storefront header with brand,
 *   site navigation (synced from Theme Bridge or Home/Blog defaults), and store controls.
 * - On /checkout: focused, distraction-free checkout header with trust indicator and back-to-cart link.
 */
function fi_store_utility_bar(string $active = 'shop', string $siteName = '', string $root = FASTILIE_ROOT): string {
  $e = 'fi_store_esc';
  $hasHeaderPartial = fi_store_has_partial('header', $root);
  $bridge = function_exists('fi_theme_bridge_read') ? fi_theme_bridge_read($root) : ['enabled' => false];
  $synced = !$hasHeaderPartial && !empty($bridge['enabled']);
  $d = function_exists('fi_read') ? fi_read() : [];
  if ($siteName === '') {
    $siteName = fi_store_site_name($root);
  }
  $customLogo = trim((string)($d['images']['logo'] ?? ''));
  $logoSrc = ($synced && !empty($bridge['logo_src'])) ? (string)$bridge['logo_src'] : $customLogo;
  $logoMark = $logoSrc !== ''
    ? '<img src="' . $e($logoSrc) . '" alt="' . $e($siteName) . '" class="st-brand-logo">'
    : '<img src="/assets/logo.svg" alt="' . $e($siteName) . '" class="st-brand-logo">';
  $brandHtml = $hasHeaderPartial ? '' : ('<a class="st-brand" href="/">' . $logoMark . '<span>' . $e($siteName) . '</span></a>');

  $shopHref = function_exists('fi_route_path') ? fi_route_path('shop', '', $root) : '/shop';
  $blogOn = !function_exists('fi_module_enabled') || fi_module_enabled('blog', $root);
  $blogHref = function_exists('fi_route_path') ? fi_route_path('blog', '', $root) : '/blog';

  // Focused Checkout UX: brand + secure checkout trust pill + back to cart
  if ($active === 'checkout') {
    $barCls = $hasHeaderPartial ? 'st-bar st-bar--slim st-bar--checkout' : 'st-bar st-bar--checkout';
    $trustPill = '<span class="st-checkout-trust"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="15" height="15" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg><span>پرداخت امن آنلاین</span></span>';
    return '<header class="' . $barCls . '"><div class="st-bar-in">' . $brandHtml . $trustPill
      . '<nav class="st-nav" aria-label="بازگشت به سبد"><a class="st-back-cart" href="/cart">→ بازگشت به سبد خرید</a></nav></div></header>';
  }

  $aShop = $active === 'shop' ? ' class="active"' : '';
  $aTrack = $active === 'track' ? ' class="active"' : '';
  $aAcc = $active === 'account' ? ' class="active"' : '';
  $siteNavHtml = '';
  if (!$hasHeaderPartial) {
    $links = '';
    if ($synced && !empty($bridge['nav_links'])) {
      foreach (array_slice($bridge['nav_links'], 0, 5) as $nl) {
        $links .= '<a href="' . $e($nl['href'] ?? '/') . '">' . $e($nl['label'] ?? '') . '</a>';
      }
    } else {
      $links .= '<a href="/">صفحه اصلی</a>';
      $links .= '<a href="' . $e($shopHref) . '"' . $aShop . '>فروشگاه</a>';
      if ($blogOn) {
        $links .= '<a href="' . $e($blogHref) . '">وبلاگ</a>';
      }
      $links .= '<a href="/track"' . $aTrack . '>پیگیری سفارش</a>';
    }
    if ($links !== '') {
      $siteNavHtml = '<nav class="st-site-nav" aria-label="منوی اصلی سایت">' . $links . '</nav>';
    }
  }

  $barCls = $hasHeaderPartial ? 'st-bar st-bar--slim' : 'st-bar';
  $tag = $hasHeaderPartial ? 'div' : 'header';
  $slimNavLinks = $hasHeaderPartial
    ? ('<a href="' . $e($shopHref) . '"' . $aShop . '>فروشگاه</a><a href="/track"' . $aTrack . '>پیگیری سفارش</a>')
    : '';
  return '<' . $tag . ' class="' . $barCls . '"><div class="st-bar-in">'
    . $brandHtml . $siteNavHtml
    . '<nav class="st-nav" aria-label="منوی کاربری فروشگاه">'
    . $slimNavLinks
    . '<a href="/account"' . $aAcc . '>حساب کاربری</a>'
    . '<a href="/cart" class="st-cart-link" data-st-open-cart>'
    . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>'
    . '<span>سبد خرید</span>'
    . '<span id="stCartBadge" class="st-cart-badge" data-fi-shop="cart-count">۰</span>'
    . '</a></nav></div></' . $tag . '>';
}

/** Unified header slot: emits custom partial ONLY if defined, followed by smart store bar (zero double headers). */
function fi_store_header_html(string $active = 'shop', string $siteName = '', string $root = FASTILIE_ROOT): string {
  $mode = function_exists('fi_partials_slot_mode') ? fi_partials_slot_mode('header', $root) : 'auto';
  if ($mode === 'none' || $mode === 'theme') {
    return '';
  }
  $partialSlot = fi_store_has_partial('header', $root) ? "<header data-fi-partial=\"header\"></header>\n  " : '';
  return $partialSlot . fi_store_utility_bar($active, $siteName, $root);
}

/**
 * Clean 3-column responsive standalone footer (suppressed completely when user defines a custom footer partial).
 */
function fi_store_synced_footer_html(string $root = FASTILIE_ROOT): string {
  if (fi_store_has_partial('footer', $root)) return '';
  $bridge = function_exists('fi_theme_bridge_read') ? fi_theme_bridge_read($root) : ['enabled' => false];
  $e = 'fi_store_esc';
  $d = function_exists('fi_read') ? fi_read() : [];
  $siteName = fi_store_site_name($root);
  $tagline = trim((string)($d['content']['site_tagline'] ?? $d['content']['hero_sub'] ?? ''));
  if ($tagline === '' || mb_strlen($tagline) > 150) {
    $tagline = 'خرید آنلاین سریع، امن و مطمئن محصولات دیجیتال و فیزیکی با پشتیبانی مستقیم و پیگیری لحظه‌ای سفارش.';
  }
  $supportPhone = trim((string)($d['content']['support_phone'] ?? $d['content']['phone'] ?? ''));
  if ($supportPhone === '') $supportPhone = '۰۲۱-۸۸۴۴۱۲۰۰';
  $supportHours = trim((string)($d['content']['support_hours'] ?? ''));
  if ($supportHours === '') $supportHours = 'شنبه تا پنج‌شنبه ۹ تا ۱۸';

  $customLogo = trim((string)($d['images']['logo'] ?? ''));
  $logoSrc = (!empty($bridge['enabled']) && !empty($bridge['logo_src'])) ? (string)$bridge['logo_src'] : $customLogo;
  $ftLogoMark = $logoSrc !== ''
    ? '<img src="' . $e($logoSrc) . '" alt="' . $e($siteName) . '" class="st-brand-logo">'
    : '<img src="/assets/logo.svg" alt="' . $e($siteName) . '" class="st-brand-logo">';
  $shopHref = function_exists('fi_route_path') ? fi_route_path('shop', '', $root) : '/shop';
  $blogOn = !function_exists('fi_module_enabled') || fi_module_enabled('blog', $root);
  $blogHref = function_exists('fi_route_path') ? fi_route_path('blog', '', $root) : '/blog';

  $quickLinks = '';
  if (!empty($bridge['enabled']) && !empty($bridge['footer_links'])) {
    foreach (array_slice($bridge['footer_links'], 0, 5) as $fl) {
      $quickLinks .= '<a href="' . $e($fl['href'] ?? '/') . '">' . $e($fl['label'] ?? '') . '</a>';
    }
  } else {
    $quickLinks .= '<a href="/">صفحه اصلی</a>';
    $quickLinks .= '<a href="' . $e($shopHref) . '">فروشگاه</a>';
    if ($blogOn) $quickLinks .= '<a href="' . $e($blogHref) . '">وبلاگ و راهنما</a>';
  }

  $serviceLinks = '<a href="/track">پیگیری سفارش</a>'
    . '<a href="/account">حساب کاربری</a>'
    . '<a href="/checkout">سبد خرید و تسویه‌حساب</a>';

  $icoPhone = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>';
  $icoClock = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>';
  $icoEnamad = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>';
  $icoSamandehi = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><circle cx="12" cy="11" r="2.2"/><path d="M14.2 11v.8a1.4 1.4 0 0 0 2.8 0V11a5 5 0 1 0-2 4"/></svg>';
  $icoShaparak = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/><circle cx="12" cy="16" r="1"/></svg>';
  $icoReturn = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>';
  $icoTruck = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13" rx="1"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>';

  $trustHtml = '<div class="st-footer-col st-footer-trust-col"><h3>نمادهای اعتماد</h3><div class="st-trust-badges">'
    . '<div class="st-trust-card"><span class="st-trust-ico">' . $icoEnamad . '</span><span>اینماد</span></div>'
    . '<div class="st-trust-card"><span class="st-trust-ico">' . $icoSamandehi . '</span><span>ساماندهی</span></div>'
    . '<div class="st-trust-card"><span class="st-trust-ico">' . $icoShaparak . '</span><span>شاپرک</span></div>'
    . '</div></div>';

  $copy = (!empty($bridge['enabled']) && trim((string)($bridge['footer_text'] ?? '')) !== '')
    ? trim((string)$bridge['footer_text'])
    : ('© ۱۴۰۵ ' . $siteName . ' — تمامی حقوق محفوظ است.');
  $powered = fi_store_powered_by_html($root);

  return '<footer class="st-footer"><div class="st-footer-in">'
    . '<div class="st-footer-grid">'
    . '<div class="st-footer-brand">'
    . '<a class="st-brand" href="/">' . $ftLogoMark . '<span>' . $e($siteName) . '</span></a>'
    . '<p class="st-footer-desc">' . $e($tagline) . '</p>'
    . '<div class="st-footer-meta">'
    . '<span class="st-footer-meta-item">' . $icoPhone . '<span dir="ltr">' . $e($supportPhone) . '</span></span>'
    . '<span class="st-footer-meta-item">' . $icoClock . '<span>' . $e($supportHours) . '</span></span>'
    . '</div>'
    . '</div>'
    . '<div class="st-footer-col"><h3>دسترسی سریع</h3><nav class="st-footer-links" aria-label="دسترسی سریع">' . $quickLinks . '</nav></div>'
    . '<div class="st-footer-col"><h3>خدمات مشتریان</h3><nav class="st-footer-links" aria-label="خدمات مشتریان">' . $serviceLinks . '</nav></div>'
    . $trustHtml
    . '</div>'
    . '<div class="st-footer-bottom">'
    . '<p class="st-footer-copy">' . $e($copy) . '</p>'
    . '<div class="st-footer-perks">'
    . '<span class="st-footer-perk">' . $icoReturn . '<span>ضمانت بازگشت ۷ روزه</span></span>'
    . '<span class="st-footer-perk">' . $icoTruck . '<span>ارسال سریع به سراسر کشور</span></span>'
    . $powered
    . '</div>'
    . '</div></div></footer>';
}

/** Unified footer slot: emits custom partial ONLY if defined, otherwise clean standalone footer (zero double footers). */
function fi_store_footer_html(string $root = FASTILIE_ROOT): string {
  $mode = function_exists('fi_partials_slot_mode') ? fi_partials_slot_mode('footer', $root) : 'auto';
  if ($mode === 'none' || $mode === 'theme') {
    return '';
  }
  if (fi_store_has_partial('footer', $root)) {
    return '<footer data-fi-partial="footer"></footer>';
  }
  return fi_store_synced_footer_html($root);
}

function fi_store_head(string $title, string $desc = '', string $active = 'shop', string $extraCss = ''): void {
  $d = function_exists('fi_read') ? fi_read() : [];
  $siteName = fi_store_site_name(FASTILIE_ROOT);
  $favicon = trim((string)($d['images']['favicon'] ?? '')) ?: '/assets/favicon.svg';
  $stMtime = (int)@filemtime(FASTILIE_ROOT . '/assets/storefront.css');
  $ver = rawurlencode(FASTILIE_VERSION) . ($stMtime > 0 ? ('-' . $stMtime) : '');
  $fontCss = fi_store_font_css(FASTILIE_ROOT);
  $themeCss = fi_store_theme_css(FASTILIE_ROOT);
  $e = 'fi_store_esc';
  ?><!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= $e($title) ?> | <?= $e($siteName) ?></title>
  <?php if ($desc !== ''): ?><meta name="description" content="<?= $e($desc) ?>"><?php endif; ?>
  <link rel="icon" href="<?= $e($favicon) ?>">
  <style id="fi-store-font-ssr"><?= $fontCss ?></style>
  <link rel="stylesheet" href="/assets/storefront.css?v=<?= $ver ?>">
  <style id="fi-store-theme-ssr"><?= $themeCss ?></style>
  <?php if ($extraCss !== ''): ?><style><?= $extraCss ?></style><?php endif; ?>
</head>
<body>
  <?= fi_store_header_html($active, $siteName, FASTILIE_ROOT) ?>
  <main class="st-wrap">
<?php
}

function fi_store_breadcrumb(array $crumbs): void {
  echo '<nav class="st-bc" aria-label="مسیر صفحه">';
  $last = count($crumbs) - 1;
  foreach ($crumbs as $i => $c) {
    if ($i > 0) echo '<span class="st-bc-sep" aria-hidden="true">‹</span>';
    $label = fi_store_esc($c['label'] ?? '');
    $url = (string)($c['url'] ?? '');
    if ($i < $last && $url !== '') {
      echo '<a href="' . fi_store_esc($url) . '">' . $label . '</a>';
    } else {
      echo '<span aria-current="page">' . $label . '</span>';
    }
  }
  echo '</nav>';
}

function fi_store_stepper(int $step = 1): void {
  $steps = [1 => 'سبد خرید', 2 => 'اطلاعات ارسال و پرداخت', 3 => 'تکمیل سفارش'];
  echo '<div class="st-stepper" role="navigation" aria-label="مراحل خرید">';
  foreach ($steps as $n => $lbl) {
    if ($n > 1) echo '<div class="st-step-line"></div>';
    $cls = $n < $step ? 'done' : ($n === $step ? 'active' : '');
    $mark = $n < $step ? '✓' : fi_store_fa_num($n);
    echo '<div class="st-step ' . $cls . '"><span class="num">' . $mark . '</span><span>' . fi_store_esc($lbl) . '</span></div>';
  }
  echo '</div>';
}

function fi_store_foot(array $extraScripts = []): void {
  $ver = rawurlencode(FASTILIE_VERSION);
  $shopBase = function_exists('fi_route_path') ? fi_route_path('shop', '', FASTILIE_ROOT) : '/shop';
  $prodBase = function_exists('fi_route_base') ? fi_route_base('product', FASTILIE_ROOT) : 'product';
  ?>
  </main>
  <?= fi_store_footer_html(FASTILIE_ROOT) ?>
  <script src="/assets/client.js?v=<?= $ver ?>" defer></script>
  <script src="/assets/shop.js?v=<?= $ver ?>" defer></script>
  <script src="/assets/shop-checkout.js?v=<?= $ver ?>" defer></script>
  <script src="/assets/storefront.js?v=<?= $ver ?>" data-shop-base="<?= fi_store_esc($shopBase) ?>" data-product-base="/<?= fi_store_esc($prodBase) ?>/" defer></script>
  <script src="/assets/router.js?v=<?= $ver ?>" defer></script>
  <?php foreach ($extraScripts as $src): ?>
    <script src="<?= fi_store_esc($src) ?>?v=<?= $ver ?>" defer></script>
  <?php endforeach; ?>
</body>
</html>
<?php
}
