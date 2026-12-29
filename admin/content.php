<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';
require_once __DIR__ . '/layout.php';
fi_start_session();
if (!fi_logged_in()) { header('Location: /admin/'); exit; }

$modOn = static fn(string $slug): bool => !function_exists('fi_module_enabled') || fi_module_enabled($slug, FASTILIE_ROOT);
$canContent = fi_admin_can('content');
$canSite = fi_admin_can('site');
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
  'subtitle' => 'مدیریت صفحات سایت، وبلاگ، مجموعه‌ها، رسانه و بنرها',
  'topbar_actions' => $canContent ? '<a class="fi-btn fi-btn--primary fi-btn--sm" href="/admin/visual-editor.php">' . fi_icon('palette', 15) . '<span>ویرایشگر بصری</span></a>' : '',
]);
?>
<div class="fi-page-wrap">
  <section class="fi-hub-grid" aria-label="بخش‌های محتوا">
    <?php if ($canBlog): ?>
      <a class="fi-hub-tile" href="/modules/blog/admin.php">
        <div class="fi-hub-tile-hd">
          <strong class="fi-hub-tile-title"><?= fi_icon('pen-tool', 16) ?><span>وبلاگ و مقالات</span></strong>
          <span class="fi-badge fi-badge--neutral"><?= $blogCount ?> مقاله</span>
        </div>
        <p class="fi-hub-tile-desc">نوشتن، ویرایش و انتشار مقالات سایت با سئوی اختصاصی.</p>
      </a>
    <?php endif; ?>

    <?php if ($canCols): ?>
      <a class="fi-hub-tile" href="/modules/collections/admin.php">
        <div class="fi-hub-tile-hd">
          <strong class="fi-hub-tile-title"><?= fi_icon('layers', 16) ?><span>مجموعه‌ها</span></strong>
          <span class="fi-badge fi-badge--neutral"><?= $colCount ?> مجموعه</span>
        </div>
        <p class="fi-hub-tile-desc">کیس‌استادی‌ها، نمونه‌کارها، اعضای تیم و نظرات مشتریان.</p>
      </a>
    <?php endif; ?>

    <?php if ($canMedia): ?>
      <a class="fi-hub-tile" href="/modules/media/admin.php">
        <div class="fi-hub-tile-hd">
          <strong class="fi-hub-tile-title"><?= fi_icon('image', 16) ?><span>کتابخانه رسانه</span></strong>
          <span class="fi-badge fi-badge--neutral"><?= $mediaCount ?> فایل</span>
        </div>
        <p class="fi-hub-tile-desc">آپلود گروهی، تبدیل خودکار WebP و مدیریت تصاویر سایت.</p>
      </a>
    <?php endif; ?>

    <?php if ($canCamp): ?>
      <a class="fi-hub-tile" href="/modules/campaigns/admin.php">
        <div class="fi-hub-tile-hd">
          <strong class="fi-hub-tile-title"><?= fi_icon('megaphone', 16) ?><span>بنرها و کمپین‌ها</span></strong>
          <span class="fi-badge fi-badge--neutral"><?= $campCount ?> مورد</span>
        </div>
        <p class="fi-hub-tile-desc">مدیریت اسلایدرها، نوارهای اطلاع‌رسانی و بنرهای تبلیغاتی.</p>
      </a>
    <?php endif; ?>
  </section>

  <?php if ($pages): ?>
    <section class="fi-card">
      <div class="fi-card-hd">
        <div>
          <h2 class="fi-card-title">صفحات سایت</h2>
          <p class="fi-card-sub">روی هر صفحه بزنید تا مستقیم متن‌ها و تصاویرش را در ویرایشگر بصری تغییر دهید.</p>
        </div>
        <?php if ($canSite): ?>
          <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/site.php?tab=pages">مدیریت برگه‌ها</a>
        <?php endif; ?>
      </div>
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
    </section>
  <?php endif; ?>
</div>
<?php fi_admin_shell_end(); ?>
