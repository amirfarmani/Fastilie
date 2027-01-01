<?php
declare(strict_types=1);

/** Products CRUD, Variants Hydration & Facets Micro-Cache (split from shop-core.php). */

function fi_shop_product_hydrate(array $row, PDO $pdo, string $root = FASTILIE_ROOT, ?array $preloadedVariants = null): array {
  if ($preloadedVariants !== null) {
    $variants = $preloadedVariants;
  } else {
    $tVar = fi_db_table('shop_variants', $root);
    $st = $pdo->prepare("SELECT * FROM {$tVar} WHERE product_id = :pid ORDER BY id ASC");
    $st->execute([':pid' => (int)$row['id']]);
    $variants = $st->fetchAll() ?: [];
  }
  foreach ($variants as &$v) {
    $v['id'] = (int)$v['id'];
    $v['product_id'] = (int)$v['product_id'];
    $v['price'] = (int)$v['price'];
    $v['sale_price'] = $v['sale_price'] !== null ? (int)$v['sale_price'] : null;
    $v['effective_price'] = fi_shop_effective_price($v['price'], $v['sale_price']);
    $v['stock'] = (int)$v['stock'];
    $v['attributes'] = json_decode((string)($v['attributes_json'] ?? '{}'), true) ?: [];
    unset($v['attributes_json']);
  }
  unset($v);

  $row['id'] = (int)$row['id'];
  $row['category_id'] = $row['category_id'] !== null ? (int)$row['category_id'] : null;
  $row['price'] = (int)$row['price'];
  $row['sale_price'] = $row['sale_price'] !== null ? (int)$row['sale_price'] : null;
  $row['effective_price'] = fi_shop_effective_price($row['price'], $row['sale_price']);
  $row['stock'] = (int)$row['stock'];
  $row['manage_stock'] = (bool)$row['manage_stock'];
  $row['weight_grams'] = max(0, (int)($row['weight_grams'] ?? 0));
  $row['taxable'] = array_key_exists('taxable', $row) ? ((int)$row['taxable'] === 1) : true;
  $row['gallery'] = json_decode((string)($row['gallery_json'] ?? '[]'), true) ?: [];
  $attrs = json_decode((string)($row['attributes_json'] ?? '[]'), true);
  $row['attributes'] = is_array($attrs) ? $attrs : [];
  $row['variants'] = $variants;
  $hasVarStock = false;
  foreach ($variants as $vv) { if ((int)$vv['stock'] > 0) { $hasVarStock = true; break; } }
  $row['in_stock'] = ($row['type'] === 'digital') || !$row['manage_stock'] || ($row['type'] === 'variable' ? $hasVarStock : $row['stock'] > 0);
  unset($row['gallery_json'], $row['attributes_json']);
  return $row;
}

function fi_shop_products_list(array $filters = [], bool $publicOnly = true, string $root = FASTILIE_ROOT): array {
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return [];
  $tProd = fi_db_table('shop_products', $root);
  $tCat = fi_db_table('shop_categories', $root);

  $where = [];
  $params = [];
  if ($publicOnly) {
    $where[] = "p.status = 'published'";
  } elseif (!empty($filters['status']) && in_array($filters['status'], ['published', 'draft'], true)) {
    $where[] = "p.status = :st";
    $params[':st'] = (string)$filters['status'];
  }
  if (!empty($filters['category'])) {
    $where[] = "c.slug = :cat";
    $params[':cat'] = (string)$filters['category'];
  }
  if (!empty($filters['category_id'])) {
    $where[] = "p.category_id = :cid";
    $params[':cid'] = (int)$filters['category_id'];
  }
  if (!empty($filters['ptype'])) {
    $pt = (string)$filters['ptype'];
    if ($pt === 'digital') {
      $where[] = "p.type = 'digital'";
    } elseif ($pt === 'physical') {
      $where[] = "p.type != 'digital'";
    } elseif ($pt === 'low_stock') {
      $where[] = "p.type != 'digital' AND p.stock < 5";
    }
  }
  if (!empty($filters['q'])) {
    $q = '%' . trim((string)$filters['q']) . '%';
    $where[] = "(p.title LIKE :q1 OR p.excerpt LIKE :q2 OR p.sku LIKE :q3 OR p.slug LIKE :q4)";
    $params[':q1'] = $q;
    $params[':q2'] = $q;
    $params[':q3'] = $q;
    $params[':q4'] = $q;
  }
  if (!empty($filters['in_stock'])) {
    $where[] = "(p.manage_stock = 0 OR p.stock > 0 OR p.type = 'variable')";
  }
  if (isset($filters['min_price']) && $filters['min_price'] !== '') {
    $where[] = "COALESCE(p.sale_price, p.price) >= :minp";
    $params[':minp'] = max(0, (int)$filters['min_price']);
  }
  if (isset($filters['max_price']) && $filters['max_price'] !== '') {
    $where[] = "COALESCE(p.sale_price, p.price) <= :maxp";
    $params[':maxp'] = max(0, (int)$filters['max_price']);
  }

  $sort = match ((string)($filters['sort'] ?? 'newest')) {
    'price_asc' => 'COALESCE(p.sale_price, p.price) ASC, p.id DESC',
    'price_desc' => 'COALESCE(p.sale_price, p.price) DESC, p.id DESC',
    'discount' => 'CASE WHEN p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.price > p.sale_price THEN (CAST(p.price - p.sale_price AS REAL) / p.price) ELSE 0 END DESC, p.id DESC',
    default => 'p.id DESC',
  };
  $limit = max(1, min(100, (int)($filters['limit'] ?? 40)));
  $offset = max(0, (int)($filters['offset'] ?? 0));
  $attrFilter = [];
  if (is_array($filters['attributes'] ?? null)) {
    foreach ($filters['attributes'] as $k => $v) {
      $nk = fi_shop_normalize_fa((string)$k);
      if ($nk === '') continue;
      $vals = is_array($v) ? $v : [$v];
      $cleanVals = [];
      foreach ($vals as $vv) {
        $nv = fi_shop_normalize_fa((string)$vv);
        if ($nv !== '') $cleanVals[] = $nv;
      }
      if ($cleanVals) $attrFilter[$nk] = $cleanVals;
    }
  }

  $sqlLimit = $attrFilter ? '' : " LIMIT {$limit} OFFSET {$offset}";
  $sql = "SELECT p.*, c.slug AS category_slug, c.name AS category_name
          FROM {$tProd} p
          LEFT JOIN {$tCat} c ON c.id = p.category_id"
    . ($where ? (' WHERE ' . implode(' AND ', $where)) : '')
    . " ORDER BY {$sort}{$sqlLimit}";

  $st = $pdo->prepare($sql);
  $st->execute($params);
  $rows = $st->fetchAll() ?: [];
  // Batch-load all variants in 1 query to eliminate N+1 queries
  $variantsByPid = [];
  if ($rows) {
    $pids = array_values(array_unique(array_map(static fn($r) => (int)$r['id'], $rows)));
    $tVar = fi_db_table('shop_variants', $root);
    $inPh = implode(',', array_fill(0, count($pids), '?'));
    $vs = $pdo->prepare("SELECT * FROM {$tVar} WHERE product_id IN ({$inPh}) ORDER BY id ASC");
    $vs->execute($pids);
    foreach ($vs->fetchAll() ?: [] as $vr) {
      $variantsByPid[(int)$vr['product_id']][] = $vr;
    }
  }
  $out = [];
  foreach ($rows as $row) {
    $hydrated = fi_shop_product_hydrate($row, $pdo, $root, $variantsByPid[(int)$row['id']] ?? []);
    if ($attrFilter) {
      $pAttrs = [];
      foreach ($hydrated['attributes'] as $pa) {
        $pn = fi_shop_normalize_fa((string)($pa['name'] ?? ''));
        $pv = fi_shop_normalize_fa((string)($pa['value'] ?? ''));
        if ($pn !== '' && $pv !== '') $pAttrs[$pn][] = $pv;
      }
      $matchedAll = true;
      foreach ($attrFilter as $fk => $wantedVals) {
        $have = $pAttrs[$fk] ?? [];
        if (!array_intersect($wantedVals, $have)) {
          $matchedAll = false;
          break;
        }
      }
      if (!$matchedAll) continue;
    }
    if ($publicOnly) {
      // Never leak internal digital file path publicly!
      $hydrated['has_digital_file'] = $hydrated['digital_file'] !== '';
      unset($hydrated['digital_file']);
    }
    $out[] = $hydrated;
  }
  if ($attrFilter) {
    $out = array_slice($out, $offset, $limit);
  }
  return $out;
}

/** Build filterable attribute facets (name -> values with counts) for storefront filtering. */

/** Clear 60-second catalog facets micro-cache whenever products or categories change. */
function fi_shop_facets_cache_clear(string $root = FASTILIE_ROOT): void {
  $f = rtrim($root, '/') . '/storage/modules/shop/facets-cache.json';
  if (is_file($f)) @unlink($f);
}

function fi_shop_attribute_facets(?string $categorySlug = null, string $root = FASTILIE_ROOT): array {
  $cacheKey = ($categorySlug !== null && $categorySlug !== '') ? $categorySlug : '__all__';
  $cachePath = rtrim($root, '/') . '/storage/modules/shop/facets-cache.json';
  if (is_file($cachePath) && (time() - (int)@filemtime($cachePath)) < 60) {
    $cached = json_decode((string)@file_get_contents($cachePath), true);
    if (is_array($cached) && isset($cached[$cacheKey]) && is_array($cached[$cacheKey])) {
      return $cached[$cacheKey];
    }
  }
  $prods = fi_shop_products_list([
    'category' => (string)($categorySlug ?? ''),
    'limit' => 500,
  ], true, $root);
  $map = [];
  foreach ($prods as $p) {
    foreach ((array)($p['attributes'] ?? []) as $a) {
      if (empty($a['filterable'])) continue;
      $n = (string)($a['name'] ?? '');
      $v = (string)($a['value'] ?? '');
      if ($n === '' || $v === '') continue;
      if (!isset($map[$n][$v])) $map[$n][$v] = 0;
      $map[$n][$v]++;
    }
  }
  $facets = [];
  foreach ($map as $name => $valCounts) {
    arsort($valCounts);
    $vals = [];
    foreach ($valCounts as $val => $cnt) {
      $vals[] = ['value' => $val, 'count' => $cnt];
    }
    $facets[] = ['name' => $name, 'values' => $vals];
  }
  $dir = dirname($cachePath);
  if (!is_dir($dir)) @mkdir($dir, 0755, true);
  $all = is_file($cachePath) ? (json_decode((string)@file_get_contents($cachePath), true) ?: []) : [];
  if (!is_array($all)) $all = [];
  $all[$cacheKey] = $facets;
  @file_put_contents($cachePath, json_encode($all, JSON_UNESCAPED_UNICODE), LOCK_EX);
  return $facets;
}

/** Count matching products for server-side pagination. */
function fi_shop_products_count(array $filters = [], bool $publicOnly = true, string $root = FASTILIE_ROOT): int {
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return 0;
  $tProd = fi_db_table('shop_products', $root);
  $tCat = fi_db_table('shop_categories', $root);

  $where = [];
  $params = [];
  if ($publicOnly) {
    $where[] = "p.status = 'published'";
  } elseif (!empty($filters['status']) && in_array($filters['status'], ['published', 'draft'], true)) {
    $where[] = "p.status = :st";
    $params[':st'] = (string)$filters['status'];
  }
  if (!empty($filters['category'])) {
    $where[] = "c.slug = :cat";
    $params[':cat'] = (string)$filters['category'];
  }
  if (!empty($filters['category_id'])) {
    $where[] = "p.category_id = :cid";
    $params[':cid'] = (int)$filters['category_id'];
  }
  if (!empty($filters['ptype'])) {
    $pt = (string)$filters['ptype'];
    if ($pt === 'digital') {
      $where[] = "p.type = 'digital'";
    } elseif ($pt === 'physical') {
      $where[] = "p.type != 'digital'";
    } elseif ($pt === 'low_stock') {
      $where[] = "p.type != 'digital' AND p.stock < 5";
    }
  }
  if (!empty($filters['q'])) {
    $q = '%' . trim((string)$filters['q']) . '%';
    $where[] = "(p.title LIKE :q1 OR p.excerpt LIKE :q2 OR p.sku LIKE :q3 OR p.slug LIKE :q4)";
    $params[':q1'] = $q;
    $params[':q2'] = $q;
    $params[':q3'] = $q;
    $params[':q4'] = $q;
  }
  if (!empty($filters['in_stock'])) {
    $where[] = "(p.manage_stock = 0 OR p.stock > 0 OR p.type = 'variable')";
  }
  if (isset($filters['min_price']) && $filters['min_price'] !== '') {
    $where[] = "COALESCE(p.sale_price, p.price) >= :minp";
    $params[':minp'] = max(0, (int)$filters['min_price']);
  }
  if (isset($filters['max_price']) && $filters['max_price'] !== '') {
    $where[] = "COALESCE(p.sale_price, p.price) <= :maxp";
    $params[':maxp'] = max(0, (int)$filters['max_price']);
  }
  $sql = "SELECT COUNT(*) FROM {$tProd} p LEFT JOIN {$tCat} c ON c.id = p.category_id"
    . ($where ? (' WHERE ' . implode(' AND ', $where)) : '');
  $st = $pdo->prepare($sql);
  $st->execute($params);
  return (int)$st->fetchColumn();
}

function fi_shop_product_find(int|string $idOrSlug, bool $publicOnly = true, string $root = FASTILIE_ROOT): ?array {
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return null;
  $tProd = fi_db_table('shop_products', $root);
  $tCat = fi_db_table('shop_categories', $root);
  $col = is_int($idOrSlug) ? 'p.id' : 'p.slug';
  $sql = "SELECT p.*, c.slug AS category_slug, c.name AS category_name
          FROM {$tProd} p
          LEFT JOIN {$tCat} c ON c.id = p.category_id
          WHERE {$col} = :v" . ($publicOnly ? " AND p.status = 'published'" : '') . " LIMIT 1";
  $st = $pdo->prepare($sql);
  $st->execute([':v' => $idOrSlug]);
  $row = $st->fetch();
  if (!is_array($row)) return null;
  $hydrated = fi_shop_product_hydrate($row, $pdo, $root);
  if ($publicOnly) {
    $hydrated['has_digital_file'] = $hydrated['digital_file'] !== '';
    unset($hydrated['digital_file']);
  }
  return $hydrated;
}

function fi_shop_product_save(array $in, string $root = FASTILIE_ROOT): array {
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return ['ok' => false, 'error' => 'sql_required', 'message' => 'برای فروشگاه ابتدا SQLite یا MySQL را فعال کنید.'];

  $id = (int)($in['id'] ?? 0);
  $title = mb_substr(trim((string)($in['title'] ?? '')), 0, 190);
  $slug = fi_shop_slug((string)($in['slug'] ?? ''), 120);
  if ($title === '' || $slug === null) {
    return ['ok' => false, 'error' => 'invalid_product', 'message' => 'عنوان و نشانی انگلیسی (Slug) محصول الزامی است.'];
  }
  $type = strtolower(trim((string)($in['type'] ?? 'simple')));
  if (!in_array($type, ['simple', 'variable', 'digital'], true)) $type = 'simple';
  $status = strtolower(trim((string)($in['status'] ?? 'published'))) === 'draft' ? 'draft' : 'published';
  $price = max(0, (int)($in['price'] ?? 0));
  $saleRaw = $in['sale_price'] ?? null;
  $salePrice = ($saleRaw !== null && $saleRaw !== '') ? max(0, (int)$saleRaw) : null;
  if ($salePrice !== null && $salePrice >= $price) $salePrice = null;
  $stock = max(0, (int)($in['stock'] ?? 0));
  $manageStock = ($type === 'digital') ? 0 : (array_key_exists('manage_stock', $in) ? ((bool)$in['manage_stock'] ? 1 : 0) : 1);
  $catId = !empty($in['category_id']) ? (int)$in['category_id'] : null;
  $sku = mb_substr(trim((string)($in['sku'] ?? '')), 0, 64);
  $excerpt = mb_substr(trim((string)($in['excerpt'] ?? '')), 0, 600);
  $desc = mb_substr(trim((string)($in['description'] ?? '')), 0, 20000);
  $image = fi_shop_safe_image((string)($in['image'] ?? ''));

  $gallery = [];
  if (is_array($in['gallery'] ?? null)) {
    foreach ($in['gallery'] as $g) {
      $sg = fi_shop_safe_image((string)$g);
      if ($sg !== '') $gallery[] = $sg;
    }
  }
  $digitalFile = basename(trim((string)($in['digital_file'] ?? '')));
  if ($digitalFile !== '' && !preg_match('/^[a-zA-Z0-9._-]{1,120}$/', $digitalFile)) {
    $digitalFile = '';
  }
  $weightGrams = ($type === 'digital') ? 0 : max(0, min(500000, (int)($in['weight_grams'] ?? 0)));
  $taxable = array_key_exists('taxable', $in) ? ((bool)$in['taxable'] ? 1 : 0) : 1;
  $attributes = is_array($in['attributes'] ?? null) ? fi_shop_normalize_attributes($in['attributes']) : [];
  $attributesJson = json_encode($attributes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

  $variants = is_array($in['variants'] ?? null) ? $in['variants'] : [];
  $now = gmdate('c');
  $tProd = fi_db_table('shop_products', $root);
  $tVar = fi_db_table('shop_variants', $root);

  try {
    $savedId = (int)fi_db_transaction(static function (PDO $db) use (
      $id, $catId, $slug, $sku, $title, $type, $price, $salePrice, $stock, $manageStock,
      $excerpt, $desc, $image, $gallery, $digitalFile, $weightGrams, $taxable, $attributesJson,
      $status, $now, $variants, $tProd, $tVar
    ): int {
      if ($id > 0) {
        $st = $db->prepare("UPDATE {$tProd} SET category_id=:cat, slug=:slug, sku=:sku, title=:title, type=:type, price=:price, sale_price=:sale, stock=:stock, manage_stock=:ms, excerpt=:ex, description=:desc, image=:img, gallery_json=:gal, digital_file=:df, weight_grams=:wg, taxable=:tax, attributes_json=:attr, status=:st, updated_at=:up WHERE id=:id");
        $st->execute([
          ':cat' => $catId, ':slug' => $slug, ':sku' => $sku, ':title' => $title, ':type' => $type,
          ':price' => $price, ':sale' => $salePrice, ':stock' => $stock, ':ms' => $manageStock,
          ':ex' => $excerpt, ':desc' => $desc, ':img' => $image,
          ':gal' => json_encode($gallery, JSON_UNESCAPED_SLASHES),
          ':df' => $digitalFile, ':wg' => $weightGrams, ':tax' => $taxable, ':attr' => $attributesJson,
          ':st' => $status, ':up' => $now, ':id' => $id,
        ]);
      } else {
        $st = $db->prepare("INSERT INTO {$tProd} (category_id, slug, sku, title, type, price, sale_price, stock, manage_stock, excerpt, description, image, gallery_json, digital_file, weight_grams, taxable, attributes_json, status, created_at, updated_at) VALUES (:cat, :slug, :sku, :title, :type, :price, :sale, :stock, :ms, :ex, :desc, :img, :gal, :df, :wg, :tax, :attr, :st, :cr, :up)");
        $st->execute([
          ':cat' => $catId, ':slug' => $slug, ':sku' => $sku, ':title' => $title, ':type' => $type,
          ':price' => $price, ':sale' => $salePrice, ':stock' => $stock, ':ms' => $manageStock,
          ':ex' => $excerpt, ':desc' => $desc, ':img' => $image,
          ':gal' => json_encode($gallery, JSON_UNESCAPED_SLASHES),
          ':df' => $digitalFile, ':wg' => $weightGrams, ':tax' => $taxable, ':attr' => $attributesJson,
          ':st' => $status, ':cr' => $now, ':up' => $now,
        ]);
        $id = (int)$db->lastInsertId();
      }

      // Sync variants if type === 'variable' (or clear if changed away from variable)
      $db->prepare("DELETE FROM {$tVar} WHERE product_id = :pid")->execute([':pid' => $id]);
      if ($type === 'variable' && $variants) {
        $iv = $db->prepare("INSERT INTO {$tVar} (product_id, sku, title, attributes_json, price, sale_price, stock, created_at) VALUES (:pid, :sku, :title, :attr, :price, :sale, :stock, :cr)");
        foreach ($variants as $v) {
          if (!is_array($v)) continue;
          $vTitle = mb_substr(trim((string)($v['title'] ?? '')), 0, 160);
          if ($vTitle === '') continue;
          $vPrice = max(0, (int)($v['price'] ?? $price));
          $vSaleRaw = $v['sale_price'] ?? null;
          $vSale = ($vSaleRaw !== null && $vSaleRaw !== '') ? max(0, (int)$vSaleRaw) : null;
          if ($vSale !== null && $vSale >= $vPrice) $vSale = null;
          $vStock = max(0, (int)($v['stock'] ?? 0));
          $vSku = mb_substr(trim((string)($v['sku'] ?? '')), 0, 64);
          $vAttr = is_array($v['attributes'] ?? null) ? $v['attributes'] : [];
          $iv->execute([
            ':pid' => $id, ':sku' => $vSku, ':title' => $vTitle,
            ':attr' => json_encode($vAttr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':price' => $vPrice, ':sale' => $vSale, ':stock' => $vStock, ':cr' => $now,
          ]);
        }
      }
      return $id;
    }, $root);

    $savedProd = fi_shop_product_find($savedId, false, $root);
    if (is_array($savedProd) && function_exists('fi_shop_compile_product_page')) {
      // Compile current product SSR and refresh sibling «محصولات مشابه» | کامپایل محصول و به‌روزرسانی محصولات مشابه هم‌دسته
      fi_shop_compile_product_page($savedProd, $root);
      if (function_exists('fi_shop_recompile_related_siblings')) {
        fi_shop_recompile_related_siblings($savedProd, $root);
      }
    }
    if (function_exists('fi_shop_bake_site_latest_slots')) fi_shop_bake_site_latest_slots($root);
    fi_shop_facets_cache_clear($root);
    fi_audit_log('shop_product_saved', $slug, ['id' => $savedId, 'type' => $type], $root);
    return ['ok' => true, 'id' => $savedId, 'product' => $savedProd, 'message' => 'محصول با موفقیت ذخیره شد.'];
  } catch (Throwable $e) {
    return ['ok' => false, 'error' => 'duplicate_slug', 'message' => 'ذخیره محصول ناموفق بود (ممکن است Slug تکراری باشد).'];
  }
}

/**
 * Content-only safe product updater for AI Sync & editorial tools.
 * Strictly updates text/media/attributes columns and NEVER touches price, sale_price, stock, SKU, or shop_variants.
 */
function fi_shop_product_update_content(int $id, array $in, string $root = FASTILIE_ROOT): array {
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return ['ok' => false, 'error' => 'sql_required'];
  if ($id <= 0) return ['ok' => false, 'error' => 'invalid_id'];
  $existing = fi_shop_product_find($id, false, $root);
  if (!is_array($existing)) return ['ok' => false, 'error' => 'not_found'];

  $sets = [];
  $params = [':id' => $id];

  if (array_key_exists('title', $in)) {
    $title = mb_substr(trim((string)$in['title']), 0, 180);
    if ($title !== '') {
      $sets[] = 'title = :title';
      $params[':title'] = $title;
    }
  }
  if (array_key_exists('excerpt', $in) || array_key_exists('short_desc', $in)) {
    $exRaw = array_key_exists('excerpt', $in) ? $in['excerpt'] : $in['short_desc'];
    $sets[] = 'excerpt = :ex';
    $params[':ex'] = mb_substr(trim((string)$exRaw), 0, 400);
  }
  if (array_key_exists('description', $in)) {
    $sets[] = 'description = :desc';
    $params[':desc'] = mb_substr(trim((string)$in['description']), 0, 20000);
  }
  if (array_key_exists('image', $in)) {
    $sets[] = 'image = :img';
    $params[':img'] = fi_shop_safe_image((string)$in['image']);
  }
  if (array_key_exists('gallery', $in) && is_array($in['gallery'])) {
    $gallery = [];
    foreach ($in['gallery'] as $g) {
      $sg = fi_shop_safe_image((string)$g);
      if ($sg !== '') $gallery[] = $sg;
    }
    $sets[] = 'gallery_json = :gal';
    $params[':gal'] = json_encode($gallery, JSON_UNESCAPED_SLASHES);
  }
  if (array_key_exists('attributes', $in) && is_array($in['attributes'])) {
    // Support both structured [{name, value, filterable}] and key => value map while preserving filterable flags
    $existingFilterable = [];
    foreach ((array)($existing['attributes'] ?? []) as $ea) {
      if (is_array($ea) && !empty($ea['name'])) {
        $existingFilterable[(string)$ea['name']] = array_key_exists('filterable', $ea) ? (bool)$ea['filterable'] : true;
      }
    }
    $rawAttrs = [];
    foreach ($in['attributes'] as $k => $v) {
      if (is_array($v) && array_key_exists('name', $v)) {
        $nm = trim((string)$v['name']);
        $rawAttrs[] = [
          'name' => $nm,
          'value' => (string)($v['value'] ?? ''),
          'filterable' => array_key_exists('filterable', $v) ? (bool)$v['filterable'] : ($existingFilterable[$nm] ?? true),
        ];
      } elseif (is_string($k) && is_scalar($v)) {
        $nm = trim($k);
        $rawAttrs[] = [
          'name' => $nm,
          'value' => (string)$v,
          'filterable' => $existingFilterable[$nm] ?? true,
        ];
      }
    }
    $normAttrs = fi_shop_normalize_attributes($rawAttrs);
    $sets[] = 'attributes_json = :attr';
    $params[':attr'] = json_encode($normAttrs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  }

  if (empty($sets)) {
    return ['ok' => true, 'id' => $id, 'product' => $existing, 'changed' => false];
  }

  $sets[] = 'updated_at = :up';
  $params[':up'] = gmdate('c');
  $tProd = fi_db_table('shop_products', $root);

  try {
    fi_db_transaction(static function (PDO $db) use ($tProd, $sets, $params): void {
      $st = $db->prepare("UPDATE {$tProd} SET " . implode(', ', $sets) . " WHERE id = :id");
      $st->execute($params);
    }, $root);

    $savedProd = fi_shop_product_find($id, false, $root);
    if (is_array($savedProd) && function_exists('fi_shop_compile_product_page')) {
      fi_shop_compile_product_page($savedProd, $root);
    }
    fi_shop_facets_cache_clear($root);
    return ['ok' => true, 'id' => $id, 'product' => $savedProd, 'changed' => true];
  } catch (Throwable $e) {
    return ['ok' => false, 'error' => 'update_failed', 'message' => $e->getMessage()];
  }
}

function fi_shop_product_delete(int $id, string $root = FASTILIE_ROOT): array {
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return ['ok' => false, 'error' => 'sql_required'];
  $tProd = fi_db_table('shop_products', $root);
  $tVar = fi_db_table('shop_variants', $root);
  $oldSlug = (string)($pdo->query("SELECT slug FROM {$tProd} WHERE id = " . (int)$id)->fetchColumn() ?: '');
  fi_db_transaction(static function (PDO $db) use ($tProd, $tVar, $id): void {
    $db->prepare("DELETE FROM {$tVar} WHERE product_id = :id")->execute([':id' => $id]);
    $db->prepare("DELETE FROM {$tProd} WHERE id = :id")->execute([':id' => $id]);
  }, $root);
  if ($oldSlug !== '' && function_exists('fi_shop_remove_product_page')) {
    fi_shop_remove_product_page($oldSlug, $root);
    if (function_exists('fi_shop_recompile_related_siblings')) {
      fi_shop_recompile_related_siblings(['id' => $id, 'slug' => $oldSlug], $root);
    }
  }
  fi_shop_facets_cache_clear($root);
  fi_audit_log('shop_product_deleted', (string)$id, [], $root);
  return ['ok' => true, 'message' => 'محصول حذف شد.'];
}

/* ==================== COUPONS & SHIPPING ==================== */
