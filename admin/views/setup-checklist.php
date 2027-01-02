<?php
declare(strict_types=1);

/**
 * Unified Guided Setup Checklist for Fastilie Executive Dashboard (v0.9.8.0).
 * Single source of truth for onboarding steps, RBAC-aware completion state, and ?from=checklist return bar.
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
    $modOn = static fn(string $slug): bool => !function_exists('fi_module_enabled') || fi_module_enabled($slug, $r);
    $items = [];

    if ($can('site')) {
      $cfg = function_exists('fi_config') ? fi_config(false, $r) : [];
      $brandName = trim((string)($cfg['brand']['name'] ?? ''));
      $hasBrand = ($brandName !== '' && mb_strtolower($brandName) !== 'fastilie' && $brandName !== 'فستی‌لای');
      $items[] = [
        'id' => 'brand_info',
        'nav' => 'site',
        'title' => 'تنظیم نام برند و اطلاعات پایه سایت',
        'desc' => 'نام برند، لوگو و اطلاعات تماس سایت را مشخص کنید.',
        'done' => $hasBrand,
        'href' => '/admin/site.php',
        'cta' => 'تنظیم برند',
      ];
    }

    if ($can('site') || $can('content')) {
      $homeFile = $r . '/index.html';
      $hasHome = is_file($homeFile) && (int)@filesize($homeFile) > 200;
      $items[] = [
        'id' => 'site_home',
        'nav' => 'site',
        'title' => 'انتخاب قالب یا ویرایش صفحه اصلی',
        'desc' => 'بسته قالب سایت را بارگذاری کنید یا صفحه اصلی را با ویرایشگر بصری بسازید.',
        'done' => $hasHome,
        'href' => $hasHome ? '/admin/visual-editor.php' : '/admin/site.php?tab=upload',
        'cta' => $hasHome ? 'ویرایش صفحه اصلی' : 'تنظیم قالب',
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
        'desc' => 'فونت فارسی دلخواه برند خود را فعال کنید.',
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
        $seoSiteName = trim((string)($seo['site_name'] ?? ''));
        $hasSeo = !empty($seo['pages'])
          || ($seoSiteName !== '' && mb_strtolower($seoSiteName) !== 'fastilie')
          || trim((string)($seo['default_description'] ?? '')) !== '';
      }
      $items[] = [
        'id' => 'seo',
        'nav' => 'seo',
        'title' => 'تنظیم سئوی پایه سایت',
        'desc' => 'عنوان نمایش در گوگل، توضیح کوتاه و تغییرمسیر آدرس‌های قدیمی را مشخص کنید.',
        'done' => $hasSeo,
        'href' => '/admin/seo.php',
        'cta' => 'تنظیم سئو',
      ];
    }

    if ($can('shop') && $modOn('shop') && function_exists('fi_db_is_sql') && fi_db_is_sql($r)) {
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
    } elseif ($can('blog') && $modOn('blog')) {
      $hasPost = false;
      $blogFile = $r . '/storage/modules/blog/data.json';
      if (is_file($blogFile)) {
        $bData = json_decode((string)@file_get_contents($blogFile), true);
        if (is_array($bData['posts'] ?? null)) {
          foreach ($bData['posts'] as $p) {
            if (($p['status'] ?? 'published') === 'published') {
              $hasPost = true;
              break;
            }
          }
        }
      }
      $items[] = [
        'id' => 'blog_post',
        'nav' => 'blog',
        'title' => 'انتشار اولین مقاله وبلاگ',
        'desc' => 'اولین نوشته وبلاگ را برای جذب مخاطب و رشد سئو منتشر کنید.',
        'done' => $hasPost,
        'href' => '/modules/blog/admin.php',
        'cta' => 'نوشتن مقاله',
      ];
    }

    if ($can('settings')) {
      $has2fa = function_exists('fi_admin_totp_any_enabled') && fi_admin_totp_any_enabled($r);
      $items[] = [
        'id' => 'security_2fa',
        'nav' => 'system',
        'tab' => 'security',
        'title' => 'فعال‌سازی ورود دومرحله‌ای',
        'desc' => 'امنیت حساب مدیریت را با کد یک‌بارمصرف تقویت کنید.',
        'done' => $has2fa,
        'href' => '/admin/system.php?tab=security',
        'cta' => 'فعال‌سازی',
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
        'desc' => 'پیش از تغییرات بزرگ، یک نسخه پشتیبان کامل از سایت و اطلاعات آن بگیرید.',
        'done' => $hasBackup,
        'href' => '/admin/system.php?tab=db',
        'cta' => 'پشتیبان‌گیری و اطلاعات',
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
    echo '<nav class="fi-card fi-cl-guide-bar" id="fiChecklistGuideBar" aria-label="راهنمای چک‌لیست راه‌اندازی">';
    echo '<div class="fi-cl-guide-left">';
    echo '<span class="fi-badge fi-badge--ok fi-tabular">چک‌لیست راه‌اندازی: ' . (int)$data['done'] . ' از ' . (int)$data['total'] . '</span>';
    if ($data['all_done']) {
      echo '<span class="fi-cl-guide-msg"><strong>همه گام‌های راه‌اندازی تکمیل شد ✓</strong></span>';
    } elseif ($curIdx >= 0 && !empty($data['items'][$curIdx]['done'])) {
      echo '<span class="fi-cl-guide-msg"><strong>این گام انجام شده؛ می‌توانید به گام بعدی بروید.</strong></span>';
    } else {
      echo '<span class="fi-cl-guide-msg">پس از ذخیره تنظیمات این صفحه، مستقیماً به گام بعدی بروید یا به داشبورد برگردید.</span>';
    }
    echo '</div><div class="fi-cl-guide-right">';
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
    $can = static fn(string $perm): bool => !function_exists('fi_admin_can') || fi_admin_can($perm);
    $data = fi_dashboard_setup_checklist($root);
    if ($data['total'] === 0 || $data['all_done']) {
      return;
    }
    ?>
<section class="fi-card fi-checklist-card" id="fiSetupChecklist" aria-label="چک‌لیست راه‌اندازی سایت">
  <div class="fi-checklist-hd">
    <div>
      <h2 class="fi-card-title">چک‌لیست راه‌اندازی سریع سایت</h2>
      <p class="fi-card-sub fi-tabular"><?= (int)$data['done'] ?> از <?= (int)$data['total'] ?> گام انجام شده (<?= (int)$data['percent'] ?>٪)</p>
    </div>
    <div class="fi-checklist-actions">
      <?php if ($can('content') || $can('shop')): ?>
        <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/ai-sync.php">تولید محتوا با هوش مصنوعی</a>
      <?php endif; ?>
      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="fiChecklistToggle" aria-expanded="true">جمع کردن</button>
      <button type="button" class="fi-btn fi-btn--ghost fi-btn--sm" id="fiChecklistDismiss" title="پنهان‌کردن چک‌لیست">بستن ✕</button>
    </div>
  </div>
  <div class="fi-check-bar" role="progressbar" aria-valuenow="<?= (int)$data['percent'] ?>" aria-valuemin="0" aria-valuemax="100">
    <div class="fi-check-fill" id="fiCheckFill" data-pct="<?= (int)$data['percent'] ?>"></div>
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
  const fill = document.getElementById('fiCheckFill');
  if (fill) fill.style.width = (fill.dataset.pct || '0') + '%';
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


if (!function_exists('fi_dashboard_render_launch_hub')) {
  function fi_dashboard_render_launch_hub(string $root = FASTILIE_ROOT): void {
    $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $hasStarter = is_file(rtrim($root, '/') . '/index.html');
    $modOn = static fn(string $slug): bool => !function_exists('fi_module_enabled') || fi_module_enabled($slug, $root);
    $shopOn = $modOn('shop');
    $wpmOn = $modOn('wp-migrator');
    ?>
    <section class="fi-card fi-launch-hub" id="fiLaunchHub">
      <div class="fi-launch-hub-hd">
        <div>
          <span class="fi-badge fi-badge--ok fi-launch-hub-badge">آماده شروع</span>
          <h1 class="fi-launch-hub-title">مسیر راه‌اندازی سایت خود را انتخاب کنید</h1>
          <p class="fi-muted-sm fi-launch-hub-sub">
            <?php if ($hasStarter): ?>
              قالب پیش‌فرض فستی‌لای هم‌اکنون فعال است؛ می‌توانید با همین قالب شروع کنید یا هر زمان خواستید قالب اختصاصی خودتان را جایگزین کنید.
            <?php else: ?>
              یکی از مسیرهای زیر را برای راه‌اندازی ظاهر و محتوای سایت انتخاب کنید.
            <?php endif; ?>
          </p>
        </div>
        <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/index.php?launch_mode=dismiss">رد کردن و ورود به داشبورد عملیاتی ←</a>
      </div>

      <div class="fi-guide-grid--3">
        <div class="fi-launch-card">
          <div>
            <span class="fi-badge fi-badge--neutral">مسیر ۱ — سریع‌ترین شروع</span>
            <h3 class="fi-launch-card-title">ادامه با قالب پیش‌فرض</h3>
            <p class="fi-muted-sm fi-guide-step-text">سایت شما با قالب استاندارد فستی‌لای آماده است. نام برند، محصولات یا اولین مقالات خود را ثبت کنید و بلافاصله منتشر شوید.</p>
          </div>
          <div class="fi-guide-actions">
            <a class="fi-btn fi-btn--primary fi-btn--sm" href="/admin/settings.php">تنظیم نام برند</a>
            <?php if ($shopOn): ?>
              <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/shop/admin.php?tab=products">افزودن محصول</a>
            <?php endif; ?>
            <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/blog/admin.php?tab=editor">نوشتن مقاله</a>
          </div>
        </div>

        <div class="fi-launch-card">
          <div>
            <span class="fi-badge fi-badge--neutral">مسیر ۲ — آزادی کامل طراح</span>
            <h3 class="fi-launch-card-title">ساخت قالب اختصاصی (فیگما یا هوش مصنوعی)</h3>
            <p class="fi-muted-sm fi-guide-step-text">ظاهر دلخواهتان را در فیگما یا با کمک هوش مصنوعی طراحی و بازطراحی کنید؛ سپس بخش‌به‌بخش به سیستم مدیریت فستی‌لای متصل کنید و هر امکان جدیدی خواستید اضافه کنید.</p>
          </div>
          <div class="fi-guide-actions">
            <a class="fi-btn fi-btn--primary fi-btn--sm" href="/admin/site.php?tab=integration">مرکز ساخت و اتصال قالب</a>
            <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/site.php?tab=upload">آپلود مستقیم بسته قالب</a>
          </div>
        </div>

        <div class="fi-launch-card">
          <div>
            <span class="fi-badge fi-badge--neutral">مسیر ۳ — ویژه سایت‌های وردپرسی</span>
            <h3 class="fi-launch-card-title">مهاجرت از وردپرس (دیتا + قالب)</h3>
            <p class="fi-muted-sm fi-guide-step-text">مقالات، محصولات، رسانه‌ها و کاربران سایت وردپرسی خود را مستقیم منتقل کنید و برای ظاهر سایت، از راهنمای تبدیل قالب (بازطراحی و اتصال به فستی‌لای) استفاده کنید.</p>
          </div>
          <div class="fi-guide-actions">
            <?php if ($wpmOn): ?>
              <a class="fi-btn fi-btn--primary fi-btn--sm" href="/modules/wp-migrator/admin.php">شروع مهاجرت دیتا</a>
            <?php endif; ?>
            <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/site.php?tab=integration#wp-theme-guide">راهنمای تبدیل قالب</a>
          </div>
        </div>
      </div>
    </section>
    <?php
  }
}
