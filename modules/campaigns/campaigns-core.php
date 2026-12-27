<?php
declare(strict_types=1);

/**
 * Fastilie Banners, Sliders & Campaigns Core (Phase G)
 * - Works seamlessly on JSON, SQLite, and MySQL sites via atomic JSON storage
 * - Supports hero sliders, promo banners, top announcement bars, and campaign popups
 * - Desktop & mobile images, start/end schedule windows, click tracking, and strict XSS/URL guards
 */

const FASTILIE_CAMPAIGNS_MAX_ITEMS = 120;
const FASTILIE_CAMPAIGNS_KINDS = ['slider', 'banner', 'announcement', 'popup'];

function fi_campaigns_path(string $root = FASTILIE_ROOT): string {
  return rtrim($root, '/') . '/storage/modules/campaigns/items.json';
}

function fi_campaigns_safe_slot(string $raw): ?string {
  $s = strtolower(trim($raw));
  $s = preg_replace('/[^a-z0-9_-]+/', '-', $s) ?? '';
  $s = trim($s, '-_');
  if ($s === '' || strlen($s) > 48 || !preg_match('/^[a-z0-9][a-z0-9_-]{0,47}$/', $s)) {
    return null;
  }
  return $s;
}

/** Strictly allow only https://, http://, or single-slash relative paths (blocks javascript:, data:, //evil.com). */
function fi_campaigns_safe_url(string $raw): string {
  $v = trim($raw);
  if ($v === '' || strlen($v) > 500) return '';
  if (str_starts_with($v, '//')) return '';
  if (preg_match('#^(https?://|/)#i', $v) && !preg_match('/[\x00-\x1F\x7F]/', $v)) {
    return $v;
  }
  return '';
}

function fi_campaigns_safe_color(string $raw, string $fallback): string {
  $v = trim($raw);
  if (preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $v)) {
    return strtolower($v);
  }
  return $fallback;
}

function fi_campaigns_parse_ts(?string $raw): ?int {
  $s = trim((string)$raw);
  if ($s === '') return null;
  $ts = strtotime($s);
  return $ts === false ? null : $ts;
}

function fi_campaigns_is_active_now(array $item, ?int $nowTs = null): bool {
  if (empty($item['enabled'])) return false;
  $now = $nowTs ?? time();
  $start = fi_campaigns_parse_ts((string)($item['start_at'] ?? ''));
  if ($start !== null && $now < $start) return false;
  $end = fi_campaigns_parse_ts((string)($item['end_at'] ?? ''));
  if ($end !== null && $now > $end) return false;
  return true;
}

function fi_campaigns_schedule_state(array $item, ?int $nowTs = null): string {
  if (empty($item['enabled'])) return 'disabled';
  $now = $nowTs ?? time();
  $start = fi_campaigns_parse_ts((string)($item['start_at'] ?? ''));
  if ($start !== null && $now < $start) return 'scheduled';
  $end = fi_campaigns_parse_ts((string)($item['end_at'] ?? ''));
  if ($end !== null && $now > $end) return 'expired';
  return 'active';
}

function fi_campaigns_read_all(string $root = FASTILIE_ROOT): array {
  if (function_exists('fi_repo_list')) {
    return fi_repo_list('campaigns', [], $root, fi_campaigns_path($root));
  }
  $path = fi_campaigns_path($root);
  $raw = @file_get_contents($path);
  if (!is_string($raw) || $raw === '') return [];
  $dec = json_decode($raw, true);
  return is_array($dec) ? array_values($dec) : [];
}

function fi_campaigns_write_all(array $items, string $root = FASTILIE_ROOT): bool {
  if (function_exists('fi_repo_replace_all')) {
    return fi_repo_replace_all('campaigns', $items, $root, fi_campaigns_path($root), 'id');
  }
  $path = fi_campaigns_path($root);
  $dir = dirname($path);
  if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
    return false;
  }
  $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
  $json = json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
  if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false || !@rename($tmp, $path)) {
    @unlink($tmp);
    return false;
  }
  @chmod($path, 0600);
  return true;
}

function fi_campaigns_list(?string $placement = null, bool $activeOnly = false, ?int $nowTs = null, string $root = FASTILIE_ROOT): array {
  $all = fi_campaigns_read_all($root);
  $slotFilter = ($placement !== null && trim($placement) !== '') ? fi_campaigns_safe_slot($placement) : null;
  $out = [];
  foreach ($all as $it) {
    if (!is_array($it)) continue;
    if ($slotFilter !== null && (string)($it['placement'] ?? '') !== $slotFilter) continue;
    if ($activeOnly && !fi_campaigns_is_active_now($it, $nowTs)) continue;
    $it['schedule_state'] = fi_campaigns_schedule_state($it, $nowTs);
    $out[] = $it;
  }
  usort($out, static function (array $a, array $b): int {
    $cmp = ((int)($a['sort_order'] ?? 0)) <=> ((int)($b['sort_order'] ?? 0));
    if ($cmp !== 0) return $cmp;
    return strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
  });
  return $out;
}

function fi_campaigns_save(array $in, string $root = FASTILIE_ROOT): array {
  $title = mb_substr(trim((string)($in['title'] ?? '')), 0, 160);
  if ($title === '') {
    return ['ok' => false, 'error' => 'title_required', 'message' => 'عنوان بنر یا کمپین الزامی است.'];
  }
  $kind = strtolower(trim((string)($in['kind'] ?? 'banner')));
  if (!in_array($kind, FASTILIE_CAMPAIGNS_KINDS, true)) $kind = 'banner';

  $defaultSlot = match ($kind) {
    'slider' => 'hero-slider',
    'announcement' => 'announcement-bar',
    'popup' => 'campaign-popup',
    default => 'promo-banner',
  };
  $placement = fi_campaigns_safe_slot((string)($in['placement'] ?? '')) ?? $defaultSlot;

  $ctaUrlRaw = trim((string)($in['cta_url'] ?? ''));
  $ctaUrl = fi_campaigns_safe_url($ctaUrlRaw);
  if ($ctaUrlRaw !== '' && $ctaUrl === '') {
    return ['ok' => false, 'error' => 'invalid_url', 'message' => 'لینک دکمه نامعتبر است (فقط آدرس https/http یا مسیر نسبی / مجاز است).'];
  }

  $imgDesktopRaw = trim((string)($in['image_desktop'] ?? ''));
  $imgDesktop = fi_campaigns_safe_url($imgDesktopRaw);
  if ($imgDesktopRaw !== '' && $imgDesktop === '') {
    return ['ok' => false, 'error' => 'invalid_image_desktop', 'message' => 'آدرس تصویر دسکتاپ نامعتبر است.'];
  }

  $imgMobileRaw = trim((string)($in['image_mobile'] ?? ''));
  $imgMobile = fi_campaigns_safe_url($imgMobileRaw);
  if ($imgMobileRaw !== '' && $imgMobile === '') {
    return ['ok' => false, 'error' => 'invalid_image_mobile', 'message' => 'آدرس تصویر موبایل نامعتبر است.'];
  }

  $startAt = trim((string)($in['start_at'] ?? ''));
  $endAt = trim((string)($in['end_at'] ?? ''));
  if ($startAt !== '' && fi_campaigns_parse_ts($startAt) === null) {
    return ['ok' => false, 'error' => 'invalid_start_at', 'message' => 'فرمت تاریخ شروع معتبر نیست.'];
  }
  if ($endAt !== '' && fi_campaigns_parse_ts($endAt) === null) {
    return ['ok' => false, 'error' => 'invalid_end_at', 'message' => 'فرمت تاریخ پایان معتبر نیست.'];
  }
  if ($startAt !== '' && $endAt !== '' && fi_campaigns_parse_ts($endAt) < fi_campaigns_parse_ts($startAt)) {
    return ['ok' => false, 'error' => 'invalid_schedule_range', 'message' => 'تاریخ پایان نمی‌تواند پیش از تاریخ شروع باشد.'];
  }

  $all = fi_campaigns_read_all($root);
  $id = trim((string)($in['id'] ?? ''));
  $now = gmdate('c');
  $foundIdx = null;
  if ($id !== '') {
    foreach ($all as $idx => $ex) {
      if ((string)($ex['id'] ?? '') === $id) {
        $foundIdx = $idx;
        break;
      }
    }
  }
  if ($foundIdx === null && count($all) >= FASTILIE_CAMPAIGNS_MAX_ITEMS) {
    return ['ok' => false, 'error' => 'limit_reached', 'message' => 'حداکثر تعداد مجاز بنرها و کمپین‌ها تکمیل شده است.'];
  }

  $prev = $foundIdx !== null ? $all[$foundIdx] : null;
  $record = [
    'id' => $prev ? (string)$prev['id'] : ('cmp_' . bin2hex(random_bytes(6))),
    'placement' => $placement,
    'kind' => $kind,
    'title' => $title,
    'subtitle' => mb_substr(trim((string)($in['subtitle'] ?? '')), 0, 280),
    'badge' => mb_substr(trim((string)($in['badge'] ?? '')), 0, 64),
    'cta_text' => mb_substr(trim((string)($in['cta_text'] ?? '')), 0, 64),
    'cta_url' => $ctaUrl,
    'image_desktop' => $imgDesktop,
    'image_mobile' => $imgMobile,
    'bg_color' => fi_campaigns_safe_color((string)($in['bg_color'] ?? ''), '#7654e8'),
    'text_color' => fi_campaigns_safe_color((string)($in['text_color'] ?? ''), '#ffffff'),
    'start_at' => $startAt,
    'end_at' => $endAt,
    'sort_order' => (int)($in['sort_order'] ?? 0),
    'enabled' => array_key_exists('enabled', $in) ? (bool)$in['enabled'] : true,
    'clicks' => (int)($prev['clicks'] ?? 0),
    'created_at' => (string)($prev['created_at'] ?? $now),
    'updated_at' => $now,
  ];

  if ($foundIdx !== null) {
    $all[$foundIdx] = $record;
  } else {
    $all[] = $record;
  }

  if (!fi_campaigns_write_all($all, $root)) {
    return ['ok' => false, 'error' => 'write_failed', 'message' => 'ذخیره کمپین ناموفق بود.'];
  }
  if (function_exists('fi_audit_log')) {
    fi_audit_log('campaign_saved', $record['id'], ['placement' => $placement, 'kind' => $kind], $root);
  }
  return ['ok' => true, 'item' => $record, 'message' => 'بنر / کمپین با موفقیت ذخیره شد.'];
}

function fi_campaigns_delete(string $id, string $root = FASTILIE_ROOT): array {
  $id = trim($id);
  if ($id === '') return ['ok' => false, 'error' => 'invalid_id'];
  $all = fi_campaigns_read_all($root);
  $next = array_values(array_filter($all, static fn($it) => (string)($it['id'] ?? '') !== $id));
  if (count($next) === count($all)) {
    return ['ok' => false, 'error' => 'not_found', 'message' => 'بنر مورد نظر پیدا نشد.'];
  }
  fi_campaigns_write_all($next, $root);
  if (function_exists('fi_audit_log')) {
    fi_audit_log('campaign_deleted', $id, [], $root);
  }
  return ['ok' => true, 'message' => 'بنر / کمپین حذف شد.'];
}

function fi_campaigns_record_click(string $id, string $root = FASTILIE_ROOT): array {
  $id = trim($id);
  if (!preg_match('/^cmp_[a-f0-9]{8,24}$/', $id)) {
    return ['ok' => false, 'error' => 'invalid_id'];
  }
  $lockPath = rtrim($root, '/') . '/storage/modules/campaigns/items.lock';
  $run = static function () use ($id, $root): array {
    $all = fi_campaigns_read_all($root);
    $clicks = null;
    foreach ($all as &$it) {
      if ((string)($it['id'] ?? '') === $id) {
        $it['clicks'] = (int)($it['clicks'] ?? 0) + 1;
        $clicks = $it['clicks'];
        break;
      }
    }
    unset($it);
    if ($clicks === null) {
      return ['ok' => false, 'error' => 'not_found'];
    }
    fi_campaigns_write_all($all, $root);
    return ['ok' => true, 'clicks' => $clicks];
  };
  return function_exists('fi_with_lock') ? (array)fi_with_lock($lockPath, $run) : $run();
}

/** Scan live HTML/shop template files for explicit data-fi-banner="..." slots. */
function fi_campaigns_detect_template_slots(string $root = FASTILIE_ROOT): array {
  $slots = [];
  $files = array_merge(
    glob(rtrim($root, '/') . '/*.html') ?: [],
    glob(rtrim($root, '/') . '/*.htm') ?: [],
    glob(rtrim($root, '/') . '/shop/*.html') ?: []
  );
  foreach ($files as $f) {
    if (!is_file($f) || filesize($f) > 2 * 1024 * 1024) continue;
    $html = (string)@file_get_contents($f);
    if (preg_match_all('/data-fi-banner\s*=\s*["\']([a-zA-Z0-9_-]{1,64})["\']/i', $html, $m)) {
      foreach ($m[1] as $slot) {
        $slots[strtolower($slot)] = basename($f);
      }
    }
  }
  return $slots;
}
