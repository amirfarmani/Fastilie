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

echo "AUDIT SUMMARY: {$pass} PASS, {$fail} FAIL\n";
exit($fail > 0 ? 1 : 0);
