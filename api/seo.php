<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';

fi_require_admin();
fi_require_perm('seo');

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'GET') {
  fi_json(['ok' => true, 'seo' => fi_seo_read(FASTILIE_ROOT)]);
}

if ($method !== 'POST') {
  fi_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

fi_verify_csrf();
$in = fi_read_json_body(1048576, true);
if (!is_array($in)) {
  fi_json(['ok' => false, 'error' => 'invalid_json', 'message' => 'بدنه JSON نامعتبر است.'], 400);
}

$action = (string)($in['action'] ?? '');

if ($action === 'sync_all_links') {
  if (function_exists('fi_admin_can') && !fi_admin_can('seo')) fi_json(['ok' => false, 'error' => 'forbidden'], 403);
  $res = fi_seo_sync_all_links(FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 500);
}

if ($action === 'save_general') {
  if (function_exists('fi_admin_can') && !fi_admin_can('seo')) fi_json(['ok' => false, 'error' => 'forbidden'], 403);
  $res = fi_seo_save_general((string)($in['base_url'] ?? ''), (string)($in['robots_txt'] ?? ''), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'save_page_seo') {
  $res = fi_seo_save_page((string)($in['page_url'] ?? '/'), (array)($in['meta'] ?? $in), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'save_redirects') {
  if (function_exists('fi_admin_can') && !fi_admin_can('seo')) fi_json(['ok' => false, 'error' => 'forbidden'], 403);
  $res = fi_seo_save_redirects(is_array($in['redirects'] ?? null) ? $in['redirects'] : [], FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'rebuild_sitemap') {
  if (function_exists('fi_admin_can') && !fi_admin_can('seo')) fi_json(['ok' => false, 'error' => 'forbidden'], 403);
  $res = fi_seo_build_sitemap(FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'save_routes') {
  if (function_exists('fi_admin_can') && !fi_admin_can('seo')) fi_json(['ok' => false, 'error' => 'forbidden'], 403);
  $payload = is_array($in['routes'] ?? null) ? $in['routes'] : $in;
  $res = fi_routes_save($payload, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

fi_json(['ok' => false, 'error' => 'unknown_action'], 400);
