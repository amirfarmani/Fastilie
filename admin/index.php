<?php
declare(strict_types=1);
require dirname(__DIR__).'/core.php';
fi_start_session();

$adminFile = dirname(__DIR__) . '/storage/admin.json';
$adminData = is_file($adminFile) ? json_decode((string) @file_get_contents($adminFile), true) : null;
$adminHash = is_array($adminData) ? (string) ($adminData['password_hash'] ?? '') : '';
$hashInfo = $adminHash !== '' ? password_get_info($adminHash) : ['algoName' => 'unknown'];

if (($hashInfo['algoName'] ?? 'unknown') === 'unknown') {
  header('Location: /setup.php');
  exit;
}
require_once __DIR__ . '/layout.php';
$secGate = function_exists('fi_security_read') ? (string)(fi_security_read(FASTILIE_ROOT)['admin_login_slug'] ?? '') : '';
if (!fi_logged_in() && $secGate !== '' && !hash_equals($secGate, (string)($_GET['fi_gate'] ?? ''))) {
  http_response_code(404);
  if (is_file(dirname(__DIR__) . '/404.php')) { require dirname(__DIR__) . '/404.php'; exit; }
  exit('404 Not Found');
}
$anyTotp = fi_admin_totp_any_enabled(FASTILIE_ROOT);
$error='';
$notice='';
$authView = (string)($_GET['view'] ?? ($_POST['auth_view'] ?? 'login'));
if (!in_array($authView, ['login', 'forgot', 'forgot_verify'], true)) $authView = 'login';
if (isset($_GET['recovered']) && $_GET['recovered'] === '1') {
  $notice = 'رمز عبور با موفقیت تغییر یافت. اکنون با رمز جدید وارد شوید.';
}

// Secure Admin Password Recovery (v0.9.8.29)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !fi_logged_in() && in_array((string)($_POST['action'] ?? ''), ['forgot_request', 'forgot_reset'], true)) {
  $csrfIn = (string)($_POST['csrf'] ?? '');
  $csrfSess = (string)($_SESSION['fi_csrf'] ?? '');
  $recAction = (string)($_POST['action'] ?? '');
  if ($csrfIn === '' || $csrfSess === '' || !hash_equals($csrfSess, $csrfIn)) {
    $error = 'نشست امنیتی فرم منقضی شده است؛ لطفاً صفحه را تازه‌سازی و دوباره تلاش کنید.';
    $authView = $recAction === 'forgot_reset' ? 'forgot_verify' : 'forgot';
  } elseif ($recAction === 'forgot_request') {
    $authView = 'forgot_verify';
    $recUser = trim((string)($_POST['username'] ?? ''));
    $recFile = FASTILIE_ROOT . '/storage/admin-recovery.json';
    $ownerUser = trim((string)($adminData['username'] ?? 'owner'));
    $cfgMail = fi_config(false, FASTILIE_ROOT);
    $destEmail = trim((string)($cfgMail['admin_email'] ?? ($cfgMail['notify_email'] ?? '')));
    if ($recUser === '') {
      $error = 'نام کاربری مدیر را وارد کنید.';
      $authView = 'forgot';
    } elseif ($destEmail === '' || !filter_var($destEmail, FILTER_VALIDATE_EMAIL)) {
      $error = 'ایمیل مدیر در تنظیمات سایت ثبت نشده است؛ برای بازیابی اضطراری، فایل storage/admin.json را از کنترل‌پنل هاست بازنشانی کنید.';
      $authView = 'forgot';
    } else {
      if (strcasecmp($recUser, $ownerUser) === 0) {
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $recPayload = [
          'username' => $ownerUser,
          'code_hash' => password_hash($code, PASSWORD_DEFAULT),
          'expires_at' => time() + 900,
          'attempts' => 0,
        ];
        @mkdir(dirname($recFile), 0750, true);
        @file_put_contents($recFile, json_encode($recPayload, JSON_UNESCAPED_UNICODE), LOCK_EX);
        $siteTitle = trim((string)($cfgMail['site_name'] ?? 'فستی‌لای')) ?: 'فستی‌لای';
        $mailBody = "درخواست بازیابی رمز عبور پنل مدیریت {$siteTitle}\n\nکد تأیید ۶ رقمی شما: {$code}\nاین کد تا ۱۵ دقیقه معتبر است.";
        if (function_exists('fi_send_mail')) {
          @fi_send_mail($destEmail, "کد بازیابی رمز پنل مدیریت — {$siteTitle}", $mailBody, FASTILIE_ROOT);
        } else {
          @mail($destEmail, "کد بازیابی رمز پنل مدیریت — {$siteTitle}", $mailBody);
        }
        if (function_exists('fi_audit_log')) fi_audit_log('admin_recovery_requested', $ownerUser, [], FASTILIE_ROOT);
      }
      $notice = 'اگر نام کاربری معتبر باشد، کد تأیید ۶ رقمی به ایمیل مدیر سایت ارسال شد (معتبر تا ۱۵ دقیقه).';
    }
  } elseif ($recAction === 'forgot_reset') {
    $authView = 'forgot_verify';
    $recUser = trim((string)($_POST['username'] ?? ''));
    $recCode = preg_replace('/[^0-9]/', '', (string)($_POST['recovery_code'] ?? ''));
    $newPw = (string)($_POST['new_password'] ?? '');
    $recFile = FASTILIE_ROOT . '/storage/admin-recovery.json';
    $rec = is_file($recFile) ? json_decode((string)@file_get_contents($recFile), true) : null;
    if (strlen($newPw) < 8) {
      $error = 'رمز عبور جدید باید حداقل ۸ کاراکتر باشد.';
    } elseif (!is_array($rec) || (int)($rec['expires_at'] ?? 0) < time() || (int)($rec['attempts'] ?? 0) >= 5) {
      $error = 'کد بازیابی منقضی یا نامعتبر است. دوباره درخواست کد دهید.';
      if (is_file($recFile)) @unlink($recFile);
    } elseif (strcasecmp($recUser, (string)($rec['username'] ?? '')) !== 0 || !password_verify((string)$recCode, (string)($rec['code_hash'] ?? ''))) {
      $rec['attempts'] = (int)($rec['attempts'] ?? 0) + 1;
      @file_put_contents($recFile, json_encode($rec, JSON_UNESCAPED_UNICODE), LOCK_EX);
      $error = 'کد تأیید یا نام کاربری نادرست است.';
    } else {
      $adminData['password_hash'] = password_hash($newPw, PASSWORD_DEFAULT);
      @file_put_contents($adminFile, json_encode($adminData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
      @unlink($recFile);
      if (function_exists('fi_audit_log')) fi_audit_log('admin_password_recovered', (string)$rec['username'], [], FASTILIE_ROOT);
      $redirUrl = $secGate !== '' ? ('/' . rawurlencode($secGate) . '/?recovered=1') : 'index.php?recovered=1';
      header('Location: ' . $redirUrl);
      exit;
    }
  }
}
if ($_SERVER['REQUEST_METHOD']==='POST' && !fi_logged_in() && !in_array((string)($_POST['action'] ?? ''), ['forgot_request', 'forgot_reset'], true)) {
  $csrfIn = (string)($_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
  $csrfSess = (string)($_SESSION['fi_csrf'] ?? '');
  if ($csrfIn === '' || $csrfSess === '' || !hash_equals($csrfSess, $csrfIn)) {
    $loginRes = ['status' => 'bad_csrf'];
  } else {
  $inUser=trim((string)($_POST['username']??''));
  $inPass=(string)($_POST['password']??'');
  $inTotp=trim((string)($_POST['totp_code']??''));
  $loginRes=(array)fi_with_lock('login_attempts',static function() use ($inUser,$inPass,$inTotp): array {
    $attemptFile=dirname(__DIR__).'/storage/login-attempts.json'; $a=json_decode((string)@file_get_contents($attemptFile),true)?:[]; $ip=hash('sha256',fi_client_ip(FASTILIE_ROOT)); $now=time();
    foreach ($a as $k => $tsList) {
      $clean = is_array($tsList) ? array_values(array_filter($tsList, fn($t) => is_int($t) && $t > $now - 900)) : [];
      if ($clean) $a[$k] = $clean; else unset($a[$k]);
    }
    $recent=$a[$ip]??[];
    if(count($recent)>=8) return ['status'=>'locked'];
    $auth=fi_rbac_authenticate($inUser,$inPass,FASTILIE_ROOT);
    if($auth!==null) {
      $authUser = (string)($auth['username'] ?? 'owner');
      $userTotp = fi_admin_totp_read($authUser, FASTILIE_ROOT);
      if (!empty($userTotp['enabled'])) {
        if (empty(fi_admin_totp_verify_or_recover($authUser, $inTotp, FASTILIE_ROOT)['ok'])) {
          $recent[]=$now; $a[$ip]=$recent; @file_put_contents($attemptFile,json_encode($a),LOCK_EX);
          return ['status'=>'bad_totp'];
        }
      }
      unset($a[$ip]); @file_put_contents($attemptFile,json_encode($a),LOCK_EX); return ['status'=>'ok','admin'=>$auth];
    }
    $recent[]=$now; $a[$ip]=$recent; @file_put_contents($attemptFile,json_encode($a),LOCK_EX); return ['status'=>'bad'];
  });
  }
  if(($loginRes['status']??'')==='ok'){
    $adm=$loginRes['admin'];
    session_regenerate_id(true);
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $bypassTok = function_exists('fi_maintenance_bypass_token') ? fi_maintenance_bypass_token(FASTILIE_ROOT) : bin2hex(random_bytes(16));
    $_SESSION['fi_admin']=true;@setcookie('fi_admin_bypass',$bypassTok,['expires'=>time()+604800,'path'=>'/','secure'=>$secure,'samesite'=>'Lax','httponly'=>true]);
    $_SESSION['fi_admin_id']=(string)($adm['id']??'owner');
    $_SESSION['fi_admin_username']=(string)($adm['username']??'owner');
    $_SESSION['fi_admin_role']=(string)($adm['role']??'owner'); if(isset($adm['perms'])&&is_array($adm['perms'])){$_SESSION['fi_admin_perms']=$adm['perms'];}else{unset($_SESSION['fi_admin_perms']);}
    $_SESSION['fi_csrf']=bin2hex(random_bytes(32));
    if (function_exists('fi_reauth_grant')) fi_reauth_grant();
    fi_audit_log('admin_login',(string)($adm['username']??'owner'),['role'=>(string)($adm['role']??'owner')],FASTILIE_ROOT);
    header('Location: index.php'); exit;
  }
  $st = (string)($loginRes['status'] ?? '');
  $error = $st==='locked'
    ? 'تلاش ناموفق زیاد است. ۱۵ دقیقه دیگر دوباره امتحان کنید.'
    : ($st==='bad_csrf' ? 'نشست امنیتی فرم منقضی شده است؛ لطفاً صفحه را تازه‌سازی و دوباره تلاش کنید.'
      : ($st==='bad_totp' ? 'کد تأیید دومرحله‌ای (2FA) الزامی یا نامعتبر است.' : 'نام کاربری یا رمز عبور صحیح نیست.'));
}
$cfg=fi_config(); $e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
if (!fi_logged_in()):
  fi_admin_send_security_headers();
  $loginAction = $secGate !== '' ? ('/' . rawurlencode($secGate) . '/') : '';
?>
<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ورود به پنل | Fastilie</title><link rel="icon" href="../assets/favicon.svg"><script nonce="<?= fi_csp_nonce() ?>">try{if(localStorage.getItem('fi_admin_theme')==='dark')document.documentElement.dataset.theme='dark';}catch(_){}</script><link rel="stylesheet" href="../assets/fi-design.css?v=<?= rawurlencode(FASTILIE_VERSION) ?>">
</head>
<body class="fi-admin-body" data-accent="<?= $e(function_exists('fi_admin_accent_read') ? fi_admin_accent_read(FASTILIE_ROOT) : 'charcoal') ?>">
<button type="button" class="fi-theme-btn su-theme-pos" id="fiThemeToggle" title="تغییر تم شب و روز" aria-label="تغییر تم شب و روز"><span class="fi-ico-moon"><?= function_exists('fi_icon') ? fi_icon('moon', 16) : '☾' ?></span><span class="fi-ico-sun"><?= function_exists('fi_icon') ? fi_icon('sun', 16) : '☀' ?></span></button>
<main class="fi-auth"><form method="post" action="<?= $e($loginAction) ?>" class="fi-auth-card"><input type="hidden" name="csrf" value="<?= $e(fi_csrf()) ?>">
<div class="fi-auth-head"><div class="fi-auth-mark"><span class="fi-brand-mark" aria-hidden="true"><img src="../assets/logo.svg" alt="فستی‌لای" width="34" height="34"></span></div><h1>ورود به پنل مدیریت</h1><p>اطلاعات حساب مدیریت خود را وارد کنید</p></div>
<?php if($error):?><div class="fi-notice err fi-notice-block"><?=$e($error)?></div><?php endif;?>
<?php if($notice):?><div class="fi-notice ok fi-notice-block"><?=$e($notice)?></div><?php endif;?>
<?php if ($authView === 'forgot'): ?>
<input type="hidden" name="action" value="forgot_request">
<input type="hidden" name="auth_view" value="forgot">
<p class="fi-auth-sub-note">نام کاربری مدیر کل را وارد کنید تا کد تأیید ۶ رقمی به ایمیل ثبت‌شده در تنظیمات سایت ارسال شود.</p>
<label class="fi-field"><span>نام کاربری مدیر</span><input type="text" name="username" class="fi-input" dir="ltr" required autofocus autocomplete="username" placeholder="username"></label>
<button type="submit" class="fi-btn fi-btn--primary fi-auth-submit">ارسال کد بازیابی</button>
<div class="fi-auth-foot"><a class="fi-auth-forgot-link" href="<?= $e($loginAction ?: 'index.php') ?>">→ بازگشت به صفحه ورود</a></div>
<?php elseif ($authView === 'forgot_verify'): ?>
<input type="hidden" name="action" value="forgot_reset">
<input type="hidden" name="auth_view" value="forgot_verify">
<p class="fi-auth-sub-note">کد ۶ رقمی ارسال‌شده به ایمیل مدیر و رمز عبور جدید (حداقل ۸ کاراکتر) را وارد کنید.</p>
<label class="fi-field"><span>نام کاربری مدیر</span><input type="text" name="username" class="fi-input" dir="ltr" required value="<?= $e((string)($_POST['username'] ?? '')) ?>" placeholder="username"></label>
<label class="fi-field"><span>کد تأیید ۶ رقمی</span><input type="text" name="recovery_code" class="fi-input" dir="ltr" maxlength="6" inputmode="numeric" required autofocus placeholder="123456"></label>
<label class="fi-field"><span>رمز عبور جدید</span><input type="password" name="new_password" class="fi-input" dir="ltr" minlength="8" required autocomplete="new-password" placeholder="حداقل ۸ کاراکتر"></label>
<button type="submit" class="fi-btn fi-btn--primary fi-auth-submit">ثبت رمز عبور جدید</button>
<div class="fi-auth-foot"><a class="fi-auth-forgot-link" href="<?= $e($loginAction ?: 'index.php') ?>">→ بازگشت به صفحه ورود</a></div>
<?php else: ?>
<label class="fi-field"><span>نام کاربری</span><input type="text" name="username" class="fi-input" dir="ltr" required autofocus autocomplete="username" placeholder="username"></label>
<label class="fi-field"><span>رمز عبور</span><div class="fi-pw-row"><input type="password" id="fiLoginPw" name="password" class="fi-input" dir="ltr" required autocomplete="current-password" placeholder="••••••••" style="padding-left:40px"><button type="button" class="fi-pw-toggle" id="fiPwBtn" aria-label="نمایش رمز"><?= function_exists('fi_icon') ? fi_icon('eye', 16) : '👁' ?></button></div></label>
<?php if($anyTotp):?><label class="fi-field"><span>کد تأیید دومرحله‌ای (2FA)</span><input type="text" name="totp_code" class="fi-input" dir="ltr" maxlength="16" autocomplete="one-time-code" placeholder="123456"></label><?php endif;?>
<button type="submit" class="fi-btn fi-btn--primary fi-auth-submit">ورود به پنل</button>
<div class="fi-auth-foot"><a class="fi-auth-forgot-link" href="<?= $e(($loginAction ?: 'index.php') . '?view=forgot') ?>">فراموشی رمز عبور؟</a></div>
<?php endif; ?>
</form><div class="fi-auth-foot"><a href="/">→ بازگشت به وب‌سایت</a></div></main>
<script nonce="<?= fi_csp_nonce() ?>">document.getElementById('fiPwBtn')?.addEventListener('click',()=>{const i=document.getElementById('fiLoginPw');if(i)i.type=i.type==='password'?'text':'password';});document.getElementById('fiThemeToggle')?.addEventListener('click',()=>{const d=document.documentElement.dataset.theme==='dark';if(d)delete document.documentElement.dataset.theme;else document.documentElement.dataset.theme='dark';try{localStorage.setItem('fi_admin_theme',d?'light':'dark');}catch(_){}});</script>
</body></html><?php exit; endif;

// RBAC-Strict Executive Dashboard Data Collection
$fiModOn = static fn(string $slug): bool => !function_exists('fi_module_enabled') || fi_module_enabled($slug, FASTILIE_ROOT);
$canShop = $fiModOn('shop') && (fi_admin_can('orders') || fi_admin_can('shop'));
$canForms = $fiModOn('forms') && fi_admin_can('forms');
$canReviews = $fiModOn('reviews') && fi_admin_can('reviews');
$canBlog = $fiModOn('blog') && fi_admin_can('blog');
$canCampaigns = $fiModOn('campaigns') && fi_admin_can('campaigns');
$canContent = fi_admin_can('content');
$canSite = fi_admin_can('site');
$canMedia = $fiModOn('media') && fi_admin_can('media');
$canSeo = fi_admin_can('seo');
$canSettings = fi_admin_can('settings') || fi_admin_role() === 'owner';

$kpi = ['revenue' => 0, 'pending_orders' => 0, 'products' => 0, 'low_stock' => 0, 'campaigns' => 0, 'unread_forms' => 0, 'pending_reviews' => 0, 'blog_posts' => 0, 'has_shop' => false];
$recentOrders = [];
$unreadEntries = [];
$pendingReviews = [];

if ($canShop && fi_db_is_sql(FASTILIE_ROOT) && is_file(dirname(__DIR__) . '/modules/shop/orders-core.php')) {
  require_once dirname(__DIR__) . '/modules/shop/orders-core.php';
  $kpi['has_shop'] = true;
  try {
    $pdo = fi_db(FASTILIE_ROOT);
    $tOrders = fi_db_table('shop_orders', FASTILIE_ROOT);
    $tProducts = fi_db_table('shop_products', FASTILIE_ROOT);
    $kpi['revenue'] = (int)$pdo->query("SELECT COALESCE(SUM(total), 0) FROM {$tOrders} WHERE payment_status = 'paid'")->fetchColumn();
    $kpi['pending_orders'] = (int)$pdo->query("SELECT COUNT(*) FROM {$tOrders} WHERE order_status IN ('pending','processing') OR payment_status = 'awaiting_verification'")->fetchColumn();
    $kpi['products'] = (int)$pdo->query("SELECT COUNT(*) FROM {$tProducts} WHERE status = 'published'")->fetchColumn();
    $kpi['low_stock'] = (int)$pdo->query("SELECT COUNT(*) FROM {$tProducts} WHERE type = 'simple' AND manage_stock = 1 AND stock <= 5")->fetchColumn();
    $stOrd = $pdo->query("SELECT id, order_number, customer_name, total, order_status, payment_status, created_at FROM {$tOrders} WHERE order_status IN ('pending','processing') OR payment_status = 'awaiting_verification' ORDER BY id DESC LIMIT 5");
    $recentOrders = $stOrd ? $stOrd->fetchAll(PDO::FETCH_ASSOC) : [];
  } catch (Throwable $ex) { if (function_exists('fi_log_error')) fi_log_error('DASHBOARD_KPI', $ex->getMessage(), ['file' => basename($ex->getFile()), 'line' => $ex->getLine()], FASTILIE_ROOT); }
}

if ($canForms && is_file(dirname(__DIR__) . '/modules/forms/forms-core.php')) {
  require_once dirname(__DIR__) . '/modules/forms/forms-core.php';
  $formLabelMap = ['contact' => 'تماس با ما', 'consultation' => 'مشاوره', 'newsletter' => 'خبرنامه', 'support' => 'پشتیبانی', 'order' => 'سفارش', 'lead' => 'درخواست همکاری'];
  foreach (fi_forms_list(FASTILIE_ROOT) as $fm) {
    $kpi['unread_forms'] += (int)($fm['unread'] ?? 0);
    if (count($unreadEntries) < 5 && (int)($fm['unread'] ?? 0) > 0) {
      $fSlug = (string)$fm['slug'];
      $fLabel = $formLabelMap[strtolower($fSlug)] ?? $fSlug;
      foreach (fi_forms_read_entries($fSlug, FASTILIE_ROOT) as $ent) {
        if (!empty($ent['read'])) continue;
        $unreadEntries[] = ['form' => $fSlug, 'label' => $fLabel, 'date' => (string)($ent['created_at'] ?? ''), 'page' => (string)($ent['page'] ?? '/')];
        if (count($unreadEntries) >= 5) break;
      }
    }
  }
}

if ($canReviews && is_file(dirname(__DIR__) . '/modules/reviews/reviews-core.php')) {
  require_once dirname(__DIR__) . '/modules/reviews/reviews-core.php';
  $rvRes = fi_reviews_list(['status' => 'pending'], false, FASTILIE_ROOT);
  $pendingReviews = array_slice($rvRes['items'] ?? [], 0, 5);
  $kpi['pending_reviews'] = count($rvRes['items'] ?? []);
}

if ($canBlog) {
  $bData = json_decode((string)@file_get_contents(fi_module_data_dir('blog') . '/data.json'), true);
  if (is_array($bData['posts'] ?? null)) {
    $kpi['blog_posts'] = count(array_filter($bData['posts'], static fn($p) => ($p['status'] ?? 'published') === 'published'));
  }
}

if ($canCampaigns && is_file(dirname(__DIR__) . '/modules/campaigns/campaigns-core.php')) {
  require_once dirname(__DIR__) . '/modules/campaigns/campaigns-core.php';
  $kpi['campaigns'] = count(fi_campaigns_list(null, true, null, FASTILIE_ROOT));
}

$dashUser = fi_admin_username() ?: 'owner';
$roleLabel = FASTILIE_ROLE_LABELS[fi_admin_role()] ?? fi_admin_role();
$profState = function_exists('fi_profile_read') ? fi_profile_read(FASTILIE_ROOT) : ['profile' => 'corporate'];
$profKey = (string)($profState['profile'] ?? 'corporate');
$profShort = (defined('FASTILIE_PROFILES') && isset(FASTILIE_PROFILES[$profKey]['label'])) ? (string)FASTILIE_PROFILES[$profKey]['label'] : ($profKey === 'ecommerce' ? 'فروشگاهی' : 'شرکتی / شخصی');
$dbDriverLbl = strtoupper((string)(function_exists('fi_db_config_public') ? (fi_db_config_public(FASTILIE_ROOT)['driver'] ?? 'json') : 'json'));
$maintOn = function_exists('fi_maintenance_read') && !empty(fi_maintenance_read(FASTILIE_ROOT)['enabled']);


// Dual-mode Dashboard: Launch Hub toggle (dismiss / show)
$launchFlagFile = FASTILIE_ROOT . '/storage/launch-mode-dismissed.flag';
if (isset($_GET['launch_mode'])) {
  $lm = (string)$_GET['launch_mode'];
  if ($lm === 'dismiss') {
    @mkdir(dirname($launchFlagFile), 0750, true);
    @file_put_contents($launchFlagFile, gmdate('c'), LOCK_EX);
  } elseif ($lm === 'show') {
    if (is_file($launchFlagFile)) @unlink($launchFlagFile);
  }
  header('Location: /admin/index.php');
  exit;
}

fi_admin_shell_start('داشبورد', 'dashboard', [
  'hide_page_head' => true,
  'topbar_actions' => $canContent ? '<a class="fi-btn fi-btn--primary fi-btn--sm" href="/admin/visual-editor.php">' . fi_icon('palette', 15) . '<span>ویرایشگر بصری</span></a>' : '',
]);
?>

<div class="fi-dash-bar" id="dashWelcomeHero" aria-label="وضعیت کلی سایت">
  <div>
    <h2 class="fi-dash-bar-title">
      <span>خوش آمدید، <?= $e($dashUser) ?></span>
      <span class="fi-badge fi-badge--neutral"><?= $e($roleLabel) ?></span>
      <?php if ($maintOn): ?><span class="fi-badge fi-badge--warn">حالت تعمیر فعال است</span><?php endif; ?>
    </h2>
    <p class="fi-dash-bar-sub">نمای سریع وضعیت سایت و دسترسی مستقیم به کارهای روزمره.</p>
  </div>
  <span class="fi-badge fi-badge--ok">پروفایل: <?= $e($profShort) ?></span>
</div>
<?php if (fi_admin_role() === 'shop_manager' && !$canShop): ?>
<div class="fi-notice warn fi-notice-block">ماژول <strong>فروشگاه</strong> در حال حاضر غیرفعال است (پروفایل سایت روی حالت «<?= $e($profShort) ?>» قرار دارد). برای دسترسی به سفارش‌ها و محصولات، مالک اصلی سایت باید ماژول فروشگاه و دیتابیس SQL را فعال کند.</div>
<?php elseif (fi_admin_role() === 'shop_manager' && $canShop && !$kpi['has_shop']): ?>
<div class="fi-notice warn fi-notice-block">دیتابیس SQL برای فروشگاه فعال نیست (موتور فعلی: <strong><?= $e($dbDriverLbl) ?></strong>). برای ثبت و مشاهده سفارش‌ها، مالک سایت باید موتور دیتابیس را روی SQLite یا MySQL تنظیم کند.</div>
<?php endif; ?>


<?php
$dashPrimaryTitle = $canContent ? 'همگام‌سازی محتوا با هوش مصنوعی' : ($canShop ? 'مدیریت سفارش‌های فروشگاه' : 'مدیریت سریع پنل');
$dashPrimaryDesc = $canContent
  ? 'کل برگه‌ها، محصولات و سئوی سایت را یکجا خروجی بگیرید یا محتوای ویرایش‌شده را با پیش‌نمایش و پشتیبان خودکار اعمال کنید.'
  : 'وضعیت سفارش‌ها، پرداخت‌ها و ارسال‌های در انتظار را در یک نگاه مدیریت کنید.';
$dashPrimaryHref = $canContent ? '/admin/ai-sync.php' : ($canShop ? '/modules/shop/admin.php?tab=orders' : '/admin/settings.php');
$dashSecondaryTitle = $canShop ? 'ویترین و تنظیمات فروشگاه' : 'قالب، فونت و هویت سایت';
$dashSecondaryDesc = $canShop
  ? 'درگاه پرداخت، روش‌های ارسال و چیدمان ویترین آنلاین فروشگاه خود را شخصی‌سازی کنید.'
  : 'نام برند، فونت فارسی دلخواه و ظاهر هدر و فوتر سایت را بدون کدنویسی تنظیم کنید.';
$dashSecondaryHref = $canShop ? '/modules/shop/admin.php?tab=settings' : '/admin/site.php';
$donutVal = ($canShop && $kpi['has_shop']) ? (number_format($kpi['revenue']) . ' ت') : (number_format($kpi['blog_posts'] + $kpi['campaigns']) . ' مورد');
$donutLbl = ($canShop && $kpi['has_shop']) ? 'فروش پرداخت‌شده' : 'محتوای منتشرشده';
$donutSub = ($canShop && $kpi['has_shop']) ? (number_format($kpi['products']) . ' محصول فعال') : (number_format($kpi['blog_posts']) . ' مقاله · ' . number_format($kpi['campaigns']) . ' کمپین');
$peachNum = ($canShop && $kpi['has_shop']) ? number_format($kpi['pending_orders']) . ' سفارش' : number_format($kpi['unread_forms']) . ' پیام';
$peachSub = ($canShop && $kpi['has_shop']) ? 'در انتظار تایید و ارسال' : 'پیام جدید از فرم‌های سایت';
$peachHref = ($canShop && $kpi['has_shop']) ? '/modules/shop/admin.php?tab=orders' : '/modules/forms/admin.php';
$mintNum = ($canShop && $kpi['has_shop']) ? number_format($kpi['products']) . ' محصول' : number_format($kpi['blog_posts']) . ' مقاله';
$mintSub = ($canShop && $kpi['has_shop']) ? 'منتشرشده در ویترین فروشگاه' : 'مقاله منتشرشده در وبلاگ';
$mintHref = ($canShop && $kpi['has_shop']) ? '/modules/shop/admin.php?tab=products' : '/modules/blog/admin.php';
?>
<?php
require_once __DIR__ . '/views/setup-checklist.php';
$fiLaunchDismissed = is_file($launchFlagFile);
$fiSiteLooksFresh = ((int)($kpi['blog_posts'] ?? 0) === 0 && (int)($kpi['orders'] ?? 0) === 0 && (int)($kpi['products'] ?? 0) === 0);
$fiShowLaunchHub = fi_admin_can('site') && !$fiLaunchDismissed && $fiSiteLooksFresh;
if ($fiShowLaunchHub):
  fi_dashboard_render_launch_hub(FASTILIE_ROOT);
else:
?>
<?php if (fi_admin_can('site')): ?>
  <div style="display:flex;justify-content:flex-end;margin-bottom:10px">
    <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/index.php?launch_mode=show">راهنمای شروع و مسیرهای ساخت قالب</a>
  </div>
<?php endif; ?>
<div class="fi-hero-pair">
  <a class="fi-hero-primary" href="<?= $e($dashPrimaryHref) ?>">
    <div class="fi-hero-top">
      <strong><?= $e($dashPrimaryTitle) ?></strong>
      <span class="fi-hero-arrow"><?= fi_icon('arrow-up-left', 16) ?></span>
    </div>
    <p class="fi-m-0"><?= $e($dashPrimaryDesc) ?></p>
  </a>
  <a class="fi-hero-secondary" href="<?= $e($dashSecondaryHref) ?>">
    <div class="fi-hero-top">
      <strong><?= $e($dashSecondaryTitle) ?></strong>
      <span class="fi-badge fi-badge--neutral">دسترسی سریع</span>
    </div>
    <p class="fi-card-sub fi-m-0"><?= $e($dashSecondaryDesc) ?></p>
  </a>
</div>

<section class="fi-card" aria-label="جزئیات عملکرد">
  <div class="fi-card-hd">
    <h2 class="fi-card-title">جزئیات عملکرد سایت و فروشگاه</h2>
    <a class="fi-btn fi-btn--secondary fi-btn--sm" href="<?= $e($peachHref) ?>">مشاهده جزئیات</a>
  </div>
  <div class="fi-metrics-trio">
    <div class="fi-donut-box">
      <div class="fi-donut-wrap">
        <svg viewBox="0 0 180 180" aria-hidden="true">
          <circle cx="90" cy="90" r="74" fill="none" stroke="var(--fi-border-soft)" stroke-width="12"/>
          <circle cx="90" cy="90" r="74" fill="none" stroke="var(--fi-primary)" stroke-width="12" stroke-linecap="round" stroke-dasharray="465" stroke-dashoffset="<?= (($canShop && $kpi['has_shop']) ? (($kpi['revenue'] ?? 0) > 0) : (($kpi['blog_posts'] + $kpi['campaigns']) > 0)) ? 110 : 465 ?>"/>
        </svg>
        <div class="fi-donut-center">
          <span class="fi-donut-lbl"><?= $e($donutLbl) ?></span>
          <span class="fi-donut-val"><?= $e($donutVal) ?></span>
          <span class="fi-donut-pill"><?= $e($donutSub) ?></span>
        </div>
      </div>
    </div>
    <a class="fi-soft-tile fi-soft-tile--peach" href="<?= $e($peachHref) ?>">
      <span class="fi-tile-ico"><?= fi_icon('activity', 19) ?></span>
      <div>
        <div class="fi-tile-num"><?= $e($peachNum) ?></div>
        <div class="fi-tile-sub"><?= $e($peachSub) ?></div>
      </div>
      <span class="fi-tile-link">مشاهده بیشتر ←</span>
    </a>
    <a class="fi-soft-tile fi-soft-tile--mint" href="<?= $e($mintHref) ?>">
      <span class="fi-tile-ico"><?= fi_icon(($canShop && $kpi['has_shop']) ? 'shopping-bag' : 'file-text', 19) ?></span>
      <div>
        <div class="fi-tile-num"><?= $e($mintNum) ?></div>
        <div class="fi-tile-sub"><?= $e($mintSub) ?></div>
      </div>
      <span class="fi-tile-link">مشاهده بیشتر ←</span>
    </a>
  </div>
</section>

<?php
$hasShopHero = ($canShop && $kpi['has_shop']);
$secondaryKpis = [];
if ($canForms && $hasShopHero) {
  $secondaryKpis[] = ['href' => '/modules/forms/admin.php', 'label' => 'پیام‌های جدید', 'val' => number_format($kpi['unread_forms']), 'icon' => 'inbox', 'warn' => $kpi['unread_forms'] > 0];
}
if ($canReviews) {
  $secondaryKpis[] = ['href' => '/modules/reviews/admin.php', 'label' => 'دیدگاه‌های باز', 'val' => number_format($kpi['pending_reviews']), 'icon' => 'star', 'warn' => $kpi['pending_reviews'] > 0];
}
if ($canBlog && $hasShopHero) {
  $secondaryKpis[] = ['href' => '/modules/blog/admin.php', 'label' => 'مقالات وبلاگ', 'val' => number_format($kpi['blog_posts']), 'icon' => 'pen-tool', 'warn' => false];
}
if ($canCampaigns) {
  $secondaryKpis[] = ['href' => '/modules/campaigns/admin.php', 'label' => 'کمپین‌های فعال', 'val' => number_format($kpi['campaigns']), 'icon' => 'megaphone', 'warn' => false];
}
?>
<?php if ($secondaryKpis): ?>
<section class="kpi-grid" aria-label="آمار تکمیلی">
  <?php foreach ($secondaryKpis as $sk): ?>
    <a class="kpi-card<?= $sk['warn'] ? ' warn' : '' ?>" href="<?= $e($sk['href']) ?>">
      <div class="kpi-card-body"><small><?= $e($sk['label']) ?></small><strong><?= $e($sk['val']) ?></strong></div>
      <span class="kpi-card-ico"><?= fi_icon($sk['icon'], 17) ?></span>
    </a>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<?php fi_dashboard_render_setup_checklist(FASTILIE_ROOT); ?>
<?php endif; ?>

<?php if (isset($_GET['onboarded']) && (string)$_GET['onboarded'] === '1'): ?>
<script nonce="<?= fi_csp_nonce() ?>">
document.addEventListener('DOMContentLoaded', () => {
  if (window.FastilieUX && typeof window.FastilieUX.toast === 'function') {
    window.FastilieUX.toast('سایت شما با موفقیت منتشر و راه‌اندازی شد!', 'ok', { label: 'مشاهده سایت زنده ↗', href: '/', target: '_blank' });
  }
  try { history.replaceState(null, '', '/admin/'); } catch (_) {}
});
</script>
<?php endif; ?>
<?php fi_admin_shell_end(); ?>
