<?php
declare(strict_types=1);

/**
 * Unified RBAC-Safe Settings Hub Navigation (with SVG icons & clean wrapping).
 */

if (!function_exists('fi_settings_hub_tabs')) {
  function fi_settings_hub_tabs(): array {
    $role = (string)($_SESSION['fi_admin_role'] ?? (function_exists('fi_admin_role') ? fi_admin_role() : ''));
    $isOwner = ($role === 'owner');
    $can = static fn(string $perm): bool => $isOwner || (function_exists('fi_rbac_role_has_perm') ? fi_rbac_role_has_perm($role, $perm) : (!function_exists('fi_admin_can') || fi_admin_can($perm)));
    $all = [
      ['id' => 'fonts', 'group' => 'basic', 'icon' => 'type', 'label' => 'فونت‌ها', 'href' => '/admin/fonts.php', 'in_sys' => false, 'visible' => $can('settings')],
      ['id' => 'updater', 'group' => 'basic', 'icon' => 'refresh-cw', 'label' => 'بروزرسانی', 'href' => '/admin/updater.php', 'in_sys' => false, 'visible' => $isOwner],
      ['id' => 'db', 'group' => 'adv', 'icon' => 'database', 'label' => 'دیتابیس و بکاپ', 'href' => '/admin/system.php?tab=db', 'in_sys' => true, 'visible' => $isOwner],
      ['id' => 'rbac', 'group' => 'adv', 'icon' => 'users', 'label' => 'مدیران', 'href' => '/admin/system.php?tab=rbac', 'in_sys' => true, 'visible' => $isOwner],
      ['id' => 'security', 'group' => 'adv', 'icon' => 'lock', 'label' => 'امنیت و 2FA', 'href' => '/admin/system.php?tab=security', 'in_sys' => true, 'visible' => $isOwner],
      ['id' => 'ops', 'group' => 'adv', 'icon' => 'activity', 'label' => 'تعمیرات و لاگ', 'href' => '/admin/system.php?tab=ops', 'in_sys' => true, 'visible' => $isOwner || $can('audit_view')],
      ['id' => 'health', 'group' => 'adv', 'icon' => 'shield', 'label' => 'سلامت هاست', 'href' => '/admin/health.php', 'in_sys' => false, 'visible' => $can('settings')],
      ['id' => 'wp-migrator', 'group' => 'adv', 'icon' => 'download-cloud', 'label' => 'مهاجرت وردپرس', 'href' => '/modules/wp-migrator/admin.php', 'in_sys' => false, 'visible' => $can('settings') && (!function_exists('fi_module_enabled') || fi_module_enabled('wp-migrator', FASTILIE_ROOT))],
    ];
    return array_values(array_filter($all, static fn(array $t): bool => !empty($t['visible'])));
  }
}

if (!function_exists('fi_settings_hub_nav')) {
  function fi_settings_hub_nav(string $activeTab, bool $inSystemPage = false): void {
    $tabs = fi_settings_hub_tabs();
    if (!$tabs) return;
    $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $attrs = $inSystemPage ? ' data-fi-tabs="system"' : '';
    echo '<nav class="fi-tabs fi-settings-hub-nav"' . $attrs . ' role="tablist" aria-label="بخش‌های تنظیمات">' . "\n";
    $prevGroup = '';
    foreach ($tabs as $t) {
      $grp = (string)($t['group'] ?? 'basic');
      if ($prevGroup !== $grp) {
        if ($prevGroup !== '') {
          echo '  <span class="fi-tab-sep" aria-hidden="true" style="width:1px;height:20px;background:var(--fi-border-strong);margin:0 6px;align-self:center"></span>' . "\n";
        }
        $gLbl = ($grp === 'basic') ? 'پایه:' : 'فنی و نگهداری:';
        echo '  <span class="fi-tab-group-lbl">' . $gLbl . "</span>\n";
      }
      $prevGroup = $grp;
      $isActive = ($t['id'] === $activeTab);
      $cls = 'fi-tab' . ($isActive ? ' active' : '');
      $ico = function_exists('fi_icon') ? fi_icon((string)$t['icon'], 15) : '';
      if ($inSystemPage && !empty($t['in_sys'])) {
        echo '  <button type="button" class="' . $cls . '" data-fi-tab-target="' . $e($t['id']) . '" aria-selected="' . ($isActive ? 'true' : 'false') . '">' . $ico . '<span>' . $e($t['label']) . "</span></button>\n";
      } else {
        echo '  <a class="' . $cls . '" href="' . $e($t['href']) . '"' . ($isActive ? ' aria-current="page"' : '') . '>' . $ico . '<span>' . $e($t['label']) . "</span></a>\n";
      }
    }
    echo "</nav>\n";
  }
}