<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';
fi_require_perm_page('audit_view');

if (!headers_sent()) {
  header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
  header('Pragma: no-cache');
  header('X-LiteSpeed-Cache-Control: no-cache');
}
if (isset($_GET['_recheck'])) {
  clearstatcache(true);
  if (function_exists('opcache_reset')) { @opcache_reset(); }
}
$report = fi_health_check(FASTILIE_ROOT);
$shopModActive = function_exists('fi_module_enabled') && fi_module_enabled('shop', FASTILIE_ROOT);
$showShopJsonAdvisory = $shopModActive && function_exists('fi_db_driver') && fi_db_driver(FASTILIE_ROOT) === 'json';
$recentLogs = function_exists('fi_log_tail') ? fi_log_tail(25, FASTILIE_ROOT) : [];
$issueChecks = array_values(array_filter($report['checks'] ?? [], static fn($c) => ($c['status'] ?? 'ok') !== 'ok'));
$okChecks = array_values(array_filter($report['checks'] ?? [], static fn($c) => ($c['status'] ?? 'ok') === 'ok'));
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
require_once __DIR__ . '/layout.php';

fi_admin_shell_start('سلامت و امنیت هاست', 'system', ['subtitle' => 'بررسی خودکار مجوزها، افزونه‌های PHP، امنیت فایل‌ها و آمادگی سرور']);
?>
<main class="h-wrap">
<?php require_once __DIR__ . '/views/settings-nav.php'; fi_settings_hub_nav('health', false); ?>
    <?php if ($showShopJsonAdvisory): ?>
      <div class="fi-alert fi-alert--warn" role="status">
        <div class="fi-grow">
          <strong class="fi-block-title">پیشنهاد ارتقای موتور ذخیره‌سازی برای فروشگاه</strong>
          <span class="fi-hint-sm">ماژول فروشگاه فعال است اما سایت روی حالت سبک <b>JSON</b> قرار دارد. برای ثبت امن و هم‌زمان سفارش‌ها و کنترل دقیق موجودی انبار، فعال‌سازی دیتابیس <b>SQLite</b> (یک‌کلیکی بدون نیاز به تنظیم هاست) یا <b>MySQL</b> توصیه می‌شود.</span>
        </div>
        <a class="fi-btn fi-btn--primary fi-btn--sm" href="/admin/system.php#db-section">فعال‌سازی دیتابیس فروشگاه (یک‌کلیکی)</a>
      </div>
    <?php endif; ?>
    <section class="h-card">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
        <h1 style="margin:0">بررسی سلامت امنیتی و سازگاری هاست</h1>
        <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/health.php?_recheck=<?= time() ?>">بررسی مجدد بدون کش</a>
      </div>
      <p class="h-muted" style="margin-top:8px">وضعیت لحظه‌ای نسخه PHP، افزونه‌ها، دسترسی پوشه‌ها، محافظت فایل‌های <code>.htaccess</code> و تنظیمات کلیدی سرور. هشدارها و خطاها در بالا نمایش داده می‌شوند.</p>

      <div class="h-summary">
        <div class="h-stat">سالم: <b><?= (int)$report['summary']['ok'] ?></b></div>
        <div class="h-stat">هشدار: <b><?= (int)$report['summary']['warn'] ?></b></div>
        <div class="h-stat">خطای بحرانی: <b><?= (int)$report['summary']['err'] ?></b></div>
      </div>

      <?php if (!$issueChecks): ?>
        <div class="fi-dash-empty fi-mb-sm"><?= fi_icon('check-circle', 16) ?><span>همه بررسی‌های سلامت و امنیت هاست بدون مشکل تأیید شدند.</span></div>
      <?php else: ?>
        <div class="h-list fi-mb-sm">
          <?php foreach ($issueChecks as $chk):
            $st = (string)($chk['status'] ?? 'warn');
            $stLabel = $st === 'warn' ? 'نیازمند بررسی' : 'خطا ✕';
          ?>
            <div class="h-item">
              <div>
                <b><?= $e($chk['title'] ?? '') ?></b>
                <small><?= $e($chk['detail'] ?? '') ?></small>
              </div>
              <span class="h-badge <?= $e($st) ?>"><?= $stLabel ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($okChecks): ?>
        <details class="fi-seo-details">
          <summary>موارد سالم و تأییدشده (<?= count($okChecks) ?> مورد)</summary>
          <div class="h-list">
            <?php foreach ($okChecks as $chk): ?>
              <div class="h-item">
                <div>
                  <b><?= $e($chk['title'] ?? '') ?></b>
                  <small><?= $e($chk['detail'] ?? '') ?></small>
                </div>
                <span class="h-badge ok">سالم ✓</span>
              </div>
            <?php endforeach; ?>
          </div>
        </details>
      <?php endif; ?>
    </section>
  </main>
  <section class="h-card" id="error-logs">
    <h2 class="fi-section-h2">گزارش خطاهای اخیر سرور</h2>
    <?php if (!$recentLogs): ?>
      <p class="h-muted fi-m0">هیچ خطایی ثبت نشده است.</p>
    <?php else: ?>
      <div class="fi-table-wrap"><table class="fi-table fi-zebra fi-log-table">
        <thead><tr><th>زمان</th><th>سطح</th><th>پیام</th><th>مسیر</th></tr></thead>
        <tbody>
          <?php foreach ($recentLogs as $lg): ?>
            <tr>
              <td class="fi-nowrap"><?= $e(function_exists('fi_jalali_date') ? fi_jalali_date((string)($lg['ts'] ?? '')) : (string)($lg['ts'] ?? '')) ?></td>
              <td><b><?= $e($lg['level'] ?? 'ERROR') ?></b></td>
              <td><?= $e($lg['message'] ?? '') ?></td>
              <td dir="ltr" class="fi-muted-cell"><?= $e($lg['uri'] ?? '') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </section>

<?php fi_admin_shell_end(); ?>
