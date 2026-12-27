<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';
if (is_file(dirname(__DIR__) . '/fonts-manager.php')) {
  require_once dirname(__DIR__) . '/fonts-manager.php';
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
  fi_json(['ok' => false], 405);
}

// Never start a PHP session or emit Set-Cookie for anonymous read-only public requests.
$hasAdminCookie = isset($_COOKIE['fastilie_admin']) && $_COOKIE['fastilie_admin'] !== '';
$isAdmin = false;
if ($hasAdminCookie) {
  $isAdmin = fi_logged_in();
}

try {
  $d = fi_read();
} catch (Throwable $e) {
  fi_json(['ok' => false, 'error' => 'storage_unavailable'], 503);
}

$c = fi_config();
$m = function_exists('fi_maintenance_read') ? fi_maintenance_read(FASTILIE_ROOT) : ['enabled' => false, 'message' => ''];
$payload = [
  'ok' => true,
  'site' => ['name' => $c['site_name'] ?? 'Website'],
  'content' => $d['content'] ?? [],
  'images' => $d['images'] ?? [],
  'seo' => $d['seo'] ?? [],
  'mapping' => $d['mapping'] ?? [],
  'partials' => fi_partials_public_map(FASTILIE_ROOT),
  'page_seo' => fi_seo_public_pages_map(FASTILIE_ROOT),
  'typography' => function_exists('fi_fonts_public_payload') ? fi_fonts_public_payload(FASTILIE_ROOT) : ['mode' => 'theme'],
  'active_modules' => function_exists('fi_modules') ? array_values(array_keys(fi_modules(FASTILIE_ROOT))) : [],
  'maintenance' => [
    'enabled' => !empty($m['enabled']),
    'message' => (string)($m['message'] ?? ''),
    'is_admin' => $isAdmin,
  ],
];

$json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($json === false) {
  fi_json(['ok' => false, 'error' => 'encode_failed'], 500);
}

$etag = '"' . hash('sha256', $json) . '"';
header('Content-Type: application/json; charset=utf-8');
header('ETag: ' . $etag);
header('Cache-Control: ' . ($isAdmin ? 'private, no-cache' : 'public, max-age=60'));

if (!$isAdmin && isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string)$_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
  http_response_code(304);
  exit;
}

echo $json;
