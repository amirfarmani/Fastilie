<?php
declare(strict_types=1);
/**
 * View Partial: Dedicated Owner-Only PHP Module Development Contract & AI Prompt Tab (Tab 4 in admin/site.php)
 * Strictly separated from HTML Theme prompts and rendered ONLY for the site owner.
 */
if (!function_exists('fi_admin_role') || fi_admin_role() !== 'owner') {
  return;
}
$devModulePrompt = (string)(($tbPrompts['module_dev'] ?? '') ?: (function_exists('fi_theme_bridge_master_prompts') ? (fi_theme_bridge_master_prompts()['module_dev'] ?? '') : ''));
?>
<section class="panel" id="dev-module-prompt">
  <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:10px;margin-bottom:14px">
    <div>
      <h1 style="margin:0 0 6px">توسعه ماژول PHP (قرارداد و پرامپت AI)</h1>
      <p style="margin:0;color:var(--fi-muted);font-size:13px">ویژه <b>مالک کل (Owner)</b> و برنامه‌نویسان برای ساخت ماژول‌های مستقل (مانند رزرو نوبت) مطابق <code>docs/MODULE-CONTRACT.md</code> و الگوی <code>docs/starter-module/</code>.</p>
    </div>
    <span class="fi-badge fi-badge--danger">پیشرفته — فقط مالک سایت</span>
  </div>

  <div style="padding:13px 15px;border:1px solid var(--fi-danger-bd);background:var(--fi-danger-bg);color:var(--fi-danger-fg);border-radius:10px;font-size:12.5px;line-height:1.85;margin-bottom:16px">
    <b>هشدار امنیتی مهم:</b> برخلاف قالب‌های HTML، ماژول‌ها حاوی کد اجرایی PHP روی سرور هستند. خروجی هوش مصنوعی را <b>قبل از آپلود ZIP حتماً از نظر امنیتی (احراز هویت، CSRF، گارد <code>fi_require_module_enabled</code> و دسترسی‌ها) بررسی کنید</b>. نصب و حذف ماژول فقط برای نقش مالک کل و پس از تأیید هویت مجدد (Re-Auth) فعال است.
  </div>

  <textarea id="devModulePromptBox" class="prompt-box" readonly style="min-height:240px"><?= $e($devModulePrompt) ?></textarea>
  <div class="actions" style="justify-content:space-between;margin-top:12px;flex-wrap:wrap;gap:8px">
    <a href="/admin/system.php?tab=db#moduleInstallBox" class="fi-btn fi-btn--secondary">رفتن به نصب و مدیریت ماژول‌ها در تنظیمات</a>
    <button type="button" class="fi-btn fi-btn--primary" id="devCopyModulePromptBtn">کپی پرامپت ساخت ماژول</button>
  </div>
</section>
