<?php
declare(strict_types=1);

/**
 * Fastilie Hybrid Database Layer (JSON / SQLite / MySQL via PDO)
 * - Uses native prepared statements (ATTR_EMULATE_PREPARES = false)
 * - Enforces strict identifier validation
 * - Provides automatic idempotent migrations for core and modules
 */

const FASTILIE_DB_DRIVERS = ['json', 'sqlite', 'mysql'];

function &fi_db_state_bucket(string $bucket): array {
  if (function_exists('fi_app_state_store')) {
    $store = &fi_app_state_store();
    $key = 'db.' . $bucket;
    if (!isset($store[$key]) || !is_array($store[$key])) {
      $store[$key] = [];
    }
    return $store[$key];
  }
  static $fallback = [];
  if (!isset($fallback[$bucket]) || !is_array($fallback[$bucket])) {
    $fallback[$bucket] = [];
  }
  return $fallback[$bucket];
}

function fi_db_config_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/database.json';
}

function fi_db_sqlite_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/fastilie.sqlite';
}

function fi_db_available_drivers(): array {
  $avail = class_exists(PDO::class) ? PDO::getAvailableDrivers() : [];
  return [
    'json' => true,
    'sqlite' => in_array('sqlite', $avail, true),
    'mysql' => in_array('mysql', $avail, true),
  ];
}

function fi_db_valid_prefix(string $prefix): string {
  $p = strtolower(trim($prefix));
  if ($p === '') return 'fi_';
  if (!preg_match('/^[a-z][a-z0-9_]{0,15}$/', $p)) {
    return 'fi_';
  }
  return str_ends_with($p, '_') ? $p : ($p . '_');
}

function fi_db_ident(string $name): string {
  if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,63}$/', $name)) {
    throw new InvalidArgumentException('Invalid SQL identifier');
  }
  return $name;
}

function fi_db_config_read(string $root = FASTILIE_ROOT): array {
  $cfgPath = fi_db_config_path($root);
  $raw = (is_file($cfgPath) && is_readable($cfgPath)) ? file_get_contents($cfgPath) : false;
  $d = ($raw !== false && $raw !== '') ? json_decode($raw, true) : null;
  if (!is_array($d)) {
    return [
      'driver' => 'json',
      'sqlite_path' => 'storage/fastilie.sqlite',
      'host' => '127.0.0.1',
      'port' => 3306,
      'database' => '',
      'username' => '',
      'password' => '',
      'prefix' => 'fi_',
    ];
  }
  $driver = strtolower(trim((string)($d['driver'] ?? 'json')));
  if (!in_array($driver, FASTILIE_DB_DRIVERS, true)) {
    $driver = 'json';
  }
  return [
    'driver' => $driver,
    'sqlite_path' => 'storage/fastilie.sqlite',
    'host' => trim((string)($d['host'] ?? '127.0.0.1')) ?: '127.0.0.1',
    'port' => max(1, min(65535, (int)($d['port'] ?? 3306))),
    'database' => trim((string)($d['database'] ?? '')),
    'username' => trim((string)($d['username'] ?? '')),
    'password' => (string)($d['password'] ?? ''),
    'prefix' => fi_db_valid_prefix((string)($d['prefix'] ?? 'fi_')),
  ];
}

function fi_db_config_public(string $root = FASTILIE_ROOT): array {
  $cfg = fi_db_config_read($root);
  $cfg['has_password'] = $cfg['password'] !== '';
  $cfg['password'] = '';
  return $cfg;
}

function fi_db_driver(string $root = FASTILIE_ROOT): string {
  return fi_db_config_read($root)['driver'];
}

function fi_db_is_sql(string $root = FASTILIE_ROOT): bool {
  return in_array(fi_db_driver($root), ['sqlite', 'mysql'], true);
}

function fi_db_table(string $baseName, string $root = FASTILIE_ROOT): string {
  $prefix = fi_db_config_read($root)['prefix'];
  return fi_db_ident($prefix . $baseName);
}

function fi_db_reset(?string $root = null): void {
  $pool = &fi_db_state_bucket('pdo_pool');
  if ($root === null) {
    $pool = [];
    return;
  }
  $norm = rtrim($root, '/');
  foreach (array_keys($pool) as $k) {
    if (str_starts_with((string)$k, $norm . '|')) {
      unset($pool[$k]);
    }
  }
}

/** Build a hardened PDO connection from a config array (does not persist config). */
function fi_db_connect_with_config(array $cfg, string $root = FASTILIE_ROOT): PDO {
  $driver = strtolower(trim((string)($cfg['driver'] ?? 'json')));
  if (!in_array($driver, ['sqlite', 'mysql'], true)) {
    throw new RuntimeException('SQL database driver is not enabled');
  }
  $avail = fi_db_available_drivers();
  if (empty($avail[$driver])) {
    throw new RuntimeException('PHP PDO driver for ' . $driver . ' is not installed');
  }

  $opts = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_TIMEOUT => 5,
  ];

  if ($driver === 'sqlite') {
    $dbPath = fi_db_sqlite_path($root);
    $dir = dirname($dbPath);
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
      throw new RuntimeException('Cannot create storage directory for SQLite');
    }
    $pdo = new PDO('sqlite:' . $dbPath, null, null, $opts);
    @chmod($dbPath, 0600);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA synchronous = NORMAL');
    return $pdo;
  }

  // MySQL / MariaDB
  $host = trim((string)($cfg['host'] ?? '127.0.0.1'));
  $port = max(1, min(65535, (int)($cfg['port'] ?? 3306)));
  $database = trim((string)($cfg['database'] ?? ''));
  $username = trim((string)($cfg['username'] ?? ''));
  $password = (string)($cfg['password'] ?? '');

  if ($host === '' || preg_match('/[\r\n\s;]/', $host)) {
    throw new InvalidArgumentException('Invalid MySQL host');
  }
  if ($database === '' || !preg_match('/^[a-zA-Z0-9_$-]{1,64}$/', $database)) {
    throw new InvalidArgumentException('Invalid MySQL database name');
  }
  if ($username === '') {
    throw new InvalidArgumentException('MySQL username is required');
  }

  $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $database);
  $pdo = new PDO($dsn, $username, $password, $opts);
  $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
  $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
  return $pdo;
}

/** Get cached PDO instance for the active SQL driver, or null if driver is 'json'. */
function fi_db(string $root = FASTILIE_ROOT): ?PDO {
  $cfg = fi_db_config_read($root);
  if ($cfg['driver'] === 'json') {
    return null;
  }
  $key = rtrim($root, '/') . '|' . hash('sha256', json_encode($cfg) ?: '');
  $pool = &fi_db_state_bucket('pdo_pool');
  if (isset($pool[$key]) && $pool[$key] instanceof PDO) {
    return $pool[$key];
  }
  $pdo = fi_db_connect_with_config($cfg, $root);
  $pool[$key] = $pdo;
  return $pdo;
}

/** Execute a callback inside an ACID SQL transaction (with real SQL SAVEPOINT for nested calls). */
function fi_db_transaction(callable $fn, string $root = FASTILIE_ROOT): mixed {
  static $spSeq = 0;
  $pdo = fi_db($root);
  if ($pdo === null) {
    throw new RuntimeException('SQL database is required for transactional operations');
  }
  $nested = $pdo->inTransaction();
  $sp = '';
  if (!$nested) {
    $pdo->beginTransaction();
  } else {
    $sp = 'fi_sp_' . (++$spSeq);
    $pdo->exec('SAVEPOINT ' . $sp);
  }
  try {
    $result = $fn($pdo);
    if ($nested) {
      $pdo->exec('RELEASE SAVEPOINT ' . $sp);
    } elseif ($pdo->inTransaction()) {
      $pdo->commit();
    }
    return $result;
  } catch (Throwable $e) {
    if ($nested) {
      try { $pdo->exec('ROLLBACK TO SAVEPOINT ' . $sp); $pdo->exec('RELEASE SAVEPOINT ' . $sp); } catch (Throwable) {}
    } elseif ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    throw $e;
  }
}

/** Register additional SQL migrations from modules (shop, media, reviews, etc.). */
function fi_db_register_migrations(string $namespace, array $migrations): void {
  $ns = preg_replace('/[^a-z0-9_]/', '', strtolower($namespace)) ?: 'mod';
  $reg = &fi_db_state_bucket('module_migrations');
  $reg[$ns] = $migrations;
}

function fi_db_pk_ddl(string $driver): string {
  return $driver === 'mysql'
    ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY'
    : 'INTEGER PRIMARY KEY AUTOINCREMENT';
}

function fi_db_table_suffix(string $driver): string {
  return $driver === 'mysql'
    ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    : '';
}

function fi_db_core_migrations(): array {
  return [
    'core_001_admins_and_audit' => static function (PDO $pdo, string $driver, string $prefix): void {
      $pk = fi_db_pk_ddl($driver);
      $suf = fi_db_table_suffix($driver);
      $tAdmins = fi_db_ident($prefix . 'admins');
      $tAudit = fi_db_ident($prefix . 'audit_logs');

      $pdo->exec("CREATE TABLE IF NOT EXISTS {$tAdmins} (
        id {$pk},
        username VARCHAR(64) NOT NULL UNIQUE,
        email VARCHAR(190) NOT NULL DEFAULT '',
        name VARCHAR(120) NOT NULL DEFAULT '',
        password_hash VARCHAR(255) NOT NULL,
        role VARCHAR(32) NOT NULL DEFAULT 'editor',
        status VARCHAR(20) NOT NULL DEFAULT 'active',
        last_login_at VARCHAR(40) NULL,
        created_at VARCHAR(40) NOT NULL,
        updated_at VARCHAR(40) NOT NULL
      ){$suf}");

      $pdo->exec("CREATE TABLE IF NOT EXISTS {$tAudit} (
        id {$pk},
        admin_id VARCHAR(64) NOT NULL DEFAULT '',
        admin_username VARCHAR(64) NOT NULL DEFAULT '',
        action VARCHAR(80) NOT NULL,
        target VARCHAR(190) NOT NULL DEFAULT '',
        detail_json TEXT NULL,
        ip_hash VARCHAR(32) NOT NULL DEFAULT '',
        created_at VARCHAR(40) NOT NULL
      ){$suf}");

      if ($driver === 'sqlite') {
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_{$tAudit}_created ON {$tAudit} (created_at)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_{$tAudit}_action ON {$tAudit} (action)");
      } else {
        // MySQL: ignore duplicate index errors cleanly
        try { $pdo->exec("CREATE INDEX idx_{$tAudit}_created ON {$tAudit} (created_at)"); } catch (Throwable $e) {}
        try { $pdo->exec("CREATE INDEX idx_{$tAudit}_action ON {$tAudit} (action)"); } catch (Throwable $e) {}
      }
    },
  ];
}

/** Run all pending core & module SQL migrations idempotently under a file lock. */
function fi_db_migrate(string $root = FASTILIE_ROOT): array {
  $cfg = fi_db_config_read($root);
  if ($cfg['driver'] === 'json') {
    return ['ok' => true, 'driver' => 'json', 'applied' => [], 'total' => 0, 'message' => 'ذخیره‌سازی روی حالت JSON (بدون دیتابیس) است.'];
  }

  return (array)fi_with_lock('db_migrate', static function () use ($cfg, $root): array {
    try {
      $pdo = fi_db($root);
      if ($pdo === null) {
        return ['ok' => false, 'error' => 'no_sql_driver', 'message' => 'درایور SQL فعال نیست.'];
      }
      $driver = $cfg['driver'];
      $prefix = $cfg['prefix'];
      $tMig = fi_db_ident($prefix . 'migrations');
      $suf = fi_db_table_suffix($driver);

      $pdo->exec("CREATE TABLE IF NOT EXISTS {$tMig} (
        version VARCHAR(96) NOT NULL PRIMARY KEY,
        applied_at VARCHAR(40) NOT NULL
      ){$suf}");

      $stmt = $pdo->query("SELECT version FROM {$tMig}");
      $done = array_flip($stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : []);

      $all = fi_db_core_migrations();
      $nsMap = ['shop_orders' => 'shop', 'wp_migrator' => 'wp-migrator'];
      foreach (fi_db_state_bucket('module_migrations') as $ns => $migs) {
        $modSlug = $nsMap[$ns] ?? $ns;
        $hasModDir = is_dir(rtrim($root, '/') . '/modules/' . $modSlug) || is_dir(rtrim(FASTILIE_ROOT, '/') . '/modules/' . $modSlug);
        if (function_exists('fi_module_enabled') && $hasModDir && !fi_module_enabled($modSlug, $root)) {
          continue;
        }
        foreach ($migs as $ver => $fn) {
          $all[$ns . '_' . $ver] = $fn;
        }
      }
      ksort($all);

      $applied = [];
      $ins = $pdo->prepare("INSERT INTO {$tMig} (version, applied_at) VALUES (:v, :ts)");
      foreach ($all as $version => $fn) {
        if (isset($done[$version])) continue;
        $fn($pdo, $driver, $prefix);
        $ins->execute([':v' => $version, ':ts' => gmdate('c')]);
        $applied[] = $version;
      }

      return [
        'ok' => true,
        'driver' => $driver,
        'applied' => $applied,
        'total' => count($done) + count($applied),
        'message' => count($applied) > 0
          ? (count($applied) . ' مایگریشن جدید با موفقیت اجرا شد.')
          : 'دیتابیس به‌روز است و همه جداول آماده هستند.',
      ];
    } catch (Throwable $e) {
      return [
        'ok' => false,
        'error' => 'migration_failed',
        'message' => 'اجرای مایگریشن دیتابیس با خطا مواجه شد: ' . $e->getMessage(),
      ];
    }
  }, $root);
}

function fi_db_test_connection(array $input, string $root = FASTILIE_ROOT): array {
  $driver = strtolower(trim((string)($input['driver'] ?? 'json')));
  if ($driver === 'json') {
    return ['ok' => true, 'driver' => 'json', 'message' => 'حالت JSON نیازی به اتصال دیتابیس ندارد و آماده است.'];
  }
  if (!in_array($driver, ['sqlite', 'mysql'], true)) {
    return ['ok' => false, 'error' => 'invalid_driver', 'message' => 'درایور دیتابیس نامعتبر است.'];
  }
  $existing = fi_db_config_read($root);
  $cfg = [
    'driver' => $driver,
    'host' => trim((string)($input['host'] ?? $existing['host'])),
    'port' => (int)($input['port'] ?? $existing['port']),
    'database' => trim((string)($input['database'] ?? $existing['database'])),
    'username' => trim((string)($input['username'] ?? $existing['username'])),
    'password' => (string)($input['password'] ?? '') !== '' ? (string)$input['password'] : $existing['password'],
    'prefix' => fi_db_valid_prefix((string)($input['prefix'] ?? $existing['prefix'])),
  ];
  try {
    $pdo = fi_db_connect_with_config($cfg, $root);
    $ver = (string)$pdo->query($driver === 'sqlite' ? 'SELECT sqlite_version()' : 'SELECT VERSION()')->fetchColumn();
    return [
      'ok' => true,
      'driver' => $driver,
      'server_version' => $ver,
      'message' => 'اتصال به ' . strtoupper($driver) . ' با موفقیت برقرار شد (نسخه ' . $ver . ').',
    ];
  } catch (Throwable $e) {
    // Sanitize error message so credentials are never echoed back
    return [
      'ok' => false,
      'error' => 'connection_failed',
      'message' => 'اتصال به دیتابیس ناموفق بود. تنظیمات هاست، نام دیتابیس، نام کاربری و رمز عبور را بررسی کنید.',
    ];
  }
}

function fi_db_config_save(array $input, string $root = FASTILIE_ROOT): array {
  $driver = strtolower(trim((string)($input['driver'] ?? 'json')));
  if (!in_array($driver, FASTILIE_DB_DRIVERS, true)) {
    return ['ok' => false, 'error' => 'invalid_driver', 'message' => 'درایور انتخاب‌شده معتبر نیست.'];
  }

  $existing = fi_db_config_read($root);
  $cfg = [
    'driver' => $driver,
    'sqlite_path' => 'storage/fastilie.sqlite',
    'host' => trim((string)($input['host'] ?? $existing['host'])) ?: '127.0.0.1',
    'port' => max(1, min(65535, (int)($input['port'] ?? $existing['port']))),
    'database' => trim((string)($input['database'] ?? $existing['database'])),
    'username' => trim((string)($input['username'] ?? $existing['username'])),
    'password' => (string)($input['password'] ?? '') !== '' ? (string)$input['password'] : $existing['password'],
    'prefix' => fi_db_valid_prefix((string)($input['prefix'] ?? $existing['prefix'])),
    'updated_at' => gmdate('c'),
  ];

  // Test SQL connection BEFORE overwriting config
  if ($driver !== 'json') {
    $test = fi_db_test_connection($cfg, $root);
    if (empty($test['ok'])) {
      return $test;
    }
  }

  $saved = (bool)fi_with_lock('db_config', static function () use ($cfg, $root): bool {
    $path = fi_db_config_path($root);
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
      return false;
    }
    $tmp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
    $json = json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false) {
      return false;
    }
    @chmod($tmp, 0600);
    if (!@rename($tmp, $path)) {
      @unlink($tmp);
      return false;
    }
    return true;
  }, $root);

  if (!$saved) {
    return ['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره تنظیمات دیتابیس ناموفق بود.'];
  }

  fi_db_reset($root);
  $mig = fi_db_migrate($root);
  if (empty($mig['ok'])) {
    return $mig;
  }

  return [
    'ok' => true,
    'driver' => $driver,
    'migration' => $mig,
    'message' => 'تنظیمات دیتابیس ذخیره شد (' . strtoupper($driver) . ') و جداول آماده هستند.',
  ];
}

/** Return applied SQL migrations (version + applied_at) for diagnostics and verification. */
function fi_db_migrations_list(string $root = FASTILIE_ROOT): array {
  $pdo = fi_db($root);
  if ($pdo === null) return [];
  $tMig = fi_db_table('migrations', $root);
  try {
    $st = $pdo->query("SELECT version, applied_at FROM {$tMig} ORDER BY version ASC");
    return $st ? ($st->fetchAll() ?: []) : [];
  } catch (Throwable) {
    return [];
  }
}

require_once __DIR__ . '/db-dump.php';
