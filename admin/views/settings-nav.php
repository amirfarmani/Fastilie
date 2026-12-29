<?php
declare(strict_types=1);

/**
 * Admin 2.0 Settings Back-Bar & Local System Sub-Nav.
 * Replaces the legacy 8-tab horizontal dumping ground with a calm back link to /admin/settings.php.
 */

if (!function_exists('fi_settings_hub_tabs')) {
  function fi_settings_hub_tabs(): array {
    $role = (string)($_SESSION['fi_admin_role'] ?? (function_exists('fi_admin_role') ? fi_admin_role() : ''));
    $isOwner = ($role === 'owner');
    $can = static fn(string $perm): bool => $isOwner || (function_exists('fi_rbac_role_has_perm') ? fi_rbac_role_has_perm($role, $perm) : (!function_exists('fi_admin_can') || fi_admin_can($perm)));
    $all = [
      ['id' => 'db', 'icon' => 'database', 'label' => 'دیتابیس و بکاپ', 'href' => '/admin/system.php?tab=db', 'in_sys' => true, 'visible' => $isOwner],
      ['id' => 'rbac', 'icon' => 'users', 'label' => 'مدیران', 'href' => '/admin/system.php?tab=rbac', 'in_sys' => true, 'visible' => $isOwner],
      ['id' => 'security', 'icon' => 'lock', 'label' => 'امنیت و 2FA', 'href' => '/admin/system.php?tab=security', 'in_sys' => true, 'visible' => $isOwner],
      ['id' => 'ops', 'icon' => 'activity', 'label' => 'تعمیرات و لاگ', 'href' => '/admin/system.php?tab=ops', 'in_sys' => true, 'visible' => $isOwner || $can('audit_view')],
    ];
    return array_values(array_filter($all, static fn(array $t): bool => !empty($t['visible'])));
  }
}

if (!function_exists('fi_settings_hub_nav')) {
  function fi_settings_hub_nav(string $activeTab, bool $inSystemPage = false): void {
    $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo '<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:14px">' . "\n";
    echo '  <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/settings.php">→ بازگشت به تنظیمات</a>' . "\n";
    if ($inSystemPage) {
      $tabs = fi_settings_hub_tabs();
      if ($tabs) {
        echo '  <nav class="fi-tabs" data-fi-tabs="system" role="tablist" aria-label="بخش‌های سیستم" style="margin:0">' . "\n";
        foreach ($tabs as $t) {
          $isActive = ($t['id'] === $activeTab);
          $cls = 'fi-tab' . ($isActive ? ' active' : '');
          $ico = function_exists('fi_icon') ? fi_icon((string)$t['icon'], 15) : '';
          echo '    <button type="button" class="' . $cls . '" data-fi-tab-target="' . $e($t['id']) . '" aria-selected="' . ($isActive ? 'true' : 'false') . '">' . $ico . '<span>' . $e($t['label']) . "</span></button>\n";
        }
        echo "  </nav>\n";
      }
    }
    echo "</div>\n";
  }
}