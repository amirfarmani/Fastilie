<?php
declare(strict_types=1);

/**
 * Core URL Route Prefixes (Permalinks) Engine for Fastilie.
 * Single Source of Truth for module base slugs (/blog, /shop, /product) with:
 *  - Dynamic reserved-directory protection (prevents theme ZIP publish from deleting active blog/product dirs)
 *  - Loop-free & chain-flattened 301 redirects (.htaccess + 404.php prefix fallback)
 *  - Safe orphan directory cleanup (strictly requires .fastilie-generated marker)
 *  - Surgical HTML <a href="..."> rewrite + Visual Editor storage/content.json sync
 */

function fi_routes_defaults(): array {
  return ['blog' => 'blog', 'shop' => 'shop', 'product' => 'product'];
}

function fi_routes_reserved_slugs(): array {
  return [
    'admin', 'api', 'assets', 'modules', 'storage', 'config', 'backups', 'uploads',
    'cart', 'checkout', 'account', 'track', 'login', 'logout', 'register', 'profile',
    'setup', 'maintenance', '404', 'index', 'sitemap', 'robots',
    'wp-admin', 'wp-content', 'wp-includes',
  ];
}

function fi_routes_state_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/routes.json';
}

function fi_routes_read_state(string $root = FASTILIE_ROOT): array {
  $defaults = fi_routes_defaults();
  $path = fi_routes_state_path($root);
  $raw = is_file($path) ? @file_get_contents($path) : false;
  $d = is_string($raw) ? json_decode($raw, true) : null;
  $routes = $defaults;
  if (is_array($d)) {
    $src = is_array($d['routes'] ?? null) ? $d['routes'] : $d;
    foreach ($defaults as $k => $def) {
      $v = strtolower(trim((string)($src[$k] ?? ''), "/ \t\n\r"));
      if ($v !== '' && preg_match('/^[a-z0-9](?:[a-z0-9-]{0,46}[a-z0-9])?$/', $v) && !in_array($v, fi_routes_reserved_slugs(), true)) {
        $routes[$k] = $v;
      }
    }
  }
  $prefixRedirects = is_array($d['prefix_redirects'] ?? null) ? $d['prefix_redirects'] : [];
  return ['routes' => $routes, 'prefix_redirects' => $prefixRedirects];
}

function fi_routes_read(string $root = FASTILIE_ROOT): array {
  return fi_routes_read_state($root)['routes'];
}

function fi_route_base(string $key, string $root = FASTILIE_ROOT): string {
  $routes = fi_routes_read($root);
  return $routes[$key] ?? (fi_routes_defaults()[$key] ?? $key);
}

function fi_route_path(string $key, string $sub = '', string $root = FASTILIE_ROOT): string {
  $base = fi_route_base($key, $root);
  $cleanSub = trim($sub, '/');
  if ($cleanSub !== '') {
    return '/' . $base . '/' . rawurlencode($cleanSub) . '/';
  }
  return $key === 'shop' ? ('/' . $base) : ('/' . $base . '/');
}

function fi_routes_is_managed_dir(string $topDir, string $root = FASTILIE_ROOT): bool {
  $top = strtolower(trim($topDir, '/'));
  if ($top === '') return false;
  $r = rtrim($root, '/');
  $blogBase = fi_route_base('blog', $r);
  $prodBase = fi_route_base('product', $r);
  if ($top === $blogBase && (is_file($r . '/' . $top . '/.fastilie-generated') || $top === 'blog' && is_file($r . '/blog/.fastilie-generated'))) {
    return true;
  }
  if ($top === $prodBase && is_file($r . '/' . $top . '/.fastilie-generated')) {
    return true;
  }
  return false;
}

function fi_routes_validate_slug(string $raw, string $label): array {
  $slug = strtolower(trim($raw, "/ \t\n\r"));
  if ($slug === '' || !preg_match('/^[a-z0-9](?:[a-z0-9-]{0,46}[a-z0-9])?$/', $slug)) {
    return ['ok' => false, 'error' => 'invalid_slug', 'message' => "نشانی «{$label}» فقط می‌تواند شامل حروف کوچک انگلیسی، عدد و خط تیره باشد (حداکثر ۴۸ کاراکتر)."];
  }
  if (in_array($slug, fi_routes_reserved_slugs(), true)) {
    return ['ok' => false, 'error' => 'reserved_slug', 'message' => "نشانی «/{$slug}» جزو مسیرهای رزروشده سیستم است و قابل استفاده نیست."];
  }
  return ['ok' => true, 'slug' => $slug];
}

function fi_routes_remove_generated_dir(string $dir): void {
  if (!is_dir($dir) || !is_file($dir . '/.fastilie-generated')) return;
  $it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
  );
  foreach ($it as $item) {
    $p = $item->getPathname();
    if ($item->isDir() && !$item->isLink()) @rmdir($p);
    else @unlink($p);
  }
  @rmdir($dir);
}

/** Resolve /<old-prefix>/<rest> -> /<new-prefix>/<rest> for 404.php fallback (Nginx / PHP built-in / UTF-8). */
function fi_routes_resolve_prefix_redirect(string $requestUri, string $root = FASTILIE_ROOT): ?array {
  $state = fi_routes_read_state($root);
  $prefs = $state['prefix_redirects'];
  if (!$prefs) return null;
  $path = (string)(parse_url($requestUri, PHP_URL_PATH) ?? '/');
  $query = (string)(parse_url($requestUri, PHP_URL_QUERY) ?? '');
  $trimmed = ltrim($path, '/');
  foreach ($prefs as $pr) {
    $from = trim((string)($pr['from'] ?? ''), '/');
    $to = trim((string)($pr['to'] ?? ''), '/');
    if ($from === '' || $to === '' || $from === $to) continue;
    if ($trimmed === $from || str_starts_with($trimmed, $from . '/')) {
      $rest = substr($trimmed, strlen($from));
      $loc = '/' . $to . ($rest !== '' ? $rest : '/');
      if ($query !== '') $loc .= '?' . $query;
      return ['location' => $loc, 'code' => 301];
    }
  }
  return null;
}

/** Sync # BEGIN FASTILIE ROUTES block in .htaccess (custom /shop rewrite + prefix 301 rules). */
function fi_routes_sync_htaccess(array $routes, array $prefixRedirects, string $root = FASTILIE_ROOT): bool {
  $syncFn = static function () use ($routes, $prefixRedirects, $root): bool {
  $htPath = rtrim($root, '/') . '/.htaccess';
  $existing = is_file($htPath) ? (string)@file_get_contents($htPath) : '';
  $cleaned = (string)preg_replace('/\r?\n?# BEGIN FASTILIE ROUTES.*?# END FASTILIE ROUTES\r?\n?/s', "\n", $existing);
  $cleaned = rtrim($cleaned) . "\n";

  $rules = [];
  $shopBase = (string)($routes['shop'] ?? 'shop');
  if ($shopBase !== 'shop') {
    $qShop = preg_quote($shopBase, '#');
    $rules[] = ' RewriteCond %{REQUEST_URI} ^/' . $qShop . '/?$';
    $rules[] = ' RewriteCond %{DOCUMENT_ROOT}/shop.html -f';
    $rules[] = ' RewriteRule ^' . $qShop . '/?$ /shop.html [L]';
    $rules[] = ' RewriteCond %{REQUEST_URI} ^/' . $qShop . '/?$';
    $rules[] = ' RewriteCond %{DOCUMENT_ROOT}/shop/index.html !-f';
    $rules[] = ' RewriteRule ^' . $qShop . '/?$ /shop/index.php [L]';
  }
  foreach ($prefixRedirects as $pr) {
    $from = trim((string)($pr['from'] ?? ''), '/');
    $to = trim((string)($pr['to'] ?? ''), '/');
    if ($from === '' || $to === '' || $from === $to) continue;
    $qFrom = preg_quote($from, '#');
    $rules[] = ' RewriteRule ^' . $qFrom . '/(.*)$ /' . $to . '/$1 [R=301,L]';
    $rules[] = ' RewriteRule ^' . $qFrom . '/?$ /' . $to . '/ [R=301,L]';
  }

  $final = $cleaned;
  if ($rules) {
    $block = "\n# BEGIN FASTILIE ROUTES\n<IfModule mod_rewrite.c>\n RewriteEngine On\n"
      . implode("\n", $rules)
      . "\n</IfModule>\n# END FASTILIE ROUTES\n";
    if (str_contains($cleaned, '# BEGIN FASTILIE REDIRECTS')) {
      $final = str_replace('# BEGIN FASTILIE REDIRECTS', ltrim($block) . "\n# BEGIN FASTILIE REDIRECTS", $cleaned);
    } else {
      $final = $cleaned . $block;
    }
  }
  $tmp = $htPath . '.' . bin2hex(random_bytes(4)) . '.tmp';
  if (@file_put_contents($tmp, $final, LOCK_EX) === false || !@rename($tmp, $htPath)) {
    @unlink($tmp);
    return false;
  }
  @chmod($htPath, 0644);
  return true;
  };
  if (function_exists('fi_with_lock')) {
    try { return (bool)fi_with_lock('htaccess', $syncFn, $root); } catch (Throwable) {}
  }
  return $syncFn();
}

/** Rewrite one internal path value (e.g. /blog -> /mag, /blog/post -> /mag/post). Never touches external URLs. */
function fi_routes_rewrite_href_value(string $href, array $changes): string {
  $trimmed = trim($href);
  if ($trimmed === '' || preg_match('#^(?:https?:|mailto:|tel:|javascript:|data:|//)#i', $trimmed)) {
    return $href;
  }
  foreach ($changes as $c) {
    $old = '/' . $c['old'];
    $new = '/' . $c['new'];
    if ($trimmed === $old) return $new;
    if (str_starts_with($trimmed, $old . '/') || str_starts_with($trimmed, $old . '?') || str_starts_with($trimmed, $old . '#')) {
      return $new . substr($trimmed, strlen($old));
    }
  }
  return $href;
}

/** Surgically rewrite <a href="..."> in live HTML files AND sync storage/content.json Visual Editor links. */
function fi_routes_rewrite_site_links(array $changes, string $root = FASTILIE_ROOT): array {
  $r = rtrim($root, '/');
  $htmlUpdated = 0;
  $contentUpdated = 0;

  // 1. Live root HTML files (never touch system dirs, JS, CSS, or external URLs)
  $files = function_exists('fi_site_discover_live_files') ? fi_site_discover_live_files($r) : [];
  foreach ($files as $rel) {
    $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
    if ($ext !== 'html' && $ext !== 'htm') continue;
    $abs = $r . '/' . $rel;
    if (!is_file($abs)) continue;
    $html = (string)@file_get_contents($abs);
    if ($html === '') continue;
    $changed = false;
    $newHtml = preg_replace_callback(
      '#(<a\b[^>]*?\bhref\s*=\s*)(["\'])([^"\']+)\2#i',
      static function (array $m) use ($changes, &$changed): string {
        $next = fi_routes_rewrite_href_value($m[3], $changes);
        if ($next !== $m[3]) {
          $changed = true;
          return $m[1] . $m[2] . $next . $m[2];
        }
        return $m[0];
      },
      $html
    );
    if ($changed && is_string($newHtml)) {
      $tmp = $abs . '.' . bin2hex(random_bytes(4)) . '.tmp';
      if (@file_put_contents($tmp, $newHtml, LOCK_EX) !== false && @rename($tmp, $abs)) {
        @chmod($abs, 0644);
        $htmlUpdated++;
      } else {
        @unlink($tmp);
      }
    }
  }

  // 2. Sync Visual Editor storage/content.json link entries so next VE save never reverts old prefix
  if (function_exists('fi_update_content') && is_file($r . '/storage/content.json')) {
    fi_update_content(static function (array $d) use ($changes, &$contentUpdated): array {
      $linkKeys = [];
      foreach (($d['mapping'] ?? []) as $idx => $m) {
        if (!is_array($m) || ($m['kind'] ?? '') !== 'link') continue;
        $k = (string)($m['key'] ?? '');
        if ($k !== '') $linkKeys[$k] = true;
        $origVal = (string)($m['value'] ?? '');
        $nextVal = fi_routes_rewrite_href_value($origVal, $changes);
        if ($nextVal !== $origVal) {
          $d['mapping'][$idx]['value'] = $nextVal;
          $contentUpdated++;
        }
      }
      foreach ($linkKeys as $k => $_) {
        if (!isset($d['content'][$k]) || !is_string($d['content'][$k])) continue;
        $origVal = $d['content'][$k];
        $nextVal = fi_routes_rewrite_href_value($origVal, $changes);
        if ($nextVal !== $origVal) {
          $d['content'][$k] = $nextVal;
          $contentUpdated++;
        }
      }
      return $d;
    }, $r);
  }

  return ['html_files' => $htmlUpdated, 've_links' => $contentUpdated];
}

/** Save & apply updated module route prefixes atomically with full anti-loop & orphan protection. */
function fi_routes_save(array $input, string $root = FASTILIE_ROOT): array {
  $r = rtrim($root, '/');
  $state = fi_routes_read_state($r);
  $old = $state['routes'];
  $labels = ['blog' => 'وبلاگ', 'shop' => 'فروشگاه', 'product' => 'صفحه محصول'];
  $new = $old;

  foreach (['blog', 'shop', 'product'] as $k) {
    if (!array_key_exists($k, $input)) continue;
    $v = fi_routes_validate_slug((string)$input[$k], $labels[$k]);
    if (empty($v['ok'])) return $v;
    $new[$k] = (string)$v['slug'];
  }

  if (count(array_unique(array_values($new))) < 3) {
    return ['ok' => false, 'error' => 'duplicate_slug', 'message' => 'نشانی وبلاگ، فروشگاه و محصول نمی‌توانند یکسان باشند.'];
  }

  $changes = [];
  foreach (['blog', 'shop', 'product'] as $k) {
    if ($old[$k] === $new[$k]) continue;
    // Refuse to clobber an existing non-Fastilie directory on disk for static dir routes
    if ($k === 'blog' || $k === 'product') {
      $dstDir = $r . '/' . $new[$k];
      if (file_exists($dstDir) && (!is_dir($dstDir) || !is_file($dstDir . '/.fastilie-generated'))) {
        return ['ok' => false, 'error' => 'path_collision', 'message' => "پوشه یا فایل «/{$new[$k]}» از قبل وجود دارد و متعلق به فستی‌لای نیست؛ برای حفظ فایل‌های شما تغییر متوقف شد."];
      }
    }
    $changes[$k] = ['key' => $k, 'old' => $old[$k], 'new' => $new[$k]];
  }

  if (!$changes) {
    return ['ok' => true, 'changed' => false, 'routes' => $new, 'message' => 'تغییری در ساختار آدرس‌ها ایجاد نشد.'];
  }

  // Update loop-free & chain-flattened prefix_redirects
  $prefixRedirects = [];
  foreach ($state['prefix_redirects'] as $pr) {
    if (!is_array($pr)) continue;
    $pf = trim((string)($pr['from'] ?? ''), '/');
    $pt = trim((string)($pr['to'] ?? ''), '/');
    if ($pf === '' || $pt === '') continue;
    // Flatten chains: if previous redirect pointed to an old prefix that just moved, retarget to new prefix
    foreach ($changes as $c) {
      if ($pt === $c['old']) $pt = $c['new'];
    }
    // Anti-loop: drop any rule whose source equals a newly active base or equals its own destination
    $isNowActive = in_array($pf, array_values($new), true);
    if ($isNowActive || $pf === $pt) continue;
    $prefixRedirects[$pf] = ['from' => $pf, 'to' => $pt, 'code' => 301];
  }
  foreach ($changes as $c) {
    if ($c['old'] !== $c['new']) {
      $prefixRedirects[$c['old']] = ['from' => $c['old'], 'to' => $c['new'], 'code' => 301];
    }
  }
  $prefixList = array_values($prefixRedirects);

  if (!fi_atomic_write_json(fi_routes_state_path($r), ['routes' => $new, 'prefix_redirects' => $prefixList], 0600)) {
    return ['ok' => false, 'error' => 'routes_write_failed', 'message' => 'ذخیره تنظیمات ساختار آدرس‌ها ناموفق بود.'];
  }

  // Remove old Fastilie-managed dirs safely (Trap #4) and rebuild static content at new base
  if (isset($changes['blog'])) {
    fi_routes_remove_generated_dir($r . '/' . $changes['blog']['old']);
    if (!function_exists('fi_blog_rebuild_static') && is_file($r . '/modules/blog/lib.php')) {
      require_once $r . '/modules/blog/lib.php';
    }
    if (function_exists('fi_blog_rebuild_static')) {
      fi_blog_rebuild_static($r);
    }
  }
  if (isset($changes['product']) || isset($changes['shop'])) {
    if (isset($changes['product'])) {
      fi_routes_remove_generated_dir($r . '/' . $changes['product']['old']);
    }
    if (function_exists('fi_shop_compile_all_products')) {
      fi_shop_compile_all_products($r);
    }
  }

  // Register loop-free 301 redirects in storage/seo.json & sync .htaccess
  if (function_exists('fi_seo_read') && function_exists('fi_seo_save_redirects')) {
    $seo = fi_seo_read($r);
    $curRedirs = is_array($seo['redirects'] ?? null) ? $seo['redirects'] : [];
    $nextRedirs = [];
    foreach ($curRedirs as $rd) {
      if (!is_array($rd)) continue;
      $rawFrom = (string)($rd['from'] ?? '');
      $rawTo = (string)($rd['to'] ?? '');
      $rf = trim($rawFrom, '/');
      $rt = trim($rawTo, '/');
      $updatedTo = $rawTo;
      foreach ($changes as $c) {
        if ($rt === $c['old']) {
          $updatedTo = $c['key'] === 'shop' ? ('/' . $c['new']) : ('/' . $c['new'] . '/');
          $rt = $c['new'];
        } elseif (str_starts_with($rt, $c['old'] . '/')) {
          $updatedTo = '/' . $c['new'] . substr($rt, strlen($c['old'])) . (str_ends_with($rawTo, '/') ? '/' : '');
          $rt = trim($updatedTo, '/');
        }
      }
      if (in_array($rf, array_values($new), true) || ($rf !== '' && $rf === $rt)) continue;
      $nextRedirs[] = ['from' => $rawFrom, 'to' => $updatedTo, 'code' => (int)($rd['code'] ?? 301)];
    }
    foreach ($changes as $c) {
      $toPath = $c['key'] === 'shop' ? ('/' . $c['new']) : ('/' . $c['new'] . '/');
      $nextRedirs[] = ['from' => '/' . $c['old'], 'to' => $toPath, 'code' => 301];
    }
    fi_seo_save_redirects($nextRedirs, $r);
  }
  fi_routes_sync_htaccess($new, $prefixList, $r);

  // Rewrite internal <a href> in live HTML + Visual Editor content.json (Trap #2)
  $rw = fi_routes_rewrite_site_links(array_values($changes), $r);

  // Rebuild sitemap.xml & robots.txt
  if (function_exists('fi_seo_build_sitemap')) {
    fi_seo_build_sitemap($r);
  }

  return [
    'ok' => true,
    'changed' => true,
    'routes' => $new,
    'html_files_updated' => (int)$rw['html_files'],
    've_links_updated' => (int)$rw['ve_links'],
    'redirects_added' => count($changes),
    'message' => 'ساختار آدرس‌ها ذخیره شد: ' . count($changes) . ' ریدایرکت ۳۰۱ ثبت، ' . (int)$rw['html_files'] . ' فایل HTML به‌روزرسانی و نقشه سایت بازسازی شد.',
  ];
}
