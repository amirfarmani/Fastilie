<?php
declare(strict_types=1);

/**
 * Centralized Redacted Error & Exception Logger (storage/logs/app.log).
 * Auto-rotates at 2MB and strips sensitive keys (password, token, secret, api_key).
 */

function fi_log_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/logs/app.log';
}

function fi_log_redact(array $ctx): array {
  $out = [];
  foreach ($ctx as $k => $v) {
    $lk = strtolower((string)$k);
    if (preg_match('/pass|secret|token|key|auth|cookie|hash/', $lk)) {
      $out[$k] = '[REDACTED]';
    } elseif (is_array($v)) {
      $out[$k] = fi_log_redact($v);
    } elseif (is_scalar($v) || $v === null) {
      $out[$k] = is_string($v) ? mb_substr($v, 0, 400) : $v;
    }
  }
  return $out;
}

function fi_log_error(string $level, string $message, array $ctx = [], string $root = FASTILIE_ROOT): void {
  $path = fi_log_path($root);
  $dir = dirname($path);
  if (!is_dir($dir)) @mkdir($dir, 0755, true);
  if (is_file($path) && @filesize($path) > 2 * 1024 * 1024) {
    @rename($path, $path . '.1');
  }
  $entry = [
    'ts' => gmdate('c'),
    'level' => strtoupper(trim($level) ?: 'ERROR'),
    'message' => mb_substr((string)preg_replace('/\b(pass(?:word)?|secret|token|api[_-]?key|authorization)\s*[:=]\s*[^\s,;]+/i', '$1=[REDACTED]', trim($message)), 0, 600),
    'uri' => (string)($_SERVER['REQUEST_URI'] ?? (PHP_SAPI === 'cli' ? 'cli' : '')),
    'ctx' => fi_log_redact($ctx),
  ];
  @file_put_contents($path, json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
}

function fi_log_tail(int $limit = 25, string $root = FASTILIE_ROOT): array {
  $path = fi_log_path($root);
  if (!is_file($path)) return [];
  $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
  if (!is_array($lines) || !$lines) return [];
  $slice = array_slice($lines, -max(1, min(100, $limit)));
  $out = [];
  foreach (array_reverse($slice) as $ln) {
    $dec = json_decode($ln, true);
    if (is_array($dec)) $out[] = $dec;
  }
  return $out;
}

function fi_register_error_handlers(string $root = FASTILIE_ROOT): void {
  if (PHP_SAPI === 'cli') return;
  set_error_handler(static function (int $severity, string $msg, string $file, int $line) use ($root): bool {
    if (!(error_reporting() & $severity)) return false;
    if (in_array($severity, [E_ERROR, E_WARNING, E_USER_ERROR, E_USER_WARNING, E_RECOVERABLE_ERROR], true)) {
      fi_log_error('PHP', $msg, ['file' => basename($file), 'line' => $line, 'severity' => $severity], $root);
    }
    return false;
  });
  set_exception_handler(static function (Throwable $ex) use ($root): void {
    fi_log_error('EXCEPTION', $ex->getMessage(), ['class' => get_class($ex), 'file' => basename($ex->getFile()), 'line' => $ex->getLine()], $root);
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
    $wantsJson = str_contains($uri, '/api/') || str_contains($uri, '/api.php') || str_contains($accept, 'application/json');
    if (!headers_sent()) {
      http_response_code(500);
      header($wantsJson ? 'Content-Type: application/json; charset=utf-8' : 'Content-Type: text/html; charset=utf-8');
    }
    if ($wantsJson) {
      echo json_encode([
        'ok' => false,
        'error' => 'internal_server_error',
        'message' => 'خطای داخلی سرور رخ داد. جزئیات در گزارش خطا ثبت شد.',
      ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } else {
      echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>خطای سرور | Fastilie</title><body style="font-family:Tahoma,sans-serif;background:#f6f7fb;color:#1d2033;display:grid;place-items:center;min-height:100vh;margin:0;padding:20px"><div style="background:#fff;border:1px solid #e6e8f2;border-radius:14px;padding:24px;max-width:460px;text-align:center"><h2 style="margin:0 0 10px;font-size:17px">خطای داخلی سرور رخ داد. جزئیات در گزارش خطا ثبت شد.</h2><p style="margin:0 0 16px;font-size:13px;color:#6c7086">برای مشاهده جزئیات دقیق خطا بدون نیاز به ورود به هاست، گزارش خطا را در پنل باز کنید.</p><a href="/admin/health.php#error-logs" style="display:inline-block;background:#6548dc;color:#fff;text-decoration:none;padding:9px 16px;border-radius:9px;font-size:13px;font-weight:700">مشاهده گزارش خطا در پنل</a></div></body></html>';
    }
  });
}
