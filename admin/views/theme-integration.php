<?php
declare(strict_types=1);
/**
 * View Partial: Unified Designer & AI Prompt Hub (Tab 3 in admin/site.php)
 */
$tbBridge = fi_theme_bridge_read(FASTILIE_ROOT);
$tbMatrix = fi_theme_bridge_status_matrix(FASTILIE_ROOT);
$tbPrompts = fi_theme_bridge_master_prompts();
$tbHasIndex = is_file(FASTILIE_ROOT . '/index.html');
$tbShopEnabled = function_exists('fi_module_enabled') && fi_module_enabled('shop');
$tbDefaultPromptKey = $tbShopEnabled ? 'shop' : 'corporate';
$tbDefaultPrompt = $tbPrompts[$tbDefaultPromptKey] ?? ($tbPrompts['corporate'] ?? '');
?>
<section class="panel fi-card" id="theme-integration">
  <div class="fi-ti-head">
    <div class="fi-flex-between fi-mb-8">
      <h2 class="fi-m-0">دستیار پرامپت آماده برای هوش مصنوعی</h2>
      <?php if (function_exists('fi_admin_role') && fi_admin_role() === 'owner'): ?>
        <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/site.php?tab=module-dev">راهنمای توسعه‌دهندگان</a>
      <?php endif; ?>
    </div>
    <p class="fi-ti-sub">نوع قالب یا صفحه را انتخاب کنید و متن آماده را به هوش مصنوعی بدهید تا ظاهر سایت شما بدون کدنویسی دستی به فستی‌لای متصل شود.</p>
  </div>

  <div class="prompt-tabs" id="tbPromptTabs" role="tablist">
    <button type="button" class="prompt-tab<?= $tbDefaultPromptKey === 'corporate' ? ' active' : '' ?>" data-tb-prompt="corporate">قالب شرکتی و شخصی</button>
    <button type="button" class="prompt-tab" data-tb-prompt="blog">قالب وبلاگ و مقاله</button>
    <?php if ($tbShopEnabled): ?>
      <button type="button" class="prompt-tab<?= $tbDefaultPromptKey === 'shop' ? ' active' : '' ?>" data-tb-prompt="shop">قالب فروشگاهی کامل</button>
    <?php endif; ?>
    <button type="button" class="prompt-tab" data-tb-prompt="snippet_page">تک‌صفحه (لندینگ / خدمات)</button>
    <button type="button" class="prompt-tab" data-tb-prompt="snippet_form">فرم تماس و مشاوره</button>
    <button type="button" class="prompt-tab" data-tb-prompt="snippet_auth">ورود، ثبت‌نام و حساب کاربری</button>
  </div>

  <textarea id="tbPromptBox" class="fi-textarea fi-ti-prompt prompt-box" readonly><?= $e($tbDefaultPrompt) ?></textarea>
  <script type="application/json" id="tbPromptsJson" nonce="<?= fi_csp_nonce() ?>"><?= str_replace('</', '<\/', (string)json_encode($tbPrompts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></script>

  <div class="fi-ti-actions">
    <span class="status">اتصال امکانات پویا هنگام انتشار قالب به‌صورت خودکار انجام می‌شود.</span>
    <button type="button" class="fi-btn fi-btn--primary" id="tbCopyPromptBtn">کپی پرامپت آماده</button>
  </div>

  <h2 class="fi-ti-section-title">وضعیت صفحات پویا (وبلاگ<?= $tbShopEnabled ? ' و فروشگاه' : '' ?>)</h2>
  <div class="fi-table-wrap fi-ti-table-wrap">
    <table class="fi-table fi-zebra">
      <thead>
        <tr>
          <th>بخش</th>
          <th>صفحه</th>
          <th>نشانی</th>
          <th>فایل قالب اختصاصی</th>
          <th>وضعیت فعلی</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($tbMatrix as $row): ?>
          <tr>
            <td><span class="fi-badge fi-badge--neutral"><?= $e($row['group']) ?></span></td>
            <td><b><?= $e($row['title']) ?></b></td>
            <td dir="ltr" class="fi-dir-ltr"><code><?= $e($row['url']) ?></code></td>
            <td dir="ltr" class="fi-dir-ltr fi-ti-override"><?= $e($row['override_hint']) ?></td>
            <td class="fi-nowrap-actions">
              <?php if ($row['mode'] === 'custom'): ?>
                <span class="fi-badge fi-badge--ok">قالب اختصاصی (<?= $e($row['matched']) ?>)</span>
              <?php elseif ($row['mode'] === 'synced'): ?>
                <span class="fi-badge fi-badge--ok"><?= $row['focused'] ? 'پیش‌فرض متمرکز + رنگ برند' : 'پیش‌فرض + همگام با برند و منو' ?></span>
              <?php else: ?>
                <span class="fi-badge fi-badge--neutral">پیش‌فرض فستی‌لای</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div id="tbNotice" class="msg-box" role="status" aria-live="polite"></div>

  <?php if (!empty($tbBridge['enabled'])): ?>
    <div class="fi-band-ok">
      <div class="fi-band-ok-row">
        <div>
          <b>همگام‌سازی برند و منو برای صفحات پیش‌فرض فعال است</b>
          <?php if (!empty($tbBridge['synced_at'])): ?>
            <span class="fi-muted-sm fi-tabular"> (آخرین بروزرسانی: <?= $e($fmtDate($tbBridge['synced_at'])) ?>)</span>
          <?php endif; ?>
        </div>
        <div class="actions fi-row-actions fi-nowrap-actions">
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="tbSyncBtn"<?= $tbHasIndex ? '' : ' disabled' ?>>بروزرسانی از صفحه اصلی</button>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="tbResetBtn">بازگشت به پیش‌فرض</button>
        </div>
      </div>
      <div class="fi-band-meta">
        <span class="fi-badge fi-badge--neutral">برند: <b><?= $e($tbBridge['site_name'] ?: '—') ?></b></span>
        <span class="fi-badge fi-badge--neutral fi-tabular">لینک‌های منو: <b><?= count($tbBridge['nav_links']) ?></b></span>
        <span class="fi-badge fi-badge--neutral fi-tabular">لینک‌های فوتر: <b><?= count($tbBridge['footer_links']) ?></b></span>
        <?php if (!empty($tbBridge['primary'])): ?>
          <span class="fi-badge fi-badge--neutral">رنگ برند: <code dir="ltr"><?= $e($tbBridge['primary']) ?></code></span>
        <?php endif; ?>
      </div>
    </div>
  <?php else: ?>
    <details class="fi-ti-details">
      <summary>همگام‌سازی اختیاری هدر و فوتر روی صفحات پیش‌فرض (در صورت نیاز)</summary>
      <p>اگر صفحات سایت شما به‌درستی نمایش داده می‌شوند، نیازی به این گزینه نیست. این ابزار زمانی کاربرد دارد که بخواهید لوگو، منو و فوتر صفحه اصلی را روی صفحات پیش‌فرض وبلاگ<?= $tbShopEnabled ? ' و فروشگاه' : '' ?> اعمال کنید.</p>
      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="tbSyncBtn"<?= $tbHasIndex ? '' : ' disabled' ?>>همگام‌سازی هدر، منو و فوتر</button>
    </details>
  <?php endif; ?>
</section>
