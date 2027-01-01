<?php
declare(strict_types=1);

/**
 * WooCommerce -> Fastilie Shop, Users & Reviews Importer.
 * Handles: product_categories, product_tags, product_brands, products (+variations),
 * coupons, customers, orders, reviews.
 */

function fi_wpm_need_mod(string $mod, array $files, string $root): bool {
  if (function_exists('fi_module_enabled') && !fi_module_enabled($mod, $root)) return false;
  $base = rtrim(FASTILIE_ROOT, '/') . '/modules/' . $mod . '/';
  foreach ($files as $f) { if (is_file($base . $f)) require_once $base . $f; }
  return true;
}
if (!function_exists('fi_seo_save_page') && is_file(FASTILIE_ROOT . '/seo-manager.php')) {
  require_once FASTILIE_ROOT . '/seo-manager.php';
}

function fi_wpm_to_int_price(mixed $raw): int {
  if ($raw === null || $raw === '') { return 0; }
  $num = (float)str_replace([',', ' '], '', (string)$raw);
  return max(0, (int)round($num));
}

function fi_wpm_import_product_taxonomy(string $entityType, array $item, array &$job, string $root = FASTILIE_ROOT): array {
  if (!fi_wpm_need_mod('shop', ['shop-core.php', 'products-core.php', 'coupons-shipping.php', 'orders-core.php'], $root)) return ['status' => 'skipped', 'warning' => 'ماژول فروشگاه غیرفعال است.'];
  $wpId = trim((string)($item['id'] ?? ''));
  $name = trim((string)($item['name'] ?? ''));
  $slug = trim((string)($item['slug'] ?? ''));
  $siteHash = (string)($job['site_hash'] ?? '');
  $policy = (string)($job['options']['conflict_policy'] ?? 'skip');

  if ($wpId === '' || $name === '') { return ['status' => 'failed', 'error' => 'شناسه یا نام دسته‌بندی/برچسب خالی است.']; }
  $existing = fi_wpm_map_get($siteHash, $entityType, $wpId, $root);
  if ($existing !== null && $policy === 'skip') { return ['status' => 'skipped', 'fastilie_id' => $existing['fastilie_id']]; }

  if ($entityType === 'product_categories' && function_exists('fi_shop_pdo') && fi_shop_pdo($root) !== null) {
    $parentId = 0;
    if (!empty($item['parent_id'])) {
      $pMap = fi_wpm_map_get($siteHash, 'product_categories', (string)$item['parent_id'], $root);
      if ($pMap !== null) { $parentId = (int)$pMap['fastilie_id']; }
    }
    $imgUrl = fi_wpm_resolve_media_url($siteHash, $item['image_id'] ?? '', $root);
    $res = fi_shop_category_save([
      'id' => $existing !== null ? (int)$existing['fastilie_id'] : 0,
      'name' => $name,
      'slug' => $slug,
      'parent_id' => $parentId,
      'description' => fi_wpm_sanitize_html((string)($item['description'] ?? '')),
      'image' => $imgUrl,
    ], $root);
    if (empty($res['ok'])) {
      return ['status' => 'failed', 'error' => (string)($res['error'] ?? 'خطا در ذخیره دسته‌بندی محصول')];
    }
    $fid = (string)($res['id'] ?? ($res['category']['id'] ?? ($existing['fastilie_id'] ?? '')));
    $catSlug = (string)($res['slug'] ?? ($res['category']['slug'] ?? $slug));
    fi_wpm_map_set($siteHash, $entityType, $wpId, $fid, ['name' => $name, 'slug' => $catSlug], $root);
    return ['status' => $existing !== null ? 'updated' : 'created', 'fastilie_id' => $fid];
  }

  // Store product_tags, product_brands (or categories in JSON-only mode) in mapping store
  $fid = $existing !== null ? (string)$existing['fastilie_id'] : ($entityType . '_' . $wpId);
  fi_wpm_map_set($siteHash, $entityType, $wpId, $fid, [
    'name' => $name,
    'slug' => $slug,
    'description' => strip_tags((string)($item['description'] ?? '')),
  ], $root);
  return ['status' => $existing !== null ? 'updated' : 'created', 'fastilie_id' => $fid];
}

function fi_wpm_product_matches_filters(array $item, array $options): bool {
  if (!empty($options['published_products_only'])) {
    $rawStatus = strtolower(trim((string)($item['status'] ?? 'publish')));
    if ($rawStatus !== 'publish' && $rawStatus !== 'published') {
      return false;
    }
  }
  $rawCats = $options['product_category_ids'] ?? [];
  if (is_array($rawCats) && $rawCats) {
    $allowed = [];
    foreach ($rawCats as $c) {
      $s = trim((string)$c);
      if ($s !== '') $allowed[$s] = true;
    }
    if ($allowed) {
      $itemCats = is_array($item['category_ids'] ?? null) ? $item['category_ids'] : [];
      $matched = false;
      foreach ($itemCats as $ic) {
        if (isset($allowed[trim((string)$ic)])) {
          $matched = true;
          break;
        }
      }
      if (!$matched) return false;
    }
  }
  return true;
}

function fi_wpm_import_product(array $item, array &$job, string $root = FASTILIE_ROOT): array {
  if (!fi_wpm_need_mod('shop', ['shop-core.php', 'products-core.php', 'coupons-shipping.php', 'orders-core.php'], $root)) return ['status' => 'skipped', 'warning' => 'ماژول فروشگاه غیرفعال است.'];
  $wpId = trim((string)($item['id'] ?? ''));
  $title = trim((string)($item['title'] ?? ''));
  $siteHash = (string)($job['site_hash'] ?? '');
  $policy = (string)($job['options']['conflict_policy'] ?? 'skip');

  if ($wpId === '' || $title === '') { return ['status' => 'failed', 'error' => 'شناسه یا عنوان محصول خالی است.']; }
  $existing = fi_wpm_map_get($siteHash, 'products', $wpId, $root);
  if ($existing !== null && $policy === 'skip') { return ['status' => 'skipped', 'fastilie_id' => $existing['fastilie_id']]; }
  if (!fi_wpm_product_matches_filters($item, is_array($job['options'] ?? null) ? $job['options'] : [])) {
    return ['status' => 'skipped', 'reason' => 'filtered'];
  }
  if (!function_exists('fi_shop_pdo') || fi_shop_pdo($root) === null) {
    return ['status' => 'failed', 'error' => 'ماژول فروشگاه برای ثبت محصولات به دیتابیس SQLite یا MySQL نیاز دارد.'];
  }

  $urlMap = is_array($job['url_map'] ?? null) ? $job['url_map'] : [];
  $linkMap = is_array($job['link_map'] ?? null) ? $job['link_map'] : [];
  $srcSite = (string)($job['site_url'] ?? '');
  $rwCount = 0;
  $desc = fi_wpm_rewrite_media_urls(fi_wpm_sanitize_html((string)($item['description'] ?? '')), $urlMap);
  $shortDesc = fi_wpm_rewrite_media_urls(fi_wpm_sanitize_html((string)($item['short_description'] ?? '')), $urlMap);
  if (function_exists('fi_wpm_rewrite_internal_links')) {
    $desc = fi_wpm_rewrite_internal_links($desc, $linkMap, $srcSite, $rwCount);
    $shortDesc = fi_wpm_rewrite_internal_links($shortDesc, $linkMap, $srcSite, $rwCount);
    if ($rwCount > 0) { $job['rewritten_links_count'] = (int)($job['rewritten_links_count'] ?? 0) + $rwCount; }
  }

  $catId = 0;
  if (!empty($item['category_ids']) && is_array($item['category_ids'])) {
    foreach ($item['category_ids'] as $cid) {
      $cm = fi_wpm_map_get($siteHash, 'product_categories', (string)$cid, $root);
      if ($cm !== null && ctype_digit((string)$cm['fastilie_id'])) {
        $catId = (int)$cm['fastilie_id'];
        break;
      }
    }
  }

  $mainImg = fi_wpm_resolve_media_url($siteHash, $item['featured_media_id'] ?? '', $root);
  $gallery = [];
  if (!empty($item['gallery_media_ids']) && is_array($item['gallery_media_ids'])) {
    foreach ($item['gallery_media_ids'] as $gid) {
      $u = fi_wpm_resolve_media_url($siteHash, $gid, $root);
      if ($u !== '' && $u !== $mainImg) { $gallery[] = $u; }
    }
  }

  $rawType = strtolower(trim((string)($item['type'] ?? 'simple')));
  $isDigital = in_array($rawType, ['digital', 'downloadable', 'virtual'], true) || !empty($item['downloadable']) || !empty($item['is_downloadable']);
  $type = $rawType === 'variable' ? 'variable' : ($isDigital ? 'digital' : 'simple');
  $rawStatus = strtolower(trim((string)($item['status'] ?? 'publish')));
  $status = ($rawStatus === 'publish' || $rawStatus === 'published') ? 'published' : 'draft';

  $variants = [];
  if ($type === 'variable' && !empty($item['variations']) && is_array($item['variations'])) {
    foreach ($item['variations'] as $v) {
      if (!is_array($v)) { continue; }
      $vAttrs = is_array($v['attributes'] ?? null) ? $v['attributes'] : [];
      $vTitleParts = [];
      foreach ($vAttrs as $ak => $av) { $vTitleParts[] = trim((string)$av) !== '' ? trim((string)$av) : trim((string)$ak); }
      $vTitle = $vTitleParts ? implode(' / ', $vTitleParts) : ('متغیر #' . (string)($v['id'] ?? '1'));
      $vPrice = fi_wpm_convert_price($v['regular_price'] ?? 0, $job);
      $vSale = fi_wpm_convert_price($v['sale_price'] ?? 0, $job);
      $variants[] = [
        'title' => $vTitle,
        'sku' => trim((string)($v['sku'] ?? '')),
        'price' => $vPrice,
        'sale_price' => ($vSale > 0 && $vSale < $vPrice) ? $vSale : 0,
        'stock' => max(0, (int)($v['stock_qty'] ?? 0)),
        'attributes' => $vAttrs,
      ];
    }
  }

  $price = fi_wpm_convert_price($item['regular_price'] ?? 0, $job);
  $sale = fi_wpm_convert_price($item['sale_price'] ?? 0, $job);
  if ($price === 0 && $variants) { $price = (int)$variants[0]['price']; }

  $attrs = [];
  $seenSpec = [];
  $pushSpec = static function (string $k, string $v, bool $filt = true) use (&$attrs, &$seenSpec): void {
    $nk = fi_wpm_sanitize_plain($k, 64);
    $nv = fi_wpm_sanitize_plain($v, 120);
    if ($nk === '' || $nv === '' || isset($seenSpec[$nk])) return;
    $seenSpec[$nk] = true;
    $attrs[] = ['name' => $nk, 'value' => $nv, 'filterable' => $filt];
  };
  foreach (['specs', 'attributes'] as $ak) {
    if (!empty($item[$ak]) && is_array($item[$ak])) {
      foreach ($item[$ak] as $sk => $sv) {
        if (is_array($sv) && isset($sv['name'])) {
          $val = is_array($sv['value'] ?? null) ? implode('، ', array_map('strval', $sv['value'])) : (string)($sv['value'] ?? '');
          $pushSpec((string)$sv['name'], $val, !array_key_exists('filterable', $sv) || (bool)$sv['filterable']);
        } elseif (is_string($sk) && $sk !== '') {
          $val = is_array($sv) ? implode('، ', array_map('strval', $sv)) : (string)$sv;
          $pushSpec($sk, $val, true);
        }
      }
    }
  }
  if (!empty($item['brand_ids']) && is_array($item['brand_ids'])) {
    $brandNames = [];
    foreach ($item['brand_ids'] as $bid) {
      $bm = fi_wpm_map_get($siteHash, 'product_brands', (string)$bid, $root);
      if ($bm !== null && !empty($bm['extra']['name'])) { $brandNames[] = (string)$bm['extra']['name']; }
    }
    if ($brandNames) { $pushSpec('برند', implode('، ', $brandNames), true); }
  }

  $weightGrams = 0;
  if (isset($item['weight']) && is_numeric($item['weight'])) {
    $w = (float)$item['weight'];
    $weightGrams = $w < 50 ? (int)round($w * 1000) : (int)round($w);
  }

  $res = fi_shop_product_save([
    'id' => $existing !== null ? (int)$existing['fastilie_id'] : 0,
    'title' => $title,
    'slug' => trim((string)($item['slug'] ?? '')),
    'type' => $type,
    'status' => $status,
    'price' => $price,
    'sale_price' => ($sale > 0 && $sale < $price) ? $sale : 0,
    'stock' => max(0, (int)($item['stock_qty'] ?? 0)),
    'manage_stock' => !empty($item['manage_stock']),
    'category_id' => $catId,
    'sku' => trim((string)($item['sku'] ?? '')),
    'excerpt' => strip_tags($shortDesc),
    'description' => $desc,
    'image' => $mainImg,
    'gallery' => $gallery,
    'weight_grams' => $weightGrams,
    'attributes' => $attrs,
    'variants' => $variants,
  ], $root);

  if (empty($res['ok'])) { return ['status' => 'failed', 'error' => (string)($res['error'] ?? 'خطا در ذخیره محصول')]; }

  $prod = $res['product'] ?? [];
  $fid = (string)($prod['id'] ?? '');
  $finalSlug = (string)($prod['slug'] ?? ($item['slug'] ?? ''));

  if (!empty($item['seo']) && is_array($item['seo']) && $finalSlug !== '' && function_exists('fi_seo_save_page')) {
    $seo = $item['seo'];
    fi_seo_save_page('/product/' . $finalSlug . '/', [
      'title' => (string)($seo['title'] ?? $title),
      'description' => (string)($seo['description'] ?? ''),
      'canonical' => (string)($seo['canonical'] ?? ''),
      'og_image' => (string)($seo['og_image'] ?? $mainImg),
      'noindex' => !empty($seo['noindex']),
    ], $root, true);
    if (is_array($prod) && function_exists('fi_shop_compile_product_page')) {
      fi_shop_compile_product_page($prod, $root);
    }
  }

  fi_wpm_map_set($siteHash, 'products', $wpId, $fid, ['slug' => $finalSlug], $root);
  return ['status' => $existing !== null ? 'updated' : 'created', 'fastilie_id' => $fid];
}

function fi_wpm_import_coupon(array $item, array &$job, string $root = FASTILIE_ROOT): array {
  if (!fi_wpm_need_mod('shop', ['shop-core.php', 'products-core.php', 'coupons-shipping.php', 'orders-core.php'], $root)) return ['status' => 'skipped', 'warning' => 'ماژول فروشگاه غیرفعال است.'];
  $wpId = trim((string)($item['id'] ?? ''));
  $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string)($item['code'] ?? '')));
  $siteHash = (string)($job['site_hash'] ?? '');
  $policy = (string)($job['options']['conflict_policy'] ?? 'skip');

  if ($wpId === '' || strlen($code) < 3) {
    return ['status' => 'failed', 'error' => 'کد تخفیف نامعتبر یا کوتاه‌تر از ۳ کاراکتر است.'];
  }
  $existing = fi_wpm_map_get($siteHash, 'coupons', $wpId, $root);
  if ($existing !== null && $policy === 'skip') { return ['status' => 'skipped', 'fastilie_id' => $existing['fastilie_id']]; }
  if (!function_exists('fi_shop_pdo') || fi_shop_pdo($root) === null) {
    return ['status' => 'failed', 'error' => 'ذخیره کد تخفیف نیازمند دیتابیس SQL است.'];
  }

  $kind = strtolower((string)($item['discount_type'] ?? 'fixed')) === 'percent' ? 'percent' : 'fixed';
  $couponAmt = $kind === 'percent' ? fi_wpm_to_int_price($item['amount'] ?? 0) : fi_wpm_convert_price($item['amount'] ?? 0, $job);
  $maxDiscVal = (isset($item['max_discount']) && (float)$item['max_discount'] > 0) ? fi_wpm_convert_price($item['max_discount'], $job) : null;
  $res = fi_shop_coupon_save([
    'id' => $existing !== null ? (int)$existing['fastilie_id'] : 0,
    'code' => $code,
    'kind' => $kind,
    'amount' => max(1, $couponAmt),
    'min_order' => fi_wpm_convert_price($item['min_spend'] ?? 0, $job),
    'max_discount' => $maxDiscVal,
    'max_uses' => max(0, (int)($item['usage_limit'] ?? 0)),
    'used_count' => max(0, (int)($item['usage_count'] ?? ($item['used_count'] ?? 0))),
    'expires_at' => trim((string)($item['expiry_date'] ?? '')),
    'status' => 'active',
  ], $root);

  if (empty($res['ok'])) { return ['status' => 'failed', 'error' => (string)($res['error'] ?? 'خطا در ذخیره کد تخفیف')]; }
  $fid = (string)($res['id'] ?? ($res['coupon']['id'] ?? ''));
  fi_wpm_map_set($siteHash, 'coupons', $wpId, $fid, ['code' => $code], $root);
  return ['status' => $existing !== null ? 'updated' : 'created', 'fastilie_id' => $fid];
}

function fi_wpm_import_customer(array $item, array &$job, string $root = FASTILIE_ROOT): array {
  if (!fi_wpm_need_mod('users', ['users-core.php'], $root)) return ['status' => 'skipped', 'warning' => 'ماژول کاربران غیرفعال است.'];
  $wpId = trim((string)($item['id'] ?? ''));
  $email = strtolower(trim((string)($item['email'] ?? '')));
  $rawPhone = trim((string)($item['mobile_normalized'] ?? ($item['phone'] ?? ($item['billing']['phone'] ?? ''))));
  $phone = fi_wpm_normalize_iran_mobile($rawPhone);
  $name = trim(((string)($item['first_name'] ?? '')) . ' ' . ((string)($item['last_name'] ?? '')));
  if ($name === '') { $name = $email !== '' ? explode('@', $email)[0] : ('مشتری ' . $wpId); }
  $siteHash = (string)($job['site_hash'] ?? '');
  $policy = (string)($job['options']['conflict_policy'] ?? 'skip');

  if ($wpId === '' || ($email === '' && $phone === '')) {
    return ['status' => 'failed', 'error' => 'مشتری فاقد ایمیل و شماره تماس معتبر است.'];
  }
  $existing = fi_wpm_map_get($siteHash, 'customers', $wpId, $root);
  if ($existing !== null && $policy === 'skip') { return ['status' => 'skipped', 'fastilie_id' => $existing['fastilie_id']]; }

  $found = $email !== '' ? fi_users_find_by_identifier($email, $root) : null;
  if ($found === null && $phone !== '') { $found = fi_users_find_by_identifier($phone, $root); }

  $meta = [
    'password_reset_required' => '1',
    'wp_source_id' => $wpId,
    'wp_billing' => json_encode($item['billing'] ?? [], JSON_UNESCAPED_UNICODE) ?: '{}',
    'wp_shipping' => json_encode($item['shipping'] ?? [], JSON_UNESCAPED_UNICODE) ?: '{}',
  ];

  if (is_array($found) && !empty($found['id'])) {
    $uid = (string)$found['id'];
    if ($policy === 'update' && function_exists('fi_users_update_profile')) {
      $updData = ['name' => $name, 'meta' => $meta];
      if ($phone !== '') { $updData['mobile'] = $phone; }
      fi_users_update_profile($uid, $updData, $root);
    } elseif ($phone !== '' && empty($found['mobile']) && function_exists('fi_users_update_profile')) {
      fi_users_update_profile($uid, ['mobile' => $phone, 'meta' => $meta], $root);
    }
    fi_wpm_map_set($siteHash, 'customers', $wpId, $uid, ['email' => $email], $root);
    return ['status' => $policy === 'update' ? 'updated' : 'skipped', 'fastilie_id' => $uid];
  }

  // Random unusable strong password so account stays locked until OTP/reset
  $randomPass = bin2hex(random_bytes(16)) . 'Aa1!';
  $reg = fi_users_register([
    'name' => $name,
    'email' => $email,
    'mobile' => $phone,
    'password' => $randomPass,
    'meta' => $meta,
  ], $root);
  if (empty($reg['ok'])) { return ['status' => 'failed', 'error' => (string)($reg['message'] ?? 'خطا در ثبت مشتری')]; }
  $uid = (string)($reg['user']['id'] ?? '');
  $job['password_reset_customers'] = (int)($job['password_reset_customers'] ?? 0) + 1;
  fi_wpm_map_set($siteHash, 'customers', $wpId, $uid, ['email' => $email], $root);
  return ['status' => 'created', 'fastilie_id' => $uid];
}

function fi_wpm_import_order(array $item, array &$job, string $root = FASTILIE_ROOT): array {
  if (!fi_wpm_need_mod('shop', ['shop-core.php', 'products-core.php', 'coupons-shipping.php', 'orders-core.php'], $root)) return ['status' => 'skipped', 'warning' => 'ماژول فروشگاه غیرفعال است.'];
  $wpId = trim((string)($item['id'] ?? ''));
  $siteHash = (string)($job['site_hash'] ?? '');
  $policy = (string)($job['options']['conflict_policy'] ?? 'skip');

  if ($wpId === '') { return ['status' => 'failed', 'error' => 'شناسه سفارش خالی است.']; }
  $existing = fi_wpm_map_get($siteHash, 'orders', $wpId, $root);
  if ($existing !== null && $policy === 'skip') { return ['status' => 'skipped', 'fastilie_id' => $existing['fastilie_id']]; }
  if (!function_exists('fi_shop_orders_pdo')) {
    return ['status' => 'failed', 'error' => 'ماژول سفارش‌های فروشگاه در دسترس نیست.'];
  }
  $pdo = fi_shop_orders_pdo($root);
  if ($pdo === null) { return ['status' => 'failed', 'error' => 'ثبت سفارش‌ها نیازمند دیتابیس SQLite یا MySQL است.']; }

  $statusMap = [
    'pending' => 'pending_payment', 'on-hold' => 'pending_payment',
    'processing' => 'processing', 'completed' => 'completed',
    'cancelled' => 'cancelled', 'failed' => 'cancelled', 'refunded' => 'cancelled',
  ];
  $rawSt = strtolower(trim((string)($item['status'] ?? 'pending')));
  $status = $statusMap[$rawSt] ?? 'pending_payment';

  $billing = is_array($item['billing'] ?? null) ? $item['billing'] : [];
  $shipping = is_array($item['shipping'] ?? null) ? $item['shipping'] : [];
  $custName = trim(((string)($billing['first_name'] ?? '')) . ' ' . ((string)($billing['last_name'] ?? '')));
  if ($custName === '') { $custName = (string)($item['customer_email'] ?? ('مشتری سفارش #' . $wpId)); }
  $custEmail = trim((string)($item['customer_email'] ?? ($billing['email'] ?? '')));
  $custPhone = fi_wpm_normalize_iran_mobile((string)($item['mobile_normalized'] ?? ($billing['phone'] ?? '')));
  $rawProv = trim((string)($shipping['state'] ?? ($billing['state'] ?? '')));
  $shipProv = function_exists('fi_shop_normalize_province') ? fi_shop_normalize_province($rawProv) : $rawProv;
  $addr = trim(implode('، ', array_filter([
    $rawProv,
    (string)($shipping['city'] ?? ($billing['city'] ?? '')),
    (string)($shipping['address_1'] ?? ($billing['address_1'] ?? '')),
    (string)($shipping['address_2'] ?? ($billing['address_2'] ?? '')),
  ])));

  $userId = '';
  if (!empty($item['customer_id'])) {
    $cm = fi_wpm_map_get($siteHash, 'customers', (string)$item['customer_id'], $root);
    if ($cm !== null) { $userId = (string)$cm['fastilie_id']; }
  }

  $tOrders = fi_db_table('shop_orders', $root);
  $tItems = fi_db_table('shop_order_items', $root);
  $tVars = fi_db_table('shop_variants', $root);
  $now = (string)($item['created_at'] ?? gmdate('c'));
  $upd = (string)($item['updated_at'] ?? $now);
  $orderNum = 'WP-' . preg_replace('/[^A-Za-z0-9_-]/', '', (string)($item['order_number'] ?? $wpId));
  $subtotal = fi_wpm_convert_price($item['subtotal'] ?? 0, $job);
  $discount = fi_wpm_convert_price($item['discount_total'] ?? 0, $job);
  $shippingAmt = fi_wpm_convert_price($item['shipping_total'] ?? 0, $job);
  $taxAmt = fi_wpm_convert_price($item['tax_total'] ?? ($item['total_tax'] ?? 0), $job);
  $total = isset($item['total']) ? fi_wpm_convert_price($item['total'], $job) : max(0, $subtotal - $discount + $shippingAmt + $taxAmt);
  $shipTitle = mb_substr(trim((string)($item['shipping_method_title'] ?? '')), 0, 120) ?: 'انتقال از وردپرس';
  $rawCoupons = is_array($item['coupon_codes'] ?? null) ? $item['coupon_codes'] : (is_array($item['coupons'] ?? null) ? $item['coupons'] : []);
  $couponCode = strtoupper(trim((string)($rawCoupons[0] ?? ($item['coupon_code'] ?? ''))));
  $couponCode = mb_substr(preg_replace('/[^A-Z0-9_-]/', '', $couponCode) ?? '', 0, 32);
  $gateway = mb_substr(trim((string)($item['payment_method_title'] ?? 'wp_import')), 0, 60);
  $notes = is_array($item['notes'] ?? null) ? implode("\n", array_map('strval', $item['notes'])) : (string)($item['notes'] ?? '');

  $paySt = $rawSt === 'refunded' ? 'refunded' : (in_array($status, ['processing', 'completed'], true) ? 'paid' : 'pending');
  if ($existing !== null) {
    $oid = (int)$existing['fastilie_id'];
    $st = $pdo->prepare("UPDATE {$tOrders} SET order_status = :st, payment_status = :ps, customer_mobile = :cm, shipping_province = :sp, shipping_title = :sh, coupon_code = :cc, tax = :tx, subtotal = :sub, discount = :da, shipping_cost = :sc, total = :tot, updated_at = :ua WHERE id = :id");
    $st->execute([':st' => $status, ':ps' => $paySt, ':cm' => $custPhone, ':sp' => $shipProv, ':sh' => $shipTitle, ':cc' => $couponCode, ':tx' => $taxAmt, ':sub' => $subtotal, ':da' => $discount, ':sc' => $shippingAmt, ':tot' => $total, ':ua' => $upd, ':id' => $oid]);
    return ['status' => 'updated', 'fastilie_id' => (string)$oid];
  }

  $oid = (int)fi_db_transaction(static function (PDO $tx) use (
    $tOrders, $tItems, $tVars, &$orderNum, $userId, $custName, $custPhone, $custEmail, $shipProv, $addr,
    $shipping, $billing, $notes, $shipTitle, $shippingAmt, $couponCode, $discount, $subtotal, $taxAmt, $total,
    $gateway, $paySt, $status, $now, $upd, $item, $siteHash, $root, $job
  ): int {
    $chk = $tx->prepare("SELECT id FROM {$tOrders} WHERE order_number = :num LIMIT 1");
    $chk->execute([':num' => $orderNum]);
    if ($chk->fetchColumn() !== false) { $orderNum .= '-' . substr(bin2hex(random_bytes(3)), 0, 5); }
    $ins = $tx->prepare("INSERT INTO {$tOrders}
      (order_number, user_id, customer_name, customer_mobile, customer_email, shipping_province, shipping_address, postal_code, note,
       shipping_code, shipping_title, shipping_cost, coupon_code, discount, subtotal, tax, total, payment_method, payment_status,
       order_status, gateway_authority, gateway_ref_id, receipt_file, receipt_note, stock_deducted, created_at, updated_at, paid_at)
      VALUES
      (:num, :uid, :cn, :cm, :ce, :sp, :addr, :pc, :nt, 'wp_import', :sm, :sc, :cc, :da, :sub, :tx, :tot, :gw, :ps, :st, '', '', '', '', 0, :ca, :ua, :pa)");
    $ins->execute([
      ':num' => $orderNum, ':uid' => $userId, ':cn' => $custName, ':cm' => $custPhone, ':ce' => $custEmail,
      ':sp' => $shipProv, ':addr' => $addr, ':pc' => (string)($shipping['postcode'] ?? ($billing['postcode'] ?? '')), ':nt' => $notes,
      ':sm' => $shipTitle, ':sc' => $shippingAmt, ':cc' => $couponCode, ':da' => $discount, ':sub' => $subtotal, ':tx' => $taxAmt, ':tot' => $total,
      ':gw' => mb_substr($gateway, 0, 32), ':ps' => $paySt, ':st' => $status, ':ca' => $now, ':ua' => $upd,
      ':pa' => $paySt === 'paid' ? $now : '',
    ]);
    $newOid = (int)$tx->lastInsertId();
    if (!empty($item['line_items']) && is_array($item['line_items'])) {
      $insItem = $tx->prepare("INSERT INTO {$tItems} (order_id, product_id, variant_id, title, variant_title, sku, product_type, unit_price, qty, line_total)
        VALUES (:oid, :pid, :vid, :ti, :vt, :sku, :pt, :up, :qty, :lt)");
      $vBySku = $tx->prepare("SELECT id, title FROM {$tVars} WHERE product_id = :pid AND sku = :sku LIMIT 1");
      $vAll = $tx->prepare("SELECT id, title FROM {$tVars} WHERE product_id = :pid");
      foreach ($item['line_items'] as $li) {
        if (!is_array($li)) { continue; }
        $pid = 0;
        if (!empty($li['product_id'])) {
          $pm = fi_wpm_map_get($siteHash, 'products', (string)$li['product_id'], $root);
          if ($pm !== null) { $pid = (int)$pm['fastilie_id']; }
        }
        $liTitle = mb_substr(trim((string)($li['name'] ?? ($li['title'] ?? 'آیتم سفارش'))), 0, 200);
        $liSku = mb_substr(trim((string)($li['sku'] ?? '')), 0, 80);
        $vid = null; $vTitle = ''; $pType = 'simple';
        if ($pid > 0) {
          if ($liSku !== '') {
            $vBySku->execute([':pid' => $pid, ':sku' => $liSku]);
            $vr = $vBySku->fetch();
            if (is_array($vr)) { $vid = (int)$vr['id']; $vTitle = (string)$vr['title']; $pType = 'variable'; }
          }
          if ($vid === null && !empty($li['variation_id'])) {
            $vAll->execute([':pid' => $pid]);
            foreach ($vAll->fetchAll() ?: [] as $vr) {
              if ($vr['title'] !== '' && str_contains($liTitle, (string)$vr['title'])) { $vid = (int)$vr['id']; $vTitle = (string)$vr['title']; $pType = 'variable'; break; }
            }
          }
        }
        $qty = max(1, (int)($li['quantity'] ?? ($li['qty'] ?? 1)));
        $lt = fi_wpm_convert_price($li['total'] ?? 0, $job);
        $up = isset($li['unit_price']) ? fi_wpm_convert_price($li['unit_price'], $job) : ($qty > 0 ? (int)round($lt / $qty) : 0);
        $insItem->execute([
          ':oid' => $newOid, ':pid' => $pid, ':vid' => $vid, ':ti' => $liTitle, ':vt' => $vTitle,
          ':sku' => $liSku, ':pt' => $pType, ':up' => $up, ':qty' => $qty, ':lt' => $lt > 0 ? $lt : ($up * $qty),
        ]);
      }
    }
    return $newOid;
  }, $root);

  fi_wpm_map_set($siteHash, 'orders', $wpId, (string)$oid, ['order_number' => $orderNum], $root);
  return ['status' => 'created', 'fastilie_id' => (string)$oid];
}

function fi_wpm_import_review(array $item, array &$job, string $root = FASTILIE_ROOT): array {
  if (!fi_wpm_need_mod('reviews', ['reviews-core.php'], $root)) return ['status' => 'skipped', 'warning' => 'ماژول دیدگاه‌ها غیرفعال است.'];
  $wpId = trim((string)($item['id'] ?? ''));
  $siteHash = (string)($job['site_hash'] ?? '');
  $policy = (string)($job['options']['conflict_policy'] ?? 'skip');

  if ($wpId === '') { return ['status' => 'failed', 'error' => 'شناسه دیدگاه محصول خالی است.']; }
  $existing = fi_wpm_map_get($siteHash, 'reviews', $wpId, $root);
  if ($existing !== null && $policy === 'skip' && trim((string)($existing['fastilie_id'] ?? '')) !== '' && (string)$existing['fastilie_id'] !== '0') { return ['status' => 'skipped', 'fastilie_id' => $existing['fastilie_id']]; }
  $pm = fi_wpm_map_get($siteHash, 'products', (string)($item['product_id'] ?? ''), $root);
  if ($pm === null) { return ['status' => 'skipped', 'warning' => 'محصول مرتبط با دیدگاه یافت نشد.']; }
  $body = trim(strip_tags(fi_wpm_sanitize_html((string)($item['content'] ?? ''))));
  if ($body === '') { return ['status' => 'skipped', 'warning' => 'متن دیدگاه خالی بود.']; }
  $rating = max(1, min(5, (int)($item['rating'] ?? 5)));
  $res = fi_reviews_submit([
    'target_type' => 'product',
    'target_id' => (string)$pm['fastilie_id'],
    'author_name' => trim((string)($item['author_name'] ?? 'کاربر')),
    'author_contact' => trim((string)($item['author_email'] ?? '')),
    'rating' => $rating,
    'body' => $body,
    'created_at' => (string)($item['created_at'] ?? ''),
  ], $root, true);

  if (empty($res['ok'])) { return ['status' => 'failed', 'error' => (string)($res['error'] ?? 'خطا در ثبت دیدگاه محصول')]; }
  $rid = (int)($res['id'] ?? ($res['review']['id'] ?? 0));
  if ($rid <= 0) { return ['status' => 'failed', 'error' => 'شناسه دیدگاه محصول معتبر نیست.']; }
  if (!empty($item['approved']) && function_exists('fi_reviews_moderate')) {
    fi_reviews_moderate($rid, ['status' => 'approved'], $root);
  }
  fi_wpm_map_set($siteHash, 'reviews', $wpId, (string)$rid, [], $root);
  return ['status' => 'created', 'fastilie_id' => (string)$rid];
}
