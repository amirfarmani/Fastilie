<?php
declare(strict_types=1);
/**
 * Shared 1-click top-level Audience tab bar (Forms | Reviews | Users).
 * Eliminates the extra intermediate hub click when navigating Audience.
 */
if (!function_exists('fi_render_audience_tabs')) {
  function fi_render_audience_tabs(string $active): void {
    $root = defined('FASTILIE_ROOT') ? FASTILIE_ROOT : dirname(__DIR__, 2);
    $modOn = static fn(string $slug): bool => !function_exists('fi_module_enabled') || fi_module_enabled($slug, $root);
    $canForms = $modOn('forms') && fi_admin_can('forms');
    $canReviews = $modOn('reviews') && fi_admin_can('reviews');
    $canUsers = $modOn('users') && fi_admin_can('users');

    $unreadForms = 0;
    if ($canForms && is_file($root . '/modules/forms/forms-core.php')) {
      require_once $root . '/modules/forms/forms-core.php';
      if (function_exists('fi_forms_list')) {
        foreach (fi_forms_list($root) as $fm) { $unreadForms += (int)($fm['unread'] ?? 0); }
      }
    }

    $pendingReviews = 0;
    if ($canReviews && is_file($root . '/modules/reviews/reviews-core.php')) {
      require_once $root . '/modules/reviews/reviews-core.php';
      if (function_exists('fi_reviews_list')) {
        $rv = fi_reviews_list(['status' => 'pending'], false, $root);
        $pendingReviews = count($rv['items'] ?? []);
      }
    }

    $totalUsers = 0;
    if ($canUsers && is_file($root . '/modules/users/users-core.php')) {
      require_once $root . '/modules/users/users-core.php';
      if (function_exists('fi_users_index_read')) {
        $totalUsers = count(fi_users_index_read($root));
      }
    }

    $tabs = [];
    if ($canForms) {
      $tabs[] = [
        'id' => 'forms',
        'label' => 'پیام‌های فرم‌ها',
        'href' => '/modules/forms/admin.php',
        'icon' => 'inbox',
        'badge' => $unreadForms > 0 ? (string)$unreadForms : '',
        'badge_cls' => 'fi-badge--warn',
      ];
    }
    if ($canReviews) {
      $tabs[] = [
        'id' => 'reviews',
        'label' => 'دیدگاه‌ها و امتیازها',
        'href' => '/modules/reviews/admin.php',
        'icon' => 'star',
        'badge' => $pendingReviews > 0 ? (string)$pendingReviews : '',
        'badge_cls' => 'fi-badge--warn',
      ];
    }
    if ($canUsers) {
      $tabs[] = [
        'id' => 'users',
        'label' => 'کاربران و مشتریان',
        'href' => '/modules/users/admin.php',
        'icon' => 'users',
        'badge' => $totalUsers > 0 ? number_format($totalUsers) : '',
        'badge_cls' => 'fi-badge--neutral',
      ];
    }

    if (count($tabs) < 2) return;
    $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo '<nav class="fi-aud-switcher" aria-label="بخش‌های مخاطبان">';
    foreach ($tabs as $t) {
      $isAct = ($t['id'] === $active);
      $cls = 'fi-aud-tab' . ($isAct ? ' active' : '');
      $aria = $isAct ? ' aria-current="page"' : '';
      echo '<a class="' . $cls . '" href="' . $e($t['href']) . '"' . $aria . '>';
      if (function_exists('fi_icon')) {
        echo fi_icon($t['icon'], 15);
      }
      echo '<span>' . $e($t['label']) . '</span>';
      if ($t['badge'] !== '') {
        echo '<span class="fi-badge ' . $e($t['badge_cls']) . '">' . $e($t['badge']) . '</span>';
      }
      echo '</a>';
    }
    echo '</nav>' . "\n";
  }
}
