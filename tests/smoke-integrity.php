<?php
declare(strict_types=1);

/**
 * Layer 1: Fastilie Route Reachability, Core Asset Protection & Static Integrity Smoke Test.
 * Run: php tests/smoke-integrity.php
 */

$root = dirname(__DIR__);
require_once $root . '/core.php';
require_once $root . '/admin/layout.php';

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

// 1. Core Asset Protection (prevents theme ZIP publish from deleting fi-design.css or core assets)
$unprotectedAssets = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/assets', FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
  if (!$f->isFile()) continue;
  $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($root))), '/');
  if (!fi_site_is_reserved_path($rel, $root)) {
    $unprotectedAssets[] = $rel;
  }
}
$check(
  'Core Protection: 100% of assets/* files protected from theme ZIP overwrite/delete',
  count($unprotectedAssets) === 0,
  $unprotectedAssets ? ('Unprotected: ' . implode(', ', $unprotectedAssets)) : ''
);

// 2. Core Root PHP Protection
$unprotectedRoot = [];
foreach (glob($root . '/*.php') ?: [] as $p) {
  $base = basename($p);
  if (str_starts_with($base, '_vis_')) continue;
  if (!fi_site_is_reserved_path($base, $root)) {
    $unprotectedRoot[] = $base;
  }
}
$check(
  'Core Protection: 100% of root *.php files protected from theme ZIP overwrite/delete',
  count($unprotectedRoot) === 0,
  $unprotectedRoot ? ('Unprotected: ' . implode(', ', $unprotectedRoot)) : ''
);

// 3. Negative check: user theme files must remain allowed
$check(
  'Core Protection negative: user theme files (assets/theme-custom.css, index.html) remain writable',
  !fi_site_is_reserved_path('assets/theme-custom.css', $root) && !fi_site_is_reserved_path('index.html', $root)
);

// 4. UI Reachability / Zero Orphan Admin Pages (BFS crawl of clickable UI links, excluding Ctrl+K-only catalog)
$requiredAdminPages = [
  '/admin/index.php',
  '/admin/ai-sync.php',
  '/admin/audience.php',
  '/admin/content.php',
  '/admin/fonts.php',
  '/admin/health.php',
  '/admin/seo.php',
  '/admin/settings.php',
  '/admin/site.php',
  '/admin/system.php',
  '/admin/updater.php',
  '/admin/visual-editor.php',
  '/modules/blog/admin.php',
  '/modules/campaigns/admin.php',
  '/modules/collections/admin.php',
  '/modules/forms/admin.php',
  '/modules/media/admin.php',
  '/modules/reviews/admin.php',
  '/modules/shop/admin.php',
  '/modules/users/admin.php',
  '/modules/wp-migrator/admin.php',
];

$extractClickableRoutes = static function (string $filePath) use ($root): array {
  if (!is_file($filePath)) return [];
  $src = (string)@file_get_contents($filePath);
  // Strip fi_admin_cmdk_items() block if present so keyboard-only shortcuts don't mask missing UI links
  $src = (string)preg_replace('/function\s+fi_admin_cmdk_items\b.*?\n\s*\}\s*\n\}/s', '', $src);
  // Strip $lazyRoutes redirect map in system.php (redirects are not clickable UI links)
  $src = (string)preg_replace('/\$lazyRoutes\s*=.*?;\s*/s', '', $src);
  $routes = [];
  if (preg_match_all('#["\'](/(?:admin|modules)/[a-zA-Z0-9_./-]+\.php)(?:\?[^"\']*)?["\']#', $src, $m)) {
    foreach ($m[1] as $r) {
      $routes[$r] = true;
    }
  }
  return array_keys($routes);
};

// Seed reachable graph from persistent shell navigation + shared tab bars + dashboard
$seedFiles = [
  $root . '/admin/layout.php',
  $root . '/admin/views/settings-tabs.php',
  $root . '/admin/views/settings-nav.php',
  $root . '/admin/index.php',
];
$visited = ['/admin/index.php' => true];
$queue = [];
foreach ($seedFiles as $sf) {
  foreach ($extractClickableRoutes($sf) as $r) {
    if (!isset($visited[$r])) {
      $visited[$r] = true;
      $queue[] = $r;
    }
  }
}
while ($queue) {
  $cur = array_shift($queue);
  $abs = $root . $cur;
  foreach ($extractClickableRoutes($abs) as $nxt) {
    if (!isset($visited[$nxt])) {
      $visited[$nxt] = true;
      $queue[] = $nxt;
    }
  }
}

$orphans = [];
foreach ($requiredAdminPages as $req) {
  if (empty($visited[$req])) {
    $orphans[] = $req;
  }
}
$check(
  'UI Reachability: all user-facing admin & module pages reachable via clickable UI links (zero orphan pages)',
  count($orphans) === 0,
  $orphans ? ('Unreachable from UI: ' . implode(', ', $orphans)) : ''
);

// 5. Broken /assets/ Reference Check across admin, shop & blog templates
$scanFiles = array_merge(
  glob($root . '/admin/*.php') ?: [],
  glob($root . '/shop/*.php') ?: [],
  glob($root . '/modules/*/admin.php') ?: [],
  glob($root . '/modules/shop/views/*.php') ?: [],
  [$root . '/modules/shop/ssr.php'],
  glob($root . '/modules/blog/templates/*.html') ?: []
);
$missingAssets = [];
foreach ($scanFiles as $sf) {
  if (!is_file($sf)) continue;
  $txt = (string)@file_get_contents($sf);
  if (preg_match_all('#(?:href|src)\s*=\s*["\'](?:\.\.)?/assets/([a-zA-Z0-9_./-]+\.(?:css|js|svg|webp|png|jpg|jpeg|woff2|ico))(?:\?[^"\']*)?["\']#', $txt, $m)) {
    foreach ($m[1] as $assetRel) {
      if (!is_file($root . '/assets/' . $assetRel)) {
        $missingAssets[basename($sf) . ' -> /assets/' . $assetRel] = true;
      }
    }
  }
}
$check(
  'Asset Integrity: zero broken /assets/* references in admin, shop & blog files',
  count($missingAssets) === 0,
  $missingAssets ? ('Missing: ' . implode(', ', array_keys($missingAssets))) : ''
);

// 6. CSS Syntax Balance & Critical [hidden] Guards
foreach (['assets/fi-design.css', 'assets/storefront.css'] as $cssRel) {
  $css = (string)@file_get_contents($root . '/' . $cssRel);
  $openBrace = substr_count($css, '{');
  $closeBrace = substr_count($css, '}');
  $openCom = substr_count($css, '/*');
  $closeCom = substr_count($css, '*/');
  $check(
    "CSS Balance: {$cssRel} has balanced braces ({$openBrace}/{$closeBrace}) & comments ({$openCom}/{$closeCom})",
    $openBrace === $closeBrace && $openCom === $closeCom && $openBrace > 20
  );
}

$fiCss = (string)@file_get_contents($root . '/assets/fi-design.css');
$check(
  'CSS [hidden] Guard: #zipModalDoneActions[hidden] & .fi-cmdk-backdrop[hidden] enforce display:none !important',
  (bool)preg_match('/#zipModalDoneActions\[hidden\][^{]*\{[^}]*display\s*:\s*none\s*!important/s', $fiCss)
  && (bool)preg_match('/\.fi-cmdk-backdrop\[hidden\][^{]*\{[^}]*display\s*:\s*none\s*!important/s', $fiCss)
);

echo "\nINTEGRITY SUMMARY: {$pass} PASS, {$fail} FAIL\n";
exit($fail > 0 ? 1 : 0);
