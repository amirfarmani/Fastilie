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
  $fiEnabledModCount = 0;
  foreach ($fiModCatalog as $_mc) {
    if (!empty($_mc['slug']) && !empty($_mc['enabled'])) $fiEnabledModCount++;
  }
  $fiFaNum = static function (int $n): string {
    return strtr((string)$n, ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']);
  };
?>
<div class="fi-mod-shell<?= (isset($activeSysTab) && $activeSysTab !== 'db') ? ' fi-tab-hidden' : '' ?>" data-fi-tab-group="system" data-fi-tab-panel="db" id="profile-section">
  <section class="sys-card fi-mod-profile-card">
    <div class="fi-mod-card-hd">
      <div>
        <h2 class="fi-m-0">پروفایل سایت</h2>
        <p class="sys-muted fi-m-0">در پروفایل <b>شرکتی / شخصی</b> ذخیره‌سازی سبک فعال است و ماژول فروشگاه بارگذاری نمی‌شود. با تغییر پروفایل، <b>هیچ داده‌ای حذف نمی‌شود</b>.</p>
      </div>
      <span class="sys-pill ok" id="activeProfileBadge">پروفایل فعال: <b><?= $e($fiProfLabel) ?></b></span>
    </div>

    <form id="profileForm" class="sys-form fi-mt-sm">
      <div class="sys-actions fi-mod-profile-row">
        <label class="fi-mod-profile-select">نوع پروفایل سایت
          <select name="profile" id="siteProfileSelect">
            <option value="corporate" <?= $fiProfKey === 'corporate' ? 'selected' : '' ?>>شرکتی / شخصی (حالت سبک — بدون فروشگاه)</option>
            <option value="ecommerce" <?= $fiProfKey === 'ecommerce' ? 'selected' : '' ?>>فروشگاهی (پایگاه داده فعال — همراه با فروشگاه)</option>
          </select>
        </label>
        <button type="submit" class="sys-btn" id="saveProfileBtn">ذخیره پروفایل سایت</button>
      </div>
    </form>
  </section>

  <div class="fi-mod-topbar">
    <span id="modAutoSaveStatus" class="fi-mod-autosave-pill" aria-live="polite">
      <span class="fi-mod-autosave-dot" aria-hidden="true"></span>
      <span>ذخیره خودکار فعال</span>
    </span>
    <?php if ($fiIsOwner): ?>
      <a href="/admin/site.php?tab=module-dev" class="fi-btn fi-btn--secondary fi-btn--sm fi-mod-dev-pill"><?= fi_icon('file-text', 14) ?><span>قرارداد و پرامپت ساخت ماژول</span></a>
    <?php endif; ?>
  </div>

  <div class="fi-mod-split-grid<?= !$fiIsOwner ? ' is-single' : '' ?>">
    <section class="fi-mod-card" aria-label="ماژول‌های داخلی و اختیاری">
      <div class="fi-mod-card-hd">
        <div>
          <h2 class="fi-m-0">ماژول‌های داخلی و اختیاری</h2>
          <p class="sys-muted fi-m-0">با تغییر وضعیت هر ماژول، دسترسی آن در سایدبار و ویترین بدون حذف داده‌ها به‌روزرسانی می‌شود.</p>
        </div>
        <span class="fi-mod-count-pill"><?= $e($fiFaNum($fiEnabledModCount)) ?> ماژول فعال</span>
      </div>

      <div id="profileModulesGrid" class="fi-mod-row-list">
        <?php foreach ($fiModCatalog as $mInfo):
          $mSlug = (string)($mInfo['slug'] ?? '');
          if ($mSlug === '') continue;
          $mName = trim((string)preg_replace('/\s*\([A-Za-z0-9_\s-]+\)/', '', (string)($mInfo['name'] ?? $mSlug)));
          $isChecked = !empty($mInfo['enabled']);
          $isLockedCorp = !empty($mInfo['locked_off_in_corporate']);
          $isLockedShop = ($fiProfKey === 'ecommerce' && $mSlug === 'shop');
          $isDefault = (($mInfo['tier'] ?? 'optional') === 'default');
          $canDelete = ($fiIsOwner && !$isDefault && !$isLockedShop);
          $isDisabled = (($fiProfKey === 'corporate' && $isLockedCorp) || $isLockedShop);
        ?>
          <div class="fi-mod-row-card">
            <label class="fi-mod-row-main" for="modCb_<?= $e($mSlug) ?>">
              <span class="fi-mod-row-head">
                <strong><?= $e($mName) ?></strong>
                <span class="fi-mod-tier-pill"><?= $isDefault ? 'پیش‌فرض' : 'اختیاری' ?></span>
              </span>
              <?php if ($fiProfKey === 'corporate' && $isLockedCorp): ?>
                <span class="fi-mod-row-desc">در حالت شرکتی به‌صورت خودکار خاموش است (برای فعال‌سازی، پروفایل را به فروشگاهی تغییر دهید).</span>
              <?php elseif ($fiProfKey === 'ecommerce' && $mSlug === 'shop'): ?>
                <span class="fi-mod-row-desc">در حالت فروشگاهی فعال است.</span>
              <?php elseif (!empty($mInfo['description'])): ?>
                <span class="fi-mod-row-desc"><?= $e($mInfo['description']) ?></span>
              <?php endif; ?>
            </label>
            <div class="fi-mod-row-actions">
              <?php if ($canDelete): ?>
                <button type="button" class="fi-mod-del-pill mod-delete-btn" data-mod-slug="<?= $e($mSlug) ?>" data-mod-name="<?= $e($mName) ?>">حذف</button>
              <?php endif; ?>
              <label class="fi-pill-switch fi-mod-switch" aria-label="تغییر وضعیت <?= $e($mName) ?>">
                <input type="checkbox" id="modCb_<?= $e($mSlug) ?>" class="profile-mod-cb" data-mod-slug="<?= $e($mSlug) ?>" data-locked-corp="<?= $isLockedCorp ? '1' : '0' ?>" value="<?= $e($mSlug) ?>"
                  <?= $isChecked ? 'checked' : '' ?> <?= $isDisabled ? 'disabled' : '' ?>>
                <span class="fi-pill-track" aria-hidden="true"></span>
              </label>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <?php if ($fiModDiags): ?>
        <div id="moduleDiagnosticsBox" class="fi-diag-box fi-mt-sm">
          <b>هشدار سلامت ماژول‌ها (<?= count($fiModDiags) ?> مورد):</b>
          <ul>
            <?php foreach ($fiModDiags as $d): ?>
              <li><code><?= $e($d['folder'] ?? '') ?></code>: <?= $e($d['message'] ?? '') ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>
    </section>

    <?php if ($fiIsOwner): ?>
      <aside class="fi-mod-card fi-mod-install-card" id="moduleInstallBox" aria-label="نصب ماژول جدید">
        <div class="fi-mod-card-hd">
          <div>
            <h2 class="fi-m-0">نصب ماژول جدید (ZIP)</h2>
            <p class="sys-muted fi-m-0">فقط بسته‌های رسمی پس از بررسی امنیتی و تایید هویت مدیر اصلی نصب می‌شوند.</p>
          </div>
          <span class="fi-mod-count-pill">ویژه مدیر اصلی</span>
        </div>

        <div class="fi-mod-warn-box">
          <span class="fi-mod-warn-ico" aria-hidden="true"><?= fi_icon('shield', 16) ?></span>
          <span>افزونه‌ها کد اجرایی دارند. فقط بسته‌های معتبر را بارگذاری کنید؛ اسکنر داخلی فایل‌های مشکوک را مسدود می‌کند.</span>
        </div>

        <?php if (!$fiHasZip): ?>
          <div class="fi-err-note">
            افزونه PHP <code>ZipArchive</code> روی سرور فعال نیست؛ برای نصب ماژول از فایل ZIP ابتدا آن را در تنظیمات PHP هاست فعال کنید.
          </div>
        <?php else: ?>
          <form id="moduleInstallForm" class="sys-form fi-mod-install-form" enctype="multipart/form-data">
            <div class="fi-mod-drop-label">انتخاب بسته ماژول (حداکثر ۵ مگابایت، فرمت ZIP)</div>
            <div class="fi-mod-dropzone" id="modZipDropzone" tabindex="0" role="button" aria-label="انتخاب فایل ZIP ماژول">
              <span class="fi-mod-drop-icon" aria-hidden="true"><?= fi_icon('upload-cloud', 18) ?></span>
              <div class="fi-mod-drop-copy">
                <strong id="modZipFileName">فایل را اینجا بکشید یا کلیک کنید</strong>
                <span>فرمت مجاز: فایل فشرده ZIP</span>
              </div>
              <button type="button" class="fi-mod-drop-btn" id="modZipPickBtn">انتخاب فایل</button>
              <input type="file" name="module_zip" id="moduleZipInput" accept=".zip,application/zip" required class="fi-sr-only" data-no-dropzone="1">
            </div>
            <label class="fi-mod-overwrite-row fi-toggle-row">
              <input type="checkbox" name="overwrite" id="moduleOverwriteCb" value="1">
              <span>جایگزینی خودکار در صورت وجود نسخه قبلی</span>
            </label>
            <button type="submit" class="fi-mod-install-btn" id="moduleInstallBtn"><?= fi_icon('shield', 15) ?><span>بررسی امنیتی و نصب ماژول</span></button>
            <div id="moduleInstallResult" style="margin-top:10px;display:none" aria-live="polite"></div>
          </form>
        <?php endif; ?>
      </aside>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>
