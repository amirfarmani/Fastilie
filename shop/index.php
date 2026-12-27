<?php
declare(strict_types=1);
/**
 * Default Overridable Fastilie Storefront Archive (/shop).
 * Uses pure SQL filtering, sorting & pagination (no 200-product cap) and unified storefront.css.
 */
require dirname(__DIR__) . '/core.php';
fi_require_module_enabled('shop', 'public', FASTILIE_ROOT);
require_once __DIR__ . '/store-layout.php';
if (is_file(dirname(__DIR__) . '/modules/shop/shop-core.php')) {
  require_once dirname(__DIR__) . '/modules/shop/shop-core.php';
  require_once dirname(__DIR__) . '/modules/shop/products-core.php';
}

$q = trim((string)($_GET['q'] ?? ''));
$cat = trim((string)($_GET['category'] ?? ''));
$sort = (string)($_GET['sort'] ?? 'newest');
if (!in_array($sort, ['newest', 'price_asc', 'price_desc', 'discount'], true)) $sort = 'newest';
$inStockOnly = !empty($_GET['in_stock']);
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;

$categories = [];
$products = [];
$total = 0;
$allTotal = 0;
$activeCatName = '';
$isSql = function_exists('fi_db_is_sql') && fi_db_is_sql(FASTILIE_ROOT);

if ($isSql && function_exists('fi_shop_products_list')) {
  try {
    $pdo = fi_shop_pdo(FASTILIE_ROOT);
    if ($pdo) {
      $tCat = fi_db_table('shop_categories', FASTILIE_ROOT);
      $categories = $pdo->query("SELECT id, name, slug FROM {$tCat} ORDER BY sort_order ASC, name ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
      foreach ($categories as $c) {
        if ($cat !== '' && ((string)$c['slug'] === $cat || (string)$c['id'] === $cat)) {
          $activeCatName = (string)$c['name'];
        }
      }
    }
    $filters = [
      'q' => $q,
      'category' => $cat,
      'in_stock' => $inStockOnly,
      'sort' => $sort,
      'limit' => $perPage,
      'offset' => ($page - 1) * $perPage,
    ];
    $total = fi_shop_products_count($filters, true, FASTILIE_ROOT);
    $allTotal = ($q === '' && $cat === '' && !$inStockOnly) ? $total : fi_shop_products_count([], true, FASTILIE_ROOT);
    $products = fi_shop_products_list($filters, true, FASTILIE_ROOT);
  } catch (Throwable $ex) {
    if (function_exists('fi_log_error')) fi_log_error('SHOP_ARCHIVE', $ex->getMessage(), [], FASTILIE_ROOT);
  }
}
$totalPages = max(1, (int)ceil($total / $perPage));
$e = 'fi_store_esc';

fi_store_head($activeCatName !== '' ? ('فروشگاه — ' . $activeCatName) : 'فروشگاه', 'مشاهده، جستجو و خرید آنلاین محصولات', 'shop');

$shopUrl = function_exists('fi_route_path') ? fi_route_path('shop') : '/shop';
$prodBase = function_exists('fi_route_base') ? fi_route_base('product') : 'product';
$crumbs = [['label' => 'خانه', 'url' => '/'], ['label' => 'فروشگاه', 'url' => $shopUrl]];
if ($activeCatName !== '') $crumbs[] = ['label' => $activeCatName, 'url' => ''];
fi_store_breadcrumb($crumbs);
?>
<div data-fi-banner="shop_top" style="margin-bottom:18px"></div>

<div id="shFilterBg" class="sh-filter-bg"></div>
<div class="sh-layout">
  <aside id="shFilterAside" class="sh-aside" aria-label="فیلترهای فروشگاه">
    <div class="sh-aside-title">
      <span>دسته‌بندی و فیلتر</span>
      <button type="button" id="shFilterClose" class="st-btn sm sh-filter-close">بستن ✕</button>
      <?php if ($q !== '' || $cat !== '' || $inStockOnly || $sort !== 'newest'): ?>
        <a href="<?= $e($shopUrl) ?>" style="font-size:12px;font-weight:700">حذف فیلترها</a>
      <?php endif; ?>
    </div>

    <div class="sh-cat-list">
      <a class="sh-cat-link<?= $cat === '' ? ' active' : '' ?>" href="<?= $e($shopUrl) ?>">
        <span>همه محصولات</span>
        <span class="st-badge"><?= fi_store_fa_num($allTotal) ?></span>
      </a>
      <?php foreach ($categories as $c): $cs = (string)$c['slug']; ?>
        <a class="sh-cat-link<?= $cat === $cs ? ' active' : '' ?>" href="<?= $e($shopUrl) ?>?category=<?= rawurlencode($cs) ?>">
          <span><?= $e($c['name']) ?></span>
        </a>
      <?php endforeach; ?>
    </div>

    <form method="get" action="<?= $e($shopUrl) ?>" style="display:grid;gap:12px;border-top:1px solid var(--st-bd);padding-top:14px">
      <?php if ($cat !== ''): ?><input type="hidden" name="category" value="<?= $e($cat) ?>"><?php endif; ?>
      <label class="st-field" style="margin:0">
        <span>جستجو</span>
        <input type="search" name="q" value="<?= $e($q) ?>" class="st-input" placeholder="نام یا کد کالا…">
      </label>
      <label class="st-field" style="margin:0">
        <span>مرتب‌سازی</span>
        <select name="sort" class="st-select" data-auto-submit="1">
          <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>جدیدترین</option>
          <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>ارزان‌ترین</option>
          <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>گران‌ترین</option>
          <option value="discount" <?= $sort === 'discount' ? 'selected' : '' ?>>پرتخفیف‌ترین</option>
        </select>
      </label>
      <label style="display:flex;align-items:center;gap:8px;font-size:13px;font-weight:700;cursor:pointer;padding:6px 0">
        <input type="checkbox" name="in_stock" value="1" data-auto-submit="1" <?= $inStockOnly ? 'checked' : '' ?> style="width:16px;height:16px;accent-color:var(--st-pri)">
        <span>فقط کالاهای موجود</span>
      </label>
      <button type="submit" class="st-btn sm" style="width:100%">جستجو</button>
    </form>
  </aside>

  <div>
    <div class="sh-topbar">
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <button type="button" id="shFilterToggle" class="st-btn sm sh-filter-toggle">فیلتر و دسته‌بندی ☰</button>
        <h1 style="margin:0;font-size:19px;font-weight:800"><?= $activeCatName !== '' ? $e($activeCatName) : 'همه محصولات' ?></h1>
      </div>
      <span class="st-badge"><?= fi_store_fa_num($total) ?> محصول</span>
    </div>
    <?php if ($q !== '' || $activeCatName !== '' || $inStockOnly): ?>
      <div class="sh-chips">
        <?php if ($activeCatName !== ''): ?><span class="sh-chip">دسته: <?= $e($activeCatName) ?></span><?php endif; ?>
        <?php if ($q !== ''): ?><span class="sh-chip">جستجو: «<?= $e($q) ?>»</span><?php endif; ?>
        <?php if ($inStockOnly): ?><span class="sh-chip">فقط موجودها</span><?php endif; ?>
        <a class="sh-chip sh-chip--clear" href="<?= $e($shopUrl) ?>">پاک کردن فیلترها ×</a>
      </div>
    <?php endif; ?>

    <?php if (!$products): ?>
      <section class="st-card" style="text-align:center;padding:52px 24px">
        <h2 style="margin:0 0 8px;font-size:18px">محصولی با این مشخصات پیدا نشد</h2>
        <p style="margin:0 0 18px;color:var(--st-muted);font-size:13.5px">فیلترها را تغییر دهید یا همه محصولات فروشگاه را مشاهده کنید.</p>
        <a href="<?= $e($shopUrl) ?>" class="st-btn pri">مشاهده همه محصولات</a>
      </section>
    <?php else: ?>
      <section class="sh-grid">
        <?php foreach ($products as $p):
          $pUrl = '/' . $prodBase . '/' . rawurlencode((string)$p['slug']) . '/';
          $price = (int)($p['price'] ?? 0);
          $sale = (int)($p['sale_price'] ?? 0);
          $final = $sale > 0 ? $sale : $price;
          $offPct = ($sale > 0 && $price > $sale) ? (int)round((1 - $sale / $price) * 100) : 0;
          $inStock = (($p['type'] ?? 'simple') === 'digital') || (($p['type'] ?? 'simple') === 'variable') || empty($p['manage_stock']) || (int)($p['stock'] ?? 0) > 0;
        ?>
          <article class="sh-prod">
            <a class="sh-thumb" href="<?= $e($pUrl) ?>">
              <?php if (!empty($p['image'])): ?>
                <img src="<?= $e($p['image']) ?>" alt="<?= $e($p['title']) ?>" loading="lazy">
              <?php else: ?>
                <div class="sh-thumb-ph" aria-hidden="true"><svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg></div>
              <?php endif; ?>
              <?php if ($offPct > 0): ?><span class="sh-off"><?= fi_store_fa_num($offPct) ?>٪</span><?php endif; ?>
            </a>
            <div class="sh-body">
              <?php if (!empty($p['category_name'])): ?>
                <div class="sh-cat-tag"><?= $e($p['category_name']) ?></div>
              <?php endif; ?>
              <a class="sh-title" href="<?= $e($pUrl) ?>"><?= $e($p['title']) ?></a>
              <div class="sh-price">
                <?php if ($sale > 0 && $price > $sale): ?><s><?= $e(fi_store_fmt_price($price)) ?></s><?php else: ?><span></span><?php endif; ?>
                <b><?= $e(fi_store_fmt_price($final)) ?></b>
              </div>
            </div>
            <div class="sh-foot">
              <?php if ($inStock && ($p['type'] ?? 'simple') !== 'variable'): ?>
                <button type="button" class="st-btn pri sm" style="flex:1" data-fi-add-cart="<?= (int)$p['id'] ?>">افزودن به سبد</button>
              <?php elseif (!$inStock): ?>
                <span class="st-badge err" style="flex:1;justify-content:center;padding:7px">ناموجود</span>
              <?php else: ?>
                <a href="<?= $e($pUrl) ?>" class="st-btn pri sm" style="flex:1">انتخاب گزینه</a>
              <?php endif; ?>
              
            </div>
          </article>
        <?php endforeach; ?>
      </section>

      <?php if ($totalPages > 1): ?>
        <nav class="sh-pager" aria-label="صفحه‌بندی محصولات">
          <?php for ($i = 1; $i <= $totalPages; $i++):
            $qs = http_build_query(array_filter(['q' => $q, 'category' => $cat, 'sort' => $sort !== 'newest' ? $sort : '', 'in_stock' => $inStockOnly ? '1' : '', 'page' => $i > 1 ? $i : '']));
            $href = $shopUrl . ($qs !== '' ? '?' . $qs : '');
          ?>
            <a class="st-btn sm<?= $i === $page ? ' pri' : '' ?>" href="<?= $e($href) ?>"><?= fi_store_fa_num($i) ?></a>
          <?php endfor; ?>
        </nav>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
<?php fi_store_foot(); ?>
