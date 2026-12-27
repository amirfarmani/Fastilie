<?php
declare(strict_types=1);

/** Zero-Trust Session Cart & Server-Side Pricing Engine (split from shop-core.php in Phase K). */

function fi_shop_cart_token_hash(?string $rawToken = null): array {
  $token = $rawToken ?? (string)($_COOKIE['fi_cart_token'] ?? '');
  $created = false;
  if (!preg_match('/^[a-f0-9]{32,64}$/', $token)) {
    $token = bin2hex(random_bytes(16));
    $created = true;
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
      $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
      setcookie('fi_cart_token', $token, [
        'expires' => time() + 86400 * 30,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
      ]);
      $_COOKIE['fi_cart_token'] = $token;
    }
  }
  return ['token' => $token, 'hash' => hash('sha256', $token), 'created' => $created];
}

function fi_shop_cart_load_raw(string $tokenHash, string $root = FASTILIE_ROOT): array {
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return ['items' => [], 'coupon_code' => '', 'shipping_code' => '', 'province' => ''];
  $t = fi_db_table('shop_carts', $root);
  $st = $pdo->prepare("SELECT * FROM {$t} WHERE token_hash = :h LIMIT 1");
  $st->execute([':h' => $tokenHash]);
  $row = $st->fetch();
  if (!is_array($row)) {
    return ['items' => [], 'coupon_code' => '', 'shipping_code' => '', 'province' => ''];
  }
  $items = json_decode((string)($row['items_json'] ?? '[]'), true);
  return [
    'items' => is_array($items) ? $items : [],
    'coupon_code' => (string)($row['coupon_code'] ?? ''),
    'shipping_code' => (string)($row['shipping_code'] ?? ''),
    'province' => fi_shop_normalize_province((string)($row['province'] ?? '')),
  ];
}

function fi_shop_cart_persist(string $tokenHash, array $rawCart, string $userId = '', string $root = FASTILIE_ROOT): void {
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return;
  $t = fi_db_table('shop_carts', $root);
  $json = json_encode(array_values($rawCart['items'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  $prov = fi_shop_normalize_province((string)($rawCart['province'] ?? ''));
  $now = gmdate('c');
  $params = [
    ':h' => $tokenHash,
    ':u' => $userId,
    ':j' => $json,
    ':c' => (string)($rawCart['coupon_code'] ?? ''),
    ':s' => (string)($rawCart['shipping_code'] ?? ''),
    ':p' => $prov,
    ':ts' => $now,
  ];
  $drv = fi_db_driver($root);
  if ($drv === 'mysql') {
    $sql = "INSERT INTO {$t} (token_hash, user_id, items_json, coupon_code, shipping_code, province, updated_at)
            VALUES (:h, :u, :j, :c, :s, :p, :ts)
            ON DUPLICATE KEY UPDATE user_id=VALUES(user_id), items_json=VALUES(items_json), coupon_code=VALUES(coupon_code), shipping_code=VALUES(shipping_code), province=VALUES(province), updated_at=VALUES(updated_at)";
  } else {
    $sql = "INSERT INTO {$t} (token_hash, user_id, items_json, coupon_code, shipping_code, province, updated_at)
            VALUES (:h, :u, :j, :c, :s, :p, :ts)
            ON CONFLICT(token_hash) DO UPDATE SET user_id=excluded.user_id, items_json=excluded.items_json, coupon_code=excluded.coupon_code, shipping_code=excluded.shipping_code, province=excluded.province, updated_at=excluded.updated_at";
  }
  $pdo->prepare($sql)->execute($params);
}

/**
 * Recalculate cart strictly from live database prices, stock, coupons, and shipping rules.
 * Never trusts any client-supplied price!
 */
function fi_shop_cart_calculate(array $rawCart, string $root = FASTILIE_ROOT): array {
  $lines = [];
  $subtotal = 0;
  $taxableSubtotal = 0;
  $itemCount = 0;
  $totalWeightGrams = 0;
  $hasPhysical = false;

  foreach ((array)($rawCart['items'] ?? []) as $it) {
    $pid = (int)($it['product_id'] ?? 0);
    $vid = !empty($it['variant_id']) ? (int)$it['variant_id'] : null;
    $qty = max(1, min(FASTILIE_SHOP_MAX_QTY_PER_ITEM, (int)($it['qty'] ?? 1)));
    if ($pid <= 0) continue;

    $prod = fi_shop_product_find($pid, true, $root);
    if ($prod === null) continue;

    $unitPrice = (int)$prod['effective_price'];
    $origPrice = (int)$prod['price'];
    $availStock = $prod['manage_stock'] ? (int)$prod['stock'] : 999999;
    $variantTitle = '';

    if ($prod['type'] === 'variable') {
      $matchedVar = null;
      foreach ($prod['variants'] as $v) {
        if ($vid !== null && (int)$v['id'] === $vid) {
          $matchedVar = $v;
          break;
        }
      }
      if ($matchedVar === null) continue;
      $unitPrice = (int)$matchedVar['effective_price'];
      $origPrice = (int)$matchedVar['price'];
      $availStock = (int)$matchedVar['stock'];
      $variantTitle = (string)$matchedVar['title'];
    }

    if ($availStock <= 0) continue;
    if ($qty > $availStock) $qty = $availStock;
    $weightG = ($prod['type'] === 'digital') ? 0 : max(0, (int)($prod['weight_grams'] ?? 0));
    if ($prod['type'] !== 'digital') {
      $hasPhysical = true;
      $totalWeightGrams += ($weightG * $qty);
    }

    $lineTotal = $unitPrice * $qty;
    $subtotal += $lineTotal;
    if (!empty($prod['taxable'])) {
      $taxableSubtotal += $lineTotal;
    }
    $itemCount += $qty;

    $lines[] = [
      'product_id' => $pid,
      'variant_id' => $vid,
      'slug' => $prod['slug'],
      'title' => $prod['title'],
      'variant_title' => $variantTitle,
      'type' => $prod['type'],
      'image' => $prod['image'],
      'unit_price' => $unitPrice,
      'original_price' => $origPrice,
      'weight_grams' => $weightG,
      'taxable' => !empty($prod['taxable']),
      'qty' => $qty,
      'max_qty' => min(FASTILIE_SHOP_MAX_QTY_PER_ITEM, $availStock),
      'line_total' => $lineTotal,
    ];
  }

  // Coupon evaluation
  $couponCode = strtoupper(trim((string)($rawCart['coupon_code'] ?? '')));
  $discount = 0;
  $couponNote = '';
  if ($couponCode !== '' && $subtotal > 0) {
    $ev = fi_shop_coupon_evaluate($couponCode, $subtotal, $root);
    if (!empty($ev['valid'])) {
      $discount = (int)$ev['discount'];
    } else {
      $couponNote = (string)($ev['message'] ?? '');
      $couponCode = '';
    }
  }

  // Province & weight-based shipping evaluation (0 for digital-only carts or empty cart)
  $province = fi_shop_normalize_province((string)($rawCart['province'] ?? ''));
  $shippingMethodsRaw = fi_shop_shipping_list(true, $root);
  $shippingMethods = [];
  $eligibleMethods = [];
  foreach ($shippingMethodsRaw as $sm) {
    $q = fi_shop_shipping_quote($sm, $subtotal, $totalWeightGrams, $province);
    $sm['calculated_cost'] = (int)$q['cost'];
    $sm['eligible'] = (bool)$q['eligible'];
    $sm['ineligible_reason'] = (string)$q['reason'];
    $shippingMethods[] = $sm;
    if ($sm['eligible']) $eligibleMethods[] = $sm;
  }

  $selectedShipCode = (string)($rawCart['shipping_code'] ?? '');
  $shippingCost = 0;
  $shippingTitle = '';
  $shippingAvailable = !$hasPhysical || !empty($eligibleMethods);
  if ($hasPhysical && $subtotal > 0 && $eligibleMethods) {
    $chosen = $eligibleMethods[0];
    foreach ($eligibleMethods as $sm) {
      if ((string)$sm['code'] === $selectedShipCode) {
        $chosen = $sm;
        break;
      }
    }
    $selectedShipCode = (string)$chosen['code'];
    $shippingTitle = (string)$chosen['title'];
    $shippingCost = (int)$chosen['calculated_cost'];
  } else {
    $selectedShipCode = '';
  }

  // Tax / VAT calculation
  $taxCfg = fi_shop_tax_config($root);
  $tax = 0;
  $taxRate = !empty($taxCfg['enabled']) ? (float)$taxCfg['rate'] : 0.0;
  $taxLabel = (string)$taxCfg['label'];
  $taxIncluded = !empty($taxCfg['included_in_price']);
  if (!empty($taxCfg['enabled']) && $taxRate > 0 && $subtotal > 0) {
    $taxableDiscount = $subtotal > 0 ? (int)round($discount * ($taxableSubtotal / $subtotal)) : 0;
    $taxableBase = max(0, $taxableSubtotal - $taxableDiscount);
    if (!empty($taxCfg['apply_to_shipping'])) {
      $taxableBase += $shippingCost;
    }
    if ($taxableBase > 0) {
      if ($taxIncluded) {
        $tax = (int)round($taxableBase - ($taxableBase / (1.0 + ($taxRate / 100.0))));
      } else {
        $tax = (int)round($taxableBase * ($taxRate / 100.0));
      }
    }
  }

  $total = max(0, $subtotal - $discount + $shippingCost + ($taxIncluded ? 0 : $tax));

  return [
    'items' => $lines,
    'item_count' => $itemCount,
    'has_physical' => $hasPhysical,
    'total_weight_grams' => $totalWeightGrams,
    'province' => $province,
    'subtotal' => $subtotal,
    'coupon_code' => $couponCode,
    'coupon_note' => $couponNote,
    'discount' => $discount,
    'shipping_code' => $selectedShipCode,
    'shipping_title' => $shippingTitle,
    'shipping_cost' => $shippingCost,
    'shipping_available' => $shippingAvailable,
    'shipping_methods' => $shippingMethods,
    'tax' => $tax,
    'tax_rate' => $taxRate,
    'tax_label' => $taxLabel,
    'tax_included' => $taxIncluded,
    'total' => $total,
  ];
}

function fi_shop_cart_rescue_abandoned_stock(int $pid, ?int $vid, int $neededQty, string $root = FASTILIE_ROOT): void {
  if (!function_exists('fi_shop_orders_expire_abandoned') && is_file(__DIR__ . '/orders-core.php')) {
    require_once __DIR__ . '/orders-core.php';
  }
  if (!function_exists('fi_shop_orders_maybe_sweep')) return;
  fi_shop_orders_maybe_sweep($root);
  $prod = fi_shop_product_find($pid, true, $root);
  if ($prod === null) return;
  $short = false;
  if ($prod['type'] === 'variable') {
    foreach ($prod['variants'] as $v) {
      if ($vid !== null && (int)$v['id'] === $vid) { $short = ((int)$v['stock'] < max(1, $neededQty)); break; }
    }
  } elseif (!empty($prod['manage_stock'])) {
    $short = ((int)$prod['stock'] < max(1, $neededQty));
  }
  if (!$short) return;
  $httpMock = is_callable($GLOBALS['__fi_shop_http_client'] ?? null) ? $GLOBALS['__fi_shop_http_client'] : null;
  $stamp = rtrim($root, '/') . '/storage/modules/shop/last_rescue_sweep.txt';
  if ($httpMock === null && is_file($stamp) && (time() - (int)@filemtime($stamp)) < 15) return;
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return;
  $cfg = fi_shop_settings_read($root);
  $ttl = max(5, min(1440, (int)($cfg['order_expire_minutes'] ?? 20)));
  $cutoff = gmdate('c', time() - ($ttl * 60));
  $tOrders = fi_db_table('shop_orders', $root);
  $st = $pdo->prepare("SELECT 1 FROM {$tOrders} WHERE payment_method IN ('zarinpal','zibal') AND payment_status IN ('pending','verify_pending') AND order_status IN ('pending_payment','verify_pending') AND stock_deducted = 1 AND created_at <= :cut LIMIT 1");
  $st->execute([':cut' => $cutoff]);
  if ($st->fetchColumn() === false) return;
  if (!is_dir(dirname($stamp))) @mkdir(dirname($stamp), 0750, true);
  @file_put_contents($stamp, (string)time(), LOCK_EX);
  @chmod($stamp, 0600);
  fi_shop_orders_expire_abandoned($root, null, $httpMock, true, true);
}

function fi_shop_cart_mutate(string $tokenHash, string $op, array $in, string $root = FASTILIE_ROOT): array {
  if (!fi_db_is_sql($root)) {
    return ['ok' => false, 'error' => 'sql_required', 'message' => 'فروشگاه نیازمند دیتابیس SQLite یا MySQL است.'];
  }
  $lockName = 'shop_cart_' . substr(preg_replace('/[^a-f0-9]/i', '', $tokenHash) ?: 'anon', 0, 20);
  return (array)fi_with_lock($lockName, static function () use ($tokenHash, $op, $in, $root): array {
    if (fi_shop_pdo($root) === null) {
      return ['ok' => false, 'error' => 'sql_required', 'message' => 'فروشگاه نیازمند دیتابیس SQLite یا MySQL است.'];
    }
    if ($op === 'add' || $op === 'update') {
      $rPid = (int)($in['product_id'] ?? 0);
      $rVid = !empty($in['variant_id']) ? (int)$in['variant_id'] : null;
      $rQty = (int)($in['qty'] ?? 1);
      if ($rPid > 0 && $rQty > 0) fi_shop_cart_rescue_abandoned_stock($rPid, $rVid, $rQty, $root);
    }
    return (array)fi_db_transaction(static function () use ($tokenHash, $op, $in, $root): array {
  $raw = fi_shop_cart_load_raw($tokenHash, $root);
  $items = $raw['items'];

  if ($op === 'add' || $op === 'update') {
    $pid = (int)($in['product_id'] ?? 0);
    $vid = !empty($in['variant_id']) ? (int)$in['variant_id'] : null;
    $qty = (int)($in['qty'] ?? 1);
    $prod = fi_shop_product_find($pid, true, $root);
    if ($prod === null) {
      return ['ok' => false, 'error' => 'product_not_found', 'message' => 'محصول مورد نظر پیدا نشد.'];
    }
    $availableStock = null;
    if ($prod['type'] === 'variable') {
      $validVar = false;
      foreach ($prod['variants'] as $v) {
        if ($vid !== null && (int)$v['id'] === $vid) {
          if ((int)$v['stock'] <= 0) {
            return ['ok' => false, 'error' => 'out_of_stock', 'message' => 'این متغیر ناموجود است.'];
          }
          $availableStock = (int)$v['stock'];
          $validVar = true;
          break;
        }
      }
      if (!$validVar) {
        return ['ok' => false, 'error' => 'variant_required', 'message' => 'لطفاً یک متغیر (رنگ/سایز) معتبر انتخاب کنید.'];
      }
    } elseif ($prod['manage_stock']) {
      if ((int)$prod['stock'] <= 0) {
        return ['ok' => false, 'error' => 'out_of_stock', 'message' => 'این محصول در حال حاضر ناموجود است.'];
      }
      $availableStock = (int)$prod['stock'];
    }

    $foundIdx = null;
    foreach ($items as $idx => $it) {
      if ((int)($it['product_id'] ?? 0) === $pid && (($it['variant_id'] ?? null) === $vid)) {
        $foundIdx = $idx;
        break;
      }
    }
    if ($op === 'update' && $qty <= 0) {
      if ($foundIdx !== null) array_splice($items, $foundIdx, 1);
    } elseif ($foundIdx !== null) {
      $newQty = $op === 'add' ? ((int)$items[$foundIdx]['qty'] + max(1, $qty)) : $qty;
      if ($availableStock !== null && $newQty > $availableStock) {
        return ['ok' => false, 'error' => 'insufficient_stock', 'message' => 'تعداد درخواستی بیشتر از موجودی انبار است.'];
      }
      $items[$foundIdx]['qty'] = max(1, min(FASTILIE_SHOP_MAX_QTY_PER_ITEM, $newQty));
    } else {
      if (count($items) >= FASTILIE_SHOP_MAX_CART_ITEMS) {
        return ['ok' => false, 'error' => 'cart_full', 'message' => 'حداکثر تعداد اقلام سبد خرید تکمیل شده است.'];
      }
      $addQty = max(1, min(FASTILIE_SHOP_MAX_QTY_PER_ITEM, $qty));
      if ($availableStock !== null && $addQty > $availableStock) {
        return ['ok' => false, 'error' => 'insufficient_stock', 'message' => 'تعداد درخواستی بیشتر از موجودی انبار است.'];
      }
      $items[] = ['product_id' => $pid, 'variant_id' => $vid, 'qty' => $addQty];
    }
    $raw['items'] = $items;
  } elseif ($op === 'remove') {
    $pid = (int)($in['product_id'] ?? 0);
    $vid = !empty($in['variant_id']) ? (int)$in['variant_id'] : null;
    $raw['items'] = array_values(array_filter($items, static fn($it) => !((int)($it['product_id'] ?? 0) === $pid && (($it['variant_id'] ?? null) === $vid))));
  } elseif ($op === 'clear') {
    $raw['items'] = [];
    $raw['coupon_code'] = '';
  } elseif ($op === 'apply_coupon') {
    $code = strtoupper(trim((string)($in['code'] ?? '')));
    if ($code === '') {
      $raw['coupon_code'] = '';
    } else {
      $calcNow = fi_shop_cart_calculate($raw, $root);
      $ev = fi_shop_coupon_evaluate($code, (int)$calcNow['subtotal'], $root);
      if (empty($ev['valid'])) {
        return ['ok' => false, 'error' => $ev['error'] ?? 'invalid_coupon', 'message' => $ev['message'] ?? 'کد تخفیف نامعتبر است.'];
      }
      $raw['coupon_code'] = $code;
    }
  } elseif ($op === 'set_shipping') {
    $raw['shipping_code'] = fi_shop_slug((string)($in['shipping_code'] ?? ''), 48) ?? '';
  } elseif ($op === 'set_province') {
    $raw['province'] = fi_shop_normalize_province((string)($in['province'] ?? ''));
  }

  fi_shop_cart_persist($tokenHash, $raw, '', $root);
  return ['ok' => true, 'cart' => fi_shop_cart_calculate($raw, $root)];
    }, $root);
  }, $root);
}
