<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';
fi_require_perm_page('site');

$d = fi_read();
$items = $d['mapping'] ?? [];
$state = fi_site_read_state(FASTILIE_ROOT);
$active = $state['active'];
$staging = $state['staging'];
$backups = $state['backups'];
$partialsState = fi_partials_read(FASTILIE_ROOT);
$globalPartials = array_values($partialsState['partials']);
usort($globalPartials, fn($a, $b) => strcmp((string)($a['slug'] ?? ''), (string)($b['slug'] ?? '')));
$pagesState = fi_pages_read(FASTILIE_ROOT);
$managedPages = array_values($pagesState['pages']);
usort($managedPages, fn($a, $b) => strcmp((string)($a['slug'] ?? ''), (string)($b['slug'] ?? '')));
$dupSources = function_exists('fi_page_list_duplicable_sources') ? fi_page_list_duplicable_sources(FASTILIE_ROOT) : [];

$hasZipExt = class_exists(ZipArchive::class);
$maxMb = round(FASTILIE_MAX_ZIP_BYTES / (1024 * 1024), 1);
$hasSlugQuery = trim((string)($_GET['slug'] ?? '')) !== '';
$openPageDrawer = $hasSlugQuery || empty($managedPages);
$openZipDrawer = !$active || !empty($staging);

$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$fmtDate = static function (?string $iso): string {
  if (!$iso) return '—';
  $ts = strtotime($iso);
  return function_exists('fi_jalali_date') ? fi_jalali_date($iso) : ($ts ? gmdate('Y-m-d H:i', $ts) : $iso);
};
$fmtSize = static function (int $bytes): string {
  if ($bytes >= 1024 * 1024) return round($bytes / (1024 * 1024), 2) . ' MB';
  if ($bytes >= 1024) return round($bytes / 1024, 1) . ' KB';
  return $bytes . ' B';
};
$reasonLabel = static fn(string $r): string => match ($r) {
  'replace' => 'بکاپ خودکار پیش از جایگزینی',
  'rollback' => 'بکاپ ایمنی پیش از بازگردانی',
  default => $r,
};
require_once __DIR__ . '/layout.php';

fi_admin_shell_start('قالب و صفحات سایت', 'site', ['subtitle' => 'مدیریت برگه‌ها، قالب فعال، نسخه‌های قبلی و پرامپت‌های اتصال AI']);
?>
<main class="wrap site-page">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:12px">
      <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/settings.php">→ بازگشت به تنظیمات</a>
      <?php if (function_exists('fi_admin_role') && fi_admin_role() === 'owner'): ?>
        <a class="fi-btn fi-btn--ghost fi-btn--sm" href="/admin/site.php?tab=module-dev">مستندات توسعه‌دهندگان</a>
      <?php endif; ?>
    </div>
    <div class="site-tabs" id="siteTabBar" role="tablist">
      <button type="button" class="site-tab active" data-stab="pages"><?= fi_icon('file-text', 15) ?><span>صفحات سایت</span></button>
      <button type="button" class="site-tab" data-stab="upload"><?= fi_icon('upload-cloud', 15) ?><span>قالب سایت و نسخه‌ها</span></button>
      <button type="button" class="site-tab" data-stab="integration"><?= fi_icon('code', 15) ?><span>مرکز طراح و پرامپت AI</span></button>
    </div>

    <!-- Tab 1: Pages -->
    <section class="panel" id="page-manager">
      <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px">
        <div>
          <h1 style="margin:0 0 4px">صفحات سایت</h1>
          <p style="margin:0">صفحات موجود را مستقیماً در ویرایشگر بصری تغییر دهید، از آن‌ها کپی بگیرید یا برگه HTML جدید اضافه کنید.</p>
        </div>
        <button type="button" class="fi-btn fi-btn--primary" id="toggleNewPageBtn" aria-expanded="<?= $openPageDrawer ? 'true' : 'false' ?>">
          <?= $openPageDrawer ? 'بستن فرم افزودن برگه' : '+ افزودن یا ویرایش برگه (HTML)' ?>
        </button>
      </div>

      <div id="pageNotice" class="msg-box" role="status" aria-live="polite"></div>

      <?php if ($managedPages): ?>
        <div class="history-list" style="margin-bottom:16px">
          <?php foreach ($managedPages as $pg): ?>
            <div class="history-item">
              <div class="history-info">
                <b>
                  <?= $e($pg['title'] ?? $pg['url']) ?>
                  <code style="font-size:11px;color:var(--fi-text)"><?= $e($pg['url'] ?? '/') ?></code>
                  <?php if (!empty($pg['auth_required'])): ?><span class="pill-auth">برگه خصوصی</span><?php endif; ?>
                </b>
                <span>فایل: <?= $e($pg['file'] ?? '') ?> · آخرین تغییر: <?= $e($fmtDate($pg['updated_at'] ?? null)) ?> · <?= count($pg['backups'] ?? []) ?> بکاپ</span>
              </div>
              <div class="actions fi-row-actions">
                <a class="fi-btn fi-btn--primary" style="padding:6px 12px;font-size:12px" href="/admin/visual-editor.php?url=<?= urlencode((string)($pg['url'] ?? '/')) ?>">ویرایش بصری</a>
                <a class="view-site" href="<?= $e($pg['url'] ?? '/') ?>" target="_blank" rel="noopener">مشاهده ↗</a>
                <button type="button" class="btn-secondary page-dup-btn" data-source="<?= $e($pg['file'] ?? '') ?>">تکثیر</button>
                <button type="button" class="btn-secondary page-toggle-auth" data-slug="<?= $e($pg['slug'] ?? '') ?>" data-next-auth="<?= !empty($pg['auth_required']) ? '0' : '1' ?>">
                  <?= !empty($pg['auth_required']) ? 'عمومی کردن' : 'خصوصی کردن' ?>
                </button>
                <?php if (!empty($pg['backups'][0]['id'])): ?>
                  <button type="button" class="btn-secondary page-rollback-btn" data-slug="<?= $e($pg['slug'] ?? '') ?>" data-backup-id="<?= $e($pg['backups'][0]['id']) ?>">بازگردانی قبلی</button>
                <?php endif; ?>
                <button type="button" class="btn-danger page-delete-btn" data-slug="<?= $e($pg['slug'] ?? '') ?>">حذف</button>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div id="newPageDrawer"<?= $openPageDrawer ? '' : ' hidden' ?> style="border-top:1px solid var(--fi-border);padding-top:16px;margin-top:8px">
        <h2 style="margin:0 0 6px">افزودن یا جایگزینی برگه با HTML</h2>
        <p style="margin:0 0 12px">خروجی HTML ساخته‌شده با هوش مصنوعی را پیست کنید یا فایل <code>.html</code> را بارگذاری نمایید. هر ذخیره به‌صورت خودکار بکاپ می‌گیرد.</p>

        <form id="singlePageForm" class="page-form">
          <div class="page-form-row" style="grid-template-columns:1fr 1fr">
            <label>مسیر برگه (Slug — برای صفحه اصلی خالی بگذارید)
              <input type="text" id="pageSlug" name="slug" dir="ltr" placeholder="مثلاً about یا contact">
            </label>
            <label>عنوان برگه (اختیاری)
              <input type="text" id="pageTitle" name="title" placeholder="مثلاً درباره ما">
            </label>
          </div>

          <div class="fi-mode-switch" id="pageSourceMode" role="tablist" aria-label="روش ورود کد برگه">
            <button type="button" class="fi-mode-btn active" data-page-mode="paste" aria-selected="true">پیست کد HTML</button>
            <button type="button" class="fi-mode-btn" data-page-mode="file" aria-selected="false">آپلود فایل .html</button>
          </div>

          <div id="pagePasteWrap">
            <label>کد HTML برگه
              <textarea id="pageHtmlCode" name="html" class="prompt-box fi-code-input" dir="ltr" placeholder="<!DOCTYPE html>&#10;<html lang=&quot;fa&quot; dir=&quot;rtl&quot;>... کد HTML را اینجا پیست کنید"></textarea>
            </label>
          </div>

          <div id="pageFileWrap" hidden>
            <label>انتخاب فایل HTML از سیستم (.html یا .htm)
              <input type="file" id="pageHtmlFile" name="html_file" accept=".html,.htm">
            </label>
          </div>

          <details class="fi-subbox" style="margin:10px 0;padding:10px 14px">
            <summary style="cursor:pointer;font-weight:700;font-size:12.5px">تنظیمات پیشرفته برگه (دسترسی خصوصی و تزریق اسکریپت)</summary>
            <div style="display:grid;gap:10px;margin-top:12px">
              <label class="check-inline"><input type="checkbox" name="auto_inject" id="autoInjectCheck" value="1" checked> اتصال خودکار اسکریپت‌های فستی‌لای (فرم‌ها، ویرایشگر و روتر)</label>
              <label class="check-inline"><input type="checkbox" name="auth_required" value="1"> فقط برای کاربران واردشده (برگه خصوصی)</label>
              <label style="max-width:260px">مسیر هدایت کاربران مهمان (اگر برگه خصوصی باشد)
                <input type="text" name="login_redirect" value="/login/" dir="ltr" placeholder="/login/">
              </label>
            </div>
          </details>

          <div class="actions" style="justify-content:flex-end">
            <button type="submit" id="savePageBtn">ذخیره و انتشار برگه</button>
          </div>
        </form>

        <div class="fi-preview-panel" id="pagePreviewPanel" style="margin-top:14px">
          <div class="fi-preview-hd">
            <div>
              <strong>پیش‌نمایش زنده امن</strong>
              <small id="pagePreviewMeta">پیش‌نمایش امن (بدون اجرای کدهای مخرب) — کد HTML را جای‌گذاری کنید یا فایل انتخاب نمایید</small>
            </div>
            <div class="actions fi-row-actions">
              <button type="button" class="btn-secondary fi-vp-btn active" id="previewVpDesktop" data-vp="desktop">دسکتاپ (۱۰۰٪)</button>
              <button type="button" class="btn-secondary fi-vp-btn" id="previewVpMobile" data-vp="mobile">موبایل (۳۹۰px)</button>
            </div>
          </div>
          <div class="fi-preview-stage" id="pagePreviewStage">
            <iframe id="pagePreviewFrame" class="fi-preview-frame" sandbox="allow-same-origin" title="پیش‌نمایش زنده امن برگه"></iframe>
          </div>
        </div>
      </div>

      <?php if ($dupSources): ?>
      <details class="fi-subbox" id="dupDetails" style="margin-top:16px;padding:12px 14px">
        <summary style="cursor:pointer;font-weight:700;font-size:13px">تکثیر سریع از صفحه موجود (ساخت صفحه جدید از روی الگوی فعلی)</summary>
        <div id="pageDuplicateBox" style="margin-top:12px">
          <p style="margin:0 0 10px;font-size:12.5px">یک صفحه موجود سایت (حتی صفحات داخل قالب ZIP) را انتخاب کنید تا با مسیر جدید کپی، اسکن و مستقیماً در ویرایشگر بصری باز شود.</p>
          <form id="duplicatePageForm" class="page-form">
            <div class="page-form-row" style="grid-template-columns:1.2fr 1fr 1fr">
              <label>صفحه مبدا (الگو)
                <select id="dupSourceSelect" name="source" required>
                  <?php foreach ($dupSources as $ds): ?>
                    <option value="<?= $e($ds['file']) ?>"><?= $e($ds['title'] !== $ds['file'] ? ($ds['title'] . ' (' . $ds['file'] . ')') : $ds['file']) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <label>نشانی اینترنتی صفحه (با حروف انگلیسی)
                <input type="text" id="dupTargetSlug" name="slug" dir="ltr" placeholder="مثلاً project-brand-x" required>
              </label>
              <label>عنوان صفحه جدید (اختیاری)
                <input type="text" id="dupTargetTitle" name="title" placeholder="مثلاً مطالعه موردی برند X">
              </label>
            </div>
            <div class="actions" style="justify-content:flex-end;margin-top:8px">
              <button type="submit" id="dupPageBtn">تکثیر و باز کردن در ویرایشگر بصری ←</button>
            </div>
          </form>
          <div id="dupNotice" class="msg-box" role="status" aria-live="polite"></div>
        </div>
      </details>
      <?php endif; ?>
    </section>

    <!-- Tab 2: Live Theme, ZIP Upload, Staging Preview & Rollback History -->
    <section class="panel" id="site-upload">
      <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:12px">
        <div>
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:4px">
            <h1 style="margin:0">قالب فعال سایت</h1>
            <?php if ($active): ?>
              <span class="fi-badge fi-badge--ok">فعال و آماده</span>
            <?php else: ?>
              <span class="fi-badge fi-badge--neutral">قالب ZIP بارگذاری نشده</span>
            <?php endif; ?>
          </div>
          <p style="margin:0">
            <?php if ($active): ?>
              نسخه <b><?= $e($active['source_name'] ?? 'سایت فعلی') ?></b> روی سایت منتشر است و تمام متن‌ها و تصاویر آن در ویرایشگر بصری قابل ویرایش هستند.
            <?php else: ?>
              فایل ZIP سایت استاتیک (HTML/CSS/JS) را بارگذاری کنید تا پیش از انتشار در حالت ایزوله بررسی شود.
            <?php endif; ?>
          </p>
        </div>
        <div class="actions fi-row-actions">
          <a class="fi-btn fi-btn--primary" href="/admin/visual-editor.php">باز کردن ویرایشگر بصری</a>
          <?php if ($active): ?>
            <button type="button" class="btn-secondary" id="toggleZipUploadBtn" aria-expanded="<?= $openZipDrawer ? 'true' : 'false' ?>">
              <?= $openZipDrawer ? 'بستن بخش آپلود ZIP' : 'جایگزینی قالب (آپلود ZIP)' ?>
            </button>
          <?php endif; ?>
          <button type="button" class="btn-secondary" id="scan">بروزرسانی اسکن محتوا</button>
        </div>
      </div>

      <div class="meta-row" id="site-content-summary">
        <?php if ($active): ?>
          <span class="meta-pill">انتشار: <b><?= $e($fmtDate($active['published_at'] ?? null)) ?></b></span>
          <span class="meta-pill">تعداد فایل: <b><?= (int)($active['file_count'] ?? 0) ?></b></span>
        <?php endif; ?>
        <span class="meta-pill" id="status"><?= count($items) ? 'موارد قابل ویرایش: ' . count($items) . ' مورد' : 'هنوز اسکن انجام نشده است' ?></span>
        <span class="meta-pill">حداکثر حجم ZIP: <?= $e((string)$maxMb) ?> مگابایت</span>
      </div>

      <div id="zipUploadDrawer"<?= $openZipDrawer ? '' : ' hidden' ?> style="border-top:1px solid var(--fi-border);padding-top:14px;margin-top:14px">
        <h2 style="margin:0 0 6px">آپلود و جایگزینی یکجای سایت (ZIP)</h2>
        <p style="margin:0 0 10px">ابتدا فایل‌ها بررسی امنیتی و برای پیش‌نمایش آماده می‌شوند؛ تا پیش از تأیید شما، سایت اصلی تغییر نمی‌کند.</p>
        <?php if (!$hasZipExt): ?>
          <div class="msg-box err" style="display:block">افزونه PHP ZipArchive روی سرور فعال نیست. برای آپلود فایل ZIP آن را از تنظیمات PHP هاست فعال کنید.</div>
        <?php else: ?>
          <form id="zipUploadForm" class="upload-form">
            <input type="file" id="siteZipInput" name="site_zip" accept=".zip,application/zip" required>
            <button type="submit" id="uploadZipBtn">آپلود و آماده‌سازی پیش‌نمایش</button>
          </form>
        <?php endif; ?>
      </div>
      <div id="siteNotice" class="msg-box" role="status" aria-live="polite"></div>
    </section>

    <?php if ($staging): ?>
      <section class="panel" id="site-preview">
        <h2>پیش‌نمایش نسخه جدید (منتشرنشده)</h2>
        <p>این نسخه به‌صورت ایزوله نمایش داده می‌شود و هنوز روی سایت اصلی اعمال نشده است. پس از بررسی، می‌توانید آن را منتشر کنید تا از نسخه فعلی بکاپ گرفته شود.</p>

        <div class="meta-row">
          <span class="meta-pill">فایل: <b><?= $e($staging['source_name'] ?? 'site.zip') ?></b></span>
          <span class="meta-pill">زمان آپلود: <?= $e($fmtDate($staging['created_at'] ?? null)) ?></span>
          <span class="meta-pill">تعداد فایل: <?= (int)($staging['file_count'] ?? 0) ?> (<?= $e($fmtSize((int)($staging['total_size'] ?? 0))) ?>)</span>
          <span class="meta-pill">موارد قابل ویرایش شناسایی‌شده: <?= (int)($staging['scan_count'] ?? 0) ?></span>
        </div>

        <?php if (!empty($staging['scan_warning'])): ?>
          <div class="msg-box err" style="display:block;margin-bottom:12px"><?= $e($staging['scan_warning']) ?></div>
        <?php endif; ?>

        <?php
          $contractRep = is_array($staging['contract_report'] ?? null) ? $staging['contract_report'] : null;
          if ($contractRep === null && function_exists('fi_site_validate_theme_contract') && !empty($staging['id'])) {
            $stgDirTmp = fi_site_storage_dir(FASTILIE_ROOT) . '/staging/' . basename((string)$staging['id']);
            if (is_dir($stgDirTmp)) {
              $contractRep = fi_site_validate_theme_contract($stgDirTmp, (array)($staging['html_files'] ?? []), (array)($staging['files'] ?? []), FASTILIE_ROOT);
            }
          }
        ?>
        <?php if (is_array($contractRep) && !empty($contractRep['checks'])):
          $cWarnCount = (int)($contractRep['warning_count'] ?? 0);
          $cIsOk = !empty($contractRep['ok']) && $cWarnCount === 0;
        ?>
          <div id="siteContractReport" class="fi-contract-card">
            <div class="fi-contract-hd">
              <strong>گزارش سلامت و قرارداد قالب (پیش از انتشار)</strong>
              <span class="fi-badge <?= $cIsOk ? 'fi-badge--ok' : 'fi-badge--warn' ?>">
                <?= $cIsOk ? 'آماده انتشار (بدون هشدار)' : ('نیازمند بررسی (' . $cWarnCount . ' هشدار)') ?>
              </span>
            </div>
            <ul class="fi-contract-list">
              <?php foreach ($contractRep['checks'] as $chk):
                $st = (string)($chk['status'] ?? 'info');
                $bCls = $st === 'ok' ? 'fi-badge--ok' : ($st === 'warn' ? 'fi-badge--warn' : 'fi-badge--info');
                $bLbl = $st === 'ok' ? 'سالم' : ($st === 'warn' ? 'هشدار' : 'نکته');
              ?>
                <li>
                  <span class="fi-badge <?= $bCls ?>"><?= $bLbl ?></span>
                  <span><?= $e((string)($chk['message'] ?? '')) ?></span>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <?php
          $stgId = (string)($staging['id'] ?? '');
          $stgPtok = $stgId !== '' ? fi_site_preview_token($stgId) : '';
          $entryHtml = (string)($staging['entry_html'] ?? 'index.html');
          $htmlList = is_array($staging['html_files'] ?? null) ? $staging['html_files'] : [$entryHtml];
          $previewUrl = fi_site_preview_url($stgId, $entryHtml, FASTILIE_ROOT, '', $stgPtok);
        ?>
        <div class="preview-bar">
          <div class="actions fi-row-actions preview-controls">
            <label class="preview-select-label" for="previewPageSelect"><span>صفحه پیش‌نمایش:</span>
              <select id="previewPageSelect">
                <?php foreach ($htmlList as $hf): ?>
                  <option value="<?= $e($hf) ?>" data-preview-url="<?= $e(fi_site_preview_url($stgId, (string)$hf, FASTILIE_ROOT, '', $stgPtok)) ?>" <?= $hf === $entryHtml ? 'selected' : '' ?>><?= $e($hf) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <a id="previewNewTab" class="view-site" href="<?= $e($previewUrl) ?>" target="_blank" rel="noopener">باز کردن در تب جدید <span>↗</span></a>
          </div>
          <div class="actions fi-row-actions">
            <button type="button" id="publishStagingBtn">تأیید و انتشار نسخه جدید</button>
            <button type="button" id="discardStagingBtn" class="btn-danger">لغو پیش‌نمایش</button>
          </div>
        </div>

        <iframe id="previewFrame" class="preview-frame" sandbox="allow-scripts allow-forms" src="<?= $e($previewUrl) ?>" title="پیش‌نمایش نسخه جدید سایت"></iframe>
      </section>
    <?php endif; ?>

    <section class="panel" id="site-history">
      <h2>تاریخچه نسخه‌ها و بازگشت به نسخه قبلی (Rollback)</h2>
      <p>پیش از هر جایگزینی یا بازگردانی، بکاپ خودکار از فایل‌های قالب گرفته می‌شود. بازگردانی هیچ تأثیری روی محتوا، کاربران، تنظیمات یا وبلاگ ندارد.</p>
      <?php if (!$backups): ?>
        <p class="status">هنوز بکاپی در تاریخچه ثبت نشده است.</p>
      <?php else: ?>
        <div class="history-list">
          <?php foreach ($backups as $bkp): ?>
            <div class="history-item">
              <div class="history-info">
                <b><?= $e($bkp['source_name'] ?? $bkp['id']) ?></b>
                <span>
                  زمان بکاپ: <?= $e($fmtDate($bkp['created_at'] ?? null)) ?> ·
                  <?= $e($reasonLabel((string)($bkp['reason'] ?? ''))) ?> ·
                  <?= (int)($bkp['file_count'] ?? 0) ?> فایل (<?= $e($fmtSize((int)($bkp['total_size'] ?? 0))) ?>)
                </span>
              </div>
              <button type="button" class="btn-secondary rollback-btn" data-backup-id="<?= $e($bkp['id'] ?? '') ?>">بازگردانی این نسخه</button>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <!-- Tab 3: Designer & AI Prompt Hub + Collapsed Global Partials -->
    <?php require __DIR__ . '/views/theme-integration.php'; ?>
    <?php if (function_exists('fi_admin_role') && fi_admin_role() === 'owner') require __DIR__ . '/views/module-dev-prompt.php'; ?>

    <section class="panel" id="global-partials">
      <details id="globalPartialsDetails">
        <summary style="cursor:pointer;font-weight:800;font-size:14px">ابزار پیشرفته طراحان: اجزای مشترک صفحات (Global Partials)</summary>
        <div style="margin-top:12px">
          <p style="margin:0 0 12px">فقط در صورتی از این بخش استفاده کنید که در کد HTML صفحات خود از تگ‌های <code>&lt;header data-fi-partial="header"&gt;&lt;/header&gt;</code> یا <code>&lt;footer data-fi-partial="footer"&gt;&lt;/footer&gt;</code> استفاده کرده باشید.</p>
          <form id="partialForm" class="page-form">
            <div class="page-form-row" style="grid-template-columns:1fr 1fr">
              <label>شناسه بخش مشترک (انگلیسی، مثلاً header یا footer)
                <input type="text" name="slug" id="partialSlugInput" dir="ltr" placeholder="header" required>
              </label>
              <label>عنوان نمایشی (اختیاری)
                <input type="text" name="title" id="partialTitleInput" placeholder="مثلاً هدر اصلی سایت">
              </label>
            </div>
            <label>کد HTML این بخش (بدون تگ &lt;script&gt; و PHP)
              <textarea name="html" id="partialHtmlInput" class="prompt-box" style="min-height:110px;direction:ltr;text-align:left;font-family:monospace" placeholder="<nav>...</nav>" required></textarea>
            </label>
            <div class="actions" style="justify-content:flex-end">
              <button type="submit" id="savePartialBtn">ذخیره و اعمال روی همه صفحات</button>
            </div>
          </form>
          <div id="partialNotice" class="msg-box" role="status" aria-live="polite"></div>

          <?php if ($globalPartials): ?>
            <div class="history-list" style="margin-top:14px">
              <?php foreach ($globalPartials as $pt): ?>
                <div class="history-item">
                  <div class="history-info">
                    <b><?= $e($pt['title'] ?? $pt['slug']) ?> <code style="font-size:11px;color:var(--fi-text)">data-fi-partial="<?= $e($pt['slug']) ?>"</code></b>
                    <span>حجم: <?= $e($fmtSize((int)($pt['size'] ?? 0))) ?> · آخرین تغییر: <?= $e($fmtDate($pt['updated_at'] ?? null)) ?></span>
                  </div>
                  <div class="actions fi-row-actions">
                    <button type="button" class="btn-secondary partial-edit-btn"
                      data-slug="<?= $e($pt['slug']) ?>"
                      data-title="<?= $e($pt['title'] ?? '') ?>"
                      data-html="<?= $e($pt['html'] ?? '') ?>">ویرایش</button>
                    <button type="button" class="btn-danger partial-delete-btn" data-slug="<?= $e($pt['slug']) ?>">حذف</button>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </details>
    </section>
  </main>

<script nonce="<?= fi_csp_nonce() ?>">
window.FASTILIE_STAGING_ID = <?= json_encode((string)($staging['id'] ?? '')) ?>;
window.FASTILIE_PREVIEW_TOKEN = <?= json_encode(!empty($staging['id']) ? fi_site_preview_token((string)$staging['id']) : '') ?>;
(() => {
  const map = {
    pages: ['page-manager'],
    upload: ['site-upload', 'site-preview', 'site-history'],
    integration: ['theme-integration', 'global-partials'],
    'module-dev': ['dev-module-prompt'],
  };
  const aliases = { partials: 'integration', tools: 'upload' };
  const showTab = (name, syncUrl = false) => {
    const resolved = aliases[name] || name;
    const safe = map[resolved] ? resolved : 'pages';
    const activeIds = new Set(map[safe]);
    Object.values(map).flat().forEach((id) => {
      const el = document.getElementById(id);
      if (el) el.classList.toggle('site-tab-hidden', !activeIds.has(id));
    });
    document.querySelectorAll('.site-tab').forEach((b) => b.classList.toggle('active', b.dataset.stab === safe));
    if (name === 'partials') {
      const det = document.getElementById('globalPartialsDetails');
      if (det) det.open = true;
    }
    if (syncUrl && window.history && window.history.replaceState) {
      const u = new URL(location.href);
      u.searchParams.set('tab', safe);
      window.history.replaceState(null, '', u.toString());
    }
  };
  document.querySelectorAll('.site-tab').forEach((b) => b.addEventListener('click', () => showTab(b.dataset.stab, true)));
  const qParams = new URLSearchParams(location.search);
  const qTab = qParams.get('tab');
  const qSlug = (qParams.get('slug') || '').trim();
  const hasStaging = <?= $staging ? 'true' : 'false' ?>;
  showTab(qTab && (map[qTab] || aliases[qTab]) ? qTab : (qSlug ? 'pages' : (hasStaging ? 'upload' : 'pages')));
  const slugInp = document.getElementById('pageSlug');
  if (qSlug && slugInp) {
    slugInp.value = qSlug;
    slugInp.focus();
    slugInp.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }
})();
</script>
<?php fi_admin_shell_end(['/assets/site-admin.js?v=' . rawurlencode(FASTILIE_VERSION)]); ?>
