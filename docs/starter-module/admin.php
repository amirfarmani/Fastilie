<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('starter', 'admin');
fi_require_admin_page();
if (function_exists('fi_require_perm_page')) {
  fi_require_perm_page('starter_manage');
}
require_once dirname(__DIR__, 2) . '/admin/layout.php';

fi_admin_shell_start('ماژول نمونه', 'starter', ['subtitle' => 'الگوی استاندارد ماژول مستقل در فستی‌لای']);
?>
<main class="wrap">
  <section class="fi-card">
    <div class="fi-card-hd">
      <div>
        <h1 class="fi-card-title">ماژول نمونه فعال است</h1>
        <p class="fi-card-sub">این صفحه بدون هیچ تغییری در فایل‌های هسته، به‌صورت خودکار از طریق <code>module.json</code> ثبت شده است.</p>
      </div>
    </div>
  </section>
</main>
<?php fi_admin_shell_end(); ?>
