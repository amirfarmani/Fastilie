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

fi_admin_shell_start('مخاطبان و پیام‌ها', 'audience', [
  'subtitle' => 'صندوق یکپارچه پیام‌های فرم‌ها، دیدگاه‌های کاربران و لیست مشتریان سایت',
]);
?>
<main class="fi-page-wrap">
  <section style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px">
    <?php if ($canForms): ?>
      <div class="fi-card" style="display:flex;flex-direction:column;justify-content:space-between;gap:14px">
        <div>
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px">
            <strong style="font-size:16px;display:flex;align-items:center;gap:8px"><?= fi_icon('inbox', 18) ?><span>پیام‌های فرم‌ها</span></strong>
            <span class="fi-badge <?= $unreadForms > 0 ? 'fi-badge--warn' : 'fi-badge--ok' ?>"><?= $unreadForms > 0 ? ($unreadForms . ' خوانده‌نشده') : 'همه خوانده شده' ?></span>
          </div>
          <p style="margin:0;font-size:13px;color:var(--fi-muted);line-height:1.7">پیام‌های تماس با ما، درخواست مشاوره و فرم‌های ارسال‌شده از صفحات سایت.</p>
        </div>
        <div><a class="fi-btn fi-btn--primary fi-btn--sm" href="/modules/forms/admin.php">باز کردن صندوق پیام‌ها</a></div>
      </div>
    <?php endif; ?>

    <?php if ($canReviews): ?>
      <div class="fi-card" style="display:flex;flex-direction:column;justify-content:space-between;gap:14px">
        <div>
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px">
            <strong style="font-size:16px;display:flex;align-items:center;gap:8px"><?= fi_icon('star', 18) ?><span>دیدگاه‌ها و امتیازها</span></strong>
            <span class="fi-badge <?= $pendingReviews > 0 ? 'fi-badge--warn' : 'fi-badge--ok' ?>"><?= $pendingReviews > 0 ? ($pendingReviews . ' منتظر تایید') : 'بدون دیدگاه باز' ?></span>
          </div>
          <p style="margin:0;font-size:13px;color:var(--fi-muted);line-height:1.7">بررسی، تایید و پاسخ به دیدگاه‌های مشتریان در مقالات و محصولات.</p>
        </div>
        <div><a class="fi-btn fi-btn--primary fi-btn--sm" href="/modules/reviews/admin.php">مدیریت دیدگاه‌ها</a></div>
      </div>
    <?php endif; ?>

    <?php if ($canUsers): ?>
      <div class="fi-card" style="display:flex;flex-direction:column;justify-content:space-between;gap:14px">
        <div>
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px">
            <strong style="font-size:16px;display:flex;align-items:center;gap:8px"><?= fi_icon('users', 18) ?><span>کاربران و مشتریان</span></strong>
            <span class="fi-badge fi-badge--neutral"><?= number_format($totalUsers) ?> کاربر</span>
          </div>
          <p style="margin:0;font-size:13px;color:var(--fi-muted);line-height:1.7">لیست حساب‌های کاربری ثبت‌نام‌شده و مدیریت دسترسی مشتریان.</p>
        </div>
        <div><a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/users/admin.php">مشاهده لیست کاربران</a></div>
      </div>
    <?php endif; ?>
  </section>
</main>
<?php fi_admin_shell_end(); ?>
