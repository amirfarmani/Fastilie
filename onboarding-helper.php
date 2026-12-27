<?php
declare(strict_types=1);

/**
 * Guided Day-1 Onboarding Helpers:
 * - Site-type Master AI Contract prompt generator
 * - Read-only Auto Theme Health Check & Structure Role Detection
 * - Optional idempotent starter content seeder (1 blog post + 1 shop product when empty)
 * - 1-click Publish + Brand/Header/Footer Sync + Starter Seed + fi_seo_sync_all_links()
 */

function fi_onboarding_ai_prompt(string $siteType, string $siteName): string {
  if (!function_exists('fi_theme_bridge_master_prompts') && is_file(__DIR__ . '/theme-bridge.php')) {
    require_once __DIR__ . '/theme-bridge.php';
  }
  $prompts = function_exists('fi_theme_bridge_master_prompts') ? fi_theme_bridge_master_prompts() : [];
  $key = match ($siteType) {
    'shop' => 'shop',
    'blog' => 'blog',
    default => 'corporate',
  };
  $base = (string)($prompts[$key] ?? ($prompts['corporate'] ?? ''));
  return "نام سایت / برند: «{$siteName}»\n\n" . $base;
}

/**
 * Inspect staged (preferred) or live site root for structural theme readiness without mutating files.
 */
function fi_onboarding_theme_health(string $root = FASTILIE_ROOT): array {
  $base = rtrim($root, '/');
  $targetDir = $base;
  $source = 'live';
  $stagingId = '';
  if (function_exists('fi_site_read_state')) {
    $st = fi_site_read_state($base);
    if (!empty($st['staging']['id'])) {
      $sid = basename((string)$st['staging']['id']);
      $stgBase = function_exists('fi_site_storage_dir') ? fi_site_storage_dir($base) : ($base . '/storage/site');
      $cand = $stgBase . '/staging/' . $sid;
      if (is_dir($cand)) {
        $targetDir = $cand;
        $source = 'staging';
        $stagingId = $sid;
      }
    }
  }

  $indexPath = $targetDir . '/index.html';
  $hasIndex = is_file($indexPath) && (int)@filesize($indexPath) > 50;
  $html = $hasIndex ? (string)@file_get_contents($indexPath) : '';

  $hasMain = $hasIndex && (bool)preg_match('/<main\b/i', $html);
  $hasHeader = $hasIndex && (bool)preg_match('/<header\b/i', $html);
  $hasFooter = $hasIndex && (bool)preg_match('/<footer\b/i', $html);
  $brandColor = '';
  if ($hasIndex) {
    if (!function_exists('fi_theme_bridge_extract_from_html') && is_file(__DIR__ . '/theme-bridge.php')) {
      require_once __DIR__ . '/theme-bridge.php';
    }
    if (function_exists('fi_theme_bridge_extract_from_html')) {
      $tb = @fi_theme_bridge_extract_from_html($html, $targetDir);
      $brandColor = trim((string)($tb['primary'] ?? ''));
    }
  }
  if ($brandColor === '' && $hasIndex && preg_match('/(?:--brand|--primary|--accent)\s*:\s*(#[0-9a-fA-F]{3,8})/i', $html, $bm)) {
    $brandColor = $bm[1];
  }
  if ($brandColor === '' && $hasIndex && preg_match('/<meta[^>]+name=["\']theme-color["\'][^>]+content=["\'](#[0-9a-fA-F]{3,8})["\']/i', $html, $tm)) {
    $brandColor = $tm[1];
  }

  $unwiredForms = 0;
  $brokenLinks = [];
  if ($hasIndex) {
    if (preg_match_all('/<form\b[^>]*>/i', $html, $fm)) {
      foreach ($fm[0] as $fTag) {
        if (!preg_match('/\bdata-fi-(?:form|ignore-form|auth|shop)\s*=/i', $fTag) && !preg_match('/\baction\s*=\s*["\']\/(?:api|modules)\//i', $fTag)) {
          $unwiredForms++;
        }
      }
    }
    if (preg_match_all('/\bhref\s*=\s*["\']([^"\']+\.html?)(?:[#?][^"\']*)?["\']/i', $html, $lm)) {
      $checked = [];
      foreach ($lm[1] as $href) {
        $href = trim($href);
        if ($href === '' || preg_match('#^(?:https?:|//|mailto:|tel:)#i', $href)) continue;
        $rel = ltrim(str_replace('\\', '/', $href), '/');
        if ($rel === '' || str_contains($rel, '..') || isset($checked[$rel])) continue;
        $checked[$rel] = true;
        if (!is_file($targetDir . '/' . $rel) && !is_file($base . '/' . $rel)) {
          $brokenLinks[] = $href;
        }
      }
    }
  }

  $checks = [
    ['id' => 'index_main', 'ok' => ($hasIndex && $hasMain), 'label' => $hasIndex ? ($hasMain ? 'فایل index.html و تگ <main> شناسایی شد' : 'فایل index.html پیدا شد اما تگ <main> ندارد') : 'فایل index.html هنوز آپلود نشده است'],
    ['id' => 'brand_chrome', 'ok' => ($hasHeader && $hasFooter), 'label' => ($hasHeader && $hasFooter) ? 'ساختار هدر و فوتر شناسایی شد' : 'هدر (<header>) یا فوتر (<footer>) در index.html کامل نیست'],
  ];

  $warnings = [];
  $fixLines = [];
  if ($hasIndex && !$hasMain) {
    $warnings[] = 'محتوای اصلی صفحه داخل تگ <main> قرار نگرفته است.';
    $fixLines[] = '- محتوای اصلی index.html را داخل تگ <main>...</main> قرار بده.';
  }
  if ($unwiredForms > 0) {
    $warnings[] = "{$unwiredForms} فرم بدون صفت data-fi-form پیدا شد؛ پیام‌های این فرم‌ها به پنل ارسال نمی‌شود.";
    $fixLines[] = '- به تمام تگ‌های <form> صفت data-fi-form="contact" اضافه کن تا به فرم‌ساز Fastilie متصل شوند.';
  }
  if ($brokenLinks) {
    $sample = implode('، ', array_slice($brokenLinks, 0, 4));
    $warnings[] = 'لینک داخلی بدون فایل مقصد پیدا شد: ' . $sample;
    $fixLines[] = '- فایل‌های HTML گم‌شده یا لینک‌های شکسته زیر را اصلاح کن: ' . implode(', ', array_slice($brokenLinks, 0, 5));
  }

  $fixPrompt = $fixLines
    ? ("لطفاً موارد زیر را در قالب HTML سایت برای سازگاری کامل با Fastilie اصلاح کن:\n" . implode("\n", $fixLines))
    : '';

  $detectedPages = [];
  $rawHtmlFiles = array_merge(glob($targetDir . '/*.html') ?: [], glob($targetDir . '/*.htm') ?: []);
  sort($rawHtmlFiles);
  $roleMap = [
    'index.html' => 'صفحه اصلی',
    'index.htm' => 'صفحه اصلی',
    'blog.html' => 'قالب اختصاصی وبلاگ',
    'post.html' => 'قالب اختصاصی مقاله',
    'product.html' => 'قالب اختصاصی محصول',
    'shop.html' => 'قالب فروشگاه',
    'cart.html' => 'سبد خرید',
    'checkout.html' => 'تسویه‌حساب',
    'about.html' => 'درباره ما',
    'contact.html' => 'تماس با ما',
    '404.html' => 'صفحه ۴۰۴',
    'maintenance.html' => 'صفحه تعمیرات',
  ];
  $fileSet = [];
  foreach ($rawHtmlFiles as $fp) {
    $fn = basename($fp);
    $low = strtolower($fn);
    $fileSet[$low] = $fn;
    $prevHref = $source === 'staging' && $stagingId !== ''
      ? fi_site_preview_url($stagingId, $fn, $root)
      : ($low === 'index.html' || $low === 'index.htm' ? '/' : ('/' . rawurlencode($fn)));
    $detectedPages[] = [
      'file' => $fn,
      'role' => $roleMap[$low] ?? 'صفحه داخلی',
      'preview_url' => $prevHref,
    ];
  }
  usort($detectedPages, static function (array $a, array $b): int {
    $order = ['index.html' => 0, 'index.htm' => 0, 'shop.html' => 1, 'product.html' => 2, 'blog.html' => 3, 'post.html' => 4];
    $pa = $order[strtolower($a['file'])] ?? 10;
    $pb = $order[strtolower($b['file'])] ?? 10;
    return $pa !== $pb ? ($pa <=> $pb) : strcmp($a['file'], $b['file']);
  });
  $mainPreviewUrl = ($source === 'staging' && $stagingId !== '')
    ? fi_site_preview_url($stagingId, 'index.html', $root)
    : '/';

  $roles = [
    ['id' => 'home', 'ok' => $hasIndex, 'file' => 'index.html', 'label' => 'صفحه اصلی سایت', 'note' => $hasIndex ? ($hasMain ? 'با تگ <main>' : 'بدون <main>') : 'یافت نشد'],
    ['id' => 'chrome', 'ok' => ($hasHeader && $hasFooter), 'file' => 'header / footer', 'label' => 'هدر و فوتر مشترک', 'note' => ($hasHeader && $hasFooter) ? 'شناسایی شد' : 'ناقص'],
    ['id' => 'blog', 'ok' => isset($fileSet['blog.html']) || isset($fileSet['post.html']), 'file' => isset($fileSet['blog.html']) ? 'blog.html' : (isset($fileSet['post.html']) ? 'post.html' : 'قالب پیش‌فرض'), 'label' => 'ساختار وبلاگ', 'note' => (isset($fileSet['blog.html']) || isset($fileSet['post.html'])) ? 'قالب اختصاصی' : 'استفاده از پوسته خودکار'],
    ['id' => 'shop', 'ok' => isset($fileSet['shop.html']) || isset($fileSet['product.html']), 'file' => isset($fileSet['product.html']) ? 'product.html' : (isset($fileSet['shop.html']) ? 'shop.html' : 'قالب پیش‌فرض'), 'label' => 'ساختار فروشگاه', 'note' => (isset($fileSet['shop.html']) || isset($fileSet['product.html'])) ? 'قالب اختصاصی' : 'پوسته آماده فروشگاه'],
  ];

  return [
    'source' => $source,
    'staging_id' => $stagingId,
    'preview_url' => $mainPreviewUrl,
    'pages' => $detectedPages,
    'page_count' => count($detectedPages),
    'roles' => $roles,
    'has_index' => $hasIndex,
    'has_main' => $hasMain,
    'has_header' => $hasHeader,
    'has_footer' => $hasFooter,
    'brand_color' => $brandColor,
    'unwired_forms' => $unwiredForms,
    'broken_links' => $brokenLinks,
    'checks' => $checks,
    'warnings' => $warnings,
    'fix_prompt' => $fixPrompt,
  ];
}

/**
 * Idempotently seed 1 starter Persian blog post (and 1 sample shop product when $withShop is true)
 * ONLY if the respective collection currently has zero published items.
 */
function fi_onboarding_seed_starter_content(string $root = FASTILIE_ROOT, bool $withShop = false): array {
  $base = rtrim($root, '/');
  $seededPost = false;
  $seededProduct = false;

  // 1) Starter blog post (only if blog enabled and 0 published posts exist)
  if (!function_exists('fi_module_enabled') || fi_module_enabled('blog', $base)) {
    if (!function_exists('fi_blog_rebuild_static') && is_file(__DIR__ . '/modules/blog/lib.php')) {
      require_once __DIR__ . '/modules/blog/lib.php';
    }
    $blogDir = $base . '/storage/modules/blog';
    if (!is_dir($blogDir)) @mkdir($blogDir, 0750, true);
    $blogFile = $blogDir . '/data.json';
    $data = is_file($blogFile) ? json_decode((string)@file_get_contents($blogFile), true) : null;
    if (!is_array($data)) {
      $data = ['title' => 'وبلاگ', 'description' => 'آخرین نوشته‌ها و مطالب', 'posts' => [], 'generated_files' => []];
    }
    if (!is_array($data['posts'] ?? null)) $data['posts'] = [];

    $pubCount = 0;
    foreach ($data['posts'] as $p) {
      if (is_array($p) && (string)($p['status'] ?? '') === 'published') $pubCount++;
    }
    if ($pubCount === 0) {
      $today = gmdate('Y-m-d');
      $data['posts'][] = [
        'id' => 'post_starter_' . bin2hex(random_bytes(4)),
        'title' => 'خوش آمدید! اولین نوشته سایت شما آماده است',
        'slug' => 'welcome-to-fastilie',
        'excerpt' => 'این یک نوشته نمونه است تا ساختار وبلاگ و نمایش خودکار آخرین مطالب در صفحه اصلی را بلافاصله ببینید. هر زمان خواستید می‌توانید آن را ویرایش یا حذف کنید.',
        'body' => "سایت شما با موفقیت روی فستی‌لای راه‌اندازی شد.\n\nاین مقاله به‌صورت خودکار به‌عنوان نمونه ساخته شده تا چیدمان صفحه وبلاگ، صفحه جزئیات مقاله و اسلات خودکار آخرین مطالب را ببینید.\n\nاز بخش «وبلاگ» در پنل مدیریت می‌توانید این نوشته را ویرایش کرده یا مطالب جدید خود را منتشر کنید.",
        'cover' => '',
        'category' => 'راهنما',
        'status' => 'published',
        'created_at' => $today,
        'updated_at' => $today,
        'published_at' => $today,
      ];
      if (function_exists('fi_blog_write_json')) {
        $seededPost = fi_blog_write_json($blogFile, $data);
      } else {
        $seededPost = @file_put_contents($blogFile, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX) !== false;
      }
      if ($seededPost) {
        if (function_exists('fi_blog_rebuild_static')) {
          try {
            $rb = fi_blog_rebuild_static($base, true);
            if (empty($rb['ok']) && function_exists('fi_blog_bake_site_latest_slots')) {
              fi_blog_bake_site_latest_slots($data['posts'], $base);
            }
          } catch (Throwable $ex) {}
        } elseif (function_exists('fi_blog_bake_site_latest_slots')) {
          fi_blog_bake_site_latest_slots($data['posts'], $base);
        }
      }
    }
  }

  // 2) Starter shop product (only if $withShop && shop enabled && SQL active && 0 products exist)
  if ($withShop && (!function_exists('fi_module_enabled') || fi_module_enabled('shop', $base))) {
    if (function_exists('fi_db_is_sql') && fi_db_is_sql($base)) {
      if (!function_exists('fi_shop_pdo') && is_file(__DIR__ . '/modules/shop/shop-core.php')) {
        require_once __DIR__ . '/modules/shop/shop-core.php';
      }
      if (!function_exists('fi_shop_product_save') && is_file(__DIR__ . '/modules/shop/products-core.php')) {
        require_once __DIR__ . '/modules/shop/products-core.php';
      }
      if (function_exists('fi_shop_products_count') && function_exists('fi_shop_product_save')) {
        try {
          if (fi_shop_products_count([], false, $base) === 0) {
            $saveRes = fi_shop_product_save([
              'title' => 'محصول نمونه فروشگاه',
              'slug' => 'sample-product',
              'type' => 'simple',
              'status' => 'published',
              'price' => 490000,
              'stock' => 10,
              'manage_stock' => true,
              'sku' => 'SAMPLE-001',
              'excerpt' => 'این یک محصول نمونه است تا ظاهر فروشگاه، دکمه افزودن به سبد خرید و صفحه جزئیات محصول را بررسی کنید.',
              'description' => 'محصول نمونه جهت نمایش ساختار فروشگاه فستی‌لای. از بخش محصولات در پنل مدیریت می‌توانید آن را ویرایش یا حذف کرده و محصولات واقعی خود را اضافه کنید.',
            ], $base);
            if (!empty($saveRes['ok'])) {
              $seededProduct = true;
              if (!function_exists('fi_shop_compile_product_page') && is_file(__DIR__ . '/modules/shop/ssr.php')) {
                require_once __DIR__ . '/modules/shop/ssr.php';
              }
              if (function_exists('fi_shop_compile_product_page') && is_array($saveRes['product'] ?? null)) {
                @fi_shop_compile_product_page($saveRes['product'], $base);
              }
            }
          }
        } catch (Throwable $ex) {}
      }
    }
  }

  return [
    'seeded_post' => $seededPost,
    'seeded_product' => $seededProduct,
  ];
}

/**
 * 1-click publish + sync (+ optional starter content seed) for Onboarding final step.
 */
function fi_onboarding_sync_publish(string $root = FASTILIE_ROOT, bool $seedDemo = false): array {
  $base = rtrim($root, '/');
  $published = false;
  if (!function_exists('fi_site_publish_staging') && is_file(__DIR__ . '/site-publish.php')) {
    require_once __DIR__ . '/site-publish.php';
  }
  if (function_exists('fi_site_read_state') && function_exists('fi_site_publish_staging')) {
    $st = fi_site_read_state($base);
    if (!empty($st['staging']['id'])) {
      $pr = fi_site_publish_staging($base);
      if (empty($pr['ok'])) {
        return [
          'ok' => false,
          'error' => (string)($pr['error'] ?? 'publish_failed'),
          'message' => (string)($pr['message'] ?? 'انتشار قالب پیش‌نمایش ناموفق بود؛ لطفاً خطا را بررسی و دوباره تلاش کنید.'),
        ];
      }
      $published = true;
    }
  }

  $themeSynced = false;
  if (!function_exists('fi_theme_bridge_sync') && is_file(__DIR__ . '/theme-bridge.php')) {
    require_once __DIR__ . '/theme-bridge.php';
  }
  if (function_exists('fi_theme_bridge_sync')) {
    try {
      $tbRes = fi_theme_bridge_sync($base);
      $themeSynced = !empty($tbRes['ok']);
    } catch (Throwable $ex) {}
  }

  $seeded = ['seeded_post' => false, 'seeded_product' => false];
  if ($seedDemo) {
    $siteCfg = function_exists('fi_read') ? fi_read($base) : [];
    $withShop = (($siteCfg['site_type'] ?? '') === 'shop')
      || (function_exists('fi_module_enabled') && fi_module_enabled('shop', $base) && function_exists('fi_db_is_sql') && fi_db_is_sql($base));
    $seeded = fi_onboarding_seed_starter_content($base, $withShop);
  }

  if (function_exists('fi_seo_sync_all_links')) {
    $seo = fi_seo_sync_all_links($base);
  } else {
    $seo = ['ok' => true];
  }

  $pages = count(glob($base . '/*.html') ?: []);
  $posts = 0;
  $products = 0;
  if (!function_exists('fi_module_enabled') || fi_module_enabled('blog', $base)) {
    if (!function_exists('fi_blog_rebuild_static') && is_file(__DIR__ . '/modules/blog/lib.php')) {
      require_once __DIR__ . '/modules/blog/lib.php';
    }
    $blogDataPath = $base . '/storage/modules/blog/data.json';
    if (is_file($blogDataPath)) {
      $bd = json_decode((string)@file_get_contents($blogDataPath), true);
      if (is_array($bd['posts'] ?? null)) {
        foreach ($bd['posts'] as $bp) {
          if (is_array($bp) && (string)($bp['status'] ?? '') === 'published') $posts++;
        }
      }
    }
  }
  if (!function_exists('fi_module_enabled') || fi_module_enabled('shop', $base)) {
    if (function_exists('fi_db_is_sql') && fi_db_is_sql($base)) {
      try {
        $pdo = fi_db($base);
        $tProd = fi_db_table('shop_products', $base);
        $products = (int)$pdo->query("SELECT COUNT(*) FROM {$tProd}")->fetchColumn();
      } catch (Throwable $ex) {}
    } else {
      $shopJson = $base . '/storage/modules/shop/products.json';
      if (is_file($shopJson)) {
        $sp = json_decode((string)@file_get_contents($shopJson), true);
        if (is_array($sp['products'] ?? null)) $products = count($sp['products']);
        elseif (is_array($sp)) $products = count($sp);
      }
    }
  }
  $redirects = 0;
  if (function_exists('fi_seo_read')) {
    $sr = fi_seo_read($base);
    $redirects = is_array($sr['redirects'] ?? null) ? count($sr['redirects']) : 0;
  }

  @file_put_contents($base . '/storage/onboarding-done.flag', gmdate('c'), LOCK_EX);

  return [
    'ok' => true,
    'published_staging' => $published,
    'theme_synced' => $themeSynced,
    'seo_synced' => !empty($seo['ok']),
    'seeded' => $seeded,
    'counts' => [
      'pages' => $pages,
      'posts' => $posts,
      'products' => $products,
      'redirects' => $redirects,
    ],
    'message' => 'سایت با موفقیت منتشر و قالب، لینک‌ها، سئو و نقشه سایت همگام‌سازی شدند.',
  ];
}
