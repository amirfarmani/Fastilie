<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('forms', 'api', FASTILIE_ROOT);
require_once __DIR__ . '/forms-core.php';

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
  fi_require_admin();
  fi_require_perm('forms');
  $action = (string)($_GET['action'] ?? 'list');

  if ($action === 'export_csv') {
    $slug = fi_forms_normalize_slug((string)($_GET['form'] ?? ''));
    if ($slug === null) {
      fi_json(['ok' => false, 'error' => 'invalid_form'], 400);
    }
    $csv = fi_forms_export_csv_string($slug, FASTILIE_ROOT);
    if ($csv === null) {
      fi_json(['ok' => false, 'error' => 'export_failed'], 500);
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="fastilie-form-' . $slug . '.csv"');
    header('Cache-Control: no-store');
    echo $csv;
    exit;
  }

  $forms = fi_forms_list(FASTILIE_ROOT);
  $selected = (string)($_GET['form'] ?? ($forms[0]['slug'] ?? ''));
  $entries = $selected !== '' ? fi_forms_read_entries($selected, FASTILIE_ROOT) : [];
  fi_json([
    'ok' => true,
    'forms' => $forms,
    'selected' => $selected,
    'entries' => $entries,
    'settings' => fi_forms_settings_read(FASTILIE_ROOT),
  ]);
}

if ($method !== 'POST') {
  fi_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

$contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
if (str_contains($contentType, 'application/json')) {
  $in = fi_read_json_body(FASTILIE_FORMS_MAX_PAYLOAD_BYTES * 2, false);
} else {
  $in = $_POST;
}

$action = (string)($in['action'] ?? 'submit');

// Public endpoint: submit form
if ($action === 'submit') {
  if (function_exists('fi_maintenance_read') && !empty(fi_maintenance_read(FASTILIE_ROOT)['enabled'])) fi_json(['ok' => false, 'error' => 'maintenance_mode', 'message' => fi_maintenance_read(FASTILIE_ROOT)['message']], 503);

  $slug = (string)($in['form'] ?? '');
  $fields = is_array($in['fields'] ?? null) ? $in['fields'] : $in;
  $meta = [
    'page' => (string)($in['page'] ?? ($in['_fi_page'] ?? '/')),
    'honeypot' => (string)($in['_fi_hp'] ?? ($fields['_fi_hp'] ?? '')),
    'ip' => fi_client_ip(FASTILIE_ROOT),
  ];
  $res = fi_forms_submit($slug, $fields, $meta, FASTILIE_ROOT);
  $status = !empty($res['ok']) ? 200 : (($res['error'] ?? '') === 'rate_limited' ? 429 : 422);
  fi_json($res, $status);
}

// All management actions require admin session + CSRF
fi_require_admin();
fi_require_perm('forms');
fi_verify_csrf();

if ($action === 'mark_read' || $action === 'mark_unread') {
  $res = fi_forms_set_read(
    (string)($in['form'] ?? ''),
    (string)($in['id'] ?? ''),
    $action === 'mark_read',
    FASTILIE_ROOT
  );
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'delete_entry') {
  $res = fi_forms_delete_entry((string)($in['form'] ?? ''), (string)($in['id'] ?? ''), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'delete_form') {
  $res = fi_forms_delete_form((string)($in['form'] ?? ''), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'save_settings') {
  $res = fi_forms_settings_save($in, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'rename_form') {
  $slug = trim((string)($in['form'] ?? ''));
  $title = mb_substr(trim((string)($in['title'] ?? '')), 0, 80);
  if ($slug === '' || !preg_match('/^[a-z0-9_-]{1,60}$/i', $slug) || $title === '') {
    fi_json(['ok' => false, 'error' => 'invalid_form_title', 'message' => 'نام نمایشی فرم معتبر نیست.'], 422);
  }
  $cur = fi_forms_settings_read(FASTILIE_ROOT);
  if (!is_array($cur['form_titles'] ?? null)) $cur['form_titles'] = [];
  $cur['form_titles'][strtolower($slug)] = $title;
  $dir = fi_module_data_dir('forms', FASTILIE_ROOT);
  $path = $dir . '/settings.json';
  $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
  $enc = json_encode($cur, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
  if ($enc === false || @file_put_contents($tmp, $enc, LOCK_EX) === false || !@rename($tmp, $path)) {
    @unlink($tmp);
    fi_json(['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره نام فرم ناموفق بود.'], 500);
  }
  @chmod($path, 0600);
  fi_json(['ok' => true, 'title' => $title, 'message' => 'نام نمایشی فرم ذخیره شد.']);
}

fi_json(['ok' => false, 'error' => 'unknown_action'], 400);
