<?php
declare(strict_types=1);

/**
 * Contact Form 7 / WPForms -> Fastilie Forms Module Importer.
 * Sanitizes all titles, field labels, names, and options against XSS,
 * maps standard field types, and stores form schemas idempotently in modules/forms/.
 */

// Lazy-loaded inside fi_wpm_forms_schemas_path() only when forms module is enabled.

function fi_wpm_forms_allowed_types(): array {
  return ['text', 'email', 'tel', 'textarea', 'select', 'radio', 'checkbox', 'number'];
}

function fi_wpm_forms_schemas_path(string $root = FASTILIE_ROOT): string {
  if ((!function_exists('fi_module_enabled') || fi_module_enabled('forms', $root)) && !function_exists('fi_forms_normalize_slug') && is_file(FASTILIE_ROOT . '/modules/forms/forms-core.php')) {
    require_once FASTILIE_ROOT . '/modules/forms/forms-core.php';
  }
  $dir = function_exists('fi_forms_dir') ? fi_forms_dir($root) : (rtrim($root, '/') . '/storage/modules/forms');
  if (!is_dir($dir)) {
    @mkdir($dir, 0750, true);
  }
  return $dir . '/schemas.json';
}

function fi_wpm_forms_read_schemas(string $root = FASTILIE_ROOT): array {
  $path = fi_wpm_forms_schemas_path($root);
  $d = is_file($path) ? json_decode((string)@file_get_contents($path), true) : [];
  return is_array($d) ? $d : [];
}

function fi_wpm_import_form_item(array $item, array &$job, string $root = FASTILIE_ROOT): array {
  $wpId = trim((string)($item['id'] ?? ''));
  $title = fi_wpm_sanitize_plain((string)($item['title'] ?? ''), 120);
  $siteHash = (string)($job['site_hash'] ?? '');
  $policy = (string)($job['options']['conflict_policy'] ?? 'skip');

  if ($wpId === '' || $title === '') {
    return ['status' => 'failed', 'error' => 'شناسه یا عنوان فرم خالی است.'];
  }
  $existing = fi_wpm_map_get($siteHash, 'forms', $wpId, $root);
  if ($existing !== null && $policy === 'skip') {
    return ['status' => 'skipped', 'fastilie_id' => $existing['fastilie_id']];
  }

  $rawSlug = trim((string)($item['slug'] ?? ''));
  if ($rawSlug === '') {
    $rawSlug = 'wp-form-' . preg_replace('/[^a-zA-Z0-9_-]/', '', $wpId);
  }
  $slug = function_exists('fi_forms_normalize_slug') ? fi_forms_normalize_slug($rawSlug) : null;
  if ($slug === null) {
    $slug = 'wp-form-' . substr(hash('sha256', $siteHash . '_' . $wpId), 0, 10);
  }

  $allowedTypes = fi_wpm_forms_allowed_types();
  $typeAlias = [
    'url' => 'text',
    'phone' => 'tel',
    'mobile' => 'tel',
    'dropdown' => 'select',
    'checkboxes' => 'checkbox',
    'acceptance' => 'checkbox',
    'date' => 'text',
  ];

  $rawFields = is_array($item['fields'] ?? null) ? $item['fields'] : [];
  $cleanFields = [];
  $seenNames = [];
  foreach ($rawFields as $idx => $f) {
    if (!is_array($f)) {
      continue;
    }
    $rawType = strtolower(trim((string)($f['type'] ?? 'text')));
    if (isset($typeAlias[$rawType])) {
      $rawType = $typeAlias[$rawType];
    }
    $type = in_array($rawType, $allowedTypes, true) ? $rawType : 'text';

    $label = fi_wpm_sanitize_plain((string)($f['label'] ?? ($f['name'] ?? '')), 120);
    $rawName = strtolower(trim((string)($f['name'] ?? '')));
    $name = preg_replace('/[^a-z0-9_-]/', '_', $rawName) ?? '';
    $name = trim($name, '_-');
    if ($name === '') {
      $name = 'field_' . ($idx + 1);
    }
    if (isset($seenNames[$name])) {
      $name .= '_' . ($idx + 1);
    }
    $seenNames[$name] = true;
    if ($label === '') {
      $label = $name;
    }

    $options = [];
    if (is_array($f['options'] ?? null)) {
      foreach ($f['options'] as $opt) {
        $optClean = fi_wpm_sanitize_plain((string)$opt, 120);
        if ($optClean !== '') {
          $options[] = $optClean;
        }
      }
    }

    $cleanFields[] = [
      'name' => mb_substr($name, 0, 64),
      'label' => $label,
      'type' => $type,
      'required' => !empty($f['required']),
      'placeholder' => fi_wpm_sanitize_plain((string)($f['placeholder'] ?? ''), 120),
      'options' => $options,
    ];
    if (count($cleanFields) >= 40) {
      break;
    }
  }

  $schema = [
    'slug' => $slug,
    'title' => $title,
    'source_plugin' => fi_wpm_sanitize_plain((string)($item['plugin'] ?? ($item['source'] ?? 'wordpress')), 40),
    'fields' => $cleanFields,
    'submit_label' => fi_wpm_sanitize_plain((string)($item['submit_label'] ?? 'ارسال'), 60) ?: 'ارسال',
    'updated_at' => gmdate('c'),
  ];

  $schemaPath = fi_wpm_forms_schemas_path($root);
  $writeFn = static function () use ($schemaPath, $slug, $schema, $root): bool {
    $all = is_file($schemaPath) ? json_decode((string)@file_get_contents($schemaPath), true) : [];
    if (!is_array($all)) {
      $all = [];
    }
    $all[$slug] = $schema;
    $ok = function_exists('fi_forms_atomic_write')
      ? fi_forms_atomic_write($schemaPath, $all)
      : fi_wpm_write_json($schemaPath, $all);

    // Ensure form entries container exists so it appears in modules/forms/ list
    if ($ok && function_exists('fi_forms_entries_path')) {
      $entriesPath = fi_forms_entries_path($slug, $root);
      if (!is_file($entriesPath)) {
        fi_forms_atomic_write($entriesPath, []);
      }
    }
    return $ok;
  };

  $saved = function_exists('fi_with_lock')
    ? (bool)fi_with_lock('forms_schemas', $writeFn, $root)
    : $writeFn();

  if (!$saved) {
    return ['status' => 'failed', 'error' => 'ذخیره ساختار فرم در ماژول فرم‌ها ناموفق بود.'];
  }

  fi_wpm_map_set($siteHash, 'forms', $wpId, $slug, ['title' => $title, 'fields_count' => count($cleanFields)], $root);
  return ['status' => $existing !== null ? 'updated' : 'created', 'fastilie_id' => $slug];
}
