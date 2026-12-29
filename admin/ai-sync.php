<?php
declare(strict_types=1);

require dirname(__DIR__) . '/core.php';
fi_require_perm_page('content');
require_once __DIR__ . '/layout.php';

$aiSyncMgrPath = dirname(__DIR__) . '/ai-sync-manager.php';
if (!is_file($aiSyncMgrPath)) {
  fi_admin_shell_start('بهینه‌سازی محتوا با هوش مصنوعی', 'ai-sync');
  echo '<div class="fi-card" style="max-width:680px;margin:20px auto"><div class="fi-notice err" style="display:block;margin-bottom:12px">فایل هسته <code>ai-sync-manager.php</code> در ریشه سایت پیدا نشد. لطفاً بسته به‌روزرسانی کامل یا هات‌فیکس تجمیعی را از بخش بروزرسانی دوباره نصب کنید.</div><a class="fi-btn fi-btn--primary" href="/admin/updater.php">رفتن به بخش بروزرسانی هسته</a></div>';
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
  'subtitle' => 'فایل محتوای سایت یا فروشگاه را بگیرید، در هر هوش مصنوعی (بدون نیاز به API Key) ویرایش کنید و با پیش‌نمایش و پشتیبان خودکار برگردانید',
]);
?>
<main style="max-width:980px;margin:0 auto;display:flex;flex-direction:column;gap:16px;">
  <div id="aiSyncNotice" class="fi-notice" role="status" aria-live="polite"></div>

  <!-- قدم ۱: دریافت فایل آماده برای هوش مصنوعی -->
  <section class="fi-card">
    <div class="fi-card-hd">
      <div>
        <h2 class="fi-card-title">قدم ۱: دریافت فایل آماده برای هوش مصنوعی</h2>
        <p class="fi-card-sub">بخش موردنظرتان را انتخاب کنید، فایل را دانلود کنید و همراه با پرامپت راهنما به Gemini، ChatGPT یا Claude بدهید.</p>
      </div>
      <?php if ($shopOk): ?>
        <span class="fi-badge fi-badge--ok">فروشگاه فعال (قیمت و موجودی قفل امنیتی دارند)</span>
      <?php endif; ?>
    </div>

    <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px;" id="aiSyncPresets" role="group" aria-label="حالت‌های آماده انتخاب">
      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm ai-preset-btn" data-ai-preset="all">کل سایت<?= $shopOk ? ' (شامل فروشگاه)' : '' ?></button>
      <?php if ($shopOk): ?>
        <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm ai-preset-btn" data-ai-preset="shop">فقط فروشگاه و محصولات (متن، تصاویر و سئو)</button>
      <?php endif; ?>
      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm ai-preset-btn" data-ai-preset="content">فقط صفحات و وبلاگ</button>
      <button type="button" class="fi-btn fi-btn--ghost fi-btn--sm ai-preset-btn" data-ai-preset="custom">انتخاب دستی</button>
    </div>

    <div style="display:flex;flex-direction:column;gap:10px;">
      <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
        <input type="checkbox" id="expIncludePages" checked>
        <span><strong>متن، سئو و تصاویر برگه‌ها</strong> (<?= (int)$counts['pages'] ?> صفحه)</span>
      </label>

      <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
        <input type="checkbox" id="expIncludeBlog" checked>
        <span><strong>مقالات و تنظیمات وبلاگ</strong> (<?= (int)$counts['blog'] ?> نوشته)</span>
      </label>

      <label style="display:flex;align-items:center;gap:8px;cursor:pointer;<?= $shopOk ? '' : 'opacity:.65;' ?>">
        <input type="checkbox" id="expIncludeShop" <?= $shopOk ? 'checked' : 'disabled' ?>>
        <span><strong>فروشگاه — محصولات و دسته‌بندی‌ها (متن، تصاویر، ویژگی و سئو)</strong> (<?= (int)$counts['shop'] ?> محصول<?php if (!empty($counts['shop_categories'])): ?> · <?= (int)$counts['shop_categories'] ?> دسته‌بندی<?php endif; ?>)</span>
      </label>
      <?php if (!$shopOk): ?>
        <div style="font-size:12px;color:var(--fi-muted);padding-right:24px;">
          برای فعال شدن بهینه‌سازی محصولات فروشگاه، ابتدا دیتابیس SQL را در <a href="/admin/system.php?tab=db" style="color:var(--fi-primary);font-weight:700;">تنظیمات دیتابیس</a> فعال کنید.
        </div>
      <?php endif; ?>

      <label style="display:flex;align-items:center;gap:8px;cursor:pointer;<?= $zipOk ? '' : 'opacity:.6;' ?>">
        <input type="checkbox" id="expIncludeImages" <?= $zipOk ? '' : 'disabled' ?>>
        <span><strong>همراه با فایل تصاویر (بسته ZIP)</strong> — شامل عکس برگه‌ها، وبلاگ و محصولات فروشگاه برای ویرایش یا تعویض گروهی<?= $zipOk ? '' : ' (نیازمند فعال بودن ZipArchive در هاست)' ?></span>
      </label>

      <details style="margin-top:4px;border:1px solid var(--fi-border);border-radius:10px;padding:10px 12px;background:var(--fi-surface-alt, transparent);">
        <summary style="cursor:pointer;font-weight:700;font-size:13px;">انتخاب جزئی‌تر (دیدگاه‌ها، کمپین‌ها و انتخاب تک‌تک صفحات)</summary>
        <div style="display:flex;flex-direction:column;gap:10px;margin-top:10px;">
          <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
            <input type="checkbox" id="expIncludeReviews">
            <span><strong>دیدگاه‌ها و نظرات کاربران</strong> (<?= (int)$counts['reviews'] ?> دیدگاه — ویرایش، پاسخ‌دهی یا افزودن)</span>
          </label>

          <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
            <input type="checkbox" id="expIncludeCampaigns">
            <span><strong>بنرها و کمپین‌های تبلیغاتی</strong> (<?= (int)$counts['campaigns'] ?> کمپین)</span>
          </label>

          <?php if (!empty($pages)): ?>
          <div id="expPagesBox" style="max-height:170px;overflow:auto;border:1px solid var(--fi-border);border-radius:10px;padding:10px;background:var(--fi-surface);display:flex;flex-direction:column;gap:6px;">
            <div style="display:flex;justify-content:space-between;align-items:center;font-size:12px;color:var(--fi-muted);margin-bottom:4px;">
              <span>انتخاب صفحات خاص (خالی = همه صفحات):</span>
              <button type="button" class="fi-btn fi-btn--ghost fi-btn--sm" id="btnToggleAllPages">انتخاب / لغو همه</button>
            </div>
            <?php foreach ($pages as $pg): ?>
            <label style="display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:13px;cursor:pointer;">
              <span style="display:flex;align-items:center;gap:6px;">
                <input type="checkbox" class="exp-page-cb" value="<?= $e($pg['page']) ?>">
                <code dir="ltr"><?= $e($pg['page']) ?></code>
              </span>
              <span style="font-size:11px;color:var(--fi-muted);"><?= (int)$pg['content_count'] ?> متن · <?= (int)$pg['image_count'] ?> تصویر<?= $pg['has_seo'] ? ' · سئو' : '' ?></span>
            </label>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </details>

      <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px;">
        <button type="button" class="fi-btn fi-btn--primary" id="btnExportPack"><?= fi_icon('download', 15) ?><span>دانلود فایل آماده برای هوش مصنوعی</span></button>
        <button type="button" class="fi-btn fi-btn--secondary" id="btnCopyAiPrompt"><?= fi_icon('copy', 15) ?><span>کپی پرامپت راهنما</span></button>
      </div>

      <details style="margin-top:4px;border:1px solid var(--fi-border);border-radius:10px;padding:10px 12px;">
        <summary style="cursor:pointer;font-weight:600;font-size:13px;">مشاهده متن پرامپت راهنما</summary>
        <textarea id="aiSyncPromptBox" readonly rows="10" style="width:100%;margin-top:8px;font-family:inherit;font-size:12px;line-height:1.7;border:1px solid var(--fi-border);border-radius:8px;padding:10px;background:var(--fi-surface-alt, var(--fi-bg));color:var(--fi-text);"><?= $e($defaultPrompt) ?></textarea>
      </details>
    </div>
  </section>

  <!-- قدم ۲: بارگذاری خروجی هوش مصنوعی و پیش‌نمایش امن -->
  <section class="fi-card">
    <div class="fi-card-hd">
      <div>
        <h2 class="fi-card-title">قدم ۲: بارگذاری خروجی هوش مصنوعی و پیش‌نمایش تغییرات</h2>
        <p class="fi-card-sub">حالت امن: بخش‌هایی که در خروجی هوش مصنوعی نباشند دست‌نخورده می‌مانند و پیش از اعمال نهایی، نسخه پشتیبان خودکار ذخیره می‌شود.</p>
      </div>
      <span class="fi-badge fi-badge--ok">پشتیبان خودکار</span>
    </div>

    <div style="display:flex;flex-direction:column;gap:12px;">
      <label class="fi-field">
        <span>آپلود فایل خروجی هوش مصنوعی (فایل <code>.json</code> یا بسته <code>.zip</code>)</span>
        <input type="file" id="impPackFile" accept=".json,.zip,application/json,application/zip">
      </label>

      <details style="border:1px solid var(--fi-border);border-radius:10px;padding:10px 12px;">
        <summary style="cursor:pointer;font-weight:600;font-size:13px;">یا چسباندن مستقیم متن خروجی هوش مصنوعی (اختیاری)</summary>
        <label class="fi-field" style="margin-top:10px;">
          <textarea id="impRawJson" rows="6" dir="ltr" placeholder='{"pages":{...},"shop":{"products":[...],"categories":[...]}}' style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;"></textarea>
        </label>
      </details>

      <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
        <button type="button" class="fi-btn fi-btn--secondary" id="btnAnalyzePack"><?= fi_icon('search', 15) ?><span>بررسی و پیش‌نمایش تغییرات</span></button>
        <button type="button" class="fi-btn fi-btn--primary" id="btnApplyPack" disabled><?= fi_icon('check-circle', 15) ?><span>تایید و اعمال نهایی روی سایت</span></button>
      </div>
      <div id="aiApplyHint" style="font-size:12px;color:var(--fi-muted);">ابتدا فایل خروجی هوش مصنوعی را بررسی کنید تا دکمه «تایید و اعمال نهایی» فعال شود.</div>

      <div id="diffPreviewBox" style="display:none;border:1px solid var(--fi-border);border-radius:10px;padding:12px;background:var(--fi-surface-alt, var(--fi-bg));">
        <div id="diffSummaryGrid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(105px,1fr));gap:8px;margin-bottom:10px;"></div>
        <div id="diffWarningsBox" style="display:none;margin-bottom:10px;padding:10px;border-radius:8px;border:1px solid var(--fi-warn, #f59e0b);font-size:12px;"></div>
        <div style="max-height:280px;overflow:auto;">
          <table class="fi-table" style="width:100%;font-size:12px;">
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

  <!-- بخش مستقل: نسخه‌های پشتیبان خودکار و بازگشت یک‌کلیکی -->
  <section class="fi-card">
    <div class="fi-card-hd">
      <div>
        <h2 class="fi-card-title">نسخه‌های پشتیبان خودکار (بازگشت یک‌کلیکی)</h2>
        <p class="fi-card-sub">پیش از هر بار اعمال تغییرات، یک پشتیبان سبک از صفحات، وبلاگ، سئو و فروشگاه ذخیره می‌شود تا در صورت نیاز فوراً به حالت قبل برگردید.</p>
      </div>
      <span class="fi-badge fi-badge--neutral" id="snapCountBadge"><?= count($snapshots) ?> نسخه</span>
    </div>

    <div style="overflow:auto;">
      <table class="fi-table" style="width:100%;font-size:13px;">
        <thead>
          <tr>
            <th>شناسه پشتیبان</th>
            <th>زمان ذخیره</th>
            <th>حجم</th>
            <th style="width:160px;">عملیات</th>
          </tr>
        </thead>
        <tbody id="snapshotsBody">
          <?php if (empty($snapshots)): ?>
          <tr><td colspan="4" style="text-align:center;color:var(--fi-muted);">هنوز نسخه پشتیبانی ثبت نشده است؛ با اولین اعمال تغییرات به‌صورت خودکار ذخیره می‌شود.</td></tr>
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
</main>
<script src="/assets/ai-sync.js?v=<?= urlencode(FASTILIE_VERSION) ?>"></script>
<?php fi_admin_shell_end(); ?>
