<?php
declare(strict_types=1);
/**
 * Shared top-level hairline tabs for Appearance & Theme section (سایت و طراحی ← ظاهر و قالب):
 * قالب و هدر/فوتر | فونت‌ها | ویترین فروشگاه | اتصال هوش مصنوعی
 */
if (!function_exists('fi_render_design_tabs')) {
  function fi_render_design_tabs(string $active): void {
    $root = defined('FASTILIE_ROOT') ? FASTILIE_ROOT : dirname(__DIR__, 2);
    $modOn = static fn(string $slug): bool => !function_exists('fi_module_enabled') || fi_module_enabled($slug, $root);
    $canSite = fi_admin_can('site');
    $canSettings = fi_admin_can('settings');
    $canShop = $modOn('shop') && (fi_admin_can('shop') || fi_admin_can('orders'));
    $canContent = fi_admin_can('content');
    $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $tabs = [];
    if ($canSite) {
      $tabs[] = ['id' => 'site', 'label' => 'قالب و نسخه‌ها', 'href' => '/admin/site.php'];
    }
    if ($canSettings) {
      $tabs[] = ['id' => 'fonts', 'label' => 'فونت‌ها', 'href' => '/admin/fonts.php'];
    }
    if ($canShop) {
      $tabs[] = ['id' => 'storefront', 'label' => 'ویترین فروشگاه', 'href' => '/modules/shop/admin.php?tab=storefront'];
    }
    if ($canContent || $canShop) {
      $tabs[] = ['id' => 'ai-sync', 'label' => 'اتصال هوش مصنوعی', 'href' => '/admin/ai-sync.php'];
    }
    if ($canSite) {
      $tabs[] = ['id' => 'integration', 'label' => 'مرکز طراح و پرامپت', 'href' => '/admin/site.php?tab=integration'];
    }
    if (count($tabs) < 2) return;

    echo '<nav class="fi-content-tabs" aria-label="بخش‌های ظاهر و قالب">';
    foreach ($tabs as $t) {
      $isAct = ($t['id'] === $active);
      echo '<a class="fi-content-tab' . ($isAct ? ' active' : '') . '" href="' . $e($t['href']) . '"' . ($isAct ? ' aria-current="page"' : '') . '>' . $e($t['label']) . '</a>';
    }
    echo '</nav>' . "\n";
  }
}
