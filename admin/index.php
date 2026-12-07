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
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST' && !fi_logged_in()) {
  $attemptFile=dirname(__DIR__).'/storage/login-attempts.json'; $a=json_decode((string)@file_get_contents($attemptFile),true)?:[]; $ip=hash('sha256',(string)($_SERVER['REMOTE_ADDR']??'unknown')); $now=time();
  $recent=array_values(array_filter($a[$ip]??[],fn($t)=>is_int($t)&&$t>$now-900));
  if(count($recent)>=8) $error='تلاش ناموفق زیاد است. ۱۵ دقیقه دیگر دوباره امتحان کنید.';
  else {
    if(password_verify((string)($_POST['password']??''),$adminHash)) { session_regenerate_id(true); $_SESSION['fi_admin']=true; $_SESSION['fi_csrf']=bin2hex(random_bytes(32)); unset($a[$ip]); @file_put_contents($attemptFile,json_encode($a),LOCK_EX); header('Location: index.php'); exit; }
    $recent[]=$now; $a[$ip]=$recent; @file_put_contents($attemptFile,json_encode($a),LOCK_EX); $error='رمز عبور صحیح نیست.';
  }
}
$cfg=fi_config(); $d=fi_read(); $e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
if (!fi_logged_in()): ?>
<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ورود | Fastilie</title><link rel="icon" href="../assets/favicon.svg"><link rel="stylesheet" href="../assets/admin.css"><body><main class="login"><form method="post"><div class="brand"><img src="../assets/logo.svg" alt="Fastilie"><div class="brand-copy">FASTILIE <span>CONTROL PANEL</span></div></div><h1>ورود به پنل</h1><?php if($error):?><p class="error"><?=$e($error)?></p><?php endif;?><label>رمز عبور<input type="password" name="password" required autofocus autocomplete="current-password"></label><button>ورود</button></form></main></body></html><?php exit; endif;
$groups=[]; foreach(($cfg['fields']??[]) as $f) $groups[$f['group']??'محتوا'][]=$f;
$groups['تصاویر']=$cfg['images']??[];
$seo=$d['seo']??[];
$sectionIndex=0;
$modules=fi_modules();
?>
<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Fastilie | <?= $e($cfg['site_name']??'مدیریت سایت') ?></title><link rel="icon" href="../assets/favicon.svg"><link rel="apple-touch-icon" href="../assets/favicon.svg"><link rel="stylesheet" href="../assets/admin.css"></head><body class="admin-body">
<header class="topbar"><button class="mobile-menu" id="mobileMenu" aria-label="باز کردن منو">☰</button><a class="brandmark" href="index.php"><img src="../assets/logo.svg" alt="Fastilie"><span><b>Fastilie</b><small>مدیریت محتوا</small></span></a><div class="topbar-actions"><span class="site-chip"><i></i> <?= $e($cfg['site_name']??'وب‌سایت') ?></span><a class="view-site" href="/" target="_blank" rel="noopener">مشاهده سایت <span>↗</span></a><a class="logout" href="logout.php">خروج</a></div></header>
<div class="admin-layout"><aside class="sidebar" id="sidebar"><div class="side-label">فضای کاری</div><a class="side-link active" href="#overview"><span class="side-icon">⌂</span> نمای کلی</a><div class="side-label">مدیریت سایت</div><a class="side-link" href="site.php"><span class="side-icon">⌕</span> تحلیل و اتصال خودکار</a>
<?php foreach($groups as $group=>$fields): $sectionIndex++; ?><a class="side-link" href="#section-<?=$sectionIndex?>"><span class="side-icon"><?= $group==='تصاویر'?'▧':'✎' ?></span><?= $e($group) ?></a><?php endforeach; ?>
<?php if(($cfg['seo']??true)): ?><a class="side-link" href="#seo"><span class="side-icon">◎</span> تنظیمات SEO</a><?php endif; ?><?php if($modules): ?><div class="side-label">ماژول‌ها</div><?php foreach($modules as $slug=>$module): ?><a class="side-link" href="../modules/<?=$e($slug)?>/<?=$e($module['admin']??'admin.php')?>"><span class="side-icon">▦</span><?= $e($module['name']??$slug) ?></a><?php endforeach; ?><?php endif; ?><div class="sidebar-bottom"><div class="sidebar-logo"><img src="../assets/logo.svg" alt=""><div><b>Fastilie</b><small>Content control</small></div></div><small class="version">نسخه ۰.۷</small></div></aside>
<main class="main-content"><section class="welcome" id="overview"><div><div class="eyebrow"><span class="eyebrow-dot"></span> پنل مدیریت وب‌سایت</div><h1>سلام، خوش اومدی 👋</h1><p>محتوای سایتت رو از اینجا مدیریت کن. تغییرات بعد از ذخیره در سایت نمایش داده می‌شن.</p></div><button id="saveAll" class="primary save-top"><span>✓</span> ذخیره تغییرات</button></section>
<div id="notice" class="notice" role="status" aria-live="polite"></div>
<div class="overview-grid"><article class="overview-card"><div class="overview-icon purple">✎</div><div><small>گروه‌های محتوایی</small><strong><?= count($groups) ?></strong><span>بخش قابل ویرایش</span></div></article><article class="overview-card"><div class="overview-icon blue">▧</div><div><small>مدیریت تصاویر</small><strong><?= count($cfg['images']??[]) ?></strong><span>جایگاه تصویر تعریف‌شده</span></div></article><article class="overview-card"><div class="overview-icon green">◎</div><div><small>ذخیره‌سازی</small><strong>JSON</strong><span>بدون نیاز به دیتابیس</span></div></article></div>
<div class="content-heading"><div><h2>محتوای وب‌سایت</h2><p>برای ویرایش هر بخش، فیلدهای مربوطه را تغییر بده.</p></div><span class="autosave-note">ذخیره‌سازی با دکمه انجام می‌شود</span></div>
<?php $sectionIndex=0; foreach($groups as $group=>$fields): $sectionIndex++; ?><section class="panel-section" id="section-<?=$sectionIndex?>"><div class="section-heading"><div class="section-symbol"><?= $group==='تصاویر'?'▧':'✎' ?></div><div><h2><?= $e($group) ?></h2><p><?= $group==='تصاویر'?'تصاویر مورد استفاده در بخش‌های مختلف سایت را مدیریت کن.':'متن‌ها و اطلاعات این بخش از سایت را ویرایش کن.' ?></p></div><span class="field-count"><?= count($fields) ?> مورد</span></div><div class="fields">
<?php foreach($fields as $f): $key=(string)$f['key']; if(isset($f['type'])): $type=$f['type']; ?><label class="field-control"><span><?= $e($f['label']??$key) ?></span><?php if($type==='textarea'):?><textarea data-field="<?=$e($key)?>" rows="4" maxlength="<?=$e($f['max']??5000)?>"><?=$e($d['content'][$key]??'')?></textarea><?php else:?><input type="<?=$e(in_array($type,['email','url','number'])?$type:'text')?>" data-field="<?=$e($key)?>" maxlength="<?=$e($f['max']??5000)?>" value="<?=$e($d['content'][$key]??'')?>"><?php endif;?></label>
<?php else: $imageValue=(string)($d['images'][$key]??''); ?><label class="field-control image-control"><span><?= $e($f['label']??$key) ?></span><span class="upload-preview"><?php if($imageValue): ?><img src="../../<?= $e(ltrim($imageValue,'/')) ?>" alt="پیش‌نمایش تصویر" onerror="this.style.display='none'"><?php else: ?><span class="upload-placeholder">▧</span><?php endif; ?><span class="upload-meta"><b><?= $imageValue?'تصویر بارگذاری شده':'هنوز تصویری انتخاب نشده' ?></b><small class="image-current"><?=$e($imageValue?:'PNG، JPG یا WEBP')?></small></span></span><input type="file" accept="image/jpeg,image/png,image/webp,image/gif" data-upload="<?=$e($key)?>"></label><?php endif; endforeach;?></div></section><?php endforeach; ?>
<?php if(($cfg['seo']??true)): ?><section class="panel-section" id="seo"><div class="section-heading"><div class="section-symbol seo-symbol">◎</div><div><h2>تنظیمات SEO</h2><p>اطلاعاتی که موتورهای جست‌وجو و شبکه‌های اجتماعی از سایت دریافت می‌کنند.</p></div><span class="field-count">بهینه‌سازی</span></div><div class="fields">
<?php $seoFields=[['title','عنوان سئو','text'],['description','توضیحات متا','textarea'],['canonical','آدرس Canonical','url'],['robots','دستور ربات‌های جست‌وجو','robots'],['og_title','عنوان اشتراک‌گذاری','text'],['og_description','توضیحات اشتراک‌گذاری','textarea'],['google_site_verification','کد تأیید Search Console','text'],['google_analytics_id','شناسه Google Analytics','text']]; foreach($seoFields as [$k,$label,$type]):?><label class="field-control"><span><?=$e($label)?></span><?php if($type==='textarea'):?><textarea data-seo="<?=$k?>" rows="3"><?=$e($seo[$k]??'')?></textarea><?php elseif($type==='robots'):?><select data-seo="<?=$k?>"><?php foreach(['index,follow','noindex,follow','index,nofollow','noindex,nofollow'] as $v):?><option <?=$v===($seo[$k]??'index,follow')?'selected':''?>><?=$v?></option><?php endforeach;?></select><?php else:?><input type="<?=$type?>" data-seo="<?=$k?>" value="<?=$e($seo[$k]??'')?>"><?php endif;?></label><?php endforeach;?></div></section><?php endif; ?>
<footer class="page-footer"><span>Fastilie <b>·</b> مدیریت محتوای مستقل</span><button id="saveBottom" class="primary">ذخیره تغییرات</button></footer></main></div>
<script>window.FASTILIE_CSRF=<?=json_encode(fi_csrf())?>;window.FASTILIE_BASE='../';</script><script src="../assets/admin.js" defer></script></body></html>
