<?php
declare(strict_types=1);
/**
 * Simple Database Status Card & Owner Atomic Download Actions (included in admin/system.php DB tab).
 * Shows stats only (driver, size, table count, row counts) — zero raw table data exposure.
 */
$dbStats = function_exists('fi_db_status_stats') ? fi_db_status_stats(FASTILIE_ROOT) : null;
$fmtBytes = static function (int $bytes): string {
  if ($bytes >= 1048576) return number_format($bytes / 1048576, 2) . ' MB';
  if ($bytes >= 1024) return number_format($bytes / 1024, 1) . ' KB';
  return $bytes . ' B';
};
if (is_array($dbStats)):
  $drvUpper = strtoupper((string)($dbStats['driver'] ?? 'json'));
  $isSqlDrv = in_array($dbStats['driver'] ?? 'json', ['sqlite', 'mysql'], true);
?>
<section class="sys-card<?= (isset($activeSysTab) && $activeSysTab !== 'db') ? ' fi-tab-hidden' : '' ?>" data-fi-tab-group="system" data-fi-tab-panel="db" id="db-status-card">
  <h2>وضعیت دیتابیس و دانلود بکاپ اتمیک</h2>
  <p class="sys-muted">آمار خلاصه دیتابیس (بدون نمایش محتوای خام جداول) و دانلود مستقیم نسخه سالم و یک‌پارچه برای مالک.</p>
  <div class="sys-actions fi-mb-14">
    <span class="sys-pill ok">موتور: <b><?= $e($drvUpper) ?></b></span>
    <span class="sys-pill">حجم فایل/دیتابیس: <b dir="ltr"><?= $e($fmtBytes((int)($dbStats['size_bytes'] ?? 0))) ?></b></span>
    <span class="sys-pill">تعداد جداول: <b><?= (int)($dbStats['table_count'] ?? 0) ?></b></span>
    <span class="sys-pill">مجموع رکوردها: <b><?= number_format((int)($dbStats['total_rows'] ?? 0)) ?></b></span>
  </div>

  <?php if (!empty($dbStats['tables'])): ?>
    <details class="fi-details-box fi-mb-14"><summary>مشاهده جدول‌های داخلی دیتابیس (فقط برای کارشناس فنی)</summary>
    <div class="fi-table-wrap">
      <table class="sys-table">
        <thead>
          <tr><th>نام جدول</th><th class="fi-col-140">تعداد رکورد</th></tr>
        </thead>
        <tbody>
          <?php foreach ($dbStats['tables'] as $tbl): ?>
            <tr>
              <td><code dir="ltr"><?= $e($tbl['name']) ?></code></td>
              <td><b><?= number_format((int)$tbl['rows']) ?></b></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div></details>
  <?php endif; ?>

  <div class="sys-actions">
    <form method="POST" action="/api/system.php" class="fi-inline-form">
      <input type="hidden" name="csrf" value="<?= $e(fi_csrf()) ?>">
      <input type="hidden" name="action" value="download_full_backup">
      <button type="submit" class="sys-btn">دانلود بکاپ کامل سالم و اتمیک (.zip)</button>
    </form>
    <?php if ($isSqlDrv): ?>
      <form method="POST" action="/api/system.php" class="fi-inline-form">
        <input type="hidden" name="csrf" value="<?= $e(fi_csrf()) ?>">
        <input type="hidden" name="action" value="download_db">
        <button type="submit" class="sys-btn sec">دانلود اتمیک فایل دیتابیس (<?= $dbStats['driver'] === 'sqlite' ? '.sqlite' : '.sql' ?>)</button>
      </form>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>
