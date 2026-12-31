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
$ptype = trim((string)($_GET['ptype'] ?? ''));
if (!in_array($ptype, ['digital', 'physical', 'low_stock'], true)) $ptype = '';
$ppage = max(1, (int)($_GET['ppage'] ?? 1));
$pPerPage = 25;
$oq = trim((string)($_GET['oq'] ?? ''));
$ostatus = trim((string)($_GET['ostatus'] ?? ''));
$opage = max(1, (int)($_GET['opage'] ?? 1));
$oPerPage = 25;
$orderDetailId = max(0, (int)($_GET['order_id'] ?? 0));

$canOrders = fi_admin_can('orders');
$allowedTabs = $canOrders
  ? ['products', 'categories', 'coupons', 'shipping', 'orders', 'payments', 'storefront', 'settings']
  : ['products', 'categories', 'coupons', 'shipping', 'storefront'];
$reqTab = trim((string)($_GET['tab'] ?? ''));
if ($reqTab === '' && ($oq !== '' || $ostatus !== '' || isset($_GET['opage']) || $orderDetailId > 0)) {
  $reqTab = 'orders';
}
$activeTab = in_array($reqTab, $allowedTabs, true) ? $reqTab : 'products';

$categories = $isSql ? fi_shop_categories_list(FASTILIE_ROOT) : [];
$prodFilters = ['q' => $pq];
if ($pstatus !== '') $prodFilters['status'] = $pstatus;
if ($pcat > 0) $prodFilters['category_id'] = $pcat;
if ($ptype !== '') $prodFilters['ptype'] = $ptype;
$prodTotal = $isSql ? fi_shop_products_count($prodFilters, false, FASTILIE_ROOT) : 0;
$prodAllCount = $isSql ? fi_shop_products_count([], false, FASTILIE_ROOT) : 0;
$prodActiveCount = $isSql ? fi_shop_products_count(['status' => 'published'], false, FASTILIE_ROOT) : 0;
$prodDigitalCount = $isSql ? fi_shop_products_count(['ptype' => 'digital'], false, FASTILIE_ROOT) : 0;
$prodPhysicalCount = $isSql ? fi_shop_products_count(['ptype' => 'physical'], false, FASTILIE_ROOT) : 0;
$prodLowStockCount = $isSql ? fi_shop_products_count(['ptype' => 'low_stock'], false, FASTILIE_ROOT) : 0;
$prodTopTitle = '—';
$prodTopSales = 0;
$ordAllCount = 0;
$ordPendingCount = 0;
$ordShippedToday = 0;
$ordCompletedWeek = 0;
if ($isSql) {
  try {
    $kpiPdo = fi_shop_pdo(FASTILIE_ROOT);
    if ($kpiPdo) {
      $tOrd = fi_db_table('shop_orders', FASTILIE_ROOT);
      $tIt = fi_db_table('shop_order_items', FASTILIE_ROOT);
      $weekAgo = gmdate('c', time() - 7 * 86400);
      $todayStart = gmdate('Y-m-d') . 'T00:00:00';
      if ($canOrders) {
        $ordAllCount = fi_shop_orders_count([], FASTILIE_ROOT);
        $ordPendingCount = fi_shop_orders_count(['order_status' => 'pending_action'], FASTILIE_ROOT);
        $stToday = $kpiPdo->prepare("SELECT COUNT(*) FROM {$tOrd} WHERE order_status = 'shipped' AND COALESCE(updated_at, created_at) >= :d");
        $stToday->execute([':d' => $todayStart]);
        $ordShippedToday = (int)$stToday->fetchColumn();
        $stWeek = $kpiPdo->prepare("SELECT COUNT(*) FROM {$tOrd} WHERE order_status = 'completed' AND COALESCE(updated_at, created_at) >= :w");
        $stWeek->execute([':w' => $weekAgo]);
        $ordCompletedWeek = (int)$stWeek->fetchColumn();
      }
      $stTop = $kpiPdo->prepare("SELECT i.title, SUM(i.qty) AS total_qty FROM {$tIt} i JOIN {$tOrd} o ON o.id = i.order_id WHERE o.created_at >= :w AND o.order_status != 'cancelled' GROUP BY i.title ORDER BY total_qty DESC LIMIT 1");
      $stTop->execute([':w' => $weekAgo]);
      if ($topRow = $stTop->fetch()) {
        $prodTopTitle = (string)($topRow['title'] ?? '—');
        $prodTopSales = (int)($topRow['total_qty'] ?? 0);
      }
    }
  } catch (Throwable) {}
}
$prodTotalPages = max(1, (int)ceil($prodTotal / $pPerPage));
$products = $isSql ? fi_shop_products_list($prodFilters + ['limit' => $pPerPage, 'offset' => ($ppage - 1) * $pPerPage], false, FASTILIE_ROOT) : [];
$coupons = $isSql ? fi_shop_coupons_list(FASTILIE_ROOT) : [];
$shipping = $isSql ? fi_shop_shipping_list(false, FASTILIE_ROOT) : [];
$ordTotal = ($isSql && $canOrders) ? fi_shop_orders_count(['q' => $oq, 'order_status' => $ostatus], FASTILIE_ROOT) : 0;
$ordTotalPages = max(1, (int)ceil($ordTotal / $oPerPage));
$orders = ($isSql && $canOrders) ? fi_shop_orders_list(['q' => $oq, 'order_status' => $ostatus, 'limit' => $oPerPage, 'offset' => ($opage - 1) * $oPerPage], false, FASTILIE_ROOT) : [];
$orderDetail = ($isSql && $canOrders && $activeTab === 'orders' && $orderDetailId > 0) ? fi_shop_order_find($orderDetailId, true, FASTILIE_ROOT) : null;
$shopCfg = ($isSql && $canOrders) ? fi_shop_settings_read(FASTILIE_ROOT) : [];

$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$curLbl = (string)($shopCfg['currency_label'] ?? 'تومان');
$fmtPrice = static fn(int $n) => number_format($n) . ' ' . $curLbl;

$activeGw = !empty($shopCfg['zarinpal']['enabled']) ? 'zarinpal'
  : (!empty($shopCfg['zibal']['enabled']) ? 'zibal'
  : (!empty($shopCfg['card_to_card']['enabled']) ? 'card_to_card' : 'cod'));

fi_admin_shell_start('فروشگاه و سفارش‌ها', 'shop', [
  'subtitle' => 'مدیریت محصولات، سفارش‌ها، کدهای تخفیف و تنظیمات فروشگاه',
  'topbar_actions' => '<a class="fi-btn fi-btn--secondary fi-btn--sm" href="' . htmlspecialchars(function_exists('fi_route_path') ? fi_route_path('shop') : '/shop', ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener">' . fi_icon('external-link', 14) . '<span>مشاهده فروشگاه</span></a>',
]);
?>
<div class="sh-wrap">
  <div id="shNotice" class="sh-notice" role="status" aria-live="polite"></div>

  <?php if (!$isSql): ?>
    <section class="sh-card">
      <h1>برای راه‌اندازی فروشگاه، پایگاه داده را فعال کنید</h1>
      <p class="sh-muted">سایت شما اکنون در حالت سبک (بدون پایگاه داده) کار می‌کند؛ این حالت برای سایت شرکتی و وبلاگ عالی است. فروشگاه برای ثبت امن سفارش‌ها و کنترل موجودی انبار به پایگاه داده نیاز دارد. فعال‌سازی فقط یک کلیک است و اطلاعات فعلی شما حفظ می‌شود.</p>
      <div class="sh-actions">
        <a class="sh-btn" href="/admin/system.php#db-section">فعال‌سازی دیتابیس فروشگاه (یک‌کلیکی)</a>
        <a class="sh-btn sec" href="/admin/">بازگشت به داشبورد</a>
      </div>
    </section>
  <?php else: ?>
    <?php $isSubConfigTab = in_array($activeTab, ['shipping', 'payments', 'storefront'], true); ?>

    <?php if (!$isSubConfigTab && !$orderDetail): ?>
      <nav class="fi-content-tabs" aria-label="بخش‌های فروشگاه">
        <a class="fi-content-tab<?= $activeTab === 'products' ? ' active' : '' ?>" href="/modules/shop/admin.php?tab=products">محصولات <span class="fi-badge fi-badge--neutral"><?= $prodTotal ?></span></a>
        <?php if ($canOrders): ?>
          <a class="fi-content-tab<?= $activeTab === 'orders' ? ' active' : '' ?>" href="/modules/shop/admin.php?tab=orders">سفارش‌ها <span class="fi-badge fi-badge--neutral"><?= $ordTotal ?></span></a>
        <?php endif; ?>
        <a class="fi-content-tab<?= $activeTab === 'coupons' ? ' active' : '' ?>" href="/modules/shop/admin.php?tab=coupons">تخفیف‌ها <span class="fi-badge fi-badge--neutral"><?= count($coupons) ?></span></a>
        <a class="fi-content-tab<?= $activeTab === 'categories' ? ' active' : '' ?>" href="/modules/shop/admin.php?tab=categories">دسته‌بندی‌ها</a>
        <?php if ($canOrders): ?>
          <a class="fi-content-tab<?= $activeTab === 'settings' ? ' active' : '' ?>" href="/modules/shop/admin.php?tab=settings">تنظیمات فروشگاه</a>
        <?php endif; ?>
      </nav>
    <?php elseif ($isSubConfigTab): ?>
      <?php if ($activeTab === 'storefront'): ?>
        <?php require_once dirname(__DIR__, 2) . '/admin/views/design-tabs.php'; fi_render_design_tabs('storefront'); ?>
      <?php endif; ?>
      <div class="fi-page--narrow">
        <?php if ($activeTab !== 'storefront'): ?>
          <div class="fi-mb-12">
            <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/shop/admin.php?tab=settings">← بازگشت به تنظیمات فروشگاه</a>
          </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($activeTab === 'settings' && $canOrders): ?>
      <form id="shopQuickSettingsForm" class="fi-page--narrow fi-stack-md">
        <div class="fi-toolbar fi-m-0">
          <div>
            <h2 class="fi-card-title">تنظیمات فروشگاه</h2>
            <p class="fi-card-sub">تنظیم واحد پول، روش‌های ارسال و وضعیت درگاه پرداخت فروشگاه</p>
          </div>
          <button type="submit" class="fi-btn fi-btn--primary"><?= fi_icon('check', 15) ?><span>ذخیره تنظیمات</span></button>
        </div>

        <section class="fi-card fi-stack-sm">
          <div class="fi-card-hd fi-m-0">
            <div>
              <h3 class="fi-card-title">اطلاعات پایه و پرداخت</h3>
              <p class="fi-card-sub">واحد نمایش قیمت‌ها و درگاه پرداخت متصل به ویترین را مشخص کنید.</p>
            </div>
          </div>
          <div class="fi-grid-2">
            <label class="fi-field fi-m-0">
              <span>واحد پول فروشگاه</span>
              <select name="currency_label" class="fi-input">
                <option value="تومان" <?= $curLbl === 'تومان' ? 'selected' : '' ?>>تومان (توصیه‌شده)</option>
                <option value="ریال" <?= $curLbl === 'ریال' ? 'selected' : '' ?>>ریال</option>
              </select>
            </label>
            <label class="fi-field fi-m-0">
              <span>درگاه پرداخت اصلی</span>
              <select name="active_gateway" class="fi-input">
                <option value="zarinpal" <?= $activeGw === 'zarinpal' ? 'selected' : '' ?>>درگاه آنلاین زرین‌پال</option>
                <option value="zibal" <?= $activeGw === 'zibal' ? 'selected' : '' ?>>درگاه آنلاین زیبال</option>
                <option value="card_to_card" <?= $activeGw === 'card_to_card' ? 'selected' : '' ?>>کارت‌به‌کارت (آپلود فیش)</option>
                <option value="cod" <?= $activeGw === 'cod' ? 'selected' : '' ?>>پرداخت در محل</option>
              </select>
            </label>
          </div>
          <div class="fi-switch-list">
            <div class="fi-switch-item">
              <div class="fi-switch-meta">
                <strong>پذیرش سفارش آنلاین</strong>
                <span>در صورت غیرفعال‌سازی، مشتریان فقط می‌توانند محصولات را مشاهده کنند.</span>
              </div>
              <label class="fi-pill-switch">
                <input type="checkbox" name="online_ordering_enabled" <?= !empty($shopCfg['online_ordering_enabled']) ? 'checked' : '' ?>>
                <span class="fi-pill-track"></span>
              </label>
            </div>
          </div>
        </section>

        <section class="fi-card fi-stack-sm">
          <div class="fi-card-hd fi-m-0">
            <div>
              <h3 class="fi-card-title">روش‌های ارسال و هزینه پست</h3>
              <p class="fi-card-sub">تعرفه پایه ارسال سفارش‌های فیزیکی و شرایط ارسال رایگان را تنظیم کنید.</p>
            </div>
          </div>
          <div class="fi-grid-2">
            <label class="fi-field fi-m-0">
              <span>هزینه ثابت پست پیشتاز (<?= $e($curLbl) ?>)</span>
              <input type="number" name="flat_shipping_cost" class="fi-input" dir="ltr" min="0" value="<?= (int)($shopCfg['flat_shipping_cost'] ?? 70000) ?>">
            </label>
            <label class="fi-field fi-m-0">
              <span>حداقل مبلغ برای ارسال رایگان (<?= $e($curLbl) ?>)</span>
              <input type="number" name="free_shipping_threshold" class="fi-input" dir="ltr" min="0" value="<?= (int)($shopCfg['free_shipping_threshold'] ?? 2000000) ?>">
            </label>
          </div>
          <div class="fi-switch-list">
            <div class="fi-switch-item">
              <div class="fi-switch-meta">
                <strong>ارسال رایگان بالای سقف مشخص</strong>
                <span>برای سفارش‌های بالاتر از سقف تعیین‌شده، هزینه ارسال صفر محاسبه شود.</span>
              </div>
              <label class="fi-pill-switch">
                <input type="checkbox" name="free_shipping_enabled" <?= !empty($shopCfg['free_shipping_enabled']) ? 'checked' : '' ?>>
                <span class="fi-pill-track"></span>
              </label>
            </div>
            <div class="fi-switch-item">
              <div class="fi-switch-meta">
                <strong>تحویل حضوری در فروشگاه</strong>
                <span>امکان دریافت حضوری سفارش برای مشتریان فعال باشد.</span>
              </div>
              <label class="fi-pill-switch">
                <input type="checkbox" name="local_pickup_enabled" <?= !empty($shopCfg['local_pickup_enabled']) ? 'checked' : '' ?>>
                <span class="fi-pill-track"></span>
              </label>
            </div>
          </div>
        </section>

        <section class="fi-set-group" aria-label="تنظیمات تکمیلی فروشگاه">
          <div class="fi-set-group-hd">
            <h3 class="fi-set-group-title">تنظیمات تکمیلی درگاه، ارسال و ویترین</h3>
          </div>
          <div class="fi-set-list">
            <a class="fi-set-row" href="/modules/shop/admin.php?tab=payments">
              <span class="fi-set-ico" aria-hidden="true"><?= fi_icon('credit-card', 16) ?></span>
              <span class="fi-set-meta"><strong>کلیدهای درگاه پرداخت، مالیات و اعلان‌ها</strong><span>مرچنت‌کد زرین‌پال و زیبال، شماره کارت، مالیات و مشخصات فاکتور</span></span>
              <span class="fi-set-trail"><span class="fi-set-arrow" aria-hidden="true">←</span></span>
            </a>
            <a class="fi-set-row" href="/modules/shop/admin.php?tab=shipping">
              <span class="fi-set-ico" aria-hidden="true"><?= fi_icon('truck', 16) ?></span>
              <span class="fi-set-meta"><strong>تعرفه استانی و وزنی ارسال</strong><span>تعریف روش‌های متعدد ارسال، وزن پایه و نرخ اختصاصی استان‌ها</span></span>
              <span class="fi-set-trail"><span class="fi-set-arrow" aria-hidden="true">←</span></span>
            </a>
            <a class="fi-set-row" href="/modules/shop/admin.php?tab=storefront">
              <span class="fi-set-ico" aria-hidden="true"><?= fi_icon('shopping-bag', 16) ?></span>
              <span class="fi-set-meta"><strong>ویترین و قالب فروشگاه</strong><span>رنگ برند ویترین و بازسازی صفحات سریع محصولات</span></span>
              <span class="fi-set-trail"><span class="fi-set-arrow" aria-hidden="true">←</span></span>
            </a>
          </div>
        </section>
      </form>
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
    <?php if ($isSubConfigTab): ?></div><?php endif; ?>
  <?php endif; ?>
</div>
<?php fi_admin_shell_end(['/assets/shop-gallery.js?v=' . rawurlencode(FASTILIE_VERSION), '/assets/shop-admin.js?v=' . rawurlencode(FASTILIE_VERSION), '/assets/shop-admin-ops.js?v=' . rawurlencode(FASTILIE_VERSION)]); ?>
