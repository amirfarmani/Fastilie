<?php
declare(strict_types=1);
/**
 * Site Profile & Independent Auto-Saving Modular Feature Switcher + Owner-Only ZIP Installer/Remover (admin/system.php DB tab).
 */
if (function_exists('fi_profile_read') && function_exists('fi_modules_catalog')):
  $fiProfState = fi_profile_read(FASTILIE_ROOT);
  $fiProfKey = (string)($fiProfState['profile'] ?? 'corporate');
  $fiProfLabel = defined('FASTILIE_PROFILES') && isset(FASTILIE_PROFILES[$fiProfKey]['label'])
    ? (string)FASTILIE_PROFILES[$fiProfKey]['label']
    : ($fiProfKey === 'ecommerce' ? 'فروشگاهی' : 'شرکتی / شخصی');
  $fiModCatalog = fi_modules_catalog(FASTILIE_ROOT);
  $fiProfDriver = (string)($dbCfg['driver'] ?? (function_exists('fi_db_driver') ? fi_db_driver(FASTILIE_ROOT) : 'json'));
  $fiModDiags = function_exists('fi_modules_diagnostics') ? fi_modules_diagnostics(FASTILIE_ROOT) : [];
  $fiIsOwner = function_exists('fi_admin_role') && fi_admin_role() === 'owner';
  $fiHasZip = class_exists('ZipArchive');
?>
<section class="sys-card<?= (isset($activeSysTab) && $activeSysTab !== 'db') ? ' fi-tab-hidden' : '' ?>" data-fi-tab-group="system" data-fi-tab-panel="db" id="profile-section">
  <h2>۱. پروفایل سایت</h2>
  <p class="sys-muted">در پروفایل <b>شرکتی / شخصی</b> ذخیره‌سازی فقط JSON است و ماژول اختیاری فروشگاه بارگذاری نمی‌شود. با تغییر پروفایل، <b>هیچ داده‌ای حذف نمی‌شود</b>.</p>

  <form id="profileForm" class="sys-form">
    <div class="sys-actions" style="justify-content:space-between;align-items:flex-end;flex-wrap:wrap">
      <label style="flex:1;min-width:260px">نوع پروفایل سایت
        <select name="profile" id="siteProfileSelect">
          <option value="corporate" <?= $fiProfKey === 'corporate' ? 'selected' : '' ?>>شرکتی / شخصی (فقط JSON — بدون فروشگاه)</option>
          <option value="ecommerce" <?= $fiProfKey === 'ecommerce' ? 'selected' : '' ?>>فروشگاهی (SQLite / MySQL — فروشگاه فعال)</option>
        </select>
      </label>
      <span class="sys-pill ok" id="activeProfileBadge">پروفایل فعال: <b><?= $e($fiProfLabel) ?></b></span>
      <button type="submit" class="sys-btn" id="saveProfileBtn">ذخیره پروفایل سایت</button>
    </div>
  </form>

  <div class="fi-profile-divider" aria-hidden="true"></div>

  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:6px">
    <div>
      <h2 style="margin:0 0 4px">۲. مدیریت ماژول‌ها</h2>
      <p class="sys-muted" style="margin:0">با زدن یا برداشتن هر تیک، وضعیت آن ماژول <b>بلافاصله و خودکار</b> ذخیره می‌شود (بدون حذف داده).</p>
    </div>
    <span id="modAutoSaveStatus" class="sys-pill" aria-live="polite">ذخیره خودکار فعال</span>
  </div>

  <div id="profileModulesGrid" class="fi-profile-mod-list">
    <?php foreach ($fiModCatalog as $mInfo):
      $mSlug = (string)($mInfo['slug'] ?? '');
      if ($mSlug === '') continue;
      $mName = (string)($mInfo['name'] ?? $mSlug);
      $isChecked = !empty($mInfo['enabled']);
      $isLockedCorp = !empty($mInfo['locked_off_in_corporate']);
      $isLockedShop = ($fiProfKey === 'ecommerce' && $mSlug === 'shop');
      $isDefault = (($mInfo['tier'] ?? 'optional') === 'default');
      $canDelete = ($fiIsOwner && !$isDefault && !$isLockedShop);
    ?>
      <div class="fi-profile-mod-row">
        <label class="fi-profile-mod-info" style="cursor:pointer;flex:1" for="modCb_<?= $e($mSlug) ?>">
          <span class="fi-profile-mod-title">
            <b><?= $e($mName) ?></b>
            <span class="fi-badge fi-badge--neutral"><?= $isDefault ? 'پیش‌فرض' : 'اختیاری' ?></span>
            <code dir="ltr" style="font-size:11.5px;color:var(--fi-muted)"><?= $e($mSlug) ?></code>
          </span>
          <?php if ($fiProfKey === 'corporate' && $isLockedCorp): ?>
            <span class="fi-profile-mod-desc">در حالت شرکتی به‌صورت خودکار خاموش است (برای فعال‌سازی، پروفایل را به فروشگاهی تغییر دهید).</span>
          <?php elseif ($fiProfKey === 'ecommerce' && $mSlug === 'shop'): ?>
            <span class="fi-profile-mod-desc">در حالت فروشگاهی فعال است (روی موتور <?= $e(strtoupper($fiProfDriver)) ?>).</span>
          <?php elseif (!empty($mInfo['description'])): ?>
            <span class="fi-profile-mod-desc"><?= $e($mInfo['description']) ?></span>
          <?php endif; ?>
        </label>
        <div style="display:flex;align-items:center;gap:10px;flex-shrink:0">
          <?php if ($canDelete): ?>
            <button type="button" class="fi-btn fi-btn--danger fi-btn--sm mod-delete-btn" data-mod-slug="<?= $e($mSlug) ?>" data-mod-name="<?= $e($mName) ?>">حذف</button>
          <?php endif; ?>
          <input type="checkbox" id="modCb_<?= $e($mSlug) ?>" class="profile-mod-cb" data-mod-slug="<?= $e($mSlug) ?>" data-locked-corp="<?= $isLockedCorp ? '1' : '0' ?>" value="<?= $e($mSlug) ?>"
            <?= $isChecked ? 'checked' : '' ?> <?= (($fiProfKey === 'corporate' && $isLockedCorp) || $isLockedShop) ? 'disabled' : '' ?>>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($fiModDiags): ?>
    <div id="moduleDiagnosticsBox" class="fi-diag-box">
      <b>هشدار سلامت ماژول‌ها (<?= count($fiModDiags) ?> مورد):</b>
      <ul>
        <?php foreach ($fiModDiags as $d): ?>
          <li><code><?= $e($d['folder'] ?? '') ?></code>: <?= $e($d['message'] ?? '') ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <?php if ($fiIsOwner): ?>
    <div class="fi-profile-divider" aria-hidden="true"></div>
    <div id="moduleInstallBox">
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:8px">
        <div>
          <h2 style="margin:0 0 4px">۳. نصب ماژول جدید (فایل ZIP — ویژه مالک کل)</h2>
          <p class="sys-muted" style="margin:0">فقط بسته‌های منطبق با <code>Fastilie Module Contract v1</code> پس از عبور از اسکن امنیتی و تأیید هویت مجدد (Re-Auth) نصب می‌شوند.</p>
        </div>
        <a href="/admin/site.php?tab=module-dev" class="fi-btn fi-btn--secondary fi-btn--sm">قرارداد و پرامپت ساخت ماژول</a>
      </div>

      <div style="padding:12px 14px;border:1px solid var(--fi-warn-bd);background:var(--fi-warn-bg);color:var(--fi-text);border-radius:10px;font-size:12.5px;line-height:1.8;margin-bottom:12px">
        <b>هشدار امنیتی:</b> ماژول‌ها شامل کد PHP هستند و روی سرور اجرا می‌شوند. فقط بسته‌هایی را نصب کنید که منبع آن‌ها معتبر است یا کدشان را بررسی کرده‌اید. اسکنر داخلی فستی‌لای، فایل‌های مخفی، Zip Slip، Symlink و توابع پرخطر (مثل <code>eval</code> و <code>shell_exec</code>) را خودکار مسدود می‌کند.
      </div>

      <?php if (!$fiHasZip): ?>
        <div style="padding:12px 14px;border:1px solid var(--fi-danger-bd);background:var(--fi-danger-bg);color:var(--fi-danger-fg);border-radius:10px;font-size:12.5px">
          افزونه PHP <code>ZipArchive</code> روی سرور فعال نیست؛ برای نصب ماژول از فایل ZIP ابتدا آن را در تنظیمات PHP هاست فعال کنید.
        </div>
      <?php else: ?>
        <form id="moduleInstallForm" class="sys-form" enctype="multipart/form-data">
          <div class="sys-actions" style="justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">
            <label style="flex:1;min-width:240px">انتخاب بسته ماژول (حداکثر ۵ مگابایت، فرمت .zip)
              <input type="file" name="module_zip" id="moduleZipInput" accept=".zip,application/zip" required>
            </label>
            <label style="display:flex;align-items:center;gap:6px;font-size:12.5px;cursor:pointer;margin-top:16px">
              <input type="checkbox" name="overwrite" id="moduleOverwriteCb" value="1">
              <span>جایگزینی در صورت وجود نسخه قبلی</span>
            </label>
            <button type="submit" class="fi-btn fi-btn--primary" id="moduleInstallBtn" style="margin-top:14px">بررسی امنیتی و نصب ماژول</button>
          </div>
          <div id="moduleInstallResult" style="margin-top:10px;display:none" aria-live="polite"></div>
        </form>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>
