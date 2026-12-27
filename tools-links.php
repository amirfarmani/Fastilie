<?php
declare(strict_types=1);

/**
 * Centralized external download links for Fastilie migration & build tools.
 * Any empty URL ("") automatically renders as a disabled button with a "به‌زودی" badge (zero 404 links).
 */

if (!function_exists('fi_tools_links')) {
  function fi_tools_links(string $root = FASTILIE_ROOT): array {
    $defaults = [
      'wp_migrator_plugin' => [
        'label' => 'دانلود افزونه وردپرس فستی‌لای (fastilie-migrator.zip)',
        'short' => 'افزونه وردپرس فستی‌لای',
        'url' => 'https://productito.ir/fastilie-tools',
      ],
      'site_cloner' => [
        'label' => 'دانلود کلون‌ساز فستی‌لای (نسخه ویندوز / Node.js)',
        'short' => 'کلون‌ساز فستی‌لای',
        'url' => 'https://productito.ir/fastilie-tools',
      ],
      'chrome_extension' => [
        'label' => 'اکستنشن کروم فستی‌لای (سریع و بدون نصب، مناسب کلودفلر)',
        'short' => 'اکستنشن کروم فستی‌لای',
        'url' => 'https://productito.ir/fastilie-tools',
      ],
    ];

    $overridePath = rtrim($root, '/') . '/storage/tools-links.json';
    if (is_file($overridePath)) {
      $raw = json_decode((string)@file_get_contents($overridePath), true);
      if (is_array($raw)) {
        foreach ($defaults as $k => $meta) {
          if (isset($raw[$k]) && is_string($raw[$k])) {
            $defaults[$k]['url'] = trim($raw[$k]);
          } elseif (is_array($raw[$k] ?? null) && isset($raw[$k]['url']) && is_string($raw[$k]['url'])) {
            $defaults[$k]['url'] = trim($raw[$k]['url']);
          }
        }
      }
    }

    return $defaults;
  }
}

if (!function_exists('fi_tools_render_button')) {
  function fi_tools_render_button(string $key, string $btnClass = 'fi-btn fi-btn--secondary', string $root = FASTILIE_ROOT): string {
    $links = fi_tools_links($root);
    $item = $links[$key] ?? null;
    if (!is_array($item)) return '';
    $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $label = (string)($item['label'] ?? $key);
    $url = trim((string)($item['url'] ?? ''));

    if ($url !== '' && preg_match('#^https?://#i', $url)) {
      return '<a class="' . $e($btnClass) . '" href="' . $e($url) . '" target="_blank" rel="noopener noreferrer">' . $e($label) . ' ↗</a>';
    }
    return '<button type="button" class="' . $e($btnClass) . '" disabled aria-disabled="true" data-tool-pending="' . $e($key) . '">'
      . $e($label)
      . ' <span class="fi-badge fi-badge--neutral">به‌زودی</span></button>';
  }
}
