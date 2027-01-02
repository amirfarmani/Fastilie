<?php
declare(strict_types=1);
// View: Shop Categories (Unified Design System v2)
?>
<section class="sh-pane<?= $activeTab === 'categories' ? ' active' : '' ?>" id="pane-categories">
  <div class="fi-card">
    <div class="fi-card-hd">
      <div>
        <h2 class="fi-card-title">مدیریت دسته‌بندی محصولات</h2>
        <p class="fi-card-sub">ساختار دسته‌بندی‌های فروشگاه و ترتیب نمایش آن‌ها</p>
      </div>
    </div>
    <form id="catForm" class="fi-stack-sm">
      <input type="hidden" name="id" id="catId" value="0">
      <div class="fi-grid-3">
        <label class="fi-field"><span>عنوان دسته‌بندی *</span>
          <input type="text" name="name" id="catTitle" class="fi-input" required placeholder="مثلاً پوشاک ورزشی">
        </label>
        <label class="fi-field"><span>نشانی انگلیسی (اختیاری)</span>
          <input type="text" name="slug" id="catSlug" class="fi-input" dir="ltr" placeholder="sportswear">
        </label>
        <label class="fi-field"><span>ترتیب نمایش</span>
          <input type="number" name="sort_order" id="catSort" class="fi-input" value="0" dir="ltr">
        </label>
      </div>
      <div class="fi-form-actions fi-form-actions--start">
        <button type="submit" class="fi-btn fi-btn--primary">ذخیره دسته‌بندی</button>
        <button type="button" class="fi-btn fi-btn--secondary" id="resetCatBtn">جدید</button>
      </div>
    </form>

    <?php if ($categories): ?>
      <div class="fi-table-wrap fi-mt-md">
        <table class="fi-table fi-zebra" id="shopCatsTable" data-fi-paginate="10">
          <thead><tr><th>عنوان</th><th>نشانی</th><th>ترتیب</th><th class="fi-col-actions">عملیات</th></tr></thead>
          <tbody>
            <?php foreach ($categories as $c): ?>
              <tr>
                <td><b><?= $e($c['name']) ?></b></td>
                <td dir="ltr" class="fi-page-url"><?= $e($c['slug']) ?></td>
                <td><?= (int)$c['sort_order'] ?></td>
                <td>
                  <div class="fi-row-actions">
                    <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm edit-cat-btn" data-id="<?= (int)$c['id'] ?>" data-name="<?= $e($c['name']) ?>" data-slug="<?= $e($c['slug']) ?>" data-sort="<?= (int)$c['sort_order'] ?>">ویرایش</button>
                    <button type="button" class="fi-btn fi-btn--danger fi-btn--sm del-cat-btn" data-id="<?= (int)$c['id'] ?>">حذف</button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>
