<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('collections', 'admin', FASTILIE_ROOT);
require_once __DIR__ . '/collections-core.php';
require_once dirname(__DIR__, 2) . '/admin/layout.php';
fi_require_perm_page('content');

$canSchema = fi_admin_can('site');
$schemas = fi_collections_schemas_read(FASTILIE_ROOT);
$presets = fi_collections_starter_presets();
$reqCol = strtolower(trim((string)($_GET['col'] ?? '')));
$activeSlug = ($reqCol !== '' && isset($schemas[$reqCol])) ? $reqCol : (string)(array_key_first($schemas) ?? '');
$activeSchema = $activeSlug !== '' ? ($schemas[$activeSlug] ?? null) : null;

$q = trim((string)($_GET['q'] ?? ''));
$stFilter = trim((string)($_GET['status'] ?? ''));
if (!in_array($stFilter, ['published', 'draft'], true)) $stFilter = '';
$items = ($activeSchema !== null) ? fi_collections_items_list($activeSlug, ['q' => $q, 'status' => $stFilter], FASTILIE_ROOT) : [];

$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$topbar = '';
if ($activeSchema !== null) {
  $topbar .= '<a class="fi-btn fi-btn--secondary fi-btn--sm" href="/' . $e(rawurlencode($activeSlug)) . '/" target="_blank" rel="noopener">' . fi_icon('external-link', 14) . '<span>مشاهده صفحه ' . $e($activeSchema['name']) . '</span></a> ';
}
if ($canSchema) {
  $topbar .= '<button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="openSchemaDrawerBtn">' . fi_icon('settings', 14) . '<span>تنظیمات مجموعه‌ها</span></button>';
}

fi_admin_shell_start('مجموعه‌های ساختاریافته', 'collections', [
  'subtitle' => 'مدیریت کیس‌استادی‌ها، نمونه‌کارها، اعضای تیم و نظرات مشتریان با تولید خودکار صفحات استاتیک سریع',
  'topbar_actions' => $topbar,
]);
?>
<main class="fi-page-wrap">
  <div id="colNotice" class="fi-notice" role="status" aria-live="polite" style="margin-bottom:12px"></div>

  <?php if (!$schemas): ?>
    <section class="fi-card">
      <div class="fi-empty">
        <b>هنوز هیچ مجموعه‌ای ایجاد نشده است</b>
        <p>به جای ابزارهای سنگین و پیچیده، یکی از الگوهای آماده زیر را با یک کلیک فعال کنید تا بلافاصله صفحه لیست، صفحه جزئیات و فرم ثبت آن آماده شود.</p>
      </div>
      <?php if ($canSchema): ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;margin-top:16px">
          <?php foreach ($presets as $pk => $pr): ?>
            <div style="border:1px solid var(--fi-border);border-radius:12px;padding:16px;background:var(--fi-surface-alt);display:flex;flex-direction:column;justify-content:space-between;gap:10px">
              <div>
                <strong style="font-size:15px;display:block;margin-bottom:6px"><?= $e($pr['name']) ?></strong>
                <p style="margin:0;font-size:12.5px;color:var(--fi-muted);line-height:1.7"><?= $e($pr['description']) ?></p>
                <div style="font-size:11px;color:var(--fi-muted);margin-top:8px" dir="ltr">/<?= $e($pr['slug']) ?>/</div>
              </div>
              <button type="button" class="fi-btn fi-btn--primary fi-btn--sm install-preset-btn" data-preset="<?= $e($pk) ?>">فعال‌سازی با یک کلیک</button>
            </div>
          <?php endforeach; ?>
        </div>
        <div style="display:flex;gap:8px;justify-content:center;flex-wrap:wrap;margin-top:16px">
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="syncThemeSchemaBtn">خواندن خودکار از قالب (collections.json)</button>
          <button type="button" class="fi-btn fi-btn--ghost fi-btn--sm" id="openSchemaFromEmptyBtn">ساخت مجموعه سفارشی</button>
        </div>
      <?php endif; ?>
    </section>
  <?php else: ?>
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:14px">
      <div style="display:flex;gap:6px;flex-wrap:wrap" role="tablist">
        <?php foreach ($schemas as $scSlug => $sc): ?>
          <a class="fi-btn <?= $scSlug === $activeSlug ? 'fi-btn--primary' : 'fi-btn--secondary' ?> fi-btn--sm" href="?col=<?= $e(rawurlencode($scSlug)) ?>">
            <?= $e($sc['name']) ?>
          </a>
        <?php endforeach; ?>
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap">
        <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="rebuildColBtn">بازسازی صفحات استاتیک</button>
        <button type="button" class="fi-btn fi-btn--primary fi-btn--sm" id="openItemDrawerBtn"><?= fi_icon('plus', 15) ?><span>افزودن <?= $e($activeSchema['singular']) ?> جدید</span></button>
      </div>
    </div>

    <section class="fi-card">
      <div class="fi-card-hd">
        <div>
          <h2 class="fi-card-title"><?= $e($activeSchema['name']) ?></h2>
          <p class="fi-card-sub"><?= $e($activeSchema['description'] ?: ('نشانی عمومی: /' . $activeSlug . '/')) ?></p>
        </div>
        <span class="fi-badge fi-badge--neutral"><?= count($items) ?> مورد</span>
      </div>

      <form method="get" class="fi-toolbar">
        <input type="hidden" name="col" value="<?= $e($activeSlug) ?>">
        <div class="fi-toolbar-group" style="flex-wrap:wrap">
          <input type="search" name="q" value="<?= $e($q) ?>" class="fi-search" placeholder="جستجو در عنوان یا محتوا…">
          <select name="status" class="fi-input" style="max-width:150px" aria-label="فیلتر وضعیت">
            <option value="">همه وضعیت‌ها</option>
            <option value="published"<?= $stFilter === 'published' ? ' selected' : '' ?>>منتشرشده</option>
            <option value="draft"<?= $stFilter === 'draft' ? ' selected' : '' ?>>پیش‌نویس</option>
          </select>
          <button type="submit" class="fi-btn fi-btn--secondary">فیلتر</button>
          <?php if ($q !== '' || $stFilter !== ''): ?><a class="fi-btn fi-btn--ghost" href="?col=<?= $e(rawurlencode($activeSlug)) ?>">پاک کردن</a><?php endif; ?>
        </div>
      </form>

      <?php if (!$items): ?>
        <div class="fi-empty">
          <b>هنوز <?= $e($activeSchema['singular']) ?> ثبت نشده است</b>
          <p>اولین مورد را اضافه کنید تا صفحه عمومی <code>/<?= $e($activeSlug) ?>/</code> به‌صورت خودکار ساخته شود.</p>
          <button type="button" class="fi-btn fi-btn--primary" id="emptyNewItemBtn" style="margin-top:10px"><?= fi_icon('plus', 15) ?><span>افزودن اولین <?= $e($activeSchema['singular']) ?></span></button>
        </div>
      <?php else: ?>
        <div class="fi-table-wrap">
          <table class="fi-table fi-zebra fi-mobile-cards">
            <thead>
              <tr>
                <th>عنوان</th>
                <th>نشانی</th>
                <th>تاریخ</th>
                <th>وضعیت</th>
                <th style="width:210px">عملیات</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($items as $it):
                $iUrl = '/' . rawurlencode($activeSlug) . '/' . rawurlencode((string)$it['slug']) . '/';
                $isPub = ($it['status'] ?? 'published') === 'published';
              ?>
                <tr>
                  <td data-label="عنوان"><strong><?= $e($it['title']) ?></strong></td>
                  <td data-label="نشانی" dir="ltr" style="font-size:12px;color:var(--fi-muted)">
                    <?php if (!empty($activeSchema['has_detail_page'])): ?>
                      <a href="<?= $e($iUrl) ?>" target="_blank" rel="noopener" style="color:var(--fi-primary);text-decoration:none"><?= $e($iUrl) ?> ↗</a>
                    <?php else: ?>
                      <?= $e($it['slug']) ?>
                    <?php endif; ?>
                  </td>
                  <td data-label="تاریخ" style="font-size:12px;color:var(--fi-muted)"><?= $e($it['date'] ?? '') ?></td>
                  <td data-label="وضعیت">
                    <span class="fi-badge <?= $isPub ? 'fi-badge--ok' : 'fi-badge--warn' ?>"><?= $isPub ? 'منتشرشده' : 'پیش‌نویس' ?></span>
                  </td>
                  <td data-label="عملیات">
                    <div class="fi-row-actions">
                      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm toggle-item-btn" data-id="<?= $e($it['id']) ?>"><?= $isPub ? 'پیش‌نویس' : 'انتشار' ?></button>
                      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm edit-item-btn" data-json="<?= $e(json_encode($it, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">ویرایش</button>
                      <button type="button" class="fi-btn fi-btn--danger fi-btn--sm del-item-btn" data-id="<?= $e($it['id']) ?>">حذف</button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <aside class="fi-drawer" id="itemDrawer" aria-label="فرم ویرایش آیتم">
      <div class="fi-drawer-head">
        <h2 id="itemDrawerTitle" style="margin:0;font-size:17px">افزودن <?= $e($activeSchema['singular']) ?> جدید</h2>
        <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-close-drawer="itemDrawer">بستن ✕</button>
      </div>
      <div class="fi-drawer-body">
        <form id="itemForm">
          <input type="hidden" name="id" id="itemId" value="">
          <input type="hidden" name="collection" value="<?= $e($activeSlug) ?>">

          <div class="fi-grid-2">
            <label class="fi-field"><span>عنوان *</span><input type="text" name="title" id="itemTitle" class="fi-input" required></label>
            <label class="fi-field"><span>نشانی صفحه (اختیاری)</span><input type="text" name="slug" id="itemSlug" class="fi-input" dir="ltr" placeholder="خودکار از عنوان"></label>
          </div>

          <div class="fi-grid-2">
            <label class="fi-field"><span>وضعیت انتشار</span>
              <select name="status" id="itemStatus" class="fi-input">
                <option value="published">منتشرشده (نمایش عمومی)</option>
                <option value="draft">پیش‌نویس (مخفی)</option>
              </select>
            </label>
            <label class="fi-field"><span>تاریخ</span><input type="date" name="date" id="itemDate" class="fi-input" dir="ltr" value="<?= $e(gmdate('Y-m-d')) ?>"></label>
          </div>

          <?php foreach ($activeSchema['fields'] as $fd):
            $fk = $fd['key'];
            $ft = $fd['type'];
            $fl = $fd['label'] . (!empty($fd['required']) ? ' *' : '');
            $reqAttr = !empty($fd['required']) ? ' required' : '';
            $inpId = 'fld_' . $fk;
          ?>
            <?php if ($ft === 'image'): ?>
              <div class="fi-field">
                <span><?= $e($fl) ?></span>
                <div style="display:flex;gap:6px">
                  <input type="text" id="<?= $e($inpId) ?>" data-col-field="<?= $e($fk) ?>" class="fi-input" dir="ltr" placeholder="/uploads/image.webp" style="flex:1"<?= $reqAttr ?>>
                  <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-fi-media-picker="#<?= $e($inpId) ?>">رسانه</button>
                </div>
              </div>
            <?php elseif ($ft === 'html'): ?>
              <label class="fi-field">
                <span><?= $e($fl) ?></span>
                <textarea id="<?= $e($inpId) ?>" data-col-field="<?= $e($fk) ?>" class="fi-textarea" data-fi-richtext rows="6"<?= $reqAttr ?>></textarea>
              </label>
            <?php elseif ($ft === 'textarea' || $ft === 'list'): ?>
              <label class="fi-field">
                <span><?= $e($fl) ?></span>
                <textarea id="<?= $e($inpId) ?>" data-col-field="<?= $e($fk) ?>" data-col-type="<?= $e($ft) ?>" class="fi-textarea" rows="3" placeholder="<?= $ft === 'list' ? 'هر مورد را در یک خط جدید بنویسید…' : '' ?>"<?= $reqAttr ?>></textarea>
              </label>
            <?php elseif ($ft === 'url'): ?>
              <label class="fi-field">
                <span><?= $e($fl) ?></span>
                <input type="url" id="<?= $e($inpId) ?>" data-col-field="<?= $e($fk) ?>" class="fi-input" dir="ltr" placeholder="https://example.com"<?= $reqAttr ?>>
              </label>
            <?php elseif ($ft === 'tags'): ?>
              <label class="fi-field">
                <span><?= $e($fl) ?></span>
                <input type="text" id="<?= $e($inpId) ?>" data-col-field="<?= $e($fk) ?>" data-col-type="tags" class="fi-input" placeholder="با ویرگول جدا کنید (مثلاً طراحی سایت، سئو)"<?= $reqAttr ?>>
              </label>
            <?php else: ?>
              <label class="fi-field">
                <span><?= $e($fl) ?></span>
                <input type="text" id="<?= $e($inpId) ?>" data-col-field="<?= $e($fk) ?>" class="fi-input"<?= $reqAttr ?>>
              </label>
            <?php endif; ?>
          <?php endforeach; ?>

          <details style="margin:12px 0;border:1px solid var(--fi-border);border-radius:10px;padding:10px 12px;background:var(--fi-surface-alt)">
            <summary style="cursor:pointer;font-size:13px;font-weight:700">تنظیمات سئو و ترتیب نمایش (اختیاری)</summary>
            <div style="margin-top:10px">
              <label class="fi-field"><span>عنوان سئو</span><input type="text" name="seo_title" id="itemSeoTitle" class="fi-input"></label>
              <label class="fi-field"><span>توضیحات سئو</span><input type="text" name="seo_desc" id="itemSeoDesc" class="fi-input"></label>
              <label class="fi-field"><span>ترتیب نمایش (عدد کمتر = بالاتر)</span><input type="number" name="sort_order" id="itemSortOrder" class="fi-input" value="0" dir="ltr"></label>
            </div>
          </details>

          <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:14px">
            <button type="button" class="fi-btn fi-btn--secondary" data-close-drawer="itemDrawer">انصراف</button>
            <button type="submit" class="fi-btn fi-btn--primary">ذخیره و انتشار صفحه</button>
          </div>
        </form>
      </div>
    </aside>
  <?php endif; ?>

  <?php if ($canSchema): ?>
    <aside class="fi-drawer" id="schemaDrawer" aria-label="مدیریت ساختار مجموعه‌ها">
      <div class="fi-drawer-head">
        <h2 style="margin:0;font-size:17px">مدیریت مجموعه‌ها (ویژه مالک/طراح)</h2>
        <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-close-drawer="schemaDrawer">بستن ✕</button>
      </div>
      <div class="fi-drawer-body">
        <div style="margin-bottom:14px">
          <strong style="display:block;font-size:13px;margin-bottom:8px">افزودن سریع از الگوهای آماده</strong>
          <div style="display:flex;gap:6px;flex-wrap:wrap">
            <?php foreach ($presets as $pk => $pr): ?>
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm install-preset-btn" data-preset="<?= $e($pk) ?>">+ <?= $e($pr['name']) ?></button>
            <?php endforeach; ?>
            <button type="button" class="fi-btn fi-btn--ghost fi-btn--sm" id="syncThemeSchemaBtn2">خواندن از قالب</button>
          </div>
        </div>

        <form id="schemaForm">
          <label class="fi-field">
            <span>تعریف JSON مجموعه جدید یا ویرایش مجموعه فعلی</span>
            <textarea id="schemaJsonInput" class="fi-textarea" dir="ltr" rows="14" style="font-family:monospace;font-size:12px"><?= $e(json_encode($activeSchema ?: $presets['case-studies'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></textarea>
          </label>
          <div style="display:flex;gap:8px;justify-content:space-between;flex-wrap:wrap;margin-top:10px">
            <?php if ($activeSchema !== null): ?>
              <button type="button" class="fi-btn fi-btn--danger fi-btn--sm" id="deleteSchemaBtn" data-slug="<?= $e($activeSlug) ?>">حذف مجموعه فعلی</button>
            <?php else: ?>
              <span></span>
            <?php endif; ?>
            <button type="submit" class="fi-btn fi-btn--primary">ذخیره ساختار مجموعه</button>
          </div>
        </form>
      </div>
    </aside>
  <?php endif; ?>
</main>

<script nonce="<?= fi_csp_nonce() ?>">
(() => {
  const csrf = window.FASTILIE_CSRF || '';
  const activeCol = <?= json_encode($activeSlug, JSON_UNESCAPED_UNICODE) ?>;
  const notice = document.getElementById('colNotice');
  const showMsg = (msg, err = false) => {
    if (window.FastilieUX?.toast) window.FastilieUX.toast(msg, err ? 'error' : 'ok');
    if (notice) {
      notice.textContent = msg;
      notice.className = 'fi-notice ' + (err ? 'err' : 'ok');
      notice.style.display = 'block';
    }
  };
  const api = async (payload) => {
    const r = await fetch('/modules/collections/api.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(payload),
    });
    const j = await r.json().catch(() => ({}));
    if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'خطا در ارتباط با سرور');
    return j;
  };
  const openDrawer = (id) => document.getElementById(id)?.classList.add('open');
  const closeDrawer = (id) => document.getElementById(id)?.classList.remove('open');
  document.querySelectorAll('[data-close-drawer]').forEach((b) => b.addEventListener('click', () => closeDrawer(b.dataset.closeDrawer)));

  document.querySelectorAll('.install-preset-btn').forEach((b) => b.addEventListener('click', async () => {
    try {
      const j = await api({ action: 'install_preset', preset: b.dataset.preset });
      showMsg(j.message || 'مجموعه فعال شد.');
      setTimeout(() => { location.href = '?col=' + encodeURIComponent(b.dataset.preset); }, 350);
    } catch (e) { showMsg(e.message, true); }
  }));

  ['syncThemeSchemaBtn', 'syncThemeSchemaBtn2'].forEach((id) => {
    document.getElementById(id)?.addEventListener('click', async () => {
      try {
        const j = await api({ action: 'sync_theme_schema' });
        showMsg(j.message || 'بررسی انجام شد.');
        if (j.added > 0) setTimeout(() => location.reload(), 400);
      } catch (e) { showMsg(e.message, true); }
    });
  });

  ['openSchemaDrawerBtn', 'openSchemaFromEmptyBtn'].forEach((id) => {
    document.getElementById(id)?.addEventListener('click', () => openDrawer('schemaDrawer'));
  });

  document.getElementById('schemaForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const j = await api({ action: 'save_schema', schema_json: document.getElementById('schemaJsonInput')?.value || '' });
      showMsg(j.message || 'ذخیره شد.');
      const slug = j.collection?.slug || activeCol;
      setTimeout(() => { location.href = '?col=' + encodeURIComponent(slug); }, 350);
    } catch (err) { showMsg(err.message, true); }
  });

  document.getElementById('deleteSchemaBtn')?.addEventListener('click', async (e) => {
    if (!confirm('این مجموعه از لیست حذف شود؟')) return;
    try {
      const j = await api({ action: 'delete_schema', slug: e.currentTarget.dataset.slug });
      showMsg(j.message || 'حذف شد.');
      setTimeout(() => { location.href = 'admin.php'; }, 350);
    } catch (err) { showMsg(err.message, true); }
  });

  const resetItemForm = () => {
    const f = document.getElementById('itemForm');
    if (f) f.reset();
    const idEl = document.getElementById('itemId');
    if (idEl) idEl.value = '';
    const titleEl = document.getElementById('itemDrawerTitle');
    if (titleEl) titleEl.textContent = 'افزودن مورد جدید';
  };
  ['openItemDrawerBtn', 'emptyNewItemBtn'].forEach((id) => {
    document.getElementById(id)?.addEventListener('click', () => { resetItemForm(); openDrawer('itemDrawer'); });
  });

  document.querySelectorAll('.edit-item-btn').forEach((b) => b.addEventListener('click', () => {
    resetItemForm();
    const it = JSON.parse(b.dataset.json || '{}');
    document.getElementById('itemId').value = it.id || '';
    document.getElementById('itemTitle').value = it.title || '';
    document.getElementById('itemSlug').value = it.slug || '';
    document.getElementById('itemStatus').value = it.status || 'published';
    document.getElementById('itemDate').value = it.date || '';
    document.getElementById('itemSeoTitle').value = it.seo_title || '';
    document.getElementById('itemSeoDesc').value = it.seo_desc || '';
    document.getElementById('itemSortOrder').value = String(it.sort_order || 0);
    const fields = it.fields || {};
    document.querySelectorAll('[data-col-field]').forEach((el) => {
      const k = el.dataset.colField;
      const v = fields[k];
      if (Array.isArray(v)) {
        el.value = el.dataset.colType === 'list' ? v.join('\n') : v.join('، ');
      } else {
        el.value = v || '';
      }
      el.dispatchEvent(new Event('input', { bubbles: true }));
    });
    const titleEl = document.getElementById('itemDrawerTitle');
    if (titleEl) titleEl.textContent = 'ویرایش: ' + (it.title || '');
    openDrawer('itemDrawer');
  }));

  document.getElementById('itemForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fields = {};
    document.querySelectorAll('[data-col-field]').forEach((el) => {
      fields[el.dataset.colField] = el.value;
    });
    try {
      const j = await api({
        action: 'save_item',
        collection: activeCol,
        id: document.getElementById('itemId')?.value || '',
        title: document.getElementById('itemTitle')?.value || '',
        slug: document.getElementById('itemSlug')?.value || '',
        status: document.getElementById('itemStatus')?.value || 'published',
        date: document.getElementById('itemDate')?.value || '',
        seo_title: document.getElementById('itemSeoTitle')?.value || '',
        seo_desc: document.getElementById('itemSeoDesc')?.value || '',
        sort_order: Number(document.getElementById('itemSortOrder')?.value || 0),
        fields,
      });
      showMsg(j.message || 'ذخیره شد.');
      setTimeout(() => location.reload(), 400);
    } catch (err) { showMsg(err.message, true); }
  });

  document.querySelectorAll('.toggle-item-btn').forEach((b) => b.addEventListener('click', async () => {
    try {
      const j = await api({ action: 'toggle_item_status', collection: activeCol, id: b.dataset.id });
      showMsg(j.message || 'وضعیت تغییر کرد.');
      setTimeout(() => location.reload(), 350);
    } catch (err) { showMsg(err.message, true); }
  }));

  document.querySelectorAll('.del-item-btn').forEach((b) => b.addEventListener('click', async () => {
    if (!confirm('این مورد حذف شود؟')) return;
    try {
      const j = await api({ action: 'delete_item', collection: activeCol, id: b.dataset.id });
      showMsg(j.message || 'حذف شد.');
      setTimeout(() => location.reload(), 350);
    } catch (err) { showMsg(err.message, true); }
  }));

  document.getElementById('rebuildColBtn')?.addEventListener('click', async () => {
    try {
      const j = await api({ action: 'rebuild_static', collection: activeCol });
      showMsg(j.message || 'صفحات بازسازی شدند.');
    } catch (err) { showMsg(err.message, true); }
  });
})();
</script>
<?php fi_admin_shell_end(); ?>
