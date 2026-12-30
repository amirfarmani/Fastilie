<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';
require_once __DIR__ . '/layout.php';
require_once dirname(__DIR__) . '/onboarding-helper.php';
fi_require_admin_page();
if (function_exists('fi_admin_can') && !fi_admin_can('site') && (!function_exists('fi_admin_role') || fi_admin_role() !== 'owner')) {
  http_response_code(403); exit('شما دسترسی مدیریت راه‌اندازی سایت را ندارید.');
}
fi_admin_send_security_headers();

$doneFlag = FASTILIE_ROOT . '/storage/onboarding-done.flag';
if ($_SERVER['REQUEST_METHOD'] === 'GET' && is_file($doneFlag)) {
  header('Location: /admin/', true, 302);
  exit;
}
if (!is_file($doneFlag) && function_exists('fi_reauth_grant')) fi_reauth_grant();

$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$ver = rawurlencode(FASTILIE_VERSION);
$rawStep = max(1, min(3, (int)($_GET['step'] ?? 1)));
$step = ($rawStep === 3) ? 2 : $rawStep;
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals(fi_csrf(), (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('Invalid CSRF token.'); }
  $act = (string)($_POST['onboarding_action'] ?? $_POST['action'] ?? '');

  if ($act === 'skip') {
    @file_put_contents($doneFlag, gmdate('c'), LOCK_EX);
    header('Location: /admin/', true, 302); exit;
  }

  if ($act === 'save_step1' || $act === 'choose_type') {
    $siteType = (string)($_POST['site_type'] ?? 'personal');
    $siteName = trim((string)($_POST['site_name'] ?? '')) ?: 'سایت من';
    fi_update_content(static function (array $d) use ($siteName, $siteType): array {
      $d['content']['site_name'] = $siteName;
      $d['site_type'] = in_array($siteType, ['shop', 'blog', 'personal'], true) ? $siteType : 'personal';
      return $d;
    });
    if ($siteType === 'shop' && function_exists('fi_profile_apply')) {
      fi_profile_apply('ecommerce', FASTILIE_ROOT);
    } elseif ($siteType !== 'shop' && function_exists('fi_profile_apply') && (!fi_db_is_sql(FASTILIE_ROOT) || !empty(fi_profile_read(FASTILIE_ROOT)['configured']))) {
      fi_profile_apply('corporate', FASTILIE_ROOT);
    }
    if (!empty($_POST['ajax'])) {
      header('Content-Type: application/json; charset=utf-8');
      echo json_encode(['ok' => true, 'site_type' => $siteType, 'site_name' => $siteName], JSON_UNESCAPED_UNICODE);
      exit;
    }
    header('Location: /admin/onboarding.php?step=2', true, 302); exit;
  }

  if ($act === 'install_starter' || $act === 'use_starter') {
    if (is_file($doneFlag) && function_exists('fi_require_reauth')) fi_require_reauth();
    require_once dirname(__DIR__) . '/starter-theme.php';
    $d = fi_read();
    $siteName = trim((string)($_POST['site_name'] ?? $d['content']['site_name'] ?? '')) ?: 'سایت من';
    $siteType = (string)($_POST['site_type'] ?? $d['site_type'] ?? 'personal');
    if (isset($_POST['site_name']) || isset($_POST['site_type'])) {
      fi_update_content(static function (array $doc) use ($siteName, $siteType): array {
        $doc['content']['site_name'] = $siteName;
        $doc['site_type'] = in_array($siteType, ['shop', 'blog', 'personal'], true) ? $siteType : 'personal';
        return $doc;
      });
      if ($siteType === 'shop' && function_exists('fi_profile_apply')) fi_profile_apply('ecommerce', FASTILIE_ROOT);
    }
    $withShop = ($siteType === 'shop') || (function_exists('fi_db_is_sql') && fi_db_is_sql());
    $res = fi_install_starter_theme(FASTILIE_ROOT, $siteName, $withShop);
    if (!empty($res['ok'])) { header('Location: /admin/onboarding.php?step=3', true, 302); exit; }
    $err = (string)($res['error'] ?? 'نصب قالب آماده ناموفق بود.');
    $step = 1;
  }

  if ($act === 'start_wp_migration') {
    require_once dirname(__DIR__) . '/starter-theme.php';
    $d = fi_read();
    $siteName = trim((string)($d['content']['site_name'] ?? '')) ?: 'سایت من';
    $withShop = (($d['site_type'] ?? '') === 'shop') || (function_exists('fi_db_is_sql') && fi_db_is_sql());
    if (!is_file(FASTILIE_ROOT . '/index.html')) {
      fi_install_starter_theme(FASTILIE_ROOT, $siteName, $withShop);
    }
    if (function_exists('fi_profile_read') && function_exists('fi_profile_apply')) {
      $prof = fi_profile_read(FASTILIE_ROOT);
      $curProfile = (string)($prof['profile'] ?? ($withShop ? 'ecommerce' : 'corporate'));
      $curMods = is_array($prof['modules'] ?? null) ? $prof['modules'] : [];
      $curMods['wp-migrator'] = true;
      fi_profile_apply($curProfile, FASTILIE_ROOT, $curMods);
    }
    @file_put_contents($doneFlag, gmdate('c'), LOCK_EX);
    header('Location: /modules/wp-migrator/admin.php', true, 302);
    exit;
  }

  if ($act === 'sync_publish') {
    if (is_file($doneFlag) && function_exists('fi_require_reauth')) fi_require_reauth();
    $seedDemo = !empty($_POST['seed_demo']);
    $syncResult = fi_onboarding_sync_publish(FASTILIE_ROOT, $seedDemo);
    if (!empty($_POST['ajax'])) {
      header('Content-Type: application/json; charset=utf-8');
      if (!empty($syncResult['ok'])) {
        echo json_encode(['ok' => true, 'redirect' => '/admin/?onboarded=1', 'counts' => $syncResult['counts'] ?? []], JSON_UNESCAPED_UNICODE);
      } else {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => (string)($syncResult['message'] ?? $syncResult['error'] ?? 'انتشار نهایی ناموفق بود.')], JSON_UNESCAPED_UNICODE);
      }
      exit;
    }
    if (!empty($syncResult['ok'])) { header('Location: /admin/?onboarded=1', true, 302); exit; }
    $err = (string)($syncResult['message'] ?? $syncResult['error'] ?? 'انتشار نهایی ناموفق بود.');
    $step = 2;
  }

  if ($act === 'finish') {
    @file_put_contents($doneFlag, gmdate('c'), LOCK_EX);
    header('Location: /admin/index.php', true, 302); exit;
  }
}

$d = fi_read();
$siteName = trim((string)($d['content']['site_name'] ?? '')) ?: 'سایت من';
$siteType = (string)($d['site_type'] ?? (fi_db_is_sql() ? 'shop' : 'personal'));
$aiPrompt = fi_onboarding_ai_prompt($siteType, $siteName);
$aiPromptsMap = [
  'personal' => fi_onboarding_ai_prompt('personal', '__SITE_NAME__'),
  'blog' => fi_onboarding_ai_prompt('blog', '__SITE_NAME__'),
  'shop' => fi_onboarding_ai_prompt('shop', '__SITE_NAME__'),
];
$health = fi_onboarding_theme_health(FASTILIE_ROOT);
$hasStaged = ($health['source'] ?? '') === 'staging';
$progressPct = $step === 1 ? 45 : 90;
$stepTitles = [1 => 'تنظیمات و قالب', 2 => 'پیش‌نمایش و انتشار'];
$icoGlobe = function_exists('fi_icon') ? fi_icon('globe', 20) : '';
$icoBag = function_exists('fi_icon') ? fi_icon('shopping-bag', 20) : '';
$icoCode = function_exists('fi_icon') ? fi_icon('code', 20) : '';
$icoSpark = function_exists('fi_icon') ? fi_icon('sparkles', 20) : '';
$icoCopy = function_exists('fi_icon') ? fi_icon('copy', 15) : '';
$icoUp = function_exists('fi_icon') ? fi_icon('upload-cloud', 24) : '';
$icoExt = function_exists('fi_icon') ? fi_icon('external-link', 14) : '';
$icoSun = function_exists('fi_icon') ? fi_icon('sun', 16) : '';
$icoMoon = function_exists('fi_icon') ? fi_icon('moon', 16) : '';
$previewPages = is_array($health['pages'] ?? null) ? $health['pages'] : [];
$initialPreviewUrl = !empty($previewPages[0]['preview_url']) ? (string)$previewPages[0]['preview_url'] : (string)($health['preview_url'] ?? '/');
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>راه‌اندازی سریع | Fastilie</title>
<link rel="icon" href="/assets/favicon.svg">
<link rel="stylesheet" href="/assets/fi-design.css?v=<?= $ver ?>">
<script nonce="<?= fi_csp_nonce() ?>">try{if(localStorage.getItem('fi_admin_theme')==='dark')document.documentElement.dataset.theme='dark';}catch(_){}</script>
<style>
  body.ob-body{margin:0;min-height:100vh;background:var(--fi-bg,#f6f6fb);color:var(--fi-text,#181826)} .ob-topbar{position:sticky;top:0;z-index:20;background:var(--fi-surface,#fff);border-bottom:1px solid var(--fi-border)}
  .ob-topbar-in{max-width:1180px;margin:0 auto;height:62px;padding:0 22px;display:flex;align-items:center;justify-content:space-between;gap:14px} .ob-brand{display:flex;align-items:center;gap:9px;text-decoration:none;color:var(--fi-text)}
  .ob-brand img{width:30px;height:30px;border-radius:8px} .ob-brand strong{font-size:14.5px;font-weight:800} .ob-stepper{display:flex;align-items:center;gap:8px}
  .ob-st{display:inline-flex;align-items:center;gap:7px;padding:6px 13px;border-radius:99px;font-size:12px;font-weight:700;color:var(--fi-muted);text-decoration:none;border:1px solid transparent;transition:background .15s,border-color .15s}
  .ob-st i{width:20px;height:20px;border-radius:50%;display:grid;place-items:center;font-style:normal;font-size:11px;font-weight:800;background:var(--fi-surface-alt);border:1px solid var(--fi-border);color:var(--fi-muted)}
  .ob-st.active{background:var(--fi-primary-soft);color:var(--fi-primary);border-color:var(--fi-primary-border)} .ob-st.active i{background:var(--fi-primary);border-color:var(--fi-primary);color:var(--fi-on-primary,#fff)}
  .ob-st.done{color:var(--fi-ok-fg,#15803d)} .ob-st.done i{background:var(--fi-ok-bg);border-color:var(--fi-ok-bd);color:var(--fi-ok-fg,#15803d)}
  .ob-prog-track{height:3px;background:var(--fi-border);overflow:hidden} .ob-prog-fill{height:100%;background:var(--fi-primary);transition:width .25s ease} .ob-prog-fill.done{background:#16a34a}
  .ob-wrap{max-width:1180px;margin:0 auto;padding:24px 20px 48px} .ob-wrap.ob-wide{max-width:min(1680px,97vw)}
  .ob-card{max-width:780px;margin:0 auto;background:var(--fi-surface);border:1px solid var(--fi-border);border-radius:var(--fi-radius-card,24px);padding:28px 30px;box-shadow:var(--fi-shadow-card)}
  .ob-h1{margin:0 0 6px;font-size:19px;font-weight:800;color:var(--fi-text)} .ob-lead{margin:0 0 22px;font-size:13px;color:var(--fi-muted);line-height:1.75}
  .ob-sec{padding-top:18px;margin-top:18px;border-top:1px solid var(--fi-border)} .ob-sec:first-of-type{padding-top:0;margin-top:0;border-top:0}
  .ob-sec-hd{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px} .ob-sec-hd h2{margin:0;font-size:14px;font-weight:800;color:var(--fi-text)} .ob-sec-hd span{font-size:11.5px;color:var(--fi-muted)}
  .ob-field{margin-bottom:14px} .ob-lbl{display:block;font-size:12.5px;font-weight:700;color:var(--fi-text);margin-bottom:6px}
  .ob-inp{width:100%;height:42px;border:1.5px solid var(--fi-border-strong);border-radius:10px;padding:0 13px;background:var(--fi-input-bg,#fff);color:var(--fi-text);font:inherit;font-size:13.5px;outline:none}
  .ob-inp:focus-visible{border-color:var(--fi-border-strong);outline:1px solid var(--fi-primary);outline-offset:2px;box-shadow:none} .ob-grid2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
  .ob-rcard{position:relative;display:flex;align-items:flex-start;gap:12px;border:1.5px solid var(--fi-border);border-radius:13px;padding:15px 16px;cursor:pointer;background:var(--fi-surface);transition:border-color .15s,background .15s}
  .ob-rcard:hover{border-color:var(--fi-primary);background:var(--fi-surface-alt)} .ob-rcard:has(input:checked){border-color:var(--fi-primary);background:var(--fi-primary-soft)} .ob-rcard input{position:absolute;opacity:0;pointer-events:none}
  .ob-rcard-ico{width:40px;height:40px;border-radius:10px;background:var(--fi-surface-alt);color:var(--fi-primary);display:grid;place-items:center;flex:none;border:1px solid var(--fi-border)} .ob-rcard:has(input:checked) .ob-rcard-ico{background:var(--fi-primary);color:var(--fi-on-primary,#fff);border-color:var(--fi-primary)}
  .ob-rcard-txt{flex:1;min-width:0} .ob-rcard-txt strong{display:block;font-size:13.5px;font-weight:800;color:var(--fi-text);margin-bottom:3px} .ob-rcard-txt p{margin:0;font-size:11.8px;color:var(--fi-muted);line-height:1.65}
  .ob-rdot{width:18px;height:18px;border-radius:50%;border:2px solid var(--fi-border-strong);flex:none;margin-top:2px} .ob-rcard:has(input:checked) .ob-rdot{border-color:var(--fi-primary);background:var(--fi-primary);box-shadow:inset 0 0 0 3px var(--fi-surface)}
  .ob-amber{display:flex;align-items:flex-start;gap:10px;padding:13px 15px;border-radius:11px;background:var(--fi-warn-bg);border:1.5px solid var(--fi-warn-bd);color:var(--fi-warn-fg);margin:14px 0 12px;cursor:pointer}
  .ob-amber input{width:17px;height:17px;margin-top:2px;accent-color:#d97706;flex:none} .ob-amber span{font-size:12.5px;font-weight:700;line-height:1.65}
  .ob-amber-link{background:none;border:0;padding:0;color:inherit;text-decoration:underline;font:inherit;font-weight:800;cursor:pointer;margin-inline-start:6px}
  .ob-drop{border:2px dashed var(--fi-border-strong);border-radius:13px;padding:24px 18px;text-align:center;background:var(--fi-surface-alt);cursor:pointer;transition:border-color .15s,background .15s}
  .ob-drop:hover,.ob-drop.drag{border-color:var(--fi-primary);background:var(--fi-primary-soft)} .ob-drop.is-ready{border-style:solid;border-color:#16a34a;background:var(--fi-ok-bg,#f0fdf4)}
  .ob-drop-ico{width:44px;height:44px;border-radius:12px;background:var(--fi-primary-soft);color:var(--fi-primary);display:grid;place-items:center;margin:0 auto 10px}
  .ob-term{margin-top:12px;background:#161427;color:rgba(255,255,255,.94);border:1px solid #2a2744;border-radius:13px;overflow:hidden}
  .ob-term-hd{padding:11px 15px;border-bottom:1px solid rgba(255,255,255,.09);display:flex;align-items:center;justify-content:space-between;gap:10px} .ob-term-hd strong{font-size:13px;font-weight:800;color:#fff}
  .ob-copy-btn{display:inline-flex;align-items:center;gap:6px;padding:6px 13px;border-radius:8px;border:1px solid rgba(255,255,255,.28);background:rgba(255,255,255,.12);color:#fff;font:inherit;font-size:12px;font-weight:700;cursor:pointer}
  .ob-copy-btn:hover{background:var(--fi-primary);border-color:var(--fi-primary);color:var(--fi-on-primary)} .ob-copy-btn.ok{background:#16a34a;border-color:#22c55e}
  .ob-prompt{width:100%;min-height:210px;border:0;padding:14px 16px;font:inherit;font-size:12px;line-height:1.85;background:transparent;color:rgba(255,255,255,.9);resize:vertical;outline:none}
  .ob-term-ft{padding:10px 15px;border-top:1px solid rgba(255,255,255,.08);font-size:11.5px;color:#a5a9c7}
  .ob-footbar{margin-top:22px;padding-top:18px;border-top:1px solid var(--fi-border);display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
  .ob-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:10px 18px;border-radius:10px;border:1px solid var(--fi-border-strong);background:var(--fi-surface);color:var(--fi-text);font:inherit;font-size:13px;font-weight:700;cursor:pointer;text-decoration:none}
  .ob-btn:hover{border-color:var(--fi-primary);background:var(--fi-surface-alt)} .ob-btn.primary{background:var(--fi-primary);border-color:var(--fi-primary);color:var(--fi-on-primary,#fff);padding:10px 22px}
  .ob-btn.primary:hover{background:var(--fi-primary-hover)} .ob-btn.primary:disabled{opacity:.48;cursor:not-allowed}
  .ob-btn.ghost{border-color:transparent;background:transparent;color:var(--fi-muted);padding:7px 11px;font-size:12.5px} .ob-btn.ghost:hover{color:var(--fi-text);background:var(--fi-surface-alt)}
  .ob-notice{max-width:780px;margin:0 auto 16px;padding:11px 15px;border-radius:11px;font-size:13px;line-height:1.7} .ob-notice.err{background:var(--fi-err-bg);color:var(--fi-err-fg);border:1px solid var(--fi-err-bd)}
  .ob-step2{display:grid;grid-template-columns:320px minmax(0,1fr);gap:18px;align-items:start} .ob-side{background:var(--fi-surface,#fff);border:1px solid var(--fi-border);border-radius:16px;padding:20px}
  .ob-role-list{list-style:none;margin:10px 0 12px;padding:0;display:grid;grid-template-columns:1fr 1fr;gap:7px} .ob-role-item{display:flex;align-items:center;gap:6px;padding:7px 9px;border-radius:10px;background:var(--fi-surface-alt);border:1px solid var(--fi-border);font-size:11.5px;min-width:0}
  .ob-role-dot{width:19px;height:19px;border-radius:50%;display:grid;place-items:center;font-size:10.5px;font-weight:800;flex:none} .ob-role-dot.ok{background:var(--fi-ok-bg,#dcfce7);color:var(--fi-ok-fg,#15803d)} .ob-role-dot.neu{background:var(--fi-surface);color:var(--fi-muted);border:1px solid var(--fi-border)}
  .ob-files-list{list-style:none;margin:0 0 12px;padding:0;max-height:220px;overflow-y:auto;display:grid;gap:5px}
  .ob-file-btn{width:100%;display:flex;align-items:center;justify-content:space-between;gap:8px;padding:7px 10px;border-radius:8px;border:1px solid var(--fi-border);background:var(--fi-surface-alt);color:var(--fi-text);font:inherit;font-size:11.5px;cursor:pointer;text-align:right}
  .ob-file-btn:hover,.ob-file-btn.active{border-color:var(--fi-primary);background:var(--fi-primary-soft);color:var(--fi-primary)}
  .ob-seed-box{display:flex;align-items:flex-start;gap:10px;padding:12px 13px;border-radius:11px;background:var(--fi-surface-alt);border:1px solid var(--fi-border);margin:12px 0 14px;cursor:pointer}
  .ob-seed-box input{width:17px;height:17px;margin-top:2px;accent-color:var(--fi-primary);flex:none} .ob-seed-box span{font-size:12px;line-height:1.65;color:var(--fi-text)}
  .ob-browser{min-width:0;background:var(--fi-surface,#fff);border:1px solid var(--fi-border);border-radius:16px;overflow:hidden}
  .ob-browser-bar{padding:10px 14px;border-bottom:1px solid var(--fi-border);display:flex;align-items:center;justify-content:space-between;gap:12px;background:var(--fi-surface-alt)}
  .ob-ptabs{display:flex;align-items:center;gap:6px;flex:1;min-width:0;overflow-x:auto;scrollbar-width:thin;padding-bottom:2px}
  .ob-ptab{white-space:nowrap;flex:none;padding:6px 12px;border-radius:8px;border:1px solid transparent;background:transparent;color:var(--fi-muted);font:inherit;font-size:12px;font-weight:700;cursor:pointer}
  .ob-ptab.active{background:var(--fi-surface);color:var(--fi-primary);border-color:var(--fi-border)} .ob-vp-wrap{padding:12px;background:var(--fi-bg);overflow:auto}
  .ob-iframe{width:100%;max-width:100%;height:680px;display:block;margin-inline:auto;border:1px solid var(--fi-border);border-radius:11px;background:var(--fi-surface);transition:width .2s ease}
  .ob-iframe.tablet{width:768px;max-width:100%} .ob-iframe.mobile{width:390px;max-width:100%}
  .ob-up-prog{display:none;margin-top:10px;padding:10px 12px;border-radius:10px;background:var(--fi-surface-alt);border:1px solid var(--fi-border)} .ob-up-prog.show{display:block}
  .ob-up-row{display:flex;align-items:center;justify-content:space-between;font-size:12px;font-weight:700;color:var(--fi-text);margin-bottom:6px}
  .ob-pub-prog{display:none;background:var(--fi-primary-soft);border:1.5px solid var(--fi-primary);border-radius:12px;padding:14px;margin-top:12px} .ob-hide{display:none!important}
  @media(max-width:920px){.ob-step2,.ob-grid2{grid-template-columns:1fr}.ob-stepper{display:none}.ob-card{padding:20px 18px}}
</style>
</head>
<body class="ob-body" data-accent="<?= $e(function_exists('fi_admin_accent_read') ? fi_admin_accent_read(FASTILIE_ROOT) : 'charcoal') ?>">
<header class="ob-topbar">
  <div class="ob-topbar-in">
    <a class="ob-brand" href="/admin/"><span class="fi-brand-mark" aria-hidden="true">ف</span><strong>راه‌اندازی سریع Fastilie</strong></a>
    <nav class="ob-stepper" aria-label="مراحل راه‌اندازی">
      <?php for ($i = 1; $i <= 2; $i++): $cls = ($i < $step) ? 'done' : ($i === $step ? 'active' : ''); ?>
        <a class="ob-st <?= $cls ?>" href="/admin/onboarding.php?step=<?= $i ?>"><i><?= ($i < $step) ? '✓' : $i ?></i><span><?= $e($stepTitles[$i]) ?></span></a>
      <?php endfor; ?>
    </nav>
    <div style="display:flex;align-items:center;gap:6px">
      <button type="button" class="fi-theme-btn" id="fiThemeToggle" title="تغییر تم شب و روز" aria-label="تغییر تم شب و روز"><span class="fi-ico-moon"><?= $icoMoon ?></span><span class="fi-ico-sun"><?= $icoSun ?></span></button>
      <form method="post" style="margin:0"><input type="hidden" name="csrf" value="<?= $e(fi_csrf()) ?>"><input type="hidden" name="action" value="skip"><button type="submit" class="ob-btn ghost">رد شدن</button></form>
    </div>
  </div>
  <div class="ob-prog-track"><div class="ob-prog-fill" style="width:<?= $progressPct ?>%"></div></div>
</header>

<main class="ob-wrap<?= $step === 2 ? ' ob-wide' : '' ?>">
  <?php if ($err !== ''): ?><div class="ob-notice err"><?= $e($err) ?></div><?php endif; ?>

  <?php if ($step === 1): ?>
    <section class="ob-card">
      <h1 class="ob-h1">راه‌اندازی سایت در ۲ مرحله ساده</h1>
      <p class="ob-lead">ابتدا نوع سایت و سپس وضعیت قالب HTML خود را مشخص کنید تا فستی‌لای ساختار آن را خودکار متصل کند.</p>

      <div class="ob-sec">
        <div class="ob-sec-hd"><h2>۱. نوع سایت شما چیست؟</h2><span>در صورت نیاز به پرداخت آنلاین، فروش دوره یا رزرو، حالت فروشگاهی را انتخاب کنید</span></div>
        <div class="ob-grid2" role="radiogroup" aria-label="نوع سایت">
          <label class="ob-rcard"><input type="radio" name="site_type" value="shop" <?= $siteType === 'shop' ? 'checked' : '' ?>><span class="ob-rcard-ico"><?= $icoBag ?></span><span class="ob-rcard-txt"><strong>فروشگاهی / دارای پرداخت</strong><p>فروش محصول، دوره آموزشی، رزرو نوبت و درگاه پرداخت آنلاین (فعال‌سازی خودکار زیرساخت فروشگاه).</p></span><span class="ob-rdot" aria-hidden="true"></span></label>
          <label class="ob-rcard"><input type="radio" name="site_type" value="personal" <?= $siteType !== 'shop' ? 'checked' : '' ?>><span class="ob-rcard-ico"><?= $icoGlobe ?></span><span class="ob-rcard-txt"><strong>شرکتی / شخصی / وبلاگ</strong><p>معرفی خدمات، نمونه‌کار، لندینگ، فرم تماس و وبلاگ استاتیک فوق‌سریع بدون بخش فروشگاه.</p></span><span class="ob-rdot" aria-hidden="true"></span></label>
        </div>
      </div>

      <div class="ob-sec">
        <div class="ob-sec-hd"><h2>۲. وضعیت قالب HTML شما</h2><span>قالب آماده دارید یا می‌خواهید با هوش مصنوعی بسازید؟</span></div>
        <div class="ob-grid2" role="radiogroup" aria-label="وضعیت قالب">
          <label class="ob-rcard"><input type="radio" name="theme_source" value="have" checked><span class="ob-rcard-ico"><?= $icoCode ?></span><span class="ob-rcard-txt"><strong>قالب HTML را از قبل آماده دارم</strong><p>بسته ZIP قالب HTML آماده است و می‌خواهم برای بررسی و پیش‌نمایش آپلود کنم.</p></span><span class="ob-rdot" aria-hidden="true"></span></label>
          <label class="ob-rcard"><input type="radio" name="theme_source" value="ai"><span class="ob-rcard-ico"><?= $icoSpark ?></span><span class="ob-rcard-txt"><strong>قالب ندارم (ساخت با هوش مصنوعی)</strong><p>پرامپت استاندارد فستی‌لای را کپی کن تا ChatGPT، Claude یا Gemini قالب آماده برایت بسازد.</p></span><span class="ob-rdot" aria-hidden="true"></span></label>
        </div>

        <input type="file" id="obZipInput" accept=".zip" class="ob-hide">

        <div id="obPanelHave">
          <label class="ob-amber">
            <input type="checkbox" id="obContractCheck" <?= $hasStaged ? 'checked' : '' ?>>
            <span>تأیید می‌کنم قالب HTML من مطابق قرارداد استاندارد فستی‌لای آماده شده است.<button type="button" class="ob-amber-link" id="obShowPromptLink">مشاهده پرامپت قرارداد</button></span>
          </label>
          <div class="ob-drop<?= $hasStaged ? ' is-ready' : '' ?>" id="obDropZone" role="button" tabindex="0">
            <div class="ob-drop-ico"><?= $icoUp ?></div>
            <strong id="obZipName" style="display:block;font-size:13.5px;margin-bottom:4px">
              <?= $hasStaged ? ('✓ قالب آماده پیش‌نمایش شناسایی شد (' . (int)$health['page_count'] . ' صفحه) — برای تعویض کلیک کنید') : 'فایل ZIP قالب را اینجا بکشید یا کلیک کنید (آپلود خودکار)' ?>
            </strong>
            <small style="color:var(--fi-muted)">فرمت مجاز: .zip شامل index.html و فایل‌های استایل و تصاویر</small>
          </div>
          <form method="post" id="obStarterForm" style="margin-top:8px;text-align:center">
            <input type="hidden" name="csrf" value="<?= $e(fi_csrf()) ?>">
            <input type="hidden" name="action" value="install_starter">
            <input type="hidden" name="site_name" id="obStarterName" value="<?= $e($siteName) ?>">
            <input type="hidden" name="site_type" id="obStarterType" value="<?= $e($siteType) ?>">
            <button type="submit" class="ob-btn ghost">عجله دارید؟ شروع سریع با قالب آماده پیش‌فرض فستی‌لای ←</button>
          </form>
        </div>

        <div id="obPanelAi" class="ob-hide">
          <div class="ob-field" style="margin:14px 0 10px">
            <label class="ob-lbl" for="obSiteName">نام سایت یا برند (اختیاری — برای شخصی‌سازی پرامپت)</label>
            <input type="text" name="site_name" id="obSiteName" value="<?= $e($siteName) ?>" class="ob-inp" placeholder="مثلاً: استودیو طراحی آریا">
          </div>
          <div class="ob-term" style="margin-top:0">
            <div class="ob-term-hd"><strong>پرامپت آماده قرارداد قالب Fastilie</strong><button type="button" class="ob-copy-btn" id="obCopyPromptBtn"><?= $icoCopy ?><span>کپی پرامپت در ۱ کلیک</span></button></div>
            <textarea id="obAiPrompt" class="ob-prompt" readonly><?= $e($aiPrompt) ?></textarea>
            <div class="ob-term-ft">این پرامپت را به ChatGPT، Claude یا Gemini بدهید و فایل ZIP خروجی را همین پایین بیندازید تا خودکار آپلود شود.</div>
          </div>
          <div class="ob-drop<?= $hasStaged ? ' is-ready' : '' ?>" id="obAiDropZone" role="button" tabindex="0" style="margin-top:12px;padding:18px 16px">
            <strong id="obAiZipName" style="display:block;font-size:13px;margin-bottom:3px">
              <?= $hasStaged ? ('✓ قالب آماده پیش‌نمایش است (' . (int)$health['page_count'] . ' صفحه) — برای تعویض کلیک کنید') : 'فایل ZIP ساخته‌شده با AI را اینجا بکشید یا کلیک کنید' ?>
            </strong>
            <small style="color:var(--fi-muted)">بلافاصله پس از رها کردن فایل، آپلود و بررسی خودکار شروع می‌شود</small>
          </div>
        </div>

        <div class="ob-up-prog" id="obUpProg" role="status" aria-live="polite">
          <div class="ob-up-row"><span id="obUpLabel">در حال آپلود بسته قالب…</span><span id="obUpPct" dir="ltr">0%</span></div>
          <div class="ob-prog-track"><div class="ob-prog-fill" id="obUpFill" style="width:0%"></div></div>
        </div>
        <div id="obUploadStatus" style="margin-top:8px;font-size:12.5px;color:var(--fi-muted);min-height:18px"></div>
      </div>

      <div class="ob-footbar">
        <form method="post" style="margin:0">
          <input type="hidden" name="csrf" value="<?= $e(fi_csrf()) ?>">
          <input type="hidden" name="action" value="start_wp_migration">
          <button type="submit" class="ob-btn ghost">مهاجرت از وردپرس دارید؟</button>
        </form>
        <button type="button" class="ob-btn primary" id="obNextBtn" <?= $hasStaged ? '' : 'disabled' ?>>ادامه به پیش‌نمایش ←</button>
      </div>
    </section>

  <?php else: ?>
    <div class="ob-step2">
      <aside class="ob-side">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:4px">
          <h1 class="ob-h1" style="font-size:17px;margin:0">شناسایی خودکار ساختار قالب</h1>
          <?php if (!empty($health['brand_color'])): ?>
            <span style="display:inline-flex;align-items:center;gap:5px;padding:3px 9px;border-radius:99px;background:var(--fi-surface-alt);border:1px solid var(--fi-border);font-size:11px;font-weight:700"><i style="width:10px;height:10px;border-radius:50%;display:inline-block;background:<?= $e($health['brand_color']) ?>"></i><span dir="ltr" data-no-fa-digits="1"><?= $e($health['brand_color']) ?></span></span>
          <?php endif; ?>
        </div>
        <p class="ob-lead" style="margin-bottom:10px"><?= (int)$health['page_count'] ?> فایل HTML بررسی شد. در صورت تأیید ظاهر، روی دکمه انتشار نهایی کلیک کنید.</p>

        <ul class="ob-role-list">
          <?php foreach (($health['roles'] ?? []) as $rl): ?>
            <li class="ob-role-item">
              <span class="ob-role-dot <?= !empty($rl['ok']) ? 'ok' : 'neu' ?>"><?= !empty($rl['ok']) ? '✓' : '•' ?></span>
              <div style="min-width:0"><strong style="display:block;font-size:11.5px;color:var(--fi-text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= $e($rl['label']) ?></strong><small style="font-size:10.5px;color:var(--fi-muted)"><?= $e($rl['note']) ?></small></div>
            </li>
          <?php endforeach; ?>
        </ul>

        <?php if ($previewPages): ?>
          <div style="font-size:11.5px;font-weight:700;color:var(--fi-muted);margin:6px 0">صفحات شناسایی‌شده (<?= count($previewPages) ?> فایل):</div>
          <ul class="ob-files-list">
            <?php foreach ($previewPages as $idx => $pg): ?>
              <li><button type="button" class="ob-file-btn<?= $idx === 0 ? ' active' : '' ?>" data-preview-url="<?= $e($pg['preview_url']) ?>"><span><?= $e($pg['role']) ?></span><code dir="ltr" style="font-size:10.5px;opacity:.8"><?= $e($pg['file']) ?></code></button></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>

        <?php if (!empty($health['warnings'])): ?>
          <div style="padding:10px 12px;border-radius:10px;background:var(--fi-warn-bg);border:1px solid var(--fi-warn-bd);color:var(--fi-warn-fg);font-size:11.8px;line-height:1.65;margin-bottom:10px">
            <?php foreach ($health['warnings'] as $w): ?><div>• <?= $e($w) ?></div><?php endforeach; ?>
          </div>
        <?php endif; ?>

        <form method="post" id="obPublishForm">
          <input type="hidden" name="csrf" value="<?= $e(fi_csrf()) ?>">
          <input type="hidden" name="action" value="sync_publish">
          <label class="ob-seed-box">
            <input type="checkbox" name="seed_demo" value="1" checked>
            <span>افزودن <strong>۱ مقاله نمونه</strong><?= $siteType === 'shop' ? ' و <strong>۱ محصول نمونه</strong>' : '' ?> برای شروع سریع (فقط در صورت خالی بودن سایت)</span>
          </label>
          <button type="submit" class="ob-btn primary" id="obPublishBtn" style="width:100%">تأیید و انتشار نهایی سایت ←</button>
        </form>

        <div class="ob-pub-prog" id="obPubProgress" role="status" aria-live="polite">
          <strong id="obPubMsg" style="display:block;font-size:12.5px;color:var(--fi-primary);margin-bottom:8px">در حال انتشار فایل‌های قالب…</strong>
          <div class="ob-prog-track"><div class="ob-prog-fill" id="obPubFill" style="width:15%"></div></div>
        </div>

        <div style="margin-top:14px;text-align:center">
          <a class="ob-btn ghost" href="/admin/onboarding.php?step=1">→ بازگشت و تعویض قالب یا تنظیمات</a>
        </div>
      </aside>

      <section class="ob-browser">
        <div class="ob-browser-bar">
          <div class="ob-ptabs" role="tablist" aria-label="پیش‌نمایش صفحات">
            <?php if ($previewPages): ?>
              <?php foreach ($previewPages as $idx => $pg): ?>
                <button type="button" class="ob-ptab<?= $idx === 0 ? ' active' : '' ?>" data-preview-url="<?= $e($pg['preview_url']) ?>"><?= $e($pg['role'] === 'صفحه داخلی' ? $pg['file'] : $pg['role']) ?></button>
              <?php endforeach; ?>
            <?php else: ?>
              <span style="font-size:12px;color:var(--fi-muted)">صفحه اصلی</span>
            <?php endif; ?>
          </div>
          <div style="display:flex;align-items:center;gap:4px;flex:none;border-inline-start:1px solid var(--fi-border);padding-inline-start:10px">
            <button type="button" class="ob-ptab active" id="obVpDesktop">دسکتاپ</button>
            <button type="button" class="ob-ptab" id="obVpTablet">تبلت</button>
            <button type="button" class="ob-ptab" id="obVpMobile">موبایل</button>
            <a class="ob-btn ghost" id="obOpenNewTab" href="<?= $e($initialPreviewUrl) ?>" target="_blank" rel="noopener" style="padding:5px 8px;font-size:11.5px">تب جدید <?= $icoExt ?></a>
          </div>
        </div>
        <div class="ob-vp-wrap">
          <iframe id="obPreviewFrame" class="ob-iframe" sandbox="allow-scripts allow-forms" src="<?= $e($initialPreviewUrl) ?>" title="پیش‌نمایش زنده قالب"></iframe>
        </div>
      </section>
    </div>
  <?php endif; ?>
</main>

<script nonce="<?= fi_csp_nonce() ?>">window.FASTILIE_CSRF = <?= json_encode(fi_csrf()) ?>;</script>
<script src="/assets/admin-reauth.js?v=<?= $ver ?>" defer></script>
<script nonce="<?= fi_csp_nonce() ?>">
(() => {
  const csrf = window.FASTILIE_CSRF || '';
  const FI_OB_PROMPTS = <?= json_encode($aiPromptsMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  let stagedReady = <?= $hasStaged ? 'true' : 'false' ?>;
  let uploading = false;

  document.getElementById('fiThemeToggle')?.addEventListener('click', () => {
    const dark = document.documentElement.dataset.theme === 'dark';
    document.documentElement.dataset.theme = dark ? '' : 'dark';
    try { localStorage.setItem('fi_admin_theme', dark ? 'light' : 'dark'); } catch (_) {}
  });

  function syncPrompt() {
    const ta = document.getElementById('obAiPrompt');
    const checked = document.querySelector('input[name="site_type"]:checked');
    const nameInp = document.querySelector('input[name="site_name"]');
    const t = checked ? checked.value : 'personal';
    const nm = (nameInp?.value || '').trim() || 'سایت من';
    if (ta) ta.value = (FI_OB_PROMPTS[t] || FI_OB_PROMPTS.personal || '').replaceAll('__SITE_NAME__', nm);
    const sn = document.getElementById('obStarterName'), st = document.getElementById('obStarterType');
    if (sn) sn.value = nm;
    if (st) st.value = t;
  }
  document.querySelectorAll('input[name="site_type"]').forEach(r => r.addEventListener('change', syncPrompt));
  document.querySelector('input[name="site_name"]')?.addEventListener('input', syncPrompt);

  const pHave = document.getElementById('obPanelHave'), pAi = document.getElementById('obPanelAi');
  const chk = document.getElementById('obContractCheck'), nextBtn = document.getElementById('obNextBtn');
  const inp = document.getElementById('obZipInput'), drop = document.getElementById('obDropZone'), aiDrop = document.getElementById('obAiDropZone');
  const nm = document.getElementById('obZipName'), aiNm = document.getElementById('obAiZipName'), stEl = document.getElementById('obUploadStatus');

  function updateNextState() {
    if (!nextBtn) return;
    const src = document.querySelector('input[name="theme_source"]:checked')?.value || 'have';
    nextBtn.disabled = uploading || (src === 'ai' ? !stagedReady : !(chk && chk.checked && stagedReady));
  }
  function setThemeSource(val) {
    const radio = document.querySelector('input[name="theme_source"][value="' + val + '"]');
    if (radio) radio.checked = true;
    pHave?.classList.toggle('ob-hide', val !== 'have');
    pAi?.classList.toggle('ob-hide', val !== 'ai');
    updateNextState();
  }
  document.querySelectorAll('input[name="theme_source"]').forEach(r => r.addEventListener('change', () => setThemeSource(r.value)));
  document.getElementById('obShowPromptLink')?.addEventListener('click', e => { e.preventDefault(); setThemeSource('ai'); });
  chk?.addEventListener('change', updateNextState);

  const copyBtn = document.getElementById('obCopyPromptBtn'), promptTa = document.getElementById('obAiPrompt');
  copyBtn?.addEventListener('click', async () => {
    if (!promptTa) return;
    try { await navigator.clipboard.writeText(promptTa.value); } catch (_) { promptTa.select(); document.execCommand('copy'); }
    const sp = copyBtn.querySelector('span'), orig = sp ? sp.textContent : copyBtn.textContent;
    copyBtn.classList.add('ok');
    if (sp) sp.textContent = 'کپی شد ✓';
    setTimeout(() => { copyBtn.classList.remove('ok'); if (sp) sp.textContent = orig; }, 1800);
  });

  async function saveStep1Meta() {
    const nameInp = document.getElementById('obSiteName'), typeInp = document.querySelector('input[name="site_type"]:checked');
    if (!typeInp) return;
    const fd = new FormData();
    fd.append('csrf', csrf); fd.append('action', 'save_step1'); fd.append('ajax', '1');
    fd.append('site_name', (nameInp?.value || '').trim() || 'سایت من');
    fd.append('site_type', typeInp.value);
    await fetch('/admin/onboarding.php', { method: 'POST', body: fd });
  }

  async function uploadZipNow(file) {
    if (!file || uploading) return;
    uploading = true; stagedReady = false; updateNextState();
    const upBox = document.getElementById('obUpProg'), upFill = document.getElementById('obUpFill');
    const upPct = document.getElementById('obUpPct'), upLbl = document.getElementById('obUpLabel');
    if (upBox) upBox.classList.add('show');
    if (upFill) { upFill.classList.remove('done'); upFill.style.width = '6%'; }
    if (upPct) upPct.textContent = '6%';
    if (upLbl) upLbl.textContent = 'در حال آپلود ' + file.name + '…';
    if (stEl) stEl.textContent = '';
    try {
      await saveStep1Meta();
      const res = await new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', '/api/site.php', true);
        xhr.setRequestHeader('X-CSRF-Token', csrf);
        xhr.upload.onprogress = ev => {
          if (ev.lengthComputable && ev.total > 0) {
            const pct = Math.min(96, Math.max(6, Math.round((ev.loaded / ev.total) * 95)));
            if (upFill) upFill.style.width = pct + '%';
            if (upPct) upPct.textContent = pct + '%';
            if (pct >= 95 && upLbl) upLbl.textContent = 'در حال استخراج و بررسی ساختار قالب…';
          }
        };
        xhr.onload = () => { let j = null; try { j = JSON.parse(xhr.responseText || '{}'); } catch (_) {} resolve({ status: xhr.status, json: j }); };
        xhr.onerror = () => reject(new Error('خطا در ارتباط با سرور هنگام آپلود قالب.'));
        const fd = new FormData();
        fd.append('action', 'upload');
        fd.append('site_zip', file);
        xhr.send(fd);
      });
      const j = res.json;
      if (res.status < 200 || res.status >= 300 || !j || !j.ok) {
        throw new Error((j && (j.message || j.error)) || 'آپلود قالب ناموفق بود.');
      }
      stagedReady = true;
      const doneLbl = '✓ قالب آپلود و بررسی شد (' + file.name + ') — برای تعویض کلیک کنید';
      if (nm) nm.textContent = doneLbl;
      if (aiNm) aiNm.textContent = doneLbl;
      [drop, aiDrop].forEach(d => d?.classList.add('is-ready'));
      if (upFill) { upFill.style.width = '100%'; upFill.classList.add('done'); }
      if (upPct) upPct.textContent = '100%';
      if (upLbl) upLbl.textContent = 'آپلود و بررسی کامل شد ✓';
      const src = document.querySelector('input[name="theme_source"]:checked')?.value || 'have';
      if (src === 'have' && chk && !chk.checked && stEl) stEl.textContent = 'برای رفتن به پیش‌نمایش، تیک تأیید قرارداد را بزنید.';
    } catch (err) {
      if (upBox) upBox.classList.remove('show');
      if (stEl) stEl.textContent = err.message || 'خطا در آپلود قالب';
      [drop, aiDrop].forEach(d => d?.classList.remove('is-ready'));
    } finally {
      uploading = false;
      updateNextState();
    }
  }

  const drops = [drop, aiDrop].filter(Boolean);
  if (drops.length && inp) {
    drops.forEach(d => {
      d.addEventListener('click', () => inp.click());
      d.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); inp.click(); } });
      ['dragenter','dragover'].forEach(ev => d.addEventListener(ev, e => { e.preventDefault(); d.classList.add('drag'); }));
      ['dragleave','drop'].forEach(ev => d.addEventListener(ev, e => { e.preventDefault(); d.classList.remove('drag'); }));
      d.addEventListener('drop', e => { if (e.dataTransfer?.files?.length) uploadZipNow(e.dataTransfer.files[0]); });
    });
    inp.addEventListener('change', () => { if (inp.files?.length) uploadZipNow(inp.files[0]); });
  }

  nextBtn?.addEventListener('click', async () => {
    if (nextBtn.disabled) return;
    nextBtn.disabled = true;
    try { await saveStep1Meta(); location.href = '/admin/onboarding.php?step=2'; }
    catch (_) { nextBtn.disabled = false; }
  });

  const pFrame = document.getElementById('obPreviewFrame'), openTab = document.getElementById('obOpenNewTab');
  const pageBtns = document.querySelectorAll('[data-preview-url]');
  let activePreviewUrl = pFrame ? pFrame.getAttribute('src') : '';
  pageBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      const u = btn.getAttribute('data-preview-url') || '/';
      if (u === activePreviewUrl) return;
      activePreviewUrl = u;
      pageBtns.forEach(b => b.classList.toggle('active', b.getAttribute('data-preview-url') === u));
      if (openTab) openTab.href = u;
      if (pFrame) {
        pFrame.src = 'about:blank';
        setTimeout(() => { if (activePreviewUrl === u) pFrame.src = u; }, 40);
      }
    });
  });

  const vpBtns = [[document.getElementById('obVpDesktop'), ''], [document.getElementById('obVpTablet'), 'tablet'], [document.getElementById('obVpMobile'), 'mobile']];
  vpBtns.forEach(([b, cls]) => b?.addEventListener('click', () => {
    pFrame?.classList.remove('tablet', 'mobile');
    if (cls) pFrame?.classList.add(cls);
    vpBtns.forEach(([x]) => x?.classList.toggle('active', x === b));
  }));

  document.getElementById('obPublishForm')?.addEventListener('submit', async e => {
    e.preventDefault();
    const form = e.currentTarget, pBtn = document.getElementById('obPublishBtn'), box = document.getElementById('obPubProgress');
    const msgEl = document.getElementById('obPubMsg'), fill = document.getElementById('obPubFill');
    if (pBtn) { pBtn.disabled = true; pBtn.textContent = 'در حال انتشار سایت…'; }
    if (box) box.style.display = 'block';
    if (fill) { fill.classList.remove('done'); fill.style.width = '20%'; }
    const t1 = setTimeout(() => { if (msgEl) msgEl.textContent = 'در حال اتصال صفحات و ساخت محتوای نمونه…'; if (fill) fill.style.width = '58%'; }, 450);
    const t2 = setTimeout(() => { if (msgEl) msgEl.textContent = 'همگام‌سازی سئو و نقشه سایت…'; if (fill) fill.style.width = '84%'; }, 1100);
    try {
      const fd = new FormData(form);
      fd.append('ajax', '1');
      const r = await fetch('/admin/onboarding.php', { method: 'POST', body: fd });
      const j = await r.json().catch(() => ({}));
      clearTimeout(t1); clearTimeout(t2);
      if (!r.ok || !j.ok) throw new Error(j.message || 'انتشار نهایی ناموفق بود.');
      if (fill) { fill.style.width = '100%'; fill.classList.add('done'); }
      if (msgEl) msgEl.textContent = 'سایت با موفقیت منتشر شد ✓ در حال ورود به داشبورد…';
      setTimeout(() => { location.href = j.redirect || '/admin/?onboarded=1'; }, 650);
    } catch (err) {
      clearTimeout(t1); clearTimeout(t2);
      if (msgEl) msgEl.textContent = err.message || 'خطا در انتشار نهایی';
      if (pBtn) { pBtn.disabled = false; pBtn.textContent = 'تأیید و انتشار نهایی سایت ←'; }
    }
  });
  updateNextState();
})();
</script>
</body>
</html>
