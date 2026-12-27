<?php
declare(strict_types=1);
/**
 * Shared Storefront Layout for Default Fastilie Shop Pages (/shop, /cart, /checkout, /account, /track)
 * and compiled SSR product pages (modules/shop/ssr.php).
 * لایوت یکپارچه ویترین فروشگاه، سیستم توکن برند واحد و کنترل نمایش نشان فستی‌لای (Opt-Out).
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

/** Read unified brand theme tokens (default Fastilie signature #5b3fd9 + opt-out powered-by). | خواندن توکن‌های برند واحد */
function fi_store_theme_read(string $root = FASTILIE_ROOT): array {
  $file = rtrim($root, '/') . '/storage/modules/shop/storefront-theme.json';
  $raw = is_file($file) ? (json_decode((string)@file_get_contents($file), true) ?: []) : [];
  $pri = trim((string)($raw['primary'] ?? ''));
  if (!preg_match('/^#[0-9a-fA-F]{6}$/', $pri)) $pri = '#5b3fd9';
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
  $priBd = $lum > 0.88 ? '#d1d5db' : $pri;
  $soft = $lum > 0.88 ? '#f3f4f6' : "rgba({$r},{$g},{$b},0.09)";
  return ":root{--st-pri:{$pri};--st-pri-h:{$priH};--st-pri-fg:{$priFg};--st-pri-bd:{$priBd};--st-pri-soft:{$soft};}";
}

/** Tasteful optional Fastilie credit badge (opt-out via show_powered_by). | نشان ظریف و قابل مخفی‌سازی فستی‌لای */
function fi_store_powered_by_html(string $root = FASTILIE_ROOT): string {
  if (empty(fi_store_theme_read($root)['show_powered_by'])) return '';
  return '<span class="st-powered"><img src="/assets/logo.svg" alt="" width="15" height="15"><span>قدرت‌گرفته از <b>Fastilie</b></span></span>';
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
 * Smart storefront utility bar with safe Theme Bridge sync (logo + site menu) & Focused Checkout UX.
 * نوار هوشمند ویترین با پشتیبانی از همگام‌سازی امن لوگو و منو از index.html (در تسویه‌حساب منوی شلوغ نمایش داده نمی‌شود)
 */
function fi_store_utility_bar(string $active = 'shop', string $siteName = '', string $root = FASTILIE_ROOT): string {
  $e = 'fi_store_esc';
  $hasHeaderPartial = function_exists('fi_partials_public_map') && trim((string)(fi_partials_public_map($root)['header'] ?? '')) !== '';
  $bridge = function_exists('fi_theme_bridge_read') ? fi_theme_bridge_read($root) : ['enabled' => false];
  $synced = !$hasHeaderPartial && !empty($bridge['enabled']);
  $d = fi_read();
  if ($synced && !empty($bridge['site_name'])) $siteName = (string)$bridge['site_name'];
  if (!$hasHeaderPartial && $siteName === '') {
    $siteName = trim((string)($d['content']['site_name'] ?? '')) ?: 'Fastilie';
  }
  $customLogo = trim((string)($d['images']['logo'] ?? ''));
  $logoSrc = ($synced && !empty($bridge['logo_src'])) ? (string)$bridge['logo_src'] : ($customLogo !== '' ? $customLogo : '/assets/logo.svg');
  $logoMark = '<img src="' . $e($logoSrc) . '" alt="' . $e($siteName) . '" class="st-brand-logo">';
  $brandHref = $synced ? '/' : '/';
  $brandHtml = $hasHeaderPartial ? '' : ('<a class="st-brand" href="' . $brandHref . '">' . $logoMark . '<span>' . $e($siteName) . '</span></a>');

  // Focused Checkout UX: never distract buyer with full site nav on /checkout | هدر خلوت و متمرکز در صفحه تسویه‌حساب
  if ($active === 'checkout') {
    return '<div class="st-bar"><div class="st-bar-in">' . $brandHtml
      . '<nav class="st-nav" aria-label="بازگشت به سبد"><a href="/cart">→ بازگشت به سبد خرید</a></nav></div></div>';
  }

  $siteNavHtml = '';
  if ($synced && !empty($bridge['nav_links'])) {
    $links = '';
    foreach (array_slice($bridge['nav_links'], 0, 5) as $nl) {
      $links .= '<a href="' . $e($nl['href'] ?? '/') . '">' . $e($nl['label'] ?? '') . '</a>';
    }
    $siteNavHtml = '<nav class="st-site-nav" aria-label="منوی اصلی سایت">' . $links . '</nav>';
  }

  $aShop = $active === 'shop' ? ' class="active"' : '';
  $aTrack = $active === 'track' ? ' class="active"' : '';
  $aAcc = $active === 'account' ? ' class="active"' : '';
  $barCls = $hasHeaderPartial ? 'st-bar st-bar--slim' : 'st-bar';
  return '<div class="' . $barCls . '"><div class="st-bar-in">'
    . $brandHtml . $siteNavHtml
    . '<nav class="st-nav" aria-label="منوی فروشگاه">'
    . '<a href="' . htmlspecialchars(function_exists('fi_route_path') ? fi_route_path('shop', '', $root) : '/shop', ENT_QUOTES, 'UTF-8') . '"' . $aShop . '>فروشگاه</a>'
    . '<a href="/track"' . $aTrack . '>پیگیری سفارش</a>'
    . '<a href="/account"' . $aAcc . '>حساب کاربری</a>'
    . '<a href="/cart" class="st-cart-link" data-st-open-cart>'
    . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>'
    . '<span>سبد خرید</span>'
    . '<span id="stCartBadge" class="st-cart-badge" data-fi-shop="cart-count">۰</span>'
    . '</a></nav></div></div>';
}

/** Render clean responsive footer (synced from index.html or minimal default + opt-out Fastilie badge). | فوتر یکپارچه ویترین */
function fi_store_synced_footer_html(string $root = FASTILIE_ROOT): string {
  $hasFooterPartial = function_exists('fi_partials_public_map') && trim((string)(fi_partials_public_map($root)['footer'] ?? '')) !== '';
  if ($hasFooterPartial) return '';
  $bridge = function_exists('fi_theme_bridge_read') ? fi_theme_bridge_read($root) : ['enabled' => false];
  $e = 'fi_store_esc';
  $links = '';
  $copy = '';
  if (!empty($bridge['enabled'])) {
    foreach (array_slice($bridge['footer_links'] ?? [], 0, 6) as $fl) {
      $links .= '<a href="' . $e($fl['href'] ?? '/') . '">' . $e($fl['label'] ?? '') . '</a>';
    }
    $copy = trim((string)($bridge['footer_text'] ?? ''));
    if ($copy === '' && !empty($bridge['site_name'])) $copy = '© ' . (string)$bridge['site_name'];
  } else {
    $d = fi_read();
    $siteName = trim((string)($d['content']['site_name'] ?? '')) ?: 'Fastilie';
    $shopHref = htmlspecialchars(function_exists('fi_route_path') ? fi_route_path('shop', '', $root) : '/shop', ENT_QUOTES, 'UTF-8');
  $links = '<a href="/">صفحه اصلی</a><a href="' . $shopHref . '">فروشگاه</a><a href="/track">پیگیری سفارش</a><a href="/account">حساب کاربری</a>';
    $copy = '© تمامی حقوق برای ' . $siteName . ' محفوظ است.';
  }
  $powered = fi_store_powered_by_html($root);
  return '<footer class="st-footer"><div class="st-footer-in">'
    . ($links !== '' ? '<nav class="st-footer-nav" aria-label="لینک‌های فوتر">' . $links . '</nav>' : '')
    . '<div class="st-footer-meta">'
    . ($copy !== '' ? '<p class="st-footer-copy">' . $e($copy) . '</p>' : '')
    . $powered
    . '</div></div></footer>';
}

function fi_store_head(string $title, string $desc = '', string $active = 'shop', string $extraCss = ''): void {
  $d = fi_read();
  $siteName = trim((string)($d['content']['site_name'] ?? '')) ?: 'Fastilie';
  $favicon = trim((string)($d['images']['favicon'] ?? '')) ?: '/assets/favicon.svg';
  $ver = rawurlencode(FASTILIE_VERSION);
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
  <header data-fi-partial="header"></header>
  <?= fi_store_utility_bar($active, $siteName, FASTILIE_ROOT) ?>
  <main class="st-wrap">
<?php
}

function fi_store_breadcrumb(array $crumbs): void {
  echo '<nav class="st-bc" aria-label="مسیر صفحه">';
  $last = count($crumbs) - 1;
  foreach ($crumbs as $i => $c) {
    if ($i > 0) echo '<span aria-hidden="true">/</span>';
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
  ?>
  </main>
  <?= fi_store_synced_footer_html(FASTILIE_ROOT) ?>
  <footer data-fi-partial="footer"></footer>
  <script src="/assets/client.js?v=<?= $ver ?>" defer></script>
  <script src="/assets/shop.js?v=<?= $ver ?>" defer></script>
  <script src="/assets/shop-checkout.js?v=<?= $ver ?>" defer></script>
  <script src="/assets/storefront.js?v=<?= $ver ?>" data-shop-base="<?= htmlspecialchars(function_exists('fi_route_path') ? fi_route_path('shop', '', $root) : '/shop', ENT_QUOTES, 'UTF-8') ?>" data-product-base="/<?= htmlspecialchars(function_exists('fi_route_base') ? fi_route_base('product', $root) : 'product', ENT_QUOTES, 'UTF-8') ?>/" defer></script>
  <script src="/assets/router.js?v=<?= $ver ?>" defer></script>
  <?php foreach ($extraScripts as $src): ?>
    <script src="<?= fi_store_esc($src) ?>?v=<?= $ver ?>" defer></script>
  <?php endforeach; ?>
</body>
</html>
<?php
}
