<?php
declare(strict_types=1);

/**
 * Unified Single-Layer Settings & System Tab Bar.
 */

if (!function_exists('fi_settings_hub_tabs')) {
  function fi_settings_hub_tabs(): array {
    $root = defined('FASTILIE_ROOT') ? FASTILIE_ROOT : dirname(__DIR__, 2);
    $role = (string)($_SESSION['fi_admin_role'] ?? (function_exists('fi_admin_role') ? fi_admin_role() : ''));
    $isOwner = ($role === 'owner');
    $can = static fn(string $perm): bool => $isOwner || (function_exists('fi_rbac_role_has_perm') ? fi_rbac_role_has_perm($role, $perm) : (!function_exists('fi_admin_can') || fi_admin_can($perm)));
    $modOn = static fn(string $slug): bool => !function_exists('fi_module_enabled') || fi_module_enabled($slug, $root);
    $all = [
      ['id' => 'general', 'icon' => 'sliders', 'label' => 'عمومی و هویت', 'href' => '/admin/settings.php', 'in_sys' => false, 'visible' => true],
      ['id' => 'rbac', 'icon' => 'shield', 'label' => 'تیم و دسترسی‌ها', 'href' => '/admin/system.php?tab=rbac', 'in_sys' => true, 'visible' => $isOwner],
      ['id' => 'db', 'icon' => 'database', 'label' => 'پایگاه داده و بکاپ', 'href' => '/admin/system.php?tab=db', 'in_sys' => true, 'visible' => $isOwner],
      ['id' => 'security', 'icon' => 'lock', 'label' => 'امنیت و 2FA', 'href' => '/admin/system.php?tab=security', 'in_sys' => true, 'visible' => $isOwner],
      ['id' => 'ops', 'icon' => 'activity', 'label' => 'تعمیرات و لاگ', 'href' => '/admin/system.php?tab=ops', 'in_sys' => true, 'visible' => $isOwner || $can('audit_view')],
      ['id' => 'updater', 'icon' => 'download', 'label' => 'به‌روزرسانی هسته', 'href' => '/admin/updater.php', 'in_sys' => false, 'visible' => $isOwner],
      ['id' => 'health', 'icon' => 'shield', 'label' => 'سلامت هاست', 'href' => '/admin/health.php', 'in_sys' => false, 'visible' => $isOwner],
      ['id' => 'wp-migrator', 'icon' => 'upload-cloud', 'label' => 'مهاجرت از وردپرس', 'href' => '/modules/wp-migrator/admin.php', 'in_sys' => false, 'visible' => $isOwner && $modOn('wp-migrator')],
    ];
    return array_values(array_filter($all, static fn(array $t): bool => !empty($t['visible'])));
  }
}

if (!function_exists('fi_settings_hub_nav')) {
  function fi_settings_hub_nav(string $activeTab, bool $inSystemPage = false): void {
    $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $tabs = fi_settings_hub_tabs();
    if (!$tabs) return;
    echo '<nav class="fi-tabs" data-fi-tabs="system" role="tablist" aria-label="تنظیمات و سیستم">' . "
";
    foreach ($tabs as $t) {
      $isActive = ($t['id'] === $activeTab);
      $cls = 'fi-tab' . ($isActive ? ' active' : '');
      $ico = function_exists('fi_icon') ? fi_icon((string)$t['icon'], 15) : '';
      if ($inSystemPage && !empty($t['in_sys'])) {
        echo '  <button type="button" class="' . $cls . '" data-fi-tab-target="' . $e($t['id']) . '" aria-selected="' . ($isActive ? 'true' : 'false') . '">' . $ico . '<span>' . $e($t['label']) . "</span></button>
";
      } else {
        echo '  <a class="' . $cls . '" href="' . $e($t['href']) . '"' . ($isActive ? ' aria-current="page"' : '') . '>' . $ico . '<span>' . $e($t['label']) . "</span></a>
";
      }
    }
    echo "</nav>
";
  }
}
