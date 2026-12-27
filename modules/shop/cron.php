<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('shop', 'api', FASTILIE_ROOT);
require_once __DIR__ . '/orders-core.php';

header('Cache-Control: no-store');

if (!fi_db_is_sql(FASTILIE_ROOT)) {
  fi_json(['ok' => false, 'error' => 'sql_required'], 409);
}

$cfg = fi_shop_settings_read(FASTILIE_ROOT);
$expected = (string)($cfg['cron_token'] ?? '');
$provided = (string)($_GET['token'] ?? ($_SERVER['HTTP_X_CRON_TOKEN'] ?? ''));

if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
  fi_json(['ok' => false, 'error' => 'forbidden', 'message' => 'توکن کرون معتبر نیست.'], 403);
}

$res = fi_shop_orders_expire_abandoned(FASTILIE_ROOT);
fi_json($res);
