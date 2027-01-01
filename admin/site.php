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
$siteHost = preg_replace('/[^a-zA-Z0-9.\-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'fastilie.ir')) ?: 'fastilie.ir';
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
<div class="wrap site-page">
    <?php
      $reqTab = trim((string)($_GET['tab'] ?? ''));
      $activeDesignTab = ($reqTab === 'integration' || $reqTab === 'module-dev') ? 'integration' : 'site';
      require_once __DIR__ . '/views/design-tabs.php';
      fi_render_design_tabs($activeDesignTab);
    ?>

    <!-- Tab 1: Pages -->
    <section class="fi-card panel" id="page-manager">
      <div class="fi-flex-between fi-mb-14">
        <div>
          <h1 class="fi-m-0">صفحات سایت</h1>
          <p class="fi-muted-sm">صفحات موجود را مستقیماً در ویرایشگر بصری تغییر دهید، از آن‌ها کپی بگیرید یا برگه HTML جدید اضافه کنید.</p>
        </div>
        <button type="button" class="fi-btn fi-btn--primary" id="toggleNewPageBtn" aria-expanded="<?= $openPageDrawer ? 'true' : 'false' ?>">
          <?= $openPageDrawer ? 'بستن فرم افزودن برگه' : '+ افزودن یا ویرایش برگه (HTML)' ?>
        </button>
      </div>

      <div id="pageNotice" class="msg-box" role="status" aria-live="polite"></div>

      <?php if ($managedPages): ?>
        <div class="history-list fi-mb-md">
          <?php foreach ($managedPages as $pg): ?>
            <div class="history-item">
              <div class="history-info">
                <b>
                  <?= $e($pg['title'] ?? $pg['url']) ?>
                  <code class="fi-code-inline"><?= $e($pg['url'] ?? '/') ?></code>
                  <?php if (!empty($pg['auth_required'])): ?><span class="pill-auth">برگه خصوصی</span><?php endif; ?>
                </b>
                <span>فایل: <?= $e($pg['file'] ?? '') ?> · آخرین تغییر: <?= $e($fmtDate($pg['updated_at'] ?? null)) ?> · <?= count($pg['backups'] ?? []) ?> بکاپ</span>
              </div>
              <div class="actions fi-row-actions">
                <a class="fi-btn fi-btn--primary fi-btn--sm" href="/admin/visual-editor.php?url=<?= urlencode((string)($pg['url'] ?? '/')) ?>">ویرایش بصری</a>
                <a class="view-site" href="<?= $e($pg['url'] ?? '/') ?>" target="_blank" rel="noopener">مشاهده ↗</a>
                <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm page-dup-btn" data-source="<?= $e($pg['file'] ?? '') ?>">تکثیر</button>
                <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm page-toggle-auth" data-slug="<?= $e($pg['slug'] ?? '') ?>" data-next-auth="<?= !empty($pg['auth_required']) ? '0' : '1' ?>">
                  <?= !empty($pg['auth_required']) ? 'عمومی کردن' : 'خصوصی کردن' ?>
                </button>
                <?php if (!empty($pg['backups'][0]['id'])): ?>
                  <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm page-rollback-btn" data-slug="<?= $e($pg['slug'] ?? '') ?>" data-backup-id="<?= $e($pg['backups'][0]['id']) ?>">بازگردانی قبلی</button>
                <?php endif; ?>
                <button type="button" class="btn-danger page-delete-btn" data-slug="<?= $e($pg['slug'] ?? '') ?>">حذف</button>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div id="newPageDrawer"<?= $openPageDrawer ? '' : ' hidden' ?> class="fi-drawer-sep">
        <form id="singlePageForm" class="page-form">
          <div class="fi-toolbar fi-mb-12">
            <div class="fi-editor-bc" aria-label="مسیر ویرایشگر برگه">
              <a href="/admin/site.php" class="fi-bc-back" aria-label="بازگشت به برگه‌های سایت" title="بازگشت به برگه‌های سایت"><?= fi_icon('arrow-right', 15) ?></a>
              <span>فستی‌لای</span>
              <span class="fi-editor-bc-sep" aria-hidden="true">/</span>
              <a href="/admin/site.php">برگه‌های سایت</a>
              <span class="fi-editor-bc-sep" aria-hidden="true">/</span>
              <span class="fi-editor-bc-cur">افزودن یا ویرایش برگه</span>
              <span class="fi-badge fi-badge--ok">منتشرشده</span>
            </div>
            <div class="fi-row-actions">
              <button type="submit" id="savePageBtn" class="fi-btn fi-btn--primary"><?= fi_icon('check', 15) ?><span>ذخیره و انتشار برگه</span></button>
            </div>
          </div>

          <div class="fi-editor-grid">
            <div class="fi-card fi-stack-sm">
              <label class="fi-field fi-m-0">
                <span>عنوان برگه</span>
                <input type="text" id="pageTitle" name="title" class="fi-input" placeholder="مثلاً درباره ما">
              </label>

              <label class="fi-field fi-m-0">
                <span>نشانی صفحه</span>
                <div class="fi-url-prefix-wrap" dir="ltr">
                  <span class="fi-url-prefix" dir="ltr"><?= $e($siteHost) ?>/</span>
                  <input type="text" id="pageSlug" name="slug" class="fi-input fi-dir-ltr" dir="ltr" placeholder="about">
                </div>
                <span class="fi-help">برای صفحه اصلی خالی بگذارید. از حروف انگلیسی کوچک، عدد و خط تیره استفاده کنید.</span>
              </label>

              <div class="fi-mode-switch" id="pageSourceMode" role="tablist" aria-label="روش ورود کد برگه">
                <button type="button" class="fi-mode-btn active" data-page-mode="paste" aria-selected="true">پیست کد HTML</button>
                <button type="button" class="fi-mode-btn" data-page-mode="file" aria-selected="false">آپلود فایل .html</button>
              </div>

              <div id="pagePasteWrap">
                <label class="fi-field fi-m-0">
                  <span>محتوای برگه (HTML)</span>
                  <textarea id="pageHtmlCode" name="html" class="fi-textarea prompt-box fi-code-input fi-dir-ltr" dir="ltr" rows="12" placeholder="<!DOCTYPE html>&#10;<html lang=&quot;fa&quot; dir=&quot;rtl&quot;>... کد HTML را اینجا پیست کنید"></textarea>
                </label>
              </div>

              <div id="pageFileWrap" hidden>
                <label class="fi-field fi-m-0">
                  <span>انتخاب فایل HTML از سیستم (.html یا .htm)</span>
                  <input type="file" id="pageHtmlFile" name="html_file" class="fi-input" accept=".html,.htm">
                </label>
              </div>
            </div>

            <aside class="fi-card fi-stack-sm">
              <div class="fi-card-hd fi-m-0">
                <h2 class="fi-card-title">تنظیمات برگه</h2>
              </div>

              <label class="fi-field fi-m-0">
                <span>عنوان متا (SEO)</span>
                <input type="text" id="pageMetaTitle" class="fi-input" maxlength="180" placeholder="مثلاً درباره فروشگاه فستی‌لای">
              </label>

              <label class="fi-field fi-m-0">
                <span>توضیحات متا (Meta Description)</span>
                <textarea id="pageMetaDesc" class="fi-textarea fi-textarea-short" rows="3" maxlength="320" placeholder="توضیح کوتاه برای نمایش در نتایج گوگل…"></textarea>
                <span class="fi-note-meta-hint">برای ذخیره اختصاصی سئوی هر صفحه، پس از انتشار از بخش «سئو» استفاده کنید.</span>
              </label>

              <div class="fi-stack-sm fi-divider-top">
                <label class="fi-switch-row">
                  <span class="fi-switch-row-label">اتصال خودکار اسکریپت‌های فستی‌لای</span>
                  <span class="fi-pill-switch">
                    <input type="checkbox" name="auto_inject" id="autoInjectCheck" value="1" checked>
                    <span class="fi-pill-track" aria-hidden="true"></span>
                  </span>
                </label>
                <label class="fi-switch-row">
                  <span class="fi-switch-row-label">فقط برای کاربران واردشده (برگه خصوصی)</span>
                  <span class="fi-pill-switch">
                    <input type="checkbox" name="auth_required" value="1">
                    <span class="fi-pill-track" aria-hidden="true"></span>
                  </span>
                </label>
              </div>

              <label class="fi-field fi-m-0">
                <span>مسیر هدایت کاربران مهمان</span>
                <input type="text" name="login_redirect" class="fi-input fi-dir-ltr" value="/login/" dir="ltr" placeholder="/login/">
              </label>
            </aside>
          </div>
        </form>

        <div class="fi-preview-panel fi-mt-14" id="pagePreviewPanel">
          <div class="fi-preview-hd">
            <div>
              <strong>پیش‌نمایش زنده امن</strong>
              <small id="pagePreviewMeta">پیش‌نمایش امن (بدون اجرای کدهای مخرب) — کد HTML را جای‌گذاری کنید یا فایل انتخاب نمایید</small>
            </div>
            <div class="actions fi-row-actions">
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm fi-vp-btn active" id="previewVpDesktop" data-vp="desktop">دسکتاپ (۱۰۰٪)</button>
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm fi-vp-btn" id="previewVpMobile" data-vp="mobile">موبایل (۳۹۰px)</button>
            </div>
          </div>
          <div class="fi-preview-stage" id="pagePreviewStage">
            <iframe id="pagePreviewFrame" class="fi-preview-frame" sandbox="allow-same-origin" title="پیش‌نمایش زنده امن برگه"></iframe>
          </div>
        </div>
      </div>

      <?php if ($dupSources): ?>
      <details class="fi-details-box fi-mt-md" id="dupDetails">
        <summary>تکثیر سریع از صفحه موجود (ساخت صفحه جدید از روی الگوی فعلی)</summary>
        <div id="pageDuplicateBox" class="fi-mt-12">
          <p class="fi-muted-sm fi-mb-sm">یک صفحه موجود سایت (حتی صفحات داخل قالب ZIP) را انتخاب کنید تا با مسیر جدید کپی، اسکن و مستقیماً در ویرایشگر بصری باز شود.</p>
          <form id="duplicatePageForm" class="page-form">
            <div class="page-form-row fi-page-form-3">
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
            <div class="fi-form-actions">
              <button type="submit" id="dupPageBtn">تکثیر و باز کردن در ویرایشگر بصری ←</button>
            </div>
          </form>
          <div id="dupNotice" class="msg-box" role="status" aria-live="polite"></div>
        </div>
      </details>
      <?php endif; ?>
    </section>

    <!-- Tab 2: Live Theme, Staging Preview & Rollback History -->
    <section class="fi-card panel" id="site-upload">
      <div class="fi-flex-between fi-site-hero-hd">
        <div class="fi-site-hero-info">
          <div class="fi-flex fi-flex-wrap">
            <h2 class="fi-m-0">قالب فعال سایت</h2>
            <?php if ($active): ?>
              <span class="fi-badge fi-badge--ok">فعال و آماده</span>
            <?php else: ?>
              <span class="fi-badge fi-badge--neutral">قالب بارگذاری نشده</span>
            <?php endif; ?>
          </div>
          <p class="fi-muted-sm fi-site-active-name">
            <?php if ($active): ?>
              قالب فعلی: <strong dir="ltr"><?= $e($active['source_name'] ?? 'سایت فعلی') ?></strong>
            <?php else: ?>
              هنوز قالبی بارگذاری نشده است.
            <?php endif; ?>
          </p>
        </div>
        <div class="fi-site-hero-actions">
          <a class="fi-btn fi-btn--primary" href="/admin/visual-editor.php">باز کردن ویرایشگر بصری</a>
          <button type="button" class="fi-btn fi-btn--secondary" id="toggleZipUploadBtn"><?= fi_icon('upload-cloud', 15) ?><span>تغییر قالب</span></button>
          <button type="button" class="fi-btn fi-btn--secondary" id="scan"><?= fi_icon('refresh-cw', 15) ?><span>اسکن محتوا</span></button>
        </div>
      </div>

      <div class="meta-row" id="site-content-summary">
        <?php if ($active): ?>
          <span class="meta-pill">انتشار: <b><?= $e($fmtDate($active['published_at'] ?? null)) ?></b></span>
          <span class="meta-pill">تعداد فایل: <b><?= (int)($active['file_count'] ?? 0) ?></b></span>
        <?php endif; ?>
        <span class="meta-pill" id="status"><?= count($items) ? 'موارد قابل ویرایش: <b>' . count($items) . ' مورد</b>' : 'هنوز اسکن انجام نشده است' ?></span>
      </div>
      <div id="siteNotice" class="msg-box" role="status" aria-live="polite"></div>
    </section>

    <div class="fi-modal-backdrop" id="zipUploadModal" role="dialog" aria-modal="true" aria-labelledby="zipModalTitle">
      <div class="fi-modal fi-upd-modal">
        <div class="fi-flex-between">
          <h2 id="zipModalTitle" class="fi-m-0">تغییر قالب سایت</h2>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="closeZipModalBtn">بستن ×</button>
        </div>
        <p class="fi-muted-sm fi-m-0" id="zipModalSub">فایل ZIP قالب (حداکثر <?= $e((string)$maxMb) ?> مگابایت) را انتخاب کنید؛ تا پیش از تأیید شما، سایت اصلی تغییر نمی‌کند.</p>
        <?php if (!$hasZipExt): ?>
          <div class="fi-upd-modal-result err">افزونه PHP ZipArchive روی سرور فعال نیست. برای آپلود فایل ZIP آن را از تنظیمات PHP هاست فعال کنید.</div>
        <?php else: ?>
          <form id="zipUploadForm" class="fi-zip-modal-form">
            <input type="file" id="siteZipInput" name="site_zip" accept=".zip,application/zip" required>
            <div class="fi-form-actions fi-mt-sm">
              <button type="submit" id="uploadZipBtn" class="fi-btn fi-btn--primary"><?= fi_icon('upload-cloud', 15) ?><span>آپلود قالب</span></button>
            </div>
          </form>
          <div id="zipModalProgress" hidden>
            <div class="fi-upd-skel-bar fi-mb-12" id="zipSkelBar" aria-hidden="true"><span></span></div>
            <ul class="fi-upd-steps" id="zipModalSteps">
              <li data-step="1"><span class="fi-upd-step-ico"></span><span>آپلود بسته ZIP قالب</span></li>
              <li data-step="2"><span class="fi-upd-step-ico"></span><span>بررسی امنیتی و استخراج فایل‌ها</span></li>
              <li data-step="3"><span class="fi-upd-step-ico"></span><span>آماده‌سازی پیش‌نمایش و بسته انتشار</span></li>
            </ul>
          </div>
          <div id="zipModalResult" class="fi-upd-modal-result" hidden></div>
          <div id="zipModalDoneActions" class="fi-form-actions" hidden>
            <button type="button" class="fi-btn fi-btn--secondary" id="zipModalPreviewBtn"><?= fi_icon('eye', 15) ?><span>مشاهده پیش‌نمایش</span></button>
            <button type="button" class="fi-btn fi-btn--primary" id="zipModalPublishBtn"><?= fi_icon('check', 15) ?><span>تأیید و انتشار قالب</span></button>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($staging): ?>
      <section class="fi-card panel" id="site-preview">
        <h2>پیش‌نمایش نسخه جدید (منتشرنشده)</h2>
        <p>این نسخه به‌صورت ایزوله نمایش داده می‌شود و هنوز روی سایت اصلی اعمال نشده است. پس از بررسی، می‌توانید آن را منتشر کنید تا از نسخه فعلی بکاپ گرفته شود.</p>

        <div class="meta-row">
          <span class="meta-pill">فایل: <b><?= $e($staging['source_name'] ?? 'site.zip') ?></b></span>
          <span class="meta-pill">زمان آپلود: <?= $e($fmtDate($staging['created_at'] ?? null)) ?></span>
          <span class="meta-pill">تعداد فایل: <?= (int)($staging['file_count'] ?? 0) ?> (<?= $e($fmtSize((int)($staging['total_size'] ?? 0))) ?>)</span>
          <span class="meta-pill">موارد قابل ویرایش شناسایی‌شده: <?= (int)($staging['scan_count'] ?? 0) ?></span>
        </div>

        <?php if (!empty($staging['scan_warning'])): ?>
          <div class="msg-box err fi-msg-block"><?= $e($staging['scan_warning']) ?></div>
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

    <section class="fi-card panel" id="site-history">
      <h2>تاریخچه نسخه‌ها و بازگشت به نسخه قبلی</h2>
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
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm rollback-btn" data-backup-id="<?= $e($bkp['id'] ?? '') ?>">بازگردانی این نسخه</button>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <!-- Tab 3: Designer & AI Prompt Hub + Collapsed Global Partials -->
    <?php require __DIR__ . '/views/theme-integration.php'; ?>
    <?php if (function_exists('fi_admin_role') && fi_admin_role() === 'owner') require __DIR__ . '/views/module-dev-prompt.php'; ?>

    <section class="fi-card panel" id="global-partials">
      <details id="globalPartialsDetails">
        <summary>ابزار پیشرفته طراحان: اجزای مشترک صفحات (بخش‌های مشترک)</summary>
        <div class="fi-mt-12">
          <p class="fi-muted-sm fi-mb-12">فقط در صورتی از این بخش استفاده کنید که در کد HTML صفحات خود از تگ‌های <code>&lt;header data-fi-partial="header"&gt;&lt;/header&gt;</code> یا <code>&lt;footer data-fi-partial="footer"&gt;&lt;/footer&gt;</code> استفاده کرده باشید.</p>
          <form id="partialForm" class="page-form">
            <div class="page-form-row fi-page-form-2">
              <label>شناسه بخش مشترک (انگلیسی، مثلاً header یا footer)
                <input type="text" name="slug" id="partialSlugInput" dir="ltr" placeholder="header" required>
              </label>
              <label>عنوان نمایشی (اختیاری)
                <input type="text" name="title" id="partialTitleInput" placeholder="مثلاً هدر اصلی سایت">
              </label>
            </div>
            <label>کد HTML این بخش (بدون تگ &lt;script&gt; و PHP)
              <textarea name="html" id="partialHtmlInput" class="prompt-box fi-code-textarea" placeholder="<nav>...</nav>" required></textarea>
            </label>
            <div class="fi-form-actions">
              <button type="submit" id="savePartialBtn" class="fi-btn fi-btn--primary">ذخیره و اعمال روی همه صفحات</button>
            </div>
          </form>
          <div id="partialNotice" class="msg-box" role="status" aria-live="polite"></div>

          <?php if ($globalPartials): ?>
            <div class="history-list fi-mt-14">
              <?php foreach ($globalPartials as $pt): ?>
                <div class="history-item">
                  <div class="history-info">
                    <b><?= $e($pt['title'] ?? $pt['slug']) ?> <code class="fi-code-inline">data-fi-partial="<?= $e($pt['slug']) ?>"</code></b>
                    <span>حجم: <?= $e($fmtSize((int)($pt['size'] ?? 0))) ?> · آخرین تغییر: <?= $e($fmtDate($pt['updated_at'] ?? null)) ?></span>
                  </div>
                  <div class="actions fi-row-actions">
                    <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm partial-edit-btn"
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
</div>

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
    document.querySelectorAll('.site-tab').forEach((b) => { const on = b.dataset.stab === safe; b.classList.toggle('active', on); b.classList.toggle('fi-btn--secondary', on); b.classList.toggle('fi-btn--ghost', !on); });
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
  showTab(qTab && (map[qTab] || aliases[qTab]) ? qTab : (qSlug ? 'pages' : 'upload'));
  const slugInp = document.getElementById('pageSlug');
  if (qSlug && slugInp) {
    slugInp.value = qSlug;
    slugInp.focus();
    slugInp.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }
})();
</script>
<?php fi_admin_shell_end(['/assets/site-admin.js?v=' . rawurlencode(FASTILIE_VERSION)]); ?>
