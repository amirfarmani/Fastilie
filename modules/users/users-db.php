<?php
declare(strict_types=1);

/**
 * Fastilie Hybrid Users Storage (SQLite / MySQL via PDO, with automatic JSON->SQL migration).
 * Active only when fi_db_is_sql($root) is true; flat-file JSON sites stay 100% file-based.
 */

function fi_users_sql_migrations(): array {
  return [
    '001_users_table' => static function (PDO $pdo, string $driver, string $prefix): void {
      $tUsers = fi_db_ident($prefix . 'users');
      $pdo->exec("CREATE TABLE IF NOT EXISTS {$tUsers} (
        id VARCHAR(64) NOT NULL PRIMARY KEY,
        email VARCHAR(190) NOT NULL DEFAULT '',
        mobile VARCHAR(32) NOT NULL DEFAULT '',
        password_hash VARCHAR(255) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'active',
        name VARCHAR(120) NOT NULL DEFAULT '',
        bio TEXT NOT NULL,
        avatar VARCHAR(255) NOT NULL DEFAULT '',
        meta_json TEXT NOT NULL,
        created_at VARCHAR(40) NOT NULL,
        updated_at VARCHAR(40) NOT NULL,
        last_login_at VARCHAR(40) NOT NULL DEFAULT ''
      )");
      $idxs = [
        ["idx_{$tUsers}_email", 'email'],
        ["idx_{$tUsers}_mobile", 'mobile'],
        ["idx_{$tUsers}_status", 'status'],
        ["idx_{$tUsers}_created", 'created_at'],
      ];
      foreach ($idxs as [$name, $col]) {
        if ($driver === 'sqlite') {
          try { $pdo->exec("CREATE INDEX IF NOT EXISTS {$name} ON {$tUsers} ({$col})"); } catch (Throwable $e) {}
        } else {
          try { $pdo->exec("CREATE INDEX {$name} ON {$tUsers} ({$col})"); } catch (Throwable $e) {}
        }
      }
    },
  ];
}

if (function_exists('fi_db_register_migrations')) {
  fi_db_register_migrations('users', fi_users_sql_migrations());
}

function fi_users_sql_pdo(string $root = FASTILIE_ROOT): ?PDO {
  static $verified = [];
  if (!function_exists('fi_db_is_sql') || !fi_db_is_sql($root)) {
    return null;
  }
  $pdo = fi_db($root);
  if ($pdo === null) return null;
  $tUsers = fi_db_table('users', $root);
  $cacheKey = spl_object_id($pdo) . ':' . $tUsers;
  if (!isset($verified[$cacheKey])) {
    try {
      $pdo->query("SELECT id FROM {$tUsers} LIMIT 1");
    } catch (Throwable $e) {
      fi_db_migrate($root);
    }
    $verified[$cacheKey] = true;
    fi_users_sql_import_legacy_json($pdo, $tUsers, $root);
  }
  return $pdo;
}

/** One-time idempotent import of legacy JSON users when switching an existing site to SQL. */
function fi_users_sql_import_legacy_json(PDO $pdo, string $tUsers, string $root): void {
  $indexPath = rtrim($root, '/') . '/storage/modules/users/index.json';
  if (!is_file($indexPath)) return;
  try {
    $count = (int)$pdo->query("SELECT COUNT(*) FROM {$tUsers}")->fetchColumn();
    if ($count > 0) return;
  } catch (Throwable $e) {
    return;
  }
  $data = fi_users_read_json($indexPath, ['users' => []]);
  $users = is_array($data['users'] ?? null) ? $data['users'] : [];
  if (!$users) return;

  $driver = fi_db_driver($root);
  $verb = $driver === 'mysql' ? 'INSERT IGNORE INTO' : 'INSERT OR IGNORE INTO';
  $sql = "{$verb} {$tUsers} (id, email, mobile, password_hash, status, name, bio, avatar, meta_json, created_at, updated_at, last_login_at)
          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
  fi_db_transaction(static function (PDO $db) use ($sql, $users, $root): void {
    $stmt = $db->prepare($sql);
    foreach ($users as $u) {
      if (!is_array($u) || empty($u['id'])) continue;
      $uid = (string)$u['id'];
      $p = fi_users_read_json(fi_users_profile_path($uid, $root), []);
      $now = (string)($u['created_at'] ?? gmdate('c'));
      $meta = is_array($p['meta'] ?? null) ? $p['meta'] : [];
      $stmt->execute([
        $uid,
        (string)($u['email'] ?? ''),
        (string)($u['mobile'] ?? ''),
        (string)($u['password_hash'] ?? ''),
        (string)($u['status'] ?? 'active'),
        (string)($p['name'] ?? ''),
        (string)($p['bio'] ?? ''),
        (string)($p['avatar'] ?? ''),
        json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
        $now,
        (string)($p['updated_at'] ?? $now),
        (string)($u['last_login_at'] ?? ''),
      ]);
    }
  }, $root);
}

function fi_users_sql_row_to_index(array $row): array {
  return [
    'id' => (string)$row['id'],
    'email' => (string)$row['email'],
    'mobile' => (string)$row['mobile'],
    'password_hash' => (string)$row['password_hash'],
    'status' => (string)$row['status'],
    'created_at' => (string)$row['created_at'],
    'last_login_at' => (string)$row['last_login_at'],
  ];
}

function fi_users_sql_row_to_profile(array $row): array {
  $meta = json_decode((string)($row['meta_json'] ?? '{}'), true);
  return [
    'id' => (string)$row['id'],
    'name' => (string)$row['name'],
    'email' => (string)$row['email'],
    'mobile' => (string)$row['mobile'],
    'bio' => (string)$row['bio'],
    'avatar' => (string)$row['avatar'],
    'meta' => is_array($meta) ? $meta : [],
    'created_at' => (string)$row['created_at'],
    'updated_at' => (string)$row['updated_at'],
  ];
}

function fi_users_sql_all(string $root = FASTILIE_ROOT): ?array {
  $pdo = fi_users_sql_pdo($root);
  if ($pdo === null) return null;
  $tUsers = fi_db_table('users', $root);
  $rows = $pdo->query("SELECT * FROM {$tUsers} ORDER BY created_at ASC")->fetchAll();
  return array_map('fi_users_sql_row_to_index', $rows);
}

function fi_users_sql_find_by_id(string $userId, string $root = FASTILIE_ROOT): ?array {
  $pdo = fi_users_sql_pdo($root);
  if ($pdo === null) return null;
  $tUsers = fi_db_table('users', $root);
  $st = $pdo->prepare("SELECT * FROM {$tUsers} WHERE id = ? LIMIT 1");
  $st->execute([$userId]);
  $row = $st->fetch();
  return is_array($row) ? $row : null;
}

function fi_users_sql_find_by_identifier(string $email, string $mobile, string $root = FASTILIE_ROOT): ?array {
  $pdo = fi_users_sql_pdo($root);
  if ($pdo === null) return null;
  $tUsers = fi_db_table('users', $root);
  if ($email !== '' && fi_users_valid_email($email)) {
    $st = $pdo->prepare("SELECT * FROM {$tUsers} WHERE email = ? LIMIT 1");
    $st->execute([$email]);
    $row = $st->fetch();
    if (is_array($row)) return fi_users_sql_row_to_index($row);
  }
  if ($mobile !== '' && fi_users_valid_mobile($mobile)) {
    $st = $pdo->prepare("SELECT * FROM {$tUsers} WHERE mobile = ? LIMIT 1");
    $st->execute([$mobile]);
    $row = $st->fetch();
    if (is_array($row)) return fi_users_sql_row_to_index($row);
  }
  return null;
}

function fi_users_sql_conflict(string $email, string $mobile, string $excludeId, string $root = FASTILIE_ROOT): ?string {
  $pdo = fi_users_sql_pdo($root);
  if ($pdo === null) return null;
  $tUsers = fi_db_table('users', $root);
  if ($email !== '') {
    $st = $pdo->prepare("SELECT id FROM {$tUsers} WHERE email = ? AND id <> ? LIMIT 1");
    $st->execute([$email, $excludeId]);
    if ($st->fetchColumn() !== false) return 'duplicate_email';
  }
  if ($mobile !== '') {
    $st = $pdo->prepare("SELECT id FROM {$tUsers} WHERE mobile = ? AND id <> ? LIMIT 1");
    $st->execute([$mobile, $excludeId]);
    if ($st->fetchColumn() !== false) return 'duplicate_mobile';
  }
  return null;
}

function fi_users_sql_insert(array $record, array $profile, string $root = FASTILIE_ROOT): bool {
  $pdo = fi_users_sql_pdo($root);
  if ($pdo === null) return false;
  $tUsers = fi_db_table('users', $root);
  $st = $pdo->prepare("INSERT INTO {$tUsers}
    (id, email, mobile, password_hash, status, name, bio, avatar, meta_json, created_at, updated_at, last_login_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
  $meta = is_array($profile['meta'] ?? null) ? $profile['meta'] : [];
  return $st->execute([
    (string)$record['id'],
    (string)($record['email'] ?? ''),
    (string)($record['mobile'] ?? ''),
    (string)($record['password_hash'] ?? ''),
    (string)($record['status'] ?? 'active'),
    (string)($profile['name'] ?? ''),
    (string)($profile['bio'] ?? ''),
    (string)($profile['avatar'] ?? ''),
    json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
    (string)($record['created_at'] ?? gmdate('c')),
    (string)($profile['updated_at'] ?? $record['created_at'] ?? gmdate('c')),
    (string)($record['last_login_at'] ?? ''),
  ]);
}

function fi_users_sql_update_profile(string $userId, array $profile, string $root = FASTILIE_ROOT): bool {
  $pdo = fi_users_sql_pdo($root);
  if ($pdo === null) return false;
  $tUsers = fi_db_table('users', $root);
  $meta = is_array($profile['meta'] ?? null) ? $profile['meta'] : [];
  $st = $pdo->prepare("UPDATE {$tUsers}
    SET name = ?, email = ?, mobile = ?, bio = ?, avatar = ?, meta_json = ?, updated_at = ?
    WHERE id = ?");
  return $st->execute([
    (string)($profile['name'] ?? ''),
    (string)($profile['email'] ?? ''),
    (string)($profile['mobile'] ?? ''),
    (string)($profile['bio'] ?? ''),
    (string)($profile['avatar'] ?? ''),
    json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
    (string)($profile['updated_at'] ?? gmdate('c')),
    $userId,
  ]);
}

function fi_users_sql_update_last_login(string $userId, string $at, string $root = FASTILIE_ROOT): bool {
  $pdo = fi_users_sql_pdo($root);
  if ($pdo === null) return false;
  $tUsers = fi_db_table('users', $root);
  return $pdo->prepare("UPDATE {$tUsers} SET last_login_at = ? WHERE id = ?")->execute([$at, $userId]);
}

function fi_users_sql_update_password(string $userId, string $hash, string $root = FASTILIE_ROOT): bool {
  $pdo = fi_users_sql_pdo($root);
  if ($pdo === null) return false;
  $tUsers = fi_db_table('users', $root);
  return $pdo->prepare("UPDATE {$tUsers} SET password_hash = ?, updated_at = ? WHERE id = ?")
    ->execute([$hash, gmdate('c'), $userId]);
}

/** Compatibility bridge for callers using fi_users_index_write($users, $root) (e.g. admin delete/status, recovery). */
function fi_users_sql_sync_index(array $users, string $root = FASTILIE_ROOT): bool {
  $pdo = fi_users_sql_pdo($root);
  if ($pdo === null) return false;
  $tUsers = fi_db_table('users', $root);
  fi_db_transaction(static function (PDO $db) use ($tUsers, $users): void {
    $existing = $db->query("SELECT id FROM {$tUsers}")->fetchAll(PDO::FETCH_COLUMN);
    $keep = [];
    $upd = $db->prepare("UPDATE {$tUsers} SET email = ?, mobile = ?, password_hash = ?, status = ?, last_login_at = ? WHERE id = ?");
    $ins = $db->prepare("INSERT INTO {$tUsers} (id, email, mobile, password_hash, status, name, bio, avatar, meta_json, created_at, updated_at, last_login_at)
                         VALUES (?, ?, ?, ?, ?, '', '', '', '{}', ?, ?, ?)");
    $existingSet = array_flip($existing);
    foreach ($users as $u) {
      if (!is_array($u) || empty($u['id'])) continue;
      $uid = (string)$u['id'];
      $keep[$uid] = true;
      if (isset($existingSet[$uid])) {
        $upd->execute([
          (string)($u['email'] ?? ''),
          (string)($u['mobile'] ?? ''),
          (string)($u['password_hash'] ?? ''),
          (string)($u['status'] ?? 'active'),
          (string)($u['last_login_at'] ?? ''),
          $uid,
        ]);
      } else {
        $now = (string)($u['created_at'] ?? gmdate('c'));
        $ins->execute([
          $uid,
          (string)($u['email'] ?? ''),
          (string)($u['mobile'] ?? ''),
          (string)($u['password_hash'] ?? ''),
          (string)($u['status'] ?? 'active'),
          $now,
          $now,
          (string)($u['last_login_at'] ?? ''),
        ]);
      }
    }
    $del = $db->prepare("DELETE FROM {$tUsers} WHERE id = ?");
    foreach ($existing as $eid) {
      if (!isset($keep[$eid])) {
        $del->execute([$eid]);
      }
    }
  }, $root);
  return true;
}
