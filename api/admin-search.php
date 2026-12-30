<?php
declare(strict_types=1);
/**
 * Live Admin Command Palette Search Endpoint (RBAC-filtered).
 * Returns live products, orders, blog posts, and customers for Ctrl+K.
 */
require dirname(__DIR__) . '/core.php';
fi_start_session();
if (!fi_logged_in()) {
  fi_json(['ok' => false, 'error' => 'unauthorized'], 401);
}

$q = trim((string)($_GET['q'] ?? ''));
$cat = trim((string)($_GET['cat'] ?? 'all'));
if (!in_array($cat, ['all', 'products', 'orders', 'posts', 'customers'], true)) {
  $cat = 'all';
}

$norm = static function (string $s): string {
  $s = mb_strtolower($s, 'UTF-8');
  $s = str_replace(['ي', 'ى', 'ك', "\u{200C}"], ['ی', 'ی', 'ک', ' '], $s);
  $s = str_replace(['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'], ['0','1','2','3','4','5','6','7','8','9'], $s);
  return trim((string)preg_replace('/\s+/u', ' ', $s));
};
$needle = $norm($q);
$matches = static function (string $hay) use ($needle, $norm): bool {
  if ($needle === '') return true;
  return str_contains($norm($hay), $needle);
};

$modOn = static fn(string $slug): bool => !function_exists('fi_module_enabled') || fi_module_enabled($slug, FASTILIE_ROOT);
$items = [];

// 1. Shop Products
if (($cat === 'all' || $cat === 'products') && $modOn('shop') && fi_admin_can('shop')) {
  $prodFile = FASTILIE_ROOT . '/modules/shop/shop-core.php';
  if (is_file($prodFile)) {
    require_once $prodFile;
    if (function_exists('fi_shop_products_list') && function_exists('fi_db_is_sql') && fi_db_is_sql(FASTILIE_ROOT)) {
      try {
        $prods = fi_shop_products_list(['q' => $q, 'limit' => 6], false, FASTILIE_ROOT);
        foreach ($prods as $p) {
          $title = (string)($p['title'] ?? '');
          if ($title === '') continue;
          $price = number_format((int)($p['price'] ?? 0));
          $catName = trim((string)($p['category'] ?? 'محصول فروشگاه'));
          $items[] = [
            'cat' => 'products',
            'group' => 'محصولات فروشگاه',
            'title' => $title,
            'sub' => $catName . ' · ' . $price . ' تومان',
            'href' => '/modules/shop/admin.php?tab=products&q=' . rawurlencode($title),
            'icon' => 'shopping-bag',
          ];
        }
      } catch (Throwable $e) {
        // Ignore DB read issues in quick search
      }
    }
  }
}

// 2. Shop Orders
if (($cat === 'all' || $cat === 'orders') && $modOn('shop') && fi_admin_can('orders')) {
  $ordFile = FASTILIE_ROOT . '/modules/shop/orders-core.php';
  if (is_file($ordFile)) {
    require_once $ordFile;
    if (function_exists('fi_shop_orders_list') && function_exists('fi_db_is_sql') && fi_db_is_sql(FASTILIE_ROOT)) {
      try {
        $ords = fi_shop_orders_list(['q' => $q, 'limit' => 5], false, FASTILIE_ROOT);
        foreach ($ords as $o) {
          $code = (string)($o['order_code'] ?? ('#' . (int)($o['id'] ?? 0)));
          $buyer = trim((string)($o['customer_name'] ?? 'خریدار'));
          $tot = number_format((int)($o['total'] ?? 0));
          $items[] = [
            'cat' => 'orders',
            'group' => 'سفارش‌ها',
            'title' => 'سفارش ' . $code . ' — ' . $buyer,
            'sub' => $tot . ' تومان',
            'href' => '/modules/shop/admin.php?tab=orders&order_id=' . (int)($o['id'] ?? 0),
            'icon' => 'activity',
          ];
        }
      } catch (Throwable $e) {
        // Ignore DB read issues in quick search
      }
    }
  }
}

// 3. Blog Posts
if (($cat === 'all' || $cat === 'posts') && $modOn('blog') && fi_admin_can('blog')) {
  $bData = json_decode((string)@file_get_contents(fi_module_data_dir('blog') . '/data.json'), true);
  $posts = is_array($bData['posts'] ?? null) ? $bData['posts'] : [];
  $pCount = 0;
  foreach ($posts as $p) {
    if (!is_array($p)) continue;
    $title = trim((string)($p['title'] ?? ''));
    $slug = trim((string)($p['slug'] ?? ''));
    if ($title === '' || !$matches($title . ' ' . $slug . ' ' . (string)($p['category'] ?? ''))) continue;
    $st = (($p['status'] ?? 'draft') === 'published') ? 'منتشرشده' : 'پیش‌نویس';
    $items[] = [
      'cat' => 'posts',
      'group' => 'مقالات و نوشته‌ها',
      'title' => $title,
      'sub' => $st . (!empty($p['category']) ? (' · ' . (string)$p['category']) : ''),
      'href' => '/modules/blog/admin.php?edit=' . rawurlencode($slug),
      'icon' => 'pen-tool',
    ];
    if (++$pCount >= 6) break;
  }
}

// 4. Customers / Users
if (($cat === 'all' || $cat === 'customers') && $modOn('users') && fi_admin_can('users')) {
  $uFile = FASTILIE_ROOT . '/modules/users/users-core.php';
  if (is_file($uFile)) {
    require_once $uFile;
    if (function_exists('fi_users_index_read')) {
      $users = fi_users_index_read(FASTILIE_ROOT);
      $uCount = 0;
      foreach ($users as $uid => $u) {
        if (!is_array($u)) continue;
        $name = trim((string)($u['name'] ?? $u['full_name'] ?? ''));
        $email = trim((string)($u['email'] ?? ''));
        $phone = trim((string)($u['phone'] ?? $u['mobile'] ?? ''));
        $label = $name !== '' ? $name : ($email !== '' ? $email : $phone);
        if ($label === '' || !$matches($label . ' ' . $email . ' ' . $phone)) continue;
        $items[] = [
          'cat' => 'customers',
          'group' => 'مخاطبان',
          'title' => $label,
          'sub' => trim($phone . ($phone && $email ? ' · ' : '') . $email),
          'href' => '/modules/users/admin.php?view=' . rawurlencode((string)($u['id'] ?? $uid)),
          'icon' => 'users',
        ];
        if (++$uCount >= 5) break;
      }
    }
  }
}

fi_json(['ok' => true, 'items' => $items]);
