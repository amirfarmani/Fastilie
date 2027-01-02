<?php
declare(strict_types=1);

/**
 * Fastilie WordPress/WooCommerce/Elementor Importer — Stitch Designer Edition RTL 4-Step Wizard.
 */

require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('wp-migrator', 'admin', FASTILIE_ROOT);
require dirname(__DIR__, 2) . '/admin/layout.php';
require_once __DIR__ . '/engine.php';
if (is_file(dirname(__DIR__, 2) . '/tools-links.php')) {
  require_once dirname(__DIR__, 2) . '/tools-links.php';
} elseif (!function_exists('fi_tools_render_button')) {
  function fi_tools_render_button(string $key, string $btnClass = 'fi-btn', string $root = FASTILIE_ROOT): string { return ''; }
}

fi_require_perm_page('settings');

$ver = rawurlencode(defined('FASTILIE_VERSION') ? FASTILIE_VERSION : '0.9.8.36');
$extraHead = '<link rel="stylesheet" href="/assets/wp-migrator.css?v=' . $ver . '">';

fi_admin_shell_start('مهاجرت از وردپرس', 'system', [
  'subtitle' => 'انتقال ساده و مرحله‌به‌مرحله محصولات، تصاویر، نوشته‌ها، مشتریان، سفارش‌ها و آدرس‌های قدیمی',
  'extra_head' => $extraHead,
]);
?>
<?php require_once dirname(__DIR__, 2) . '/admin/views/settings-nav.php'; fi_settings_hub_nav('wp-migrator', false); ?>
<div class="wpm-wrap" id="wpmApp" data-csrf="<?= htmlspecialchars(fi_csrf(), ENT_QUOTES, 'UTF-8') ?>" data-api="/modules/wp-migrator/api.php">

  <!-- Stitch Connected 4-Step Horizontal Stepper -->
  <nav class="wpm-stepper-card" aria-label="مراحل مهاجرت ۱ تا ۴">
    <ol class="wpm-stepper">
      <li class="wpm-step active" data-step="1">
        <span class="wpm-step-num" aria-hidden="true"><span class="wpm-step-digit">۱</span><span class="wpm-step-check"><?= fi_icon('check', 15) ?></span></span>
        <span class="wpm-step-label">اتصال به سایت</span>
      </li>
      <li class="wpm-step-line" data-step-line="1" aria-hidden="true"></li>
      <li class="wpm-step" data-step="2">
        <span class="wpm-step-num" aria-hidden="true"><span class="wpm-step-digit">۲</span><span class="wpm-step-check"><?= fi_icon('check', 15) ?></span></span>
        <span class="wpm-step-label">انتخاب بخش‌ها</span>
      </li>
      <li class="wpm-step-line" data-step-line="2" aria-hidden="true"></li>
      <li class="wpm-step" data-step="3">
        <span class="wpm-step-num" aria-hidden="true"><span class="wpm-step-digit">۳</span><span class="wpm-step-check"><?= fi_icon('check', 15) ?></span></span>
        <span class="wpm-step-label">پیش‌نمایش</span>
      </li>
      <li class="wpm-step-line" data-step-line="3" aria-hidden="true"></li>
      <li class="wpm-step" data-step="4">
        <span class="wpm-step-num" aria-hidden="true"><span class="wpm-step-digit">۴</span><span class="wpm-step-check"><?= fi_icon('check', 15) ?></span></span>
        <span class="wpm-step-label">انتقال نهایی</span>
      </li>
    </ol>
  </nav>

  <div class="wpm-alert" id="wpmGlobalAlert" hidden></div>

  <!-- Interrupted Migration Recovery Banner (visible when an unfinished job exists) -->
  <section class="fi-card wpm-surface-card wpm-delta-card wpm-resume-card" id="wpmResumeCard" hidden>
    <div class="wpm-delta-head">
      <div class="wpm-head-stack">
        <span class="wpm-pill wpm-pill--warn"><?= fi_icon('alert-triangle', 13) ?> انتقال ناتمام شناسایی شد</span>
        <h3 class="wpm-card-title">ادامه مهاجرت ناتمام قبلی</h3>
        <p class="wpm-muted fi-m-0" id="wpmResumeMeta"></p>
      </div>
      <div class="wpm-actions-row">
        <button type="button" class="fi-btn fi-btn--primary wpm-pill-btn" id="wpmResumeRunBtn">ادامه انتقال از همین نقطه</button>
        <button type="button" class="fi-btn fi-btn--secondary wpm-pill-btn wpm-btn-white" id="wpmResumeReportBtn">مشاهده گزارش و تنظیم لینک‌ها (مرحله ۴)</button>
      </div>
    </div>
  </section>

  <!-- Returning-user Delta Sync Banner (visible when a previous sync exists) -->
  <section class="fi-card wpm-surface-card wpm-delta-card" id="wpmDeltaCard" hidden>
    <div class="wpm-delta-head">
      <div class="wpm-head-stack">
        <span class="wpm-pill wpm-pill--success"><?= fi_icon('refresh-cw', 13) ?> همگام‌سازی آماده است</span>
        <h3 class="wpm-card-title">به‌روزرسانی تغییرات جدید سایت قدیمی</h3>
        <p class="wpm-muted fi-m-0" id="wpmDeltaMeta"></p>
      </div>
      <div class="wpm-delta-controls">
        <input type="password" id="wpmDeltaToken" class="fi-input wpm-pill-input" placeholder="کلید اتصال (در صورت نیاز به احراز مجدد)" dir="ltr" autocomplete="off">
        <button type="button" class="fi-btn fi-btn--primary wpm-pill-btn" id="wpmDeltaBtn">دریافت تغییرات جدید</button>
      </div>
    </div>
  </section>

  <!-- ==================== مرحله ۱: اتصال به سایت وردپرسی (Stitch Step 1) ==================== -->
  <div class="wpm-panel active" data-panel="1">
    <div class="wpm-grid-12">
      <!-- Right Column (8 cols): Method Cards + Form + Footer -->
      <div class="wpm-col-8">
        <section class="fi-card wpm-surface-card wpm-card-flush">
          <div class="wpm-s1-header">
            <h2 class="wpm-headline">اتصال به سایت وردپرسی</h2>
            <p class="wpm-muted fi-m-0">روش اتصال را انتخاب کنید تا نوشته‌ها، محصولات و دسته‌بندی‌های سایت شما بدون هیچ تغییری در وردپرس خوانده شوند.</p>
          </div>

          <div class="wpm-s1-body">
            <div class="wpm-sub-label">روش اتصال را انتخاب کنید</div>

            <div class="wpm-method-grid" role="tablist" aria-label="روش اتصال به وردپرس">
              <button type="button" class="wpm-method-card active" data-source-tab="rest" role="tab" aria-selected="true">
                <div class="wpm-method-top">
                  <div class="wpm-method-badges">
                    <span class="wpm-method-icon wpm-method-icon--dark"><?= fi_icon('lock', 18) ?></span>
                    <span class="wpm-pill wpm-pill--success">پیشنهادی</span>
                  </div>
                  <span class="wpm-method-radio" aria-hidden="true"></span>
                </div>
                <strong class="wpm-method-title">اتصال مستقیم با کلید</strong>
                <span class="wpm-method-desc">خواندن خودکار داده‌ها و همگام‌سازی سریع تغییرات جدید بدون نیاز به دانلود فایل</span>
              </button>

              <button type="button" class="wpm-method-card" data-source-tab="zip" role="tab" aria-selected="false">
                <div class="wpm-method-top">
                  <div class="wpm-method-badges">
                    <span class="wpm-method-icon"><?= fi_icon('upload-cloud', 18) ?></span>
                  </div>
                  <span class="wpm-method-radio" aria-hidden="true"></span>
                </div>
                <strong class="wpm-method-title">آپلود فایل خروجی</strong>
                <span class="wpm-method-desc">بارگذاری بسته فشرده خروجی از افزونه وردپرس (مناسب سرورهای محدود)</span>
              </button>
            </div>

            <?php $wpmSavedConn = function_exists('fi_wpm_conn_read') ? fi_wpm_conn_read(FASTILIE_ROOT) : ['site_url' => '', 'token' => '']; ?>
            <div class="wpm-source-pane active" data-source-pane="rest">
              <div class="wpm-form-grid">
                <div class="wpm-field">
                  <label for="wpmRestUrl">نشانی سایت وردپرسی</label>
                  <input type="url" id="wpmRestUrl" class="fi-input wpm-soft-input" placeholder="https://example.com" dir="ltr" value="<?= htmlspecialchars((string)$wpmSavedConn['site_url'], ENT_QUOTES, 'UTF-8') ?>">
                  <span class="wpm-field-hint">نشانی اصلی سایت فعلی همراه با https</span>
                </div>
                <div class="wpm-field">
                  <label for="wpmRestToken">کلید اتصال افزونه<?= $wpmSavedConn['token'] !== '' ? ' (ذخیره‌شده)' : '' ?></label>
                  <div class="wpm-input-with-btn">
                    <input type="password" id="wpmRestToken" class="fi-input wpm-soft-input" placeholder="<?= $wpmSavedConn['token'] !== '' ? 'کلید ذخیره شده است (برای تغییر مقدار جدید بزنید)' : 'fst_live_••••••••••••' ?>" dir="ltr" autocomplete="off" value="<?= htmlspecialchars((string)$wpmSavedConn['token'], ENT_QUOTES, 'UTF-8') ?>">
                    <button type="button" class="wpm-inline-paste-btn" id="wpmPasteTokenBtn">چسباندن</button>
                  </div>
                  <span class="wpm-field-hint">مسیر در وردپرس: پیشخوان ← فستی‌لای ← کلید اتصال</span>
                </div>
              </div>

              <div class="wpm-check-bar">
                <div class="wpm-check-bar-text">
                  <?= fi_icon('globe', 16) ?>
                  <span>پیش از رفتن به مرحله بعد می‌توانید صحت اتصال را بررسی کنید.</span>
                </div>
                <div class="wpm-actions-row">
                  <?php if ($wpmSavedConn['token'] !== '' || $wpmSavedConn['site_url'] !== ''): ?>
                    <button type="button" class="fi-btn fi-btn--ghost fi-btn--sm wpm-pill-btn" id="wpmClearConnBtn">پاک کردن اتصال ذخیره‌شده</button>
                  <?php endif; ?>
                  <button type="button" class="fi-btn fi-btn--secondary wpm-pill-btn wpm-btn-white" id="wpmTestRestBtn">بررسی اتصال</button>
                </div>
              </div>
            </div>

            <div class="wpm-source-pane" data-source-pane="zip">
              <label class="wpm-dropzone" id="wpmDropzone" for="wpmZipInput">
                <input type="file" id="wpmZipInput" accept=".zip,application/zip" hidden>
                <div class="wpm-drop-icon"><?= fi_icon('upload-cloud', 32) ?></div>
                <strong>فایل خروجی وردپرس (ZIP) را اینجا بکشید و رها کنید</strong>
                <span class="wpm-muted fi-m-0">یا برای انتخاب فایل کلیک کنید (حداکثر ۵۰۰۰ فایل و ۲۵۰ مگابایت)</span>
              </label>
              <div class="wpm-inline-status" id="wpmZipStatus" hidden></div>
            </div>

            <div class="wpm-manifest-card" id="wpmManifestCard" hidden>
              <div class="wpm-manifest-head">
                <h3>اطلاعات شناسایی‌شده از سایت مبدا</h3>
                <span class="wpm-pill wpm-pill--success"><?= fi_icon('check-circle', 14) ?> اتصال تأیید شد</span>
              </div>
              <div class="wpm-kpi-grid" id="wpmManifestKpis"></div>
            </div>
          </div>

          <div class="wpm-s1-footer">
            <span class="wpm-muted fi-m-0">پس از اتصال، در مرحله ۲ انتخاب می‌کنید کدام بخش‌ها منتقل شوند.</span>
            <div class="wpm-actions-row">
              <button type="button" class="fi-btn fi-btn--primary wpm-pill-btn" id="wpmToStep2Btn">
                <span>بررسی و ادامه به مرحله ۲</span>
                <?= fi_icon('chevron-left', 16) ?>
              </button>
            </div>
          </div>
        </section>
      </div>

      <!-- Left Column (4 cols): 2 Separate Cards (Prerequisite + Reassurance) -->
      <aside class="wpm-col-4 wpm-sticky-aside" aria-label="پیش‌نیاز و امنیت انتقال">
        <section class="fi-card wpm-surface-card wpm-aside-pad">
          <div class="wpm-prereq-head">
            <div>
              <h3 class="wpm-aside-title">پیش‌نیاز: افزونه وردپرس</h3>
              <p class="wpm-summary-note">اگر هنوز افزونه را نصب نکرده‌اید، از اینجا دریافت کنید.</p>
            </div>
            <span class="wpm-icon-badge"><?= fi_icon('download-cloud', 18) ?></span>
          </div>

          <div class="wpm-dl-primary-wrap">
            <?= fi_tools_render_button('wp_migrator_plugin', 'fi-btn fi-btn--secondary wpm-dl-full') ?>
          </div>

          <ol class="wpm-mini-steps">
            <li><span class="wpm-mini-num">۱</span><span>در پیشخوان وردپرس، فایل افزونه را از بخش «افزودن افزونه» نصب و فعال کنید.</span></li>
            <li><span class="wpm-mini-num">۲</span><span>وارد منوی «فستی‌لای» شوید و کلید اتصال را کپی کنید (یا فایل خروجی بگیرید).</span></li>
            <li><span class="wpm-mini-num">۳</span><span>کلید را در کادر مقابل وارد کرده و اتصال را بررسی کنید.</span></li>
          </ol>

          <details class="wpm-tools-details" id="wpmToolsBox">
            <summary>ابزارهای کمکی انتقال ظاهر</summary>
            <div class="wpm-tools-body">
              <?= fi_tools_render_button('site_cloner', 'fi-btn fi-btn--secondary fi-btn--sm') ?>
              <?= fi_tools_render_button('chrome_extension', 'fi-btn fi-btn--secondary fi-btn--sm') ?>
            </div>
          </details>
        </section>

        <section class="fi-card wpm-surface-card wpm-aside-pad">
          <h3 class="wpm-aside-title">خیالتان راحت باشد</h3>
          <ul class="wpm-reassure-list">
            <li><span class="wpm-reassure-ico"><?= fi_icon('check-circle', 16) ?></span><span>هیچ نوشته، محصول یا تنظیمی در سایت وردپرسی شما تغییر یا حذف نمی‌شود.</span></li>
            <li><span class="wpm-reassure-ico"><?= fi_icon('check-circle', 16) ?></span><span>سایت فعلی شما در تمام طول انتقال کاملاً در دسترس بازدیدکنندگان می‌ماند.</span></li>
            <li><span class="wpm-reassure-ico"><?= fi_icon('check-circle', 16) ?></span><span>پیش از اجرای نهایی، همه بخش‌ها و اعداد را در مرحله پیش‌نمایش می‌بینید.</span></li>
          </ul>
        </section>
      </aside>
    </div>
  </div>

  <!-- ==================== مرحله ۲: انتخاب بخش‌های انتقال (Stitch Step 2) ==================== -->
  <div class="wpm-panel" data-panel="2">
    <div class="wpm-grid-12">
      <!-- Right Column (8 cols): Stacked Separate White Cards -->
      <div class="wpm-col-8 wpm-stack-lg" id="wpmEntityChecks">
        <!-- Card 0: Presets + Warnings -->
        <section class="fi-card wpm-surface-card wpm-card-pad">
          <div>
            <h2 class="wpm-headline">چه بخش‌هایی منتقل شوند؟</h2>
            <p class="wpm-muted fi-m-0">می‌توانید یکی از حالت‌های آماده را انتخاب کنید یا تیک هر بخش را به‌صورت دلخواه تغییر دهید.</p>
          </div>

          <div class="wpm-presets" id="wpmPresets" role="group" aria-label="حالت‌های آماده انتخاب">
            <button type="button" class="wpm-preset-btn active" data-preset="all">انتقال کامل سایت</button>
            <button type="button" class="wpm-preset-btn" data-preset="shop">فقط فروشگاه و محصولات</button>
            <button type="button" class="wpm-preset-btn" data-preset="blog">فقط وبلاگ و برگه‌ها</button>
            <button type="button" class="wpm-preset-btn" data-preset="custom">انتخاب دستی</button>
          </div>

          <div class="wpm-currency-banner" id="wpmCurrencyBanner" hidden>
            <label class="fi-switch-row wpm-currency-label">
              <span class="fi-switch-row-label" id="wpmCurrencyBannerText">واحد پول سایت وردپرسی شما «ریال» شناسایی شد. قیمت محصولات، تخفیف‌ها، سفارش‌ها و ارسال به‌صورت خودکار به «تومان» (تقسیم بر ۱۰) تبدیل شوند؟</span>
              <span class="fi-pill-switch">
                <input type="checkbox" id="wpmConvertCurrency" role="switch" checked>
                <span class="fi-pill-track" aria-hidden="true"></span>
              </span>
            </label>
          </div>

          <div class="wpm-dep-warn" id="wpmDepWarn" hidden>
            <div class="wpm-dep-warn-text">
              <?= fi_icon('alert-triangle', 18) ?>
              <span>توجه: بخش‌های دارای تصویر (محصولات، وبلاگ یا برگه‌ها) را انتخاب کرده‌اید اما «رسانه‌ها و تصاویر» تیک نخورده است؛ بدون آن تصاویر شاخص و عکس‌های داخل متن منتقل نمی‌شوند.</span>
            </div>
            <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm wpm-pill-btn wpm-btn-white" id="wpmEnableMediaBtn">فعال کردن رسانه‌ها و تصاویر</button>
          </div>
        </section>

        <!-- Card 1: محتوا، برگه‌ها و سئو -->
        <section class="fi-card wpm-surface-card wpm-card-flush" id="wpmCatCardContent">
          <div class="wpm-cat-card-head">
            <div class="wpm-cat-card-title">
              <span class="wpm-icon-badge"><?= fi_icon('file-text', 18) ?></span>
              <h3 class="wpm-card-title fi-m-0">محتوا، برگه‌ها و سئو</h3>
            </div>
            <span class="wpm-pill wpm-pill--success" id="wpmCatCountContent">۰ مورد آماده</span>
          </div>
          <div class="wpm-row-list" id="wpmCatBodyContent"></div>
        </section>

        <!-- Card 2: رسانه‌ها و تصاویر (+ فیلترهای رسانه داخل همین کارت) -->
        <section class="fi-card wpm-surface-card wpm-card-flush" id="wpmCatCardMedia">
          <div class="wpm-cat-card-head">
            <div class="wpm-cat-card-title">
              <span class="wpm-icon-badge"><?= fi_icon('image', 18) ?></span>
              <h3 class="wpm-card-title fi-m-0">رسانه‌ها و تصاویر</h3>
            </div>
            <span class="wpm-pill" id="wpmCatCountMedia">۰ مورد</span>
          </div>
          <div class="wpm-row-list" id="wpmCatBodyMedia"></div>
          <div class="wpm-embedded-filters" id="wpmMediaFilters" hidden>
            <label class="wpm-switch-line">
              <div class="wpm-switch-text">
                <div class="wpm-switch-title-row">
                  <strong>فقط تصاویر استفاده‌شده در بخش‌های انتخاب‌شده</strong>
                  <span class="wpm-pill wpm-pill--success">پیشنهادی</span>
                </div>
                <span class="wpm-muted-inline">تنها تصاویر شاخص و عکس‌های داخل متن بخش‌های انتخابی منتقل می‌شوند.</span>
              </div>
              <span class="fi-pill-switch">
                <input type="checkbox" id="wpmMediaUsedOnly" role="switch" checked>
                <span class="fi-pill-track" aria-hidden="true"></span>
              </span>
            </label>
            <label class="wpm-switch-line">
              <div class="wpm-switch-text">
                <strong>شامل فایل‌های SVG (با پاکسازی امنیتی)</strong>
                <span class="wpm-muted-inline">فایل‌های وکتور پس از حذف اسکریپت‌های ناامن منتقل می‌شوند.</span>
              </div>
              <span class="fi-pill-switch">
                <input type="checkbox" id="wpmIncludeSvg" role="switch" checked>
                <span class="fi-pill-track" aria-hidden="true"></span>
              </span>
            </label>
          </div>
        </section>

        <!-- Card 3: فروشگاه و مشتریان (+ فیلتر محصولات داخل همین کارت) -->
        <section class="fi-card wpm-surface-card wpm-card-flush" id="wpmCatCardShop">
          <div class="wpm-cat-card-head">
            <div class="wpm-cat-card-title">
              <span class="wpm-icon-badge"><?= fi_icon('shopping-bag', 18) ?></span>
              <h3 class="wpm-card-title fi-m-0">فروشگاه و مشتریان</h3>
            </div>
            <span class="wpm-pill" id="wpmCatCountShop">۰ مورد شناسایی‌شده</span>
          </div>
          <div class="wpm-row-grid-2" id="wpmCatBodyShop"></div>
          <div class="wpm-embedded-filters" id="wpmProductFilters" hidden>
            <label class="wpm-switch-line">
              <div class="wpm-switch-text">
                <strong>فقط محصولات منتشرشده</strong>
                <span class="wpm-muted-inline">برای جلوگیری از انتقال محصولات اضافی، پیش‌نویس و خصوصی نادیده گرفته می‌شوند.</span>
              </div>
              <span class="fi-pill-switch">
                <input type="checkbox" id="wpmPubProductsOnly" role="switch" checked>
                <span class="fi-pill-track" aria-hidden="true"></span>
              </span>
            </label>
            <div class="wpm-cat-filter-pad" id="wpmCatFilterWrap" hidden>
              <div class="wpm-cat-head">
                <span>محدود کردن به دسته‌بندی‌های خاص (اگر هیچ‌کدام تیک نخورد، همه دسته‌ها منتقل می‌شوند):</span>
              </div>
              <div class="wpm-cat-chips" id="wpmCatChecks"></div>
            </div>
          </div>
        </section>

        <!-- Card 4: تنظیمات پیشرفته (کارت مستقل آکاردئونی) -->
        <details class="fi-card wpm-surface-card wpm-adv-card">
          <summary class="wpm-adv-summary">
            <span>تنظیمات پیشرفته (برخورد با موارد تکراری و برگه‌های المنتور — اختیاری)</span>
            <?= fi_icon('chevron-down', 18) ?>
          </summary>
          <div class="wpm-adv-body">
            <div class="wpm-settings-grid">
              <fieldset class="wpm-radio-card">
                <legend>برخورد با موارد تکراری</legend>
                <label class="wpm-radio">
                  <input type="radio" name="conflict_policy" value="skip" checked>
                  <span><strong>رد کردن موارد قبلی (پیشنهادی)</strong><small>مواردی که قبلاً منتقل شده‌اند دست‌نخورده می‌مانند.</small></span>
                </label>
                <label class="wpm-radio">
                  <input type="radio" name="conflict_policy" value="update">
                  <span><strong>جایگزینی با نسخه جدید</strong><small>اطلاعات موارد منتقل‌شده قبلی به‌روزرسانی می‌شود.</small></span>
                </label>
              </fieldset>

              <fieldset class="wpm-radio-card">
                <legend>وضعیت برگه‌های ساخته‌شده با المنتور</legend>
                <label class="wpm-radio">
                  <input type="radio" name="elementor_mode" value="draft" checked>
                  <span><strong>ذخیره به‌عنوان پیش‌نویس (پیشنهادی)</strong><small>ابتدا ظاهر برگه را بررسی و بعد منتشر می‌کنید.</small></span>
                </label>
                <label class="wpm-radio">
                  <input type="radio" name="elementor_mode" value="publish">
                  <span><strong>انتشار مستقیم با متن تمیزشده</strong><small>بدون انتظار بلافاصله به‌عنوان برگه منتشر می‌شود.</small></span>
                </label>
              </fieldset>
            </div>
          </div>
        </details>
      </div>

      <!-- Left Column (4 cols): Sticky Summary Card matching image_386eda/f.png -->
      <aside class="wpm-col-4 wpm-sticky-aside" id="wpmStep2Summary" aria-label="خلاصه انتخاب‌ها">
        <section class="fi-card wpm-surface-card wpm-aside-pad">
          <h3 class="wpm-aside-title">خلاصه انتخاب‌ها</h3>
          <div class="wpm-summary-lines">
            <div class="wpm-kv-row">
              <span>بخش‌های انتخاب‌شده</span>
              <strong id="wpmSumGroups">۰ از ۱۳ بخش</strong>
            </div>
            <div class="wpm-kv-row">
              <span>تعداد کل موارد</span>
              <strong id="wpmSumItems">۰ مورد</strong>
            </div>
            <div class="wpm-kv-row">
              <span>حالت انتخاب</span>
              <strong id="wpmSumPreset">انتقال کامل سایت</strong>
            </div>
          </div>
          <div class="wpm-aside-warn" id="wpmSumDepWarn" hidden>
            رسانه‌ها و تصاویر انتخاب نشده‌اند؛ تصاویر شاخص و عکس‌های داخل متن منتقل نمی‌شوند.
          </div>
          <ul class="wpm-summary-tags" id="wpmSumTags" hidden></ul>
          <div class="wpm-aside-actions">
            <button type="button" class="fi-btn fi-btn--primary wpm-pill-btn wpm-btn-full" id="wpmRunDryBtn">
              <span>بررسی و پیش‌نمایش قبل از انتقال</span>
              <?= fi_icon('chevron-left', 16) ?>
            </button>
            <button type="button" class="fi-btn fi-btn--secondary wpm-pill-btn wpm-btn-full wpm-btn-white" data-goto="1">بازگشت</button>
          </div>
        </section>
      </aside>
    </div>
  </div>

  <!-- ==================== مرحله ۳: پیش‌نمایش و بررسی قبل از اجرا (Stitch Step 3) ==================== -->
  <div class="wpm-panel" data-panel="3">
    <div class="wpm-grid-12">
      <div class="wpm-col-8 wpm-stack-lg">
        <section class="fi-card wpm-surface-card wpm-card-pad">
          <div class="wpm-card-head">
            <div>
              <h2 class="wpm-headline">پیش‌نمایش و بررسی قبل از اجرا</h2>
              <p class="wpm-muted fi-m-0">هنوز هیچ تغییری در سایت شما ثبت نشده است. نتایج زیر شبیه‌سازی دقیق بر اساس تنظیمات مرحله قبل است.</p>
            </div>
          </div>
          <div class="wpm-kpi-grid" id="wpmDryKpis"></div>
          <div class="wpm-highlights" id="wpmDryHighlights"></div>
        </section>

        <section class="fi-card wpm-surface-card wpm-card-flush">
          <div class="wpm-table-card-head">
            <h3 class="wpm-card-title fi-m-0">جزئیات بخش‌های آماده انتقال</h3>
            <div class="wpm-dry-toolbar" id="wpmDryFilterBar" role="group" aria-label="فیلتر جدول پیش‌نمایش">
              <button type="button" class="wpm-preset-btn active" data-dry-filter="all">همه بخش‌ها</button>
              <button type="button" class="wpm-preset-btn" data-dry-filter="warn">فقط موارد دارای هشدار</button>
            </div>
          </div>
          <div class="wpm-table-wrap wpm-table-wrap--flush">
            <table class="wpm-table">
              <thead>
                <tr>
                  <th>بخش</th>
                  <th>تعداد کل</th>
                  <th>ایجاد جدید</th>
                  <th>به‌روزرسانی</th>
                  <th>ردشده</th>
                  <th>توضیحات و هشدارها</th>
                </tr>
              </thead>
              <tbody id="wpmDryTableBody"></tbody>
            </table>
          </div>
        </section>
      </div>

      <aside class="wpm-col-4 wpm-sticky-aside">
        <section class="fi-card wpm-surface-card wpm-aside-pad">
          <div class="wpm-aside-head">
            <span class="wpm-icon-badge wpm-icon-badge--success"><?= fi_icon('shield', 18) ?></span>
            <h3 class="wpm-aside-title">امنیت و بازگشت‌پذیری</h3>
          </div>
          <p class="wpm-summary-note">موارد انتخاب‌شده بدون کوچک‌ترین تغییر روی سایت وردپرسی شما منتقل می‌شوند.</p>
          <div class="wpm-kv-box">
            <div class="wpm-kv-row">
              <span>برخورد با موارد تکراری</span>
              <strong id="wpmDryPolicyLabel">رد کردن مشابه</strong>
            </div>
            <div class="wpm-kv-row">
              <span>وضعیت برگه‌های المنتور</span>
              <strong id="wpmDryElLabel">پیش‌نویس</strong>
            </div>
            <div class="wpm-kv-row">
              <span>پایداری اتصال</span>
              <strong class="wpm-txt-success">تأییدشده</strong>
            </div>
          </div>
          <label class="wpm-backup-switch">
            <div class="wpm-backup-switch-text">
              <strong>پشتیبان‌گیری خودکار قبل از انتقال</strong>
              <span>پیش از شروع، یک اسنپ‌شات کامل از وضعیت فعلی ذخیره می‌شود.</span>
            </div>
            <span class="fi-pill-switch">
              <input type="checkbox" id="wpmAutoBackup" role="switch" checked>
              <span class="fi-pill-track" aria-hidden="true"></span>
            </span>
          </label>
        </section>

        <section class="fi-card wpm-surface-card wpm-aside-pad">
          <h3 class="wpm-aside-title">آماده شروع انتقال</h3>
          <p class="wpm-summary-note">با شروع انتقال، داده‌ها به‌صورت دسته‌ای و امن به پنل جدید وارد می‌شوند و در پایان گزارش کامل سلامت سایت نمایش داده می‌شود.</p>
          <div class="wpm-aside-actions">
            <button type="button" class="fi-btn fi-btn--primary wpm-pill-btn wpm-btn-full" id="wpmStartImportBtn">شروع انتقال نهایی</button>
            <button type="button" class="fi-btn fi-btn--secondary wpm-pill-btn wpm-btn-full wpm-btn-white" data-goto="2">بازگشت به انتخاب بخش‌ها</button>
          </div>
        </section>
      </aside>
    </div>
  </div>

  <!-- ==================== مرحله ۴: انتقال و گزارش نهایی (Stitch Step 4 — image_3875c2.png) ==================== -->
  <div class="wpm-panel wpm-stack-lg" data-panel="4">
    <section class="fi-card wpm-surface-card wpm-card-pad" id="wpmStep4HeroCard">
      <div class="wpm-hero-top">
        <div class="wpm-head-stack">
          <div class="wpm-badge-row">
            <span class="wpm-status-badge ok" id="wpmRunStateBadge"><?= fi_icon('check-circle', 14) ?> <span id="wpmRunStateText">آماده شروع</span></span>
            <span class="wpm-pill wpm-pill--warn" id="wpmRunWarnPill" hidden></span>
          </div>
          <h2 class="wpm-headline" id="wpmStep4Headline">انتقال و گزارش نهایی</h2>
          <p class="wpm-muted fi-m-0" id="wpmRunStatusText">در حال آماده‌سازی برای انتقال دسته‌ای...</p>
        </div>
        <div class="wpm-actions-row wpm-hero-actions">
          <button type="button" class="fi-btn fi-btn--primary wpm-pill-btn" id="wpmJumpAttentionBtn" hidden>
            <?= fi_icon('sliders', 15) ?>
            <span>بررسی موارد نیازمند توجه</span>
          </button>
          <a class="fi-btn fi-btn--secondary wpm-pill-btn wpm-btn-white" id="wpmDownloadReportBtn" href="#" hidden>
            <?= fi_icon('download', 15) ?>
            <span>دانلود گزارش کامل</span>
          </a>
          <button type="button" class="fi-btn fi-btn--secondary wpm-pill-btn wpm-btn-white" id="wpmPauseBtn">توقف موقت</button>
          <button type="button" class="fi-btn fi-btn--secondary wpm-pill-btn wpm-btn-white" id="wpmRetryBtn" hidden>تلاش مجدد موارد خطادار</button>
          <button type="button" class="fi-btn fi-btn--ghost wpm-pill-btn" id="wpmBackToStartBtn" hidden>مهاجرت جدید</button>
        </div>
      </div>

      <div class="wpm-progress-box" id="wpmProgressWrap">
        <div class="wpm-progress-meta">
          <span id="wpmProgressCount">۰ از ۰ مورد</span>
          <div class="wpm-progress-meta-end">
            <span class="wpm-progress-eta" id="wpmProgressEta" hidden></span>
            <strong id="wpmProgressPct">۰٪</strong>
          </div>
        </div>
        <div class="wpm-progress-bar"><div class="wpm-progress-fill fi-wpm-prog-zero" id="wpmProgressFill"></div></div>
      </div>

      <div class="wpm-kpi-grid" id="wpmStep4Kpis" hidden></div>

      <details class="wpm-log-details" id="wpmLogDetails" open>
        <summary>گزارش زنده مراحل اجرا</summary>
        <div class="wpm-log-box" id="wpmLogBox" aria-live="polite"></div>
      </details>
    </section>

    <div class="wpm-v2-cards" id="wpmStep4V2Cards" hidden></div>
    <div class="wpm-final-report" id="wpmFinalReport" hidden></div>
    <div class="wpm-el-section" id="wpmFinalElSection" hidden></div>
  </div>

  <!-- Saved Elementor Pages & Persistent History -->
  <section class="fi-card wpm-surface-card wpm-card-pad wpm-el-card" id="wpmSavedElCard" hidden>
    <div id="wpmSavedElBody"></div>
  </section>

  <section class="fi-card wpm-surface-card wpm-card-pad fi-wpm-history-card" id="wpmHistoryCard" hidden>
    <div class="fi-wpm-history-hd">
      <div>
        <h3 class="wpm-card-title fi-wpm-history-title">تاریخچه و گزارش‌های مهاجرت قبلی</h3>
        <p class="wpm-muted fi-m-0 fi-wpm-history-sub">لاگ‌ها و خطاهای هر مهاجرت ذخیره می‌شوند و در مراجعات بعدی قابل بررسی‌اند.</p>
      </div>
      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm wpm-pill-btn wpm-btn-white" id="wpmRefreshHistoryBtn">بروزرسانی لیست</button>
    </div>
    <div class="wpm-table-wrap">
      <table class="wpm-table" id="wpmHistoryTable" data-fi-paginate="10">
        <thead>
          <tr>
            <th>تاریخ</th>
            <th>مبدا</th>
            <th>وضعیت</th>
            <th>آمار (ایجاد / بروز / رد / خطا)</th>
            <th>عملیات</th>
          </tr>
        </thead>
        <tbody id="wpmHistoryBody"></tbody>
      </table>
    </div>
    <div id="wpmHistoryDetail" class="fi-wpm-history-detail" hidden>
      <div class="fi-wpm-history-detail-hd">
        <strong id="wpmHistoryDetailTitle">جزئیات گزارش</strong>
        <button type="button" class="fi-btn fi-btn--ghost fi-btn--sm" id="wpmHistoryDetailClose">بستن</button>
      </div>
      <div id="wpmHistoryErrors" class="fi-wpm-history-errors"></div>
      <pre id="wpmHistoryLogs" class="fi-wpm-history-logs"></pre>
    </div>
  </section>
</div>
<script src="/assets/wp-migrator-v2.js?v=<?= $ver ?>" defer></script>
<script src="/assets/wp-migrator.js?v=<?= $ver ?>" defer></script>
<?php fi_admin_shell_end();
