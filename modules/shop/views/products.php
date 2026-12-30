<?php
declare(strict_types=1);
// View: Shop Products & Shopify-Style Centered 2-Column Product Editor Modal (Unified fi-ui.css)
$prodTypeLabels = [
  'simple' => 'فیزیکی ساده',
  'variable' => 'متغیر',
  'digital' => 'فایل دانلودی',
];
?>
<section class="sh-pane<?= $activeTab === 'products' ? ' active' : '' ?>" id="pane-products">
  <div class="fi-card">
    <div class="fi-card-hd">
      <div>
        <h2 class="fi-card-title">لیست محصولات</h2>
        <p class="fi-card-sub">مدیریت کالاهای فیزیکی، متغیر و فایل‌های دانلودی فروشگاه</p>
      </div>
      <div class="fi-row-gap">
        <span class="fi-badge fi-badge--neutral"><?= $prodTotal ?> محصول</span>
        <button type="button" class="fi-btn fi-btn--primary" id="openProductDrawerBtn"><?= fi_icon('plus', 15) ?><span>افزودن محصول</span></button>
      </div>
    </div>

    <form method="get" class="fi-toolbar">
      <input type="hidden" name="tab" value="products">
      <div class="fi-toolbar-group">
        <input type="search" name="pq" value="<?= $e($pq) ?>" class="fi-search" placeholder="جست‌وجو در عنوان، کد کالا یا نشانی…">
        <select name="pstatus" class="fi-input fi-prod-filter-sel" aria-label="فیلتر وضعیت">
          <option value="">همه وضعیت‌ها</option>
          <option value="published"<?= $pstatus === 'published' ? ' selected' : '' ?>>منتشرشده</option>
          <option value="draft"<?= $pstatus === 'draft' ? ' selected' : '' ?>>پیش‌نویس</option>
        </select>
        <select name="pcat" class="fi-input fi-prod-filter-sel" aria-label="فیلتر دسته‌بندی">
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
        <div class="fi-row-gap fi-mt-sm">
          <button type="button" class="fi-btn fi-btn--primary" id="emptyAddProdBtn"><?= fi_icon('plus', 15) ?><span>افزودن اولین محصول</span></button>
          <a class="fi-btn fi-btn--secondary" href="/admin/ai-sync.php">تولید محتوای محصول با هوش مصنوعی</a>
          <?php if (!function_exists('fi_module_enabled') || fi_module_enabled('wp-migrator', FASTILIE_ROOT)): ?>
            <a class="fi-btn fi-btn--secondary" href="/modules/wp-migrator/admin.php">انتقال از ووکامرس / وردپرس</a>
          <?php endif; ?>
        </div>
      </div>
    <?php else: ?>
      <!-- Contextual Bulk Action Bar (appears only when 1+ products are selected) -->
      <div id="prodBulkBar" class="fi-prod-bulk-bar">
        <span id="prodBulkCount" class="fi-prod-bulk-count">۰ محصول انتخاب شده</span>
        <div class="fi-prod-bulk-actions">
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-quick-bulk="publish">انتشار گروهی</button>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-quick-bulk="draft">تبدیل به پیش‌نویس</button>
          <select id="prodBulkCat" class="fi-input fi-prod-filter-sel" aria-label="انتخاب دسته‌بندی گروهی">
            <option value="">بدون دسته‌بندی</option>
            <?php foreach ($categories as $c): ?>
              <option value="<?= (int)$c['id'] ?>"><?= $e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-quick-bulk="set_category">تغییر دسته‌بندی</button>
          <button type="button" class="fi-btn fi-btn--danger fi-btn--sm" data-quick-bulk="delete">حذف گروهی</button>
        </div>
        <select id="prodBulkOp" data-fi-raw-select hidden><option value=""></option><option value="publish">publish</option><option value="draft">draft</option><option value="set_category">set_category</option><option value="delete">delete</option></select>
        <button type="button" id="prodBulkApply" hidden></button>
      </div>

      <div class="fi-table-wrap">
        <table class="fi-table fi-zebra fi-mobile-cards">
          <thead>
            <tr>
              <th><input type="checkbox" id="prodCheckAll" aria-label="انتخاب همه"></th>
              <th>تصویر</th>
              <th>عنوان محصول</th>
              <th>نوع</th>
              <th>قیمت</th>
              <th>موجودی</th>
              <th>وضعیت</th>
              <th class="fi-col-actions">عملیات</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($products as $p):
              $pTypeKey = (string)($p['type'] ?? 'simple');
              $pTypeLbl = $prodTypeLabels[$pTypeKey] ?? $pTypeKey;
              $pUrl = '/product/' . rawurlencode((string)$p['slug']) . '/';
            ?>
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
                    <a href="<?= $e($pUrl) ?>" target="_blank" rel="noopener" class="fi-prod-title-link"><?= $e($p['title']) ?></a>
                    <div dir="ltr"><a href="<?= $e($pUrl) ?>" target="_blank" rel="noopener" class="fi-prod-slug-link"><?= $e($pUrl) ?> ↗</a></div>
                  </div>
                </td>
                <td data-label="نوع"><span class="fi-badge fi-badge--neutral"><?= $e($pTypeLbl) ?></span></td>
                <td data-label="قیمت" class="fi-nowrap">
                  <div>
                    <?php if (!empty($p['sale_price'])): ?>
                      <s class="fi-prod-old-price"><?= $e($fmtPrice((int)$p['price'])) ?></s><br>
                      <b><?= $e($fmtPrice((int)$p['sale_price'])) ?></b>
                    <?php else: ?>
                      <b><?= $e($fmtPrice((int)$p['price'])) ?></b>
                    <?php endif; ?>
                  </div>
                </td>
                <td data-label="موجودی"><?= $pTypeKey === 'digital' ? 'نامحدود' : (int)$p['stock'] ?></td>
                <td data-label="وضعیت">
                  <span class="fi-badge <?= $p['status'] === 'published' ? 'fi-badge--ok' : 'fi-badge--warn' ?>">
                    <?= $p['status'] === 'published' ? 'منتشرشده' : 'پیش‌نویس' ?>
                  </span>
                </td>
                <td class="fi-mc-actions" data-label="عملیات">
                  <div class="fi-mc-btn-row fi-row-actions">
                    <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm edit-prod-btn" data-json="<?= $e(json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">ویرایش</button>
                    <button type="button" class="fi-btn fi-btn--ghost fi-btn--sm prod-quick-toggle" data-id="<?= (int)$p['id'] ?>" data-next-op="<?= $p['status'] === 'published' ? 'draft' : 'publish' ?>"><?= $p['status'] === 'published' ? 'پیش‌نویس' : 'انتشار' ?></button>
                    <a class="fi-btn fi-btn--ghost fi-btn--sm" href="<?= $e($pUrl) ?>" target="_blank" rel="noopener" title="مشاهده صفحه محصول">مشاهده ↗</a>
                    <button type="button" class="fi-btn fi-btn--danger fi-btn--sm del-prod-btn" data-id="<?= (int)$p['id'] ?>">حذف</button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ($prodTotalPages > 1): ?>
        <div class="fi-toolbar fi-mt-sm">
          <span class="fi-help">صفحه <?= $ppage ?> از <?= $prodTotalPages ?> (کل: <?= $prodTotal ?>)</span>
          <div class="fi-row-gap">
            <?php $pBaseQs = '?tab=products&pq=' . urlencode($pq) . '&pstatus=' . urlencode($pstatus) . '&pcat=' . (int)$pcat; ?>
            <?php if ($ppage > 1): ?><a class="fi-btn fi-btn--secondary fi-btn--sm" href="<?= $e($pBaseQs) ?>&ppage=<?= $ppage - 1 ?>">قبلی</a><?php endif; ?>
            <?php if ($ppage < $prodTotalPages): ?><a class="fi-btn fi-btn--secondary fi-btn--sm" href="<?= $e($pBaseQs) ?>&ppage=<?= $ppage + 1 ?>">بعدی</a><?php endif; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<aside class="fi-drawer fi-product-modal" id="productDrawer" role="dialog" aria-modal="true" aria-labelledby="prodFormTitle">
  <div class="fi-drawer-head">
    <h2 id="prodFormTitle">افزودن محصول جدید</h2>
    <div class="fi-row-gap">
      <a id="prodDrawerViewLink" class="fi-btn fi-btn--secondary fi-btn--sm" href="#" target="_blank" rel="noopener" style="display:none">مشاهده محصول ↗</a>
      <button type="button" class="fi-btn fi-btn--ghost fi-btn--sm" data-close-drawer="productDrawer">بستن ✕</button>
    </div>
  </div>
  <div class="fi-drawer-body">
    <form id="productForm">
      <input type="hidden" name="id" id="prodId" value="0">

      <div class="fi-prod-layout">
        <!-- ستون اصلی: اطلاعات محصول، تصاویر، توضیحات و ویژگی‌ها -->
        <div class="fi-prod-col">
          <div class="fi-prod-panel">
            <h3 class="fi-prod-panel-title">اطلاعات پایه محصول</h3>
            <div class="fi-grid-2">
              <label class="fi-field"><span>عنوان محصول *</span><input type="text" name="title" id="prodTitle" class="fi-input" required placeholder="مثلاً کفش رانینگ نایکی"></label>
              <label class="fi-field"><span>نشانی انگلیسی (اختیاری)</span><input type="text" name="slug" id="prodSlug" class="fi-input" dir="ltr" placeholder="nike-running-shoe"></label>
            </div>
            <label class="fi-field"><span>خلاصه کوتاه</span><input type="text" name="excerpt" id="prodExcerpt" class="fi-input" placeholder="توضیح یک‌خطی برای نمایش در کارت محصول"></label>
          </div>

          <div class="fi-prod-panel">
            <div class="fi-prod-panel-hd">
              <h3 class="fi-prod-panel-title">تصویر شاخص و گالری محصول</h3>
              <div class="fi-row-gap">
                <input type="hidden" id="prodGalleryPickTarget" value="">
                <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-fi-media-picker="#prodGalleryPickTarget">انتخاب گالری از رسانه</button>
              </div>
            </div>
            <div class="fi-field">
              <span>تصویر شاخص</span>
              <div class="fi-prod-img-row">
                <input type="text" name="image" id="prodImage" class="fi-input" dir="ltr" placeholder="/uploads/shoe.webp">
                <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-fi-media-picker="#prodImage">انتخاب از رسانه</button>
                <img id="prodImagePreview" src="" alt="" class="fi-prod-img-preview">
              </div>
            </div>
            <label class="fi-field"><span>آپلود مستقیم تصویر شاخص</span><input type="file" id="prodImageFile" accept="image/*"></label>
            <div id="prodGalleryDropzone" tabindex="0" role="button" aria-label="آپلود گروهی تصاویر گالری" class="fi-gallery-dropzone">
              <input type="file" id="prodGalleryFiles" accept="image/*" multiple hidden>
              <div class="fi-gallery-dz-title">چند تصویر گالری را هم‌زمان اینجا بکشید و رها کنید یا کلیک کنید</div>
              <div id="prodGalleryProgress" class="fi-gallery-dz-sub">آپلود گروهی سریع در پوشه فروشگاه (در صورت خالی بودن تصویر شاخص، اولین عکس خودکار انتخاب می‌شود)</div>
            </div>
            <div id="prodGalleryGrid" class="fi-gallery-grid"></div>
          </div>

          <div class="fi-prod-panel">
            <h3 class="fi-prod-panel-title">توضیحات کامل محصول</h3>
            <label class="fi-field"><textarea name="description" id="prodDescription" class="fi-textarea" data-fi-richtext placeholder="مشخصات و توضیحات کامل محصول…"></textarea></label>
          </div>

          <div class="fi-prod-panel">
            <div class="fi-prod-panel-hd">
              <h3 class="fi-prod-panel-title">ویژگی‌های ساختاریافته (برند، رنگ، گارانتی…)</h3>
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="addAttrBtn">+ افزودن ویژگی</button>
            </div>
            <div id="attrsList"></div>
          </div>

          <div id="digitalBox" class="fi-prod-panel" style="display:none">
            <h3 class="fi-prod-panel-title">فایل دانلودی محصول</h3>
            <label class="fi-field"><span>فایل دانلودی ذخیره‌شده</span><input type="text" name="digital_file" id="prodDigitalFile" class="fi-input" dir="ltr" readonly placeholder="پس از آپلود اینجا ثبت می‌شود"></label>
            <label class="fi-field"><span>آپلود فایل دیجیتال (حداکثر ۵۰ مگابایت)</span><input type="file" id="digitalFileInput"></label>
          </div>

          <div id="variantsBox" class="fi-prod-panel" style="display:none">
            <div class="fi-prod-panel-hd">
              <h3 class="fi-prod-panel-title">متغیرهای محصول (رنگ، سایز، پکیج…)</h3>
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="addVariantBtn">+ افزودن متغیر</button>
            </div>
            <div id="variantsList"></div>
          </div>
        </div>

        <!-- ستون کناری: انتشار، دسته‌بندی، قیمت و انبارداری -->
        <div class="fi-prod-col">
          <div class="fi-prod-panel">
            <h3 class="fi-prod-panel-title">انتشار و دسته‌بندی</h3>
            <label class="fi-field"><span>وضعیت انتشار</span>
              <select name="status" id="prodStatus">
                <option value="published">منتشر شده (قابل خرید)</option>
                <option value="draft">پیش‌نویس (مخفی)</option>
              </select>
            </label>
            <label class="fi-field"><span>نوع محصول</span>
              <select name="type" id="prodType">
                <option value="simple">فیزیکی ساده</option>
                <option value="variable">متغیر (رنگ، سایز و…)</option>
                <option value="digital">فایل دانلودی (دیجیتال)</option>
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

          <div class="fi-prod-panel">
            <h3 class="fi-prod-panel-title">قیمت‌گذاری و مالیات</h3>
            <label class="fi-field"><span>قیمت (تومان)</span><input type="number" name="price" id="prodPrice" class="fi-input" min="0" value="0" dir="ltr"></label>
            <label class="fi-field"><span>قیمت با تخفیف (تومان، اختیاری)</span><input type="number" name="sale_price" id="prodSalePrice" class="fi-input" min="0" value="" dir="ltr" placeholder="خالی = بدون تخفیف"></label>
            <label class="fi-field"><span>مالیات بر ارزش افزوده</span>
              <select name="taxable" id="prodTaxable">
                <option value="1">مشمول مالیات</option>
                <option value="0">معاف از مالیات</option>
              </select>
            </label>
          </div>

          <div class="fi-prod-panel">
            <h3 class="fi-prod-panel-title">انبارداری و ارسال</h3>
            <label class="fi-field"><span>موجودی انبار</span><input type="number" name="stock" id="prodStock" class="fi-input" min="0" value="10" dir="ltr"></label>
            <label class="fi-field"><span>کد کالا (اختیاری)</span><input type="text" name="sku" id="prodSku" class="fi-input" dir="ltr" placeholder="مثلاً P-101"></label>
            <label class="fi-field"><span>وزن محصول (گرم)</span><input type="number" name="weight_grams" id="prodWeight" class="fi-input" min="0" value="0" dir="ltr" placeholder="مثلاً 500"></label>
          </div>
        </div>
      </div>
    </form>
  </div>
  <div class="fi-drawer-foot">
    <button type="button" class="fi-btn fi-btn--ghost" id="resetProdBtn">پاک کردن فرم</button>
    <div class="fi-row-gap">
      <button type="button" class="fi-btn fi-btn--secondary" data-close-drawer="productDrawer">انصراف</button>
      <button type="submit" form="productForm" class="fi-btn fi-btn--primary">ذخیره محصول</button>
    </div>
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
