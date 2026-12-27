<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('shop', 'public', FASTILIE_ROOT);
require_once __DIR__ . '/orders-core.php';

$orderId = (int)($_GET['o'] ?? 0);
$itemId  = (int)($_GET['i'] ?? 0);
$expires = (int)($_GET['e'] ?? 0);
$sig     = (string)($_GET['s'] ?? '');

$ver = fi_shop_download_verify($orderId, $itemId, $expires, $sig, FASTILIE_ROOT);
if (empty($ver['ok'])) {
  http_response_code(403);
  header('Content-Type: text/plain; charset=utf-8');
  echo (string)($ver['message'] ?? 'Access denied');
  exit;
}

$path = (string)$ver['path'];
if (!is_file($path) || !is_readable($path)) {
  http_response_code(404);
  header('Content-Type: text/plain; charset=utf-8');
  echo 'File not found';
  exit;
}

$size = (int)filesize($path);
$downloadName = basename((string)$ver['filename']);
$mime = 'application/octet-stream';
if (class_exists('finfo')) {
  $fi = new finfo(FILEINFO_MIME_TYPE);
  $det = (string)$fi->file($path);
  if ($det !== '') $mime = $det;
}

while (ob_get_level() > 0) {
  @ob_end_clean();
}

$start = 0;
$end = max(0, $size - 1);
$isPartial = false;
$rangeHeader = trim((string)($_SERVER['HTTP_RANGE'] ?? ''));

if ($rangeHeader !== '' && $size > 0) {
  if (!preg_match('/^bytes=(\d*)-(\d*)$/', $rangeHeader, $m)) {
    http_response_code(416);
    header('Content-Range: bytes */' . $size);
    exit;
  }
  $rStart = $m[1];
  $rEnd = $m[2];
  if ($rStart === '' && $rEnd === '') {
    http_response_code(416);
    header('Content-Range: bytes */' . $size);
    exit;
  }
  if ($rStart === '') {
    $suffix = (int)$rEnd;
    if ($suffix <= 0) {
      http_response_code(416);
      header('Content-Range: bytes */' . $size);
      exit;
    }
    $start = max(0, $size - $suffix);
    $end = $size - 1;
  } else {
    $start = (int)$rStart;
    $end = ($rEnd !== '') ? min($size - 1, (int)$rEnd) : ($size - 1);
  }
  if ($start > $end || $start >= $size) {
    http_response_code(416);
    header('Content-Range: bytes */' . $size);
    exit;
  }
  $isPartial = true;
}

$length = ($size === 0) ? 0 : ($end - $start + 1);
if ($isPartial) {
  http_response_code(206);
  header("Content-Range: bytes {$start}-{$end}/{$size}");
} else {
  http_response_code(200);
}
header('Accept-Ranges: bytes');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)$length);
header('Content-Disposition: attachment; filename="' . str_replace(['"', "", "
"], '', $downloadName) . '"');

if ($length > 0 && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
  $fp = @fopen($path, 'rb');
  if ($fp !== false) {
    if ($start > 0) fseek($fp, $start);
    $remaining = $length;
    while ($remaining > 0 && !feof($fp) && !connection_aborted()) {
      $chunk = fread($fp, (int)min(65536, $remaining));
      if ($chunk === false || $chunk === '') break;
      echo $chunk;
      $remaining -= strlen($chunk);
      flush();
    }
    fclose($fp);
  }
}
exit;
