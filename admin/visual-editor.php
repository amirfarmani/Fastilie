<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';
require_once __DIR__ . '/layout.php';
fi_require_perm_page('content');
fi_admin_send_security_headers();
$d = fi_read();
$mapping = is_array($d['mapping'] ?? null) ? $d['mapping'] : [];
$content = is_array($d['content'] ?? null) ? $d['content'] : [];
$images = is_array($d['images'] ?? null) ? $d['images'] : [];
$seoData = function_exists('fi_seo_read') ? fi_seo_read(FASTILIE_ROOT) : ['base_url' => '', 'pages' => []];
$shopEnabled = function_exists('fi_module_enabled') && fi_module_enabled('shop');
$pagesMap = [];
foreach (fi_pages_read(FASTILIE_ROOT)['pages'] as $pg) {
  $slug = (string)($pg['slug'] ?? '');
  $url = (string)($pg['url'] ?? '/');
  $file = $slug === '' ? 'index.html' : ($slug . '/index.html');
  $pagesMap[$file] = ['file' => $file, 'url' => $url, 'title' => (string)($pg['title'] ?? $url)];
}
if (function_exists('fi_seo_discover_html_pages')) {
  foreach (fi_seo_discover_html_pages(FASTILIE_ROOT) as $hp) {
    $f = (string)$hp['file'];
    if ($f === '' || isset($pagesMap[$f])) continue;
    $u = (string)$hp['url'];
    $t = trim((string)($hp['title'] ?? ''));
    $pagesMap[$f] = ['file' => $f, 'url' => $u, 'title' => $t !== '' ? $t : ($u === '/' ? 'صفحه اصلی' : ltrim($u, '/'))];
  }
}
foreach ($mapping as $m) {
  $f = (string)($m['file'] ?? '');
  if ($f === '' || isset($pagesMap[$f])) continue;
  $url = ($f === 'index.html' || $f === 'index.htm') ? '/' : (str_ends_with($f, '/index.html') ? '/' . substr($f, 0, -10) : '/' . ltrim($f, '/'));
  $pagesMap[$f] = ['file' => $f, 'url' => $url, 'title' => $url === '/' ? 'صفحه اصلی' : $url];
}
if (!$pagesMap) $pagesMap['index.html'] = ['file' => 'index.html', 'url' => '/', 'title' => 'صفحه اصلی'];
$pagesList = array_values($pagesMap);
$requestedUrl = (string)($_GET['url'] ?? '');
$initialPage = $pagesList[0];
foreach ($pagesList as $pg) {
  if ($requestedUrl !== '' && $pg['url'] === $requestedUrl) { $initialPage = $pg; break; }
}
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$ver = rawurlencode(FASTILIE_VERSION);
$boot = [
  'csrf' => fi_csrf(),
  'mapping' => $mapping,
  'content' => $content,
  'images' => $images,
  'seo' => $seoData,
];
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>ویرایشگر بصری روی صفحه | Fastilie</title>
  <link rel="icon" href="../assets/favicon.svg">
  <script nonce="<?= fi_csp_nonce() ?>">try{if(localStorage.getItem('fi_admin_theme')==='dark')document.documentElement.dataset.theme='dark';}catch(_){}</script>
  <link rel="stylesheet" href="../assets/fi-tokens.css?v=<?= $ver ?>">
  <link rel="stylesheet" href="../assets/admin.css?v=<?= $ver ?>">
  <link rel="stylesheet" href="../assets/admin-widgets.css?v=<?= $ver ?>">
  <link rel="stylesheet" href="../assets/fi-ui.css?v=<?= $ver ?>">
  <script src="../assets/admin-widgets.js?v=<?= $ver ?>" defer></script>
  <script src="../assets/admin-api.js?v=<?= $ver ?>" defer></script>
  <style>
    html,body{height:100%;margin:0;overflow:hidden;background:var(--fi-bg);color:var(--fi-text)}
    .ve-shell{display:flex;flex-direction:column;height:100vh;background:var(--fi-bg)}
    .ve-bar{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:9px 16px;background:var(--fi-surface);border-bottom:1px solid var(--fi-border);flex-wrap:wrap}
    .ve-group{display:flex;align-items:center;gap:7px;flex-wrap:wrap}
    .ve-bar .fi-csel-wrap{width:196px!important;min-width:155px;max-width:215px;flex:0 0 auto}
    .ve-btn{display:inline-flex;align-items:center;gap:6px;border:1px solid var(--fi-border-strong);background:var(--fi-surface-alt);color:var(--fi-text);border-radius:8px;padding:6px 11px;font:inherit;font-size:12px;font-weight:700;cursor:pointer;text-decoration:none}
    .ve-btn:hover:not(:disabled){background:var(--fi-hover);border-color:var(--fi-primary);transform:none;box-shadow:none}
    .ve-btn:disabled{opacity:.48;cursor:not-allowed;background:var(--fi-surface-alt);border-color:var(--fi-border);color:var(--fi-muted)}
    .ve-btn.active{background:var(--fi-primary-soft);border-color:rgba(101,72,220,.35);color:var(--fi-primary)}
    .ve-btn.primary{background:var(--fi-primary);border-color:var(--fi-primary);color:#fff}
    .ve-btn.primary:hover:not(:disabled){background:#5438c7;border-color:#5438c7;color:#fff}
    .ve-btn.primary:disabled{background:var(--fi-surface-alt);border-color:var(--fi-border);color:var(--fi-muted);opacity:.78}
    .ve-btn.sm{padding:4px 9px;font-size:11px}
    .ve-vp{display:inline-flex;align-items:center;gap:3px;padding:3px;border-radius:10px;background:var(--fi-surface-alt);border:1px solid var(--fi-border)}
    .ve-vp button{display:inline-flex;align-items:center;gap:5px;border:0;background:transparent;color:var(--fi-muted);border-radius:7px;padding:5px 10px;font:inherit;font-size:12px;font-weight:700;cursor:pointer}
    .ve-vp button.active{background:var(--fi-surface);color:var(--fi-primary);box-shadow:var(--fi-shadow-sm)}
    .ve-main{display:flex;flex:1;min-height:0}
    .ve-sidebar{width:368px;background:var(--fi-surface);border-left:1px solid var(--fi-border);display:flex;flex-direction:column;min-height:0;flex:none}
    .ve-region-tabs{display:grid;grid-template-columns:1.35fr 1fr 1fr .85fr;gap:4px;padding:10px 12px;border-bottom:1px solid var(--fi-border);background:var(--fi-surface-alt)}
    .ve-rtab{border:1px solid transparent;background:transparent;color:var(--fi-muted);border-radius:8px;padding:7px 6px;font:inherit;font-size:11.5px;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:5px;white-space:nowrap}
    .ve-rtab:hover{background:var(--fi-hover);color:var(--fi-text)}
    .ve-rtab.active{background:var(--fi-primary-soft);border-color:rgba(101,72,220,.32);color:var(--fi-primary)}
    .ve-rtab em{font-style:normal;font-size:10px;opacity:.9;background:rgba(128,128,160,.16);padding:1px 6px;border-radius:6px}
    .ve-rtab.active em{background:rgba(101,72,220,.14);color:var(--fi-primary)}
    .ve-tools-bar{padding:9px 12px;border-bottom:1px solid var(--fi-border);display:flex;flex-direction:column;gap:7px;background:var(--fi-surface)}
    .ve-tools-row{display:flex;align-items:center;justify-content:space-between;gap:6px;flex-wrap:wrap}
    .ve-fchips{display:flex;gap:4px;flex-wrap:wrap}
    .ve-fchip{border:1px solid var(--fi-border);background:var(--fi-surface-alt);color:var(--fi-muted);border-radius:7px;padding:4px 8px;font:inherit;font-size:11px;font-weight:700;cursor:pointer}
    .ve-fchip:hover{color:var(--fi-text);border-color:var(--fi-border-strong)}
    .ve-fchip.active{background:var(--fi-primary-soft);border-color:rgba(101,72,220,.32);color:var(--fi-primary)}
    .ve-search-inp{width:100%;box-sizing:border-box;border:1px solid var(--fi-border-strong);border-radius:8px;padding:6px 10px;font:inherit;font-size:12px;background:var(--fi-input-bg);color:var(--fi-text)}
    .ve-search-inp:focus{outline:none;border-color:var(--fi-primary)}
    .ve-inspector{padding:12px 14px;border-bottom:1px solid var(--fi-border);background:var(--fi-surface-alt);max-height:46%;overflow-y:auto}
    .ve-inspector-hd{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:8px}
    .ve-inspector h2{font-size:13px;margin:0;color:var(--fi-text);line-height:1.45}
    .ve-inspector p{font-size:12px;color:var(--fi-muted);margin:0;line-height:1.65}
    .ve-inspector label{display:grid;gap:5px;font-size:11.5px;font-weight:700;margin-bottom:9px;color:var(--fi-text)}
    .ve-inspector textarea,.ve-inspector input[type="text"],.ve-inspector input[type="url"]{width:100%;box-sizing:border-box;border:1px solid var(--fi-border-strong);border-radius:8px;padding:8px 10px;font:inherit;font-size:12px;background:var(--fi-input-bg);color:var(--fi-text)}
    .ve-inspector textarea{min-height:84px;resize:vertical}
    .ve-img-preview{width:100%;max-height:118px;object-fit:contain;background:var(--fi-surface);border:1px solid var(--fi-border);border-radius:8px;margin-bottom:8px;padding:4px;box-sizing:border-box}
    .ve-img-actions{display:flex;gap:6px;margin-bottom:8px}
    .ve-img-actions .ve-btn{flex:1;justify-content:center}
    .ve-up-prog{margin-bottom:8px;padding:8px 10px;border:1px solid var(--fi-border);border-radius:8px;background:var(--fi-surface)}
    .ve-up-prog[hidden]{display:none}
    .ve-up-prog-hd{display:flex;align-items:center;justify-content:space-between;font-size:11.5px;font-weight:700;color:var(--fi-text);margin-bottom:6px}
    .ve-up-prog-track{height:7px;border-radius:99px;background:var(--fi-surface-alt);overflow:hidden;border:1px solid var(--fi-border)}
    .ve-up-prog-fill{height:100%;width:0%;background:var(--fi-primary);border-radius:99px;transition:width .14s ease}
    .ve-img-confirm{margin-bottom:8px;padding:9px 10px;border:1px solid var(--fi-ok-bd);background:var(--fi-ok-bg);color:var(--fi-ok-fg);border-radius:8px;font-size:11.5px;line-height:1.6}
    .ve-img-confirm[hidden]{display:none}
    .ve-img-confirm-acts{display:flex;gap:6px;margin-top:7px}
    .ve-img-confirm-acts .ve-btn{flex:1;justify-content:center}
    .ve-media-tray{display:grid;grid-template-columns:repeat(3,1fr);gap:6px;max-height:165px;overflow:auto;padding:6px;border:1px solid var(--fi-border);border-radius:8px;background:var(--fi-surface);margin-bottom:8px}
    .ve-media-tray[hidden]{display:none}
    .ve-media-thumb{border:1px solid var(--fi-border);border-radius:6px;padding:2px;background:var(--fi-surface-alt);cursor:pointer;overflow:hidden}
    .ve-media-thumb:hover{border-color:var(--fi-primary)}
    .ve-media-thumb img{width:100%;height:50px;object-fit:cover;display:block;border-radius:4px}
    .ve-media-msg{grid-column:1/-1;color:var(--fi-muted);font-size:11.5px;padding:6px 2px}
    .ve-media-msg.err{color:var(--fi-err-fg)}
    .ve-adv-url{margin-top:4px;font-size:11.5px;color:var(--fi-muted)}
    .ve-adv-url summary{cursor:pointer;font-weight:700;padding:4px 0;user-select:none}
    .ve-adv-url[open] summary{margin-bottom:6px;color:var(--fi-text)}
    .ve-serp{background:var(--fi-surface-alt);border:1px solid var(--fi-border);border-radius:10px;padding:10px 12px;margin-bottom:12px}
    .ve-serp-url{font-size:10.5px;color:var(--fi-muted);direction:ltr;text-align:left;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .ve-serp-title{font-size:13.5px;font-weight:700;color:#4f7cff;margin:3px 0;line-height:1.45}
    .ve-serp-desc{font-size:11.5px;color:var(--fi-muted);line-height:1.6}
    .ve-seo-form label{display:grid;gap:5px;font-size:11.5px;font-weight:700;margin-bottom:9px;color:var(--fi-text)}
    .ve-seo-form input[type="text"],.ve-seo-form textarea{width:100%;box-sizing:border-box;border:1px solid var(--fi-border-strong);border-radius:8px;padding:8px 9px;font:inherit;font-size:12px;background:var(--fi-input-bg);color:var(--fi-text)}
    .ve-seo-form textarea{min-height:74px;resize:vertical}
    .ve-list-wrap{flex:1;overflow:auto;padding:10px 12px}
    .ve-list-title{font-size:11.5px;font-weight:700;color:var(--fi-muted);margin:0 0 8px}
    .ve-list-item{display:block;width:100%;text-align:right;border:1px solid var(--fi-border);background:var(--fi-surface);border-radius:9px;padding:8px 10px;margin-bottom:6px;cursor:pointer;font:inherit;position:relative}
    .ve-list-item:hover{border-color:var(--fi-border-strong);background:var(--fi-hover)}
    .ve-list-item.active{border-color:var(--fi-primary);background:var(--fi-primary-soft)}
    .ve-list-item.is-dirty::before{content:"";position:absolute;left:9px;top:11px;width:7px;height:7px;border-radius:99px;background:var(--fi-primary)}
    .ve-list-item b{display:block;font-size:12px;color:var(--fi-text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;padding-left:12px}
    .ve-list-item small{display:block;font-size:10.5px;color:var(--fi-muted);margin-top:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .ve-stage{flex:1;min-width:0;padding:14px;overflow:auto;background:var(--fi-bg)}
    .ve-frame{display:block;margin-inline:auto;width:100%;max-width:100%;height:100%;border:1px solid var(--fi-border-strong);border-radius:12px;background:#fff;box-shadow:var(--fi-shadow-md);transition:width .2s ease}
    .ve-toast{font-size:12px;padding:5px 10px;border-radius:8px;display:none}
    .ve-toast.ok{display:inline-block;background:var(--fi-ok-bg);color:var(--fi-ok-fg);border:1px solid var(--fi-ok-bd)}
    .ve-toast.err{display:inline-block;background:var(--fi-err-bg);color:var(--fi-err-fg);border:1px solid var(--fi-err-bd)}
    .ve-pp-wrap{position:relative}
    .ve-pp-btn{display:inline-flex;align-items:center;gap:8px;max-width:270px;padding:6px 11px;border:1px solid var(--fi-border-strong);border-radius:8px;background:var(--fi-input-bg);color:var(--fi-text);font:inherit;font-size:12px;font-weight:700;cursor:pointer;transition:border-color .15s,background .15s}
    .ve-pp-btn:hover,.ve-pp-btn[aria-expanded="true"]{border-color:var(--fi-primary);background:var(--fi-surface)}
    .ve-pp-btn .ve-pp-t{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:130px}
    .ve-pp-btn .ve-pp-u{color:var(--fi-muted);font-size:11px;font-weight:500;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:90px}
    .ve-pp-pop{position:absolute;top:calc(100% + 6px);right:0;width:360px;max-width:92vw;background:var(--fi-surface);border:1px solid var(--fi-border-strong);border-radius:12px;box-shadow:0 16px 40px rgba(0,0,0,.18);z-index:60;padding:10px;display:flex;flex-direction:column;gap:8px}
    .ve-pp-pop[hidden]{display:none}
    .ve-pp-search{width:100%;box-sizing:border-box;border:1px solid var(--fi-border-strong);border-radius:8px;padding:8px 10px;font:inherit;font-size:12.5px;background:var(--fi-input-bg);color:var(--fi-text);outline:none}
    .ve-pp-search:focus{border-color:var(--fi-primary)}
    .ve-pp-cats{display:flex;gap:5px;flex-wrap:wrap}
    .ve-pp-cat{border:1px solid var(--fi-border);background:var(--fi-surface-alt);color:var(--fi-muted);border-radius:6px;padding:4px 9px;font:inherit;font-size:11.5px;font-weight:700;cursor:pointer}
    .ve-pp-cat.active{background:var(--fi-primary-soft);border-color:rgba(101,72,220,.32);color:var(--fi-primary)}
    .ve-pp-list{max-height:290px;overflow-y:auto;display:flex;flex-direction:column;gap:2px}
    .ve-pp-item{display:flex;align-items:center;justify-content:space-between;gap:8px;width:100%;text-align:right;border:0;background:transparent;color:var(--fi-text);border-radius:8px;padding:7px 10px;font:inherit;cursor:pointer}
    .ve-pp-item:hover,.ve-pp-item.kbd{background:var(--fi-hover)}
    .ve-pp-item.active{background:var(--fi-primary-soft);color:var(--fi-primary)}
    .ve-pp-item b{display:block;font-size:12.5px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .ve-pp-item small{display:block;font-size:11px;color:var(--fi-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .ve-pp-empty{padding:16px;text-align:center;color:var(--fi-muted);font-size:12px}
    @media(max-width:900px){.ve-main{flex-direction:column}.ve-sidebar{width:100%;height:50%;border-left:0;border-bottom:1px solid var(--fi-border)}}
  </style>
</head>
<body class="fi-admin-body">
  <div class="ve-shell">
    <header class="ve-bar">
      <div class="ve-group">
        <a class="brandmark" href="/admin/"><img src="../assets/fastilie-logo.webp" alt="Fastilie" style="height:26px;border-radius:6px"><span><b>ویرایشگر بصری</b></span></a>
        <select id="pageSelect" aria-label="انتخاب صفحه" hidden data-fi-native data-fi-native-select style="display:none">
          <?php foreach ($pagesList as $pg): ?>
            <option value="<?= $e($pg['url']) ?>" data-file="<?= $e($pg['file']) ?>" data-sub="<?= $e($pg['url']) ?>" <?= $pg['file'] === $initialPage['file'] ? 'selected' : '' ?>>
              <?= $e($pg['title'] === $pg['url'] ? ltrim($pg['url'], '/') : $pg['title']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <div class="ve-pp-wrap" id="vePagePicker">
          <button type="button" class="ve-pp-btn" id="vePageBtn" aria-expanded="false" aria-haspopup="listbox" title="تغییر صفحه (Ctrl+P)">
            <?= function_exists('fi_icon') ? fi_icon('file-text', 14) : '' ?>
            <span class="ve-pp-t" id="vePageTitle"><?= $e($initialPage['title'] === $initialPage['url'] ? ltrim((string)$initialPage['url'], '/') : $initialPage['title']) ?></span>
            <span class="ve-pp-u" id="vePageUrl" dir="ltr"><?= $e($initialPage['url']) ?></span>
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
          </button>
          <div class="ve-pp-pop" id="vePagePop" hidden role="dialog" aria-label="انتخاب صفحه">
            <input type="search" id="vePageSearch" class="ve-pp-search" placeholder="جستجوی عنوان یا آدرس صفحه…">
            <div class="ve-pp-cats" id="vePageCats">
              <button type="button" class="ve-pp-cat active" data-cat="all">همه</button>
              <button type="button" class="ve-pp-cat" data-cat="pages">برگه‌ها</button>
              <?php if ($shopEnabled): ?><button type="button" class="ve-pp-cat" data-cat="shop">فروشگاه</button><?php endif; ?>
              <button type="button" class="ve-pp-cat" data-cat="blog">وبلاگ</button>
            </div>
            <div class="ve-pp-list" id="vePageList" role="listbox"></div>
          </div>
        </div>
        <div class="ve-vp" id="veVpGroup" aria-label="اندازه نمایش">
          <button type="button" class="active" data-vp="100%">دسکتاپ</button>
          <button type="button" data-vp="768px">تبلت</button>
          <button type="button" data-vp="390px">موبایل</button>
        </div>
      </div>
      <div class="ve-group">
        <span id="veToast" class="ve-toast" role="status" aria-live="polite"></span>
        <button type="button" id="veUndoBtn" class="ve-btn" title="بازگردانی آخرین تغییر (Ctrl+Z)" disabled>↩ بازگردانی</button>
        <button type="button" id="veRedoBtn" class="ve-btn" title="تکرار تغییر (Ctrl+Y)" disabled>↪</button>
        <button type="button" id="veSaveBtn" class="ve-btn primary" disabled>ذخیره تغییرات (۰)</button>
        <div class="ve-vp" id="veModeGroup" title="در حالت تعامل می‌توانید روی تب‌ها و منوها کلیک کنید">
          <button type="button" class="active" data-mode="edit"><?= fi_icon('edit-3', 15) ?><span>ویرایش</span></button>
          <button type="button" data-mode="interact"><?= fi_icon('mouse-pointer', 15) ?><span>تعامل</span></button>
        </div>
        <button type="button" class="fi-theme-btn" id="fiThemeToggle" title="تغییر تم شب و روز" aria-label="تغییر تم شب و روز"><span class="fi-ico-moon"><?= fi_icon('moon', 15) ?></span><span class="fi-ico-sun"><?= fi_icon('sun', 15) ?></span></button>
        <a class="ve-btn" href="/admin/"><?= fi_icon('arrow-right', 15) ?><span>پنل</span></a>
      </div>
    </header>
    <div class="ve-main">
      <aside class="ve-sidebar">
        <div class="ve-region-tabs" id="veRegionTabs" role="tablist">
          <button type="button" class="ve-rtab active" data-region="body">محتوای صفحه <em id="veCntBody">0</em></button>
          <button type="button" class="ve-rtab" data-region="header">هدر <em id="veCntHeader">0</em></button>
          <button type="button" class="ve-rtab" data-region="footer">فوتر <em id="veCntFooter">0</em></button>
          <button type="button" class="ve-rtab" data-region="seo">سئو</button>
        </div>
        <div class="ve-tools-bar" id="veToolsBar">
          <div class="ve-tools-row">
            <div class="ve-fchips" id="veTypeFilters" role="group" aria-label="فیلتر نوع عنصر">
              <button type="button" class="ve-fchip active" data-fkind="all">همه</button>
              <button type="button" class="ve-fchip" data-fkind="text">متن</button>
              <button type="button" class="ve-fchip" data-fkind="link">لینک</button>
              <button type="button" class="ve-fchip" data-fkind="image">تصویر</button>
            </div>
            <button type="button" class="ve-btn sm" id="veLinkHighlightBtn" aria-pressed="false" title="برجسته‌کردن همه لینک‌های قابل ویرایش روی صفحه">نمایش لینک‌ها</button>
          </div>
          <input type="search" id="veItemSearch" class="ve-search-inp" placeholder="جستجو در عناصر این بخش…">
        </div>
        <div class="ve-inspector" id="veInspector">
          <p>روی هر متن، لینک یا تصویر در بوم کلیک کنید یا از فهرست پایین انتخاب نمایید.</p>
        </div>
        <div class="ve-list-wrap" id="veListPane">
          <div class="ve-list-title" id="veListTitle">عناصر محتوای صفحه</div>
          <div id="veItemList"></div>
        </div>
        <div class="ve-list-wrap" id="veSeoPane" style="display:none">
          <div class="ve-list-title">سئوی اختصاصی این صفحه</div>
          <div class="ve-serp"><div class="ve-serp-url" id="veSerpUrl">/</div><div class="ve-serp-title" id="veSerpTitle">عنوان صفحه در گوگل</div><div class="ve-serp-desc" id="veSerpDesc">توضیحات متا در نتایج جست‌وجوی گوگل اینجا نمایش داده می‌شود.</div></div>
          <form class="ve-seo-form" id="veSeoForm">
            <label><span>عنوان سئو (<small id="veSeoTitleCnt">0/60</small>)</span><input type="text" id="veSeoTitle" maxlength="160" placeholder="عنوان صفحه برای گوگل"></label>
            <label><span>توضیحات متا (<small id="veSeoDescCnt">0/160</small>)</span><textarea id="veSeoDesc" maxlength="320" placeholder="خلاصه جذاب صفحه برای نمایش در نتایج گوگل"></textarea></label>
            <label><span>تصویر اشتراک‌گذاری (OG Image)</span><input type="text" id="veSeoOgImg" dir="ltr" placeholder="/uploads/cover.webp"><div style="display:flex;gap:6px;margin-top:4px"><button type="button" class="ve-btn" id="veSeoPickMedia" style="flex:1;justify-content:center">انتخاب از رسانه</button><button type="button" class="ve-btn" id="veSeoUploadBtn" style="flex:1;justify-content:center">آپلود تصویر</button><input type="file" id="veSeoUploadInp" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none"></div><img id="veSeoOgPreview" alt="" style="display:none;width:100%;max-height:110px;object-fit:cover;border-radius:8px;border:1px solid var(--fi-border);margin-top:6px"><div id="veSeoMediaTray" style="display:none;grid-template-columns:repeat(3,1fr);gap:6px;max-height:170px;overflow:auto;padding:6px;border:1px solid var(--fi-border);border-radius:8px;background:var(--fi-surface-alt);margin-top:6px"></div></label>
            <label><span>نشانی کانونیکال (اختیاری)</span><input type="text" id="veSeoCanon" dir="ltr" placeholder="https://example.ir/..."></label>
            <label style="display:flex;align-items:center;gap:8px;font-weight:600"><input type="checkbox" id="veSeoNoindex"><span>عدم ایندکس این صفحه در گوگل (noindex)</span></label>
            <button type="submit" class="ve-btn primary" id="veSeoSaveBtn" style="width:100%;justify-content:center">ذخیره سئوی این صفحه</button>
          </form>
        </div>
      </aside>
      <section class="ve-stage">
        <iframe id="visualFrame" class="ve-frame" src="<?= $e($initialPage['url']) ?>" title="ویرایش بصری صفحه"></iframe>
      </section>
    </div>
  </div>
  <script nonce="<?= fi_csp_nonce() ?>">window.__FI_VE_BOOT__ = <?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}' ?>;</script>
  <script src="../assets/ve-tools.js?v=<?= $ver ?>" defer></script>
  <script src="../assets/ve-seo.js?v=<?= $ver ?>" defer></script>
  <script src="../assets/visual-editor.js?v=<?= $ver ?>" defer></script>
</body>
</html>
