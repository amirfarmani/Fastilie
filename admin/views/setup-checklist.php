<?php
declare(strict_types=1);

/**
 * Guided Setup Checklist for Fastilie Executive Dashboard (UX Phase 2 — v0.9.4.4, Guided Return Bar v0.9.7.2).
 * Computes real, dynamic, RBAC-aware completion state with direct action links.
 */

if (!function_exists('fi_checklist_append_param')) {
  function fi_checklist_append_param(string $href): string {
    if (str_contains($href, 'from=checklist')) return $href;
    return $href . (str_contains($href, '?') ? '&' : '?') . 'from=checklist';
  }
}

if (!function_exists('fi_dashboard_setup_checklist')) {
  function fi_dashboard_setup_checklist(string $root = FASTILIE_ROOT): array {
    $r = rtrim($root, '/');
    $can = static fn(string $perm): bool => !function_exists('fi_admin_can') || fi_admin_can($perm);
    $items = [];

    if ($can('site')) {
      $homeFile = $r . '/index.html';
      $hasHome = is_file($homeFile) && (int)@filesize($homeFile) > 200;
      $items[] = [
        'id' => 'site_home',
        'nav' => 'site',
        'title' => 'نصب یا آپلود قالب صفحه اصلی سایت',
        'desc' => 'قالب HTML یا بسته ZIP سایت خود را متصل و منتشر کنید.',
        'done' => $hasHome,
        'href' => '/admin/site.php?tab=upload',
        'cta' => 'تنظیم قالب',
      ];
    }

    if ($can('settings')) {
      $hasFont = false;
      if (!function_exists('fi_fonts_read') && is_file(dirname(__DIR__, 2) . '/fonts-manager.php')) {
        require_once dirname(__DIR__, 2) . '/fonts-manager.php';
      }
      if (function_exists('fi_fonts_read')) {
        $fc = fi_fonts_read($r);
        $hasFont = !empty($fc['updated_at']) || !empty($fc['custom_fonts']) || (($fc['site_font'] ?? '') !== '');
      }
      $items[] = [
        'id' => 'fonts',
        'nav' => 'fonts',
        'title' => 'انتخاب فونت فارسی پنل و سایت',
        'desc' => 'فونت استاندارد یا اختصاصی WOFF2/TTF برند خود را فعال کنید.',
        'done' => $hasFont,
        'href' => '/admin/fonts.php',
        'cta' => 'تنظیم فونت',
      ];
    }

    if ($can('seo')) {
      $hasSeo = false;
      if (!function_exists('fi_seo_read') && is_file(dirname(__DIR__, 2) . '/seo-manager.php')) {
        require_once dirname(__DIR__, 2) . '/seo-manager.php';
      }
      if (function_exists('fi_seo_read')) {
        $seo = fi_seo_read($r);
        $hasSeo = !empty($seo['pages']) || trim((string)($seo['site_name'] ?? '')) !== '' || trim((string)($seo['default_description'] ?? '')) !== '';
      }
      $items[] = [
        'id' => 'seo',
        'nav' => 'seo',
        'title' => 'تنظیم سئوی پایه و متاتگ‌ها',
        'desc' => 'عنوان سئو، توضیحات متا یا ریدایرکت‌های ۳۰۱ را مشخص کنید.',
        'done' => $hasSeo,
        'href' => '/admin/seo.php',
        'cta' => 'تنظیم سئو',
      ];
    }

    if ($can('shop') && (!function_exists('fi_module_enabled') || fi_module_enabled('shop', $r)) && function_exists('fi_db_is_sql') && fi_db_is_sql($r)) {
      $hasProd = false;
      try {
        $pdo = fi_db($r);
        $tProducts = fi_db_table('shop_products', $r);
        $hasProd = (int)$pdo->query("SELECT COUNT(*) FROM {$tProducts}")->fetchColumn() > 0;
      } catch (Throwable $e) {}
      $items[] = [
        'id' => 'shop_product',
        'nav' => 'shop',
        'title' => 'ثبت اولین محصول فروشگاه',
        'desc' => 'اولین محصول فیزیکی یا دانلودی را با قیمت و موجودی ایجاد کنید.',
        'done' => $hasProd,
        'href' => '/modules/shop/admin.php?tab=products',
        'cta' => 'افزودن محصول',
      ];
    }

    if ($can('settings')) {
      $has2fa = function_exists('fi_admin_totp_any_enabled') && fi_admin_totp_any_enabled($r);
      $items[] = [
        'id' => 'security_2fa',
        'nav' => 'system',
        'tab' => 'security',
        'title' => 'فعال‌سازی ورود دومرحله‌ای (2FA)',
        'desc' => 'امنیت حساب مالک را با کد یک‌بارمصرف Authenticator تقویت کنید.',
        'done' => $has2fa,
        'href' => '/admin/system.php?tab=security',
        'cta' => 'فعال‌سازی 2FA',
      ];

      $hasBackup = false;
      if (function_exists('fi_backup_list')) {
        $hasBackup = count(fi_backup_list($r)) > 0;
      }
      if (!$hasBackup) {
        $hasBackup = !empty(glob($r . '/storage/core-backups/*.zip') ?: []);
      }
      $items[] = [
        'id' => 'backup',
        'nav' => 'system',
        'tab' => 'database',
        'title' => 'تهیه اولین نسخه پشتیبان کامل',
        'desc' => 'پیش از تغییرات بزرگ، یک بکاپ اتمیک از سایت و دیتابیس بگیرید.',
        'done' => $hasBackup,
        'href' => '/admin/system.php?tab=database',
        'cta' => 'بکاپ و دیتابیس',
      ];
    }

    $total = count($items);
    $done = 0;
    foreach ($items as $it) {
      if (!empty($it['done'])) $done++;
    }
    $pct = $total > 0 ? (int)round(($done / $total) * 100) : 100;
    return [
      'items' => $items,
      'done' => $done,
      'total' => $total,
      'percent' => $pct,
      'all_done' => ($total > 0 && $done >= $total),
    ];
  }
}

if (!function_exists('fi_dashboard_render_checklist_nav_bar')) {
  function fi_dashboard_render_checklist_nav_bar(string $activeNav, string $root = FASTILIE_ROOT): void {
    if (($_GET['from'] ?? '') !== 'checklist' || $activeNav === 'dashboard') {
      return;
    }
    $data = fi_dashboard_setup_checklist($root);
    if ($data['total'] === 0) return;
    $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $curTab = (string)($_GET['tab'] ?? '');
    $curIdx = -1;
    foreach ($data['items'] as $idx => $it) {
      if (($it['nav'] ?? '') === $activeNav && (!isset($it['tab']) || $curTab === '' || $it['tab'] === $curTab)) {
        $curIdx = $idx;
        break;
      }
    }
    $nextStep = null;
    foreach ($data['items'] as $idx => $it) {
      if (empty($it['done']) && $idx > $curIdx) { $nextStep = $it; break; }
    }
    if ($nextStep === null) {
      foreach ($data['items'] as $idx => $it) {
        if (empty($it['done']) && $idx !== $curIdx) { $nextStep = $it; break; }
      }
    }
    echo '<nav class="fi-card" id="fiChecklistGuideBar" aria-label="راهنمای چک‌لیست راه‌اندازی" style="margin-bottom:14px;padding:10px 14px;border-color:var(--fi-primary);background:var(--fi-primary-soft);display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">';
    echo '<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">';
    echo '<span class="fi-badge fi-badge--ok">چک‌لیست راه‌اندازی: ' . (int)$data['done'] . ' از ' . (int)$data['total'] . '</span>';
    if ($data['all_done']) {
      echo '<span style="font-size:12.5px;font-weight:700;color:var(--fi-text)">همه گام‌های راه‌اندازی تکمیل شد ✓</span>';
    } elseif ($curIdx >= 0 && !empty($data['items'][$curIdx]['done'])) {
      echo '<span style="font-size:12.5px;font-weight:700;color:var(--fi-text)">این گام انجام شده؛ می‌توانید به گام بعدی بروید.</span>';
    } else {
      echo '<span style="font-size:12.5px;color:var(--fi-text)">پس از ذخیره تنظیمات این صفحه، مستقیماً به گام بعدی بروید یا به داشبورد برگردید.</span>';
    }
    echo '</div><div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">';
    echo '<a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/">→ بازگشت به چک‌لیست داشبورد</a>';
    if ($nextStep !== null) {
      echo '<a class="fi-btn fi-btn--primary fi-btn--sm" href="' . $e(fi_checklist_append_param((string)$nextStep['href'])) . '">گام بعدی: ' . $e($nextStep['cta']) . ' ←</a>';
    }
    echo '</div></nav>' . "\n";
  }
}

if (!function_exists('fi_dashboard_render_setup_checklist')) {
  function fi_dashboard_render_setup_checklist(string $root = FASTILIE_ROOT): void {
    $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $nonce = function_exists('fi_csp_nonce') ? fi_csp_nonce() : '';
    $onboardDone = is_file(rtrim($root, '/') . '/storage/onboarding-done.flag');
    if (!$onboardDone && (!function_exists('fi_admin_can') || fi_admin_can('site'))) {
      echo '<section class="fi-card" id="fiDay1Banner" style="margin-bottom:16px;border-color:var(--fi-primary);background:var(--fi-primary-soft)">';
      echo '<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">';
      echo '<div><h2 class="fi-card-title" style="margin:0 0 4px">چطور می‌خواهید سایتتان را روی فستی‌لای راه‌اندازی کنید؟</h2>';
      echo '<p class="fi-card-sub" style="margin:0">مسیر مناسب خود را انتخاب کنید؛ پس از انتشار سایت این کادر خودکار بسته می‌شود.</p></div>';
      echo '<div style="display:flex;gap:8px;flex-wrap:wrap">';
      echo '<a class="fi-btn fi-btn--primary fi-btn--sm" href="/admin/onboarding.php?path=ai&amp;step=1">ساخت سایت جدید با هوش مصنوعی</a>';
      echo '<a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/onboarding.php?path=wp&amp;step=1">مهاجرت از سایت وردپرسی</a>';
      echo '</div></div></section>';
    }
    $data = fi_dashboard_setup_checklist($root);
    if ($data['total'] === 0 || $data['all_done']) {
      return;
    }
    ?>
<section class="fi-card fi-checklist-card" id="fiSetupChecklist" aria-label="چک‌لیست راه‌اندازی سایت">
  <div class="fi-checklist-hd">
    <div>
      <h2 class="fi-card-title">چک‌لیست راه‌اندازی سریع سایت</h2>
      <p class="fi-card-sub"><?= (int)$data['done'] ?> از <?= (int)$data['total'] ?> گام انجام شده (<?= (int)$data['percent'] ?>٪)</p>
    </div>
    <div class="fi-checklist-actions">
      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="fiChecklistToggle" aria-expanded="true">جمع کردن</button>
      <button type="button" class="fi-btn fi-btn--ghost fi-btn--sm" id="fiChecklistDismiss" title="پنهان‌کردن چک‌لیست">بستن ✕</button>
    </div>
  </div>
  <div class="fi-check-bar" role="progressbar" aria-valuenow="<?= (int)$data['percent'] ?>" aria-valuemin="0" aria-valuemax="100">
    <div class="fi-check-fill" style="width:<?= (int)$data['percent'] ?>%"></div>
  </div>
  <div class="fi-checklist-body" id="fiChecklistBody">
    <?php foreach ($data['items'] as $idx => $it): $isDone = !empty($it['done']); ?>
      <div class="fi-check-row<?= $isDone ? ' is-done' : '' ?>" data-check-id="<?= $e($it['id']) ?>">
        <span class="fi-check-mark" aria-hidden="true"><?= $isDone ? '✓' : ($idx + 1) ?></span>
        <div class="fi-check-info">
          <strong><?= $e($it['title']) ?></strong>
          <small><?= $e($it['desc']) ?></small>
        </div>
        <?php if ($isDone): ?>
          <span class="fi-badge fi-badge--ok">انجام شد</span>
        <?php else: ?>
          <a class="fi-btn fi-btn--secondary fi-btn--sm" href="<?= $e(fi_checklist_append_param((string)$it['href'])) ?>"><?= $e($it['cta']) ?> ←</a>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<script nonce="<?= $e($nonce) ?>">
(() => {
  const card = document.getElementById('fiSetupChecklist');
  const body = document.getElementById('fiChecklistBody');
  const tog = document.getElementById('fiChecklistToggle');
  const dis = document.getElementById('fiChecklistDismiss');
  if (!card || !body) return;
  try {
    if (localStorage.getItem('fi_checklist_dismissed') === '1') { card.hidden = true; return; }
    if (localStorage.getItem('fi_checklist_collapsed') === '1') {
      body.hidden = true; if (tog) { tog.textContent = 'نمایش مراحل'; tog.setAttribute('aria-expanded', 'false'); }
    }
  } catch (_) {}
  tog?.addEventListener('click', () => {
    const next = !body.hidden;
    body.hidden = next;
    tog.textContent = next ? 'نمایش مراحل' : 'جمع کردن';
    tog.setAttribute('aria-expanded', next ? 'false' : 'true');
    try { localStorage.setItem('fi_checklist_collapsed', next ? '1' : '0'); } catch (_) {}
  });
  dis?.addEventListener('click', () => {
    card.hidden = true;
    try { localStorage.setItem('fi_checklist_dismissed', '1'); } catch (_) {}
  });
})();
</script>
    <?php
  }
}
