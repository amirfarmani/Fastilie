<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('starter', 'api');

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'GET') {
  fi_json(['ok' => true, 'module' => 'starter', 'version' => '1.0.0']);
}

fi_require_admin();
if (function_exists('fi_require_perm')) {
  fi_require_perm('starter_manage');
}
fi_verify_csrf();

$in = fi_json_input();
$dir = fi_module_data_dir('starter');
$path = $dir . '/state.json';
$saved = fi_atomic_write_json($path, ['updated_at' => gmdate('c'), 'note' => trim((string)($in['note'] ?? ''))], 0600);
fi_json(['ok' => $saved], $saved ? 200 : 500);
