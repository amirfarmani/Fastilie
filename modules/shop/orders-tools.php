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
