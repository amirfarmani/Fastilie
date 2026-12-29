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

$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

fi_admin_shell_start('محتوا و صفحات', 'content', [
  'subtitle' => 'یک مرکز یکپارچه برای ویرایش صفحات، وبلاگ، مجموعه‌های ساختاریافته و کتابخانه رسانه',
  'topbar_actions' => $canContent ? '<a class="fi-btn fi-btn--primary fi-btn--sm" href="/admin/visual-editor.php">' . fi_icon('palette', 15) . '<span>ویرایشگر بصری</span></a>' : '',
]);
?>
<main class="fi-page-wrap">
  <section style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:14px;margin-bottom:20px" aria-label="بخش‌های محتوا">
    <?php if ($canBlog): ?>
      <a class="fi-card" href="/modules/blog/admin.php" style="text-decoration:none;color:inherit;display:flex;flex-direction:column;justify-content:space-between;gap:10px">
        <div style="display:flex;align-items:center;justify-content:space-between">
          <strong style="font-size:15px;display:flex;align-items:center;gap:8px"><?= fi_icon('pen-tool', 17) ?><span>وبلاگ و مقالات</span></strong>
          <span class="fi-badge fi-badge--neutral"><?= $blogCount ?> مقاله</span>
        </div>
        <p style="margin:0;font-size:12.5px;color:var(--fi-muted);line-height:1.6">نوشتن، ویرایش و انتشار مقالات سایت با سئوی اختصاصی.</p>
      </a>
    <?php endif; ?>

    <?php if ($canCols): ?>
      <a class="fi-card" href="/modules/collections/admin.php" style="text-decoration:none;color:inherit;display:flex;flex-direction:column;justify-content:space-between;gap:10px">
        <div style="display:flex;align-items:center;justify-content:space-between">
          <strong style="font-size:15px;display:flex;align-items:center;gap:8px"><?= fi_icon('layers', 17) ?><span>مجموعه‌ها (کیس‌استادی و…)</span></strong>
          <span class="fi-badge fi-badge--neutral"><?= $colCount ?> مجموعه</span>
        </div>
        <p style="margin:0;font-size:12.5px;color:var(--fi-muted);line-height:1.6">مدیریت کیس‌استادی‌ها، نمونه‌کارها، اعضای تیم و نظرات مشتریان.</p>
      </a>
    <?php endif; ?>

    <?php if ($canMedia): ?>
      <a class="fi-card" href="/modules/media/admin.php" style="text-decoration:none;color:inherit;display:flex;flex-direction:column;justify-content:space-between;gap:10px">
        <div style="display:flex;align-items:center;justify-content:space-between">
          <strong style="font-size:15px;display:flex;align-items:center;gap:8px"><?= fi_icon('image', 17) ?><span>کتابخانه رسانه</span></strong>
          <span class="fi-badge fi-badge--neutral"><?= $mediaCount ?> فایل</span>
        </div>
        <p style="margin:0;font-size:12.5px;color:var(--fi-muted);line-height:1.6">آپلود گروهی، تبدیل خودکار WebP و مدیریت تصاویر سایت.</p>
      </a>
    <?php endif; ?>

    <?php if ($canCamp): ?>
      <a class="fi-card" href="/modules/campaigns/admin.php" style="text-decoration:none;color:inherit;display:flex;flex-direction:column;justify-content:space-between;gap:10px">
        <div style="display:flex;align-items:center;justify-content:space-between">
          <strong style="font-size:15px;display:flex;align-items:center;gap:8px"><?= fi_icon('megaphone', 17) ?><span>بنرها و کمپین‌ها</span></strong>
          <span class="fi-badge fi-badge--neutral"><?= $campCount ?> مورد</span>
        </div>
        <p style="margin:0;font-size:12.5px;color:var(--fi-muted);line-height:1.6">مدیریت اسلایدرها، نوارهای اطلاع‌رسانی و بنرهای تبلیغاتی.</p>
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
              <th style="width:210px">عملیات</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($pages as $pg):
              $u = (string)($pg['url'] ?? '/');
              $t = trim((string)($pg['title'] ?? '')) ?: ($u === '/' ? 'صفحه اصلی' : trim($u, '/'));
            ?>
              <tr>
                <td><strong><?= $e($t) ?></strong></td>
                <td dir="ltr" style="color:var(--fi-muted);font-size:12px"><?= $e($u) ?></td>
                <td>
                  <div class="fi-row-actions">
                    <a class="fi-btn fi-btn--primary fi-btn--sm" href="/admin/visual-editor.php?url=<?= rawurlencode($u) ?>">ویرایش بصری</a>
                    <a class="fi-btn fi-btn--secondary fi-btn--sm" href="<?= $e($u) ?>" target="_blank" rel="noopener">مشاهده ↗</a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php endif; ?>
</main>
<?php fi_admin_shell_end(); ?>
