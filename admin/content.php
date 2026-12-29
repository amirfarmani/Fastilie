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

$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

fi_admin_shell_start('محتوا و صفحات', 'content', [
  'subtitle' => 'مدیریت صفحات سایت، وبلاگ، مجموعه‌ها، رسانه، بنرها و همگام‌سازی هوش مصنوعی',
  'topbar_actions' => $canContent ? '<a class="fi-btn fi-btn--primary fi-btn--sm" href="/admin/visual-editor.php">' . fi_icon('palette', 15) . '<span>ویرایشگر بصری</span></a>' : '',
]);
?>
<div class="fi-page-wrap fi-page--hub fi-stack-md">
  <div class="fi-set-grid">
    <section class="fi-set-group" aria-label="انتشار و رسانه">
      <div class="fi-set-group-hd">
        <h2 class="fi-set-group-title">انتشار و رسانه</h2>
        <span class="fi-set-group-sub">مقالات، مجموعه‌ها و تصاویر</span>
      </div>
      <div class="fi-set-list">
        <?php if ($canBlog): ?>
          <a class="fi-set-row" href="/modules/blog/admin.php">
            <span class="fi-set-ico" aria-hidden="true"><?= fi_icon('pen-tool', 16) ?></span>
            <span class="fi-set-meta"><strong>وبلاگ و مقالات</strong><span>نوشتن، ویرایش و انتشار مقالات سایت با سئوی اختصاصی</span></span>
            <span class="fi-set-trail"><span class="fi-badge fi-badge--neutral"><?= $blogCount ?> مقاله</span><span class="fi-set-arrow" aria-hidden="true">←</span></span>
          </a>
        <?php endif; ?>
        <?php if ($canCols): ?>
          <a class="fi-set-row" href="/modules/collections/admin.php">
            <span class="fi-set-ico" aria-hidden="true"><?= fi_icon('layers', 16) ?></span>
            <span class="fi-set-meta"><strong>مجموعه‌ها</strong><span>کیس‌استادی‌ها، نمونه‌کارها، اعضای تیم و نظرات مشتریان</span></span>
            <span class="fi-set-trail"><span class="fi-badge fi-badge--neutral"><?= $colCount ?> مجموعه</span><span class="fi-set-arrow" aria-hidden="true">←</span></span>
          </a>
        <?php endif; ?>
        <?php if ($canMedia): ?>
          <a class="fi-set-row" href="/modules/media/admin.php">
            <span class="fi-set-ico" aria-hidden="true"><?= fi_icon('image', 16) ?></span>
            <span class="fi-set-meta"><strong>کتابخانه رسانه</strong><span>آپلود گروهی، تبدیل خودکار WebP و مدیریت تصاویر سایت</span></span>
            <span class="fi-set-trail"><span class="fi-badge fi-badge--neutral"><?= $mediaCount ?> فایل</span><span class="fi-set-arrow" aria-hidden="true">←</span></span>
          </a>
        <?php endif; ?>
      </div>
    </section>

    <section class="fi-set-group" aria-label="بازاریابی و هوش مصنوعی">
      <div class="fi-set-group-hd">
        <h2 class="fi-set-group-title">بازاریابی و هوش مصنوعی</h2>
        <span class="fi-set-group-sub">کمپین‌ها و ویرایش هوشمند</span>
      </div>
      <div class="fi-set-list">
        <?php if ($canCamp): ?>
          <a class="fi-set-row" href="/modules/campaigns/admin.php">
            <span class="fi-set-ico" aria-hidden="true"><?= fi_icon('megaphone', 16) ?></span>
            <span class="fi-set-meta"><strong>بنرها و کمپین‌ها</strong><span>مدیریت اسلایدرها، نوارهای اطلاع‌رسانی و بنرهای تبلیغاتی</span></span>
            <span class="fi-set-trail"><span class="fi-badge fi-badge--neutral"><?= $campCount ?> مورد</span><span class="fi-set-arrow" aria-hidden="true">←</span></span>
          </a>
        <?php endif; ?>
        <?php if ($canContent || $canShop): ?>
          <a class="fi-set-row" href="/admin/ai-sync.php">
            <span class="fi-set-ico" aria-hidden="true"><?= fi_icon('sparkles', 16) ?></span>
            <span class="fi-set-meta"><strong>همگام‌سازی محتوا با هوش مصنوعی</strong><span>دریافت بسته محتوای سایت یا فروشگاه، ویرایش با AI و بازگشت امن با بکاپ</span></span>
            <span class="fi-set-trail"><span class="fi-badge fi-badge--ok">هوش مصنوعی</span><span class="fi-set-arrow" aria-hidden="true">←</span></span>
          </a>
        <?php endif; ?>
      </div>
    </section>
  </div>

  <?php if ($pages): ?>
    <section class="fi-set-group" aria-label="صفحات سایت">
      <div class="fi-set-group-hd">
        <h2 class="fi-set-group-title">صفحات سایت</h2>
        <span class="fi-set-group-sub">
          <?php if ($canSite): ?>
            <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/site.php?tab=pages">مدیریت برگه‌ها</a>
          <?php else: ?>
            ویرایش مستقیم متن‌ها و تصاویر هر صفحه در ویرایشگر بصری
          <?php endif; ?>
        </span>
      </div>
      <div class="fi-card">
        <div class="fi-table-wrap">
          <table class="fi-table fi-zebra">
            <thead>
              <tr>
                <th>عنوان صفحه</th>
                <th>نشانی</th>
                <th class="fi-col-actions">عملیات</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($pages as $pg):
                $u = (string)($pg['url'] ?? '/');
                $meta = $cleanPageTitle((string)($pg['title'] ?? ''), $u);
              ?>
                <tr>
                  <td>
                    <strong><?= $e($meta['title']) ?></strong>
                    <?php if ($meta['is_template']): ?><span class="fi-badge fi-badge--neutral">قالب داینامیک</span><?php endif; ?>
                  </td>
                  <td dir="ltr" class="fi-page-url"><?= $e($u) ?></td>
                  <td>
                    <div class="fi-row-actions">
                      <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/visual-editor.php?url=<?= rawurlencode($u) ?>">ویرایش بصری</a>
                      <a class="fi-btn fi-btn--ghost fi-btn--sm" href="<?= $e($u) ?>" target="_blank" rel="noopener">مشاهده ↗</a>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  <?php endif; ?>
</div>
<?php fi_admin_shell_end(); ?>
