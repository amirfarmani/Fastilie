<?php
declare(strict_types=1);

/* ==================== SHOP PAYMENT & NOTIFICATION SETTINGS ==================== */

function fi_shop_settings_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/modules/shop/settings.json';
}

function fi_shop_settings_defaults(): array {
  return [
    'currency_label' => 'تومان',
    'online_ordering_enabled' => true,
    'flat_shipping_cost' => 70000,
    'free_shipping_enabled' => true,
    'free_shipping_threshold' => 2000000,
    'local_pickup_enabled' => false,
    'seller_name' => '',
    'seller_phone' => '',
    'seller_economic_code' => '',
    'seller_postal_code' => '',
    'seller_address' => '',
    'order_expire_minutes' => 20,
    'cron_token' => '',
    'tax' => [
      'enabled' => false,
      'rate' => 10,
      'label' => 'مالیات بر ارزش افزوده',
      'apply_to_shipping' => false,
      'included_in_price' => false,
    ],
    'zarinpal' => [
      'enabled' => false,
      'merchant_id' => '',
      'sandbox' => true,
    ],
    'zibal' => [
      'enabled' => false,
      'merchant' => '',
      'sandbox' => true,
    ],
    'card_to_card' => [
      'enabled' => true,
      'card_number' => '',
      'card_holder' => '',
      'bank_name' => '',
    ],
    'cod' => [
      'enabled' => true,
    ],
    'notifications' => [
      'admin_email' => '',
      'notify_customer_email' => false,
      'notify_customer_sms' => false,
    ],
    'webhooks' => [
      'enabled' => false,
      'url' => '',
      'secret' => '',
      'events' => ['order.created', 'order.paid', 'order.shipped', 'order.cancelled'],
    ],
  ];
}

function fi_shop_settings_read(string $root = FASTILIE_ROOT): array {
  $def = fi_shop_settings_defaults();
  $raw = @file_get_contents(fi_shop_settings_path($root));
  if ($raw === false || $raw === '') return $def;
  $dec = json_decode($raw, true);
  if (!is_array($dec)) return $def;
  $merged = array_replace_recursive($def, $dec);
  if (empty($merged['cron_token'])) {
    $merged['cron_token'] = bin2hex(random_bytes(16));
    $path = fi_shop_settings_path($root);
    if (!is_dir(dirname($path))) @mkdir(dirname($path), 0750, true);
    @file_put_contents($path, json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    @chmod($path, 0600);
  }
  return $merged;
}

/** Public-safe checkout configuration (NEVER exposes merchant secrets or admin email). */
function fi_shop_settings_public(string $root = FASTILIE_ROOT): array {
  $cfg = fi_shop_settings_read($root);
  $methods = [];
  if (!empty($cfg['zarinpal']['enabled']) && trim((string)$cfg['zarinpal']['merchant_id']) !== '') {
    $methods[] = ['code' => 'zarinpal', 'title' => 'پرداخت آنلاین (زرین‌پال)', 'online' => true];
  }
  if (!empty($cfg['zibal']['enabled']) && trim((string)$cfg['zibal']['merchant']) !== '') {
    $methods[] = ['code' => 'zibal', 'title' => 'پرداخت آنلاین (زیبال)', 'online' => true];
  }
  if (!empty($cfg['card_to_card']['enabled'])) {
    $methods[] = [
      'code' => 'card_to_card',
      'title' => 'کارت‌به‌کارت (آپلود فیش واریزی)',
      'online' => false,
      'card_number' => (string)($cfg['card_to_card']['card_number'] ?? ''),
      'card_holder' => (string)($cfg['card_to_card']['card_holder'] ?? ''),
      'bank_name' => (string)($cfg['card_to_card']['bank_name'] ?? ''),
    ];
  }
  if (!empty($cfg['cod']['enabled'])) {
    $methods[] = ['code' => 'cod', 'title' => 'پرداخت در محل', 'online' => false];
  }
  return [
    'currency_label' => (string)($cfg['currency_label'] ?? 'تومان'),
    'payment_methods' => $methods,
    'provinces' => fi_shop_iran_provinces(),
    'tax' => [
      'enabled' => !empty($cfg['tax']['enabled']),
      'rate' => (float)($cfg['tax']['rate'] ?? 10),
      'label' => (string)($cfg['tax']['label'] ?? 'مالیات بر ارزش افزوده'),
      'included_in_price' => !empty($cfg['tax']['included_in_price']),
    ],
  ];
}

function fi_shop_settings_save(array $in, string $root = FASTILIE_ROOT): array {
  $cur = fi_shop_settings_read($root);
  $next = $cur;
  if (isset($in['order_expire_minutes'])) {
    $next['order_expire_minutes'] = max(5, min(1440, (int)$in['order_expire_minutes']));
  }
  if (empty($next['cron_token'])) {
    $next['cron_token'] = bin2hex(random_bytes(16));
  }
  foreach (['seller_name' => 160, 'seller_phone' => 40, 'seller_economic_code' => 40, 'seller_postal_code' => 20, 'seller_address' => 300] as $sk => $smax) {
    if (array_key_exists($sk, $in)) {
      $next[$sk] = mb_substr(trim((string)$in[$sk]), 0, $smax);
    }
  }
  if (array_key_exists('online_ordering_enabled', $in)) {
    $next['online_ordering_enabled'] = !empty($in['online_ordering_enabled']);
  }
  if (array_key_exists('flat_shipping_cost', $in)) {
    $next['flat_shipping_cost'] = max(0, (int)$in['flat_shipping_cost']);
  }
  if (array_key_exists('free_shipping_enabled', $in)) {
    $next['free_shipping_enabled'] = !empty($in['free_shipping_enabled']);
  }
  if (array_key_exists('free_shipping_threshold', $in)) {
    $next['free_shipping_threshold'] = max(0, (int)$in['free_shipping_threshold']);
  }
  if (array_key_exists('local_pickup_enabled', $in)) {
    $next['local_pickup_enabled'] = !empty($in['local_pickup_enabled']);
  }
  if (isset($in['active_gateway'])) {
    $gw = (string)$in['active_gateway'];
    if ($gw === 'zarinpal') {
      $next['zarinpal']['enabled'] = true;
      $next['zibal']['enabled'] = false;
    } elseif ($gw === 'zibal') {
      $next['zibal']['enabled'] = true;
      $next['zarinpal']['enabled'] = false;
    } elseif ($gw === 'card_to_card') {
      $next['card_to_card']['enabled'] = true;
      $next['zarinpal']['enabled'] = false;
      $next['zibal']['enabled'] = false;
    } elseif ($gw === 'cod') {
      $next['cod']['enabled'] = true;
      $next['zarinpal']['enabled'] = false;
      $next['zibal']['enabled'] = false;
    }
  }
  if (isset($in['currency_label'])) {
    $next['currency_label'] = mb_substr(trim((string)$in['currency_label']), 0, 24) ?: 'تومان';
  }
  if (is_array($in['tax'] ?? null)) {
    $tx = $in['tax'];
    $next['tax']['enabled'] = !empty($tx['enabled']);
    $next['tax']['rate'] = max(0.0, min(100.0, round((float)($tx['rate'] ?? 10), 2)));
    $next['tax']['label'] = mb_substr(trim((string)($tx['label'] ?? 'مالیات بر ارزش افزوده')), 0, 80) ?: 'مالیات بر ارزش افزوده';
    $next['tax']['apply_to_shipping'] = !empty($tx['apply_to_shipping']);
    $next['tax']['included_in_price'] = !empty($tx['included_in_price']);
  }
  if (is_array($in['zarinpal'] ?? null)) {
    $z = $in['zarinpal'];
    $next['zarinpal']['enabled'] = !empty($z['enabled']);
    $next['zarinpal']['sandbox'] = !empty($z['sandbox']);
    if (array_key_exists('merchant_id', $z) && trim((string)$z['merchant_id']) !== '') {
      $next['zarinpal']['merchant_id'] = mb_substr(trim((string)$z['merchant_id']), 0, 128);
    }
  }
  if (is_array($in['zibal'] ?? null)) {
    $zb = $in['zibal'];
    $next['zibal']['enabled'] = !empty($zb['enabled']);
    $next['zibal']['sandbox'] = !empty($zb['sandbox']);
    if (array_key_exists('merchant', $zb) && trim((string)$zb['merchant']) !== '') {
      $next['zibal']['merchant'] = mb_substr(trim((string)$zb['merchant']), 0, 128);
    }
  }
  if (is_array($in['card_to_card'] ?? null)) {
    $c = $in['card_to_card'];
    $next['card_to_card']['enabled'] = !empty($c['enabled']);
    $next['card_to_card']['card_number'] = mb_substr(trim((string)($c['card_number'] ?? '')), 0, 32);
    $next['card_to_card']['card_holder'] = mb_substr(trim((string)($c['card_holder'] ?? '')), 0, 120);
    $next['card_to_card']['bank_name'] = mb_substr(trim((string)($c['bank_name'] ?? '')), 0, 80);
  }
  if (is_array($in['cod'] ?? null)) {
    $next['cod']['enabled'] = !empty($in['cod']['enabled']);
  }
  if (is_array($in['notifications'] ?? null)) {
    $n = $in['notifications'];
    $em = trim((string)($n['admin_email'] ?? ''));
    $next['notifications']['admin_email'] = ($em !== '' && filter_var($em, FILTER_VALIDATE_EMAIL)) ? $em : '';
    $next['notifications']['notify_customer_email'] = !empty($n['notify_customer_email']);
    $next['notifications']['notify_customer_sms'] = !empty($n['notify_customer_sms']);
  }

  if (is_array($in['webhooks'] ?? null)) {
    $w = $in['webhooks'];
    $next['webhooks']['enabled'] = !empty($w['enabled']);
    $wUrl = trim((string)($w['url'] ?? ''));
    if ($wUrl !== '' && !fi_shop_webhook_url_safe($wUrl)) {
      return ['ok' => false, 'error' => 'invalid_webhook_url', 'message' => 'آدرس وب‌هوک نامعتبر یا غیرعمومی (SSRF) است.'];
    }
    $next['webhooks']['url'] = $wUrl;
    if (array_key_exists('secret', $w) && trim((string)$w['secret']) !== '') {
      $next['webhooks']['secret'] = mb_substr(trim((string)$w['secret']), 0, 128);
    }
  }

  $path = fi_shop_settings_path($root);
  $dir = dirname($path);
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
    return ['ok' => false, 'error' => 'mkdir_failed'];
  }
  $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
  $json = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
  if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false || !@rename($tmp, $path)) {
    @unlink($tmp);
    return ['ok' => false, 'error' => 'write_failed'];
  }
  @chmod($path, 0600);
  fi_audit_log('shop_settings_updated', 'payment_gateways', [], $root);
  return ['ok' => true, 'settings' => $next, 'message' => 'تنظیمات پرداخت و اعلان فروشگاه ذخیره شد.'];
}

