<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';
fi_start_session();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
  http_response_code(405);
  header('Allow: POST');
  header('Content-Type: text/plain; charset=utf-8');
  echo 'Method Not Allowed';
  exit;
}
$tok = (string)($_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
if ($tok === '' || !hash_equals((string)($_SESSION['fi_csrf'] ?? ''), $tok)) {
  http_response_code(403);
  header('Content-Type: text/plain; charset=utf-8');
  echo 'Invalid CSRF token';
  exit;
}
$_SESSION = [];
if (ini_get('session.use_cookies')) {
  $p = session_get_cookie_params();
  setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']);
}
session_destroy();
$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
@setcookie('fi_admin_bypass', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => $secure, 'samesite' => 'Lax', 'httponly' => true]);
header('Location: index.php');
exit;
