<?php
declare(strict_types=1);

/** Guest Order Tracking, Safe CSV Export & Bulk Product/Order Operations (split from orders-core.php). */

/** Guest Order Tracking (requires exact order_number + customer_mobile match; anti-enumeration safe). */
function fi_shop_order_track(string $orderNumber, string $mobile, string $root = FASTILIE_ROOT): array {
  $ordNum = strtoupper(trim($orderNumber));
  $normMob = function_exists('fi_shop_normalize_fa') ? fi_shop_normalize_fa($mobile) : trim($mobile);
  $normMob = preg_replace('/[^0-9+]/', '', $normMob) ?? '';
  if ($ordNum === '' || strlen($normMob) < 10) {
    return ['ok' => false, 'error' => 'invalid_input', 'message' => 'شماره سفارش و شماره موبایل معتبر وارد کنید.'];
  }
  $order = fi_shop_order_find($ordNum, false, $root);
  if ($order === null) {
    return ['ok' => false, 'error' => 'not_found', 'message' => 'سفارشی با این مشخصات پیدا نشد.'];
  }
  $storedMob = preg_replace('/[^0-9+]/', '', (string)($order['customer_mobile'] ?? '')) ?? '';
  if ($storedMob === '' || !hash_equals($storedMob, $normMob)) {
    return ['ok' => false, 'error' => 'not_found', 'message' => 'سفارشی با این مشخصات پیدا نشد.'];
  }
  $safeItems = [];
  foreach ((array)($order['items'] ?? []) as $it) {
    $safeItems[] = [
      'title' => (string)($it['title'] ?? ''),
      'variant_title' => (string)($it['variant_title'] ?? ''),
      'qty' => (int)($it['qty'] ?? 1),
      'line_total' => (int)($it['line_total'] ?? 0),
    ];
  }
  return [
    'ok' => true,
    'order' => [
      'order_number' => $order['order_number'],
      'order_status' => $order['order_status'],
      'payment_status' => $order['payment_status'],
      'payment_method' => $order['payment_method'],
      'shipping_title' => $order['shipping_title'],
      'tracking_code' => (string)($order['tracking_code'] ?? ''),
      'total' => (int)$order['total'],
      'created_at' => $order['created_at'],
      'created_at_jalali' => function_exists('fi_jalali_date') ? fi_jalali_date((string)$order['created_at']) : (string)$order['created_at'],
      'items' => $safeItems,
    ],
  ];
}

/** Export orders as UTF-8 BOM Excel-friendly CSV with strict formula-injection protection. */
function fi_shop_orders_export_csv(array $filters = [], string $root = FASTILIE_ROOT): string {
  $filters['limit'] = 1000;
  $filters['offset'] = 0;
  $orders = fi_shop_orders_list($filters, false, $root);
  $safeCell = static function ($val): string {
    $s = str_replace(["\r\n", "\r", "\n"], ' ', trim((string)$val));
    if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t"], true)) {
      $s = "'" . $s;
    }
    return $s;
  };
  $fp = fopen('php://temp', 'r+');
  fwrite($fp, "\xEF\xBB\xBF");
  fputcsv($fp, ['شماره سفارش', 'تاریخ شمسی', 'نام خریدار', 'موبایل', 'استان', 'روش ارسال', 'کد رهگیری پستی', 'روش پرداخت', 'وضعیت پرداخت', 'وضعیت سفارش', 'جمع اقلام', 'تخفیف', 'ارسال', 'مالیات', 'مبلغ کل (تومان)']);
  foreach ($orders as $o) {
    $jDate = function_exists('fi_jalali_date') ? fi_jalali_date((string)($o['created_at'] ?? '')) : (string)($o['created_at'] ?? '');
    fputcsv($fp, [
      $safeCell($o['order_number'] ?? ''),
      $safeCell($jDate),
      $safeCell($o['customer_name'] ?? ''),
      $safeCell($o['customer_mobile'] ?? ''),
      $safeCell($o['shipping_province'] ?? ''),
      $safeCell($o['shipping_title'] ?? ''),
      $safeCell($o['tracking_code'] ?? ''),
      $safeCell($o['payment_method'] ?? ''),
      $safeCell($o['payment_status'] ?? ''),
      $safeCell($o['order_status'] ?? ''),
      (int)($o['subtotal'] ?? 0),
      (int)($o['discount'] ?? 0),
      (int)($o['shipping_cost'] ?? 0),
      (int)($o['tax'] ?? 0),
      (int)($o['total'] ?? 0),
    ]);
  }
  rewind($fp);
  $csv = (string)stream_get_contents($fp);
  fclose($fp);
  return $csv;
}

/** Bulk update order status for selected order IDs. */
function fi_shop_orders_bulk(array $ids, string $orderStatus, string $root = FASTILIE_ROOT): array {
  $allowed = ['processing', 'shipped', 'completed', 'cancelled'];
  if (!in_array($orderStatus, $allowed, true)) {
    return ['ok' => false, 'error' => 'invalid_status', 'message' => 'وضعیت انتخاب‌شده معتبر نیست.'];
  }
  $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($i) => $i > 0)));
  if (!$cleanIds) return ['ok' => false, 'error' => 'empty_selection', 'message' => 'هیچ سفارشی انتخاب نشده است.'];
  $updated = 0;
  foreach (array_slice($cleanIds, 0, 100) as $oid) {
    $r = fi_shop_order_update_status($oid, ['order_status' => $orderStatus], $root);
    if (!empty($r['ok'])) $updated++;
  }
  return ['ok' => true, 'updated' => $updated, 'message' => "{$updated} سفارش با موفقیت به‌روزرسانی شد."];
}

/** Bulk publish, draft, or delete products. */
function fi_shop_products_bulk(array $ids, string $op, string $root = FASTILIE_ROOT, array $extra = []): array {
  $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($i) => $i > 0)));
  if (!$cleanIds) return ['ok' => false, 'error' => 'empty_selection', 'message' => 'هیچ محصولی انتخاب نشده است.'];
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return ['ok' => false, 'error' => 'sql_required'];
  $tProd = fi_db_table('shop_products', $root);
  $affected = 0;
  if ($op === 'delete') {
    foreach (array_slice($cleanIds, 0, 100) as $pid) {
      $r = fi_shop_product_delete($pid, $root);
      if (!empty($r['ok'])) $affected++;
    }
    return ['ok' => true, 'affected' => $affected, 'message' => "{$affected} محصول حذف شد."];
  }
  if ($op === 'publish' || $op === 'draft') {
    $st = $op === 'publish' ? 'published' : 'draft';
    $now = gmdate('c');
    $upd = $pdo->prepare("UPDATE {$tProd} SET status = :st, updated_at = :up WHERE id = :id");
    foreach (array_slice($cleanIds, 0, 100) as $pid) {
      $upd->execute([':st' => $st, ':up' => $now, ':id' => $pid]);
      if ($upd->rowCount() > 0) {
        $affected++;
        $pObj = fi_shop_product_find($pid, false, $root);
        if (is_array($pObj) && function_exists('fi_shop_compile_product_page')) {
          fi_shop_compile_product_page($pObj, $root);
        }
      }
    }
    if (function_exists('fi_shop_facets_cache_clear')) fi_shop_facets_cache_clear($root);
    fi_audit_log('shop_products_bulk', $op, ['count' => $affected], $root);
    return ['ok' => true, 'affected' => $affected, 'message' => "{$affected} محصول به‌روزرسانی شد."];
  }
  if ($op === 'set_category') {
    $rawCat = $extra['category_id'] ?? null;
    $catId = ($rawCat === '' || $rawCat === null || (int)$rawCat <= 0) ? null : (int)$rawCat;
    $now = gmdate('c');
    $upd = $pdo->prepare("UPDATE {$tProd} SET category_id = :cid, updated_at = :up WHERE id = :id");
    foreach (array_slice($cleanIds, 0, 100) as $pid) {
      $upd->execute([':cid' => $catId, ':up' => $now, ':id' => $pid]);
      if ($upd->rowCount() > 0) {
        $affected++;
        $pObj = fi_shop_product_find($pid, false, $root);
        if (is_array($pObj) && function_exists('fi_shop_compile_product_page')) {
          fi_shop_compile_product_page($pObj, $root);
        }
      }
    }
    if (function_exists('fi_shop_facets_cache_clear')) fi_shop_facets_cache_clear($root);
    fi_audit_log('shop_products_bulk', 'set_category', ['count' => $affected, 'category_id' => $catId], $root);
    return ['ok' => true, 'affected' => $affected, 'message' => "دسته‌بندی {$affected} محصول به‌روزرسانی شد."];
  }
  return ['ok' => false, 'error' => 'invalid_op', 'message' => 'عملیات گروهی معتبر نیست.'];
}

/** Load all shop products across pages (no 100-item truncation). */
function fi_shop_products_list_all(bool $publishedOnly = false, string $root = FASTILIE_ROOT): array {
  if (!function_exists('fi_shop_products_list')) return [];
  $all = [];
  $seen = [];
  for ($page = 1; $page <= 500; $page++) {
    $batch = fi_shop_products_list(['page' => $page, 'limit' => 100], $publishedOnly, $root);
    if (!is_array($batch) || empty($batch)) break;
    foreach ($batch as $p) {
      if (!is_array($p)) continue;
      $pid = (int)($p['id'] ?? 0);
      if ($pid > 0 && isset($seen[$pid])) continue;
      if ($pid > 0) $seen[$pid] = true;
      $all[] = $p;
    }
    if (count($batch) < 100) break;
  }
  return $all;
}

/** Export ALL products as an Excel-friendly UTF-8 BOM CSV for fast bulk price/stock updates. */
function fi_shop_products_export_price_csv(string $root = FASTILIE_ROOT): string {
  $prods = fi_shop_products_list_all(false, $root);
  $safeCell = static function ($val): string {
    $s = str_replace(["\r\n", "\r", "\n"], ' ', trim((string)$val));
    if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t"], true)) {
      $s = "'" . $s;
    }
    return $s;
  };
  $fp = fopen('php://temp', 'r+');
  fwrite($fp, "\xEF\xBB\xBF");
  fputcsv($fp, ['id', 'slug', 'sku', 'title', 'price', 'sale_price', 'stock', 'status']);
  foreach ($prods as $p) {
    fputcsv($fp, [
      (int)($p['id'] ?? 0),
      $safeCell($p['slug'] ?? ''),
      $safeCell($p['sku'] ?? ''),
      $safeCell($p['title'] ?? ''),
      (int)($p['price'] ?? 0),
      isset($p['sale_price']) && $p['sale_price'] !== null && $p['sale_price'] !== '' ? (int)$p['sale_price'] : '',
      (int)($p['stock'] ?? 0),
      $safeCell($p['status'] ?? 'published'),
    ]);
  }
  rewind($fp);
  $csv = (string)stream_get_contents($fp);
  fclose($fp);
  return $csv;
}

/** Normalize Persian/Arabic digits & separators into clean non-negative integer (or null if empty). */
function fi_shop_csv_parse_int(?string $raw): ?int {
  if ($raw === null) return null;
  $s = trim($raw);
  if ($s === '' || $s === '-' || $s === '—') return null;
  $s = strtr($s, [
    '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
    '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
    '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ',' => '', '،' => '', ' ' => '', 'تومان' => '',
  ]);
  if ($s === '' || !preg_match('/^\d+$/', $s)) return null;
  return max(0, (int)$s);
}

/** Parse CSV rows cleanly (handles UTF-8 BOM and comma or semicolon delimiters used by localized Excel). */
function fi_shop_csv_parse_rows(string $csvRaw): array {
  $clean = preg_replace('/^\xEF\xBB\xBF/', '', $csvRaw) ?? $csvRaw;
  $clean = str_replace(["\r\n", "\r"], "\n", trim($clean));
  if ($clean === '') return [];
  $firstLine = strtok($clean, "\n") ?: '';
  $delim = (substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';
  $fp = fopen('php://temp', 'r+');
  fwrite($fp, $clean);
  rewind($fp);
  $rows = [];
  while (($row = fgetcsv($fp, 0, $delim)) !== false) {
    if ($row === [null] || empty($row)) continue;
    $rows[] = $row;
  }
  fclose($fp);
  return $rows;
}

/**
 * Dry-run preview of bulk CSV price/stock/status updates.
 * Matches existing products by id, sku, or slug — never creates products or touches variants/descriptions.
 */
function fi_shop_products_csv_preview(string $csvRaw, string $root = FASTILIE_ROOT): array {
  if (strlen($csvRaw) > 5 * 1024 * 1024) {
    return ['ok' => false, 'error' => 'csv_too_large', 'message' => 'حجم فایل CSV بیش از سقف مجاز (۵ مگابایت) است.'];
  }
  $rows = fi_shop_csv_parse_rows($csvRaw);
  if (count($rows) < 2) {
    return ['ok' => false, 'error' => 'empty_csv', 'message' => 'فایل CSV خالی است یا ردیف داده‌ای ندارد.'];
  }

  $headerMap = [];
  $aliases = [
    'id' => 'id', 'شناسه' => 'id',
    'slug' => 'slug', 'نامک' => 'slug',
    'sku' => 'sku', 'کد' => 'sku', 'کد محصول' => 'sku',
    'price' => 'price', 'قیمت' => 'price',
    'sale_price' => 'sale_price', 'قیمت حراجی' => 'sale_price', 'تخفیف' => 'sale_price',
    'stock' => 'stock', 'موجودی' => 'stock',
    'status' => 'status', 'وضعیت' => 'status',
  ];
  foreach ($rows[0] as $idx => $col) {
    $norm = strtolower(trim((string)$col));
    if (isset($aliases[$norm])) $headerMap[$aliases[$norm]] = $idx;
  }
  if (!isset($headerMap['id']) && !isset($headerMap['sku']) && !isset($headerMap['slug'])) {
    return ['ok' => false, 'error' => 'missing_identifier_column', 'message' => 'فایل CSV باید حداقل یکی از ستون‌های id، sku یا slug را داشته باشد.'];
  }
  if (!isset($headerMap['price']) && !isset($headerMap['sale_price']) && !isset($headerMap['stock']) && !isset($headerMap['status'])) {
    return ['ok' => false, 'error' => 'missing_value_columns', 'message' => 'هیچ ستون قابل ویرایشی (price، sale_price، stock یا status) در فایل پیدا نشد.'];
  }

  $allProds = fi_shop_products_list_all(false, $root);
  $byId = [];
  $bySku = [];
  $bySlug = [];
  foreach ($allProds as $p) {
    $pid = (int)($p['id'] ?? 0);
    if ($pid > 0) $byId[$pid] = $p;
    $sk = strtolower(trim((string)($p['sku'] ?? '')));
    if ($sk !== '') $bySku[$sk] = $p;
    $sl = strtolower(trim((string)($p['slug'] ?? '')));
    if ($sl !== '') $bySlug[$sl] = $p;
  }

  $changes = [];
  $notFound = [];
  $warnings = [];
  $unchanged = 0;
  $seenPids = [];

  foreach (array_slice($rows, 1, 2000) as $rNum => $row) {
    $cell = static fn(string $key): ?string => isset($headerMap[$key]) ? (isset($row[$headerMap[$key]]) ? (string)$row[$headerMap[$key]] : '') : null;

    $prod = null;
    $idRaw = $cell('id');
    $skuRaw = $cell('sku');
    $slugRaw = $cell('slug');
    if ($idRaw !== null && ($pid = fi_shop_csv_parse_int($idRaw)) !== null && isset($byId[$pid])) {
      $prod = $byId[$pid];
    } elseif ($skuRaw !== null && trim($skuRaw) !== '' && isset($bySku[strtolower(trim($skuRaw))])) {
      $prod = $bySku[strtolower(trim($skuRaw))];
    } elseif ($slugRaw !== null && trim($slugRaw) !== '' && isset($bySlug[strtolower(trim($slugRaw))])) {
      $prod = $bySlug[strtolower(trim($slugRaw))];
    }

    if ($prod === null) {
      $ident = trim((string)($skuRaw ?: $slugRaw ?: $idRaw ?: ('ردیف ' . ($rNum + 2))));
      if ($ident !== '') $notFound[] = $ident;
      continue;
    }

    $pid = (int)$prod['id'];
    if (isset($seenPids[$pid])) {
      $warnings[] = "محصول «{$prod['title']}» بیش از یک‌بار در CSV تکرار شده بود؛ فقط اولین ردیف در نظر گرفته شد.";
      continue;
    }
    $seenPids[$pid] = true;

    $curPrice = (int)($prod['price'] ?? 0);
    $curSale = isset($prod['sale_price']) && $prod['sale_price'] !== null && $prod['sale_price'] !== '' ? (int)$prod['sale_price'] : null;
    $curStock = (int)($prod['stock'] ?? 0);
    $curStatus = (string)($prod['status'] ?? 'published');

    $newPrice = $curPrice;
    $newSale = $curSale;
    $newStock = $curStock;
    $newStatus = $curStatus;
    $patch = [];

    if (($pRaw = $cell('price')) !== null && trim($pRaw) !== '') {
      $pVal = fi_shop_csv_parse_int($pRaw);
      if ($pVal !== null) {
        $newPrice = $pVal;
        if ($newPrice !== $curPrice) $patch['price'] = $newPrice;
      }
    }
    if (($sRaw = $cell('sale_price')) !== null) {
      $stTrim = trim($sRaw);
      if ($stTrim === '' || $stTrim === '0' || $stTrim === '۰' || $stTrim === '-') {
        $newSale = null;
      } else {
        $sVal = fi_shop_csv_parse_int($sRaw);
        if ($sVal !== null) $newSale = ($sVal > 0 && $sVal < $newPrice) ? $sVal : null;
      }
      if ($newSale !== $curSale) $patch['sale_price'] = $newSale;
    } elseif ($newSale !== null && $newSale >= $newPrice) {
      $newSale = null;
      $patch['sale_price'] = null;
    }

    if (($stkRaw = $cell('stock')) !== null && trim($stkRaw) !== '') {
      $stkVal = fi_shop_csv_parse_int($stkRaw);
      if ($stkVal !== null) {
        $newStock = $stkVal;
        if ($newStock !== $curStock) $patch['stock'] = $newStock;
      }
    }

    if (($stRaw = $cell('status')) !== null && trim($stRaw) !== '') {
      $sv = strtolower(trim($stRaw));
      if (in_array($sv, ['published', 'منتشرشده', 'فعال'], true)) $newStatus = 'published';
      elseif (in_array($sv, ['draft', 'پیش‌نویس', 'پیشنویس', 'غیرفعال'], true)) $newStatus = 'draft';
      if ($newStatus !== $curStatus) $patch['status'] = $newStatus;
    }

    if (empty($patch)) {
      $unchanged++;
      continue;
    }

    $changes[] = [
      'id' => $pid,
      'slug' => (string)$prod['slug'],
      'sku' => (string)($prod['sku'] ?? ''),
      'title' => (string)$prod['title'],
      'before' => ['price' => $curPrice, 'sale_price' => $curSale, 'stock' => $curStock, 'status' => $curStatus],
      'after' => ['price' => $newPrice, 'sale_price' => $newSale, 'stock' => $newStock, 'status' => $newStatus],
      'patch' => $patch,
    ];
  }

  return [
    'ok' => true,
    'changes' => $changes,
    'changed_count' => count($changes),
    'unchanged_count' => $unchanged,
    'not_found' => array_slice($notFound, 0, 30),
    'not_found_count' => count($notFound),
    'warnings' => array_values(array_unique($warnings)),
  ];
}

/** Apply verified CSV price/stock/status updates atomically without touching variants or content. */
function fi_shop_products_csv_apply(string $csvRaw, string $root = FASTILIE_ROOT): array {
  $preview = fi_shop_products_csv_preview($csvRaw, $root);
  if (empty($preview['ok'])) return $preview;
  $changes = (array)($preview['changes'] ?? []);
  if (empty($changes)) {
    return ['ok' => true, 'updated' => 0, 'message' => 'تغییری برای اعمال در فایل CSV وجود نداشت.'];
  }
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return ['ok' => false, 'error' => 'sql_required'];
  $tProd = fi_db_table('shop_products', $root);
  $now = gmdate('c');
  $updatedIds = [];

  try {
    fi_db_transaction(static function (PDO $db) use ($tProd, $changes, $now, &$updatedIds): void {
      foreach ($changes as $ch) {
        $patch = (array)($ch['patch'] ?? []);
        if (empty($patch)) continue;
        $sets = [];
        $params = [':id' => (int)$ch['id'], ':up' => $now];
        if (array_key_exists('price', $patch)) { $sets[] = 'price = :price'; $params[':price'] = (int)$patch['price']; }
        if (array_key_exists('sale_price', $patch)) { $sets[] = 'sale_price = :sale'; $params[':sale'] = $patch['sale_price'] === null ? null : (int)$patch['sale_price']; }
        if (array_key_exists('stock', $patch)) { $sets[] = 'stock = :stock'; $params[':stock'] = (int)$patch['stock']; }
        if (array_key_exists('status', $patch)) { $sets[] = 'status = :st'; $params[':st'] = (string)$patch['status']; }
        if (empty($sets)) continue;
        $sets[] = 'updated_at = :up';
        $st = $db->prepare("UPDATE {$tProd} SET " . implode(', ', $sets) . " WHERE id = :id");
        $st->execute($params);
        $updatedIds[] = (int)$ch['id'];
      }
    }, $root);
  } catch (Throwable $e) {
    return ['ok' => false, 'error' => 'csv_apply_failed', 'message' => 'خطا در ذخیره تغییرات CSV: ' . $e->getMessage()];
  }

  foreach ($updatedIds as $pid) {
    $pObj = fi_shop_product_find($pid, false, $root);
    if (is_array($pObj) && function_exists('fi_shop_compile_product_page')) {
      fi_shop_compile_product_page($pObj, $root);
    }
  }
  if (function_exists('fi_shop_bake_site_latest_slots')) fi_shop_bake_site_latest_slots($root);
  if (function_exists('fi_shop_facets_cache_clear')) fi_shop_facets_cache_clear($root);
  if (function_exists('fi_audit_log')) {
    fi_audit_log('shop_products_csv_apply', (string)count($updatedIds), ['updated' => count($updatedIds)], $root);
  }

  return [
    'ok' => true,
    'updated' => count($updatedIds),
    'unchanged_count' => (int)($preview['unchanged_count'] ?? 0),
    'not_found_count' => (int)($preview['not_found_count'] ?? 0),
    'message' => count($updatedIds) . ' محصول با موفقیت از فایل CSV به‌روزرسانی شد.',
  ];
}
