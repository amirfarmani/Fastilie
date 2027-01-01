<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';

fi_require_admin();
fi_require_perm('partials');

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'GET') {
  $state = fi_partials_read(FASTILIE_ROOT);
  fi_json(['ok' => true, 'partials' => array_values($state['partials']), 'slot_modes' => $state['slot_modes'] ?? []]);
}

if ($method !== 'POST') {
  fi_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

fi_verify_csrf();
$in = fi_read_json_body(1048576, true);
if (!is_array($in)) {
  fi_json(['ok' => false, 'error' => 'invalid_json', 'message' => 'بدنه JSON نامعتبر است.'], 400);
}

$action = (string)($in['action'] ?? 'save');

if ($action === 'save') {
  $res = fi_partials_save(
    (string)($in['slug'] ?? ''),
    (string)($in['html'] ?? ''),
    (string)($in['title'] ?? ''),
    FASTILIE_ROOT
  );
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'delete') {
  $res = fi_partials_delete((string)($in['slug'] ?? ''), FASTILIE_ROOT, !empty($in['reset_to_auto']));
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'set_mode') {
  $res = fi_partials_set_slot_mode((string)($in['slug'] ?? ''), (string)($in['mode'] ?? 'auto'), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

fi_json(['ok' => false, 'error' => 'unknown_action'], 400);
