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
if ($_SERVER['REQUEST_METHOD']==='POST' && !fi_logged_in()) {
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
    $_SESSION['fi_admin_role']=(string)($adm['role']??'owner');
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
<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ورود به پنل | Fastilie</title><link rel="icon" href="../assets/favicon.svg"><link rel="stylesheet" href="../assets/fi-tokens.css?v=<?= rawurlencode(FASTILIE_VERSION) ?>"><link rel="stylesheet" href="../assets/admin.css?v=<?= rawurlencode(FASTILIE_VERSION) ?>"><link rel="stylesheet" href="../assets/fi-ui.css?v=<?= rawurlencode(FASTILIE_VERSION) ?>"><link rel="stylesheet" href="../assets/admin-pages.css?v=<?= rawurlencode(FASTILIE_VERSION) ?>"><script nonce="<?= fi_csp_nonce() ?>">try{if(localStorage.getItem('fi_admin_theme')==='dark')document.documentElement.dataset.theme='dark';}catch(_){}</script>
</head>
<body class="fi-admin-body"><main class="fi-auth"><form method="post" action="<?= $e($loginAction) ?>" class="fi-auth-card"><input type="hidden" name="csrf" value="<?= $e(fi_csrf()) ?>">
<div class="fi-auth-head"><div class="fi-auth-mark"><img src="../assets/fastilie-logo.webp" alt="Fastilie"></div><h1>ورود به پنل مدیریت</h1><p>اطلاعات حساب مدیریت خود را وارد کنید</p></div>
<?php if($error):?><div class="fi-notice err" style="display:block;margin-bottom:14px;border-radius:10px"><?=$e($error)?></div><?php endif;?>
<label class="fi-field"><span>نام کاربری</span><input type="text" name="username" class="fi-input" dir="ltr" required autofocus autocomplete="username" placeholder="username"></label>
<label class="fi-field"><span>رمز عبور</span><div class="fi-pw-row"><input type="password" id="fiLoginPw" name="password" class="fi-input" dir="ltr" required autocomplete="current-password" placeholder="••••••••" style="padding-left:40px"><button type="button" class="fi-pw-toggle" id="fiPwBtn" aria-label="نمایش رمز"><?= function_exists('fi_icon') ? fi_icon('eye', 16) : '👁' ?></button></div></label>
<?php if($anyTotp):?><label class="fi-field"><span>کد تأیید دومرحله‌ای (2FA)</span><input type="text" name="totp_code" class="fi-input" dir="ltr" maxlength="16" autocomplete="one-time-code" placeholder="123456"></label><?php endif;?>
<button type="submit" class="fi-btn fi-btn--primary fi-auth-submit">ورود به پنل</button>
</form><div class="fi-auth-foot"><a href="/">→ بازگشت به وب‌سایت</a></div></main>
<script nonce="<?= fi_csp_nonce() ?>">document.getElementById('fiPwBtn')?.addEventListener('click',()=>{const i=document.getElementById('fiLoginPw');if(i)i.type=i.type==='password'?'text':'password';});</script>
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

$quickPages = [];
if ($canContent) {
  $quickPages = fi_pages_read(FASTILIE_ROOT)['pages'] ?? [];
  if (function_exists('fi_seo_discover_html_pages')) {
    $seenUrls = [];
    foreach ($quickPages as $qp) { $seenUrls[(string)($qp['url'] ?? '/')] = true; }
    foreach (fi_seo_discover_html_pages(FASTILIE_ROOT) as $hp) {
      $hu = (string)($hp['url'] ?? '/');
      if (!isset($seenUrls[$hu])) {
        $quickPages[] = ['slug' => trim($hu, '/'), 'url' => $hu, 'title' => (string)($hp['title'] ?? '')];
        $seenUrls[$hu] = true;
      }
    }
  }
  if (!$quickPages) $quickPages = [['slug' => '', 'url' => '/', 'title' => 'صفحه اصلی']];
}

$dashUser = fi_admin_username() ?: 'owner';
$roleLabel = FASTILIE_ROLE_LABELS[fi_admin_role()] ?? fi_admin_role();
$profState = function_exists('fi_profile_read') ? fi_profile_read(FASTILIE_ROOT) : ['profile' => 'corporate'];
$profKey = (string)($profState['profile'] ?? 'corporate');
$profShort = (defined('FASTILIE_PROFILES') && isset(FASTILIE_PROFILES[$profKey]['label'])) ? (string)FASTILIE_PROFILES[$profKey]['label'] : ($profKey === 'ecommerce' ? 'فروشگاهی' : 'شرکتی / شخصی');
$dbDriverLbl = strtoupper((string)(function_exists('fi_db_config_public') ? (fi_db_config_public(FASTILIE_ROOT)['driver'] ?? 'json') : 'json'));
$maintOn = function_exists('fi_maintenance_read') && !empty(fi_maintenance_read(FASTILIE_ROOT)['enabled']);

$dashShortcuts = [];
if ($canShop) $dashShortcuts[] = ['href' => '/modules/shop/admin.php?tab=orders', 'icon' => 'shopping-bag', 'title' => 'سفارش‌ها و فروش', 'desc' => 'بررسی سفارش‌های جدید، تأیید فیش و تغییر وضعیت ارسال'];
if ($canShop) $dashShortcuts[] = ['href' => '/modules/shop/admin.php?tab=products', 'icon' => 'tag', 'title' => 'محصولات فروشگاه', 'desc' => 'افزودن، ویرایش قیمت، موجودی و دسته‌بندی محصولات'];
if ($canContent) $dashShortcuts[] = ['href' => '/admin/visual-editor.php', 'icon' => 'palette', 'title' => 'ویرایشگر بصری', 'desc' => 'ویرایش زنده متن‌ها، تصاویر و لینک‌های صفحات سایت'];
if ($canSite) $dashShortcuts[] = ['href' => '/admin/site.php', 'icon' => 'globe', 'title' => 'قالب و صفحات سایت', 'desc' => 'مدیریت صفحات، آپلود قالب HTML و مرکز اتصال'];
if ($canBlog) $dashShortcuts[] = ['href' => '/modules/blog/admin.php', 'icon' => 'pen-tool', 'title' => 'وبلاگ و مقالات', 'desc' => 'نگارش، پیش‌نمایش زنده و تنظیم سئوی اختصاصی مقالات'];
if ($canMedia) $dashShortcuts[] = ['href' => '/modules/media/admin.php', 'icon' => 'image', 'title' => 'کتابخانه رسانه', 'desc' => 'آپلود سریع، سازمان‌دهی پوشه‌ها و استفاده در صفحات'];
if ($canSeo) $dashShortcuts[] = ['href' => '/admin/seo.php', 'icon' => 'search', 'title' => 'سئو و ریدایرکت‌ها', 'desc' => 'عنوان و متای صفحات، نقشه سایت و ریدایرکت ۳۰۱/۴۱۰'];
if ($canSettings) $dashShortcuts[] = ['href' => '/admin/fonts.php', 'icon' => 'settings', 'title' => 'تنظیمات و سیستم', 'desc' => 'فونت‌ها، بکاپ دیتابیس، امنیت 2FA و بروزرسانی هسته'];

fi_admin_shell_start('داشبورد', 'dashboard', [
  'topbar_actions' => $canContent ? '<a class="fi-btn fi-btn--primary fi-btn--sm" href="/admin/visual-editor.php">' . fi_icon('palette', 15) . '<span>ویرایشگر بصری</span></a>' : '',
]);
?>

<section class="fi-dash-hero" id="dashWelcomeHero" aria-label="وضعیت کلی سایت">
  <div class="fi-dash-hero-main">
    <h2 class="fi-dash-hero-title">
      <span>خوش آمدید، <?= $e($dashUser) ?></span>
      <span class="fi-badge fi-badge--neutral"><?= $e($roleLabel) ?></span>
      <?php if ($maintOn): ?><span class="fi-badge fi-badge--warn">حالت تعمیر فعال است</span><?php endif; ?>
    </h2>
    <p class="fi-dash-hero-sub">نمای سریع وضعیت سایت، پیام‌های نیازمند بررسی و دسترسی مستقیم به بخش‌های اصلی پنل.</p>
  </div>
  <div class="fi-dash-pills">
    <span class="fi-badge fi-badge--ok">پروفایل: <?= $e($profShort) ?></span>
    <span class="fi-badge fi-badge--neutral">موتور: <?= $e($dbDriverLbl) ?></span>
    <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/" target="_blank" rel="noopener"><?= fi_icon('external-link', 14) ?><span>مشاهده سایت</span></a>
  </div>
</section>
<?php if (fi_admin_role() === 'shop_manager' && !$canShop): ?>
<div class="fi-notice warn" style="display:block;margin-bottom:14px;border-radius:10px;">ماژول <strong>فروشگاه</strong> در حال حاضر غیرفعال است (پروفایل سایت روی حالت «<?= $e($profShort) ?>» قرار دارد). برای دسترسی به سفارش‌ها و محصولات، مالک اصلی سایت باید ماژول فروشگاه و دیتابیس SQL را فعال کند.</div>
<?php elseif (fi_admin_role() === 'shop_manager' && $canShop && !$kpi['has_shop']): ?>
<div class="fi-notice warn" style="display:block;margin-bottom:14px;border-radius:10px;">دیتابیس SQL برای فروشگاه فعال نیست (موتور فعلی: <strong><?= $e($dbDriverLbl) ?></strong>). برای ثبت و مشاهده سفارش‌ها، مالک سایت باید موتور دیتابیس را روی SQLite یا MySQL تنظیم کند.</div>
<?php endif; ?>

<section class="kpi-grid" aria-label="آمار کلیدی">
  <?php if ($canShop && $kpi['has_shop']): ?>
    <a class="kpi-card" href="/modules/shop/admin.php?tab=orders">
      <div class="kpi-card-body"><small>فروش کل پرداخت‌شده</small><strong><?= number_format($kpi['revenue']) ?> تومان</strong></div>
      <span class="kpi-card-ico"><?= fi_icon('shopping-bag', 17) ?></span>
    </a>
    <a class="kpi-card<?= $kpi['pending_orders'] > 0 ? ' warn' : '' ?>" href="/modules/shop/admin.php?tab=orders">
      <div class="kpi-card-body"><small>سفارش‌های باز</small><strong><?= number_format($kpi['pending_orders']) ?></strong></div>
      <span class="kpi-card-ico"><?= fi_icon('activity', 17) ?></span>
    </a>
    <a class="kpi-card<?= $kpi['low_stock'] > 0 ? ' warn' : '' ?>" href="/modules/shop/admin.php?tab=products">
      <div class="kpi-card-body"><small>محصولات</small><strong><?= number_format($kpi['products']) ?></strong></div>
      <span class="kpi-card-ico"><?= fi_icon('tag', 17) ?></span>
    </a>
  <?php endif; ?>
  <?php if ($canForms): ?>
    <a class="kpi-card<?= $kpi['unread_forms'] > 0 ? ' warn' : '' ?>" href="/modules/forms/admin.php">
      <div class="kpi-card-body"><small>پیام‌های جدید</small><strong><?= number_format($kpi['unread_forms']) ?></strong></div>
      <span class="kpi-card-ico"><?= fi_icon('inbox', 17) ?></span>
    </a>
  <?php endif; ?>
  <?php if ($canReviews): ?>
    <a class="kpi-card<?= $kpi['pending_reviews'] > 0 ? ' warn' : '' ?>" href="/modules/reviews/admin.php">
      <div class="kpi-card-body"><small>دیدگاه‌های باز</small><strong><?= number_format($kpi['pending_reviews']) ?></strong></div>
      <span class="kpi-card-ico"><?= fi_icon('star', 17) ?></span>
    </a>
  <?php endif; ?>
  <?php if ($canBlog): ?>
    <a class="kpi-card" href="/modules/blog/admin.php">
      <div class="kpi-card-body"><small>مقالات وبلاگ</small><strong><?= number_format($kpi['blog_posts']) ?></strong></div>
      <span class="kpi-card-ico"><?= fi_icon('pen-tool', 17) ?></span>
    </a>
  <?php endif; ?>
  <?php if ($canCampaigns): ?>
    <a class="kpi-card" href="/modules/campaigns/admin.php">
      <div class="kpi-card-body"><small>کمپین‌های فعال</small><strong><?= number_format($kpi['campaigns']) ?></strong></div>
      <span class="kpi-card-ico"><?= fi_icon('megaphone', 17) ?></span>
    </a>
  <?php endif; ?>
</section>

<?php require_once __DIR__ . '/views/setup-checklist.php'; fi_dashboard_render_setup_checklist(FASTILIE_ROOT); ?>

<?php if ($dashShortcuts): ?>
<section class="fi-dash-shortcuts" id="dashQuickAccess" aria-label="دسترسی سریع به بخش‌های پنل">
  <?php foreach ($dashShortcuts as $sc): ?>
    <a class="fi-dash-tile" href="<?= $e($sc['href']) ?>">
      <span class="fi-dash-tile-ico"><?= fi_icon($sc['icon'], 18) ?></span>
      <span class="fi-dash-tile-body">
        <strong><?= $e($sc['title']) ?></strong>
        <span><?= $e($sc['desc']) ?></span>
      </span>
    </a>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if (($canShop && $kpi['has_shop']) || $canForms || $canReviews): ?>
<section class="dash-feeds">
  <?php if ($canShop && $kpi['has_shop']): ?>
    <div class="fi-card" style="margin-bottom:0">
      <div class="fi-card-hd">
        <h2 class="fi-card-title">سفارش‌های باز</h2>
        <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/shop/admin.php?tab=orders">همه سفارش‌ها</a>
      </div>
      <?php if (!$recentOrders): ?>
        <div class="fi-dash-empty"><?= fi_icon('check-circle', 16) ?><span>سفارشی در انتظار بررسی نیست.</span></div>
      <?php else: ?>
        <div class="feed-list">
          <?php foreach ($recentOrders as $ord): ?>
            <div class="feed-row">
              <div><b>#<?= $e($ord['order_number'] ?? $ord['id']) ?> — <?= $e($ord['customer_name'] ?? 'مشتری') ?></b><small><?= number_format((int)($ord['total'] ?? 0)) ?> تومان</small></div>
              <span class="fi-badge fi-badge--warn"><?= $e($ord['payment_status'] === 'awaiting_verification' ? 'بررسی فیش' : ($ord['order_status'] ?? 'جدید')) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($canForms || $canReviews): ?>
    <div class="fi-card" style="margin-bottom:0">
      <div class="fi-card-hd">
        <h2 class="fi-card-title">پیام‌ها و دیدگاه‌های جدید</h2>
        <?php if ($canForms): ?><a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/forms/admin.php">صندوق فرم‌ها</a><?php endif; ?>
      </div>
      <?php if (!$unreadEntries && !$pendingReviews): ?>
        <div class="fi-dash-empty"><?= fi_icon('check-circle', 16) ?><span>مورد جدیدی برای بررسی نیست.</span></div>
      <?php else: ?>
        <div class="feed-list">
          <?php foreach ($unreadEntries as $fe): ?>
            <div class="feed-row">
              <div><b>پیام فرم <?= $e($fe['label'] ?? $fe['form']) ?></b><small dir="ltr"><?= $e($fe['page']) ?></small></div>
              <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/forms/admin.php?form=<?= rawurlencode($fe['form']) ?>"><?= fi_icon('eye', 14) ?><span>مشاهده</span></a>
            </div>
          <?php endforeach; ?>
          <?php foreach ($pendingReviews as $rv): ?>
            <div class="feed-row">
              <div><b>دیدگاه از <?= $e($rv['author_name'] ?? 'کاربر') ?></b><small><?= $e(mb_substr((string)($rv['body'] ?? ''), 0, 55)) ?></small></div>
              <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/reviews/admin.php"><?= fi_icon('eye', 14) ?><span>بررسی</span></a>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($canContent): ?>
<section class="fi-card">
  <div class="fi-card-hd">
    <div><h2 class="fi-card-title">دسترسی سریع به صفحات سایت</h2><p class="fi-card-sub">هر صفحه را مستقیم در ویرایشگر بصری باز کنید یا نسخه زنده آن را ببینید.</p></div>
    <?php if ($canSite): ?><a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/site.php">مدیریت قالب و همه صفحات ←</a><?php endif; ?>
  </div>
  <div class="fi-table-wrap">
    <table class="fi-table fi-zebra">
      <thead><tr><th>عنوان صفحه</th><th>نشانی</th><th style="width:210px">عملیات</th></tr></thead>
      <tbody>
        <?php foreach (array_slice($quickPages, 0, 10) as $pg): $u = (string)($pg['url'] ?? '/'); ?>
          <tr>
            <td><strong><?= $e(($pg['title'] ?? '') !== '' ? $pg['title'] : ($u === '/' ? 'صفحه اصلی' : ltrim($u, '/'))) ?></strong></td>
            <td dir="ltr" style="color:var(--fi-muted);font-size:12px"><?= $e($u) ?></td>
            <td>
              <div class="fi-row-actions">
                <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/visual-editor.php?url=<?= rawurlencode($u) ?>"><?= fi_icon('edit-3', 14) ?><span>ویرایش بصری</span></a>
                <a class="fi-btn fi-btn--secondary fi-btn--sm" href="<?= $e($u) ?>" target="_blank" rel="noopener"><?= fi_icon('external-link', 14) ?><span>مشاهده</span></a>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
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
