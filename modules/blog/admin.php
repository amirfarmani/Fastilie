<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('blog', 'admin', FASTILIE_ROOT);
fi_require_perm_page('blog');

require_once __DIR__ . '/lib.php';
$dir = fi_module_data_dir('blog');
$data = fi_blog_data_read(FASTILIE_ROOT);
$idxTpl = fi_blog_resolve_template('index');
$postTpl = fi_blog_resolve_template('post');
$hasCustomIndex = is_file($dir . '/custom-index.html');
$hasCustomPost = is_file($dir . '/custom-post.html');
$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$fmtDate = static function (?string $iso): string {
  if (!$iso) return '—';
  return function_exists('fi_jalali_date') ? fi_jalali_date($iso) : $iso;
};

$posts = $data['posts'] ?? [];
usort($posts, fn($a, $b) => strcmp((string)($b['updated_at'] ?? $b['created_at'] ?? ''), (string)($a['updated_at'] ?? $a['created_at'] ?? '')));

$editId = (string)($_GET['edit'] ?? '');
$isNew = isset($_GET['new']);
$editing = null;
foreach ($posts as $p) {
  if (($p['id'] ?? '') === $editId) { $editing = $p; break; }
}
$isHtmlPost = ($editing && trim((string)($editing['body'] ?? '')) === '' && trim((string)($editing['content'] ?? '')) !== '');
$reqTab = (string)($_GET['tab'] ?? '');
$initialTab = ($editing || $isNew) ? 'editor' : (($reqTab === 'settings' || $reqTab === 'taxonomy') ? 'settings' : 'posts');
$publishedCount = count(array_filter($posts, fn($p) => ($p['status'] ?? '') === 'published'));
$draftCount = count($posts) - $publishedCount;
$canEditBlogSettings = !function_exists('fi_admin_can') || fi_admin_can('site');
$categories = array_values(array_unique(array_filter(array_merge(array_map('strval', (array)($data['categories'] ?? [])), array_map(static fn($p) => trim((string)($p['category'] ?? '')), $posts)))));

$catCounts = [];
$tagCounts = [];
foreach ($posts as $p) {
  $c = trim((string)($p['category'] ?? ''));
  if ($c !== '') $catCounts[$c] = ($catCounts[$c] ?? 0) + 1;
  foreach ((array)($p['tags'] ?? []) as $t) {
    $ts = trim((string)$t);
    if ($ts !== '') $tagCounts[$ts] = ($tagCounts[$ts] ?? 0) + 1;
  }
}
$allTags = array_values(array_unique(array_filter(array_merge(array_map('strval', (array)($data['tags'] ?? [])), array_keys($tagCounts)))));
$editTags = array_values(array_filter(array_map('strval', (array)($editing['tags'] ?? []))));
$siteHost = preg_replace('/[^a-zA-Z0-9.\-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'site.ir')) ?: 'site.ir';

require_once dirname(__DIR__, 2) . '/admin/layout.php';
$pageHeading = $initialTab === 'editor'
  ? ($editing ? 'ویرایش مقاله' : 'نوشتن مقاله جدید')
  : ($initialTab === 'settings' ? 'دسته‌بندی‌ها و برچسب‌ها' : 'مقالات و نوشته‌ها');
$pageSubtitle = $initialTab === 'editor'
  ? 'نوشتن، ویرایش و انتشار مقاله با خروجی سریع و بهینه برای موتورهای جستجو'
  : ($initialTab === 'settings' ? 'سازمان‌دهی موضوعی مقالات و برچسب‌های پرکاربرد مجله فستی‌لای' : 'مدیریت، جستجو و انتشار مقالات وبلاگ');

fi_admin_shell_start($pageHeading, 'blog', [
  'subtitle' => $pageSubtitle,
]);
?>
<div class="fi-page-wrap">
  <nav class="fi-tabs" role="tablist" aria-label="بخش‌های وبلاگ">
    <a class="fi-tab<?= $initialTab !== 'settings' ? ' active' : '' ?>" href="/modules/blog/admin.php">مقاله‌ها و نوشته‌ها</a>
    <a class="fi-tab<?= $initialTab === 'settings' ? ' active' : '' ?>" href="/modules/blog/admin.php?tab=settings">دسته‌بندی‌ها و برچسب‌ها</a>
  </nav>
  <div id="notice" class="fi-notice" role="status" aria-live="polite"></div>

  <!-- TAB 1: Articles Table -->
  <section class="fi-card <?= $initialTab === 'posts' ? '' : 'fi-tab-hidden' ?>" id="tab-posts">
    <div class="fi-seg-toolbar">
      <div class="fi-seg-pills" id="blogStatusFilter" role="group" aria-label="فیلتر وضعیت مقالات">
        <button type="button" class="fi-pill fi-seg-pill active" data-st="all">همه (<?= count($posts) ?>)</button>
        <button type="button" class="fi-pill fi-seg-pill" data-st="published">منتشرشده (<?= $publishedCount ?>)</button>
        <button type="button" class="fi-pill fi-seg-pill" data-st="draft">پیش‌نویس (<?= $draftCount ?>)</button>
      </div>
      <div class="fi-row-gap">
        <span class="fi-pill-search">
          <?= fi_icon('search', 15) ?>
          <input type="search" id="blogSearch" class="fi-search" placeholder="جستجوی عنوان یا نویسنده…">
        </span>
        <select id="blogCatFilter" class="fi-input fi-select-sm" aria-label="فیلتر دسته‌بندی"><option value="">همه دسته‌ها</option><?php foreach ($categories as $cat): ?><option value="<?= $e($cat) ?>"><?= $e($cat) ?></option><?php endforeach; ?></select>
        <a href="admin.php?new=1" class="fi-btn fi-btn--primary" id="newPostBtn"><?= fi_icon('plus', 15) ?><span>مقاله جدید</span></a>
      </div>
    </div>

    <?php if (!$posts): ?>
      <div class="fi-empty">
        <b>هنوز مقاله‌ای منتشر نکرده‌اید</b>
        <a href="admin.php?new=1" class="fi-btn fi-btn--primary fi-mt-sm" id="emptyNewPostBtn"><?= fi_icon('plus', 15) ?><span>مقاله جدید</span></a>
      </div>
    <?php else: ?>
      <div class="fi-table-wrap">
        <table class="fi-table fi-zebra" id="blogPostsTable">
          <thead>
            <tr>
              <th>عنوان مقاله</th>
              <th class="fi-col-130">دسته‌بندی</th>
              <th class="fi-col-130">نویسنده</th>
              <th class="fi-col-140">تاریخ انتشار</th>
              <th class="fi-col-110">وضعیت</th>
              <th class="fi-col-235">اقدام</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($posts as $p):
              $st = ($p['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
              $slug = (string)($p['slug'] ?? '');
              $author = trim((string)($p['author'] ?? '')) ?: 'مدیر سایت';
            ?>
              <tr data-status="<?= $e($st) ?>" data-cat="<?= $e((string)($p['category'] ?? '')) ?>" data-search="<?= $e(mb_strtolower(($p['title'] ?? '') . ' ' . $slug . ' ' . ($p['category'] ?? '') . ' ' . $author)) ?>">
                <td>
                  <div class="fi-cell-title"><?= $e($p['title'] ?? 'بدون عنوان') ?></div>
                </td>
                <td class="fi-cell-muted"><?= !empty($p['category']) ? $e($p['category']) : '—' ?></td>
                <td class="fi-cell-muted"><?= $e($author) ?></td>
                <td class="fi-cell-muted fi-nowrap"><?= $e($fmtDate($p['published_at'] ?? $p['updated_at'] ?? $p['created_at'] ?? null)) ?></td>
                <td>
                  <span class="fi-badge <?= $st === 'published' ? 'fi-badge--ok' : 'fi-badge--warn' ?>">
                    <?= $st === 'published' ? 'منتشرشده' : 'پیش‌نویس' ?>
                  </span>
                </td>
                <td>
                  <div class="fi-row-actions">
                    <?php if ($st === 'published'): ?>
                      <a class="fi-btn fi-btn--ghost fi-btn--sm" href="/blog/<?= $e(rawurlencode($slug)) ?>/" target="_blank" rel="noopener">مشاهده</a>
                    <?php endif; ?>
                    <a class="fi-btn fi-btn--secondary fi-btn--sm" href="?edit=<?= $e($p['id'] ?? '') ?>">ویرایش</a>
                    <button type="button" class="fi-btn fi-btn--danger fi-btn--sm" data-delete="<?= $e($p['id'] ?? '') ?>">حذف</button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="fi-toolbar fi-mt-14 fi-m-0" id="blogPagination" hidden>
        <span class="fi-help" id="blogPageInfo"></span>
        <div class="fi-row-actions">
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="blogPrevPage">قبلی</button>
          <div id="blogPageNums" class="fi-row-actions"></div>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="blogNextPage">بعدی</button>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <!-- TAB 2: Two-Column Clean Editorial Article Editor -->
  <section class="<?= $initialTab === 'editor' ? '' : 'fi-tab-hidden' ?>" id="tab-editor">
    <form id="postForm">
      <input type="hidden" name="id" value="<?= $e($editing['id'] ?? '') ?>">
      <input type="hidden" name="status" id="postStatusHidden" value="<?= $e(($editing['status'] ?? 'draft') === 'published' ? 'published' : 'draft') ?>">

      <div class="fi-toolbar fi-mb-12">
        <div class="fi-editor-bc" aria-label="مسیر ویرایشگر مقاله">
          <a href="admin.php" class="fi-bc-back" aria-label="بازگشت به مقالات" title="بازگشت به مقالات"><?= fi_icon('arrow-right', 15) ?></a>
          <span>فستی‌لای</span>
          <span class="fi-editor-bc-sep" aria-hidden="true">/</span>
          <a href="admin.php">مقاله‌ها و نوشته‌ها</a>
          <span class="fi-editor-bc-sep" aria-hidden="true">/</span>
          <span class="fi-editor-bc-cur"><?= $editing ? 'ویرایش مقاله' : 'نوشتن مقاله جدید' ?></span>
          <span class="fi-badge <?= ($editing['status'] ?? 'draft') === 'published' ? 'fi-badge--ok' : 'fi-badge--neutral' ?>"><?= ($editing['status'] ?? 'draft') === 'published' ? 'منتشرشده' : 'پیش‌نویس' ?></span>
        </div>
        <div class="fi-row-actions">
          <button type="button" class="fi-btn fi-btn--secondary" id="saveDraftBtn">ذخیره پیش‌نویس</button>
          <button type="button" class="fi-btn fi-btn--primary" id="publishPostBtn"><?= fi_icon('check', 15) ?><span><?= ($editing['status'] ?? '') === 'published' ? 'به‌روزرسانی مقاله' : 'انتشار مقاله' ?></span></button>
        </div>
      </div>

      <div class="fi-editor-grid">
        <div class="fi-card">
          <label class="fi-field">
            <span>عنوان مقاله</span>
            <input name="title" id="postTitleInput" class="fi-input" maxlength="180" required value="<?= $e($editing['title'] ?? '') ?>" placeholder="عنوان جذاب و واضح مقاله را بنویسید…">
          </label>

          <label class="fi-field">
            <span>خلاصه کوتاه مقاله</span>
            <textarea name="excerpt" class="fi-textarea fi-textarea-short" rows="2" maxlength="500" placeholder="توضیح کوتاه ۱ تا ۲ خطی برای نمایش در کارت‌های وبلاگ…"><?= $e($editing['excerpt'] ?? '') ?></textarea>
            <span class="fi-help">این متن در کارت‌های پیش‌نمایش مجله زیر عنوان مقاله دیده می‌شود.</span>
          </label>

          <label class="fi-field fi-m-0">
            <div class="fi-flex-between">
              <span><?= $isHtmlPost ? 'متن کامل مقاله (HTML)' : 'متن مقاله' ?></span>
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="blogPreviewToggleBtn"><?= fi_icon('eye', 14) ?><span>پیش‌نمایش زنده</span></button>
            </div>
            <textarea id="blogBodyInput" name="<?= $isHtmlPost ? 'content' : 'body' ?>" class="fi-textarea"<?= $isHtmlPost ? '' : ' data-fi-richtext' ?> rows="14" maxlength="200000" placeholder="متن مقاله را بنویسید…"><?= $e($isHtmlPost ? ($editing['content'] ?? '') : ($editing['body'] ?? '')) ?></textarea>
          </label>

          <div class="fi-editor-foot">
            <span id="postWordStats">۰ کلمه · زمان مطالعه: ۱ دقیقه</span>
            <span>آخرین تغییر: <?= $e($fmtDate($editing['updated_at'] ?? $editing['created_at'] ?? null)) ?></span>
          </div>

          <div id="blogLivePreviewBox" hidden class="fi-preview-box fi-mt-sm">
            <div class="fi-preview-box-hd">پیش‌نمایش زنده امن مقاله</div>
            <iframe id="blogPreviewFrame" sandbox="allow-same-origin" title="پیش‌نمایش زنده مقاله" class="fi-preview-frame"></iframe>
          </div>
        </div>

        <aside class="fi-card fi-stack-sm">
          <div class="fi-card-hd fi-m-0">
            <h2 class="fi-card-title">تنظیمات انتشار</h2>
          </div>

          <label class="fi-field fi-m-0">
            <span>تصویر شاخص مقاله</span>
            <input name="cover" id="postCoverInput" type="text" class="fi-input fi-dir-ltr" dir="ltr" data-fi-media-picker value="<?= $e($editing['cover'] ?? '') ?>" placeholder="/uploads/media/...">
          </label>
          <div id="postCoverPreview" class="fi-cover-preview<?= empty($editing['cover']) ? ' fi-tab-hidden' : '' ?>">
            <img src="<?= $e($editing['cover'] ?? '') ?>" alt="" data-fi-media-picker="#postCoverInput" title="کلیک برای تغییر تصویر">
            <div class="fi-cover-preview-actions">
              <button type="button" class="fi-pm-link-btn" data-fi-media-picker="#postCoverInput">تغییر تصویر</button>
              <button type="button" class="fi-pm-link-btn fi-pm-link-btn--danger" id="postCoverClearBtn">حذف تصویر</button>
            </div>
          </div>
          <button type="button" id="postCoverEmptyHint" class="fi-cover-empty-hint<?= !empty($editing['cover']) ? ' fi-tab-hidden' : '' ?>" data-fi-media-picker="#postCoverInput" aria-label="بارگذاری یا انتخاب تصویر شاخص مقاله">
            <?= fi_icon('image', 18) ?>
            <strong>بارگذاری تصویر مقاله</strong>
            <span>پیشنهاد: ۱۲۰۰×۶۳۰ پیکسل</span>
          </button>

          <div class="fi-field fi-m-0">
            <span>دسته‌بندی</span>
            <div class="fi-flex-sm">
              <select name="category" id="postCategorySelect" class="fi-input fi-flex-1">
                <option value="">بدون دسته‌بندی</option>
                <?php foreach ($categories as $cat): ?>
                  <option value="<?= $e($cat) ?>" <?= ($editing['category'] ?? '') === $cat ? 'selected' : '' ?>><?= $e($cat) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="addBlogCatBtn" title="افزودن دسته جدید"><?= fi_icon('plus', 14) ?></button>
            </div>
            <div id="newBlogCatRow" class="fi-flex-sm fi-mt-sm fi-tab-hidden">
              <input type="text" id="newBlogCatInput" class="fi-input fi-flex-1" placeholder="نام دسته جدید..." maxlength="80">
              <button type="button" class="fi-btn fi-btn--primary fi-btn--sm" id="saveBlogCatBtn">افزودن</button>
            </div>
          </div>

          <div class="fi-field fi-m-0">
            <span>برچسب‌ها</span>
            <div class="fi-flex-sm">
              <input type="text" id="postTagInput" class="fi-input fi-flex-1" placeholder="برچسب را بنویسید و Enter بزنید…" maxlength="50">
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="addPostTagBtn"><?= fi_icon('plus', 14) ?></button>
            </div>
            <div class="fi-tag-chips" id="postTagsList"></div>
          </div>

          <label class="fi-field fi-m-0">
            <span>نشانی مقاله</span>
            <div class="fi-url-prefix-wrap" dir="ltr">
              <span class="fi-url-prefix" dir="ltr"><?= $e($siteHost) ?>/blog/</span>
              <input name="slug" id="postSlugInput" class="fi-input fi-dir-ltr" dir="ltr" maxlength="180" required value="<?= $e($editing['slug'] ?? '') ?>" placeholder="article-slug">
            </div>
          </label>

          <div class="fi-stack-sm fi-divider-top">
            <label class="fi-switch-row">
              <span class="fi-switch-row-label">اجازه ثبت دیدگاه</span>
              <span class="fi-pill-switch">
                <input type="checkbox" name="allow_comments" id="postAllowComments" value="1"<?= !array_key_exists('allow_comments', (array)($editing ?? [])) || !empty($editing['allow_comments']) ? ' checked' : '' ?>>
                <span class="fi-pill-track" aria-hidden="true"></span>
              </span>
            </label>
            <label class="fi-switch-row">
              <span class="fi-switch-row-label">نمایش در مقالات ویژه</span>
              <span class="fi-pill-switch">
                <input type="checkbox" name="is_featured" id="postIsFeatured" value="1"<?= !empty($editing['is_featured']) ? ' checked' : '' ?>>
                <span class="fi-pill-track" aria-hidden="true"></span>
              </span>
            </label>
          </div>

          <details class="fi-details-box fi-m-0">
            <summary>تنظیمات سئو و متا (اختیاری)</summary>
            <div class="fi-details-body">
              <label class="fi-field fi-m-0">
                <span>عنوان سئو</span>
                <input name="meta_title" class="fi-input" maxlength="180" value="<?= $e($editing['meta_title'] ?? '') ?>" placeholder="در صورت خالی بودن از عنوان مقاله استفاده می‌شود">
              </label>
              <label class="fi-field fi-m-0">
                <span>توضیحات سئو</span>
                <textarea name="meta_description" class="fi-textarea fi-textarea-short" rows="2" maxlength="360" placeholder="توضیح کوتاه برای نمایش در نتایج گوگل…"><?= $e($editing['meta_description'] ?? '') ?></textarea>
              </label>
            </div>
          </details>
        </aside>
      </div>
    </form>
  </section>

  <!-- TAB 3: Categories & Tags (2-Column Stitch Layout) + Collapsible Blog Settings -->
  <section class="<?= $initialTab === 'settings' ? '' : 'fi-tab-hidden' ?> fi-stack-md" id="tab-settings">
    <div id="taxonomy" class="fi-editor-grid">
      <!-- Right: Categories Table -->
      <div class="fi-card">
        <div class="fi-toolbar">
          <div class="fi-toolbar-group">
            <input type="search" id="taxCatSearch" class="fi-search" placeholder="جستجوی دسته‌بندی…">
            <span class="fi-help" id="taxCatCount">نمایش <?= count($categories) ?> دسته‌بندی</span>
          </div>
          <button type="button" class="fi-btn fi-btn--primary fi-btn--sm" id="toggleNewCatBox"><?= fi_icon('plus', 14) ?><span>دسته‌بندی جدید</span></button>
        </div>

        <div id="taxNewCatBox" class="fi-cat-add-row fi-mb-12 fi-tab-hidden">
          <input type="text" id="settingsCatInput" class="fi-input fi-flex-1" placeholder="نام دسته‌بندی جدید…">
          <button type="button" id="settingsAddCatBtn" class="fi-btn fi-btn--primary fi-btn--sm">ثبت دسته‌بندی</button>
        </div>

        <?php if (!$categories): ?>
          <div class="fi-empty">
            <b>هنوز دسته‌بندی ثبت نشده است</b>
          </div>
        <?php else: ?>
          <div class="fi-table-wrap">
            <table class="fi-table fi-zebra" id="taxCatsTable">
              <thead>
                <tr>
                  <th>نام دسته‌بندی</th>
                  <th class="fi-col-130">تعداد مقالات</th>
                  <th class="fi-col-110">وضعیت</th>
                  <th class="fi-col-110">عملیات</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($categories as $cat):
                  $cnt = (int)($catCounts[$cat] ?? 0);
                ?>
                  <tr data-cat-name="<?= $e(mb_strtolower($cat)) ?>">
                    <td><div class="fi-cell-title"><?= $e($cat) ?></div></td>
                    <td><?= $cnt ?> مقاله</td>
                    <td><span class="fi-badge <?= $cnt > 0 ? 'fi-badge--ok' : 'fi-badge--neutral' ?>"><?= $cnt > 0 ? 'فعال' : 'بدون مقاله' ?></span></td>
                    <td>
                      <div class="fi-row-actions">
                        <button type="button" class="fi-btn fi-btn--danger fi-btn--sm" data-del-cat="<?= $e($cat) ?>"><?= fi_icon('trash', 14) ?><span>حذف</span></button>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <!-- Left: Popular Tags Card -->
      <aside class="fi-card fi-stack-sm">
        <div class="fi-card-hd fi-m-0">
          <h2 class="fi-card-title">برچسب‌های پرکاربرد</h2>
          <span class="fi-badge fi-badge--neutral"><?= count($allTags) ?> برچسب</span>
        </div>
        <div class="fi-flex-sm">
          <input type="text" id="newTagInput" class="fi-input fi-flex-1" placeholder="نام برچسب جدید…" maxlength="50">
          <button type="button" id="addTagBtn" class="fi-btn fi-btn--primary fi-btn--sm">افزودن</button>
        </div>
        <div class="fi-tag-chips" id="allTagsList">
          <?php if (!$allTags): ?>
            <span class="fi-muted-sm">هنوز برچسبی ثبت نشده است.</span>
          <?php else: ?>
            <?php foreach ($allTags as $tg):
              $tCnt = (int)($tagCounts[$tg] ?? 0);
            ?>
              <span class="fi-tag-chip">
                <span><?= $e($tg) ?></span>
                <?php if ($tCnt > 0): ?><small class="fi-muted-xs"><?= $tCnt ?></small><?php endif; ?>
                <button type="button" data-del-tag="<?= $e($tg) ?>" aria-label="حذف برچسب">×</button>
              </span>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </aside>
    </div>

    <?php if ($canEditBlogSettings): ?>
      <details class="fi-set-advanced">
        <summary class="fi-set-advanced-sum">
          <span class="fi-set-advanced-hd">
            <strong>تنظیمات پایه وبلاگ و قالب اختصاصی</strong>
            <span>عنوان صفحه اصلی وبلاگ، توضیحات سئو و آپلود قالب HTML اختصاصی</span>
          </span>
          <span class="fi-set-advanced-chev" aria-hidden="true"><?= fi_icon('chevron-down', 15) ?></span>
        </summary>
        <div class="fi-card fi-stack-md">
          <form id="settingsForm">
            <div class="fi-grid-2">
              <label class="fi-field"><span>عنوان وبلاگ</span><input name="title" class="fi-input" maxlength="160" value="<?= $e($data['title'] ?? 'وبلاگ') ?>"></label>
              <label class="fi-field"><span>توضیحات وبلاگ</span><input name="description" class="fi-input" maxlength="500" value="<?= $e($data['description'] ?? 'آخرین نوشته‌ها و مطالب') ?>"></label>
            </div>
            <div class="fi-form-actions">
              <button class="fi-btn fi-btn--primary" type="submit">ذخیره تنظیمات وبلاگ</button>
            </div>
          </form>

          <div class="fi-grid-2">
            <form class="fi-subpanel" data-tpl-form="index">
              <div class="fi-flex-between fi-mb-sm">
                <b>قالب لیست مقالات (/blog/)</b>
                <span class="fi-badge <?= $idxTpl['source'] !== 'default' ? 'fi-badge--ok' : 'fi-badge--neutral' ?>"><?= $e($idxTpl['label']) ?></span>
              </div>
              <input type="file" name="template_file" accept=".html,.htm" required class="fi-input fi-mb-sm">
              <div class="fi-up-slot tpl-progress"></div>
              <div class="fi-flex fi-mt-sm">
                <button class="fi-btn fi-btn--primary fi-btn--sm" type="submit">آپلود و اعمال</button>
                <?php if ($hasCustomIndex): ?><button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-reset-tpl="index">بازگشت به پیش‌فرض</button><?php endif; ?>
              </div>
            </form>

            <form class="fi-subpanel" data-tpl-form="post">
              <div class="fi-flex-between fi-mb-sm">
                <b>قالب تکی مقاله (/blog/slug/)</b>
                <span class="fi-badge <?= $postTpl['source'] !== 'default' ? 'fi-badge--ok' : 'fi-badge--neutral' ?>"><?= $e($postTpl['label']) ?></span>
              </div>
              <input type="file" name="template_file" accept=".html,.htm" required class="fi-input fi-mb-sm">
              <div class="fi-up-slot tpl-progress"></div>
              <div class="fi-flex fi-mt-sm">
                <button class="fi-btn fi-btn--primary fi-btn--sm" type="submit">آپلود و اعمال</button>
                <?php if ($hasCustomPost): ?><button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-reset-tpl="post">بازگشت به پیش‌فرض</button><?php endif; ?>
              </div>
            </form>
          </div>
        </div>
      </details>
    <?php endif; ?>
  </section>
</div>

<script nonce="<?= fi_csp_nonce() ?>">
(() => {
  const csrf = window.FASTILIE_CSRF || '';
  const notice = document.getElementById('notice');
  const show = (m, bad = false, opts = {}) => {
    const text = bad && window.FastilieUX?.humanError ? window.FastilieUX.humanError(m) : m;
    notice.textContent = text;
    notice.className = 'fi-notice ' + (bad ? 'err' : 'ok');
    if (window.FastilieUX?.toast) window.FastilieUX.toast(text, bad ? 'error' : 'success', opts);
  };

  // Posts table search, category, status filter + pagination
  let activeStatus = 'all', activeCat = '', curPage = 1;
  const PER_PAGE = 20;
  const toFaNum = (n) => Number(n || 0).toLocaleString('fa-IR');
  const filterTable = (resetPage = true) => {
    if (resetPage) curPage = 1;
    const q = (document.getElementById('blogSearch')?.value || '').trim().toLowerCase();
    const rows = Array.from(document.querySelectorAll('#blogPostsTable tbody tr'));
    const matched = rows.filter((tr) => {
      const okSt = activeStatus === 'all' || tr.dataset.status === activeStatus;
      const okCat = !activeCat || tr.dataset.cat === activeCat;
      const okQ = !q || (tr.dataset.search || '').includes(q);
      return okSt && okCat && okQ;
    });
    const totalPages = Math.max(1, Math.ceil(matched.length / PER_PAGE));
    if (curPage > totalPages) curPage = totalPages;
    const start = (curPage - 1) * PER_PAGE, end = start + PER_PAGE;
    const visibleSet = new Set(matched.slice(start, end));
    rows.forEach((tr) => { tr.style.display = visibleSet.has(tr) ? '' : 'none'; });
    const pager = document.getElementById('blogPagination');
    if (pager) {
      pager.hidden = totalPages <= 1;
      const info = document.getElementById('blogPageInfo');
      if (info) info.textContent = `صفحه ${toFaNum(curPage)} از ${toFaNum(totalPages)} (${toFaNum(matched.length)} مقاله)`;
      const prev = document.getElementById('blogPrevPage'), next = document.getElementById('blogNextPage');
      if (prev) prev.disabled = curPage <= 1;
      if (next) next.disabled = curPage >= totalPages;
      const nums = document.getElementById('blogPageNums');
      if (nums) {
        nums.textContent = '';
        for (let i = Math.max(1, curPage - 2); i <= Math.min(totalPages, curPage + 2); i++) {
          const b = document.createElement('button');
          b.type = 'button';
          b.className = 'fi-btn fi-btn--sm ' + (i === curPage ? 'fi-btn--primary' : 'fi-btn--secondary');
          b.textContent = toFaNum(i);
          b.addEventListener('click', () => { curPage = i; filterTable(false); });
          nums.appendChild(b);
        }
      }
    }
  };
  document.getElementById('blogSearch')?.addEventListener('input', () => filterTable(true));
  document.getElementById('blogCatFilter')?.addEventListener('change', (e) => { activeCat = e.target.value || ''; filterTable(true); });
  document.getElementById('blogPrevPage')?.addEventListener('click', () => { if (curPage > 1) { curPage--; filterTable(false); } });
  document.getElementById('blogNextPage')?.addEventListener('click', () => { curPage++; filterTable(false); });
  document.querySelectorAll('#blogStatusFilter .fi-pill').forEach((p) => {
    p.addEventListener('click', () => {
      activeStatus = p.dataset.st || 'all';
      document.querySelectorAll('#blogStatusFilter .fi-pill').forEach((x) => x.classList.toggle('active', x === p));
      filterTable(true);
    });
  });
  filterTable(true);

  // Taxonomy categories search & quick add
  document.getElementById('toggleNewCatBox')?.addEventListener('click', () => {
    const box = document.getElementById('taxNewCatBox');
    if (!box) return;
    box.classList.toggle('fi-tab-hidden');
    if (!box.classList.contains('fi-tab-hidden')) document.getElementById('settingsCatInput')?.focus();
  });
  document.getElementById('taxCatSearch')?.addEventListener('input', (e) => {
    const q = (e.target.value || '').trim().toLowerCase();
    let vis = 0;
    document.querySelectorAll('#taxCatsTable tbody tr').forEach((tr) => {
      const ok = !q || (tr.dataset.catName || '').includes(q);
      tr.style.display = ok ? '' : 'none';
      if (ok) vis++;
    });
    const cnt = document.getElementById('taxCatCount');
    if (cnt) cnt.textContent = `نمایش ${toFaNum(vis)} دسته‌بندی`;
  });

  // Editor word count & reading time
  const bodyEl = document.getElementById('blogBodyInput');
  const wordStatsEl = document.getElementById('postWordStats');
  const updateWordStats = () => {
    if (!bodyEl || !wordStatsEl) return;
    const txt = (bodyEl.value || '').replace(/<[^>]+>/g, ' ').trim();
    const words = txt ? txt.split(/\s+/).filter(Boolean).length : 0;
    const mins = Math.max(1, Math.ceil(words / 200));
    wordStatsEl.textContent = `${toFaNum(words)} کلمه · زمان مطالعه: ${toFaNum(mins)} دقیقه`;
  };
  bodyEl?.addEventListener('input', updateWordStats);
  updateWordStats();

  // Editor Tag Chips
  let postTags = <?= json_encode($editTags, JSON_UNESCAPED_UNICODE) ?>;
  const tagsListEl = document.getElementById('postTagsList');
  const tagInputEl = document.getElementById('postTagInput');
  const renderPostTags = () => {
    if (!tagsListEl) return;
    tagsListEl.textContent = '';
    postTags.forEach((tg) => {
      const chip = document.createElement('span');
      chip.className = 'fi-tag-chip';
      const lbl = document.createElement('span');
      lbl.textContent = tg;
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.textContent = '×';
      btn.setAttribute('aria-label', 'حذف برچسب');
      btn.addEventListener('click', () => { postTags = postTags.filter((x) => x !== tg); renderPostTags(); });
      chip.appendChild(lbl);
      chip.appendChild(btn);
      tagsListEl.appendChild(chip);
    });
  };
  const addPostTag = () => {
    const v = (tagInputEl?.value || '').trim();
    if (!v) return;
    if (!postTags.includes(v) && postTags.length < 20) {
      postTags.push(v);
      renderPostTags();
    }
    if (tagInputEl) tagInputEl.value = '';
  };
  document.getElementById('addPostTagBtn')?.addEventListener('click', addPostTag);
  tagInputEl?.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); addPostTag(); } });
  renderPostTags();

  // Live sandboxed post preview
  const pvBtn = document.getElementById('blogPreviewToggleBtn');
  const pvBox = document.getElementById('blogLivePreviewBox');
  const pvFrame = document.getElementById('blogPreviewFrame');
  const renderPostPreview = () => {
    if (!pvFrame || !pvBox || pvBox.hidden) return;
    const raw = (bodyEl?.value || '').trim();
    const isHtml = /<(?:p|div|h[1-6]|ul|ol|section|article|table|img)\b/i.test(raw);
    const bodyHtml = isHtml ? raw : raw.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\n/g, '<br>');
    pvFrame.srcdoc = '<!doctype html><html lang="fa" dir="rtl"><body style="font-family:Vazirmatn,Tahoma,sans-serif;padding:18px;line-height:1.9;color:#1e293b;margin:0">' + (bodyHtml || '<p style="color:#94a3b8">هنوز متنی وارد نشده است.</p>') + '</body></html>';
  };
  pvBtn?.addEventListener('click', () => {
    if (!pvBox) return;
    pvBox.hidden = !pvBox.hidden;
    renderPostPreview();
  });
  bodyEl?.addEventListener('input', () => { if (pvBox && !pvBox.hidden) renderPostPreview(); });

  // Cover preview & clear
  const syncBlogCover = () => {
    const inp = document.getElementById('postCoverInput');
    const wrap = document.getElementById('postCoverPreview');
    const empty = document.getElementById('postCoverEmptyHint');
    if (!inp || !wrap) return;
    const v = inp.value.trim();
    wrap.classList.toggle('fi-tab-hidden', !v);
    empty?.classList.toggle('fi-tab-hidden', !!v);
    const img = wrap.querySelector('img');
    if (img) img.src = v || '';
  };
  document.getElementById('postCoverInput')?.addEventListener('change', syncBlogCover);
  document.getElementById('postCoverInput')?.addEventListener('input', syncBlogCover);
  document.getElementById('postCoverClearBtn')?.addEventListener('click', () => {
    const inp = document.getElementById('postCoverInput');
    if (inp) { inp.value = ''; syncBlogCover(); }
  });

  const errMap = {
    blog_path_exists: 'پوشه /blog از قبل وجود دارد و متعلق به Fastilie نیست؛ انتشار متوقف شد.',
    blog_page_path_conflict: 'مسیر یکی از صفحات وبلاگ در مالکیت ماژول نیست؛ فایل شما دست‌نخورده باقی ماند.',
    duplicate_slug: 'این نشانی قبلاً استفاده شده است.',
    invalid_post: 'عنوان، نشانی یا وضعیت مقاله معتبر نیست.',
    invalid_cover_url: 'آدرس تصویر معتبر نیست.',
    embedded_php_detected: 'کد PHP داخل فایل HTML مجاز نیست.',
  };

  async function call(data) {
    const r = await fetch('api.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(data),
    });
    const j = await r.json();
    if (!r.ok || !j.ok) throw new Error(errMap[j.error] || j.message || ('عملیات انجام نشد: ' + j.error));
    return j;
  }

  // Categories & Tags actions
  document.getElementById('settingsAddCatBtn')?.addEventListener('click', async () => {
    const inp = document.getElementById('settingsCatInput');
    const name = (inp?.value || '').trim();
    if (!name) return;
    try { await call({ action: 'save_category', name }); show('دسته‌بندی اضافه شد.'); setTimeout(() => { location.href = 'admin.php?tab=settings#taxonomy'; }, 400); }
    catch (x) { show(x.message, true); }
  });
  document.querySelectorAll('[data-del-cat]').forEach((b) => b.addEventListener('click', async () => {
    const name = b.dataset.delCat || '';
    if (!name || !(await FastilieUX.confirm('حذف دسته‌بندی «' + name + '»؟ مقالات آن بدون دسته‌بندی می‌شوند.'))) return;
    try { await call({ action: 'delete_category', name }); show('دسته‌بندی حذف شد.'); setTimeout(() => { location.href = 'admin.php?tab=settings#taxonomy'; }, 400); }
    catch (x) { show(x.message, true); }
  }));
  document.getElementById('addTagBtn')?.addEventListener('click', async () => {
    const inp = document.getElementById('newTagInput');
    const name = (inp?.value || '').trim();
    if (!name) return;
    try { await call({ action: 'save_tag', name }); show('برچسب اضافه شد.'); setTimeout(() => { location.href = 'admin.php?tab=settings#taxonomy'; }, 400); }
    catch (x) { show(x.message, true); }
  });
  document.querySelectorAll('[data-del-tag]').forEach((b) => b.addEventListener('click', async () => {
    const name = b.dataset.delTag || '';
    if (!name) return;
    try { await call({ action: 'delete_tag', name }); show('برچسب حذف شد.'); setTimeout(() => { location.href = 'admin.php?tab=settings#taxonomy'; }, 350); }
    catch (x) { show(x.message, true); }
  }));

  document.getElementById('addBlogCatBtn')?.addEventListener('click', () => {
    const row = document.getElementById('newBlogCatRow');
    if (!row) return;
    row.classList.toggle('fi-tab-hidden');
    if (!row.classList.contains('fi-tab-hidden')) document.getElementById('newBlogCatInput')?.focus();
  });
  document.getElementById('saveBlogCatBtn')?.addEventListener('click', async () => {
    const inp = document.getElementById('newBlogCatInput');
    const name = (inp?.value || '').trim();
    if (!name) return;
    try {
      await call({ action: 'save_category', name });
      const sel = document.getElementById('postCategorySelect');
      if (sel) {
        const opt = document.createElement('option');
        opt.value = name; opt.textContent = name; opt.selected = true;
        sel.appendChild(opt);
        sel.dispatchEvent(new Event('change'));
      }
      if (inp) inp.value = '';
      document.getElementById('newBlogCatRow')?.classList.add('fi-tab-hidden');
      show('دسته‌بندی جدید اضافه شد.');
    } catch (x) { show(x.message, true); }
  });

  document.getElementById('settingsForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const d = Object.fromEntries(new FormData(e.currentTarget).entries());
    try { await call({ action: 'save_settings', ...d }); show('تنظیمات وبلاگ ذخیره شد.'); }
    catch (x) { show(x.message, true); }
  });

  document.querySelectorAll('[data-tpl-form]').forEach((form) => {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(form);
      fd.append('action', 'save_template');
      fd.append('kind', form.dataset.tplForm);
      try {
        const j = await window.FastilieWidgets.upload('api.php', fd, {
          csrf,
          container: form.querySelector('.tpl-progress'),
          label: 'در حال آپلود قالب وبلاگ…',
        });
        show(j.message || 'قالب ذخیره شد.');
        setTimeout(() => location.reload(), 550);
      } catch (x) { show(x.message, true); }
    });
  });

  document.querySelectorAll('[data-reset-tpl]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const ok = window.FastilieUX
        ? await window.FastilieUX.confirm('قالب به حالت پیش‌فرض بازگردد؟', { confirmText: 'تأیید', danger: true })
        : confirm('قالب به حالت پیش‌فرض بازگردد؟');
      if (!ok) return;
      try { await call({ action: 'reset_template', kind: btn.dataset.resetTpl }); location.reload(); }
      catch (x) { show(x.message, true); }
    });
  });

  // Save Draft / Publish Post
  const submitPost = async (targetStatus) => {
    const form = document.getElementById('postForm');
    if (!form) return;
    if (!form.reportValidity()) return;
    const statusInp = document.getElementById('postStatusHidden');
    if (statusInp) statusInp.value = targetStatus;
    const d = Object.fromEntries(new FormData(form).entries());
    d.status = targetStatus;
    d.tags = postTags;
    d.allow_comments = !!document.getElementById('postAllowComments')?.checked;
    d.is_featured = !!document.getElementById('postIsFeatured')?.checked;
    try {
      const res = await call({ action: 'save_post', ...d });
      const slug = (res.post?.slug || d.slug || '').trim();
      const postHref = slug ? ('../../blog/' + encodeURIComponent(slug) + '/') : '';
      const opts = (postHref && targetStatus === 'published') ? { action: { label: 'مشاهده مقاله ↗', href: postHref, external: true } } : {};
      show(targetStatus === 'published' ? 'مقاله منتشر شد.' : 'مقاله به‌عنوان پیش‌نویس ذخیره شد.', false, opts);
      setTimeout(() => { location.href = 'admin.php'; }, 1200);
    } catch (x) { show(x.message, true); }
  };
  document.getElementById('saveDraftBtn')?.addEventListener('click', () => submitPost('draft'));
  document.getElementById('publishPostBtn')?.addEventListener('click', () => submitPost('published'));
  document.getElementById('postForm')?.addEventListener('submit', (e) => {
    e.preventDefault();
    submitPost(document.getElementById('postStatusHidden')?.value || 'published');
  });

  document.querySelectorAll('[data-delete]').forEach((b) => {
    b.addEventListener('click', async () => {
      const ok = window.FastilieUX
        ? await window.FastilieUX.confirm('این مقاله حذف شود؟', { confirmText: 'بله، حذف شود', danger: true })
        : confirm('این مقاله حذف شود؟');
      if (!ok) return;
      try { await call({ action: 'delete_post', id: b.dataset.delete }); location.reload(); }
      catch (x) { show(x.message, true); }
    });
  });
})();
</script>
<?php fi_admin_shell_end(); ?>
