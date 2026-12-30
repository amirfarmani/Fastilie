<?php
declare(strict_types=1);

/**
 * Local AI Rebuild Prompt Generator for migrated Elementor pages & posts.
 * Zero AI API keys or external calls — builds a pixel-faithful Persian prompt
 * using design_tokens + layout_tree (with Schema v1.0 elementor_blocks fallback)
 * and already-rewritten local Fastilie media URLs.
 */

function fi_wpm_clean_block_string(string $val, array $urlMap): string {
  $val = str_replace("\0", '', $val);
  $val = (string)preg_replace('/<\?(php|=).*?\?>/is', '', $val);
  $val = (string)preg_replace('/<\?(php|=)/i', '', $val);
  $val = fi_wpm_rewrite_media_urls($val, $urlMap);
  if (preg_match('/<[^>]+>/', $val)) {
    $val = fi_wpm_sanitize_html($val);
  }
  $val = (string)preg_replace('/\b(javascript|vbscript|data)\s*:/i', '', $val);
  $val = (string)preg_replace('/\bon[a-z]+\s*=/i', '', $val);
  return $val;
}

function fi_wpm_rewrite_blocks_recursive(mixed $node, array $urlMap, int $depth = 0): mixed {
  if ($depth > 25) {
    return null;
  }
  if (is_string($node)) {
    return fi_wpm_clean_block_string($node, $urlMap);
  }
  if (is_array($node)) {
    $out = [];
    foreach ($node as $k => $v) {
      $cleanKey = is_string($k) ? preg_replace('/[\x00-\x1F\x7F]/', '', $k) : $k;
      $out[$cleanKey] = fi_wpm_rewrite_blocks_recursive($v, $urlMap, $depth + 1);
    }
    return $out;
  }
  if (is_int($node) || is_float($node) || is_bool($node) || $node === null) {
    return $node;
  }
  return fi_wpm_clean_block_string((string)$node, $urlMap);
}

function fi_wpm_elementor_file_key(string $slug): string {
  $clean = trim(str_replace(['\\', '..'], ['', ''], $slug), '/');
  $clean = str_replace('/', '__', $clean);
  $clean = (string)preg_replace('/[^a-zA-Z0-9_\-]/', '_', $clean);
  return $clean !== '' ? $clean : 'page';
}

function fi_wpm_save_design_tokens(array $tokens, string $root = FASTILIE_ROOT): string {
  $dir = fi_wpm_draft_pages_dir($root);
  $path = $dir . '/_design_tokens.json';
  $clean = fi_wpm_rewrite_blocks_recursive($tokens, []);
  fi_wpm_write_json($path, is_array($clean) ? $clean : []);
  return $path;
}

function fi_wpm_read_design_tokens(string $root = FASTILIE_ROOT): array {
  $path = fi_wpm_draft_pages_dir($root) . '/_design_tokens.json';
  if (!is_file($path)) {
    return [];
  }
  $data = json_decode((string)@file_get_contents($path), true);
  return is_array($data) ? $data : [];
}

function fi_wpm_save_elementor_record(array $record, string $root = FASTILIE_ROOT): string {
  $dir = fi_wpm_draft_pages_dir($root);
  $key = fi_wpm_elementor_file_key((string)($record['slug'] ?? 'page'));
  $path = $dir . '/' . $key . '.json';
  fi_wpm_write_json($path, $record);
  return $path;
}

function fi_wpm_read_elementor_page(string $slug, string $root = FASTILIE_ROOT): ?array {
  $dir = fi_wpm_draft_pages_dir($root);
  $key = fi_wpm_elementor_file_key($slug);
  $path = $dir . '/' . $key . '.json';
  if (!is_file($path)) {
    return null;
  }
  $data = json_decode((string)@file_get_contents($path), true);
  return is_array($data) ? $data : null;
}

function fi_wpm_list_elementor_pages(string $root = FASTILIE_ROOT): array {
  $dir = fi_wpm_draft_pages_dir($root);
  $files = glob($dir . '/*.json') ?: [];
  $items = [];
  foreach ($files as $f) {
    $data = json_decode((string)@file_get_contents($f), true);
    if (!is_array($data) || strtolower((string)($data['builder'] ?? '')) !== 'elementor') {
      continue;
    }
    $slug = (string)($data['slug'] ?? basename($f, '.json'));
    $hasTree = !empty($data['layout_tree']) && is_array($data['layout_tree']);
    $items[] = [
      'id' => (string)($data['wp_source_id'] ?? ''),
      'title' => (string)($data['title'] ?? $slug),
      'slug' => $slug,
      'source_url' => (string)($data['source_url'] ?? ''),
      'status' => (string)($data['status'] ?? 'draft'),
      'saved_at' => (string)($data['saved_at'] ?? ''),
      'blocks_count' => is_array($data['elementor_blocks'] ?? null) ? count($data['elementor_blocks']) : 0,
      'has_layout_tree' => $hasTree,
      'edit_url' => '/admin/site.php?tab=pages&slug=' . rawurlencode($slug),
    ];
  }
  usort($items, static fn(array $a, array $b): int => strcmp((string)$b['saved_at'], (string)$a['saved_at']));
  return $items;
}

function fi_wpm_encode_prompt_json(mixed $payload, string $fallback = '[]'): string {
  $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
  if ($json === false) {
    $json = $fallback;
  }
  return str_replace(['```', '</script', '<?php', '<?='], ['\u0060\u0060\u0060', '<\/script', '', ''], $json);
}

function fi_wpm_build_elementor_prompt(array $pageRec, string $siteName = '', ?array $designTokens = null): string {
  $title = trim(strip_tags(fi_wpm_clean_block_string((string)($pageRec['title'] ?? 'برگه بدون عنوان'), [])));
  $slug = trim((string)($pageRec['slug'] ?? ''));
  $sourceUrl = trim(fi_wpm_clean_block_string((string)($pageRec['source_url'] ?? ''), []));

  $rawTokens = ($designTokens !== null && $designTokens !== [])
    ? $designTokens
    : (is_array($pageRec['design_tokens'] ?? null) ? $pageRec['design_tokens'] : []);
  $cleanTokens = $rawTokens !== [] ? fi_wpm_rewrite_blocks_recursive($rawTokens, []) : [];

  $rawTree = is_array($pageRec['layout_tree'] ?? null) ? $pageRec['layout_tree'] : [];
  $hasTree = $rawTree !== [];
  $rawBlocks = is_array($pageRec['elementor_blocks'] ?? null) ? $pageRec['elementor_blocks'] : [];
  $cleanPayload = fi_wpm_rewrite_blocks_recursive($hasTree ? $rawTree : $rawBlocks, []);
  $payloadJson = fi_wpm_encode_prompt_json($cleanPayload, '[]');

  $lines = [
    'شما یک طراح ارشد رابط کاربری (UI/UX) و مهندس فرانت‌اند با دقت پیکسلی هستید.',
    'وظیفه شما بازسازی دقیق این برگه المنتور وردپرس به یک فایل HTML تمیز، واکنش‌گرا (Responsive)، معنایی (Semantic) و کاملاً راست‌چین فارسی (`lang="fa" dir="rtl"`) سازگار با سیستم مدیریت محتوای فستی‌لای (Fastilie) است.',
    '',
    '### قانون دو منبع حقیقت (Dual Source of Truth — بسیار مهم):',
    '1. **اسکرین‌شات(های) پیوست‌شده** را به‌عنوان مرجع دقیق بصری برای ریتم چیدمان، استایل کارت‌ها، سایه‌ها، سلسله‌مراتب بصری، ترازبندی و فاصله‌گذاری‌ها استفاده کنید.',
    '2. **داده‌های JSON زیر** را به‌عنوان منبع حقیقت قطعی و غیرقابل‌تغییر برای تمام کدهای رنگ Hex، تایپوگرافی، تعداد سکشن‌ها، درصد عرض ستون‌ها (`width_percent`)، متون دقیق فارسی، لینک‌ها و آدرس‌های محلی تصاویر مبنا قرار دهید.',
    '',
    '### قوانین ضدتنبلی و کامل‌بودن خروجی (Anti-Laziness Rules):',
    '1. حذف، ادغام یا خلاصه‌سازی هیچ سکشن، کارت، آیتم سوالات متداول (FAQ)، لیست یا دکمه‌ای از ساختار JSON اکیداً ممنوع است.',
    '2. تمام بخش‌ها باید دقیقاً به ترتیب `section_index` و با همان ساختار ستونی و درصدهای `width_percent` پیاده‌سازی شوند (بدون نوشتن کامنت‌هایی مثل «بقیه موارد مشابه» یا «...»).',
    '3. هیچ متن جایگزین فرضی (Lorem Ipsum) یا آدرس تصویر خارجی نسازید؛ دقیقاً از آدرس‌های بازنویسی‌شده محلی فستی‌لای (`/uploads/wp-import/...`) موجود در JSON استفاده کنید تا هیچ تصویر شکسته‌ای وجود نداشته باشد.',
    '',
    '### استاندارد کدنویسی تمیز فستی‌لای (Fastilie):',
    '1. خروجی فقط یک فایل HTML کامل، مستقل و آماده جایگذاری مستقیم در ویرایشگر برگه‌های فستی‌لای باشد (`<html lang="fa" dir="rtl">`).',
    '2. تمام استایل‌ها را به‌صورت CSS تمیز و محدودشده (`<style>`) داخل همین صفحه با breakpointهای استاندارد موبایل و تبلت بنویسید.',
    '3. هیچ کلاس یا اسکریپت المنتور (Elementor CSS/JS) و هیچ CDN خارجی (مثل Bootstrap، FontAwesome یا Google Fonts) استفاده نکنید.',
    '4. هیچ اسکریپت غیرضروری یا رویداد inline تولید نکنید؛ برای آکاردئون‌ها و سوالات متداول (FAQ) از تگ‌های استاندارد HTML (`<details>` و `<summary>`) استفاده کنید.',
    '',
    '### راهنمای ارسال اسکرین‌شات:',
    'همراه این پرامپت، اسکرین‌شات صفحه قبلی را نیز پیوست کنید (برای صفحات بلند مانند صفحه اصلی، اسکرین‌شات را در ۲ تا ۳ تکه بالا، وسط و پایین بفرستید تا جزئیات تار نشود).',
    '',
    '### مشخصات برگه:',
    '- عنوان برگه: ' . $title,
    '- نامک (Slug): /' . ltrim($slug, '/') . '/',
  ];
  if ($siteName !== '') {
    $lines[] = '- نام سایت: ' . trim(strip_tags($siteName));
  }
  if ($sourceUrl !== '') {
    $lines[] = '- نشانی قبلی در وردپرس: ' . $sourceUrl;
  }
  if (is_array($cleanTokens) && $cleanTokens !== []) {
    $lines[] = '';
    $lines[] = '### توکن‌های طراحی سایت (design_tokens JSON — رنگ‌ها، تایپوگرافی و هویت بصری):';
    $lines[] = '```json';
    $lines[] = fi_wpm_encode_prompt_json($cleanTokens, '{}');
    $lines[] = '```';
  }
  $lines[] = '';
  $lines[] = $hasTree
    ? '### درخت چیدمان دقیق برگه (layout_tree JSON با لینک تصاویر محلی فستی‌لای):'
    : '### ساختار و محتوای بلوک‌های المنتور (elementor_blocks JSON با لینک تصاویر محلی فستی‌لای):';
  $lines[] = '```json';
  $lines[] = $payloadJson;
  $lines[] = '```';

  return implode("\n", $lines) . "\n";
}
