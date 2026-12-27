<?php
declare(strict_types=1);
// View: Shop Categories
?>
      <section class="sh-pane<?= $activeTab === 'categories' ? ' active' : '' ?>" id="pane-categories">
        <div class="sh-card">
          <h2>افزودن / ویرایش دسته‌بندی</h2>
          <form id="catForm" class="sh-form">
            <input type="hidden" name="id" id="catId" value="0">
            <div class="sh-grid">
              <label>عنوان دسته‌بندی *
                <input type="text" name="name" id="catTitle" required placeholder="مثلاً پوشاک ورزشی">
              </label>
              <label>نامک (Slug انگلیسی)
                <input type="text" name="slug" id="catSlug" dir="ltr" placeholder="sportswear">
              </label>
              <label>ترتیب نمایش
                <input type="number" name="sort_order" id="catSort" value="0" dir="ltr">
              </label>
            </div>
            <div class="sh-actions">
              <button type="submit" class="sh-btn">ذخیره دسته‌بندی</button>
              <button type="button" class="sh-btn sec" id="resetCatBtn">جدید</button>
            </div>
          </form>

          <?php if ($categories): ?>
            <div class="fi-table-wrap"><table class="sh-table">
              <thead><tr><th>عنوان</th><th>Slug</th><th>ترتیب</th><th>عملیات</th></tr></thead>
              <tbody>
                <?php foreach ($categories as $c): ?>
                  <tr>
                    <td><b><?= $e($c['name']) ?></b></td>
                    <td dir="ltr"><?= $e($c['slug']) ?></td>
                    <td><?= (int)$c['sort_order'] ?></td>
                    <td class="sh-actions"><div class="fi-row-actions">
                      <button type="button" class="sh-btn sec edit-cat-btn" data-id="<?= (int)$c['id'] ?>" data-name="<?= $e($c['name']) ?>" data-slug="<?= $e($c['slug']) ?>" data-sort="<?= (int)$c['sort_order'] ?>">ویرایش</button>
                      <button type="button" class="sh-btn danger del-cat-btn" data-id="<?= (int)$c['id'] ?>">حذف</button></div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table></div>
          <?php endif; ?>
        </div>
      </section>

      <!-- 3. COUPONS -->
