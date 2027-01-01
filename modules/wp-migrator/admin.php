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

$ver = rawurlencode(defined('FASTILIE_VERSION') ? FASTILIE_VERSION : '0.9.7.7');
$extraHead = '<link rel="stylesheet" href="/assets/wp-migrator.css?v=' . $ver . '">';

fi_admin_shell_start('مهاجرت از وردپرس', 'system', [
  'subtitle' => 'انتقال ساده و مرحله‌به‌مرحله محصولات، تصاویر، نوشته‌ها، مشتریان، سفارش‌ها و آدرس‌های قدیمی',
  'extra_head' => $extraHead,
]);
?>
<?php require_once dirname(__DIR__, 2) . '/admin/views/settings-nav.php'; fi_settings_hub_nav('wp-migrator', false); ?>
<div class="wpm-wrap" id="wpmApp" data-csrf="<?= htmlspecialchars(fi_csrf(), ENT_QUOTES, 'UTF-8') ?>" data-api="/modules/wp-migrator/api.php">
  <ol class="wpm-stepper" aria-label="مراحل مهاجرت">
    <li class="wpm-step active" data-step="1"><span class="wpm-step-num">۱</span><span class="wpm-step-label">اتصال به سایت قدیمی</span></li>
    <li class="wpm-step" data-step="2"><span class="wpm-step-num">۲</span><span class="wpm-step-label">انتخاب بخش‌های انتقال</span></li>
    <li class="wpm-step" data-step="3"><span class="wpm-step-num">۳</span><span class="wpm-step-label">پیش‌نمایش قبل از اجرا</span></li>
    <li class="wpm-step" data-step="4"><span class="wpm-step-num">۴</span><span class="wpm-step-label">انتقال و گزارش نهایی</span></li>
  </ol>

  <div class="wpm-alert" id="wpmGlobalAlert" hidden></div>

  <section class="fi-card wpm-delta-card" id="wpmDeltaCard" hidden>
    <div class="wpm-delta-head">
      <div>
        <h3 class="wpm-v2-title">به‌روزرسانی تغییرات جدید سایت قدیمی</h3>
        <p class="wpm-muted" id="wpmDeltaMeta"></p>
      </div>
      <div class="wpm-delta-controls">
        <input type="password" id="wpmDeltaToken" class="fi-input" placeholder="توکن اتصال (در صورت نیاز)" dir="ltr" autocomplete="off">
        <button type="button" class="fi-btn fi-btn--primary" id="wpmDeltaBtn">دریافت تغییرات جدید</button>
      </div>
    </div>
  </section>

  <!-- مرحله ۱: اتصال به سایت قدیمی -->
  <section class="fi-card wpm-panel active" data-panel="1">
    <h2 class="wpm-panel-title">مرحله ۱: اتصال به سایت وردپرسی</h2>
    <p class="wpm-muted">یکی از دو روش زیر را انتخاب کنید: اتصال مستقیم با توکن افزونه (سریع‌تر) یا آپلود فایل ZIP خروجی از افزونه مهاجرت فستی‌لای.</p>

    <div class="wpm-guide-strip">
      <span><strong>۱.</strong> افزونه <code>fastilie-migrator</code> را در وردپرس نصب و فعال کنید.</span>
      <span><strong>۲.</strong> توکن اتصال یا فایل ZIP خروجی را از منوی افزونه بردارید.</span>
      <span><strong>۳.</strong> اطلاعات را اینجا وارد کنید تا بخش‌های سایت خوانده شود.</span>
    </div>

    <div class="wpm-tabs" role="tablist">
      <button type="button" class="wpm-tab active" data-source-tab="zip" role="tab" aria-selected="true">آپلود فایل خروجی (ZIP)</button>
      <button type="button" class="wpm-tab" data-source-tab="rest" role="tab" aria-selected="false">اتصال مستقیم به وردپرس با کلید</button>
    </div>

    <div class="wpm-source-pane active" data-source-pane="zip">
      <label class="wpm-dropzone" id="wpmDropzone" for="wpmZipInput">
        <input type="file" id="wpmZipInput" accept=".zip,application/zip" hidden>
        <div class="wpm-drop-icon"><?= fi_icon('upload-cloud', 34) ?></div>
        <strong>فایل ZIP خروجی وردپرس را اینجا بکشید و رها کنید</strong>
        <span class="wpm-muted">یا برای انتخاب فایل کلیک کنید (حداکثر ۵۰۰۰ فایل و ۲۵۰ مگابایت)</span>
      </label>
      <div class="wpm-inline-status" id="wpmZipStatus" hidden></div>
    </div>

    <?php $wpmSavedConn = function_exists('fi_wpm_conn_read') ? fi_wpm_conn_read(FASTILIE_ROOT) : ['site_url' => '', 'token' => '']; ?>
    <div class="wpm-source-pane" data-source-pane="rest">
      <div class="wpm-form-grid">
        <div class="wpm-field">
          <label for="wpmRestUrl">آدرس سایت وردپرس</label>
          <input type="url" id="wpmRestUrl" class="fi-input" placeholder="https://example.com" dir="ltr" value="<?= htmlspecialchars((string)$wpmSavedConn['site_url'], ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="wpm-field">
          <label for="wpmRestToken">توکن اتصال<?= $wpmSavedConn['token'] !== '' ? ' (ذخیره‌شده)' : '' ?></label>
          <input type="password" id="wpmRestToken" class="fi-input" placeholder="<?= $wpmSavedConn['token'] !== '' ? 'توکن ذخیره شده است (برای تغییر مقدار جدید بزنید)' : 'توکن تولیدشده در افزونه وردپرس' ?>" dir="ltr" autocomplete="off" value="<?= htmlspecialchars((string)$wpmSavedConn['token'], ENT_QUOTES, 'UTF-8') ?>">
        </div>
      </div>
      <div class="wpm-actions-row">
        <button type="button" class="fi-btn fi-btn--primary" id="wpmTestRestBtn">اتصال و خواندن اطلاعات سایت</button>
        <?php if ($wpmSavedConn['token'] !== '' || $wpmSavedConn['site_url'] !== ''): ?>
          <button type="button" class="fi-btn fi-btn--ghost fi-btn--sm" id="wpmClearConnBtn">پاک کردن اتصال ذخیره‌شده</button>
        <?php endif; ?>
      </div>
    </div>

    <div class="wpm-manifest-card" id="wpmManifestCard" hidden>
      <h3>اطلاعات شناسایی‌شده از سایت مبدا</h3>
      <div class="wpm-kpi-grid" id="wpmManifestKpis"></div>
      <div class="wpm-actions-row wpm-actions-end">
        <button type="button" class="fi-btn fi-btn--primary" id="wpmToStep2Btn">ادامه به انتخاب بخش‌ها</button>
      </div>
    </div>

    <details class="wpm-tools-details" id="wpmToolsBox">
      <summary>دانلود افزونه مهاجرت وردپرس و ابزارهای کمکی انتقال ظاهر</summary>
      <div class="wpm-tools-body">
        <?= fi_tools_render_button('wp_migrator_plugin', 'fi-btn fi-btn--secondary fi-btn--sm') ?>
        <?= fi_tools_render_button('site_cloner', 'fi-btn fi-btn--secondary fi-btn--sm') ?>
        <?= fi_tools_render_button('chrome_extension', 'fi-btn fi-btn--secondary fi-btn--sm') ?>
      </div>
    </details>
  </section>

  <!-- مرحله ۲: انتخاب بخش‌های انتقال -->
  <section class="fi-card wpm-panel" data-panel="2">
    <h2 class="wpm-panel-title">مرحله ۲: چه بخش‌هایی منتقل شوند؟</h2>
    <p class="wpm-muted">می‌توانید یکی از حالت‌های آماده را انتخاب کنید یا تیک هر بخش را به‌صورت دلخواه تغییر دهید.</p>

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
      <span>توجه: «محصولات» را انتخاب کرده‌اید اما «رسانه‌ها و تصاویر» تیک نخورده است؛ بدون آن تصاویر محصولات منتقل نمی‌شوند.</span>
      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="wpmEnableMediaBtn">فعال کردن رسانه‌ها و تصاویر</button>
    </div>

    <div class="wpm-check-grid" id="wpmEntityChecks"></div>

    <div class="wpm-filter-card" id="wpmProductFilters" hidden>
      <div class="wpm-filter-head">
        <strong>فیلتر انتخاب محصولات</strong>
        <span class="wpm-muted-inline">برای جلوگیری از انتقال محصولات اضافی یا پیش‌نویس</span>
      </div>
      <label class="fi-switch-row wpm-filter-check">
        <span class="fi-switch-row-label"><strong>فقط محصولات منتشرشده</strong> — محصولات پیش‌نویس و خصوصی نادیده گرفته می‌شوند.</span>
        <span class="fi-pill-switch">
          <input type="checkbox" id="wpmPubProductsOnly" role="switch" checked>
          <span class="fi-pill-track" aria-hidden="true"></span>
        </span>
      </label>
      <div class="wpm-cat-filter" id="wpmCatFilterWrap" hidden>
        <div class="wpm-cat-head">
          <span>محدود کردن به دسته‌بندی‌های خاص (اگر هیچ‌کدام تیک نخورد، همه دسته‌ها منتقل می‌شوند):</span>
        </div>
        <div class="wpm-cat-chips" id="wpmCatChecks"></div>
      </div>
    </div>

    <div class="wpm-filter-card" id="wpmMediaFilters" hidden>
      <div class="wpm-filter-head">
        <strong>فیلتر رسانه‌ها و تصاویر</strong>
        <span class="wpm-muted-inline">برای جلوگیری از انتقال تصاویر اضافی کتابخانه رسانه</span>
      </div>
      <label class="fi-switch-row wpm-filter-check">
        <span class="fi-switch-row-label"><strong>فقط تصاویر استفاده‌شده در بخش‌های انتخاب‌شده (پیشنهادی)</strong> — تنها تصاویر شاخص و عکس‌های داخل متن بخش‌های انتخابی منتقل می‌شوند.</span>
        <span class="fi-pill-switch">
          <input type="checkbox" id="wpmMediaUsedOnly" role="switch" checked>
          <span class="fi-pill-track" aria-hidden="true"></span>
        </span>
      </label>
      <label class="fi-switch-row wpm-filter-check">
        <span class="fi-switch-row-label"><strong>شامل فایل‌های SVG (با پاکسازی امنیتی)</strong> — فایل‌های وکتور SVG پس از حذف اسکریپت‌های ناامن منتقل می‌شوند.</span>
        <span class="fi-pill-switch">
          <input type="checkbox" id="wpmIncludeSvg" role="switch" checked>
          <span class="fi-pill-track" aria-hidden="true"></span>
        </span>
      </label>
    </div>

    <details class="wpm-adv-details">
      <summary>تنظیمات پیشرفته (برخورد با موارد تکراری و برگه‌های المنتور — اختیاری)</summary>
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
    </details>

    <div class="wpm-actions-row wpm-actions-between">
      <button type="button" class="fi-btn" data-goto="1">بازگشت</button>
      <button type="button" class="fi-btn fi-btn--primary" id="wpmRunDryBtn">بررسی و پیش‌نمایش قبل از انتقال</button>
    </div>
  </section>

  <!-- مرحله ۳: پیش‌نمایش قبل از اجرا -->
  <section class="fi-card wpm-panel" data-panel="3">
    <h2 class="wpm-panel-title">مرحله ۳: پیش‌نمایش قبل از اجرا</h2>
    <p class="wpm-muted">هنوز هیچ تغییری در سایت شما ثبت نشده است. فهرست زیر را بررسی کنید و در صورت تایید انتقال را شروع کنید.</p>

    <div class="wpm-highlights" id="wpmDryHighlights"></div>

    <div class="wpm-table-wrap">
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

    <div class="wpm-actions-row wpm-actions-between">
      <button type="button" class="fi-btn" data-goto="2">بازگشت به انتخاب بخش‌ها</button>
      <button type="button" class="fi-btn fi-btn--primary" id="wpmStartImportBtn">شروع انتقال نهایی</button>
    </div>
  </section>

  <!-- مرحله ۴: اجرای مهاجرت و گزارش نهایی -->
  <section class="fi-card wpm-panel" data-panel="4">
    <div class="wpm-run-head">
      <h2 class="wpm-panel-title fi-m-0">مرحله ۴: انتقال و گزارش نهایی</h2>
      <span class="wpm-status-badge ok" id="wpmRunStateBadge">آماده شروع</span>
    </div>
    <p class="wpm-muted" id="wpmRunStatusText">در حال آماده‌سازی برای انتقال دسته‌ای...</p>

    <div class="wpm-progress-box">
      <div class="wpm-progress-bar"><div class="wpm-progress-fill" id="wpmProgressFill" class="fi-wpm-prog-zero"></div></div>
      <div class="wpm-progress-meta">
        <span id="wpmProgressPct">۰٪</span>
        <span id="wpmProgressCount">۰ از ۰ مورد</span>
      </div>
    </div>

    <div class="wpm-actions-row">
      <button type="button" class="fi-btn" id="wpmPauseBtn">توقف موقت</button>
      <button type="button" class="fi-btn" id="wpmRetryBtn" hidden>تلاش مجدد موارد خطادار</button>
      <a class="fi-btn fi-btn--primary" id="wpmDownloadReportBtn" href="#" hidden>دانلود گزارش کامل مهاجرت</a>
    </div>

    <div class="wpm-log-box" id="wpmLogBox" aria-live="polite"></div>
    <div class="wpm-final-report" id="wpmFinalReport" hidden></div>
    <div class="wpm-v2-cards" id="wpmStep4V2Cards" hidden></div>
    <div class="wpm-el-section" id="wpmFinalElSection" hidden></div>
  </section>

  <section class="fi-card wpm-el-card" id="wpmSavedElCard" hidden>
    <div id="wpmSavedElBody"></div>
  </section>
  <section class="fi-card fi-wpm-history-card" id="wpmHistoryCard" hidden>
    <div class="fi-wpm-history-hd">
      <div>
        <h3 class="wpm-v2-title fi-wpm-history-title">تاریخچه و گزارش‌های مهاجرت قبلی</h3>
        <p class="wpm-muted fi-wpm-history-sub">لاگ‌ها و خطاهای هر مهاجرت ذخیره می‌شوند و در مراجعات بعدی قابل بررسی‌اند.</p>
      </div>
      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="wpmRefreshHistoryBtn">بروزرسانی لیست</button>
    </div>
    <div class="wpm-table-wrap">
      <table class="wpm-table">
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
