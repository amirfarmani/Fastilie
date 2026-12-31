<?php
declare(strict_types=1);

require_once __DIR__ . '/webhooks.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/gateways.php';
if (!function_exists('fi_shop_pdo')) {
  require_once __DIR__ . '/shop-core.php';
}
if (!function_exists('fi_users_dir') && is_file(dirname(__DIR__) . '/users/users-core.php')) {
  require_once dirname(__DIR__) . '/users/users-core.php';
}

const FASTILIE_SHOP_MAX_RECEIPT_BYTES = 5 * 1024 * 1024; // 5 MB

/** Register Phase C SQL migrations for orders and order items. */
function fi_shop_orders_migrations(): array {
  return [
    '002_orders_and_payments' => static function (PDO $pdo, string $driver, string $prefix): void {
      $idCol = $driver === 'mysql'
        ? 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY'
        : 'INTEGER PRIMARY KEY AUTOINCREMENT';
      $tOrders = $prefix . 'shop_orders';
      $tItems  = $prefix . 'shop_order_items';

      $pdo->exec("CREATE TABLE IF NOT EXISTS {$tOrders} (
        id {$idCol},
        order_number VARCHAR(40) NOT NULL UNIQUE,
        user_id VARCHAR(64) NOT NULL DEFAULT '',
        customer_name VARCHAR(160) NOT NULL,
        customer_mobile VARCHAR(32) NOT NULL,
        customer_email VARCHAR(190) NOT NULL DEFAULT '',
        shipping_address TEXT NOT NULL,
        postal_code VARCHAR(32) NOT NULL DEFAULT '',
        note TEXT NOT NULL,
        shipping_code VARCHAR(48) NOT NULL DEFAULT '',
        shipping_title VARCHAR(160) NOT NULL DEFAULT '',
        shipping_cost BIGINT NOT NULL DEFAULT 0,
        coupon_code VARCHAR(40) NOT NULL DEFAULT '',
        discount BIGINT NOT NULL DEFAULT 0,
        subtotal BIGINT NOT NULL DEFAULT 0,
        total BIGINT NOT NULL DEFAULT 0,
        payment_method VARCHAR(32) NOT NULL DEFAULT 'cod',
        payment_status VARCHAR(32) NOT NULL DEFAULT 'pending',
        order_status VARCHAR(32) NOT NULL DEFAULT 'pending_payment',
        gateway_authority VARCHAR(190) NOT NULL DEFAULT '',
        gateway_ref_id VARCHAR(190) NOT NULL DEFAULT '',
        receipt_file VARCHAR(190) NOT NULL DEFAULT '',
        receipt_note TEXT NOT NULL,
        stock_deducted TINYINT NOT NULL DEFAULT 0,
        created_at VARCHAR(40) NOT NULL,
        updated_at VARCHAR(40) NOT NULL,
        paid_at VARCHAR(40) NOT NULL DEFAULT ''
      )");

      $pdo->exec("CREATE TABLE IF NOT EXISTS {$tItems} (
        id {$idCol},
        order_id BIGINT NOT NULL,
        product_id BIGINT NOT NULL,
        variant_id BIGINT NULL,
        title VARCHAR(190) NOT NULL,
        variant_title VARCHAR(160) NOT NULL DEFAULT '',
        sku VARCHAR(64) NOT NULL DEFAULT '',
        product_type VARCHAR(24) NOT NULL DEFAULT 'simple',
        unit_price BIGINT NOT NULL DEFAULT 0,
        qty INT NOT NULL DEFAULT 1,
        line_total BIGINT NOT NULL DEFAULT 0,
        digital_file VARCHAR(255) NOT NULL DEFAULT ''
      )");
    },
    '004_orders_tax_province' => static function (PDO $pdo, string $driver, string $prefix): void {
      $tOrders = fi_db_ident($prefix . 'shop_orders');
      $alters = [
        "ALTER TABLE {$tOrders} ADD COLUMN shipping_province VARCHAR(64) NOT NULL DEFAULT ''",
        "ALTER TABLE {$tOrders} ADD COLUMN total_weight_grams INT NOT NULL DEFAULT 0",
        "ALTER TABLE {$tOrders} ADD COLUMN tax BIGINT NOT NULL DEFAULT 0",
        "ALTER TABLE {$tOrders} ADD COLUMN tax_rate DOUBLE NOT NULL DEFAULT 0",
        "ALTER TABLE {$tOrders} ADD COLUMN tax_label VARCHAR(80) NOT NULL DEFAULT ''",
        "ALTER TABLE {$tOrders} ADD COLUMN tax_included TINYINT NOT NULL DEFAULT 0",
      ];
      foreach ($alters as $sql) {
        try { $pdo->exec($sql); } catch (Throwable $e) {}
      }
    },
    '005_order_indexes_and_tracking' => static function (PDO $pdo, string $driver, string $prefix): void {
      $tOrders = fi_db_ident($prefix . 'shop_orders');
      $tItems = fi_db_ident($prefix . 'shop_order_items');
      try { $pdo->exec("ALTER TABLE {$tOrders} ADD COLUMN tracking_code VARCHAR(120) NOT NULL DEFAULT ''"); } catch (Throwable $e) {}
      $idxs = [
        ["idx_{$tOrders}_status", $tOrders, 'order_status'],
        ["idx_{$tOrders}_pay_status", $tOrders, 'payment_status'],
        ["idx_{$tOrders}_mobile", $tOrders, 'customer_mobile'],
        ["idx_{$tOrders}_user", $tOrders, 'user_id'],
        ["idx_{$tOrders}_created", $tOrders, 'created_at'],
        ["idx_{$tItems}_order", $tItems, 'order_id'],
      ];
      foreach ($idxs as [$name, $tbl, $col]) {
        try { $pdo->exec("CREATE INDEX " . ($driver === 'sqlite' ? 'IF NOT EXISTS ' : '') . "{$name} ON {$tbl} ({$col})"); } catch (Throwable $e) {}
      }
    },
    '006_order_callback_token' => static function (PDO $pdo, string $driver, string $prefix): void {
      $tOrders = fi_db_ident($prefix . 'shop_orders');
      try { $pdo->exec("ALTER TABLE {$tOrders} ADD COLUMN callback_token VARCHAR(64) NOT NULL DEFAULT ''"); } catch (Throwable $e) {}
    },
  ];
}

fi_db_register_migrations('shop_orders', fi_shop_orders_migrations());

function fi_shop_orders_pdo(string $root = FASTILIE_ROOT): ?PDO {
  static $verified = [];
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return null;
  $tOrders = fi_db_table('shop_orders', $root);
  $cacheKey = spl_object_id($pdo) . ':' . $tOrders;
  if (!isset($verified[$cacheKey])) {
    try {
      $pdo->query("SELECT shipping_province, tax, tracking_code, callback_token FROM {$tOrders} LIMIT 1");
    } catch (Throwable $e) {
      fi_db_migrate($root);
    }
    $verified[$cacheKey] = true;
  }
  return $pdo;
}

/* ==================== SIGNED DIGITAL DOWNLOAD LINKS ==================== */

function fi_shop_download_secret(string $root = FASTILIE_ROOT): string {
  $path = rtrim($root, '/') . '/storage/modules/shop/download.key';
  $raw = @file_get_contents($path);
  if (is_string($raw) && strlen(trim($raw)) >= 32) {
    return trim($raw);
  }
  $dir = dirname($path);
  if (!is_dir($dir)) @mkdir($dir, 0750, true);
  $secret = bin2hex(random_bytes(32));
  @file_put_contents($path, $secret, LOCK_EX);
  @chmod($path, 0600);
  return $secret;
}

/** Generate a time-limited HMAC-SHA256 signed download URL for a paid order item. */
function fi_shop_download_sign(int $orderId, int $itemId, int $ttlSeconds = 86400, string $root = FASTILIE_ROOT): string {
  $exp = time() + max(60, $ttlSeconds);
  $payload = $orderId . ':' . $itemId . ':' . $exp;
  $sig = hash_hmac('sha256', $payload, fi_shop_download_secret($root));
  return '/modules/shop/download.php?o=' . $orderId . '&i=' . $itemId . '&e=' . $exp . '&s=' . $sig;
}

/** Verify a signed digital download link and return the safe file path if authorized. */
function fi_shop_download_verify(int $orderId, int $itemId, int $expires, string $sig, string $root = FASTILIE_ROOT): array {
  if ($orderId <= 0 || $itemId <= 0 || $expires < time() || !preg_match('/^[a-f0-9]{64}$/', $sig)) {
    return ['ok' => false, 'error' => 'expired_or_invalid', 'message' => 'لینک دانلود نامعتبر یا منقضی شده است.'];
  }
  $expected = hash_hmac('sha256', $orderId . ':' . $itemId . ':' . $expires, fi_shop_download_secret($root));
  if (!hash_equals($expected, $sig)) {
    return ['ok' => false, 'error' => 'bad_signature', 'message' => 'امضای امنیتی لینک دانلود معتبر نیست.'];
  }
  $pdo = fi_shop_orders_pdo($root);
  if ($pdo === null) return ['ok' => false, 'error' => 'sql_required'];
  $tOrders = fi_db_table('shop_orders', $root);
  $tItems = fi_db_table('shop_order_items', $root);
  $st = $pdo->prepare("SELECT o.payment_status, i.digital_file, i.title FROM {$tOrders} o JOIN {$tItems} i ON i.order_id = o.id WHERE o.id = :oid AND i.id = :iid LIMIT 1");
  $st->execute([':oid' => $orderId, ':iid' => $itemId]);
  $row = $st->fetch();
  if (!is_array($row) || ($row['payment_status'] ?? '') !== 'paid') {
    return ['ok' => false, 'error' => 'not_paid', 'message' => 'دانلود فایل فقط پس از تأیید پرداخت امکان‌پذیر است.'];
  }
  $safeName = basename((string)($row['digital_file'] ?? ''));
  if ($safeName === '' || !preg_match('/^[a-zA-Z0-9._-]{1,120}$/', $safeName)) {
    return ['ok' => false, 'error' => 'no_file', 'message' => 'فایل دانلودی برای این محصول ثبت نشده است.'];
  }
  $abs = rtrim($root, '/') . '/storage/modules/shop/digital/' . $safeName;
  if (!is_file($abs)) {
    return ['ok' => false, 'error' => 'file_missing', 'message' => 'فایل روی سرور پیدا نشد.'];
  }
  return ['ok' => true, 'path' => $abs, 'filename' => $safeName, 'title' => (string)$row['title']];
}

/* ==================== ORDERS HYDRATION & QUERIES ==================== */

function fi_shop_order_hydrate(array $row, PDO $pdo, bool $includeDownloadLinks = false, string $root = FASTILIE_ROOT, ?array $preloadedItems = null): array {
  if ($preloadedItems !== null) {
    $items = $preloadedItems;
  } else {
    $tItems = fi_db_table('shop_order_items', $root);
    $st = $pdo->prepare("SELECT * FROM {$tItems} WHERE order_id = :oid ORDER BY id ASC");
    $st->execute([':oid' => (int)$row['id']]);
    $items = $st->fetchAll() ?: [];
  }
  $isPaid = ($row['payment_status'] ?? '') === 'paid';
  foreach ($items as &$it) {
    $it['id'] = (int)$it['id'];
    $it['order_id'] = (int)$it['order_id'];
    $it['product_id'] = (int)$it['product_id'];
    $it['variant_id'] = $it['variant_id'] !== null ? (int)$it['variant_id'] : null;
    $it['unit_price'] = (int)$it['unit_price'];
    $it['qty'] = (int)$it['qty'];
    $it['line_total'] = (int)$it['line_total'];
    $hasDig = trim((string)($it['digital_file'] ?? '')) !== '';
    $it['has_digital_file'] = $hasDig;
    if ($includeDownloadLinks && $isPaid && $hasDig) {
      $it['download_url'] = fi_shop_download_sign((int)$row['id'], (int)$it['id'], 86400, $root);
    }
    unset($it['digital_file']);
  }
  unset($it);

  return [
    'id' => (int)$row['id'],
    'order_number' => (string)$row['order_number'],
    'user_id' => (string)$row['user_id'],
    'customer_name' => (string)$row['customer_name'],
    'customer_mobile' => (string)$row['customer_mobile'],
    'customer_email' => (string)$row['customer_email'],
    'shipping_province' => (string)($row['shipping_province'] ?? ''),
    'shipping_address' => (string)$row['shipping_address'],
    'postal_code' => (string)$row['postal_code'],
    'note' => (string)$row['note'],
    'shipping_code' => (string)$row['shipping_code'],
    'shipping_title' => (string)$row['shipping_title'],
    'shipping_cost' => (int)$row['shipping_cost'],
    'total_weight_grams' => (int)($row['total_weight_grams'] ?? 0),
    'coupon_code' => (string)$row['coupon_code'],
    'discount' => (int)$row['discount'],
    'subtotal' => (int)$row['subtotal'],
    'tax' => (int)($row['tax'] ?? 0),
    'tax_rate' => (float)($row['tax_rate'] ?? 0),
    'tax_label' => (string)($row['tax_label'] ?? ''),
    'tax_included' => !empty($row['tax_included']),
    'total' => (int)$row['total'],
    'payment_method' => (string)$row['payment_method'],
    'payment_status' => (string)$row['payment_status'],
    'order_status' => (string)$row['order_status'],
    'gateway_authority' => (string)$row['gateway_authority'],
    'callback_token' => (string)($row['callback_token'] ?? ''),
    'gateway_ref_id' => (string)$row['gateway_ref_id'],
    'tracking_code' => (string)($row['tracking_code'] ?? ''),
    'has_receipt' => trim((string)($row['receipt_file'] ?? '')) !== '',
    'receipt_note' => (string)($row['receipt_note'] ?? ''),
    'stock_deducted' => (int)($row['stock_deducted'] ?? 0) === 1,
    'created_at' => (string)$row['created_at'],
    'updated_at' => (string)$row['updated_at'],
    'paid_at' => (string)($row['paid_at'] ?? ''),
    'items' => $items,
  ];
}

function fi_shop_order_find(int|string $idOrNumber, bool $includeDownloads = false, string $root = FASTILIE_ROOT): ?array {
  $pdo = fi_shop_orders_pdo($root);
  if ($pdo === null) return null;
  $t = fi_db_table('shop_orders', $root);
  if (is_int($idOrNumber) || ctype_digit((string)$idOrNumber)) {
    $st = $pdo->prepare("SELECT * FROM {$t} WHERE id = :id LIMIT 1");
    $st->execute([':id' => (int)$idOrNumber]);
  } else {
    $st = $pdo->prepare("SELECT * FROM {$t} WHERE order_number = :num LIMIT 1");
    $st->execute([':num' => trim((string)$idOrNumber)]);
  }
  $row = $st->fetch();
  return is_array($row) ? fi_shop_order_hydrate($row, $pdo, $includeDownloads, $root) : null;
}

function fi_shop_orders_where(array $filters): array {
  $where = ['1=1'];
  $params = [];
  if (!empty($filters['user_id'])) {
    $where[] = 'user_id = :uid';
    $params[':uid'] = (string)$filters['user_id'];
  }
  if (!empty($filters['order_status'])) {
    if ($filters['order_status'] === 'pending_action') {
      $where[] = "order_status IN ('pending_payment','verify_pending','processing')";
    } else {
      $where[] = 'order_status = :os';
      $params[':os'] = (string)$filters['order_status'];
    }
  }
  if (!empty($filters['payment_status'])) {
    $where[] = 'payment_status = :ps';
    $params[':ps'] = (string)$filters['payment_status'];
  }
  if (!empty($filters['q'])) {
    $q = '%' . trim((string)$filters['q']) . '%';
    $where[] = '(order_number LIKE :q1 OR customer_name LIKE :q2 OR customer_mobile LIKE :q3 OR gateway_ref_id LIKE :q4)';
    $params[':q1'] = $q;
    $params[':q2'] = $q;
    $params[':q3'] = $q;
    $params[':q4'] = $q;
  }
  return [implode(' AND ', $where), $params];
}

function fi_shop_orders_count(array $filters = [], string $root = FASTILIE_ROOT): int {
  $pdo = fi_shop_orders_pdo($root);
  if ($pdo === null) return 0;
  $t = fi_db_table('shop_orders', $root);
  [$whereSql, $params] = fi_shop_orders_where($filters);
  $st = $pdo->prepare("SELECT COUNT(*) FROM {$t} WHERE {$whereSql}");
  $st->execute($params);
  return (int)$st->fetchColumn();
}

function fi_shop_orders_list(array $filters = [], bool $includeDownloads = false, string $root = FASTILIE_ROOT): array {
  $pdo = fi_shop_orders_pdo($root);
  if ($pdo === null) return [];
  $t = fi_db_table('shop_orders', $root);
  [$whereSql, $params] = fi_shop_orders_where($filters);
  $limit = max(1, min(100, (int)($filters['limit'] ?? 50)));
  $offset = max(0, (int)($filters['offset'] ?? 0));
  $st = $pdo->prepare("SELECT * FROM {$t} WHERE {$whereSql} ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}");
  $st->execute($params);
  $rows = $st->fetchAll() ?: [];
  $itemsByOid = [];
  if ($rows) {
    $oids = array_values(array_unique(array_map(static fn($r) => (int)$r['id'], $rows)));
    $tItems = fi_db_table('shop_order_items', $root);
    $inPh = implode(',', array_fill(0, count($oids), '?'));
    $is = $pdo->prepare("SELECT * FROM {$tItems} WHERE order_id IN ({$inPh}) ORDER BY id ASC");
    $is->execute($oids);
    foreach ($is->fetchAll() ?: [] as $ir) {
      $itemsByOid[(int)$ir['order_id']][] = $ir;
    }
  }
  return array_map(static fn($r) => fi_shop_order_hydrate($r, $pdo, $includeDownloads, $root, $itemsByOid[(int)$r['id']] ?? []), $rows);
}

/* ==================== TRANSACTIONAL CHECKOUT & INVENTORY ==================== */

function fi_shop_normalize_mobile(string $raw): string {
  if (function_exists('fi_users_normalize_mobile')) {
    return fi_users_normalize_mobile($raw);
  }
  $persian = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩'];
  $latin   = ['0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9'];
  $s = preg_replace('/[^0-9]/', '', str_replace($persian, $latin, $raw)) ?? '';
  if (str_starts_with($s, '98') && strlen($s) === 12) $s = '0' . substr($s, 2);
  return $s;
}

/** Per-IP checkout rate limiter to prevent inventory-exhaustion DoS bursts. */
function fi_shop_checkout_rate_limit(string $root = FASTILIE_ROOT, ?string $ipOverride = null, int $maxPerWindow = 15, int $windowSeconds = 300): bool {
  $ip = $ipOverride ?? fi_client_ip($root);
  $key = hash('sha256', $ip);
  $path = rtrim($root, '/') . '/storage/modules/shop/checkout-rl.json';
  $run = static function () use ($path, $key, $maxPerWindow, $windowSeconds): bool {
    $now = time();
    $data = [];
    $raw = @file_get_contents($path);
    if (is_string($raw) && $raw !== '') {
      $dec = json_decode($raw, true);
      if (is_array($dec)) $data = $dec;
    }
    $hits = array_values(array_filter((array)($data[$key] ?? []), static fn($t) => is_int($t) && ($now - $t) < $windowSeconds));
    if (count($hits) >= $maxPerWindow) {
      return false;
    }
    $hits[] = $now;
    $data[$key] = $hits;
    // Prune stale keys
    if (count($data) > 500) {
      foreach ($data as $k => $arr) {
        $f = array_filter((array)$arr, static fn($t) => is_int($t) && ($now - $t) < $windowSeconds);
        if (!$f) unset($data[$k]); else $data[$k] = array_values($f);
      }
    }
    $dir = dirname($path);
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    @file_put_contents($path, json_encode($data), LOCK_EX);
    return true;
  };
  return function_exists('fi_with_lock') ? (bool)fi_with_lock('shop_checkout_rl', $run, $root) : $run();
}

require_once __DIR__ . '/orders-ops.php';
require_once __DIR__ . '/orders-tools.php';
