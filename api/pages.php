<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';

fi_require_admin();
fi_require_perm('pages');

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'GET') {
  $state = fi_pages_read(FASTILIE_ROOT);
  fi_json(['ok' => true, 'pages' => array_values($state['pages'])]);
}

if ($method !== 'POST') {
  fi_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

fi_verify_csrf();

$contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
if (str_contains($contentType, 'application/json')) {
  $in = fi_read_json_body(1048576, true);
  if (!is_array($in)) {
    fi_json(['ok' => false, 'error' => 'invalid_json', 'message' => 'بدنه JSON نامعتبر است.'], 400);
  }
  $action = (string)($in['action'] ?? '');
} else {
  $in = $_POST;
  $action = (string)($_POST['action'] ?? 'save');
}

if ($action === 'save') {
  if (fi_admin_role() !== 'owner') { fi_json(['ok' => false, 'error' => 'owner_only', 'message' => 'آپلود یا ذخیره HTML خام صفحه فقط برای مالک اصلی سایت مجاز است.'], 403); }
  $slug = (string)($in['slug'] ?? '');
  $title = (string)($in['title'] ?? '');
  $authRequired = filter_var($in['auth_required'] ?? false, FILTER_VALIDATE_BOOLEAN);
  $autoInject = array_key_exists('auto_inject', $in) ? filter_var($in['auto_inject'], FILTER_VALIDATE_BOOLEAN) : true;
  $loginRedirect = (string)($in['login_redirect'] ?? '/login/');
  $html = '';

  if (isset($_FILES['html_file']) && is_array($_FILES['html_file']) && (int)($_FILES['html_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $f = $_FILES['html_file'];
    if ((int)$f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'])) {
      fi_json(['ok' => false, 'error' => 'upload_failed', 'message' => 'آپلود فایل HTML ناموفق بود.'], 422);
    }
    $ext = strtolower(pathinfo((string)($f['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, ['html', 'htm'], true)) {
      fi_json(['ok' => false, 'error' => 'invalid_extension', 'message' => 'فقط فایل با پسوند .html یا .htm مجاز است.'], 422);
    }
    if ((int)$f['size'] > FASTILIE_MAX_PAGE_HTML_BYTES) {
      fi_json(['ok' => false, 'error' => 'html_too_large', 'message' => 'حجم فایل HTML بیش از حد مجاز است.'], 422);
    }
    $html = (string)@file_get_contents((string)$f['tmp_name']);
  } else {
    $html = (string)($in['html'] ?? '');
  }

  $res = fi_page_save($slug, $html, $title, $authRequired, $loginRedirect, FASTILIE_ROOT, $autoInject);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'duplicate') {
  $res = fi_page_duplicate(
    (string)($in['source'] ?? ''),
    (string)($in['slug'] ?? ''),
    (string)($in['title'] ?? ''),
    FASTILIE_ROOT
  );
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'rollback') {
  $res = fi_page_rollback((string)($in['slug'] ?? ''), (string)($in['backup_id'] ?? ''), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'toggle_auth') {
  $res = fi_page_toggle_auth(
    (string)($in['slug'] ?? ''),
    filter_var($in['auth_required'] ?? false, FILTER_VALIDATE_BOOLEAN),
    (string)($in['login_redirect'] ?? '/login/'),
    FASTILIE_ROOT
  );
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'delete') {
  $res = fi_page_delete((string)($in['slug'] ?? ''), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

fi_json(['ok' => false, 'error' => 'unknown_action', 'message' => 'عملیات نامعتبر است.'], 400);
