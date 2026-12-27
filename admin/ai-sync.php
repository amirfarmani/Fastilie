<?php
declare(strict_types=1);

require dirname(__DIR__) . '/core.php';
require_once dirname(__DIR__) . '/ai-sync-manager.php';

fi_require_perm_page('content');
require_once __DIR__ . '/layout.php';

$pages = fi_ai_sync_list_pages(FASTILIE_ROOT);
$counts = fi_ai_sync_scope_counts(FASTILIE_ROOT);
$snapshots = fi_ai_sync_list_snapshots(FASTILIE_ROOT);
$zipOk = class_exists(ZipArchive::class);
$defaultPrompt = fi_ai_sync_default_prompt();
$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

fi_admin_shell_start('همگام‌سازی محتوا با AI', 'ai-sync', [
  'subtitle' => 'خروجی تمیز محتوا، وبلاگ، دیدگاه‌ها، کمپین‌ها و متن محصولات ← بهینه‌سازی در هر هوش مصنوعی بدون API Key ← پیش‌نمایش و اعمال امن',
]);
?>
<main>
  <div id="aiSyncNotice" class="fi-notice" role="status" aria-live="polite"></div>

  <div class="fi-grid-2" style="align-items:start;">
    <!-- STEP 1: EXPORT -->
    <section class="fi-card">
      <div class="fi-card-hd">
        <div>
          <h2 class="fi-card-title">۱. دریافت بسته محتوایی (Export)</h2>
          <p class="fi-card-sub">بخش‌های دلخواه را انتخاب کنید و فایل را مستقیم به Gemini، ChatGPT یا Claude بدهید.</p>
        </div>
        <span class="fi-badge fi-badge--info">اسکیما 1.2</span>
      </div>

      <div style="display:flex;flex-direction:column;gap:12px;">
        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
          <input type="checkbox" id="expIncludePages" checked>
          <span><strong>متن، سئو و تصاویر برگه‌ها / لندینگ‌ها</strong> (<?= (int)$counts['pages'] ?> صفحه)</span>
        </label>

        <?php if (!empty($pages)): ?>
        <div id="expPagesBox" style="max-height:170px;overflow:auto;border:1px solid var(--fi-border);border-radius:10px;padding:10px;background:var(--fi-bg-subtle, var(--fi-surface-2));display:flex;flex-direction:column;gap:6px;">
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

        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
          <input type="checkbox" id="expIncludeBlog" checked>
          <span><strong>مقالات و تنظیمات وبلاگ</strong> (<?= (int)$counts['blog'] ?> نوشته)</span>
        </label>

        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
          <input type="checkbox" id="expIncludeReviews">
          <span><strong>دیدگاه‌ها و نظرات کاربران</strong> (<?= (int)$counts['reviews'] ?> دیدگاه — ویرایش، پاسخ‌دهی یا افزودن)</span>
        </label>

        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
          <input type="checkbox" id="expIncludeCampaigns">
          <span><strong>بنرها و کمپین‌های تبلیغاتی</strong> (<?= (int)$counts['campaigns'] ?> کمپین)</span>
        </label>

        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;<?= $counts['shop_available'] ? '' : 'opacity:.55;' ?>">
          <input type="checkbox" id="expIncludeShop" <?= $counts['shop_available'] ? '' : 'disabled' ?>>
          <span><strong>محصولات فروشگاه — فقط متن، ویژگی و سئو</strong> (<?= (int)$counts['shop'] ?> محصول<?= $counts['shop_available'] ? ' · قیمت/موجودی قفل امنیتی دارد' : ' · نیازمند حالت فروشگاهی/SQL' ?>)</span>
        </label>

        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;<?= $zipOk ? '' : 'opacity:.55;' ?>">
          <input type="checkbox" id="expIncludeImages" <?= $zipOk ? '' : 'disabled' ?>>
          <span><strong>خروجی ZIP همراه با فایل تصاویر</strong> (برای ویرایش یا تعویض عکس‌ها)<?= $zipOk ? '' : ' — نیازمند افزونه ZipArchive' ?></span>
        </label>

        <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:6px;">
          <button type="button" class="fi-btn fi-btn--primary" id="btnExportPack"><?= fi_icon('download', 15) ?><span>دانلود بسته محتوایی</span></button>
          <button type="button" class="fi-btn fi-btn--secondary" id="btnCopyAiPrompt"><?= fi_icon('copy', 15) ?><span>کپی پرامپت راهنمای AI</span></button>
        </div>

        <details style="margin-top:6px;border:1px solid var(--fi-border);border-radius:10px;padding:10px;">
          <summary style="cursor:pointer;font-weight:600;font-size:13px;">مشاهده پرامپت راهنمای آماده برای هوش مصنوعی</summary>
          <textarea id="aiSyncPromptBox" readonly rows="10" style="width:100%;margin-top:8px;font-family:inherit;font-size:12px;line-height:1.7;border:1px solid var(--fi-border);border-radius:8px;padding:10px;background:var(--fi-bg-subtle, var(--fi-surface-2));color:var(--fi-text);"><?= $e($defaultPrompt) ?></textarea>
        </details>
      </div>
    </section>

    <!-- STEP 2: IMPORT (DRY-RUN -> APPLY) -->
    <section class="fi-card">
      <div class="fi-card-hd">
        <div>
          <h2 class="fi-card-title">۲. بارگذاری خروجی AI و پیش‌نمایش امن (Import)</h2>
          <p class="fi-card-sub">حالت Patch امن: موارد غایب در خروجی AI هرگز حذف نمی‌شوند و پیش از اعمال بکاپ خودکار گرفته می‌شود.</p>
        </div>
        <span class="fi-badge fi-badge--ok">Dry-Run + بکاپ</span>
      </div>

      <div style="display:flex;flex-direction:column;gap:12px;">
        <label class="fi-field">
          <span>آپلود فایل خروجی هوش مصنوعی (<code>pack.json</code> یا آرشیو <code>.zip</code>)</span>
          <input type="file" id="impPackFile" accept=".json,.zip,application/json,application/zip">
        </label>

        <label class="fi-field">
          <span>یا جای‌گذاری مستقیم متن JSON خروجی هوش مصنوعی</span>
          <textarea id="impRawJson" rows="6" dir="ltr" placeholder='{"schema_version":"1.2","pages":{...}}' style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;"></textarea>
        </label>

        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
          <button type="button" class="fi-btn fi-btn--secondary" id="btnAnalyzePack"><?= fi_icon('search', 15) ?><span>مرحله ۱: بررسی و پیش‌نمایش تغییرات</span></button>
          <button type="button" class="fi-btn fi-btn--primary" id="btnApplyPack" disabled><?= fi_icon('check-circle', 15) ?><span>مرحله ۲: تایید و اعمال نهایی</span></button>
        </div>

        <div id="diffPreviewBox" style="display:none;border:1px solid var(--fi-border);border-radius:10px;padding:12px;background:var(--fi-bg-subtle, var(--fi-surface-2));">
          <div id="diffSummaryGrid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(105px,1fr));gap:8px;margin-bottom:10px;"></div>
          <div id="diffWarningsBox" style="display:none;margin-bottom:10px;padding:10px;border-radius:8px;border:1px solid var(--fi-warn, #f59e0b);font-size:12px;"></div>
          <div style="max-height:260px;overflow:auto;">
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
  </div>

  <!-- STEP 3: AUTOMATIC SNAPSHOTS & 1-CLICK ROLLBACK -->
  <section class="fi-card" style="margin-top:16px;">
    <div class="fi-card-hd">
      <div>
        <h2 class="fi-card-title">۳. اسنپ‌شات‌های خودکار و بازگشت یک‌کلیکی (Rollback)</h2>
        <p class="fi-card-sub">پیش از هر بار اعمال تغییرات AI، یک نسخه پشتیبان سبک ذخیره می‌شود تا در صورت نیاز فوراً به حالت قبل برگردید.</p>
      </div>
      <span class="fi-badge fi-badge--muted" id="snapCountBadge"><?= count($snapshots) ?> نسخه</span>
    </div>

    <div style="overflow:auto;">
      <table class="fi-table" style="width:100%;font-size:13px;">
        <thead>
          <tr>
            <th>شناسه اسنپ‌شات</th>
            <th>تاریخ ایجاد (UTC)</th>
            <th>حجم</th>
            <th style="width:160px;">عملیات</th>
          </tr>
        </thead>
        <tbody id="snapshotsBody">
          <?php if (empty($snapshots)): ?>
          <tr><td colspan="4" style="text-align:center;color:var(--fi-muted);">هنوز اسنپ‌شاتی ثبت نشده است؛ پس از اولین اعمال تغییرات به‌صورت خودکار ساخته می‌شود.</td></tr>
          <?php else: ?>
            <?php foreach ($snapshots as $s): ?>
            <tr>
              <td><code dir="ltr"><?= $e($s['id']) ?></code></td>
              <td dir="ltr"><?= $e($s['created_at']) ?></td>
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
