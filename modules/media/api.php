<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('media', 'api', FASTILIE_ROOT);
require_once __DIR__ . '/media-core.php';

fi_require_perm('media');
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
  if ((string)($_GET['action'] ?? '') === 'usage') {
    $res = fi_media_usage((string)($_GET['id'] ?? $_GET['url'] ?? ''), FASTILIE_ROOT);
    fi_json($res, !empty($res['ok']) ? 200 : 404);
  }
  $type = (string)($_GET['type'] ?? '');
  fi_media_sync_theme_assets(FASTILIE_ROOT);
  $res = fi_media_query([
    'q' => (string)($_GET['q'] ?? ''),
    'type' => $type,
    'folder' => (string)($_GET['folder'] ?? ''),
    'sort' => (string)($_GET['sort'] ?? 'newest'),
    'page' => (int)($_GET['page'] ?? 1),
    'per_page' => (int)($_GET['per_page'] ?? 0),
  ], FASTILIE_ROOT);
  $perPage = (int)$res['per_page'];
  $total = (int)$res['total'];
  $totalPages = $perPage > 0 ? max(1, (int)ceil($total / $perPage)) : 1;
  $countType = in_array(strtolower(trim($type)), ['image', 'pdf'], true) ? $type : '';
  fi_json([
    'ok' => true,
    'items' => $res['items'],
    'total' => $total,
    'page' => (int)$res['page'],
    'per_page' => $perPage,
    'total_pages' => $totalPages,
    'folders' => fi_media_folders_summary(FASTILIE_ROOT, $countType),
    'storage' => fi_media_storage_stats(FASTILIE_ROOT),
  ]);
}

if ($method !== 'POST') {
  fi_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

fi_verify_csrf();
$ct = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
$in = str_contains($ct, 'application/json') ? fi_read_json_body(1048576, true) : $_POST;
if (!is_array($in)) {
  fi_json(['ok' => false, 'error' => 'invalid_json', 'message' => 'بدنه JSON نامعتبر است.'], 400);
}
$action = (string)($in['action'] ?? '');

if ($action === 'upload') {
  if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
    fi_json(['ok' => false, 'error' => 'missing_file', 'message' => 'فایلی انتخاب نشده است.'], 422);
  }
  $res = fi_media_upload(
    $_FILES['file'],
    (string)($in['alt'] ?? ''),
    ($in['convert_webp'] ?? '1') !== '0',
    FASTILIE_ROOT,
    (string)($in['folder'] ?? 'general'),
    ($in['dedup'] ?? '1') !== '0'
  );
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'replace') {
  if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
    fi_json(['ok' => false, 'error' => 'missing_file', 'message' => 'فایل جایگزین انتخاب نشده است.'], 422);
  }
  $res = fi_media_replace((string)($in['id'] ?? ''), $_FILES['file'], FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'check_usage') {
  $ids = is_array($in['ids'] ?? null) ? $in['ids'] : (!empty($in['id']) ? [(string)$in['id']] : []);
  fi_json(fi_media_usage_bulk($ids, FASTILIE_ROOT), 200);
}

if ($action === 'update_alt') {
  $res = fi_media_update_alt((string)($in['id'] ?? ''), (string)($in['alt'] ?? ''), FASTILIE_ROOT);
  if (!empty($res['ok']) && isset($in['folder']) && trim((string)$in['folder']) !== '') {
    fi_media_bulk_move([(string)($in['id'] ?? '')], (string)$in['folder'], FASTILIE_ROOT);
  }
  fi_json($res, !empty($res['ok']) ? 200 : 404);
}

if ($action === 'move') {
  $ids = is_array($in['ids'] ?? null) ? $in['ids'] : (!empty($in['id']) ? [(string)$in['id']] : []);
  $res = fi_media_bulk_move($ids, (string)($in['folder'] ?? 'general'), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'bulk_delete') {
  $ids = is_array($in['ids'] ?? null) ? $in['ids'] : [];
  if (!empty($in['guard']) && empty($in['force'])) {
    $chk = fi_media_usage_bulk($ids, FASTILIE_ROOT);
    if ((int)($chk['in_use_count'] ?? 0) > 0) {
      fi_json(['ok' => false, 'in_use' => true, 'in_use_count' => $chk['in_use_count'], 'items' => $chk['items'], 'message' => 'برخی فایل‌های انتخاب‌شده در سایت استفاده شده‌اند.'], 409);
    }
  }
  $res = fi_media_bulk_delete($ids, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'create_folder') {
  $res = fi_media_create_folder((string)($in['label'] ?? ''), (string)($in['slug'] ?? ''), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'rename_folder') {
  $res = fi_media_rename_folder((string)($in['slug'] ?? ''), (string)($in['label'] ?? ''), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'delete_folder') {
  $res = fi_media_delete_folder((string)($in['slug'] ?? ''), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'auto_organize') {
  $res = fi_media_auto_organize(FASTILIE_ROOT);
  fi_json($res, 200);
}

if ($action === 'delete') {
  $id = (string)($in['id'] ?? '');
  if (!empty($in['guard']) && empty($in['force'])) {
    $u = fi_media_usage($id, FASTILIE_ROOT);
    if ((int)($u['count'] ?? 0) > 0) {
      fi_json(['ok' => false, 'in_use' => true, 'count' => $u['count'], 'usages' => $u['usages'], 'message' => 'این فایل در سایت در حال استفاده است.'], 409);
    }
  }
  $res = fi_media_delete($id, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 404);
}

fi_json(['ok' => false, 'error' => 'unknown_action'], 400);
