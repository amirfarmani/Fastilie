<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('forms', 'admin', FASTILIE_ROOT);
require_once __DIR__ . '/forms-core.php';

fi_require_perm_page('forms');

$forms = fi_forms_list(FASTILIE_ROOT);
$selected = (string)($_GET['form'] ?? ($forms[0]['slug'] ?? ''));
if ($selected !== '' && !preg_match('/^[a-z0-9_-]{1,60}$/i', $selected)) {
  $selected = (string)($forms[0]['slug'] ?? '');
}
$allEntries = $selected !== '' ? fi_forms_read_entries($selected, FASTILIE_ROOT) : [];
$statusFilter = (string)($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'unread', 'read'], true)) $statusFilter = 'all';
if ($statusFilter !== 'all' && $allEntries) {
  $allEntries = array_values(array_filter($allEntries, static fn(array $en): bool => $statusFilter === 'unread' ? empty($en['read']) : !empty($en['read'])));
}
$searchQ = trim((string)($_GET['q'] ?? ''));
if ($searchQ !== '' && $allEntries) {
  $qLow = mb_strtolower($searchQ, 'UTF-8');
  $allEntries = array_values(array_filter($allEntries, static function (array $en) use ($qLow): bool {
    $hay = mb_strtolower((string)($en['page'] ?? '') . ' ' . implode(' ', array_map('strval', (array)($en['fields'] ?? []))), 'UTF-8');
    return str_contains($hay, $qLow);
  }));
}
$perPage = 20;
$totalEntries = count($allEntries);
$totalPages = max(1, (int)ceil($totalEntries / $perPage));
$curPage = max(1, min($totalPages, (int)($_GET['page'] ?? 1)));
$entries = array_slice($allEntries, ($curPage - 1) * $perPage, $perPage);
$settings = fi_forms_settings_read(FASTILIE_ROOT);
$activeTab = (string)($_GET['tab'] ?? 'inbox');
if (!in_array($activeTab, ['inbox', 'settings', 'guide'], true)) $activeTab = 'inbox';

$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$fmtDate = static function (?string $iso): string {
  if (!$iso) return '—';
  return function_exists('fi_jalali_date') ? fi_jalali_date($iso, true) : $iso;
};
$fiKeyMap = [
  'name' => 'نام', 'full_name' => 'نام و نام خانوادگی', 'email' => 'ایمیل', 'phone' => 'تلفن',
  'mobile' => 'موبایل', 'contact' => 'شماره تماس', 'subject' => 'موضوع', 'message' => 'پیام',
  'background' => 'سابقه / نقش', 'idea' => 'توضیحات', 'company' => 'شرکت', 'website' => 'وب‌سایت',
];
$formLabelMap = [
  'contact' => 'فرم تماس', 'consult' => 'درخواست مشاوره', 'consultation' => 'درخواست مشاوره', 'order' => 'فرم سفارش',
  'newsletter' => 'عضویت خبرنامه', 'support' => 'پشتیبانی', 'feedback' => 'بازخورد',
  'booking' => 'رزرو وقت', 'register' => 'ثبت‌نام',
];
$customFormTitles = is_array($settings['form_titles'] ?? null) ? $settings['form_titles'] : [];
$formTitle = static fn(string $slug): string => trim((string)($customFormTitles[strtolower($slug)] ?? '')) ?: ($formLabelMap[strtolower($slug)] ?? $slug);

require_once dirname(__DIR__, 2) . '/admin/layout.php';
fi_admin_shell_start('فرم‌ها و پیام‌ها', 'forms', ['subtitle' => 'مدیریت پیام‌های دریافتی کاربران، فرم‌های تماس و اعضای خبرنامه']);
?>
<div class="f-wrap">
  <div id="notice" class="fi-notice" role="status" aria-live="polite"></div>

  <div class="fi-toolbar fi-mb-14">
    <div>
      <?php if ($activeTab !== 'inbox'): ?>
        <a class="fi-btn fi-btn--secondary fi-btn--sm" href="?tab=inbox<?= $selected !== '' ? '&form=' . urlencode($selected) : '' ?>">→ بازگشت به پیام‌های دریافتی</a>
      <?php endif; ?>
    </div>
    <div class="fi-row-actions">
      <a class="fi-btn <?= $activeTab === 'settings' ? 'fi-btn--primary' : 'fi-btn--secondary' ?> fi-btn--sm" href="?tab=settings<?= $selected !== '' ? '&form=' . urlencode($selected) : '' ?>"><?= fi_icon('settings', 14) ?><span>تنظیمات فرم</span></a>
      <a class="fi-btn <?= $activeTab === 'guide' ? 'fi-btn--primary' : 'fi-btn--ghost' ?> fi-btn--sm" href="?tab=guide<?= $selected !== '' ? '&form=' . urlencode($selected) : '' ?>"><?= fi_icon('code', 14) ?><span>راهنمای اتصال</span></a>
    </div>
  </div>

  <?php if ($activeTab === 'inbox'): ?>
    <section class="fi-card">
      <div class="fi-card-hd">
        <h2 class="fi-card-title">پیام‌های دریافتی از فرم‌های سایت</h2>
        <?php if ($selected !== ''): ?>
          <div class="fi-row-actions">
            <a class="fi-btn fi-btn--secondary fi-btn--sm" href="api.php?action=export_csv&form=<?= urlencode($selected) ?>"><?= fi_icon('download-cloud', 14) ?><span>خروجی اکسل</span></a>
            <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="renameFormBtn" data-form="<?= $e($selected) ?>" data-title="<?= $e($formTitle($selected)) ?>"><?= fi_icon('edit-2', 14) ?><span>ویرایش نام فرم</span></button>
            <button type="button" class="fi-btn fi-btn--danger fi-btn--sm" id="deleteFormBtn" data-form="<?= $e($selected) ?>"><?= fi_icon('trash', 14) ?><span>حذف این فرم</span></button>
          </div>
        <?php endif; ?>
      </div>

      <?php if (!$forms): ?>
        <div class="fi-empty">
          <b>هنوز پیامی دریافت نشده است</b>
        </div>
      <?php else: ?>
        <div class="fi-toolbar fi-flex-between fi-mb-14">
          <div class="fi-filter-pills">
            <?php foreach ($forms as $fm): ?>
              <a class="fi-pill <?= $fm['slug'] === $selected ? 'active' : '' ?>" href="?tab=inbox&form=<?= urlencode($fm['slug']) ?>">
                <span><?= $e($formTitle((string)$fm['slug'])) ?> (<?= (int)$fm['total'] ?>)</span>
                <?php if ((int)$fm['unread'] > 0): ?><span class="fi-badge fi-badge--warn fi-mr-xs"><?= (int)$fm['unread'] ?> جدید</span><?php endif; ?>
              </a>
            <?php endforeach; ?>
          </div>
          <form method="get" class="fi-search-bar">
            <input type="hidden" name="tab" value="inbox">
            <input type="hidden" name="form" value="<?= $e($selected) ?>">
            <select name="status" id="fiFormsStatusSel" class="fi-input fi-select-xs" aria-label="فیلتر وضعیت خواندن">
              <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>همه پیام‌ها</option>
              <option value="unread" <?= $statusFilter === 'unread' ? 'selected' : '' ?>>خوانده‌نشده</option>
              <option value="read" <?= $statusFilter === 'read' ? 'selected' : '' ?>>خوانده‌شده</option>
            </select>
            <input type="search" name="q" class="fi-input fi-flex-1" value="<?= $e($searchQ) ?>" placeholder="جستجو در پیام‌ها…">
            <button type="submit" class="fi-btn fi-btn--secondary fi-btn--sm"><?= fi_icon('search', 14) ?><span>جستجو</span></button>
          </form>
        </div>

        <?php if ($selected !== '' && $entries): ?>
          <div class="fi-table-wrap">
            <table class="fi-table fi-zebra">
              <thead>
                <tr>
                  <th class="fi-col-110">وضعیت</th>
                  <th>فرستنده و خلاصه پیام</th>
                  <th class="fi-col-160">صفحه</th>
                  <th class="fi-col-155">زمان ثبت</th>
                  <th class="fi-col-230">عملیات</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($entries as $entry):
                  $isUnread = empty($entry['read']);
                  $fields = array_filter((array)($entry['fields'] ?? []), static fn($v) => trim((string)$v) !== '');
                  $summaryParts = [];
                  foreach (array_slice($fields, 0, 2, true) as $fk => $fv) {
                    $lbl = $fiKeyMap[strtolower((string)$fk)] ?? (string)$fk;
                    $summaryParts[] = $lbl . ': ' . mb_substr(trim((string)$fv), 0, 50);
                  }
                  $summary = $summaryParts ? implode(' · ', $summaryParts) : 'بدون متن';
                ?>
                  <tr data-entry-id="<?= $e($entry['id']) ?>">
                    <td>
                      <span class="fi-badge <?= $isUnread ? 'fi-badge--warn' : 'fi-badge--ok' ?>"><?= $isUnread ? 'جدید' : 'خوانده‌شده' ?></span>
                    </td>
                    <td>
                      <div class="fi-entry-summary<?= $isUnread ? ' is-unread' : '' ?>"><?= $e($summary) ?></div>
                      <?php if ($fields): ?>
                        <details class="f-entry-details fi-entry-details" data-form="<?= $e($selected) ?>" data-id="<?= $e($entry['id']) ?>" data-unread="<?= $isUnread ? '1' : '0' ?>">
                          <summary>مشاهده متن کامل پیام (<?= count($fields) ?> فیلد)</summary>
                          <div class="fi-entry-fields-grid">
                            <?php foreach ($fields as $fk => $fv): ?>
                              <div class="f-field"><b><?= $e($fiKeyMap[strtolower((string)$fk)] ?? (string)$fk) ?></b><span><?= nl2br($e($fv)) ?></span></div>
                            <?php endforeach; ?>
                          </div>
                        </details>
                      <?php endif; ?>
                    </td>
                    <td dir="ltr" class="fi-cell-muted"><?= $e($entry['page'] ?? '/') ?></td>
                    <td class="fi-cell-nowrap"><?= $e($fmtDate($entry['created_at'] ?? null)) ?></td>
                    <td>
                      <div class="fi-row-actions">
                        <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm toggle-read-btn" data-form="<?= $e($selected) ?>" data-id="<?= $e($entry['id']) ?>" data-next="<?= $isUnread ? 'mark_read' : 'mark_unread' ?>">
                          <?= fi_icon($isUnread ? 'check-circle' : 'eye', 14) ?><span><?= $isUnread ? 'خوانده شد' : 'جدید' ?></span>
                        </button>
                        <button type="button" class="fi-btn fi-btn--danger fi-btn--sm delete-entry-btn" data-form="<?= $e($selected) ?>" data-id="<?= $e($entry['id']) ?>">
                          <?= fi_icon('trash', 14) ?><span>حذف</span>
                        </button>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php if ($totalPages > 1): ?>
            <nav class="fi-pagination fi-flex-between fi-mt-14" aria-label="صفحه‌بندی پیام‌ها">
              <span class="fi-cell-muted">صفحه <?= $curPage ?> از <?= $totalPages ?> (مجموع <?= $totalEntries ?> پیام)</span>
              <div class="fi-flex-sm fi-flex-wrap">
                <?php $qStr = ($searchQ !== '' ? '&q=' . urlencode($searchQ) : '') . ($statusFilter !== 'all' ? '&status=' . urlencode($statusFilter) : ''); ?>
                <?php if ($curPage > 1): ?><a class="fi-btn fi-btn--secondary fi-btn--sm" href="?tab=inbox&form=<?= urlencode($selected) ?>&page=<?= $curPage - 1 ?><?= $qStr ?>">قبلی</a><?php endif; ?>
                <?php for ($pg = max(1, $curPage - 2); $pg <= min($totalPages, $curPage + 2); $pg++): ?>
                  <a class="fi-btn <?= $pg === $curPage ? 'fi-btn--primary' : 'fi-btn--secondary' ?> fi-btn--sm" href="?tab=inbox&form=<?= urlencode($selected) ?>&page=<?= $pg ?><?= $qStr ?>"><?= $pg ?></a>
                <?php endfor; ?>
                <?php if ($curPage < $totalPages): ?><a class="fi-btn fi-btn--secondary fi-btn--sm" href="?tab=inbox&form=<?= urlencode($selected) ?>&page=<?= $curPage + 1 ?><?= $qStr ?>">بعدی</a><?php endif; ?>
              </div>
            </nav>
          <?php endif; ?>
        <?php else: ?>
          <p class="fi-muted-sm"><?= $searchQ !== '' ? 'پیامی مطابق با عبارت جستجو پیدا نشد.' : 'پیامی در این فرم ثبت نشده است.' ?></p>
        <?php endif; ?>
      <?php endif; ?>
    </section>

  <?php elseif ($activeTab === 'settings'): ?>
    <section class="fi-card">
      <div class="fi-card-hd"><h2 class="fi-card-title">تنظیمات دریافت فرم‌ها</h2></div>
      <form id="formsSettingsForm" class="fi-stack-sm">
        <label class="fi-toggle-row">
          <input type="checkbox" name="enabled" value="1" <?= !empty($settings['enabled']) ? 'checked' : '' ?>>
          <span>دریافت پیام‌های فرم سایت فعال باشد</span>
        </label>
        <div class="fi-form-grid-2">
          <label class="fi-field">
            <span>ایمیل دریافت اعلان پیام جدید (اختیاری)</span>
            <input type="email" name="notify_email" class="fi-input" value="<?= $e($settings['notify_email']) ?>" placeholder="you@example.com" dir="ltr">
          </label>
          <label class="fi-field">
            <span>پیام موفقیت پس از ارسال فرم</span>
            <input type="text" name="success_message" class="fi-input" value="<?= $e($settings['success_message']) ?>">
          </label>
        </div>
        <div class="fi-form-actions">
          <button type="submit" class="fi-btn fi-btn--primary"><?= fi_icon('check-circle', 15) ?><span>ذخیره تنظیمات</span></button>
        </div>
      </form>
    </section>

  <?php else: ?>
    <section class="fi-card">
      <div class="fi-card-hd"><h2 class="fi-card-title">اتصال فرم‌های HTML به پنل</h2></div>
      <p class="fi-muted-sm fi-mb-12">برای اتصال هر فرم در صفحات HTML کافی است ویژگی <code>data-fi-form="نام-فرم"</code> را روی تگ <code>&lt;form&gt;</code> قرار دهید.</p>
      <pre class="f-code">&lt;form data-fi-form="contact"&gt;
  &lt;input name="name" placeholder="نام و نام خانوادگی" required&gt;
  &lt;input name="mobile" placeholder="شماره تماس" required&gt;
  &lt;textarea name="message" placeholder="پیام شما"&gt;&lt;/textarea&gt;
  &lt;button type="submit"&gt;ارسال پیام&lt;/button&gt;
&lt;/form&gt;</pre>
      <p class="fi-muted-sm fi-mt-12">برای دریافت پرامپت آماده هوش مصنوعی برای ساخت فرم‌های پیشرفته، به <a href="/admin/site.php?tab=integration">مرکز طراح و پرامپت هوش مصنوعی</a> بروید.</p>
    </section>
  <?php endif; ?>
</div>
<script nonce="<?= fi_csp_nonce() ?>">
(() => {
  const notice = document.getElementById('notice');
  const show = (msg, ok) => { if (!notice) return; notice.className = 'fi-notice ' + (ok ? 'ok' : 'err'); notice.textContent = msg; };
  const post = async (payload) => {
    const r = await fetch('api.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.FASTILIE_CSRF || '' }, body: JSON.stringify(payload) });
    return r.json();
  };
  document.querySelectorAll('.f-entry-details').forEach((det) => {
    det.addEventListener('toggle', async () => {
      if (!det.open || det.dataset.unread !== '1') return;
      det.dataset.unread = '0';
      const j = await post({ action: 'mark_read', form: det.dataset.form, id: det.dataset.id });
      if (!j.ok) return;
      const tr = det.closest('tr');
      const badge = tr?.querySelector('td:first-child .fi-badge');
      if (badge) { badge.className = 'fi-badge fi-badge--ok'; badge.textContent = 'خوانده‌شده'; }
      const btn = tr?.querySelector('.toggle-read-btn');
      if (btn) { btn.dataset.next = 'mark_unread'; const sp = btn.querySelector('span'); if (sp) sp.textContent = 'جدید'; }
    });
  });
  document.querySelectorAll('.toggle-read-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const j = await post({ action: btn.dataset.next, form: btn.dataset.form, id: btn.dataset.id });
      if (j.ok) location.reload(); else show('خطا در تغییر وضعیت پیام.', false);
    });
  });
  document.querySelectorAll('.delete-entry-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const ok = window.FastilieUX ? await window.FastilieUX.confirm('این پیام حذف شود؟', { danger: true, okText: 'حذف' }) : true;
      if (!ok) return;
      const j = await post({ action: 'delete_entry', form: btn.dataset.form, id: btn.dataset.id });
      if (j.ok) location.reload(); else show('خطا در حذف پیام.', false);
    });
  });
  document.getElementById('deleteFormBtn')?.addEventListener('click', async (e) => {
    const ok = window.FastilieUX ? await window.FastilieUX.confirm('تمام پیام‌های این فرم حذف شوند؟', { danger: true, okText: 'حذف همه' }) : true;
    if (!ok) return;
    const j = await post({ action: 'delete_form', form: e.currentTarget.dataset.form });
    if (j.ok) location.href = 'admin.php'; else show('خطا در حذف فرم.', false);
  });
  document.getElementById('formsSettingsForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.currentTarget);
    const j = await post({ action: 'save_settings', enabled: fd.get('enabled') === '1', notify_email: fd.get('notify_email') || '', success_message: fd.get('success_message') || '' });
    if (j.ok) show('تنظیمات با موفقیت ذخیره شد.', true); else show('خطا در ذخیره تنظیمات.', false);
  });

  document.getElementById('renameFormBtn')?.addEventListener('click', async (e) => {
    const btn = e.currentTarget;
    const form = btn.dataset.form || '';
    const curTitle = btn.dataset.title || form;
    if (!form) return;
    const nextTitle = window.FastilieUX?.prompt
      ? await window.FastilieUX.prompt('نام نمایشی جدید برای این فرم وارد کنید:', { title: 'ویرایش نام فرم', defaultValue: curTitle, confirmText: 'ذخیره' })
      : prompt('نام نمایشی جدید فرم:', curTitle);
    const clean = (nextTitle || '').trim();
    if (!clean || clean === curTitle) return;
    const j = await post({ action: 'rename_form', form, title: clean });
    if (j.ok) location.reload(); else show(j.message || 'خطا در تغییر نام فرم.', false);
  });
})();
document.getElementById('fiFormsStatusSel')?.addEventListener('change', (e) => { e.target.form?.submit(); });
</script>
<?php fi_admin_shell_end(); ?>
