<?php
declare(strict_types=1);
// View: Shop Products & Centered 2-Column Product Editor Modal
$prodTypeLabels = [
  'simple' => 'فیزیکی',
  'variable' => 'متغیر',
  'digital' => 'دیجیتال',
];
?>
<section class="sh-pane<?= $activeTab === 'products' ? ' active' : '' ?>" id="pane-products">
  <div id="prodSkelOverlay" class="fi-prod-skel" hidden aria-hidden="true">
    <div class="fi-kpi-strip">
      <div class="fi-kpi-tile"><span class="fi-skeleton fi-skeleton--sm" style="width:42%"></span><div class="fi-kpi-row" style="margin-top:14px"><span class="fi-skeleton" style="width:48%;height:22px"></span><span class="fi-skeleton" style="width:26%;height:22px;border-radius:999px"></span></div></div>
      <div class="fi-kpi-tile"><span class="fi-skeleton fi-skeleton--sm" style="width:42%"></span><div class="fi-kpi-row" style="margin-top:14px"><span class="fi-skeleton" style="width:36%;height:22px"></span><span class="fi-skeleton" style="width:32%;height:22px;border-radius:999px"></span></div></div>
      <div class="fi-kpi-tile"><span class="fi-skeleton fi-skeleton--sm" style="width:38%"></span><div class="fi-kpi-row" style="margin-top:14px"><span class="fi-skeleton" style="width:52%;height:22px"></span><span class="fi-skeleton" style="width:22%;height:22px;border-radius:999px"></span></div></div>
    </div>
    <div class="fi-card fi-prod-skel-bar">
      <span class="fi-skeleton" style="flex:1;max-width:340px;height:38px;border-radius:999px"></span>
      <div style="display:flex;gap:10px">
        <span class="fi-skeleton" style="width:92px;height:38px;border-radius:999px"></span>
        <span class="fi-skeleton" style="width:92px;height:38px;border-radius:999px"></span>
      </div>
    </div>
    <div class="fi-card fi-prod-skel-table">
      <?php for ($si = 0; $si < 5; $si++): ?>
      <div class="fi-prod-skel-row">
        <div class="fi-prod-skel-cell-prod">
          <span class="fi-skeleton fi-prod-skel-thumb"></span>
          <div style="flex:1;display:flex;flex-direction:column;gap:8px">
            <span class="fi-skeleton" style="width:68%;height:13px"></span>
            <span class="fi-skeleton" style="width:38%;height:10px"></span>
          </div>
        </div>
        <span class="fi-skeleton" style="width:82px;height:18px;border-radius:999px"></span>
        <span class="fi-skeleton" style="width:74px;height:18px;border-radius:999px"></span>
        <span class="fi-skeleton" style="width:72px;height:22px;border-radius:999px"></span>
        <span class="fi-skeleton" style="width:28px;height:28px;border-radius:999px"></span>
      </div>
      <?php endfor; ?>
    </div>
  </div>
  <div class="fi-kpi-strip">
    <div class="fi-kpi-tile">
      <span class="fi-kpi-label">کل محصولات فعال</span>
      <div class="fi-kpi-row">
        <strong class="fi-kpi-val"><?= (int)$prodActiveCount ?> محصول</strong>
        <span class="fi-badge fi-badge--ok"><?= (int)$prodDigitalCount ?> دیجیتال · <?= (int)$prodPhysicalCount ?> فیزیکی</span>
      </div>
    </div>
    <div class="fi-kpi-tile">
      <span class="fi-kpi-label">رو به اتمام موجودی</span>
      <div class="fi-kpi-row">
        <strong class="fi-kpi-val"><?= (int)$prodLowStockCount ?> کالا</strong>
        <span class="fi-badge <?= $prodLowStockCount > 0 ? 'fi-badge--warn' : 'fi-badge--neutral' ?>">کمتر از ۵ عدد</span>
      </div>
    </div>
    <div class="fi-kpi-tile">
      <span class="fi-kpi-label">پرفروش‌ترین هفته</span>
      <div class="fi-kpi-row">
        <strong class="fi-kpi-val--title" title="<?= $e($prodTopTitle) ?>"><?= $e($prodTopTitle) ?></strong>
        <span class="fi-kpi-meta"><?= (int)$prodTopSales ?> فروش</span>
      </div>
    </div>
  </div>

  <div class="fi-card">
    <div class="fi-seg-toolbar">
      <div class="fi-seg-pills" role="group" aria-label="فیلتر محصولات">
        <a class="fi-seg-pill<?= $ptype === '' ? ' active' : '' ?>" href="?tab=products<?= $pq !== '' ? '&amp;pq=' . urlencode($pq) : '' ?><?= $pcat > 0 ? '&amp;pcat=' . (int)$pcat : '' ?>">همه (<?= (int)$prodAllCount ?>)</a>
        <a class="fi-seg-pill<?= $ptype === 'digital' ? ' active' : '' ?>" href="?tab=products&amp;ptype=digital<?= $pq !== '' ? '&amp;pq=' . urlencode($pq) : '' ?>">دیجیتال</a>
        <a class="fi-seg-pill<?= $ptype === 'physical' ? ' active' : '' ?>" href="?tab=products&amp;ptype=physical<?= $pq !== '' ? '&amp;pq=' . urlencode($pq) : '' ?>">فیزیکی</a>
        <a class="fi-seg-pill<?= $ptype === 'low_stock' ? ' active' : '' ?>" href="?tab=products&amp;ptype=low_stock<?= $pq !== '' ? '&amp;pq=' . urlencode($pq) : '' ?>">موجودی کم</a>
      </div>
      <div class="fi-row-gap">
        <form method="get" class="fi-row-gap">
          <input type="hidden" name="tab" value="products">
          <?php if ($ptype !== ''): ?><input type="hidden" name="ptype" value="<?= $e($ptype) ?>"><?php endif; ?>
          <span class="fi-pill-search">
            <?= fi_icon('search', 15) ?>
            <input type="search" name="pq" value="<?= $e($pq) ?>" class="fi-search" placeholder="جستجوی نام یا شناسه محصول…">
          </span>
          <select name="pstatus" class="fi-input fi-prod-filter-sel" aria-label="فیلتر وضعیت" onchange="this.form.submit()">
            <option value="">همه وضعیت‌ها</option>
            <option value="published"<?= $pstatus === 'published' ? ' selected' : '' ?>>منتشرشده</option>
            <option value="draft"<?= $pstatus === 'draft' ? ' selected' : '' ?>>پیش‌نویس</option>
          </select>
          <?php if ($categories): ?>
            <select name="pcat" class="fi-input fi-prod-filter-sel" aria-label="فیلتر دسته‌بندی" onchange="this.form.submit()">
              <option value="0">همه دسته‌ها</option>
              <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['id'] ?>"<?= $pcat === (int)$c['id'] ? ' selected' : '' ?>><?= $e($c['name']) ?></option>
              <?php endforeach; ?>
            </select>
          <?php endif; ?>
        </form>
        <button type="button" class="fi-btn fi-btn--secondary" id="openPriceCsvModalBtn"><?= fi_icon('upload-cloud', 15) ?><span>آپدیت گروهی قیمت (CSV)</span></button>
        <button type="button" class="fi-btn fi-btn--primary" id="openProductDrawerBtn"><?= fi_icon('plus', 15) ?><span>افزودن محصول</span></button>
      </div>
    </div>

    <?php if (!$products): ?>
      <div class="fi-empty">
        <b><?= ($pq !== '' || $pstatus !== '' || $pcat > 0 || $ptype !== '') ? 'محصولی با این فیلتر پیدا نشد' : 'هنوز محصولی ثبت نشده است' ?></b>
        <div class="fi-row-gap fi-mt-sm">
          <button type="button" class="fi-btn fi-btn--primary" id="emptyAddProdBtn"><?= fi_icon('plus', 15) ?><span>افزودن محصول جدید</span></button>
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
              <th class="fi-col-chk"><input type="checkbox" id="prodCheckAll" aria-label="انتخاب همه"></th>
              <th>محصول</th>
              <th>دسته‌بندی</th>
              <th>قیمت</th>
              <th>موجودی</th>
              <th>وضعیت</th>
              <th class="fi-col-actions">اقدام</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($products as $p):
              $pTypeKey = (string)($p['type'] ?? 'simple');
              $pUrl = '/product/' . rawurlencode((string)$p['slug']) . '/';
              $pSku = trim((string)($p['sku'] ?? ''));
              $pCatLabel = trim((string)($p['category_name'] ?? '')) ?: ($prodTypeLabels[$pTypeKey] ?? 'عمومی');
              $isLowStock = $pTypeKey !== 'digital' && (int)$p['stock'] < 5;
              $statusBadgeCls = $p['status'] !== 'published' ? 'fi-badge--neutral' : ($isLowStock ? 'fi-badge--warn' : 'fi-badge--ok');
              $statusBadgeText = $p['status'] !== 'published' ? 'پیش‌نویس' : ($isLowStock ? 'موجودی کم' : 'منتشرشده');
            ?>
              <tr>
                <td class="fi-mc-check" data-label="انتخاب"><input type="checkbox" class="prod-chk" value="<?= (int)$p['id'] ?>" aria-label="انتخاب محصول"></td>
                <td class="fi-mc-title" data-label="محصول">
                  <div class="fi-prod-cell">
                    <?php if (!empty($p['image'])): ?>
                      <img class="fi-table-thumb" src="<?= $e($p['image']) ?>" alt="" loading="lazy">
                    <?php else: ?>
                      <img class="fi-table-thumb" src="/assets/placeholder.svg" alt="" loading="lazy">
                    <?php endif; ?>
                    <div>
                      <a href="<?= $e($pUrl) ?>" target="_blank" rel="noopener" class="fi-prod-title-link"><?= $e($p['title']) ?></a>
                      <div class="fi-muted-xs"><?= $pSku !== '' ? 'شناسه: ' . $e($pSku) : $e($pUrl) ?></div>
                    </div>
                  </div>
                </td>
                <td data-label="دسته‌بندی" class="fi-cell-muted"><?= $e($pCatLabel) ?></td>
                <td data-label="قیمت" class="fi-nowrap">
                  <?php if (!empty($p['sale_price'])): ?>
                    <s class="fi-prod-old-price"><?= $e($fmtPrice((int)$p['price'])) ?></s><br>
                    <b><?= $e($fmtPrice((int)$p['sale_price'])) ?></b>
                  <?php else: ?>
                    <b><?= $e($fmtPrice((int)$p['price'])) ?></b>
                  <?php endif; ?>
                </td>
                <td data-label="موجودی" class="fi-nowrap">
                  <?php if ($pTypeKey === 'digital'): ?>
                    <span class="fi-cell-muted">نامحدود (دیجیتال)</span>
                  <?php elseif ($isLowStock): ?>
                    <span class="fi-stock-low"><?= (int)$p['stock'] ?> عدد باقی‌مانده</span>
                  <?php else: ?>
                    <span><?= (int)$p['stock'] ?> عدد</span>
                  <?php endif; ?>
                </td>
                <td data-label="وضعیت">
                  <span class="fi-badge <?= $statusBadgeCls ?>"><?= $e($statusBadgeText) ?></span>
                </td>
                <td class="fi-mc-actions" data-label="اقدام">
                  <div class="fi-mc-btn-row fi-row-actions">
                    <a class="fi-btn fi-btn--ghost fi-btn--sm" href="<?= $e($pUrl) ?>" target="_blank" rel="noopener" title="مشاهده صفحه محصول">مشاهده</a>
                    <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm edit-prod-btn" data-json="<?= $e(json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">ویرایش</button>
                    <button type="button" class="fi-btn fi-btn--ghost fi-btn--sm prod-quick-toggle" data-id="<?= (int)$p['id'] ?>" data-next-op="<?= $p['status'] === 'published' ? 'draft' : 'publish' ?>"><?= $p['status'] === 'published' ? 'پیش‌نویس' : 'انتشار' ?></button>
                    <button type="button" class="fi-btn fi-btn--danger fi-btn--sm del-prod-btn" data-id="<?= (int)$p['id'] ?>" data-title="<?= $e($p['title']) ?>">حذف</button>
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
            <?php $pBaseQs = '?tab=products&pq=' . urlencode($pq) . '&pstatus=' . urlencode($pstatus) . '&pcat=' . (int)$pcat . '&ptype=' . urlencode($ptype); ?>
            <?php if ($ppage > 1): ?><a class="fi-btn fi-btn--secondary fi-btn--sm" href="<?= $e($pBaseQs) ?>&ppage=<?= $ppage - 1 ?>">قبلی</a><?php endif; ?>
            <?php if ($ppage < $prodTotalPages): ?><a class="fi-btn fi-btn--secondary fi-btn--sm" href="<?= $e($pBaseQs) ?>&ppage=<?= $ppage + 1 ?>">بعدی</a><?php endif; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<aside class="fi-drawer fi-product-modal fi-pm-v3" id="productDrawer" role="dialog" aria-modal="true" aria-labelledby="prodFormTitle">
  <div class="fi-pm-head">
    <div class="fi-pm-head-title">
      <h2 id="prodFormTitle">افزودن محصول جدید</h2>
      <span id="prodErrBadge" class="fi-pm-err-badge" hidden></span>
      <a id="prodDrawerViewLink" class="fi-btn fi-btn--secondary fi-btn--sm" href="#" target="_blank" rel="noopener" style="display:none">مشاهده محصول ↗</a>
    </div>
    <button type="button" class="fi-pm-close" data-close-drawer="productDrawer" aria-label="بستن">✕</button>
  </div>
  <div id="prodErrBanner" class="fi-pm-err-banner" role="alert" hidden>
    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <span>لطفاً پیش از ذخیره، موارد مشخص‌شده در فرم را اصلاح کنید.</span>
  </div>
  <div class="fi-pm-body">
    <form id="productForm" class="fi-pm-form" novalidate>
      <input type="hidden" name="id" id="prodId" value="0">
      <select name="type" id="prodType" data-fi-raw-select hidden>
        <option value="simple">فیزیکی ساده</option>
        <option value="variable">متغیر (رنگ/سایز)</option>
        <option value="digital">فایل دانلودی</option>
      </select>
      <select name="taxable" id="prodTaxable" data-fi-raw-select hidden>
        <option value="1">مشمول مالیات</option>
        <option value="0">معاف از مالیات</option>
      </select>
      <select name="status" id="prodStatus" data-fi-raw-select hidden>
        <option value="published">منتشرشده</option>
        <option value="draft">پیش‌نویس</option>
      </select>

      <div class="fi-pm-grid">
        <!-- ستون راست (سفید): اطلاعات اصلی محصول -->
        <div class="fi-pm-main">
          <label class="fi-pm-field">
            <span class="fi-pm-lbl">عنوان محصول</span>
            <input type="text" name="title" id="prodTitle" class="fi-input fi-pm-pill-inp" required placeholder="مثلاً: دوره جامع طراحی رابط کاربری">
            <span class="fi-field-err" id="prodTitleErr" hidden></span>
          </label>

          <div class="fi-pm-field">
            <span class="fi-pm-lbl">نوع محصول</span>
            <div class="fi-pm-seg" id="prodTypeSeg" role="radiogroup" aria-label="نوع محصول">
              <button type="button" class="fi-pm-seg-btn is-active" data-prod-type="simple" aria-pressed="true">فیزیکی ساده</button>
              <button type="button" class="fi-pm-seg-btn" data-prod-type="variable" aria-pressed="false">متغیر (رنگ/سایز)</button>
              <button type="button" class="fi-pm-seg-btn" data-prod-type="digital" aria-pressed="false">فایل دانلودی</button>
            </div>
          </div>

          <div class="fi-pm-row-2">
            <label class="fi-pm-field">
              <span class="fi-pm-lbl">قیمت (تومان)</span>
              <input type="number" name="price" id="prodPrice" class="fi-input fi-pm-pill-inp" min="0" value="0" dir="ltr" placeholder="0">
              <span class="fi-field-err" id="prodPriceErr" hidden></span>
            </label>
            <label class="fi-pm-field">
              <span class="fi-pm-lbl">قیمت با تخفیف</span>
              <input type="number" name="sale_price" id="prodSalePrice" class="fi-input fi-pm-pill-inp" min="0" value="" dir="ltr" placeholder="اختیاری">
              <span class="fi-field-err" id="prodSalePriceErr" hidden></span>
            </label>
          </div>

          <label class="fi-pm-field">
            <span class="fi-pm-lbl">توضیح کوتاه</span>
            <textarea name="excerpt" id="prodExcerpt" class="fi-textarea fi-pm-textarea" rows="3" placeholder="یک توضیح کوتاه و خوانا درباره ویژگی‌های اصلی این محصول..."></textarea>
          </label>

          <div id="digitalBox" class="fi-pm-subbox" style="display:none">
            <h3 class="fi-pm-subbox-title">فایل دانلودی محصول</h3>
            <label class="fi-pm-field">
              <span class="fi-pm-lbl">فایل ذخیره‌شده</span>
              <input type="text" name="digital_file" id="prodDigitalFile" class="fi-input fi-pm-pill-inp" dir="ltr" readonly placeholder="پس از آپلود اینجا ثبت می‌شود">
            </label>
            <label class="fi-pm-field">
              <span class="fi-pm-lbl">آپلود فایل دیجیتال (حداکثر ۵۰ مگابایت)</span>
              <input type="file" id="digitalFileInput">
            </label>
          </div>

          <div id="variantsBox" class="fi-pm-subbox" style="display:none">
            <div class="fi-pm-subbox-hd">
              <h3 class="fi-pm-subbox-title">متغیرهای محصول (رنگ، سایز، پکیج…)</h3>
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="addVariantBtn">+ افزودن متغیر</button>
            </div>
            <div id="variantsList"></div>
          </div>

          <details class="fi-pm-more" id="prodMoreDetails">
            <summary class="fi-pm-more-sum">
              <span>جزئیات بیشتر (توضیحات کامل، گالری، ویژگی‌ها، کد کالا و وزن)</span>
              <span class="fi-pm-more-chev" aria-hidden="true">▾</span>
            </summary>
            <div class="fi-pm-more-body">
              <div class="fi-pm-row-3">
                <label class="fi-pm-field">
                  <span class="fi-pm-lbl">نشانی انگلیسی (اختیاری)</span>
                  <input type="text" name="slug" id="prodSlug" class="fi-input fi-pm-pill-inp" dir="ltr" placeholder="product-slug">
                </label>
                <label class="fi-pm-field">
                  <span class="fi-pm-lbl">کد کالا (SKU)</span>
                  <input type="text" name="sku" id="prodSku" class="fi-input fi-pm-pill-inp" dir="ltr" placeholder="مثلاً P-101">
                </label>
                <label class="fi-pm-field">
                  <span class="fi-pm-lbl">وزن (گرم)</span>
                  <input type="number" name="weight_grams" id="prodWeight" class="fi-input fi-pm-pill-inp" min="0" value="0" dir="ltr" placeholder="500">
                </label>
              </div>

              <label class="fi-pm-field">
                <span class="fi-pm-lbl">توضیحات کامل محصول</span>
                <textarea name="description" id="prodDescription" class="fi-textarea" data-fi-richtext placeholder="مشخصات و توضیحات کامل محصول…"></textarea>
              </label>

              <div class="fi-pm-subbox">
                <div class="fi-pm-subbox-hd">
                  <h3 class="fi-pm-subbox-title">گالری تصاویر اضافی</h3>
                  <input type="hidden" id="prodGalleryPickTarget" value="">
                  <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" data-fi-media-picker="#prodGalleryPickTarget">انتخاب از رسانه</button>
                </div>
                <div id="prodGalleryDropzone" tabindex="0" role="button" aria-label="آپلود گروهی تصاویر گالری" class="fi-gallery-dropzone">
                  <input type="file" id="prodGalleryFiles" accept="image/*" multiple hidden data-no-dropzone="1">
                  <div class="fi-gallery-dz-title">چند تصویر گالری را اینجا بکشید یا کلیک کنید</div>
                  <div id="prodGalleryProgress" class="fi-gallery-dz-sub">آپلود گروهی سریع در پوشه فروشگاه</div>
                </div>
                <div id="prodGalleryGrid" class="fi-gallery-grid"></div>
              </div>

              <div class="fi-pm-subbox">
                <div class="fi-pm-subbox-hd">
                  <h3 class="fi-pm-subbox-title">ویژگی‌های ساختاریافته (برند، رنگ، گارانتی…)</h3>
                  <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm" id="addAttrBtn">+ افزودن ویژگی</button>
                </div>
                <div id="attrsList"></div>
              </div>
            </div>
          </details>
        </div>

        <!-- ستون چپ (خاکستری نرم): تصویر اصلی، دسته‌بندی، موجودی و تنظیمات -->
        <div class="fi-pm-side">
          <div class="fi-pm-field">
            <span class="fi-pm-lbl">تصویر اصلی محصول</span>
            <input type="hidden" name="image" id="prodImage" value="">
            <div class="fi-pm-img-dz" id="prodImageDropzone" tabindex="0" role="button" aria-label="انتخاب یا رها کردن تصویر اصلی محصول">
              <img id="prodImagePreview" src="" alt="" class="fi-pm-img-prev">
              <div class="fi-pm-img-ph" id="prodImagePlaceholder">
                <span class="fi-pm-img-ico" aria-hidden="true"><?= fi_icon('image', 18) ?></span>
                <strong>انتخاب یا رها کردن تصویر</strong>
                <span>ابعاد پیشنهادی: مربعی یا ۴:۳</span>
              </div>
              <input type="file" id="prodImageFile" accept="image/*" class="fi-sr-only" data-no-dropzone="1">
            </div>
            <div class="fi-pm-img-actions">
              <button type="button" class="fi-pm-link-btn" data-fi-media-picker="#prodImage">انتخاب از کتابخانه رسانه</button>
              <button type="button" class="fi-pm-link-btn fi-pm-link-btn--danger" id="prodImageClearBtn" style="display:none">حذف تصویر</button>
            </div>
          </div>

          <label class="fi-pm-field">
            <span class="fi-pm-lbl">دسته‌بندی</span>
            <select name="category_id" id="prodCategory" class="fi-input fi-pm-pill-inp">
              <option value="">— بدون دسته‌بندی —</option>
              <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['id'] ?>"><?= $e($c['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>

          <label class="fi-pm-field">
            <span class="fi-pm-lbl">موجودی انبار</span>
            <input type="number" name="stock" id="prodStock" class="fi-input fi-pm-pill-inp" min="0" value="10" dir="ltr">
          </label>

          <div class="fi-pm-toggles">
            <label class="fi-pm-toggle-row">
              <span class="fi-pm-toggle-copy">
                <strong>مشمول مالیات بر ارزش افزوده</strong>
                <span>محاسبه خودکار مالیات در سبد خرید</span>
              </span>
              <input type="checkbox" id="prodTaxableToggle" class="fi-pm-chk" checked>
            </label>

            <label class="fi-pm-toggle-row">
              <span class="fi-pm-toggle-copy">
                <strong>انتشار در ویترین</strong>
                <span>نمایش فوری در فروشگاه عمومی</span>
              </span>
              <input type="checkbox" id="prodStatusToggle" class="fi-pm-chk" checked>
            </label>
          </div>
        </div>
      </div>
    </form>
  </div>
  <div class="fi-pm-foot">
    <button type="button" class="fi-btn fi-btn--ghost fi-btn--sm" id="resetProdBtn">پاک کردن فرم</button>
    <div class="fi-pm-foot-actions">
      <button type="button" class="fi-btn fi-btn--secondary fi-pm-pill-btn" data-close-drawer="productDrawer">انصراف</button>
      <button type="submit" form="productForm" class="fi-btn fi-btn--primary fi-pm-pill-btn">✓ ذخیره محصول</button>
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

<!-- Bulk CSV Price & Stock Update Modal -->
<div id="priceCsvModal" class="fi-modal-backdrop--csv" style="display:none" role="dialog" aria-modal="true" aria-labelledby="priceCsvModalTitle">
  <div class="fi-card fi-modal-card--csv">
    <div class="fi-flex-between fi-modal-hd--csv">
      <div>
        <h3 id="priceCsvModalTitle" class="fi-modal-title--csv">آپدیت گروهی قیمت و موجودی با فایل CSV / اکسل</h3>
        <p class="fi-muted-xs fi-modal-sub--csv">ابتدا فایل فعلی محصولات را دانلود کنید، قیمت یا موجودی را در اکسل تغییر دهید و همین‌جا با پیش‌نمایش امن اعمال کنید (تنوع‌ها و توضیحات دست‌نخورده می‌مانند).</p>
      </div>
      <button type="button" class="fi-btn fi-btn--ghost fi-btn--sm" id="closePriceCsvModalBtn" aria-label="بستن">✕</button>
    </div>

    <div class="fi-row-gap fi-csv-toolbar">
      <a class="fi-btn fi-btn--secondary fi-btn--sm" href="/modules/shop/api.php?action=products_export_csv"><?= fi_icon('download', 14) ?><span>۱. دانلود فایل فعلی (CSV)</span></a>
      <label class="fi-btn fi-btn--ghost fi-btn--sm fi-csv-file-label">
        <span>۲. انتخاب فایل ویرایش‌شده (.csv)</span>
        <input type="file" id="priceCsvFileInput" accept=".csv,text/csv" style="display:none">
      </label>
      <span id="priceCsvFileName" class="fi-muted-xs">هنوز فایلی انتخاب نشده</span>
    </div>

    <div id="priceCsvNotice" class="fi-notice fi-csv-notice"></div>

    <div id="priceCsvPreviewWrap" class="fi-csv-preview-wrap" style="display:none">
      <div id="priceCsvSummary" class="fi-muted-xs fi-csv-summary"></div>
      <div class="fi-table-wrap fi-csv-table-scroll">
        <table class="fi-table fi-zebra fi-w-full">
          <thead>
            <tr>
              <th>محصول</th>
              <th>قیمت (قبل ← بعد)</th>
              <th>حراجی</th>
              <th>موجودی</th>
              <th>وضعیت</th>
            </tr>
          </thead>
          <tbody id="priceCsvPreviewBody"></tbody>
        </table>
      </div>
    </div>

    <div class="fi-flex-between fi-csv-foot">
      <button type="button" class="fi-btn fi-btn--secondary" id="btnPreviewPriceCsv" disabled>بررسی و پیش‌نمایش تغییرات</button>
      <div class="fi-row-gap">
        <button type="button" class="fi-btn fi-btn--ghost" id="cancelPriceCsvModalBtn">انصراف</button>
        <button type="button" class="fi-btn fi-btn--primary" id="btnApplyPriceCsv" disabled>✓ تایید و اعمال روی فروشگاه</button>
      </div>
    </div>
  </div>
</div>

<script nonce="<?= fi_csp_nonce() ?>">
(() => {
  const modal = document.getElementById('priceCsvModal');
  const openBtn = document.getElementById('openPriceCsvModalBtn');
  const closeBtn = document.getElementById('closePriceCsvModalBtn');
  const cancelBtn = document.getElementById('cancelPriceCsvModalBtn');
  const fileIn = document.getElementById('priceCsvFileInput');
  const fileNameEl = document.getElementById('priceCsvFileName');
  const btnPrev = document.getElementById('btnPreviewPriceCsv');
  const btnApply = document.getElementById('btnApplyPriceCsv');
  const notice = document.getElementById('priceCsvNotice');
  const wrap = document.getElementById('priceCsvPreviewWrap');
  const sumEl = document.getElementById('priceCsvSummary');
  const tbody = document.getElementById('priceCsvPreviewBody');
  let csvReady = false;

  const setMsg = (txt, kind = 'info') => {
    if (!notice) return;
    if (!txt) { notice.className = 'fi-notice'; notice.textContent = ''; return; }
    notice.textContent = txt;
    notice.className = 'fi-notice is-show fi-notice--' + (kind === 'err' ? 'err' : (kind === 'ok' ? 'ok' : 'info'));
  };
  const toggleModal = (show) => {
    if (modal) modal.style.display = show ? 'flex' : 'none';
    if (!show) { setMsg(''); }
  };
  openBtn?.addEventListener('click', () => toggleModal(true));
  closeBtn?.addEventListener('click', () => toggleModal(false));
  cancelBtn?.addEventListener('click', () => toggleModal(false));
  modal?.addEventListener('click', (e) => { if (e.target === modal) toggleModal(false); });

  fileIn?.addEventListener('change', () => {
    const f = fileIn.files && fileIn.files[0];
    csvReady = false;
    if (btnApply) btnApply.disabled = true;
    if (wrap) wrap.style.display = 'none';
    if (fileNameEl) fileNameEl.textContent = f ? f.name : 'هنوز فایلی انتخاب نشده';
    if (btnPrev) btnPrev.disabled = !f;
    setMsg('');
  });

  const fmt = (n) => (n === null || n === undefined || n === '') ? '—' : Number(n).toLocaleString('fa-IR');

  btnPrev?.addEventListener('click', async () => {
    const f = fileIn?.files?.[0];
    if (!f) return;
    btnPrev.disabled = true;
    setMsg('در حال بررسی فایل CSV...', 'info');
    try {
      const fd = new FormData();
      fd.append('action', 'products_csv_preview');
      fd.append('csv_file', f);
      const res = await window.FastilieAPI.upload('/modules/shop/api.php', fd);
      if (!res || !res.ok) {
        setMsg(res?.message || 'خطا در بررسی فایل CSV.', 'err');
        return;
      }
      const changes = Array.isArray(res.changes) ? res.changes : [];
      if (tbody) {
        tbody.innerHTML = '';
        changes.slice(0, 80).forEach((c) => {
          const tr = document.createElement('tr');
          const cells = [
            `${c.title || c.slug}${c.sku ? ' (' + c.sku + ')' : ''}`,
            `${fmt(c.before?.price)} ← ${fmt(c.after?.price)}`,
            `${fmt(c.before?.sale_price)} ← ${fmt(c.after?.sale_price)}`,
            `${fmt(c.before?.stock)} ← ${fmt(c.after?.stock)}`,
            `${c.before?.status || ''} ← ${c.after?.status || ''}`,
          ];
          cells.forEach((v) => { const td = document.createElement('td'); td.textContent = v; tr.appendChild(td); });
          tbody.appendChild(tr);
        });
      }
      if (sumEl) {
        sumEl.textContent = `${changes.length} محصول قابل به‌روزرسانی · ${res.unchanged_count || 0} بدون تغییر` + (res.not_found_count ? ` · ${res.not_found_count} شناسه پیدا نشد` : '');
      }
      if (wrap) wrap.style.display = changes.length ? '' : 'none';
      csvReady = changes.length > 0;
      if (btnApply) btnApply.disabled = !csvReady;
      setMsg(csvReady ? `پیش‌نمایش آماده شد (${changes.length} محصول تغییر می‌کند). روی «تایید و اعمال» کلیک کنید.` : 'هیچ تغییری نسبت به قیمت و موجودی فعلی پیدا نشد.', csvReady ? 'ok' : 'info');
    } catch (e) {
      setMsg(e?.message || 'خطا در ارتباط با سرور.', 'err');
    } finally {
      btnPrev.disabled = false;
    }
  });

  btnApply?.addEventListener('click', async () => {
    const f = fileIn?.files?.[0];
    if (!f || !csvReady) return;
    btnApply.disabled = true;
    setMsg('در حال اعمال تغییرات قیمت و موجودی...', 'info');
    try {
      const fd = new FormData();
      fd.append('action', 'products_csv_apply');
      fd.append('csv_file', f);
      const res = await window.FastilieAPI.upload('/modules/shop/api.php', fd);
      if (!res || !res.ok) {
        setMsg(res?.message || 'اعمال تغییرات ناموفق بود.', 'err');
        btnApply.disabled = false;
        return;
      }
      setMsg(res.message || 'تغییرات با موفقیت اعمال شد.', 'ok');
      setTimeout(() => window.location.reload(), 900);
    } catch (e) {
      setMsg(e?.message || 'خطا در اعمال تغییرات.', 'err');
      btnApply.disabled = false;
    }
  });
})();
</script>
