<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('shop', 'api', FASTILIE_ROOT);
require_once __DIR__ . '/orders-core.php';

if (!fi_db_is_sql(FASTILIE_ROOT)) {
  fi_json([
    'ok' => false,
    'error' => 'sql_required',
    'message' => 'ماژول فروشگاه برای امنیت موجودی و پرداخت نیازمند دیتابیس SQLite یا MySQL است. از بخش دیتابیس آن را فعال کنید.',
  ], 409);
}

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
  $action = (string)($_GET['action'] ?? 'catalog');
  if (in_array($action, ['catalog', 'product', 'cart', 'checkout_config'], true) && function_exists('fi_shop_orders_maybe_sweep')) {
    fi_shop_orders_maybe_sweep(FASTILIE_ROOT);
  }

  if ($action === 'catalog') {
    $attrIn = is_array($_GET['attr'] ?? null) ? $_GET['attr'] : [];
    $filters = [
      'category' => (string)($_GET['category'] ?? ''),
      'q' => (string)($_GET['q'] ?? ''),
      'in_stock' => !empty($_GET['in_stock']),
      'min_price' => $_GET['min_price'] ?? '',
      'max_price' => $_GET['max_price'] ?? '',
      'attributes' => $attrIn,
      'sort' => (string)($_GET['sort'] ?? 'newest'),
      'limit' => (int)($_GET['limit'] ?? 40),
      'offset' => (int)($_GET['offset'] ?? 0),
    ];
    fi_json([
      'ok' => true,
      'categories' => fi_shop_categories_list(FASTILIE_ROOT),
      'facets' => fi_shop_attribute_facets($filters['category'] !== '' ? $filters['category'] : null, FASTILIE_ROOT),
      'total' => fi_shop_products_count($filters, true, FASTILIE_ROOT),
      'products' => fi_shop_products_list($filters, true, FASTILIE_ROOT),
    ]);
  }

  if ($action === 'product') {
    $slug = trim((string)($_GET['slug'] ?? ''));
    $id = (int)($_GET['id'] ?? 0);
    $prod = $id > 0 ? fi_shop_product_find($id, true, FASTILIE_ROOT) : ($slug !== '' ? fi_shop_product_find($slug, true, FASTILIE_ROOT) : null);
    if ($prod === null) {
      fi_json(['ok' => false, 'error' => 'not_found', 'message' => 'محصول پیدا نشد.'], 404);
    }
    fi_json(['ok' => true, 'product' => $prod]);
  }

  if ($action === 'cart') {
    $tok = fi_shop_cart_token_hash();
    $raw = fi_shop_cart_load_raw($tok['hash'], FASTILIE_ROOT);
    fi_json(['ok' => true, 'cart' => fi_shop_cart_calculate($raw, FASTILIE_ROOT)]);
  }

  if ($action === 'checkout_config') {
    fi_json(['ok' => true] + fi_shop_settings_public(FASTILIE_ROOT));
  }

  if ($action === 'my_orders') {
    fi_start_session();
    $uid = function_exists('fi_users_current_id') ? (string)(fi_users_current_id() ?? '') : '';
    if ($uid === '') {
      fi_json(['ok' => false, 'error' => 'auth_required', 'message' => 'برای مشاهده سفارش‌ها ابتدا وارد حساب کاربری شوید.'], 401);
    }
    fi_json([
      'ok' => true,
      'orders' => fi_shop_orders_list(['user_id' => $uid, 'limit' => 50], true, FASTILIE_ROOT),
    ]);
  }

  if ($action === 'admin_overview') {
    fi_require_perm('shop');
    fi_json([
      'ok' => true,
      'categories' => fi_shop_categories_list(FASTILIE_ROOT),
      'products' => fi_shop_products_list(['limit' => 100], false, FASTILIE_ROOT),
      'coupons' => fi_shop_coupons_list(FASTILIE_ROOT),
      'shipping' => fi_shop_shipping_list(false, FASTILIE_ROOT),
    ]);
  }

  if ($action === 'admin_products') {
    fi_require_perm('shop');
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = max(1, min(100, (int)($_GET['per_page'] ?? 20)));
    $flt = [
      'q' => (string)($_GET['q'] ?? ''),
      'status' => (string)($_GET['status'] ?? ''),
      'limit' => $perPage,
      'offset' => ($page - 1) * $perPage,
    ];
    $total = fi_shop_products_count($flt, false, FASTILIE_ROOT);
    fi_json([
      'ok' => true,
      'items' => fi_shop_products_list($flt, false, FASTILIE_ROOT),
      'total' => $total,
      'page' => $page,
      'per_page' => $perPage,
      'total_pages' => max(1, (int)ceil($total / $perPage)),
    ]);
  }

  if ($action === 'products_export_csv') {
    fi_require_perm('shop');
    $csv = fi_shop_products_export_price_csv(FASTILIE_ROOT);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="fastilie-products-price-stock-' . gmdate('Ymd') . '.csv"');
    header('Cache-Control: private, no-store');
    echo $csv;
    exit;
  }

  if ($action === 'orders_export_csv') {
    fi_require_perm('orders');
    $csv = fi_shop_orders_export_csv([
      'q' => trim((string)($_GET['q'] ?? '')),
      'order_status' => trim((string)($_GET['order_status'] ?? '')),
    ], FASTILIE_ROOT);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="fastilie-orders-' . gmdate('Ymd') . '.csv"');
    header('Cache-Control: private, no-store');
    echo $csv;
    exit;
  }

  if ($action === 'orders_list') {
    fi_require_perm('orders');
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = max(1, min(100, (int)($_GET['per_page'] ?? $_GET['limit'] ?? 25)));
    $flt = [
      'q' => (string)($_GET['q'] ?? ''),
      'order_status' => (string)($_GET['order_status'] ?? ''),
      'payment_status' => (string)($_GET['payment_status'] ?? ''),
      'limit' => $perPage,
      'offset' => ($page - 1) * $perPage,
    ];
    $total = fi_shop_orders_count($flt, FASTILIE_ROOT);
    fi_json([
      'ok' => true,
      'orders' => fi_shop_orders_list($flt, false, FASTILIE_ROOT),
      'total' => $total,
      'page' => $page,
      'per_page' => $perPage,
      'total_pages' => max(1, (int)ceil($total / $perPage)),
    ]);
  }

  if ($action === 'receipt_image') {
    fi_require_perm('orders');
    $oid = (int)($_GET['order_id'] ?? 0);
    $pdo = fi_shop_pdo(FASTILIE_ROOT);
    if ($pdo === null || $oid <= 0) { http_response_code(404); exit; }
    $tOrders = fi_db_table('shop_orders', FASTILIE_ROOT);
    $st = $pdo->prepare("SELECT receipt_file FROM {$tOrders} WHERE id = :id LIMIT 1");
    $st->execute([':id' => $oid]);
    $rf = basename((string)($st->fetchColumn() ?: ''));
    $abs = FASTILIE_ROOT . '/storage/modules/shop/receipts/' . $rf;
    if ($rf === '' || !is_file($abs)) { http_response_code(404); exit; }
    $mime = 'image/jpeg';
    if (class_exists('finfo')) {
      $fi = new finfo(FILEINFO_MIME_TYPE);
      $det = (string)$fi->file($abs);
      if (in_array($det, ['image/jpeg', 'image/png', 'image/webp'], true)) $mime = $det;
    }
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . $mime);
    readfile($abs);
    exit;
  }

  if ($action === 'shop_settings') {
    fi_require_perm('orders');
    $cfg = fi_shop_settings_read(FASTILIE_ROOT);
    $cfg['zarinpal']['has_merchant_id'] = trim((string)($cfg['zarinpal']['merchant_id'] ?? '')) !== '';
    $cfg['zarinpal']['merchant_id'] = '';
    $cfg['zibal']['has_merchant'] = trim((string)($cfg['zibal']['merchant'] ?? '')) !== '';
    $cfg['zibal']['merchant'] = '';
    fi_json(['ok' => true, 'settings' => $cfg]);
  }

  fi_json(['ok' => false, 'error' => 'unknown_action'], 400);
}

if ($method !== 'POST') {
  fi_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

$contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
if (str_contains($contentType, 'application/json')) {
  $in = fi_read_json_body(1048576, true);
  if (!is_array($in)) {
    fi_json(['ok' => false, 'error' => 'invalid_json', 'message' => 'بدنه JSON نامعتبر است.'], 400);
  }
} else {
  $in = $_POST;
}

$action = (string)($in['action'] ?? '');

// Public cart actions (zero price trust; strictly server-calculated)
$cartOps = [
  'cart_add' => 'add',
  'cart_update' => 'update',
  'cart_remove' => 'remove',
  'cart_clear' => 'clear',
  'cart_coupon' => 'apply_coupon',
  'cart_shipping' => 'set_shipping',
  'cart_province' => 'set_province',
];
if (isset($cartOps[$action])) {
  $tok = fi_shop_cart_token_hash();
  $res = fi_shop_cart_mutate($tok['hash'], $cartOps[$action], $in, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

// Public checkout action
if ($action === 'track_order') {
  if (!fi_shop_checkout_rate_limit(FASTILIE_ROOT, null, 20, 300)) {
    fi_json(['ok' => false, 'error' => 'rate_limited', 'message' => 'تعداد درخواست‌های پیگیری زیاد است. کمی بعد تلاش کنید.'], 429);
  }
  fi_json(fi_shop_order_track((string)($in['order_number'] ?? ''), (string)($in['customer_mobile'] ?? ''), FASTILIE_ROOT));
}

if ($action === 'checkout') {
  if (function_exists('fi_maintenance_read')) {
    $m = fi_maintenance_read(FASTILIE_ROOT);
    if (!empty($m['enabled'])) {
      fi_json(['ok' => false, 'error' => 'maintenance_mode', 'message' => $m['message']], 503);
    }
  }
  fi_start_session();
  $uid = function_exists('fi_users_current_id') ? (string)(fi_users_current_id() ?? '') : '';
  $tok = fi_shop_cart_token_hash();
  $res = fi_shop_order_create($tok['hash'], $in, $uid, FASTILIE_ROOT);
  if (empty($res['ok'])) {
    fi_json($res, 422);
  }
  $order = $res['order'];
  $pm = (string)$order['payment_method'];
  $out = ['ok' => true, 'order' => $order];

  if (($pm === 'zarinpal' || $pm === 'zibal') && (int)$order['total'] > 0) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $cb = $scheme . '://' . $host . '/modules/shop/callback.php?gateway=' . rawurlencode($pm);
    $gw = fi_shop_gateway_request($order, $cb, FASTILIE_ROOT);
    if (empty($gw['ok'])) {
      // Roll back order & restore inventory so failed gateway init doesn't lock stock
      fi_shop_order_update_status((int)$order['id'], ['order_status' => 'cancelled', 'payment_status' => 'failed'], FASTILIE_ROOT);
      fi_json(['ok' => false, 'error' => $gw['error'] ?? 'gateway_failed', 'message' => $gw['message'] ?? 'اتصال به درگاه پرداخت ناموفق بود.'], 502);
    }
    $out['payment_url'] = $gw['payment_url'] ?? '';
  } elseif ($pm === 'card_to_card') {
    $cfg = fi_shop_settings_read(FASTILIE_ROOT);
    $out['card_info'] = [
      'card_number' => (string)($cfg['card_to_card']['card_number'] ?? ''),
      'card_holder' => (string)($cfg['card_to_card']['card_holder'] ?? ''),
      'bank_name' => (string)($cfg['card_to_card']['bank_name'] ?? ''),
    ];
  }
  fi_json($out);
}

// Public card-to-card receipt upload
if ($action === 'upload_receipt') {
  if (function_exists('fi_maintenance_read') && !empty(fi_maintenance_read(FASTILIE_ROOT)['enabled'])) fi_json(['ok' => false, 'error' => 'maintenance_mode', 'message' => fi_maintenance_read(FASTILIE_ROOT)['message']], 503);

  if (!isset($_FILES['receipt']) || !is_array($_FILES['receipt'])) {
    fi_json(['ok' => false, 'error' => 'missing_file', 'message' => 'تصویر فیش انتخاب نشده است.'], 422);
  }
  $res = fi_shop_order_attach_receipt(
    (string)($in['order_number'] ?? ''),
    (string)($in['customer_mobile'] ?? ''),
    $_FILES['receipt'],
    (string)($in['receipt_note'] ?? ''),
    FASTILIE_ROOT
  );
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

// Order & payment settings management requires 'orders' permission + CSRF
if ($action === 'orders_bulk') {
  fi_require_perm('orders');
  fi_require_csrf();
  fi_json(fi_shop_orders_bulk((array)($in['ids'] ?? []), (string)($in['order_status'] ?? ''), FASTILIE_ROOT));
}

if ($action === 'products_bulk') {
  fi_require_perm('shop');
  fi_require_csrf();
  fi_json(fi_shop_products_bulk((array)($in['ids'] ?? []), (string)($in['op'] ?? ''), FASTILIE_ROOT, ['category_id' => $in['category_id'] ?? null]));
}

if ($action === 'products_csv_preview' || $action === 'products_csv_apply') {
  fi_require_perm('shop');
  fi_require_csrf();
  $csvRaw = '';
  if (isset($_FILES['csv_file']) && is_array($_FILES['csv_file']) && (int)($_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
    $tmp = (string)($_FILES['csv_file']['tmp_name'] ?? '');
    if (is_uploaded_file($tmp)) $csvRaw = (string)@file_get_contents($tmp);
  } elseif (isset($in['csv_text']) && is_string($in['csv_text'])) {
    $csvRaw = $in['csv_text'];
  }
  if (trim($csvRaw) === '') {
    fi_json(['ok' => false, 'error' => 'missing_csv', 'message' => 'لطفاً فایل CSV قیمت و موجودی را انتخاب کنید.'], 422);
  }
  $res = ($action === 'products_csv_preview')
    ? fi_shop_products_csv_preview($csvRaw, FASTILIE_ROOT)
    : fi_shop_products_csv_apply($csvRaw, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'update_order' || $action === 'save_shop_settings') {
  fi_require_perm('orders');
  fi_verify_csrf();
  if ($action === 'update_order') {
    $res = fi_shop_order_update_status((int)($in['order_id'] ?? $in['id'] ?? 0), $in, FASTILIE_ROOT);
    fi_json($res, !empty($res['ok']) ? 200 : 422);
  }
  if ($action === 'save_shop_settings') {
    $res = fi_shop_settings_save($in, FASTILIE_ROOT);
    fi_json($res, !empty($res['ok']) ? 200 : 422);
  }
}

// Catalog management mutations require 'shop' permission + CSRF
fi_require_perm('shop');
fi_verify_csrf();

if ($action === 'save_category') {
  $res = fi_shop_category_save($in, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'delete_category') {
  $res = fi_shop_category_delete((int)($in['id'] ?? 0), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'save_product') {
  $res = fi_shop_product_save($in, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'delete_product') {
  $res = fi_shop_product_delete((int)($in['id'] ?? 0), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'save_coupon') {
  $res = fi_shop_coupon_save($in, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'delete_coupon') {
  $res = fi_shop_coupon_delete((int)($in['id'] ?? 0), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'save_shipping') {
  $res = fi_shop_shipping_save($in, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'delete_shipping') {
  $res = fi_shop_shipping_delete((int)($in['id'] ?? 0), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'upload_digital') {
  if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
    fi_json(['ok' => false, 'error' => 'missing_file', 'message' => 'فایلی انتخاب نشده است.'], 422);
  }
  $f = $_FILES['file'];
  if ((int)$f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name']) || (int)$f['size'] > 50 * 1024 * 1024) {
    fi_json(['ok' => false, 'error' => 'invalid_upload', 'message' => 'آپلود فایل ناموفق است یا حجم آن بیش از ۵۰ مگابایت است.'], 422);
  }
  $ext = strtolower(pathinfo((string)($f['name'] ?? ''), PATHINFO_EXTENSION));
  $allowedExt = ['zip', 'pdf', 'epub', 'mp3', 'mp4', 'png', 'jpg', 'jpeg', 'webp', 'txt', 'docx', 'xlsx', 'pptx'];
  if (!in_array($ext, $allowedExt, true)) {
    fi_json(['ok' => false, 'error' => 'unsupported_ext', 'message' => 'پسوند این فایل برای محصول دانلودی مجاز نیست.'], 422);
  }
  $dir = FASTILIE_ROOT . '/storage/modules/shop/digital';
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
    fi_json(['ok' => false, 'error' => 'mkdir_failed'], 500);
  }
  $stored = 'dig_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
  if (!move_uploaded_file((string)$f['tmp_name'], $dir . '/' . $stored)) {
    fi_json(['ok' => false, 'error' => 'move_failed'], 500);
  }
  @chmod($dir . '/' . $stored, 0600);
  fi_json(['ok' => true, 'digital_file' => $stored, 'message' => 'فایل دانلودی در مسیر امن ذخیره شد.']);
}

if ($action === 'save_storefront_theme') {
  require_once dirname(__DIR__, 2) . '/shop/store-layout.php';
  $showPowered = array_key_exists('show_powered_by', $in) ? (bool)$in['show_powered_by'] : null;
  $res = fi_store_theme_save((string)($in['primary'] ?? ''), FASTILIE_ROOT, $showPowered);
  if (!empty($res['ok'])) {
    require_once __DIR__ . '/ssr.php';
    $res['compiled'] = fi_shop_compile_all_products(FASTILIE_ROOT);
  }
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'rebuild_ssr') {
  require_once __DIR__ . '/ssr.php';
  $cnt = fi_shop_compile_all_products(FASTILIE_ROOT);
  fi_json(['ok' => true, 'compiled' => $cnt, 'message' => "تعداد {$cnt} صفحه محصول با موفقیت بازسازی شد."]);
}

fi_json(['ok' => false, 'error' => 'unknown_action'], 400);
