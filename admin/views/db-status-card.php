<?php
declare(strict_types=1);
/**
 * Core, Database Status & Atomic Backup Card (Editorial v2 — included in admin/system.php).
 * Shows version status, 4-tile storage metrics, collapsible table list, and full/DB backup actions.
 */
$dbStats = function_exists('fi_db_status_stats') ? fi_db_status_stats(FASTILIE_ROOT) : null;
$fmtBytes = static function (int $bytes): string {
  if ($bytes >= 1048576) return number_format($bytes / 1048576, 2) . ' MB';
  if ($bytes >= 1024) return number_format($bytes / 1024, 1) . ' KB';
  return $bytes . ' B';
};
$faNumDb = static fn($v): string => strtr((string)$v, ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']);
$updCachedDb = function_exists('fi_updater_cache_read') ? fi_updater_cache_read(FASTILIE_ROOT) : [];
$hasCoreUpd = !empty($updCachedDb['has_update']);
$lastBackupLabel = 'ثبت نشده';
if (!empty($backups) && is_array($backups)) {
  $firstBk = $backups[0] ?? null;
  if (is_array($firstBk)) {
    $bkTs = (string)($firstBk['created_at'] ?? ($firstBk['mtime'] ?? ''));
    if ($bkTs !== '') {
      $lastBackupLabel = is_numeric($bkTs)
        ? (function_exists('fi_jalali_date') ? fi_jalali_date(gmdate('c', (int)$bkTs)) : gmdate('Y-m-d H:i', (int)$bkTs))
        : (function_exists('fi_jalali_date') ? fi_jalali_date($bkTs) : $bkTs);
    }
  }
}
if (!is_array($dbStats)) {
  $fallbackSize = 0;
  $stDir = FASTILIE_ROOT . '/storage';
  if (is_dir($stDir)) {
    foreach (glob($stDir . '/*.json') ?: [] as $_jf) { $fallbackSize += (int)@filesize($_jf); }
  }
  $dbStats = [
    'driver' => (string)($dbCfg['driver'] ?? 'json'),
    'size_bytes' => $fallbackSize,
    'table_count' => 0,
    'total_rows' => 0,
    'tables' => [],
  ];
}
if (true):
  $drvRaw = strtolower((string)($dbStats['driver'] ?? 'json'));
  $drvLabel = ['json' => 'حالت سبک', 'sqlite' => 'پایگاه داده داخلی', 'mysql' => 'پایگاه داده سرور'][$drvRaw] ?? 'پایگاه داده';
  $isSqlDrv = in_array($dbStats['driver'] ?? 'json', ['sqlite', 'mysql'], true);
?>
<section class="sys-v2-card<?= (isset($activeSysTab) && $activeSysTab !== 'db') ? ' fi-tab-hidden' : '' ?>" data-fi-tab-group="system" data-fi-tab-panel="db" id="db-status-card">
  <div class="sys-v2-card-hd">
    <div>
      <h2>هسته، پایگاه داده و پشتیبان‌گیری</h2>
      <p class="sys-v2-sub">آمار ذخیره‌سازی سایت، وضعیت نسخه هسته و دریافت نسخه پشتیبان کامل برای مالک سایت.</p>
    </div>
    <span class="sys-v2-pill<?= $hasCoreUpd ? ' is-warn' : ' is-ok' ?>">
      هسته <bdi dir="ltr"><?= $e(FASTILIE_VERSION) ?></bdi> <?= $hasCoreUpd ? '(به‌روزرسانی موجود)' : '(به‌روز)' ?>
    </span>
  </div>

  <div class="sys-v2-metrics">
    <div class="sys-v2-metric">
      <span>وضعیت ذخیره‌سازی</span>
      <strong class="is-ok"><?= $e($drvLabel) ?></strong>
    </div>
    <div class="sys-v2-metric">
      <span>حجم فایل</span>
      <strong dir="ltr"><?= $e($fmtBytes((int)($dbStats['size_bytes'] ?? 0))) ?></strong>
    </div>
    <div class="sys-v2-metric">
      <span>تعداد جدول‌ها</span>
      <strong><?= $e($faNumDb((int)($dbStats['table_count'] ?? 0))) ?> جدول</strong>
    </div>
    <div class="sys-v2-metric">
      <span>مجموع رکوردها</span>
      <strong><?= $e($faNumDb(number_format((int)($dbStats['total_rows'] ?? 0)))) ?> رکورد</strong>
    </div>
  </div>

  <?php if (!empty($dbStats['tables'])): ?>
    <details class="sys-v2-tables-box">
      <summary>
        <span class="sys-v2-tables-title">
          <?= fi_icon('database', 15) ?>
          <span>مشاهده جدول‌های داخلی دیتابیس</span>
          <span class="sys-v2-tech-tag">فقط کارشناس فنی</span>
        </span>
        <span class="sys-v2-tables-chev" aria-hidden="true"><?= fi_icon('chevron-down', 15) ?></span>
      </summary>
      <div class="sys-v2-tables-inner">
        <div class="fi-table-wrap">
          <table class="sys-table">
            <thead>
              <tr><th>نام جدول</th><th class="fi-col-140">تعداد رکورد</th></tr>
            </thead>
            <tbody>
              <?php foreach ($dbStats['tables'] as $tbl): ?>
                <tr>
                  <td><code dir="ltr"><?= $e($tbl['name']) ?></code></td>
                  <td><b><?= $e($faNumDb(number_format((int)$tbl['rows']))) ?></b></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </details>
  <?php endif; ?>

  <div class="sys-v2-card-foot">
    <span class="sys-v2-last-bk">آخرین بکاپ خودکار: <b><?= $e($lastBackupLabel) ?></b></span>
    <div class="sys-v2-btn-row">
      <?php if ($isSqlDrv): ?>
        <form method="POST" action="/api/system.php" class="fi-inline-form">
          <input type="hidden" name="csrf" value="<?= $e(fi_csrf()) ?>">
          <input type="hidden" name="action" value="download_db">
          <button type="submit" class="sys-v2-sec-pill">فایل پایگاه داده (.db)</button>
        </form>
      <?php endif; ?>
      <form method="POST" action="/api/system.php" class="fi-inline-form">
        <input type="hidden" name="csrf" value="<?= $e(fi_csrf()) ?>">
        <input type="hidden" name="action" value="download_full_backup">
        <button type="submit" class="sys-v2-dark-pill">
          <?= fi_icon('download', 15) ?>
          <span>دریافت بکاپ کامل (.zip)</span>
        </button>
      </form>
    </div>
  </div>
</section>
<?php endif; ?>
