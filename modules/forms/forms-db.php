<?php
declare(strict_types=1);

/**
 * Fastilie Hybrid Forms Storage (SQLite / MySQL via PDO, with automatic JSON->SQL migration).
 * Active only when fi_db_is_sql($root) is true; flat-file JSON sites stay 100% file-based.
 */

function fi_forms_sql_migrations(): array {
  return [
    '001_form_entries_table' => static function (PDO $pdo, string $driver, string $prefix): void {
      $tEntries = fi_db_ident($prefix . 'form_entries');
      $pdo->exec("CREATE TABLE IF NOT EXISTS {$tEntries} (
        id VARCHAR(64) NOT NULL PRIMARY KEY,
        form_slug VARCHAR(64) NOT NULL,
        fields_json TEXT NOT NULL,
        page VARCHAR(255) NOT NULL DEFAULT '/',
        ip_hash VARCHAR(32) NOT NULL DEFAULT '',
        is_read TINYINT NOT NULL DEFAULT 0,
        created_at VARCHAR(40) NOT NULL
      )");
      $idxs = [
        ["idx_{$tEntries}_slug_created", 'form_slug, created_at'],
        ["idx_{$tEntries}_slug_read", 'form_slug, is_read'],
      ];
      foreach ($idxs as [$name, $cols]) {
        if ($driver === 'sqlite') {
          try { $pdo->exec("CREATE INDEX IF NOT EXISTS {$name} ON {$tEntries} ({$cols})"); } catch (Throwable $e) {}
        } else {
          try { $pdo->exec("CREATE INDEX {$name} ON {$tEntries} ({$cols})"); } catch (Throwable $e) {}
        }
      }
    },
  ];
}

if (function_exists('fi_db_register_migrations')) {
  fi_db_register_migrations('forms', fi_forms_sql_migrations());
}

function fi_forms_sql_pdo(string $root = FASTILIE_ROOT): ?PDO {
  static $verified = [];
  if (!function_exists('fi_db_is_sql') || !fi_db_is_sql($root)) {
    return null;
  }
  $pdo = fi_db($root);
  if ($pdo === null) return null;
  $tEntries = fi_db_table('form_entries', $root);
  $cacheKey = spl_object_id($pdo) . ':' . $tEntries;
  if (!isset($verified[$cacheKey])) {
    try {
      $pdo->query("SELECT id FROM {$tEntries} LIMIT 1");
    } catch (Throwable $e) {
      fi_db_migrate($root);
    }
    $verified[$cacheKey] = true;
    fi_forms_sql_import_legacy_json($pdo, $tEntries, $root);
  }
  return $pdo;
}

/** One-time idempotent import of legacy storage/modules/forms/entries/*.json into SQL. */
function fi_forms_sql_import_legacy_json(PDO $pdo, string $tEntries, string $root): void {
  $dir = rtrim($root, '/') . '/storage/modules/forms/entries';
  if (!is_dir($dir)) return;
  $files = glob($dir . '/*.json') ?: [];
  if (!$files) return;
  try {
    if ((int)$pdo->query("SELECT COUNT(*) FROM {$tEntries}")->fetchColumn() > 0) return;
  } catch (Throwable $e) {
    return;
  }

  $verb = fi_db_driver($root) === 'mysql' ? 'INSERT IGNORE INTO' : 'INSERT OR IGNORE INTO';
  $sql = "{$verb} {$tEntries} (id, form_slug, fields_json, page, ip_hash, is_read, created_at)
          VALUES (?, ?, ?, ?, ?, ?, ?)";
  fi_db_transaction(static function (PDO $db) use ($sql, $files): void {
    $st = $db->prepare($sql);
    foreach ($files as $file) {
      $slug = fi_forms_normalize_slug(basename($file, '.json'));
      if ($slug === null) continue;
      $entries = json_decode((string)@file_get_contents($file), true);
      if (!is_array($entries)) continue;
      foreach ($entries as $e) {
        if (!is_array($e) || empty($e['id'])) continue;
        $fields = is_array($e['fields'] ?? null) ? $e['fields'] : [];
        $st->execute([
          (string)$e['id'],
          $slug,
          json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
          (string)($e['page'] ?? '/'),
          (string)($e['ip_hash'] ?? ''),
          !empty($e['read']) ? 1 : 0,
          (string)($e['created_at'] ?? gmdate('c')),
        ]);
      }
    }
  }, $root);
}

function fi_forms_sql_row_to_entry(array $row): array {
  $fields = json_decode((string)($row['fields_json'] ?? '{}'), true);
  return [
    'id' => (string)$row['id'],
    'form' => (string)$row['form_slug'],
    'fields' => is_array($fields) ? $fields : [],
    'page' => (string)$row['page'],
    'ip_hash' => (string)$row['ip_hash'],
    'read' => !empty($row['is_read']),
    'created_at' => (string)$row['created_at'],
  ];
}

function fi_forms_sql_read_entries(string $slug, string $root = FASTILIE_ROOT): ?array {
  $pdo = fi_forms_sql_pdo($root);
  if ($pdo === null) return null;
  $tEntries = fi_db_table('form_entries', $root);
  $st = $pdo->prepare("SELECT * FROM {$tEntries} WHERE form_slug = ? ORDER BY created_at DESC");
  $st->execute([$slug]);
  return array_map('fi_forms_sql_row_to_entry', $st->fetchAll());
}

function fi_forms_sql_list(string $root = FASTILIE_ROOT): ?array {
  $pdo = fi_forms_sql_pdo($root);
  if ($pdo === null) return null;
  $tEntries = fi_db_table('form_entries', $root);
  $rows = $pdo->query("SELECT form_slug AS slug, COUNT(*) AS total,
    SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END) AS unread,
    MAX(created_at) AS last_at
    FROM {$tEntries} GROUP BY form_slug ORDER BY last_at DESC")->fetchAll();
  return array_map(static fn(array $r): array => [
    'slug' => (string)$r['slug'],
    'total' => (int)$r['total'],
    'unread' => (int)$r['unread'],
    'last_at' => (string)$r['last_at'],
  ], $rows);
}

function fi_forms_sql_insert(array $entry, string $root = FASTILIE_ROOT): bool {
  $pdo = fi_forms_sql_pdo($root);
  if ($pdo === null) return false;
  $tEntries = fi_db_table('form_entries', $root);
  $fields = is_array($entry['fields'] ?? null) ? $entry['fields'] : [];
  $st = $pdo->prepare("INSERT INTO {$tEntries} (id, form_slug, fields_json, page, ip_hash, is_read, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?)");
  return $st->execute([
    (string)$entry['id'],
    (string)$entry['form'],
    json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
    (string)($entry['page'] ?? '/'),
    (string)($entry['ip_hash'] ?? ''),
    !empty($entry['read']) ? 1 : 0,
    (string)($entry['created_at'] ?? gmdate('c')),
  ]);
}

function fi_forms_sql_set_read(string $slug, string $entryId, bool $read, string $root = FASTILIE_ROOT): ?array {
  $pdo = fi_forms_sql_pdo($root);
  if ($pdo === null) return null;
  $tEntries = fi_db_table('form_entries', $root);
  $chk = $pdo->prepare("SELECT id FROM {$tEntries} WHERE id = ? AND form_slug = ? LIMIT 1");
  $chk->execute([$entryId, $slug]);
  if ($chk->fetchColumn() === false) {
    return ['ok' => false, 'error' => 'not_found', 'message' => 'پیام پیدا نشد.'];
  }
  $pdo->prepare("UPDATE {$tEntries} SET is_read = ? WHERE id = ? AND form_slug = ?")
    ->execute([$read ? 1 : 0, $entryId, $slug]);
  return ['ok' => true];
}

function fi_forms_sql_delete_entry(string $slug, string $entryId, string $root = FASTILIE_ROOT): ?array {
  $pdo = fi_forms_sql_pdo($root);
  if ($pdo === null) return null;
  $tEntries = fi_db_table('form_entries', $root);
  $st = $pdo->prepare("DELETE FROM {$tEntries} WHERE id = ? AND form_slug = ?");
  $st->execute([$entryId, $slug]);
  if ($st->rowCount() < 1) {
    return ['ok' => false, 'error' => 'not_found', 'message' => 'پیام پیدا نشد.'];
  }
  return ['ok' => true];
}

function fi_forms_sql_delete_form(string $slug, string $root = FASTILIE_ROOT): ?array {
  $pdo = fi_forms_sql_pdo($root);
  if ($pdo === null) return null;
  $tEntries = fi_db_table('form_entries', $root);
  $pdo->prepare("DELETE FROM {$tEntries} WHERE form_slug = ?")->execute([$slug]);
  return ['ok' => true];
}
