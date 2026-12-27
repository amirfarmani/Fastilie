<?php
declare(strict_types=1);

/** Order Creation, Stock Restoration, Receipt Upload, Status & Abandonment Sweep (split from orders-core.php). */

/** Create an order strictly from the server-side cart with atomic inventory deduction. */
function fi_shop_order_create(string $cartTokenHash, array $in, string $userId = '', string $root = FASTILIE_ROOT): array {
  if (PHP_SAPI !== 'cli' && !fi_shop_checkout_rate_limit($root)) {
    return ['ok' => false, 'error' => 'rate_limited', 'message' => 'تعداد تلاش‌های ثبت سفارش شما بیش از حد مجاز است. چند دقیقه دیگر تلاش کنید.'];
  }
  $pdo = fi_shop_orders_pdo($root);
  if ($pdo === null) return ['ok' => false, 'error' => 'sql_required', 'message' => 'فروشگاه نیازمند دیتابیس SQLite یا MySQL است.'];

  fi_shop_orders_maybe_sweep($root);
  $rawCart = fi_shop_cart_load_raw($cartTokenHash, $root);
  $inProv = fi_shop_normalize_province((string)($in['shipping_province'] ?? $in['province'] ?? ''));
  if ($inProv !== '') {
    $rawCart['province'] = $inProv;
  }
  $inShip = fi_shop_slug((string)($in['shipping_code'] ?? ''), 48);
  if ($inShip !== null) {
    $rawCart['shipping_code'] = $inShip;
  }
  $cart = fi_shop_cart_calculate($rawCart, $root);
  if (empty($cart['items'])) {
    return ['ok' => false, 'error' => 'empty_cart', 'message' => 'سبد خرید شما خالی است.'];
  }
  if (!empty($cart['has_physical']) && empty($cart['shipping_available'])) {
    return ['ok' => false, 'error' => 'shipping_unavailable', 'message' => 'روش ارسال فعالی برای استان یا وزن انتخاب‌شده در دسترس نیست.'];
  }
  if (!empty($cart['has_physical']) && $inShip !== null && (string)$cart['shipping_code'] !== $inShip) {
    return ['ok' => false, 'error' => 'invalid_shipping_method', 'message' => 'روش ارسال انتخاب‌شده برای این استان یا وزن مجاز نیست.'];
  }

  $name = mb_substr(trim((string)($in['customer_name'] ?? '')), 0, 160);
  $mobile = fi_shop_normalize_mobile((string)($in['customer_mobile'] ?? ''));
  $email = trim((string)($in['customer_email'] ?? ''));
  if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'invalid_email', 'message' => 'نشانی ایمیل واردشده معتبر نیست.'];
  }
  $address = mb_substr(trim((string)($in['shipping_address'] ?? '')), 0, 1000);
  $postal = mb_substr(trim((string)($in['postal_code'] ?? '')), 0, 32);
  $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 1000);

  if ($name === '' || !preg_match('/^09[0-9]{9}$/', $mobile)) {
    return ['ok' => false, 'error' => 'invalid_customer', 'message' => 'نام و شماره موبایل معتبر ایرانی (مثلاً 09123456789) الزامی است.'];
  }
  if (!empty($cart['has_physical']) && mb_strlen($address) < 8) {
    return ['ok' => false, 'error' => 'address_required', 'message' => 'برای محصولات فیزیکی وارد کردن آدرس پستی کامل الزامی است.'];
  }

  // Validate payment method against enabled shop settings
  $pubCfg = fi_shop_settings_public($root);
  $enabledMethods = array_column($pubCfg['payment_methods'], 'code');
  $payMethod = strtolower(trim((string)($in['payment_method'] ?? '')));
  if (!in_array($payMethod, $enabledMethods, true)) {
    return ['ok' => false, 'error' => 'invalid_payment_method', 'message' => 'روش پرداخت انتخاب‌شده فعال یا معتبر نیست.'];
  }
  if ($payMethod === 'cod' && empty($cart['has_physical'])) {
    return ['ok' => false, 'error' => 'cod_physical_only', 'message' => 'پرداخت در محل فقط برای محصولات فیزیکی امکان‌پذیر است.'];
  }

  $orderNumber = 'ORD-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
  $now = gmdate('c');
  $payStatus = $payMethod === 'card_to_card' ? 'awaiting_verification' : 'pending';
  $ordStatus = $payMethod === 'cod' ? 'processing' : 'pending_payment';
  if ((int)$cart['total'] === 0) {
    $payStatus = 'paid';
    $ordStatus = !empty($cart['has_physical']) ? 'processing' : 'completed';
  }

  $tOrders = fi_db_table('shop_orders', $root);
  $tItems = fi_db_table('shop_order_items', $root);
  $tProd = fi_db_table('shop_products', $root);
  $tVar = fi_db_table('shop_variants', $root);
  $tCoupons = fi_db_table('shop_coupons', $root);

  try {
    $orderId = (int)fi_db_transaction(static function (PDO $db) use (
      $cart, $orderNumber, $userId, $name, $mobile, $email, $address, $postal, $note,
      $payMethod, $payStatus, $ordStatus, $now, $tOrders, $tItems, $tProd, $tVar, $tCoupons
    ): int {
      // 1. Atomically verify and deduct stock for every physical item
      $itemSnapshots = [];
      foreach ($cart['items'] as $line) {
        $pid = (int)$line['product_id'];
        $vid = $line['variant_id'] !== null ? (int)$line['variant_id'] : null;
        $qty = (int)$line['qty'];

        $ps = $db->prepare("SELECT id, type, manage_stock, digital_file, sku FROM {$tProd} WHERE id = :id AND status = 'published' LIMIT 1");
        $ps->execute([':id' => $pid]);
        $pRow = $ps->fetch();
        if (!is_array($pRow)) {
          throw new RuntimeException('out_of_stock:محصول دیگر در دسترس نیست.');
        }

        $sku = (string)($pRow['sku'] ?? '');
        if ($pRow['type'] === 'variable') {
          if ($vid === null) throw new RuntimeException('out_of_stock:متغیر محصول نامعتبر است.');
          $up = $db->prepare("UPDATE {$tVar} SET stock = stock - :q WHERE id = :vid AND product_id = :pid AND stock >= :q2");
          $up->execute([':q' => $qty, ':vid' => $vid, ':pid' => $pid, ':q2' => $qty]);
          if ($up->rowCount() !== 1) {
            throw new RuntimeException('out_of_stock:موجودی یکی از متغیرهای سبد خرید کافی نیست.');
          }
          $vs = $db->prepare("SELECT sku FROM {$tVar} WHERE id = :vid LIMIT 1");
          $vs->execute([':vid' => $vid]);
          $vSku = (string)($vs->fetchColumn() ?: '');
          if ($vSku !== '') $sku = $vSku;
        } elseif ((int)$pRow['manage_stock'] === 1) {
          $up = $db->prepare("UPDATE {$tProd} SET stock = stock - :q WHERE id = :pid AND stock >= :q2");
          $up->execute([':q' => $qty, ':pid' => $pid, ':q2' => $qty]);
          if ($up->rowCount() !== 1) {
            throw new RuntimeException('out_of_stock:موجودی یکی از محصولات سبد خرید کافی نیست.');
          }
        }

        $itemSnapshots[] = [
          'product_id' => $pid,
          'variant_id' => $vid,
          'title' => (string)$line['title'],
          'variant_title' => (string)($line['variant_title'] ?? ''),
          'sku' => $sku,
          'product_type' => (string)$pRow['type'],
          'unit_price' => (int)$line['unit_price'],
          'qty' => $qty,
          'line_total' => (int)$line['line_total'],
          'digital_file' => (string)($pRow['digital_file'] ?? ''),
        ];
      }

      // 2. Atomically increment coupon usage if applied
      if (!empty($cart['coupon_code'])) {
        $cu = $db->prepare("UPDATE {$tCoupons} SET used_count = used_count + 1 WHERE code = :c AND status = 'active' AND (max_uses IS NULL OR used_count < max_uses)");
        $cu->execute([':c' => (string)$cart['coupon_code']]);
        if ($cu->rowCount() !== 1) {
          throw new RuntimeException('coupon_exhausted:ظرفیت کد تخفیف به پایان رسیده است.');
        }
      }

      // 3. Insert order header
      $paidAt = $payStatus === 'paid' ? $now : '';
      $insO = $db->prepare("INSERT INTO {$tOrders}
        (order_number, user_id, customer_name, customer_mobile, customer_email, shipping_province, shipping_address, postal_code, note,
         shipping_code, shipping_title, shipping_cost, total_weight_grams, coupon_code, discount, subtotal,
         tax, tax_rate, tax_label, tax_included, total,
         payment_method, payment_status, order_status, gateway_authority, gateway_ref_id, callback_token, receipt_file, receipt_note,
         stock_deducted, created_at, updated_at, paid_at)
        VALUES
        (:num, :uid, :cname, :cmob, :cmail, :sprov, :addr, :post, :note,
         :scode, :stitle, :scost, :twg, :ccode, :disc, :sub,
         :tax, :trate, :tlab, :tinc, :tot,
         :pm, :ps, :os, '', '', :ctok, '', '', 1, :cr, :up, :pa)");
      $insO->execute([
        ':num' => $orderNumber, ':uid' => $userId, ':cname' => $name, ':cmob' => $mobile, ':cmail' => $email,
        ':sprov' => (string)($cart['province'] ?? ''), ':addr' => $address, ':post' => $postal, ':note' => $note,
        ':scode' => (string)$cart['shipping_code'], ':stitle' => (string)$cart['shipping_title'], ':scost' => (int)$cart['shipping_cost'],
        ':twg' => (int)($cart['total_weight_grams'] ?? 0),
        ':ccode' => (string)$cart['coupon_code'], ':disc' => (int)$cart['discount'],
        ':sub' => (int)$cart['subtotal'],
        ':tax' => (int)($cart['tax'] ?? 0), ':trate' => (float)($cart['tax_rate'] ?? 0),
        ':tlab' => (string)($cart['tax_label'] ?? ''), ':tinc' => !empty($cart['tax_included']) ? 1 : 0,
        ':tot' => (int)$cart['total'],
        ':pm' => $payMethod, ':ps' => $payStatus, ':os' => $ordStatus,
        ':ctok' => bin2hex(random_bytes(16)), ':cr' => $now, ':up' => $now, ':pa' => $paidAt,
      ]);
      $oid = (int)$db->lastInsertId();

      // 4. Insert order items
      $insI = $db->prepare("INSERT INTO {$tItems}
        (order_id, product_id, variant_id, title, variant_title, sku, product_type, unit_price, qty, line_total, digital_file)
        VALUES (:oid, :pid, :vid, :title, :vtitle, :sku, :ptype, :uprice, :qty, :ltot, :dfile)");
      foreach ($itemSnapshots as $it) {
        $insI->execute([
          ':oid' => $oid, ':pid' => $it['product_id'], ':vid' => $it['variant_id'],
          ':title' => $it['title'], ':vtitle' => $it['variant_title'], ':sku' => $it['sku'],
          ':ptype' => $it['product_type'], ':uprice' => $it['unit_price'], ':qty' => $it['qty'],
          ':ltot' => $it['line_total'], ':dfile' => $it['digital_file'],
        ]);
      }
      return $oid;
    }, $root);
  } catch (RuntimeException $e) {
    $msg = $e->getMessage();
    if (str_starts_with($msg, 'out_of_stock:')) {
      return ['ok' => false, 'error' => 'out_of_stock', 'message' => substr($msg, 13)];
    }
    if (str_starts_with($msg, 'coupon_exhausted:')) {
      return ['ok' => false, 'error' => 'coupon_exhausted', 'message' => substr($msg, 17)];
    }
    return ['ok' => false, 'error' => 'checkout_failed', 'message' => 'ثبت سفارش ناموفق بود.'];
  }

  // Clear server-side cart after committed order
  fi_shop_cart_persist($cartTokenHash, ['items' => [], 'coupon_code' => '', 'shipping_code' => ''], $userId, $root);
  $order = fi_shop_order_find($orderId, true, $root);
  fi_audit_log('shop_order_created', $orderNumber, ['total' => (int)$cart['total'], 'method' => $payMethod], $root);
  if ($payMethod === 'cod' || $payStatus === 'paid') {
    fi_shop_notify_order($order, 'created', $root);
  }
  return ['ok' => true, 'order' => $order];
}

/** Atomically restore deducted stock and coupon usage when an unpaid order is cancelled, fails, or expires. */
function fi_shop_order_restore_stock_tx(PDO $db, int $orderId, string $root = FASTILIE_ROOT): bool {
  $tOrders = fi_db_table('shop_orders', $root);
  $tItems = fi_db_table('shop_order_items', $root);
  $tProd = fi_db_table('shop_products', $root);
  $tVar = fi_db_table('shop_variants', $root);
  $tCoupons = fi_db_table('shop_coupons', $root);

  $flip = $db->prepare("UPDATE {$tOrders} SET stock_deducted = 0 WHERE id = :id AND stock_deducted = 1");
  $flip->execute([':id' => $orderId]);
  if ($flip->rowCount() !== 1) {
    return false;
  }

  $st = $db->prepare("SELECT product_id, variant_id, product_type, qty FROM {$tItems} WHERE order_id = :oid");
  $st->execute([':oid' => $orderId]);
  foreach ($st->fetchAll() ?: [] as $it) {
    $qty = (int)$it['qty'];
    if ($qty <= 0) continue;
    if ($it['product_type'] === 'variable' && $it['variant_id'] !== null) {
      $db->prepare("UPDATE {$tVar} SET stock = stock + :q WHERE id = :vid")
        ->execute([':q' => $qty, ':vid' => (int)$it['variant_id']]);
    } elseif ($it['product_type'] === 'simple') {
      $db->prepare("UPDATE {$tProd} SET stock = stock + :q WHERE id = :pid AND manage_stock = 1")
        ->execute([':q' => $qty, ':pid' => (int)$it['product_id']]);
    }
  }

  $cpSt = $db->prepare("SELECT coupon_code FROM {$tOrders} WHERE id = :id LIMIT 1");
  $cpSt->execute([':id' => $orderId]);
  $couponCode = trim((string)$cpSt->fetchColumn());
  if ($couponCode !== '') {
    $db->prepare("UPDATE {$tCoupons} SET used_count = CASE WHEN used_count > 0 THEN used_count - 1 ELSE 0 END WHERE code = :c")
      ->execute([':c' => $couponCode]);
  }
  return true;
}

/** Atomically re-deduct stock for a previously expired/restored order if late payment succeeds. */
function fi_shop_order_rededuct_stock_tx(PDO $db, int $orderId, string $root = FASTILIE_ROOT): bool {
  $tOrders = fi_db_table('shop_orders', $root);
  $tItems = fi_db_table('shop_order_items', $root);
  $tProd = fi_db_table('shop_products', $root);
  $tVar = fi_db_table('shop_variants', $root);
  $tCoupons = fi_db_table('shop_coupons', $root);
  $db->exec('SAVEPOINT fi_rededuct');
  $abort = static function () use ($db): bool {
    try { $db->exec('ROLLBACK TO SAVEPOINT fi_rededuct'); $db->exec('RELEASE SAVEPOINT fi_rededuct'); } catch (Throwable) {}
    return false;
  };
  $st = $db->prepare("SELECT product_id, variant_id, product_type, qty FROM {$tItems} WHERE order_id = :oid");
  $st->execute([':oid' => $orderId]);
  foreach ($st->fetchAll() ?: [] as $it) {
    $qty = (int)$it['qty'];
    if ($qty <= 0) continue;
    if ($it['product_type'] === 'variable' && $it['variant_id'] !== null) {
      $u = $db->prepare("UPDATE {$tVar} SET stock = stock - :q WHERE id = :vid AND stock >= :q2");
      $u->execute([':q' => $qty, ':q2' => $qty, ':vid' => (int)$it['variant_id']]);
      if ($u->rowCount() !== 1) return $abort();
    } elseif ($it['product_type'] === 'simple') {
      $ps = $db->prepare("SELECT manage_stock FROM {$tProd} WHERE id = :pid LIMIT 1");
      $ps->execute([':pid' => (int)$it['product_id']]);
      if ((int)$ps->fetchColumn() === 1) {
        $u = $db->prepare("UPDATE {$tProd} SET stock = stock - :q WHERE id = :pid AND manage_stock = 1 AND stock >= :q2");
        $u->execute([':q' => $qty, ':q2' => $qty, ':pid' => (int)$it['product_id']]);
        if ($u->rowCount() !== 1) return $abort();
      }
    }
  }
  $flip = $db->prepare("UPDATE {$tOrders} SET stock_deducted = 1 WHERE id = :id AND stock_deducted = 0");
  $flip->execute([':id' => $orderId]);
  if ($flip->rowCount() !== 1) return $abort();
  $cpSt = $db->prepare("SELECT coupon_code FROM {$tOrders} WHERE id = :id LIMIT 1");
  $cpSt->execute([':id' => $orderId]);
  $couponCode = trim((string)$cpSt->fetchColumn());
  if ($couponCode !== '') {
    $db->prepare("UPDATE {$tCoupons} SET used_count = used_count + 1 WHERE code = :c")->execute([':c' => $couponCode]);
  }
  $db->exec('RELEASE SAVEPOINT fi_rededuct');
  return true;
}

/* ==================== CARD-TO-CARD RECEIPT & ADMIN STATUS ==================== */

function fi_shop_order_attach_receipt(string $orderNumber, string $customerMobile, array $uploadedFile, string $note = '', string $root = FASTILIE_ROOT): array {
  $pdo = fi_shop_orders_pdo($root);
  if ($pdo === null) return ['ok' => false, 'error' => 'sql_required'];
  $mob = fi_shop_normalize_mobile($customerMobile);
  $tOrders = fi_db_table('shop_orders', $root);
  $st = $pdo->prepare("SELECT * FROM {$tOrders} WHERE order_number = :num LIMIT 1");
  $st->execute([':num' => trim($orderNumber)]);
  $row = $st->fetch();
  if (!is_array($row) || (string)$row['customer_mobile'] !== $mob) {
    return ['ok' => false, 'error' => 'order_not_found', 'message' => 'سفارش با این شماره موبایل پیدا نشد.'];
  }
  if (($row['payment_method'] ?? '') !== 'card_to_card' || ($row['payment_status'] ?? '') === 'paid') {
    return ['ok' => false, 'error' => 'invalid_state', 'message' => 'امکان ثبت فیش برای این سفارش وجود ندارد.'];
  }

  $err = (int)($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE);
  $tmp = (string)($uploadedFile['tmp_name'] ?? '');
  $size = (int)($uploadedFile['size'] ?? 0);
  if ($err !== UPLOAD_ERR_OK || $tmp === '' || !is_file($tmp) || $size <= 0 || $size > FASTILIE_SHOP_MAX_RECEIPT_BYTES) {
    return ['ok' => false, 'error' => 'invalid_upload', 'message' => 'فایل فیش نامعتبر یا بزرگ‌تر از ۵ مگابایت است.'];
  }
  $ext = strtolower(pathinfo((string)($uploadedFile['name'] ?? ''), PATHINFO_EXTENSION));
  $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
  if (!in_array($ext, $allowedExt, true)) {
    return ['ok' => false, 'error' => 'invalid_ext', 'message' => 'فقط تصاویر JPG، PNG یا WebP برای فیش مجاز است.'];
  }
  $mime = '';
  if (class_exists('finfo')) {
    $fi = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$fi->file($tmp);
  }
  $allowedMime = ['image/jpeg', 'image/png', 'image/webp'];
  if ($mime !== '' && !in_array($mime, $allowedMime, true)) {
    return ['ok' => false, 'error' => 'invalid_mime', 'message' => 'محتوای فایل تصویر معتبر نیست.'];
  }

  $dir = rtrim($root, '/') . '/storage/modules/shop/receipts';
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
    return ['ok' => false, 'error' => 'mkdir_failed'];
  }
  $stored = 'rcpt_' . (int)$row['id'] . '_' . bin2hex(random_bytes(8)) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
  $dest = $dir . '/' . $stored;
  $moved = is_uploaded_file($tmp) ? @move_uploaded_file($tmp, $dest) : @copy($tmp, $dest);
  if (!$moved) {
    return ['ok' => false, 'error' => 'save_failed', 'message' => 'ذخیره تصویر فیش ناموفق بود.'];
  }
  @chmod($dest, 0600);

  $pdo->prepare("UPDATE {$tOrders} SET receipt_file = :rf, receipt_note = :rn, payment_status = 'awaiting_verification', updated_at = :up WHERE id = :id")
    ->execute([':rf' => $stored, ':rn' => mb_substr(trim($note), 0, 500), ':up' => gmdate('c'), ':id' => (int)$row['id']]);
  fi_audit_log('shop_receipt_uploaded', (string)$row['order_number'], [], $root);
  return ['ok' => true, 'message' => 'فیش واریزی با موفقیت ثبت شد و پس از بررسی ادمین تأیید می‌شود.'];
}

function fi_shop_order_update_status(int $orderId, array $in, string $root = FASTILIE_ROOT): array {
  $pdo = fi_shop_orders_pdo($root);
  if ($pdo === null) return ['ok' => false, 'error' => 'sql_required'];
  $tOrders = fi_db_table('shop_orders', $root);
  $st = $pdo->prepare("SELECT * FROM {$tOrders} WHERE id = :id LIMIT 1");
  $st->execute([':id' => $orderId]);
  $row = $st->fetch();
  if (!is_array($row)) {
    return ['ok' => false, 'error' => 'not_found', 'message' => 'سفارش پیدا نشد.'];
  }

  $allowedOrder = ['pending_payment', 'verify_pending', 'processing', 'shipped', 'completed', 'cancelled', 'needs_refund'];
  $allowedPay = ['pending', 'verify_pending', 'awaiting_verification', 'paid', 'failed', 'refunded'];

  $newOrderStatus = (string)($in['order_status'] ?? $row['order_status']);
  $newPayStatus = (string)($in['payment_status'] ?? $row['payment_status']);
  $approvePayment = !empty($in['approve_payment']);

  if ($approvePayment) {
    $newPayStatus = 'paid';
    if (in_array($row['order_status'], ['pending_payment', 'verify_pending', 'cancelled'], true) && empty($in['order_status'])) {
      $hyd = fi_shop_order_hydrate($row, $pdo, false, $root);
      $hasPhys = false;
      foreach ($hyd['items'] as $it) { if ($it['product_type'] !== 'digital') { $hasPhys = true; break; } }
      $newOrderStatus = $hasPhys ? 'processing' : 'completed';
    }
  }
  if (!in_array($newOrderStatus, $allowedOrder, true) || !in_array($newPayStatus, $allowedPay, true)) {
    return ['ok' => false, 'error' => 'invalid_status', 'message' => 'وضعیت انتخاب‌شده معتبر نیست.'];
  }
  $now = gmdate('c');
  $paidAt = ($newPayStatus === 'paid' && ($row['paid_at'] ?? '') === '') ? $now : (string)($row['paid_at'] ?? '');
  $newTracking = array_key_exists('tracking_code', $in) ? mb_substr(trim((string)$in['tracking_code']), 0, 120) : (string)($row['tracking_code'] ?? '');
  $restored = false; $rededucted = false; $oversold = false;
  $willCancel = ($newOrderStatus === 'cancelled' || $newPayStatus === 'refunded' || $newPayStatus === 'failed');
  fi_db_transaction(static function (PDO $db) use ($orderId, &$newOrderStatus, $newPayStatus, $newTracking, $paidAt, $now, $tOrders, $root, $willCancel, &$restored, &$rededucted, &$oversold): void {
    if (!$willCancel && $newPayStatus === 'paid') {
      $sd = (int)$db->query("SELECT stock_deducted FROM {$tOrders} WHERE id = " . (int)$orderId)->fetchColumn();
      if ($sd === 0) {
        if (fi_shop_order_rededuct_stock_tx($db, $orderId, $root)) {
          $rededucted = true;
        } else {
          $oversold = true;
          $newOrderStatus = 'needs_refund';
        }
      }
    }
    $db->prepare("UPDATE {$tOrders} SET order_status = :os, payment_status = :ps, tracking_code = :tc, paid_at = :pa, updated_at = :up WHERE id = :id")
      ->execute([':os' => $newOrderStatus, ':ps' => $newPayStatus, ':tc' => $newTracking, ':pa' => $paidAt, ':up' => $now, ':id' => $orderId]);
    if ($willCancel) $restored = fi_shop_order_restore_stock_tx($db, $orderId, $root);
  }, $root);
  $updated = fi_shop_order_find($orderId, true, $root);
  fi_audit_log($oversold ? 'shop_order_oversold_needs_refund' : 'shop_order_updated', (string)$row['order_number'], ['order_status' => $newOrderStatus, 'payment_status' => $newPayStatus, 'stock_restored' => $restored, 'stock_rededucted' => $rededucted, 'oversold' => $oversold], $root);
  if (($approvePayment && !$oversold) || $newOrderStatus === 'shipped') fi_shop_notify_order($updated, $approvePayment ? 'paid' : 'shipped', $root);
  return ['ok' => true, 'order' => $updated, 'stock_restored' => $restored, 'stock_rededucted' => $rededucted, 'oversold' => $oversold, 'message' => $oversold ? 'موجودی کالا کافی نبود؛ وضعیت سفارش به «نیازمند استرداد» تغییر یافت.' : 'وضعیت سفارش به‌روزرسانی شد.'];
}

/* ==================== ABANDONED CHECKOUT AUTO-EXPIRATION ==================== */

/** Cancel unpaid online orders older than TTL minutes and atomically restore locked inventory. */
function fi_shop_orders_expire_abandoned(string $root = FASTILIE_ROOT, ?int $ttlMinutesOverride = null, ?callable $httpClient = null, bool $includeVerifyPending = true, bool $queryGateway = true): array {
  $pdo = fi_shop_orders_pdo($root);
  if ($pdo === null) return ['ok' => false, 'error' => 'sql_required', 'expired' => 0, 'verified_paid' => 0, 'kept_pending' => 0];
  $cfg = fi_shop_settings_read($root);
  $ttl = $ttlMinutesOverride !== null ? max(0, $ttlMinutesOverride) : max(5, min(1440, (int)($cfg['order_expire_minutes'] ?? 20)));
  $cutoff = gmdate('c', time() - ($ttl * 60));
  $tOrders = fi_db_table('shop_orders', $root);

  $verifiedPaid = 0;
  $keptPending = 0;

  // 1. Re-verify orders currently stuck in verify_pending ONLY in cron/explicit calls (never inline during checkout)
  if ($includeVerifyPending && $queryGateway) {
    $stVp = $pdo->prepare("SELECT id, order_number, payment_method, gateway_authority FROM {$tOrders}
      WHERE payment_method IN ('zarinpal', 'zibal') AND payment_status = 'verify_pending' LIMIT 30");
    $stVp->execute();
    foreach ($stVp->fetchAll() ?: [] as $vp) {
      $auth = trim((string)($vp['gateway_authority'] ?? ''));
      if ($auth === '') { $keptPending++; continue; }
      $vres = fi_shop_gateway_verify((string)$vp['payment_method'], $auth, true, $root, $httpClient, true);
      if (($vres['state'] ?? '') === 'paid') $verifiedPaid++;
      elseif (($vres['state'] ?? '') === 'verify_pending') $keptPending++;
    }
  }

  // 2. Sweep pending_payment orders older than TTL — ALWAYS query gateway first if authority exists
  $st = $pdo->prepare("SELECT id, order_number, payment_method, gateway_authority FROM {$tOrders}
    WHERE payment_method IN ('zarinpal', 'zibal')
      AND payment_status = 'pending'
      AND order_status = 'pending_payment'
      AND stock_deducted = 1
      AND created_at <= :cut
    LIMIT 50");
  $st->execute([':cut' => $cutoff]);
  $rows = $st->fetchAll() ?: [];

  $expired = 0;
  foreach ($rows as $r) {
    $oid = (int)$r['id'];
    $auth = trim((string)($r['gateway_authority'] ?? ''));
    if ($auth !== '') {
      if (!$queryGateway) { $keptPending++; continue; }
      $vres = fi_shop_gateway_verify((string)$r['payment_method'], $auth, true, $root, $httpClient, true);
      if (($vres['state'] ?? '') === 'paid') { $verifiedPaid++; continue; }
      if (($vres['state'] ?? '') === 'verify_pending') { $keptPending++; continue; }
      if (($vres['state'] ?? '') === 'failed') { $expired++; continue; }
    }
    $done = false;
    fi_db_transaction(static function (PDO $db) use ($oid, $tOrders, $root, &$done): void {
      $up = $db->prepare("UPDATE {$tOrders} SET payment_status = 'failed', order_status = 'cancelled', updated_at = :up WHERE id = :id AND payment_status = 'pending' AND order_status = 'pending_payment'");
      $up->execute([':up' => gmdate('c'), ':id' => $oid]);
      if ($up->rowCount() === 1) {
        fi_shop_order_restore_stock_tx($db, $oid, $root);
        $done = true;
      }
    }, $root);
    if ($done) {
      $expired++;
      fi_audit_log('shop_order_expired', (string)$r['order_number'], ['ttl_min' => $ttl], $root);
    }
  }
  return ['ok' => true, 'expired' => $expired, 'verified_paid' => $verifiedPaid, 'kept_pending' => $keptPending, 'cutoff' => $cutoff];
}

/** Schedule non-blocking post-response gateway sweep so abandoned orders expire without cron or customer delay. */
function fi_shop_orders_schedule_async_sweep(string $root = FASTILIE_ROOT, ?int $ttlOverride = null, ?callable $httpClient = null): bool {
  static $scheduled = [];
  $key = rtrim($root, '/');
  if (!empty($scheduled[$key]) && $httpClient === null) return false;
  $stamp = $key . '/storage/modules/shop/last_async_sweep.txt';
  if ($ttlOverride === null && $httpClient === null && is_file($stamp) && (time() - (int)@filemtime($stamp)) < 60) return false;
  if (!is_dir(dirname($stamp))) @mkdir(dirname($stamp), 0750, true);
  @file_put_contents($stamp, (string)time(), LOCK_EX);
  @chmod($stamp, 0600);
  $scheduled[$key] = true;
  register_shutdown_function(static function () use ($root, $ttlOverride, $httpClient): void {
    if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
    @fi_shop_orders_expire_abandoned($root, $ttlOverride, $httpClient, true, true);
  });
  return true;
}

/** Lazy throttled sweep (at most once per 60s) so shared hosts without cron still release abandoned stock. */
function fi_shop_orders_maybe_sweep(string $root = FASTILIE_ROOT): void {
  $stamp = rtrim($root, '/') . '/storage/modules/shop/last_sweep.txt';
  if (is_file($stamp) && (time() - (int)@filemtime($stamp)) < 60) return;
  if (!is_dir(dirname($stamp))) @mkdir(dirname($stamp), 0750, true);
  @file_put_contents($stamp, (string)time(), LOCK_EX);
  @chmod($stamp, 0600);
  // Never block customer checkouts with gateway HTTP re-queries; schedule post-response sweep if gateway orders exist
  $sw = @fi_shop_orders_expire_abandoned($root, null, null, false, false);
  if (is_array($sw) && (int)($sw['kept_pending'] ?? 0) > 0) {
    fi_shop_orders_schedule_async_sweep($root);
  }
}
