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
  ? ['products', 'categories', 'coupons', 'shipping', 'orders', 'payments', 'storefront']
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
  'topbar_actions' => '<a class="fi-btn fi-btn--secondary fi-btn--sm" href="' . htmlspecialchars(function_exists('fi_route_path') ? fi_route_path('shop') : '/shop', ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener">' . fi_icon('external-link', 14) . '<span>مشاهده فروشگاه</span></a>' . (fi_admin_can('content') || fi_admin_can('shop') ? ' <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/ai-sync.php">' . fi_icon('sparkles', 14) . '<span>همگام‌سازی هوش مصنوعی</span></a>' : ''),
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
    <?php if ($isSetupTab): ?>
      <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:14px">
        <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/settings.php#shop-settings">→ بازگشت به تنظیمات فروشگاه</a>
        <a class="fi-btn fi-btn--ghost fi-btn--sm" href="/modules/shop/admin.php?tab=products">رفتن به محصولات و سفارش‌ها</a>
      </div>
    <?php else: ?>
      <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:14px">
        <div class="sh-tabs" role="tablist" style="margin:0">
          <?php if ($canOrders): ?>
            <button type="button" class="sh-tab<?= $activeTab === 'orders' ? ' active' : '' ?>" data-tab="orders"><?= fi_icon('activity', 15) ?><span>سفارش‌ها (<?= $ordTotal ?>)</span></button>
          <?php endif; ?>
          <button type="button" class="sh-tab<?= $activeTab === 'products' ? ' active' : '' ?>" data-tab="products"><?= fi_icon('shopping-bag', 15) ?><span>محصولات (<?= $prodTotal ?>)</span></button>
          <button type="button" class="sh-tab<?= $activeTab === 'categories' ? ' active' : '' ?>" data-tab="categories"><?= fi_icon('folder', 15) ?><span>دسته‌بندی‌ها (<?= count($categories) ?>)</span></button>
        </div>
        <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/settings.php#shop-settings"><?= fi_icon('settings', 14) ?><span>تنظیمات فروشگاه</span></a>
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
  <?php endif; ?>
</div>
<?php fi_admin_shell_end(['/assets/shop-gallery.js?v=' . rawurlencode(FASTILIE_VERSION), '/assets/shop-admin.js?v=' . rawurlencode(FASTILIE_VERSION), '/assets/shop-admin-ops.js?v=' . rawurlencode(FASTILIE_VERSION)]); ?>
