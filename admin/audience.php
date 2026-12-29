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

$unreadForms = 0;
if ($canForms && is_file(dirname(__DIR__) . '/modules/forms/forms-core.php')) {
  require_once dirname(__DIR__) . '/modules/forms/forms-core.php';
  foreach (fi_forms_list(FASTILIE_ROOT) as $fm) { $unreadForms += (int)($fm['unread'] ?? 0); }
}

$pendingReviews = 0;
if ($canReviews && is_file(dirname(__DIR__) . '/modules/reviews/reviews-core.php')) {
  require_once dirname(__DIR__) . '/modules/reviews/reviews-core.php';
  $rv = fi_reviews_list(['status' => 'pending'], false, FASTILIE_ROOT);
  $pendingReviews = count($rv['items'] ?? []);
}

$totalUsers = 0;
if ($canUsers && is_file(dirname(__DIR__) . '/modules/users/users-core.php')) {
  require_once dirname(__DIR__) . '/modules/users/users-core.php';
  if (function_exists('fi_users_index_read')) {
    $totalUsers = count(fi_users_index_read(FASTILIE_ROOT));
  }
}

$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

fi_admin_shell_start('مخاطبان و پیام‌ها', 'audience', [
  'subtitle' => 'صندوق یکپارچه پیام‌های فرم‌ها، دیدگاه‌های کاربران و لیست مشتریان سایت',
]);
?>
<div class="fi-page-wrap fi-page--narrow">
  <div class="fi-settings-single">
    <section class="fi-set-group" aria-label="مدیریت مخاطبان">
      <div class="fi-set-group-hd">
        <h2 class="fi-set-group-title">مخاطبان و ارتباط با مشتریان</h2>
        <span class="fi-set-group-sub">پیام‌ها، دیدگاه‌ها و حساب‌های کاربری</span>
      </div>
      <div class="fi-set-list">
        <?php if ($canForms): ?>
          <a class="fi-set-row" href="/modules/forms/admin.php">
            <span class="fi-set-ico" aria-hidden="true"><?= fi_icon('inbox', 16) ?></span>
            <span class="fi-set-meta">
              <strong>پیام‌های فرم‌ها</strong>
              <span>پیام‌های تماس با ما، درخواست مشاوره و فرم‌های ارسال‌شده از صفحات سایت</span>
            </span>
            <span class="fi-set-trail">
              <span class="fi-badge <?= $unreadForms > 0 ? 'fi-badge--warn' : 'fi-badge--ok' ?>"><?= $unreadForms > 0 ? ($unreadForms . ' خوانده‌نشده') : 'همه خوانده شده' ?></span>
              <span class="fi-set-arrow" aria-hidden="true">←</span>
            </span>
          </a>
        <?php endif; ?>

        <?php if ($canReviews): ?>
          <a class="fi-set-row" href="/modules/reviews/admin.php">
            <span class="fi-set-ico" aria-hidden="true"><?= fi_icon('star', 16) ?></span>
            <span class="fi-set-meta">
              <strong>دیدگاه‌ها و امتیازها</strong>
              <span>بررسی، تایید و پاسخ به دیدگاه‌های مشتریان در مقالات و محصولات</span>
            </span>
            <span class="fi-set-trail">
              <span class="fi-badge <?= $pendingReviews > 0 ? 'fi-badge--warn' : 'fi-badge--ok' ?>"><?= $pendingReviews > 0 ? ($pendingReviews . ' منتظر تایید') : 'بدون دیدگاه باز' ?></span>
              <span class="fi-set-arrow" aria-hidden="true">←</span>
            </span>
          </a>
        <?php endif; ?>

        <?php if ($canUsers): ?>
          <a class="fi-set-row" href="/modules/users/admin.php">
            <span class="fi-set-ico" aria-hidden="true"><?= fi_icon('users', 16) ?></span>
            <span class="fi-set-meta">
              <strong>کاربران و مشتریان</strong>
              <span>لیست حساب‌های کاربری ثبت‌نام‌شده و مدیریت دسترسی مشتریان</span>
            </span>
            <span class="fi-set-trail">
              <span class="fi-badge fi-badge--neutral"><?= number_format($totalUsers) ?> کاربر</span>
              <span class="fi-set-arrow" aria-hidden="true">←</span>
            </span>
          </a>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>
<?php fi_admin_shell_end(); ?>
