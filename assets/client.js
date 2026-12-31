/* Fastilie automatic connector: mapping discovery + zero-code data-fi-form handler. */
(() => {
 const endpoint='/api/content.php';
 const formEndpoint='/modules/forms/api.php';
 let activeMods=null;
 const modOn=m=>!Array.isArray(activeMods)||activeMods.includes(m);
 const authForms=new Set(['register','login','profile','password','forgot','reset']);
 const safeUrl=v=>typeof v==='string' && /^(https?:|mailto:|tel:|#|\/|\.\.?\/)/i.test(v);
 const matchesPage=file=>{
  if(!file || typeof file!=='string')return true;
  const norm=file.replace(/^\/+/,'').toLowerCase();
  let path=(location.pathname||'/').replace(/^\/+/,'').toLowerCase();
  if(path===''||path.endsWith('/'))path+='index.html';
  if(norm===path)return true;
  if(norm===path+'.html'||norm===path.replace(/\/index\.html$/,'')+'.html')return true;
  if(path==='index.html'&&norm==='index.htm')return true;
  if(path.endsWith('/index.html')&&norm===path.slice(0,-1))return true;
  return false;
 };
 const sanitizePartialNodes=html=>{
  const doc=new DOMParser().parseFromString(String(html||''),'text/html');
  doc.body.querySelectorAll('script,iframe,object,embed,link,meta,base').forEach(n=>n.remove());
  doc.body.querySelectorAll('*').forEach(n=>{
   Array.from(n.attributes||[]).forEach(a=>{
    const name=a.name.toLowerCase();
    const val=(a.value||'').trim();
    if(name.startsWith('on'))n.removeAttribute(a.name);
    else if((name==='href'||name==='src'||name==='action'||name==='formaction') && /^(javascript|vbscript|data:text\/html)/i.test(val))n.removeAttribute(a.name);
   });
  });
  const frag=document.createDocumentFragment();
  Array.from(doc.body.childNodes).forEach(n=>frag.appendChild(document.importNode(n,true)));
  return frag;
 };
 // Zero-flicker sessionStorage cache for global header/footer partials | کش آنی هدر و فوتر مشترک
 const PARTIALS_CACHE_KEY='fi_partials_cache_v1';
 const applyPartials=(partials,saveCache=true)=>{
  if(!partials || typeof partials!=='object')return;
  if(saveCache){try{sessionStorage.setItem(PARTIALS_CACHE_KEY,JSON.stringify(partials));}catch(_){}}
  let injected=false;
  document.querySelectorAll('[data-fi-partial]').forEach(el=>{
   const slug=(el.getAttribute('data-fi-partial')||'').trim().toLowerCase();
   if(!slug || !Object.prototype.hasOwnProperty.call(partials,slug))return;
   const html=partials[slug];
   if(typeof html==='string'){el.replaceChildren(sanitizePartialNodes(html));injected=true;}
  });
  if(injected)bindForms();
 };
 const paintCachedPartials=()=>{
  try{
   const raw=sessionStorage.getItem(PARTIALS_CACHE_KEY);
   if(raw)applyPartials(JSON.parse(raw),false);
  }catch(_){}
 };
 const setMeta=(attr,key,val)=>{
  if(!val)return;
  let el=document.head.querySelector(`meta[${attr}="${key}"]`);
  if(!el){el=document.createElement('meta');el.setAttribute(attr,key);document.head.appendChild(el);}
  el.setAttribute('content',val);
 };
 const applyPageSeo=pageSeo=>{
  if(!pageSeo || typeof pageSeo!=='object')return;
  let p=(location.pathname||'/').replace(/index\.html?$/i,'');
  if(!p.startsWith('/'))p='/'+p;
  if(p!=='/'&&!p.endsWith('/'))p+='/';
  const meta=pageSeo[p]||pageSeo[p.replace(/\/$/,'')];
  if(!meta||typeof meta!=='object')return;
  if(meta.title)document.title=meta.title;
  if(meta.description)setMeta('name','description',meta.description);
  if(meta.og_title)setMeta('property','og:title',meta.og_title);
  if(meta.og_description)setMeta('property','og:description',meta.og_description);
  if(meta.og_image&&safeUrl(meta.og_image))setMeta('property','og:image',meta.og_image);
  if(meta.noindex)setMeta('name','robots','noindex,nofollow');
  if(meta.canonical&&safeUrl(meta.canonical)){
   let lnk=document.head.querySelector('link[rel="canonical"]');
   if(!lnk){lnk=document.createElement('link');lnk.rel='canonical';document.head.appendChild(lnk);}
   lnk.href=meta.canonical;
  }
 };
 const applyMaintenance=m=>{
  if(!m||!m.enabled) return;
  if(!m.is_admin){
   if(!location.pathname.includes('maintenance.php')) location.replace('/maintenance.php');
   return;
  }
  if(document.getElementById('fi-maint-admin-bar')) return;
  const bar=document.createElement('div');
  bar.id='fi-maint-admin-bar';
  bar.setAttribute('dir','rtl');
  bar.style.cssText='position:fixed;top:0;left:0;right:0;z-index:2147483647;background:#fff8eb;color:#9a5b08;border-bottom:1px solid #f6d899;padding:8px 16px;font:600 12px/1.6 Tahoma,sans-serif;display:flex;align-items:center;justify-content:center;gap:12px;box-shadow:0 2px 10px rgba(0,0,0,.08)';
  bar.innerHTML='<span>حالت تعمیر برای بازدیدکنندگان فعال است (شما به‌عنوان مدیر سایت را می‌بینید)</span><a href="/maintenance.php" target="_blank" style="background:#9a5b08;color:#fff;padding:3px 10px;border-radius:6px;text-decoration:none;font-size:11px">مشاهده صفحه تعمیر</a>';
  document.body.prepend(bar);
 };
 const applyTypography=t=>{
  if(!t||!t.mode||t.mode==='theme') return;
  let css='';
  let bodyFam='', headFam='';
  if(t.mode==='vazir'&&t.body_url){
   css+=`@font-face{font-family:'FiSiteFont';src:url('${t.body_url}') format('woff2');font-weight:400;font-display:swap;}`;
   if(t.bold_url) css+=`@font-face{font-family:'FiSiteFont';src:url('${t.bold_url}') format('woff2');font-weight:700;font-display:swap;}`;
   bodyFam="'FiSiteFont',Tahoma,sans-serif"; headFam=bodyFam;
  }else if(t.mode==='system'){
   bodyFam='Tahoma,system-ui,-apple-system,sans-serif'; headFam=bodyFam;
  }else if(t.mode==='custom'){
   if(t.body_url){css+=`@font-face{font-family:'FiSiteBody';src:url('${t.body_url}') format('${t.body_format||'woff2'}');font-weight:100 900;font-display:swap;}`; bodyFam="'FiSiteBody',Tahoma,sans-serif";}
   if(t.heading_url){css+=`@font-face{font-family:'FiSiteHead';src:url('${t.heading_url}') format('${t.heading_format||'woff2'}');font-weight:100 900;font-display:swap;}`; headFam="'FiSiteHead',"+(bodyFam||'Tahoma,sans-serif');}
   else headFam=bodyFam;
  }
  const sc=t.scope||'all';
  if(bodyFam&&(sc==='all'||sc==='body')) css+=`body,p,li,a,span,div,input,textarea,select,button,label,td,th,small,strong,b,nav,header,footer,section,article{font-family:${bodyFam}!important;}`;
  if(headFam&&(sc==='all'||sc==='headings')) css+=`h1,h2,h3,h4,h5,h6{font-family:${headFam}!important;}`;
  if(!css) return;
  let st=document.getElementById('fi-site-font');
  if(!st){st=document.createElement('style');st.id='fi-site-font';document.head.appendChild(st);}
  st.textContent=css;
 };
 const apply=data=>{
  if(Array.isArray(data.active_modules))activeMods=data.active_modules;
  applyMaintenance(data.maintenance);
  applyTypography(data.typography);
  applyPartials(data.partials);
  applyPageSeo(data.page_seo);
  const fav=data.images?.favicon;
  if(typeof fav==='string'&&safeUrl(fav)){
   const favUrl=fav+(fav.includes('?')?'&':'?')+'v='+encodeURIComponent(String(data.updated_at||'1'));
   let lnk=document.head.querySelector('link[rel="icon"],link[rel="shortcut icon"]');
   if(!lnk){lnk=document.createElement('link');lnk.rel='icon';document.head.appendChild(lnk);}
   lnk.href=favUrl;
   document.head.querySelectorAll('link[rel="shortcut icon"],link[rel="apple-touch-icon"]').forEach(l=>{l.href=favUrl;});
  } else if(!document.head.querySelector('link[rel="icon"],link[rel="shortcut icon"]')){
   const defLnk=document.createElement('link');defLnk.rel='icon';defLnk.type='image/svg+xml';defLnk.href='/assets/favicon.svg';
   document.head.appendChild(defLnk);
  }
  for(const item of (data.mapping||[])){
   if(!item || !item.key || !item.selector || !matchesPage(item.file))continue;
   let node=null;if(item.explicit_key){try{node=document.querySelector('[data-fi-key="'+String(item.key).replace(/"/g,'\\"')+'"]')}catch(_){}}if(!node){try{node=document.querySelector(item.selector)}catch(_){continue}}
   if(!node)continue;
   if(item.kind==='text' && Object.prototype.hasOwnProperty.call(data.content||{},item.key)){const nextVal=String(data.content[item.key]);if(node.textContent!==nextVal)node.textContent=nextVal;}
   if(item.kind==='image'){const value=data.images?.[item.key];if(typeof value==='string'&&safeUrl(value)&&node.getAttribute('src')!==value)node.setAttribute('src',value)}
   if(item.kind==='link'){const value=data.content?.[item.key];if(safeUrl(value)&&node.getAttribute('href')!==value)node.setAttribute('href',value)}
  }
  if(modOn('forms'))bindForms();
  if(modOn('reviews'))initReviewsWidgets();
  if(modOn('campaigns'))initCampaigns();
  window.Fastilie={data,refresh:load};
  document.dispatchEvent(new CustomEvent('fastilie:ready',{detail:data}));
 };
 const bindForms=()=>{
  if(!modOn('forms'))return;
  let autoIdx=0;
  document.querySelectorAll('form').forEach(form=>{
   if(!form.hasAttribute('data-fi-form')){
    const act=(form.getAttribute('action')||'').trim();
    const meth=(form.getAttribute('method')||'get').trim().toLowerCase();
    if(form.hasAttribute('data-fi-shop')||form.hasAttribute('data-fi-auth')||form.hasAttribute('data-fi-ignore-form'))return;
    if(act!==''&&act!=='#'&&!act.startsWith('#'))return;
    if(meth==='get'&&form.querySelector('input[type="search"],input[name="q"]'))return;
    autoIdx++;
    form.setAttribute('data-fi-form', form.id ? form.id.toLowerCase().replace(/[^a-z0-9_-]/g,'') || ('form-'+autoIdx) : (autoIdx===1?'contact':'form-'+autoIdx));
   }
  });
  document.querySelectorAll('form[data-fi-form]').forEach(form=>{
   const slug=(form.getAttribute('data-fi-form')||'').trim().toLowerCase();
   if(!slug || authForms.has(slug) || form.dataset.fiFormBound)return;
   form.dataset.fiFormBound='1';
   if(!form.querySelector('input[name="_fi_hp"]')){
    const hp=document.createElement('input');
    hp.type='text';hp.name='_fi_hp';hp.tabIndex=-1;hp.autocomplete='off';hp.setAttribute('aria-hidden','true');
    hp.style.cssText='position:absolute;left:-9999px;width:1px;height:1px;opacity:0;pointer-events:none';
    form.appendChild(hp);
   }
   form.addEventListener('submit',async e=>{
    e.preventDefault();
    const btn=form.querySelector('button[type="submit"],input[type="submit"]');
    const prevText=btn?(btn.tagName==='INPUT'?btn.value:btn.textContent):'';
    if(btn)btn.disabled=true;
    let box=form.querySelector('[data-fi-form-status]');
    if(!box){
     box=document.createElement('div');
     box.setAttribute('data-fi-form-status','');
     box.style.cssText='margin-top:10px;font-size:13px;line-height:1.6';
     form.appendChild(box);
    }
    const fields={};
    new FormData(form).forEach((v,k)=>{
     if(typeof v!=='string')return;
     if(Object.prototype.hasOwnProperty.call(fields,k))fields[k]=Array.isArray(fields[k])?[...fields[k],v]:[fields[k],v];
     else fields[k]=v;
    });
    const hpVal=typeof fields._fi_hp==='string'?fields._fi_hp:'';
    delete fields._fi_hp;
    try{
     const r=await fetch(formEndpoint,{
      method:'POST',
      headers:{'Content-Type':'application/json'},
      body:JSON.stringify({action:'submit',form:slug,page:location.pathname||'/',_fi_hp:hpVal,fields})
     });
     const j=await r.json();
     if(!r.ok||!j.ok)throw new Error(j.message||j.error||'ارسال فرم ناموفق بود');
     box.textContent=j.message||'پیام شما با موفقیت ثبت شد.';
     box.dataset.fiState='success';
     box.style.color='#186a3b';
     form.reset();
    }catch(err){
     box.textContent=err.message||'خطا در ارسال فرم';
     box.dataset.fiState='error';
     box.style.color='#9b1c1c';
    }finally{
     if(btn){btn.disabled=false;if(btn.tagName==='INPUT')btn.value=prevText;else btn.textContent=prevText;}
    }
   });
  });
 };
 async function load(){
  paintCachedPartials();
  try{const r=await fetch(endpoint,{credentials:'same-origin',cache:'no-store'});if(!r.ok)throw new Error('Fastilie API '+r.status);const data=await r.json();if(data.ok)apply(data)}catch(e){console.error('[Fastilie]',e)}
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',load,{once:true});else load();

  // Declarative zero-code Reviews & Ratings widget (<div data-fi-reviews="product:slug">)
  const initReviewsWidgets = () => {
    document.querySelectorAll('[data-fi-reviews]').forEach(async (box) => {
      if (box.dataset.fiRevInit) return;
      box.dataset.fiRevInit = '1';
      const spec = (box.getAttribute('data-fi-reviews') || '').split(':');
      const targetType = spec[0] === 'post' ? 'post' : 'product';
      const targetId = (spec[1] || '').trim();
      if (!targetId) return;
      try {
        const r = await fetch(`/modules/reviews/api.php?target_type=${encodeURIComponent(targetType)}&target_id=${encodeURIComponent(targetId)}`, { cache: 'no-store' });
        const j = await r.json();
        box.innerHTML = '';
        const head = document.createElement('div');
        head.className = 'fi-reviews-summary';
        head.textContent = j.count ? `امتیاز ${j.avg_rating} از ۵ (${j.count} دیدگاه)` : 'هنوز دیدگاهی ثبت نشده است.';
        box.appendChild(head);
        const fmtRevDate = (iso) => {
          if (!iso) return '';
          try {
            const dt = new Date(iso);
            if (Number.isNaN(dt.getTime())) return '';
            return new Intl.DateTimeFormat('fa-IR', { year: 'numeric', month: 'long', day: 'numeric' }).format(dt);
          } catch (_) {
            return String(iso).slice(0, 10);
          }
        };
        (j.items || []).forEach((it) => {
          const card = document.createElement('article');
          card.className = 'fi-review-item';
          const h = document.createElement('strong');
          h.textContent = `${it.author_name}${it.verified_buyer ? ' (خریدار واقعی ✓)' : ''}${it.rating ? ' ★ ' + it.rating + '/5' : ''}`;
          card.appendChild(h);
          const createdTxt = fmtRevDate(it.created_at);
          if (createdTxt) {
            const tm = document.createElement('time');
            tm.className = 'fi-review-date';
            tm.dateTime = String(it.created_at || '');
            tm.style.cssText = 'display:block;font-size:12px;opacity:.72;margin:2px 0 6px;';
            tm.textContent = createdTxt;
            card.appendChild(tm);
          }
          const p = document.createElement('p');
          p.textContent = it.body;
          card.appendChild(p);
          if (it.admin_reply) {
            const rp = document.createElement('div');
            rp.className = 'fi-review-reply';
            const rpTxt = document.createElement('span');
            rpTxt.textContent = 'پاسخ مدیریت: ' + it.admin_reply;
            rp.appendChild(rpTxt);
            const replyDateTxt = fmtRevDate(it.reply_at);
            if (replyDateTxt) {
              const rtm = document.createElement('time');
              rtm.className = 'fi-review-reply-date';
              rtm.dateTime = String(it.reply_at || '');
              rtm.style.cssText = 'display:block;font-size:11px;opacity:.7;margin-top:4px;';
              rtm.textContent = replyDateTxt;
              rp.appendChild(rtm);
            }
            card.appendChild(rp);
          }
          box.appendChild(card);
        });
      } catch (_) {}
    });
  };
  // Reviews initialized from apply(data) after active_modules check

  // Declarative zero-code Banners, Hero Sliders, Announcement Bars & Popups (<div data-fi-banner="hero-slider">)
  const initCampaigns = async () => {
    try {
      const r = await fetch('/modules/campaigns/api.php?action=active', { cache: 'no-store' });
      if (!r.ok) return;
      const j = await r.json();
      if (!j.ok || !Array.isArray(j.items) || !j.items.length) return;
      const items = j.items;
      const trackClick = (id) => {
        try {
          const body = JSON.stringify({ action: 'click', id });
          if (navigator.sendBeacon) {
            navigator.sendBeacon('/modules/campaigns/api.php', new Blob([body], { type: 'application/json' }));
          } else {
            fetch('/modules/campaigns/api.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body, keepalive: true }).catch(() => {});
          }
        } catch (_) {}
      };
      const buildPicture = (it) => {
        if (!it.image_desktop && !it.image_mobile) return null;
        const pic = document.createElement('picture');
        if (it.image_mobile && safeUrl(it.image_mobile)) {
          const srcEl = document.createElement('source');
          srcEl.media = '(max-width: 768px)';
          srcEl.srcset = it.image_mobile;
          pic.appendChild(srcEl);
        }
        const img = document.createElement('img');
        const mainSrc = (it.image_desktop && safeUrl(it.image_desktop)) ? it.image_desktop : it.image_mobile;
        if (!mainSrc || !safeUrl(mainSrc)) return null;
        img.src = mainSrc;
        img.alt = it.title || '';
        img.style.cssText = 'width:100%;height:auto;display:block;object-fit:cover;border-radius:12px';
        pic.appendChild(img);
        return pic;
      };
      const buildSlide = (it) => {
        const card = document.createElement('div');
        card.className = 'fi-banner-slide';
        card.style.cssText = `position:relative;overflow:hidden;border-radius:12px;background:${it.bg_color || '#7654e8'};color:${it.text_color || '#fff'}`;
        const pic = buildPicture(it);
        if (pic) card.appendChild(pic);
        const body = document.createElement('div');
        body.className = 'fi-banner-content';
        body.style.cssText = pic ? 'position:absolute;inset:0;display:flex;flex-direction:column;justify-content:center;padding:24px;background:linear-gradient(90deg,rgba(0,0,0,.08),rgba(0,0,0,.55))' : 'padding:20px 24px';
        if (it.badge) {
          const b = document.createElement('span');
          b.className = 'fi-banner-badge';
          b.textContent = it.badge;
          b.style.cssText = 'display:inline-block;align-self:flex-start;background:rgba(255,255,255,.22);padding:3px 10px;border-radius:999px;font-size:12px;margin-bottom:8px';
          body.appendChild(b);
        }
        const h = document.createElement('strong');
        h.className = 'fi-banner-title';
        h.textContent = it.title || '';
        h.style.cssText = 'font-size:20px;line-height:1.4;margin-bottom:6px';
        body.appendChild(h);
        if (it.subtitle) {
          const p = document.createElement('p');
          p.className = 'fi-banner-subtitle';
          p.textContent = it.subtitle;
          p.style.cssText = 'margin:0 0 12px;font-size:14px;opacity:.92';
          body.appendChild(p);
        }
        if (it.cta_url && safeUrl(it.cta_url)) {
          const a = document.createElement('a');
          a.className = 'fi-banner-cta';
          a.href = it.cta_url;
          a.textContent = it.cta_text || 'مشاهده';
          a.style.cssText = 'display:inline-block;align-self:flex-start;padding:8px 16px;border-radius:8px;background:#fff;color:#1b1e2b;text-decoration:none;font-weight:700;font-size:13px';
          a.addEventListener('click', () => trackClick(it.id));
          body.appendChild(a);
        }
        card.appendChild(body);
        return card;
      };

      const renderedPlacements = new Set();
      document.querySelectorAll('[data-fi-banner]').forEach((box) => {
        if (box.dataset.fiBannerInit) return;
        box.dataset.fiBannerInit = '1';
        const slot = (box.getAttribute('data-fi-banner') || '').trim().toLowerCase();
        if (!slot) return;
        const matched = items.filter((it) => it.placement === slot);
        if (!matched.length) return;
        renderedPlacements.add(slot);
        box.innerHTML = '';
        if (matched.length === 1) {
          box.appendChild(buildSlide(matched[0]));
          return;
        }
        let idx = 0;
        const slides = matched.map((it, i) => {
          const s = buildSlide(it);
          s.style.display = i === 0 ? 'block' : 'none';
          box.appendChild(s);
          return s;
        });
        const nav = document.createElement('div');
        nav.style.cssText = 'display:flex;justify-content:center;gap:6px;margin-top:8px';
        const show = (n) => {
          idx = (n + slides.length) % slides.length;
          slides.forEach((s, i) => { s.style.display = i === idx ? 'block' : 'none'; });
          dots.forEach((d, i) => { d.style.opacity = i === idx ? '1' : '.35'; });
        };
        const dots = slides.map((_, i) => {
          const d = document.createElement('button');
          d.type = 'button';
          d.setAttribute('aria-label', `اسلاید ${i + 1}`);
          d.style.cssText = `width:9px;height:9px;border-radius:50%;border:0;background:#7654e8;cursor:pointer;opacity:${i === 0 ? '1' : '.35'}`;
          d.addEventListener('click', () => show(i));
          nav.appendChild(d);
          return d;
        });
        box.appendChild(nav);
        setInterval(() => show(idx + 1), 6000);
      });

      const ann = items.find((it) => it.kind === 'announcement' && !renderedPlacements.has(it.placement));
      if (ann && !sessionStorage.getItem('fi_cmp_dismiss_' + ann.id) && !document.querySelector('[data-fi-auto-announcement]')) {
        const bar = document.createElement('div');
        bar.setAttribute('data-fi-auto-announcement', ann.id);
        bar.style.cssText = `background:${ann.bg_color || '#7654e8'};color:${ann.text_color || '#fff'};padding:9px 16px;font-size:13px;display:flex;justify-content:center;align-items:center;gap:12px;flex-wrap:wrap;text-align:center;position:relative;z-index:9990`;
        const txt = document.createElement('span');
        txt.textContent = ann.title + (ann.subtitle ? ' — ' + ann.subtitle : '');
        bar.appendChild(txt);
        if (ann.cta_url && safeUrl(ann.cta_url)) {
          const a = document.createElement('a');
          a.href = ann.cta_url;
          a.textContent = ann.cta_text || 'مشاهده';
          a.style.cssText = 'color:inherit;font-weight:700;text-decoration:underline';
          a.addEventListener('click', () => trackClick(ann.id));
          bar.appendChild(a);
        }
        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.textContent = '×';
        closeBtn.setAttribute('aria-label', 'بستن');
        closeBtn.style.cssText = 'background:transparent;border:0;color:inherit;font-size:18px;cursor:pointer;line-height:1';
        closeBtn.addEventListener('click', () => { sessionStorage.setItem('fi_cmp_dismiss_' + ann.id, '1'); bar.remove(); });
        bar.appendChild(closeBtn);
        document.body.prepend(bar);
      }

      const pop = items.find((it) => it.kind === 'popup' && !renderedPlacements.has(it.placement));
      if (pop && !sessionStorage.getItem('fi_cmp_dismiss_' + pop.id) && !document.querySelector('[data-fi-auto-popup]')) {
        const ov = document.createElement('div');
        ov.setAttribute('data-fi-auto-popup', pop.id);
        ov.style.cssText = 'position:fixed;inset:0;background:rgba(15,18,32,.58);display:flex;align-items:center;justify-content:center;padding:16px;z-index:9995';
        const dlg = document.createElement('div');
        dlg.style.cssText = 'max-width:440px;width:100%;position:relative';
        const slide = buildSlide(pop);
        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.textContent = '×';
        closeBtn.setAttribute('aria-label', 'بستن');
        closeBtn.style.cssText = 'position:absolute;top:10px;left:10px;z-index:2;width:30px;height:30px;border-radius:50%;border:0;background:rgba(0,0,0,.55);color:#fff;font-size:18px;cursor:pointer';
        const dismiss = () => { sessionStorage.setItem('fi_cmp_dismiss_' + pop.id, '1'); ov.remove(); };
        closeBtn.addEventListener('click', dismiss);
        ov.addEventListener('click', (e) => { if (e.target === ov) dismiss(); });
        dlg.append(closeBtn, slide);
        ov.appendChild(dlg);
        document.body.appendChild(ov);
      }
    } catch (_) {}
  };
  // Campaigns initialized from apply(data) after active_modules check

  // Re-bind forms & reviews after Soft Router swaps <main> | اتصال مجدد فرم‌ها و دیدگاه‌ها پس از جابه‌جایی نرم
  document.addEventListener('fi:navigated', () => {
    if (modOn('forms')) bindForms();
    if (modOn('reviews')) initReviewsWidgets();
  });

})();
