<?php
declare(strict_types=1);

/**
 * Fastilie Hybrid Media Catalog Storage (SQLite / MySQL via PDO, with automatic JSON->SQL migration).
 * Binary media files remain on disk under uploads/media/YYYY/MM/; metadata catalog uses SQL when enabled.
 */

function fi_media_sql_migrations(): array {
  return [
    '001_media_table' => static function (PDO $pdo, string $driver, string $prefix): void {
      $tMedia = fi_db_ident($prefix . 'media');
      $pdo->exec("CREATE TABLE IF NOT EXISTS {$tMedia} (
        id VARCHAR(64) NOT NULL PRIMARY KEY,
        filename VARCHAR(190) NOT NULL,
        rel_path VARCHAR(255) NOT NULL,
        url VARCHAR(255) NOT NULL,
        thumb_rel VARCHAR(255) NOT NULL DEFAULT '',
        thumb_url VARCHAR(255) NOT NULL DEFAULT '',
        alt VARCHAR(255) NOT NULL DEFAULT '',
        mime VARCHAR(80) NOT NULL DEFAULT '',
        size BIGINT NOT NULL DEFAULT 0,
        width INT NOT NULL DEFAULT 0,
        height INT NOT NULL DEFAULT 0,
        webp_converted TINYINT NOT NULL DEFAULT 0,
        folder VARCHAR(64) NOT NULL DEFAULT 'general',
        sha256 VARCHAR(64) NOT NULL DEFAULT '',
        created_at VARCHAR(40) NOT NULL
      )");
      foreach ([["idx_{$tMedia}_created", 'created_at'], ["idx_{$tMedia}_mime", 'mime'], ["idx_{$tMedia}_folder", 'folder'], ["idx_{$tMedia}_sha256", 'sha256']] as [$name, $col]) {
        try {
          $pdo->exec($driver === 'sqlite' ? "CREATE INDEX IF NOT EXISTS {$name} ON {$tMedia} ({$col})" : "CREATE INDEX {$name} ON {$tMedia} ({$col})");
        } catch (Throwable $e) {}
      }
    },
    '002_media_folder_column' => static function (PDO $pdo, string $driver, string $prefix): void {
      $tMedia = fi_db_ident($prefix . 'media');
      try { $pdo->exec("ALTER TABLE {$tMedia} ADD COLUMN folder VARCHAR(64) NOT NULL DEFAULT 'general'"); } catch (Throwable $e) {}
      try {
        $pdo->exec($driver === 'sqlite'
          ? "CREATE INDEX IF NOT EXISTS idx_{$tMedia}_folder ON {$tMedia} (folder)"
          : "CREATE INDEX idx_{$tMedia}_folder ON {$tMedia} (folder)");
      } catch (Throwable $e) {}
    },
    '003_media_sha256_column' => static function (PDO $pdo, string $driver, string $prefix): void {
      $tMedia = fi_db_ident($prefix . 'media');
      try { $pdo->exec("ALTER TABLE {$tMedia} ADD COLUMN sha256 VARCHAR(64) NOT NULL DEFAULT ''"); } catch (Throwable $e) {}
      try {
        $pdo->exec($driver === 'sqlite'
          ? "CREATE INDEX IF NOT EXISTS idx_{$tMedia}_sha256 ON {$tMedia} (sha256)"
          : "CREATE INDEX idx_{$tMedia}_sha256 ON {$tMedia} (sha256)");
      } catch (Throwable $e) {}
    },
  ];
}

if (function_exists('fi_db_register_migrations')) {
  fi_db_register_migrations('media', fi_media_sql_migrations());
}

function fi_media_sql_pdo(string $root = FASTILIE_ROOT): ?PDO {
  static $verified = [];
  if (!function_exists('fi_db_is_sql') || !fi_db_is_sql($root)) return null;
  $pdo = fi_db($root);
  if ($pdo === null) return null;
  $tMedia = fi_db_table('media', $root);
  $cacheKey = spl_object_id($pdo) . ':' . $tMedia;
  if (!isset($verified[$cacheKey])) {
    try { $pdo->query("SELECT id, folder, sha256 FROM {$tMedia} LIMIT 1"); } catch (Throwable $e) { fi_db_migrate($root); }
    $verified[$cacheKey] = true;
    fi_media_sql_import_legacy_json($pdo, $tMedia, $root);
  }
  return $pdo;
}

/** One-time idempotent import of legacy storage/modules/media/index.json into SQL. */
function fi_media_sql_import_legacy_json(PDO $pdo, string $tMedia, string $root): void {
  $path = fi_media_index_path($root);
  if (!is_file($path)) return;
  try { if ((int)$pdo->query("SELECT COUNT(*) FROM {$tMedia}")->fetchColumn() > 0) return; } catch (Throwable $e) { return; }
  $raw = @file_get_contents($path);
  $items = ($raw !== false && $raw !== '') ? json_decode($raw, true) : null;
  if (!is_array($items) || !$items) return;

  $verb = fi_db_driver($root) === 'mysql' ? 'INSERT IGNORE INTO' : 'INSERT OR IGNORE INTO';
  $sql = "{$verb} {$tMedia} (id, filename, rel_path, url, thumb_rel, thumb_url, alt, mime, size, width, height, webp_converted, folder, sha256, created_at)
          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
  fi_db_transaction(static function (PDO $db) use ($sql, $items): void {
    $st = $db->prepare($sql);
    foreach ($items as $it) {
      if (!is_array($it) || empty($it['id'])) continue;
      $st->execute([
        (string)$it['id'], (string)($it['filename'] ?? ''), (string)($it['rel_path'] ?? ''),
        (string)($it['url'] ?? ''), (string)($it['thumb_rel'] ?? ''), (string)($it['thumb_url'] ?? ''),
        (string)($it['alt'] ?? ''), (string)($it['mime'] ?? ''), (int)($it['size'] ?? 0),
        (int)($it['width'] ?? 0), (int)($it['height'] ?? 0), !empty($it['webp_converted']) ? 1 : 0,
        (string)(($it['folder'] ?? '') !== '' ? $it['folder'] : 'general'),
        (string)($it['sha256'] ?? ''), (string)($it['created_at'] ?? gmdate('c')),
      ]);
    }
  }, $root);
}

function fi_media_sql_row_to_item(array $row): array {
  return [
    'id' => (string)$row['id'], 'filename' => (string)$row['filename'], 'rel_path' => (string)$row['rel_path'],
    'url' => (string)$row['url'], 'thumb_rel' => (string)$row['thumb_rel'], 'thumb_url' => (string)$row['thumb_url'],
    'alt' => (string)$row['alt'], 'mime' => (string)$row['mime'], 'size' => (int)$row['size'],
    'width' => (int)$row['width'], 'height' => (int)$row['height'], 'webp_converted' => !empty($row['webp_converted']),
    'folder' => (string)(($row['folder'] ?? '') !== '' ? $row['folder'] : 'general'),
    'sha256' => (string)($row['sha256'] ?? ''), 'created_at' => (string)$row['created_at'],
  ];
}

function fi_media_sql_all(string $root = FASTILIE_ROOT): ?array {
  $pdo = fi_media_sql_pdo($root);
  if ($pdo === null) return null;
  $tMedia = fi_db_table('media', $root);
  return array_map('fi_media_sql_row_to_item', $pdo->query("SELECT * FROM {$tMedia} ORDER BY created_at DESC")->fetchAll());
}

/** Indexed search, folder filter, SEO/unused filter, sort & pagination for Media Hub v2 (SQL + JSON fallback). */
function fi_media_query(array $opts = [], string $root = FASTILIE_ROOT): array {
  $q = trim((string)($opts['q'] ?? ''));
  $type = strtolower(trim((string)($opts['type'] ?? '')));
  $folder = strtolower(trim((string)($opts['folder'] ?? '')));
  if ($folder === 'all') $folder = '';
  $sort = strtolower(trim((string)($opts['sort'] ?? 'newest')));
  $page = max(1, (int)($opts['page'] ?? 1));
  $perPage = max(0, min(200, (int)($opts['per_page'] ?? 0)));

  $pdo = fi_media_sql_pdo($root);
  if ($pdo !== null && $type !== 'unused') {
    $tMedia = fi_db_table('media', $root);
    $where = [];
    $params = [];
    if ($folder !== '') { $where[] = 'folder = ?'; $params[] = $folder; }
    if ($q !== '') { $where[] = '(alt LIKE ? OR filename LIKE ?)'; $like = '%' . $q . '%'; $params[] = $like; $params[] = $like; }
    if ($type === 'image') { $where[] = 'mime LIKE ?'; $params[] = 'image/%'; }
    elseif ($type === 'pdf') { $where[] = 'mime = ?'; $params[] = 'application/pdf'; }
    elseif ($type === 'no_alt') { $where[] = "(alt = '' OR alt IS NULL)"; }
    $wSql = $where ? (' WHERE ' . implode(' AND ', $where)) : '';
    $cntSt = $pdo->prepare("SELECT COUNT(*) FROM {$tMedia}{$wSql}");
    $cntSt->execute($params);
    $total = (int)$cntSt->fetchColumn();

    $orderSql = match ($sort) {
      'oldest' => 'created_at ASC',
      'largest' => 'size DESC, created_at DESC',
      'name' => 'filename ASC',
      default => 'created_at DESC',
    };
    $sql = "SELECT * FROM {$tMedia}{$wSql} ORDER BY {$orderSql}";
    if ($perPage > 0) { $offset = ($page - 1) * $perPage; $sql .= " LIMIT {$perPage} OFFSET {$offset}"; }
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return ['items' => array_map('fi_media_sql_row_to_item', $st->fetchAll()), 'total' => $total, 'page' => $page, 'per_page' => $perPage];
  }

  $all = fi_media_read_index($root);
  $usedMap = ($type === 'unused' && function_exists('fi_media_used_ids_map')) ? fi_media_used_ids_map($all, $root) : [];
  if ($q !== '' || $type !== '' || $folder !== '') {
    $qLow = mb_strtolower($q);
    $all = array_values(array_filter($all, static function (array $it) use ($qLow, $type, $folder, $usedMap): bool {
      $itFolder = (string)(($it['folder'] ?? '') !== '' ? $it['folder'] : 'general');
      if ($folder !== '' && $itFolder !== $folder) return false;
      if ($type === 'image' && !str_starts_with((string)($it['mime'] ?? ''), 'image/')) return false;
      if ($type === 'pdf' && (string)($it['mime'] ?? '') !== 'application/pdf') return false;
      if ($type === 'no_alt' && trim((string)($it['alt'] ?? '')) !== '') return false;
      if ($type === 'unused' && isset($usedMap[(string)($it['id'] ?? '')])) return false;
      if ($qLow !== '' && !str_contains(mb_strtolower((string)($it['alt'] ?? '') . ' ' . (string)($it['filename'] ?? '')), $qLow)) return false;
      return true;
    }));
  }
  usort($all, static fn(array $a, array $b): int => match ($sort) {
    'oldest' => strcmp((string)($a['created_at'] ?? ''), (string)($b['created_at'] ?? '')),
    'largest' => ((int)($b['size'] ?? 0)) <=> ((int)($a['size'] ?? 0)),
    'name' => strcmp((string)($a['filename'] ?? ''), (string)($b['filename'] ?? '')),
    default => strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? '')),
  });
  $total = count($all);
  $items = $perPage > 0 ? array_slice($all, ($page - 1) * $perPage, $perPage) : $all;
  return ['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $perPage];
}

function fi_media_sql_insert(array $item, string $root = FASTILIE_ROOT): bool {
  $pdo = fi_media_sql_pdo($root);
  if ($pdo === null) return false;
  $tMedia = fi_db_table('media', $root);
  $folder = function_exists('fi_media_normalize_folder')
    ? fi_media_normalize_folder((string)($item['folder'] ?? 'general'))
    : ((string)($item['folder'] ?? '') !== '' ? (string)$item['folder'] : 'general');
  $st = $pdo->prepare("INSERT INTO {$tMedia}
    (id, filename, rel_path, url, thumb_rel, thumb_url, alt, mime, size, width, height, webp_converted, folder, sha256, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
  return $st->execute([
    (string)$item['id'], (string)($item['filename'] ?? ''), (string)($item['rel_path'] ?? ''),
    (string)($item['url'] ?? ''), (string)($item['thumb_rel'] ?? ''), (string)($item['thumb_url'] ?? ''),
    (string)($item['alt'] ?? ''), (string)($item['mime'] ?? ''), (int)($item['size'] ?? 0),
    (int)($item['width'] ?? 0), (int)($item['height'] ?? 0), !empty($item['webp_converted']) ? 1 : 0,
    $folder, (string)($item['sha256'] ?? ''), (string)($item['created_at'] ?? gmdate('c')),
  ]);
}

function fi_media_find_by_hash(string $hash, string $root = FASTILIE_ROOT): ?array {
  if ($hash === '') return null;
  $pdo = fi_media_sql_pdo($root);
  if ($pdo !== null) {
    $tMedia = fi_db_table('media', $root);
    $st = $pdo->prepare("SELECT * FROM {$tMedia} WHERE sha256 = ? LIMIT 1");
    $st->execute([$hash]);
    $row = $st->fetch();
    return is_array($row) ? fi_media_sql_row_to_item($row) : null;
  }
  foreach (fi_media_read_index($root) as $it) {
    if ((string)($it['sha256'] ?? '') === $hash) return $it;
  }
  return null;
}

function fi_media_sql_update_file(string $id, array $fields, string $root = FASTILIE_ROOT): ?bool {
  $pdo = fi_media_sql_pdo($root);
  if ($pdo === null) return null;
  $tMedia = fi_db_table('media', $root);
  $st = $pdo->prepare("UPDATE {$tMedia} SET mime = ?, size = ?, width = ?, height = ?, thumb_rel = ?, thumb_url = ?, sha256 = ? WHERE id = ?");
  $st->execute([
    (string)($fields['mime'] ?? ''), (int)($fields['size'] ?? 0), (int)($fields['width'] ?? 0),
    (int)($fields['height'] ?? 0), (string)($fields['thumb_rel'] ?? ''), (string)($fields['thumb_url'] ?? ''),
    (string)($fields['sha256'] ?? ''), $id,
  ]);
  return $st->rowCount() > 0;
}

function fi_media_sql_update_alt(string $id, string $alt, string $root = FASTILIE_ROOT): ?bool {
  $pdo = fi_media_sql_pdo($root);
  if ($pdo === null) return null;
  $tMedia = fi_db_table('media', $root);
  $chk = $pdo->prepare("SELECT id FROM {$tMedia} WHERE id = ? LIMIT 1");
  $chk->execute([$id]);
  if ($chk->fetchColumn() === false) return false;
  $pdo->prepare("UPDATE {$tMedia} SET alt = ? WHERE id = ?")->execute([mb_substr(trim($alt), 0, 200), $id]);
  return true;
}

function fi_media_sql_delete(string $id, string $root = FASTILIE_ROOT): ?array {
  $pdo = fi_media_sql_pdo($root);
  if ($pdo === null) return null;
  $tMedia = fi_db_table('media', $root);
  $st = $pdo->prepare("SELECT * FROM {$tMedia} WHERE id = ? LIMIT 1");
  $st->execute([$id]);
  $row = $st->fetch();
  if (!is_array($row)) return ['_not_found' => true];
  $pdo->prepare("DELETE FROM {$tMedia} WHERE id = ?")->execute([$id]);
  return fi_media_sql_row_to_item($row);
}

function fi_media_folder_counts(string $root = FASTILIE_ROOT, string $type = ''): array {
  $type = strtolower(trim($type));
  $pdo = fi_media_sql_pdo($root);
  if ($pdo !== null && $type !== 'unused') {
    $tMedia = fi_db_table('media', $root);
    $where = '';
    $params = [];
    if ($type === 'image') { $where = ' WHERE mime LIKE ?'; $params[] = 'image/%'; }
    elseif ($type === 'pdf') { $where = ' WHERE mime = ?'; $params[] = 'application/pdf'; }
    elseif ($type === 'no_alt') { $where = " WHERE (alt = '' OR alt IS NULL)"; }
    $st = $pdo->prepare("SELECT folder, COUNT(*) AS cnt FROM {$tMedia}{$where} GROUP BY folder");
    $st->execute($params);
    $counts = [];
    foreach ($st->fetchAll() as $r) {
      $f = (string)(($r['folder'] ?? '') !== '' ? $r['folder'] : 'general');
      $counts[$f] = ($counts[$f] ?? 0) + (int)$r['cnt'];
    }
    return $counts;
  }
  $all = fi_media_read_index($root);
  $usedMap = ($type === 'unused' && function_exists('fi_media_used_ids_map')) ? fi_media_used_ids_map($all, $root) : [];
  $counts = [];
  foreach ($all as $it) {
    if ($type === 'image' && !str_starts_with((string)($it['mime'] ?? ''), 'image/')) continue;
    if ($type === 'pdf' && (string)($it['mime'] ?? '') !== 'application/pdf') continue;
    if ($type === 'no_alt' && trim((string)($it['alt'] ?? '')) !== '') continue;
    if ($type === 'unused' && isset($usedMap[(string)($it['id'] ?? '')])) continue;
    $f = (string)(($it['folder'] ?? '') !== '' ? $it['folder'] : 'general');
    $counts[$f] = ($counts[$f] ?? 0) + 1;
  }
  return $counts;
}

function fi_media_storage_stats(string $root = FASTILIE_ROOT): array {
  $pdo = fi_media_sql_pdo($root);
  if ($pdo !== null) {
    $tMedia = fi_db_table('media', $root);
    $r = $pdo->query("SELECT COUNT(*) AS cnt, COALESCE(SUM(size), 0) AS bytes FROM {$tMedia}")->fetch();
    return ['total_files' => (int)($r['cnt'] ?? 0), 'total_bytes' => (int)($r['bytes'] ?? 0)];
  }
  $all = fi_media_read_index($root);
  $bytes = 0;
  foreach ($all as $it) { $bytes += (int)($it['size'] ?? 0); }
  return ['total_files' => count($all), 'total_bytes' => $bytes];
}

function fi_media_sql_bulk_move(array $ids, string $folder, string $root = FASTILIE_ROOT): ?int {
  $pdo = fi_media_sql_pdo($root);
  if ($pdo === null) return null;
  if (!$ids) return 0;
  $tMedia = fi_db_table('media', $root);
  $ph = implode(',', array_fill(0, count($ids), '?'));
  $st = $pdo->prepare("UPDATE {$tMedia} SET folder = ? WHERE id IN ({$ph})");
  $st->execute(array_merge([$folder], $ids));
  return $st->rowCount();
}
