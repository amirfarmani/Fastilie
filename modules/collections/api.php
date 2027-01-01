<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('collections', 'api', FASTILIE_ROOT);
require_once __DIR__ . '/collections-core.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  fi_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

$raw = (string)file_get_contents('php://input');
$in = json_decode($raw, true);
if (!is_array($in)) $in = $_POST;
$action = trim((string)($in['action'] ?? ''));

fi_require_perm('content');
fi_verify_csrf();

// Schema management actions require 'site' permission (Owner / Admin)
if (in_array($action, ['install_preset', 'save_schema', 'delete_schema', 'sync_theme_schema', 'import_seed'], true)) {
  fi_require_perm('site');
  if ($action === 'install_preset') {
    $presetKey = strtolower(trim((string)($in['preset'] ?? '')));
    $presets = fi_collections_starter_presets();
    if (!isset($presets[$presetKey])) {
      fi_json(['ok' => false, 'error' => 'unknown_preset', 'message' => 'الگوی انتخاب‌شده معتبر نیست.'], 422);
    }
    $res = fi_collections_schema_save($presets[$presetKey], FASTILIE_ROOT);
    fi_json($res, !empty($res['ok']) ? 200 : 422);
  }
  if ($action === 'save_schema') {
    $schemaIn = is_array($in['schema'] ?? null) ? $in['schema'] : null;
    if ($schemaIn === null && is_string($in['schema_json'] ?? null)) {
      $decoded = json_decode((string)$in['schema_json'], true);
      if (is_array($decoded)) $schemaIn = $decoded;
    }
    if (!is_array($schemaIn)) {
      fi_json(['ok' => false, 'error' => 'invalid_json', 'message' => 'ساختار JSON مجموعه معتبر نیست.'], 422);
    }
    $res = fi_collections_schema_save($schemaIn, FASTILIE_ROOT);
    fi_json($res, !empty($res['ok']) ? 200 : 422);
  }
  if ($action === 'delete_schema') {
    $res = fi_collections_schema_delete((string)($in['slug'] ?? ''), FASTILIE_ROOT);
    fi_json($res, !empty($res['ok']) ? 200 : 422);
  }
  if ($action === 'sync_theme_schema') {
    $res = fi_collections_sync_theme_schema(FASTILIE_ROOT);
    fi_json($res, !empty($res['ok']) ? 200 : 422);
  }
  if ($action === 'import_seed') {
    $onlyCol = trim((string)($in['collection'] ?? ''));
    $overwrite = !empty($in['overwrite']);
    $res = fi_collections_import_seed(FASTILIE_ROOT, $onlyCol !== '' ? $onlyCol : null, $overwrite);
    fi_json($res, !empty($res['ok']) ? 200 : 422);
  }
}

if ($action === 'save_item') {
  $slug = (string)($in['collection'] ?? '');
  $res = fi_collections_item_save($slug, $in, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'delete_item') {
  $res = fi_collections_item_delete((string)($in['collection'] ?? ''), (string)($in['id'] ?? ''), FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'toggle_item_status') {
  $slug = strtolower(trim((string)($in['collection'] ?? '')));
  $id = trim((string)($in['id'] ?? ''));
  $repoKey = fi_collections_repo_key($slug);
  $existing = (fi_collections_valid_slug($slug) && $id !== '' && function_exists('fi_repo_get'))
    ? fi_repo_get($repoKey, $id, FASTILIE_ROOT)
    : null;
  if (!is_array($existing)) {
    fi_json(['ok' => false, 'error' => 'not_found', 'message' => 'آیتم پیدا نشد.'], 404);
  }
  $existing['status'] = (($existing['status'] ?? 'published') === 'published') ? 'draft' : 'published';
  $res = fi_collections_item_save($slug, $existing, FASTILIE_ROOT);
  fi_json($res, !empty($res['ok']) ? 200 : 422);
}

if ($action === 'rebuild_static') {
  $slug = trim((string)($in['collection'] ?? ''));
  $res = fi_collections_rebuild_static($slug !== '' ? $slug : null, FASTILIE_ROOT);
  if (function_exists('fi_seo_build_sitemap')) fi_seo_build_sitemap(FASTILIE_ROOT);
  fi_json(['ok' => true, 'built_pages' => (int)($res['built_pages'] ?? 0), 'message' => 'صفحات استاتیک مجموعه‌ها بازسازی شدند.']);
}

fi_json(['ok' => false, 'error' => 'unknown_action'], 400);
