<?php
declare(strict_types=1);

/**
 * Shared Unified Admin Shell Layout for Fastilie (Phase J).
 * Provides a persistent RTL sidebar, topbar, RBAC-aware navigation,
 * mobile drawer toggle, and global FastilieUX (Toast, Confirm Modal, Drawer, Media Picker).
 */

if (!function_exists('fi_admin_nav_items')) {
  function fi_admin_nav_items(?string $root = null): array {
    $groups = [
      [
        'group' => 'سایت و صفحات',
        'items' => [
          ['id' => 'dashboard', 'label' => 'داشبورد', 'href' => '/admin/index.php', 'perm' => null, 'icon' => 'home'],
          ['id' => 'visual', 'label' => 'ویرایشگر بصری', 'href' => '/admin/visual-editor.php', 'perm' => 'content', 'icon' => 'palette'],
          ['id' => 'site', 'label' => 'قالب و صفحات', 'href' => '/admin/site.php', 'perm' => 'site', 'icon' => 'globe'],
        ],
      ],
      [
        'group' => 'محتوا و مخاطبان',
        'items' => [
          ['id' => 'ai-sync', 'label' => 'همگام‌سازی محتوا با AI', 'href' => '/admin/ai-sync.php', 'perm' => 'content', 'icon' => 'refresh-cw'],
          ['id' => 'blog', 'label' => 'وبلاگ', 'href' => '/modules/blog/admin.php', 'perm' => 'blog', 'icon' => 'pen-tool'],
          ['id' => 'media', 'label' => 'رسانه‌ها', 'href' => '/modules/media/admin.php', 'perm' => 'media', 'icon' => 'image'],
          ['id' => 'forms', 'label' => 'فرم‌ها', 'href' => '/modules/forms/admin.php', 'perm' => 'forms', 'icon' => 'inbox'],
          ['id' => 'campaigns', 'label' => 'کمپین‌ها', 'href' => '/modules/campaigns/admin.php', 'perm' => 'campaigns', 'icon' => 'megaphone'],
          ['id' => 'reviews', 'label' => 'دیدگاه‌ها', 'href' => '/modules/reviews/admin.php', 'perm' => 'reviews', 'icon' => 'star'],
          ['id' => 'users', 'label' => 'کاربران', 'href' => '/modules/users/admin.php', 'perm' => 'users', 'icon' => 'users'],
        ],
      ],
      [
        'group' => 'فروشگاه',
        'items' => [
          ['id' => 'shop', 'label' => 'فروشگاه و سفارش‌ها', 'href' => '/modules/shop/admin.php', 'perm' => 'shop', 'icon' => 'shopping-bag'],
        ],
      ],
      [
        'group' => 'سئو و سیستم',
        'items' => [
          ['id' => 'seo', 'label' => 'سئو و آدرس‌ها', 'href' => '/admin/seo.php', 'perm' => 'seo', 'icon' => 'search'],
          ['id' => 'system', 'label' => 'تنظیمات و سیستم', 'href' => '/admin/system.php', 'perm' => 'settings', 'icon' => 'settings'],
        ],
      ],
    ];
    $r = $root ?? FASTILIE_ROOT;
    $modOn = static fn(string $slug): bool => !function_exists('fi_module_enabled') || fi_module_enabled($slug, $r);
    $gated = ['blog', 'media', 'campaigns', 'forms', 'shop', 'reviews', 'users'];
    foreach ($groups as $gi => $grp) {
      $groups[$gi]['items'] = array_values(array_filter(
        $grp['items'],
        static fn(array $it): bool => !in_array((string)($it['id'] ?? ''), $gated, true) || $modOn((string)$it['id'])
      ));
    }
    if (function_exists('fi_modules_admin_menus')) {
      $seenIds = [];
      foreach ($groups as $gi => $grp) {
        foreach ($grp['items'] as $it) { $seenIds[(string)$it['id']] = true; }
      }
      foreach (fi_modules_admin_menus($root) as $mm) {
        if (isset($seenIds[$mm['id']])) continue;
        $targetIdx = null;
        foreach ($groups as $gi => $grp) {
          if ($grp['group'] === $mm['group']) { $targetIdx = $gi; break; }
        }
        if ($targetIdx === null) {
          $groups[] = ['group' => $mm['group'] !== '' ? $mm['group'] : 'ماژول‌ها', 'items' => []];
          $targetIdx = count($groups) - 1;
        }
        $groups[$targetIdx]['items'][] = [
          'id' => $mm['id'],
          'label' => $mm['label'],
          'href' => $mm['href'],
          'perm' => $mm['perm'],
          'icon' => $mm['icon'],
        ];
        $seenIds[$mm['id']] = true;
      }
    }
    return $groups;
  }
}

if (!function_exists('fi_admin_sidebar_badges')) {
  function fi_admin_sidebar_badges(string $root = FASTILIE_ROOT): array {
    $badges = ['forms' => 0, 'shop' => 0, 'reviews' => 0];
    $can = static fn(string $perm): bool => !function_exists('fi_admin_can') || fi_admin_can($perm);
    $modOn = static fn(string $slug): bool => !function_exists('fi_module_enabled') || fi_module_enabled($slug, $root);

    if ($modOn('forms') && $can('forms')) {
      $fPath = rtrim($root, '/') . '/storage/forms-submissions.json';
      if (is_file($fPath)) {
        $fraw = json_decode((string)@file_get_contents($fPath), true);
        $badges['forms'] = is_array($fraw['submissions'] ?? null) ? count($fraw['submissions']) : (is_array($fraw) ? count($fraw) : 0);
      } elseif (is_file(dirname(__DIR__) . '/modules/forms/forms-core.php')) {
        try {
          require_once dirname(__DIR__) . '/modules/forms/forms-core.php';
          foreach (fi_forms_list($root) as $fm) { $badges['forms'] += (int)($fm['unread'] ?? 0); }
        } catch (Throwable $e) {}
      }
    }

    if ($modOn('shop') && ($can('shop') || $can('orders')) && function_exists('fi_db_is_sql') && fi_db_is_sql($root)) {
      try {
        $pdo = fi_db($root);
        $tOrders = fi_db_table('shop_orders', $root);
        $badges['shop'] = (int)$pdo->query("SELECT COUNT(*) FROM {$tOrders} WHERE order_status IN ('pending_payment','verify_pending','processing') OR payment_status = 'awaiting_verification'")->fetchColumn();
      } catch (Throwable $e) {}
    }

    if ($modOn('reviews') && $can('reviews') && is_file(dirname(__DIR__) . '/modules/reviews/reviews-core.php')) {
      try {
        require_once dirname(__DIR__) . '/modules/reviews/reviews-core.php';
        $rv = fi_reviews_list(['status' => 'pending'], false, $root);
        $badges['reviews'] = is_array($rv['items'] ?? null) ? count($rv['items']) : 0;
      } catch (Throwable $e) {}
    }
    return $badges;
  }
}

if (!function_exists('fi_admin_cmdk_items')) {
  function fi_admin_cmdk_items(?string $root = null): array {
    $r = $root ?? FASTILIE_ROOT;
    $modOn = static fn(string $slug): bool => !function_exists('fi_module_enabled') || fi_module_enabled($slug, $r);
    $can = static fn(?string $perm): bool => $perm === null || $perm === '' || !function_exists('fi_admin_can') || fi_admin_can($perm) || ($perm === 'shop' && fi_admin_can('orders'));
    $catalog = [
      ['title' => 'داشبورد مدیریت', 'group' => 'محتوا و عملیات روزمره', 'href' => '/admin/index.php', 'perm' => null, 'keywords' => 'home dashboard خلاصه گزارش'],
      ['title' => 'ویرایشگر بصری سایت', 'group' => 'محتوا و عملیات روزمره', 'href' => '/admin/visual-editor.php', 'perm' => 'content', 'keywords' => 'visual editor طراحی ویرایش متن'],
      ['title' => 'همگام‌سازی محتوا با AI (خروجی و ورودی)', 'group' => 'محتوا و عملیات روزمره', 'href' => '/admin/ai-sync.php', 'perm' => 'content', 'keywords' => 'ai sync export import json zip خروجی ورودی بسته محتوا هوش مصنوعی'],
      ['title' => 'مدیریت وبلاگ و مقالات', 'group' => 'محتوا و عملیات روزمره', 'href' => '/modules/blog/admin.php', 'perm' => 'blog', 'mod' => 'blog', 'keywords' => 'blog posts نوشته مقاله'],
      ['title' => 'کتابخانه رسانه و تصاویر', 'group' => 'محتوا و عملیات روزمره', 'href' => '/modules/media/admin.php', 'perm' => 'media', 'mod' => 'media', 'keywords' => 'media upload آپلود عکس فایل'],
      ['title' => 'بنرها و کمپین‌های تبلیغاتی', 'group' => 'محتوا و عملیات روزمره', 'href' => '/modules/campaigns/admin.php', 'perm' => 'campaigns', 'mod' => 'campaigns', 'keywords' => 'banner slider campaign اسلایدر'],
      ['title' => 'فرم‌ها و پیام‌های دریافتی', 'group' => 'محتوا و عملیات روزمره', 'href' => '/modules/forms/admin.php', 'perm' => 'forms', 'mod' => 'forms', 'keywords' => 'forms تماس با ما پیام'],
      ['title' => 'محصولات فروشگاه', 'group' => 'فروشگاه و مشتریان', 'href' => '/modules/shop/admin.php?tab=products', 'perm' => 'shop', 'mod' => 'shop', 'keywords' => 'shop products کالا موجودی قیمت'],
      ['title' => 'سفارش‌ها و رسیدهای پرداخت', 'group' => 'فروشگاه و مشتریان', 'href' => '/modules/shop/admin.php?tab=orders', 'perm' => 'orders', 'mod' => 'shop', 'keywords' => 'orders سفارش کارت به کارت رهگیری'],
      ['title' => 'کدهای تخفیف فروشگاه', 'group' => 'فروشگاه و مشتریان', 'href' => '/modules/shop/admin.php?tab=coupons', 'perm' => 'shop', 'mod' => 'shop', 'keywords' => 'coupons discount تخفیف'],
      ['title' => 'روش‌های ارسال و هزینه پست', 'group' => 'فروشگاه و مشتریان', 'href' => '/modules/shop/admin.php?tab=shipping', 'perm' => 'shop', 'mod' => 'shop', 'keywords' => 'shipping پست استان ارسال'],
      ['title' => 'درگاه پرداخت و مالیات فروشگاه', 'group' => 'فروشگاه و مشتریان', 'href' => '/modules/shop/admin.php?tab=payments', 'perm' => 'orders', 'mod' => 'shop', 'keywords' => 'payment zarinpal zibal زرین‌پال زیبال مالیات'],
      ['title' => 'ویترین و قالب فروشگاه', 'group' => 'فروشگاه و مشتریان', 'href' => '/modules/shop/admin.php?tab=storefront', 'perm' => 'shop', 'mod' => 'shop', 'keywords' => 'storefront ویترین قالب'],
      ['title' => 'دیدگاه‌ها و امتیازهای کاربران', 'group' => 'فروشگاه و مشتریان', 'href' => '/modules/reviews/admin.php', 'perm' => 'reviews', 'mod' => 'reviews', 'keywords' => 'reviews comments نظرات تایید'],
      ['title' => 'کاربران و مشتریان سایت', 'group' => 'فروشگاه و مشتریان', 'href' => '/modules/users/admin.php', 'perm' => 'users', 'mod' => 'users', 'keywords' => 'users customers حساب کاربری'],
      ['title' => 'مدیریت برگه‌های سایت (HTML)', 'group' => 'قالب و تنظیمات پایه', 'href' => '/admin/site.php?tab=pages', 'perm' => 'site', 'keywords' => 'pages برگه‌ها html صفحه'],
      ['title' => 'آپلود قالب ZIP و بازگشت نسخه (Rollback)', 'group' => 'قالب و تنظیمات پایه', 'href' => '/admin/site.php?tab=upload', 'perm' => 'site', 'keywords' => 'zip upload rollback قالب'],
      ['title' => 'اجزای مشترک هدر و فوتر (Global Partials)', 'group' => 'قالب و تنظیمات پایه', 'href' => '/admin/site.php?tab=partials', 'perm' => 'site', 'keywords' => 'partials header footer منو هدر فوتر'],
      ['title' => 'دستیار پرامپت هوش مصنوعی و اتصال قالب', 'group' => 'قالب و تنظیمات پایه', 'href' => '/admin/site.php?tab=integration', 'perm' => 'site', 'keywords' => 'ai prompt theme bridge هوش مصنوعی'],
      ['title' => 'تنظیمات سئو و ریدایرکت ۳۰۱', 'group' => 'قالب و تنظیمات پایه', 'href' => '/admin/seo.php', 'perm' => 'seo', 'keywords' => 'seo sitemap robots 301 redirect سئو'],
      ['title' => 'فونت پنل و سایت', 'group' => 'قالب و تنظیمات پایه', 'href' => '/admin/fonts.php', 'perm' => 'settings', 'keywords' => 'fonts typography woff2 فونت'],
      ['title' => 'دیتابیس، دانلود اسنپ‌شات و بکاپ کامل', 'group' => 'ابزارهای پیشرفته و نگهداری', 'href' => '/admin/system.php?tab=database', 'perm' => 'settings', 'keywords' => 'database sqlite mysql backup بکاپ دیتابیس'],
      ['title' => 'امنیت ورود، 2FA و تغییر رمز مالک', 'group' => 'ابزارهای پیشرفته و نگهداری', 'href' => '/admin/system.php?tab=security', 'perm' => 'settings', 'keywords' => '2fa totp security password رمز امنیت'],
      ['title' => 'مدیران و سطوح دسترسی (RBAC)', 'group' => 'ابزارهای پیشرفته و نگهداری', 'href' => '/admin/system.php?tab=admins', 'perm' => 'settings', 'keywords' => 'rbac admins roles مدیران دسترسی'],
      ['title' => 'حالت تعمیرات و لاگ امنیتی', 'group' => 'ابزارهای پیشرفته و نگهداری', 'href' => '/admin/system.php?tab=maintenance', 'perm' => 'settings', 'keywords' => 'maintenance audit log تعمیرات لاگ'],
      ['title' => 'سلامت و امنیت هاست', 'group' => 'ابزارهای پیشرفته و نگهداری', 'href' => '/admin/health.php', 'perm' => 'settings', 'keywords' => 'health php error log سلامت هاست'],
      ['title' => 'بروزرسانی هسته فستیلی', 'group' => 'ابزارهای پیشرفته و نگهداری', 'href' => '/admin/updater.php', 'perm' => 'settings', 'keywords' => 'updater update github zip بروزرسانی'],
      ['title' => 'مهاجرت از وردپرس، ووکامرس و المنتور', 'group' => 'ابزارهای پیشرفته و نگهداری', 'href' => '/modules/wp-migrator/admin.php', 'perm' => 'settings', 'mod' => 'wp-migrator', 'keywords' => 'wordpress woocommerce elementor migration مهاجرت وردپرس المنتور'],
      ['title' => 'تغییر تم شب و روز پنل', 'group' => 'عملیات سریع', 'action' => 'toggle_theme', 'perm' => null, 'keywords' => 'dark light theme شب روز تم'],
      ['title' => 'مشاهده سایت در تب جدید', 'group' => 'عملیات سریع', 'href' => '/', 'external' => true, 'perm' => null, 'keywords' => 'view site مشاهده سایت'],
    ];
    if (function_exists('fi_modules_admin_menus')) {
      $seenHrefs = array_flip(array_column($catalog, 'href'));
      foreach (fi_modules_admin_menus($r) as $mm) {
        if (isset($seenHrefs[$mm['href']])) continue;
        $catalog[] = [
          'title' => $mm['label'],
          'group' => $mm['group'],
          'href' => $mm['href'],
          'perm' => $mm['perm'],
          'keywords' => $mm['id'] . ' ' . $mm['slug'] . ' ' . $mm['label'],
        ];
      }
    }
    $out = [];
    foreach ($catalog as $c) {
      if (!empty($c['mod']) && !$modOn((string)$c['mod'])) continue;
      if ($can($c['perm'])) {
        unset($c['perm'], $c['mod']);
        $out[] = $c;
      }
    }
    return $out;
  }
}

if (!function_exists('fi_csp_nonce')) {
  function fi_csp_nonce(): string {
    static $nonce = null;
    if ($nonce === null) {
      $nonce = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
    }
    return $nonce;
  }
}

if (!function_exists('fi_admin_send_security_headers')) {
  function fi_admin_send_security_headers(): void {
    if (headers_sent()) return;
    $nonce = fi_csp_nonce();
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob: https:; style-src 'self' 'unsafe-inline'; script-src 'self' 'nonce-{$nonce}'; font-src 'self' data:; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-LiteSpeed-Cache-Control: no-cache');
  }
}

if (!function_exists('fi_admin_shell_start')) {
  function fi_admin_shell_start(string $pageTitle, string $activeNav = '', array $opts = []): void {
    fi_admin_send_security_headers();
    if (function_exists('fi_maintenance_read')) { $mSt = fi_maintenance_read(FASTILIE_ROOT); $mFlg = FASTILIE_ROOT . '/storage/maintenance.flag'; if (!empty($mSt['enabled']) && !is_file($mFlg)) @file_put_contents($mFlg, '1', LOCK_EX); elseif (empty($mSt['enabled']) && is_file($mFlg)) @unlink($mFlg); }
    
    $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $base = rtrim((string)($opts['base_path'] ?? ''), '/');
    $assetBase = $base !== '' ? ($base . '/assets') : '/assets';
    $subtitle = (string)($opts['subtitle'] ?? '');
    $topbarActions = (string)($opts['topbar_actions'] ?? '');
    $extraHead = (string)($opts['extra_head'] ?? '');
    $csrf = function_exists('fi_csrf') ? fi_csrf() : '';
    $adminName = (string)($_SESSION['fi_admin_username'] ?? 'مدیر');
    $adminRole = (string)($_SESSION['fi_admin_role'] ?? 'owner');
    $roleLabels = [
      'owner' => 'مالک اصلی',
      'admin' => 'مدیر کل',
      'shop_manager' => 'مدیر فروشگاه',
      'editor' => 'ویرایشگر',
      'support' => 'پشتیبانی',
    ];
    $roleLabel = $roleLabels[$adminRole] ?? $adminRole;

    echo "<!doctype html>\n<html lang=\"fa\" dir=\"rtl\">\n<head>\n";
    echo "  <meta charset=\"utf-8\">\n";
    echo "  <meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">\n";
    echo "  <title>{$e($pageTitle)} | Fastilie</title>\n";
    echo "  <link rel=\"icon\" href=\"{$e($assetBase)}/favicon.svg\">\n";
    echo "  <script nonce=\"" . fi_csp_nonce() . "\">try{if(localStorage.getItem('fi_admin_theme')==='dark')document.documentElement.dataset.theme='dark';if(localStorage.getItem('fi_sidebar_collapsed')==='1')document.documentElement.dataset.sidebar='collapsed';}catch(_){}</script>\n";
    $ver = rawurlencode(defined('FASTILIE_VERSION') ? FASTILIE_VERSION : '0.9.2.02');
    echo "  <link rel=\"stylesheet\" href=\"{$e($assetBase)}/fi-tokens.css?v={$ver}\">\n";
    echo "  <link rel=\"stylesheet\" href=\"{$e($assetBase)}/admin.css?v={$ver}\">\n";
    echo "  <link rel=\"stylesheet\" href=\"{$e($assetBase)}/admin-widgets.css?v={$ver}\">\n";
    echo "  <link rel=\"stylesheet\" href=\"{$e($assetBase)}/fi-ui.css?v={$ver}\">\n";
    echo "  <link rel=\"stylesheet\" href=\"{$e($assetBase)}/admin-pages.css?v={$ver}\">\n";
    if (!function_exists('fi_fonts_admin_css') && is_file(dirname(__DIR__) . '/fonts-manager.php')) { require_once dirname(__DIR__) . '/fonts-manager.php'; } if (function_exists('fi_fonts_admin_css')) { $dynFontCss = fi_fonts_admin_css(FASTILIE_ROOT); if ($dynFontCss !== '') echo "  <style>{$dynFontCss}</style>\n"; }
    if ($extraHead !== '') {
      echo $extraHead . "\n";
    }
    echo "</head>\n<body class=\"fi-admin-body\">\n";
    echo "<div class=\"fi-shell\">\n";
    echo "  <div class=\"fi-sidebar-backdrop\" data-fi-sidebar-close></div>\n";
    echo "  <aside class=\"fi-sidebar\" id=\"fiSidebar\" aria-label=\"منوی مدیریت\">\n";
    echo "    <div class=\"fi-sidebar-brand\">\n";
    echo "      <a href=\"/admin/index.php\" class=\"fi-brand-link\">\n";
    echo "        <img src=\"{$e($assetBase)}/fastilie-logo.webp\" alt=\"Fastilie\" width=\"32\" height=\"32\" style=\"border-radius:8px;object-fit:contain\">\n";
    echo "        <strong style=\"font-size:16px;font-weight:800;letter-spacing:-.2px\">فستیلی</strong>\n";
    echo "      </a>\n";
    $colIco = function_exists('fi_icon') ? fi_icon('chevron-right', 15) : '›';
    echo "      <button type=\"button\" class=\"fi-sidebar-collapse\" id=\"fiSidebarCollapse\" data-fi-sidebar-collapse title=\"جمع‌کردن یا بازکردن منو\" aria-label=\"جمع‌کردن یا بازکردن منو\" aria-expanded=\"true\">{$colIco}</button>\n";
    echo "      <button type=\"button\" class=\"fi-sidebar-close\" data-fi-sidebar-close aria-label=\"بستن منو\">✕</button>\n";
    echo "    </div>\n";
    $navBadges = fi_admin_sidebar_badges(FASTILIE_ROOT);
    echo "    <nav class=\"fi-nav\">\n";
    foreach (fi_admin_nav_items() as $grp) {
      $visible = [];
      foreach ($grp['items'] as $it) {
        $perm = (string)($it['perm'] ?? '');
        if ($perm === '' || !function_exists('fi_admin_can') || fi_admin_can($perm) || ($perm === 'shop' && fi_admin_can('orders'))) {
          $visible[] = $it;
        }
      }
      if (!$visible) continue;
      echo "      <div class=\"fi-nav-group\">\n";
      echo "        <div class=\"fi-nav-group-title\">{$e($grp['group'])}</div>\n";
      foreach ($visible as $it) {
        $cls = ($it['id'] === $activeNav) ? 'fi-nav-link active' : 'fi-nav-link';
        $badge = '';
        $bcnt = (int)($navBadges[$it['id']] ?? 0);
        if ($bcnt > 0) {
          $bTone = ($it['id'] === 'shop' || $it['id'] === 'reviews') ? 'fi-nav-badge--warn' : 'fi-nav-badge--primary';
          $bcntFa = str_replace(['0','1','2','3','4','5','6','7','8','9'], ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'], (string)$bcnt); $badge = '<span class="fi-nav-badge ' . $bTone . '" data-fi-badge="' . $e($it['id']) . '">' . $bcntFa . '</span>';
        }
        echo "        <a class=\"{$cls}\" href=\"{$e($it['href'])}\" title=\"{$e($it['label'])}\"><span class=\"fi-nav-ico\">" . (function_exists('fi_icon') ? fi_icon((string)$it['icon'], 17) : $e($it['icon'])) . "</span><span class=\"fi-nav-lbl\">{$e($it['label'])}</span>{$badge}</a>\n";
      }
      echo "      </div>\n";
    }
    echo "    </nav>\n";
    $usrIco = function_exists('fi_icon') ? fi_icon('users', 16) : '';
    $setIco = function_exists('fi_icon') ? fi_icon('settings', 15) : '';
    $extIco = function_exists('fi_icon') ? fi_icon('external-link', 15) : '';
    $outIco = function_exists('fi_icon') ? fi_icon('log-out', 15) : '';
    $profileHref = (function_exists('fi_admin_role') && fi_admin_role() === 'owner') ? '/admin/system.php?tab=rbac' : '/admin/system.php';
    echo "    <div class=\"fi-sidebar-foot\">\n";
    echo "      <div class=\"fi-profile-wrap\">\n";
    echo "        <div class=\"fi-profile-menu\" id=\"fiProfileMenu\" hidden>\n";
    echo "          <a href=\"{$profileHref}\" class=\"fi-profile-item\">{$setIco}<span>تنظیمات حساب و امنیت</span></a>\n";
    echo "          <a href=\"/\" target=\"_blank\" rel=\"noopener\" class=\"fi-profile-item\">{$extIco}<span>مشاهده سایت</span></a>\n";
    echo '          <form method="post" action="/admin/logout.php" class="fi-profile-logout"><input type="hidden" name="csrf" value="' . $e(fi_csrf()) . '"><button type="submit" class="fi-profile-item danger">' . $outIco . '<span>خروج از حساب</span></button></form>' . "\n";
    echo "        </div>\n";
    echo "        <button type=\"button\" class=\"fi-profile-btn\" id=\"fiProfileBtn\" aria-haspopup=\"true\" aria-expanded=\"false\">\n";
    echo "          <span class=\"fi-profile-ico\">{$usrIco}</span>\n";
    echo "          <span class=\"fi-profile-name\">{$e($adminName)}</span>\n";
    $chevIco = function_exists('fi_icon') ? fi_icon('chevron-up', 15) : ''; echo "          <span class=\"fi-profile-chev\" aria-hidden=\"true\">{$chevIco}</span>\n";
    echo "        </button>\n";
    echo "      </div>\n";
    echo "    </div>\n";
    echo "  </aside>\n";
    echo "  <div class=\"fi-main\">\n";
    echo "    <header class=\"fi-topbar\">\n";
    echo "      <div class=\"fi-topbar-right\">\n";
    echo "        <button type=\"button\" class=\"fi-menu-btn\" data-fi-sidebar-toggle aria-label=\"باز کردن منو\">☰</button>\n";
    echo "        <h1 class=\"fi-page-title\">{$e($pageTitle)}</h1>\n";
    echo "      </div>\n";
    $sunIco = function_exists('fi_icon') ? fi_icon('sun', 16) : '';
    $moonIco = function_exists('fi_icon') ? fi_icon('moon', 16) : '';
    $searchIco = function_exists('fi_icon') ? fi_icon('search', 15) : '';
    $cmdkBtn = '<button type="button" class="fi-cmdk-trigger" id="fiCmdkBtn" title="جستجوی سریع (Ctrl+K)" aria-label="جستجوی سریع (Ctrl+K)">' . $searchIco . '<span class="fi-cmdk-trigger-lbl">جستجوی سریع...</span><kbd class="fi-cmdk-kbd">Ctrl+K</kbd></button>';
    $themeBtn = '<button type="button" class="fi-theme-btn" id="fiThemeToggle" title="تغییر تم شب و روز" aria-label="تغییر تم شب و روز"><span class="fi-ico-moon">' . $moonIco . '</span><span class="fi-ico-sun">' . $sunIco . '</span></button>';
    $siteIconBtn = '<a href="/" target="_blank" rel="noopener" class="fi-theme-btn" title="مشاهده سایت" aria-label="مشاهده سایت">' . $extIco . '</a>';
    echo "      <div class=\"fi-topbar-actions\">{$cmdkBtn}{$topbarActions}{$siteIconBtn}{$themeBtn}</div>\n";
    echo "    </header>\n";
    echo "    <main class=\"fi-content\">\n";
    if ($csrf !== '') {
      echo "<script nonce=\"" . fi_csp_nonce() . "\">window.FASTILIE_CSRF=" . json_encode($csrf, JSON_UNESCAPED_UNICODE) . ";</script>\n";
    }
    if (($_GET['from'] ?? '') === 'checklist' && $activeNav !== 'dashboard' && is_file(__DIR__ . '/views/setup-checklist.php')) {
      require_once __DIR__ . '/views/setup-checklist.php';
      if (function_exists('fi_dashboard_render_checklist_nav_bar')) {
        fi_dashboard_render_checklist_nav_bar($activeNav, FASTILIE_ROOT);
      }
    }
  }
}

if (!function_exists('fi_admin_shell_end')) {
  function fi_admin_shell_end(array $extraScripts = [], array $opts = []): void {
    $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $base = rtrim((string)($opts['base_path'] ?? ''), '/');
    $assetBase = $base !== '' ? ($base . '/assets') : '/assets';
    echo "    </main>\n";
    echo "  </div>\n";
    echo "</div>\n";
    $ver = rawurlencode(defined('FASTILIE_VERSION') ? FASTILIE_VERSION : '0.9.2.02');
    $cmdkJson = json_encode(fi_admin_cmdk_items(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    echo "<script type=\"application/json\" id=\"fiCmdkData\" nonce=\"" . fi_csp_nonce() . "\">{$cmdkJson}</script>\n";
    echo "<script src=\"{$e($assetBase)}/admin-ux.js?v={$ver}\" defer></script>\n";
    echo "<script src=\"{$e($assetBase)}/admin-microcopy.js?v={$ver}\" defer></script>\n";
    echo "<script src=\"{$e($assetBase)}/admin-reauth.js?v={$ver}\" defer></script>\n";
    echo "<script src=\"{$e($assetBase)}/admin-api.js?v={$ver}\" defer></script>\n";
    echo "<script src=\"{$e($assetBase)}/admin-widgets.js?v={$ver}\" defer></script>\n";
    echo "<script src=\"{$e($assetBase)}/admin-cmdk.js?v={$ver}\" defer></script>\n";
    foreach ($extraScripts as $src) {
      echo "<script src=\"{$e($src)}\" defer></script>\n";
    }
    echo "</body>\n</html>\n";
  }
}
