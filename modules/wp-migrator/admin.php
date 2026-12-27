<?php
declare(strict_types=1);

/**
 * Fastilie WordPress/WooCommerce/Elementor Importer — 100% Persian RTL 4-Step Wizard.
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

$ver = rawurlencode(defined('FASTILIE_VERSION') ? FASTILIE_VERSION : '0.9.4.0');
$extraHead = '<link rel="stylesheet" href="/assets/wp-migrator.css?v=' . $ver . '">';

fi_admin_shell_start('مهاجرت از وردپرس', 'system', [
  'subtitle' => 'انتقال امن محصولات ووکامرس، نوشته‌ها، برگه‌های المنتور، مشتریان، سفارش‌ها و ریدایرکت‌های ۳۰۱',
  'extra_head' => $extraHead,
]);
?>
<?php require_once dirname(__DIR__, 2) . '/admin/views/settings-nav.php'; fi_settings_hub_nav('wp-migrator', false); ?>
<div class="wpm-wrap" id="wpmApp" data-csrf="<?= htmlspecialchars(fi_csrf(), ENT_QUOTES, 'UTF-8') ?>" data-api="/modules/wp-migrator/api.php">
  <ol class="wpm-stepper" aria-label="مراحل مهاجرت">
    <li class="wpm-step active" data-step="1"><span class="wpm-step-num">۱</span><span class="wpm-step-label">انتخاب منبع داده</span></li>
    <li class="wpm-step" data-step="2"><span class="wpm-step-num">۲</span><span class="wpm-step-label">انتخاب موارد و تنظیمات</span></li>
    <li class="wpm-step" data-step="3"><span class="wpm-step-num">۳</span><span class="wpm-step-label">پیش‌نمایش آزمایشی</span></li>
    <li class="wpm-step" data-step="4"><span class="wpm-step-num">۴</span><span class="wpm-step-label">اجرا و گزارش نهایی</span></li>
  </ol>

  <div class="wpm-alert" id="wpmGlobalAlert" hidden></div>

  <section class="fi-card" id="wpmToolsBox" style="margin-bottom:14px">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:10px">
      <strong style="font-size:13.5px">ابزارهای جانبی مهاجرت از وردپرس و انتقال ظاهر</strong>
      <span class="fi-badge fi-badge--ok">پیشنهادی برای انتقال ظاهر: کلون‌ساز فستی‌لای</span>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      <?= fi_tools_render_button('wp_migrator_plugin', 'fi-btn fi-btn--secondary fi-btn--sm') ?>
      <?= fi_tools_render_button('site_cloner', 'fi-btn fi-btn--secondary fi-btn--sm') ?>
      <?= fi_tools_render_button('chrome_extension', 'fi-btn fi-btn--secondary fi-btn--sm') ?>
    </div>
  </section>

  <section class="fi-card wpm-delta-card" id="wpmDeltaCard" hidden>
    <div class="wpm-delta-head">
      <div>
        <h3 class="wpm-v2-title">همگام‌سازی نهایی تغییرات جدید (Delta Sync)</h3>
        <p class="wpm-muted" id="wpmDeltaMeta"></p>
      </div>
      <div class="wpm-delta-controls">
        <input type="password" id="wpmDeltaToken" class="fi-input" placeholder="توکن اتصال REST (در صورت نیاز)" dir="ltr" autocomplete="off">
        <button type="button" class="fi-btn fi-btn--primary" id="wpmDeltaBtn">همگام‌سازی نهایی تغییرات جدید (Delta Sync)</button>
      </div>
    </div>
  </section>

  <!-- مرحله ۱: انتخاب منبع داده -->
  <section class="fi-card wpm-panel active" data-panel="1">
    <h2 class="wpm-panel-title">مرحله ۱: انتخاب منبع داده</h2>
    <p class="wpm-muted">بسته خروجی افزونه <code>fastilie-migrator</code> (نسخه اسکیما ۱.۰ تا ۲.۰) را به‌صورت فایل ZIP آپلود کنید یا مستقیماً از طریق REST API به سایت وردپرس متصل شوید.</p>

    <div class="wpm-tabs" role="tablist">
      <button type="button" class="wpm-tab active" data-source-tab="zip" role="tab" aria-selected="true">آپلود بسته مهاجرت (ZIP)</button>
      <button type="button" class="wpm-tab" data-source-tab="rest" role="tab" aria-selected="false">اتصال مستقیم به سایت وردپرس (REST API)</button>
    </div>

    <div class="wpm-source-pane active" data-source-pane="zip">
      <label class="wpm-dropzone" id="wpmDropzone" for="wpmZipInput">
        <input type="file" id="wpmZipInput" accept=".zip,application/zip" hidden>
        <div class="wpm-drop-icon"><?= fi_icon('upload-cloud', 34) ?></div>
        <strong>فایل ZIP خروجی وردپرس را اینجا بکشید و رها کنید</strong>
        <span class="wpm-muted">یا برای انتخاب فایل از سیستم کلیک کنید (حداکثر ۵۰۰۰ فایل و ۲۵۰ مگابایت پس از استخراج)</span>
      </label>
      <div class="wpm-inline-status" id="wpmZipStatus" hidden></div>
    </div>

    <div class="wpm-source-pane" data-source-pane="rest">
      <div class="wpm-form-grid">
        <div class="wpm-field">
          <label for="wpmRestUrl">آدرس سایت وردپرس</label>
          <input type="url" id="wpmRestUrl" class="fi-input" placeholder="https://example.com" dir="ltr">
        </div>
        <div class="wpm-field">
          <label for="wpmRestToken">توکن اتصال</label>
          <input type="password" id="wpmRestToken" class="fi-input" placeholder="توکن تولیدشده در افزونه وردپرس" dir="ltr" autocomplete="off">
        </div>
      </div>
      <div class="wpm-actions-row">
        <button type="button" class="fi-btn fi-btn--primary" id="wpmTestRestBtn">تست اتصال و خواندن اطلاعات</button>
      </div>
    </div>

    <div class="wpm-manifest-card" id="wpmManifestCard" hidden>
      <h3>خلاصه اطلاعات سایت مبدا</h3>
      <div class="wpm-kpi-grid" id="wpmManifestKpis"></div>
      <div class="wpm-actions-row wpm-actions-end">
        <button type="button" class="fi-btn fi-btn--primary" id="wpmToStep2Btn">ادامه به انتخاب موارد</button>
      </div>
    </div>
  </section>

  <!-- مرحله ۲: انتخاب موارد و تنظیمات -->
  <section class="fi-card wpm-panel" data-panel="2">
    <h2 class="wpm-panel-title">مرحله ۲: انتخاب موارد و تنظیمات</h2>
    <p class="wpm-muted">بخش‌هایی که قصد انتقال آن‌ها را دارید انتخاب کنید و نحوه مدیریت موارد تکراری و برگه‌های المنتور را مشخص نمایید.</p>

    <div class="wpm-currency-banner" id="wpmCurrencyBanner" hidden>
      <label class="wpm-currency-label">
        <input type="checkbox" id="wpmConvertCurrency" checked>
        <span id="wpmCurrencyBannerText">واحد پول سایت وردپرسی شما «ریال» شناسایی شد. قیمت محصولات، تخفیف‌ها، سفارش‌ها و ارسال به‌صورت خودکار به «تومان» (تقسیم بر ۱۰) تبدیل شوند؟</span>
      </label>
    </div>

    <div class="wpm-check-grid" id="wpmEntityChecks"></div>

    <div class="wpm-settings-grid">
      <fieldset class="wpm-radio-card">
        <legend>سیاست برخورد با موارد تکراری</legend>
        <label class="wpm-radio">
          <input type="radio" name="conflict_policy" value="skip" checked>
          <span><strong>رد کردن موارد تکراری (پیشنهادی)</strong><small>موارد قبلاً منتقل‌شده دست‌نخورده باقی می‌مانند.</small></span>
        </label>
        <label class="wpm-radio">
          <input type="radio" name="conflict_policy" value="update">
          <span><strong>به‌روزرسانی موارد موجود</strong><small>اطلاعات موارد منتقل‌شده قبلی با نسخه جدید جایگزین می‌شود.</small></span>
        </label>
      </fieldset>

      <fieldset class="wpm-radio-card">
        <legend>نحوه انتقال برگه‌های ساخته‌شده با المنتور</legend>
        <label class="wpm-radio">
          <input type="radio" name="elementor_mode" value="draft" checked>
          <span><strong>ذخیره به‌عنوان پیش‌نویس برای بازبینی طراحی (پیشنهادی)</strong><small>بدون انتشار عمومی ذخیره می‌شود تا ظاهر آن بررسی شود.</small></span>
        </label>
        <label class="wpm-radio">
          <input type="radio" name="elementor_mode" value="publish">
          <span><strong>انتشار مستقیم با HTML تمیزشده</strong><small>پس از پاکسازی XSS مستقیماً به‌عنوان برگه منتشر می‌شود.</small></span>
        </label>
      </fieldset>
    </div>

    <div class="wpm-actions-row wpm-actions-between">
      <button type="button" class="fi-btn" data-goto="1">بازگشت به مرحله قبل</button>
      <button type="button" class="fi-btn fi-btn--primary" id="wpmRunDryBtn">اجرای پیش‌نمایش آزمایشی (Dry Run)</button>
    </div>
  </section>

  <!-- مرحله ۳: پیش‌نمایش آزمایشی -->
  <section class="fi-card wpm-panel" data-panel="3">
    <h2 class="wpm-panel-title">مرحله ۳: پیش‌نمایش آزمایشی (Dry Run)</h2>
    <p class="wpm-muted">این مرحله صرفاً اعتبارسنجی است و هیچ تغییری در دیتابیس یا فایل‌های سایت ایجاد نکرده است.</p>

    <div class="wpm-highlights" id="wpmDryHighlights"></div>

    <div class="wpm-table-wrap">
      <table class="wpm-table">
        <thead>
          <tr>
            <th>نوع داده</th>
            <th>تعداد کل</th>
            <th>ایجاد جدید</th>
            <th>به‌روزرسانی</th>
            <th>ردشده</th>
            <th>هشدارها</th>
          </tr>
        </thead>
        <tbody id="wpmDryTableBody"></tbody>
      </table>
    </div>

    <div class="wpm-actions-row wpm-actions-between">
      <button type="button" class="fi-btn" data-goto="2">بازگشت به تنظیمات</button>
      <button type="button" class="fi-btn fi-btn--primary" id="wpmStartImportBtn">شروع انتقال نهایی</button>
    </div>
  </section>

  <!-- مرحله ۴: اجرای مهاجرت و گزارش نهایی -->
  <section class="fi-card wpm-panel" data-panel="4">
    <h2 class="wpm-panel-title">مرحله ۴: اجرای مهاجرت و گزارش نهایی</h2>
    <p class="wpm-muted" id="wpmRunStatusText">در حال آماده‌سازی برای انتقال دسته‌ای...</p>

    <div class="wpm-progress-box">
      <div class="wpm-progress-bar"><div class="wpm-progress-fill" id="wpmProgressFill" style="width:0%"></div></div>
      <div class="wpm-progress-meta">
        <span id="wpmProgressPct">۰٪</span>
        <span id="wpmProgressCount">۰ از ۰ مورد</span>
      </div>
    </div>

    <div class="wpm-actions-row">
      <button type="button" class="fi-btn" id="wpmPauseBtn">توقف موقت</button>
      <button type="button" class="fi-btn" id="wpmRetryBtn" hidden>تلاش مجدد موارد خطادار</button>
      <a class="fi-btn fi-btn--primary" id="wpmDownloadReportBtn" href="#" hidden>دانلود گزارش کامل (JSON)</a>
    </div>

    <div class="wpm-log-box" id="wpmLogBox" aria-live="polite"></div>
    <div class="wpm-final-report" id="wpmFinalReport" hidden></div>
    <div class="wpm-v2-cards" id="wpmStep4V2Cards" hidden></div>
    <div class="wpm-el-section" id="wpmFinalElSection" hidden></div>
  </section>

  <section class="fi-card wpm-el-card" id="wpmSavedElCard" hidden>
    <div id="wpmSavedElBody"></div>
  </section>
</div>
<script src="/assets/wp-migrator-v2.js?v=<?= $ver ?>" defer></script>
<script src="/assets/wp-migrator.js?v=<?= $ver ?>" defer></script>
<?php fi_admin_shell_end();
