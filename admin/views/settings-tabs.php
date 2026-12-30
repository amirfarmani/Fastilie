<?php
declare(strict_types=1);
/**
 * Shared top-level hairline tabs for Settings & System section (تنظیمات و سیستم):
 * عمومی و هویت | ایمیل و پیامک | تیم و دسترسی‌ها | ابزارها و سیستم
 */
if (!function_exists('fi_render_settings_tabs')) {
  function fi_render_settings_tabs(string $active): void {
    $root = defined('FASTILIE_ROOT') ? FASTILIE_ROOT : dirname(__DIR__, 2);
    $modOn = static fn(string $slug): bool => !function_exists('fi_module_enabled') || fi_module_enabled($slug, $root);
    $isOwner = function_exists('fi_admin_role') && fi_admin_role() === 'owner';
    $canComms = $modOn('users') && fi_admin_can('users') && fi_admin_can('site');
    $canAudit = $isOwner || fi_admin_can('audit_view');
    $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $tabs = [
      ['id' => 'general', 'label' => 'عمومی و هویت', 'href' => '/admin/settings.php'],
    ];
    if ($canComms) {
      $tabs[] = ['id' => 'comms', 'label' => 'ایمیل و پیامک', 'href' => '/modules/users/admin.php?tab=recovery'];
    }
    if ($isOwner) {
      $tabs[] = ['id' => 'rbac', 'label' => 'تیم و دسترسی‌ها', 'href' => '/admin/system.php?tab=rbac'];
    }
    if ($canAudit) {
      $tabs[] = ['id' => 'system', 'label' => 'ابزارها و سیستم', 'href' => '/admin/system.php'];
    }
    if (count($tabs) < 2) return;

    echo '<nav class="fi-content-tabs" aria-label="بخش‌های تنظیمات و سیستم">';
    foreach ($tabs as $t) {
      $isAct = ($t['id'] === $active);
      echo '<a class="fi-content-tab' . ($isAct ? ' active' : '') . '" href="' . $e($t['href']) . '"' . ($isAct ? ' aria-current="page"' : '') . '>' . $e($t['label']) . '</a>';
    }
    echo '</nav>' . "\n";
  }
}
