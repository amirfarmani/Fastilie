<?php
declare(strict_types=1);

/**
 * Idempotency mapping store & migration job state manager.
 * Works cleanly across all 3 Fastilie storage drivers: json, sqlite, mysql.
 */

function fi_wpm_write_json(string $path, array $data): bool {
  $dir = dirname($path);
  if (!is_dir($dir)) { @mkdir($dir, 0750, true); }
  $tmp = $path . '.' . bin2hex(random_bytes(5)) . '.tmp';
  $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
  if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false) { return false; }
  @chmod($tmp, 0640);
  if (!@rename($tmp, $path)) { @unlink($tmp); return false; }
  return true;
}

function fi_wpm_data_dir(string $root = FASTILIE_ROOT): string {
  $dir = rtrim($root, '/') . '/storage/modules/wp-migrator';
  if (!is_dir($dir)) {
    @mkdir($dir, 0750, true);
  }
  $ht = $dir . '/.htaccess';
  if (!is_file($ht)) {
    @file_put_contents($ht, "Require all denied\nDeny from all\n");
  }
  return $dir;
}

function fi_wpm_site_hash(string $siteUrl): string {
  $norm = strtolower(rtrim(trim($siteUrl), '/'));
  return substr(hash('sha256', $norm !== '' ? $norm : 'default-wp-site'), 0, 32);
}

function fi_wpm_sql_migrations(): array {
  return [
    '001_wp_migrator_map' => static function (PDO $pdo, string $driver, string $prefix): void {
      $pk = fi_db_pk_ddl($driver);
      $sfx = fi_db_table_suffix($driver);
      $tMap = $prefix . 'wp_migrator_map';
      $pdo->exec("CREATE TABLE IF NOT EXISTS {$tMap} (
        id {$pk},
        source_site_hash VARCHAR(64) NOT NULL,
        entity_type VARCHAR(48) NOT NULL,
        wp_source_id VARCHAR(128) NOT NULL,
        fastilie_id VARCHAR(128) NOT NULL,
        extra_json TEXT NOT NULL,
        updated_at VARCHAR(32) NOT NULL,
        UNIQUE(source_site_hash, entity_type, wp_source_id)
      ){$sfx}");
    },
  ];
}

function fi_wpm_sql_pdo(string $root = FASTILIE_ROOT): ?PDO {
  if (!function_exists('fi_db_is_sql') || !fi_db_is_sql($root)) {
    return null;
  }
  static $migratedIds = [];
  try {
    $pdo = fi_db($root);
    if ($pdo === null) { return null; }
    $oid = spl_object_id($pdo);
    if (empty($migratedIds[$oid])) {
      fi_db_register_migrations('wp_migrator', fi_wpm_sql_migrations());
      fi_db_migrate($root);
      $migratedIds[$oid] = true;
    }
    return $pdo;
  } catch (Throwable $e) {
    return null;
  }
}

function &fi_wpm_map_mem_cache(): array {
  static $cache = [];
  return $cache;
}

function fi_wpm_map_json_load(string $root): array {
  $cache = &fi_wpm_map_mem_cache();
  if (isset($cache[$root])) {
    return $cache[$root];
  }
  $path = fi_wpm_map_json_path($root);
  $all = is_file($path) ? json_decode((string)@file_get_contents($path), true) : [];
  $cache[$root] = is_array($all) ? $all : [];
  return $cache[$root];
}

function fi_wpm_rrmdir(string $dir): void {
  if (!is_dir($dir)) { return; }
  $it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
  );
  foreach ($it as $f) {
    if ($f->isDir()) { @rmdir($f->getPathname()); } else { @unlink($f->getPathname()); }
  }
  @rmdir($dir);
}

function fi_wpm_cleanup_job_artifacts(array &$job, string $root = FASTILIE_ROOT): void {
  $job['rest_token'] = '';
  $extDir = (string)($job['extract_dir'] ?? '');
  if ($extDir !== '' && is_dir($extDir)) {
    $baseReal = realpath(fi_wpm_data_dir($root) . '/jobs');
    $extReal = realpath($extDir);
    if ($baseReal !== false && $extReal !== false && str_starts_with($extReal, $baseReal . DIRECTORY_SEPARATOR)) {
      fi_wpm_rrmdir($extReal);
    }
  }
  $job['extract_dir'] = '';
}

function fi_wpm_map_json_path(string $root = FASTILIE_ROOT): string {
  return fi_wpm_data_dir($root) . '/mappings.json';
}

function fi_wpm_map_key(string $siteHash, string $entityType, string $wpId): string {
  return $siteHash . '|' . $entityType . '|' . $wpId;
}

function fi_wpm_map_get(string $siteHash, string $entityType, string $wpId, string $root = FASTILIE_ROOT): ?array {
  $pdo = fi_wpm_sql_pdo($root);
  if ($pdo !== null) {
    $t = fi_db_table('wp_migrator_map', $root);
    $st = $pdo->prepare("SELECT fastilie_id, extra_json, updated_at FROM {$t} WHERE source_site_hash = :sh AND entity_type = :et AND wp_source_id = :wid LIMIT 1");
    $st->execute([':sh' => $siteHash, ':et' => $entityType, ':wid' => $wpId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
      return null;
    }
    $extra = json_decode((string)($row['extra_json'] ?? '{}'), true);
    return [
      'fastilie_id' => (string)$row['fastilie_id'],
      'extra' => is_array($extra) ? $extra : [],
      'updated_at' => (string)($row['updated_at'] ?? ''),
    ];
  }
  $all = fi_wpm_map_json_load($root);
  $k = fi_wpm_map_key($siteHash, $entityType, $wpId);
  return isset($all[$k]) && is_array($all[$k]) ? $all[$k] : null;
}

function fi_wpm_map_set(string $siteHash, string $entityType, string $wpId, string $fastilieId, array $extra = [], string $root = FASTILIE_ROOT): bool {
  $now = gmdate('c');
  $pdo = fi_wpm_sql_pdo($root);
  if ($pdo !== null) {
    $t = fi_db_table('wp_migrator_map', $root);
    $extraJson = json_encode($extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    $st = $pdo->prepare("SELECT id FROM {$t} WHERE source_site_hash = :sh AND entity_type = :et AND wp_source_id = :wid LIMIT 1");
    $st->execute([':sh' => $siteHash, ':et' => $entityType, ':wid' => $wpId]);
    $existing = $st->fetchColumn();
    if ($existing !== false) {
      $up = $pdo->prepare("UPDATE {$t} SET fastilie_id = :fid, extra_json = :ex, updated_at = :ua WHERE id = :id");
      return $up->execute([':fid' => $fastilieId, ':ex' => $extraJson, ':ua' => $now, ':id' => $existing]);
    }
    $ins = $pdo->prepare("INSERT INTO {$t} (source_site_hash, entity_type, wp_source_id, fastilie_id, extra_json, updated_at) VALUES (:sh, :et, :wid, :fid, :ex, :ua)");
    return $ins->execute([
      ':sh' => $siteHash,
      ':et' => $entityType,
      ':wid' => $wpId,
      ':fid' => $fastilieId,
      ':ex' => $extraJson,
      ':ua' => $now,
    ]);
  }
  $path = fi_wpm_map_json_path($root);
  $entry = ['fastilie_id' => $fastilieId, 'extra' => $extra, 'updated_at' => $now];
  $k = fi_wpm_map_key($siteHash, $entityType, $wpId);
  $writeFn = static function () use ($path, $k, $entry, $root): bool {
    $all = fi_wpm_map_json_load($root);
    $all[$k] = $entry;
    $cache = &fi_wpm_map_mem_cache();
    $cache[$root] = $all;
    return fi_wpm_write_json($path, $all);
  };
  if (function_exists('fi_with_lock')) {
    return (bool)fi_with_lock('wp_migrator_map', $writeFn, $root);
  }
  return $writeFn();
}

function fi_wpm_map_list(string $siteHash, string $entityType, string $root = FASTILIE_ROOT): array {
  $out = [];
  $pdo = fi_wpm_sql_pdo($root);
  if ($pdo !== null) {
    $t = fi_db_table('wp_migrator_map', $root);
    $st = $pdo->prepare("SELECT wp_source_id, fastilie_id, extra_json FROM {$t} WHERE source_site_hash = :sh AND entity_type = :et");
    $st->execute([':sh' => $siteHash, ':et' => $entityType]);
    while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
      $ex = json_decode((string)($row['extra_json'] ?? '{}'), true);
      $out[(string)$row['wp_source_id']] = [
        'fastilie_id' => (string)$row['fastilie_id'],
        'extra' => is_array($ex) ? $ex : [],
      ];
    }
    return $out;
  }
  $all = fi_wpm_map_json_load($root);
  $prefix = $siteHash . '|' . $entityType . '|';
  foreach ($all as $k => $v) {
    if (str_starts_with((string)$k, $prefix) && is_array($v)) {
      $wid = substr((string)$k, strlen($prefix));
      $out[$wid] = $v;
    }
  }
  return $out;
}

function fi_wpm_valid_job_id(string $jobId): bool {
  return (bool)preg_match('/^[a-f0-9]{16,32}$/', $jobId);
}

function fi_wpm_job_dir(string $jobId, string $root = FASTILIE_ROOT): ?string {
  if (!fi_wpm_valid_job_id($jobId)) {
    return null;
  }
  $dir = fi_wpm_data_dir($root) . '/jobs/' . $jobId;
  if (!is_dir($dir)) {
    @mkdir($dir, 0750, true);
  }
  return $dir;
}

function fi_wpm_job_create(array $data, string $root = FASTILIE_ROOT): array {
  $jobId = bin2hex(random_bytes(10));
  $dir = fi_wpm_job_dir($jobId, $root);
  $job = array_merge([
    'job_id' => $jobId,
    'source_type' => 'zip',
    'site_url' => '',
    'site_hash' => '',
    'manifest' => [],
    'rest_url' => '',
    'rest_token' => '',
    'extract_dir' => '',
    'options' => [
      'entities' => [],
      'conflict_policy' => 'skip',
      'elementor_mode' => 'draft',
    ],
    'status' => 'ready',
    'created_at' => gmdate('c'),
    'updated_at' => gmdate('c'),
    'progress' => [
      'queue' => [],
      'entity_index' => 0,
      'offset' => 0,
      'page' => 1,
      'processed' => 0,
      'total' => 0,
    ],
    'stats' => [],
    'warnings' => [],
    'failed' => [],
    'logs' => [],
    'elementor_drafts' => [],
    'password_reset_customers' => 0,
    'url_map' => [],
    'link_map' => [],
    'rewritten_links_count' => 0,
    'updated_after' => '',
    'currency_info' => [],
  ], $data);
  $job['job_id'] = $jobId;
  fi_wpm_write_json($dir . '/job.json', $job);
  return $job;
}

function fi_wpm_job_read(string $jobId, string $root = FASTILIE_ROOT): ?array {
  if (!fi_wpm_valid_job_id($jobId)) {
    return null;
  }
  $path = fi_wpm_data_dir($root) . '/jobs/' . $jobId . '/job.json';
  if (!is_file($path)) {
    return null;
  }
  $data = json_decode((string)@file_get_contents($path), true);
  return is_array($data) ? $data : null;
}

function fi_wpm_job_write(string $jobId, array $job, string $root = FASTILIE_ROOT): bool {
  $dir = fi_wpm_job_dir($jobId, $root);
  if ($dir === null) {
    return false;
  }
  $job['updated_at'] = gmdate('c');
  return fi_wpm_write_json($dir . '/job.json', $job);
}

function fi_wpm_draft_pages_dir(string $root = FASTILIE_ROOT): string {
  $dir = fi_wpm_data_dir($root) . '/elementor-drafts';
  if (!is_dir($dir)) {
    @mkdir($dir, 0750, true);
  }
  return $dir;
}

function fi_wpm_sync_state_path(string $root = FASTILIE_ROOT): string {
  return fi_wpm_data_dir($root) . '/sync-state.json';
}

function fi_wpm_sync_state_all(string $root = FASTILIE_ROOT): array {
  $path = fi_wpm_sync_state_path($root);
  $d = is_file($path) ? json_decode((string)@file_get_contents($path), true) : [];
  return is_array($d) ? $d : [];
}

function fi_wpm_sync_state_get(string $siteHash, string $root = FASTILIE_ROOT): ?array {
  $mapped = fi_wpm_map_get($siteHash, '_sync_state', 'meta', $root);
  if (is_array($mapped) && !empty($mapped['fastilie_id'])) {
    return array_merge(['last_synced_at' => (string)$mapped['fastilie_id']], is_array($mapped['extra'] ?? null) ? $mapped['extra'] : []);
  }
  $all = fi_wpm_sync_state_all($root);
  return isset($all[$siteHash]) && is_array($all[$siteHash]) ? $all[$siteHash] : null;
}

function fi_wpm_sync_state_save(string $siteUrl, string $lastSyncedAt, string $sourceType = 'rest', array $extra = [], string $root = FASTILIE_ROOT): bool {
  $siteUrl = rtrim(trim($siteUrl), '/');
  if ($siteUrl === '') { return false; }
  $siteHash = fi_wpm_site_hash($siteUrl);
  $rec = array_merge($extra, [
    'site_hash' => $siteHash,
    'source_site_url' => $siteUrl,
    'source_type' => $sourceType,
    'last_synced_at' => $lastSyncedAt,
    'updated_at' => gmdate('c'),
  ]);
  fi_wpm_map_set($siteHash, '_sync_state', 'meta', $lastSyncedAt, $rec, $root);
  $path = fi_wpm_sync_state_path($root);
  $writeFn = static function () use ($path, $siteHash, $rec, $root): bool {
    $all = fi_wpm_sync_state_all($root);
    $all[$siteHash] = $rec;
    return fi_wpm_write_json($path, $all);
  };
  return function_exists('fi_with_lock') ? (bool)fi_with_lock('wp_migrator_sync', $writeFn, $root) : $writeFn();
}

function fi_wpm_sync_state_latest(string $root = FASTILIE_ROOT, ?string $sourceType = null): ?array {
  $all = fi_wpm_sync_state_all($root);
  $best = null;
  foreach ($all as $rec) {
    if (!is_array($rec) || empty($rec['last_synced_at'])) continue;
    if ($sourceType !== null && (string)($rec['source_type'] ?? '') !== $sourceType) continue;
    if ($best === null || strcmp((string)$rec['last_synced_at'], (string)$best['last_synced_at']) > 0) {
      $best = $rec;
    }
  }
  return $best;
}
