<?php
declare(strict_types=1);

/** Coupons & 31-Province/Weight Shipping Engine (split from shop-core.php in Phase K). */

function fi_shop_coupons_list(string $root = FASTILIE_ROOT): array {
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return [];
  $t = fi_db_table('shop_coupons', $root);
  return $pdo->query("SELECT * FROM {$t} ORDER BY id DESC")->fetchAll() ?: [];
}

function fi_shop_coupon_save(array $in, string $root = FASTILIE_ROOT): array {
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return ['ok' => false, 'error' => 'sql_required'];
  $code = strtoupper(trim((string)($in['code'] ?? '')));
  if (!preg_match('/^[A-Z0-9_-]{3,32}$/', $code)) {
    return ['ok' => false, 'error' => 'invalid_code', 'message' => 'کد تخفیف باید ۳ تا ۳۲ کاراکتر انگلیسی/عدد باشد (مثلاً OFF20).'];
  }
  $kind = strtolower(trim((string)($in['kind'] ?? 'percent'))) === 'fixed' ? 'fixed' : 'percent';
  $amount = max(1, (int)($in['amount'] ?? 0));
  if ($kind === 'percent' && $amount > 100) {
    return ['ok' => false, 'error' => 'invalid_percent', 'message' => 'درصد تخفیف باید بین ۱ تا ۱۰۰ باشد.'];
  }
  $minOrder = max(0, (int)($in['min_order'] ?? 0));
  $maxDisc = ($in['max_discount'] ?? '') !== '' && $in['max_discount'] !== null ? max(0, (int)$in['max_discount']) : null;
  $maxUses = ($in['max_uses'] ?? '') !== '' && $in['max_uses'] !== null ? max(1, (int)$in['max_uses']) : null;
  $expiresAt = trim((string)($in['expires_at'] ?? '')) ?: null;
  $status = strtolower(trim((string)($in['status'] ?? 'active'))) === 'disabled' ? 'disabled' : 'active';
  $t = fi_db_table('shop_coupons', $root);

  try {
    $id = (int)($in['id'] ?? 0);
    if ($id > 0) {
      $st = $pdo->prepare("UPDATE {$t} SET code=:c, kind=:k, amount=:a, min_order=:min, max_discount=:maxd, max_uses=:maxu, expires_at=:exp, status=:st WHERE id=:id");
      $st->execute([':c' => $code, ':k' => $kind, ':a' => $amount, ':min' => $minOrder, ':maxd' => $maxDisc, ':maxu' => $maxUses, ':exp' => $expiresAt, ':st' => $status, ':id' => $id]);
    } else {
      $usedInit = max(0, (int)($in['used_count'] ?? 0));
      $st = $pdo->prepare("INSERT INTO {$t} (code, kind, amount, min_order, max_discount, max_uses, used_count, expires_at, status, created_at) VALUES (:c, :k, :a, :min, :maxd, :maxu, :used, :exp, :st, :ts)");
      $st->execute([':c' => $code, ':k' => $kind, ':a' => $amount, ':min' => $minOrder, ':maxd' => $maxDisc, ':maxu' => $maxUses, ':used' => $usedInit, ':exp' => $expiresAt, ':st' => $status, ':ts' => gmdate('c')]);
      $id = (int)$pdo->lastInsertId();
    }
    return ['ok' => true, 'id' => $id, 'message' => 'کد تخفیف ذخیره شد.'];
  } catch (Throwable $e) {
    return ['ok' => false, 'error' => 'duplicate_code', 'message' => 'این کد تخفیف قبلاً ثبت شده است.'];
  }
}

function fi_shop_coupon_delete(int $id, string $root = FASTILIE_ROOT): array {
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return ['ok' => false, 'error' => 'sql_required'];
  if ($id <= 0) return ['ok' => false, 'error' => 'invalid_id', 'message' => 'شناسه کد تخفیف نامعتبر است.'];
  $t = fi_db_table('shop_coupons', $root);
  $st = $pdo->prepare("DELETE FROM {$t} WHERE id = :id");
  $st->execute([':id' => $id]);
  return ['ok' => true, 'message' => 'کد تخفیف حذف شد.'];
}

function fi_shop_coupon_evaluate(string $rawCode, int $subtotal, string $root = FASTILIE_ROOT): array {
  $code = strtoupper(trim($rawCode));
  if ($code === '') return ['valid' => false, 'discount' => 0, 'error' => 'empty'];
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return ['valid' => false, 'discount' => 0, 'error' => 'sql_required'];
  $t = fi_db_table('shop_coupons', $root);
  $st = $pdo->prepare("SELECT * FROM {$t} WHERE code = :c LIMIT 1");
  $st->execute([':c' => $code]);
  $c = $st->fetch();
  if (!is_array($c) || ($c['status'] ?? '') !== 'active') {
    return ['valid' => false, 'discount' => 0, 'error' => 'not_found', 'message' => 'کد تخفیف معتبر یا فعال نیست.'];
  }
  if (!empty($c['expires_at']) && strtotime((string)$c['expires_at']) !== false && strtotime((string)$c['expires_at']) < time()) {
    return ['valid' => false, 'discount' => 0, 'error' => 'expired', 'message' => 'مهلت استفاده از این کد تخفیف به پایان رسیده است.'];
  }
  if ($c['max_uses'] !== null && (int)$c['used_count'] >= (int)$c['max_uses']) {
    return ['valid' => false, 'discount' => 0, 'error' => 'usage_limit', 'message' => 'ظرفیت استفاده از این کد تخفیف تکمیل شده است.'];
  }
  if ($subtotal < (int)$c['min_order']) {
    return ['valid' => false, 'discount' => 0, 'error' => 'min_order', 'message' => 'مبلغ سفارش به حداقل مجاز این کد تخفیف نمی‌رسد.'];
  }
  $discount = ($c['kind'] === 'fixed')
    ? min($subtotal, (int)$c['amount'])
    : (int)floor($subtotal * ((int)$c['amount'] / 100));
  if ($c['max_discount'] !== null && $discount > (int)$c['max_discount']) {
    $discount = (int)$c['max_discount'];
  }
  $discount = max(0, min($subtotal, $discount));
  return ['valid' => true, 'code' => $code, 'discount' => $discount, 'coupon' => $c];
}

function fi_shop_shipping_hydrate(array $row): array {
  $row['id'] = (int)$row['id'];
  $row['cost'] = max(0, (int)($row['cost'] ?? 0));
  $row['free_over'] = $row['free_over'] !== null && $row['free_over'] !== '' ? max(0, (int)$row['free_over']) : null;
  $row['enabled'] = !empty($row['enabled']);
  $row['sort_order'] = (int)($row['sort_order'] ?? 0);
  $row['base_weight_grams'] = max(0, (int)($row['base_weight_grams'] ?? 1000));
  $row['per_kg_cost'] = max(0, (int)($row['per_kg_cost'] ?? 0));
  $row['max_weight_grams'] = max(0, (int)($row['max_weight_grams'] ?? 0));
  $provs = json_decode((string)($row['provinces_json'] ?? '[]'), true);
  $row['provinces'] = is_array($provs) ? array_values($provs) : [];
  $rates = json_decode((string)($row['province_rates_json'] ?? '{}'), true);
  $row['province_rates'] = is_array($rates) ? $rates : [];
  unset($row['provinces_json'], $row['province_rates_json']);
  return $row;
}

function fi_shop_shipping_list(bool $enabledOnly = false, string $root = FASTILIE_ROOT): array {
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return [];
  $t = fi_db_table('shop_shipping', $root);
  $sql = "SELECT * FROM {$t}" . ($enabledOnly ? " WHERE enabled = 1" : '') . " ORDER BY sort_order ASC, id ASC";
  $rows = $pdo->query($sql)->fetchAll() ?: [];
  return array_map('fi_shop_shipping_hydrate', $rows);
}

/** Calculate eligibility and exact cost for a shipping method given subtotal, total weight (g), and province. */
function fi_shop_shipping_quote(array $method, int $subtotal, int $totalWeightGrams, string $province = ''): array {
  $prov = fi_shop_normalize_province($province);
  $allowed = is_array($method['provinces'] ?? null) ? $method['provinces'] : [];
  if ($allowed && $prov !== '' && !in_array($prov, $allowed, true)) {
    return ['eligible' => false, 'reason' => 'province_not_supported', 'cost' => 0];
  }
  $maxW = max(0, (int)($method['max_weight_grams'] ?? 0));
  if ($maxW > 0 && $totalWeightGrams > $maxW) {
    return ['eligible' => false, 'reason' => 'over_weight', 'cost' => 0];
  }
  $rates = is_array($method['province_rates'] ?? null) ? $method['province_rates'] : [];
  $baseCost = ($prov !== '' && isset($rates[$prov])) ? max(0, (int)$rates[$prov]) : max(0, (int)($method['cost'] ?? 0));
  $baseW = max(0, (int)($method['base_weight_grams'] ?? 1000));
  $perKg = max(0, (int)($method['per_kg_cost'] ?? 0));
  $surcharge = 0;
  if ($perKg > 0 && $totalWeightGrams > $baseW) {
    $extraKg = (int)ceil(($totalWeightGrams - $baseW) / 1000);
    $surcharge = $extraKg * $perKg;
  }
  $freeOver = $method['free_over'] !== null ? (int)$method['free_over'] : null;
  $finalCost = ($freeOver !== null && $subtotal >= $freeOver) ? 0 : ($baseCost + $surcharge);
  return [
    'eligible' => true,
    'reason' => '',
    'cost' => $finalCost,
    'base_cost' => $baseCost,
    'weight_surcharge' => $surcharge,
    'is_free' => $finalCost === 0,
  ];
}

function fi_shop_shipping_save(array $in, string $root = FASTILIE_ROOT): array {
  $pdo = fi_shop_pdo($root);
  if ($pdo === null) return ['ok' => false, 'error' => 'sql_required'];
  $code = fi_shop_slug((string)($in['code'] ?? ''), 48);
  $title = mb_substr(trim((string)($in['title'] ?? '')), 0, 120);
  if ($code === null || $title === '') {
    return ['ok' => false, 'error' => 'invalid_shipping', 'message' => 'کد انگلیسی و عنوان روش ارسال الزامی است.'];
  }
  $cost = max(0, (int)($in['cost'] ?? 0));
  $freeOver = ($in['free_over'] ?? '') !== '' && $in['free_over'] !== null ? max(0, (int)$in['free_over']) : null;
  $enabled = array_key_exists('enabled', $in) ? ((bool)$in['enabled'] ? 1 : 0) : 1;
  $sort = (int)($in['sort_order'] ?? 0);
  $baseWeight = max(0, min(500000, (int)($in['base_weight_grams'] ?? 1000)));
  $perKgCost = max(0, (int)($in['per_kg_cost'] ?? 0));
  $maxWeight = max(0, min(500000, (int)($in['max_weight_grams'] ?? 0)));

  $provinces = [];
  if (is_array($in['provinces'] ?? null)) {
    foreach ($in['provinces'] as $pr) {
      $np = fi_shop_normalize_province((string)$pr);
      if ($np !== '' && !in_array($np, $provinces, true)) $provinces[] = $np;
    }
  }
  $provinceRates = [];
  if (is_array($in['province_rates'] ?? null)) {
    foreach ($in['province_rates'] as $pk => $pv) {
      $np = fi_shop_normalize_province((string)$pk);
      if ($np !== '' && $pv !== '' && $pv !== null) {
        $provinceRates[$np] = max(0, (int)$pv);
      }
    }
  }

  $provJson = json_encode($provinces, JSON_UNESCAPED_UNICODE);
  $ratesJson = json_encode($provinceRates, JSON_UNESCAPED_UNICODE);

  $t = fi_db_table('shop_shipping', $root);
  $st = $pdo->prepare("SELECT id FROM {$t} WHERE code = :c LIMIT 1");
  $st->execute([':c' => $code]);
  $existingId = $st->fetchColumn();
  if ($existingId) {
    $pdo->prepare("UPDATE {$t} SET title=:t, cost=:cost, free_over=:free, enabled=:en, sort_order=:ord, base_weight_grams=:bw, per_kg_cost=:pkg, max_weight_grams=:mw, provinces_json=:pj, province_rates_json=:rj WHERE id=:id")
      ->execute([':t' => $title, ':cost' => $cost, ':free' => $freeOver, ':en' => $enabled, ':ord' => $sort, ':bw' => $baseWeight, ':pkg' => $perKgCost, ':mw' => $maxWeight, ':pj' => $provJson, ':rj' => $ratesJson, ':id' => (int)$existingId]);
  } else {
    $pdo->prepare("INSERT INTO {$t} (code, title, cost, free_over, enabled, sort_order, base_weight_grams, per_kg_cost, max_weight_grams, provinces_json, province_rates_json) VALUES (:c, :t, :cost, :free, :en, :ord, :bw, :pkg, :mw, :pj, :rj)")
      ->execute([':c' => $code, ':t' => $title, ':cost' => $cost, ':free' => $freeOver, ':en' => $enabled, ':ord' => $sort, ':bw' => $baseWeight, ':pkg' => $perKgCost, ':mw' => $maxWeight, ':pj' => $provJson, ':rj' => $ratesJson]);
  }
  return ['ok' => true, 'message' => 'روش ارسال ذخیره شد.'];
}

function fi_shop_shipping_delete(int $id, string $root = FASTILIE_ROOT): array {
  if ($id <= 0) return ['ok' => false, 'error' => 'invalid_id', 'message' => 'شناسه روش ارسال معتبر نیست.'];
  fi_shop_init_schema($root);
  $pdo = fi_db_pdo($root);
  if (!$pdo) return ['ok' => false, 'error' => 'db_unavailable', 'message' => 'دیتابیس در دسترس نیست.'];
  $t = fi_db_table('shop_shipping', $root);
  $st = $pdo->prepare("DELETE FROM {$t} WHERE id = :id");
  $st->execute([':id' => $id]);
  if ($st->rowCount() === 0) return ['ok' => false, 'error' => 'not_found', 'message' => 'روش ارسال مورد نظر یافت نشد.'];
  return ['ok' => true, 'message' => 'روش ارسال حذف شد.'];
}

/* ==================== SERVER-SIDE CART ENGINE ==================== */

