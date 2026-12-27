<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('media', 'admin', FASTILIE_ROOT);
require_once __DIR__ . '/media-core.php';
fi_require_perm_page('media');

$folders = fi_media_folders_summary(FASTILIE_ROOT);
$storage = fi_media_storage_stats(FASTILIE_ROOT);
$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
require_once dirname(__DIR__, 2) . '/admin/layout.php';

fi_admin_shell_start('کتابخانه رسانه', 'media', [
  'subtitle' => 'مدیریت پوشه‌بندی‌شده فایل‌ها، Dropzone + Ctrl+V، تشخیص تکراری، جایگزینی بدون تغییر لینک و پاک‌سازی فایل‌های بدون استفاده',
]);
?>
<main class="md-hub" id="mediaHub">
  <aside class="fi-card md-sidebar" aria-label="پوشه‌های رسانه">
    <div class="md-sb-hd">
      <strong>پوشه‌های رسانه</strong>
      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="mdNewFolderBtn">+ پوشه</button>
    </div>
    <nav class="md-folder-list" id="mdFolderList" role="tablist" aria-label="انتخاب پوشه">
      <?php foreach ($folders as $f): ?>
        <div class="md-folder-row">
          <button type="button" class="md-folder-btn<?= $f['slug'] === 'all' ? ' active' : '' ?>" data-folder="<?= $e($f['slug']) ?>">
            <span><?= $e($f['label']) ?></span>
            <span class="md-folder-cnt"><?= (int)$f['count'] ?></span>
          </button>
        </div>
      <?php endforeach; ?>
    </nav>
    <div class="md-storage-box" id="mdStorageStat">
      <div class="md-storage-row">
        <span>فضای مصرفی رسانه</span>
        <strong id="mdStorageBytes"><?= number_format(((int)$storage['total_bytes']) / 1048576, 2) ?> MB</strong>
      </div>
      <small id="mdStorageFiles"><?= (int)$storage['total_files'] ?> فایل ثبت‌شده</small>
    </div>
    <div class="md-sb-foot">
      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="mdAutoOrganizeBtn" style="width:100%">مرتب‌سازی هوشمند فایل‌های قبلی</button>
      <small>فایل‌های عمومی را بر اساس استفاده در وبلاگ، فروشگاه، کمپین و برگه‌ها دسته‌بندی می‌کند.</small>
    </div>
  </aside>

  <div class="md-main">
    <div id="mdNotice" class="fi-notice" role="status" aria-live="polite"></div>

    <section class="fi-card md-upload-card">
      <form id="mediaUploadForm">
        <div id="mdDropzone" class="md-dropzone" tabindex="0" role="button" aria-label="ناحیه رهاسازی یا انتخاب فایل">
          <input type="file" name="file" id="mdFileInput" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf" multiple hidden>
          <div class="md-dz-title">فایل‌ها را بکشید و رها کنید، کلیک کنید یا با <kbd>Ctrl+V</kbd> بچسبانید (آپلود خودکار شروع می‌شود)</div>
          <div class="md-dz-sub" id="mdDzStatus">پشتیبانی از JPG، PNG، WebP، GIF و PDF (حداکثر ۱۰ مگابایت) — تشخیص خودکار فایل تکراری فعال است</div>
        </div>
        <div class="fi-toolbar md-upload-opts">
          <div class="fi-toolbar-group" style="flex:1">
            <select id="mdUploadFolder" class="fi-input" style="max-width:190px" aria-label="پوشه مقصد آپلود">
              <?php foreach ($folders as $f): if ($f['slug'] === 'all') continue; ?>
                <option value="<?= $e($f['slug']) ?>" <?= $f['slug'] === 'general' ? 'selected' : '' ?>><?= $e($f['label']) ?></option>
              <?php endforeach; ?>
            </select>
            <label class="md-chk-lbl">
              <input type="checkbox" name="convert_webp" id="mdWebpCheck" value="1" checked> WebP خودکار
            </label>
          </div>
          <button type="submit" id="mdUploadBtn" class="fi-btn fi-btn--primary">آپلود فایل(ها)</button>
        </div>
      </form>
      <div id="mdUploadProgress" class="fi-up-slot"></div>
    </section>

    <section class="fi-card">
      <div class="fi-card-hd" style="margin-bottom:12px">
        <h2 class="fi-card-title" style="display:flex;align-items:center;gap:8px">فایل‌ها <span class="fi-badge fi-badge--neutral" id="mdTotalBadge">۰ فایل</span></h2>
        <div class="fi-mode-switch" id="mdViewSwitch" aria-label="نحوه نمایش">
          <button type="button" class="fi-mode-btn active" data-view="grid"><?= fi_icon('grid', 14) ?><span>کارتی</span></button>
          <button type="button" class="fi-mode-btn" data-view="list"><?= fi_icon('list', 14) ?><span>لیستی</span></button>
        </div>
      </div>
      <div class="md-filter-bar" style="margin-bottom:10px">
        <input type="search" id="mdSearchInput" class="fi-search" placeholder="جستجو در نام فایل یا متن جایگزین…">
        <select id="mdSortSelect" class="fi-input" aria-label="مرتب‌سازی">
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
        <button type="button" class="md-type-chip" data-type="no_alt">بدون Alt</button>
        <button type="button" class="md-type-chip" data-type="unused">بدون استفاده</button>
      </div>

      <div id="mdBulkBar" class="md-bulk-bar" hidden>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
          <label class="md-chk-lbl">
            <input type="checkbox" id="mdSelectAll"> انتخاب صفحه
          </label>
          <span id="mdBulkCount" style="font-size:12px;font-weight:800;color:var(--fi-primary)">۰ فایل انتخاب شده</span>
        </div>
        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
          <select id="mdBulkFolderSel" class="fi-input" style="max-width:185px;padding:5px 8px;font-size:12px"></select>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="mdBulkMoveBtn">انتقال به پوشه</button>
          <button type="button" class="fi-btn fi-btn--danger fi-btn--sm" id="mdBulkDeleteBtn">حذف گروهی</button>
        </div>
      </div>

      <div id="mdItemsContainer" class="md-grid" aria-live="polite"></div>

      <div id="mdPagination" class="fi-toolbar md-pager" hidden>
        <span id="mdPageInfo" class="fi-help"></span>
        <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="mdPrevPage">قبلی</button>
          <div id="mdPageNums" class="md-page-nums"></div>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="mdNextPage">بعدی</button>
        </div>
      </div>
    </section>
  </div>
</main>

<aside class="fi-drawer" id="mediaInspector" aria-label="جزئیات فایل رسانه">
  <div class="fi-drawer-head">
    <h2 style="margin:0;font-size:16px">جزئیات فایل رسانه</h2>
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
      <span>متن جایگزین سئو (Alt)</span>
      <input type="text" id="mdInspAlt" class="fi-input" placeholder="توضیح کوتاه برای موتور جستجو…">
    </label>
    <label class="fi-field">
      <span>آدرس مستقیم فایل</span>
      <input type="text" id="mdInspUrl" class="fi-input" dir="ltr" readonly>
    </label>
    <div class="fi-field">
      <span>محل‌های استفاده در سایت</span>
      <div id="mdInspUsage" class="md-usage-list"></div>
    </div>
    <div class="fi-field" style="margin-top:10px">
      <input type="file" id="mdReplaceInput" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf" hidden>
      <button type="button" class="fi-btn fi-btn--secondary" id="mdInspReplaceBtn" style="width:100%">جایگزینی فایل (بدون تغییر لینک)</button>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
      <button type="button" class="fi-btn fi-btn--primary" id="mdInspSaveBtn" style="flex:1">ذخیره تغییرات</button>
      <button type="button" class="fi-btn fi-btn--secondary" id="mdInspCopyBtn">کپی لینک</button>
      <a class="fi-btn fi-btn--secondary" id="mdInspOpenBtn" href="#" target="_blank" rel="noopener">باز کردن ↗</a>
      <button type="button" class="fi-btn fi-btn--danger" id="mdInspDeleteBtn">حذف</button>
    </div>
  </div>
</aside>

<?php fi_admin_shell_end([
  '/assets/media-admin-tools.js?v=' . rawurlencode(FASTILIE_VERSION),
  '/assets/media-admin.js?v=' . rawurlencode(FASTILIE_VERSION),
]); ?>
