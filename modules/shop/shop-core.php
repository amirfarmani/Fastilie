<?php
declare(strict_types=1);

/**
 * Fastilie Shop Core (Phase B: Catalog, Variants, Digital Products, Categories, Coupons, Shipping, Cart)
 * Strictly requires SQLite or MySQL (via db.php) for ACID integrity.
 */

require_once __DIR__ . '/ssr.php';

const FASTILIE_SHOP_MAX_CART_ITEMS = 50;
const FASTILIE_SHOP_MAX_QTY_PER_ITEM = 99;

function fi_shop_migrations(): array {
  return [
    '001_catalog_and_cart' => static function (PDO $pdo, string $driver, string $prefix): void {
      $pk = fi_db_pk_ddl($driver);
      $suf = fi_db_table_suffix($driver);

      $tCat = fi_db_ident($prefix . 'shop_categories');
      $tProd = fi_db_ident($prefix . 'shop_products');
      $tVar = fi_db_ident($prefix . 'shop_variants');
      $tCoup = fi_db_ident($prefix . 'shop_coupons');
      $tShip = fi_db_ident($prefix . 'shop_shipping');
      $tCart = fi_db_ident($prefix . 'shop_carts');

      $pdo->exec("CREATE TABLE IF NOT EXISTS {$tCat} (
        id {$pk},
        parent_id BIGINT NULL,
        slug VARCHAR(96) NOT NULL UNIQUE,
        name VARCHAR(120) NOT NULL,
        description TEXT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        created_at VARCHAR(40) NOT NULL
      ){$suf}");

      $pdo->exec("CREATE TABLE IF NOT EXISTS {$tProd} (
        id {$pk},
        category_id BIGINT NULL,
        slug VARCHAR(120) NOT NULL UNIQUE,
        sku VARCHAR(64) NOT NULL DEFAULT '',
        title VARCHAR(190) NOT NULL,
        type VARCHAR(20) NOT NULL DEFAULT 'simple',
        price BIGINT NOT NULL DEFAULT 0,
        sale_price BIGINT NULL,
        stock INT NOT NULL DEFAULT 0,
        manage_stock TINYINT NOT NULL DEFAULT 1,
        excerpt TEXT NULL,
        description TEXT NULL,
        image VARCHAR(500) NOT NULL DEFAULT '',
        gallery_json TEXT NULL,
        digital_file VARCHAR(255) NOT NULL DEFAULT '',
        status VARCHAR(20) NOT NULL DEFAULT 'published',
        created_at VARCHAR(40) NOT NULL,
        updated_at VARCHAR(40) NOT NULL
      ){$suf}");

      $pdo->exec("CREATE TABLE IF NOT EXISTS {$tVar} (
        id {$pk},
        product_id BIGINT NOT NULL,
        sku VARCHAR(64) NOT NULL DEFAULT '',
        title VARCHAR(160) NOT NULL,
        attributes_json TEXT NULL,
        price BIGINT NOT NULL DEFAULT 0,
        sale_price BIGINT NULL,
        stock INT NOT NULL DEFAULT 0,
        created_at VARCHAR(40) NOT NULL
      ){$suf}");

      $pdo->exec("CREATE TABLE IF NOT EXISTS {$tCoup} (
        id {$pk},
        code VARCHAR(64) NOT NULL UNIQUE,
        kind VARCHAR(20) NOT NULL DEFAULT 'percent',
        amount BIGINT NOT NULL DEFAULT 0,
        min_order BIGINT NOT NULL DEFAULT 0,
        max_discount BIGINT NULL,
        max_uses INT NULL,
        used_count INT NOT NULL DEFAULT 0,
        expires_at VARCHAR(40) NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'active',
        created_at VARCHAR(40) NOT NULL
      ){$suf}");

      $pdo->exec("CREATE TABLE IF NOT EXISTS {$tShip} (
        id {$pk},
        code VARCHAR(48) NOT NULL UNIQUE,
        title VARCHAR(120) NOT NULL,
        cost BIGINT NOT NULL DEFAULT 0,
        free_over BIGINT NULL,
        enabled TINYINT NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0
      ){$suf}");

      $pdo->exec("CREATE TABLE IF NOT EXISTS {$tCart} (
        id {$pk},
        token_hash VARCHAR(64) NOT NULL UNIQUE,
        user_id VARCHAR(64) NOT NULL DEFAULT '',
        items_json TEXT NOT NULL,
        coupon_code VARCHAR(64) NOT NULL DEFAULT '',
        shipping_code VARCHAR(48) NOT NULL DEFAULT '',
        updated_at VARCHAR(40) NOT NULL
      ){$suf}");

      if ($driver === 'sqlite') {
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_{$tProd}_status ON {$tProd} (status)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_{$tProd}_cat ON {$tProd} (category_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_{$tVar}_prod ON {$tVar} (product_id)");
      } else {
        try { $pdo->exec("CREATE INDEX idx_{$tProd}_status ON {$tProd} (status)"); } catch (Throwable $e) {}
        try { $pdo->exec("CREATE INDEX idx_{$tProd}_cat ON {$tProd} (category_id)"); } catch (Throwable $e) {}
        try { $pdo->exec("CREATE INDEX idx_{$tVar}_prod ON {$tVar} (product_id)"); } catch (Throwable $e) {}
      }

      // Seed default shipping methods if table is empty
      $cnt = (int)$pdo->query("SELECT COUNT(*) FROM {$tShip}")->fetchColumn();
      if ($cnt === 0) {
        $ins = $pdo->prepare("INSERT INTO {$tShip} (code, title, cost, free_over, enabled, sort_order) VALUES (:c, :t, :cost, :free, 1, :ord)");
        $ins->execute([':c' => 'pishtaz', ':t' => 'پست پیشتاز سراسری', ':cost' => 65000, ':free' => 1500000, ':ord' => 1]);
        $ins->execute([':c' => 'courier', ':t' => 'پیک شهری', ':cost' => 85000, ':free' => 2000000, ':ord' => 2]);
      }
    },
    '003_iran_shipping_tax_attributes' => static function (PDO $pdo, string $driver, string $prefix): void {
      $tProd = fi_db_ident($prefix . 'shop_products');
      $tShip = fi_db_ident($prefix . 'shop_shipping');
      $tCart = fi_db_ident($prefix . 'shop_carts');

      $alters = [
        "ALTER TABLE {$tProd} ADD COLUMN weight_grams INT NOT NULL DEFAULT 0",
        "ALTER TABLE {$tProd} ADD COLUMN taxable TINYINT NOT NULL DEFAULT 1",
        "ALTER TABLE {$tProd} ADD COLUMN attributes_json TEXT NULL",
        "ALTER TABLE {$tShip} ADD COLUMN base_weight_grams INT NOT NULL DEFAULT 1000",
        "ALTER TABLE {$tShip} ADD COLUMN per_kg_cost BIGINT NOT NULL DEFAULT 0",
        "ALTER TABLE {$tShip} ADD COLUMN max_weight_grams INT NOT NULL DEFAULT 0",
        "ALTER TABLE {$tShip} ADD COLUMN provinces_json TEXT NULL",
        "ALTER TABLE {$tShip} ADD COLUMN province_rates_json TEXT NULL",
        "ALTER TABLE {$tCart} ADD COLUMN province VARCHAR(64) NOT NULL DEFAULT ''",
      ];
      foreach ($alters as $sql) {
        try { $pdo->exec($sql); } catch (Throwable $e) {}
      }
    },
  ];
}

fi_db_register_migrations('shop', fi_shop_migrations());

function fi_shop_pdo(string $root = FASTILIE_ROOT): ?PDO {
  if (!fi_db_is_sql($root)) {
    return null;
  }
  $pdo = fi_db($root);
  if ($pdo === null) return null;
  $tProd = fi_db_table('shop_products', $root);
  $tCart = fi_db_table('shop_carts', $root);
  try {
    $pdo->query("SELECT weight_grams, taxable, attributes_json FROM {$tProd} LIMIT 1");
    $pdo->query("SELECT province FROM {$tCart} LIMIT 1");
  } catch (Throwable $e) {
    fi_db_migrate($root);
  }
  return $pdo;
}

/** Canonical list of all 31 Iranian provinces. */
function fi_shop_iran_provinces(): array {
  return [
    'آذربایجان شرقی', 'آذربایجان غربی', 'اردبیل', 'اصفهان', 'البرز', 'ایلام',
    'بوشهر', 'تهران', 'چهارمحال و بختیاری', 'خراسان جنوبی', 'خراسان رضوی', 'خراسان شمالی',
    'خوزستان', 'زنجان', 'سمنان', 'سیستان و بلوچستان', 'فارس', 'قزوین',
    'قم', 'کردستان', 'کرمان', 'کرمانشاه', 'کهگیلویه و بویراحمد', 'گلستان',
    'گیلان', 'لرستان', 'مازندران', 'مرکزی', 'هرمزگان', 'همدان', 'یزد',
  ];
}

function fi_shop_normalize_fa(string $s): string {
  $s = str_replace(['ي', 'ك', 'ة', 'ۀ', 'ؤ', 'إ', 'أ'], ['ی', 'ک', 'ه', 'ه', 'و', 'ا', 'ا'], trim($s));
  return preg_replace('/\s+/u', ' ', $s) ?? $s;
}

function fi_shop_normalize_province(string $raw): string {
  $n = fi_shop_normalize_fa($raw);
  if ($n === '') return '';
  foreach (fi_shop_iran_provinces() as $prov) {
    if ($n === $prov) return $prov;
  }
  return '';
}

function fi_shop_normalize_attributes(array $raw): array {
  $out = [];
  $seen = [];
  foreach ($raw as $item) {
    if (!is_array($item)) continue;
    $name = mb_substr(fi_shop_normalize_fa((string)($item['name'] ?? '')), 0, 64);
    $val = mb_substr(fi_shop_normalize_fa((string)($item['value'] ?? '')), 0, 120);
    if ($name === '' || $val === '') continue;
    $k = $name . '|' . $val;
    if (isset($seen[$k])) continue;
    $seen[$k] = true;
    $out[] = [
      'name' => $name,
      'value' => $val,
      'filterable' => array_key_exists('filterable', $item) ? (bool)$item['filterable'] : true,
    ];
    if (count($out) >= 30) break;
  }
  return $out;
}

/** Read tax configuration directly from shop settings without circular dependency on orders-core. */
function fi_shop_tax_config(string $root = FASTILIE_ROOT): array {
  $def = [
    'enabled' => false,
    'rate' => 10.0,
    'label' => 'مالیات بر ارزش افزوده',
    'apply_to_shipping' => false,
    'included_in_price' => false,
  ];
  $path = rtrim($root, '/') . '/storage/modules/shop/settings.json';
  $raw = @file_get_contents($path);
  if (!is_string($raw) || $raw === '') return $def;
  $dec = json_decode($raw, true);
  if (!is_array($dec) || !is_array($dec['tax'] ?? null)) return $def;
  $t = $dec['tax'];
  return [
    'enabled' => !empty($t['enabled']),
    'rate' => max(0.0, min(100.0, (float)($t['rate'] ?? 10.0))),
    'label' => mb_substr(trim((string)($t['label'] ?? 'مالیات بر ارزش افزوده')), 0, 80) ?: 'مالیات بر ارزش افزوده',
    'apply_to_shipping' => !empty($t['apply_to_shipping']),
    'included_in_price' => !empty($t['included_in_price']),
  ];
}

function fi_shop_slug(string $raw, int $maxLen = 100): ?string {
  $s = strtolower(trim($raw));
  $s = preg_replace('/[^a-z0-9-]+/', '-', $s) ?? '';
  $s = trim($s, '-');
  if ($s === '' || strlen($s) > $maxLen || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $s)) {
    return null;
  }
  return $s;
}

function fi_shop_safe_image(string $v): string {
  $v = trim($v);
  if ($v === '') return '';
  if (strlen($v) > 500 || !preg_match('#^(https?://|/)#i', $v)) return '';
  return $v;
}

function fi_shop_effective_price(int $price, ?int $salePrice): int {
  if ($salePrice !== null && $salePrice >= 0 && $salePrice < $price) {
    return $salePrice;
  }
  return max(0, $price);
}

/* ==================== CATEGORIES ==================== */

function fi_shop_categories_list(string $root = FASTILIE_ROOT): array {
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return [];
  $t = fi_db_table('shop_categories', $root);
  return $pdo->query("SELECT * FROM {$t} ORDER BY sort_order ASC, id ASC")->fetchAll() ?: [];
}

function fi_shop_category_save(array $in, string $root = FASTILIE_ROOT): array {
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return ['ok' => false, 'error' => 'sql_required', 'message' => 'برای فروشگاه ابتدا SQLite یا MySQL را در بخش دیتابیس فعال کنید.'];

  $id = (int)($in['id'] ?? 0);
  $name = mb_substr(trim((string)($in['name'] ?? '')), 0, 120);
  $slug = fi_shop_slug((string)($in['slug'] ?? ''), 96);
  if ($name === '' || $slug === null) {
    return ['ok' => false, 'error' => 'invalid_category', 'message' => 'نام و نشانی انگلیسی (Slug) دسته‌بندی الزامی است.'];
  }
  $parentId = !empty($in['parent_id']) ? (int)$in['parent_id'] : null;
  if ($parentId !== null && $parentId === $id) $parentId = null;
  $desc = mb_substr(trim((string)($in['description'] ?? '')), 0, 1000);
  $sort = (int)($in['sort_order'] ?? 0);
  $t = fi_db_table('shop_categories', $root);

  try {
    if ($id > 0) {
      $st = $pdo->prepare("UPDATE {$t} SET parent_id = :p, slug = :s, name = :n, description = :d, sort_order = :o WHERE id = :id");
      $st->execute([':p' => $parentId, ':s' => $slug, ':n' => $name, ':d' => $desc, ':o' => $sort, ':id' => $id]);
    } else {
      $st = $pdo->prepare("INSERT INTO {$t} (parent_id, slug, name, description, sort_order, created_at) VALUES (:p, :s, :n, :d, :o, :ts)");
      $st->execute([':p' => $parentId, ':s' => $slug, ':n' => $name, ':d' => $desc, ':o' => $sort, ':ts' => gmdate('c')]);
      $id = (int)$pdo->lastInsertId();
    }
    return ['ok' => true, 'id' => $id, 'message' => 'دسته‌بندی ذخیره شد.'];
  } catch (Throwable $e) {
    return ['ok' => false, 'error' => 'duplicate_slug', 'message' => 'نشانی (Slug) دسته‌بندی تکراری است.'];
  }
}

function fi_shop_category_delete(int $id, string $root = FASTILIE_ROOT): array {
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return ['ok' => false, 'error' => 'sql_required'];
  $tCat = fi_db_table('shop_categories', $root);
  $tProd = fi_db_table('shop_products', $root);
  fi_db_transaction(static function (PDO $db) use ($tCat, $tProd, $id): void {
    $db->prepare("UPDATE {$tProd} SET category_id = NULL WHERE category_id = :id")->execute([':id' => $id]);
    $db->prepare("UPDATE {$tCat} SET parent_id = NULL WHERE parent_id = :id")->execute([':id' => $id]);
    $db->prepare("DELETE FROM {$tCat} WHERE id = :id")->execute([':id' => $id]);
  }, $root);
  return ['ok' => true, 'message' => 'دسته‌بندی حذف شد.'];
}

/* ==================== PRODUCTS & VARIANTS ==================== */

require_once __DIR__ . '/products-core.php';
require_once __DIR__ . '/coupons-shipping.php';
require_once __DIR__ . '/cart-core.php';
