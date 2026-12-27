/*
 * Fastilie Soft Router (App-Router-like Navigation without React/Next.js)
 * روتر نرم فستیلی: جابه‌جایی آنی بین صفحات HTML با Prefetch، تعویض فقط <main>،
 * انیمیشن بومی View Transitions، نوار پیشرفت بالا و بازگشت امن به لود عادی در صورت نیاز
 */
(() => {
  if (window.__FI_ROUTER_INIT__) return;
  window.__FI_ROUTER_INIT__ = true;

  // Bounded in-memory HTML cache (LRU-like eviction at 24 pages) + in-flight deduplication
  const CACHE_LIMIT = 24;
  const pageCache = new Map();
  const inFlight = new Map();
  const SKIP_PREFIXES = ['/admin', '/api/', '/modules/', '/uploads/', '/checkout', '/cart', '/account', '/track', '/storage/'];
  const STATIC_EXT = /\.(?:pdf|zip|rar|png|jpe?g|webp|gif|svg|woff2?|ttf|css|js|json|xml|txt|mp4|mp3)$/i;

  let progressBar = null;
  let progressTimer = null;
  let prefetchTimer = null;
  let navSeq = 0;

  // Respect user Data-Saver / ultra-slow network settings before prefetching
  const canPrefetch = () => {
    const conn = typeof navigator !== 'undefined' ? navigator.connection : null;
    if (!conn) return true;
    if (conn.saveData) return false;
    const et = String(conn.effectiveType || '').toLowerCase();
    return et !== '2g' && et !== 'slow-2g';
  };

  // Minimal 2px top progress bar | نوار پیشرفت ۲ پیکسلی بالای صفحه
  const showProgress = () => {
    if (!progressBar) {
      progressBar = document.createElement('div');
      progressBar.id = 'fiRouterProgress';
      progressBar.style.cssText = 'position:fixed;top:0;right:0;left:0;height:2px;z-index:2147483646;pointer-events:none;background:var(--st-pri,var(--fi-primary,#5b3fd9));transform-origin:right center;transform:scaleX(0);opacity:0;transition:transform .28s ease,opacity .2s ease';
      document.body.appendChild(progressBar);
    }
    clearTimeout(progressTimer);
    progressBar.style.opacity = '1';
    progressBar.style.transform = 'scaleX(0.35)';
    progressTimer = setTimeout(() => {
      if (progressBar) progressBar.style.transform = 'scaleX(0.75)';
    }, 180);
  };

  const hideProgress = () => {
    clearTimeout(progressTimer);
    if (!progressBar) return;
    progressBar.style.transform = 'scaleX(1)';
    progressTimer = setTimeout(() => {
      if (!progressBar) return;
      progressBar.style.opacity = '0';
      progressBar.style.transform = 'scaleX(0)';
    }, 160);
  };

  // Normalize URL key for cache & active-link matching | نرمال‌سازی مسیر برای کش و هایلایت منو
  const normPath = (pathname) => {
    let p = (pathname || '/').replace(/\/index\.html?$/i, '/').replace(/\.html$/i, '');
    if (p.length > 1) p = p.replace(/\/+$/, '');
    return p || '/';
  };

  // Check whether a link should be handled by Soft Router | بررسی ایمنی لینک برای ناوبری نرم
  const isEligibleLink = (a) => {
    if (!a || !a.href) return false;
    if (a.hasAttribute('download') || a.hasAttribute('data-fi-no-router')) return false;
    if (a.target && a.target !== '_self') return false;
    let url;
    try { url = new URL(a.href, location.href); } catch (_) { return false; }
    if (url.origin !== location.origin) return false;
    if (url.protocol !== 'http:' && url.protocol !== 'https:') return false;
    if (url.pathname === location.pathname && url.search === location.search && url.hash) return false;
    if (STATIC_EXT.test(url.pathname)) return false;
    const lowerPath = url.pathname.toLowerCase();
    if (SKIP_PREFIXES.some((pfx) => lowerPath === pfx || lowerPath.startsWith(pfx + '/') || (pfx.endsWith('/') && lowerPath.startsWith(pfx)))) return false;
    return true;
  };

  // Compare stylesheet href signatures to prevent CSS breakage on different layouts | تطابق فایل‌های CSS دو صفحه
  const stylesheetSig = (doc) => Array.from(doc.querySelectorAll('link[rel="stylesheet"][href]'))
    .map((l) => {
      try { return new URL(l.getAttribute('href'), location.href).pathname; }
      catch (_) { return l.getAttribute('href') || ''; }
    })
    .sort()
    .join('|');

  // Update active state & aria-current on header/nav links without re-rendering header | به‌روزرسانی لینک فعال منو
  const syncActiveNav = (targetUrl) => {
    const targetPath = normPath(targetUrl.pathname);
    document.querySelectorAll('header a[href], nav a[href], .st-nav a[href], .st-site-nav a[href]').forEach((a) => {
      let u;
      try { u = new URL(a.href, location.href); } catch (_) { return; }
      if (u.origin !== location.origin) return;
      const isActive = normPath(u.pathname) === targetPath;
      a.classList.toggle('active', isActive);
      if (isActive) a.setAttribute('aria-current', 'page');
      else a.removeAttribute('aria-current');
    });
  };

  // Fetch and cache HTML string with in-flight deduplication | دریافت و ذخیره در کش حافظه‌ای بدون درخواست تکراری
  const fetchPageHtml = (urlStr) => {
    const key = urlStr.split('#')[0];
    if (pageCache.has(key)) return Promise.resolve(pageCache.get(key));
    if (inFlight.has(key)) return inFlight.get(key);
    const p = fetch(key, {
      credentials: 'same-origin',
      headers: { 'X-Fastilie-Router': '1' },
    }).then(async (r) => {
      const ct = (r.headers.get('content-type') || '').toLowerCase();
      if (!r.ok || !ct.includes('text/html')) {
        pageCache.delete(key);
        return null;
      }
      const html = await r.text();
      if (pageCache.size >= CACHE_LIMIT) {
        const firstKey = pageCache.keys().next().value;
        pageCache.delete(firstKey);
      }
      const entry = { html, finalUrl: r.url || key };
      pageCache.set(key, entry);
      if (entry.finalUrl !== key) pageCache.set(entry.finalUrl.split('#')[0], entry);
      return entry;
    }).catch(() => {
      pageCache.delete(key);
      return null;
    }).finally(() => {
      inFlight.delete(key);
    });
    inFlight.set(key, p);
    return p;
  };

  // Core soft navigation: swaps <main>, title, URL, active nav & dispatches fi:navigated | هسته جابه‌جایی نرم
  const navigate = async (rawUrl, push = true) => {
    let targetUrl;
    try { targetUrl = new URL(rawUrl, location.href); } catch (_) { location.href = rawUrl; return; }
    const lowerPath = targetUrl.pathname.toLowerCase();
    if (SKIP_PREFIXES.some((pfx) => lowerPath === pfx || lowerPath.startsWith(pfx + '/') || (pfx.endsWith('/') && lowerPath.startsWith(pfx)))) {
      location.href = targetUrl.href;
      return;
    }

    const curMain = document.querySelector('main');
    if (!curMain) { location.href = targetUrl.href; return; }

    const mySeq = ++navSeq;
    showProgress();
    const fetched = await fetchPageHtml(targetUrl.href);
    if (mySeq !== navSeq) return; // Superseded by a newer navigation click
    const html = typeof fetched === 'string' ? fetched : fetched?.html;
    if (!html) { hideProgress(); location.href = targetUrl.href; return; }
    if (fetched?.finalUrl) {
      try {
        const fu = new URL(fetched.finalUrl, location.href);
        if (fu.origin === location.origin) { fu.hash = targetUrl.hash; targetUrl = fu; }
      } catch (_) {}
    }

    const doc = new DOMParser().parseFromString(html, 'text/html');
    const nextMain = doc.querySelector('main');
    // Safe fallback if target page lacks <main> or uses a different stylesheet set | بازگشت امن در صورت تفاوت ساختار یا CSS
    if (!nextMain || stylesheetSig(doc) !== stylesheetSig(document)) {
      hideProgress();
      location.href = targetUrl.href;
      return;
    }

    const applySwap = () => {
      const liveMain = document.querySelector('main');
      if (!liveMain) return;
      const imported = document.importNode(nextMain, true);
      liveMain.replaceWith(imported);
      if (doc.title) document.title = doc.title;
      // Sync meta description for share/extension consistency
      const nextDesc = doc.querySelector('meta[name="description"]')?.getAttribute('content');
      const curDesc = document.querySelector('meta[name="description"]');
      if (nextDesc !== undefined && nextDesc !== null && curDesc) curDesc.setAttribute('content', nextDesc);
      if (push && targetUrl.href !== location.href) history.pushState({ fiRouter: true }, '', targetUrl.href);
      syncActiveNav(targetUrl);
      if (targetUrl.hash) {
        const anchor = document.getElementById(targetUrl.hash.slice(1));
        if (anchor) anchor.scrollIntoView({ behavior: 'smooth' });
      } else {
        window.scrollTo({ top: 0, behavior: 'instant' });
      }
      // Notify client.js, storefront.js & shop.js to re-bind widgets inside the new <main>
      document.dispatchEvent(new CustomEvent('fi:navigated', { detail: { url: targetUrl.href } }));
    };

    try {
      if (typeof document.startViewTransition === 'function') {
        const vt = document.startViewTransition(applySwap);
        await vt.finished.catch(() => {});
      } else {
        applySwap();
      }
    } finally {
      if (mySeq === navSeq) hideProgress();
    }
  };

  // Debounced prefetch on hover/focus (respects Save-Data & slow connections)
  const onPrefetch = (e) => {
    if (!canPrefetch()) return;
    const a = e.target?.closest?.('a[href]');
    if (!isEligibleLink(a)) return;
    clearTimeout(prefetchTimer);
    prefetchTimer = setTimeout(() => fetchPageHtml(a.href), 65);
  };
  document.addEventListener('pointerenter', onPrefetch, true);
  document.addEventListener('focusin', onPrefetch, true);

  // Intercept left-clicks on eligible internal links | رهگیری کلیک عادی روی لینک‌های داخلی
  document.addEventListener('click', (e) => {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    const a = e.target?.closest?.('a[href]');
    if (!isEligibleLink(a)) return;
    if (a.href === location.href) return;
    e.preventDefault();
    navigate(a.href, true);
  });

  // Handle browser Back / Forward buttons cleanly | مدیریت دکمه‌های عقب و جلو مرورگر
  window.addEventListener('popstate', () => {
    navigate(location.href, false);
  });

  window.FastilieRouter = {
    navigate,
    isEligibleLink,
    normPath,
    stylesheetSig,
    clearCache: () => pageCache.clear(),
    cacheSize: () => pageCache.size,
  };
})();
