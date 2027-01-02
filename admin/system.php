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

fi_admin_shell_start('دیتابیس، مدیران و بکاپ', 'system', ['subtitle' => 'مدیریت نوع ذخیره‌سازی، مدیران، پشتیبان‌گیری کامل و گزارش‌های امنیتی']);
?>
<div class="sys-wrap">
    <div id="sysNotice" class="sys-notice" role="status" aria-live="polite"></div>

    <?php if ($isOwner): ?>
    <?php fi_settings_hub_nav($activeSysTab, true); ?>
    <?php
      $maintOn = !empty($maint['enabled']);
      $isTopGridVis = ($activeSysTab === 'db' || $activeSysTab === 'ops');
    ?>
    <div class="sys-v2-top-grid<?= $isTopGridVis ? '' : ' fi-tab-hidden' ?>" data-fi-tab-group="system" data-fi-tab-panel="db ops">
          <?php include __DIR__ . '/views/db-status-card.php'; ?>
      <section class="fi-card sys-v2-card<?= ($activeSysTab !== 'db' && $activeSysTab !== 'ops') ? ' fi-tab-hidden' : '' ?>" data-fi-tab-group="system" data-fi-tab-panel="db ops" id="maintenance-section">
        <div class="sys-v2-card-hd">
          <div>
            <h2>حالت تعمیر و نگهداری</h2>
            <p class="sys-v2-sub">هنگام آپلود نسخه جدید یا بازیابی بکاپ فعال کنید تا ثبت سفارش جدید موقتاً متوقف شود.</p>
          </div>
          <span class="sys-v2-pill<?= $maintOn ? ' is-warn' : ' is-ok' ?>" id="maintStatusBadge"><?= $maintOn ? 'در حالت تعمیر' : 'در دسترس عموم' ?></span>
        </div>
        <form id="maintForm" class="sys-v2-maint-form">
          <label class="sys-v2-switch-box">
            <span class="sys-v2-switch-copy">
              <strong>فعال‌سازی حالت تعمیر و نگهداری</strong>
              <span>دسترسی پنل مدیریت همچنان باز می‌ماند</span>
            </span>
            <span class="sys-v2-switch">
              <input type="checkbox" name="enabled" id="maintEnabledChk" <?= $maintOn ? 'checked' : '' ?>>
              <span class="sys-v2-switch-track" aria-hidden="true"></span>
            </span>
          </label>
          <div class="sys-v2-divider"></div>
          <label class="sys-v2-msg-field">
            <span>پیام نمایش به کاربران</span>
            <input type="text" dir="rtl" name="message" class="sys-v2-pill-input" value="<?= $e($maint['message'] ?? '') ?>" placeholder="در حال انجام بهبودهای فنی و ارتقای خدمات هستیم. لطفاً چند دقیقه دیگر دوباره سر بزنید.">
          </label>
          <label class="sys-v2-msg-field">
            <span>زمان تقریبی بازگشت</span>
            <input type="text" dir="rtl" name="eta" class="sys-v2-pill-input" value="<?= $e($maint['eta'] ?? 'حدود ۳۰ دقیقه دیگر') ?>" placeholder="مثلاً: حدود ۳۰ دقیقه دیگر">
          </label>
          <div class="sys-v2-maint-actions">
            <button type="submit" class="sys-v2-sec-pill">ذخیره تنظیمات تعمیرات</button>
          </div>
        </form>
      </section>
    </div>
    <?php endif; ?>

    <!-- 3. Security & System Audit Log (Editorial v2) -->
    <?php
      $faAuditNum = static fn($v): string => strtr((string)$v, ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']);
      $classifyAudit = static function (string $act): array {
        $a = strtolower(trim($act));
        if (str_contains($a, 'update') || str_contains($a, 'upgrade') || str_contains($a, 'core')) {
          return ['cat' => 'update', 'label' => 'به‌روزرسانی هسته', 'tone' => 'ok'];
        }
        if (str_contains($a, 'login') || str_contains($a, 'auth') || str_contains($a, 'totp') || str_contains($a, 'pass') || str_contains($a, 'security')) {
          return ['cat' => 'auth', 'label' => str_contains($a, 'login') ? 'ورود به پنل' : 'ورود و امنیت', 'tone' => 'neutral'];
        }
        if (str_contains($a, 'backup') || str_contains($a, 'db')) {
          return ['cat' => 'update', 'label' => 'پایگاه داده و بکاپ', 'tone' => 'ok'];
        }
        if (str_contains($a, 'maint')) {
          return ['cat' => 'auth', 'label' => 'حالت تعمیر', 'tone' => 'neutral'];
        }
        return ['cat' => 'auth', 'label' => $act !== '' ? $act : 'عملیات سیستم', 'tone' => 'neutral'];
      };
      $formatAuditSummary = static function (array $lg): string {
        $raw = trim((string)($lg['detail_json'] ?? ''));
        $target = trim((string)($lg['target'] ?? ''));
        if ($raw !== '' && ($raw[0] === '{' || $raw[0] === '[')) {
          $dec = json_decode($raw, true);
          if (is_array($dec)) {
            $parts = [];
            if (isset($dec['role']) && count($dec) === 1 && str_contains(strtolower((string)($lg['action'] ?? '')), 'login')) {
              $rLbl = (defined('FASTILIE_ROLE_LABELS') && isset(FASTILIE_ROLE_LABELS[(string)$dec['role']])) ? FASTILIE_ROLE_LABELS[(string)$dec['role']] : (string)$dec['role'];
              return 'ورود موفق با نقش ' . $rLbl;
            }
            foreach ($dec as $k => $v) {
              if (is_scalar($v) && (string)$v !== '') $parts[] = $k . ': ' . (string)$v;
            }
            if ($parts) return implode(' · ', array_slice($parts, 0, 4));
          }
        }
        if ($raw !== '') return $raw;
        return $target !== '' ? $target : 'ثبت خودکار رویداد سیستم';
      };
    ?>
    <section class="fi-card sys-v2-card sys-v2-audit-card<?= ($activeSysTab !== 'db' && $activeSysTab !== 'ops') ? ' fi-tab-hidden' : '' ?>" data-fi-tab-group="system" data-fi-tab-panel="db ops" id="audit-section">
      <div class="sys-v2-card-hd sys-v2-audit-hd">
        <div>
          <h2>لاگ فعالیت‌های امنیتی و سیستم</h2>
          <p class="sys-v2-sub">ثبت خودکار ورود مدیران، به‌روزرسانی هسته و تغییرات حساس سیستم</p>
        </div>
        <div class="sys-v2-log-filters" id="sysAuditFilters" role="group" aria-label="فیلتر لاگ‌ها">
          <button type="button" class="sys-v2-chip active" data-audit-filter="all">همه (<?= $e($faAuditNum(count($logs))) ?>)</button>
          <button type="button" class="sys-v2-chip" data-audit-filter="update">به‌روزرسانی هسته</button>
          <button type="button" class="sys-v2-chip" data-audit-filter="auth">ورود و امنیت</button>
        </div>
      </div>
      <?php if (!$logs): ?>
        <p class="sys-v2-empty">هنوز رویداد امنیتی یا سیستمی ثبت نشده است.</p>
      <?php else: ?>
        <div class="fi-table-wrap">
          <table class="sys-v2-log-table" id="sysAuditTable" data-fi-paginate="10">
            <thead>
              <tr>
                <th>زمان</th>
                <th>انجام‌دهنده</th>
                <th>عملیات</th>
                <th>خلاصه تغییرات</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($logs as $lg):
                $meta = $classifyAudit((string)($lg['action'] ?? ''));
                $actorRaw = trim((string)($lg['admin_username'] ?? ''));
                $actorLbl = ($actorRaw === '' || $actorRaw === 'owner' || $actorRaw === 'admin') ? 'مدیر اصلی' : $actorRaw;
              ?>
                <tr data-audit-cat="<?= $e($meta['cat']) ?>">
                  <td class="sys-v2-log-time"><?= $e($fmtDate($lg['created_at'] ?? null)) ?></td>
                  <td><span class="sys-v2-actor-pill"><?= $e($actorLbl) ?></span></td>
                  <td><span class="sys-v2-op-pill is-<?= $e($meta['tone']) ?>"><?= $e($meta['label']) ?></span></td>
                  <td class="sys-v2-log-summary"><?= $e($formatAuditSummary($lg)) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <?php if ($isOwner): ?>
    <?php
      $secCfg = function_exists('fi_security_read') ? fi_security_read(FASTILIE_ROOT) : ['admin_login_slug' => ''];
      $ownU = function_exists('fi_owner_username') ? fi_owner_username(FASTILIE_ROOT) : 'owner';
      $siteSecCfg = function_exists('fi_config') ? fi_config(false, FASTILIE_ROOT) : [];
      $ownDispName = trim((string)($siteSecCfg['owner_display_name'] ?? ''));
      $curAvatarUrl = trim((string)($siteSecCfg['admin_avatar'] ?? ''));
      $avatarPresets = [
        ['id' => 'cat', 'label' => 'گربه', 'url' => '/assets/avatars/cat.webp'],
        ['id' => 'panda', 'label' => 'پاندا', 'url' => '/assets/avatars/panda.webp'],
        ['id' => 'whale', 'label' => 'نهنگ', 'url' => '/assets/avatars/whale.webp'],
        ['id' => 'penguin', 'label' => 'پنگوئن', 'url' => '/assets/avatars/penguin.webp'],
        ['id' => 'octopus', 'label' => 'هشت‌پا', 'url' => '/assets/avatars/octopus.webp'],
        ['id' => 'fox', 'label' => 'روباه', 'url' => '/assets/avatars/fox.webp'],
        ['id' => 'owl', 'label' => 'جغد', 'url' => '/assets/avatars/owl.webp'],
        ['id' => 'bunny', 'label' => 'خرگوش', 'url' => '/assets/avatars/bunny.webp'],
      ];
      $activeAvatarLabel = 'پیش‌فرض';
      $activeAvatarId = '';
      foreach ($avatarPresets as $_ap) {
        if ($curAvatarUrl === $_ap['url']) {
          $activeAvatarLabel = $_ap['label'];
          $activeAvatarId = $_ap['id'];
          break;
        }
      }
      if ($curAvatarUrl !== '' && $activeAvatarId === '') {
        $activeAvatarLabel = 'سفارشی';
      }
      $hostPreview = (string)($_SERVER['HTTP_HOST'] ?? 'site.ir');
      $slugCur = trim((string)($secCfg['admin_login_slug'] ?? ''));
      $loginUrlPreview = $hostPreview . '/' . ($slugCur !== '' ? $slugCur : 'admin') . '/';
      $ownInitial = mb_strtoupper(mb_substr($ownDispName !== '' ? $ownDispName : ($ownU !== '' ? $ownU : 'م'), 0, 1));
    ?>
    <div class="sec-v2-shell<?= $tabHidden('security') ?>" data-fi-tab-group="system" data-fi-tab-panel="security">
      <div class="sec-v2-topbar">
        <span class="sec-v2-owner-chip"><?= fi_icon('lock', 14) ?><span>فقط قابل مشاهده توسط مدیر اصلی</span></span>
      </div>

      <div class="fi-card sec-v2-card">
        <!-- Section 1: Owner Profile, Avatar & Login URL -->
        <section class="sec-v2-row" id="login-gate-section">
          <div class="sec-v2-aside">
            <div class="sec-v2-aside-hd">
              <h2>پروفایل، هویت و مسیر ورود مالک</h2>
              <span class="sec-v2-tag" id="secAvatarBadge"><?= $e($activeAvatarLabel) ?></span>
            </div>
            <p class="sec-v2-sub">نام نمایشی، آواتار، نام کاربری و نشانی اختصاصی ورود به پنل مالک در این بخش مدیریت می‌شود.</p>
          </div>

          <div class="sec-v2-main">
            <form id="securityGateForm" class="sec-v2-form">
              <input type="hidden" name="admin_avatar" id="secAvatarInput" value="<?= $e($curAvatarUrl) ?>">

              <div class="sec-v2-identity-row">
                <div class="sec-v2-preview-wrap" id="secAvatarPreview" data-avatar-id="<?= $e($activeAvatarId) ?>">
                  <?php if ($curAvatarUrl !== ''): ?>
                    <img src="<?= $e($curAvatarUrl) ?>" alt="آواتار مالک" class="sec-v2-preview-img" id="secAvatarPreviewImg">
                  <?php else: ?>
                    <span class="sec-v2-preview-init" id="secAvatarPreviewInit"><?= $e($ownInitial) ?></span>
                  <?php endif; ?>
                </div>
                <label class="sec-v2-field sec-v2-field--grow">
                  <span class="sec-v2-field-hd">
                    <span>نام نمایشی مالک</span>
                    <span class="sec-v2-hint-inline">PNG، JPG یا WebP تا ۲ مگابایت</span>
                  </span>
                  <input type="text" name="owner_display_name" id="secOwnerDispName" class="sec-v2-input" value="<?= $e($ownDispName) ?>" placeholder="مثلاً سارا کریمی">
                </label>
              </div>

              <div class="sec-v2-avatar-picker" id="secAvatarPicker" role="radiogroup" aria-label="انتخاب آواتار مالک">
                <?php foreach ($avatarPresets as $ap):
                  $isSel = ($curAvatarUrl === $ap['url']);
                ?>
                  <button type="button" class="sec-v2-av-item<?= $isSel ? ' is-selected' : '' ?>" data-avatar-url="<?= $e($ap['url']) ?>" data-avatar-id="<?= $e($ap['id']) ?>" data-avatar-label="<?= $e($ap['label']) ?>" aria-pressed="<?= $isSel ? 'true' : 'false' ?>">
                    <span class="sec-v2-av-circle">
                      <span class="fl-avatar-anim fl-avatar-anim--<?= $e($ap['id']) ?>" aria-hidden="true"></span>
                    </span>
                    <span class="sec-v2-av-lbl"><?= $e($ap['label']) ?></span>
                  </button>
                <?php endforeach; ?>
                <button type="button" class="sec-v2-av-item sec-v2-av-item--upload" id="secAvatarUploadBtn">
                  <span class="sec-v2-av-circle sec-v2-av-circle--dashed"><?= fi_icon('upload-cloud', 18) ?></span>
                  <span class="sec-v2-av-lbl">آپلود</span>
                </button>
                <input type="file" id="secAvatarFileInp" accept="image/png,image/jpeg,image/webp" data-no-dropzone="1" hidden>
              </div>

              <div class="sec-v2-grid-2">
                <label class="sec-v2-field">
                  <span>نام کاربری مالک اصلی</span>
                  <input type="text" name="owner_username" dir="ltr" class="sec-v2-input" value="<?= $e($ownU) ?>" required>
                </label>
                <label class="sec-v2-field">
                  <span>آدرس اختصاصی ورود پنل</span>
                  <input type="text" name="admin_login_slug" id="secLoginSlugInp" dir="ltr" class="sec-v2-input" value="<?= $e($slugCur) ?>" placeholder="my-secret-panel">
                </label>
              </div>

              <div class="sec-v2-profile-foot">
                <span class="sec-v2-url-pill" id="secLoginUrlPreview" data-host="<?= $e($hostPreview) ?>">
                  نشانی ورود: <bdi dir="ltr"><?= $e($loginUrlPreview) ?></bdi>
                </span>
                <button type="submit" class="sec-v2-dark-pill" id="saveSecProfileBtn">
                  <?= fi_icon('check', 15) ?>
                  <span>ذخیره پروفایل و مسیر ورود</span>
                </button>
              </div>
            </form>
          </div>
        </section>

        <div class="sec-v2-divider"></div>

        <!-- Section 2: Password & 2FA -->
        <section class="sec-v2-row" id="owner-pass-section">
          <div class="sec-v2-aside">
            <div class="sec-v2-aside-hd">
              <h2>امنیت حساب و رمز عبور</h2>
              <span class="sec-v2-status-pill<?= !empty($ownerTotp['enabled']) ? ' is-ok' : ' is-warn' ?>">
                <?= !empty($ownerTotp['enabled']) ? '2FA فعال ✓' : '2FA غیرفعال' ?>
              </span>
            </div>
            <p class="sec-v2-sub">تغییر رمز عبور مالک اصلی و فعال‌سازی ورود دومرحله‌ای (Authenticator) برای محافظت از عملیات حساس.</p>
          </div>

          <div class="sec-v2-main">
            <form id="ownerPassForm" class="sec-v2-form">
              <div class="sec-v2-grid-2">
                <label class="sec-v2-field">
                  <span>رمز عبور فعلی</span>
                  <input type="password" name="current_password" class="sec-v2-input" required autocomplete="current-password" placeholder="••••••••">
                </label>
                <label class="sec-v2-field">
                  <span>رمز عبور جدید</span>
                  <input type="password" name="new_password" class="sec-v2-input" required autocomplete="new-password" placeholder="حداقل ۸ کاراکتر قوی">
                </label>
              </div>
              <div class="sec-v2-pass-foot">
                <span class="sec-v2-pass-hint">حداقل ۸ کاراکتر شامل حروف بزرگ، کوچک، عدد و نماد</span>
                <button type="submit" class="sec-v2-sec-pill">
                  <?= fi_icon('lock', 14) ?>
                  <span>به‌روزرسانی رمز عبور</span>
                </button>
              </div>
            </form>

            <div class="sec-v2-totp-box<?= !empty($ownerTotp['enabled']) ? ' is-enabled' : '' ?>" id="totp-section">
              <div class="sec-v2-totp-top">
                <div class="sec-v2-totp-copy">
                  <?php if (!empty($ownerTotp['enabled'])): ?>
                    <div class="sec-v2-totp-active-row">
                      <span class="sec-v2-totp-ico-ok" aria-hidden="true"><?= fi_icon('shield', 18) ?></span>
                      <div>
                        <strong>ورود دومرحله‌ای مالک (2FA) فعال است</strong>
                        <p>متصل به Authenticator · <?= $e(strtr((string)((int)($ownerTotp['recovery_remaining'] ?? 0)), ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹'])) ?> کد بازیابی آماده استفاده</p>
                      </div>
                    </div>
                  <?php else: ?>
                    <div class="sec-v2-totp-title">
                      <?= fi_icon('shield', 16) ?>
                      <strong>ورود دومرحله‌ای مالک (2FA)</strong>
                    </div>
                    <p>دریافت کد ۶ رقمی Authenticator هنگام ورود و اجرای عملیات حساس.</p>
                  <?php endif; ?>
                </div>
                <div class="sec-v2-totp-actions">
                  <?php if (!empty($ownerTotp['enabled'])): ?>
                    <button type="button" class="sec-v2-sec-pill" id="totpRegenBtn"><?= fi_icon('lock', 14) ?><span>کدهای بازیابی</span></button>
                    <button type="button" class="sec-v2-danger-pill" id="totpDisableBtn">غیرفعال‌سازی</button>
                  <?php else: ?>
                    <button type="button" class="sec-v2-dark-pill" id="totpSetupBtn">
                      <?= fi_icon('grid', 15) ?>
                      <span>ساخت کلید جدید 2FA</span>
                    </button>
                  <?php endif; ?>
                </div>
              </div>

              <!-- 2FA Setup & Recovery Modal (Editorial v2) -->
              <div id="totpSetupBox" class="totp-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="totpModalTitle" style="display:none">
                <div class="totp-modal-card">
                  <div class="totp-modal-head">
                    <div class="totp-modal-head-right">
                      <span class="totp-modal-ico" aria-hidden="true"><?= fi_icon('grid', 18) ?></span>
                      <div>
                        <h3 id="totpModalTitle">راه‌اندازی ورود دومرحله‌ای (2FA)</h3>
                        <p>اپلیکیشن Authenticator را باز کرده و کد زیر را اسکن کنید.</p>
                      </div>
                    </div>
                    <button type="button" class="totp-modal-close" id="totpModalCloseBtn" aria-label="بستن">×</button>
                  </div>

                  <div class="totp-modal-body">
                    <div class="totp-modal-step1">
                      <div id="totpQrWrap" class="totp-modal-qr">
                        <img id="totpQrImg" alt="QR Code آفلاین 2FA" width="118" height="118">
                      </div>
                      <div class="totp-modal-step1-copy">
                        <strong>۱. اسکن با اپلیکیشن Authenticator</strong>
                        <p>از Google Authenticator، Authy یا Microsoft Authenticator استفاده کنید. اگر امکان اسکن ندارید، کلید زیر را دستی وارد کنید:</p>
                        <div class="totp-secret-bar">
                          <input type="text" id="totpSecretInput" class="totp-secret-inp" dir="ltr" readonly>
                          <button type="button" class="totp-copy-pill" data-copy-target="totpSecretInput"><?= fi_icon('copy', 14) ?><span>کپی کلید</span></button>
                        </div>
                        <input type="hidden" id="totpUriInput" value="">
                      </div>
                    </div>

                    <form id="totpEnableForm" class="totp-modal-step2">
                      <label class="totp-code-label">
                        <span>۲. کد ۶ رقمی نمایش‌داده‌شده در اپلیکیشن را وارد کنید</span>
                        <input type="text" name="code" dir="ltr" inputmode="numeric" maxlength="6" required placeholder="123456" class="totp-code-inp">
                      </label>
                    </form>

                    <div id="totpRecoveryBox" class="totp-rec-box" style="display:none">
                      <div class="totp-rec-hd">
                        <span class="totp-rec-title"><?= fi_icon('lock', 15) ?><span>کدهای بازیابی اضطراری</span></span>
                        <button type="button" class="totp-copy-pill" id="totpCopyAllRecBtn"><?= fi_icon('copy', 14) ?><span>کپی همه کدها</span></button>
                      </div>
                      <div class="totp-rec-grid" id="totpRecoveryGrid"></div>
                      <pre id="totpRecoveryList" dir="ltr" class="fi-sr-only"></pre>
                      <p class="totp-rec-hint">هر کد فقط یک‌بار هنگام دسترسی نداشتن به گوشی قابل استفاده است؛ آن‌ها را در جای امن ذخیره کنید.</p>
                      <div class="totp-rec-done-row">
                        <button type="button" class="sec-v2-dark-pill" id="totpRecoveryDoneBtn">کدها را در جای امن ذخیره کردم (ادامه)</button>
                      </div>
                    </div>
                  </div>

                  <div class="totp-modal-foot">
                    <span class="totp-foot-note">پس از تأیید کد، ورود دومرحله‌ای فعال می‌شود.</span>
                    <div class="totp-foot-actions">
                      <button type="button" class="sec-v2-sec-pill" id="totpModalCancelBtn">انصراف</button>
                      <button type="submit" form="totpEnableForm" class="sec-v2-dark-pill" id="totpConfirmEnableBtn">
                        <?= fi_icon('shield', 15) ?>
                        <span>تأیید و فعال‌سازی 2FA</span>
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>
      </div>
    </div>

  <?php include __DIR__ . '/views/profile-card.php'; ?>
  <section class="fi-card sys-card<?= $tabHidden('db') ?>" data-fi-tab-group="system" data-fi-tab-panel="db" id="db-section">
        <h1>نوع ذخیره‌سازی اطلاعات</h1>
        <p class="sys-muted">برای سایت‌های شرکتی و وبلاگ، حالت سبک (بدون نیاز به پایگاه داده) کافی است. برای فعال‌سازی فروشگاه، پایگاه داده داخلی (پیشنهادی، بدون نیاز به تنظیم هاست) یا پایگاه داده سرور را انتخاب کنید.</p>
        <?php $sysDrvLbl = ['json' => 'حالت سبک', 'sqlite' => 'پایگاه داده داخلی', 'mysql' => 'پایگاه داده سرور'][strtolower((string)$dbCfg['driver'])] ?? 'پایگاه داده'; ?>
        <div class="sys-actions fi-mb-14">
          <span class="sys-pill ok">حالت فعال: <b><?= $e($sysDrvLbl) ?></b></span>
          <span class="sys-pill">پایگاه داده داخلی: <b><?= !empty($drivers['sqlite']) ? 'آماده ✓' : 'غیرفعال ✕' ?></b></span>
          <span class="sys-pill">پایگاه داده سرور: <b><?= !empty($drivers['mysql']) ? 'آماده ✓' : 'غیرفعال ✕' ?></b></span>
        </div>

        <form id="dbForm" class="sys-form">
          <div class="sys-grid">
            <label>نوع ذخیره‌سازی
              <select name="driver" id="dbDriverSelect">
                <option value="json" <?= $dbCfg['driver'] === 'json' ? 'selected' : '' ?>>حالت سبک (بدون نیاز به پایگاه داده — سایت‌های شرکتی و وبلاگ)</option>
                <option value="sqlite" <?= $dbCfg['driver'] === 'sqlite' ? 'selected' : '' ?> <?= empty($drivers['sqlite']) ? 'disabled' : '' ?>>پایگاه داده داخلی (پیشنهادی برای فروشگاه — بدون نیاز به تنظیم هاست)</option>
                <option value="mysql" <?= $dbCfg['driver'] === 'mysql' ? 'selected' : '' ?> <?= empty($drivers['mysql']) ? 'disabled' : '' ?>>پایگاه داده سرور (MySQL — برای فروشگاه‌های پرترافیک)</option>
              </select>
            </label>
            <label id="sqlPrefixWrap" class="<?= $dbCfg['driver'] === 'json' ? 'fi-hidden' : '' ?>">پیشوند جداول
              <input type="text" name="prefix" dir="ltr" value="<?= $e($dbCfg['prefix']) ?>" placeholder="fi_">
            </label>
          </div>
          <p id="jsonDbHint" class="sys-muted fi-m-0<?= $dbCfg['driver'] === 'json' ? '' : ' fi-hidden' ?>">در حالت سبک نیازی به ساخت یا اتصال پایگاه داده در هاست نیست. در صورت تغییر به پایگاه داده سرور، تنظیمات اتصال به‌صورت خودکار نمایش داده می‌شوند.</p>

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
            <button type="submit" class="sys-btn" id="saveDbBtn"><?= $dbCfg['driver'] === 'json' ? 'ذخیره حالت سبک' : 'ذخیره و آماده‌سازی خودکار پایگاه داده' ?></button>
            <button type="button" class="sys-btn sec<?= $dbCfg['driver'] === 'json' ? ' fi-hidden' : '' ?>" id="testDbBtn">تست اتصال دیتابیس</button>
            <button type="button" class="sys-btn sec<?= $dbCfg['driver'] === 'json' ? ' fi-hidden' : '' ?>" id="migrateDbBtn">بازسازی ساختار جدول‌ها</button>
          </div>
        </form>
      </section>

      <!-- 2. Multi-Admin RBAC -->
      <section class="fi-card sys-card<?= $tabHidden('rbac') ?>" data-fi-tab-group="system" data-fi-tab-panel="rbac" id="rbac-section">
        <h2>مدیران و سطوح دسترسی</h2>
        <p class="sys-muted">برای اعضای تیم خود حساب کاربری با سطح دسترسی مشخص تعریف کنید تا بدون دسترسی به تنظیمات هسته و دیتابیس، سفارش‌ها یا محتوا را مدیریت کنند.</p>

        <h3 class="fi-sys-subhead fi-mt-sm">افزودن مدیر جدید</h3>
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
              <select name="role" id="rbacRoleSelect">
                <option value="shop_manager">اپراتور فروشگاه و سفارش‌ها</option>
                <option value="editor">نویسنده و ویرایشگر محتوا</option>
                <option value="seo">متخصص سئو و بهینه‌سازی</option>
                <option value="admin">مدیر سایت</option>
              </select>
              <?php if (function_exists('fi_module_enabled') && !fi_module_enabled('shop', FASTILIE_ROOT)): ?>
                <small class="fi-warn-hint">توجه: ماژول فروشگاه در حال حاضر غیرفعال است؛ برای مشاهده بخش سفارش‌ها و محصولات توسط اپراتور فروشگاه، پروفایل سایت را روی «فروشگاهی» بگذارید یا ماژول فروشگاه را فعال کنید.</small>
              <?php endif; ?>
            </label>
          </div>
          <div class="fi-perm-matrix-box">
            <div class="fi-perm-matrix-hd">
              <strong class="fi-perm-matrix-title">ماتریس دسترسی‌ها (بر اساس نقش انتخابی پر می‌شود و قابل ویرایش است)</strong>
              <span class="fi-muted-xs">تیک هر بخش را که لازم است کم یا زیاد کنید</span>
            </div>
            <div id="rbacPermMatrix" class="fi-perm-matrix-grid">
              <?php foreach (FASTILIE_PERM_LABELS as $pKey => $pLbl): ?>
                <label class="fi-perm-matrix-item">
                  <input type="checkbox" name="perms[]" value="<?= $e($pKey) ?>" class="rbac-perm-cb">
                  <span><?= $e($pLbl) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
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
                  <div class="fi-muted-xs">
                    نقش: <b><?= $e(FASTILIE_ROLE_LABELS[$adm['role'] ?? 'editor'] ?? ($adm['role'] ?? '')) ?></b> ·
                    وضعیت: <b><?= ($adm['status'] ?? 'active') === 'active' ? 'فعال' : 'غیرفعال' ?></b> ·
                    آخرین ورود: <?= $e($fmtDate($adm['last_login_at'] ?? null)) ?>
                  </div>
                </div>
                <div class="sys-actions">
                  <button type="button" class="sys-btn sec edit-adm-btn" data-json="<?= $e(json_encode(['username'=>$adm['username'],'name'=>$adm['name']??'','role'=>$adm['role']??'editor','status'=>$adm['status']??'active','perms'=>fi_rbac_get_admin_perms((string)$adm['username'], (string)($adm['role']??'editor'), FASTILIE_ROOT)], JSON_UNESCAPED_UNICODE)) ?>">ویرایش</button>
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
          <div class="fi-dash-empty fi-mt-14">هنوز مدیر فرعی تعریف نشده است؛ از فرم بالا می‌توانید برای اعضای تیم حساب بسازید.</div>
        <?php endif; ?>
        <div id="editAdminBox" class="fi-subpanel fi-mt-14" style="display:none">
          <h3 id="editAdmTitle" class="fi-drawer-title fi-mb-12">ویرایش مدیر</h3>
          <form id="editAdminForm" class="sys-form">
            <input type="hidden" name="username" value="">
            <div class="sys-grid">
              <label>نام نمایشی<input type="text" name="name"></label>
              <label>نقش<select name="role" id="editAdmRoleSelect"><option value="shop_manager">اپراتور فروشگاه</option><option value="editor">نویسنده محتوا</option><option value="seo">متخصص سئو و بهینه‌سازی</option><option value="admin">مدیر سایت</option></select></label>
              <label>وضعیت<select name="status"><option value="active">فعال</option><option value="disabled">غیرفعال</option></select></label>
              <label>رمز عبور جدید (اختیاری)<input type="password" name="password" autocomplete="new-password" placeholder="خالی = بدون تغییر"></label>
            </div>
            <div class="fi-perm-matrix-box">
              <strong class="fi-perm-matrix-title">ویرایش ماتریس دسترسی‌ها</strong>
              <div id="editRbacPermMatrix" class="fi-perm-matrix-grid">
                <?php foreach (FASTILIE_PERM_LABELS as $pKey => $pLbl): ?>
                  <label class="fi-perm-matrix-item">
                    <input type="checkbox" name="perms[]" value="<?= $e($pKey) ?>" class="edit-rbac-perm-cb">
                    <span><?= $e($pLbl) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>
            <div class="sys-actions"><button type="submit" class="sys-btn">ذخیره تغییرات</button><button type="button" class="sys-btn sec" id="cancelEditAdmBtn">انصراف</button></div>
          </form>
        </div>
      </section>

    <?php endif; ?>


</div>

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

      
      // Audit log filter chips (Editorial v2)
      const auditFilterWrap = document.getElementById('sysAuditFilters');
      if (auditFilterWrap) {
        auditFilterWrap.querySelectorAll('[data-audit-filter]').forEach((btn) => {
          btn.addEventListener('click', () => {
            const f = btn.getAttribute('data-audit-filter') || 'all';
            auditFilterWrap.querySelectorAll('[data-audit-filter]').forEach((b) => b.classList.toggle('active', b === btn));
            document.querySelectorAll('#sysAuditTable tbody tr').forEach((tr) => {
              const cat = tr.getAttribute('data-audit-cat') || 'auth';
              tr.style.display = (f === 'all' || cat === f) ? '' : 'none';
            });
          });
        });
      }
      const maintChk = document.getElementById('maintEnabledChk');
      const maintBadge = document.getElementById('maintStatusBadge');
      const syncMaintBadge = () => {
        if (!maintChk || !maintBadge) return;
        const on = !!maintChk.checked;
        maintBadge.textContent = on ? 'در حالت تعمیر' : 'در دسترس عموم';
        maintBadge.className = 'sys-v2-pill ' + (on ? 'is-warn' : 'is-ok');
      };
      maintChk?.addEventListener('change', syncMaintBadge);

      document.getElementById('maintForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.currentTarget);
        try {
          const j = await post({ action: 'maintenance_set', enabled: fd.get('enabled') === 'on', message: (fd.get('message') || '').toString(), eta: (fd.get('eta') || '').toString() });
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

            const RBAC_PRESETS = <?= json_encode(FASTILIE_ROLES, JSON_UNESCAPED_UNICODE) ?>;
      const roleSel = document.getElementById('rbacRoleSelect');
      const syncRoleMatrix = () => {
        if (!roleSel) return;
        const list = Array.isArray(RBAC_PRESETS[roleSel.value]) ? RBAC_PRESETS[roleSel.value] : [];
        document.querySelectorAll('#rbacPermMatrix .rbac-perm-cb').forEach((cb) => {
          cb.checked = list.includes('*') || list.includes(cb.value);
        });
      };
      if (roleSel) {
        roleSel.addEventListener('change', syncRoleMatrix);
        syncRoleMatrix();
      }
      document.getElementById('createAdminForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.currentTarget);
        try {
          const checkedPerms = Array.from(document.querySelectorAll('#rbacPermMatrix .rbac-perm-cb:checked')).map((el) => el.value);
          const j = await post({
            action: 'admin_create',
            username: fd.get('username') || '',
            name: fd.get('name') || '',
            email: fd.get('email') || '',
            role: fd.get('role') || 'editor',
            perms: checkedPerms,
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
      const totpModal = document.getElementById('totpSetupBox');
      const closeTotpModal = () => { if (totpModal) totpModal.style.display = 'none'; };
      document.getElementById('totpModalCloseBtn')?.addEventListener('click', closeTotpModal);
      document.getElementById('totpModalCancelBtn')?.addEventListener('click', closeTotpModal);
      totpModal?.addEventListener('click', (e) => { if (e.target === totpModal) closeTotpModal(); });
      document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && totpModal && totpModal.style.display !== 'none') closeTotpModal(); });

      const renderRecoveryCodes = (codes) => {
        const recList = document.getElementById('totpRecoveryList');
        const recGrid = document.getElementById('totpRecoveryGrid');
        const recBox = document.getElementById('totpRecoveryBox');
        if (!recBox || !Array.isArray(codes)) return;
        if (recList) recList.textContent = codes.join('\n');
        if (recGrid) {
          recGrid.innerHTML = codes.map((c) => '<span class="totp-rec-chip" dir="ltr">' + String(c).replace(/</g, '&lt;') + '</span>').join('');
        }
        recBox.style.display = 'block';
        if (totpModal) totpModal.style.display = 'flex';
      };

      document.getElementById('totpCopyAllRecBtn')?.addEventListener('click', async () => {
        const txt = document.getElementById('totpRecoveryList')?.textContent || '';
        if (!txt) return;
        try { await navigator.clipboard.writeText(txt); showMsg('همه کدهای بازیابی کپی شدند.'); }
        catch (_) { showMsg('امکان کپی خودکار نبود؛ کدها را دستی یادداشت کنید.', true); }
      });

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
          if (totpModal) totpModal.style.display = 'flex';
        } catch (err) { showMsg(err.message, true); }
      });

      document.getElementById('totpEnableForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.currentTarget);
        try {
          const j = await post({ action: 'totp_enable', secret: pendingTotpSecret, code: (fd.get('code') || '').toString() });
          showMsg(j.message || '2FA فعال شد.');
          if (Array.isArray(j.recovery_codes)) {
            renderRecoveryCodes(j.recovery_codes);
          } else {
            location.reload();
          }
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
