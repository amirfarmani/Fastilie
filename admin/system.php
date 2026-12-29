<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';
fi_require_perm_page('audit_view');

$isOwner = fi_admin_role() === 'owner';
if (!function_exists('fi_system_resolve_tab')) {
  function fi_system_resolve_tab(?string $raw, bool $owner): string {
    if (!$owner) return 'ops';
    return match (strtolower(trim((string)$raw))) {
      'db', 'database', 'backup' => 'db',
      'rbac', 'admins', 'users' => 'rbac',
      'security', '2fa', 'totp', 'password' => 'security',
      'ops', 'maintenance', 'audit', 'logs' => 'ops',
      default => 'db',
    };
  }
}
$rawTab = strtolower(trim((string)($_GET['tab'] ?? '')));
$lazyRoutes = ['fonts' => '/admin/fonts.php', 'health' => '/admin/health.php', 'updater' => '/admin/updater.php'];
if (!function_exists('fi_module_enabled') || fi_module_enabled('wp-migrator', FASTILIE_ROOT)) {
  $lazyRoutes['wp-migrator'] = '/modules/wp-migrator/admin.php';
  $lazyRoutes['migrator'] = '/modules/wp-migrator/admin.php';
}
if (isset($lazyRoutes[$rawTab])) { header('Location: ' . $lazyRoutes[$rawTab]); exit; }
$activeSysTab = fi_system_resolve_tab($_GET['tab'] ?? null, $isOwner);
$tabHidden = static fn(string $panel): string => ($activeSysTab === $panel) ? '' : ' fi-tab-hidden';
$dbCfg = fi_db_config_public(FASTILIE_ROOT);
$drivers = fi_db_available_drivers();
$admins = $isOwner ? fi_rbac_list_admins(FASTILIE_ROOT) : [];
$backups = $isOwner ? fi_backup_list(FASTILIE_ROOT) : [];
$logs = fi_audit_list(60, FASTILIE_ROOT);
$maint = fi_maintenance_read(FASTILIE_ROOT);
$curAdminUser = fi_admin_username() ?: 'owner';
$ownerTotp = fi_admin_totp_read($curAdminUser, FASTILIE_ROOT);

$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$fmtDate = static function (?string $iso): string {
  if (!$iso) return '—';
  $ts = strtotime($iso);
  return function_exists('fi_jalali_date') ? fi_jalali_date($iso) : ($ts ? gmdate('Y-m-d H:i', $ts) : $iso);
};
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/views/settings-nav.php';

fi_admin_shell_start('دیتابیس، مدیران و بکاپ', 'system', ['subtitle' => 'مدیریت موتور دیتابیس (JSON / SQLite / MySQL)، نقش‌های مدیران، پشتیبان‌گیری کامل و لاگ امنیت']);
?>
<main class="sys-wrap">
    <div id="sysNotice" class="sys-notice" role="status" aria-live="polite"></div>

    <?php if ($isOwner): ?>
    <div data-fi-tabs="system"><?php fi_settings_hub_nav($activeSysTab, true); ?></div>
    <section class="sys-card<?= $tabHidden('ops') ?>" data-fi-tab-group="system" data-fi-tab-panel="ops" id="maintenance-section">
      <h2>حالت تعمیر و نگهداری (Maintenance Mode)</h2>
      <p class="sys-muted">در زمان آپلود نسخه جدید، انتقال دیتابیس یا بازیابی بکاپ، این گزینه را فعال کنید تا ثبت سفارش جدید موقتاً متوقف شود (دسترسی پنل مدیریت همچنان باز می‌ماند).</p>
      <form id="maintForm" class="sys-form">
        <label style="display:flex;align-items:center;gap:8px;font-weight:700"><input type="checkbox" name="enabled" style="width:auto" <?= !empty($maint['enabled']) ? 'checked' : '' ?>> فعال‌سازی حالت تعمیر و نگهداری</label>
        <label>پیام نمایش به کاربران<input type="text" name="message" value="<?= $e($maint['message'] ?? '') ?>"></label>
        <div><button type="submit" class="sys-btn">ذخیره وضعیت تعمیر و نگهداری</button></div>
      </form>
    </section>
    <section class="sys-card<?= $tabHidden('security') ?>" data-fi-tab-group="system" data-fi-tab-panel="security" id="totp-section">
      <h2>ورود دومرحله‌ای مالک (2FA / TOTP)</h2>
      <p class="sys-muted">با فعال‌سازی TOTP استاندارد RFC 6238، برای ورود مالک علاوه بر رمز عبور، کد ۶ رقمی اپلیکیشن‌های Authenticator (مثل Google Authenticator یا Authy) الزامی می‌شود.</p>
      <div class="sys-actions" style="margin-bottom:12px">
        <span class="sys-pill <?= !empty($ownerTotp['enabled']) ? 'ok' : '' ?>">وضعیت 2FA مالک: <b><?= !empty($ownerTotp['enabled']) ? 'فعال ✓' : 'غیرفعال' ?></b></span><?php if (!empty($ownerTotp['enabled'])): ?><span class="sys-pill">کدهای بازیابی باقی‌مانده: <b><?= (int)($ownerTotp['recovery_remaining'] ?? 0) ?></b></span><?php endif; ?>
        <?php if (!empty($ownerTotp['enabled'])): ?>
          <button type="button" class="sys-btn sec" id="totpRegenBtn">تولید مجدد ۸ کد بازیابی</button><button type="button" class="sys-btn danger" id="totpDisableBtn">غیرفعال‌سازی 2FA</button>
        <?php else: ?>
          <button type="button" class="sys-btn" id="totpSetupBtn">ساخت کلید جدید 2FA</button>
        <?php endif; ?>
      </div>
      <div id="totpSetupBox" style="display:none;border:1px solid var(--fi-border);border-radius:12px;padding:14px;background:var(--fi-surface-alt)">
        <p class="sys-muted" style="margin-bottom:10px">کد QR آفلاین زیر را با اپلیکیشن Authenticator (مثل Google Authenticator یا Authy) اسکن کنید یا کلید Base32 را دستی وارد کرده و کد ۶ رقمی را ثبت نمایید:</p>
        <div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap;margin-bottom:12px">
          <div id="totpQrWrap" style="background:var(--fi-surface);border:1px solid var(--fi-border);border-radius:12px;padding:8px;display:inline-flex"><img id="totpQrImg" alt="QR Code آفلاین 2FA" width="185" height="185" style="display:block"></div>
          <div class="sys-form" style="flex:1;min-width:240px">
            <label>کلید مخفی (Base32 Secret)
              <div class="fi-media-input-row"><input type="text" id="totpSecretInput" dir="ltr" readonly><button type="button" class="sys-btn sec" data-copy-target="totpSecretInput">کپی کلید</button></div>
            </label>
            <label>لینک استاندارد (otpauth URI)
              <div class="fi-media-input-row"><input type="text" id="totpUriInput" dir="ltr" readonly><button type="button" class="sys-btn sec" data-copy-target="totpUriInput">کپی لینک</button></div>
            </label>
          </div>
        </div>
        <form id="totpEnableForm" class="sys-actions">
          <input type="text" name="code" dir="ltr" inputmode="numeric" maxlength="6" required placeholder="کد ۶ رقمی (مثلاً 123456)" style="max-width:220px;border:1px solid var(--fi-border);border-radius:9px;padding:9px 11px">
          <button type="submit" class="sys-btn">تأیید و فعال‌سازی 2FA</button>
        </form>
      </div>
      <div id="totpRecoveryBox" style="display:none;border:1px solid var(--fi-err-bd);border-radius:12px;padding:14px;background:var(--fi-err-bg);margin-top:10px">
        <p style="margin:0 0 8px;font-weight:700;color:var(--fi-err-fg)">کدهای بازیابی یک‌بارمصرف (فقط همین یک‌بار نمایش داده می‌شوند — همین الان ذخیره کنید):</p>
        <pre id="totpRecoveryList" dir="ltr" style="background:var(--fi-surface);border:1px solid var(--fi-border);border-radius:8px;padding:10px;font-size:13px;line-height:1.8;margin:0 0 10px"></pre>
        <button type="button" class="sys-btn" id="totpRecoveryDoneBtn">کدها را در جای امن ذخیره کردم (ادامه)</button>
      </div>
    </section>

    <section class="sys-card<?= $tabHidden('security') ?>" data-fi-tab-group="system" data-fi-tab-panel="security" id="owner-pass-section">
      <h2>تغییر رمز عبور مالک اصلی</h2>
      <p class="sys-muted">رمز جدید باید حداقل ۸ کاراکتر و شامل حروف بزرگ و کوچک انگلیسی، عدد و نماد باشد.</p>
      <form id="ownerPassForm" class="sys-form">
        <div class="sys-grid">
          <label>رمز عبور فعلی<input type="password" name="current_password" required autocomplete="current-password"></label>
          <label>رمز عبور جدید<input type="password" name="new_password" required autocomplete="new-password"></label>
        </div>
        <div><button type="submit" class="sys-btn">به‌روزرسانی رمز عبور مالک</button></div>
      </form>
    </section>

  <?php include __DIR__ . '/views/profile-card.php'; ?>
  <?php include __DIR__ . '/views/db-status-card.php'; ?>
  <section class="sys-card<?= $tabHidden('db') ?>" data-fi-tab-group="system" data-fi-tab-panel="db" id="db-section">
        <h1>موتور دیتابیس (JSON / SQLite / MySQL)</h1>
        <p class="sys-muted">برای سایت‌های ساده حالت <b>JSON</b> کافی است. برای فعال‌سازی ماژول فروشگاه (موجودی انبار و پرداخت با تراکنش امن)، حالت <b>SQLite</b> (تک‌فایلی و بدون نیاز به ساخت دیتابیس در cPanel) یا <b>MySQL / MariaDB</b> را انتخاب کنید.</p>
        <div class="sys-actions" style="margin-bottom:14px">
          <span class="sys-pill ok">درایور فعال: <b><?= $e(strtoupper($dbCfg['driver'])) ?></b></span>
          <span class="sys-pill">pdo_sqlite: <b><?= !empty($drivers['sqlite']) ? 'فعال ✓' : 'غیرفعال ✕' ?></b></span>
          <span class="sys-pill">pdo_mysql: <b><?= !empty($drivers['mysql']) ? 'فعال ✓' : 'غیرفعال ✕' ?></b></span>
        </div>

        <form id="dbForm" class="sys-form">
          <div class="sys-grid">
            <label>نوع ذخیره‌سازی (Driver)
              <select name="driver" id="dbDriverSelect">
                <option value="json" <?= $dbCfg['driver'] === 'json' ? 'selected' : '' ?>>JSON (بدون دیتابیس — سایت‌های سبک)</option>
                <option value="sqlite" <?= $dbCfg['driver'] === 'sqlite' ? 'selected' : '' ?> <?= empty($drivers['sqlite']) ? 'disabled' : '' ?>>SQLite (تک‌فایلی و سریع — پیشنهادی برای فروشگاه)</option>
                <option value="mysql" <?= $dbCfg['driver'] === 'mysql' ? 'selected' : '' ?> <?= empty($drivers['mysql']) ? 'disabled' : '' ?>>MySQL / MariaDB (فروشگاه‌های پرترافیک)</option>
              </select>
            </label>
            <label id="sqlPrefixWrap" class="<?= $dbCfg['driver'] === 'json' ? 'fi-hidden' : '' ?>">پیشوند جداول (Table Prefix)
              <input type="text" name="prefix" dir="ltr" value="<?= $e($dbCfg['prefix']) ?>" placeholder="fi_">
            </label>
          </div>
          <p id="jsonDbHint" class="sys-muted<?= $dbCfg['driver'] === 'json' ? '' : ' fi-hidden' ?>" style="margin:0">در حالت سبک فایل‌محور نیازی به ساخت یا اتصال دیتابیس در هاست نیست. در صورت تغییر به SQLite یا MySQL تنظیمات SQL خودکار نمایش داده می‌شوند.</p>

          <div id="mysqlFields" class="sys-grid" style="<?= $dbCfg['driver'] === 'mysql' ? '' : 'display:none' ?>">
            <label>هاست MySQL
              <input type="text" name="host" dir="ltr" value="<?= $e($dbCfg['host']) ?>" placeholder="127.0.0.1">
            </label>
            <label>پورت
              <input type="number" name="port" dir="ltr" value="<?= (int)$dbCfg['port'] ?>" placeholder="3306">
            </label>
            <label>نام دیتابیس
              <input type="text" name="database" dir="ltr" value="<?= $e($dbCfg['database']) ?>" placeholder="fastilie_db">
            </label>
            <label>نام کاربری دیتابیس
              <input type="text" name="username" dir="ltr" value="<?= $e($dbCfg['username']) ?>" placeholder="db_user">
            </label>
            <label>رمز عبور دیتابیس <?= !empty($dbCfg['has_password']) ? '(در حال حاضر ذخیره شده — برای حفظ قبلی خالی بگذارید)' : '' ?>
              <input type="password" name="password" dir="ltr" autocomplete="new-password" placeholder="••••••••">
            </label>
          </div>

          <div class="sys-actions">
            <button type="submit" class="sys-btn" id="saveDbBtn"><?= $dbCfg['driver'] === 'json' ? 'ذخیره حالت JSON' : 'ذخیره و آماده‌سازی خودکار دیتابیس' ?></button>
            <button type="button" class="sys-btn sec<?= $dbCfg['driver'] === 'json' ? ' fi-hidden' : '' ?>" id="testDbBtn">تست اتصال دیتابیس</button>
            <button type="button" class="sys-btn sec<?= $dbCfg['driver'] === 'json' ? ' fi-hidden' : '' ?>" id="migrateDbBtn">اجرای مجدد مایگریشن‌ها</button>
          </div>
        </form>
      </section>

      <!-- 2. Multi-Admin RBAC -->
      <section class="sys-card<?= $tabHidden('rbac') ?>" data-fi-tab-group="system" data-fi-tab-panel="rbac" id="rbac-section">
        <h2>مدیران و سطوح دسترسی (RBAC)</h2>
        <p class="sys-muted">برای اعضای تیم خود حساب کاربری با سطح دسترسی مشخص تعریف کنید تا بدون دسترسی به تنظیمات هسته و دیتابیس، سفارش‌ها یا محتوا را مدیریت کنند.</p>

        <h3 class="fi-sys-subhead" style="margin-top:8px;padding-top:10px">افزودن مدیر جدید</h3>
        <form id="createAdminForm" class="sys-form">
          <div class="sys-grid">
            <label>نام کاربری (انگلیسی کوچک، مثلاً sara_shop)
              <input type="text" name="username" dir="ltr" required placeholder="sara_shop">
            </label>
            <label>نام نمایشی
              <input type="text" name="name" placeholder="سارا رضایی">
            </label>
            <label>ایمیل (اختیاری)
              <input type="email" name="email" dir="ltr" placeholder="sara@example.com">
            </label>
            <label>نقش و سطح دسترسی
              <select name="role">
                <option value="shop_manager">اپراتور فروشگاه و سفارش‌ها</option>
                <option value="editor">نویسنده و ویرایشگر محتوا</option>
                <option value="admin">مدیر سایت (Admin)</option>
              </select>
              <?php if (function_exists('fi_module_enabled') && !fi_module_enabled('shop', FASTILIE_ROOT)): ?>
                <small style="display:block;margin-top:4px;color:var(--fi-warn,#b45309);">توجه: ماژول فروشگاه در حال حاضر غیرفعال است؛ برای مشاهده بخش سفارش‌ها و محصولات توسط اپراتور فروشگاه، پروفایل سایت را روی «فروشگاهی» بگذارید یا ماژول فروشگاه را فعال کنید.</small>
              <?php endif; ?>
            </label>
          </div>
          <label>رمز عبور قوی (حداقل ۸ کاراکتر، حروف بزرگ/کوچک، عدد و نماد)
            <input type="password" name="password" required autocomplete="new-password" placeholder="مثلاً Strong@1234">
          </label>
          <div class="sys-actions">
            <button type="submit" class="sys-btn">+ ساخت حساب مدیر جدید</button>
          </div>
        </form>

        <?php if ($admins): ?>
          <h3 class="fi-sys-subhead">مدیران فعلی سیستم (<?= count($admins) ?>)</h3>
          <div class="sys-list">
            <?php foreach ($admins as $adm): ?>
              <div class="sys-item">
                <div>
                  <b><?= $e($adm['name'] ?: $adm['username']) ?> (<code><?= $e($adm['username']) ?></code>)</b>
                  <div style="color:var(--fi-muted);margin-top:3px">
                    نقش: <b><?= $e(FASTILIE_ROLE_LABELS[$adm['role'] ?? 'editor'] ?? ($adm['role'] ?? '')) ?></b> ·
                    وضعیت: <b><?= ($adm['status'] ?? 'active') === 'active' ? 'فعال' : 'غیرفعال' ?></b> ·
                    آخرین ورود: <?= $e($fmtDate($adm['last_login_at'] ?? null)) ?>
                  </div>
                </div>
                <div class="sys-actions">
                  <button type="button" class="sys-btn sec edit-adm-btn" data-json="<?= $e(json_encode(['username'=>$adm['username'],'name'=>$adm['name']??'','role'=>$adm['role']??'editor','status'=>$adm['status']??'active'], JSON_UNESCAPED_UNICODE)) ?>">ویرایش</button>
                  <button type="button" class="sys-btn sec toggle-adm-btn"
                    data-username="<?= $e($adm['username']) ?>"
                    data-next="<?= ($adm['status'] ?? 'active') === 'active' ? 'disabled' : 'active' ?>">
                    <?= ($adm['status'] ?? 'active') === 'active' ? 'غیرفعال‌سازی' : 'فعال‌سازی' ?>
                  </button>
                  <button type="button" class="sys-btn danger del-adm-btn" data-username="<?= $e($adm['username']) ?>">حذف</button>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="fi-dash-empty" style="margin-top:14px">هنوز مدیر فرعی تعریف نشده است؛ از فرم بالا می‌توانید برای اعضای تیم حساب بسازید.</div>
        <?php endif; ?>
        <div id="editAdminBox" style="display:none;margin-top:14px;padding:16px;border:1px solid var(--fi-border);border-radius:12px;background:var(--fi-surface-alt)">
          <h3 id="editAdmTitle" style="margin:0 0 12px;font-size:15px">ویرایش مدیر</h3>
          <form id="editAdminForm" class="sys-form">
            <input type="hidden" name="username" value="">
            <div class="sys-grid">
              <label>نام نمایشی<input type="text" name="name"></label>
              <label>نقش<select name="role"><option value="shop_manager">اپراتور فروشگاه</option><option value="editor">نویسنده محتوا</option><option value="admin">مدیر سایت</option></select></label>
              <label>وضعیت<select name="status"><option value="active">فعال</option><option value="disabled">غیرفعال</option></select></label>
              <label>رمز عبور جدید (اختیاری)<input type="password" name="password" autocomplete="new-password" placeholder="خالی = بدون تغییر"></label>
            </div>
            <div class="sys-actions"><button type="submit" class="sys-btn">ذخیره تغییرات</button><button type="button" class="sys-btn sec" id="cancelEditAdmBtn">انصراف</button></div>
          </form>
        </div>
      </section>

      <section class="sys-card<?= $tabHidden('security') ?>" data-fi-tab-group="system" data-fi-tab-panel="security" id="login-gate-section">
        <h2>امنیت ورود پنل (تغییر آدرس ورود و نام کاربری مالک)</h2>
        <p class="sys-muted">برای جلوگیری از حملات خودکار به <code>/admin/</code>، یک آدرس ورود اختصاصی تعیین کنید تا مسیر <code>/admin/</code> برای کاربران غیرلاگین‌شده ۴۰۴ شود.</p>
        <?php $secCfg = function_exists('fi_security_read') ? fi_security_read(FASTILIE_ROOT) : ['admin_login_slug'=>'']; $ownU = function_exists('fi_owner_username') ? fi_owner_username(FASTILIE_ROOT) : 'owner'; ?>
        <form id="securityGateForm" class="sys-form">
          <div class="sys-grid">
            <label>نام کاربری مالک اصلی<input type="text" name="owner_username" dir="ltr" value="<?= $e($ownU) ?>" required></label>
            <label>آدرس اختصاصی ورود پنل (خالی = پیش‌فرض /admin/)<input type="text" name="admin_login_slug" dir="ltr" value="<?= $e($secCfg['admin_login_slug']) ?>" placeholder="مثلاً my-secret-panel"></label>
          </div>
          <div class="sys-actions"><button type="submit" class="sys-btn">ذخیره تنظیمات امنیتی ورود</button></div>
        </form>
      </section>
    <?php endif; ?>

    <!-- 3. Security Audit Log -->
    <section class="sys-card<?= $tabHidden('ops') ?>" data-fi-tab-group="system" data-fi-tab-panel="ops" id="audit-section">
      <h2>لاگ فعالیت‌های امنیتی (Audit Log)</h2>
      <p class="sys-muted">ثبت خودکار ورود مدیران، تغییر تنظیمات دیتابیس و تغییرات حساب‌های مدیریتی.</p>
      <?php if (!$logs): ?>
        <p class="sys-muted">هنوز رویدادی ثبت نشده است.</p>
      <?php else: ?>
        <div style="overflow:auto">
          <div class="fi-table-wrap"><table class="sys-table">
            <thead>
              <tr><th>زمان</th><th>مدیر</th><th>عملیات</th><th>هدف</th><th>جزئیات</th></tr>
            </thead>
            <tbody>
              <?php foreach ($logs as $lg): ?>
                <tr>
                  <td><?= $e($fmtDate($lg['created_at'] ?? null)) ?></td>
                  <td><code><?= $e($lg['admin_username'] ?? '') ?></code></td>
                  <td><b><?= $e($lg['action'] ?? '') ?></b></td>
                  <td><code><?= $e($lg['target'] ?? '—') ?></code></td>
                  <td><code><?= $e($lg['detail_json'] ?? '') ?></code></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table></div>
        </div>
      <?php endif; ?>
    </section>
  </main>

  <script nonce="<?= fi_csp_nonce() ?>">
    (() => {
      const csrf = <?= json_encode(fi_csrf()) ?>;
      const notice = document.getElementById('sysNotice');
      const showMsg = (msg, err = false) => {
        notice.textContent = msg;
        notice.className = 'sys-notice ' + (err ? 'err' : 'ok');
        window.scrollTo({ top: 0, behavior: 'smooth' });
      };
      const post = async (payload) => {
        const r = await fetch('/api/system.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
          body: JSON.stringify(payload),
        });
        const j = await r.json();
        if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'عملیات ناموفق بود');
        return j;
      };

      const driverSel = document.getElementById('dbDriverSelect');
      const mysqlFields = document.getElementById('mysqlFields');
      const sqlPrefixWrap = document.getElementById('sqlPrefixWrap');
      const jsonDbHint = document.getElementById('jsonDbHint');
      const testDbBtn = document.getElementById('testDbBtn');
      const migrateDbBtn = document.getElementById('migrateDbBtn');
      const saveDbBtn = document.getElementById('saveDbBtn');
      const syncDbFields = () => {
        if (!driverSel) return;
        const v = driverSel.value;
        const isJson = v === 'json';
        if (mysqlFields) mysqlFields.style.display = v === 'mysql' ? '' : 'none';
        sqlPrefixWrap?.classList.toggle('fi-hidden', isJson);
        jsonDbHint?.classList.toggle('fi-hidden', !isJson);
        testDbBtn?.classList.toggle('fi-hidden', isJson);
        migrateDbBtn?.classList.toggle('fi-hidden', isJson);
        if (saveDbBtn) saveDbBtn.textContent = isJson ? 'ذخیره حالت JSON' : 'ذخیره و آماده‌سازی خودکار دیتابیس';
      };
      driverSel?.addEventListener('change', syncDbFields);
      syncDbFields();

      const readDbForm = () => {
        const fd = new FormData(document.getElementById('dbForm'));
        return {
          driver: fd.get('driver') || 'json',
          prefix: fd.get('prefix') || 'fi_',
          host: fd.get('host') || '127.0.0.1',
          port: parseInt(fd.get('port') || '3306', 10),
          database: fd.get('database') || '',
          username: fd.get('username') || '',
          password: fd.get('password') || '',
        };
      };

      document.getElementById('testDbBtn')?.addEventListener('click', async () => {
        try {
          const j = await post({ action: 'db_test', ...readDbForm() });
          showMsg(j.message || 'اتصال برقرار شد.');
        } catch (err) { showMsg(err.message, true); }
      });

      
      document.getElementById('maintForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.currentTarget);
        try {
          const j = await post({ action: 'maintenance_set', enabled: fd.get('enabled') === 'on', message: (fd.get('message') || '').toString() });
          showMsg(j.message || 'ذخیره شد.');
          if (window.FastilieUX && window.FastilieUX.toast) window.FastilieUX.toast(j.message || 'ذخیره شد.');
        } catch (err) { showMsg(err.message, true); }
      });

      document.getElementById('dbForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
          const j = await post({ action: 'db_save', ...readDbForm() });
          showMsg(j.message || 'ذخیره شد.');
          setTimeout(() => location.reload(), 700);
        } catch (err) { showMsg(err.message, true); }
      });

      document.getElementById('migrateDbBtn')?.addEventListener('click', async () => {
        try {
          const j = await post({ action: 'db_migrate' });
          showMsg(j.message || 'مایگریشن انجام شد.');
        } catch (err) { showMsg(err.message, true); }
      });

      document.getElementById('createAdminForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.currentTarget);
        try {
          const j = await post({
            action: 'admin_create',
            username: fd.get('username') || '',
            name: fd.get('name') || '',
            email: fd.get('email') || '',
            role: fd.get('role') || 'editor',
            password: fd.get('password') || '',
          });
          showMsg(j.message || 'مدیر ساخته شد.');
          setTimeout(() => { location.href = '/admin/system.php?tab=rbac&_t=' + Date.now(); }, 500);
        } catch (err) { showMsg(err.message, true); }
      });

      document.querySelectorAll('.toggle-adm-btn').forEach((btn) => {
        btn.addEventListener('click', async () => {
          try {
            const j = await post({ action: 'admin_update', username: btn.dataset.username, status: btn.dataset.next });
            showMsg(j.message || 'وضعیت تغییر کرد.');
            location.href = '/admin/system.php?tab=rbac&_t=' + Date.now();
          } catch (err) { showMsg(err.message, true); }
        });
      });

      document.querySelectorAll('.del-adm-btn').forEach((btn) => {
        btn.addEventListener('click', async () => {
          if (!(window.FastilieUX ? await window.FastilieUX.confirm('حساب مدیر ' + btn.dataset.username + ' حذف شود؟', { confirmText: 'تأیید', danger: true }) : confirm('حساب مدیر ' + btn.dataset.username + ' حذف شود؟'))) return;
          try {
            const j = await post({ action: 'admin_delete', username: btn.dataset.username });
            showMsg(j.message || 'حذف شد.');
            location.href = '/admin/system.php?tab=rbac&_t=' + Date.now();
          } catch (err) { showMsg(err.message, true); }
        });
      });


      let pendingTotpSecret = '';
      document.getElementById('totpSetupBtn')?.addEventListener('click', async () => {
        try {
          const j = await post({ action: 'totp_setup' });
          pendingTotpSecret = j.secret || '';
          const secEl = document.getElementById('totpSecretInput');
          const uriEl = document.getElementById('totpUriInput');
          const qrImg = document.getElementById('totpQrImg');
          if (secEl) secEl.value = pendingTotpSecret;
          if (uriEl) uriEl.value = j.uri || '';
          if (qrImg && j.qr_data_uri) qrImg.src = j.qr_data_uri;
          const box = document.getElementById('totpSetupBox');
          if (box) box.style.display = 'block';
        } catch (err) { showMsg(err.message, true); }
      });

      document.getElementById('totpEnableForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.currentTarget);
        try {
          const j = await post({ action: 'totp_enable', secret: pendingTotpSecret, code: (fd.get('code') || '').toString() });
          showMsg(j.message || '2FA فعال شد.');
          const recList = document.getElementById('totpRecoveryList');
          const recBox = document.getElementById('totpRecoveryBox');
          if (recList && recBox && Array.isArray(j.recovery_codes)) {
            recList.textContent = j.recovery_codes.join('\n');
            recBox.style.display = 'block';
          } else {
            location.reload();
          }
        } catch (err) { showMsg(err.message, true); }
      });

      document.getElementById('totpRegenBtn')?.addEventListener('click', async () => {
        try {
          const j = await post({ action: 'totp_regenerate_recovery' });
          showMsg(j.message || 'کدهای بازیابی جدید ساخته شدند.');
          const recList = document.getElementById('totpRecoveryList');
          const recBox = document.getElementById('totpRecoveryBox');
          if (recList && recBox && Array.isArray(j.recovery_codes)) {
            recList.textContent = j.recovery_codes.join('\n');
            recBox.style.display = 'block';
          }
        } catch (err) { showMsg(err.message, true); }
      });

      document.getElementById('totpDisableBtn')?.addEventListener('click', async () => {
        if (!(window.FastilieUX ? await window.FastilieUX.confirm('ورود دومرحله‌ای (2FA) غیرفعال شود؟', { confirmText: 'غیرفعال‌سازی', danger: true }) : confirm('غیرفعال شود؟'))) return;
        try {
          const j = await post({ action: 'totp_disable' });
          showMsg(j.message || '2FA غیرفعال شد.');
          setTimeout(() => location.reload(), 600);
        } catch (err) { showMsg(err.message, true); }
      });

      document.getElementById('totpRecoveryDoneBtn')?.addEventListener('click', () => location.reload());

      document.getElementById('ownerPassForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.currentTarget);
        try {
          const j = await post({ action: 'owner_change_password', current_password: (fd.get('current_password') || '').toString(), new_password: (fd.get('new_password') || '').toString() });
          showMsg(j.message || 'رمز عبور مالک تغییر یافت.');
          e.currentTarget.reset();
        } catch (err) { showMsg(err.message, true); }
      });

      document.getElementById('createBackupBtn')?.addEventListener('click', async () => {
        try {
          const r = await fetch('/api/system.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({ action: 'create_backup' }) });
          const j = await r.json();
          if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'خطا');
          location.reload();
        } catch (err) { showMsg(err.message, true); }
      });
      document.getElementById('restoreBackupForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!(window.FastilieUX ? await window.FastilieUX.confirm('آیا از بازیابی این بکاپ مطمئن هستید؟', { confirmText: 'تأیید', danger: true }) : confirm('آیا از بازیابی این بکاپ مطمئن هستید؟'))) return;
        const fd = new FormData(e.currentTarget);
        fd.append('action', 'restore_backup');
        try {
          const r = await fetch('/api/system.php', { method: 'POST', headers: { 'X-CSRF-Token': csrf }, body: fd });
          const j = await r.json();
          if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'خطا');
          showMsg(j.message || 'بازیابی انجام شد.');
          setTimeout(() => location.reload(), 1200);
        } catch (err) { showMsg(err.message, true); }
      });
    })();
  </script>
<?php fi_admin_shell_end(['/assets/system-admin-ext.js?v=' . rawurlencode(FASTILIE_VERSION)]); ?>
