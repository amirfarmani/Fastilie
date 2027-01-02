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
$curPMode = function_exists('fi_blog_valid_permalink_mode') ? fi_blog_valid_permalink_mode((string)($data['permalink_mode'] ?? 'prefix')) : 'prefix';
$bBase = function_exists('fi_route_base') ? fi_route_base('blog', FASTILIE_ROOT) : 'blog';
$catSlugMap = function_exists('fi_blog_category_slug_map') ? fi_blog_category_slug_map($data) : [];

require_once dirname(__DIR__, 2) . '/admin/layout.php';
$pageHeading = $initialTab === 'editor'
  ? ($editing ? 'ویرایش مقاله' : 'نوشتن مقاله جدید')
  : ($initialTab === 'settings' ? 'دسته‌بندی‌ها و تنظیمات آدرس' : 'مقالات و نوشته‌ها');
$pageSubtitle = $initialTab === 'editor'
  ? 'نوشتن، ویرایش و انتشار مقاله با خروجی سریع و بهینه برای موتورهای جستجو'
  : ($initialTab === 'settings' ? 'تنظیم ساختار آدرس مقالات (پرمالینک)، ویرایش دسته‌بندی‌ها، اسلاگ‌ها و برچسب‌های وبلاگ' : 'مدیریت، جستجو و انتشار مقالات وبلاگ');

fi_admin_shell_start($pageHeading, 'blog', [
  'subtitle' => $pageSubtitle,
]);
?>
<div class="fi-page-wrap">
  <nav class="fi-tabs" role="tablist" aria-label="بخش‌های وبلاگ">
    <a class="fi-tab<?= $initialTab !== 'settings' ? ' active' : '' ?>" href="/modules/blog/admin.php">مقاله‌ها و نوشته‌ها</a>
    <a class="fi-tab<?= $initialTab === 'settings' ? ' active' : '' ?>" href="/modules/blog/admin.php?tab=settings">دسته‌بندی‌ها و تنظیمات آدرس</a>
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
                    <?php if ($st === 'published'):
                      $pViewRow = $p;
                      if (empty($pViewRow['category_slug']) && !empty($pViewRow['category']) && isset($catSlugMap[$pViewRow['category']])) {
                        $pViewRow['category_slug'] = $catSlugMap[$pViewRow['category']];
                      }
                      $postLiveHref = function_exists('fi_blog_post_path') ? fi_blog_post_path($pViewRow, $curPMode, FASTILIE_ROOT, true) : ('/' . $bBase . '/' . rawurlencode($slug) . '/');
                      if ($postLiveHref === '') $postLiveHref = '/' . $bBase . '/' . rawurlencode($slug) . '/';
                    ?>
                      <a class="fi-btn fi-btn--ghost fi-btn--sm" href="<?= $e($postLiveHref) ?>" target="_blank" rel="noopener">مشاهده</a>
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
      <div class="fi-pager" id="blogPagination" hidden></div>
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

          <div class="fi-field fi-m-0">
            <span>متن اصلی مقاله</span>
            <textarea id="blogBodyInput" name="content" class="fi-textarea" data-fi-richtext rows="14" maxlength="200000" placeholder="متن مقاله را بنویسید یا از Word، Google Docs و مارک‌داون مستقیم اینجا پیست کنید…"><?= $e($isHtmlPost ? ($editing['content'] ?? '') : ($editing['body'] ?? '')) ?></textarea>
          </div>

          <div class="fi-editor-foot">
            <span id="postWordStats">۰ کلمه · زمان مطالعه: ۱ دقیقه</span>
            <span>آخرین تغییر: <?= $e($fmtDate($editing['updated_at'] ?? $editing['created_at'] ?? null)) ?></span>
          </div>
        </div>

        <aside class="fi-card fi-stack-sm">
          <div class="fi-card-hd fi-m-0">
            <h2 class="fi-card-title">تنظیمات انتشار</h2>
          </div>

          <div class="fi-field fi-m-0">
            <span>تصویر شاخص مقاله</span>
            <input name="cover" id="postCoverInput" type="hidden" value="<?= $e($editing['cover'] ?? '') ?>">
          </div>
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

          <?php
            $editCatName = trim((string)($editing['category'] ?? ''));
            $editCatSlug = '';
            if ($curPMode === 'category' && $editCatName !== '') {
              $editCatSlug = $catSlugMap[$editCatName] ?? (function_exists('fi_blog_slugify_segment') ? fi_blog_slugify_segment($editCatName) : '');
            }
            $editorPrefix = $curPMode === 'root'
              ? ($siteHost . '/')
              : ($curPMode === 'category' && $editCatSlug !== '' ? ($siteHost . '/' . $bBase . '/' . $editCatSlug . '/') : ($siteHost . '/' . $bBase . '/'));
          ?>
          <label class="fi-field fi-m-0">
            <span>نشانی مقاله</span>
            <div class="fi-url-prefix-wrap" dir="ltr">
              <span class="fi-url-prefix" id="postUrlPrefix" dir="ltr"><?= $e($editorPrefix) ?></span>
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

  <!-- TAB 3: Permalink Settings + Categories & Tags (2-Column Stitch Layout) -->
  <section class="<?= $initialTab === 'settings' ? '' : 'fi-tab-hidden' ?> fi-stack-md" id="tab-settings">
    <?php if ($canEditBlogSettings): ?>
      <div class="fi-card fi-stack-sm" id="blogPermalinkCard">
        <div class="fi-card-hd fi-m-0">
          <div>
            <h2 class="fi-card-title">ساختار آدرس مقالات (پرمالینک) و تنظیمات وبلاگ</h2>
            <p class="fi-help fi-m-0">الگوی نشانی مقالات را مطابق سایت فعلی یا وردپرس قبلی انتخاب کنید تا همه صفحات استاتیک و ریدایرکت‌های ۳۰۱ خودکار تنظیم شوند.</p>
          </div>
        </div>
        <form id="settingsForm" class="fi-stack-sm">
          <div class="fi-grid-2">
            <label class="fi-field fi-m-0"><span>عنوان وبلاگ</span><input name="title" class="fi-input" maxlength="160" value="<?= $e($data['title'] ?? 'وبلاگ') ?>"></label>
            <label class="fi-field fi-m-0"><span>توضیحات وبلاگ</span><input name="description" class="fi-input" maxlength="500" value="<?= $e($data['description'] ?? 'آخرین نوشته‌ها و مطالب') ?>"></label>
          </div>
          <label class="fi-field fi-m-0">
            <span>ساختار آدرس مقالات (لینک یکتا)</span>
            <select name="permalink_mode" id="blogPermalinkSelect" class="fi-select">
              <option value="prefix"<?= $curPMode === 'prefix' ? ' selected' : '' ?>>کوتاه با پیشوند وبلاگ — /<?= $e($bBase) ?>/نام-مقاله/ (پیشنهادی)</option>
              <option value="root"<?= $curPMode === 'root' ? ' selected' : '' ?>>مستقیم روی دامنه اصلی (بدون /<?= $e($bBase) ?>/) — /نام-مقاله/</option>
              <option value="category"<?= $curPMode === 'category' ? ' selected' : '' ?>>همراه با نام دسته‌بندی — /<?= $e($bBase) ?>/دسته‌بندی/نام-مقاله/</option>
            </select>
            <span class="fi-help" id="blogPermalinkPreview" dir="ltr"></span>
          </label>
          <label class="fi-switch-row">
            <span class="fi-switch-row-label">ساخت خودکار ریدایرکت ۳۰۱ از آدرس‌های قبلی (و مسیرهای منتقل‌شده از وردپرس) به آدرس جدید</span>
            <span class="fi-pill-switch">
              <input type="checkbox" name="auto_redirects" id="blogAutoRedirects" value="1" checked>
              <span class="fi-pill-track" aria-hidden="true"></span>
            </span>
          </label>
          <div class="fi-form-actions">
            <button class="fi-btn fi-btn--primary" type="submit" id="saveBlogSettingsBtn">ذخیره و بازسازی صفحات وبلاگ</button>
          </div>
        </form>
      </div>
    <?php endif; ?>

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
          <input type="text" id="settingsCatInput" class="fi-input fi-flex-1" placeholder="نام دسته‌بندی جدید…" maxlength="80">
          <input type="text" id="settingsCatSlugInput" class="fi-input fi-flex-1 fi-dir-ltr" dir="ltr" placeholder="اسلاگ آدرس (اختیاری، مثلاً seo-tips)" maxlength="80">
          <button type="button" id="settingsAddCatBtn" class="fi-btn fi-btn--primary fi-btn--sm">ثبت دسته‌بندی</button>
        </div>

        <div id="taxEditCatBox" class="fi-subpanel fi-mb-12 fi-stack-sm fi-tab-hidden">
          <div class="fi-flex-between">
            <strong id="editCatBoxTitle">ویرایش دسته‌بندی</strong>
            <button type="button" id="cancelEditCatBtn" class="fi-btn fi-btn--ghost fi-btn--sm">انصراف</button>
          </div>
          <input type="hidden" id="editCatOldName">
          <div class="fi-grid-2">
            <label class="fi-field fi-m-0">
              <span>نام جدید دسته‌بندی</span>
              <input type="text" id="editCatNameInput" class="fi-input" maxlength="80" placeholder="نام دسته‌بندی…">
            </label>
            <label class="fi-field fi-m-0">
              <span>اسلاگ آدرس (Slug)</span>
              <input type="text" id="editCatSlugInput" class="fi-input fi-dir-ltr" dir="ltr" maxlength="80" placeholder="مثلاً: seo-content">
            </label>
          </div>
          <label class="fi-switch-row">
            <span class="fi-switch-row-label">ثبت خودکار ریدایرکت ۳۰۱ در صورت تغییر آدرس مقالات این دسته‌بندی</span>
            <span class="fi-pill-switch">
              <input type="checkbox" id="editCatAutoRedir" value="1" checked>
              <span class="fi-pill-track" aria-hidden="true"></span>
            </span>
          </label>
          <div class="fi-form-actions">
            <button type="button" id="saveEditCatBtn" class="fi-btn fi-btn--primary fi-btn--sm">ذخیره تغییرات دسته‌بندی</button>
          </div>
        </div>

        <?php if (!$categories): ?>
          <div class="fi-empty">
            <b>هنوز دسته‌بندی ثبت نشده است</b>
          </div>
        <?php else: ?>
          <div class="fi-table-wrap">
            <table class="fi-table fi-zebra" id="taxCatsTable" data-fi-paginate="10">
              <thead>
                <tr>
                  <th>نام دسته‌بندی</th>
                  <th class="fi-col-140">اسلاگ آدرس</th>
                  <th class="fi-col-110">تعداد مقالات</th>
                  <th class="fi-col-110">وضعیت</th>
                  <th class="fi-col-160">عملیات</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($categories as $cat):
                  $cnt = (int)($catCounts[$cat] ?? 0);
                  $cSlug = $catSlugMap[$cat] ?? '';
                  $cSlugDisplay = $cSlug !== '' ? $cSlug : (function_exists('fi_blog_slugify_segment') ? fi_blog_slugify_segment($cat) : '');
                ?>
                  <tr data-cat-name="<?= $e(mb_strtolower($cat . ' ' . $cSlugDisplay)) ?>">
                    <td><div class="fi-cell-title"><?= $e($cat) ?></div></td>
                    <td class="fi-cell-muted fi-dir-ltr" dir="ltr"><?= $cSlugDisplay !== '' ? $e($cSlugDisplay) : '—' ?></td>
                    <td><?= $cnt ?> مقاله</td>
                    <td><span class="fi-badge <?= $cnt > 0 ? 'fi-badge--ok' : 'fi-badge--neutral' ?>"><?= $cnt > 0 ? 'فعال' : 'بدون مقاله' ?></span></td>
                    <td>
                      <div class="fi-row-actions">
                        <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-edit-cat="<?= $e($cat) ?>" data-edit-slug="<?= $e($cSlug) ?>"><?= fi_icon('edit-2', 14) ?><span>ویرایش</span></button>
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
                <button type="button" data-edit-tag="<?= $e($tg) ?>" aria-label="ویرایش برچسب" title="ویرایش برچسب">✎</button>
                <button type="button" data-del-tag="<?= $e($tg) ?>" aria-label="حذف برچسب" title="حذف برچسب">×</button>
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
            <strong>قالب HTML اختصاصی وبلاگ (پیشرفته)</strong>
            <span>آپلود یا بازنشانی قالب سفارشی لیست مقالات و صفحه تکی مقاله</span>
          </span>
          <span class="fi-set-advanced-chev" aria-hidden="true"><?= fi_icon('chevron-down', 15) ?></span>
        </summary>
        <div class="fi-card fi-stack-md">
          <div class="fi-grid-2">
            <form class="fi-subpanel" data-tpl-form="index">
              <div class="fi-flex-between fi-mb-sm">
                <b>قالب لیست مقالات (/<?= $e($bBase) ?>/)</b>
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
                <b>قالب تکی مقاله (/<?= $e($bBase) ?>/slug/)</b>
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

  // Posts table search, category, status filter + unified Designer Edition pagination
  let activeStatus = 'all', activeCat = '', curPage = 1, perPage = 10;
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
    const totalPages = Math.max(1, Math.ceil(matched.length / perPage));
    if (curPage > totalPages) curPage = totalPages;
    const start = (curPage - 1) * perPage, end = start + perPage;
    const visibleSet = new Set(matched.slice(start, end));
    rows.forEach((tr) => { tr.style.display = visibleSet.has(tr) ? '' : 'none'; });
    const pager = document.getElementById('blogPagination');
    if (pager && window.FastilieUX && typeof window.FastilieUX.renderPager === 'function') {
      window.FastilieUX.renderPager(pager, {
        page: curPage,
        perPage,
        total: matched.length,
        pageSizes: [10, 20, 50, 100],
        onPageChange: (p) => { curPage = p; filterTable(false); },
        onPerPageChange: (sz) => { perPage = sz; curPage = 1; filterTable(false); },
      });
    }
  };
  document.getElementById('blogSearch')?.addEventListener('input', () => filterTable(true));
  document.getElementById('blogCatFilter')?.addEventListener('change', (e) => { activeCat = e.target.value || ''; filterTable(true); });
  document.querySelectorAll('#blogStatusFilter .fi-pill').forEach((p) => {
    p.addEventListener('click', () => {
      activeStatus = p.dataset.st || 'all';
      document.querySelectorAll('#blogStatusFilter .fi-pill').forEach((x) => x.classList.toggle('active', x === p));
      filterTable(true);
  window.addEventListener('DOMContentLoaded', () => filterTable(false), { once: true });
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
    const tbl = document.getElementById('taxCatsTable');
    document.querySelectorAll('#taxCatsTable tbody tr').forEach((tr) => {
      const ok = !q || (tr.dataset.catName || '').includes(q);
      tr.dataset.fiFiltered = ok ? '1' : '0';
      if (!ok) tr.style.display = 'none';
      if (ok) vis++;
    });
    tbl?._fiPager?.refresh(true);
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

  // Live visual WYSIWYG editor handles formatting & Markdown directly inline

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

  // Live permalink preview & dynamic editor URL prefix
  const BLOG_HOST = <?= json_encode($siteHost, JSON_UNESCAPED_UNICODE) ?>;
  const BLOG_BASE = <?= json_encode($bBase, JSON_UNESCAPED_UNICODE) ?>;
  const BLOG_PMODE = <?= json_encode($curPMode, JSON_UNESCAPED_UNICODE) ?>;
  const CAT_SLUG_MAP = <?= json_encode($catSlugMap, JSON_UNESCAPED_UNICODE) ?>;

  const pSelect = document.getElementById('blogPermalinkSelect');
  const pPreview = document.getElementById('blogPermalinkPreview');
  const syncPermalinkPreview = () => {
    if (!pSelect || !pPreview) return;
    const m = pSelect.value || 'prefix';
    if (m === 'root') pPreview.textContent = 'نمونه آدرس: https://' + BLOG_HOST + '/sample-article/';
    else if (m === 'category') pPreview.textContent = 'نمونه آدرس: https://' + BLOG_HOST + '/' + BLOG_BASE + '/category-slug/sample-article/';
    else pPreview.textContent = 'نمونه آدرس: https://' + BLOG_HOST + '/' + BLOG_BASE + '/sample-article/';
  };
  pSelect?.addEventListener('change', syncPermalinkPreview);
  syncPermalinkPreview();

  const postCatSel = document.getElementById('postCategorySelect');
  const postUrlPrefixEl = document.getElementById('postUrlPrefix');
  const syncEditorUrlPrefix = () => {
    if (!postUrlPrefixEl) return;
    if (BLOG_PMODE === 'root') { postUrlPrefixEl.textContent = BLOG_HOST + '/'; return; }
    if (BLOG_PMODE === 'category') {
      const cat = (postCatSel?.value || '').trim();
      const cSlug = cat ? (CAT_SLUG_MAP[cat] || cat.replace(/[\s_]+/g, '-')) : '';
      postUrlPrefixEl.textContent = cSlug ? (BLOG_HOST + '/' + BLOG_BASE + '/' + cSlug + '/') : (BLOG_HOST + '/' + BLOG_BASE + '/');
      return;
    }
    postUrlPrefixEl.textContent = BLOG_HOST + '/' + BLOG_BASE + '/';
  };
  postCatSel?.addEventListener('change', syncEditorUrlPrefix);

  // Categories & Tags actions
  document.getElementById('settingsAddCatBtn')?.addEventListener('click', async () => {
    const inp = document.getElementById('settingsCatInput');
    const slugInp = document.getElementById('settingsCatSlugInput');
    const name = (inp?.value || '').trim();
    const slug = (slugInp?.value || '').trim();
    if (!name) return;
    try { await call({ action: 'save_category', name, slug }); show('دسته‌بندی اضافه شد.'); setTimeout(() => { location.href = 'admin.php?tab=settings#taxonomy'; }, 400); }
    catch (x) { show(x.message, true); }
  });

  const editCatBox = document.getElementById('taxEditCatBox');
  const editCatOldEl = document.getElementById('editCatOldName');
  const editCatNameEl = document.getElementById('editCatNameInput');
  const editCatSlugEl = document.getElementById('editCatSlugInput');
  const editCatTitleEl = document.getElementById('editCatBoxTitle');
  const editCatRedirEl = document.getElementById('editCatAutoRedir');
  document.querySelectorAll('[data-edit-cat]').forEach((b) => b.addEventListener('click', () => {
    const oldName = b.dataset.editCat || '';
    const oldSlug = b.dataset.editSlug || '';
    if (!editCatBox || !oldName) return;
    if (editCatOldEl) editCatOldEl.value = oldName;
    if (editCatNameEl) editCatNameEl.value = oldName;
    if (editCatSlugEl) editCatSlugEl.value = oldSlug;
    if (editCatTitleEl) editCatTitleEl.textContent = 'ویرایش دسته‌بندی «' + oldName + '»';
    editCatBox.classList.remove('fi-tab-hidden');
    editCatBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    editCatNameEl?.focus();
  }));
  document.getElementById('cancelEditCatBtn')?.addEventListener('click', () => {
    editCatBox?.classList.add('fi-tab-hidden');
  });
  document.getElementById('saveEditCatBtn')?.addEventListener('click', async () => {
    const old_name = (editCatOldEl?.value || '').trim();
    const new_name = (editCatNameEl?.value || '').trim();
    const slug = (editCatSlugEl?.value || '').trim();
    const auto_redirects = !!(editCatRedirEl && editCatRedirEl.checked);
    if (!old_name || !new_name) { show('نام دسته‌بندی نمی‌تواند خالی باشد.', true); return; }
    try {
      const res = await call({ action: 'rename_category', old_name, new_name, slug, auto_redirects });
      show(res.message || 'دسته‌بندی ویرایش شد.');
      setTimeout(() => { location.href = 'admin.php?tab=settings#taxonomy'; }, 550);
    } catch (x) { show(x.message, true); }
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
  document.querySelectorAll('[data-edit-tag]').forEach((b) => b.addEventListener('click', async () => {
    const old_name = b.dataset.editTag || '';
    if (!old_name) return;
    const new_name = window.FastilieUX?.prompt
      ? await window.FastilieUX.prompt('نام جدید برچسب را وارد کنید:', { title: 'ویرایش برچسب', defaultValue: old_name, confirmText: 'ذخیره' })
      : prompt('نام جدید برچسب:', old_name);
    const clean = (new_name || '').trim();
    if (!clean || clean === old_name) return;
    try {
      const res = await call({ action: 'rename_tag', old_name, new_name: clean });
      show(res.message || 'برچسب ویرایش شد.');
      setTimeout(() => { location.href = 'admin.php?tab=settings#taxonomy'; }, 400);
    } catch (x) { show(x.message, true); }
  }));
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
    const btn = document.getElementById('saveBlogSettingsBtn');
    const d = Object.fromEntries(new FormData(e.currentTarget).entries());
    d.auto_redirects = !!document.getElementById('blogAutoRedirects')?.checked;
    if (btn) btn.disabled = true;
    try {
      const res = await call({ action: 'save_settings', ...d });
      show(res.message || 'تنظیمات وبلاگ ذخیره شد.');
    } catch (x) {
      show(x.message, true);
    } finally {
      if (btn) btn.disabled = false;
    }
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
    if (bodyEl && typeof bodyEl._fiRtSync === 'function') bodyEl._fiRtSync(true);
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
      const postHref = res.post_url || (slug ? ('/' + BLOG_BASE + '/' + encodeURIComponent(slug) + '/') : '');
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
