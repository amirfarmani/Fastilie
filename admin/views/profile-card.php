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
  <p class="sys-muted">در پروفایل <b>شرکتی / شخصی</b> ذخیره‌سازی سبک (بدون نیاز به پایگاه داده) فعال است و ماژول فروشگاه بارگذاری نمی‌شود. با تغییر پروفایل، <b>هیچ داده‌ای حذف نمی‌شود</b>.</p>

  <form id="profileForm" class="sys-form">
    <div class="sys-actions" style="justify-content:space-between;align-items:flex-end;flex-wrap:wrap">
      <label style="flex:1;min-width:260px">نوع پروفایل سایت
        <select name="profile" id="siteProfileSelect">
          <option value="corporate" <?= $fiProfKey === 'corporate' ? 'selected' : '' ?>>شرکتی / شخصی (حالت سبک — بدون فروشگاه)</option>
          <option value="ecommerce" <?= $fiProfKey === 'ecommerce' ? 'selected' : '' ?>>فروشگاهی (پایگاه داده فعال — همراه با فروشگاه)</option>
        </select>
      </label>
      <span class="sys-pill ok" id="activeProfileBadge">پروفایل فعال: <b><?= $e($fiProfLabel) ?></b></span>
      <button type="submit" class="sys-btn" id="saveProfileBtn">ذخیره پروفایل سایت</button>
    </div>
  </form>

  <div class="fi-profile-divider" aria-hidden="true"></div>

  <div class="fi-flex-between fi-mb-sm">
    <div>
      <h2 class="fi-m-0">۲. مدیریت ماژول‌ها</h2>
      <p class="sys-muted fi-m-0">با زدن یا برداشتن هر تیک، وضعیت آن ماژول <b>بلافاصله و خودکار</b> ذخیره می‌شود (بدون حذف داده).</p>
    </div>
    <span id="modAutoSaveStatus" class="sys-pill" aria-live="polite">ذخیره خودکار فعال</span>
  </div>

  <div id="profileModulesGrid" class="fi-profile-mod-list">
    <?php foreach ($fiModCatalog as $mInfo):
      $mSlug = (string)($mInfo['slug'] ?? '');
      if ($mSlug === '') continue;
      $mName = trim((string)preg_replace('/\s*\([A-Za-z0-9_\s-]+\)/', '', (string)($mInfo['name'] ?? $mSlug)));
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
            
          </span>
          <?php if ($fiProfKey === 'corporate' && $isLockedCorp): ?>
            <span class="fi-profile-mod-desc">در حالت شرکتی به‌صورت خودکار خاموش است (برای فعال‌سازی، پروفایل را به فروشگاهی تغییر دهید).</span>
          <?php elseif ($fiProfKey === 'ecommerce' && $mSlug === 'shop'): ?>
            <span class="fi-profile-mod-desc">در حالت فروشگاهی فعال است.</span>
          <?php elseif (!empty($mInfo['description'])): ?>
            <span class="fi-profile-mod-desc"><?= $e($mInfo['description']) ?></span>
          <?php endif; ?>
        </label>
        <div class="fi-flex">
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
      <div class="fi-flex-between fi-mb-sm">
        <div>
          <h2 class="fi-m-0">۳. نصب ماژول جدید (فایل ZIP — ویژه مالک کل)</h2>
          <p class="sys-muted fi-m-0">فقط بسته‌های رسمی و استاندارد فستی‌لای پس از بررسی امنیتی و تأیید هویت مجدد نصب می‌شوند.</p>
        </div>
        <a href="/admin/site.php?tab=module-dev" class="fi-btn fi-btn--secondary fi-btn--sm">قرارداد و پرامپت ساخت ماژول</a>
      </div>

      <div class="fi-warn-note">
        <b>هشدار امنیتی:</b> افزونه‌ها کد اجرایی دارند. فقط بسته‌هایی را نصب کنید که از منبع معتبر تهیه کرده‌اید؛ اسکنر داخلی فستی‌لای فایل‌های مشکوک و کدهای پرخطر را به‌صورت خودکار مسدود می‌کند.
      </div>

      <?php if (!$fiHasZip): ?>
        <div class="fi-err-note">
          افزونه PHP <code>ZipArchive</code> روی سرور فعال نیست؛ برای نصب ماژول از فایل ZIP ابتدا آن را در تنظیمات PHP هاست فعال کنید.
        </div>
      <?php else: ?>
        <form id="moduleInstallForm" class="sys-form" enctype="multipart/form-data">
          <label>انتخاب بسته ماژول (حداکثر ۵ مگابایت، فرمت zip)
            <input type="file" name="module_zip" id="moduleZipInput" accept=".zip,application/zip" required>
          </label>
          <div class="fi-mod-install-foot">
            <label class="fi-toggle-row fi-m-0">
              <input type="checkbox" name="overwrite" id="moduleOverwriteCb" value="1">
              <span>جایگزینی در صورت وجود نسخه قبلی</span>
            </label>
            <button type="submit" class="fi-btn fi-btn--primary" id="moduleInstallBtn">بررسی امنیتی و نصب ماژول</button>
          </div>
          <div id="moduleInstallResult" style="margin-top:10px;display:none" aria-live="polite"></div>
        </form>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>
