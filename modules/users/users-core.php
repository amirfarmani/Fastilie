<?php
declare(strict_types=1);

const FASTILIE_MAX_AVATAR_BYTES = 4 * 1024 * 1024; // 4 MB
require_once __DIR__ . '/users-db.php';

function fi_users_dir(string $root = FASTILIE_ROOT): string {
  $dir = rtrim($root, '/') . '/storage/modules/users';
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
    throw new RuntimeException('Cannot create users storage directory');
  }
  return $dir;
}

function fi_users_read_json(string $path, array $default): array {
  $raw = @file_get_contents($path);
  if ($raw === false || $raw === '') {
    return $default;
  }
  $decoded = json_decode($raw, true);
  return is_array($decoded) ? $decoded : $default;
}

function fi_users_write_json(string $path, array $data): bool {
  $dir = dirname($path);
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
    return false;
  }
  $tmp = $path . '.' . bin2hex(random_bytes(5)) . '.tmp';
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

/** Normalize Persian/Arabic digits to ASCII and canonicalize Iranian mobile numbers to 09XXXXXXXXX. */
function fi_users_normalize_mobile(string $raw): string {
  $map = [
    '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
    '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
    '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
  ];
  $v = strtr(trim($raw), $map);
  $v = preg_replace('/[\s\-().]+/', '', $v) ?? '';
  if ($v === '') {
    return '';
  }
  if (str_starts_with($v, '+98')) {
    $v = '0' . substr($v, 3);
  } elseif (str_starts_with($v, '0098')) {
    $v = '0' . substr($v, 4);
  } elseif (preg_match('/^98(9\d{9})$/', $v, $m)) {
    $v = '0' . $m[1];
  } elseif (preg_match('/^(9\d{9})$/', $v, $m)) {
    $v = '0' . $m[1];
  }
  return $v;
}

function fi_users_valid_mobile(string $norm): bool {
  return $norm !== '' && (bool)preg_match('/^(09\d{9}|\+\d{8,15})$/', $norm);
}

function fi_users_normalize_email(string $raw): string {
  return strtolower(trim($raw));
}

function fi_users_valid_email(string $norm): bool {
  return $norm !== '' && strlen($norm) <= 254 && filter_var($norm, FILTER_VALIDATE_EMAIL) !== false;
}

function fi_users_index_read(string $root = FASTILIE_ROOT): array {
  if (($rows = fi_users_sql_all($root)) !== null) return $rows;
  $data = fi_users_read_json(fi_users_dir($root) . '/index.json', ['users' => []]);
  return is_array($data['users'] ?? null) ? $data['users'] : [];
}

function fi_users_index_write(array $users, string $root = FASTILIE_ROOT): bool {
  if (fi_users_sql_pdo($root) !== null) return fi_users_sql_sync_index($users, $root);
  return fi_users_write_json(fi_users_dir($root) . '/index.json', ['users' => array_values($users)]);
}

function fi_users_profile_path(string $userId, string $root = FASTILIE_ROOT): string {
  return fi_users_dir($root) . '/profiles/' . basename($userId) . '.json';
}

function fi_users_profile_read(string $userId, string $root = FASTILIE_ROOT): array {
  $empty = ['id' => $userId, 'name' => '', 'email' => '', 'mobile' => '', 'bio' => '', 'avatar' => '', 'meta' => [], 'updated_at' => ''];
  if (fi_users_sql_pdo($root) !== null) {
    $row = fi_users_sql_find_by_id($userId, $root);
    return $row !== null ? fi_users_sql_row_to_profile($row) : $empty;
  }
  return fi_users_read_json(fi_users_profile_path($userId, $root), $empty);
}

function fi_users_profile_write(string $userId, array $profile, string $root = FASTILIE_ROOT): bool {
  if (fi_users_sql_pdo($root) !== null) return fi_users_sql_update_profile($userId, $profile, $root);
  return fi_users_write_json(fi_users_profile_path($userId, $root), $profile);
}

function fi_users_default_settings(): array {
  return [
    'email' => [
      'enabled' => false,
      'mode' => 'smtp', // smtp | php_mail
      'host' => '',
      'port' => 587,
      'encryption' => 'tls', // tls | ssl | none
      'username' => '',
      'password' => '',
      'from_email' => '',
      'from_name' => 'Fastilie',
    ],
    'sms' => [
      'enabled' => false,
      'provider' => 'custom', // kavenegar | ippanel | smsir | custom
      'api_key' => '',
      'sender' => '',
      'pattern' => '',
      'custom_url' => '',
      'custom_method' => 'POST',
      'custom_headers' => '',
      'custom_body' => '{"mobile":"{{mobile}}","code":"{{code}}"}',
    ],
    'reset_page_url' => '/reset-password/',
    'support_note' => 'بازیابی خودکار رمز عبور روی این سایت فعال نیست. لطفاً برای دریافت لینک تغییر رمز با پشتیبانی سایت تماس بگیرید.',
  ];
}

function fi_users_settings_read(string $root = FASTILIE_ROOT): array {
  $defaults = fi_users_default_settings();
  $saved = fi_users_read_json(fi_users_dir($root) . '/settings.json', []);
  $email = array_merge($defaults['email'], is_array($saved['email'] ?? null) ? $saved['email'] : []);
  $sms = array_merge($defaults['sms'], is_array($saved['sms'] ?? null) ? $saved['sms'] : []);
  return [
    'email' => $email,
    'sms' => $sms,
    'reset_page_url' => (string)($saved['reset_page_url'] ?? $defaults['reset_page_url']),
    'support_note' => (string)($saved['support_note'] ?? $defaults['support_note']),
  ];
}

function fi_users_settings_write(array $settings, string $root = FASTILIE_ROOT): bool {
  return fi_users_write_json(fi_users_dir($root) . '/settings.json', $settings);
}

function fi_users_recovery_channels(array $settings): array {
  $emailReady = !empty($settings['email']['enabled']) && (
    ($settings['email']['mode'] ?? 'smtp') === 'php_mail'
      ? (string)($settings['email']['from_email'] ?? '') !== ''
      : ((string)($settings['email']['host'] ?? '') !== '' && (string)($settings['email']['from_email'] ?? '') !== '')
  );
  $smsReady = !empty($settings['sms']['enabled']) && (
    ($settings['sms']['provider'] ?? 'custom') === 'custom'
      ? (string)($settings['sms']['custom_url'] ?? '') !== ''
      : (string)($settings['sms']['api_key'] ?? '') !== ''
  );
  return [
    'email' => $emailReady,
    'sms' => $smsReady,
    'any' => $emailReady || $smsReady,
  ];
}

/** Reject loopback, private, link-local, or reserved hosts to prevent SSRF. */
function fi_users_is_public_host(string $host): bool {
  $h = strtolower(trim($host, " \t\n\r\0\x0B[]"));
  if ($h === '' || $h === 'localhost' || str_ends_with($h, '.local') || str_ends_with($h, '.internal')) {
    return false;
  }
  if (filter_var($h, FILTER_VALIDATE_IP) !== false) {
    return filter_var($h, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
  }
  $ips = @gethostbynamel($h);
  if (!is_array($ips) || !$ips) {
    return false;
  }
  foreach ($ips as $ip) {
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
      return false;
    }
  }
  return true;
}

/** Simple IP-based rate limiter stored in storage/modules/users/rate-limits.json. */
function fi_users_rate_check(string $bucket, int $maxAttempts, int $windowSec, string $root = FASTILIE_ROOT, string $extraKey = ''): bool {
  return (bool)fi_with_lock('users_rate', static function () use ($bucket, $maxAttempts, $windowSec, $root, $extraKey): bool {
    $path = fi_users_dir($root) . '/rate-limits.json';
    $all = fi_users_read_json($path, []);
    $now = time();
    // Prune stale buckets older than 2 hours
    foreach ($all as $k => $vals) {
      if (!is_array($vals)) { unset($all[$k]); continue; }
      $fresh = array_values(array_filter($vals, fn($t) => is_int($t) && $t > $now - 7200));
      if ($fresh) $all[$k] = $fresh; else unset($all[$k]);
    }
    $ip = hash('sha256', fi_client_ip($root));
    $keys = [$bucket . ':ip:' . $ip];
    if ($extraKey !== '') {
      $keys[] = $bucket . ':id:' . hash('sha256', strtolower(trim($extraKey)));
    }
    foreach ($keys as $key) {
      $recent = array_values(array_filter($all[$key] ?? [], fn($t) => is_int($t) && $t > $now - $windowSec));
      if (count($recent) >= $maxAttempts) {
        return false;
      }
      $recent[] = $now;
      $all[$key] = $recent;
    }
    fi_users_write_json($path, $all);
    return true;
  }, $root);
}

function fi_users_user_csrf(): string {
  fi_start_session();
  if (empty($_SESSION['fi_user_csrf'])) {
    $_SESSION['fi_user_csrf'] = bin2hex(random_bytes(32));
  }
  return (string)$_SESSION['fi_user_csrf'];
}

function fi_users_verify_user_csrf(): bool {
  fi_start_session();
  $token = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
  $expected = (string)($_SESSION['fi_user_csrf'] ?? '');
  return $token !== '' && $expected !== '' && hash_equals($expected, $token);
}

function fi_users_current_id(): ?string {
  fi_start_session();
  $id = $_SESSION['fi_user_id'] ?? null;
  return is_string($id) && preg_match('/^usr_[a-f0-9]{16}$/', $id) ? $id : null;
}

function fi_users_find_by_identifier(string $identifier, string $root = FASTILIE_ROOT): ?array {
  $email = fi_users_normalize_email($identifier);
  $mobile = fi_users_normalize_mobile($identifier);
  if (fi_users_sql_pdo($root) !== null) return fi_users_sql_find_by_identifier($email, $mobile, $root);
  foreach (fi_users_index_read($root) as $u) {
    if (!is_array($u)) continue;
    if ($email !== '' && fi_users_valid_email($email) && ($u['email'] ?? '') === $email) return $u;
    if ($mobile !== '' && fi_users_valid_mobile($mobile) && ($u['mobile'] ?? '') === $mobile) return $u;
  }
  return null;
}

function fi_users_find_by_id(string $userId, string $root = FASTILIE_ROOT): ?array {
  if (fi_users_sql_pdo($root) !== null) {
    $row = fi_users_sql_find_by_id($userId, $root);
    return $row !== null ? fi_users_sql_row_to_index($row) : null;
  }
  foreach (fi_users_index_read($root) as $u) {
    if (is_array($u) && (string)($u['id'] ?? '') === $userId) return $u;
  }
  return null;
}

/** Register a new user with email and/or mobile + password. */
function fi_users_register(array $input, string $root = FASTILIE_ROOT): array {
  return fi_with_lock('users_index', static fn() => fi_users_register_locked($input, $root), $root);
}
function fi_users_register_locked(array $input, string $root = FASTILIE_ROOT): array {
  $name = trim((string)($input['name'] ?? ''));
  $email = fi_users_normalize_email((string)($input['email'] ?? ''));
  $mobile = fi_users_normalize_mobile((string)($input['mobile'] ?? ''));
  $password = (string)($input['password'] ?? '');

  if ($name === '' || mb_strlen($name) > 120) {
    return ['ok' => false, 'error' => 'invalid_name', 'message' => 'نام و نام خانوادگی معتبر وارد کنید.'];
  }
  if ($email === '' && $mobile === '') {
    return ['ok' => false, 'error' => 'contact_required', 'message' => 'حداقل یکی از فیلدهای ایمیل یا شماره موبایل الزامی است.'];
  }
  if ($email !== '' && !fi_users_valid_email($email)) {
    return ['ok' => false, 'error' => 'invalid_email', 'message' => 'آدرس ایمیل معتبر نیست.'];
  }
  if ($mobile !== '' && !fi_users_valid_mobile($mobile)) {
    return ['ok' => false, 'error' => 'invalid_mobile', 'message' => 'شماره موبایل معتبر نیست (مثلاً 09123456789).'];
  }
  if (strlen($password) < 8 || strlen($password) > 128) {
    return ['ok' => false, 'error' => 'weak_password', 'message' => 'رمز عبور باید حداقل ۸ کاراکتر باشد.'];
  }

  $isSql = fi_users_sql_pdo($root) !== null;
  $users = [];
  if ($isSql) {
    $dup = fi_users_sql_conflict($email, $mobile, '', $root);
    if ($dup === 'duplicate_email') return ['ok' => false, 'error' => 'duplicate_email', 'message' => 'این ایمیل قبلاً ثبت‌نام شده است.'];
    if ($dup === 'duplicate_mobile') return ['ok' => false, 'error' => 'duplicate_mobile', 'message' => 'این شماره موبایل قبلاً ثبت‌نام شده است.'];
  } else {
    $users = fi_users_index_read($root);
    foreach ($users as $u) {
      if ($email !== '' && ($u['email'] ?? '') === $email) return ['ok' => false, 'error' => 'duplicate_email', 'message' => 'این ایمیل قبلاً ثبت‌نام شده است.'];
      if ($mobile !== '' && ($u['mobile'] ?? '') === $mobile) return ['ok' => false, 'error' => 'duplicate_mobile', 'message' => 'این شماره موبایل قبلاً ثبت‌نام شده است.'];
    }
  }

  $userId = 'usr_' . bin2hex(random_bytes(8));
  $now = gmdate('c');
  $record = [
    'id' => $userId, 'email' => $email, 'mobile' => $mobile,
    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
    'status' => 'active', 'created_at' => $now, 'last_login_at' => $now,
  ];
  $profile = [
    'id' => $userId, 'name' => $name, 'email' => $email, 'mobile' => $mobile,
    'bio' => mb_substr(trim((string)($input['bio'] ?? '')), 0, 1000),
    'avatar' => '', 'meta' => fi_users_sanitize_meta($input['meta'] ?? []),
    'created_at' => $now, 'updated_at' => $now,
  ];

  if ($isSql) {
    if (!fi_users_sql_insert($record, $profile, $root)) {
      return ['ok' => false, 'error' => 'storage_write_failed', 'message' => 'ذخیره حساب کاربری ناموفق بود.'];
    }
  } else {
    $users[] = $record;
    if (!fi_users_profile_write($userId, $profile, $root) || !fi_users_index_write($users, $root)) {
      @unlink(fi_users_profile_path($userId, $root));
      return ['ok' => false, 'error' => 'storage_write_failed', 'message' => 'ذخیره حساب کاربری ناموفق بود.'];
    }
  }

  return ['ok' => true, 'message' => 'ثبت‌نام با موفقیت انجام شد.', 'user' => $profile];
}

function fi_users_sanitize_meta($rawMeta): array {
  if (!is_array($rawMeta)) {
    return [];
  }
  $clean = [];
  foreach ($rawMeta as $k => $v) {
    if (count($clean) >= 20) break;
    if (!is_string($k) || !preg_match('/^[a-zA-Z0-9_-]{1,40}$/', $k)) continue;
    if (is_scalar($v)) {
      $clean[$k] = mb_substr(trim((string)$v), 0, 500);
    }
  }
  return $clean;
}

/** Verify credentials by email OR mobile + password. */
function fi_users_authenticate(string $identifier, string $password, string $root = FASTILIE_ROOT): array {
  $identifier = trim($identifier);
  if ($identifier === '' || $password === '') {
    return ['ok' => false, 'error' => 'invalid_credentials', 'message' => 'ایمیل/موبایل و رمز عبور را وارد کنید.'];
  }
  $user = fi_users_find_by_identifier($identifier, $root);
  if ($user === null || !password_verify($password, (string)($user['password_hash'] ?? ''))) {
    return ['ok' => false, 'error' => 'invalid_credentials', 'message' => 'اطلاعات ورود صحیح نیست.'];
  }
  if (($user['status'] ?? 'active') !== 'active') {
    return ['ok' => false, 'error' => 'account_disabled', 'message' => 'حساب کاربری شما غیرفعال شده است.'];
  }

  // Update last_login_at
  if (fi_users_sql_pdo($root) !== null) {
    fi_users_sql_update_last_login((string)$user['id'], gmdate('c'), $root);
  } else {
    $users = fi_users_index_read($root);
    foreach ($users as &$u) {
      if (($u['id'] ?? '') === $user['id']) { $u['last_login_at'] = gmdate('c'); break; }
    }
    unset($u);
    fi_users_index_write($users, $root);
  }

  $profile = fi_users_profile_read((string)$user['id'], $root);
  return ['ok' => true, 'message' => 'ورود با موفقیت انجام شد.', 'user' => $profile];
}

/** Update complete user profile (name, email, mobile, bio, meta). */
function fi_users_update_profile(string $userId, array $input, string $root = FASTILIE_ROOT): array {
  return fi_with_lock('users_index', static fn() => fi_users_update_profile_locked($userId, $input, $root), $root);
}
function fi_users_update_profile_locked(string $userId, array $input, string $root = FASTILIE_ROOT): array {
  $isSql = fi_users_sql_pdo($root) !== null;
  $users = []; $idx = null; $curRec = null;
  if ($isSql) {
    $row = fi_users_sql_find_by_id($userId, $root);
    if ($row === null) return ['ok' => false, 'error' => 'user_not_found', 'message' => 'کاربر پیدا نشد.'];
    $curRec = fi_users_sql_row_to_index($row);
    $profile = fi_users_sql_row_to_profile($row);
  } else {
    $users = fi_users_index_read($root);
    foreach ($users as $i => $u) { if (($u['id'] ?? '') === $userId) { $idx = $i; break; } }
    if ($idx === null) return ['ok' => false, 'error' => 'user_not_found', 'message' => 'کاربر پیدا نشد.'];
    $curRec = $users[$idx];
    $profile = fi_users_profile_read($userId, $root);
  }

  $name = array_key_exists('name', $input) ? trim((string)$input['name']) : (string)$profile['name'];
  $email = array_key_exists('email', $input) ? fi_users_normalize_email((string)$input['email']) : (string)$curRec['email'];
  $mobile = array_key_exists('mobile', $input) ? fi_users_normalize_mobile((string)$input['mobile']) : (string)$curRec['mobile'];
  $bio = array_key_exists('bio', $input) ? mb_substr(trim((string)$input['bio']), 0, 1000) : (string)($profile['bio'] ?? '');

  if ($name === '' || mb_strlen($name) > 120) return ['ok' => false, 'error' => 'invalid_name', 'message' => 'نام معتبر نیست.'];
  if ($email === '' && $mobile === '') return ['ok' => false, 'error' => 'contact_required', 'message' => 'حداقل ایمیل یا شماره موبایل باید ثبت شده باشد.'];
  if ($email !== '' && !fi_users_valid_email($email)) return ['ok' => false, 'error' => 'invalid_email', 'message' => 'ایمیل معتبر نیست.'];
  if ($mobile !== '' && !fi_users_valid_mobile($mobile)) return ['ok' => false, 'error' => 'invalid_mobile', 'message' => 'شماره موبایل معتبر نیست.'];

  if ($isSql) {
    $dup = fi_users_sql_conflict($email, $mobile, $userId, $root);
    if ($dup === 'duplicate_email') return ['ok' => false, 'error' => 'duplicate_email', 'message' => 'این ایمیل متعلق به کاربر دیگری است.'];
    if ($dup === 'duplicate_mobile') return ['ok' => false, 'error' => 'duplicate_mobile', 'message' => 'این شماره موبایل متعلق به کاربر دیگری است.'];
  } else {
    foreach ($users as $i => $u) {
      if ($i === $idx) continue;
      if ($email !== '' && ($u['email'] ?? '') === $email) return ['ok' => false, 'error' => 'duplicate_email', 'message' => 'این ایمیل متعلق به کاربر دیگری است.'];
      if ($mobile !== '' && ($u['mobile'] ?? '') === $mobile) return ['ok' => false, 'error' => 'duplicate_mobile', 'message' => 'این شماره موبایل متعلق به کاربر دیگری است.'];
    }
  }

  $meta = is_array($profile['meta'] ?? null) ? $profile['meta'] : [];
  if (array_key_exists('meta', $input) && is_array($input['meta'])) {
    $meta = array_merge($meta, fi_users_sanitize_meta($input['meta']));
  }
  $profile['name'] = $name; $profile['email'] = $email; $profile['mobile'] = $mobile;
  $profile['bio'] = $bio; $profile['meta'] = $meta; $profile['updated_at'] = gmdate('c');

  if ($isSql) {
    if (!fi_users_sql_update_profile($userId, $profile, $root)) {
      return ['ok' => false, 'error' => 'storage_write_failed', 'message' => 'ذخیره پروفایل ناموفق بود.'];
    }
  } else {
    $users[$idx]['email'] = $email; $users[$idx]['mobile'] = $mobile;
    if (!fi_users_profile_write($userId, $profile, $root) || !fi_users_index_write($users, $root)) {
      return ['ok' => false, 'error' => 'storage_write_failed', 'message' => 'ذخیره پروفایل ناموفق بود.'];
    }
  }
  return ['ok' => true, 'message' => 'پروفایل با موفقیت به‌روزرسانی شد.', 'user' => $profile];
}

/** Change password after verifying current password. */
function fi_users_change_password(string $userId, string $currentPassword, string $newPassword, string $root = FASTILIE_ROOT): array {
  if (strlen($newPassword) < 8 || strlen($newPassword) > 128) {
    return ['ok' => false, 'error' => 'weak_password', 'message' => 'رمز عبور جدید باید حداقل ۸ کاراکتر باشد.'];
  }
  if (fi_users_sql_pdo($root) !== null) {
    $row = fi_users_sql_find_by_id($userId, $root);
    if ($row === null) return ['ok' => false, 'error' => 'user_not_found', 'message' => 'کاربر پیدا نشد.'];
    if (!password_verify($currentPassword, (string)($row['password_hash'] ?? ''))) {
      return ['ok' => false, 'error' => 'wrong_current_password', 'message' => 'رمز عبور فعلی صحیح نیست.'];
    }
    if (!fi_users_sql_update_password($userId, password_hash($newPassword, PASSWORD_DEFAULT), $root)) {
      return ['ok' => false, 'error' => 'storage_write_failed', 'message' => 'ذخیره رمز عبور جدید ناموفق بود.'];
    }
    return ['ok' => true, 'message' => 'رمز عبور با موفقیت تغییر کرد.'];
  }
  $users = fi_users_index_read($root);
  foreach ($users as &$u) {
    if (($u['id'] ?? '') === $userId) {
      if (!password_verify($currentPassword, (string)($u['password_hash'] ?? ''))) {
        return ['ok' => false, 'error' => 'wrong_current_password', 'message' => 'رمز عبور فعلی صحیح نیست.'];
      }
      $u['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
      if (!fi_users_index_write($users, $root)) {
        return ['ok' => false, 'error' => 'storage_write_failed', 'message' => 'ذخیره رمز عبور جدید ناموفق بود.'];
      }
      return ['ok' => true, 'message' => 'رمز عبور با موفقیت تغییر کرد.'];
    }
  }
  unset($u);
  return ['ok' => false, 'error' => 'user_not_found', 'message' => 'کاربر پیدا نشد.'];
}

require_once __DIR__ . '/recovery-otp.php';
require_once __DIR__ . '/otp-login.php';
