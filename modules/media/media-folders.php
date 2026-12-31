<?php
declare(strict_types=1);

/**
 * Fastilie Media Hub v2 — Virtual Folders (Create/Rename/Delete), Bulk Operations & 1-Click Smart Auto-Organize.
 */

function fi_media_builtin_folders(): array {
  return [
    'theme' => 'تصاویر قالب',
    'blog' => 'وبلاگ و مقالات',
    'shop' => 'محصولات فروشگاه',
    'pages' => 'برگه‌ها و ویرایشگر',
    'campaigns' => 'بنرها و کمپین‌ها',
    'wp-import' => 'واردشده از وردپرس',
    'general' => 'عمومی / دسته‌بندی‌نشده',
  ];
}

function fi_media_normalize_folder(string $raw): string {
  $slug = strtolower(trim($raw));
  $slug = preg_replace('/[^a-z0-9_-]+/', '-', $slug);
  $slug = trim((string)$slug, '-_');
  if ($slug === '' || $slug === 'all') return 'general';
  return substr($slug, 0, 40);
}

function fi_media_custom_folders_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/modules/media/folders.json';
}

function fi_media_custom_folders_read(string $root = FASTILIE_ROOT): array {
  $p = fi_media_custom_folders_path($root);
  if (!is_file($p)) return [];
  $dec = json_decode((string)@file_get_contents($p), true);
  return is_array($dec) ? $dec : [];
}

function fi_media_custom_folders_write(array $custom, string $root = FASTILIE_ROOT): bool {
  $p = fi_media_custom_folders_path($root);
  if (!is_dir(dirname($p))) @mkdir(dirname($p), 0750, true);
  return @file_put_contents($p, json_encode($custom, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX) !== false;
}

function fi_media_create_folder(string $label, string $slugRaw = '', string $root = FASTILIE_ROOT): array {
  $label = mb_substr(trim($label), 0, 60);
  if ($label === '') {
    return ['ok' => false, 'error' => 'empty_label', 'message' => 'نام پوشه نمی‌تواند خالی باشد.'];
  }
  $slug = $slugRaw !== '' ? fi_media_normalize_folder($slugRaw) : fi_media_normalize_folder($label);
  if ($slug === 'general' || strlen($slug) < 2) {
    $slug = 'f-' . substr(bin2hex(random_bytes(3)), 0, 6);
  }
  $builtins = fi_media_builtin_folders();
  if (isset($builtins[$slug])) {
    return ['ok' => false, 'error' => 'reserved_folder', 'message' => 'این پوشه از پیش در پوشه‌های سیستمی وجود دارد.'];
  }
  $custom = fi_media_custom_folders_read($root);
  $custom[$slug] = $label;
  fi_media_custom_folders_write($custom, $root);
  return ['ok' => true, 'slug' => $slug, 'label' => $label, 'message' => 'پوشه جدید ساخته شد.'];
}

function fi_media_rename_folder(string $slugRaw, string $newLabel, string $root = FASTILIE_ROOT): array {
  $slug = fi_media_normalize_folder($slugRaw);
  $label = mb_substr(trim($newLabel), 0, 60);
  if ($label === '') {
    return ['ok' => false, 'error' => 'empty_label', 'message' => 'نام جدید پوشه نمی‌تواند خالی باشد.'];
  }
  $builtins = fi_media_builtin_folders();
  if (isset($builtins[$slug])) {
    return ['ok' => false, 'error' => 'builtin_protected', 'message' => 'پوشه‌های پیش‌فرض سیستم قابل تغییر نام نیستند.'];
  }
  $custom = fi_media_custom_folders_read($root);
  $custom[$slug] = $label;
  fi_media_custom_folders_write($custom, $root);
  fi_audit_log('media_folder_renamed', $slug, ['label' => $label], $root);
  return ['ok' => true, 'slug' => $slug, 'label' => $label, 'message' => 'نام پوشه با موفقیت تغییر کرد.'];
}

function fi_media_delete_folder(string $slugRaw, string $root = FASTILIE_ROOT): array {
  $slug = fi_media_normalize_folder($slugRaw);
  $builtins = fi_media_builtin_folders();
  if (isset($builtins[$slug])) {
    return ['ok' => false, 'error' => 'builtin_protected', 'message' => 'پوشه‌های پیش‌فرض سیستم قابل حذف نیستند.'];
  }
  $custom = fi_media_custom_folders_read($root);
  $existed = isset($custom[$slug]);
  unset($custom[$slug]);
  fi_media_custom_folders_write($custom, $root);

  // Move any files in this folder safely back to 'general' (never delete binary files!)
  $moved = 0;
  $pdo = fi_media_sql_pdo($root);
  if ($pdo !== null) {
    $tMedia = fi_db_table('media', $root);
    $st = $pdo->prepare("UPDATE {$tMedia} SET folder = 'general' WHERE folder = ?");
    $st->execute([$slug]);
    $moved = $st->rowCount();
  } else {
    fi_with_lock('media_index', static function () use ($slug, $root, &$moved): void {
      $items = fi_media_read_index($root);
      foreach ($items as &$it) {
        if ((string)($it['folder'] ?? '') === $slug) {
          $it['folder'] = 'general';
          $moved++;
        }
      }
      unset($it);
      if ($moved > 0) fi_media_write_index($items, $root);
    }, $root);
  }
  if (!$existed && $moved === 0) {
    return ['ok' => false, 'error' => 'not_found', 'message' => 'پوشه موردنظر پیدا نشد.'];
  }
  fi_audit_log('media_folder_deleted', $slug, ['moved_to_general' => $moved], $root);
  return [
    'ok' => true,
    'moved' => $moved,
    'message' => $moved > 0
      ? "پوشه حذف شد و {$moved} فایل آن به پوشه عمومی منتقل شدند."
      : 'پوشه با موفقیت حذف شد.',
  ];
}

function fi_media_folders_summary(string $root = FASTILIE_ROOT, string $type = ''): array {
  $counts = fi_media_folder_counts($root, $type);
  $totalAll = array_sum($counts);
  $builtins = fi_media_builtin_folders();
  $custom = fi_media_custom_folders_read($root);
  $out = [['slug' => 'all', 'label' => 'همه فایل‌ها', 'count' => $totalAll, 'builtin' => true]];
  foreach ($builtins as $slug => $label) {
    $out[] = ['slug' => $slug, 'label' => $label, 'count' => (int)($counts[$slug] ?? 0), 'builtin' => true];
  }
  foreach ($custom as $slug => $label) {
    if (isset($builtins[$slug])) continue;
    $out[] = ['slug' => (string)$slug, 'label' => (string)$label, 'count' => (int)($counts[$slug] ?? 0), 'builtin' => false];
  }
  foreach ($counts as $slug => $cnt) {
    if ($slug === '' || isset($builtins[$slug]) || isset($custom[$slug])) continue;
    $out[] = ['slug' => (string)$slug, 'label' => (string)$slug, 'count' => (int)$cnt, 'builtin' => false];
  }
  return $out;
}

function fi_media_bulk_move(array $ids, string $folderRaw, string $root = FASTILIE_ROOT): array {
  $cleanIds = array_values(array_unique(array_filter(array_map(static fn($x) => trim((string)$x), $ids))));
  if (!$cleanIds) {
    return ['ok' => false, 'error' => 'empty_ids', 'message' => 'هیچ فایلی انتخاب نشده است.'];
  }
  $folder = fi_media_normalize_folder($folderRaw);
  $moved = fi_media_sql_bulk_move($cleanIds, $folder, $root);
  if ($moved === null) {
    $moved = 0;
    $idSet = array_flip($cleanIds);
    fi_with_lock('media_index', static function () use ($idSet, $folder, $root, &$moved): void {
      $items = fi_media_read_index($root);
      foreach ($items as &$it) {
        if (isset($idSet[(string)($it['id'] ?? '')])) {
          $it['folder'] = $folder;
          $moved++;
        }
      }
      unset($it);
      if ($moved > 0) fi_media_write_index($items, $root);
    }, $root);
  }
  fi_audit_log('media_moved', $folder, ['count' => $moved], $root);
  return ['ok' => true, 'moved' => $moved, 'folder' => $folder, 'message' => "{$moved} فایل به پوشه منتقل شد."];
}

function fi_media_bulk_delete(array $ids, string $root = FASTILIE_ROOT): array {
  $cleanIds = array_values(array_unique(array_filter(array_map(static fn($x) => trim((string)$x), $ids))));
  if (!$cleanIds) {
    return ['ok' => false, 'error' => 'empty_ids', 'message' => 'هیچ فایلی انتخاب نشده است.'];
  }
  $deleted = 0;
  foreach ($cleanIds as $id) {
    $res = fi_media_delete($id, $root);
    if (!empty($res['ok'])) $deleted++;
  }
  return ['ok' => true, 'deleted' => $deleted, 'message' => "{$deleted} فایل حذف شد."];
}

/** 1-Click Smart Auto-Organize: inspects Blog, Shop, Campaigns, Pages & WP-Import paths to classify existing 'general' media. */
function fi_media_auto_organize(string $root = FASTILIE_ROOT): array {
  $root = rtrim($root, '/');
  $items = fi_media_read_index($root);
  if (!$items) {
    return ['ok' => true, 'moved' => 0, 'message' => 'فایلی برای مرتب‌سازی وجود ندارد.'];
  }

  $blobs = ['shop' => '', 'blog' => '', 'campaigns' => '', 'pages' => ''];
  if (function_exists('fi_db_is_sql') && fi_db_is_sql($root)) {
    try {
      $pdo = fi_db($root);
      if ($pdo !== null) {
        $tProd = fi_db_table('shop_products', $root);
        foreach ($pdo->query("SELECT image, gallery_json, description FROM {$tProd}")->fetchAll() as $r) {
          $blobs['shop'] .= ' ' . (string)($r['image'] ?? '') . ' ' . (string)($r['gallery_json'] ?? '') . ' ' . (string)($r['description'] ?? '');
        }
      }
    } catch (Throwable $e) {}
  }
  foreach (glob($root . '/storage/modules/blog/*.json') ?: [] as $bf) { $blobs['blog'] .= ' ' . (string)@file_get_contents($bf); }
  foreach (glob($root . '/storage/modules/campaigns/*.json') ?: [] as $cf) { $blobs['campaigns'] .= ' ' . (string)@file_get_contents($cf); }
  foreach (fi_media_list_html_pages($root) as $pg) { $blobs['pages'] .= ' ' . (string)@file_get_contents($pg['path']); }
  if (is_file($root . '/storage/content.json')) $blobs['pages'] .= ' ' . (string)@file_get_contents($root . '/storage/content.json');

  foreach ($blobs as $bk => $bv) { $blobs[$bk] = str_replace('\\/', '/', $bv); }

  $byTarget = [];
  foreach ($items as $it) {
    $curFolder = (string)($it['folder'] ?? 'general');
    if ($curFolder !== '' && $curFolder !== 'general') continue;
    $id = (string)($it['id'] ?? '');
    $url = (string)($it['url'] ?? '');
    $rel = (string)($it['rel_path'] ?? '');
    if ($id === '' || $url === '') continue;

    $target = '';
    if (str_contains($blobs['shop'], $url)) $target = 'shop';
    elseif (str_contains($blobs['blog'], $url)) $target = 'blog';
    elseif (str_contains($blobs['campaigns'], $url)) $target = 'campaigns';
    elseif (str_contains($blobs['pages'], $url)) $target = 'pages';
    elseif (str_contains($rel, 'wp-import') || str_contains($url, 'wp-import')) $target = 'wp-import';

    if ($target !== '') $byTarget[$target][] = $id;
  }

  $totalMoved = 0;
  foreach ($byTarget as $folder => $ids) {
    $r = fi_media_bulk_move($ids, $folder, $root);
    $totalMoved += (int)($r['moved'] ?? 0);
  }
  return [
    'ok' => true,
    'moved' => $totalMoved,
    'message' => $totalMoved > 0
      ? "{$totalMoved} فایل به‌صورت خودکار در پوشه‌های وبلاگ، فروشگاه، کمپین و برگه‌ها دسته‌بندی شدند."
      : 'همه فایل‌های قابل تشخیص از قبل مرتب شده‌اند.',
  ];
}
