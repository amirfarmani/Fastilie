<?php
declare(strict_types=1);

require_once __DIR__ . '/seo-redirects.php';

function fi_seo_state_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/seo.json';
}

function fi_seo_default_robots(string $baseUrl = ''): string {
  $lines = [
    'User-agent: *',
    'Allow: /',
    'Disallow: /admin/',
    'Disallow: /api/',
    'Disallow: /storage/',
    'Disallow: /config/',
  ];
  if ($baseUrl !== '') {
    $lines[] = 'Sitemap: ' . rtrim($baseUrl, '/') . '/sitemap.xml';
  }
  return implode("\n", $lines) . "\n";
}

function fi_seo_read(string $root = FASTILIE_ROOT): array {
  $raw = @file_get_contents(fi_seo_state_path($root));
  $d = ($raw !== false && $raw !== '') ? json_decode($raw, true) : null;
  if (!is_array($d)) {
    $d = [];
  }
  $baseUrl = rtrim(trim((string)($d['base_url'] ?? '')), '/');
  $robots = (string)($d['robots_txt'] ?? '');
  if ($robots === '') {
    $robots = fi_seo_default_robots($baseUrl);
  }
  return [
    'base_url' => $baseUrl,
    'robots_txt' => $robots,
    'pages' => is_array($d['pages'] ?? null) ? $d['pages'] : [],
    'redirects' => is_array($d['redirects'] ?? null) ? array_values($d['redirects']) : [],
    'sitemap_updated_at' => (string)($d['sitemap_updated_at'] ?? ''),
    'sitemap_count' => (int)($d['sitemap_count'] ?? 0),
  ];
}

function fi_seo_write(array $data, string $root = FASTILIE_ROOT): bool {
  $path = fi_seo_state_path($root);
  $dir = dirname($path);
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
    return false;
  }
  $tmp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
  $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
  if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false) {
    return false;
  }
  @chmod($tmp, 0600);
  if (!@rename($tmp, $path)) {
    @unlink($tmp);
    return false;
  }
  return true;
}

function fi_seo_clean_url(string $url): string {
  $u = trim($url);
  if ($u === '' || $u === '/') return '/';
  if (!str_starts_with($u, '/')) $u = '/' . $u;
  $u = (string)preg_replace('#/(?:index\.(?:html?|php))$#i', '/', $u);
  $u = (string)preg_replace('#\.html$#i', '', $u);
  if ($u !== '/' && str_ends_with($u, '/')) $u = rtrim($u, '/');
  return $u === '' ? '/' : $u;
}

function fi_seo_resolve_base_url(array $state): string {
  $baseUrl = trim((string)($state['base_url'] ?? ''));
  if ($baseUrl === '' && !empty($_SERVER['HTTP_HOST'])) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string)$_SERVER['HTTP_HOST']) ?: 'localhost';
    $baseUrl = $scheme . '://' . $host;
  }
  return rtrim($baseUrl, '/');
}


/**
 * Bake clean <link rel="canonical"> directly into public root *.html files (idempotent, atomic).
 * Preserves all {{...}} tokens and data-fi-* attributes untouched.
 */
function fi_seo_bake_canonical_html(string $root = FASTILIE_ROOT): int {
  $r = rtrim($root, '/');
  $state = fi_seo_read($r);
  $baseUrl = fi_seo_resolve_base_url($state);
  $pageSeoCheck = is_array($state['pages'] ?? null) ? $state['pages'] : [];
  if ($baseUrl === '' && empty($pageSeoCheck)) return 0;

  $pageSeo = is_array($state['pages'] ?? null) ? $state['pages'] : [];
  $updated = 0;

  foreach (fi_seo_discover_html_pages($r) as $hp) {
    $file = basename((string)($hp['file'] ?? ''));
    if ($file === '' || !preg_match('/^[a-zA-Z0-9._-]+\.html$/i', $file)) continue;
    $path = $r . '/' . $file;
    if (!is_file($path) || !is_writable($path)) continue;

    $cleanUrl = fi_seo_clean_url((string)($hp['url'] ?? '/'));
    $meta = $pageSeo[$cleanUrl] ?? $pageSeo['/' . $file] ?? [];
    $customCan = trim((string)($meta['canonical'] ?? ''));
    $canonical = ($customCan !== '' && function_exists('fi_valid_url') && fi_valid_url($customCan))
      ? $customCan
      : ($baseUrl !== '' ? ($baseUrl . ($cleanUrl === '/' ? '/' : $cleanUrl)) : '');

    $html = (string)@file_get_contents($path);
    if ($html === '' || stripos($html, '</head>') === false) continue;

    $next = $html;
    $pageTitle = trim((string)($meta['title'] ?? ''));
    if ($pageTitle !== '') {
      $titleTag = '<title>' . htmlspecialchars($pageTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</title>';
      if (preg_match('/<title\b[^>]*>.*?<\/title>/is', $next)) {
        $next = (string)preg_replace('/<title\b[^>]*>.*?<\/title>/is', $titleTag, $next, 1);
      } else {
        $next = (string)preg_replace('/(<\/head>)/i', "  " . $titleTag . "\n$1", $next, 1);
      }
    }
    $pageDesc = trim((string)($meta['description'] ?? ''));
    if ($pageDesc !== '') {
      $descTag = '<meta name="description" content="' . htmlspecialchars($pageDesc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
      $descRe1 = '/<meta\b[^>]*\bname\s*=\s*(["\'])description\1[^>]*>/i';
      if (preg_match($descRe1, $next)) {
        $next = (string)preg_replace($descRe1, $descTag, $next, 1);
      } else {
        $next = (string)preg_replace('/(<\/head>)/i', "  " . $descTag . "\n$1", $next, 1);
      }
    }
    if ($canonical !== '') {
      $tag = '<link rel="canonical" href="' . htmlspecialchars($canonical, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
      $canRe = '/<link\b[^>]*\brel\s*=\s*(["\'])canonical\1[^>]*>/i';
      if (preg_match($canRe, $next)) {
        $next = (string)preg_replace($canRe, $tag, $next, 1);
      } else {
        $next = (string)preg_replace('/(<\/head>)/i', "  " . $tag . "\n$1", $next, 1);
      }
    }
    if ($next === '' || $next === $html) continue;

    $tmp = $path . '.fi_can_' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $next, LOCK_EX) !== false) {
      @chmod($tmp, 0644);
      if (@rename($tmp, $path)) {
        $updated++;
      } else {
        @unlink($tmp);
      }
    }
  }
  return $updated;
}

function fi_seo_public_pages_map(string $root = FASTILIE_ROOT): array {
  $state = fi_seo_read($root);
  $rawPages = is_array($state['pages'] ?? null) ? $state['pages'] : [];
  $baseUrl = fi_seo_resolve_base_url($state);
  $out = [];

  foreach ($rawPages as $k => $meta) {
    if (!is_array($meta)) continue;
    $cleanKey = fi_seo_clean_url((string)$k);
    if (empty($meta['canonical']) && $baseUrl !== '') {
      $meta['canonical'] = $baseUrl . ($cleanKey === '/' ? '/' : $cleanKey);
    }
    $out[$cleanKey] = $meta;
  }

  foreach (fi_seo_discover_html_pages($root) as $hp) {
    $u = fi_seo_clean_url((string)($hp['url'] ?? '/'));
    if (!isset($out[$u])) {
      $out[$u] = $baseUrl !== '' ? ['canonical' => $baseUrl . ($u === '/' ? '/' : $u)] : [];
    } elseif (empty($out[$u]['canonical']) && $baseUrl !== '') {
      $out[$u]['canonical'] = $baseUrl . ($u === '/' ? '/' : $u);
    }
  }

  return $out;
}

/**
 * Discover public root *.html pages (uploaded/cloned static themes) and extract <title> & meta description.
 */
function fi_seo_discover_html_pages(string $root = FASTILIE_ROOT): array {
  $r = rtrim($root, '/');
  $files = glob($r . '/*.html') ?: [];
  if (!$files) return [];
  $skip = ['404.html', 'maintenance.html', 'product.html', 'post.html', 'offline.html'];
  $blogBase = function_exists('fi_route_base') ? fi_route_base('blog', $r) : 'blog';
  if (is_file($r . '/' . $blogBase . '/index.html') || is_file($r . '/blog/index.html')) {
    $skip[] = 'blog.html';
  }
  usort($files, static function (string $a, string $b): int {
    $ba = strtolower(basename($a));
    $bb = strtolower(basename($b));
    if ($ba === 'index.html') return -1;
    if ($bb === 'index.html') return 1;
    return strcmp($ba, $bb);
  });
  $out = [];
  foreach ($files as $fp) {
    $base = basename($fp);
    if (in_array(strtolower($base), $skip, true) || !is_file($fp)) continue;
    $url = fi_seo_clean_url(strtolower($base) === 'index.html' ? '/' : '/' . $base);
    $head = (string)@file_get_contents($fp, false, null, 0, 16384);
    $title = '';
    if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $head, $m)) {
      $title = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    $desc = '';
    if (preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)["\']/is', $head, $m)) {
      $desc = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    } elseif (preg_match('/<meta[^>]+content=["\']([^"\']*)["\'][^>]+name=["\']description["\']/is', $head, $m)) {
      $desc = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    $out[] = [
      'file' => $base,
      'url' => $url,
      'title' => mb_substr($title, 0, 160),
      'description' => mb_substr($desc, 0, 320),
      'mtime' => (int)@filemtime($fp) ?: time(),
    ];
  }
  return $out;
}

function fi_seo_build_sitemap(string $root = FASTILIE_ROOT): array {
  if (function_exists('fi_modules_boot')) {
    fi_modules_boot($root);
  }

  return (array)fi_with_lock('seo_json', static function () use ($root): array {
    $state = fi_seo_read($root);
    $baseUrl = $state['base_url'];
    if ($baseUrl === '') {
      $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
      $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
      $host = preg_replace('/[^a-zA-Z0-9.\-:]/', '', $host) ?: 'localhost';
      $baseUrl = $scheme . '://' . $host;
    }
    $baseUrl = rtrim($baseUrl, '/');

    $pageSeo = $state['pages'];
    $urls = [];

    // 1. Managed public pages
    $managed = fi_pages_read($root)['pages'];
    foreach ($managed as $pg) {
      if (!empty($pg['auth_required'])) continue; // Never expose private pages in sitemap
      $slug = (string)($pg['slug'] ?? '');
      $urlPath = fi_seo_clean_url((string)($pg['url'] ?? '/'));
      if (!empty($pageSeo[$urlPath]['noindex']) || !empty($pageSeo[$urlPath . '.html']['noindex'])) continue;
      $lastmod = substr((string)($pg['updated_at'] ?? gmdate('c')), 0, 10);
      $urls[$urlPath] = [
        'loc' => $baseUrl . $urlPath,
        'lastmod' => $lastmod,
        'priority' => $slug === '' ? '1.0' : '0.8',
      ];
    }

    // 1b. Discovered public static root *.html pages (uploaded/cloned themes)
    foreach (fi_seo_discover_html_pages($root) as $hp) {
      $u = fi_seo_clean_url((string)$hp['url']);
      if (isset($urls[$u]) || !empty($pageSeo[$u]['noindex']) || !empty($pageSeo['/' . $hp['file']]['noindex'])) continue;
      $urls[$u] = [
        'loc' => $baseUrl . $u,
        'lastmod' => gmdate('Y-m-d', (int)$hp['mtime']),
        'priority' => $u === '/' ? '1.0' : '0.8',
      ];
    }

    // 2. Module URLs via hooks.php filter (blog, shop, and any future modules)
    if (function_exists('fi_filter')) {
      $filtered = fi_filter('seo.sitemap_urls', $urls, [
        'root' => $root,
        'base_url' => $baseUrl,
        'page_seo' => $pageSeo,
      ]);
      if (is_array($filtered)) {
        $urls = $filtered;
      }
    }

    // Generate XML
    $xmlLines = [
      '<?xml version="1.0" encoding="UTF-8"?>',
      '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
    ];
    foreach ($urls as $u) {
      if (!is_array($u) || empty($u['loc'])) continue;
      $xmlLines[] = '  <url>';
      $xmlLines[] = '    <loc>' . htmlspecialchars((string)$u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>';
      $xmlLines[] = '    <lastmod>' . htmlspecialchars((string)($u['lastmod'] ?? gmdate('Y-m-d')), ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</lastmod>';
      $xmlLines[] = '    <priority>' . htmlspecialchars((string)($u['priority'] ?? '0.7'), ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</priority>';
      $xmlLines[] = '  </url>';
    }
    $xmlLines[] = '</urlset>';
    $xml = implode("\n", $xmlLines) . "\n";

    $sitemapPath = rtrim($root, '/') . '/sitemap.xml';
    $tmp = $sitemapPath . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $xml, LOCK_EX) === false || !@rename($tmp, $sitemapPath)) {
      @unlink($tmp);
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'نوشتن فایل sitemap.xml ناموفق بود.'];
    }
    @chmod($sitemapPath, 0644);

    // Also write robots.txt
    $robotsPath = rtrim($root, '/') . '/robots.txt';
    $robotsTxt = $state['robots_txt'] !== '' ? $state['robots_txt'] : fi_seo_default_robots($baseUrl);
    $rtmp = $robotsPath . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($rtmp, $robotsTxt, LOCK_EX) !== false && @rename($rtmp, $robotsPath)) {
      @chmod($robotsPath, 0644);
    } else {
      @unlink($rtmp);
    }

    $state['sitemap_updated_at'] = gmdate('c');
    $state['sitemap_count'] = count($urls);
    fi_seo_write($state, $root);

    return [
      'ok' => true,
      'count' => count($urls),
      'updated_at' => $state['sitemap_updated_at'],
      'message' => 'فایل‌های sitemap.xml و robots.txt با ' . count($urls) . ' نشانی به‌روزرسانی شدند.',
    ];
  }, $root);
}

function fi_seo_save_general(string $baseUrl, string $robotsTxt, string $root = FASTILIE_ROOT): array {
  $baseUrl = rtrim(trim($baseUrl), '/');
  if ($baseUrl !== '' && !fi_valid_url($baseUrl)) {
    return ['ok' => false, 'error' => 'invalid_base_url', 'message' => 'نشانی پایه سایت باید با https:// یا http:// شروع شود.'];
  }
  if (strlen($robotsTxt) > 16384 || preg_match('/<\?(php|=)/i', $robotsTxt)) {
    return ['ok' => false, 'error' => 'invalid_robots', 'message' => 'محتوای robots.txt نامعتبر است.'];
  }
  $saved = (bool)fi_with_lock('seo_json', static function () use ($baseUrl, $robotsTxt, $root): bool {
    $state = fi_seo_read($root);
    $state['base_url'] = $baseUrl;
    $state['robots_txt'] = trim($robotsTxt) !== '' ? rtrim($robotsTxt) . "\n" : fi_seo_default_robots($baseUrl);
    return fi_seo_write($state, $root);
  }, $root);
  if (!$saved) {
    return ['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره تنظیمات سئو ناموفق بود.'];
  }
  fi_seo_bake_canonical_html($root);
  return fi_seo_build_sitemap($root);
}

function fi_seo_save_page(string $pageUrl, array $input, string $root = FASTILIE_ROOT, bool $skipRebuild = false): array {
  $url = trim($pageUrl);
  if (str_contains($url, '%')) {
    $dec = rawurldecode($url);
    if (mb_check_encoding($dec, 'UTF-8')) $url = trim($dec);
  }
  if (
    $url === '' ||
    strlen($url) > 1000 ||
    !str_starts_with($url, '/') ||
    str_contains($url, '..') ||
    fi_seo_has_unsafe_chars($url) ||
    !preg_match('#^/[\p{L}\p{N}\x{200C}/_\-.]*$#u', $url)
  ) {
    return ['ok' => false, 'error' => 'invalid_page_url', 'message' => 'مسیر صفحه نامعتبر است.'];
  }
  $canonical = trim((string)($input['canonical'] ?? ''));
  if ($canonical !== '') {
    $encCan = fi_seo_encode_redirect_location($canonical);
    if (!fi_valid_url($encCan)) {
      return ['ok' => false, 'error' => 'invalid_canonical', 'message' => 'نشانی Canonical نامعتبر است.'];
    }
  }
  $ogImage = trim((string)($input['og_image'] ?? ''));
  if ($ogImage !== '' && !preg_match('#^(https?://|/)#i', $ogImage)) {
    return ['ok' => false, 'error' => 'invalid_og_image', 'message' => 'نشانی تصویر اشتراک‌گذاری نامعتبر است.'];
  }

  $meta = [
    'title' => mb_substr(trim((string)($input['title'] ?? '')), 0, 160),
    'description' => mb_substr(trim((string)($input['description'] ?? '')), 0, 320),
    'og_title' => mb_substr(trim((string)($input['og_title'] ?? '')), 0, 160),
    'og_description' => mb_substr(trim((string)($input['og_description'] ?? '')), 0, 320),
    'og_image' => mb_substr($ogImage, 0, 500),
    'canonical' => mb_substr($canonical, 0, 500),
    'noindex' => !empty($input['noindex']),
  ];

  $ok = (bool)fi_with_lock('seo_json', static function () use ($url, $meta, $root): bool {
    $state = fi_seo_read($root);
    $state['pages'][$url] = $meta;
    return fi_seo_write($state, $root);
  }, $root);

  if (!$ok) {
    return ['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره سئوی صفحه ناموفق بود.'];
  }
  if (!$skipRebuild) {
    fi_seo_bake_canonical_html($root);
    fi_seo_build_sitemap($root);
  }
  return ['ok' => true, 'page_seo' => $meta, 'message' => 'تنظیمات سئوی صفحه ذخیره شد.'];
}

function fi_seo_save_redirects(array $rawRedirects, string $root = FASTILIE_ROOT): array {
  $clean = [];
  $seen = [];
  foreach ($rawRedirects as $r) {
    if (!is_array($r)) continue;
    $from = fi_seo_normalize_redirect_from((string)($r['from'] ?? ''));
    $rawCode = (int)($r['code'] ?? 301);
    $code = in_array($rawCode, [301, 302, 410], true) ? $rawCode : 301;
    $to = $code === 410 ? '' : fi_seo_normalize_redirect_to((string)($r['to'] ?? ''));
    if ($from === null || ($code !== 410 && ($to === null || fi_seo_redirect_canonical_key($from) === fi_seo_redirect_canonical_key($to)))) {
      return ['ok' => false, 'error' => 'invalid_redirect', 'message' => 'یکی از قوانین ریدایرکت نامعتبر است (مبدأ باید با / شروع شود، فاقد کاراکتر خطرناک و خارج از مسیرهای سیستمی باشد).'];
    }
    $key = fi_seo_redirect_canonical_key($from);
    if (isset($seen[$key])) continue;
    $seen[$key] = true;
    $clean[] = ['from' => $from, 'to' => $to, 'code' => $code];
    if (count($clean) >= FASTILIE_MAX_REDIRECTS) break;
  }

  $loop = fi_seo_detect_redirect_loop($clean);
  if (!empty($loop['has_loop'])) {
    return [
      'ok' => false,
      'error' => 'redirect_loop',
      'message' => 'حلقه ریدایرکت شناسایی شد (' . (string)$loop['loop_from'] . '). لطفاً زنجیره ریدایرکت را اصلاح کنید.',
    ];
  }

  return (array)fi_with_lock('seo_json', static function () use ($clean, $root): array {
    $state = fi_seo_read($root);
    $state['redirects'] = $clean;
    if (!fi_seo_write($state, $root)) {
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره لیست ریدایرکت‌ها ناموفق بود.'];
    }
    if (!fi_seo_sync_htaccess_redirects($clean, $root)) {
      return ['ok' => false, 'error' => 'htaccess_write_failed', 'message' => 'اعمال ریدایرکت‌ها روی .htaccess ناموفق بود.'];
    }
    return ['ok' => true, 'count' => count($clean), 'message' => count($clean) . ' قانون ریدایرکت ذخیره و فعال شد.'];
  }, $root);
}

function fi_seo_sync_all_links(string $root = FASTILIE_ROOT): array {
  if (function_exists('fi_modules_boot')) {
    fi_modules_boot($root);
  }

  $publishedPosts = 0;
  $warnings = [];

  // 1. Emit seo.sync_all so blog and future modules rebuild static routes
  if (function_exists('fi_emit')) {
    $results = fi_emit('seo.sync_all', ['root' => $root]);
    foreach ($results as $res) {
      if (!is_array($res)) continue;
      if (isset($res['published_posts'])) {
        $publishedPosts += (int)$res['published_posts'];
      }
      if (!empty($res['error'])) {
        $warnings[] = 'خطای ماژول ' . (string)($res['module'] ?? 'unknown') . ': ' . (string)$res['error'];
      }
      if (!empty($res['skipped']) && is_array($res['skipped'])) {
        $warnings[] = count($res['skipped']) . ' اسلاگ نامعتبر در بازسازی نادیده گرفته شد.';
      }
    }
  }

  // 2. Normalize, deduplicate, and validate stored redirects (dropping invalid/loop rules safely)
  $activeRedirects = 0;
  $skippedRedirects = 0;
  fi_with_lock('seo_json', static function () use ($root, &$activeRedirects, &$skippedRedirects, &$warnings): void {
    $state = fi_seo_read($root);
    $clean = [];
    $seen = [];
    foreach ($state['redirects'] as $r) {
      if (!is_array($r)) { $skippedRedirects++; continue; }
      $from = fi_seo_normalize_redirect_from((string)($r['from'] ?? ''));
      $to = fi_seo_normalize_redirect_to((string)($r['to'] ?? ''));
      $code = ((int)($r['code'] ?? 301)) === 302 ? 302 : 301;
      if ($from === null || $to === null || fi_seo_redirect_canonical_key($from) === fi_seo_redirect_canonical_key($to)) {
        $skippedRedirects++;
        continue;
      }
      $key = fi_seo_redirect_canonical_key($from);
      if (isset($seen[$key])) {
        $skippedRedirects++;
        continue;
      }
      $candidate = $clean;
      $candidate[] = ['from' => $from, 'to' => $to, 'code' => $code];
      $loop = fi_seo_detect_redirect_loop($candidate);
      if (!empty($loop['has_loop'])) {
        $skippedRedirects++;
        $warnings[] = 'ریدایرکت دارای حلقه حذف شد: ' . $from;
        continue;
      }
      $seen[$key] = true;
      $clean[] = ['from' => $from, 'to' => $to, 'code' => $code];
      if (count($clean) >= FASTILIE_MAX_REDIRECTS) break;
    }
    $state['redirects'] = $clean;
    fi_seo_write($state, $root);
    fi_seo_sync_htaccess_redirects($clean, $root);
    $activeRedirects = count($clean);
  }, $root);

  // 3. Rebuild sitemap.xml & robots.txt collecting Core + HTML + module URLs
  $sm = fi_seo_build_sitemap($root);
  $sitemapUrls = !empty($sm['ok']) ? (int)($sm['count'] ?? 0) : 0;
  if (empty($sm['ok'])) {
    $warnings[] = (string)($sm['message'] ?? 'خطا در تولید sitemap.xml');
  }

  $msg = ($publishedPosts === 0 && $activeRedirects === 0)
    ? ('همگام‌سازی کامل شد: ' . $sitemapUrls . ' صفحه در sitemap.xml ثبت و robots.txt به‌روزرسانی شد (مقاله وبلاگ یا ریدایرکت ۳۰۱ ثبت نشده است).')
    : ('همگام‌سازی کامل شد: ' . $publishedPosts . ' مقاله منتشر، ' . $activeRedirects . ' ریدایرکت فعال و ' . $sitemapUrls . ' نشانی در sitemap.xml ثبت شد.');

  return [
    'ok' => !empty($sm['ok']),
    'published_posts' => $publishedPosts,
    'sitemap_urls' => $sitemapUrls,
    'active_redirects' => $activeRedirects,
    'skipped_redirects' => $skippedRedirects,
    'warnings' => $warnings,
    'message' => $msg,
  ];
}
