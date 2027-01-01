<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';
require_once dirname(__DIR__) . '/fonts-manager.php';

fi_require_perm('settings');
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
  fi_json([
    'ok' => true,
    'config' => fi_fonts_read(FASTILIE_ROOT),
    'uploaded' => fi_fonts_list_uploaded(FASTILIE_ROOT),
  ]);
}

if ($method !== 'POST') {
  fi_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

fi_verify_csrf();
$ct = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
$in = str_contains($ct, 'application/json') ? fi_read_json_body(1048576, true) : $_POST;
$action = (string)($in['action'] ?? '');

if ($action === 'upload_font') {
  if (!isset($_FILES['font_file']) || !is_array($_FILES['font_file'])) {
    fi_json(['ok' => false, 'error' => 'missing_file', 'message' => 'فایل فونت انتخاب نشده است.'], 422);
  }
  $res = fi_fonts_upload($_FILES['font_file'], FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'save_accent') {
  $acc = (string)($in['admin_accent'] ?? 'charcoal');
  if ($acc === 'violet') $acc = 'coral';
  if (!in_array($acc, ['coral', 'charcoal'], true)) {
    fi_json(['ok' => false, 'error' => 'invalid_accent', 'message' => 'پالت رنگی نامعتبر است.'], 422);
  }
  $cfg = fi_fonts_save(['admin_accent' => $acc], FASTILIE_ROOT);
  fi_json(['ok' => true, 'admin_accent' => $cfg['admin_accent'], 'message' => 'پالت رنگی پنل ذخیره شد.']);
}

if ($action === 'save') {
  $cfg = fi_fonts_save($in, FASTILIE_ROOT);
  $ssrPath = dirname(__DIR__) . '/modules/shop/ssr.php';
  if (is_file($ssrPath) && function_exists('fi_db_is_sql') && fi_db_is_sql(FASTILIE_ROOT)) {
    try {
      require_once $ssrPath;
      if (function_exists('fi_shop_rebuild_all_ssr')) fi_shop_rebuild_all_ssr(FASTILIE_ROOT);
    } catch (Throwable $e) {}
  }
  fi_json(['ok' => true, 'config' => $cfg, 'message' => 'تنظیمات فونت ذخیره و اعمال شد.']);
}

if ($action === 'delete_font') {
  $res = fi_fonts_delete((string)($in['filename'] ?? ''), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 404);
}

fi_json(['ok' => false, 'error' => 'unknown_action'], 400);
