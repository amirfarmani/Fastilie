<?php
declare(strict_types=1);

require dirname(__DIR__) . '/core.php';

fi_require_admin();
fi_require_perm('content');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  fi_json(['ok' => false], 405);
}
fi_verify_csrf();

$in = fi_read_json_body(1048576, false);
$cfg = fi_config();

$result = (array)fi_with_lock('content_json', static function () use ($in, $cfg): array {
  $d = fi_read();
  $d['content'] = $d['content'] ?? [];
  $d['images'] = $d['images'] ?? [];
  $d['seo'] = $d['seo'] ?? [];
  $d['mapping'] = is_array($d['mapping'] ?? null) ? $d['mapping'] : [];

  if (!empty($in['mapping']) && is_array($in['mapping'])) {
    $existingByKey = [];
    foreach ($d['mapping'] as $idx => $em) {
      if (is_array($em) && !empty($em['key'])) {
        $existingByKey[(string)$em['key']] = $idx;
      }
    }
    foreach ($in['mapping'] as $nm) {
      if (!is_array($nm)) {
        continue;
      }
      $mk = trim((string)($nm['key'] ?? ''));
      $sel = trim((string)($nm['selector'] ?? ''));
      $kind = (string)($nm['kind'] ?? 'text');
      $file = ltrim(str_replace('\\', '/', trim((string)($nm['file'] ?? 'index.html'))), '/');
      $tag = strtolower((string)preg_replace('/[^a-z0-9_-]/i', '', (string)($nm['tag'] ?? 'div')));
      $label = mb_substr(trim((string)($nm['label'] ?? $mk)), 0, 120, 'UTF-8');
      $val = (string)($nm['value'] ?? '');

      if ($mk === '' || !preg_match('/^[a-z0-9_.-]{3,64}$/i', $mk) || $sel === '' || strlen($sel) > 400) {
        continue;
      }
      if (!in_array($kind, ['text', 'image', 'link'], true) || $file === '' || strlen($file) > 200 || str_contains($file, '..')) {
        continue;
      }
      if (strlen($val) > 5000) {
        $val = substr($val, 0, 5000);
      }
      $entry = [
        'key' => $mk,
        'file' => $file,
        'selector' => $sel,
        'kind' => $kind,
        'tag' => $tag !== '' ? $tag : 'div',
        'label' => $label !== '' ? $label : $mk,
        'value' => $val,
      ];
      if (isset($existingByKey[$mk])) {
        $d['mapping'][$existingByKey[$mk]] = $entry;
      } else {
        $existingByKey[$mk] = count($d['mapping']);
        $d['mapping'][] = $entry;
      }
    }
  }

  $allowedContent = [];
  $allowedImages = [];
  foreach (($cfg['fields'] ?? []) as $f) {
    $k = (string)($f['key'] ?? '');
    if ($k !== '') {
      $allowedContent[$k] = (int)($f['max'] ?? 5000);
    }
  }
  foreach (($cfg['images'] ?? []) as $f) {
    $k = (string)($f['key'] ?? '');
    if ($k !== '') {
      $allowedImages[$k] = true;
    }
  }
  foreach (($d['mapping'] ?? []) as $m) {
    if (!is_array($m) || empty($m['key'])) {
      continue;
    }
    $k = (string)$m['key'];
    if (($m['kind'] ?? '') === 'image') {
      $allowedImages[$k] = true;
    } else {
      $allowedContent[$k] = 5000;
    }
  }

  foreach (($in['content'] ?? []) as $k => $v) {
    if (!isset($allowedContent[$k])) {
      continue;
    }
    if (!is_string($v) || strlen($v) > $allowedContent[$k]) {
      return ['status' => 422, 'body' => ['ok' => false, 'error' => 'invalid_field', 'field' => $k]];
    }
    $d['content'][$k] = $v;
  }

  foreach (($in['images'] ?? []) as $k => $v) {
    if (!isset($allowedImages[$k])) {
      continue;
    }
    if (!is_string($v) || strlen($v) > 2000 || !preg_match('#^(https?://|/|\.\.?/)#i', $v)) {
      return ['status' => 422, 'body' => ['ok' => false, 'error' => 'invalid_image_path', 'field' => $k]];
    }
    $d['images'][$k] = $v;
  }

  foreach (($cfg['fields'] ?? []) as $f) {
    $k = (string)($f['key'] ?? '');
    if ($k === '' || !array_key_exists($k, $in['content'] ?? [])) {
      continue;
    }
    $v = $in['content'][$k];
    if (($f['type'] ?? '') === 'email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
      return ['status' => 422, 'body' => ['ok' => false, 'error' => 'invalid_email', 'field' => $k]];
    }
  }

  $seoAllowed = [
    'title', 'description', 'canonical', 'robots',
    'og_title', 'og_description', 'google_site_verification', 'google_analytics_id',
  ];
  foreach ($seoAllowed as $k) {
    if (array_key_exists($k, $in['seo'] ?? [])) {
      $v = $in['seo'][$k];
      if (!is_string($v) || strlen($v) > 5000) {
        return ['status' => 422, 'body' => ['ok' => false, 'error' => 'invalid_seo']];
      }
      $d['seo'][$k] = $v;
    }
  }

  $robots = $d['seo']['robots'] ?? 'index,follow';
  if (!in_array($robots, ['index,follow', 'noindex,follow', 'index,nofollow', 'noindex,nofollow'], true)) {
    return ['status' => 422, 'body' => ['ok' => false, 'error' => 'invalid_robots']];
  }
  if (!fi_valid_url((string)($d['seo']['canonical'] ?? ''))) {
    return ['status' => 422, 'body' => ['ok' => false, 'error' => 'invalid_canonical']];
  }
  if (($d['seo']['google_analytics_id'] ?? '') !== '' && !preg_match('/^G-[A-Z0-9]+$/', $d['seo']['google_analytics_id'])) {
    return ['status' => 422, 'body' => ['ok' => false, 'error' => 'invalid_analytics_id']];
  }

  if (!fi_write($d)) {
    return ['status' => 500, 'body' => ['ok' => false, 'error' => 'write_failed']];
  }
  if (!function_exists('fi_bake_content_into_html') && is_file(dirname(__DIR__) . '/html-baker.php')) {
    require_once dirname(__DIR__) . '/html-baker.php';
  }
  $baked = function_exists('fi_bake_content_into_html')
    ? fi_bake_content_into_html($d, FASTILIE_ROOT)
    : ['baked_files' => 0, 'baked_nodes' => 0];

  return [
    'status' => 200,
    'body' => [
      'ok' => true,
      'message' => 'ذخیره شد',
      'baked_files' => (int)($baked['baked_files'] ?? 0),
      'baked_nodes' => (int)($baked['baked_nodes'] ?? 0),
    ],
  ];
});

fi_json($result['body'], (int)$result['status']);
