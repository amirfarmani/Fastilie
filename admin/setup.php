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
    exit('Fastilie storage directory is not writable. Fix its ownership/permissions in cPanel and reload this page.');
}

// A valid administrator record means setup has already completed.
if (is_file($adminFile)) {
    $existing = json_decode((string) @file_get_contents($adminFile), true);
    $hash = is_array($existing) ? (string) ($existing['password_hash'] ?? '') : '';
    $hashInfo = $hash !== '' ? password_get_info($hash) : ['algoName' => 'unknown'];

    if (($hashInfo['algoName'] ?? 'unknown') !== 'unknown') {
        http_response_code(404);
        exit('Setup is already completed. Open /admin/ to sign in.');
    }

    // Preserve a broken/incomplete record so setup can recover instead of locking the owner out.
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
    $token = (string) ($_POST['token'] ?? '');
    $saved = trim((string) @file_get_contents($tokenFile));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm'] ?? '');

    if ($saved === '' || !hash_equals($saved, $token)) {
        $error = 'کلید راه‌اندازی معتبر نیست. مقدار فایل storage/setup-token.txt را بررسی کن.';
    } elseif (
        strlen($password) < 8 ||
        !preg_match('/[A-Z]/', $password) ||
        !preg_match('/[a-z]/', $password) ||
        !preg_match('/\d/', $password) ||
        !preg_match('/[^A-Za-z0-9]/', $password)
    ) {
        $error = 'رمز باید حداقل ۸ کاراکتر و شامل حرف بزرگ، حرف کوچک، عدد و نماد باشد.';
    } elseif ($password !== $confirm) {
        $error = 'تکرار رمز مطابقت ندارد.';
    } else {
        $payload = [
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'created_at' => gmdate('c')
        ];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $tempFile = $adminFile . '.' . bin2hex(random_bytes(6)) . '.tmp';

        if ($json === false || @file_put_contents($tempFile, $json, LOCK_EX) === false) {
            @unlink($tempFile);
            $error = 'ذخیره حساب مدیر انجام نشد. دسترسی نوشتن پوشه storage را در هاست بررسی کن؛ کلید راه‌اندازی حذف نشده است.';
        } elseif (!@rename($tempFile, $adminFile)) {
            @unlink($tempFile);
            $error = 'ساخت فایل مدیر کامل نشد. دسترسی نوشتن پوشه storage را بررسی کن؛ کلید راه‌اندازی حفظ شده است.';
        } else {
            @chmod($adminFile, 0600);
            @unlink($tokenFile);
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
<body>
<main class="login">
<form method="post" autocomplete="off">
<div class="brand"><img src="/assets/logo.svg" alt="Fastilie"><div class="brand-copy">FASTILIE <span>FIRST SETUP</span></div></div>
<h1>ساخت مدیر</h1>
<p>مقدار فایل <code>storage/setup-token.txt</code> را از File Manager هاست بردار و وارد کن.</p>
<?php if ($error !== ''): ?><p class="error"><?= htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p><?php endif; ?>
<label>کلید راه‌اندازی<input name="token" required autocomplete="off"></label>
<label>رمز عبور جدید<input type="password" name="password" minlength="8" required autocomplete="new-password"><small>حداقل ۸ کاراکتر؛ شامل حرف بزرگ، حرف کوچک، عدد و نماد.</small></label>
<label>تکرار رمز عبور<input type="password" name="confirm" minlength="8" required autocomplete="new-password"></label>
<button type="submit">ساخت حساب مدیر</button>
</form>
</main>
</body>
</html>
