<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('campaigns', 'api', FASTILIE_ROOT);
require_once __DIR__ . '/campaigns-core.php';

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
  $action = (string)($_GET['action'] ?? 'active');

  if ($action === 'active') {
    $placement = isset($_GET['placement']) ? trim((string)$_GET['placement']) : null;
    $items = fi_campaigns_list($placement, true, null, FASTILIE_ROOT);
    // Strip internal click counts from public API response
    $pub = array_map(static function (array $it): array {
      unset($it['clicks'], $it['created_at'], $it['updated_at']);
      return $it;
    }, $items);
    header('Cache-Control: no-store');
    fi_json(['ok' => true, 'items' => $pub]);
  }

  if ($action === 'list') {
    fi_require_perm('campaigns');
    fi_json(['ok' => true, 'items' => fi_campaigns_list(null, false, null, FASTILIE_ROOT)]);
  }

  fi_json(['ok' => false, 'error' => 'unknown_action'], 400);
}

if ($method !== 'POST') {
  fi_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

$ct = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
if (str_contains($ct, 'application/json')) {
  $in = fi_read_json_body(1048576, true);
  if (!is_array($in)) {
    fi_json(['ok' => false, 'error' => 'invalid_json'], 400);
  }
} else {
  $in = $_POST;
}

$action = (string)($in['action'] ?? '');

// Public click tracking endpoint
if ($action === 'click') {
  $res = fi_campaigns_record_click((string)($in['id'] ?? ''), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 404);
}

// All mutations require 'campaigns' RBAC permission + CSRF
fi_require_perm('campaigns');
fi_verify_csrf();

if ($action === 'save') {
  $res = fi_campaigns_save($in, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'delete') {
  $res = fi_campaigns_delete((string)($in['id'] ?? ''), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'upload_image') {
  if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
    fi_json(['ok' => false, 'error' => 'missing_file', 'message' => 'تصویری انتخاب نشده است.'], 422);
  }
  $f = $_FILES['file'];
  if ((int)$f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name']) || (int)$f['size'] > 8 * 1024 * 1024) {
    fi_json(['ok' => false, 'error' => 'invalid_upload', 'message' => 'آپلود تصویر ناموفق است یا حجم آن بیش از ۸ مگابایت است.'], 422);
  }
  $mime = '';
  if (class_exists('finfo')) {
    $fi = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$fi->file((string)$f['tmp_name']);
  }
  $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
  if (!isset($allowed[$mime])) {
    fi_json(['ok' => false, 'error' => 'unsupported_type', 'message' => 'فقط تصاویر JPG، PNG، WebP و GIF مجاز هستند.'], 422);
  }
  $dir = FASTILIE_ROOT . '/uploads/campaigns';
  if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
    fi_json(['ok' => false, 'error' => 'mkdir_failed'], 500);
  }
  $name = 'banner_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $allowed[$mime];
  if (!move_uploaded_file((string)$f['tmp_name'], $dir . '/' . $name)) {
    fi_json(['ok' => false, 'error' => 'move_failed'], 500);
  }
  @chmod($dir . '/' . $name, 0644);
  fi_json(['ok' => true, 'url' => '/uploads/campaigns/' . $name, 'message' => 'تصویر بنر آپلود شد.']);
}

fi_json(['ok' => false, 'error' => 'unknown_action'], 400);
