<?php
declare(strict_types=1);

/**
 * Fastilie Hybrid Repository Layer (Repository Pattern: JSON + SQLite/MySQL).
 *
 * Provides a single deep-module data seam (`fi_repo_*`) for core and custom modules
 * (e.g., campaigns, booking, etc.) so collections run with zero-DB atomic JSON in
 * corporate mode and automatically scale to indexed O(log N) SQL in SQLite/MySQL mode
 * with transparent one-time lazy migration from existing JSON files.
 */

function fi_repo_migrations(): array {
  return [
    '001_repo_items' => static function (PDO $pdo, string $driver, string $prefix): void {
      $t = $prefix . 'repo_items';
      $payloadCol = $driver === 'mysql' ? 'MEDIUMTEXT NOT NULL' : 'TEXT NOT NULL';
      $pdo->exec("CREATE TABLE IF NOT EXISTS {$t} (
        collection VARCHAR(64) NOT NULL,
        item_id VARCHAR(120) NOT NULL,
        status VARCHAR(32) NOT NULL DEFAULT '',
        sort_order INT NOT NULL DEFAULT 0,
        updated_at VARCHAR(40) NOT NULL DEFAULT '',
        payload {$payloadCol},
        PRIMARY KEY (collection, item_id)
      )");
      $idx1 = $prefix . 'idx_repo_col_status';
      $idx2 = $prefix . 'idx_repo_col_sort';
      if ($driver === 'mysql') {
        try { $pdo->exec("CREATE INDEX {$idx1} ON {$t} (collection, status)"); } catch (Throwable $e) {}
        try { $pdo->exec("CREATE INDEX {$idx2} ON {$t} (collection, sort_order, updated_at)"); } catch (Throwable $e) {}
      } else {
        $pdo->exec("CREATE INDEX IF NOT EXISTS {$idx1} ON {$t} (collection, status)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS {$idx2} ON {$t} (collection, sort_order, updated_at)");
      }
    },
  ];
}

if (function_exists('fi_db_register_migrations')) {
  fi_db_register_migrations('repo', fi_repo_migrations());
}

function fi_repo_valid_collection(string $collection): string {
  $c = strtolower(trim($collection));
  if (!preg_match('/^[a-z][a-z0-9_-]{0,63}$/', $c)) {
    throw new InvalidArgumentException('Invalid repository collection name');
  }
  return $c;
}

function fi_repo_default_json_path(string $collection, string $root = FASTILIE_ROOT): string {
  $c = fi_repo_valid_collection($collection);
  return rtrim($root, '/') . '/storage/modules/' . $c . '/items.json';
}

function fi_repo_json_read(string $path): array {
  if (!is_file($path)) return [];
  $raw = is_readable($path) ? file_get_contents($path) : false;
  if (!is_string($raw) || $raw === '') return [];
  $dec = json_decode($raw, true);
  return is_array($dec) ? array_values($dec) : [];
}

function fi_repo_json_write(string $path, array $items): bool {
  $dir = dirname($path);
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
    return false;
  }
  $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
  $json = json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
  if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false || !@rename($tmp, $path)) {
    @unlink($tmp);
    return false;
  }
  @chmod($path, 0600);
  return true;
}

function fi_repo_pdo(string $collection, string $root = FASTILIE_ROOT, ?string $jsonFallbackPath = null, string $idField = 'id'): ?PDO {
  if (!function_exists('fi_db_is_sql') || !fi_db_is_sql($root)) return null;
  $pdo = fi_db($root);
  if ($pdo === null) return null;
  $t = fi_db_table('repo_items', $root);
  try {
    $pdo->query("SELECT 1 FROM {$t} LIMIT 1");
  } catch (Throwable $e) {
    fi_db_migrate($root);
  }

  // Transparent one-time lazy migration from existing JSON file into SQL when table has 0 rows for this collection
  $c = fi_repo_valid_collection($collection);
  $syncKey = 'repo.synced.' . rtrim($root, '/') . '.' . $c;
  if (function_exists('fi_app_state_get') && fi_app_state_get($syncKey, false) === true) {
    return $pdo;
  }
  $jsonPath = $jsonFallbackPath ?? fi_repo_default_json_path($c, $root);
  if (is_file($jsonPath)) {
    $st = $pdo->prepare("SELECT COUNT(*) FROM {$t} WHERE collection = :c");
    $st->execute([':c' => $c]);
    if ((int)$st->fetchColumn() === 0) {
      $legacy = fi_repo_json_read($jsonPath);
      if ($legacy) {
        fi_db_transaction(static function (PDO $db) use ($t, $c, $legacy, $idField): void {
          $ins = $db->prepare("INSERT INTO {$t} (collection, item_id, status, sort_order, updated_at, payload) VALUES (:c, :id, :st, :so, :up, :pl)");
          foreach ($legacy as $idx => $item) {
            if (!is_array($item)) continue;
            $iid = trim((string)($item[$idField] ?? ('item_' . ($idx + 1))));
            if ($iid === '') $iid = 'item_' . ($idx + 1);
            $ins->execute([
              ':c' => $c,
              ':id' => substr($iid, 0, 120),
              ':st' => substr((string)($item['status'] ?? (!empty($item['enabled']) ? 'active' : 'disabled')), 0, 32),
              ':so' => (int)($item['sort_order'] ?? $idx),
              ':up' => substr((string)($item['updated_at'] ?? ($item['created_at'] ?? gmdate('c'))), 0, 40),
              ':pl' => (string)json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
          }
        }, $root);
      }
    }
  }
  if (function_exists('fi_app_state_set')) {
    fi_app_state_set($syncKey, true);
  }
  return $pdo;
}

function fi_repo_list(string $collection, array $filters = [], string $root = FASTILIE_ROOT, ?string $jsonFallbackPath = null): array {
  $c = fi_repo_valid_collection($collection);
  $status = isset($filters['status']) ? trim((string)$filters['status']) : '';
  $limit = isset($filters['limit']) ? max(0, (int)$filters['limit']) : 0;
  $offset = isset($filters['offset']) ? max(0, (int)$filters['offset']) : 0;

  $pdo = fi_repo_pdo($c, $root, $jsonFallbackPath);
  if ($pdo !== null) {
    $t = fi_db_table('repo_items', $root);
    $sql = "SELECT payload FROM {$t} WHERE collection = :c";
    $params = [':c' => $c];
    if ($status !== '') {
      $sql .= " AND status = :st";
      $params[':st'] = $status;
    }
    $sql .= " ORDER BY sort_order ASC, updated_at DESC";
    if ($limit > 0) {
      $sql .= " LIMIT " . $limit . " OFFSET " . $offset;
    }
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $out = [];
    while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
      $dec = json_decode((string)($row['payload'] ?? ''), true);
      if (is_array($dec)) $out[] = $dec;
    }
    return $out;
  }

  $items = fi_repo_json_read($jsonFallbackPath ?? fi_repo_default_json_path($c, $root));
  if ($status !== '') {
    $items = array_values(array_filter($items, static function (array $it) use ($status): bool {
      $s = (string)($it['status'] ?? (!empty($it['enabled']) ? 'active' : 'disabled'));
      return $s === $status;
    }));
  }
  if ($limit > 0) {
    return array_slice($items, $offset, $limit);
  }
  return $items;
}

function fi_repo_get(string $collection, string $id, string $root = FASTILIE_ROOT, ?string $jsonFallbackPath = null, string $idField = 'id'): ?array {
  $c = fi_repo_valid_collection($collection);
  $id = trim($id);
  if ($id === '') return null;

  $pdo = fi_repo_pdo($c, $root, $jsonFallbackPath, $idField);
  if ($pdo !== null) {
    $t = fi_db_table('repo_items', $root);
    $st = $pdo->prepare("SELECT payload FROM {$t} WHERE collection = :c AND item_id = :id LIMIT 1");
    $st->execute([':c' => $c, ':id' => $id]);
    $raw = $st->fetchColumn();
    if (!is_string($raw) || $raw === '') return null;
    $dec = json_decode($raw, true);
    return is_array($dec) ? $dec : null;
  }

  foreach (fi_repo_json_read($jsonFallbackPath ?? fi_repo_default_json_path($c, $root)) as $it) {
    if (is_array($it) && (string)($it[$idField] ?? '') === $id) return $it;
  }
  return null;
}

function fi_repo_save(string $collection, string $id, array $item, string $root = FASTILIE_ROOT, ?string $jsonFallbackPath = null, string $idField = 'id'): bool {
  $c = fi_repo_valid_collection($collection);
  $id = trim($id);
  if ($id === '') return false;
  $item[$idField] = $id;

  $pdo = fi_repo_pdo($c, $root, $jsonFallbackPath, $idField);
  if ($pdo !== null) {
    $t = fi_db_table('repo_items', $root);
    $status = substr((string)($item['status'] ?? (!empty($item['enabled']) ? 'active' : 'disabled')), 0, 32);
    $sortOrder = (int)($item['sort_order'] ?? 0);
    $updatedAt = substr((string)($item['updated_at'] ?? gmdate('c')), 0, 40);
    $payload = (string)json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return (bool)fi_db_transaction(static function (PDO $db) use ($t, $c, $id, $status, $sortOrder, $updatedAt, $payload): bool {
      $up = $db->prepare("UPDATE {$t} SET status = :st, sort_order = :so, updated_at = :up, payload = :pl WHERE collection = :c AND item_id = :id");
      $up->execute([':st' => $status, ':so' => $sortOrder, ':up' => $updatedAt, ':pl' => $payload, ':c' => $c, ':id' => $id]);
      if ($up->rowCount() === 0) {
        $chk = $db->prepare("SELECT 1 FROM {$t} WHERE collection = :c AND item_id = :id LIMIT 1");
        $chk->execute([':c' => $c, ':id' => $id]);
        if ($chk->fetchColumn() === false) {
          $ins = $db->prepare("INSERT INTO {$t} (collection, item_id, status, sort_order, updated_at, payload) VALUES (:c, :id, :st, :so, :up, :pl)");
          $ins->execute([':c' => $c, ':id' => $id, ':st' => $status, ':so' => $sortOrder, ':up' => $updatedAt, ':pl' => $payload]);
        }
      }
      return true;
    }, $root);
  }

  $path = $jsonFallbackPath ?? fi_repo_default_json_path($c, $root);
  $op = static function () use ($path, $id, $item, $idField): bool {
    $items = fi_repo_json_read($path);
    $found = false;
    foreach ($items as $k => $existing) {
      if (is_array($existing) && (string)($existing[$idField] ?? '') === $id) {
        $items[$k] = $item;
        $found = true;
        break;
      }
    }
    if (!$found) $items[] = $item;
    return fi_repo_json_write($path, $items);
  };
  return function_exists('fi_with_lock') ? (bool)fi_with_lock('repo_' . $c, $op, $root) : $op();
}

function fi_repo_replace_all(string $collection, array $items, string $root = FASTILIE_ROOT, ?string $jsonFallbackPath = null, string $idField = 'id'): bool {
  $c = fi_repo_valid_collection($collection);
  $pdo = fi_repo_pdo($c, $root, $jsonFallbackPath, $idField);
  if ($pdo !== null) {
    $t = fi_db_table('repo_items', $root);
    return (bool)fi_db_transaction(static function (PDO $db) use ($t, $c, $items, $idField): bool {
      $db->prepare("DELETE FROM {$t} WHERE collection = :c")->execute([':c' => $c]);
      $ins = $db->prepare("INSERT INTO {$t} (collection, item_id, status, sort_order, updated_at, payload) VALUES (:c, :id, :st, :so, :up, :pl)");
      foreach (array_values($items) as $idx => $item) {
        if (!is_array($item)) continue;
        $iid = trim((string)($item[$idField] ?? ('item_' . ($idx + 1))));
        if ($iid === '') $iid = 'item_' . ($idx + 1);
        $ins->execute([
          ':c' => $c,
          ':id' => substr($iid, 0, 120),
          ':st' => substr((string)($item['status'] ?? (!empty($item['enabled']) ? 'active' : 'disabled')), 0, 32),
          ':so' => (int)($item['sort_order'] ?? $idx),
          ':up' => substr((string)($item['updated_at'] ?? ($item['created_at'] ?? gmdate('c'))), 0, 40),
          ':pl' => (string)json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
      }
      return true;
    }, $root);
  }

  $path = $jsonFallbackPath ?? fi_repo_default_json_path($c, $root);
  $op = static fn(): bool => fi_repo_json_write($path, $items);
  return function_exists('fi_with_lock') ? (bool)fi_with_lock('repo_' . $c, $op, $root) : $op();
}

function fi_repo_delete(string $collection, string $id, string $root = FASTILIE_ROOT, ?string $jsonFallbackPath = null, string $idField = 'id'): bool {
  $c = fi_repo_valid_collection($collection);
  $id = trim($id);
  if ($id === '') return false;

  $pdo = fi_repo_pdo($c, $root, $jsonFallbackPath, $idField);
  if ($pdo !== null) {
    $t = fi_db_table('repo_items', $root);
    $st = $pdo->prepare("DELETE FROM {$t} WHERE collection = :c AND item_id = :id");
    $st->execute([':c' => $c, ':id' => $id]);
    return $st->rowCount() > 0;
  }

  $path = $jsonFallbackPath ?? fi_repo_default_json_path($c, $root);
  $op = static function () use ($path, $id, $idField): bool {
    $items = fi_repo_json_read($path);
    $before = count($items);
    $filtered = array_values(array_filter($items, static fn($it): bool => !is_array($it) || (string)($it[$idField] ?? '') !== $id));
    if (count($filtered) === $before) return false;
    return fi_repo_json_write($path, $filtered);
  };
  return function_exists('fi_with_lock') ? (bool)fi_with_lock('repo_' . $c, $op, $root) : $op();
}

function fi_repo_count(string $collection, array $filters = [], string $root = FASTILIE_ROOT, ?string $jsonFallbackPath = null): int {
  $c = fi_repo_valid_collection($collection);
  $status = isset($filters['status']) ? trim((string)$filters['status']) : '';
  $pdo = fi_repo_pdo($c, $root, $jsonFallbackPath);
  if ($pdo !== null) {
    $t = fi_db_table('repo_items', $root);
    $sql = "SELECT COUNT(*) FROM {$t} WHERE collection = :c";
    $params = [':c' => $c];
    if ($status !== '') {
      $sql .= " AND status = :st";
      $params[':st'] = $status;
    }
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return (int)$st->fetchColumn();
  }
  return count(fi_repo_list($c, $filters, $root, $jsonFallbackPath));
}
