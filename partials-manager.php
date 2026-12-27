<?php
declare(strict_types=1);

const FASTILIE_MAX_PARTIAL_BYTES = 256 * 1024; // 256 KB per partial
const FASTILIE_MAX_PARTIALS = 30;

function fi_partials_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/partials.json';
}

function fi_partials_normalize_slug(string $raw): ?string {
  $slug = strtolower(trim($raw));
  $slug = preg_replace('/[^a-z0-9_-]+/', '-', $slug) ?? '';
  $slug = trim($slug, '-_');
  if ($slug === '' || strlen($slug) > 48 || !preg_match('/^[a-z0-9][a-z0-9_-]{0,47}$/', $slug)) {
    return null;
  }
  return $slug;
}

function fi_partials_validate_html(string $html): ?string {
  if (strlen($html) > FASTILIE_MAX_PARTIAL_BYTES) {
    return 'حجم کد این بخش مشترک بیش از حد مجاز (۲۵۶ کیلوبایت) است.';
  }
  if (preg_match('/<\?(php|=)/i', $html)) {
    return 'کد اجرایی PHP در بخش مشترک مجاز نیست.';
  }
  if (preg_match('#<\s*(script|iframe|object|embed|meta|base)\b#i', $html)) {
    return 'تگ‌های <script>، <iframe>، <object>، <embed>، <meta> و <base> به دلایل امنیتی در بخش‌های مشترک مجاز نیستند.';
  }
  if (preg_match('/\bon[a-z]{2,20}\s*=/i', $html)) {
    return 'رویدادهای جاوااسکریپت خطی (مثل onclick یا onerror) در بخش مشترک مجاز نیستند.';
  }
  if (preg_match('/(?:href|src|action|xlink:href)\s*=\s*["\']?\s*javascript:/i', $html)) {
    return 'نشانی‌های javascript: در بخش مشترک مجاز نیستند.';
  }
  return null;
}

function fi_partials_read(string $root = FASTILIE_ROOT): array {
  $raw = @file_get_contents(fi_partials_path($root));
  if ($raw === false || $raw === '') {
    return ['partials' => []];
  }
  $d = json_decode($raw, true);
  if (!is_array($d) || !is_array($d['partials'] ?? null)) {
    return ['partials' => []];
  }
  return ['partials' => $d['partials']];
}

function fi_partials_public_map(string $root = FASTILIE_ROOT): array {
  $state = fi_partials_read($root);
  $map = [];
  foreach ($state['partials'] as $slug => $item) {
    if (is_array($item) && is_string($item['html'] ?? null)) {
      $map[(string)$slug] = $item['html'];
    }
  }
  return $map;
}

function fi_partials_write(array $data, string $root = FASTILIE_ROOT): bool {
  $path = fi_partials_path($root);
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

function fi_partials_save(string $rawSlug, string $html, string $title = '', string $root = FASTILIE_ROOT): array {
  $slug = fi_partials_normalize_slug($rawSlug);
  if ($slug === null) {
    return ['ok' => false, 'error' => 'invalid_slug', 'message' => 'شناسه بخش مشترک نامعتبر است (از حروف انگلیسی کوچک مانند header یا footer استفاده کنید).'];
  }
  if (trim($html) === '') {
    return ['ok' => false, 'error' => 'empty_html', 'message' => 'محتوای HTML بخش مشترک خالی است.'];
  }
  $err = fi_partials_validate_html($html);
  if ($err !== null) {
    return ['ok' => false, 'error' => 'unsafe_html', 'message' => $err];
  }

  return (array)fi_with_lock('partials_json', static function () use ($slug, $html, $title, $root): array {
    $state = fi_partials_read($root);
    if (!isset($state['partials'][$slug]) && count($state['partials']) >= FASTILIE_MAX_PARTIALS) {
      return ['ok' => false, 'error' => 'limit_reached', 'message' => 'حداکثر تعداد بخش‌های مشترک (۳۰ مورد) تکمیل شده است.'];
    }
    $resolvedTitle = trim($title) !== '' ? mb_substr(trim($title), 0, 100) : $slug;
    $item = [
      'slug' => $slug,
      'title' => $resolvedTitle,
      'html' => $html,
      'size' => strlen($html),
      'updated_at' => gmdate('c'),
    ];
    $state['partials'][$slug] = $item;
    if (!fi_partials_write($state, $root)) {
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره بخش مشترک ناموفق بود.'];
    }
    return ['ok' => true, 'partial' => $item, 'message' => 'بخش مشترک با موفقیت ذخیره و در همه صفحات اعمال شد.'];
  }, $root);
}

function fi_partials_delete(string $rawSlug, string $root = FASTILIE_ROOT): array {
  $slug = fi_partials_normalize_slug($rawSlug);
  if ($slug === null) {
    return ['ok' => false, 'error' => 'invalid_slug', 'message' => 'شناسه بخش مشترک نامعتبر است.'];
  }
  return (array)fi_with_lock('partials_json', static function () use ($slug, $root): array {
    $state = fi_partials_read($root);
    if (!isset($state['partials'][$slug])) {
      return ['ok' => false, 'error' => 'not_found', 'message' => 'بخش مشترک پیدا نشد.'];
    }
    unset($state['partials'][$slug]);
    if (!fi_partials_write($state, $root)) {
      return ['ok' => false, 'error' => 'write_failed', 'message' => 'حذف بخش مشترک ناموفق بود.'];
    }
    return ['ok' => true, 'message' => 'بخش مشترک حذف شد.'];
  }, $root);
}
