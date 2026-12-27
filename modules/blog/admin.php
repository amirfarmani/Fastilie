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
$initialTab = ($editing || $isNew) ? 'editor' : ($reqTab === 'settings' ? 'settings' : 'posts');
$publishedCount = count(array_filter($posts, fn($p) => ($p['status'] ?? '') === 'published'));
$draftCount = count($posts) - $publishedCount;
$canEditBlogSettings = !function_exists('fi_admin_can') || fi_admin_can('site');
$categories = array_values(array_unique(array_filter(array_merge(array_map('strval', (array)($data['categories'] ?? [])), array_map(static fn($p) => trim((string)($p['category'] ?? '')), $posts)))));

require_once dirname(__DIR__, 2) . '/admin/layout.php';
fi_admin_shell_start('مدیریت وبلاگ و مقالات', 'blog', [
  'subtitle' => 'نوشتن و انتشار مقالات وبلاگ با خروجی استاتیک سریع',
]);
?>
<main>
  <div id="notice" class="fi-notice" role="status" aria-live="polite"></div>

  <div class="fi-tabs" id="blogTabBar" role="tablist">
    <button type="button" class="fi-tab <?= $initialTab === 'posts' ? 'active' : '' ?>" data-btab="posts">
      <?= fi_icon('file-text', 15) ?><span>مقالات</span> <span class="fi-badge fi-badge--neutral"><?= count($posts) ?></span>
    </button>
    <button type="button" class="fi-tab <?= $initialTab === 'editor' ? 'active' : '' ?>" data-btab="editor">
      <?= fi_icon('pen-tool', 15) ?><span><?= $editing ? 'ویرایش مقاله' : 'نوشتن مقاله جدید' ?></span>
    </button>
    <?php if ($canEditBlogSettings): ?>
    <button type="button" class="fi-tab <?= $initialTab === 'settings' ? 'active' : '' ?>" data-btab="settings">
      <?= fi_icon('settings', 15) ?><span>تنظیمات و دسته‌بندی</span>
      <?php if ($idxTpl['source'] !== 'default' || $postTpl['source'] !== 'default'): ?><span class="fi-badge fi-badge--ok">قالب متصل</span><?php endif; ?>
    </button>
    <?php endif; ?>
  </div>

  <!-- TAB 1: Articles Zebra Table -->
  <section class="fi-card <?= $initialTab === 'posts' ? '' : 'fi-tab-hidden' ?>" id="tab-posts">
    <div class="fi-toolbar">
      <div class="fi-toolbar-group">
        <input type="search" id="blogSearch" class="fi-search" placeholder="جست‌وجو در عنوان یا نشانی مقاله…">
        <select id="blogCatFilter" class="fi-input" aria-label="فیلتر دسته‌بندی" style="max-width:170px"><option value="">همه دسته‌ها</option><?php foreach ($categories as $cat): ?><option value="<?= $e($cat) ?>"><?= $e($cat) ?></option><?php endforeach; ?></select>
        <div class="fi-filter-pills" id="blogStatusFilter">
          <button type="button" class="fi-pill active" data-st="all">همه (<?= count($posts) ?>)</button>
          <button type="button" class="fi-pill" data-st="published">منتشرشده (<?= $publishedCount ?>)</button>
          <button type="button" class="fi-pill" data-st="draft">پیش‌نویس (<?= $draftCount ?>)</button>
        </div>
      </div>
      <button type="button" class="fi-btn fi-btn--primary" id="newPostBtn"><?= fi_icon('plus', 15) ?><span>مقاله جدید</span></button>
    </div>

    <?php if (!$posts): ?>
      <div class="fi-empty">
        <b>هنوز مقاله‌ای منتشر نکرده‌اید</b>
        <p>اولین مقاله وبلاگ خود را بنویسید تا به‌صورت خودکار در مسیر <code>/blog/</code> منتشر شود.</p>
        <button type="button" class="fi-btn fi-btn--primary" id="emptyNewPostBtn">شروع نوشتن اولین مقاله</button>
      </div>
    <?php else: ?>
      <div class="fi-table-wrap">
        <table class="fi-table fi-zebra" id="blogPostsTable">
          <thead>
            <tr>
              <th style="width:60px">تصویر</th>
              <th>عنوان و نشانی مقاله</th>
              <th style="width:130px">دسته‌بندی</th>
              <th style="width:110px">وضعیت</th>
              <th style="width:140px">آخرین تغییر</th>
              <th style="width:235px">عملیات</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($posts as $p):
              $st = ($p['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
              $slug = (string)($p['slug'] ?? '');
              $cover = (string)($p['cover'] ?? '');
            ?>
              <tr data-status="<?= $e($st) ?>" data-cat="<?= $e((string)($p['category'] ?? '')) ?>" data-search="<?= $e(mb_strtolower(($p['title'] ?? '') . ' ' . $slug . ' ' . ($p['category'] ?? ''))) ?>">
                <td>
                  <?php if ($cover !== ''): ?>
                    <img class="fi-table-thumb" src="<?= $e($cover) ?>" alt="" loading="lazy">
                  <?php else: ?>
                    <div class="fi-table-thumb-empty"><?= function_exists('fi_icon') ? fi_icon('pen-tool', 16) : '' ?></div>
                  <?php endif; ?>
                </td>
                <td>
                  <div style="font-weight:800;margin-bottom:3px"><?= $e($p['title'] ?? 'بدون عنوان') ?></div>
                  <div style="font-size:11px;color:var(--fi-muted)" dir="ltr">/blog/<?= $e($slug) ?>/</div>
                </td>
                <td><?= !empty($p['category']) ? '<span class="fi-badge fi-badge--neutral">' . $e($p['category']) . '</span>' : '<span style="color:var(--fi-muted);font-size:12px">—</span>' ?></td>
                <td>
                  <span class="fi-badge <?= $st === 'published' ? 'fi-badge--ok' : 'fi-badge--warn' ?>">
                    <?= $st === 'published' ? 'منتشرشده' : 'پیش‌نویس' ?>
                  </span>
                </td>
                <td style="font-size:12px;color:var(--fi-muted)"><?= $e($fmtDate($p['updated_at'] ?? $p['created_at'] ?? null)) ?></td>
                <td>
                  <div class="fi-row-actions">
                    <?php if ($st === 'published'): ?>
                      <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/blog/<?= $e(rawurlencode($slug)) ?>/" target="_blank" rel="noopener"><?= fi_icon('external-link', 14) ?><span>مشاهده</span></a>
                    <?php endif; ?>
                    <a class="fi-btn fi-btn--secondary fi-btn--sm" href="?edit=<?= $e($p['id'] ?? '') ?>"><?= fi_icon('edit-3', 14) ?><span>ویرایش</span></a>
                    <button type="button" class="fi-btn fi-btn--danger fi-btn--sm" data-delete="<?= $e($p['id'] ?? '') ?>"><?= fi_icon('trash', 14) ?><span>حذف</span></button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="fi-toolbar" id="blogPagination" style="margin-top:14px;margin-bottom:0" hidden>
        <span class="fi-help" id="blogPageInfo"></span>
        <div class="fi-row-actions">
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="blogPrevPage">قبلی</button>
          <div id="blogPageNums" class="fi-row-actions"></div>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="blogNextPage">بعدی</button>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <!-- TAB 2: Two-Column Distraction-Free CMS Editor -->
  <section class="<?= $initialTab === 'editor' ? '' : 'fi-tab-hidden' ?>" id="tab-editor">
    <form id="postForm">
      <input type="hidden" name="id" value="<?= $e($editing['id'] ?? '') ?>">
      <div class="fi-editor-layout">
        <div class="fi-card">
          <div class="fi-card-hd">
            <div>
              <h2 class="fi-card-title"><?= $editing ? 'ویرایش مقاله' : 'نوشتن مقاله جدید' ?></h2>
              <p class="fi-card-sub">متن مقاله به‌صورت امن ذخیره می‌شود و بدون نیاز به کدنویسی در قالب وبلاگ نمایش داده می‌شود.</p>
            </div>
            <?php if ($editing): ?><a href="admin.php?new=1" class="fi-btn fi-btn--secondary fi-btn--sm">+ مقاله جدید</a><?php endif; ?>
          </div>

          <label class="fi-field">
            <span>عنوان مقاله</span>
            <input name="title" class="fi-input" maxlength="180" required value="<?= $e($editing['title'] ?? '') ?>" placeholder="مثلاً راهنمای جامع طراحی سایت سریع">
          </label>

          <label class="fi-field">
            <span>خلاصه مقاله (نمایش در کارت‌های صفحه وبلاگ)</span>
            <textarea name="excerpt" class="fi-textarea" rows="2" style="min-height:72px" maxlength="500" placeholder="توضیح کوتاه ۱ تا ۲ خطی درباره موضوع مقاله…"><?= $e($editing['excerpt'] ?? '') ?></textarea>
          </label>

          <label class="fi-field">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap">
              <span><?= $isHtmlPost ? 'متن کامل مقاله (HTML)' : 'متن کامل مقاله' ?></span>
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="blogPreviewToggleBtn"><?= fi_icon('eye', 14) ?><span>پیش‌نمایش زنده</span></button>
            </div>
            <textarea id="blogBodyInput" name="<?= $isHtmlPost ? 'content' : 'body' ?>" class="fi-textarea"<?= $isHtmlPost ? '' : ' data-fi-richtext' ?> rows="12" maxlength="200000" placeholder="متن مقاله را بنویسید یا کد HTML/متن آماده را پیست کنید…"><?= $e($isHtmlPost ? ($editing['content'] ?? '') : ($editing['body'] ?? '')) ?></textarea>
          </label>
          <div id="blogLivePreviewBox" hidden style="margin-top:10px;border:1px solid var(--fi-border);border-radius:10px;overflow:hidden;background:var(--fi-surface-alt)">
            <div style="padding:8px 12px;border-bottom:1px solid var(--fi-border);font-size:12px;font-weight:700;color:var(--fi-muted)">پیش‌نمایش زنده امن مقاله (بدون اجرای اسکریپت)</div>
            <iframe id="blogPreviewFrame" sandbox="allow-same-origin" title="پیش‌نمایش زنده مقاله" style="width:100%;height:300px;border:0;background:var(--fi-surface);display:block"></iframe>
          </div>
        </div>

        <aside class="fi-card">
          <div class="fi-card-hd">
            <h2 class="fi-card-title">تنظیمات انتشار</h2>
          </div>

          <label class="fi-field">
            <span>وضعیت انتشار</span>
            <select name="status">
              <option value="draft" <?= ($editing['status'] ?? 'draft') === 'draft' ? 'selected' : '' ?>>پیش‌نویس</option>
              <option value="published" <?= ($editing['status'] ?? 'draft') === 'published' ? 'selected' : '' ?>>منتشرشده</option>
            </select>
          </label>

          <label class="fi-field">
            <span>دسته‌بندی مقاله</span>
            <div style="display:flex;gap:6px;align-items:center">
              <select name="category" id="postCategorySelect" style="flex:1">
                <option value="">بدون دسته‌بندی</option>
                <?php foreach ($categories as $cat): ?>
                  <option value="<?= $e($cat) ?>" <?= ($editing['category'] ?? '') === $cat ? 'selected' : '' ?>><?= $e($cat) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="addBlogCatBtn" title="افزودن دسته جدید"><?= fi_icon('plus', 14) ?></button></div><div id="newBlogCatRow" style="display:none;gap:6px;margin-top:6px"><input type="text" id="newBlogCatInput" class="fi-input" placeholder="نام دسته جدید..." maxlength="80"><button type="button" class="fi-btn fi-btn--primary fi-btn--sm" id="saveBlogCatBtn">افزودن</button>
            </div>
          </label>
          <label class="fi-field">
            <span>نشانی انگلیسی (Slug)</span>
            <input name="slug" id="postSlugInput" class="fi-input" dir="auto" maxlength="180" required value="<?= $e($editing['slug'] ?? '') ?>" placeholder="آموزش-سئو-یا-getting-started">
            <span class="fi-help" dir="ltr" id="postUrlPreview">/blog/<?= $e($editing['slug'] ?? 'your-slug') ?>/</span>
          </label>

          <label class="fi-field">
            <span>تصویر شاخص</span>
            <input name="cover" id="postCoverInput" type="text" class="fi-input" dir="ltr" data-fi-media-picker value="<?= $e($editing['cover'] ?? '') ?>" placeholder="/uploads/media/...">
          </label>
          <div id="postCoverPreview" style="margin-bottom:14px;<?= empty($editing['cover']) ? 'display:none' : '' ?>">
            <img src="<?= $e($editing['cover'] ?? '') ?>" alt="" style="width:100%;max-height:150px;object-fit:cover;border-radius:10px;border:1px solid var(--fi-border)">
          </div>

          <details style="margin:10px 0 14px;padding:10px 12px;border:1px solid var(--fi-border);border-radius:10px;background:var(--fi-surface-alt)">
            <summary style="cursor:pointer;font-weight:700;font-size:12.5px">تنظیمات سئوی اختصاصی این مقاله (اختیاری)</summary>
            <div style="margin-top:10px;display:grid;gap:8px">
              <label class="fi-field" style="margin:0">
                <span>عنوان سئو (Meta Title)</span>
                <input name="meta_title" class="fi-input" maxlength="180" value="<?= $e($editing['meta_title'] ?? '') ?>" placeholder="در صورت خالی بودن از عنوان مقاله استفاده می‌شود">
              </label>
              <label class="fi-field" style="margin:0">
                <span>توضیحات متا (Meta Description)</span>
                <textarea name="meta_description" class="fi-textarea" rows="2" style="min-height:64px" maxlength="360" placeholder="توضیح کوتاه برای نمایش در نتایج گوگل…"><?= $e($editing['meta_description'] ?? '') ?></textarea>
              </label>
            </div>
          </details>

          <div style="display:flex;gap:8px">
            <button type="submit" class="fi-btn fi-btn--primary" style="flex:1">ذخیره مقاله</button>
            <a class="fi-btn fi-btn--secondary" href="admin.php">انصراف</a>
          </div>
        </aside>
      </div>
    </form>
  </section>

  <!-- TAB 3: Settings & Custom HTML Templates (Tucked away cleanly) -->
  <section class="<?= $initialTab === 'settings' ? '' : 'fi-tab-hidden' ?>" id="tab-settings">
    <div class="fi-card">
      <div class="fi-card-hd">
        <div>
          <h2 class="fi-card-title">تنظیمات پایه وبلاگ</h2>
          <p class="fi-card-sub">عنوان و توضیحات سئو صفحه اصلی وبلاگ (<code>/blog/</code>).</p>
        </div>
      </div>
      <form id="settingsForm">
        <div class="fi-grid-2">
          <label class="fi-field"><span>عنوان وبلاگ</span><input name="title" class="fi-input" maxlength="160" value="<?= $e($data['title'] ?? 'وبلاگ') ?>"></label>
          <label class="fi-field"><span>توضیحات وبلاگ</span><input name="description" class="fi-input" maxlength="500" value="<?= $e($data['description'] ?? 'آخرین نوشته‌ها و مطالب') ?>"></label>
        </div>
        <button class="fi-btn fi-btn--primary" type="submit">ذخیره تنظیمات</button>
      </form>
    </div>

    <div class="fi-card">
      <div class="fi-card-hd">
        <div><h2 class="fi-card-title">مدیریت دسته‌بندی‌ها</h2><p class="fi-card-sub">ساخت یا حذف دسته‌بندی مقالات وبلاگ.</p></div>
      </div>
      <div style="display:flex;gap:8px;max-width:420px;margin-bottom:12px">
        <input type="text" id="settingsCatInput" class="fi-input" placeholder="نام دسته‌بندی جدید…">
        <button type="button" id="settingsAddCatBtn" class="fi-btn fi-btn--primary fi-btn--sm"><?= fi_icon('plus', 14) ?><span>افزودن</span></button>
      </div>
      <div id="blogCatList" style="display:flex;flex-wrap:wrap;gap:8px">
        <?php if (!$categories): ?><span style="color:var(--fi-muted);font-size:12.5px">هنوز دسته‌بندی ثبت نشده است.</span><?php endif; ?>
        <?php foreach ($categories as $cat): ?>
          <span class="fi-badge fi-badge--neutral" style="display:inline-flex;align-items:center;gap:6px;padding:5px 10px">
            <span><?= $e($cat) ?></span>
            <button type="button" class="blog-del-cat" data-del-cat="<?= $e($cat) ?>" title="حذف دسته" style="background:none;border:0;color:var(--fi-danger);cursor:pointer;padding:0;line-height:1;display:inline-flex"><?= fi_icon('trash', 13) ?></button>
          </span>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="fi-card">
      <details>
        <summary style="cursor:pointer;font-weight:800;font-size:14px">تنظیمات پیشرفته طراح: قالب HTML اختصاصی وبلاگ (اختیاری)</summary>
        <p class="fi-card-sub" style="margin:8px 0 12px">اگر قالب سایت شما از قبل سالم کار می‌کند نیازی به این بخش نیست. برای ساخت قالب با هوش مصنوعی از <a href="/admin/site.php?tab=integration">مرکز طراح و پرامپت AI</a> استفاده کنید.</p>
      <div class="fi-grid-2">
        <form class="fi-card" style="margin:0;background:var(--fi-surface-alt)" data-tpl-form="index">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
            <b>قالب لیست مقالات (/blog/)</b>
            <span class="fi-badge <?= $idxTpl['source'] !== 'default' ? 'fi-badge--ok' : 'fi-badge--neutral' ?>"><?= $e($idxTpl['label']) ?></span>
          </div>
          <input type="file" name="template_file" accept=".html,.htm" required class="fi-input" style="margin-bottom:10px">
          <div class="fi-up-slot tpl-progress"></div>
          <div style="display:flex;gap:8px;margin-top:10px">
            <button class="fi-btn fi-btn--primary fi-btn--sm" type="submit">آپلود و اعمال</button>
            <?php if ($hasCustomIndex): ?><button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-reset-tpl="index">بازگشت به پیش‌فرض</button><?php endif; ?>
          </div>
        </form>

        <form class="fi-card" style="margin:0;background:var(--fi-surface-alt)" data-tpl-form="post">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
            <b>قالب تکی مقاله (/blog/slug/)</b>
            <span class="fi-badge <?= $postTpl['source'] !== 'default' ? 'fi-badge--ok' : 'fi-badge--neutral' ?>"><?= $e($postTpl['label']) ?></span>
          </div>
          <input type="file" name="template_file" accept=".html,.htm" required class="fi-input" style="margin-bottom:10px">
          <div class="fi-up-slot tpl-progress"></div>
          <div style="display:flex;gap:8px;margin-top:10px">
            <button class="fi-btn fi-btn--primary fi-btn--sm" type="submit">آپلود و اعمال</button>
            <?php if ($hasCustomPost): ?><button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-reset-tpl="post">بازگشت به پیش‌فرض</button><?php endif; ?>
          </div>
        </form>
      </div>
      </details>
    </div>
  </section>
</main>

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

  // Tabs
  const tabs = ['posts', 'editor', 'settings'];
  const switchTab = (name) => {
    tabs.forEach((t) => {
      const el = document.getElementById('tab-' + t);
      if (el) el.classList.toggle('fi-tab-hidden', t !== name);
    });
    document.querySelectorAll('#blogTabBar .fi-tab').forEach((b) => b.classList.toggle('active', b.dataset.btab === name));
  };
  document.querySelectorAll('#blogTabBar .fi-tab').forEach((b) => b.addEventListener('click', () => switchTab(b.dataset.btab)));
  document.getElementById('newPostBtn')?.addEventListener('click', () => switchTab('editor'));
  document.getElementById('emptyNewPostBtn')?.addEventListener('click', () => switchTab('editor'));

  // Table search, category, status filter + 20/page pagination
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
        nums.innerHTML = '';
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
  document.getElementById('settingsAddCatBtn')?.addEventListener('click', async () => { const inp = document.getElementById('settingsCatInput'); const name = (inp?.value || '').trim(); if (!name) return; try { await call({ action: 'save_category', name }); show('دسته‌بندی اضافه شد.'); setTimeout(() => { location.href = 'admin.php?tab=settings'; }, 400); } catch (x) { show(x.message, true); } });
  document.querySelectorAll('[data-del-cat]').forEach((b) => b.addEventListener('click', async () => { const name = b.dataset.delCat || ''; if (!name || !(await FastilieUX.confirm('حذف دسته‌بندی «' + name + '»؟ مقالات آن بدون دسته‌بندی می‌شوند.'))) return; try { await call({ action: 'delete_category', name }); show('دسته‌بندی حذف شد.'); setTimeout(() => { location.href = 'admin.php?tab=settings'; }, 400); } catch (x) { show(x.message, true); } }));
  document.getElementById('addBlogCatBtn')?.addEventListener('click', () => {
    const row = document.getElementById('newBlogCatRow');
    if (!row) return;
    row.style.display = row.style.display === 'flex' ? 'none' : 'flex';
    if (row.style.display === 'flex') document.getElementById('newBlogCatInput')?.focus();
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
      const row = document.getElementById('newBlogCatRow'); if (row) row.style.display = 'none';
      show('دسته‌بندی جدید اضافه شد.');
    } catch (x) { show(x.message, true); }
  });
  filterTable(true);

  // Live sandboxed post preview (works with rich text & AI-pasted HTML)
  const pvBtn = document.getElementById('blogPreviewToggleBtn');
  const pvBox = document.getElementById('blogLivePreviewBox');
  const pvFrame = document.getElementById('blogPreviewFrame');
  const bodyEl = document.getElementById('blogBodyInput');
  const renderPostPreview = () => {
    if (!pvFrame || !pvBox || pvBox.hidden) return;
    const raw = (bodyEl?.value || '').trim();
    const isHtml = /<(?:p|div|h[1-6]|ul|ol|section|article|table|img)/i.test(raw);
    const bodyHtml = isHtml ? raw : raw.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\n/g, '<br>');
    pvFrame.srcdoc = '<!doctype html><html lang="fa" dir="rtl"><body style="font-family:Vazirmatn,Tahoma,sans-serif;padding:18px;line-height:1.9;color:#1e293b;margin:0">' + (bodyHtml || '<p style="color:#94a3b8">هنوز متنی وارد نشده است.</p>') + '</body></html>';
  };
  pvBtn?.addEventListener('click', () => {
    if (!pvBox) return;
    pvBox.hidden = !pvBox.hidden;
    renderPostPreview();
  });
  bodyEl?.addEventListener('input', () => { if (pvBox && !pvBox.hidden) renderPostPreview(); });

  // Live slug & cover preview
  document.getElementById('postSlugInput')?.addEventListener('input', (e) => {
    document.getElementById('postUrlPreview').textContent = '/blog/' + (e.target.value || 'your-slug') + '/';
  });
  document.getElementById('postCoverInput')?.addEventListener('change', (e) => {
    const wrap = document.getElementById('postCoverPreview');
    const v = e.target.value.trim();
    wrap.style.display = v ? '' : 'none';
    if (v) wrap.querySelector('img').src = v;
  });

  const errMap = {
    blog_path_exists: 'پوشه /blog از قبل وجود دارد و متعلق به Fastilie نیست؛ برای جلوگیری از حذف فایل‌های شما، انتشار متوقف شد.',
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

  document.getElementById('settingsForm').addEventListener('submit', async (e) => {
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

  document.getElementById('postForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const d = Object.fromEntries(new FormData(e.currentTarget).entries());
    try {
      const res = await call({ action: 'save_post', ...d });
      const slug = (res.post?.slug || d.slug || '').trim();
      const postHref = slug ? ('../../blog/' + encodeURIComponent(slug) + '/') : '';
      const opts = (postHref && d.status === 'published') ? { action: { label: 'مشاهده مقاله ↗', href: postHref, external: true } } : {};
      show(d.status === 'published' ? 'مقاله منتشر شد.' : 'مقاله به‌عنوان پیش‌نویس ذخیره شد.', false, opts);
      setTimeout(() => { location.href = 'admin.php'; }, 1400);
    } catch (x) { show(x.message, true); }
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
