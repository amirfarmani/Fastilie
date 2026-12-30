<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';
require_once __DIR__ . '/layout.php';
fi_start_session();
if (!fi_logged_in()) { header('Location: /admin/'); exit; }

$modOn = static fn(string $slug): bool => !function_exists('fi_module_enabled') || fi_module_enabled($slug, FASTILIE_ROOT);
$canForms = $modOn('forms') && fi_admin_can('forms');
$canReviews = $modOn('reviews') && fi_admin_can('reviews');
$canUsers = $modOn('users') && fi_admin_can('users');

// Direct 1-click entry into the unified tabbed Audience inbox (eliminates extra hub click)
if ($canForms) {
  header('Location: /modules/forms/admin.php');
  exit;
}
if ($canReviews) {
  header('Location: /modules/reviews/admin.php');
  exit;
}
if ($canUsers) {
  if (is_file(dirname(__DIR__) . '/modules/users/users-core.php')) {
    require_once dirname(__DIR__) . '/modules/users/users-core.php';
    if (function_exists('fi_users_index_read')) {
      fi_users_index_read(FASTILIE_ROOT);
    }
  }
  header('Location: /modules/users/admin.php');
  exit;
}

fi_admin_shell_start('مخاطبان و پیام‌ها', 'audience', [
  'subtitle' => 'مدیریت پیام‌های فرم‌ها، دیدگاه‌های کاربران و مشتریان سایت',
]);
?>
<div class="fi-page-wrap fi-page--narrow">
  <div class="fi-card">
    <div class="fi-empty">
      <strong>هیچ بخشی از مخاطبان فعال نیست</strong>
      <p>برای مشاهده پیام‌های فرم، دیدگاه‌ها یا کاربران، حداقل یکی از این بخش‌ها را در تنظیمات فنی فعال کنید.</p>
      <a class="fi-btn fi-btn--primary fi-btn--sm" href="/admin/settings.php">رفتن به تنظیمات</a>
    </div>
  </div>
</div>
<?php fi_admin_shell_end(); ?>
