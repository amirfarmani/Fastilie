<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/core.php';
fi_require_module_enabled('reviews', 'admin', FASTILIE_ROOT);
require_once __DIR__ . '/reviews-core.php';
fi_require_perm_page('reviews');

$list = fi_reviews_list([], false, FASTILIE_ROOT);
$allItems = $list['items'];
$filter = (string)($_GET['status'] ?? 'all');
if (!in_array($filter, ['all', 'pending', 'approved', 'rejected'], true)) $filter = 'all';

$counts = ['all' => count($allItems), 'pending' => 0, 'approved' => 0, 'rejected' => 0];
foreach ($allItems as $r) {
  $st = (string)($r['status'] ?? 'pending');
  if (isset($counts[$st])) $counts[$st]++;
}
$items = $filter === 'all' ? $allItems : array_values(array_filter($allItems, static fn($r) => (string)($r['status'] ?? '') === $filter));

// Resolve human-readable titles for blog posts & products (avoid raw wp_* IDs)
$postTitles = [];
$blogJson = FASTILIE_ROOT . '/data/blog/posts.json';
if (is_file($blogJson)) {
  $bp = json_decode((string)file_get_contents($blogJson), true);
  foreach (is_array($bp) ? ($bp['posts'] ?? $bp) : [] as $p) {
    if (!is_array($p)) continue;
    $t = trim((string)($p['title'] ?? ''));
    if ($t === '') continue;
    foreach (['id', 'slug'] as $k) { if (!empty($p[$k])) $postTitles[(string)$p[$k]] = $t; }
  }
}
$prodTitles = [];
$prodJson = FASTILIE_ROOT . '/data/shop/products.json';
if (is_file($prodJson)) {
  $sp = json_decode((string)file_get_contents($prodJson), true);
  foreach (is_array($sp) ? ($sp['products'] ?? $sp) : [] as $p) {
    if (!is_array($p)) continue;
    $t = trim((string)($p['title'] ?? ''));
    if ($t === '') continue;
    foreach (['id', 'slug'] as $k) { if (!empty($p[$k])) $prodTitles[(string)$p[$k]] = $t; }
  }
}

$statusLabels = ['pending' => 'در انتظار تأیید', 'approved' => 'تأییدشده', 'rejected' => 'ردشده'];
$targetLabel = static function (array $r) use ($postTitles, $prodTitles): string {
  $tt = (string)($r['target_type'] ?? 'post');
  $tid = (string)($r['target_id'] ?? '');
  if ($tt === 'product') return 'محصول: ' . ($prodTitles[$tid] ?? ($tid !== '' ? $tid : '—'));
  return 'مقاله: ' . ($postTitles[$tid] ?? ($tid !== '' ? $tid : '—'));
};

$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
require_once dirname(__DIR__, 2) . '/admin/layout.php';
fi_admin_shell_start('دیدگاه‌ها و امتیازدهی', 'reviews', ['subtitle' => 'تأیید، پاسخ مدیر و مدیریت نظرات مشتریان و خوانندگان']);
?>
<div class="rv-wrap">
  <div id="rvNotice" class="fi-notice" role="status" aria-live="polite"></div>
  <section class="fi-card">
    <div class="fi-toolbar fi-mb-14">
      <div class="fi-filter-pills">
        <a class="fi-pill <?= $filter === 'all' ? 'active' : '' ?>" href="?status=all">همه (<?= $counts['all'] ?>)</a>
        <a class="fi-pill <?= $filter === 'pending' ? 'active' : '' ?>" href="?status=pending">در انتظار تأیید (<?= $counts['pending'] ?>)</a>
        <a class="fi-pill <?= $filter === 'approved' ? 'active' : '' ?>" href="?status=approved">تأییدشده (<?= $counts['approved'] ?>)</a>
        <a class="fi-pill <?= $filter === 'rejected' ? 'active' : '' ?>" href="?status=rejected">ردشده (<?= $counts['rejected'] ?>)</a>
      </div>
      <?php if ($counts['pending'] > 0): ?>
        <button type="button" class="fi-btn fi-btn--primary fi-btn--sm" id="rvApproveAllBtn"><?= fi_icon('check-circle', 14) ?><span>تأیید همه در انتظار (<?= $counts['pending'] ?>)</span></button>
      <?php endif; ?>
    </div>

    <?php if (!$items): ?>
      <p class="fi-muted-sm">دیدگاهی در این بخش وجود ندارد.</p>
    <?php else: ?>
      <div id="reviewsList" data-fi-paginate="10" data-fi-row=".rv-item">
      <?php foreach ($items as $r):
        $st = (string)($r['status'] ?? 'pending');
        $hasReply = trim((string)($r['admin_reply'] ?? '')) !== '';
      ?>
        <article class="rv-item" data-rv-id="<?= (int)$r['id'] ?>" data-rv-status="<?= $e($st) ?>">
          <div class="rv-meta">
            <b><?= $e($r['author_name']) ?></b>
            <span class="rv-pill"><?= $e($targetLabel($r)) ?></span>
            <?php if ((int)($r['rating'] ?? 0) > 0): ?><span class="rv-pill">★ <?= (int)$r['rating'] ?>/5</span><?php endif; ?>
            <?php if (!empty($r['verified_buyer'])): ?><span class="rv-pill ok">خریدار واقعی ✓</span><?php endif; ?>
            <span class="rv-pill <?= $st === 'approved' ? 'ok' : 'warn' ?>"><?= $e($statusLabels[$st] ?? $st) ?></span>
          </div>
          <p class="fi-rv-body" data-rv-body="<?= (int)$r['id'] ?>"><?= nl2br($e($r['body'])) ?></p>
          <textarea class="fi-textarea rv-edit-body" data-edit-body="<?= (int)$r['id'] ?>" hidden><?= $e($r['body']) ?></textarea>
          <textarea class="rv-reply" data-id="<?= (int)$r['id'] ?>" placeholder="پاسخ مدیر (اختیاری)..." <?= $hasReply ? '' : 'hidden' ?>><?= $e($r['admin_reply'] ?? '') ?></textarea>
          <div class="rv-actions">
            <?php if ($st !== 'approved'): ?>
              <button type="button" class="fi-btn fi-btn--primary fi-btn--sm mod-btn" data-id="<?= (int)$r['id'] ?>" data-status="approved"><?= fi_icon('check-circle', 14) ?><span>تأیید و انتشار</span></button>
            <?php endif; ?>
            <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm rv-reply-toggle" data-id="<?= (int)$r['id'] ?>"><?= $hasReply ? 'ذخیره پاسخ' : 'پاسخ مدیر' ?></button>
            <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm rv-edit-toggle" data-id="<?= (int)$r['id'] ?>">ویرایش متن</button>
            <?php if ($st !== 'rejected'): ?>
              <button type="button" class="fi-btn fi-btn--secondary fi-btn--sm mod-btn" data-id="<?= (int)$r['id'] ?>" data-status="rejected">رد دیدگاه</button>
            <?php endif; ?>
            <button type="button" class="fi-btn fi-btn--danger fi-btn--sm del-btn" data-id="<?= (int)$r['id'] ?>"><?= fi_icon('trash', 14) ?><span>حذف</span></button>
          </div>
        </article>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>
<script nonce="<?= fi_csp_nonce() ?>">
(() => {
  const notice = document.getElementById('rvNotice');
  const showMsg = (txt, ok) => { if (!notice) return; notice.className = 'fi-notice ' + (ok ? 'ok' : 'err'); notice.textContent = txt; };
  const api = async (payload) => {
    const res = await fetch('api.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.FASTILIE_CSRF || '' },
      body: JSON.stringify(payload),
    });
    return res.json();
  };
  document.querySelectorAll('.rv-reply-toggle').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const id = Number(btn.dataset.id);
      const ta = document.querySelector(`.rv-reply[data-id="${id}"]`);
      if (!ta) return;
      if (ta.hidden) { ta.hidden = false; ta.focus(); btn.textContent = 'ذخیره پاسخ'; return; }
      const card = btn.closest('.rv-item');
      const curSt = card?.dataset.rvStatus || 'approved';
      const j = await api({ action: 'moderate', id, status: curSt, admin_reply: ta.value.trim() });
      if (j.ok) { showMsg('پاسخ مدیر ذخیره شد.', true); } else { showMsg('خطا در ذخیره پاسخ.', false); }
    });
  });
  document.querySelectorAll('.mod-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const id = Number(btn.dataset.id), status = btn.dataset.status;
      const ta = document.querySelector(`.rv-reply[data-id="${id}"]`);
      const j = await api({ action: 'moderate', id, status, admin_reply: ta ? ta.value.trim() : '' });
      if (j.ok) location.reload(); else showMsg('خطا در بروزرسانی دیدگاه.', false);
    });
  });
  document.querySelectorAll('.del-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const ok = window.FastilieUX ? await window.FastilieUX.confirm('این دیدگاه برای همیشه حذف شود؟', { danger: true, okText: 'حذف' }) : true;
      if (!ok) return;
      const j = await api({ action: 'delete', id: Number(btn.dataset.id) });
      if (j.ok) location.reload(); else showMsg('خطا در حذف دیدگاه.', false);
    });
  });
  document.getElementById('rvApproveAllBtn')?.addEventListener('click', async () => {
    const pendingCards = Array.from(document.querySelectorAll('.rv-item[data-rv-status="pending"]'));
    if (!pendingCards.length) return;
    const ok = window.FastilieUX ? await window.FastilieUX.confirm(`همه ${pendingCards.length} دیدگاه در انتظار تأیید منتشر شوند؟`, { okText: 'تأیید همه' }) : true;
    if (!ok) return;
    for (const c of pendingCards) {
      await api({ action: 'moderate', id: Number(c.dataset.rvId), status: 'approved' });
    }
    location.reload();
  });

  document.querySelectorAll('.rv-edit-toggle').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const id = Number(btn.dataset.id);
      const ta = document.querySelector(`.rv-edit-body[data-edit-body="${id}"]`);
      const p = document.querySelector(`.fi-rv-body[data-rv-body="${id}"]`);
      if (!ta) return;
      if (ta.hidden) {
        ta.hidden = false;
        if (p) p.hidden = true;
        ta.focus();
        btn.textContent = 'ذخیره متن';
        return;
      }
      const nextBody = (ta.value || '').trim();
      if (!nextBody) { show('متن دیدگاه نمی‌تواند خالی باشد.', true); return; }
      try {
        await call({ action: 'moderate', id, body: nextBody });
        location.reload();
      } catch (e) { show(e.message, true); }
    });
  });
})();
</script>
<?php fi_admin_shell_end(); ?>
