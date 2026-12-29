<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('shop', 'admin', FASTILIE_ROOT);
require_once __DIR__ . '/orders-core.php';
require_once dirname(__DIR__, 2) . '/admin/layout.php';
fi_require_perm_page('shop');

$isSql = fi_db_is_sql(FASTILIE_ROOT);
$pq = trim((string)($_GET['pq'] ?? ''));
$pstatus = trim((string)($_GET['pstatus'] ?? ''));
if (!in_array($pstatus, ['published', 'draft'], true)) $pstatus = '';
$pcat = max(0, (int)($_GET['pcat'] ?? 0));
$ppage = max(1, (int)($_GET['ppage'] ?? 1));
$pPerPage = 25;
$oq = trim((string)($_GET['oq'] ?? ''));
$ostatus = trim((string)($_GET['ostatus'] ?? ''));
$opage = max(1, (int)($_GET['opage'] ?? 1));
$oPerPage = 25;

$canOrders = fi_admin_can('orders');
$allowedTabs = $canOrders
  ? ['products', 'categories', 'coupons', 'shipping', 'orders', 'payments', 'storefront', 'settings']
  : ['products', 'categories', 'coupons', 'shipping', 'storefront'];
$reqTab = trim((string)($_GET['tab'] ?? ''));
if ($reqTab === '' && ($oq !== '' || $ostatus !== '' || isset($_GET['opage']))) {
  $reqTab = 'orders';
}
$activeTab = in_array($reqTab, $allowedTabs, true) ? $reqTab : 'products';

$categories = $isSql ? fi_shop_categories_list(FASTILIE_ROOT) : [];
$prodFilters = ['q' => $pq];
if ($pstatus !== '') $prodFilters['status'] = $pstatus;
if ($pcat > 0) $prodFilters['category_id'] = $pcat;
$prodTotal = $isSql ? fi_shop_products_count($prodFilters, false, FASTILIE_ROOT) : 0;
$prodTotalPages = max(1, (int)ceil($prodTotal / $pPerPage));
$products = $isSql ? fi_shop_products_list($prodFilters + ['limit' => $pPerPage, 'offset' => ($ppage - 1) * $pPerPage], false, FASTILIE_ROOT) : [];
$coupons = $isSql ? fi_shop_coupons_list(FASTILIE_ROOT) : [];
$shipping = $isSql ? fi_shop_shipping_list(false, FASTILIE_ROOT) : [];
$ordTotal = ($isSql && $canOrders) ? fi_shop_orders_count(['q' => $oq, 'order_status' => $ostatus], FASTILIE_ROOT) : 0;
$ordTotalPages = max(1, (int)ceil($ordTotal / $oPerPage));
$orders = ($isSql && $canOrders) ? fi_shop_orders_list(['q' => $oq, 'order_status' => $ostatus, 'limit' => $oPerPage, 'offset' => ($opage - 1) * $oPerPage], false, FASTILIE_ROOT) : [];
$shopCfg = ($isSql && $canOrders) ? fi_shop_settings_read(FASTILIE_ROOT) : [];

$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$fmtPrice = static fn(int $n) => number_format($n) . ' تومان';


fi_admin_shell_start('فروشگاه و سفارش‌ها', 'shop', [
  'subtitle' => 'مدیریت محصولات، متغیرها، تخفیف‌ها، ارسال، مالیات و سفارش‌های مشتریان',
  'topbar_actions' => '<a class="fi-btn fi-btn--secondary fi-btn--sm" href="' . htmlspecialchars(function_exists('fi_route_path') ? fi_route_path('shop') : '/shop', ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener">' . fi_icon('external-link', 14) . '<span>مشاهده فروشگاه</span></a>',
]);
?>
<div class="sh-wrap">
  <div id="shNotice" class="sh-notice" role="status" aria-live="polite"></div>

  <?php if (!$isSql): ?>
    <section class="sh-card">
      <h1>پیشنهاد ارتقا از JSON به SQLite / MySQL برای فروشگاه</h1>
      <p class="sh-muted">سایت شما اکنون روی موتور فوق‌سبک <b>JSON</b> اجرا می‌شود که برای سایت‌های شرکتی و وبلاگ ایده‌آل است؛ اما برای ماژول فروشگاه (ثبت امن و هم‌زمان سفارش‌ها و کنترل دقیق موجودی انبار) مهاجرت یک‌کلیکی به <b>SQLite</b> (تک‌فایلی بدون نیاز به تنظیمات هاست) یا <b>MySQL / MariaDB</b> توصیه می‌شود.</p>
      <div class="sh-actions">
        <a class="sh-btn" href="/admin/system.php#db-section">فعال‌سازی دیتابیس فروشگاه (یک‌کلیکی)</a>
        <a class="sh-btn sec" href="/admin/">بازگشت به داشبورد</a>
      </div>
    </section>
  <?php else: ?>
    <?php $isSetupTab = in_array($activeTab, ['coupons', 'shipping', 'payments', 'storefront'], true); ?>
    <?php if ($activeTab === 'settings'): ?>
      <div class="fi-page--narrow fi-stack-md">
        <div class="fi-subbar">
          <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/shop/admin.php?tab=products">→ بازگشت به محصولات و سفارش‌ها</a>
          <a class="fi-btn fi-btn--ghost fi-btn--sm" href="/admin/settings.php">همه تنظیمات سایت</a>
        </div>
        <section class="fi-set-group" aria-label="تنظیمات فروشگاه">
          <div class="fi-set-group-hd">
            <h2 class="fi-set-group-title">تنظیمات فروشگاه</h2>
            <span class="fi-set-group-sub">پرداخت، ارسال، تخفیف و ظاهر ویترین</span>
          </div>
          <div class="fi-set-list">
            <?php if ($canOrders): ?>
              <a class="fi-set-row" href="/modules/shop/admin.php?tab=payments">
                <span class="fi-set-ico" aria-hidden="true"><?= fi_icon('credit-card', 16) ?></span>
                <span class="fi-set-meta"><strong>درگاه پرداخت و مالیات</strong><span>اتصال زرین‌پال، زیبال، کارت‌به‌کارت، مالیات و مشخصات فاکتور</span></span>
                <span class="fi-set-trail"><span class="fi-set-arrow" aria-hidden="true">←</span></span>
              </a>
            <?php endif; ?>
            <a class="fi-set-row" href="/modules/shop/admin.php?tab=shipping">
              <span class="fi-set-ico" aria-hidden="true"><?= fi_icon('truck', 16) ?></span>
              <span class="fi-set-meta"><strong>روش‌های ارسال</strong><span>تعرفه پست، پیک شهری و شرط ارسال رایگان</span></span>
              <span class="fi-set-trail"><span class="fi-set-arrow" aria-hidden="true">←</span></span>
            </a>
            <a class="fi-set-row" href="/modules/shop/admin.php?tab=coupons">
              <span class="fi-set-ico" aria-hidden="true"><?= fi_icon('tag', 16) ?></span>
              <span class="fi-set-meta"><strong>کدهای تخفیف</strong><span>ساخت کوپن درصدی یا مبلغی با سقف و تاریخ انقضا</span></span>
              <span class="fi-set-trail"><span class="fi-set-arrow" aria-hidden="true">←</span></span>
            </a>
            <a class="fi-set-row" href="/modules/shop/admin.php?tab=storefront">
              <span class="fi-set-ico" aria-hidden="true"><?= fi_icon('shopping-bag', 16) ?></span>
              <span class="fi-set-meta"><strong>ویترین و قالب فروشگاه</strong><span>چیدمان صفحه فروشگاه و اتصال به قالب اصلی سایت</span></span>
              <span class="fi-set-trail"><span class="fi-set-arrow" aria-hidden="true">←</span></span>
            </a>
          </div>
        </section>
      </div>
    <?php elseif ($isSetupTab): ?>
      <div class="fi-page--narrow">
        <div class="fi-subbar">
          <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/shop/admin.php?tab=settings">→ بازگشت به تنظیمات فروشگاه</a>
          <a class="fi-btn fi-btn--ghost fi-btn--sm" href="/modules/shop/admin.php?tab=products">محصولات و سفارش‌ها</a>
        </div>
    <?php else: ?>
      <div class="fi-subbar">
        <div class="sh-tabs fi-tabs" role="tablist">
          <?php if ($canOrders): ?>
            <button type="button" class="sh-tab fi-tab<?= $activeTab === 'orders' ? ' active' : '' ?>" data-tab="orders"><?= fi_icon('activity', 15) ?><span>سفارش‌ها (<?= $ordTotal ?>)</span></button>
          <?php endif; ?>
          <button type="button" class="sh-tab fi-tab<?= $activeTab === 'products' ? ' active' : '' ?>" data-tab="products"><?= fi_icon('shopping-bag', 15) ?><span>محصولات (<?= $prodTotal ?>)</span></button>
          <button type="button" class="sh-tab fi-tab<?= $activeTab === 'categories' ? ' active' : '' ?>" data-tab="categories"><?= fi_icon('folder', 15) ?><span>دسته‌بندی‌ها (<?= count($categories) ?>)</span></button>
        </div>
        <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/shop/admin.php?tab=settings"><?= fi_icon('settings', 14) ?><span>تنظیمات فروشگاه</span></a>
      </div>
    <?php endif; ?>

    <?php
      require __DIR__ . '/views/products.php';
      require __DIR__ . '/views/categories.php';
      require __DIR__ . '/views/coupons.php';
      require __DIR__ . '/views/shipping.php';
      if ($canOrders) {
        require __DIR__ . '/views/orders.php';
        require __DIR__ . '/views/payments.php';
      }
      require __DIR__ . '/views/storefront.php';
    ?>
    <?php if ($isSetupTab): ?></div><?php endif; ?>
  <?php endif; ?>
</div>
<?php fi_admin_shell_end(['/assets/shop-gallery.js?v=' . rawurlencode(FASTILIE_VERSION), '/assets/shop-admin.js?v=' . rawurlencode(FASTILIE_VERSION), '/assets/shop-admin-ops.js?v=' . rawurlencode(FASTILIE_VERSION)]); ?>
