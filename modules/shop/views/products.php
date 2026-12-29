<?php
declare(strict_types=1);
// View: Shop Products & Slide-Over Product Editor Drawer (Unified fi-ui.css)
?>
<section class="sh-pane<?= $activeTab === 'products' ? ' active' : '' ?>" id="pane-products">
  <div class="fi-card">
    <div class="fi-card-hd">
      <div>
        <h2 class="fi-card-title">لیست محصولات</h2>
        <p class="fi-card-sub">مدیریت کالاهای فیزیکی، متغیر و فایل‌های دانلودی فروشگاه</p>
      </div>
      <div style="display:flex;align-items:center;gap:8px">
        <span class="fi-badge fi-badge--neutral"><?= $prodTotal ?> محصول</span>
        <button type="button" class="fi-btn fi-btn--primary" id="openProductDrawerBtn"><?= fi_icon('plus', 15) ?><span>افزودن محصول</span></button>
      </div>
    </div>

    <form method="get" class="fi-toolbar">
      <input type="hidden" name="tab" value="products">
      <div class="fi-toolbar-group" style="flex-wrap:wrap">
        <input type="search" name="pq" value="<?= $e($pq) ?>" class="fi-search" placeholder="جست‌وجو در عنوان، کد کالا یا نشانی…">
        <select name="pstatus" class="fi-input" style="max-width:150px" aria-label="فیلتر وضعیت">
          <option value="">همه وضعیت‌ها</option>
          <option value="published"<?= $pstatus === 'published' ? ' selected' : '' ?>>منتشرشده</option>
          <option value="draft"<?= $pstatus === 'draft' ? ' selected' : '' ?>>پیش‌نویس</option>
        </select>
        <select name="pcat" class="fi-input" style="max-width:185px" aria-label="فیلتر دسته‌بندی">
          <option value="0">همه دسته‌بندی‌ها</option>
          <?php foreach ($categories as $c): ?>
            <option value="<?= (int)$c['id'] ?>"<?= $pcat === (int)$c['id'] ? ' selected' : '' ?>><?= $e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="fi-btn fi-btn--secondary">اعمال فیلتر</button>
        <?php if ($pq !== '' || $pstatus !== '' || $pcat > 0): ?><a class="fi-btn fi-btn--ghost" href="admin.php?tab=products">پاک کردن فیلترها</a><?php endif; ?>
      </div>
    </form>

    <?php if (!$products): ?>
      <div class="fi-empty">
        <b><?= ($pq !== '' || $pstatus !== '' || $pcat > 0) ? 'محصولی با این فیلتر پیدا نشد' : 'هنوز محصولی ثبت نشده است' ?></b>
        <p><?= ($pq !== '' || $pstatus !== '' || $pcat > 0) ? 'فیلترها را تغییر دهید یا پاک کنید تا همه محصولات نمایش داده شوند.' : 'اولین محصول خود را اضافه کنید یا محصولات فروشگاه قبلی را با چند کلیک وارد کنید.' ?></p>
        <div style="display:flex;gap:8px;justify-content:center;flex-wrap:wrap;margin-top:12px">
          <button type="button" class="fi-btn fi-btn--primary" id="emptyAddProdBtn"><?= fi_icon('plus', 15) ?><span>افزودن اولین محصول</span></button>
          <a class="fi-btn fi-btn--secondary" href="/admin/ai-sync.php">تولید محتوای محصول با هوش مصنوعی</a>
          <?php if (!function_exists('fi_module_enabled') || fi_module_enabled('wp-migrator', FASTILIE_ROOT)): ?>
            <a class="fi-btn fi-btn--secondary" href="/modules/wp-migrator/admin.php">انتقال از ووکامرس / وردپرس</a>
          <?php endif; ?>
        </div>
      </div>
    <?php else: ?>
      <!-- Contextual Bulk Action Bar (appears only when 1+ products are selected) -->
      <div id="prodBulkBar" style="display:none;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;background:var(--fi-primary-soft);border:1px solid var(--fi-border);border-radius:10px;padding:8px 12px;margin-bottom:12px">
        <span id="prodBulkCount" style="font-size:12px;font-weight:800;color:var(--fi-primary)">۰ محصول انتخاب شده</span>
        <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-quick-bulk="publish">انتشار گروهی</button>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-quick-bulk="draft">تبدیل به پیش‌نویس</button>
          <select id="prodBulkCat" class="fi-input" style="max-width:165px;padding:4px 8px;font-size:12px" aria-label="انتخاب دسته‌بندی گروهی">
            <option value="">بدون دسته‌بندی</option>
            <?php foreach ($categories as $c): ?>
              <option value="<?= (int)$c['id'] ?>"><?= $e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-quick-bulk="set_category">تغییر دسته‌بندی</button>
          <button type="button" class="fi-btn fi-btn--danger fi-btn--sm" data-quick-bulk="delete">حذف گروهی</button>
        </div>
        <select id="prodBulkOp" data-fi-raw-select style="display:none"><option value=""></option><option value="publish">publish</option><option value="draft">draft</option><option value="set_category">set_category</option><option value="delete">delete</option></select>
        <button type="button" id="prodBulkApply" style="display:none"></button>
      </div>

      <div class="fi-table-wrap">
        <table class="fi-table fi-zebra fi-mobile-cards">
          <thead>
            <tr>
              <th style="width:32px"><input type="checkbox" id="prodCheckAll" aria-label="انتخاب همه"></th>
              <th style="width:54px">تصویر</th>
              <th>عنوان محصول</th>
              <th>نوع</th>
              <th>قیمت</th>
              <th>موجودی</th>
              <th>وضعیت</th>
              <th style="width:190px">عملیات</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($products as $p): ?>
              <tr>
                <td class="fi-mc-check" data-label="انتخاب"><input type="checkbox" class="prod-chk" value="<?= (int)$p['id'] ?>" aria-label="انتخاب محصول"></td>
                <td class="fi-mc-thumb" data-label="تصویر">
                  <?php if (!empty($p['image'])): ?>
                    <img class="fi-table-thumb" src="<?= $e($p['image']) ?>" alt="" loading="lazy">
                  <?php else: ?>
                    <div class="fi-table-thumb-empty">—</div>
                  <?php endif; ?>
                </td>
                <td class="fi-mc-title" data-label="عنوان محصول">
                  <div>
                    <?php $pUrl = '/product/' . rawurlencode((string)$p['slug']) . '/'; ?>
                    <a href="<?= $e($pUrl) ?>" target="_blank" rel="noopener" style="color:var(--fi-text);text-decoration:none;font-weight:700"><?= $e($p['title']) ?></a>
                    <div style="color:var(--fi-muted);font-size:11px;margin-top:2px" dir="ltr"><a href="<?= $e($pUrl) ?>" target="_blank" rel="noopener" style="color:var(--fi-primary);text-decoration:none"><?= $e($pUrl) ?> ↗</a></div>
                  </div>
                </td>
                <td data-label="نوع"><span class="fi-badge fi-badge--neutral"><?= $e($p['type']) ?></span></td>
                <td data-label="قیمت">
                  <div>
                    <?php if (!empty($p['sale_price'])): ?>
                      <s style="color:var(--fi-muted);font-size:11px"><?= $e($fmtPrice((int)$p['price'])) ?></s><br>
                      <b><?= $e($fmtPrice((int)$p['sale_price'])) ?></b>
                    <?php else: ?>
                      <b><?= $e($fmtPrice((int)$p['price'])) ?></b>
                    <?php endif; ?>
                  </div>
                </td>
                <td data-label="موجودی"><?= $p['type'] === 'digital' ? 'نامحدود' : (int)$p['stock'] ?></td>
                <td data-label="وضعیت">
                  <span class="fi-badge <?= $p['status'] === 'published' ? 'fi-badge--ok' : 'fi-badge--warn' ?>">
                    <?= $p['status'] === 'published' ? 'منتشرشده' : 'پیش‌نویس' ?>
                  </span>
                </td>
                <td class="fi-mc-actions" data-label="عملیات">
                  <div class="fi-mc-btn-row fi-row-actions">
                    <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm prod-quick-toggle" data-id="<?= (int)$p['id'] ?>" data-next-op="<?= $p['status'] === 'published' ? 'draft' : 'publish' ?>"><?= $p['status'] === 'published' ? 'پیش‌نویس' : 'انتشار سریع' ?></button>
                    <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm edit-prod-btn" data-json="<?= $e(json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">ویرایش</button>
                    <a class="fi-btn fi-btn--secondary fi-btn--sm" href="<?= $e($pUrl) ?>" target="_blank" rel="noopener" title="مشاهده صفحه محصول">مشاهده ↗</a>
                    <button type="button" class="fi-btn fi-btn--danger fi-btn--sm del-prod-btn" data-id="<?= (int)$p['id'] ?>">حذف</button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ($prodTotalPages > 1): ?>
        <div class="fi-toolbar" style="margin:14px 0 0">
          <span class="fi-help">صفحه <?= $ppage ?> از <?= $prodTotalPages ?> (کل: <?= $prodTotal ?>)</span>
          <div style="display:flex;gap:6px">
            <?php $pBaseQs = '?tab=products&pq=' . urlencode($pq) . '&pstatus=' . urlencode($pstatus) . '&pcat=' . (int)$pcat; ?>
            <?php if ($ppage > 1): ?><a class="fi-btn fi-btn--secondary fi-btn--sm" href="<?= $e($pBaseQs) ?>&ppage=<?= $ppage - 1 ?>">قبلی</a><?php endif; ?>
            <?php if ($ppage < $prodTotalPages): ?><a class="fi-btn fi-btn--secondary fi-btn--sm" href="<?= $e($pBaseQs) ?>&ppage=<?= $ppage + 1 ?>">بعدی</a><?php endif; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<aside class="fi-drawer" id="productDrawer" aria-label="فرم محصول">
  <div class="fi-drawer-head">
    <h2 id="prodFormTitle" style="margin:0;font-size:17px">افزودن محصول جدید</h2>
    <div style="display:flex;gap:6px;align-items:center">
      <a id="prodDrawerViewLink" class="fi-btn fi-btn--secondary fi-btn--sm" href="#" target="_blank" rel="noopener" style="display:none">مشاهده محصول ↗</a>
      <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-close-drawer="productDrawer">بستن ✕</button>
    </div>
  </div>
  <div class="fi-drawer-body">
    <form id="productForm">
      <input type="hidden" name="id" id="prodId" value="0">

      <div class="fi-grid-2">
        <label class="fi-field"><span>عنوان محصول *</span><input type="text" name="title" id="prodTitle" class="fi-input" required placeholder="مثلاً کفش رانینگ نایکی"></label>
        <label class="fi-field"><span>نشانی انگلیسی محصول (اختیاری)</span><input type="text" name="slug" id="prodSlug" class="fi-input" dir="ltr" placeholder="nike-running-shoe"></label>
      </div>

      <div class="fi-grid-2">
        <label class="fi-field"><span>نوع محصول</span>
          <select name="type" id="prodType">
            <option value="simple">فیزیکی ساده (Simple)</option>
            <option value="variable">متغیر با رنگ/سایز (Variable)</option>
            <option value="digital">فایل دانلودی / دیجیتال (Digital)</option>
          </select>
        </label>
        <label class="fi-field"><span>دسته‌بندی</span>
          <select name="category_id" id="prodCategory">
            <option value="">— بدون دسته‌بندی —</option>
            <?php foreach ($categories as $c): ?>
              <option value="<?= (int)$c['id'] ?>"><?= $e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>

      <div class="fi-grid-2">
        <label class="fi-field"><span>قیمت (تومان)</span><input type="number" name="price" id="prodPrice" class="fi-input" min="0" value="0" dir="ltr"></label>
        <label class="fi-field"><span>قیمت با تخفیف (تومان، اختیاری)</span><input type="number" name="sale_price" id="prodSalePrice" class="fi-input" min="0" value="" dir="ltr" placeholder="خالی = بدون تخفیف"></label>
      </div>

      <div class="fi-grid-2">
        <label class="fi-field"><span>موجودی انبار</span><input type="number" name="stock" id="prodStock" class="fi-input" min="0" value="10" dir="ltr"></label>
        <label class="fi-field"><span>وضعیت انتشار</span>
          <select name="status" id="prodStatus">
            <option value="published">منتشر شده (قابل خرید)</option>
            <option value="draft">پیش‌نویس (مخفی)</option>
          </select>
        </label>
      </div>

      <div class="fi-grid-2">
        <label class="fi-field"><span>کد کالا (SKU، اختیاری)</span><input type="text" name="sku" id="prodSku" class="fi-input" dir="ltr" placeholder="SKU-101"></label>
        <label class="fi-field"><span>وزن محصول (گرم)</span><input type="number" name="weight_grams" id="prodWeight" class="fi-input" min="0" value="0" dir="ltr" placeholder="مثلاً 500"></label>
      </div>

      <div class="fi-grid-2">
        <label class="fi-field"><span>مالیات بر ارزش افزوده</span>
          <select name="taxable" id="prodTaxable">
            <option value="1">مشمول مالیات</option>
            <option value="0">معاف از مالیات</option>
          </select>
        </label>
        <div class="fi-field"><span>آدرس تصویر شاخص (اختیاری)</span><div style="display:flex;gap:6px"><input type="text" name="image" id="prodImage" class="fi-input" dir="ltr" placeholder="/uploads/shoe.webp" style="flex:1"><button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-fi-media-picker="#prodImage">رسانه</button></div></div>
      </div>

      <div class="fi-field">
        <span>آپلود مستقیم تصویر محصول (بکشید و رها کنید)</span>
        <div style="display:flex;align-items:center;gap:10px">
          <div style="flex:1"><input type="file" id="prodImageFile" accept="image/*"></div>
          <img id="prodImagePreview" src="" alt="" style="display:none;width:54px;height:54px;object-fit:cover;border-radius:10px;border:1px solid var(--fi-border)">
        </div>
      </div>

      <div class="fi-card" style="padding:12px 14px;background:var(--fi-surface-alt)">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px">
          <b style="font-size:13px">گالری تصاویر محصول (چندتصویری)</b>
          <div style="display:flex;gap:6px;align-items:center">
            <input type="hidden" id="prodGalleryPickTarget" value="">
            <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-fi-media-picker="#prodGalleryPickTarget">انتخاب از رسانه</button>
          </div>
        </div>
        <div id="prodGalleryDropzone" tabindex="0" role="button" aria-label="آپلود گروهی تصاویر گالری" style="margin-bottom:10px;border:1.5px dashed var(--fi-border);border-radius:10px;padding:12px;text-align:center;cursor:pointer;background:var(--fi-surface);transition:border-color .15s,background .15s">
          <input type="file" id="prodGalleryFiles" accept="image/*" multiple hidden>
          <div style="font-size:12.5px;font-weight:700;color:var(--fi-text)">چند تصویر را هم‌زمان اینجا بکشید و رها کنید یا کلیک کنید</div>
          <div id="prodGalleryProgress" style="font-size:11.5px;color:var(--fi-muted);margin-top:3px">آپلود گروهی سریع در پوشه فروشگاه (در صورت خالی بودن تصویر شاخص، اولین عکس خودکار انتخاب می‌شود)</div>
        </div>
        <div id="prodGalleryGrid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(92px,1fr));gap:8px"></div>
      </div>

      <label class="fi-field"><span>خلاصه کوتاه</span><input type="text" name="excerpt" id="prodExcerpt" class="fi-input" placeholder="توضیح یک‌خطی برای کارت محصول"></label>

      <div class="fi-card" style="padding:14px;background:var(--fi-surface-alt)">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
          <b style="font-size:13px">ویژگی‌های ساختاریافته (برند، رنگ، گارانتی…)</b>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="addAttrBtn">+ افزودن ویژگی</button>
        </div>
        <div id="attrsList"></div>
      </div>

      <div id="digitalBox" class="fi-card" style="display:none;padding:14px;background:var(--fi-surface-alt)">
        <label class="fi-field"><span>فایل دانلودی ذخیره‌شده</span><input type="text" name="digital_file" id="prodDigitalFile" class="fi-input" dir="ltr" readonly placeholder="پس از آپلود اینجا ثبت می‌شود"></label>
        <label class="fi-field" style="margin-bottom:0"><span>آپلود فایل دیجیتال (حداکثر ۵۰ مگابایت)</span><input type="file" id="digitalFileInput"></label>
      </div>

      <div id="variantsBox" class="fi-card" style="display:none;padding:14px;background:var(--fi-surface-alt)">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
          <b style="font-size:13px">متغیرهای محصول (رنگ، سایز، پکیج…)</b>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="addVariantBtn">+ افزودن متغیر</button>
        </div>
        <div id="variantsList"></div>
      </div>

      <label class="fi-field"><span>توضیحات کامل محصول</span><textarea name="description" id="prodDescription" class="fi-textarea" data-fi-richtext placeholder="مشخصات کامل محصول…"></textarea></label>

      <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:12px">
        <button type="button" class="fi-btn fi-btn--secondary" id="resetProdBtn">پاک کردن فرم</button>
        <button type="submit" class="fi-btn fi-btn--primary">ذخیره محصول</button>
      </div>
    </form>
  </div>
</aside>

<script nonce="<?= fi_csp_nonce() ?>">
(() => {
  const bar = document.getElementById('prodBulkBar');
  const cnt = document.getElementById('prodBulkCount');
  const syncBulk = () => {
    const n = document.querySelectorAll('.prod-chk:checked').length;
    if (bar) bar.style.display = n > 0 ? 'flex' : 'none';
    if (cnt) cnt.textContent = n + ' محصول انتخاب شده';
  };
  document.getElementById('prodCheckAll')?.addEventListener('change', () => setTimeout(syncBulk, 0));
  document.querySelectorAll('.prod-chk').forEach((c) => c.addEventListener('change', syncBulk));
  document.querySelectorAll('[data-quick-bulk]').forEach((b) => {
    b.addEventListener('click', () => {
      const sel = document.getElementById('prodBulkOp');
      if (sel) sel.value = b.dataset.quickBulk || '';
      document.getElementById('prodBulkApply')?.click();
    });
  });
  document.getElementById('emptyAddProdBtn')?.addEventListener('click', () => {
    document.getElementById('openProductDrawerBtn')?.click();
  });
})();
</script>
