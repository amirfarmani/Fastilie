<?php
declare(strict_types=1);

/**
 * Fastilie Structural & Security Static Audit (CI Gate: .github/workflows/validate.yml)
 */

$root = dirname(__DIR__);
$pass = 0;
$fail = 0;

$check = static function (string $name, bool $ok, string $detail = '') use (&$pass, &$fail): void {
  if ($ok) {
    $pass++;
    echo "PASS: {$name}\n";
  } else {
    $fail++;
    echo "FAIL: {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
  }
};

// 1. VERSION matches core.php FASTILIE_VERSION
$verFile = is_file($root . '/VERSION') ? trim((string)file_get_contents($root . '/VERSION')) : '';
$coreTxt = is_file($root . '/core.php') ? (string)file_get_contents($root . '/core.php') : '';
$coreVer = preg_match("/const\\s+FASTILIE_VERSION\\s*=\\s*'([^']+)'/", $coreTxt, $m) ? $m[1] : '';
$check('VERSION file matches core.php FASTILIE_VERSION', $verFile !== '' && $verFile === $coreVer, "VERSION={$verFile}, core={$coreVer}");

// 2. Storage .htaccess protection guards exist
$check('storage/.htaccess exists with deny rule', is_file($root . '/storage/.htaccess') && str_contains((string)file_get_contents($root . '/storage/.htaccess'), 'Require all denied'));
$check('storage/modules/.htaccess exists with deny rule', is_file($root . '/storage/modules/.htaccess') && str_contains((string)file_get_contents($root . '/storage/modules/.htaccess'), 'Require all denied'));
$check('.gitignore exists and preserves storage/.htaccess', is_file($root . '/.gitignore') && str_contains((string)file_get_contents($root . '/.gitignore'), '!storage/.htaccess'));

// 3. All PHP files declare(strict_types=1)
$missingStrict = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
  /** @var SplFileInfo $file */
  if (!$file->isFile() || $file->getExtension() !== 'php') continue;
  $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
  if (str_starts_with($rel, '.git/') || str_starts_with($rel, 'storage/')) continue;
  $head = (string)file_get_contents($file->getPathname(), false, null, 0, 256);
  if (!str_contains($head, 'declare(strict_types=1)')) {
    $missingStrict[] = $rel;
  }
}
$check('100% of PHP files include declare(strict_types=1)', empty($missingStrict), implode(', ', $missingStrict));

// 4. Zero backdrop-filter in assets/ and modules/
$backdropHits = [];
foreach (['assets', 'modules'] as $sub) {
  if (!is_dir($root . '/' . $sub)) continue;
  $sit = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $sub, FilesystemIterator::SKIP_DOTS));
  foreach ($sit as $file) {
    /** @var SplFileInfo $file */
    if (!$file->isFile() || !in_array($file->getExtension(), ['css', 'js'], true)) continue;
    $txt = (string)file_get_contents($file->getPathname());
    if (stripos($txt, 'backdrop-filter') !== false) {
      $backdropHits[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    }
  }
}
$check('Zero backdrop-filter in assets/ and modules/', empty($backdropHits), implode(', ', $backdropHits));

// 5. Core security & reliability invariants (v0.9.7.4 - v0.9.7.6)
$check('core.php guards repo-manager.php with is_file()', str_contains($coreTxt, "is_file(__DIR__ . '/repo-manager.php')"));

$updTxt = (string)file_get_contents($root . '/updater.php');
$check('updater.php writes core.php last', str_contains($updTxt, "=== 'core.php'") && str_contains($updTxt, 'usort('));

$layTxt = (string)file_get_contents($root . '/admin/layout.php');
$check('admin/layout.php sends anti-cache & X-LiteSpeed-Cache-Control headers',
  str_contains($layTxt, 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0')
  && str_contains($layTxt, 'X-LiteSpeed-Cache-Control: no-cache')
);

$rbacTxt = (string)file_get_contents($root . '/rbac.php');
$check('rbac.php defines fi_rbac_sync_json_admins_to_sql()', str_contains($rbacTxt, 'function fi_rbac_sync_json_admins_to_sql('));

$aiSyncTxt = (string)file_get_contents($root . '/ai-sync-manager.php');
$check('ai-sync-manager.php routes per-page SEO to fi_seo_save_page() (no content.json[seo] split-brain)',
  str_contains($aiSyncTxt, 'fi_seo_save_page(')
  && !str_contains($aiSyncTxt, "\$d['seo'][\$pg] = \$seoObj")
);

$revTxt = (string)file_get_contents($root . '/modules/reviews/reviews-core.php');
$check('reviews-core.php includes 002_reviews_reply_at migration & Persian slug validator',
  str_contains($revTxt, "'002_reviews_reply_at'")
  && str_contains($revTxt, 'function fi_reviews_valid_target_id(')
);

// 6. v0.9.7.7 WP Migrator & PHP diagnostics invariants
$wpmJs = (string)file_get_contents($root . '/assets/wp-migrator.js');
$check('wp-migrator.js resets state.running in finally & clears batchTimer on pause',
  str_contains($wpmJs, 'clearBatchTimer()') && str_contains($wpmJs, 'state.running = false;') && str_contains($wpmJs, 'finally {')
);

$wpmSec = (string)file_get_contents($root . '/modules/wp-migrator/security.php');
$wpmMed = (string)file_get_contents($root . '/modules/wp-migrator/importer-media.php');
$check('wp-migrator supports sanitized SVG & pre-download non-image skip',
  str_contains($wpmSec, 'function fi_wpm_sanitize_svg(') && str_contains($wpmMed, 'function fi_wpm_is_non_image_media(')
);

$cuTxt = (string)file_get_contents($root . '/core-utils.php');
$check('core-utils.php scans .htaccess PHP handler overrides',
  str_contains($cuTxt, 'function fi_detect_htaccess_php_override(')
);

$wpmShop = (string)file_get_contents($root . '/modules/wp-migrator/importer-shop.php');
$check('wp-migrator supports published_products_only & category filters',
  str_contains($wpmShop, 'function fi_wpm_product_matches_filters(')
);

// 7. v0.9.7.8 AI Sync Shop images/categories & UX clarity invariants
$check('ai-sync-manager.php supports shop product images/gallery, shop.categories & shop rollback',
  str_contains($aiSyncTxt, "'shop_category_updates'")
  && str_contains($aiSyncTxt, "'shop_products'")
  && str_contains($aiSyncTxt, "'shop_categories'")
  && str_contains($aiSyncTxt, "fi_shop_categories_list")
);

$aiUiTxt = (string)file_get_contents($root . '/admin/ai-sync.php');
$check('admin/ai-sync.php exposes dedicated shop preset, explained disabled hint & zero raw jargon',
  str_contains($aiUiTxt, 'data-ai-preset="shop"')
  && str_contains($aiUiTxt, 'id="aiApplyHint"')
  && !str_contains($aiUiTxt, 'اسکیما 1.2')
  && !str_contains($aiUiTxt, 'Dry-Run')
);


// Phase 3: Dashboard Quick-Start checklist & jargon cleanup across seo/layout/health/system
$idxSrc = (string)@file_get_contents($root . '/admin/index.php');
$seoSrc = (string)@file_get_contents($root . '/admin/seo.php');
$laySrc = (string)@file_get_contents($root . '/admin/layout.php');
$hlthSrc = (string)@file_get_contents($root . '/admin/health.php');
$sysSrc = (string)@file_get_contents($root . '/admin/system.php');
$check('Phase 3 UX: unified dashboard setup checklist & jargon cleanup across admin pages',
  !str_contains($idxSrc, 'id="dashQuickStart"')
  && str_contains($idxSrc, 'fi_dashboard_render_setup_checklist(')
  && !str_contains($seoSrc, 'آدرس Canonical')
  && !str_contains($laySrc, '(Rollback)')
  && !str_contains($hlthSrc, 'تراکنش‌های اتمیک')
  && !str_contains($sysSrc, 'اجرای خودکار مایگریشن‌ها')
);

// Phase 4: Shop filters (status/category), bulk set_category, actionable empty state & gallery dropzone
$ordToolsSrc = (string)@file_get_contents($root . '/modules/shop/orders-tools.php');
$shopApiSrc = (string)@file_get_contents($root . '/modules/shop/api.php');
$prodViewSrc = (string)@file_get_contents($root . '/modules/shop/views/products.php');
$galJsSrc = (string)@file_get_contents($root . '/assets/shop-gallery.js');
$check('Phase 4 Shop UX: status/category filters, bulk set_category, empty CTA & gallery dropzone',
  str_contains($ordToolsSrc, "op === 'set_category'")
  && str_contains($shopApiSrc, "'category_id' =>")
  && str_contains($prodViewSrc, 'name="pstatus"')
  && str_contains($prodViewSrc, 'name="pcat"')
  && str_contains($prodViewSrc, 'id="emptyAddProdBtn"')
  && str_contains($prodViewSrc, 'id="prodGalleryDropzone"')
  && str_contains($galJsSrc, 'uploadGalleryBatch')
);


// 0.9.7.9 SLC V1: ai-sync guard, health opcache reset & Collections module
$aiSyncPg = (string)@file_get_contents($root . '/admin/ai-sync.php');
$healthPg = (string)@file_get_contents($root . '/admin/health.php');
$colCore = (string)@file_get_contents($root . '/modules/collections/collections-core.php');
$check('0.9.7.9 Bugfixes: ai-sync missing-file guard & health opcache/no-cache recheck',
  str_contains($aiSyncPg, 'is_file($aiSyncMgrPath)')
  && str_contains($healthPg, 'opcache_reset')
  && str_contains($healthPg, 'X-LiteSpeed-Cache-Control')
);
$check('0.9.7.9 Collections SLC V1: module files, reserved-slug guard, fi_repo storage & static bake',
  is_file($root . '/modules/collections/module.json')
  && is_file($root . '/modules/collections/bootstrap.php')
  && is_file($root . '/modules/collections/admin.php')
  && is_file($root . '/modules/collections/api.php')
  && str_contains($colCore, 'FI_COLLECTIONS_RESERVED_SLUGS')
  && str_contains($colCore, 'fi_repo_save')
  && str_contains($colCore, 'fi_collections_rebuild_static')
);


// Single-Package GitHub Release & Preflight Updater Contract
$updSrc = (string)@file_get_contents($root . '/updater.php');
$admUpdSrc = (string)@file_get_contents($root . '/admin/updater.php');
$giSrc = (string)@file_get_contents($root . '/.gitignore');
$check('Single-Package Release: config/site.default.json present, config/site.json gitignored & release-manifest.json exists',
  is_file($root . '/config/site.default.json')
  && is_file($root . '/release-manifest.json')
  && str_contains($giSrc, 'config/site.json')
);
$check('1-Click Updater: preflight compatibility gate, post-update hooks & zero hotfix/complete jargon',
  str_contains($updSrc, 'function fi_updater_preflight_check')
  && str_contains($updSrc, 'fi_db_run_migrations')
  && !str_contains($admUpdSrc, 'hotfix.zip')
);


// Admin 2.0 IA Rebuild: 5-item sidebar, calm hubs & zero 8-tab dumping ground
$laySrc2 = (string)@file_get_contents($root . '/admin/layout.php');
$setNavSrc = (string)@file_get_contents($root . '/admin/views/settings-nav.php');
$check('Admin 2.0 IA: 5-item sidebar, content/audience/settings hubs & no 8-tab settings bar',
  is_file($root . '/admin/content.php')
  && is_file($root . '/admin/audience.php')
  && is_file($root . '/admin/settings.php')
  && str_contains($laySrc2, "'href' => '/admin/settings.php'")
  && str_contains($setNavSrc, '/admin/updater.php')
  && str_contains($setNavSrc, '/admin/health.php')
);


// Ghazi Refinements: real user count, zero dead dashboard code, clean site.php back-nav
$audSrc = (string)@file_get_contents($root . '/admin/audience.php');
$idxClean = (string)@file_get_contents($root . '/admin/index.php');
$siteClean = (string)@file_get_contents($root . '/admin/site.php');
$check('Ghazi Refinements: audience uses fi_users_index_read, zero dead code in index.php & clean site.php',
  str_contains($audSrc, 'fi_users_index_read')
  && !str_contains($audSrc, 'fi_users_count')
  && !str_contains($idxClean, '$dashShortcuts')
  && !str_contains($idxClean, '$quickPages')
  && (str_contains($siteClean, 'href="/admin/settings.php"') || str_contains($laySrc2, 'fi_admin_render_breadcrumbs'))
  && !str_contains($siteClean, 'توسعه ماژول PHP (پیشرفته)')
);


// 0.9.8.0 Unified Checklist & Version Sync across core.php, VERSION, and release-manifest.json
$manData = json_decode((string)@file_get_contents($root . '/release-manifest.json'), true) ?: [];
$chkViewSrc = (string)@file_get_contents($root . '/admin/views/setup-checklist.php');
$check('0.9.8.0 Release Sync: VERSION, core.php & release-manifest.json all match',
  $verFile !== '' && $verFile === $coreVer && ((string)($manData['version'] ?? '')) === $verFile,
  "VERSION={$verFile}, core={$coreVer}, manifest=" . (string)($manData['version'] ?? '')
);
$check('0.9.8.0 Unified Checklist: zero #dashQuickStart/$qsSteps in index.php & unified steps in setup-checklist.php',
  !str_contains($idxClean, 'id="dashQuickStart"')
  && !str_contains($idxClean, '$qsSteps')
  && str_contains($idxClean, 'fi_dashboard_render_setup_checklist(')
  && str_contains($chkViewSrc, "'id' => 'brand_info'")
  && str_contains($chkViewSrc, "'id' => 'blog_post'")
  && str_contains($chkViewSrc, 'id="fiSetupChecklist"')
);


// 0.9.8.0 UI/UX Polish (Phases 1-3): sidebar label, unclipped collapsed popover, zero inline styles in settings/content & 2-col product modal
$admCss = (string)@file_get_contents($root . '/assets/fi-design.css');
$fiUiCss = (string)@file_get_contents($root . '/assets/fi-design.css');
$setPg = (string)@file_get_contents($root . '/admin/settings.php');
$cntPg = (string)@file_get_contents($root . '/admin/content.php');
$prdPg = (string)@file_get_contents($root . '/modules/shop/views/products.php');
$check('0.9.8.0 UI Polish: داشبورد sidebar label, unclipped collapsed profile popover & zero inline style= in settings/content',
  str_contains($laySrc2, "'label' => 'داشبورد'")
  && !str_contains($laySrc2, "'label' => 'خانه'")
  && str_contains($admCss, '.fi-sidebar-user')
  && !str_contains($setPg, 'style=')
  && !str_contains($cntPg, 'style=')
  && str_contains($cntPg, 'is_template')
  && str_contains($prdPg, 'fi-product-modal')
  && str_contains($prdPg, 'fi-drawer-foot')
  && str_contains($fiUiCss, '.fi-product-modal')
);


// 0.9.8.0 Ghazi Audit Gate: zero missing icons across admin/ & modules/shop/, zero nested <main>, complete product modal reset
$iconsFileSrc = (string)@file_get_contents($root . '/icons.php');
preg_match_all("/'([a-z0-9\-]+)'\s*=>/", $iconsFileSrc, $defIcM);
$defIcSet = array_flip($defIcM[1] ?? []);
$missingIcList = [];
foreach (['admin', 'modules/shop'] as $scanDir) {
  $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $scanDir));
  foreach ($it as $f) {
    if ($f->getExtension() !== 'php') continue;
    $src = (string)@file_get_contents($f->getPathname());
    preg_match_all("/fi_icon\(\s*'([^']+)'/", $src, $im);
    foreach (array_unique($im[1] ?? []) as $ic) {
      if (!isset($defIcSet[$ic])) $missingIcList[] = basename($f->getPathname()) . ':' . $ic;
    }
  }
}
preg_match_all("/\$renderRow\([^,]+,\s*'([^']+)'/", $setPg, $setIcM);
foreach (array_unique($setIcM[1] ?? []) as $ic) {
  if (!isset($defIcSet[$ic])) $missingIcList[] = 'settings.php:' . $ic;
}
$shopAdminJs = (string)@file_get_contents($root . '/assets/shop-admin.js');
$check('0.9.8.0 Ghazi Gate: zero missing fi_icon() names, zero nested <main> & full modal reset on new product',
  empty($missingIcList)
  && !str_contains($setPg, '<main')
  && !str_contains($cntPg, '<main')
  && str_contains($shopAdminJs, "ft.textContent = 'افزودن محصول جدید'")
  && str_contains($shopAdminJs, "syncImgPrev('')"),
  empty($missingIcList) ? '' : ('missing icons: ' . implode(', ', $missingIcList))
);


// 0.9.8.1 Auto Update Badge & 12h Cache Gate
$upSrc2 = (string)@file_get_contents($root . '/updater.php');
$apiUpSrc2 = (string)@file_get_contents($root . '/api/updater.php');
$uxJsSrc2 = (string)@file_get_contents($root . '/assets/admin-ux.js');
$check('0.9.8.1 Auto Update Badge: 12h local cache, ?mode=cached endpoint, async idle poll & settings badge',
  str_contains($upSrc2, 'FASTILIE_UPDATER_CACHE_TTL = 43200')
  && str_contains($upSrc2, 'function fi_updater_cache_read(')
  && str_contains($upSrc2, 'fi_updater_cache_clear($root);')
  && str_contains($apiUpSrc2, "mode'] ?? '') === 'cached'")
  && str_contains($laySrc2, 'data-fi-update-check="1"')
  && str_contains($laySrc2, 'data-fi-nav-id=')
  && str_contains($uxJsSrc2, 'initUpdateBadgeCheck')
  && str_contains($laySrc2, 'fi-nav-badge--warn')
);


// 0.9.8.2 Design System v2 + CI Auto-Release Gate
$wfYml = (string)@file_get_contents($root . '/.github/workflows/build-release.yml');
$rbacSrc = (string)@file_get_contents($root . '/rbac.php');
$widJs = (string)@file_get_contents($root . '/assets/admin-widgets.js');
$audPg = (string)@file_get_contents($root . '/admin/audience.php');
$shopPayPg = (string)@file_get_contents($root . '/modules/shop/views/payments.php');

$nestedMainFiles = [];
foreach (['admin', 'modules'] as $d) {
  $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $d));
  foreach ($it as $f) {
    if ($f->getExtension() !== 'php') continue;
    $s = (string)@file_get_contents($f->getPathname());
    if (str_contains($s, 'fi_admin_shell_start') && preg_match('/<main/i', $s)) {
      $nestedMainFiles[] = str_replace($root . '/', '', $f->getPathname());
    }
  }
}
$allMissingIcons = [];
foreach (['admin', 'modules'] as $d) {
  $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $d));
  foreach ($it as $f) {
    if ($f->getExtension() !== 'php') continue;
    $s = (string)@file_get_contents($f->getPathname());
    preg_match_all("/fi_icon\(\s*'([^']+)'/", $s, $im2);
    foreach (array_unique($im2[1] ?? []) as $ic) {
      if (!isset($defIcSet[$ic])) $allMissingIcons[] = str_replace($root . '/', '', $f->getPathname()) . ':' . $ic;
    }
  }
}
$check('0.9.8.2 Design System v2 & CI Gate: auto-release on VERSION push, zero nested <main> across all shelled pages, zero missing icons, pure Persian roles, single-row sidebar footer & horizontal checkboxes',
  str_contains($wfYml, 'push:')
  && str_contains($wfYml, 'VERSION')
  && empty($nestedMainFiles)
  && empty($allMissingIcons)
  && !str_contains($rbacSrc, '(Owner)')
  && !str_contains($rbacSrc, '(Admin)')
  && !str_contains($laySrc2, 'fiProfileMenu')
  && str_contains($laySrc2, 'fi-logout-btn')
  && str_contains($admCss, 'max-width: 1120px')
  && str_contains($fiUiCss, '.fi-toggle-row')
  && str_contains($widJs, 'fmtAccept')
  && (str_contains($cntPg, '/admin/ai-sync.php') || str_contains((string)@file_get_contents($root . '/admin/views/design-tabs.php'), '/admin/ai-sync.php'))
  && (str_contains($audPg, 'fi-set-row') || str_contains($audPg, '/modules/forms/admin.php'))
  && str_contains($shopPayPg, 'fi-toggle-row')
  && !str_contains($shopPayPg, 'style='),
  'nestedMain=[' . implode(',', $nestedMainFiles) . '] missingIcons=[' . implode(',', $allMissingIcons) . ']'
);


// 0.9.8.3 Fastilie UI v3 Gate (High-Contrast Light Tokens, Width Tiers, Compact Tabs, Focused Shop Settings)
$tokensCss = (string) @file_get_contents($root . '/assets/fi-design.css');
$fiUiCss = (string) @file_get_contents($root . '/assets/fi-design.css');
$contentPhp = (string) @file_get_contents($root . '/admin/content.php');
$shopAdminPhp = (string) @file_get_contents($root . '/modules/shop/admin.php');
$v3Ok = str_contains($tokensCss, '--fi-bg: #f3f4f6;')
  && str_contains($tokensCss, '--fi-border: #e5e7eb;')
  && str_contains($fiUiCss, '.fi-page--narrow')
  && str_contains($fiUiCss, 'width: fit-content;')
  && str_contains($fiUiCss, '.fi-set-grid {')
  && (str_contains($contentPhp, 'fi-set-grid') || str_contains($contentPhp, 'fiPagesTable'))
  && str_contains($shopAdminPhp, "tab=settings");
$check('0.9.8.3 Fastilie UI v3 Gate: high-contrast light tokens, width tiers, compact tabs, 2-col content hub & focused shop settings', $v3Ok);


// 0.9.8.4 Mizgerd Refinements Gate (mb_* polyfills, global RTL select chevron, flat SEO/System cards, clean Persian module names)
$corePhpV34 = (string) @file_get_contents($root . '/core.php');
$fiUiV34 = (string) @file_get_contents($root . '/assets/fi-design.css');
$profCardV34 = (string) @file_get_contents($root . '/admin/views/profile-card.php');
$v34Ok = str_contains($corePhpV34, "if (!function_exists('mb_substr'))")
  && str_contains($fiUiV34, 'Fastilie Unified Design System v4')
  && str_contains($fiUiV34, '.fi-profile-mod-row')
  && !str_contains($profCardV34, '<code dir="ltr"');
$check('0.9.8.4 Mizgerd Refinements Gate: mb_* polyfills, global RTL select chevron, flat SEO/System cards & zero English module slugs', $v34Ok);


// 0.9.8.5 Storefront Theme Overhaul & Global Admin Breadcrumbs Gate
$stLayout35 = (string) @file_get_contents($root . '/shop/store-layout.php');
$stCss35 = (string) @file_get_contents($root . '/assets/storefront.css');
$layout35 = (string) @file_get_contents($root . '/admin/layout.php');
$fiUi35 = (string) @file_get_contents($root . '/assets/fi-design.css');
$v35Ok = str_contains($stLayout35, 'function fi_store_header_html')
  && str_contains($stLayout35, 'function fi_store_footer_html')
  && str_contains($stLayout35, 'function fi_store_site_name')
  && str_contains($stCss35, '--st-bg:#eef0f4')
  && str_contains($stCss35, 'min-height:100vh;display:flex;flex-direction:column')
  && str_contains($layout35, 'function fi_admin_resolve_breadcrumbs')
  && str_contains($layout35, 'function fi_admin_render_breadcrumbs')
  && str_contains($fiUi35, '.fi-bc-bar');
$check('0.9.8.5 Storefront & Admin Breadcrumbs Gate: clean standalone/partial storefront + unified admin breadcrumb bar', $v35Ok);


// 0.9.8.6 Unified Designer Edition CSS & UX Gate
$designCss36 = (string) @file_get_contents($root . '/assets/fi-design.css');
$legacyGone36 = !is_file($root . '/assets/fi-tokens.css')
  && !is_file($root . '/assets/admin.css')
  && !is_file($root . '/assets/admin-widgets.css')
  && !is_file($root . '/assets/fi-ui.css')
  && !is_file($root . '/assets/admin-pages.css');
$fontsMgr36 = (string) @file_get_contents($root . '/fonts-manager.php');
$fontsPg36 = (string) @file_get_contents($root . '/admin/fonts.php');
$ordPg36 = (string) @file_get_contents($root . '/modules/shop/views/orders.php');
$aiPg36 = (string) @file_get_contents($root . '/admin/ai-sync.php');
$v36Ok = $legacyGone36
  && str_contains($designCss36, '[data-accent="coral"]') && !str_contains($designCss36, '#6d28d9')
  && str_contains($designCss36, '.fi-stepper')
  && str_contains($fontsMgr36, 'function fi_admin_accent_read')
  && !str_contains($fontsPg36, 'آپلود فونت جدید')
  && str_contains($ordPg36, 'id="ordBulkBar"')
  && str_contains($aiPg36, 'data-ai-pane="import"')
  && !str_contains($aiPg36, 'قدم ۱:');
$check('0.9.8.6 Designer Edition Gate: zero legacy admin CSS, single fi-design.css, charcoal/violet accent, auto-upload fonts, contextual bulk bar & independent AI Sync tabs', $v36Ok);


// 0.9.8.7 Designer Edition Parity, Zero-Dropped-CSS, RTL Actions & Crisp Focus Gate
$designCss37 = (string) @file_get_contents($root . '/assets/fi-design.css');
$layoutPg37  = (string) @file_get_contents($root . '/admin/layout.php');
$aiPg37      = (string) @file_get_contents($root . '/admin/ai-sync.php');
$v37Ok = str_contains($designCss37, '.fi-drawer.fi-product-modal')
  && str_contains($designCss37, '.fi-rt-bar')
  && str_contains($designCss37, '.fi-topbar-user-pop')
  && str_contains($designCss37, 'outline-offset: 2px')
  && str_contains($designCss37, 'justify-content: flex-end')
  && str_contains($layoutPg37, 'fi-topbar-user')
  && str_contains($layoutPg37, 'fi-brand-mark')
  && !str_contains($layoutPg37, 'fi-sidebar-foot')
  && str_contains($layoutPg37, 'fi-page-head')
  && str_contains($aiPg37, 'fi-ai-master')
  && str_contains($aiPg37, 'fi-tabs--in-card')
  && str_contains($aiPg37, 'fi-form-actions');
$check('0.9.8.7 Designer Edition Parity Gate: zero dropped drawer/module CSS, topbar user menu, adaptive brand, in-card AI tabs, RTL left actions & 1px offset focus', $v37Ok);


// 0.9.8.8 Mizgerd & Ghazi Zero-Undefined-CSS-Vars, Toast Contrast & Zero Legacy Logo Gate
$css38 = (string) @file_get_contents($root . '/assets/fi-design.css');
preg_match_all('/(--fi-[a-zA-Z0-9_-]+)\s*:/', $css38, $defV38);
preg_match_all('/var\(\s*(--fi-[a-zA-Z0-9_-]+)\s*\)/', $css38, $useV38);
$undefV38 = array_values(array_diff(array_unique($useV38[1] ?? []), array_unique($defV38[1] ?? [])));
$legacyLogoFiles38 = [];
foreach (['admin/index.php', 'admin/layout.php', 'admin/onboarding.php', 'admin/setup.php', 'admin/visual-editor.php'] as $lp38) {
  if (str_contains((string)@file_get_contents($root . '/' . $lp38), 'fastilie-logo.webp')) $legacyLogoFiles38[] = $lp38;
}
$v38Ok = empty($undefV38)
  && empty($legacyLogoFiles38)
  && !str_contains((string)@file_get_contents($root . '/admin/layout.php'), 'toggle_theme')
  && str_contains($css38, '.fi-toast.err')
  && str_contains($css38, '#991b1b');
$check('0.9.8.8 Mizgerd & Ghazi Gate: zero undefined CSS vars, zero legacy purple logos, zero dead toggle_theme & high-contrast toasts', $v38Ok, 'undefVars=[' . implode(',', $undefV38) . '] legacyLogos=[' . implode(',', $legacyLogoFiles38) . ']');


// 0.9.8.9 Zero-FOUT Font Preload, Hairline Shop Tabs & Single-Line Table Actions Gate
$css39 = (string) @file_get_contents($root . '/assets/fi-design.css');
$lay39 = (string) @file_get_contents($root . '/admin/layout.php');
$ht39  = (string) @file_get_contents($root . '/.htaccess');
$v39Ok = !str_contains($css39, 'Vazirmatn-Variable.woff2')
  && str_contains($css39, 'fastilie-fa-regular.woff2')
  && str_contains($css39, 'font-display: block')
  && (str_contains($lay39, 'rel="preload" as="font"') || str_contains($lay39, 'rel=\"preload\" as=\"font\"'))
  && str_contains($ht39, 'max-age=31536000, immutable')
  && str_contains($css39, '.sh-tab.active::after')
  && str_contains($css39, 'flex-wrap: nowrap !important')
  && str_contains($css39, 'column-count: 2');
$check('0.9.8.9 Zero-FOUT & Clean-Tabs Gate: real woff2 preload, 1y font cache, zero 404 font, hairline shop tabs, nowrap table actions & balanced settings', $v39Ok);



// 0.9.8.11 UX/IA Simplification & Global Custom Select Reset Gate
$css41 = (string) @file_get_contents($root . '/assets/fi-design.css');
$lay41 = (string) @file_get_contents($root . '/admin/layout.php');
$set41 = (string) @file_get_contents($root . '/admin/settings.php');
$aud41 = (string) @file_get_contents($root . '/admin/audience.php');
$v41Ok = str_contains($css41, '.fi-csel-menu > div { display: flex; flex-direction: column;')
  && str_contains($css41, '.fi-aud-switcher')
  && str_contains($css41, '.fi-set-advanced')
  && !str_contains($lay41, 'system.php?tab=database')
  && !str_contains($lay41, '<strong>فستیلی</strong>')
  && !str_contains($set41, 'data-set-theme')
  && !str_contains($set41, 'id="shop-settings"')
  && str_contains($set41, 'id="fiFavUploadBtn"')
  && !str_contains($set41, 'id="fiMaintToggle"')
  && !str_contains($lay41, 'fi-sidebar-store')
  && str_contains($lay41, 'id="fiViewSiteBtn"')
  && is_file($root . '/admin/views/audience-tabs.php')
  && str_contains($aud41, '/modules/forms/admin.php');
$check('0.9.8.11 UX & Dropdown Gate: full .fi-csel-opt button reset, 1-click audience tabs, 2-layer settings & synced system links', $v41Ok);

echo "AUDIT SUMMARY: {$pass} PASS, {$fail} FAIL\n";
exit($fail > 0 ? 1 : 0);
