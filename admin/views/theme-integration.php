<?php
declare(strict_types=1);
/**
 * View Partial: Unified Designer & AI Prompt Hub (Tab 3 in admin/site.php)
 * مرکز طراح و پرامپت AI: پرامپت جامع یکپارچه + وضعیت صفحات پویا + همگام‌سازی اختیاری هدر/فوتر
 */
$tbBridge = fi_theme_bridge_read(FASTILIE_ROOT);
$tbMatrix = fi_theme_bridge_status_matrix(FASTILIE_ROOT);
$tbPrompts = fi_theme_bridge_master_prompts();
$tbHasIndex = is_file(FASTILIE_ROOT . '/index.html');
$tbShopEnabled = function_exists('fi_module_enabled') && fi_module_enabled('shop');
$tbDefaultPromptKey = $tbShopEnabled ? 'shop' : 'corporate';
$tbDefaultPrompt = $tbPrompts[$tbDefaultPromptKey] ?? ($tbPrompts['corporate'] ?? '');
?>
<section class="panel" id="theme-integration">
  <div style="margin-bottom:16px">
    <h1 style="margin:0 0 6px">دستیار پرامپت آماده برای هوش مصنوعی</h1>
    <p style="margin:0">نوع قالب یا صفحه را انتخاب کنید و پرامپت را به هوش مصنوعی (ChatGPT، Claude یا Gemini) بدهید تا خروجی HTML بدون نیاز به کدنویسی دستی به فستی‌لای متصل شود.</p>
  </div>

  <div class="prompt-tabs" id="tbPromptTabs" role="tablist">
    <button type="button" class="prompt-tab<?= $tbDefaultPromptKey === 'corporate' ? ' active' : '' ?>" data-tb-prompt="corporate">قالب شرکتی و شخصی</button>
    <button type="button" class="prompt-tab" data-tb-prompt="blog">قالب وبلاگ و مقاله</button>
    <?php if ($tbShopEnabled): ?>
      <button type="button" class="prompt-tab<?= $tbDefaultPromptKey === 'shop' ? ' active' : '' ?>" data-tb-prompt="shop">قالب فروشگاهی کامل</button>
    <?php endif; ?>
    <button type="button" class="prompt-tab" data-tb-prompt="snippet_page">تک‌صفحه (لندینگ / خدمات)</button>
    <button type="button" class="prompt-tab" data-tb-prompt="snippet_form">فرم تماس / مشاوره</button>
    <button type="button" class="prompt-tab" data-tb-prompt="snippet_auth">ورود، ثبت‌نام و پروفایل</button>
  </div>
  <textarea id="tbPromptBox" class="prompt-box" readonly style="min-height:185px"><?= $e($tbDefaultPrompt) ?></textarea>
  <script type="application/json" id="tbPromptsJson" nonce="<?= fi_csp_nonce() ?>"><?= str_replace('</', '<\/', (string)json_encode($tbPrompts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></script>
  <div class="actions" style="justify-content:space-between;margin-top:10px;margin-bottom:22px">
    <span class="status">اسکریپت‌های فستی‌لای (client.js و auth.js) هنگام انتشار به‌صورت خودکار تزریق می‌شوند.</span>
    <button type="button" class="fi-btn fi-btn--primary" id="tbCopyPromptBtn">کپی پرامپت آماده</button>
  </div>

  <h2 style="margin:18px 0 10px">وضعیت صفحات پویا (وبلاگ<?= $tbShopEnabled ? ' و فروشگاه' : '' ?>)</h2>
  <div class="fi-table-wrap" style="margin-bottom:16px">
    <table class="fi-table fi-zebra">
      <thead>
        <tr>
          <th>بخش</th>
          <th>صفحه</th>
          <th>آدرس</th>
          <th>فایل قالب اختصاصی</th>
          <th>وضعیت فعلی</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($tbMatrix as $row): ?>
          <tr>
            <td><span class="fi-badge fi-badge--neutral"><?= $e($row['group']) ?></span></td>
            <td><b><?= $e($row['title']) ?></b></td>
            <td dir="ltr"><code><?= $e($row['url']) ?></code></td>
            <td dir="ltr" style="font-size:11px;color:var(--fi-muted)"><?= $e($row['override_hint']) ?></td>
            <td>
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
    <div style="padding:14px 16px;border:1px solid var(--fi-ok-bd);background:var(--fi-ok-bg);border-radius:12px;font-size:12.5px;line-height:1.8">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
        <div>
          <b>همگام‌سازی برند و منو برای صفحات پیش‌فرض فعال است</b>
          <?php if (!empty($tbBridge['synced_at'])): ?>
            <span style="color:var(--fi-muted)">(آخرین بروزرسانی: <?= $e($fmtDate($tbBridge['synced_at'])) ?>)</span>
          <?php endif; ?>
        </div>
        <div class="actions fi-row-actions">
          <button type="button" class="btn-secondary" id="tbSyncBtn"<?= $tbHasIndex ? '' : ' disabled' ?>>بروزرسانی از index.html</button>
          <button type="button" class="btn-secondary" id="tbResetBtn">بازگشت به پیش‌فرض</button>
        </div>
      </div>
      <div class="meta-row" style="margin:10px 0 0">
        <span class="meta-pill">برند: <b><?= $e($tbBridge['site_name'] ?: '—') ?></b></span>
        <span class="meta-pill">لینک‌های منو: <b><?= count($tbBridge['nav_links']) ?></b></span>
        <span class="meta-pill">لینک‌های فوتر: <b><?= count($tbBridge['footer_links']) ?></b></span>
        <?php if (!empty($tbBridge['primary'])): ?>
          <span class="meta-pill" style="display:inline-flex;align-items:center;gap:6px">رنگ برند: <span style="width:12px;height:12px;border-radius:4px;background:<?= $e($tbBridge['primary']) ?>;display:inline-block"></span><code dir="ltr"><?= $e($tbBridge['primary']) ?></code></span>
        <?php endif; ?>
      </div>
    </div>
  <?php else: ?>
    <details class="fi-subbox" style="padding:12px 14px">
      <summary style="cursor:pointer;font-weight:700;font-size:12.5px">همگام‌سازی اختیاری هدر و فوتر روی صفحات پیش‌فرض (فقط در صورت نیاز)</summary>
      <p style="margin:10px 0 12px;font-size:12.5px;line-height:1.8;color:var(--fi-muted)">
        اگر صفحات سایت شما به‌درستی نمایش داده می‌شوند، نیازی به این گزینه نیست. این ابزار فقط زمانی کاربرد دارد که بخواهید لوگو، منو و فوتر <code>index.html</code> را روی صفحات پیش‌فرض وبلاگ<?= $tbShopEnabled ? ' و فروشگاه' : '' ?> اعمال کنید.
      </p>
      <button type="button" class="btn-secondary" id="tbSyncBtn"<?= $tbHasIndex ? '' : ' disabled' ?>>همگام‌سازی هدر، منو و فوتر از index.html</button>
    </details>
  <?php endif; ?>

</section>
