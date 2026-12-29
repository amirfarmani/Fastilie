<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core.php';
fi_require_perm_page('seo');

$seoState = fi_seo_read(FASTILIE_ROOT);
$curFavicon = trim((string)((fi_read()['images']['favicon'] ?? '') ?: '/assets/favicon.svg'));
$managedPages = array_values(fi_pages_read(FASTILIE_ROOT)['pages']);
$discoveredHtml = function_exists('fi_seo_discover_html_pages') ? fi_seo_discover_html_pages(FASTILIE_ROOT) : [];
$discoveredByUrl = [];
$pageOptions = ['/' => 'صفحه اصلی (/)'];
foreach ($discoveredHtml as $hp) {
  $u = (string)$hp['url'];
  $discoveredByUrl[$u] = $hp;
  if ($u === '/') {
    if ($hp['title'] !== '') $pageOptions['/'] = $hp['title'] . ' (/)';
  } else {
    $pageOptions[$u] = ($hp['title'] !== '' ? $hp['title'] : ltrim($u, '/')) . ' (' . $u . ')';
  }
}
foreach ($managedPages as $pg) {
  $u = (string)($pg['url'] ?? '/');
  $pageOptions[$u] = (string)($pg['title'] ?? $u) . ' (' . $u . ')';
}
$selectedUrl = (string)($_GET['page'] ?? '/');
if (!isset($pageOptions[$selectedUrl])) {
  $selectedUrl = '/';
}
$curPageSeo = is_array($seoState['pages'][$selectedUrl] ?? null) ? $seoState['pages'][$selectedUrl] : [];
$htmlFallback = $discoveredByUrl[$selectedUrl] ?? ['title' => '', 'description' => ''];
$effTitle = trim((string)($curPageSeo['title'] ?? '')) !== '' ? (string)$curPageSeo['title'] : (string)$htmlFallback['title'];
$effDesc = trim((string)($curPageSeo['description'] ?? '')) !== '' ? (string)$curPageSeo['description'] : (string)$htmlFallback['description'];
$usedHtmlFallback = (empty($curPageSeo) && ($effTitle !== '' || $effDesc !== ''));
$redirects = $seoState['redirects'];
$hasSitemap = is_file(FASTILIE_ROOT . '/sitemap.xml');
$hasRobots = is_file(FASTILIE_ROOT . '/robots.txt');
$curRoutes = function_exists('fi_routes_read') ? fi_routes_read(FASTILIE_ROOT) : ['blog' => 'blog', 'shop' => 'shop', 'product' => 'product'];
$shopEnabled = function_exists('fi_module_enabled') && fi_module_enabled('shop', FASTILIE_ROOT);
$previewHost = rtrim((string)($seoState['base_url'] ?? ''), '/') ?: 'https://example.ir';

$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
require_once __DIR__ . '/layout.php';

fi_admin_shell_start('سئو، نقشه سایت و ریدایرکت ۳۰۱', 'seo', ['subtitle' => 'تنظیم عنوان و توضیحات متا برای صفحات HTML، نقشه سایت sitemap.xml و ریدایرکت ۳۰۱']);
?>
<div class="s-wrap">
  <div class="fi-subbar"><a class="fi-btn fi-btn--secondary fi-btn--sm" href="/admin/settings.php">→ بازگشت به تنظیمات</a></div>
    <div id="seoNotice" class="s-notice" role="status" aria-live="polite"></div>

    <div class="fi-tabs" data-fi-tabs="seo" role="tablist">
      <button type="button" class="fi-tab active" data-fi-tab-target="pages">سئوی اختصاصی صفحات (<?= count($pageOptions) ?>)</button>
      <button type="button" class="fi-tab" data-fi-tab-target="routes">ساختار آدرس‌ها</button>
      <button type="button" class="fi-tab" data-fi-tab-target="redirects">ریدایرکت‌های ۳۰۱</button>
      <button type="button" class="fi-tab" data-fi-tab-target="sitemap">دامنه، نقشه سایت و خزنده‌ها</button>
    </div>

    <!-- 1A. Sitemap Status & Full Link Sync -->
    <section class="s-card fi-tab-hidden" data-fi-tab-group="seo" data-fi-tab-panel="sitemap" id="seoSitemapStatusCard">
      <h1>نقشه سایت خودکار (<code>sitemap.xml</code>) و همگام‌سازی لینک‌ها</h1>
      <p class="s-muted">فستی‌لای تمام صفحات عمومی HTML (<?= count($discoveredHtml) ?> صفحه شناسایی‌شده) و نوشته‌های منتشرشده وبلاگ را خودکار در <code>sitemap.xml</code> قرار می‌دهد و صفحات خصوصی یا <code>noindex</code> را حذف می‌کند.</p>
      <div class="s-actions fi-mb-sm">
        <span class="s-pill">وضعیت sitemap.xml: <b><?= $hasSitemap ? 'آماده ✓ (' . (int)$seoState['sitemap_count'] . ' آدرس)' : 'هنوز ساخته نشده' ?></b></span>
        <span class="s-pill">وضعیت robots.txt: <b><?= $hasRobots ? 'آماده ✓' : 'هنوز ساخته نشده' ?></b></span>
        <?php if ($hasSitemap): ?><a class="s-btn sec" href="/sitemap.xml" target="_blank" rel="noopener">مشاهده sitemap.xml ↗</a><?php endif; ?>
        <?php if ($hasRobots): ?><a class="s-btn sec" href="/robots.txt" target="_blank" rel="noopener">مشاهده robots.txt ↗</a><?php endif; ?>
      </div>
      <div class="fi-subbox">
        <div class="fi-row-between">
          <div class="fi-grow">
            <strong class="fi-block-title">همگام‌سازی کامل لینک‌ها، نقشه سایت و ریدایرکت‌ها</strong>
            <p class="s-muted fi-m0">تمام صفحات HTML سایت، مقالات وبلاگ و قوانین ریدایرکت را یکجا بررسی و <code>sitemap.xml</code> را بازسازی می‌کند.</p>
          </div>
          <div class="fi-row-gap">
            <button type="button" class="s-btn sec" id="rebuildSitemapBtn">بازسازی فوری نقشه سایت</button>
            <button type="button" class="s-btn sec" id="syncAllLinksBtn">بروزرسانی و بازسازی همه لینک‌ها و سئو</button>
          </div>
        </div>
        <div id="syncAllResult" class="fi-subbox--result" style="display:none"></div>
      </div>
    </section>

    <!-- 1B. Primary Domain & robots.txt -->
    <section class="s-card fi-tab-hidden" data-fi-tab-group="seo" data-fi-tab-panel="sitemap" id="seoDomainRobotsCard">
      <h2>دامنه اصلی و قوانین خزنده‌ها (<code>robots.txt</code>)</h2>
      <p class="s-muted">نشانی دامنه اصلی سایت برای ساخت آدرس‌های دقیق داخل نقشه سایت و قوانین دسترسی موتورهای جستجو.</p>
      <form id="seoGeneralForm" class="s-form">
        <label>نشانی دامنه اصلی سایت (برای ساخت لینک‌های دقیق در sitemap.xml)
          <input type="url" name="base_url" dir="ltr" value="<?= $e($seoState['base_url']) ?>" placeholder="https://example.com">
        </label>
        <label>محتوای فایل robots.txt
          <textarea name="robots_txt" dir="ltr" class="fi-mono-ta"><?= $e($seoState['robots_txt']) ?></textarea>
        </label>
        <div class="s-actions">
          <button type="submit" class="s-btn">ذخیره و تولید sitemap.xml و robots.txt</button>
        </div>
      </form>
    </section>

    <!-- 2A. Site Favicon (Separate Clean Card) -->
    <section class="s-card" data-fi-tab-group="seo" data-fi-tab-panel="pages" id="seoFavCard">
      <div class="fi-fav-box fi-m0">
        <div class="fi-row-gap">
          <img id="seoFavPreview" src="<?= $e($curFavicon) ?>" alt="Favicon" class="fi-fav-img">
          <div>
            <b class="fi-fav-title">فاوآیکون سایت (Favicon)</b>
            <small id="seoFavPath" class="fi-fav-path" dir="ltr"><?= $e($curFavicon) ?></small>
          </div>
        </div>
        <div class="fi-row-gap">
          <input type="file" id="seoFavInput" accept="image/png,image/webp,image/x-icon,image/vnd.microsoft.icon,image/jpeg,image/gif" style="display:none">
          <button type="button" class="s-btn sec" id="seoFavBtn">آپلود فاوآیکون جدید (PNG / ICO / WebP)</button>
        </div>
      </div>
    </section>

    <!-- 2B. Per-Page Google SEO + Collapsible Social / Advanced -->
    <?php $hasAdvSeo = (trim((string)($curPageSeo['og_title'] ?? '')) !== '' || trim((string)($curPageSeo['og_description'] ?? '')) !== '' || trim((string)($curPageSeo['og_image'] ?? '')) !== '' || trim((string)($curPageSeo['canonical'] ?? '')) !== '' || !empty($curPageSeo['noindex'])); ?>
    <section class="s-card" data-fi-tab-group="seo" data-fi-tab-panel="pages" id="seoPageCard">
      <h2>سئوی اختصاصی هر صفحه</h2>
      <p class="s-muted">صفحه مورد نظر را انتخاب کنید و عنوان گوگل و توضیحات متای آن را تنظیم نمایید؛ پیش‌نمایش نتیجه گوگل به‌صورت زنده نمایش داده می‌شود.</p>
      <?php if ($usedHtmlFallback): ?>
        <p class="s-muted fi-note-primary">عنوان و توضیحات فعلی این صفحه به‌صورت خودکار از فایل HTML خوانده شده است؛ برای شخصی‌سازی کافی است ویرایش و ذخیره کنید.</p>
      <?php endif; ?>
      <form id="pageSeoForm" class="s-form">
        <label>انتخاب صفحه
          <select id="seoPageSelect" name="page_url">
            <?php foreach ($pageOptions as $u => $label): ?>
              <option value="<?= $e($u) ?>" <?= $u === $selectedUrl ? 'selected' : '' ?>><?= $e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <div class="fi-serp-preview" aria-live="polite">
          <div class="fi-serp-head"><span>پیش‌نمایش زنده در نتایج گوگل</span></div>
          <div class="fi-serp-url" id="serpUrl"><?= $e($previewHost . $selectedUrl) ?></div>
          <div class="fi-serp-title" id="serpTitle"><?= $e($effTitle !== '' ? $effTitle : 'عنوان صفحه شما در گوگل') ?></div>
          <div class="fi-serp-desc" id="serpDesc"><?= $e($effDesc !== '' ? $effDesc : 'توضیحات متای صفحه در این بخش نمایش داده می‌شود...') ?></div>
        </div>

        <label>
          <span class="fi-lbl-row"><span>عنوان صفحه در گوگل (Title)</span><span id="titleCount" class="fi-char-count">0 / 60</span></span>
          <input type="text" id="seoTitleInput" name="title" value="<?= $e($effTitle) ?>" placeholder="عنوان سئو صفحه (پیشنهادی: تا ۶۰ کاراکتر)">
        </label>
        <label>
          <span class="fi-lbl-row"><span>توضیحات متا (Meta Description)</span><span id="descCount" class="fi-char-count">0 / 160</span></span>
          <textarea id="seoDescInput" name="description" placeholder="توضیح کوتاه و جذاب برای نتایج گوگل (پیشنهادی: تا ۱۶۰ کاراکتر)"><?= $e($effDesc) ?></textarea>
        </label>

        <details class="fi-seo-details"<?= $hasAdvSeo ? ' open' : '' ?>>
          <summary>تنظیمات پیشرفته نمایش در شبکه‌های اجتماعی و موتورهای جستجو</summary>
          <div class="s-form">
            <div class="s-grid">
              <label>عنوان اشتراک‌گذاری (OG Title — تلگرام و لینکدین)
                <input type="text" name="og_title" value="<?= $e($curPageSeo['og_title'] ?? '') ?>" placeholder="اختیاری (در صورت خالی بودن از عنوان صفحه استفاده می‌شود)">
              </label>
              <label>آدرس اصلی و مرجع صفحه (اختیاری)
                <input type="url" name="canonical" dir="ltr" value="<?= $e($curPageSeo['canonical'] ?? '') ?>" placeholder="https://example.com/about/">
              </label>
            </div>
            <label>توضیحات اشتراک‌گذاری (OG Description)
              <textarea name="og_description" placeholder="اختیاری"><?= $e($curPageSeo['og_description'] ?? '') ?></textarea>
            </label>
            <label>تصویر اشتراک‌گذاری (OG Image)
              <div class="fi-media-input-row">
                <input type="text" id="seoOgImage" name="og_image" dir="ltr" value="<?= $e($curPageSeo['og_image'] ?? '') ?>" placeholder="/uploads/cover.webp یا https://...">
                <button type="button" class="s-btn sec" data-fi-media-picker="seoOgImage">انتخاب از کتابخانه رسانه</button>
              </div>
            </label>
            <label class="fi-toggle-row">
              <input type="checkbox" name="noindex" value="1" <?= !empty($curPageSeo['noindex']) ? 'checked' : '' ?>>
              <span>عدم ایندکس این صفحه توسط گوگل (noindex و حذف از sitemap.xml)</span>
            </label>
          </div>
        </details>

        <div class="s-actions">
          <button type="submit" class="s-btn">ذخیره سئوی این صفحه</button>
        </div>
      </form>
    </section>

    <!-- 2.5. Module URL Prefixes (Permalinks) -->
    <section class="s-card fi-tab-hidden" data-fi-tab-group="seo" data-fi-tab-panel="routes">
      <h2>ساختار آدرس‌ها (Permalinks)</h2>
      <p class="s-muted">پیشوند نشانی بخش‌های پویای سایت را دلخواه تغییر دهید (فقط حروف کوچک انگلیسی، عدد و خط تیره). هنگام تغییر، ریدایرکت ۳۰۱ از آدرس قبلی خودکار ثبت، لینک‌های داخلی قالب و ویرایشگر بصری هماهنگ و نقشه سایت بازسازی می‌شوند.</p>
      <form id="seoRoutesForm" class="s-form">
        <label>پیشوند آدرس وبلاگ (پیش‌فرض: <code>blog</code>)
          <input type="text" name="blog" id="rtBlog" dir="ltr" pattern="[a-z0-9][a-z0-9-]{0,46}[a-z0-9]?|[a-z0-9]" value="<?= $e($curRoutes['blog']) ?>" placeholder="مثلاً mag یا magazine" required>
          <span class="s-muted" dir="ltr" id="rtBlogPrev"><?= $e($previewHost . '/' . $curRoutes['blog'] . '/post-slug/') ?></span>
        </label>
        <?php if ($shopEnabled): ?>
          <div class="s-grid">
            <label>پیشوند آدرس فروشگاه (پیش‌فرض: <code>shop</code>)
              <input type="text" name="shop" id="rtShop" dir="ltr" pattern="[a-z0-9][a-z0-9-]{0,46}[a-z0-9]?|[a-z0-9]" value="<?= $e($curRoutes['shop']) ?>" placeholder="مثلاً store یا kala" required>
              <span class="s-muted" dir="ltr" id="rtShopPrev"><?= $e($previewHost . '/' . $curRoutes['shop']) ?></span>
            </label>
            <label>پیشوند آدرس صفحه محصول (پیش‌فرض: <code>product</code>)
              <input type="text" name="product" id="rtProduct" dir="ltr" pattern="[a-z0-9][a-z0-9-]{0,46}[a-z0-9]?|[a-z0-9]" value="<?= $e($curRoutes['product']) ?>" placeholder="مثلاً item یا course" required>
              <span class="s-muted" dir="ltr" id="rtProductPrev"><?= $e($previewHost . '/' . $curRoutes['product'] . '/sample-item/') ?></span>
            </label>
          </div>
        <?php endif; ?>
        <p class="s-muted">مسیرهای سیستمی (<code>admin</code>، <code>api</code>، <code>cart</code>، <code>checkout</code>، <code>account</code>، <code>track</code> و...) رزرو و محافظت‌شده هستند.</p>
        <div class="s-actions">
          <button type="submit" class="s-btn" id="saveRoutesBtn">ذخیره و اعمال ساختار آدرس‌ها</button>
        </div>
      </form>
    </section>

    <!-- 3. WordPress Migration 301 Redirects -->
    <section class="s-card fi-tab-hidden" data-fi-tab-group="seo" data-fi-tab-panel="redirects">
      <h2>ریدایرکت‌های ۳۰۱ (تغییر آدرس بدون افت سئو)</h2>
      <p class="s-muted">اگر آدرس قدیمی دارید (مثلاً از سایت قبلی یا وردپرس)، آن را به آدرس جدید هدایت کنید. آدرس‌های فارسی (UTF-8)، بلند و <code>/?p=ID</code> از طریق موتور PHP (<code>404.php</code>) و مسیرهای ASCII در <code>.htaccess</code> فعال می‌شوند.</p>
      <div class="fi-redir-head">
        <span>آدرس قدیمی (مبدأ)</span>
        <span>آدرس جدید (مقصد)</span>
        <span>نوع کد وضعیت</span>
        <span>عملیات</span>
      </div>
      <div id="redirectsList">
        <?php foreach ($redirects as $r): $rc = (int)($r['code'] ?? 301); ?>
          <div class="redir-row">
            <input type="text" class="r-from" dir="ltr" value="<?= $e($r['from'] ?? '') ?>" placeholder="/old-url">
            <input type="text" class="r-to" dir="ltr" value="<?= $e($r['to'] ?? '') ?>" placeholder="<?= $rc === 410 ? 'نیازی به مقصد نیست (حذف دائمی ۴۱۰)' : '/new-url/' ?>" <?= $rc === 410 ? 'disabled' : '' ?>>
            <select class="r-code">
              <option value="301" <?= $rc === 301 ? 'selected' : '' ?>>301 — انتقال دائمی</option>
              <option value="302" <?= $rc === 302 ? 'selected' : '' ?>>302 — انتقال موقت</option>
              <option value="410" <?= $rc === 410 ? 'selected' : '' ?>>410 — حذف دائمی (Gone)</option>
            </select>
            <button type="button" class="s-btn danger r-del">حذف</button>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="s-actions fi-mt-sm">
        <button type="button" class="s-btn sec" id="addRedirBtn">+ افزودن ریدایرکت جدید</button>
        <button type="button" class="s-btn" id="saveRedirsBtn">ذخیره و اعمال در .htaccess</button>
      </div>
    </section>
</div>

  <script nonce="<?= fi_csp_nonce() ?>">
    (() => {
      const csrf = <?= json_encode(fi_csrf()) ?>;
      const notice = document.getElementById('seoNotice');
      const showMsg = (msg, err = false) => {
        notice.textContent = msg;
        notice.className = 's-notice ' + (err ? 'err' : 'ok');
        window.scrollTo({ top: 0, behavior: 'smooth' });
      };
      const post = async (payload) => {
        const r = await fetch('/api/seo.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
          body: JSON.stringify(payload),
        });
        const j = await r.json();
        if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'عملیات ناموفق بود');
        return j;
      };

      const syncBtn = document.getElementById('syncAllLinksBtn');
      const syncBox = document.getElementById('syncAllResult');
      syncBtn?.addEventListener('click', async () => {
        syncBtn.disabled = true;
        const origLabel = syncBtn.textContent;
        syncBtn.textContent = 'در حال بازسازی و همگام‌سازی...';
        try {
          const j = await post({ action: 'sync_all_links' });
          showMsg(j.message || 'همگام‌سازی کامل شد.');
          if (syncBox) {
            syncBox.style.display = 'block';
            syncBox.textContent = '';
            const stats = [['نشانی‌های ثبت‌شده در sitemap.xml', String(j.sitemap_urls ?? 0)]];
            if ((j.published_posts ?? 0) > 0) stats.push(['مقالات استاتیک منتشرشده', String(j.published_posts)]);
            if ((j.active_redirects ?? 0) > 0) stats.push(['ریدایرکت‌های ۳۰۱ فعال', String(j.active_redirects)]);
            if ((j.skipped_redirects ?? 0) > 0) stats.push(['ریدایرکت‌های ردشده/تکراری', String(j.skipped_redirects)]);
            const row = document.createElement('div');
            row.style.cssText = 'display:flex;gap:10px;flex-wrap:wrap';
            stats.forEach(([k, v]) => {
              const pill = document.createElement('span');
              pill.className = 's-pill';
              pill.textContent = k + ': ' + v;
              row.appendChild(pill);
            });
            syncBox.appendChild(row);
            if (Array.isArray(j.warnings) && j.warnings.length) {
              const w = document.createElement('div');
              w.style.cssText = 'margin-top:8px;font-size:12px;color:var(--fi-muted)';
              w.textContent = 'هشدارها: ' + j.warnings.join(' | ');
              syncBox.appendChild(w);
            }
          }
        } catch (err) { showMsg(err.message, true); }
        finally { syncBtn.disabled = false; syncBtn.textContent = origLabel; }
      });

      const rtHost = <?= json_encode($previewHost, JSON_UNESCAPED_SLASHES) ?>;
      const syncRoutePrev = () => {
        const clean = (v, fb) => (String(v || '').toLowerCase().replace(/[^a-z0-9-]/g, '').replace(/^-+|-+$/g, '') || fb);
        const b = document.getElementById('rtBlog'), bp = document.getElementById('rtBlogPrev');
        if (b && bp) bp.textContent = rtHost + '/' + clean(b.value, 'blog') + '/post-slug/';
        const s = document.getElementById('rtShop'), sp = document.getElementById('rtShopPrev');
        if (s && sp) sp.textContent = rtHost + '/' + clean(s.value, 'shop');
        const p = document.getElementById('rtProduct'), pp = document.getElementById('rtProductPrev');
        if (p && pp) pp.textContent = rtHost + '/' + clean(p.value, 'product') + '/sample-item/';
      };
      ['rtBlog', 'rtShop', 'rtProduct'].forEach((id) => document.getElementById(id)?.addEventListener('input', syncRoutePrev));
      document.getElementById('seoRoutesForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.currentTarget);
        const routes = { blog: String(fd.get('blog') || '').trim() };
        if (fd.has('shop')) routes.shop = String(fd.get('shop') || '').trim();
        if (fd.has('product')) routes.product = String(fd.get('product') || '').trim();
        const ok = window.FastilieUX
          ? await window.FastilieUX.confirm('با ذخیره ساختار آدرس‌ها، فایل‌های وبلاگ/محصولات با آدرس جدید بازسازی، لینک‌های داخلی قالب به‌روزرسانی و ریدایرکت ۳۰۱ از آدرس قبلی ثبت می‌شوند. ادامه می‌دهید؟', { confirmText: 'تأیید و اعمال' })
          : confirm('تغییرات ساختار آدرس‌ها اعمال و ریدایرکت ۳۰۱ ثبت شود؟');
        if (!ok) return;
        const btn = document.getElementById('saveRoutesBtn');
        if (btn) btn.disabled = true;
        try {
          const j = await post({ action: 'save_routes', routes });
          showMsg(j.message || 'ساختار آدرس‌ها ذخیره شد.');
        } catch (err) { showMsg(err.message, true); }
        finally { if (btn) btn.disabled = false; }
      });

      document.getElementById('seoGeneralForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.currentTarget);
        try {
          const j = await post({ action: 'save_general', base_url: fd.get('base_url') || '', robots_txt: fd.get('robots_txt') || '' });
          showMsg(j.message || 'ذخیره شد.');
        } catch (err) { showMsg(err.message, true); }
      });

      document.getElementById('rebuildSitemapBtn')?.addEventListener('click', async () => {
        try {
          const j = await post({ action: 'rebuild_sitemap' });
          showMsg(j.message || 'نقشه سایت بازسازی شد.');
        } catch (err) { showMsg(err.message, true); }
      });

      document.getElementById('seoPageSelect')?.addEventListener('change', (e) => {
        const sp = new URLSearchParams(location.search);
        sp.set('page', e.currentTarget.value);
        location.href = '?' + sp.toString();
      });

      document.getElementById('pageSeoForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.currentTarget);
        try {
          const j = await post({
            action: 'save_page_seo',
            page_url: fd.get('page_url') || '/',
            meta: {
              title: fd.get('title') || '',
              description: fd.get('description') || '',
              og_title: fd.get('og_title') || '',
              og_description: fd.get('og_description') || '',
              og_image: fd.get('og_image') || '',
              canonical: fd.get('canonical') || '',
              noindex: fd.get('noindex') === '1',
            },
          });
          showMsg(j.message || 'سئوی صفحه ذخیره شد.');
        } catch (err) { showMsg(err.message, true); }
      });

      const titleInp = document.getElementById('seoTitleInput');
      const descInp = document.getElementById('seoDescInput');
      const syncSerp = () => {
        const t = titleInp?.value || '';
        const d = descInp?.value || '';
        const tc = document.getElementById('titleCount');
        const dc = document.getElementById('descCount');
        if (tc) { tc.textContent = t.length + ' / 60'; tc.classList.toggle('warn', t.length > 60); }
        if (dc) { dc.textContent = d.length + ' / 160'; dc.classList.toggle('warn', d.length > 160); }
        const st = document.getElementById('serpTitle');
        const sd = document.getElementById('serpDesc');
        if (st) st.textContent = t.trim() || 'عنوان صفحه شما در گوگل';
        if (sd) sd.textContent = d.trim() || 'توضیحات متای صفحه در این بخش نمایش داده می‌شود...';
      };
      titleInp?.addEventListener('input', syncSerp);
      descInp?.addEventListener('input', syncSerp);
      syncSerp();

      const redirList = document.getElementById('redirectsList');
      const bindRow = (row) => {
        row.querySelector('.r-del')?.addEventListener('click', () => row.remove());
        const sel = row.querySelector('.r-code');
        const toInp = row.querySelector('.r-to');
        const syncCode = () => {
          if (!sel || !toInp) return;
          const isGone = sel.value === '410';
          toInp.disabled = isGone;
          if (isGone) { toInp.value = ''; toInp.placeholder = 'نیازی به مقصد نیست (حذف دائمی ۴۱۰)'; }
          else { toInp.placeholder = '/new-url/'; }
        };
        sel?.addEventListener('change', syncCode);
        syncCode();
      };
      redirList.querySelectorAll('.redir-row').forEach(bindRow);

      document.getElementById('addRedirBtn')?.addEventListener('click', () => {
        const row = document.createElement('div');
        row.className = 'redir-row';
        row.innerHTML = '<input type="text" class="r-from" dir="ltr" placeholder="/old-url"><input type="text" class="r-to" dir="ltr" placeholder="/new-url/"><select class="r-code"><option value="301">301 — انتقال دائمی</option><option value="302">302 — انتقال موقت</option><option value="410">410 — حذف دائمی (Gone)</option></select><button type="button" class="s-btn danger r-del">حذف</button>';
        bindRow(row);
        redirList.appendChild(row);
      });

      document.getElementById('saveRedirsBtn')?.addEventListener('click', async () => {
        const redirects = [];
        redirList.querySelectorAll('.redir-row').forEach((row) => {
          const from = row.querySelector('.r-from')?.value?.trim() || '';
          const to = row.querySelector('.r-to')?.value?.trim() || '';
          const code = parseInt(row.querySelector('.r-code')?.value || '301', 10);
          if (from || to) redirects.push({ from, to, code });
        });
        try {
          const j = await post({ action: 'save_redirects', redirects });
          showMsg(j.message || 'ریدایرکت‌ها اعمال شدند.');
        } catch (err) { showMsg(err.message, true); }
      });

      const favBtn = document.getElementById('seoFavBtn');
      const favInp = document.getElementById('seoFavInput');
      favBtn?.addEventListener('click', () => favInp?.click());
      favInp?.addEventListener('change', async () => {
        const file = favInp.files?.[0];
        if (!file) return;
        favBtn.disabled = true;
        try {
          const fd = new FormData();
          fd.append('key', 'favicon');
          fd.append('file', file);
          const r = await fetch('/api/upload.php', { method: 'POST', headers: { 'X-CSRF-Token': csrf }, body: fd });
          const j = await r.json();
          if (!r.ok || !j.ok) throw new Error(j.error || 'آپلود فاوآیکون ناموفق بود.');
          document.getElementById('seoFavPreview').src = j.url + '?t=' + Date.now();
          document.getElementById('seoFavPath').textContent = j.url;
          showMsg('فاوآیکون سایت با موفقیت بروزرسانی شد.');
        } catch (err) { showMsg(err.message || 'خطا در آپلود فاوآیکون', true); }
        finally { favBtn.disabled = false; favInp.value = ''; }
      });
    })();
  </script>
<?php fi_admin_shell_end(); ?>
