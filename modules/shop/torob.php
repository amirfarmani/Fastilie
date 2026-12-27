<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('shop', 'api', FASTILIE_ROOT);
require_once __DIR__ . '/shop-core.php';
require_once __DIR__ . '/ssr.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=60');

if (!fi_db_is_sql(FASTILIE_ROOT)) {
  echo json_encode(['count' => 0, 'max_pages' => 1, 'products' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

$page = max(1, (int)($_GET['page'] ?? 1));
$limit = max(1, min(100, (int)($_GET['limit'] ?? 100)));
$offset = ($page - 1) * $limit;

$pdo = fi_shop_pdo(FASTILIE_ROOT);
$tProd = fi_db_table('shop_products', FASTILIE_ROOT);
$totalCount = $pdo !== null ? (int)$pdo->query("SELECT COUNT(*) FROM {$tProd} WHERE status = 'published'")->fetchColumn() : 0;
$maxPages = max(1, (int)ceil($totalCount / $limit));

$catsById = [];
foreach (fi_shop_categories_list(FASTILIE_ROOT) as $c) {
  $catsById[(int)$c['id']] = (string)$c['name'];
}

$baseUrl = '';
if (function_exists('fi_seo_read')) {
  $seo = fi_seo_read(FASTILIE_ROOT);
  $baseUrl = rtrim((string)($seo['base_url'] ?? ''), '/');
}
if ($baseUrl === '') {
  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
  $host = preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
  $baseUrl = $scheme . '://' . $host;
}

$items = fi_shop_products_list(['limit' => $limit, 'offset' => $offset, 'sort' => 'newest'], true, FASTILIE_ROOT);
$products = [];
foreach ($items as $p) {
  $eff = (int)($p['effective_price'] ?? $p['price'] ?? 0);
  $old = (int)($p['price'] ?? 0);
  $inStock = ($p['type'] ?? 'simple') === 'digital' || !empty($p['in_stock']);
  if (($p['type'] ?? '') === 'variable' && !empty($p['variants'])) {
    $vPrices = [];
    $inStock = false;
    foreach ($p['variants'] as $v) {
      if ((int)($v['stock'] ?? 0) > 0) {
        $inStock = true;
        $vPrices[] = (int)($v['effective_price'] ?? $v['price'] ?? 0);
      }
    }
    if ($vPrices) $eff = min($vPrices);
  }
  $img = (string)($p['image'] ?? '');
  $absImg = ($img !== '' && str_starts_with($img, '/')) ? ($baseUrl . $img) : $img;

  $products[] = [
    'product_id' => (string)$p['id'],
    'page_url' => $baseUrl . fi_shop_product_url((string)$p['slug']),
    'title' => (string)$p['title'],
    'price' => (string)$eff,
    'old_price' => $old > $eff ? (string)$old : (string)$eff,
    'availability' => $inStock ? 'instock' : 'outofstock',
    'category_name' => $catsById[(int)($p['category_id'] ?? 0)] ?? '',
    'image_link' => $absImg,
    'short_desc' => trim(strip_tags((string)($p['excerpt'] ?? ''))),
  ];
}

echo json_encode([
  'count' => $totalCount,
  'max_pages' => $maxPages,
  'products' => $products,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
