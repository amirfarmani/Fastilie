<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';
require_once __DIR__ . '/layout.php';
fi_start_session();
if (!fi_logged_in()) { header('Location: /admin/'); exit; }

$modOn = static fn(string $slug): bool => !function_exists('fi_module_enabled') || fi_module_enabled($slug, FASTILIE_ROOT);
$canContent = fi_admin_can('content');
$canSite = fi_admin_can('site');
$canShop = $modOn('shop') && (fi_admin_can('shop') || fi_admin_can('orders'));
$canBlog = $modOn('blog') && fi_admin_can('blog');
$canCols = $modOn('collections') && $canContent;
$canMedia = $modOn('media') && fi_admin_can('media');
$canCamp = $modOn('campaigns') && fi_admin_can('campaigns');

$blogCount = 0;
if ($canBlog) {
  $bData = json_decode((string)@file_get_contents(fi_module_data_dir('blog') . '/data.json'), true);
  if (is_array($bData['posts'] ?? null)) $blogCount = count($bData['posts']);
}
$colCount = 0;
if ($canCols && is_file(dirname(__DIR__) . '/modules/collections/collections-core.php')) {
  require_once dirname(__DIR__) . '/modules/collections/collections-core.php';
  $colCount = count(fi_collections_schemas_read(FASTILIE_ROOT));
}
$mediaCount = 0;
if ($canMedia && is_file(dirname(__DIR__) . '/modules/media/media-core.php')) {
  require_once dirname(__DIR__) . '/modules/media/media-core.php';
  $st = fi_media_storage_stats(FASTILIE_ROOT);
  $mediaCount = (int)($st['total_files'] ?? 0);
}
$campCount = 0;
if ($canCamp && is_file(dirname(__DIR__) . '/modules/campaigns/campaigns-core.php')) {
  require_once dirname(__DIR__) . '/modules/campaigns/campaigns-core.php';
  $campCount = count(fi_campaigns_list(null, false, null, FASTILIE_ROOT));
}

$pages = [];
if ($canContent || $canSite) {
  $pages = fi_pages_read(FASTILIE_ROOT)['pages'] ?? [];
  if (function_exists('fi_seo_discover_html_pages')) {
    $seen = [];
    foreach ($pages as $qp) { $seen[(string)($qp['url'] ?? '/')] = true; }
    foreach (fi_seo_discover_html_pages(FASTILIE_ROOT) as $hp) {
      $hu = (string)($hp['url'] ?? '/');
      if (!isset($seen[$hu])) {
        $pages[] = ['url' => $hu, 'title' => (string)($hp['title'] ?? '')];
        $seen[$hu] = true;
      }
    }
  }
  if (!$pages) $pages = [['url' => '/', 'title' => 'صفحه اصلی']];
}

$cleanPageTitle = static function (string $rawTitle, string $url): array {
  $t = trim($rawTitle);
  $isTemplate = ($t !== '' && (str_contains($t, '{{') || str_contains($t, '}}')));
  if ($t === '' || $isTemplate) {
    $fallback = $url === '/' ? 'صفحه اصلی' : trim($url, '/');
    return ['title' => $fallback, 'is_template' => $isTemplate];
  }
  return ['title' => $t, 'is_template' => false];
};

$editUrl = trim((string)($_GET['edit_page'] ?? ''));
$editPage = null;
if ($editUrl !== '') {
  foreach ($pages as $pg) {
    if ((string)($pg['url'] ?? '') === $editUrl) { $editPage = $pg; break; }
  }
  if (!$editPage && $editUrl === '__new__') {
    $editPage = ['url' => '/new-page', 'title' => '', 'description' => '', 'status' => 'published', 'in_header' => true, 'in_footer' => false, 'order' => count($pages) + 1];
  }
}

$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$siteHost = preg_replace('#^https?://#i', '', (string)($_SERVER['HTTP_HOST'] ?? 'fastilie.ir')) . '/';

if ($editPage !== null):
  $epTitle = $cleanPageTitle((string)($editPage['title'] ?? ''), (string)($editPage['url'] ?? '/'))['title'];
  $epSlug = trim((string)($editPage['url'] ?? ''), '/');
  $epDesc = (string)($editPage['description'] ?? '');
  $epStatus = (string)($editPage['status'] ?? 'published');
  $epOrder = (int)($editPage['order'] ?? 1);
  $epVisualUrl = '/admin/visual-editor.php?url=' . rawurlencode((string)($editPage['url'] ?? '/'));

  fi_admin_shell_start($editUrl === '__new__' ? 'افزودن برگه جدید' : 'ویرایش برگه سایت', 'pages', [
    'subtitle' => 'محتوای برگه، نشانی صفحه و تنظیمات نمایش در منوی سایت را ویرایش کنید.',
    'topbar_actions' => '<a class="fi-btn fi-btn--secondary fi-btn--sm" href="' . $e($epVisualUrl) . '">' . fi_icon('palette', 14) . '<span>ویرایشگر بصری</span></a>'
      . '<button type="button" class="fi-btn fi-btn--primary fi-btn--sm" id="fiSavePageMetaBtn"><span>ذخیره و انتشار برگه</span></button>',
  ]);
?>
<div class="fi-page-wrap fi-stack-md">
  <div class="fi-editor-grid">
    <div class="fi-card fi-stack-sm">
      <label class="fi-field">
        <span>عنوان برگه</span>
        <input type="text" class="fi-input" id="fiPageTitleInp" value="<?= $e($epTitle) ?>" placeholder="مثلاً: درباره ما">
      </label>
      <label class="fi-field">
        <span>نشانی صفحه</span>
        <div class="fi-url-prefix-wrap">
          <input type="text" class="fi-input" id="fiPageSlugInp" dir="ltr" value="<?= $e($epSlug) ?>" placeholder="about">
          <span class="fi-url-prefix"><?= $e($siteHost) ?></span>
        </div>
      </label>
      <label class="fi-field">
        <span>توضیح و محتوای متنی برگه</span>
        <textarea class="fi-textarea" id="fiPageBodyInp" rows="10" placeholder="متن اصلی برگه را اینجا بنویسید یا برای ویرایش زنده طراحی از «ویرایشگر بصری» استفاده کنید..."><?= $e($epDesc) ?></textarea>
      </label>
      <div class="fi-editor-foot">
        <span id="fiPageWordCount">۰ کلمه</span>
        <a href="/admin/content.php" class="fi-btn fi-btn--ghost fi-btn--sm">→ بازگشت به برگه‌های سایت</a>
      </div>
    </div>

    <aside class="fi-card fi-stack-sm" aria-label="تنظیمات برگه">
      <h2 class="fi-card-title">تنظیمات برگه</h2>
      <label class="fi-field">
        <span>وضعیت انتشار</span>
        <select class="fi-input" id="fiPageStatusSel">
          <option value="published" <?= $epStatus === 'published' ? 'selected' : '' ?>>منتشرشده</option>
          <option value="draft" <?= $epStatus === 'draft' ? 'selected' : '' ?>>پیش‌نویس</option>
        </select>
      </label>
      <div class="fi-stack-xs">
        <span class="fi-field-lbl">نمایش در منوی سایت</span>
        <label class="fi-toggle-row"><input type="checkbox" id="fiPageInHeader" <?= !empty($editPage['in_header']) ? 'checked' : '' ?>><span>نمایش در منوی بالای سایت</span></label>
        <label class="fi-toggle-row"><input type="checkbox" id="fiPageInFooter" <?= !empty($editPage['in_footer']) ? 'checked' : '' ?>><span>نمایش در فهرست پاورقی</span></label>
      </div>
      <label class="fi-field">
        <span>ترتیب نمایش</span>
        <input type="number" class="fi-input" id="fiPageOrderInp" min="1" value="<?= $epOrder ?>" dir="ltr">
      </label>
      <label class="fi-field">
        <span>توضیح کوتاه برای موتورهای جستجو</span>
        <textarea class="fi-textarea" id="fiPageSeoDesc" rows="3" placeholder="توضیح کوتاه نمایش‌داده‌شده در نتایج گوگل..."><?= $e($epDesc) ?></textarea>
      </label>
    </aside>
  </div>
</div>
<script nonce="<?= fi_csp_nonce() ?>">
(() => {
  const bodyEl = document.getElementById('fiPageBodyInp');
  const wcEl = document.getElementById('fiPageWordCount');
  const updateWc = () => {
    const words = (bodyEl?.value || '').trim().split(/\s+/).filter(Boolean).length;
    if (wcEl) wcEl.textContent = `${words} کلمه`;
  };
  updateWc();
  bodyEl?.addEventListener('input', updateWc);

  document.getElementById('fiSavePageMetaBtn')?.addEventListener('click', async () => {
    const slug = (document.getElementById('fiPageSlugInp')?.value || '').trim().replace(/^\/+/, '');
    const url = slug ? ('/' + slug) : '/';
    const title = (document.getElementById('fiPageTitleInp')?.value || '').trim() || 'برگه جدید';
    const desc = (document.getElementById('fiPageSeoDesc')?.value || '').trim();
    try {
      const r = await fetch('/api/seo.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.FASTILIE_CSRF || '' },
        body: JSON.stringify({ action: 'save_page_seo', page_url: url, meta: { title, description: desc } })
      });
      const j = await r.json();
      if (window.FastilieUX?.toast) window.FastilieUX.toast(j.ok ? 'اطلاعات برگه ذخیره شد' : (j.message || 'خطا در ذخیره برگه'), j.ok ? 'ok' : 'err');
    } catch (_) {}
  });
})();
</script>
<?php fi_admin_shell_end(); exit; endif; ?>

<?php
fi_admin_shell_start('برگه‌های سایت', 'pages', [
  'subtitle' => 'مدیریت برگه‌های ثابت مانند درباره ما، تماس با ما و صفحات اصلی سایت',
  'topbar_actions' => ($canSite ? '<a class="fi-btn fi-btn--primary fi-btn--sm" href="/admin/site.php?tab=pages">' . fi_icon('plus', 15) . '<span>افزودن برگه جدید</span></a>' : '')
    . ($canContent ? ' <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/visual-editor.php">' . fi_icon('palette', 15) . '<span>ویرایشگر بصری</span></a>' : ''),
]);
?>
<div class="fi-page-wrap fi-page--hub fi-stack-md">
  <?php if ($pages): ?>
    <section class="fi-card" aria-label="برگه‌های سایت">
      <div class="fi-toolbar fi-mb-14">
        <div class="fi-toolbar-group">
          <input type="search" id="fiPagesSearch" class="fi-search" placeholder="جستجوی نام برگه..." aria-label="جستجوی نام برگه">
          <select id="fiPagesStatusFilter" class="fi-input fi-select-sm" aria-label="فیلتر وضعیت برگه">
            <option value="">همه وضعیت‌ها</option>
            <option value="published">منتشرشده</option>
            <option value="template">الگوی خودکار</option>
          </select>
        </div>
        <span class="fi-muted-xs" id="fiPagesCountLbl">نمایش <?= count($pages) ?> برگه</span>
      </div>
      <div class="fi-table-wrap">
        <table class="fi-table fi-zebra" id="fiPagesTable" data-fi-paginate="10">
          <thead>
            <tr>
              <th>عنوان برگه</th>
              <th>نشانی</th>
              <th>وضعیت انتشار</th>
              <th class="fi-col-actions">عملیات</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($pages as $pg):
              $u = (string)($pg['url'] ?? '/');
              $meta = $cleanPageTitle((string)($pg['title'] ?? ''), $u);
              $stKey = $meta['is_template'] ? 'template' : 'published';
            ?>
              <tr data-page-title="<?= $e(mb_strtolower($meta['title'] . ' ' . $u, 'UTF-8')) ?>" data-page-status="<?= $stKey ?>">
                <td><strong><?= $e($meta['title']) ?></strong></td>
                <td dir="ltr" class="fi-page-url"><?= $e($u) ?></td>
                <td>
                  <span class="fi-badge <?= $meta['is_template'] ? 'fi-badge--warn' : 'fi-badge--ok' ?>"><?= $meta['is_template'] ? 'الگوی خودکار' : 'منتشرشده' ?></span>
                </td>
                <td>
                  <div class="fi-row-actions">
                    <a class="fi-btn fi-btn--ghost fi-btn--sm" href="<?= $e($u) ?>" target="_blank" rel="noopener">مشاهده</a>
                    <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/content.php?edit_page=<?= rawurlencode($u) ?>">ویرایش</a>
                    <a class="fi-btn fi-btn--ghost fi-btn--sm" href="/admin/visual-editor.php?url=<?= rawurlencode($u) ?>">ویرایش بصری</a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php endif; ?>

</div>
<script nonce="<?= fi_csp_nonce() ?>">
(() => {
  const qEl = document.getElementById('fiPagesSearch');
  const stEl = document.getElementById('fiPagesStatusFilter');
  const cntEl = document.getElementById('fiPagesCountLbl');
  const rows = Array.from(document.querySelectorAll('#fiPagesTable tbody tr'));
  const apply = () => {
    const q = (qEl?.value || '').trim().toLowerCase();
    const st = stEl?.value || '';
    let shown = 0;
    rows.forEach((tr) => {
      const okQ = !q || (tr.dataset.pageTitle || '').includes(q);
      const okS = !st || tr.dataset.pageStatus === st;
      tr.hidden = !(okQ && okS);
      if (okQ && okS) shown++;
    });
    if (cntEl) cntEl.textContent = `نمایش ${shown} برگه`;
  };
  qEl?.addEventListener('input', apply);
  stEl?.addEventListener('change', apply);
})();
</script>
<?php fi_admin_shell_end(); ?>
