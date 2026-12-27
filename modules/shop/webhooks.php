<?php
declare(strict_types=1);

/** Resolve and validate a webhook URL against SSRF, returning pinned public IPs to prevent DNS rebinding. */
function fi_shop_webhook_resolve_public(string $url): ?array {
  $url = trim($url);
  if ($url === '' || strlen($url) > 512) return null;
  $parts = parse_url($url);
  if (!is_array($parts)) return null;
  $scheme = strtolower((string)($parts['scheme'] ?? ''));
  if ($scheme !== 'https' && $scheme !== 'http') return null;
  $host = strtolower(trim((string)($parts['host'] ?? '')));
  if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
    return null;
  }
  $port = isset($parts['port']) ? (int)$parts['port'] : ($scheme === 'https' ? 443 : 80);
  if ($port < 1 || $port > 65535) return null;

  $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (@gethostbynamel($host) ?: []);
  if (!$ips) return null;
  foreach ($ips as $ip) {
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
      return null;
    }
  }
  if (function_exists('fi_users_is_public_host') && !fi_users_is_public_host($host)) {
    return null;
  }
  return ['host' => $host, 'port' => $port, 'ips' => array_values($ips)];
}

/** Validate a webhook URL strictly against SSRF (blocks localhost, private & link-local IPs). */
function fi_shop_webhook_url_safe(string $url): bool {
  return fi_shop_webhook_resolve_public($url) !== null;
}

/** Dispatch an HMAC-SHA256 signed webhook for shop order events with SSRF + DNS-rebinding protection. */
function fi_shop_webhook_dispatch(string $event, array $order, string $root = FASTILIE_ROOT, ?callable $transport = null): array {
  $cfg = fi_shop_settings_read($root);
  $wh = $cfg['webhooks'] ?? [];
  if (empty($wh['enabled'])) {
    return ['ok' => false, 'skipped' => true, 'reason' => 'disabled'];
  }
  $url = trim((string)($wh['url'] ?? ''));
  $resolved = fi_shop_webhook_resolve_public($url);
  if ($resolved === null) {
    return ['ok' => false, 'error' => 'ssrf_blocked', 'message' => 'آدرس وب‌هوک نامعتبر یا غیرعمومی (SSRF) است.'];
  }
  $allowedEvents = is_array($wh['events'] ?? null) ? $wh['events'] : ['order.created', 'order.paid', 'order.shipped', 'order.cancelled'];
  if (!in_array($event, $allowedEvents, true)) {
    return ['ok' => false, 'skipped' => true, 'reason' => 'event_filtered'];
  }

  $payload = [
    'event' => $event,
    'timestamp' => gmdate('c'),
    'order' => [
      'id' => (int)($order['id'] ?? 0),
      'order_number' => (string)($order['order_number'] ?? ''),
      'customer_name' => (string)($order['customer_name'] ?? ''),
      'customer_mobile' => (string)($order['customer_mobile'] ?? ''),
      'subtotal' => (int)($order['subtotal'] ?? 0),
      'discount' => (int)($order['discount'] ?? 0),
      'shipping_cost' => (int)($order['shipping_cost'] ?? 0),
      'total' => (int)($order['total'] ?? 0),
      'payment_method' => (string)($order['payment_method'] ?? ''),
      'payment_status' => (string)($order['payment_status'] ?? ''),
      'order_status' => (string)($order['order_status'] ?? ''),
      'items_count' => count($order['items'] ?? []),
    ],
  ];
  $body = (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  $secret = (string)($wh['secret'] ?? '');
  $sig = 'sha256=' . hash_hmac('sha256', $body, $secret);
  $headers = [
    'Content-Type: application/json',
    'X-Fastilie-Event: ' . $event,
    'X-Fastilie-Signature: ' . $sig,
  ];

  if ($transport !== null) {
    $res = $transport($url, $body, $headers);
    return ['ok' => !empty($res['ok']), 'signature' => $sig, 'event' => $event, 'response' => $res];
  }

  if (!function_exists('curl_init')) {
    return ['ok' => false, 'error' => 'curl_missing'];
  }
  $ch = curl_init($url);
  $opts = [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => $headers,
    CURLOPT_POSTFIELDS => $body,
    CURLOPT_CONNECTTIMEOUT => 2,
    CURLOPT_TIMEOUT => 4,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_FOLLOWLOCATION => false,
  ];
  // Pin validated public IP via CURLOPT_RESOLVE to block DNS rebinding TOCTOU
  if (defined('CURLOPT_RESOLVE') && !filter_var($resolved['host'], FILTER_VALIDATE_IP)) {
    $opts[CURLOPT_RESOLVE] = [$resolved['host'] . ':' . $resolved['port'] . ':' . $resolved['ips'][0]];
  }
  curl_setopt_array($ch, $opts);
  curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  return ['ok' => $code >= 200 && $code < 300, 'status' => $code, 'signature' => $sig, 'event' => $event];
}
