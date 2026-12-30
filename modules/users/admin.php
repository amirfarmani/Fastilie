<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('users', 'admin', FASTILIE_ROOT);
require_once __DIR__ . '/users-core.php';

fi_require_perm_page('users');

$usersIdx = fi_users_index_read(FASTILIE_ROOT);
$users = [];
foreach ($usersIdx as $u) {
  $p = fi_users_profile_read((string)$u['id'], FASTILIE_ROOT);
  $users[] = array_merge($u, ['name' => $p['name'] ?? '', 'bio' => $p['bio'] ?? '', 'avatar' => $p['avatar'] ?? '', 'meta' => $p['meta'] ?? []]);
}
usort($users, fn($a, $b) => strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? '')));

$viewId = trim((string)($_GET['view'] ?? ''));
$viewUser = null;
if ($viewId !== '') {
  foreach ($users as $u) {
    if ((string)($u['id'] ?? '') === $viewId) { $viewUser = $u; break; }
  }
}

$viewOrders = [];
$viewTotalSpent = 0;
$viewAvgOrder = 0;
if ($viewUser !== null && fi_db_is_sql(FASTILIE_ROOT) && (!function_exists('fi_module_enabled') || fi_module_enabled('shop', FASTILIE_ROOT))) {
  $ordersCore = dirname(__DIR__) . '/shop/orders-core.php';
  if (is_file($ordersCore)) {
    require_once $ordersCore;
    if (function_exists('fi_shop_orders_list')) {
      $viewOrders = fi_shop_orders_list(['user_id' => (string)$viewUser['id'], 'limit' => 50], false, FASTILIE_ROOT);
      $validCount = 0;
      foreach ($viewOrders as $vo) {
        if (($vo['order_status'] ?? '') !== 'cancelled') {
          $viewTotalSpent += (int)($vo['total'] ?? 0);
          $validCount++;
        }
      }
      $viewAvgOrder = $validCount > 0 ? (int)round($viewTotalSpent / $validCount) : 0;
    }
  }
}

$settings = fi_users_settings_read(FASTILIE_ROOT);
$channels = fi_users_recovery_channels($settings);
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$fmtDate = static function (?string $iso): string {
  if (!$iso) return '—';
  return function_exists('fi_jalali_date') ? fi_jalali_date($iso) : substr($iso, 0, 10);
};
$ordStatusLbls = [
  'pending_payment' => 'در انتظار پرداخت',
  'verify_pending' => 'تأیید درگاه',
  'processing' => 'در حال پردازش',
  'shipped' => 'در حال ارسال',
  'completed' => 'تحویل‌شده',
  'cancelled' => 'لغو شده',
  'needs_refund' => 'نیازمند استرداد',
];

$canUserSiteCfg = !function_exists('fi_admin_can') || fi_admin_can('site');
$isRecoveryMode = ($viewUser === null && strtolower(trim((string)($_GET['tab'] ?? ''))) === 'recovery' && $canUserSiteCfg);

require_once dirname(__DIR__, 2) . '/admin/layout.php';
fi_admin_shell_start(
  $isRecoveryMode
    ? 'تنظیمات ایمیل و پیامک'
    : ($viewUser ? ('جزئیات مخاطب: ' . ($viewUser['name'] ?: 'بدون نام')) : 'کاربران و مشتریان'),
  $isRecoveryMode ? 'settings' : 'users',
  ['subtitle' => $isRecoveryMode
    ? 'تنظیم سرور ایمیل و پنل پیامک برای ارسال پیام‌های خودکار و بازیابی رمز عبور'
    : ($viewUser ? 'مشاهده اطلاعات تماس، آمار خرید واقعی، یادداشت مدیر و تاریخچه سفارش‌ها' : 'مدیریت حساب مشتریان، تنظیمات ورود و بازیابی رمز عبور با لینک یک‌بارمصرف')]
);
?>
<div class="u-wrap">
  <?php if ($isRecoveryMode): ?>
    <?php require_once dirname(__DIR__, 2) . '/admin/views/settings-tabs.php'; fi_render_settings_tabs('comms'); ?>
  <?php else: ?>
    <?php require_once dirname(__DIR__, 2) . '/admin/views/audience-tabs.php'; fi_render_audience_tabs('users'); ?>
  <?php endif; ?>
  <div id="notice" class="fi-notice" role="status" aria-live="polite"></div>

  <?php if ($viewUser !== null):
    $uInitial = mb_substr(trim((string)($viewUser['name'] ?: 'ک')), 0, 1) ?: 'ک';
    $uActive = ($viewUser['status'] ?? 'active') === 'active';
    $uNote = (string)($viewUser['meta']['admin_note'] ?? '');
  ?>
    <div class="fi-stack-md">
      <div class="fi-toolbar fi-m-0">
        <div>
          <div class="fi-help fi-mb-sm"><a href="/modules/users/admin.php">← بازگشت به فهرست مخاطبان</a> / <?= $e($viewUser['name'] ?: 'بدون نام') ?></div>
          <div class="fi-row-gap">
            <div class="fi-logo-preview" aria-hidden="true"><?= $e($uInitial) ?></div>
            <div>
              <div class="fi-row-gap">
                <h2 class="fi-card-title"><?= $e($viewUser['name'] ?: 'بدون نام') ?></h2>
                <span class="fi-badge <?= $uActive ? 'fi-badge--ok' : 'fi-badge--warn' ?>"><?= $uActive ? 'فعال' : 'غیرفعال' ?></span>
              </div>
              <p class="fi-card-sub">عضویت از <?= $e($fmtDate($viewUser['created_at'] ?? null)) ?></p>
            </div>
          </div>
        </div>
        <div class="fi-row-actions">
          <button type="button" class="fi-btn fi-btn--secondary" data-reset-link="<?= $e($viewUser['id']) ?>">لینک بازیابی دستی</button>
          <button type="button" class="fi-btn fi-btn--secondary" data-toggle-user="<?= $e($viewUser['id']) ?>"><?= $uActive ? 'غیرفعال‌سازی حساب' : 'فعال‌سازی حساب' ?></button>
        </div>
      </div>

      <!-- 3 Real-Data KPI Cards -->
      <div class="fi-kpi-strip">
        <div class="fi-kpi-card">
          <div class="fi-kpi-card-hd"><span>مجموع خریدها</span><?= fi_icon('shopping-bag', 15) ?></div>
          <div class="fi-kpi-card-val"><?= number_format($viewTotalSpent) ?> تومان</div>
          <div class="fi-kpi-card-sub">از مجموع <?= count($viewOrders) ?> سفارش ثبت‌شده</div>
        </div>
        <div class="fi-kpi-card">
          <div class="fi-kpi-card-hd"><span>میانگین ارزش سفارش</span><?= fi_icon('activity', 15) ?></div>
          <div class="fi-kpi-card-val"><?= number_format($viewAvgOrder) ?> تومان</div>
          <div class="fi-kpi-card-sub">محاسبه‌شده از سفارش‌های غیرلغو</div>
        </div>
        <div class="fi-kpi-card">
          <div class="fi-kpi-card-hd"><span>آخرین ورود به حساب</span><?= fi_icon('calendar', 15) ?></div>
          <div class="fi-kpi-card-val"><?= $e($fmtDate($viewUser['last_login_at'] ?? null)) ?></div>
          <div class="fi-kpi-card-sub">تاریخ عضویت: <?= $e($fmtDate($viewUser['created_at'] ?? null)) ?></div>
        </div>
      </div>

      <div class="fi-detail-grid">
        <!-- Right: Order History -->
        <section class="fi-card fi-stack-sm">
          <div class="fi-card-hd fi-m-0">
            <h3 class="fi-card-title">تاریخچه سفارش‌ها</h3>
            <span class="fi-badge fi-badge--neutral"><?= count($viewOrders) ?> سفارش</span>
          </div>
          <?php if (!$viewOrders): ?>
            <div class="fi-empty">
              <b>هنوز سفارشی ثبت نشده است</b>
              <p>سفارش‌هایی که این کاربر با حساب کاربری خود ثبت کند به‌صورت خودکار اینجا نمایش داده می‌شود.</p>
            </div>
          <?php else: ?>
            <div class="fi-table-wrap">
              <table class="fi-table fi-zebra">
                <thead>
                  <tr>
                    <th>شماره سفارش</th>
                    <th>تاریخ</th>
                    <th>وضعیت</th>
                    <th>مبلغ کل</th>
                    <th>عملیات</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($viewOrders as $vo):
                    $vst = (string)($vo['order_status'] ?? 'pending_payment');
                  ?>
                    <tr>
                      <td dir="ltr"><b><?= $e($vo['order_number'] ?? '') ?></b></td>
                      <td class="fi-cell-muted"><?= $e($fmtDate($vo['created_at'] ?? null)) ?></td>
                      <td><span class="fi-badge <?= $vst === 'completed' ? 'fi-badge--ok' : ($vst === 'cancelled' ? 'fi-badge--danger' : 'fi-badge--warn') ?>"><?= $e($ordStatusLbls[$vst] ?? $vst) ?></span></td>
                      <td><b><?= number_format((int)($vo['total'] ?? 0)) ?> تومان</b></td>
                      <td>
                        <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/shop/admin.php?tab=orders&amp;order_id=<?= (int)$vo['id'] ?>">جزئیات سفارش</a>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>

        <!-- Left: Contact Info + Admin Note -->
        <aside class="fi-card fi-stack-sm">
          <h3 class="fi-card-title">اطلاعات تماس</h3>
          <div class="fi-switch-list">
            <div class="fi-switch-item">
              <div class="fi-switch-meta">
                <span>شماره موبایل</span>
                <strong dir="ltr"><?= $e($viewUser['mobile'] ?: 'ثبت نشده') ?></strong>
              </div>
            </div>
            <div class="fi-switch-item">
              <div class="fi-switch-meta">
                <span>نشانی ایمیل</span>
                <strong dir="ltr"><?= $e($viewUser['email'] ?: 'ثبت نشده') ?></strong>
              </div>
            </div>
            <?php if (!empty($viewUser['bio'])): ?>
              <div class="fi-switch-item">
                <div class="fi-switch-meta">
                  <span>بیوگرافی</span>
                  <strong><?= $e($viewUser['bio']) ?></strong>
                </div>
              </div>
            <?php endif; ?>
          </div>

          <form id="userNoteForm" class="fi-stack-sm fi-mt-sm">
            <input type="hidden" name="user_id" value="<?= $e($viewUser['id']) ?>">
            <label class="fi-field fi-m-0">
              <span>یادداشت مدیر (فقط قابل مشاهده برای مدیران)</span>
              <textarea name="admin_note" class="fi-textarea fi-textarea-short" rows="4" maxlength="2000" placeholder="مثلاً: مشتری وفادار، ترجیح ارسال با پیک در ساعات عصر…"><?= $e($uNote) ?></textarea>
            </label>
            <div class="fi-form-actions">
              <button type="submit" class="fi-btn fi-btn--primary fi-btn--sm">ذخیره یادداشت</button>
            </div>
          </form>
        </aside>
      </div>
    </div>
  <?php else: ?>
    <?php if (!$channels['any']): ?>
      <div class="u-warn">
        <b>هشدار بازیابی رمز عبور:</b> هنوز هیچ کانال ایمیل یا پنل پیامکی فعال نشده است. اگر کاربری رمز عبور خود را فراموش کند، نمی‌تواند به‌صورت خودکار رمز را بازیابی کند و فقط می‌توانید از دکمه <b>«لینک بازیابی دستی»</b> در لیست کاربران زیر برای او لینک یک‌بارمصرف ۱ ساعته بسازید.
      </div>
    <?php else: ?>
      <div class="u-ok-banner">
        بازیابی خودکار رمز عبور فعال است
        (<?= $channels['email'] ? 'ایمیل ✓' : 'ایمیل ✕' ?> · <?= $channels['sms'] ? 'پیامک ✓' : 'پیامک ✕' ?>).
      </div>
    <?php endif; ?>

    <?php if (!$isRecoveryMode && $canUserSiteCfg): ?>
    <div class="fi-toolbar fi-mb-12" data-fi-tabs="users">
      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm fi-tab active" data-fi-tab-target="list">لیست کاربران و مشتریان</button>
      <div class="fi-row-actions">
        <a class="fi-btn fi-btn--ghost fi-btn--sm" href="/modules/users/admin.php?tab=recovery"><?= fi_icon('settings', 14) ?><span>تنظیمات ایمیل و پیامک</span></a>
        <button type="button" class="fi-btn fi-btn--ghost fi-btn--sm fi-tab" data-fi-tab-target="guide"><?= fi_icon('code', 14) ?><span>راهنمای اتصال قالب</span></button>
      </div>
    </div>
    <?php endif; ?>

    <!-- 1. Users list -->
    <section class="fi-card<?= $isRecoveryMode ? ' fi-tab-hidden' : '' ?>" data-fi-tab-group="users" data-fi-tab-panel="list">
      <div class="fi-card-hd">
        <div>
          <h2 class="fi-card-title">کاربران ثبت‌نام‌شده (<?= count($users) ?>)</h2>
          <p class="fi-card-sub">کاربران می‌توانند با ایمیل یا شماره موبایل ثبت‌نام و وارد شوند و پروفایل خود را ویرایش کنند.</p>
        </div>
      </div>
      <?php if (!$users): ?>
        <div class="fi-empty">
          <b>هنوز کاربری ثبت‌نام نکرده است</b>
          <p>پس از ثبت‌نام اولین مشتری در سایت، اطلاعات حساب او در این بخش نمایش داده می‌شود.</p>
        </div>
      <?php else: ?>
        <div class="u-list">
          <?php foreach ($users as $u): ?>
            <div class="u-item">
              <div>
                <b><a href="?view=<?= $e(rawurlencode((string)$u['id'])) ?>"><?= $e($u['name'] ?: 'بدون نام') ?></a> <span class="fi-badge <?= ($u['status'] ?? 'active') !== 'active' ? 'fi-badge--warn' : 'fi-badge--ok' ?>"><?= ($u['status'] ?? 'active') === 'active' ? 'فعال' : 'غیرفعال' ?></span></b>
                <small>
                  <?= $u['email'] ? 'ایمیل: ' . $e($u['email']) : '' ?>
                  <?= ($u['email'] && $u['mobile']) ? ' · ' : '' ?>
                  <?= $u['mobile'] ? 'موبایل: ' . $e($u['mobile']) : '' ?>
                  · ثبت‌نام: <?= $e($fmtDate($u['created_at'] ?? null)) ?>
                </small>
                <?php if (!empty($u['bio'])): ?><small>بیوگرافی: <?= $e(mb_substr((string)$u['bio'], 0, 100)) ?></small><?php endif; ?>
              </div>
              <div class="fi-row-actions">
                <a class="fi-btn fi-btn--secondary fi-btn--sm" href="?view=<?= $e(rawurlencode((string)$u['id'])) ?>">پروفایل</a>
                <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-reset-link="<?= $e($u['id']) ?>">لینک بازیابی</button>
                <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-toggle-user="<?= $e($u['id']) ?>"><?= ($u['status'] ?? 'active') === 'active' ? 'غیرفعال‌سازی' : 'فعال‌سازی' ?></button>
                <button type="button" class="fi-btn fi-btn--danger fi-btn--sm" data-delete-user="<?= $e($u['id']) ?>">حذف</button>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <!-- 2. Recovery Settings (Email & SMS) -->
    <section class="<?= $isRecoveryMode ? '' : 'fi-tab-hidden ' ?>fi-stack-md" data-fi-tab-group="users" data-fi-tab-panel="recovery">
      <div class="fi-set-group-hd">
        <h2 class="fi-set-group-title">تنظیمات بازیابی رمز عبور (ایمیل و پیامک)</h2>
        <p class="fi-set-group-sub">برای بازیابی خودکار رمز عبور، حداقل یکی از کانال‌های ایمیل یا پیامک را فعال کنید.</p>
      </div>

      <form id="recoveryForm" class="fi-stack-md">
        <div class="fi-form-grid-2">
          <section class="fi-form-section">
            <div class="fi-form-section-hd">
              <h3 class="fi-form-section-title">کانال ارسال ایمیل</h3>
              <span id="emailStatusBadge" class="fi-rec-badge<?= !empty($settings['email']['enabled']) ? ' on' : '' ?>"><?= !empty($settings['email']['enabled']) ? 'فعال' : 'غیرفعال' ?></span>
            </div>
            <label class="fi-toggle-row">
              <input type="checkbox" id="emailEnabledChk" name="email_enabled" <?= !empty($settings['email']['enabled']) ? 'checked' : '' ?>>
              <span>فعال‌سازی ارسال ایمیل</span>
            </label>
            <div id="smtpFieldsWrap" class="fi-rec-fields<?= !empty($settings['email']['enabled']) ? '' : ' is-off' ?>">
              <label class="fi-field">
                <span>روش ارسال</span>
                <select name="email_mode" class="fi-input">
                  <option value="smtp" <?= ($settings['email']['mode'] ?? 'smtp') === 'smtp' ? 'selected' : '' ?>>سرور ایمیل اختصاصی (پیشنهادی برای هاست)</option>
                  <option value="php_mail" <?= ($settings['email']['mode'] ?? '') === 'php_mail' ? 'selected' : '' ?>>ارسال پیش‌فرض سرور (PHP mail)</option>
                </select>
              </label>
              <label class="fi-field">
                <span>نشانی سرور ایمیل</span>
                <input name="email_host" class="fi-input" dir="ltr" value="<?= $e($settings['email']['host'] ?? '') ?>" placeholder="mail.yourdomain.com">
              </label>
              <div class="fi-form-grid-2">
                <label class="fi-field">
                  <span>پورت</span>
                  <input name="email_port" type="number" class="fi-input" dir="ltr" value="<?= (int)($settings['email']['port'] ?? 587) ?>">
                </label>
                <label class="fi-field">
                  <span>رمزنگاری</span>
                  <select name="email_encryption" class="fi-input">
                    <option value="tls" <?= ($settings['email']['encryption'] ?? 'tls') === 'tls' ? 'selected' : '' ?>>STARTTLS (587)</option>
                    <option value="ssl" <?= ($settings['email']['encryption'] ?? '') === 'ssl' ? 'selected' : '' ?>>SSL (465)</option>
                    <option value="none" <?= ($settings['email']['encryption'] ?? '') === 'none' ? 'selected' : '' ?>>بدون رمزنگاری</option>
                  </select>
                </label>
              </div>
              <label class="fi-field">
                <span>نام کاربری ایمیل</span>
                <input name="email_username" class="fi-input" dir="ltr" value="<?= $e($settings['email']['username'] ?? '') ?>" placeholder="noreply@yourdomain.com">
              </label>
              <label class="fi-field">
                <span>رمز عبور ایمیل</span>
                <input name="email_password" type="password" class="fi-input" dir="ltr" placeholder="<?= !empty($settings['email']['password']) ? 'ذخیره‌شده (برای تغییر وارد کنید)' : 'رمز ایمیل' ?>">
              </label>
              <div class="fi-form-grid-2">
                <label class="fi-field">
                  <span>ایمیل فرستنده</span>
                  <input name="email_from_email" class="fi-input" dir="ltr" value="<?= $e($settings['email']['from_email'] ?? '') ?>" placeholder="noreply@yourdomain.com">
                </label>
                <label class="fi-field">
                  <span>نام فرستنده</span>
                  <input name="email_from_name" class="fi-input" value="<?= $e($settings['email']['from_name'] ?? 'فستی‌لای') ?>">
                </label>
              </div>
              <div class="fi-flex fi-mt-sm">
                <input id="testEmailTo" type="email" class="fi-input fi-flex-1" dir="ltr" placeholder="ایمیل مقصد برای تست">
                <button type="button" id="testEmailBtn" class="fi-btn fi-btn--secondary fi-btn--sm">ارسال ایمیل تست</button>
              </div>
            </div>
          </section>

          <section class="fi-form-section">
            <div class="fi-form-section-hd">
              <h3 class="fi-form-section-title">کانال ارسال پیامک</h3>
              <span id="smsStatusBadge" class="fi-rec-badge<?= !empty($settings['sms']['enabled']) ? ' on' : '' ?>"><?= !empty($settings['sms']['enabled']) ? 'فعال' : 'غیرفعال' ?></span>
            </div>
            <label class="fi-toggle-row">
              <input type="checkbox" id="smsEnabledChk" name="sms_enabled" <?= !empty($settings['sms']['enabled']) ? 'checked' : '' ?>>
              <span>فعال‌سازی ارسال پیامک</span>
            </label>
            <div id="smsFieldsWrap" class="fi-rec-fields<?= !empty($settings['sms']['enabled']) ? '' : ' is-off' ?>">
              <label class="fi-field">
                <span>سرویس‌دهنده پیامک</span>
                <select name="sms_provider" id="smsProviderSel" class="fi-input">
                  <option value="kavenegar" <?= ($settings['sms']['provider'] ?? '') === 'kavenegar' ? 'selected' : '' ?>>کاوه‌نگار</option>
                  <option value="ippanel" <?= ($settings['sms']['provider'] ?? '') === 'ippanel' ? 'selected' : '' ?>>فراز اس‌ام‌اس / IPPanel</option>
                  <option value="smsir" <?= ($settings['sms']['provider'] ?? '') === 'smsir' ? 'selected' : '' ?>>SMS.ir</option>
                  <option value="custom" <?= ($settings['sms']['provider'] ?? 'custom') === 'custom' ? 'selected' : '' ?>>وب‌هوک / وب‌سرویس سفارشی</option>
                </select>
              </label>
              <label class="fi-field">
                <span>کلید دسترسی پنل پیامک</span>
                <input name="sms_api_key" type="password" class="fi-input" dir="ltr" placeholder="<?= !empty($settings['sms']['api_key']) ? 'ذخیره‌شده (برای تغییر وارد کنید)' : 'کلید API' ?>">
              </label>
              <div class="fi-form-grid-2">
                <label class="fi-field">
                  <span>خط فرستنده</span>
                  <input name="sms_sender" class="fi-input" dir="ltr" value="<?= $e($settings['sms']['sender'] ?? '') ?>" placeholder="3000...">
                </label>
                <label class="fi-field">
                  <span>نام یا شناسه الگوی پیامک</span>
                  <input name="sms_pattern" class="fi-input" dir="ltr" value="<?= $e($settings['sms']['pattern'] ?? '') ?>" placeholder="verify / 100000">
                </label>
              </div>
              <div id="smsCustomWrap" class="fi-rec-fields fi-rec-custom-wrap<?= ($settings['sms']['provider'] ?? 'custom') === 'custom' ? '' : ' is-off' ?>">
                <label class="fi-field">
                  <span>نشانی وب‌سرویس سفارشی</span>
                  <input name="sms_custom_url" class="fi-input" dir="ltr" value="<?= $e($settings['sms']['custom_url'] ?? '') ?>" placeholder="https://api.example.com/sms">
                </label>
                <label class="fi-field">
                  <span>بدنه درخواست سفارشی (متغیرها: {{mobile}} و {{code}})</span>
                  <textarea name="sms_custom_body" class="fi-textarea fi-code-area" dir="ltr" rows="2"><?= $e($settings['sms']['custom_body'] ?? '{"mobile":"{{mobile}}","code":"{{code}}"}') ?></textarea>
                </label>
                <label class="fi-field">
                  <span>هدرهای سفارشی (هر هدر در یک خط)</span>
                  <textarea name="sms_custom_headers" class="fi-textarea fi-code-area" dir="ltr" rows="2" placeholder="Authorization: Bearer ..."><?= $e($settings['sms']['custom_headers'] ?? '') ?></textarea>
                </label>
              </div>
              <div class="fi-flex fi-mt-sm">
                <input id="testSmsTo" type="text" class="fi-input fi-flex-1" dir="ltr" placeholder="09123456789">
                <button type="button" id="testSmsBtn" class="fi-btn fi-btn--secondary fi-btn--sm">ارسال پیامک تست</button>
              </div>
            </div>
          </section>
        </div>

        <section class="fi-form-section">
          <div class="fi-form-grid-2">
            <label class="fi-field">
              <span>مسیر صفحه تغییر رمز عبور در سایت</span>
              <input name="reset_page_url" class="fi-input" dir="ltr" value="<?= $e($settings['reset_page_url'] ?? '/reset-password/') ?>" placeholder="/reset-password/">
            </label>
            <label class="fi-field">
              <span>پیام راهنما در صورت غیرفعال بودن بازیابی خودکار</span>
              <input name="support_note" class="fi-input" value="<?= $e($settings['support_note'] ?? '') ?>">
            </label>
          </div>
          <div class="fi-form-actions">
            <button type="submit" class="fi-btn fi-btn--primary">ذخیره تنظیمات بازیابی</button>
          </div>
        </section>
      </form>
    </section>

    <!-- 3. AI HTML Integration Reference -->
    <section class="fi-card fi-tab-hidden" data-fi-tab-group="users" data-fi-tab-panel="guide">
      <div class="fi-card-hd">
        <h2 class="fi-card-title">قرارداد اتصال صفحات HTML ساخته‌شده با هوش مصنوعی</h2>
        <a href="/admin/site.php?tab=integration" class="fi-btn fi-btn--secondary fi-btn--sm">رفتن به مرکز اتصال قالب</a>
      </div>
      <p class="fi-muted-sm fi-mb-12">هنگام ساخت صفحات ورود و پروفایل، کافی است این ویژگی‌ها را روی فرم‌ها قرار دهید تا فستی‌لای به‌صورت خودکار <code>/assets/auth.js</code> را به آن متصل کند:</p>
      <pre class="u-code">&lt;!-- ثبت‌نام --&gt;
&lt;form data-fi-form="register" data-fi-redirect="/profile/"&gt;
  &lt;input name="name" required&gt; &lt;input name="email"&gt; &lt;input name="mobile"&gt; &lt;input name="password" type="password" required&gt;
&lt;/form&gt;

&lt;!-- ورود با ایمیل یا موبایل --&gt;
&lt;form data-fi-form="login" data-fi-redirect="/profile/"&gt;
  &lt;input name="identifier" required&gt; &lt;input name="password" type="password" required&gt;
&lt;/form&gt;

&lt;!-- پروفایل کامل و تغییر رمز --&gt;
&lt;img data-fi-user="avatar" alt="Avatar"&gt; &lt;input type="file" data-fi-avatar-input accept="image/*"&gt;
&lt;form data-fi-form="profile"&gt;
  &lt;input name="name" data-fi-user="name"&gt; &lt;input name="email" data-fi-user="email"&gt;
  &lt;input name="mobile" data-fi-user="mobile"&gt; &lt;textarea name="bio" data-fi-user="bio"&gt;&lt;/textarea&gt;
  &lt;input name="meta[company]" data-fi-user="meta.company"&gt;
&lt;/form&gt;
&lt;form data-fi-form="password"&gt;
  &lt;input name="current_password" type="password"&gt; &lt;input name="new_password" type="password"&gt;
&lt;/form&gt;
&lt;button data-fi-action="logout" data-fi-redirect="/"&gt;خروج&lt;/button&gt;

&lt;!-- فراموشی و تغییر رمز --&gt;
&lt;form data-fi-form="forgot"&gt;&lt;input name="identifier" required&gt;&lt;/form&gt;
&lt;form data-fi-form="reset"&gt;&lt;input name="identifier"&gt;&lt;input name="code"&gt;&lt;input name="new_password" type="password"&gt;&lt;/form&gt;</pre>
    </section>
  <?php endif; ?>
</div>

<script nonce="<?= fi_csp_nonce() ?>">
  (() => {
    const notice = document.getElementById('notice');
    const show = (msg, err = false) => {
      notice.textContent = msg;
      notice.className = 'fi-notice ' + (err ? 'err' : 'ok');
      if (window.FastilieUX?.toast) window.FastilieUX.toast(msg, err ? 'error' : 'success');
    };
    async function api(payload) {
      const r = await fetch('api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.FASTILIE_CSRF },
        body: JSON.stringify(payload)
      });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'خطا در انجام عملیات');
      return j;
    }

    document.getElementById('userNoteForm')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.currentTarget);
      try {
        const res = await api({ action: 'admin_save_note', user_id: fd.get('user_id'), admin_note: fd.get('admin_note') });
        show(res.message || 'یادداشت مدیر ذخیره شد.');
      } catch (err) { show(err.message, true); }
    });

    document.getElementById('recoveryForm')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.currentTarget);
      try {
        const res = await api({
          action: 'admin_save_settings',
          email: {
            enabled: fd.get('email_enabled') === 'on',
            mode: fd.get('email_mode'),
            host: fd.get('email_host'),
            port: Number(fd.get('email_port') || 587),
            encryption: fd.get('email_encryption'),
            username: fd.get('email_username'),
            password: fd.get('email_password'),
            from_email: fd.get('email_from_email'),
            from_name: fd.get('email_from_name'),
          },
          sms: {
            enabled: fd.get('sms_enabled') === 'on',
            provider: fd.get('sms_provider'),
            api_key: fd.get('sms_api_key'),
            sender: fd.get('sms_sender'),
            pattern: fd.get('sms_pattern'),
            custom_url: fd.get('sms_custom_url'),
            custom_body: fd.get('sms_custom_body'),
            custom_headers: fd.get('sms_custom_headers'),
          },
          reset_page_url: fd.get('reset_page_url'),
          support_note: fd.get('support_note'),
        });
        show(res.message);
        setTimeout(() => location.reload(), 600);
      } catch (err) { show(err.message, true); }
    });

    document.getElementById('testEmailBtn')?.addEventListener('click', async () => {
      const to = document.getElementById('testEmailTo').value.trim();
      try { const res = await api({ action: 'admin_test_smtp', to }); show(res.message); }
      catch (err) { show(err.message, true); }
    });

    const syncRecoveryUI = () => {
      const emOn = !!document.getElementById('emailEnabledChk')?.checked;
      document.getElementById('smtpFieldsWrap')?.classList.toggle('is-off', !emOn);
      const eb = document.getElementById('emailStatusBadge');
      if (eb) { eb.textContent = emOn ? 'فعال' : 'غیرفعال'; eb.classList.toggle('on', emOn); }
      const smOn = !!document.getElementById('smsEnabledChk')?.checked;
      document.getElementById('smsFieldsWrap')?.classList.toggle('is-off', !smOn);
      const sb = document.getElementById('smsStatusBadge');
      if (sb) { sb.textContent = smOn ? 'فعال' : 'غیرفعال'; sb.classList.toggle('on', smOn); }
      const prov = document.getElementById('smsProviderSel')?.value || 'custom';
      document.getElementById('smsCustomWrap')?.classList.toggle('is-off', prov !== 'custom');
    };
    document.getElementById('emailEnabledChk')?.addEventListener('change', syncRecoveryUI);
    document.getElementById('smsEnabledChk')?.addEventListener('change', syncRecoveryUI);
    document.getElementById('smsProviderSel')?.addEventListener('change', syncRecoveryUI);
    syncRecoveryUI();

    document.getElementById('testSmsBtn')?.addEventListener('click', async () => {
      const mobile = document.getElementById('testSmsTo').value.trim();
      try { const res = await api({ action: 'admin_test_sms', mobile }); show(res.message); }
      catch (err) { show(err.message, true); }
    });

    document.querySelectorAll('[data-reset-link]').forEach(btn => btn.addEventListener('click', async () => {
      try {
        const res = await api({ action: 'admin_create_reset_link', user_id: btn.dataset.resetLink });
        const full = location.origin + res.reset_url;
        (window.FastilieUX && window.FastilieUX.copyModal ? window.FastilieUX.copyModal('لینک بازیابی رمز عبور', full, 'این لینک یک‌بارمصرف است و تا ۶۰ دقیقه اعتبار دارد:') : navigator.clipboard?.writeText(full));
        show('لینک بازیابی یک‌بارمصرف ساخته شد.');
      } catch (err) { show(err.message, true); }
    }));

    document.querySelectorAll('[data-toggle-user]').forEach(btn => btn.addEventListener('click', async () => {
      try { await api({ action: 'admin_toggle_status', user_id: btn.dataset.toggleUser }); location.reload(); }
      catch (err) { show(err.message, true); }
    }));

    document.querySelectorAll('[data-delete-user]').forEach(btn => btn.addEventListener('click', async () => {
      if (!(window.FastilieUX ? await window.FastilieUX.confirm('این حساب کاربری و پروفایل آن حذف شود؟', { confirmText: 'تأیید', danger: true }) : confirm('این حساب کاربری و پروفایل آن حذف شود؟'))) return;
      try { await api({ action: 'admin_delete_user', user_id: btn.dataset.deleteUser }); location.reload(); }
      catch (err) { show(err.message, true); }
    }));
  })();
</script>
<?php fi_admin_shell_end(); ?>
