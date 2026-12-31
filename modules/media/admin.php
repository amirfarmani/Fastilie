<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('media', 'admin', FASTILIE_ROOT);
require_once __DIR__ . '/media-core.php';
fi_require_perm_page('media');

fi_media_sync_theme_assets(FASTILIE_ROOT);
$folders = fi_media_folders_summary(FASTILIE_ROOT);
$storage = fi_media_storage_stats(FASTILIE_ROOT);
$storageBytes = (int)($storage['total_bytes'] ?? 0);
$storageQuota = 5 * 1024 * 1024 * 1024; // 5 GB display reference
$storagePct = $storageBytes > 0 ? min(100, max(2, round(($storageBytes / $storageQuota) * 100, 2))) : 0;
$storageLabel = $storageBytes >= 1048576
  ? (number_format($storageBytes / 1048576, 1) . ' MB')
  : (number_format($storageBytes / 1024, 1) . ' KB');
$faNum = static fn(int $n): string => strtr((string)$n, ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']);
$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
require_once dirname(__DIR__, 2) . '/admin/layout.php';

fi_admin_shell_start('کتابخانه رسانه', 'media', [
  'subtitle' => 'مدیریت پوشه‌بندی‌شده تصاویر و فایل‌ها، آپلود کشیدن و رهاکردن، تشخیص فایل تکراری و جایگزینی بدون تغییر نشانی',
]);
?>
<div class="md-hub" id="mediaHub">
  <aside class="fi-card md-sidebar" aria-label="پوشه‌های رسانه">
    <div class="md-sb-hd">
      <strong>پوشه‌های رسانه</strong>
      <button type="button" class="md-new-folder-pill" id="mdNewFolderBtn"><?= fi_icon('plus', 14) ?><span>پوشه جدید</span></button>
    </div>
    <nav class="md-folder-list" id="mdFolderList" role="tablist" aria-label="انتخاب پوشه">
      <?php foreach ($folders as $f): ?>
        <div class="md-folder-row">
          <button type="button" class="md-folder-btn<?= $f['slug'] === 'all' ? ' active' : '' ?>" data-folder="<?= $e($f['slug']) ?>">
            <span><?= $e($f['label']) ?></span>
            <span class="md-folder-cnt"><?= $e($faNum((int)$f['count'])) ?></span>
          </button>
        </div>
      <?php endforeach; ?>
    </nav>
    <div class="md-storage-box" id="mdStorageStat">
      <div class="md-storage-row">
        <span class="md-storage-lbl"><?= fi_icon('database', 14) ?><span>فضای مصرفی</span></span>
        <strong id="mdStorageBytes" dir="ltr"><?= $e($storageLabel) ?> / 5 GB</strong>
      </div>
      <div class="md-storage-track" aria-hidden="true">
        <span class="md-storage-fill" id="mdStorageBar" style="width:<?= $e((string)$storagePct) ?>%"></span>
      </div>
      <small id="mdStorageFiles"><?= $e($faNum((int)($storage['total_files'] ?? 0))) ?> فایل در کتابخانه رسانه</small>
    </div>
  </aside>

  <div class="md-main">
    <div id="mdNotice" class="fi-notice" role="status" aria-live="polite"></div>

    <section class="fi-card md-upload-card">
      <form id="mediaUploadForm">
        <div id="mdDropzone" class="md-dropzone" tabindex="0" role="button" aria-label="ناحیه رهاسازی یا انتخاب فایل">
          <input type="file" name="file" id="mdFileInput" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf" multiple hidden>
          <div class="md-dz-icon" aria-hidden="true"><?= fi_icon('upload-cloud', 26) ?></div>
          <div class="md-dz-title">فایل‌ها را اینجا بکشید و رها کنید یا با <kbd>Ctrl+V</kbd> بچسبانید</div>
          <div class="md-dz-sub" id="mdDzStatus">پشتیبانی از JPG، PNG، WebP، GIF و PDF (حداکثر ۱۰ مگابایت) — تشخیص خودکار فایل تکراری فعال است</div>
        </div>
        <div class="md-upload-opts">
          <div class="md-upload-opts-right">
            <label class="md-webp-check">
              <input type="checkbox" name="convert_webp" id="mdWebpCheck" value="1" checked>
              <span>تبدیل خودکار تصاویر به WebP هنگام آپلود</span>
            </label>
          </div>
          <button type="submit" id="mdUploadBtn" class="md-upload-cta"><?= fi_icon('upload-cloud', 15) ?><span>انتخاب فایل از دستگاه</span></button>
        </div>
      </form>
      <div id="mdUploadProgress" class="fi-up-slot"></div>
    </section>

    <section class="fi-card md-files-card">
      <div class="md-files-hd">
        <div class="md-files-title-wrap">
          <h2 class="md-files-title">فایل‌ها</h2>
          <span class="md-count-pill" id="mdTotalBadge"><?= $e($faNum((int)($storage['total_files'] ?? 0))) ?> فایل</span>
        </div>
        <div class="md-files-hd-actions">
          <button type="button" class="md-smart-btn" id="mdAutoOrganizeBtn"><?= fi_icon('sparkles', 14) ?><span>مرتب‌سازی هوشمند فایل‌ها</span></button>
          <div class="md-view-switch" id="mdViewSwitch" aria-label="نحوه نمایش">
            <button type="button" class="md-view-btn active" data-view="grid"><?= fi_icon('grid', 14) ?><span>کارتی</span></button>
            <button type="button" class="md-view-btn" data-view="list"><?= fi_icon('list', 14) ?><span>لیستی</span></button>
          </div>
        </div>
      </div>

      <div class="md-filter-bar">
        <input type="search" id="mdSearchInput" class="md-search-pill" placeholder="جستجو در نام فایل یا متن جایگزین…">
        <select id="mdSortSelect" class="fi-input md-sort-pill" aria-label="مرتب‌سازی">
          <option value="newest">جدیدترین</option>
          <option value="largest">حجیم‌ترین</option>
          <option value="oldest">قدیمی‌ترین</option>
          <option value="name">نام فایل</option>
        </select>
      </div>

      <div class="md-type-chips" id="mdTypeFilter" role="group" aria-label="فیلتر نوع فایل">
        <button type="button" class="md-type-chip active" data-type="">همه</button>
        <button type="button" class="md-type-chip" data-type="image">تصاویر</button>
        <button type="button" class="md-type-chip" data-type="pdf">PDF</button>
        <button type="button" class="md-type-chip" data-type="no_alt">بدون متن جایگزین</button>
        <button type="button" class="md-type-chip" data-type="unused">بدون استفاده</button>
      </div>

      <div id="mdBulkBar" class="md-bulk-bar" hidden>
        <div class="fi-flex fi-flex-wrap">
          <label class="fi-toggle-row fi-m-0">
            <input type="checkbox" id="mdSelectAll">
            <span>انتخاب صفحه</span>
          </label>
          <span id="mdBulkCount" class="fi-bulk-count">۰ فایل انتخاب شده</span>
        </div>
        <div class="fi-flex-sm fi-flex-wrap">
          <select id="mdBulkFolderSel" class="fi-input fi-select-compact"></select>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="mdBulkMoveBtn">انتقال به پوشه</button>
          <button type="button" class="fi-btn fi-btn--danger fi-btn--sm" id="mdBulkDeleteBtn">حذف گروهی</button>
        </div>
      </div>

      <div id="mdItemsContainer" class="md-grid" aria-live="polite"></div>

      <div id="mdPagination" class="fi-toolbar md-pager" hidden>
        <span id="mdPageInfo" class="fi-help"></span>
        <div class="fi-flex-sm fi-flex-wrap">
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="mdPrevPage">قبلی</button>
          <div id="mdPageNums" class="md-page-nums"></div>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="mdNextPage">بعدی</button>
        </div>
      </div>
    </section>
  </div>
</div>

<aside class="fi-drawer" id="mediaInspector" aria-label="جزئیات فایل رسانه">
  <div class="fi-drawer-head">
    <h2 class="fi-drawer-title">جزئیات فایل رسانه</h2>
    <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="mdCloseInspector">بستن ✕</button>
  </div>
  <div class="fi-drawer-body">
    <div class="md-insp-preview" id="mdInspPreview"></div>
    <div class="md-insp-meta" id="mdInspMeta"></div>
    <label class="fi-field">
      <span>پوشه فایل</span>
      <select id="mdInspFolder" class="fi-input"></select>
    </label>
    <label class="fi-field">
      <span>متن جایگزین سئو</span>
      <input type="text" id="mdInspAlt" class="fi-input" placeholder="توضیح کوتاه برای موتور جستجو…">
    </label>
    <label class="fi-field">
      <span>نشانی مستقیم فایل</span>
      <input type="text" id="mdInspUrl" class="fi-input" dir="ltr" readonly>
    </label>
    <div class="fi-field">
      <span>محل‌های استفاده در سایت</span>
      <div id="mdInspUsage" class="md-usage-list"></div>
    </div>
    <div class="fi-field fi-mt-sm">
      <input type="file" id="mdReplaceInput" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf" hidden>
      <button type="button" class="fi-btn fi-btn--secondary fi-w-full" id="mdInspReplaceBtn">جایگزینی فایل (بدون تغییر نشانی)</button>
    </div>
    <div class="fi-flex fi-flex-wrap fi-mt-12">
      <button type="button" class="fi-btn fi-btn--primary fi-flex-1" id="mdInspSaveBtn">ذخیره تغییرات</button>
      <button type="button" class="fi-btn fi-btn--secondary" id="mdInspCopyBtn">کپی لینک</button>
      <a class="fi-btn fi-btn--secondary" id="mdInspOpenBtn" href="#" target="_blank" rel="noopener">باز کردن ↗</a>
      <button type="button" class="fi-btn fi-btn--danger" id="mdInspDeleteBtn">حذف</button>
    </div>
    <p id="mdInspThemeNote" class="fi-help fi-mt-sm" hidden>این تصویر بخشی از فایل‌های قالب فعال است و قابل حذف نیست؛ می‌توانید آن را درجا جایگزین کنید.</p>
  </div>
</aside>

<?php fi_admin_shell_end([
  '/assets/media-admin-tools.js?v=' . rawurlencode(FASTILIE_VERSION),
  '/assets/media-admin.js?v=' . rawurlencode(FASTILIE_VERSION),
]); ?>
