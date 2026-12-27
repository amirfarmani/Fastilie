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

$settings = fi_users_settings_read(FASTILIE_ROOT);
$channels = fi_users_recovery_channels($settings);
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
require_once dirname(__DIR__, 2) . '/admin/layout.php';

fi_admin_shell_start('کاربران و مشتریان', 'users', ['subtitle' => 'مدیریت حساب مشتریان، تنظیمات ورود و بازیابی رمز عبور با لینک یک‌بارمصرف']);
?>
<main class="u-wrap">
    <?php if (!$channels['any']): ?>
      <div class="u-warn">
        <b>هشدار بازیابی رمز عبور:</b> هنوز هیچ کانال ایمیل (SMTP) یا پنل پیامکی فعال نشده است. اگر کاربری رمز عبور خود را فراموش کند، نمی‌تواند به‌صورت خودکار رمز را بازیابی کند و فقط می‌توانید از دکمه <b>«لینک بازیابی دستی»</b> در لیست کاربران زیر برای او لینک یک‌بارمصرف ۱ ساعته بسازید.
      </div>
    <?php else: ?>
      <div class="u-ok-banner">
        بازیابی خودکار رمز عبور فعال است
        (<?= $channels['email'] ? 'ایمیل ✓' : 'ایمیل ✕' ?> · <?= $channels['sms'] ? 'پیامک ✓' : 'پیامک ✕' ?>).
      </div>
    <?php endif; ?>

    <div id="notice" class="u-notice" role="status" aria-live="polite"></div>

    <!-- 1. Users list -->
    <?php $canUserSiteCfg = !function_exists('fi_admin_can') || fi_admin_can('site'); ?>
<div class="fi-tabs" data-fi-tabs="users" role="tablist">
  <button type="button" class="fi-tab active" data-fi-tab-target="list">لیست کاربران و مشتریان</button>
  <?php if ($canUserSiteCfg): ?>
  <button type="button" class="fi-tab" data-fi-tab-target="recovery">تنظیمات ایمیل و پیامک</button>
  <button type="button" class="fi-tab" data-fi-tab-target="guide">راهنمای اتصال قالب</button>
  <?php endif; ?>
</div>
<section class="u-card" data-fi-tab-group="users" data-fi-tab-panel="list">
      <h1>کاربران ثبت‌نام‌شده (<?= count($users) ?>)</h1>
      <p class="u-muted">کاربران می‌توانند با ایمیل یا شماره موبایل ثبت‌نام و وارد شوند و پروفایل کامل خود را ویرایش کنند.</p>
      <?php if (!$users): ?>
        <p class="u-muted">هنوز کاربری ثبت‌نام نکرده است.</p>
      <?php else: ?>
        <div class="u-list">
          <?php foreach ($users as $u): ?>
            <div class="u-item">
              <div>
                <b><?= $e($u['name'] ?: 'بدون نام') ?> <span class="u-badge <?= ($u['status'] ?? 'active') !== 'active' ? 'off' : '' ?>"><?= ($u['status'] ?? 'active') === 'active' ? 'فعال' : 'غیرفعال' ?></span></b>
                <small>
                  <?= $u['email'] ? 'ایمیل: ' . $e($u['email']) : '' ?>
                  <?= ($u['email'] && $u['mobile']) ? ' · ' : '' ?>
                  <?= $u['mobile'] ? 'موبایل: ' . $e($u['mobile']) : '' ?>
                  · ثبت‌نام: <?= $e(substr((string)($u['created_at'] ?? ''), 0, 10)) ?>
                </small>
                <?php if (!empty($u['bio'])): ?><small>بیوگرافی: <?= $e(mb_substr((string)$u['bio'], 0, 100)) ?></small><?php endif; ?>
              </div>
              <div class="u-actions fi-row-actions">
                <button type="button" class="u-btn sec" data-reset-link="<?= $e($u['id']) ?>">لینک بازیابی دستی</button>
                <button type="button" class="u-btn sec" data-toggle-user="<?= $e($u['id']) ?>"><?= ($u['status'] ?? 'active') === 'active' ? 'غیرفعال‌سازی' : 'فعال‌سازی' ?></button>
                <button type="button" class="u-btn danger" data-delete-user="<?= $e($u['id']) ?>">حذف</button>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <!-- 2. Recovery Settings (Email SMTP & SMS) -->
    <section class="u-card fi-tab-hidden" data-fi-tab-group="users" data-fi-tab-panel="recovery">
      <h2>تنظیمات بازیابی رمز عبور (ایمیل و پیامک)</h2>
      <p class="u-muted">تنظیم این بخش اختیاری است، اما برای بازیابی خودکار رمز عبور توسط کاربران باید حداقل یکی از کانال‌های ایمیل (SMTP) یا پیامک را فعال کنید.</p>
      <form id="recoveryForm" class="u-form">
        <div class="u-grid">
          <div class="u-card" style="margin:0;background:var(--fi-surface-alt)">
            <div class="fi-rec-head">
              <h2 style="margin:0">کانال ایمیل (SMTP / PHP mail)</h2>
              <span id="emailStatusBadge" class="fi-rec-badge<?= !empty($settings['email']['enabled']) ? ' on' : '' ?>"><?= !empty($settings['email']['enabled']) ? 'فعال' : 'غیرفعال' ?></span>
            </div>
            <div class="u-form">
              <label class="u-check"><input type="checkbox" id="emailEnabledChk" name="email_enabled" <?= !empty($settings['email']['enabled']) ? 'checked' : '' ?>> فعال‌سازی ارسال ایمیل</label>
              <div id="smtpFieldsWrap" class="fi-rec-fields<?= !empty($settings['email']['enabled']) ? '' : ' is-off' ?>">
              <label>روش ارسال
                <select name="email_mode">
                  <option value="smtp" <?= ($settings['email']['mode'] ?? 'smtp') === 'smtp' ? 'selected' : '' ?>>SMTP (پیشنهادی برای cPanel/DirectAdmin)</option>
                  <option value="php_mail" <?= ($settings['email']['mode'] ?? '') === 'php_mail' ? 'selected' : '' ?>>تابع پیش‌فرض PHP mail()</option>
                </select>
              </label>
              <label>هاست SMTP<input name="email_host" value="<?= $e($settings['email']['host'] ?? '') ?>" placeholder="mail.yourdomain.com"></label>
              <div class="u-grid">
                <label>پورت<input name="email_port" type="number" value="<?= (int)($settings['email']['port'] ?? 587) ?>"></label>
                <label>رمزنگاری
                  <select name="email_encryption">
                    <option value="tls" <?= ($settings['email']['encryption'] ?? 'tls') === 'tls' ? 'selected' : '' ?>>STARTTLS (587)</option>
                    <option value="ssl" <?= ($settings['email']['encryption'] ?? '') === 'ssl' ? 'selected' : '' ?>>SSL (465)</option>
                    <option value="none" <?= ($settings['email']['encryption'] ?? '') === 'none' ? 'selected' : '' ?>>بدون رمزنگاری</option>
                  </select>
                </label>
              </div>
              <label>نام کاربری SMTP<input name="email_username" value="<?= $e($settings['email']['username'] ?? '') ?>" placeholder="noreply@yourdomain.com"></label>
              <label>رمز عبور SMTP<input name="email_password" type="password" placeholder="<?= !empty($settings['email']['password']) ? 'ذخیره‌شده (برای تغییر وارد کنید)' : 'رمز ایمیل' ?>"></label>
              <label>ایمیل فرستنده (From)<input name="email_from_email" value="<?= $e($settings['email']['from_email'] ?? '') ?>" placeholder="noreply@yourdomain.com"></label>
              <label>نام فرستنده<input name="email_from_name" value="<?= $e($settings['email']['from_name'] ?? 'Fastilie') ?>"></label>
              <div class="u-actions">
                <input id="testEmailTo" type="email" placeholder="ایمیل مقصد برای تست" style="flex:1">
                <button type="button" id="testEmailBtn" class="u-btn sec">ارسال ایمیل تست</button>
              </div>
              </div>
            </div>
          </div>

          <div class="u-card" style="margin:0;background:var(--fi-surface-alt)">
            <div class="fi-rec-head">
              <h2 style="margin:0">کانال پیامک (پنل پیامکی / وب‌هوک)</h2>
              <span id="smsStatusBadge" class="fi-rec-badge<?= !empty($settings['sms']['enabled']) ? ' on' : '' ?>"><?= !empty($settings['sms']['enabled']) ? 'فعال' : 'غیرفعال' ?></span>
            </div>
            <div class="u-form">
              <label class="u-check"><input type="checkbox" id="smsEnabledChk" name="sms_enabled" <?= !empty($settings['sms']['enabled']) ? 'checked' : '' ?>> فعال‌سازی ارسال پیامک</label>
              <div id="smsFieldsWrap" class="fi-rec-fields<?= !empty($settings['sms']['enabled']) ? '' : ' is-off' ?>">
              <label>سرویس‌دهنده
                <select name="sms_provider" id="smsProviderSel">
                  <option value="kavenegar" <?= ($settings['sms']['provider'] ?? '') === 'kavenegar' ? 'selected' : '' ?>>کاوه‌نگار (Kavenegar)</option>
                  <option value="ippanel" <?= ($settings['sms']['provider'] ?? '') === 'ippanel' ? 'selected' : '' ?>>IPPanel / فرازاس‌ام‌اس</option>
                  <option value="smsir" <?= ($settings['sms']['provider'] ?? '') === 'smsir' ? 'selected' : '' ?>>SMS.ir</option>
                  <option value="custom" <?= ($settings['sms']['provider'] ?? 'custom') === 'custom' ? 'selected' : '' ?>>وب‌هوک / API سفارشی</option>
                </select>
              </label>
              <label>کلید API<input name="sms_api_key" type="password" placeholder="<?= !empty($settings['sms']['api_key']) ? 'ذخیره‌شده (برای تغییر وارد کنید)' : 'API Key' ?>"></label>
              <div class="u-grid">
                <label>خط فرستنده<input name="sms_sender" value="<?= $e($settings['sms']['sender'] ?? '') ?>" placeholder="3000..."></label>
                <label>نام الگو / Template ID<input name="sms_pattern" value="<?= $e($settings['sms']['pattern'] ?? '') ?>" placeholder="verify / 100000"></label>
              </div>
              <div id="smsCustomWrap" class="fi-rec-fields<?= ($settings['sms']['provider'] ?? 'custom') === 'custom' ? '' : ' is-off' ?>" style="padding-top:0;border-top:0">
                <label>آدرس API سفارشی (برای حالت وب‌هوک)<input name="sms_custom_url" value="<?= $e($settings['sms']['custom_url'] ?? '') ?>" placeholder="https://api.example.com/sms"></label>
                <label>بدنه درخواست سفارشی (متغیرها: {{mobile}} و {{code}})<textarea name="sms_custom_body" rows="2"><?= $e($settings['sms']['custom_body'] ?? '{"mobile":"{{mobile}}","code":"{{code}}"}') ?></textarea></label>
                <label>هدرهای سفارشی (هر هدر در یک خط)<textarea name="sms_custom_headers" rows="2" placeholder="Authorization: Bearer ..."><?= $e($settings['sms']['custom_headers'] ?? '') ?></textarea></label>
              </div>
              <div class="u-actions">
                <input id="testSmsTo" type="text" placeholder="09123456789" style="flex:1">
                <button type="button" id="testSmsBtn" class="u-btn sec">ارسال پیامک تست</button>
              </div>
              </div>
            </div>
          </div>
        </div>

        <div class="u-grid">
          <label>مسیر صفحه تغییر رمز عبور در سایت<input name="reset_page_url" value="<?= $e($settings['reset_page_url'] ?? '/reset-password/') ?>" placeholder="/reset-password/"></label>
          <label>پیام راهنما در صورت غیرفعال بودن بازیابی خودکار<input name="support_note" value="<?= $e($settings['support_note'] ?? '') ?>"></label>
        </div>

        <div class="u-actions">
          <button type="submit" class="u-btn">ذخیره تنظیمات بازیابی</button>
        </div>
      </form>
    </section>

    <!-- 3. AI HTML Integration Reference -->
    <section class="u-card fi-tab-hidden" data-fi-tab-group="users" data-fi-tab-panel="guide">
      <div class="fi-rec-head" style="flex-wrap:wrap">
        <h2 style="margin:0">قرارداد اتصال صفحات HTML ساخته‌شده با هوش مصنوعی</h2>
        <a href="/admin/site.php?tab=integration" class="u-btn sec">رفتن به مرکز اتصال قالب و همه اسنیپت‌ها</a>
      </div>
      <p class="u-muted">هنگام تبدیل طراحی UI/SVG به HTML، کافی است این ویژگی‌ها را روی فرم‌ها و عناصر قرار دهید و صفحه را از بخش «مدیریت صفحه‌به‌صفحه» آپلود کنید تا Fastilie به‌صورت خودکار <code>/assets/auth.js</code> را به آن متصل کند:</p>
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
  </main>

  
  <script nonce="<?= fi_csp_nonce() ?>">
    (() => {
      const notice = document.getElementById('notice');
      const show = (msg, err = false) => {
        notice.textContent = msg;
        notice.className = 'u-notice ' + (err ? 'err' : 'ok');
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

      document.getElementById('recoveryForm').addEventListener('submit', async (e) => {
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

      document.getElementById('testEmailBtn').addEventListener('click', async () => {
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

      document.getElementById('testSmsBtn').addEventListener('click', async () => {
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
