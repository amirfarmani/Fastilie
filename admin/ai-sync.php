<?php
declare(strict_types=1);

require dirname(__DIR__) . '/core.php';
fi_require_perm_page('content');
require_once __DIR__ . '/layout.php';

$aiSyncMgrPath = dirname(__DIR__) . '/ai-sync-manager.php';
if (!is_file($aiSyncMgrPath)) {
  fi_admin_shell_start('بهینه‌سازی محتوا با هوش مصنوعی', 'ai-sync');
  echo '<div class="fi-card fi-ai-wrap"><div class="fi-notice err fi-notice-block">فایل هسته <code>ai-sync-manager.php</code> در ریشه سایت پیدا نشد. لطفاً بسته به‌روزرسانی کامل را از بخش بروزرسانی دوباره نصب کنید.</div><a class="fi-btn fi-btn--primary" href="/admin/updater.php">رفتن به بخش بروزرسانی هسته</a></div>';
  fi_admin_shell_end();
  exit;
}
require_once $aiSyncMgrPath;

$pages = fi_ai_sync_list_pages(FASTILIE_ROOT);
$counts = fi_ai_sync_scope_counts(FASTILIE_ROOT);
$snapshots = fi_ai_sync_list_snapshots(FASTILIE_ROOT);
$zipOk = class_exists(ZipArchive::class);
$shopOk = !empty($counts['shop_available']);
$defaultPrompt = fi_ai_sync_default_prompt();
$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

fi_admin_shell_start('بهینه‌سازی محتوا با هوش مصنوعی', 'ai-sync', [
  'subtitle' => 'فایل محتوای سایت یا فروشگاه را بگیرید، در هر هوش مصنوعی (بدون نیاز به کلید API) ویرایش کنید و با پیش‌نمایش و پشتیبان خودکار برگردانید',
]);
?>
<div class="fi-ai-wrap">
  <?php require_once __DIR__ . '/views/design-tabs.php'; fi_render_design_tabs('ai-sync'); ?>

  <div id="aiSyncNotice" class="fi-notice" role="status" aria-live="polite"></div>

  <div class="fi-card fi-ai-master">
    <div class="fi-tabs fi-tabs--in-card" role="tablist" aria-label="عملیات همگام‌سازی هوش مصنوعی">
      <button type="button" class="fi-tab is-active" data-ai-pane="export">خروجی برای هوش مصنوعی</button>
      <button type="button" class="fi-tab" data-ai-pane="import">درون‌ریزی فایل به سایت</button>
      <button type="button" class="fi-tab" data-ai-pane="snapshots">نسخه‌های پشتیبان و بازگردانی</button>
    </div>

  <!-- دریافت فایل آماده برای هوش مصنوعی -->
  <section class="fi-ai-pane sh-pane active" id="aiPane-export">
    <div class="fi-card-hd">
      <div>
        <h2 class="fi-card-title">دریافت فایل آماده برای هوش مصنوعی</h2>
        <p class="fi-card-sub">بخش موردنظرتان را انتخاب کنید، فایل را دانلود کنید و همراه با پرامپت راهنما به هوش مصنوعی بدهید.</p>
      </div>
      <?php if ($shopOk): ?>
        <span class="fi-badge fi-badge--ok">فروشگاه فعال (قیمت و موجودی قفل امنیتی دارند)</span>
      <?php endif; ?>
    </div>

    <div class="fi-flex fi-flex-wrap fi-mb-14" id="aiSyncPresets" role="group" aria-label="حالت‌های آماده انتخاب">
      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm ai-preset-btn" data-ai-preset="all">کل سایت<?= $shopOk ? ' (شامل فروشگاه)' : '' ?></button>
      <?php if ($shopOk): ?>
        <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm ai-preset-btn" data-ai-preset="shop">فقط فروشگاه و محصولات (متن، تصاویر و سئو)</button>
      <?php endif; ?>
      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm ai-preset-btn" data-ai-preset="content">فقط صفحات و وبلاگ</button>
      <button type="button" class="fi-btn fi-btn--ghost fi-btn--sm ai-preset-btn" data-ai-preset="custom">انتخاب دستی</button>
    </div>

    <div class="fi-stack-sm">
      <label class="fi-toggle-row fi-m-0">
        <input type="checkbox" id="expIncludePages" checked>
        <span><strong>متن، سئو و تصاویر برگه‌ها</strong> (<?= (int)$counts['pages'] ?> صفحه)</span>
      </label>

      <label class="fi-toggle-row fi-m-0">
        <input type="checkbox" id="expIncludeBlog" checked>
        <span><strong>مقالات و تنظیمات وبلاگ</strong> (<?= (int)$counts['blog'] ?> نوشته)</span>
      </label>

      <label class="fi-toggle-row fi-m-0<?= $shopOk ? '' : ' fi-is-dimmed' ?>">
        <input type="checkbox" id="expIncludeShop" <?= $shopOk ? 'checked' : 'disabled' ?>>
        <span><strong>فروشگاه — محصولات و دسته‌بندی‌ها (متن، تصاویر، ویژگی و سئو)</strong> (<?= (int)$counts['shop'] ?> محصول<?php if (!empty($counts['shop_categories'])): ?> · <?= (int)$counts['shop_categories'] ?> دسته‌بندی<?php endif; ?>)</span>
      </label>
      <?php if (!$shopOk): ?>
        <div class="fi-ai-indent">
          برای فعال شدن بهینه‌سازی محصولات فروشگاه، ابتدا دیتابیس SQL را در <a href="/admin/system.php?tab=db" class="fi-cell-link">تنظیمات دیتابیس</a> فعال کنید.
        </div>
      <?php endif; ?>

      <label class="fi-toggle-row fi-m-0<?= $zipOk ? '' : ' fi-is-dimmed' ?>">
        <input type="checkbox" id="expIncludeImages" <?= $zipOk ? '' : 'disabled' ?>>
        <span><strong>همراه با فایل تصاویر (بسته ZIP)</strong> — شامل عکس برگه‌ها، وبلاگ و محصولات فروشگاه برای ویرایش یا تعویض گروهی<?= $zipOk ? '' : ' (نیازمند فعال بودن ZipArchive در هاست)' ?></span>
      </label>

      <details class="fi-details-box fi-m-0">
        <summary>انتخاب جزئی‌تر (دیدگاه‌ها، کمپین‌ها و انتخاب تک‌تک صفحات)</summary>
        <div class="fi-stack-sm fi-mt-sm">
          <label class="fi-toggle-row fi-m-0">
            <input type="checkbox" id="expIncludeReviews">
            <span><strong>دیدگاه‌ها و نظرات کاربران</strong> (<?= (int)$counts['reviews'] ?> دیدگاه — ویرایش، پاسخ‌دهی یا افزودن)</span>
          </label>

          <label class="fi-toggle-row fi-m-0">
            <input type="checkbox" id="expIncludeCampaigns">
            <span><strong>بنرها و کمپین‌های تبلیغاتی</strong> (<?= (int)$counts['campaigns'] ?> کمپین)</span>
          </label>

          <label class="fi-toggle-row fi-m-0">
            <input type="checkbox" id="expIncludeCollections"<?= !empty($counts['collections']) ? ' checked' : '' ?>>
            <span><strong>مجموعه‌ها و پست‌تایپ‌های سفارشی (Collections)</strong> (<?= (int)($counts['collections'] ?? 0) ?> آیتم<?php if (!empty($counts['collections_schemas'])): ?> · <?= (int)$counts['collections_schemas'] ?> مجموعه<?php endif; ?>)</span>
          </label>

          <?php if (!empty($pages)): ?>
          <div id="expPagesBox" class="fi-ai-pages-box">
            <div class="fi-flex-between fi-cell-muted">
              <span>انتخاب صفحات خاص (خالی = همه صفحات):</span>
              <button type="button" class="fi-btn fi-btn--ghost fi-btn--sm" id="btnToggleAllPages">انتخاب / لغو همه</button>
            </div>
            <?php foreach ($pages as $pg): ?>
            <label class="fi-ai-page-row">
              <span class="fi-flex-sm">
                <input type="checkbox" class="exp-page-cb" value="<?= $e($pg['page']) ?>">
                <code dir="ltr"><?= $e($pg['page']) ?></code>
              </span>
              <span class="fi-muted-xs"><?= (int)$pg['content_count'] ?> متن · <?= (int)$pg['image_count'] ?> تصویر<?= $pg['has_seo'] ? ' · سئو' : '' ?></span>
            </label>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </details>

      <div class="fi-form-actions">
        <button type="button" class="fi-btn fi-btn--secondary" id="btnCopyAiPrompt"><?= fi_icon('copy', 15) ?><span>کپی پرامپت راهنما</span></button>
        <button type="button" class="fi-btn fi-btn--primary" id="btnExportPack"><?= fi_icon('download', 15) ?><span>دانلود فایل آماده برای هوش مصنوعی</span></button>
      </div>

      <details class="fi-details-box fi-m-0">
        <summary>مشاهده متن پرامپت راهنما</summary>
        <textarea id="aiSyncPromptBox" readonly rows="10" class="fi-ai-prompt-ta"><?= $e($defaultPrompt) ?></textarea>
      </details>
    </div>
  </section>

  <!-- درون‌ریزی فایل هوش مصنوعی -->
  <section class="fi-ai-pane sh-pane" id="aiPane-import">
    <div class="fi-card-hd">
      <div>
        <h2 class="fi-card-title">درون‌ریزی فایل هوش مصنوعی و پیش‌نمایش امن</h2>
        <p class="fi-card-sub">حالت امن: بخش‌هایی که در خروجی هوش مصنوعی نباشند دست‌نخورده می‌مانند و پیش از اعمال نهایی، نسخه پشتیبان خودکار ذخیره می‌شود.</p>
      </div>
      <span class="fi-badge fi-badge--ok">پشتیبان خودکار</span>
    </div>

    <div class="fi-stepper" aria-label="مراحل درون‌ریزی">
      <div class="fi-step-node is-active"><span class="fi-step-circle">۱</span><span class="fi-step-lbl">آپلود فایل</span></div>
      <div class="fi-step-node"><span class="fi-step-circle">۲</span><span class="fi-step-lbl">بررسی تغییرات</span></div>
      <div class="fi-step-node"><span class="fi-step-circle">۳</span><span class="fi-step-lbl">اعمال نهایی</span></div>
    </div>
    <div class="fi-stack-sm">
      <label class="fi-dropzone fi-ai-dropzone" for="impPackFile">
        <span class="fi-dropzone-ico" aria-hidden="true"><?= fi_icon('upload-cloud', 26) ?></span>
        <span class="fi-dropzone-title">فایل خروجی هوش مصنوعی را اینجا بکشید یا کلیک کنید</span>
        <span class="fi-dropzone-sub">پشتیبانی از فایل <code>.json</code> و بسته <code>.zip</code> (بلافاصله آماده بررسی تغییرات می‌شود)</span>
        <input type="file" id="impPackFile" accept=".json,.zip,application/json,application/zip">
      </label>

      <details class="fi-details-box fi-m-0">
        <summary>یا چسباندن مستقیم متن خروجی هوش مصنوعی (اختیاری)</summary>
        <label class="fi-field fi-mt-sm fi-m-0">
          <textarea id="impRawJson" rows="6" dir="ltr" class="fi-textarea fi-code-area" placeholder='{"pages":{...},"shop":{"products":[...],"categories":[...]}}'></textarea>
        </label>
      </details>

      <div class="fi-form-actions">
        <button type="button" class="fi-btn fi-btn--secondary" id="btnAnalyzePack"><?= fi_icon('search', 15) ?><span>بررسی و پیش‌نمایش تغییرات</span></button>
        <button type="button" class="fi-btn fi-btn--primary" id="btnApplyPack" disabled><?= fi_icon('check-circle', 15) ?><span>تایید و اعمال نهایی روی سایت</span></button>
      </div>
      <div id="aiApplyHint" class="fi-cell-muted">ابتدا فایل خروجی هوش مصنوعی را بررسی کنید تا دکمه «تایید و اعمال نهایی» فعال شود.</div>
      <div id="aiSyncProgressWrap" class="fi-progress-wrap" style="display:none">
        <div class="fi-flex-between fi-cell-muted fi-progress-meta">
          <span id="aiSyncProgressLabel">در حال آماده‌سازی...</span>
          <strong id="aiSyncProgressPct" dir="ltr">0%</strong>
        </div>
        <div class="fi-progress-track">
          <div id="aiSyncProgressBar" class="fi-progress-bar"></div>
        </div>
      </div>

      <div id="diffPreviewBox" class="fi-ai-diff-box" style="display:none">
        <div id="diffSummaryGrid" class="fi-ai-diff-grid"></div>
        <div id="diffWarningsBox" class="fi-ai-diff-warn" style="display:none"></div>
        <div class="fi-ai-diff-scroll">
          <table class="fi-table fi-w-full">
            <thead>
              <tr>
                <th>بخش</th>
                <th>مورد</th>
                <th>عملیات</th>
                <th>قبل</th>
                <th>بعد (پاکسازی‌شده)</th>
              </tr>
            </thead>
            <tbody id="diffTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>
  </section>

  <!-- نسخه‌های پشتیبان خودکار -->
  <section class="fi-ai-pane sh-pane" id="aiPane-snapshots">
    <div class="fi-card-hd">
      <div>
        <h2 class="fi-card-title">نسخه‌های پشتیبان خودکار (بازگشت یک‌کلیکی)</h2>
        <p class="fi-card-sub">پیش از هر بار اعمال تغییرات، یک پشتیبان سبک از صفحات، وبلاگ، سئو و فروشگاه ذخیره می‌شود تا در صورت نیاز فوراً به حالت قبل برگردید.</p>
      </div>
      <span class="fi-badge fi-badge--neutral" id="snapCountBadge"><?= count($snapshots) ?> نسخه</span>
    </div>

    <div class="fi-table-wrap">
      <table class="fi-table fi-zebra fi-w-full">
        <thead>
          <tr>
            <th>شناسه پشتیبان</th>
            <th>زمان ذخیره</th>
            <th>حجم</th>
            <th class="fi-col-160">عملیات</th>
          </tr>
        </thead>
        <tbody id="snapshotsBody">
          <?php if (empty($snapshots)): ?>
          <tr><td colspan="4" class="fi-text-center fi-cell-muted">هنوز نسخه پشتیبانی ثبت نشده است؛ با اولین اعمال تغییرات به‌صورت خودکار ذخیره می‌شود.</td></tr>
          <?php else: ?>
            <?php foreach ($snapshots as $s):
              $dtLbl = function_exists('fi_jalali_date') ? fi_jalali_date((string)($s['created_at'] ?? '')) : (string)($s['created_at'] ?? '');
            ?>
            <tr>
              <td><code dir="ltr"><?= $e($s['id']) ?></code></td>
              <td><?= $e($dtLbl) ?></td>
              <td><?= round(((int)$s['size']) / 1024, 1) ?> KB</td>
              <td><button type="button" class="fi-btn fi-btn--ghost fi-btn--sm btn-rollback-snap" data-snap="<?= $e($s['id']) ?>">بازگشت به این نسخه</button></td>
            </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
  </div>
</div>
<script nonce="<?= fi_csp_nonce() ?>">
document.querySelectorAll('[data-ai-pane]').forEach((t) => {
  t.addEventListener('click', () => {
    const key = t.getAttribute('data-ai-pane');
    document.querySelectorAll('[data-ai-pane]').forEach((x) => x.classList.toggle('is-active', x === t));
    ['export', 'import', 'snapshots'].forEach((k) => {
      const el = document.getElementById('aiPane-' + k);
      if (el) el.classList.toggle('active', k === key);
    });
  });
});
</script>
<script src="/assets/ai-sync.js?v=<?= urlencode(FASTILIE_VERSION) ?>"></script>
<?php fi_admin_shell_end(); ?>
