<?php
declare(strict_types=1);

/**
 * Fastilie Multi-Admin RBAC & Security Audit Log
 * - 100% backward compatible with legacy single-password storage/admin.json (role = owner)
 * - Works on JSON, SQLite, and MySQL seamlessly
 */

const FASTILIE_ROLES = [
  'owner' => ['*'],
  'admin' => ['site', 'pages', 'partials', 'content', 'seo', 'blog', 'forms', 'users', 'shop', 'orders', 'media', 'reviews', 'campaigns', 'health', 'audit_view'],
  'shop_manager' => ['shop', 'orders', 'forms', 'media', 'reviews', 'campaigns'],
  'editor' => ['content', 'blog', 'media', 'reviews', 'campaigns'],
  'seo' => ['seo', 'blog', 'pages', 'content', 'media'],
];

const FASTILIE_ROLE_LABELS = [
  'owner' => 'مالک سایت',
  'admin' => 'مدیر سایت',
  'shop_manager' => 'اپراتور فروشگاه و سفارش‌ها',
  'editor' => 'نویسنده و ویرایشگر محتوا',
  'seo' => 'متخصص سئو و بهینه‌سازی',
];

const FASTILIE_PERM_LABELS = [
  'site' => 'قالب و ظاهر سایت',
  'pages' => 'برگه‌ها',
  'partials' => 'هدر و فوتر سراسری',
  'content' => 'ویرایشگر بصری و محتوا',
  'blog' => 'وبلاگ و مقالات',
  'media' => 'رسانه‌ها',
  'shop' => 'محصولات و فروشگاه',
  'orders' => 'سفارش‌ها',
  'forms' => 'فرم‌ها و پیام‌ها',
  'reviews' => 'دیدگاه‌ها',
  'users' => 'کاربران و مشتریان',
  'campaigns' => 'کمپین‌ها و تخفیف‌ها',
  'seo' => 'سئو و ریدایرکت‌ها',
  'health' => 'سلامت هاست',
  'audit_view' => 'مشاهده لاگ‌ها',
];

function fi_rbac_admins_json_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/admins.json';
}

function fi_rbac_audit_json_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/audit-log.json';
}

function fi_rbac_strong_password(string $password): bool {
  return strlen($password) >= 8
    && (bool)preg_match('/[A-Z]/', $password)
    && (bool)preg_match('/[a-z]/', $password)
    && (bool)preg_match('/\d/', $password)
    && (bool)preg_match('/[^A-Za-z0-9]/', $password);
}

function fi_rbac_normalize_username(string $raw): ?string {
  $u = strtolower(trim($raw));
  if (!preg_match('/^[a-z][a-z0-9._-]{2,31}$/', $u)) {
    return null;
  }
  if ($u === 'owner' || $u === 'root') {
    return null;
  }
  return $u;
}

function fi_rbac_module_perms_map(?string $root = null): array {
  static $reserved = null;
  if ($reserved === null) {
    $reserved = ['*' => true, 'settings' => true, 'system' => true];
    foreach (FASTILIE_ROLES as $rp) {
      foreach ($rp as $k) { $reserved[$k] = true; }
    }
  }
  $map = [];
  if (!function_exists('fi_modules_discover')) return $map;
  foreach (fi_modules_discover($root, false) as $m) {
    $declared = $m['permissions'] ?? null;
    if (!is_array($declared)) continue;
    foreach ($declared as $entry) {
      if (!is_array($entry)) continue;
      $key = trim((string)($entry['key'] ?? ''));
      // Reject wildcard, reserved, or any core permission key to prevent privilege escalation
      if ($key === '' || isset($reserved[$key]) || !preg_match('/^[a-z][a-z0-9_]{1,47}$/', $key)) continue;
      $roles = is_array($entry['roles'] ?? null) ? array_values(array_filter($entry['roles'], 'is_string')) : ['owner', 'admin'];
      $allowed = array_values(array_intersect($roles, array_keys(FASTILIE_ROLES)));
      $map[$key] = $allowed ?: ['owner', 'admin'];
    }
  }
  return $map;
}

function fi_rbac_role_has_perm(string $role, string $perm, ?string $root = null): bool {
  $perms = FASTILIE_ROLES[$role] ?? [];
  if (in_array('*', $perms, true) || in_array($perm, $perms, true)) {
    return true;
  }
  $modPerms = fi_rbac_module_perms_map($root);
  if (isset($modPerms[$perm])) {
    return in_array($role, $modPerms[$perm], true);
  }
  return false;
}

function fi_admin_role(): ?string {
  if (!fi_logged_in()) return null;
  return (string)($_SESSION['fi_admin_role'] ?? 'owner');
}

function fi_admin_username(): string {
  if (!fi_logged_in()) return '';
  return (string)($_SESSION['fi_admin_username'] ?? 'owner');
}

function fi_rbac_custom_perms_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/admin-perms.json';
}

function fi_rbac_sanitize_perms(mixed $raw, ?string $root = null): ?array {
  if (!is_array($raw)) return null;
  $allowed = array_keys(FASTILIE_PERM_LABELS);
  $modMap = fi_rbac_module_perms_map($root);
  foreach (array_keys($modMap) as $mk) {
    $allowed[] = $mk;
  }
  $allowedSet = array_flip($allowed);
  $clean = [];
  foreach ($raw as $item) {
    if (!is_string($item)) continue;
    $k = strtolower(trim($item));
    if ($k !== '' && isset($allowedSet[$k])) {
      $clean[$k] = true;
    }
  }
  return array_keys($clean);
}

function fi_rbac_read_custom_perms_map(string $root = FASTILIE_ROOT): array {
  $p = fi_rbac_custom_perms_path($root);
  if (!is_file($p)) return [];
  $d = json_decode((string)@file_get_contents($p), true);
  return is_array($d) ? $d : [];
}

function fi_rbac_save_custom_perms(string $username, ?array $perms, string $root = FASTILIE_ROOT): void {
  $u = strtolower(trim($username));
  if ($u === '' || $u === 'owner') return;
  fi_with_lock('admin_perms_json', static function () use ($u, $perms, $root): void {
    $p = fi_rbac_custom_perms_path($root);
    $map = fi_rbac_read_custom_perms_map($root);
    if ($perms === null) {
      unset($map[$u]);
    } else {
      $map[$u] = array_values($perms);
    }
    fi_rbac_atomic_write($p, $map);
  }, $root);
}

function fi_rbac_get_admin_perms(string $username, string $role, string $root = FASTILIE_ROOT): array {
  if ($role === 'owner') return ['*'];
  $u = strtolower(trim($username));
  $map = fi_rbac_read_custom_perms_map($root);
  if ($u !== '' && isset($map[$u]) && is_array($map[$u])) {
    return $map[$u];
  }
  return FASTILIE_ROLES[$role] ?? [];
}

function fi_admin_can(string $perm): bool {
  $role = fi_admin_role();
  if ($role === null) return false;
  if ($role === 'owner') return true;
  if (isset($_SESSION['fi_admin_perms']) && is_array($_SESSION['fi_admin_perms'])) {
    return in_array($perm, $_SESSION['fi_admin_perms'], true);
  }
  $u = fi_admin_username();
  if ($u !== '' && $u !== 'owner') {
    $map = fi_rbac_read_custom_perms_map(FASTILIE_ROOT);
    if (isset($map[$u]) && is_array($map[$u])) {
      return in_array($perm, $map[$u], true);
    }
  }
  return fi_rbac_role_has_perm($role, $perm);
}

function fi_require_perm(string $perm): void {
  fi_require_admin();
  if (!fi_admin_can($perm)) {
    fi_json(['ok' => false, 'error' => 'forbidden', 'message' => 'شما مجوز دسترسی به این بخش را ندارید.'], 403);
  }
}

function fi_require_perm_page(string $perm): void {
  fi_require_admin_page();
  if (!fi_admin_can($perm)) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>عدم دسترسی | Fastilie</title><body style="font-family:sans-serif;padding:40px;text-align:center"><h1>دسترسی غیرمجاز (403)</h1><p>نقش کاربری شما اجازه مشاهده این بخش را ندارد.</p><a href="/admin/">بازگشت به پنل</a></body></html>';
    exit;
  }
}

function fi_rbac_atomic_write(string $path, array $data): bool {
  $dir = dirname($path);
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
    return false;
  }
  $tmp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
  $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
  if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false) {
    return false;
  }
  @chmod($tmp, 0600);
  if (!@rename($tmp, $path)) {
    @unlink($tmp);
    return false;
  }
  return true;
}

/** Idempotently import any admins created in JSON mode (storage/admins.json) into SQL fi_admins so they never vanish on JSON->SQL switch. */
function fi_rbac_sync_json_admins_to_sql(PDO $pdo, string $root = FASTILIE_ROOT): int {
  $jp = fi_rbac_admins_json_path($root);
  if (!is_file($jp) || !is_readable($jp)) return 0;
  $list = json_decode((string)@file_get_contents($jp), true);
  if (!is_array($list) || empty($list)) return 0;
  $t = fi_db_table('admins', $root);
  $imported = 0;
  try {
    $existingStmt = $pdo->query("SELECT username FROM {$t}");
    $existingUsers = [];
    if ($existingStmt) {
      foreach ($existingStmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $eu) {
        $existingUsers[strtolower((string)$eu)] = true;
      }
    }
    $ins = $pdo->prepare("INSERT INTO {$t} (username, email, name, password_hash, role, status, last_login_at, created_at, updated_at)
      VALUES (:u, :e, :n, :h, :r, :s, :ll, :c, :up)");
    $now = gmdate('c');
    foreach ($list as $row) {
      if (!is_array($row)) continue;
      $u = strtolower(trim((string)($row['username'] ?? '')));
      $hash = (string)($row['password_hash'] ?? '');
      if ($u === '' || $u === 'owner' || $hash === '' || isset($existingUsers[$u])) continue;
      $role = in_array((string)($row['role'] ?? 'editor'), ['admin', 'shop_manager', 'editor'], true)
        ? (string)$row['role'] : 'editor';
      $status = in_array((string)($row['status'] ?? 'active'), ['active', 'disabled'], true)
        ? (string)$row['status'] : 'active';
      try {
        $ins->execute([
          ':u' => $u,
          ':e' => (string)($row['email'] ?? ''),
          ':n' => (string)($row['name'] ?? $u),
          ':h' => $hash,
          ':r' => $role,
          ':s' => $status,
          ':ll' => $row['last_login_at'] ?? null,
          ':c' => (string)($row['created_at'] ?? $now),
          ':up' => (string)($row['updated_at'] ?? $now),
        ]);
        $existingUsers[$u] = true;
        $imported++;
      } catch (Throwable $e) {
        // Ignore duplicate race
      }
    }
  } catch (Throwable $e) {}
  return $imported;
}

function fi_rbac_ensure_sql_ready(string $root = FASTILIE_ROOT): ?PDO {
  if (!fi_db_is_sql($root)) return null;
  $pdo = fi_db($root);
  if ($pdo === null) return null;
  // Ensure core tables exist
  $tAdmins = fi_db_table('admins', $root);
  try {
    $pdo->query("SELECT 1 FROM {$tAdmins} LIMIT 1");
  } catch (Throwable $e) {
    fi_db_migrate($root);
  }
  static $syncedRoots = [];
  $rk = rtrim($root, '/');
  if (!isset($syncedRoots[$rk])) {
    $syncedRoots[$rk] = true;
    fi_rbac_sync_json_admins_to_sql($pdo, $root);
  }
  return $pdo;
}

/** List all staff admin accounts (excluding password hashes). */
function fi_rbac_list_admins(string $root = FASTILIE_ROOT): array {
  $pdo = fi_rbac_ensure_sql_ready($root);
  if ($pdo !== null) {
    $t = fi_db_table('admins', $root);
    $rows = $pdo->query("SELECT id, username, email, name, role, status, last_login_at, created_at, updated_at FROM {$t} ORDER BY id DESC")->fetchAll();
    return is_array($rows) ? $rows : [];
  }
  $d = json_decode((string)@file_get_contents(fi_rbac_admins_json_path($root)), true);
  if (!is_array($d)) return [];
  $out = [];
  foreach ($d as $row) {
    if (!is_array($row)) continue;
    unset($row['password_hash']);
    $out[] = $row;
  }
  return $out;
}

/** Find a staff admin record (including password_hash) by username. */
function fi_rbac_find_by_username(string $username, string $root = FASTILIE_ROOT): ?array {
  $u = strtolower(trim($username));
  if ($u === '') return null;
  $pdo = fi_rbac_ensure_sql_ready($root);
  if ($pdo !== null) {
    $t = fi_db_table('admins', $root);
    $st = $pdo->prepare("SELECT * FROM {$t} WHERE username = :u LIMIT 1");
    $st->execute([':u' => $u]);
    $row = $st->fetch();
    return is_array($row) ? $row : null;
  }
  $d = json_decode((string)@file_get_contents(fi_rbac_admins_json_path($root)), true);
  if (!is_array($d)) return null;
  foreach ($d as $row) {
    if (is_array($row) && strtolower((string)($row['username'] ?? '')) === $u) {
      return $row;
    }
  }
  return null;
}

/**
 * Authenticate either the primary owner (storage/admin.json, username empty or 'owner'/'admin')
 * or a staff admin account (username + password).
 */
function fi_rbac_authenticate(string $username, string $password, string $root = FASTILIE_ROOT): ?array {
  $u = strtolower(trim($username));
  $adminFile = rtrim($root, '/') . '/storage/admin.json';
  $ownerData = is_file($adminFile) ? json_decode((string)@file_get_contents($adminFile), true) : null;
  $ownerHash = is_array($ownerData) ? (string)($ownerData['password_hash'] ?? '') : '';

  // 1. Owner login (saved owner username, or legacy 'owner'/empty for backwards compatibility)
  $ownerUser = strtolower(trim((string)($ownerData['username'] ?? 'owner'))) ?: 'owner';
  if ($u === '' || $u === 'owner' || $u === $ownerUser) {
    if ($ownerHash !== '' && password_verify($password, $ownerHash)) {
      return ['id' => 'owner', 'username' => $ownerUser, 'name' => 'مالک سایت', 'role' => 'owner', 'status' => 'active'];
    }
    return null;
  }

  // 2. Staff account login
  $staff = fi_rbac_find_by_username($u, $root);
  if ($staff !== null) {
    if (($staff['status'] ?? 'active') !== 'active') {
      return null;
    }
    $hash = (string)($staff['password_hash'] ?? '');
    if ($hash !== '' && password_verify($password, $hash)) {
      // Update last_login_at
      $now = gmdate('c');
      $pdo = fi_rbac_ensure_sql_ready($root);
      if ($pdo !== null) {
        $t = fi_db_table('admins', $root);
        $st = $pdo->prepare("UPDATE {$t} SET last_login_at = :ts WHERE id = :id");
        $st->execute([':ts' => $now, ':id' => $staff['id']]);
      } else {
        fi_with_lock('admins_json', static function () use ($u, $now, $root): void {
          $p = fi_rbac_admins_json_path($root);
          $list = json_decode((string)@file_get_contents($p), true);
          if (!is_array($list)) return;
          foreach ($list as &$row) {
            if (strtolower((string)($row['username'] ?? '')) === $u) {
              $row['last_login_at'] = $now;
              break;
            }
          }
          unset($row);
          fi_rbac_atomic_write($p, $list);
        }, $root);
      }
      unset($staff['password_hash']);
      $cpMap = fi_rbac_read_custom_perms_map($root);
      if (isset($cpMap[$u]) && is_array($cpMap[$u])) {
        $staff['perms'] = $cpMap[$u];
      }
      return $staff;
    }
    return null;
  }

  // Fallback: if user typed 'admin' and no staff named 'admin' exists, check owner hash
  if ($u === 'admin' && $ownerHash !== '' && password_verify($password, $ownerHash)) {
    return ['id' => 'owner', 'username' => 'owner', 'name' => 'مالک سایت', 'role' => 'owner', 'status' => 'active'];
  }

  return null;
}

function fi_rbac_create_admin(array $input, string $root = FASTILIE_ROOT): array {
  $username = fi_rbac_normalize_username((string)($input['username'] ?? ''));
  if ($username === null) {
    return ['ok' => false, 'error' => 'invalid_username', 'message' => 'نام کاربری نامعتبر است (۳ تا ۳۲ کاراکتر انگلیسی کوچک، شروع با حرف).'];
  }
  $role = strtolower(trim((string)($input['role'] ?? 'editor')));
  if (!in_array($role, ['admin', 'shop_manager', 'editor', 'seo'], true)) {
    return ['ok' => false, 'error' => 'invalid_role', 'message' => 'نقش انتخاب‌شده معتبر نیست.'];
  }
  $password = (string)($input['password'] ?? '');
  if (!fi_rbac_strong_password($password)) {
    return ['ok' => false, 'error' => 'weak_password', 'message' => 'رمز عبور باید حداقل ۸ کاراکتر شامل حروف بزرگ، کوچک، عدد و نماد باشد.'];
  }
  $email = trim((string)($input['email'] ?? ''));
  if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'invalid_email', 'message' => 'نشانی ایمیل نامعتبر است.'];
  }
  $name = mb_substr(trim((string)($input['name'] ?? $username)), 0, 100);
  $hash = password_hash($password, PASSWORD_DEFAULT);
  $now = gmdate('c');

  $pdo = fi_rbac_ensure_sql_ready($root);
  if ($pdo !== null) {
    $t = fi_db_table('admins', $root);
    try {
      $st = $pdo->prepare("INSERT INTO {$t} (username, email, name, password_hash, role, status, created_at, updated_at) VALUES (:u, :e, :n, :h, :r, 'active', :c, :up)");
      $st->execute([':u' => $username, ':e' => $email, ':n' => $name, ':h' => $hash, ':r' => $role, ':c' => $now, ':up' => $now]);
      $id = (string)$pdo->lastInsertId();
    } catch (Throwable $e) {
      return ['ok' => false, 'error' => 'duplicate_username', 'message' => 'این نام کاربری قبلاً ثبت شده است.'];
    }
    $customPerms = array_key_exists('perms', $input) ? fi_rbac_sanitize_perms($input['perms'], $root) : null;
    if ($customPerms !== null) { fi_rbac_save_custom_perms($username, $customPerms, $root); }
    fi_audit_log('admin_created', $username, ['role' => $role, 'custom_perms' => $customPerms !== null], $root);
    return ['ok' => true, 'admin' => ['id' => $id, 'username' => $username, 'email' => $email, 'name' => $name, 'role' => $role, 'status' => 'active', 'perms' => $customPerms ?? (FASTILIE_ROLES[$role] ?? [])], 'message' => 'حساب مدیر جدید ساخته شد.'];
  }

  return (array)fi_with_lock('admins_json', static function () use ($username, $email, $name, $hash, $role, $now, $root, $input): array {
    $p = fi_rbac_admins_json_path($root);
    $list = json_decode((string)@file_get_contents($p), true);
    if (!is_array($list)) $list = [];
    foreach ($list as $row) {
      if (strtolower((string)($row['username'] ?? '')) === $username) {
        return ['ok' => false, 'error' => 'duplicate_username', 'message' => 'این نام کاربری قبلاً ثبت شده است.'];
      }
    }
    $rec = [
      'id' => 'adm_' . bin2hex(random_bytes(6)),
      'username' => $username,
      'email' => $email,
      'name' => $name,
      'password_hash' => $hash,
      'role' => $role,
      'status' => 'active',
      'last_login_at' => null,
      'created_at' => $now,
      'updated_at' => $now,
    ];
    $list[] = $rec;
    if (!fi_rbac_atomic_write($p, $list)) {
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره مدیر جدید ناموفق بود.'];
    }
    unset($rec['password_hash']);
    $customPerms = array_key_exists('perms', $input) ? fi_rbac_sanitize_perms($input['perms'], $root) : null;
    if ($customPerms !== null) {
      fi_rbac_save_custom_perms($username, $customPerms, $root);
      $rec['perms'] = $customPerms;
    }
    fi_audit_log('admin_created', $username, ['role' => $role, 'custom_perms' => $customPerms !== null], $root);
    return ['ok' => true, 'admin' => $rec, 'message' => 'حساب مدیر جدید ساخته شد.'];
  }, $root);
}

function fi_rbac_update_admin(string $targetUsername, array $input, string $root = FASTILIE_ROOT): array {
  $u = strtolower(trim($targetUsername));
  if ($u === '' || $u === 'owner') {
    return ['ok' => false, 'error' => 'protected_account', 'message' => 'حساب مالک سایت از این بخش قابل تغییر نیست.'];
  }
  $role = isset($input['role']) ? strtolower(trim((string)$input['role'])) : null;
  if ($role !== null && !in_array($role, ['admin', 'shop_manager', 'editor', 'seo'], true)) {
    return ['ok' => false, 'error' => 'invalid_role', 'message' => 'نقش انتخاب‌شده معتبر نیست.'];
  }
  $status = isset($input['status']) ? strtolower(trim((string)$input['status'])) : null;
  if ($status !== null && !in_array($status, ['active', 'disabled'], true)) {
    return ['ok' => false, 'error' => 'invalid_status', 'message' => 'وضعیت حساب نامعتبر است.'];
  }
  $newPass = (string)($input['password'] ?? '');
  if ($newPass !== '' && !fi_rbac_strong_password($newPass)) {
    return ['ok' => false, 'error' => 'weak_password', 'message' => 'رمز عبور جدید شرایط امنیتی را ندارد.'];
  }

  $now = gmdate('c');
  $pdo = fi_rbac_ensure_sql_ready($root);
  if ($pdo !== null) {
    $t = fi_db_table('admins', $root);
    $existing = fi_rbac_find_by_username($u, $root);
    if ($existing === null) {
      return ['ok' => false, 'error' => 'not_found', 'message' => 'حساب مدیر پیدا نشد.'];
    }
    $sets = ['updated_at = :up'];
    $params = [':up' => $now, ':u' => $u];
    if ($role !== null) { $sets[] = 'role = :r'; $params[':r'] = $role; }
    if ($status !== null) { $sets[] = 'status = :s'; $params[':s'] = $status; }
    if ($newPass !== '') { $sets[] = 'password_hash = :h'; $params[':h'] = password_hash($newPass, PASSWORD_DEFAULT); }
    if (isset($input['name'])) { $sets[] = 'name = :n'; $params[':n'] = mb_substr(trim((string)$input['name']), 0, 100); }
    $st = $pdo->prepare("UPDATE {$t} SET " . implode(', ', $sets) . " WHERE username = :u");
    $st->execute($params);
    if (array_key_exists('perms', $input)) {
      $cp = fi_rbac_sanitize_perms($input['perms'], $root);
      fi_rbac_save_custom_perms($u, $cp, $root);
    }
    fi_audit_log('admin_updated', $u, array_filter(['role' => $role, 'status' => $status, 'password_changed' => $newPass !== '', 'perms_updated' => array_key_exists('perms', $input)]), $root);
    return ['ok' => true, 'message' => 'اطلاعات مدیر به‌روزرسانی شد.'];
  }

  return (array)fi_with_lock('admins_json', static function () use ($u, $role, $status, $newPass, $input, $now, $root): array {
    $p = fi_rbac_admins_json_path($root);
    $list = json_decode((string)@file_get_contents($p), true);
    if (!is_array($list)) return ['ok' => false, 'error' => 'not_found', 'message' => 'حساب مدیر پیدا نشد.'];
    $found = false;
    foreach ($list as &$row) {
      if (strtolower((string)($row['username'] ?? '')) === $u) {
        if ($role !== null) $row['role'] = $role;
        if ($status !== null) $row['status'] = $status;
        if ($newPass !== '') $row['password_hash'] = password_hash($newPass, PASSWORD_DEFAULT);
        if (isset($input['name'])) $row['name'] = mb_substr(trim((string)$input['name']), 0, 100);
        $row['updated_at'] = $now;
        $found = true;
        break;
      }
    }
    unset($row);
    if (!$found) return ['ok' => false, 'error' => 'not_found', 'message' => 'حساب مدیر پیدا نشد.'];
    if (!fi_rbac_atomic_write($p, $list)) {
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'به‌روزرسانی ناموفق بود.'];
    }
    if (array_key_exists('perms', $input)) {
      $cp = fi_rbac_sanitize_perms($input['perms'], $root);
      fi_rbac_save_custom_perms($u, $cp, $root);
    }
    fi_audit_log('admin_updated', $u, array_filter(['role' => $role, 'status' => $status, 'password_changed' => $newPass !== '', 'perms_updated' => array_key_exists('perms', $input)]), $root);
    return ['ok' => true, 'message' => 'اطلاعات مدیر به‌روزرسانی شد.'];
  }, $root);
}

function fi_rbac_delete_admin(string $targetUsername, string $root = FASTILIE_ROOT): array {
  $u = strtolower(trim($targetUsername));
  if ($u === '' || $u === 'owner') {
    return ['ok' => false, 'error' => 'protected_account', 'message' => 'حساب مالک سایت قابل حذف نیست.'];
  }
  if ($u === strtolower(fi_admin_username())) {
    return ['ok' => false, 'error' => 'cannot_delete_self', 'message' => 'نمی‌توانید حساب کاربری فعال خودتان را حذف کنید.'];
  }
  $pdo = fi_rbac_ensure_sql_ready($root);
  if ($pdo !== null) {
    $t = fi_db_table('admins', $root);
    $st = $pdo->prepare("DELETE FROM {$t} WHERE username = :u");
    $st->execute([':u' => $u]);
    if ($st->rowCount() === 0) {
      return ['ok' => false, 'error' => 'not_found', 'message' => 'حساب مدیر پیدا نشد.'];
    }
    fi_audit_log('admin_deleted', $u, [], $root);
    return ['ok' => true, 'message' => 'حساب مدیر حذف شد.'];
  }

  return (array)fi_with_lock('admins_json', static function () use ($u, $root): array {
    $p = fi_rbac_admins_json_path($root);
    $list = json_decode((string)@file_get_contents($p), true);
    if (!is_array($list)) return ['ok' => false, 'error' => 'not_found', 'message' => 'حساب مدیر پیدا نشد.'];
    $next = array_values(array_filter($list, static fn($r) => strtolower((string)($r['username'] ?? '')) !== $u));
    if (count($next) === count($list)) {
      return ['ok' => false, 'error' => 'not_found', 'message' => 'حساب مدیر پیدا نشد.'];
    }
    if (!fi_rbac_atomic_write($p, $next)) {
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'حذف مدیر ناموفق بود.'];
    }
    fi_audit_log('admin_deleted', $u, [], $root);
    return ['ok' => true, 'message' => 'حساب مدیر حذف شد.'];
  }, $root);
}

/** Record an administrative security/audit event. */
function fi_audit_log(string $action, string $target = '', array $detail = [], string $root = FASTILIE_ROOT): void {
  $actorId = (string)($_SESSION['fi_admin_id'] ?? 'owner');
  $actorUser = (string)($_SESSION['fi_admin_username'] ?? 'owner');
  $ip = fi_client_ip($root);
  $ipHash = substr(hash('sha256', $ip), 0, 12);
  $now = gmdate('c');
  $detailJson = $detail ? (json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}') : '';

  $pdo = fi_rbac_ensure_sql_ready($root);
  if ($pdo !== null) {
    try {
      $t = fi_db_table('audit_logs', $root);
      $st = $pdo->prepare("INSERT INTO {$t} (admin_id, admin_username, action, target, detail_json, ip_hash, created_at) VALUES (:aid, :au, :act, :tgt, :det, :ip, :ts)");
      $st->execute([
        ':aid' => mb_substr($actorId, 0, 64),
        ':au' => mb_substr($actorUser, 0, 64),
        ':act' => mb_substr($action, 0, 80),
        ':tgt' => mb_substr($target, 0, 190),
        ':det' => mb_substr($detailJson, 0, 2000),
        ':ip' => $ipHash,
        ':ts' => $now,
      ]);
      return;
    } catch (Throwable $e) {
      // Fallback silently to JSON audit log so audit never breaks main operation
    }
  }

  fi_with_lock('audit_json', static function () use ($actorId, $actorUser, $action, $target, $detailJson, $ipHash, $now, $root): void {
    $p = fi_rbac_audit_json_path($root);
    $list = json_decode((string)@file_get_contents($p), true);
    if (!is_array($list)) $list = [];
    array_unshift($list, [
      'admin_id' => mb_substr($actorId, 0, 64),
      'admin_username' => mb_substr($actorUser, 0, 64),
      'action' => mb_substr($action, 0, 80),
      'target' => mb_substr($target, 0, 190),
      'detail_json' => mb_substr($detailJson, 0, 2000),
      'ip_hash' => $ipHash,
      'created_at' => $now,
    ]);
    if (count($list) > 1000) {
      $list = array_slice($list, 0, 1000);
    }
    fi_rbac_atomic_write($p, $list);
  }, $root);
}

function fi_audit_list(int $limit = 50, string $root = FASTILIE_ROOT): array {
  $limit = max(1, min(200, $limit));
  $pdo = fi_rbac_ensure_sql_ready($root);
  if ($pdo !== null) {
    $t = fi_db_table('audit_logs', $root);
    $st = $pdo->prepare("SELECT id, admin_username, action, target, detail_json, ip_hash, created_at FROM {$t} ORDER BY id DESC LIMIT :lim");
    $st->bindValue(':lim', $limit, PDO::PARAM_INT);
    $st->execute();
    return $st->fetchAll() ?: [];
  }
  $list = json_decode((string)@file_get_contents(fi_rbac_audit_json_path($root)), true);
  return is_array($list) ? array_slice($list, 0, $limit) : [];
}
