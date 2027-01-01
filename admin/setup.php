<?php
declare(strict_types=1);

require dirname(__DIR__) . '/core.php';
require_once __DIR__ . '/layout.php';
fi_start_session();
fi_admin_send_security_headers();

$root = dirname(__DIR__);
$storage = $root . '/storage';
$adminFile = $storage . '/admin.json';
$tokenFile = $storage . '/setup-token.txt';
$error = '';

if (!is_dir($storage) && !@mkdir($storage, 0750, true) && !is_dir($storage)) {
  http_response_code(500);
  exit('Fastilie cannot create the storage directory. Check hosting file permissions.');
}
if (!is_writable($storage)) {
  http_response_code(500);
  exit('Fastilie storage directory is not writable. Fix its permissions in cPanel and reload this page.');
}

if (is_file($adminFile)) {
  $existing = json_decode((string) @file_get_contents($adminFile), true);
  $hash = is_array($existing) ? (string) ($existing['password_hash'] ?? '') : '';
  $hashInfo = $hash !== '' ? password_get_info($hash) : ['algoName' => 'unknown'];
  if (($hashInfo['algoName'] ?? 'unknown') !== 'unknown') {
    header('Location: /admin/', true, 302);
    exit;
  }
  $backup = $adminFile . '.invalid-' . gmdate('Ymd-His');
  if (!@rename($adminFile, $backup)) {
    http_response_code(500);
    exit('The existing administrator file is incomplete and could not be moved aside. Check storage permissions.');
  }
}

if (!is_file($tokenFile)) {
  $freshToken = bin2hex(random_bytes(24));
  if (@file_put_contents($tokenFile, $freshToken, LOCK_EX) === false) {
    http_response_code(500);
    exit('Cannot create setup token. Check storage permissions.');
  }
  @chmod($tokenFile, 0600);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $token = trim((string) ($_POST['token'] ?? ''));
  $saved = trim((string) @file_get_contents($tokenFile));
  $password = (string) ($_POST['password'] ?? '');
  $confirm = (string) ($_POST['confirm'] ?? '');
  $dbDriver = strtolower(trim((string) ($_POST['storage_driver'] ?? 'json')));
  if (!in_array($dbDriver, ['json', 'sqlite', 'mysql'], true)) {
    $dbDriver = 'json';
  }
  $dbInput = [
    'driver' => $dbDriver,
    'host' => trim((string) ($_POST['db_host'] ?? '127.0.0.1')),
    'port' => (int) ($_POST['db_port'] ?? 3306),
    'database' => trim((string) ($_POST['db_name'] ?? '')),
    'username' => trim((string) ($_POST['db_user'] ?? '')),
    'password' => (string) ($_POST['db_pass'] ?? ''),
    'prefix' => trim((string) ($_POST['db_prefix'] ?? 'fi_')),
  ];

  if ($saved === '' || !hash_equals($saved, $token)) {
    $error = 'کلید راه‌اندازی معتبر نیست. مقدار فایل storage/setup-token.txt را دقیقاً وارد کن.';
  } elseif (
    strlen($password) < 8 ||
    !preg_match('/[A-Z]/', $password) ||
    !preg_match('/[a-z]/', $password) ||
    !preg_match('/\d/', $password) ||
    !preg_match('/[^A-Za-z0-9]/', $password)
  ) {
    $error = 'رمز عبور شرایط امنیتی لازم را ندارد. همه موارد نمایش‌داده‌شده را رعایت کن.';
  } elseif ($password !== $confirm) {
    $error = 'تکرار رمز عبور با رمز اصلی یکسان نیست.';
  } else {
    $dbRes = function_exists('fi_db_config_save') ? fi_db_config_save($dbInput, $root) : ['ok' => true];
    if (empty($dbRes['ok'])) {
      $error = (string) ($dbRes['message'] ?? 'اتصال به دیتابیس انتخاب‌شده برقرار نشد. تنظیمات را بررسی کنید یا حالت ذخیره ساده را انتخاب کنید.');
    } else {
      $payload = ['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'created_at' => gmdate('c')];
      $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      $tempFile = $adminFile . '.' . bin2hex(random_bytes(6)) . '.tmp';

      if ($json === false || @file_put_contents($tempFile, $json, LOCK_EX) === false) {
        @unlink($tempFile);
        $error = 'ذخیره حساب مدیر انجام نشد. دسترسی نوشتن پوشه storage را بررسی کن؛ کلید راه‌اندازی حفظ شده است.';
      } elseif (!@rename($tempFile, $adminFile)) {
        @unlink($tempFile);
        $error = 'ساخت فایل مدیر کامل نشد. دسترسی نوشتن پوشه storage را بررسی کن؛ کلید راه‌اندازی حفظ شده است.';
      } else {
        @chmod($adminFile, 0600);
        if (function_exists('fi_profile_apply')) {
          fi_profile_apply($dbDriver === 'json' ? 'corporate' : 'ecommerce', $root);
        }
        if (!@unlink($tokenFile) && is_file($tokenFile)) {
          // Administrator file is already valid.
        }
        session_regenerate_id(true);
        $_SESSION['fi_admin'] = true;
        $_SESSION['fi_admin_role'] = 'owner';
        $_SESSION['fi_admin_username'] = 'owner';
        $_SESSION['fi_admin_name'] = 'مدیریت سایت';
        $_SESSION['fi_csrf'] = bin2hex(random_bytes(32));
        if (function_exists('fi_reauth_grant')) fi_reauth_grant();
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $bypassTok = function_exists('fi_maintenance_bypass_token') ? fi_maintenance_bypass_token(FASTILIE_ROOT) : bin2hex(random_bytes(16));
        @setcookie('fi_admin_bypass', $bypassTok, ['expires' => 0, 'path' => '/', 'secure' => $secure, 'samesite' => 'Lax', 'httponly' => true]);
        if (!is_file($root . '/index.html') && is_file($root . '/starter-theme.php')) {
          require_once $root . '/starter-theme.php';
          if (function_exists('fi_install_starter_theme')) {
            fi_install_starter_theme($root, 'فستی‌لای', $dbDriver !== 'json', false);
          }
        }
        @file_put_contents($root . '/storage/onboarding-done.flag', gmdate('c') . "\n", LOCK_EX);
        header('Location: /admin/index.php');
        exit;
      }
    }
  }
}

$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
foreach ([$root . '/storage', $root . '/storage/modules'] as $htDir) {
  if (!is_dir($htDir)) @mkdir($htDir, 0750, true);
  $htFile = $htDir . '/.htaccess';
  if (is_dir($htDir) && is_writable($htDir) && !is_file($htFile)) {
    @file_put_contents($htFile, "Require all denied\nDeny from all\n", LOCK_EX);
  }
}
$preChecks = array_values(array_filter(
  fi_health_check($root)['checks'],
  static fn($c) => in_array($c['id'], ['php_version', 'php_exts', 'storage_writable'], true)
));
$ver = rawurlencode(FASTILIE_VERSION);
$icoShield = function_exists('fi_icon') ? fi_icon('shield', 18) : '';
$icoLock = function_exists('fi_icon') ? fi_icon('lock', 17) : '';
$icoEye = function_exists('fi_icon') ? fi_icon('eye', 17) : '';
$icoEyeOff = function_exists('fi_icon') ? fi_icon('eye-off', 17) : '';
$icoSun = function_exists('fi_icon') ? fi_icon('sun', 16) : '';
$icoMoon = function_exists('fi_icon') ? fi_icon('moon', 16) : '';
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>راه‌اندازی سریع فستی‌لای | Fastilie</title>
<link rel="icon" href="/assets/favicon.svg">
<link rel="stylesheet" href="/assets/fi-design.css?v=<?= $ver ?>">
<style>
  body.fi-setup-body{margin:0;min-height:100vh;background:#f3f4f6;color:#18181b;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px 16px}
  .su-card{width:100%;max-width:472px;background:#ffffff;border:1px solid #e5e7eb;border-radius:24px;padding:32px 28px 28px;position:relative}
  .su-head{text-align:center;margin-bottom:22px}
  .su-head img{width:40px;height:40px;border-radius:10px;object-fit:contain;margin-bottom:10px}
  .su-head h1{margin:0 0 6px;font-size:20px;font-weight:800;color:#18181b}
  .su-head p{margin:0;font-size:13px;color:#64748b;line-height:1.7}
  .setup-token-callout{display:flex;align-items:center;gap:8px;background:#f5f6f8;border-radius:14px;padding:12px 14px;font-size:12.5px;color:#18181b;line-height:1.65;margin-bottom:18px}
  .setup-token-callout code{direction:ltr;unicode-bidi:isolate;font-family:ui-monospace,Consolas,monospace;font-size:12px;color:#18181b;background:#ffffff;border:1px solid #e5e7eb;border-radius:8px;padding:2px 7px}
  .su-warn-strip{background:#fffbeb;border:1px solid #fde68a;color:#92400e;border-radius:14px;padding:12px 14px;font-size:12px;line-height:1.65;margin-bottom:14px}
  .su-recheck{margin-top:8px}
  .su-alert{background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:14px;padding:12px 14px;font-size:12.5px;line-height:1.7;margin-bottom:14px}
  .su-form{display:grid;gap:14px}
  .su-field{display:grid;gap:6px}
  .su-field label{font-size:12.5px;font-weight:700;color:#18181b}
  .su-inp-wrap{position:relative;display:flex;align-items:center}
  .su-inp{width:100%;height:42px;border:1px solid #e5e7eb;border-radius:999px;padding:0 16px;background:#ffffff;color:#18181b;font:inherit;font-size:13px;outline:none;transition:border-color .15s}
  .su-inp:focus-visible{border-color:#18181b;outline:1px solid #18181b;outline-offset:2px}
  .su-inp.mono{font-family:ui-monospace,Consolas,monospace;font-size:12.5px;text-align:left}
  .su-inp.has-eye{padding-left:42px}
  .su-eye{position:absolute;left:6px;width:30px;height:30px;border:0;background:transparent;color:#64748b;border-radius:999px;display:grid;place-items:center;cursor:pointer;padding:0}
  .su-eye:hover{background:#f5f6f8;color:#18181b}
  .su-meter{display:grid;grid-template-columns:repeat(5,1fr);gap:4px;margin-top:4px}
  .su-meter span{height:3px;border-radius:999px;background:#e5e7eb;transition:background-color .2s}
  .su-meter span.on{background:#065f46}
  .su-card .password-rules{display:flex;flex-wrap:wrap;gap:5px;margin:6px 0 0;padding:0;background:transparent;border:0}
  .su-card .password-rules .pr-chip{display:inline-flex;align-items:center;gap:3px;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:600;color:#64748b;background:#f5f6f8;border:1px solid #e5e7eb;transition:background-color .15s,color .15s,border-color .15s;white-space:nowrap}
  .pr-ltr{direction:ltr;unicode-bidi:isolate}
  .password-rules .pr-chip::before{content:'•';font-size:11px;line-height:1}
  .password-rules .pr-chip.passed{background:#ecfdf5;border-color:#a7f3d0;color:#065f46}
  .password-rules .pr-chip.passed::before{content:'✓'}
  .su-err{color:#991b1b;font-size:11.5px;min-height:0}
  .su-err:empty{display:none}
  .su-submit{width:100%;height:44px;border:1px solid transparent;border-radius:999px;background:#18181b;color:#ffffff;font:inherit;font-size:13.5px;font-weight:700;cursor:pointer;margin-top:6px;transition:background-color .15s}
  .su-submit:hover:not(:disabled){background:#27272a}
  .su-submit:disabled{background:#f5f6f8;color:#64748b;border-color:#e5e7eb;cursor:not-allowed}
  .su-foot{margin-top:16px;font-size:12px;color:#64748b;display:flex;align-items:center;justify-content:space-between;width:100%;max-width:472px;padding:0 6px;font-variant-numeric:tabular-nums}
  @media(prefers-reduced-motion:reduce){.su-inp,.su-meter span,.password-rules .pr-chip,.su-submit{transition:none!important}}
</style>
</head>
<body class="fi-setup-body">
<main class="su-card">
  <div class="su-head">
    <span class="fi-brand-mark" aria-hidden="true"><img src="/assets/logo.svg" alt="فستی‌لای" width="34" height="34"></span>
    <h1>راه‌اندازی سریع فستی‌لای</h1>
    <p>توکن نصب را وارد کنید تا پنل مدیریت شما آماده شود.</p>
  </div>

  <div class="setup-token-callout" role="note">
    <?= $icoLock ?><span>توکن نصب را از فایل <code>storage/setup-token.txt</code> در هاست بردارید.</span>
  </div>

  <?php
  $badChecks = array_values(array_filter($preChecks, static fn($c): bool => ($c['status'] ?? 'ok') !== 'ok'));
  if ($badChecks): ?>
    <div class="su-warn-strip" role="status">
      <?php foreach ($badChecks as $bc): ?>
        <div><b><?= $e($bc['title']) ?>:</b> <?= $e($bc['detail']) ?></div>
      <?php endforeach; ?>
      <div class="su-recheck"><a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/setup.php?_recheck=<?= time() ?>">بررسی مجدد وضعیت سرور</a></div>
    </div>
  <?php endif; ?>

  <?php if ($error !== ''): ?><div class="su-alert" role="alert"><?= $e($error) ?></div><?php endif; ?>

  <form method="post" id="setupForm" class="su-form" autocomplete="off" novalidate>
    <input type="hidden" name="storage_driver" value="json">

    <div class="su-field">
      <label for="setupToken">توکن نصب *</label>
      <input id="setupToken" class="su-inp mono" name="token" required autocomplete="off" spellcheck="false" dir="ltr" placeholder="کد ۴۸ کاراکتری داخل storage/setup-token.txt">
      <div class="su-err" id="tokenError" aria-live="polite"></div>
    </div>

    <div class="su-field">
      <label for="setupPassword">رمز عبور مدیر *</label>
      <div class="su-inp-wrap">
        <input id="setupPassword" class="su-inp has-eye" type="password" name="password" required autocomplete="new-password" placeholder="یک رمز عبور قوی انتخاب کنید">
        <button type="button" class="su-eye" id="togglePassBtn" aria-label="نمایش یا مخفی کردن رمز"><?= $icoEye ?></button>
      </div>
      <div class="su-meter" id="passMeter" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span></div>
      <div class="password-rules" aria-live="polite">
        <span class="pr-chip" data-rule="length">۸+ کاراکتر</span>
        <span class="pr-chip" data-rule="upper">حرف بزرگ</span>
        <span class="pr-chip" data-rule="lower">حرف کوچک</span>
        <span class="pr-chip" data-rule="number">عدد</span>
        <span class="pr-chip" data-rule="symbol">نشانه (<span class="pr-ltr" dir="ltr">!@#</span>)</span>
      </div>
      <div class="su-err" id="passwordError" aria-live="polite"></div>
    </div>

    <div class="su-field">
      <label for="setupConfirm">تکرار رمز عبور *</label>
      <input id="setupConfirm" class="su-inp" type="password" name="confirm" required autocomplete="new-password" placeholder="رمز عبور را دوباره وارد کنید">
      <div class="su-err" id="confirmError" aria-live="polite"></div>
    </div>

    <button type="submit" id="setupSubmit" class="su-submit" disabled>ادامه و ورود به راه‌اندازی</button>
  </form>
</main>
<footer class="su-foot">
  <span>فستی‌لای · نسخه <?= $e(FASTILIE_VERSION) ?></span>
  <span>ذخیره امن روی همین هاست</span>
</footer>
<script nonce="<?= fi_csp_nonce() ?>">
(() => {
  'use strict';
  const form = document.getElementById('setupForm');
  const token = document.getElementById('setupToken');
  const password = document.getElementById('setupPassword');
  const confirm = document.getElementById('setupConfirm');
  const submit = document.getElementById('setupSubmit');
  const tokenError = document.getElementById('tokenError');
  const passwordError = document.getElementById('passwordError');
  const confirmError = document.getElementById('confirmError');
  const meterBars = Array.from(document.querySelectorAll('#passMeter span'));
  const rules = {
    length: v => v.length >= 8,
    upper: v => /[A-Z]/.test(v),
    lower: v => /[a-z]/.test(v),
    number: v => /[0-9]/.test(v),
    symbol: v => /[^A-Za-z0-9]/.test(v)
  };
  const touched = new Set();

  function check() {
    const val = password.value;
    let score = 0;
    Object.keys(rules).forEach(k => {
      const ok = rules[k](val);
      if (ok) score++;
      form.querySelector('[data-rule="' + k + '"]')?.classList.toggle('passed', ok);
    });
    meterBars.forEach((b, i) => b.classList.toggle('on', i < score));
    const validPass = score === 5;
    const tokenOk = token.value.trim().length > 0;
    const confirmOk = confirm.value.length > 0 && confirm.value === val;
    tokenError.textContent = touched.has(token) && !tokenOk ? 'وارد کردن توکن نصب الزامی است.' : '';
    passwordError.textContent = touched.has(password) && !validPass ? 'رمز عبور هنوز همه ۵ شرط بالا را ندارد.' : '';
    confirmError.textContent = touched.has(confirm) && !confirmOk ? (confirm.value ? 'تکرار رمز با رمز اصلی یکسان نیست.' : 'تکرار رمز عبور الزامی است.') : '';
    submit.disabled = !(tokenOk && validPass && confirmOk);
    return tokenOk && validPass && confirmOk;
  }

  [token, password, confirm].forEach(el => {
    el.addEventListener('input', check);
    el.addEventListener('blur', () => { touched.add(el); check(); });
  });

  const eyeBtn = document.getElementById('togglePassBtn');
  const eyeSvg = <?= json_encode($icoEye) ?>;
  const eyeOffSvg = <?= json_encode($icoEyeOff) ?>;
  eyeBtn?.addEventListener('click', () => {
    const show = password.type === 'password';
    password.type = show ? 'text' : 'password';
    confirm.type = show ? 'text' : 'password';
    eyeBtn.innerHTML = show ? eyeOffSvg : eyeSvg;
  });

  form.addEventListener('submit', ev => {
    if (!check()) {
      ev.preventDefault();
      (!token.value.trim() ? token : !Object.values(rules).every(fn => fn(password.value)) ? password : confirm).focus();
    } else {
      submit.disabled = true;
      submit.textContent = 'در حال ساخت حساب مدیر…';
    }
  });
  check();
})();
</script>
</body>
</html>
