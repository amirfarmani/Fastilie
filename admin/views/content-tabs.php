<?php
declare(strict_types=1);
/**
 * Shared top-level hairline tabs for Content section (کسب‌وکار ← محتوا):
 * مقالات و نوشته‌ها | دسته‌بندی‌ها و برچسب‌ها | مجموعه‌ها | بنرها و کمپین‌ها
 * Site Pages (برگه‌ها) live in their own top-level section under سایت و طراحی.
 */
if (!function_exists('fi_render_content_tabs')) {
  function fi_render_content_tabs(string $active): void {
    $root = defined('FASTILIE_ROOT') ? FASTILIE_ROOT : dirname(__DIR__, 2);
    $modOn = static fn(string $slug): bool => !function_exists('fi_module_enabled') || fi_module_enabled($slug, $root);
    $canBlog = $modOn('blog') && fi_admin_can('blog');
    $canCols = $modOn('collections') && fi_admin_can('content');
    $canCamp = $modOn('campaigns') && fi_admin_can('campaigns');
    $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $tabs = [];
    if ($canBlog) {
      $tabs[] = ['id' => 'posts', 'label' => 'مقاله‌ها و نوشته‌ها', 'href' => '/modules/blog/admin.php'];
      $tabs[] = ['id' => 'taxonomy', 'label' => 'دسته‌بندی‌ها و برچسب‌ها', 'href' => '/modules/blog/admin.php?tab=taxonomy'];
    }
    if ($canCols) {
      $tabs[] = ['id' => 'collections', 'label' => 'مجموعه‌ها', 'href' => '/modules/collections/admin.php'];
    }
    if ($canCamp) {
      $tabs[] = ['id' => 'campaigns', 'label' => 'بنرها و کمپین‌ها', 'href' => '/modules/campaigns/admin.php'];
    }
    if (count($tabs) < 2) return;

    echo '<nav class="fi-content-tabs" aria-label="بخش‌های محتوا">';
    foreach ($tabs as $t) {
      $isAct = ($t['id'] === $active);
      echo '<a class="fi-content-tab' . ($isAct ? ' active' : '') . '" href="' . $e($t['href']) . '"' . ($isAct ? ' aria-current="page"' : '') . '>' . $e($t['label']) . '</a>';
    }
    echo '</nav>' . "\n";
  }
}
