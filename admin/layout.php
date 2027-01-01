<?php
declare(strict_types=1);

/**
 * Shared Unified Admin Shell Layout for Fastilie (Phase J).
 * Provides a persistent RTL sidebar, topbar, RBAC-aware navigation,
 * mobile drawer toggle, and global FastilieUX (Toast, Confirm Modal, Drawer, Media Picker).
 */

if (!function_exists('fi_admin_nav_items')) {
  function fi_admin_nav_items(?string $root = null): array {
    $r = $root ?? FASTILIE_ROOT;
    $modOn = static fn(string $slug): bool => !function_exists('fi_module_enabled') || fi_module_enabled($slug, $r);

    $groups = [
      [
        'group' => 'سایت و صفحات',
        'items' => [
          ['id' => 'dashboard', 'label' => 'داشبورد', 'href' => '/admin/index.php', 'perm' => null, 'icon' => 'home'],
          ['id' => 'pages', 'label' => 'برگه‌ها', 'href' => '/admin/content.php', 'perm' => 'content', 'icon' => 'file-text'],
          ['id' => 'site', 'label' => 'قالب و ظاهر', 'href' => '/admin/site.php', 'perm' => 'site', 'icon' => 'palette'],
          ['id' => 'visual', 'label' => 'ویرایشگر بصری', 'href' => '/admin/visual-editor.php', 'perm' => 'content', 'icon' => 'layers'],
        ],
      ],
      [
        'group' => 'محتوا و مخاطبان',
        'items' => array_values(array_filter([
          $modOn('blog') ? ['id' => 'blog', 'label' => 'وبلاگ', 'href' => '/modules/blog/admin.php', 'perm' => 'blog', 'icon' => 'pen-tool'] : null,
          $modOn('collections') ? ['id' => 'collections', 'label' => 'مجموعه‌ها', 'href' => '/modules/collections/admin.php', 'perm' => 'content', 'icon' => 'layers'] : null,
          $modOn('media') ? ['id' => 'media', 'label' => 'رسانه‌ها', 'href' => '/modules/media/admin.php', 'perm' => 'media', 'icon' => 'image'] : null,
          $modOn('forms') ? ['id' => 'forms', 'label' => 'فرم‌ها', 'href' => '/modules/forms/admin.php', 'perm' => 'forms', 'icon' => 'inbox'] : null,
          $modOn('campaigns') ? ['id' => 'campaigns', 'label' => 'کمپین‌ها', 'href' => '/modules/campaigns/admin.php', 'perm' => 'campaigns', 'icon' => 'megaphone'] : null,
          $modOn('reviews') ? ['id' => 'reviews', 'label' => 'دیدگاه‌ها', 'href' => '/modules/reviews/admin.php', 'perm' => 'reviews', 'icon' => 'star'] : null,
          $modOn('users') ? ['id' => 'users', 'label' => 'کاربران', 'href' => '/modules/users/admin.php', 'perm' => 'users', 'icon' => 'users'] : null,
        ])),
      ],
    ];

    if ($modOn('shop')) {
      $groups[] = [
        'group' => 'فروشگاه',
        'items' => [
          ['id' => 'shop', 'label' => 'فروشگاه و سفارش‌ها', 'href' => '/modules/shop/admin.php', 'perm' => 'shop', 'icon' => 'shopping-bag'],
        ],
      ];
    }

    $groups[] = [
      'group' => 'سئو و سیستم',
      'items' => [
        ['id' => 'seo', 'label' => 'سئو و آدرس‌ها', 'href' => '/admin/seo.php', 'perm' => 'seo', 'icon' => 'globe'],
        ['id' => 'system', 'label' => 'تنظیمات و سیستم', 'href' => '/admin/settings.php', 'perm' => null, 'icon' => 'settings'],
      ],
    ];

    if (function_exists('fi_modules_admin_menus')) {
      $seenIds = [];
      foreach ($groups as $grp) {
        foreach ($grp['items'] as $it) { $seenIds[(string)$it['id']] = true; }
      }
      foreach (fi_modules_admin_menus($r) as $mm) {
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
    $badges = ['forms' => 0, 'shop' => 0, 'reviews' => 0, 'settings' => 0];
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
    $badges['audience'] = (int)($badges['forms'] ?? 0) + (int)($badges['reviews'] ?? 0);
    if (function_exists('fi_admin_role') && fi_admin_role() === 'owner') {
      if (!function_exists('fi_updater_cache_read') && is_file(dirname(__DIR__) . '/updater.php')) {
        require_once dirname(__DIR__) . '/updater.php';
      }
      if (function_exists('fi_updater_cache_read')) {
        $uc = fi_updater_cache_read($root);
        if (!empty($uc['has_update'])) { $badges['settings'] = 1; $badges['system'] = 1; }
      }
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
      ['title' => 'مجموعه‌های ساختاریافته (کیس‌استادی، تیم، نمونه‌کار)', 'group' => 'محتوا و عملیات روزمره', 'href' => '/modules/collections/admin.php', 'perm' => 'content', 'mod' => 'collections', 'keywords' => 'collections case study team portfolio مجموعه کیس استادی نمونه‌کار'],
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
      ['title' => 'مدیریت برگه‌های سایت', 'group' => 'قالب و تنظیمات پایه', 'href' => '/admin/site.php?tab=pages', 'perm' => 'site', 'keywords' => 'pages برگه‌ها html صفحه'],
      ['title' => 'آپلود قالب ZIP و بازگردانی نسخه قبلی', 'group' => 'قالب و تنظیمات پایه', 'href' => '/admin/site.php?tab=upload', 'perm' => 'site', 'keywords' => 'zip upload rollback قالب'],
      ['title' => 'اجزای مشترک هدر و فوتر', 'group' => 'قالب و تنظیمات پایه', 'href' => '/admin/site.php?tab=partials', 'perm' => 'site', 'keywords' => 'partials header footer منو هدر فوتر'],
      ['title' => 'دستیار پرامپت هوش مصنوعی و اتصال قالب', 'group' => 'قالب و تنظیمات پایه', 'href' => '/admin/site.php?tab=integration', 'perm' => 'site', 'keywords' => 'ai prompt theme bridge هوش مصنوعی'],
      ['title' => 'تنظیمات سئو و ریدایرکت ۳۰۱', 'group' => 'قالب و تنظیمات پایه', 'href' => '/admin/seo.php', 'perm' => 'seo', 'keywords' => 'seo sitemap robots 301 redirect سئو'],
      ['title' => 'فونت پنل و سایت', 'group' => 'قالب و تنظیمات پایه', 'href' => '/admin/fonts.php', 'perm' => 'settings', 'keywords' => 'fonts typography woff2 فونت'],
      ['title' => 'دیتابیس، دانلود اسنپ‌شات و بکاپ کامل', 'group' => 'ابزارهای پیشرفته و نگهداری', 'href' => '/admin/system.php?tab=db', 'perm' => 'settings', 'keywords' => 'database sqlite mysql backup بکاپ دیتابیس'],
      ['title' => 'امنیت ورود، تایید دومرحله‌ای و رمز مالک', 'group' => 'ابزارهای پیشرفته و نگهداری', 'href' => '/admin/system.php?tab=security', 'perm' => 'settings', 'keywords' => '2fa totp security password رمز امنیت'],
      ['title' => 'مدیران و سطوح دسترسی', 'group' => 'ابزارهای پیشرفته و نگهداری', 'href' => '/admin/system.php?tab=rbac', 'perm' => 'settings', 'keywords' => 'rbac admins roles مدیران دسترسی'],
      ['title' => 'حالت تعمیرات و لاگ امنیتی', 'group' => 'ابزارهای پیشرفته و نگهداری', 'href' => '/admin/system.php?tab=ops', 'perm' => 'settings', 'keywords' => 'maintenance audit log تعمیرات لاگ'],
      ['title' => 'سلامت و امنیت هاست', 'group' => 'ابزارهای پیشرفته و نگهداری', 'href' => '/admin/health.php', 'perm' => 'settings', 'keywords' => 'health php error log سلامت هاست'],
      ['title' => 'بروزرسانی هسته فستی‌لای', 'group' => 'ابزارهای پیشرفته و نگهداری', 'href' => '/admin/updater.php', 'perm' => 'settings', 'keywords' => 'updater update github zip بروزرسانی'],
      ['title' => 'مهاجرت از وردپرس، ووکامرس و المنتور', 'group' => 'ابزارهای پیشرفته و نگهداری', 'href' => '/modules/wp-migrator/admin.php', 'perm' => 'settings', 'mod' => 'wp-migrator', 'keywords' => 'wordpress woocommerce elementor migration مهاجرت وردپرس المنتور'],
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


if (!function_exists('fi_admin_resolve_breadcrumbs')) {
  function fi_admin_resolve_breadcrumbs(string $pageTitle, string $rawActiveNav, string $normalizedNav, array $opts = []): array {
    if (array_key_exists('breadcrumbs', $opts)) {
      return is_array($opts['breadcrumbs']) ? $opts['breadcrumbs'] : [];
    }
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($normalizedNav === 'dashboard' || str_ends_with($script, '/admin/index.php')) {
      return [];
    }
    $tab = trim((string)($_GET['tab'] ?? ''));
    $crumbs = [['label' => 'داشبورد', 'href' => '/admin/index.php']];

    // Top-level standalone pages
    if (str_ends_with($script, '/admin/content.php')) {
      $crumbs[] = ['label' => 'برگه‌های سایت', 'href' => ''];
      return $crumbs;
    }
    if (str_ends_with($script, '/admin/settings.php')) {
      $crumbs[] = ['label' => 'تنظیمات و سیستم', 'href' => ''];
      return $crumbs;
    }
    if ($normalizedNav === 'media' || str_ends_with($script, '/modules/media/admin.php')) {
      $crumbs[] = ['label' => 'کتابخانه رسانه', 'href' => ''];
      return $crumbs;
    }
    if ($normalizedNav === 'seo' || str_ends_with($script, '/admin/seo.php')) {
      $crumbs[] = ['label' => 'سئو', 'href' => ''];
      return $crumbs;
    }
    if ($normalizedNav === 'pages') {
      $crumbs[] = ['label' => 'برگه‌ها', 'href' => '/admin/content.php'];
      $crumbs[] = ['label' => $pageTitle, 'href' => ''];
      return $crumbs;
    }
    if ($normalizedNav === 'design') {
      $crumbs[] = ['label' => 'ظاهر و قالب', 'href' => '/admin/site.php'];
      if (!str_ends_with($script, '/admin/site.php')) {
        $crumbs[] = ['label' => $pageTitle, 'href' => ''];
      }
      return $crumbs;
    }

    // Shop & its sub-tabs
    if ($normalizedNav === 'shop' || str_ends_with($script, '/modules/shop/admin.php')) {
      $crumbs[] = ['label' => 'فروشگاه', 'href' => '/modules/shop/admin.php?tab=products'];
      $setupTabs = [
        'payments' => 'درگاه پرداخت و مالیات',
        'shipping' => 'روش‌های ارسال',
        'coupons' => 'کدهای تخفیف',
        'storefront' => 'ویترین و قالب فروشگاه',
      ];
      $mainTabs = [
        'products' => 'محصولات',
        'orders' => 'سفارش‌ها',
        'categories' => 'دسته‌بندی‌ها',
      ];
      if ($tab === 'settings') {
        $crumbs[] = ['label' => 'تنظیمات فروشگاه', 'href' => ''];
      } elseif (isset($setupTabs[$tab])) {
        $crumbs[] = ['label' => 'تنظیمات فروشگاه', 'href' => '/modules/shop/admin.php?tab=settings'];
        $crumbs[] = ['label' => $setupTabs[$tab], 'href' => ''];
      } elseif (isset($mainTabs[$tab])) {
        $crumbs[] = ['label' => $mainTabs[$tab], 'href' => ''];
      } else {
        $crumbs[] = ['label' => 'محصولات', 'href' => ''];
      }
      return $crumbs;
    }

    // Content sub-modules
    if ($normalizedNav === 'content') {
      $crumbs[] = ['label' => 'محتوا', 'href' => '/modules/blog/admin.php'];
      $crumbs[] = ['label' => $pageTitle, 'href' => ''];
      return $crumbs;
    }

    // Audience sub-modules
    if ($normalizedNav === 'audience') {
      $crumbs[] = ['label' => 'فرم‌ها و پیام‌ها', 'href' => '/modules/forms/admin.php'];
      $crumbs[] = ['label' => $pageTitle, 'href' => ''];
      return $crumbs;
    }

    // Settings sub-pages (with optional tab trail)
    if ($normalizedNav === 'settings') {
      $crumbs[] = ['label' => 'تنظیمات', 'href' => '/admin/settings.php'];
      if (str_ends_with($script, '/admin/system.php')) {
        $sysTabs = [
          'db' => 'دیتابیس و بکاپ',
          'database' => 'دیتابیس و بکاپ',
          'rbac' => 'مدیران و دسترسی‌ها',
          'admins' => 'مدیران و دسترسی‌ها',
          'security' => 'امنیت و ورود دومرحله‌ای',
          'ops' => 'حالت تعمیر و گزارش خطا',
          'maintenance' => 'حالت تعمیر و گزارش خطا',
        ];
        if ($tab !== '' && isset($sysTabs[$tab])) {
          $crumbs[] = ['label' => 'ابزارها و سیستم', 'href' => '/admin/system.php'];
          $crumbs[] = ['label' => $sysTabs[$tab], 'href' => ''];
          return $crumbs;
        }
      } elseif (
        str_ends_with($script, '/modules/wp-migrator/admin.php')
        || str_ends_with($script, '/admin/updater.php')
        || str_ends_with($script, '/admin/health.php')
      ) {
        $crumbs[] = ['label' => 'ابزارها و سیستم', 'href' => '/admin/system.php'];
        $crumbs[] = ['label' => $pageTitle, 'href' => ''];
        return $crumbs;
      } elseif (str_ends_with($script, '/admin/site.php')) {
        $siteTabs = [
          'pages' => 'صفحات سایت',
          'upload' => 'قالب سایت و نسخه‌ها',
          'partials' => 'اجزای مشترک هدر و فوتر',
          'integration' => 'مرکز طراح و پرامپت AI',
          'module-dev' => 'مستندات توسعه‌دهندگان',
        ];
        if ($tab !== '' && isset($siteTabs[$tab])) {
          $crumbs[] = ['label' => 'قالب و صفحات سایت', 'href' => '/admin/site.php'];
          $crumbs[] = ['label' => $siteTabs[$tab], 'href' => ''];
          return $crumbs;
        }
      }
      $crumbs[] = ['label' => $pageTitle, 'href' => ''];
      return $crumbs;
    }

    $crumbs[] = ['label' => $pageTitle, 'href' => ''];
    return $crumbs;
  }
}

if (!function_exists('fi_admin_render_breadcrumbs')) {
  function fi_admin_render_breadcrumbs(array $crumbs): string {
    if (count($crumbs) < 2) return '';
    $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $last = count($crumbs) - 1;
    $items = '';
    foreach ($crumbs as $i => $c) {
      if ($i > 0) {
        $bcSep = function_exists('fi_icon') ? fi_icon('chevron-left', 14) : '‹';
        $items .= '<li class="fi-bc-sep" aria-hidden="true">' . $bcSep . '</li>';
      }
      $lbl = $e($c['label'] ?? '');
      $href = trim((string)($c['href'] ?? ''));
      if ($i < $last && $href !== '') {
        $items .= '<li><a href="' . $e($href) . '">' . $lbl . '</a></li>';
      } else {
        $items .= '<li><span aria-current="page">' . $lbl . '</span></li>';
      }
    }
    $backHref = '';
    for ($bi = $last - 1; $bi >= 0; $bi--) {
      $bh = trim((string)($crumbs[$bi]['href'] ?? ''));
      if ($bh !== '') { $backHref = $bh; break; }
    }
    $backHtml = '';
    if ($backHref !== '') {
      $backIco = function_exists('fi_icon') ? fi_icon('arrow-right', 15) : '→';
      $backHtml = '<a class="fi-bc-back" href="' . $e($backHref) . '" aria-label="بازگشت به صفحه قبل" title="بازگشت">' . $backIco . '</a>';
    }
    return '    <nav class="fi-bc-bar" aria-label="مسیر صفحه">' . $backHtml . '<ol class="fi-bc">' . $items . "</ol></nav>\n";
  }
}

if (!function_exists('fi_admin_shell_start')) {
  function fi_admin_shell_start(string $pageTitle, string $activeNav = '', array $opts = []): void {
    $rawActiveNav = $activeNav;
    $navMap = [
      'content' => 'pages', 'pages' => 'pages', 'visual' => 'visual',
      'design' => 'site', 'site' => 'site', 'fonts' => 'site', 'ai-sync' => 'site',
      'blog' => 'blog', 'collections' => 'collections', 'campaigns' => 'campaigns',
      'media' => 'media', 'forms' => 'forms', 'reviews' => 'reviews', 'users' => 'users',
      'audience' => 'forms',
      'shop' => 'shop', 'seo' => 'seo',
      'settings' => 'system', 'settings_general' => 'system', 'settings_rbac' => 'system',
      'settings_system' => 'system', 'settings_comms' => 'users',
      'system' => 'system', 'updater' => 'system', 'health' => 'system', 'wp-migrator' => 'system',
    ];
    if (isset($navMap[$activeNav])) $activeNav = $navMap[$activeNav];
    $curScript = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $curTabQ = strtolower(trim((string)($_GET['tab'] ?? '')));
    if (str_ends_with($curScript, '/modules/shop/admin.php') && $curTabQ === 'storefront') {
      $activeNav = 'design';
    }
    $activeSettingsSub = '';
    if ($activeNav === 'settings') {
      if (str_ends_with($curScript, '/admin/settings.php')) {
        $activeSettingsSub = 'settings_general';
      } elseif (str_ends_with($curScript, '/modules/users/admin.php') && $curTabQ === 'recovery') {
        $activeSettingsSub = 'settings_comms';
      } elseif (str_ends_with($curScript, '/admin/system.php') && in_array($curTabQ, ['rbac', 'admins', 'users'], true)) {
        $activeSettingsSub = 'settings_rbac';
      } else {
        $activeSettingsSub = 'settings_system';
      }
    }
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
    echo "  <link rel=\"preload\" as=\"font\" type=\"font/woff2\" href=\"{$e($assetBase)}/fonts/fastilie-fa-regular.woff2\" crossorigin>\n";
    echo "  <link rel=\"preload\" as=\"font\" type=\"font/woff2\" href=\"{$e($assetBase)}/fonts/fastilie-fa-bold.woff2\" crossorigin>\n";
    $cssMtime = (int)@filemtime(FASTILIE_ROOT . '/assets/fi-design.css');
    $cssVer = $cssMtime > 0 ? ($ver . '-' . $cssMtime) : $ver;
    echo "  <link rel=\"stylesheet\" href=\"{$e($assetBase)}/fi-design.css?v={$cssVer}\">\n";
    if (!function_exists('fi_fonts_admin_css') && is_file(dirname(__DIR__) . '/fonts-manager.php')) { require_once dirname(__DIR__) . '/fonts-manager.php'; } if (function_exists('fi_fonts_admin_css')) { $dynFontCss = fi_fonts_admin_css(FASTILIE_ROOT); if ($dynFontCss !== '') echo "  <style>{$dynFontCss}</style>\n"; }
    if ($extraHead !== '') {
      echo $extraHead . "\n";
    }
    $fiAccent = function_exists('fi_admin_accent_read') ? fi_admin_accent_read(FASTILIE_ROOT) : 'charcoal';
    echo "</head>\n<body class=\"fi-admin-body\" data-accent=\"{$e($fiAccent)}\">\n";
    echo "<div class=\"fi-shell\">\n";
    echo "  <div class=\"fi-sidebar-backdrop\" data-fi-sidebar-close></div>\n";
    $needUpdCheck = false;
    if (function_exists('fi_admin_role') && fi_admin_role() === 'owner') {
      if (!function_exists('fi_updater_cache_read') && is_file(dirname(__DIR__) . '/updater.php')) {
        require_once dirname(__DIR__) . '/updater.php';
      }
      if (function_exists('fi_updater_cache_read')) {
        $needUpdCheck = !empty(fi_updater_cache_read(FASTILIE_ROOT)['stale']);
      }
    }
    $updAttr = $needUpdCheck ? ' data-fi-update-check="1"' : '';
    echo "  <aside class=\"fi-sidebar\" id=\"fiSidebar\" aria-label=\"منوی مدیریت\"{$updAttr}>\n";
    echo "    <div class=\"fi-sidebar-brand\">\n";
    echo "      <a href=\"/admin/index.php\" class=\"fi-brand-link\">\n";
    echo "        <span class=\"fi-brand-mark\" aria-hidden=\"true\"><img src=\"{$e($assetBase)}/logo.svg\" alt=\"فستی‌لای\" width=\"34\" height=\"34\"></span>\n";
    echo "        <strong>فستی‌لای</strong>\n";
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
      if (!empty($grp['collapsible'])) {
        $grpId = (string)($grp['id'] ?? 'settings');
        $isOpen = ($activeNav === $grpId);
        $openAttr = $isOpen ? ' open' : '';
        $sumCls = $isOpen ? 'fi-nav-link fi-nav-collapse-summary active' : 'fi-nav-link fi-nav-collapse-summary';
        $badge = '';
        $bcnt = (int)($navBadges[$grpId] ?? 0);
        if ($bcnt > 0) {
          $bcntFa = str_replace(['0','1','2','3','4','5','6','7','8','9'], ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'], (string)$bcnt);
          $badge = '<span class="fi-nav-badge fi-nav-badge--warn" data-fi-badge="' . $e($grpId) . '">' . $bcntFa . '</span>';
        }
        $gIco = function_exists('fi_icon') ? fi_icon((string)($grp['icon'] ?? 'settings'), 17) : '';
        $gChev = function_exists('fi_icon') ? fi_icon('chevron-down', 14) : '▾';
        echo "      <details class=\"fi-nav-collapse\"{$openAttr}>\n";
        echo "        <summary class=\"{$sumCls}\" data-fi-nav-id=\"{$e($grpId)}\" title=\"{$e($grp['group'])}\"><span class=\"fi-nav-ico\">{$gIco}</span><span class=\"fi-nav-lbl\">{$e($grp['group'])}</span>{$badge}<span class=\"fi-nav-chev\" aria-hidden=\"true\">{$gChev}</span></summary>\n";
        echo "        <div class=\"fi-nav-sub\">\n";
        foreach ($visible as $it) {
          $subCls = ($it['id'] === $activeSettingsSub) ? 'fi-nav-sub-link active' : 'fi-nav-sub-link';
          echo "          <a class=\"{$subCls}\" href=\"{$e($it['href'])}\" data-fi-nav-id=\"{$e($it['id'])}\" title=\"{$e($it['label'])}\"><span class=\"fi-nav-sub-ico\">" . (function_exists('fi_icon') ? fi_icon((string)$it['icon'], 14) : '') . "</span><span class=\"fi-nav-lbl\">{$e($it['label'])}</span></a>\n";
        }
        echo "        </div>\n";
        echo "      </details>\n";
        continue;
      }
      echo "      <div class=\"fi-nav-group\">\n";
      if (trim((string)($grp['group'] ?? '')) !== '') {
        echo "        <div class=\"fi-nav-group-title\">{$e($grp['group'])}</div>\n";
      }
      foreach ($visible as $it) {
        $cls = ($it['id'] === $activeNav) ? 'fi-nav-link active' : 'fi-nav-link';
        $badge = '';
        $bcnt = (int)($navBadges[$it['id']] ?? 0);
        if ($bcnt > 0) {
          $bTone = ($it['id'] === 'shop' || $it['id'] === 'reviews' || $it['id'] === 'settings') ? 'fi-nav-badge--warn' : 'fi-nav-badge--primary';
          $bcntFa = str_replace(['0','1','2','3','4','5','6','7','8','9'], ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'], (string)$bcnt); $badge = '<span class="fi-nav-badge ' . $bTone . '" data-fi-badge="' . $e($it['id']) . '">' . $bcntFa . '</span>';
        }
        echo "        <a class=\"{$cls}\" href=\"{$e($it['href'])}\" data-fi-nav-id=\"{$e($it['id'])}\" title=\"{$e($it['label'])}\"><span class=\"fi-nav-ico\">" . (function_exists('fi_icon') ? fi_icon((string)$it['icon'], 17) : $e($it['icon'])) . "</span><span class=\"fi-nav-lbl\">{$e($it['label'])}</span>{$badge}</a>\n";
      }
      echo "      </div>\n";
    }
    echo "    </nav>\n";
    $extIco = function_exists('fi_icon') ? fi_icon('external-link', 16) : '↗';
    $outIco = function_exists('fi_icon') ? fi_icon('log-out', 15) : '';
    $roleKey = function_exists('fi_admin_role') ? fi_admin_role() : 'owner';
    $roleText = (defined('FASTILIE_ROLE_LABELS') && isset(FASTILIE_ROLE_LABELS[$roleKey])) ? (string)FASTILIE_ROLE_LABELS[$roleKey] : 'مدیر سایت';
    $siteCfg = function_exists('fi_config') ? fi_config(false, FASTILIE_ROOT) : [];
    $ownerDispCfg = trim((string)($siteCfg['owner_display_name'] ?? ''));
    if ($roleKey === 'owner' && $ownerDispCfg !== '') {
      $adminDisplay = $ownerDispCfg;
    } else {
      $adminDisplay = (strtolower(trim($adminName)) === 'owner') ? $roleText : $adminName;
    }
    $adminRoleSub = (strtolower(trim($adminName)) === 'owner') ? 'مدیریت سایت' : $roleText;
    $avatarChar = mb_strtoupper(mb_substr(trim($adminDisplay) !== '' ? trim($adminDisplay) : 'م', 0, 1));
    $rawAvatar = trim((string)($siteCfg['admin_avatar'] ?? ''));
    $adminAvatar = ($rawAvatar !== '' && (str_starts_with($rawAvatar, '/') || preg_match('#^https?://#i', $rawAvatar))) ? $rawAvatar : '';
    $avatarPresetId = '';
    if ($adminAvatar !== '' && preg_match('#^/assets/avatars/(cat|panda|whale|penguin|octopus|fox|owl|bunny)\.webp$#', $adminAvatar, $_avm)) {
      $avatarPresetId = (string)$_avm[1];
    }
    if ($avatarPresetId !== '') {
      $avatarInner = '<span class="fi-profile-avatar-sprite fl-avatar-anim fl-avatar-anim--' . $e($avatarPresetId) . '" aria-hidden="true"></span>';
    } elseif ($adminAvatar !== '') {
      $avatarInner = '<img src="' . $e($adminAvatar) . '" alt="" class="fi-profile-avatar-img">';
    } else {
      $avatarInner = $e($avatarChar);
    }
    echo "  </aside>\n";
    echo "  <div class=\"fi-main\">\n";
    $searchIco = function_exists('fi_icon') ? fi_icon('search', 15) : '';
    $cmdkBtn = '<button type="button" class="fi-cmdk-trigger" id="fiCmdkBtn" title="جستجوی سریع (Ctrl+K)" aria-label="جستجوی سریع (Ctrl+K)">' . $searchIco . '<span class="fi-cmdk-trigger-lbl">جستجوی سریع...</span><kbd class="fi-cmdk-kbd">Ctrl+K</kbd></button>';
    $rawToday = function_exists('fi_jalali_date') ? fi_jalali_date(date('Y-m-d')) : date('Y/m/d');
    $todayStr = trim(explode('—', $rawToday)[0]);
    $calIco = function_exists('fi_icon') ? fi_icon('calendar', 14) : '';
    $chevDown = function_exists('fi_icon') ? fi_icon('chevron-down', 14) : '▾';
    $setIco = function_exists('fi_icon') ? fi_icon('settings', 15) : '';
    $datePill = '<span class="fi-date-pill">' . $calIco . '<span>' . $e($todayStr) . '</span></span>';
    $userDropdown = '<details class="fi-topbar-user">'
      . '<summary class="fi-topbar-user-btn" title="' . $e($adminDisplay) . ' — ' . $e($adminRoleSub) . '">'
      . '<span class="fi-profile-avatar" aria-hidden="true">' . $avatarInner . '</span>'
      . '<span class="fi-topbar-user-meta"><span class="fi-topbar-user-name">' . $e($adminDisplay) . '</span><span class="fi-topbar-user-role">' . $e($adminRoleSub) . '</span></span>'
      . '<span class="fi-topbar-user-chev" aria-hidden="true">' . $chevDown . '</span>'
      . '</summary>'
      . '<div class="fi-topbar-user-pop">'
      . (fi_admin_role() === 'owner'
          ? '<a href="/admin/system.php?tab=security#login-gate-section" class="fi-topbar-user-link">' . (function_exists('fi_icon') ? fi_icon('user', 15) : '') . '<span>تنظیمات پروفایل و آواتار</span></a>'
          : '')
      . '<a href="/admin/settings.php" class="fi-topbar-user-link">' . $setIco . '<span>تنظیمات پنل</span></a>'
      . '<form method="post" action="/admin/logout.php" class="fi-profile-logout"><input type="hidden" name="csrf" value="' . $e(fi_csrf()) . '"><button type="submit" class="fi-topbar-user-link fi-topbar-user-link--danger fi-logout-btn">' . $outIco . '<span>خروج از حساب</span></button></form>'
      . '</div>'
      . '</details>';
    echo "    <header class=\"fi-topbar\">\n";
    echo "      <div class=\"fi-topbar-right\">\n";
    echo "        <button type=\"button\" class=\"fi-menu-btn\" data-fi-sidebar-toggle aria-label=\"باز کردن منو\">☰</button>\n";
    echo "        {$datePill}\n";
    echo "        {$cmdkBtn}\n";
    echo "      </div>\n";
    $moonIco = function_exists('fi_icon') ? fi_icon('moon', 16) : '☾';
    $sunIco = function_exists('fi_icon') ? fi_icon('sun', 16) : '☀';
    $viewSiteBtn = '<a href="/" target="_blank" rel="noopener" class="fi-theme-btn fi-view-site-btn" id="fiViewSiteBtn" title="مشاهده سایت" aria-label="مشاهده سایت">' . $extIco . '</a>';
    $themeBtn = '<button type="button" class="fi-theme-btn" id="fiThemeToggle" title="تغییر تم شب و روز" aria-label="تغییر تم شب و روز"><span class="fi-ico-moon">' . $moonIco . '</span><span class="fi-ico-sun">' . $sunIco . '</span></button>';
    $tbDiv = '<span class="fi-topbar-div" aria-hidden="true"></span>';
    echo "      <div class=\"fi-topbar-actions\">{$topbarActions}{$viewSiteBtn}{$themeBtn}{$tbDiv}{$userDropdown}</div>\n";
    echo "    </header>\n";
    echo "    <main class=\"fi-content\">\n";
    $fiCrumbs = fi_admin_resolve_breadcrumbs($pageTitle, $rawActiveNav, $activeNav, $opts);
    $fiBcHtml = $fiCrumbs ? fi_admin_render_breadcrumbs($fiCrumbs) : '';
    $pageActions = (string)($opts['page_actions'] ?? '');
    if ($fiBcHtml !== '') {
      echo "      <div class=\"fi-page-head fi-page-head--bc\">\n";
      echo $fiBcHtml;
      if ($pageActions !== '') {
        echo "        <div class=\"fi-page-head-actions\">{$pageActions}</div>\n";
      }
      echo "      </div>\n";
    } elseif (empty($opts['hide_page_head'])) {
      echo "      <div class=\"fi-page-head\">\n";
      echo "        <h1 class=\"fi-page-title\">{$e($pageTitle)}</h1>\n";
      if ($pageActions !== '') {
        echo "        <div class=\"fi-page-head-actions\">{$pageActions}</div>\n";
      }
      echo "      </div>\n";
    }
    $adminUserJs = json_encode([
      'name' => $adminDisplay,
      'username' => $adminName,
      'role' => $adminRoleSub,
      'avatar' => $adminAvatar,
      'initial' => $avatarChar,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($csrf !== '') {
      echo "<script nonce=\"" . fi_csp_nonce() . "\">window.FASTILIE_CSRF=" . json_encode($csrf, JSON_UNESCAPED_UNICODE) . ";window.FASTILIE_ADMIN_USER=" . $adminUserJs . ";</script>\n";
    } else {
      echo "<script nonce=\"" . fi_csp_nonce() . "\">window.FASTILIE_ADMIN_USER=" . $adminUserJs . ";</script>\n";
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
    foreach (['admin-ux.js', 'admin-microcopy.js', 'admin-reauth.js', 'admin-api.js', 'admin-widgets.js', 'admin-cmdk.js'] as $_jsFile) {
      $_jm = (int)@filemtime(FASTILIE_ROOT . '/assets/' . $_jsFile);
      $_jv = $_jm > 0 ? ($ver . '-' . $_jm) : $ver;
      echo "<script src=\"{$e($assetBase)}/{$_jsFile}?v={$_jv}\" defer></script>\n";
    }
    foreach ($extraScripts as $src) {
      $srcOut = (string)$src;
      if (str_starts_with($srcOut, '/assets/') && !str_contains($srcOut, '?')) {
        $_em = (int)@filemtime(FASTILIE_ROOT . $srcOut);
        if ($_em > 0) $srcOut .= '?v=' . $ver . '-' . $_em;
      }
      echo "<script src=\"{$e($srcOut)}\" defer></script>\n";
    }
    echo "</body>\n</html>\n";
  }
}
