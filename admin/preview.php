<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';

$stagingId = (string)($_GET['id'] ?? '');
$relPath = (string)($_GET['path'] ?? 'index.html');
$ptok = (string)($_GET['ptok'] ?? '');
$tokOk = ($stagingId !== '' && $ptok !== '' && function_exists('fi_site_verify_preview_token') && fi_site_verify_preview_token($stagingId, $ptok, FASTILIE_ROOT));

if (!fi_logged_in() && !$tokOk) {
  http_response_code(403);
  header('Content-Type: text/plain; charset=utf-8');
  echo 'Unauthorized: admin login required to view site preview.';
  exit;
}

if (!preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $stagingId)) {
  http_response_code(400);
  header('Content-Type: text/plain; charset=utf-8');
  echo 'Invalid preview ID.';
  exit;
}

$state = fi_site_read_state(FASTILIE_ROOT);
if (empty($state['staging']['id']) || (string)$state['staging']['id'] !== $stagingId) {
  http_response_code(404);
  header('Content-Type: text/plain; charset=utf-8');
  echo 'Preview session not found or already published/discarded.';
  exit;
}

$normPath = fi_site_normalize_rel_path($relPath);
if ($normPath === null) {
  http_response_code(400);
  header('Content-Type: text/plain; charset=utf-8');
  echo 'Invalid preview path.';
  exit;
}

$stagingDir = realpath(fi_site_storage_dir(FASTILIE_ROOT) . '/staging/' . $stagingId);
if ($stagingDir === false || !is_dir($stagingDir)) {
  http_response_code(404);
  header('Content-Type: text/plain; charset=utf-8');
  echo 'Preview directory not found.';
  exit;
}

$target = realpath($stagingDir . '/' . $normPath);
if ($target === false || (!str_starts_with($target, $stagingDir . DIRECTORY_SEPARATOR) && $target !== $stagingDir)) {
  http_response_code(404);
  header('Content-Type: text/plain; charset=utf-8');
  echo 'File not found in preview.';
  exit;
}

if (is_dir($target)) {
  if (is_file($target . '/index.html')) {
    $target .= '/index.html';
    $normPath .= '/index.html';
  } elseif (is_file($target . '/index.htm')) {
    $target .= '/index.htm';
    $normPath .= '/index.htm';
  } else {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Directory listing disabled.';
    exit;
  }
}

$ext = strtolower(pathinfo($target, PATHINFO_EXTENSION));
$mimeMap = [
  'html' => 'text/html; charset=utf-8',
  'htm' => 'text/html; charset=utf-8',
  'css' => 'text/css; charset=utf-8',
  'js' => 'application/javascript; charset=utf-8',
  'mjs' => 'application/javascript; charset=utf-8',
  'json' => 'application/json; charset=utf-8',
  'xml' => 'application/xml; charset=utf-8',
  'txt' => 'text/plain; charset=utf-8',
  'svg' => 'image/svg+xml',
  'png' => 'image/png',
  'jpg' => 'image/jpeg',
  'jpeg' => 'image/jpeg',
  'gif' => 'image/gif',
  'webp' => 'image/webp',
  'avif' => 'image/avif',
  'ico' => 'image/x-icon',
  'bmp' => 'image/bmp',
  'woff' => 'font/woff',
  'woff2' => 'font/woff2',
  'ttf' => 'font/ttf',
  'otf' => 'font/otf',
  'eot' => 'application/vnd.ms-fontobject',
  'mp4' => 'video/mp4',
  'webm' => 'video/webm',
  'ogg' => 'audio/ogg',
  'mp3' => 'audio/mpeg',
  'wav' => 'audio/wav',
  'pdf' => 'application/pdf',
  'webmanifest' => 'application/manifest+json',
  'manifest' => 'application/manifest+json',
  'map' => 'application/json',
];

if (!isset($mimeMap[$ext])) {
  http_response_code(403);
  header('Content-Type: text/plain; charset=utf-8');
  echo 'File type not allowed in preview.';
  exit;
}

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Content-Type: ' . $mimeMap[$ext]);

if ($ext === 'html' || $ext === 'htm') {
  // Opaque-origin sandbox Tailwind CDN/JS run accurately with ZERO access to admin cookies/APIs
  header("Content-Security-Policy: sandbox allow-scripts allow-forms; default-src 'self' 'unsafe-inline' 'unsafe-eval' https: http: data: blob:; object-src 'none'; base-uri 'none';");
  $html = (string)@file_get_contents($target);
  echo fi_site_rewrite_preview_html($html, $stagingId, $normPath, $stagingDir);
  exit;
}

if ($ext === 'css') {
  $css = (string)@file_get_contents($target);
  echo fi_site_rewrite_preview_css($css, $stagingId, $normPath, $stagingDir);
  exit;
}

if ($ext === 'svg') {
  header("Content-Security-Policy: sandbox; default-src 'none'; style-src 'unsafe-inline';");
}

readfile($target);
