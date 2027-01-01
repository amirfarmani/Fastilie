<?php
declare(strict_types=1);

/** Canonical public URL for a compiled static/SSR product page. */
function fi_shop_product_url(string $slug, string $root = FASTILIE_ROOT): string {
  $base = function_exists('fi_route_base') ? fi_route_base('product', $root) : 'product';
  return '/' . $base . '/' . rawurlencode($slug) . '/';
}

/** Build Schema.org Product JSON-LD array for SEO & rich results. */
function fi_shop_build_product_schema(array $prod, string $baseUrl = '', string $root = FASTILIE_ROOT): array {
  $base = rtrim($baseUrl, '/');
  $url = ($base !== '' ? $base : '') . fi_shop_product_url((string)$prod['slug'], $root);
  $effPrice = (int)($prod['effective_price'] ?? $prod['price'] ?? 0);
  $inStock = ($prod['type'] ?? 'simple') === 'digital' || !empty($prod['in_stock']);

  // For variable products, compute min/max across variants
  $prices = [];
  if (($prod['type'] ?? '') === 'variable' && !empty($prod['variants'])) {
    foreach ($prod['variants'] as $v) {
      $prices[] = (int)($v['effective_price'] ?? $v['price'] ?? 0);
      if ((int)($v['stock'] ?? 0) > 0) $inStock = true;
    }
  }

  $img = (string)($prod['image'] ?? '');
  $absImg = ($img !== '' && str_starts_with($img, '/') && $base !== '') ? ($base . $img) : $img;

  $offer = ($prices && min($prices) !== max($prices))
    ? [
        '@type' => 'AggregateOffer',
        'priceCurrency' => 'IRR',
        'lowPrice' => min($prices) * 10,
        'highPrice' => max($prices) * 10,
        'offerCount' => count($prices),
        'availability' => $inStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        'url' => $url,
      ]
    : [
        '@type' => 'Offer',
        'priceCurrency' => 'IRR',
        'price' => ($prices ? min($prices) : $effPrice) * 10,
        'availability' => $inStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        'url' => $url,
      ];

  $schema = [
    '@context' => 'https://schema.org',
    '@type' => 'Product',
    'name' => (string)($prod['title'] ?? ''),
    'description' => trim(strip_tags((string)(($prod['excerpt'] ?? '') ?: ($prod['description'] ?? '')))),
    'url' => $url,
    'offers' => $offer,
  ];
  if ($absImg !== '') $schema['image'] = [$absImg];
  if (!empty($prod['sku'])) $schema['sku'] = (string)$prod['sku'];
  $revCore = dirname(__DIR__) . '/reviews/reviews-core.php';
  if (is_file($revCore) && (!function_exists('fi_module_enabled') || fi_module_enabled('reviews', $root))) {
    require_once $revCore;
    if (function_exists('fi_reviews_list')) {
      $revData = fi_reviews_list(['target_type' => 'product', 'target_id' => (string)($prod['slug'] ?? '')], true, $root);
      $cnt = (int)($revData['count'] ?? 0);
      $avg = (float)($revData['avg_rating'] ?? 0);
      if ($cnt > 0 && $avg > 0) {
        $schema['aggregateRating'] = [
          '@type' => 'AggregateRating',
          'ratingValue' => round($avg, 2),
          'reviewCount' => $cnt,
          'bestRating' => 5,
          'worstRating' => 1,
        ];
      }
    }
  }
  return $schema;
}

/** Build Schema.org BreadcrumbList JSON-LD for product pages. */
function fi_shop_build_breadcrumb_schema(array $prod, string $baseUrl = '', string $root = FASTILIE_ROOT): array {
  $base = rtrim($baseUrl, '/');
  return [
    '@context' => 'https://schema.org',
    '@type' => 'BreadcrumbList',
    'itemListElement' => [
      ['@type' => 'ListItem', 'position' => 1, 'name' => 'خانه', 'item' => ($base !== '' ? $base : '') . '/'],
      ['@type' => 'ListItem', 'position' => 2, 'name' => 'فروشگاه', 'item' => ($base !== '' ? $base : '') . '/' . (function_exists('fi_route_base') ? fi_route_base('shop', $root) : 'shop') . '/'],
      ['@type' => 'ListItem', 'position' => 3, 'name' => (string)($prod['title'] ?? ''), 'item' => ($base !== '' ? $base : '') . fi_shop_product_url((string)($prod['slug'] ?? ''), $root)],
    ],
  ];
}

/** Remove compiled static product page directory when unpublished or deleted. */
function fi_shop_remove_product_page(string $slug, string $root = FASTILIE_ROOT): void {
  $safe = fi_shop_slug($slug, 120);
  if ($safe === null) return;
  $prodBase = function_exists('fi_route_base') ? fi_route_base('product', $root) : 'product';
  $dir = rtrim($root, '/') . '/' . $prodBase . '/' . $safe;
  $idx = $dir . '/index.html';
  if (is_file($idx)) @unlink($idx);
  if (is_dir($dir)) @rmdir($dir);
}

/** Compile a clean, SEO-ready static HTML page for a published product at /product/{slug}/index.html. */
function fi_shop_compile_product_page(array $prod, string $root = FASTILIE_ROOT): bool {
  if (!function_exists('fi_store_font_css')) {
    $sl = rtrim($root, '/') . '/shop/store-layout.php';
    if (!is_file($sl)) $sl = dirname(__DIR__, 2) . '/shop/store-layout.php';
    if (is_file($sl)) require_once $sl;
  }
  $slug = fi_shop_slug((string)($prod['slug'] ?? ''), 120);
  if ($slug === null) return false;
  if (($prod['status'] ?? '') !== 'published') {
    fi_shop_remove_product_page($slug, $root);
    return true;
  }

  $e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $baseUrl = '';
  $seoPages = [];
  if (function_exists('fi_seo_read')) {
    $seo = fi_seo_read($root);
    $baseUrl = rtrim((string)($seo['base_url'] ?? ''), '/');
    $seoPages = is_array($seo['pages'] ?? null) ? $seo['pages'] : [];
  }
  $prodBase = function_exists('fi_route_base') ? fi_route_base('product', $root) : 'product';
  $shopBaseUrl = function_exists('fi_route_path') ? fi_route_path('shop', '', $root) : '/shop';
  $prodUrlKey = fi_shop_product_url($slug, $root);
  $prodUrlRaw = '/' . $prodBase . '/' . $slug . '/';
  $pSeo = $seoPages[$prodUrlKey] ?? $seoPages[$prodUrlRaw] ?? $seoPages[rtrim($prodUrlRaw, '/')] ?? [];
  $pSeo = is_array($pSeo) ? $pSeo : [];

  $title = (string)($prod['title'] ?? '');
  $seoTitle = trim((string)($pSeo['title'] ?? '')) ?: $title;
  $desc = trim((string)($pSeo['description'] ?? '')) ?: trim(strip_tags((string)(($prod['excerpt'] ?? '') ?: mb_substr((string)($prod['description'] ?? ''), 0, 160))));
  $fullDesc = (string)($prod['description'] ?? '');
  $renderedDesc = function_exists('fi_render_safe_markdown') ? fi_render_safe_markdown($fullDesc) : nl2br($e($fullDesc));
  $price = (int)($prod['price'] ?? 0);
  $effPrice = (int)($prod['effective_price'] ?? $price);
  $image = (string)($prod['image'] ?? '');
  $ogImgUrl = trim((string)($pSeo['og_image'] ?? '')) ?: $image;
  $inStock = ($prod['type'] ?? 'simple') === 'digital' || !empty($prod['in_stock']);
  $canonical = trim((string)($pSeo['canonical'] ?? '')) ?: (($baseUrl !== '' ? $baseUrl : '') . $prodUrlKey);
  $robotsTag = !empty($pSeo['noindex']) ? '<meta name="robots" content="noindex,nofollow">' : '';
  $schemaJson = json_encode(fi_shop_build_product_schema($prod, $baseUrl, $root), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  $bcJson = json_encode(fi_shop_build_breadcrumb_schema($prod, $baseUrl, $root), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  $schemaTag = '<script type="application/ld+json">' . str_replace('</', '<\/', (string)$schemaJson) . '</script>'
    . "\n  " . '<script type="application/ld+json">' . str_replace('</', '<\/', (string)$bcJson) . '</script>';

  // Visual Breadcrumb HTML
  $catName = trim((string)($prod['category_name'] ?? ''));
  $catSlug = trim((string)($prod['category_slug'] ?? ''));
  $bcHtml = '<nav class="fi-bc" aria-label="مسیر صفحه"><a href="/">خانه</a><span>/</span><a href="' . $e($shopBaseUrl) . '">فروشگاه</a>';
  if ($catName !== '') {
    $bcHtml .= '<span>/</span><a href="' . $e($shopBaseUrl) . '?category=' . rawurlencode($catSlug !== '' ? $catSlug : $catName) . '">' . $e($catName) . '</a>';
  }
  $bcHtml .= '<span>/</span><span aria-current="page">' . $e($title) . '</span></nav>';

  // Related Products HTML (same category first, fallback latest published, up to 4)
  $relatedHtml = '';
  if (function_exists('fi_shop_products_list') && fi_db_is_sql($root)) {
    $relPool = fi_shop_products_list(['limit' => 24], true, $root);
    $sameCat = [];
    $others = [];
    foreach ($relPool as $rp) {
      if ((int)($rp['id'] ?? 0) === (int)($prod['id'] ?? 0) || (string)($rp['slug'] ?? '') === $slug) continue;
      if (!empty($prod['category_id']) && (int)($rp['category_id'] ?? 0) === (int)$prod['category_id']) $sameCat[] = $rp;
      else $others[] = $rp;
    }
    $relList = array_slice(array_merge($sameCat, $others), 0, 4);
    if ($relList) {
      $cards = '';
      foreach ($relList as $rp) {
        $rUrl = fi_shop_product_url((string)$rp['slug']);
        $rPr = (int)(!empty($rp['sale_price']) ? $rp['sale_price'] : ($rp['price'] ?? 0));
        $rImgSrc = !empty($rp['image']) ? (string)$rp['image'] : '/assets/placeholder.svg';
        $rImg = '<img src="' . $e($rImgSrc) . '" alt="' . $e($rp['title']) . '" loading="lazy">';
        $cards .= '<a class="fi-rel-card" href="' . $e($rUrl) . '">' . $rImg . '<b>' . $e($rp['title']) . '</b><span>' . number_format($rPr) . ' تومان</span></a>';
      }
      $relatedHtml = '<section class="fi-related-box"><h2 style="margin:0 0 14px;font-size:18px">محصولات مشابه</h2><div class="fi-rel-grid">' . $cards . '</div></section>';
    }
  }

  // Multi-image gallery thumbnails HTML (shared by both default SSR and custom product.html) | گالری چندتصویری محصول
  $galleryImgs = [];
  if ($image !== '') $galleryImgs[] = $image;
  if (!empty($prod['gallery']) && is_array($prod['gallery'])) {
    foreach ($prod['gallery'] as $gImg) {
      $gImg = trim((string)$gImg);
      if ($gImg !== '' && !in_array($gImg, $galleryImgs, true)) $galleryImgs[] = $gImg;
    }
  }
  $galleryHtml = '';
  if (count($galleryImgs) > 1) {
    $thumbs = '';
    foreach ($galleryImgs as $idx => $gUrl) {
      $act = $idx === 0 ? ' is-active' : '';
      $thumbs .= '<button type="button" class="fi-gallery-thumb' . $act . '" data-fi-gallery-thumb="' . $e($gUrl) . '" aria-label="تصویر ' . ($idx + 1) . '"><img src="' . $e($gUrl) . '" alt="" loading="lazy"></button>';
    }
    $galleryHtml = '<div class="fi-gallery-thumbs" data-fi-gallery>' . $thumbs . '</div>';
  }

  // Support custom user product.html (root) OR storage/modules/shop/product-template.html | پشتیبانی از قالب اختصاصی محصول
  $customTplPath = is_file(rtrim($root, '/') . '/product.html')
    ? (rtrim($root, '/') . '/product.html')
    : (rtrim($root, '/') . '/storage/modules/shop/product-template.html');
  $html = '';
  if (is_file($customTplPath)) {
    $tpl = (string)@file_get_contents($customTplPath);
    if ($tpl !== '' && !preg_match('/<\?(php|=)/i', $tpl)) {
      $html = str_replace(
        ['{{TITLE}}', '{{PRICE}}', '{{COMPARE_PRICE}}', '{{EXCERPT}}', '{{DESCRIPTION}}', '{{IMAGE}}', '{{GALLERY}}', '{{SLUG}}', '{{AVAILABILITY}}', '{{BREADCRUMB}}', '{{RELATED_PRODUCTS}}', '{{CATEGORY}}'],
        [
          $e($title),
          number_format($effPrice) . ' تومان',
          $effPrice < $price ? (number_format($price) . ' تومان') : '',
          $e($desc),
          $renderedDesc,
          $e($image),
          $galleryHtml,
          $e($slug),
          $inStock ? 'موجود' : 'ناموجود',
          $bcHtml,
          $relatedHtml,
          $e($catName),
        ],
        $tpl
      );
      if (stripos($html, '</head>') !== false) {
        if (trim((string)($pSeo['title'] ?? '')) !== '' && stripos($html, '</title>') !== false) {
          $html = preg_replace('#<title\b[^>]*>.*?</title>#is', '<title>' . $e($seoTitle) . '</title>', $html, 1) ?: $html;
        }
        $meta = "<meta name=\"description\" content=\"{$e($desc)}\">\n<meta property=\"og:type\" content=\"product\">\n<meta property=\"og:title\" content=\"{$e($seoTitle)}\">\n<meta property=\"og:description\" content=\"{$e($desc)}\">\n" . ($ogImgUrl !== '' ? "<meta property=\"og:image\" content=\"{$e($ogImgUrl)}\">\n" : '') . ($robotsTag !== '' ? "{$robotsTag}\n" : '') . ($canonical !== '' ? "<link rel=\"canonical\" href=\"{$e($canonical)}\">\n" : '') . $schemaTag . "\n";
        $html = preg_replace('#</head\s*>#i', $meta . '</head>', $html, 1) ?: $html;
      }
      if (stripos($html, '/assets/shop.js') === false && stripos($html, '</body>') !== false) {
        $html = preg_replace('#</body\s*>#i', "<script src=\"/assets/client.js\" defer=\"defer\"></script>\n<script src=\"/assets/shop.js\" defer=\"defer\"></script>\n<script src=\"/assets/shop-checkout.js\" defer=\"defer\"></script>\n<script src=\"/assets/storefront.js\" defer=\"defer\"></script>\n</body>", $html, 1) ?: $html;
      }
    }
  }

  if ($html === '') {
    $varOpts = '';
    if (($prod['type'] ?? '') === 'variable' && !empty($prod['variants'])) {
      $varOpts .= '<label class="fi-var-label">انتخاب متغیر:<select data-fi-shop="variants">';
      foreach ($prod['variants'] as $v) {
        $vPrice = (int)($v['effective_price'] ?? $v['price'] ?? 0);
        $dis = (int)($v['stock'] ?? 0) <= 0 ? ' disabled' : '';
        $varOpts .= '<option value="' . (int)$v['id'] . '"' . $dis . '>' . $e($v['title']) . ' — ' . number_format($vPrice) . ' تومان' . ($dis ? ' (ناموجود)' : '') . '</option>';
      }
      $varOpts .= '</select></label>';
    }
    $imgSrc = $image !== '' ? $image : '/assets/placeholder.svg';
    $imgTag = '<img class="fi-prod-img" data-fi-slot="product-image" src="' . $e($imgSrc) . '" alt="' . $e($title) . '">';
    $compareHtml = $effPrice < $price ? '<del class="fi-old-price">' . fi_store_fmt_price($price) . '</del> ' : '';
    $stockBadge = $inStock ? '<span class="fi-stock ok">موجود در انبار</span>' : '<span class="fi-stock out">ناموجود</span>';
    $canonicalTag = $canonical !== '' ? '<link rel="canonical" href="' . $e($canonical) . '">' : '';
    $ogImg = $ogImgUrl !== '' ? '<meta property="og:image" content="' . $e($ogImgUrl) . '">' : '';
    $specsHtml = '';
    $attrs = is_array($prod['attributes'] ?? null) ? $prod['attributes'] : [];
    if ($attrs || (int)($prod['weight_grams'] ?? 0) > 0) {
      $rowsHtml = '';
      foreach ($attrs as $a) {
        $rowsHtml .= '<tr><th style="width:35%;background:var(--st-alt);padding:8px 10px;border:1px solid var(--st-bd);text-align:right">' . $e($a['name'] ?? '') . '</th><td style="padding:8px 10px;border:1px solid var(--st-bd)">' . $e($a['value'] ?? '') . '</td></tr>';
      }
      if ((int)($prod['weight_grams'] ?? 0) > 0) {
        $rowsHtml .= '<tr><th style="width:35%;background:var(--st-alt);padding:8px 10px;border:1px solid var(--st-bd);text-align:right">وزن</th><td style="padding:8px 10px;border:1px solid var(--st-bd)">' . number_format((int)$prod['weight_grams']) . ' گرم</td></tr>';
      }
      $specsHtml = '<section class="fi-specs" style="grid-column:1/-1;border-top:1px solid var(--st-bd);padding-top:14px"><h2 style="margin:0 0 10px;font-size:16px">مشخصات فنی</h2><table style="width:100%;border-collapse:collapse;font-size:13px">' . $rowsHtml . '</table></section>';
    }

    
    $fontCssSsr = fi_store_font_css($root);
    $themeCssSsr = fi_store_theme_css($root);
    $stMtimeSsr = (int)@filemtime(rtrim($root, '/') . '/assets/storefront.css');
    $verSsr = rawurlencode(FASTILIE_VERSION) . ($stMtimeSsr > 0 ? ('-' . $stMtimeSsr) : '');
    $siteNameSsr = function_exists('fi_store_site_name') ? fi_store_site_name($root) : 'فروشگاه آنلاین';
    $headerHtmlSsr = function_exists('fi_store_header_html') ? fi_store_header_html('shop', $siteNameSsr, $root) : fi_store_utility_bar('shop', $siteNameSsr, $root);
    $footerHtmlSsr = function_exists('fi_store_footer_html') ? fi_store_footer_html($root) : (function_exists('fi_store_synced_footer_html') ? fi_store_synced_footer_html($root) : '');
    $offPctSsr = ($effPrice > 0 && $price > $effPrice) ? (int)round((1 - $effPrice / $price) * 100) : 0;
    $savingsHtml = $offPctSsr > 0 ? '<span class="st-badge sale">' . fi_store_fa_num($offPctSsr) . '٪ تخفیف</span>' : '';
    $effPriceFa = fi_store_fmt_price($effPrice);
    $priceSaveNote = ($effPrice > 0 && $price > $effPrice)
      ? '<div style="font-size:12px;color:var(--st-ok);font-weight:700">سود شما از این خرید: ' . $e(fi_store_fmt_price($price - $effPrice)) . '</div>'
      : '';
    $specsTabBtn = $specsHtml !== '' ? '<button type="button" class="fi-tab-btn" data-fi-tab="tabSpecs">مشخصات فنی</button>' : '';
    $specsTabPane = $specsHtml !== '' ? '<div id="tabSpecs" class="fi-tab-pane">' . $specsHtml . '</div>' : '';

    $html = <<<HTML
<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>{$e($seoTitle)}</title>
  <meta name="description" content="{$e($desc)}">
  <meta property="og:type" content="product">
  <meta property="og:title" content="{$e($seoTitle)}">
  <meta property="og:description" content="{$e($desc)}">
  {$ogImg}
  {$robotsTag}
  {$canonicalTag}
  {$schemaTag}
  <style id="fi-store-font-ssr">{$fontCssSsr}</style>
  <link rel="stylesheet" href="/assets/storefront.css?v={$verSsr}">
  <style id="fi-store-theme-ssr">{$themeCssSsr}</style>
</head>
<body>
  {$headerHtmlSsr}
  <main class="st-wrap">
    {$bcHtml}
    <div data-fi-banner="shop_product" style="margin-bottom:16px"></div>

    <article class="fi-prod-grid" data-fi-shop="product" data-fi-product-slug="{$e($slug)}">
      <div class="fi-prod-media">{$imgTag}{$galleryHtml}</div>

      <div class="fi-prod-info">
        <h1 data-fi-slot="product-title">{$e($title)}</h1>
        {$stockBadge}
        <p class="fi-prod-excerpt" data-fi-slot="product-excerpt">{$e($desc)}</p>
        {$varOpts}
      </div>

      <aside class="fi-buy-box" aria-label="خرید محصول">
        <div class="fi-price-wrap">
          <div class="fi-old-row">{$compareHtml}{$savingsHtml}</div>
          <div class="fi-price" data-fi-slot="product-price">{$e($effPriceFa)}</div>
          {$priceSaveNote}
        </div>
        <div class="fi-buy-row">
          <input type="number" data-fi-shop="qty" min="1" value="1" aria-label="تعداد">
          <button type="button" class="fi-buy-btn" data-fi-add-to-cart>افزودن به سبد خرید</button>
        </div>
        <div class="fi-trust">
          <div><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg><span>تضمین اصالت و کیفیت کالا</span></div>
          <div><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg><span>ارسال سریع به سراسر کشور</span></div>
          <div><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg><span>پرداخت امن آنلاین و پیگیری سفارش</span></div>
        </div>
      </aside>
    </article>

    <section class="fi-tabs-card">
      <div class="fi-tabs-nav" role="tablist">
        <button type="button" class="fi-tab-btn active" data-fi-tab="tabDesc">توضیحات کامل</button>
        {$specsTabBtn}
        <button type="button" class="fi-tab-btn" data-fi-tab="tabReviews">دیدگاه‌های خریداران</button>
      </div>
      <div id="tabDesc" class="fi-tab-pane active">
        <div class="fi-desc" data-fi-slot="product-description">{$renderedDesc}</div>
      </div>
      {$specsTabPane}
      <div id="tabReviews" class="fi-tab-pane">
        <div data-fi-reviews="product:{$e($slug)}"></div>
      </div>
    </section>

    {$relatedHtml}
  </main>

  <div class="fi-sticky-buy">
    <strong style="font-size:15px">{$e($effPriceFa)}</strong>
    <button type="button" class="st-btn pri" id="fiStickyBuyBtn">افزودن به سبد خرید</button>
  </div>

  {$footerHtmlSsr}
  <script src="/assets/client.js?v={$verSsr}" defer="defer"></script>
  <script src="/assets/shop.js?v={$verSsr}" defer="defer"></script>
  <script src="/assets/shop-checkout.js?v={$verSsr}" defer="defer"></script>
  <script src="/assets/storefront.js?v={$verSsr}" defer="defer"></script>
  <script src="/assets/router.js?v={$verSsr}" defer="defer"></script>
</body>
</html>
HTML;
  }

  $prodRootDir = rtrim($root, '/') . '/' . $prodBase;
  $dir = $prodRootDir . '/' . $slug;
  if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
    return false;
  }
  if (!is_file($prodRootDir . '/.fastilie-generated')) {
    @file_put_contents($prodRootDir . '/.fastilie-generated', "Fastilie Shop Products
", LOCK_EX);
  }
  $target = $dir . '/index.html';
  $tmp = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
  if (function_exists('fi_registered_slots') && !empty(fi_registered_slots()) && function_exists('fi_render_registered_slots')) {
    $html = fi_render_registered_slots($html, ['type' => 'product', 'product' => $p ?? []]);
  }
  if (@file_put_contents($tmp, $html, LOCK_EX) === false || !@rename($tmp, $target)) {
    @unlink($tmp);
    return false;
  }
  @chmod($target, 0644);
  return true;
}

/** Compile static SEO pages for all published products. */
function fi_shop_compile_all_products(string $root = FASTILIE_ROOT): int {
  if (!fi_db_is_sql($root)) return 0;
  $prods = function_exists('fi_shop_products_list_all')
    ? fi_shop_products_list_all(true, $root)
    : fi_shop_products_list(['limit' => 100], true, $root);
  $n = 0;
  foreach ($prods as $p) {
    if (fi_shop_compile_product_page($p, $root)) $n++;
  }
  fi_shop_bake_site_latest_slots($root);
  return $n;
}

/**
 * Recompile up to $maxSiblings published sibling product pages so their «محصولات مشابه» section stays fresh.
 * بازسازی خودکار صفحات محصولات هم‌دسته و جدید پس از انتشار/حذف محصول برای به‌روز ماندن محصولات مشابه
 */
function fi_shop_recompile_related_siblings(array $prod, string $root = FASTILIE_ROOT, int $maxSiblings = 8): int {
  if (!fi_db_is_sql($root) || !function_exists('fi_shop_products_list')) return 0;
  $pool = fi_shop_products_list(['limit' => 24], true, $root);
  $selfId = (int)($prod['id'] ?? 0);
  $selfSlug = (string)($prod['slug'] ?? '');
  $catId = (int)($prod['category_id'] ?? 0);
  $sameCat = [];
  $others = [];
  foreach ($pool as $p) {
    if (($selfId > 0 && (int)($p['id'] ?? 0) === $selfId) || ($selfSlug !== '' && (string)($p['slug'] ?? '') === $selfSlug)) continue;
    if ($catId > 0 && (int)($p['category_id'] ?? 0) === $catId) $sameCat[] = $p;
    else $others[] = $p;
  }
  $targets = array_slice(array_merge($sameCat, $others), 0, max(1, $maxSiblings));
  $n = 0;
  foreach ($targets as $t) {
    $full = function_exists('fi_shop_product_find') ? fi_shop_product_find((int)$t['id'], false, $root) : $t;
    if (is_array($full) && fi_shop_compile_product_page($full, $root)) $n++;
  }
  return $n;
}


/** Format a Toman amount cleanly for Persian storefront cards. */
function fi_shop_format_price_label(int $amount): string {
  return number_format(max(0, $amount)) . ' تومان';
}

/**
 * Populate one product card DOMElement from a template element (for data-fi-shop="latest" custom themes).
 * Supported data-fi-slot attributes: product-title, product-excerpt, product-category, product-price,
 * product-compare-price, product-stock, product-link, product-image.
 */
function fi_shop_populate_card(DOMDocument $dom, DOMXPath $xp, DOMElement $cardTpl, array $prod, string $root = FASTILIE_ROOT): ?DOMElement {
  $slug = trim((string)($prod['slug'] ?? ''));
  if ($slug === '') return null;
  $url = fi_shop_product_url($slug, $root);
  $card = $cardTpl->cloneNode(true);
  if (!$card instanceof DOMElement) return null;
  $card->removeAttribute('data-fi-template');
  if (strtolower($card->tagName) === 'a') $card->setAttribute('href', $url);

  $price = (int)($prod['price'] ?? 0);
  $effPrice = (int)($prod['effective_price'] ?? $price);
  $onSale = $effPrice > 0 && $price > $effPrice;
  $isDigital = (($prod['type'] ?? 'simple') === 'digital');
  $inStock = $isDigital || !empty($prod['in_stock']) || (int)($prod['stock'] ?? 0) > 0;
  $stockLabel = $isDigital ? 'دانلود فوری' : ($inStock ? 'موجود' : 'ناموجود');
  $catLabel = trim((string)($prod['category_name'] ?? ''));
  $imgSrc = trim((string)($prod['image'] ?? ''));

  foreach ($xp->query('.//*[@data-fi-slot]', $card) ?: [] as $sub) {
    if (!$sub instanceof DOMElement) continue;
    $sn = (string)$sub->getAttribute('data-fi-slot');
    if ($sn === 'product-title') $sub->textContent = (string)($prod['title'] ?? '');
    elseif ($sn === 'product-excerpt') $sub->textContent = (string)($prod['excerpt'] ?? '');
    elseif ($sn === 'product-category') {
      if ($catLabel === '') $sub->parentNode?->removeChild($sub);
      else $sub->textContent = $catLabel;
    }
    elseif ($sn === 'product-price') $sub->textContent = fi_shop_format_price_label($effPrice);
    elseif ($sn === 'product-compare-price') {
      if (!$onSale) $sub->parentNode?->removeChild($sub);
      else $sub->textContent = fi_shop_format_price_label($price);
    }
    elseif ($sn === 'product-stock') $sub->textContent = $stockLabel;
    elseif ($sn === 'product-link') $sub->setAttribute('href', $url);
    elseif ($sn === 'product-image') {
      if ($imgSrc === '') {
        if (strtolower($sub->tagName) === 'img') $sub->setAttribute('src', '/assets/placeholder.svg');
      } elseif (strtolower($sub->tagName) === 'img') {
        $sub->setAttribute('src', $imgSrc);
        $sub->setAttribute('alt', (string)($prod['title'] ?? ''));
      } else {
        while ($sub->firstChild) $sub->removeChild($sub->firstChild);
        $img = $dom->createElement('img');
        $img->setAttribute('src', $imgSrc);
        $img->setAttribute('alt', (string)($prod['title'] ?? ''));
        $sub->appendChild($img);
      }
    }
  }
  return $card;
}

/**
 * Surgically bake <... data-fi-shop="latest" data-fi-limit="4" data-fi-category="optional-slug"> slots
 * inside site HTML pages (e.g. index.html). Preserves an inert <template data-fi-template="product-card" hidden>
 * inside the slot so repeated rebuilds stay 100% idempotent.
 */
function fi_shop_bake_latest_html(string $html, array $publishedProducts, string $root = FASTILIE_ROOT): ?string {
  if (!str_contains($html, 'data-fi-shop') || !class_exists(DOMDocument::class)) return null;
  $prev = libxml_use_internal_errors(true);
  $dom = new DOMDocument('1.0', 'UTF-8');
  $wrapped = '<!doctype html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>';
  $loaded = $dom->loadHTML('<?xml encoding="utf-8" ?>' . $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
  libxml_clear_errors();
  libxml_use_internal_errors($prev);
  if (!$loaded) return null;

  $xp = new DOMXPath($dom);
  $slots = $xp->query('//*[@data-fi-shop="latest"]');
  if (!$slots || $slots->length === 0) return null;

  $outHtml = $html;
  $changed = false;

  foreach ($slots as $slotEl) {
    if (!$slotEl instanceof DOMElement) continue;
    $limit = max(1, min(24, (int)($slotEl->getAttribute('data-fi-limit') ?: 4)));
    $catFilter = strtolower(trim((string)$slotEl->getAttribute('data-fi-category')));

    $tplNodes = $xp->query('.//template[@data-fi-template="product-card"]', $slotEl);
    $cardTpl = null;
    if ($tplNodes && $tplNodes->length > 0 && $tplNodes->item(0) instanceof DOMElement) {
      $tplEl = $tplNodes->item(0);
      foreach ($tplEl->childNodes as $cn) {
        if ($cn instanceof DOMElement) { $cardTpl = $cn->cloneNode(true); break; }
      }
    }
    if (!$cardTpl instanceof DOMElement) {
      $directTpl = $xp->query('.//*[@data-fi-template="product-card"]', $slotEl);
      if ($directTpl && $directTpl->length > 0 && $directTpl->item(0) instanceof DOMElement) {
        $cardTpl = $directTpl->item(0)->cloneNode(true);
      }
    }
    if (!$cardTpl instanceof DOMElement) continue;

    $filtered = $publishedProducts;
    if ($catFilter !== '') {
      $filtered = array_values(array_filter($publishedProducts, static fn($p): bool =>
        strtolower(trim((string)($p['category_slug'] ?? ''))) === $catFilter
        || strtolower(trim((string)($p['category_name'] ?? ''))) === $catFilter
      ));
    }
    $slice = array_slice($filtered, 0, $limit);

    $tplFrag = $dom->createElement('template');
    $tplFrag->setAttribute('data-fi-template', 'product-card');
    $tplFrag->setAttribute('hidden', '');
    $tplFrag->appendChild($cardTpl->cloneNode(true));

    $renderedInner = $dom->saveHTML($tplFrag);
    foreach ($slice as $prod) {
      $card = fi_shop_populate_card($dom, $xp, $cardTpl, $prod, $root);
      if ($card instanceof DOMElement) {
        $renderedInner .= "\n" . $dom->saveHTML($card);
      }
    }

    // Surgical regex replacement of inner HTML of this data-fi-shop="latest" element
    $tag = preg_quote($slotEl->tagName, '#');
    $pattern = '#(<' . $tag . '\b[^>]*\bdata-fi-shop\s*=\s*["\']latest["\'][^>]*>).*?(</' . $tag . '>)#is';
    $replaced = preg_replace_callback($pattern, static fn($m): string => $m[1] . "\n" . $renderedInner . "\n" . $m[2], $outHtml, 1);
    if (is_string($replaced) && $replaced !== $outHtml) {
      $outHtml = $replaced;
      $changed = true;
    }
  }

  return $changed ? $outHtml : null;
}

/** Re-bake all root *.html files containing data-fi-shop="latest" with current published products. */
function fi_shop_bake_site_latest_slots(string $root = FASTILIE_ROOT): int {
  if (!fi_db_is_sql($root) || !function_exists('fi_shop_products_list') || !class_exists(DOMDocument::class)) return 0;
  $htmlFiles = glob(rtrim($root, '/') . '/*.html') ?: [];
  if (empty($htmlFiles)) return 0;
  $targets = [];
  foreach ($htmlFiles as $hf) {
    $bn = basename($hf);
    if ($bn === 'blog.html' || $bn === 'post.html') continue;
    $raw = (string)@file_get_contents($hf);
    if ($raw !== '' && str_contains($raw, 'data-fi-shop')) {
      $targets[$hf] = $raw;
    }
  }
  if (empty($targets)) return 0;
  $prods = fi_shop_products_list(['limit' => 24, 'sort' => 'newest'], true, $root);
  $baked = 0;
  foreach ($targets as $hf => $raw) {
    $next = fi_shop_bake_latest_html($raw, $prods, $root);
    if ($next !== null && $next !== $raw) {
      $tmp = $hf . '.' . bin2hex(random_bytes(4)) . '.tmp';
      if (@file_put_contents($tmp, $next, LOCK_EX) !== false && @rename($tmp, $hf)) {
        @chmod($hf, 0644);
        $baked++;
      } else {
        @unlink($tmp);
      }
    }
  }
  return $baked;
}
