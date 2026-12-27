<?php
declare(strict_types=1);

/** Pure-PHP SQL Dump & Restore Engine (split from db.php). */

/** Pure-PHP portable SQL dump of all prefixed Fastilie tables (works on MySQL & SQLite without mysqldump). */
function fi_db_dump_sql(PDO $pdo, string $driver, string $prefix): string {
  $safePrefix = fi_db_ident($prefix);
  $tables = [];
  if ($driver === 'mysql') {
    $st = $pdo->query("SHOW TABLES");
    foreach ($st->fetchAll(PDO::FETCH_NUM) ?: [] as $row) {
      $t = (string)$row[0];
      if (str_starts_with($t, $safePrefix) && preg_match('/^[a-zA-Z0-9_]+$/', $t)) {
        $tables[] = $t;
      }
    }
  } else {
    $st = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name ASC");
    foreach ($st->fetchAll(PDO::FETCH_NUM) ?: [] as $row) {
      $t = (string)$row[0];
      if (str_starts_with($t, $safePrefix) && preg_match('/^[a-zA-Z0-9_]+$/', $t)) {
        $tables[] = $t;
      }
    }
  }

  $lines = ["-- Fastilie SQL Dump ({$driver}) " . gmdate('c')];
  foreach ($tables as $t) {
    $lines[] = "DELETE FROM {$t};";
    $rows = $pdo->query("SELECT * FROM {$t}")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as $row) {
      $cols = array_map(static fn($c) => fi_db_ident((string)$c), array_keys($row));
      $vals = array_map(static function ($v) use ($pdo): string {
        if ($v === null) return 'NULL';
        if (is_int($v) || is_float($v)) return (string)$v;
        return $pdo->quote((string)$v);
      }, array_values($row));
      $lines[] = 'INSERT INTO ' . $t . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ');';
    }
  }
  return implode("\n", $lines) . "\n";
}

/** Split SQL dump into individual statements while preserving single-quoted multi-line strings. */
function fi_db_split_sql_statements(string $sql): array {
  $len = strlen($sql);
  $stmts = [];
  $buf = '';
  $inQuote = false;
  for ($i = 0; $i < $len; $i++) {
    $ch = $sql[$i];
    if ($inQuote) {
      $buf .= $ch;
      if ($ch === '\\' && $i + 1 < $len) {
        $buf .= $sql[++$i];
        continue;
      }
      if ($ch === "'") {
        if ($i + 1 < $len && $sql[$i + 1] === "'") {
          $buf .= $sql[++$i];
        } else {
          $inQuote = false;
        }
      }
      continue;
    }
    if ($ch === '-' && $i + 1 < $len && $sql[$i + 1] === '-') {
      while ($i < $len && $sql[$i] !== "\n") $i++;
      continue;
    }
    if ($ch === "'") {
      $inQuote = true;
      $buf .= $ch;
      continue;
    }
    if ($ch === ';') {
      $trim = trim($buf);
      if ($trim !== '') $stmts[] = $trim;
      $buf = '';
      continue;
    }
    $buf .= $ch;
  }
  if ($inQuote) {
    return ['error' => 'unterminated_quote'];
  }
  if (trim($buf) !== '') {
    return ['error' => 'unterminated_statement'];
  }
  return ['stmts' => $stmts];
}

/** Validate a comma-separated VALUES(...) literal list strictly (only NULL, numbers, or quoted strings). */
function fi_db_valid_values_list(string $inner): bool {
  $len = strlen($inner);
  $i = 0;
  $expectVal = true;
  while ($i < $len) {
    while ($i < $len && ctype_space($inner[$i])) $i++;
    if ($i >= $len) break;
    if (!$expectVal) {
      if ($inner[$i] !== ',') return false;
      $i++;
      $expectVal = true;
      continue;
    }
    $ch = $inner[$i];
    if ($ch === "'") {
      $i++;
      $closed = false;
      while ($i < $len) {
        $c = $inner[$i];
        if ($c === '\\' && $i + 1 < $len) { $i += 2; continue; }
        if ($c === "'") {
          if ($i + 1 < $len && $inner[$i + 1] === "'") { $i += 2; continue; }
          $i++;
          $closed = true;
          break;
        }
        $i++;
      }
      if (!$closed) return false;
      $expectVal = false;
    } elseif (strncasecmp(substr($inner, $i, 4), 'NULL', 4) === 0 && ($i + 4 >= $len || ctype_space($inner[$i + 4]) || $inner[$i + 4] === ',')) {
      $i += 4;
      $expectVal = false;
    } elseif (preg_match('/\G-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?/', $inner, $nm, 0, $i)) {
      $i += strlen($nm[0]);
      $expectVal = false;
    } else {
      return false;
    }
  }
  return !$expectVal;
}

/** Restore a Fastilie SQL dump strictly allowing only DELETE/INSERT with literal values on prefixed tables. */
function fi_db_restore_sql(PDO $pdo, string $sql, string $prefix): array {
  $safePrefix = fi_db_ident($prefix);
  $parsed = fi_db_split_sql_statements($sql);
  if (!empty($parsed['error'])) {
    return ['ok' => false, 'error' => 'disallowed_sql_statement', 'message' => 'دستور غیرمجاز در فایل بکاپ SQL شناسایی شد.'];
  }
  $stmts = [];
  foreach ($parsed['stmts'] as $trim) {
    if (preg_match('/^DELETE\s+FROM\s+([a-zA-Z0-9_]+)$/', $trim, $m)) {
      if (!str_starts_with($m[1], $safePrefix)) {
        return ['ok' => false, 'error' => 'disallowed_table_prefix', 'message' => 'پیشوند جدول نامعتبر در فایل بکاپ SQL.'];
      }
      $stmts[] = $trim . ';';
      continue;
    }
    if (preg_match('/^INSERT\s+INTO\s+([a-zA-Z0-9_]+)\s*\(([a-zA-Z0-9_,\s]+)\)\s+VALUES\s*\((.*)\)$/s', $trim, $m)) {
      if (!str_starts_with($m[1], $safePrefix)) {
        return ['ok' => false, 'error' => 'disallowed_table_prefix', 'message' => 'پیشوند جدول نامعتبر در فایل بکاپ SQL.'];
      }
      $cols = array_map('trim', explode(',', $m[2]));
      if (!$cols) return ['ok' => false, 'error' => 'disallowed_sql_statement', 'message' => 'دستور غیرمجاز در فایل بکاپ SQL شناسایی شد.'];
      foreach ($cols as $c) {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,63}$/', $c)) {
          return ['ok' => false, 'error' => 'disallowed_sql_statement', 'message' => 'دستور غیرمجاز در فایل بکاپ SQL شناسایی شد.'];
        }
      }
      if (!fi_db_valid_values_list($m[3])) {
        return ['ok' => false, 'error' => 'disallowed_sql_statement', 'message' => 'دستور غیرمجاز در فایل بکاپ SQL شناسایی شد.'];
      }
      $stmts[] = $trim . ';';
      continue;
    }
    return ['ok' => false, 'error' => 'disallowed_sql_statement', 'message' => 'دستور غیرمجاز در فایل بکاپ SQL شناسایی شد.'];
  }

  $started = false;
  try {
    if (!$pdo->inTransaction()) {
      $pdo->beginTransaction();
      $started = true;
    }
    foreach ($stmts as $st) {
      $pdo->exec($st);
    }
    if ($started) $pdo->commit();
    return ['ok' => true, 'statements' => count($stmts)];
  } catch (Throwable $e) {
    if ($started && $pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'error' => 'sql_restore_failed', 'message' => 'بازیابی داده‌های SQL ناموفق بود.'];
  }
}

/** Create a WAL-safe atomic snapshot of the SQLite DB via VACUUM INTO (fallback: checkpoint + copy). */
function fi_db_atomic_sqlite_snapshot(string $root = FASTILIE_ROOT): ?string {
  if (!function_exists('fi_db_driver') || fi_db_driver($root) !== 'sqlite') return null;
  $pdo = fi_db($root);
  if ($pdo === null) return null;
  $dir = rtrim($root, '/') . '/storage/backups';
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) return null;
  $tmp = $dir . '/.snap_' . bin2hex(random_bytes(8)) . '.sqlite';
  @unlink($tmp);
  try {
    $quoted = str_replace("'", "''", $tmp);
    $pdo->exec("VACUUM INTO '{$quoted}'");
    if (is_file($tmp) && filesize($tmp) > 0) {
      @chmod($tmp, 0600);
      return $tmp;
    }
  } catch (Throwable $e) {
    @unlink($tmp);
  }
  // Fallback for older SQLite builds without VACUUM INTO
  try {
    $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
    $src = fi_db_sqlite_path($root);
    if (is_file($src) && @copy($src, $tmp)) {
      @chmod($tmp, 0600);
      return $tmp;
    }
  } catch (Throwable $e) {}
  @unlink($tmp);
  return null;
}

/** Return lightweight database statistics only (driver, size, table count, row counts — zero raw rows). */
function fi_db_status_stats(string $root = FASTILIE_ROOT): array {
  $cfg = fi_db_config_read($root);
  $driver = (string)$cfg['driver'];
  $prefix = (string)$cfg['prefix'];
  $stats = ['driver' => $driver, 'prefix' => $prefix, 'size_bytes' => 0, 'table_count' => 0, 'total_rows' => 0, 'tables' => []];

  if ($driver === 'json') {
    $stDir = rtrim($root, '/') . '/storage';
    if (is_dir($stDir)) {
      $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($stDir, FilesystemIterator::SKIP_DOTS));
      foreach ($it as $fi) {
        if ($fi->isFile() && str_ends_with($fi->getFilename(), '.json')) {
          $stats['size_bytes'] += (int)$fi->getSize();
        }
      }
    }
    return $stats;
  }

  try {
    $pdo = fi_db($root);
    if ($pdo === null) return $stats;
    $tables = [];
    if ($driver === 'sqlite') {
      $base = fi_db_sqlite_path($root);
      foreach ([$base, $base . '-wal', $base . '-shm'] as $f) {
        if (is_file($f)) $stats['size_bytes'] += (int)@filesize($f);
      }
      $st = $pdo->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ? ORDER BY name ASC");
      $st->execute([$prefix . '%']);
      $tables = $st->fetchAll(PDO::FETCH_COLUMN) ?: [];
    } else {
      $dbName = (string)$cfg['database'];
      $sz = $pdo->prepare("SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.TABLES WHERE table_schema = ? AND table_name LIKE ?");
      $sz->execute([$dbName, $prefix . '%']);
      $stats['size_bytes'] = (int)$sz->fetchColumn();
      $st = $pdo->prepare("SELECT table_name FROM information_schema.TABLES WHERE table_schema = ? AND table_name LIKE ? ORDER BY table_name ASC");
      $st->execute([$dbName, $prefix . '%']);
      $tables = $st->fetchAll(PDO::FETCH_COLUMN) ?: [];
    }
    foreach ($tables as $tbl) {
      $safe = fi_db_ident((string)$tbl);
      $cnt = (int)$pdo->query("SELECT COUNT(*) FROM {$safe}")->fetchColumn();
      $stats['tables'][] = ['name' => $safe, 'rows' => $cnt];
      $stats['total_rows'] += $cnt;
    }
    $stats['table_count'] = count($stats['tables']);
  } catch (Throwable $e) {}
  return $stats;
}
