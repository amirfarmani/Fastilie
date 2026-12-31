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
  <link rel="stylesheet" href="../assets/fi-design.css?v=<?= $ver ?>">
  <script src="../assets/admin-widgets.js?v=<?= $ver ?>" defer></script>
  <script src="../assets/admin-api.js?v=<?= $ver ?>" defer></script>
  <style>
    html,body{height:100%;margin:0;overflow:hidden;background:#f3f4f6;color:#18181b}
    .ve-shell{display:flex;flex-direction:column;height:100vh;background:#f3f4f6}
    .ve-bar{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 18px;background:#ffffff;border-bottom:1px solid #e5e7eb;flex-wrap:wrap}
    .ve-group{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
    .ve-bar .fi-csel-wrap{width:196px!important;min-width:155px;max-width:215px;flex:0 0 auto}
    .ve-btn{display:inline-flex;align-items:center;gap:6px;border:1px solid #e5e7eb;background:#f5f6f8;color:#18181b;border-radius:999px;padding:7px 14px;font:inherit;font-size:12.5px;font-weight:700;cursor:pointer;text-decoration:none;white-space:nowrap}
    .ve-btn:hover:not(:disabled){background:#f4f4f5;border-color:#d1d5db}
    .ve-btn:focus-visible{outline:1px solid #18181b;outline-offset:2px}
    .ve-btn:disabled{opacity:.48;cursor:not-allowed;background:#f5f6f8;border-color:#e5e7eb;color:#64748b}
    .ve-btn.active{background:#f4f4f5;border-color:#18181b;color:#18181b}
    .ve-btn.primary{background:#18181b;border-color:#18181b;color:#ffffff}
    .ve-btn.primary:hover:not(:disabled){background:#27272a;border-color:#27272a}
    .ve-btn.primary:disabled{background:#f5f6f8;border-color:#e5e7eb;color:#64748b;opacity:.8}
    .ve-btn.sm{padding:5px 11px;font-size:11.5px}
    .ve-btn.grow{flex:1;justify-content:center}
    .ve-btn.full{width:100%;justify-content:center}
    .ve-vp{display:inline-flex;align-items:center;gap:3px;padding:3px;border-radius:999px;background:#f5f6f8;border:1px solid #e5e7eb}
    .ve-vp button{display:inline-flex;align-items:center;gap:5px;border:0;background:transparent;color:#64748b;border-radius:999px;padding:5px 12px;font:inherit;font-size:12px;font-weight:700;cursor:pointer;white-space:nowrap}
    .ve-vp button.active{background:#ffffff;color:#18181b;border:1px solid #e5e7eb}
    .ve-main{display:flex;flex:1;min-height:0}
    .ve-sidebar{width:368px;background:#ffffff;border-left:1px solid #e5e7eb;display:flex;flex-direction:column;min-height:0;flex:none}
    .ve-region-tabs{display:grid;grid-template-columns:1.35fr 1fr 1fr .85fr;gap:4px;padding:0 12px;border-bottom:1px solid #e5e7eb;background:#ffffff}
    .ve-rtab{border:0;border-bottom:2px solid transparent;background:transparent;color:#64748b;padding:11px 6px;font:inherit;font-size:12px;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:5px;white-space:nowrap;margin-bottom:-1px}
    .ve-rtab:hover{color:#18181b}
    .ve-rtab.active{border-bottom-color:#18181b;color:#18181b}
    .ve-rtab em{font-style:normal;font-size:10.5px;background:#f5f6f8;color:#64748b;padding:1px 6px;border-radius:999px;font-variant-numeric:tabular-nums}
    .ve-rtab.active em{background:#18181b;color:#ffffff}
    .ve-tools-bar{padding:10px 12px;border-bottom:1px solid #e5e7eb;display:flex;flex-direction:column;gap:8px;background:#ffffff}
    .ve-tools-row{display:flex;align-items:center;justify-content:space-between;gap:6px;flex-wrap:wrap}
    .ve-fchips{display:flex;gap:4px;flex-wrap:wrap}
    .ve-fchip{border:1px solid #e5e7eb;background:#f5f6f8;color:#64748b;border-radius:999px;padding:4px 10px;font:inherit;font-size:11.5px;font-weight:700;cursor:pointer}
    .ve-fchip:hover{color:#18181b;border-color:#d1d5db}
    .ve-fchip.active{background:#18181b;border-color:#18181b;color:#ffffff}
    .ve-search-inp{width:100%;height:38px;box-sizing:border-box;border:1px solid #e5e7eb;border-radius:999px;padding:0 14px;font:inherit;font-size:12.5px;background:#ffffff;color:#18181b}
    .ve-search-inp:focus{outline:1px solid #18181b;outline-offset:2px}
    .ve-inspector{padding:12px 14px;border-bottom:1px solid #e5e7eb;background:#f5f6f8;max-height:46%;overflow-y:auto}
    .ve-inspector-hd{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:8px}
    .ve-inspector h2{font-size:13px;margin:0;color:#18181b;line-height:1.45}
    .ve-inspector p{font-size:12px;color:#64748b;margin:0;line-height:1.65}
    .ve-inspector label{display:grid;gap:5px;font-size:11.5px;font-weight:700;margin-bottom:9px;color:#18181b}
    .ve-inspector textarea,.ve-inspector input[type="text"],.ve-inspector input[type="url"]{width:100%;box-sizing:border-box;border:1px solid #e5e7eb;border-radius:14px;padding:8px 12px;font:inherit;font-size:12.5px;background:#ffffff;color:#18181b}
    .ve-inspector input[type="text"],.ve-inspector input[type="url"]{border-radius:999px;height:40px;padding:0 14px}
    .ve-inspector textarea{min-height:84px;resize:vertical}
    .ve-img-preview{width:100%;max-height:118px;object-fit:contain;background:#ffffff;border:1px solid #e5e7eb;border-radius:14px;margin-bottom:8px;padding:4px;box-sizing:border-box}
    .ve-img-actions{display:flex;gap:6px;margin-bottom:8px}
    .ve-img-actions .ve-btn{flex:1;justify-content:center}
    .ve-up-prog{margin-bottom:8px;padding:10px 12px;border-radius:14px;background:#ffffff;border:1px solid #e5e7eb}
    .ve-up-prog[hidden]{display:none}
    .ve-up-prog-hd{display:flex;align-items:center;justify-content:space-between;font-size:11.5px;font-weight:700;color:#18181b;margin-bottom:6px}
    .ve-up-prog-track{height:6px;border-radius:999px;background:#e5e7eb;overflow:hidden}
    .ve-up-prog-fill{height:100%;width:0%;background:#18181b;border-radius:999px;transition:width .14s ease}
    .ve-img-confirm{margin-bottom:8px;padding:10px 12px;border:1px solid #a7f3d0;background:#ecfdf5;color:#065f46;border-radius:14px;font-size:11.5px;line-height:1.6}
    .ve-img-confirm[hidden]{display:none}
    .ve-img-confirm-acts{display:flex;gap:6px;margin-top:7px}
    .ve-img-confirm-acts .ve-btn{flex:1;justify-content:center}
    .ve-media-tray{display:grid;grid-template-columns:repeat(3,1fr);gap:6px;max-height:165px;overflow:auto;padding:6px;border:1px solid #e5e7eb;border-radius:14px;background:#ffffff;margin-bottom:8px}
    .ve-media-tray[hidden]{display:none}
    .ve-media-thumb{border:1px solid #e5e7eb;border-radius:10px;padding:2px;background:#f5f6f8;cursor:pointer;overflow:hidden}
    .ve-media-thumb:hover{border-color:#18181b}
    .ve-media-thumb img{width:100%;height:50px;object-fit:cover;display:block;border-radius:8px}
    .ve-media-msg{grid-column:1/-1;color:#64748b;font-size:11.5px;padding:6px 2px}
    .ve-media-msg.err{color:#991b1b}
    .ve-adv-url{margin-top:4px;font-size:11.5px;color:#64748b}
    .ve-adv-url summary{cursor:pointer;font-weight:700;padding:4px 0;user-select:none}
    .ve-adv-url[open] summary{margin-bottom:6px;color:#18181b}
    .ve-serp{background:#f5f6f8;border-radius:14px;padding:12px 14px;margin-bottom:14px}
    .ve-serp-url{font-size:11px;color:#64748b;direction:ltr;text-align:left;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .ve-serp-title{font-size:13.5px;font-weight:700;color:#18181b;margin:4px 0;line-height:1.45}
    .ve-serp-desc{font-size:12px;color:#64748b;line-height:1.6}
    .ve-seo-form label{display:grid;gap:5px;font-size:12px;font-weight:700;margin-bottom:10px;color:#18181b}
    .ve-seo-form input[type="text"],.ve-seo-form textarea{width:100%;box-sizing:border-box;border:1px solid #e5e7eb;background:#ffffff;color:#18181b;font:inherit;font-size:12.5px}
    .ve-seo-form input[type="text"]{height:40px;border-radius:999px;padding:0 14px}
    .ve-seo-form textarea{border-radius:14px;padding:10px 12px;min-height:78px;resize:vertical}
    .ve-seo-pane{display:none}
    .ve-seo-btn-row{display:flex;gap:6px;margin-top:6px}
    .ve-seo-file-inp{display:none}
    .ve-seo-og-prev{display:none;width:100%;max-height:110px;object-fit:cover;border-radius:14px;border:1px solid #e5e7eb;margin-top:6px}
    .ve-seo-tray{display:none;grid-template-columns:repeat(3,1fr);gap:6px;max-height:170px;overflow:auto;padding:6px;border:1px solid #e5e7eb;border-radius:14px;background:#f5f6f8;margin-top:6px}
    .ve-native-select{display:none}
    .ve-list-wrap{flex:1;overflow:auto;padding:12px}
    .ve-list-title{font-size:12px;font-weight:700;color:#64748b;margin:0 0 8px}
    .ve-list-item{display:block;width:100%;text-align:right;border:1px solid #e5e7eb;background:#ffffff;border-radius:14px;padding:9px 12px;margin-bottom:6px;cursor:pointer;font:inherit;position:relative}
    .ve-list-item:hover{border-color:#d1d5db;background:#f5f6f8}
    .ve-list-item.active{border-color:#18181b;background:#f4f4f5}
    .ve-list-item.is-dirty::before{content:"";position:absolute;left:10px;top:12px;width:7px;height:7px;border-radius:999px;background:#18181b}
    .ve-list-item b{display:block;font-size:12.5px;color:#18181b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;padding-left:14px}
    .ve-list-item small{display:block;font-size:11px;color:#64748b;margin-top:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .ve-stage{flex:1;min-width:0;padding:16px;overflow:auto;background:#f3f4f6}
    .ve-frame{display:block;margin-inline:auto;width:100%;max-width:100%;height:100%;border:1px solid #e5e7eb;border-radius:20px;background:#ffffff;transition:width .2s ease}
    .ve-toast{font-size:12px;padding:5px 12px;border-radius:999px;display:none}
    .ve-toast.ok{display:inline-block;background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0}
    .ve-toast.err{display:inline-block;background:#fef2f2;color:#991b1b;border:1px solid #fecaca}
    .ve-pp-wrap{position:relative}
    .ve-pp-btn{display:inline-flex;align-items:center;gap:8px;max-width:270px;height:38px;padding:0 14px;border:1px solid #e5e7eb;border-radius:999px;background:#ffffff;color:#18181b;font:inherit;font-size:12.5px;font-weight:700;cursor:pointer}
    .ve-pp-btn:hover,.ve-pp-btn[aria-expanded="true"]{border-color:#18181b}
    .ve-pp-btn .ve-pp-t{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:130px}
    .ve-pp-btn .ve-pp-u{color:#64748b;font-size:11px;font-weight:500;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:90px}
    .ve-pp-pop{position:absolute;top:calc(100% + 6px);right:0;width:360px;max-width:92vw;background:#ffffff;border:1px solid #e5e7eb;border-radius:20px;z-index:60;padding:12px;display:flex;flex-direction:column;gap:8px}
    .ve-pp-pop[hidden]{display:none}
    .ve-pp-search{width:100%;height:38px;box-sizing:border-box;border:1px solid #e5e7eb;border-radius:999px;padding:0 14px;font:inherit;font-size:12.5px;background:#ffffff;color:#18181b;outline:none}
    .ve-pp-search:focus{outline:1px solid #18181b;outline-offset:2px}
    .ve-pp-cats{display:flex;gap:5px;flex-wrap:wrap}
    .ve-pp-cat{border:1px solid #e5e7eb;background:#f5f6f8;color:#64748b;border-radius:999px;padding:4px 11px;font:inherit;font-size:11.5px;font-weight:700;cursor:pointer}
    .ve-pp-cat.active{background:#18181b;border-color:#18181b;color:#ffffff}
    .ve-pp-list{max-height:290px;overflow-y:auto;display:flex;flex-direction:column;gap:2px}
    .ve-pp-item{display:flex;align-items:center;justify-content:space-between;gap:8px;width:100%;text-align:right;border:0;background:transparent;color:#18181b;border-radius:12px;padding:8px 10px;font:inherit;cursor:pointer}
    .ve-pp-item:hover,.ve-pp-item.kbd{background:#f5f6f8}
    .ve-pp-item.active{background:#f4f4f5;font-weight:700}
    .ve-pp-item b{display:block;font-size:12.5px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .ve-pp-item small{display:block;font-size:11px;color:#64748b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .ve-pp-empty{padding:16px;text-align:center;color:#64748b;font-size:12px}
    @media(max-width:900px){.ve-main{flex-direction:column}.ve-sidebar{width:100%;height:50%;border-left:0;border-bottom:1px solid #e5e7eb}}
  </style>
</head>
<body class="fi-admin-body">
  <div class="ve-shell">
    <header class="ve-bar">
      <div class="ve-group">
        <a class="brandmark" href="/admin/"><span class="fi-brand-mark" aria-hidden="true"><img src="../assets/logo.svg" alt="فستی‌لای" width="34" height="34"></span><span><b>ویرایشگر بصری</b></span></a>
        <select id="pageSelect" class="ve-native-select" aria-label="انتخاب صفحه" hidden data-fi-native data-fi-native-select>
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
        <div class="ve-list-wrap ve-seo-pane" id="veSeoPane">
          <div class="ve-list-title">سئوی اختصاصی این صفحه</div>
          <div class="ve-serp"><div class="ve-serp-url" id="veSerpUrl">/</div><div class="ve-serp-title" id="veSerpTitle">عنوان صفحه در گوگل</div><div class="ve-serp-desc" id="veSerpDesc">توضیحات متا در نتایج جست‌وجوی گوگل اینجا نمایش داده می‌شود.</div></div>
          <form class="ve-seo-form" id="veSeoForm">
            <label><span>عنوان سئو (<small id="veSeoTitleCnt">0/60</small>)</span><input type="text" id="veSeoTitle" maxlength="160" placeholder="عنوان صفحه برای گوگل"></label>
            <label><span>توضیحات متا (<small id="veSeoDescCnt">0/160</small>)</span><textarea id="veSeoDesc" maxlength="320" placeholder="خلاصه جذاب صفحه برای نمایش در نتایج گوگل"></textarea></label>
            <label><span>تصویر اشتراک‌گذاری (OG Image)</span><input type="text" id="veSeoOgImg" dir="ltr" placeholder="/uploads/cover.webp"><div class="ve-seo-btn-row"><button type="button" class="ve-btn grow" id="veSeoPickMedia">انتخاب از رسانه</button><button type="button" class="ve-btn grow" id="veSeoUploadBtn">آپلود تصویر</button><input type="file" class="ve-seo-file-inp" id="veSeoUploadInp" accept="image/jpeg,image/png,image/webp,image/gif"></div><img id="veSeoOgPreview" class="ve-seo-og-prev" alt=""><div id="veSeoMediaTray" class="ve-seo-tray"></div></label>
            <label><span>نشانی مرجع صفحه (اختیاری)</span><input type="text" id="veSeoCanon" dir="ltr" placeholder="https://example.ir/..."></label>
            <label class="fi-switch-row"><span class="fi-switch-row-label">عدم نمایش این صفحه در گوگل</span><span class="fi-pill-switch"><input type="checkbox" id="veSeoNoindex" role="switch"><span class="fi-pill-track" aria-hidden="true"></span></span></label>
            <button type="submit" class="ve-btn primary full" id="veSeoSaveBtn">ذخیره سئوی این صفحه</button>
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
