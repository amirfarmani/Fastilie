<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('reviews', 'api', FASTILIE_ROOT);
require_once __DIR__ . '/reviews-core.php';

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
  $action = (string)($_GET['action'] ?? 'list');
  if ($action === 'admin_list') {
    fi_require_perm('reviews');
    fi_json(['ok' => true] + fi_reviews_list(['status' => (string)($_GET['status'] ?? '')], false, FASTILIE_ROOT));
  }
  $tt = (string)($_GET['target_type'] ?? 'product');
  $tid = (string)($_GET['target_id'] ?? '');
  fi_json(['ok' => true] + fi_reviews_list(['target_type' => $tt, 'target_id' => $tid], true, FASTILIE_ROOT));
}

if ($method !== 'POST') {
  fi_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

$ct = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
$in = str_contains($ct, 'application/json') ? fi_read_json_body(1048576, true) : $_POST;
$action = (string)($in['action'] ?? 'submit');

if ($action === 'submit') {
  if (function_exists('fi_maintenance_read') && !empty(fi_maintenance_read(FASTILIE_ROOT)['enabled'])) fi_json(['ok' => false, 'error' => 'maintenance_mode', 'message' => fi_maintenance_read(FASTILIE_ROOT)['message']], 503);

  $res = fi_reviews_submit($in, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

fi_require_perm('reviews');
fi_verify_csrf();

if ($action === 'moderate') {
  $res = fi_reviews_moderate((int)($in['id'] ?? 0), $in, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'delete') {
  $res = fi_reviews_delete((int)($in['id'] ?? 0), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

fi_json(['ok' => false, 'error' => 'unknown_action'], 400);
