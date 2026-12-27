<?php
declare(strict_types=1);

/**
 * UTF-8 & Long Persian 301 Redirect Engine for Fastilie.
 * موتور ریدایرکت ۳۰۱ با پشتیبانی کامل از آدرس‌های فارسی (UTF-8)، بلند و ?p=ID وردپرس.
 */

if (!defined('FASTILIE_MAX_REDIRECTS')) {
  define('FASTILIE_MAX_REDIRECTS', 2000);
}
if (!defined('FASTILIE_MAX_HTACCESS_REDIRECTS')) {
  define('FASTILIE_MAX_HTACCESS_REDIRECTS', 300);
}

function fi_seo_has_unsafe_chars(string $s): bool {
  if (preg_match('/[\x00-\x1F\x7F\s<>"\'\\\\]/', $s)) return true;
  if (preg_match('/(?:javascript|data|vbscript)\s*:/i', $s)) return true;
  return false;
}

function fi_seo_redirect_canonical_key(string $path): string {
  if ($path === '/' || str_starts_with($path, '/?')) return $path;
  $trimmed = rtrim($path, '/');
  return $trimmed === '' ? '/' : $trimmed;
}

function fi_seo_normalize_redirect_from(string $raw): ?string {
  $p = trim($raw);
  if ($p === '' || strlen($p) > 1000) return null;
  if (fi_seo_has_unsafe_chars($p)) return null;

  // Allow legacy WordPress shortlink query paths: /?p=123 or ?p=123
  if (preg_match('#^/?\?p=([0-9]+)$#', $p, $m)) {
    return '/?p=' . $m[1];
  }

  if (!str_starts_with($p, '/')) $p = '/' . $p;
  if (str_contains($p, '..')) return null;

  $decoded = str_contains($p, '%') ? rawurldecode($p) : $p;
  if ($decoded === '' || strlen($decoded) > 1000 || !mb_check_encoding($decoded, 'UTF-8')) return null;
  if (fi_seo_has_unsafe_chars($decoded) || str_contains($decoded, '..')) return null;

  $decoded = (string)preg_replace('#/{2,}#', '/', $decoded);
  if (!preg_match('#^/[\p{L}\p{N}\x{200C}/_\-.]+$#u', $decoded)) return null;

  // Never allow redirecting protected Core paths
  if (preg_match('#^/(admin|api|storage|assets|config|backups|setup\.php)(/|$)#i', $decoded)) return null;

  return $decoded;
}

function fi_seo_normalize_redirect_to(string $raw): ?string {
  $t = trim($raw);
  if ($t === '' || strlen($t) > 1000) return null;
  if (fi_seo_has_unsafe_chars($t)) return null;

  if (str_starts_with($t, '/')) {
    $hashPos = strpos($t, '#');
    $frag = $hashPos !== false ? substr($t, $hashPos) : '';
    $beforeHash = $hashPos !== false ? substr($t, 0, $hashPos) : $t;
    $qPos = strpos($beforeHash, '?');
    $query = $qPos !== false ? substr($beforeHash, $qPos) : '';
    $pathPart = $qPos !== false ? substr($beforeHash, 0, $qPos) : $beforeHash;

    $decodedPath = str_contains($pathPart, '%') ? rawurldecode($pathPart) : $pathPart;
    if ($decodedPath === '' || !mb_check_encoding($decodedPath, 'UTF-8')) return null;
    if (fi_seo_has_unsafe_chars($decodedPath) || str_contains($decodedPath, '..')) return null;
    $decodedPath = (string)preg_replace('#/{2,}#', '/', $decodedPath);
    if (!preg_match('#^/[\p{L}\p{N}\x{200C}/_\-.]*$#u', $decodedPath)) return null;

    if ($query !== '' && fi_seo_has_unsafe_chars($query)) return null;
    if ($frag !== '' && fi_seo_has_unsafe_chars($frag)) return null;

    $final = $decodedPath . $query . $frag;
    if (strlen($final) > 1000) return null;
    return $final;
  }

  if (preg_match('#^https?://#i', $t)) {
    $encoded = fi_seo_encode_redirect_location($t);
    if (fi_seo_has_unsafe_chars($encoded)) return null;
    if (function_exists('fi_valid_url') ? fi_valid_url($encoded) : (filter_var($encoded, FILTER_VALIDATE_URL) !== false)) {
      return $t;
    }
  }
  return null;
}

function fi_seo_encode_redirect_location(string $target): string {
  $target = str_replace(["\r", "\n"], '', trim($target));
  if ($target === '') return '/';

  $encodePath = static function (string $path): string {
    $segs = explode('/', $path);
    $out = [];
    foreach ($segs as $seg) {
      if ($seg === '') {
        $out[] = '';
        continue;
      }
      // Avoid double-encoding already percent-encoded segments
      $decoded = str_contains($seg, '%') ? rawurldecode($seg) : $seg;
      $out[] = rawurlencode($decoded);
    }
    return implode('/', $out);
  };

  if (preg_match('#^(https?://[^/?\#]+)(/[^?\#]*)?(\?[^\#]*)?(\#.*)?$#i', $target, $m)) {
    $origin = $m[1];
    $path = ($m[2] ?? '') !== '' ? $encodePath($m[2]) : '';
    $query = $m[3] ?? '';
    $frag = $m[4] ?? '';
    return $origin . $path . $query . $frag;
  }

  $hashPos = strpos($target, '#');
  $frag = $hashPos !== false ? substr($target, $hashPos) : '';
  $beforeHash = $hashPos !== false ? substr($target, 0, $hashPos) : $target;
  $qPos = strpos($beforeHash, '?');
  $query = $qPos !== false ? substr($beforeHash, $qPos) : '';
  $pathPart = $qPos !== false ? substr($beforeHash, 0, $qPos) : $beforeHash;

  return $encodePath($pathPart) . $query . $frag;
}

function fi_seo_detect_redirect_loop(array $redirects): array {
  $edges = [];
  foreach ($redirects as $r) {
    if (!is_array($r)) continue;
    $from = (string)($r['from'] ?? '');
    $to = (string)($r['to'] ?? '');
    if ($from === '' || $to === '') continue;
    $fk = fi_seo_redirect_canonical_key($from);
    if (!str_starts_with($to, '/')) continue;
    $toNoHash = explode('#', $to, 2)[0];
    $tk = str_starts_with($toNoHash, '/?p=') ? $toNoHash : fi_seo_redirect_canonical_key(explode('?', $toNoHash, 2)[0]);
    if ($fk === $tk) {
      return ['has_loop' => true, 'loop_from' => $from];
    }
    $edges[$fk] = $tk;
  }

  foreach ($edges as $start => $next) {
    $visited = [$start => true];
    $cur = $next;
    $hops = 0;
    while (isset($edges[$cur]) && $hops < 50) {
      if (isset($visited[$cur])) {
        return ['has_loop' => true, 'loop_from' => $start];
      }
      $visited[$cur] = true;
      $cur = $edges[$cur];
      $hops++;
    }
    if (isset($visited[$cur])) {
      return ['has_loop' => true, 'loop_from' => $start];
    }
  }
  return ['has_loop' => false, 'loop_from' => ''];
}

function fi_seo_is_clean_ascii_redirect(string $from, string $to): bool {
  if (str_contains($from, '?')) return false;
  if (!preg_match('#^/[a-zA-Z0-9/_\-.]+$#', $from)) return false;
  if (preg_match('/[^\x20-\x7E]/', $to)) return false;
  return true;
}

function fi_seo_sync_htaccess_redirects(array $redirects, string $root = FASTILIE_ROOT): bool {
  $syncFn = static function () use ($redirects, $root): bool {
  $htPath = rtrim($root, '/') . '/.htaccess';
  $existing = is_file($htPath) ? (string)@file_get_contents($htPath) : "Options -Indexes\n";

  // Remove previous managed block
  $cleaned = (string)preg_replace('/\r?\n?# BEGIN FASTILIE REDIRECTS.*?# END FASTILIE REDIRECTS\r?\n?/s', "\n", $existing);
  $cleaned = rtrim($cleaned) . "\n";

  $rules = [];
  foreach ($redirects as $r) {
    if (count($rules) >= FASTILIE_MAX_HTACCESS_REDIRECTS) break;
    $from = fi_seo_normalize_redirect_from((string)($r['from'] ?? ''));
    $rawCode = (int)($r['code'] ?? 301);
    $code = in_array($rawCode, [301, 302, 410], true) ? $rawCode : 301;
    $to = $code === 410 ? '' : fi_seo_normalize_redirect_to((string)($r['to'] ?? ''));
    if ($from === null || ($code !== 410 && ($to === null || fi_seo_redirect_canonical_key($from) === fi_seo_redirect_canonical_key($to)))) continue;
    // Skip UTF-8 and ?p= rules in .htaccess; 404.php handles them cleanly without Apache decoding bugs
    if (!fi_seo_is_clean_ascii_redirect($from, $code === 410 ? '/' : (string)$to)) continue;
    $relFrom = trim($from, '/');
    if ($relFrom === '') continue;
    $escaped = preg_replace('/([.^$+*?()\[\]{}|\\\\])/', '\\\\$1', $relFrom);
    $rules[] = $code === 410
      ? (' RewriteRule ^' . $escaped . '/?$ - [G,L]')
      : (' RewriteRule ^' . $escaped . '/?$ ' . $to . ' [R=' . $code . ',L]');
  }

  $block = '';
  if ($rules) {
    $block = "\n# BEGIN FASTILIE REDIRECTS\n<IfModule mod_rewrite.c>\n RewriteEngine On\n"
      . implode("\n", $rules)
      . "\n</IfModule>\n# END FASTILIE REDIRECTS\n";
  }

  $final = $cleaned . $block;
  $tmp = $htPath . '.' . bin2hex(random_bytes(4)) . '.tmp';
  if (@file_put_contents($tmp, $final, LOCK_EX) === false) return false;
  @chmod($tmp, 0644);
  if (!@rename($tmp, $htPath)) {
    @unlink($tmp);
    return false;
  }
  return true;
  };
  if (function_exists('fi_with_lock')) {
    try { return (bool)fi_with_lock('htaccess', $syncFn, $root); } catch (Throwable) {}
  }
  return $syncFn();
}

function fi_seo_resolve_redirect(string $requestUri, string $root = FASTILIE_ROOT): ?array {
  $state = function_exists('fi_seo_read') ? fi_seo_read($root) : ['redirects' => []];
  $redirects = is_array($state['redirects'] ?? null) ? $state['redirects'] : [];
  if (!$redirects) return null;

  $uri = trim($requestUri);
  if ($uri === '') $uri = '/';
  $qPos = strpos($uri, '?');
  $rawPath = $qPos !== false ? substr($uri, 0, $qPos) : $uri;
  $queryStr = $qPos !== false ? substr($uri, $qPos + 1) : '';

  $candidates = [];
  if (($rawPath === '/' || $rawPath === '' || $rawPath === '/404.php') && $queryStr !== '') {
    $qs = [];
    parse_str($queryStr, $qs);
    if (isset($qs['p']) && is_string($qs['p']) && preg_match('/^[0-9]+$/', $qs['p'])) {
      $candidates['/?p=' . $qs['p']] = true;
    }
  }

  $decodedPath = rawurldecode($rawPath);
  if ($decodedPath !== '' && mb_check_encoding($decodedPath, 'UTF-8')) {
    if (!str_starts_with($decodedPath, '/')) $decodedPath = '/' . $decodedPath;
    $decodedPath = (string)preg_replace('#/{2,}#', '/', $decodedPath);
    $candidates[fi_seo_redirect_canonical_key($decodedPath)] = true;
    $candidates[$decodedPath] = true;
  }

  foreach ($redirects as $r) {
    if (!is_array($r)) continue;
    $from = fi_seo_normalize_redirect_from((string)($r['from'] ?? ''));
    $rawCode = (int)($r['code'] ?? 301);
    $code = in_array($rawCode, [301, 302, 410], true) ? $rawCode : 301;
    $to = $code === 410 ? '' : fi_seo_normalize_redirect_to((string)($r['to'] ?? ''));
    if ($from === null || ($code !== 410 && $to === null)) continue;
    $fromKey = fi_seo_redirect_canonical_key($from);
    if (!isset($candidates[$from]) && !isset($candidates[$fromKey])) continue;

    $location = $code === 410 ? '' : fi_seo_encode_redirect_location((string)$to);
    return [
      'from' => $from,
      'to' => $to,
      'location' => $location,
      'code' => $code,
    ];
  }

  return null;
}
