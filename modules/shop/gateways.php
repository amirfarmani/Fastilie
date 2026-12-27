<?php
declare(strict_types=1);

/* ==================== IRANIAN PAYMENT GATEWAYS (ZARINPAL & ZIBAL) ==================== */

/** Atomic per-bucket rate limiter (used on callback endpoint — no silent bypass). */
function fi_shop_rate_limit(string $bucket, int $maxPerWindow = 30, int $windowSeconds = 60, string $root = FASTILIE_ROOT): bool {
  $key = hash('sha256', $bucket);
  $path = rtrim($root, '/') . '/storage/modules/shop/cb-rl.json';
  $run = static function () use ($path, $key, $maxPerWindow, $windowSeconds): bool {
    $now = time();
    $data = [];
    if (is_file($path)) {
      $dec = json_decode((string)@file_get_contents($path), true);
      if (is_array($dec)) $data = $dec;
    }
    $hits = array_values(array_filter(
      (array)($data[$key] ?? []),
      static fn($t) => is_int($t) && ($now - $t) < $windowSeconds
    ));
    if (count($hits) >= $maxPerWindow) {
      return false;
    }
    $hits[] = $now;
    $data[$key] = $hits;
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
  return function_exists('fi_with_lock') ? (bool)fi_with_lock('shop_cb_rl', $run, $root) : $run();
}

function fi_shop_callback_secret(string $root = FASTILIE_ROOT): string {
  $cfgRaw = @file_get_contents(rtrim($root, '/') . '/config/site.json');
  $cfg = json_decode((string)$cfgRaw, true);
  if (is_array($cfg) && !empty($cfg['app_secret']) && is_string($cfg['app_secret'])) {
    return $cfg['app_secret'];
  }
  $secFile = rtrim($root, '/') . '/storage/modules/shop/.cb_secret';
  if (is_file($secFile)) {
    $existing = trim((string)@file_get_contents($secFile));
    if (strlen($existing) >= 32) return $existing;
  }
  $dir = dirname($secFile);
  if (!is_dir($dir)) @mkdir($dir, 0750, true);
  $secret = bin2hex(random_bytes(32));
  @file_put_contents($secFile, $secret, LOCK_EX);
  @chmod($secFile, 0600);
  return $secret;
}

/**
 * Race-free per-order callback token nonce stored directly on the order record
 * (`callback_token` column in SQL `shop_orders` table).
 */
function fi_shop_callback_nonce_for_order(int $orderId, bool $create = false, string $root = FASTILIE_ROOT): string {
  if ($orderId <= 0) return '';
  $pdo = fi_shop_orders_pdo($root);
  if ($pdo === null) return '';
  $tOrders = fi_db_table('shop_orders', $root);
  $st = $pdo->prepare("SELECT callback_token FROM {$tOrders} WHERE id = :id LIMIT 1");
  $st->execute([':id' => $orderId]);
  $existing = trim((string)($st->fetchColumn() ?: ''));
  if ($existing !== '') return $existing;
  if (!$create) return '';

  $nonce = bin2hex(random_bytes(16));
  $up = $pdo->prepare("UPDATE {$tOrders} SET callback_token = :tok WHERE id = :id AND (callback_token = '' OR callback_token IS NULL)");
  $up->execute([':tok' => $nonce, ':id' => $orderId]);
  if ($up->rowCount() === 1) {
    return $nonce;
  }
  // Re-read in case another process set it atomically first
  $st->execute([':id' => $orderId]);
  return trim((string)($st->fetchColumn() ?: ''));
}

function fi_shop_callback_token_make(array $order, string $root = FASTILIE_ROOT): string {
  $oid = (int)($order['id'] ?? 0);
  $onum = (string)($order['order_number'] ?? '');
  if ($oid <= 0 || $onum === '') return '';
  $nonce = trim((string)($order['callback_token'] ?? ''));
  if ($nonce === '') {
    $nonce = fi_shop_callback_nonce_for_order($oid, true, $root);
  }
  if ($nonce === '') return '';
  $secret = fi_shop_callback_secret($root);
  return hash_hmac('sha256', $oid . '|' . $onum . '|' . $nonce, $secret);
}

function fi_shop_callback_token_verify(array $order, string $token, string $root = FASTILIE_ROOT): bool {
  $token = trim($token);
  if ($token === '' || strlen($token) !== 64) return false;
  $oid = (int)($order['id'] ?? 0);
  $onum = (string)($order['order_number'] ?? '');
  if ($oid <= 0 || $onum === '') return false;
  $nonce = trim((string)($order['callback_token'] ?? ''));
  if ($nonce === '') {
    $nonce = fi_shop_callback_nonce_for_order($oid, false, $root);
  }
  if ($nonce === '') return false;
  $expected = hash_hmac('sha256', $oid . '|' . $onum . '|' . $nonce, fi_shop_callback_secret($root));
  return hash_equals($expected, $token);
}

function fi_shop_callback_url_with_token(array $order, string $callbackUrl, string $root = FASTILIE_ROOT): string {
  $tok = fi_shop_callback_token_make($order, $root);
  if ($tok === '') return $callbackUrl;
  $sep = str_contains($callbackUrl, '?') ? '&' : '?';
  return $callbackUrl . $sep . 'order=' . (int)($order['id'] ?? 0) . '&ctok=' . rawurlencode($tok);
}

function fi_shop_http_post_json(string $url, array $payload): array {
  if (!function_exists('curl_init')) {
    return ['ok' => false, 'status' => 0, 'error' => 'curl_missing'];
  }
  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
    CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 15,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
  ]);
  $body = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err = curl_error($ch);
  curl_close($ch);
  if ($body === false) {
    return ['ok' => false, 'status' => $code, 'error' => $err ?: 'network_error'];
  }
  $json = json_decode((string)$body, true);
  return ['ok' => is_array($json), 'status' => $code, 'json' => is_array($json) ? $json : []];
}

/* ==================== PAYMENT GATEWAY STRATEGY / ADAPTER REGISTRY ==================== */

/**
 * Register a payment gateway adapter (Strategy Pattern).
 * Required keys:
 *  - label (string): Display name
 *  - request (callable(array $order, string $signedCb, array $cfg, callable $client): array)
 *      returns ['ok' => true, 'authority' => ..., 'payment_url' => ...] or ['ok' => false, 'error' => ..., 'message' => ...]
 *  - verify_request (callable(string $authority, int $expectedRials, array $cfg, callable $client): array)
 *      returns raw HTTP client response array
 *  - classify (callable(array $res, int $expectedRials, string $authority): array)
 *      returns ['state' => 'paid'|'failed'|'verify_pending', 'ref_id' => string, 'reason' => string]
 */
function fi_shop_register_gateway(string $id, array $adapter): void {
  $id = strtolower(trim($id));
  if ($id === '' || !preg_match('/^[a-z][a-z0-9_-]{1,31}$/', $id)) {
    throw new InvalidArgumentException('Invalid payment gateway identifier');
  }
  foreach (['request', 'verify_request', 'classify'] as $reqKey) {
    if (!isset($adapter[$reqKey]) || !is_callable($adapter[$reqKey])) {
      throw new InvalidArgumentException("Gateway adapter '{$id}' missing callable '{$reqKey}'");
    }
  }
  $all = function_exists('fi_app_state_get') ? (array)fi_app_state_get('shop.gateways', []) : [];
  $all[$id] = [
    'id' => $id,
    'label' => trim((string)($adapter['label'] ?? $id)) ?: $id,
    'request' => $adapter['request'],
    'verify_request' => $adapter['verify_request'],
    'classify' => $adapter['classify'],
  ];
  if (function_exists('fi_app_state_set')) {
    fi_app_state_set('shop.gateways', $all);
  }
}

function fi_shop_register_builtin_gateways(): void {
  $cur = function_exists('fi_app_state_get') ? (array)fi_app_state_get('shop.gateways', []) : [];
  if (!isset($cur['zarinpal'])) {
    fi_shop_register_gateway('zarinpal', [
      'label' => 'زرین‌پال',
      'request' => static function (array $order, string $signedCb, array $cfg, callable $client): array {
        $merchant = trim((string)($cfg['zarinpal']['merchant_id'] ?? ''));
        if ($merchant === '') return ['ok' => false, 'error' => 'gateway_unconfigured', 'message' => 'کد درگاه زرین‌پال تنظیم نشده است.'];
        $isSandbox = !empty($cfg['zarinpal']['sandbox']);
        $base = $isSandbox ? 'https://sandbox.zarinpal.com' : 'https://payment.zarinpal.com';
        $res = $client($base . '/pg/v4/payment/request.json', [
          'merchant_id' => $merchant,
          'amount' => (int)$order['total'] * 10,
          'currency' => 'IRR',
          'description' => 'سفارش ' . $order['order_number'],
          'callback_url' => $signedCb,
          'metadata' => ['mobile' => (string)$order['customer_mobile'], 'email' => (string)$order['customer_email'], 'order_id' => (string)$order['order_number']],
        ]);
        $data = $res['json']['data'] ?? [];
        $authority = (string)($data['authority'] ?? '');
        if ((int)($data['code'] ?? 0) !== 100 || $authority === '') {
          return ['ok' => false, 'error' => 'gateway_request_failed', 'message' => 'اتصال به درگاه زرین‌پال ناموفق بود.'];
        }
        return ['ok' => true, 'authority' => $authority, 'payment_url' => $base . '/pg/StartPay/' . rawurlencode($authority)];
      },
      'verify_request' => static function (string $authority, int $expectedRials, array $cfg, callable $client): array {
        $isSandbox = !empty($cfg['zarinpal']['sandbox']);
        $base = $isSandbox ? 'https://sandbox.zarinpal.com' : 'https://payment.zarinpal.com';
        $res = $client($base . '/pg/v4/payment/verify.json', [
          'merchant_id' => (string)($cfg['zarinpal']['merchant_id'] ?? ''),
          'amount' => $expectedRials,
          'authority' => $authority,
        ]);
        return is_array($res) ? $res : [];
      },
      'classify' => static function (array $res, int $expectedRials, string $authority): array {
        $data = $res['json']['data'] ?? null;
        $errors = $res['json']['errors'] ?? null;
        $terminalZarinpal = [-50, -51, -53, -54];
        if (is_array($data)) {
          $code = (int)($data['code'] ?? 0);
          if ($code === 100 || $code === 101) {
            return ['state' => 'paid', 'ref_id' => (string)($data['ref_id'] ?? ''), 'reason' => 'verified'];
          }
          if (in_array($code, $terminalZarinpal, true)) {
            return ['state' => 'failed', 'ref_id' => '', 'reason' => 'zarinpal_code_' . $code];
          }
          if ($code !== 0) {
            return ['state' => 'verify_pending', 'ref_id' => '', 'reason' => 'zarinpal_nonterminal_' . $code];
          }
        }
        if (is_array($errors) && isset($errors['code'])) {
          $eCode = (int)$errors['code'];
          if (in_array($eCode, $terminalZarinpal, true)) {
            return ['state' => 'failed', 'ref_id' => '', 'reason' => 'zarinpal_err_' . $eCode];
          }
          return ['state' => 'verify_pending', 'ref_id' => '', 'reason' => 'zarinpal_err_nonterminal_' . (string)$errors['code']];
        }
        return ['state' => 'verify_pending', 'ref_id' => '', 'reason' => 'malformed_zarinpal_response'];
      },
    ]);
  }
  if (!isset($cur['zibal'])) {
    fi_shop_register_gateway('zibal', [
      'label' => 'زیبال',
      'request' => static function (array $order, string $signedCb, array $cfg, callable $client): array {
        $merchant = trim((string)($cfg['zibal']['merchant'] ?? ''));
        if ($merchant === '') return ['ok' => false, 'error' => 'gateway_unconfigured', 'message' => 'کد درگاه زیبال تنظیم نشده است.'];
        $res = $client('https://gateway.zibal.ir/v1/request', [
          'merchant' => !empty($cfg['zibal']['sandbox']) ? 'zibal' : $merchant,
          'amount' => (int)$order['total'] * 10,
          'callbackUrl' => $signedCb,
          'orderId' => (string)$order['order_number'],
          'mobile' => (string)$order['customer_mobile'],
          'description' => 'سفارش ' . $order['order_number'],
        ]);
        $j = $res['json'] ?? [];
        $trackId = (string)($j['trackId'] ?? '');
        if ((int)($j['result'] ?? 0) !== 100 || $trackId === '') {
          return ['ok' => false, 'error' => 'gateway_request_failed', 'message' => 'اتصال به درگاه زیبال ناموفق بود.'];
        }
        return ['ok' => true, 'authority' => $trackId, 'payment_url' => 'https://gateway.zibal.ir/start/' . rawurlencode($trackId)];
      },
      'verify_request' => static function (string $authority, int $expectedRials, array $cfg, callable $client): array {
        $merchant = !empty($cfg['zibal']['sandbox']) ? 'zibal' : (string)($cfg['zibal']['merchant'] ?? '');
        $res = $client('https://gateway.zibal.ir/v1/verify', [
          'merchant' => $merchant,
          'trackId' => ctype_digit($authority) ? (int)$authority : $authority,
        ]);
        return is_array($res) ? $res : [];
      },
      'classify' => static function (array $res, int $expectedRials, string $authority): array {
        $j = $res['json'];
        if (!array_key_exists('result', $j)) {
          return ['state' => 'verify_pending', 'ref_id' => '', 'reason' => 'missing_zibal_result'];
        }
        $code = (int)$j['result'];
        $paidAmount = (int)($j['amount'] ?? 0);
        if ($code === 100 || $code === 201) {
          if ($paidAmount === $expectedRials) {
            return ['state' => 'paid', 'ref_id' => (string)($j['refNumber'] ?? $authority), 'reason' => 'verified'];
          }
          return ['state' => 'failed', 'ref_id' => '', 'reason' => 'amount_mismatch'];
        }
        $terminalZibal = [202, 203];
        if (in_array($code, $terminalZibal, true)) {
          return ['state' => 'failed', 'ref_id' => '', 'reason' => 'zibal_code_' . $code];
        }
        return ['state' => 'verify_pending', 'ref_id' => '', 'reason' => 'zibal_nonterminal_' . $code];
      },
    ]);
  }
}

function fi_shop_registered_gateways(): array {
  fi_shop_register_builtin_gateways();
  return function_exists('fi_app_state_get') ? (array)fi_app_state_get('shop.gateways', []) : [];
}

function fi_shop_get_gateway(string $id): ?array {
  $all = fi_shop_registered_gateways();
  $key = strtolower(trim($id));
  return $all[$key] ?? null;
}

/**
 * Strict terminal-only failure classification dispatched via registered gateway adapter:
 * paid | failed | verify_pending.
 */
function fi_shop_gateway_classify_response(string $gateway, array $res, int $expectedRials, string $authority): array {
  $httpStatus = (int)($res['status'] ?? 0);
  $netErr = trim((string)($res['error'] ?? ''));
  $hasJson = isset($res['json']) && is_array($res['json']) && count($res['json']) > 0;

  if ($netErr !== '' || $httpStatus === 429 || ($httpStatus === 0 && !$hasJson) || $httpStatus >= 500 || empty($res['ok']) || !$hasJson) {
    return ['state' => 'verify_pending', 'ref_id' => '', 'reason' => $netErr !== '' ? $netErr : ('http_' . $httpStatus)];
  }

  $adapter = fi_shop_get_gateway($gateway);
  if ($adapter === null) {
    return ['state' => 'verify_pending', 'ref_id' => '', 'reason' => 'unknown_gateway'];
  }
  return ($adapter['classify'])($res, $expectedRials, $authority);
}

/** Initiate payment via any registered gateway adapter and save gateway authority on the order. */
function fi_shop_gateway_request(array $order, string $callbackUrl, string $root = FASTILIE_ROOT, ?callable $httpClient = null): array {
  $method = (string)($order['payment_method'] ?? '');
  $totalToman = (int)($order['total'] ?? 0);
  if ($totalToman <= 0) return ['ok' => true, 'already_paid' => true];
  $adapter = fi_shop_get_gateway($method);
  if ($adapter === null) {
    return ['ok' => false, 'error' => 'unsupported_gateway'];
  }
  $cfg = fi_shop_settings_read($root);
  $client = $httpClient ?? 'fi_shop_http_post_json';
  $tOrders = fi_db_table('shop_orders', $root);
  $pdo = fi_shop_orders_pdo($root);
  if ($pdo === null) return ['ok' => false, 'error' => 'sql_required'];

  $signedCb = fi_shop_callback_url_with_token($order, $callbackUrl, $root);
  $out = ($adapter['request'])($order, $signedCb, $cfg, $client);
  if (empty($out['ok'])) {
    return $out;
  }
  $authority = (string)($out['authority'] ?? '');
  $pdo->prepare("UPDATE {$tOrders} SET gateway_authority = :a, updated_at = :up WHERE id = :id")
    ->execute([':a' => $authority, ':up' => gmdate('c'), ':id' => (int)$order['id']]);
  return [
    'ok' => true,
    'authority' => $authority,
    'callback_url' => $signedCb,
    'payment_url' => (string)($out['payment_url'] ?? ''),
  ];
}

/** Server-verified, idempotent 3-state payment verification (paid | failed | verify_pending). */
function fi_shop_gateway_verify(string $gateway, string $authority, bool $gatewaySuccessHint, string $root = FASTILIE_ROOT, ?callable $httpClient = null, bool $queryEvenIfHintFalse = false): array {
  $authority = trim($authority);
  if ($authority === '') {
    return ['ok' => false, 'state' => 'failed', 'error' => 'missing_authority', 'message' => 'شناسه تراکنش نامعتبر است.'];
  }
  $pdo = fi_shop_orders_pdo($root);
  if ($pdo === null) return ['ok' => false, 'state' => 'verify_pending', 'error' => 'sql_required'];
  $tOrders = fi_db_table('shop_orders', $root);

  $st = $pdo->prepare("SELECT * FROM {$tOrders} WHERE gateway_authority = :a AND payment_method = :pm LIMIT 1");
  $st->execute([':a' => $authority, ':pm' => $gateway]);
  $row = $st->fetch();
  if (!is_array($row)) {
    return ['ok' => false, 'state' => 'failed', 'error' => 'order_not_found', 'message' => 'سفارشی با این شناسه پرداخت پیدا نشد.'];
  }
  $orderId = (int)$row['id'];

  return fi_with_lock('shop_verify_' . $orderId, static function () use ($pdo, $tOrders, $orderId, $gateway, $authority, $gatewaySuccessHint, $root, $httpClient, $queryEvenIfHintFalse): array {
    $stFresh = $pdo->prepare("SELECT * FROM {$tOrders} WHERE id = :id LIMIT 1");
    $stFresh->execute([':id' => $orderId]);
    $row = $stFresh->fetch();
    if (!is_array($row)) {
      return ['ok' => false, 'state' => 'failed', 'error' => 'order_not_found', 'message' => 'سفارش پیدا نشد.'];
    }
    if (($row['payment_status'] ?? '') === 'paid') {
      return ['ok' => true, 'state' => 'paid', 'already_paid' => true, 'order' => fi_shop_order_find($orderId, true, $root)];
    }

    $markVerifyPending = static function (string $reason) use ($orderId, $tOrders, $root): array {
      fi_db_transaction(static function (PDO $db) use ($orderId, $tOrders): void {
        $db->prepare("UPDATE {$tOrders} SET payment_status = 'verify_pending', order_status = 'verify_pending', updated_at = :up WHERE id = :id AND payment_status != 'paid'")
          ->execute([':up' => gmdate('c'), ':id' => $orderId]);
      }, $root);
      fi_audit_log('shop_payment_verify_pending', (string)$orderId, ['reason' => $reason], $root);
      return [
        'ok' => false,
        'state' => 'verify_pending',
        'error' => 'verify_pending',
        'message' => 'ارتباط با درگاه بانکی موقتاً برقرار نشد. سفارش شما در انتظار تأیید نهایی درگاه است و نیازی به پرداخت مجدد نیست.',
        'order' => fi_shop_order_find($orderId, false, $root),
      ];
    };

    $failAndRestock = static function (string $msg) use ($orderId, $tOrders, $root): array {
      fi_db_transaction(static function (PDO $db) use ($orderId, $tOrders, $root): void {
        $db->prepare("UPDATE {$tOrders} SET payment_status = 'failed', order_status = 'cancelled', updated_at = :up WHERE id = :id AND payment_status != 'paid'")
          ->execute([':up' => gmdate('c'), ':id' => $orderId]);
        fi_shop_order_restore_stock_tx($db, $orderId, $root);
      }, $root);
      fi_audit_log('shop_payment_failed', (string)$orderId, ['reason' => $msg], $root);
      return ['ok' => false, 'state' => 'failed', 'error' => 'payment_failed', 'message' => $msg, 'order' => fi_shop_order_find($orderId, false, $root)];
    };

    if (!$gatewaySuccessHint && !$queryEvenIfHintFalse) {
      return $failAndRestock('پرداخت توسط کاربر لغو شد و موجودی کالا به انبار بازگشت.');
    }

    $cfg = fi_shop_settings_read($root);
    $client = $httpClient ?? 'fi_shop_http_post_json';
    $expectedRials = (int)$row['total'] * 10;

    $adapter = fi_shop_get_gateway($gateway);
    $res = $adapter !== null
      ? ($adapter['verify_request'])($authority, $expectedRials, $cfg, $client)
      : ['ok' => false, 'status' => 0, 'error' => 'unknown_gateway'];

    $verdict = fi_shop_gateway_classify_response($gateway, is_array($res) ? $res : [], $expectedRials, $authority);
    if ($verdict['state'] === 'verify_pending') {
      return $markVerifyPending((string)$verdict['reason']);
    }
    if ($verdict['state'] !== 'paid') {
      return $failAndRestock('تأیید تراکنش نزد درگاه بانکی ناموفق بود.');
    }

    $refId = (string)$verdict['ref_id'];
    $oversold = false;
    if ((int)($row['stock_deducted'] ?? 1) === 0) {
      try {
        fi_db_transaction(static function (PDO $db) use ($orderId, $root): void {
          if (!fi_shop_order_rededuct_stock_tx($db, $orderId, $root)) throw new RuntimeException('oversell_out_of_stock');
        }, $root);
      } catch (Throwable $ex) {
        $oversold = true;
      }
    }

    $hydrated = fi_shop_order_hydrate($row, $pdo, false, $root);
    $hasPhysical = false;
    foreach ($hydrated['items'] as $it) {
      if ($it['product_type'] !== 'digital') { $hasPhysical = true; break; }
    }
    $nextOrderStatus = $oversold ? 'needs_refund' : ($hasPhysical ? 'processing' : 'completed');
    $now = gmdate('c');
    $updated = false;
    fi_db_transaction(static function (PDO $db) use ($tOrders, $nextOrderStatus, $refId, $now, $orderId, &$updated): void {
      $up = $db->prepare("UPDATE {$tOrders} SET payment_status = 'paid', order_status = :os, gateway_ref_id = :ref, paid_at = :pa, updated_at = :up WHERE id = :id AND payment_status != 'paid'");
      $up->execute([':os' => $nextOrderStatus, ':ref' => $refId, ':pa' => $now, ':up' => $now, ':id' => $orderId]);
      $updated = ($up->rowCount() === 1);
    }, $root);

    if (!$updated) {
      return ['ok' => true, 'state' => 'paid', 'already_paid' => true, 'order' => fi_shop_order_find($orderId, true, $root)];
    }

    $finalOrder = fi_shop_order_find($orderId, true, $root);
    fi_audit_log($oversold ? 'shop_payment_oversell_alert' : 'shop_payment_verified', (string)$finalOrder['order_number'], ['gateway' => $gateway, 'ref_id' => $refId], $root);
    fi_shop_notify_order($finalOrder, 'paid', $root);
    return ['ok' => true, 'state' => 'paid', 'oversold' => $oversold, 'order' => $finalOrder];
  }, $root);
}

/* ==================== ORDER NOTIFICATIONS (EMAIL / SMS) ==================== */

function fi_shop_notify_order(?array $order, string $event, string $root = FASTILIE_ROOT): void {
  if (!is_array($order)) return;
  $dispatch = static function () use ($order, $event, $root): void {
    $cfg = fi_shop_settings_read($root);
    $notif = $cfg['notifications'] ?? [];
    $userCfg = function_exists('fi_users_settings_read') ? fi_users_settings_read($root) : [];
    $smtp = $userCfg['smtp'] ?? [];
    $sms = $userCfg['sms'] ?? [];
    $labels = ['created' => 'ثبت سفارش جدید', 'paid' => 'تأیید پرداخت سفارش', 'shipped' => 'ارسال سفارش'];
    $subject = ($labels[$event] ?? 'اطلاع‌رسانی سفارش') . ' ' . $order['order_number'];
    $body = "سفارش شماره: {$order['order_number']}\nمشتری: {$order['customer_name']} ({$order['customer_mobile']})\nمبلغ کل: " . number_format((int)$order['total']) . " تومان\nوضعیت پرداخت: {$order['payment_status']}\nوضعیت سفارش: {$order['order_status']}";
    $runSafe = static function (string $channel, callable $fn) use ($order, $root): void {
      try { $fn(); } catch (Throwable $ex) {
        if (function_exists('fi_log_error')) fi_log_error('SHOP_NOTIFY', $channel . ' failed: ' . $ex->getMessage(), ['order' => (string)($order['order_number'] ?? '')], $root);
      }
    };
    if (!empty($smtp['enabled']) && function_exists('fi_users_send_smtp')) {
      if (!empty($notif['admin_email'])) $runSafe('smtp_admin', static fn() => fi_users_send_smtp($smtp, (string)$notif['admin_email'], $subject, $body));
      if (!empty($notif['notify_customer_email']) && !empty($order['customer_email'])) $runSafe('smtp_customer', static fn() => fi_users_send_smtp($smtp, (string)$order['customer_email'], $subject, $body));
    }
    if (!empty($notif['notify_customer_sms']) && !empty($sms['enabled']) && function_exists('fi_users_send_sms')) {
      $runSafe('sms', static fn() => fi_users_send_sms($sms, (string)$order['customer_mobile'], (string)$order['order_number'], ''));
    }
    if (function_exists('fi_shop_webhook_dispatch')) {
      $runSafe('webhook', static fn() => fi_shop_webhook_dispatch('order.' . $event, $order, $root));
    }
  };
  if (PHP_SAPI !== 'cli' && function_exists('register_shutdown_function')) {
    register_shutdown_function(static function () use ($dispatch): void {
      if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
      $dispatch();
    });
    return;
  }
  $dispatch();
}
