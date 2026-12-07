<?php
declare(strict_types=1);

require dirname(__DIR__) . '/core.php';
fi_start_session();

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
        http_response_code(404);
        exit('Setup is already completed. Open /admin/ to sign in.');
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
            if (!@unlink($tokenFile) && is_file($tokenFile)) {
                // The administrator file is already valid; do not undo a successful setup.
            }
            session_regenerate_id(true);
            $_SESSION['fi_admin'] = true;
            $_SESSION['fi_csrf'] = bin2hex(random_bytes(32));
            header('Location: /admin/');
            exit;
        }
    }
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>راه‌اندازی Fastilie</title>
<link rel="icon" href="/assets/favicon.svg">
<link rel="stylesheet" href="/assets/admin.css">
</head>
<body class="setup-page">
<main class="login setup-login">
<form method="post" id="setupForm" autocomplete="off" novalidate>
<div class="setup-brand">
  <img src="/assets/fastilie-logo.webp" alt="Fastilie" class="setup-logo">
  <div class="brand-copy">FASTILIE <span>FIRST SETUP</span></div>
</div>
<h1>راه‌اندازی فستیلی</h1>
<p class="setup-intro">برای شروع، کلید راه‌اندازی و رمز عبور مدیر را وارد کن.</p>
<?php if ($error !== ''): ?><div class="setup-alert" role="alert"><?= htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></div><?php endif; ?>

<label for="setupToken">کلید راه‌اندازی</label>
<input id="setupToken" name="token" required autocomplete="off" spellcheck="false" placeholder="کلید فایل setup-token.txt">
<small class="field-hint">مقدار فایل <code>storage/setup-token.txt</code> را از File Manager هاست بردار.</small>
<div class="field-error" id="tokenError" aria-live="polite"></div>

<label for="setupPassword">رمز عبور مدیر</label>
<input id="setupPassword" type="password" name="password" required autocomplete="new-password" placeholder="رمز عبور قوی انتخاب کن">
<div class="password-rules" aria-live="polite">
  <div data-rule="length"><i></i> حداقل ۸ کاراکتر</div>
  <div data-rule="upper"><i></i> حداقل یک حرف بزرگ انگلیسی (A–Z)</div>
  <div data-rule="lower"><i></i> حداقل یک حرف کوچک انگلیسی (a–z)</div>
  <div data-rule="number"><i></i> حداقل یک عدد (0–9)</div>
  <div data-rule="symbol"><i></i> حداقل یک نماد (مثل ! @ #)</div>
</div>
<div class="field-error" id="passwordError" aria-live="polite"></div>

<label for="setupConfirm">تکرار رمز عبور</label>
<input id="setupConfirm" type="password" name="confirm" required autocomplete="new-password" placeholder="رمز را دوباره وارد کن">
<div class="field-error" id="confirmError" aria-live="polite"></div>

<button type="submit" id="setupSubmit" disabled>ساخت حساب مدیر</button>
<p class="setup-footnote">اطلاعات ورود فقط روی همین هاست ذخیره می‌شود.</p>
</form>
</main>
<script>
(function () {
  'use strict';
  const form = document.getElementById('setupForm');
  const token = document.getElementById('setupToken');
  const password = document.getElementById('setupPassword');
  const confirm = document.getElementById('setupConfirm');
  const submit = document.getElementById('setupSubmit');
  const tokenError = document.getElementById('tokenError');
  const passwordError = document.getElementById('passwordError');
  const confirmError = document.getElementById('confirmError');
  const rules = {
    length: value => value.length >= 8,
    upper: value => /[A-Z]/.test(value),
    lower: value => /[a-z]/.test(value),
    number: value => /[0-9]/.test(value),
    symbol: value => /[^A-Za-z0-9]/.test(value)
  };

  const touched = new Set();
  function check() {
    const value = password.value;
    let validPassword = true;
    Object.keys(rules).forEach(key => {
      const passed = rules[key](value);
      const item = form.querySelector('[data-rule="' + key + '"]');
      item.classList.toggle('passed', passed);
      validPassword = validPassword && passed;
    });

    const tokenValid = token.value.trim().length > 0;
    const confirmValid = confirm.value.length > 0 && confirm.value === value;
    tokenError.textContent = touched.has(token) && !tokenValid ? 'وارد کردن کلید راه‌اندازی الزامی است.' : '';
    passwordError.textContent = touched.has(password) && !validPassword ? 'رمز هنوز همه شرایط امنیتی را ندارد.' : '';
    confirmError.textContent = touched.has(confirm) && !confirmValid ? (confirm.value ? 'تکرار رمز با رمز اصلی یکسان نیست.' : 'تکرار رمز عبور الزامی است.') : '';
    submit.disabled = !(tokenValid && validPassword && confirmValid);
    return tokenValid && validPassword && confirmValid;
  }

  [token, password, confirm].forEach(field => {
    field.addEventListener('input', check);
    field.addEventListener('blur', function () { touched.add(field); check(); });
  });

  form.addEventListener('submit', function (event) {
    if (!check()) {
      event.preventDefault();
      const firstInvalid = !token.value.trim() ? token : !Object.values(rules).every(rule => rule(password.value)) ? password : confirm;
      firstInvalid.focus();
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
