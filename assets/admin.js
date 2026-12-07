(() => {
 const $ = (s, r=document) => r.querySelector(s);
 const notice = $('#notice');
 const show = (msg, bad=false) => { if(!notice) return; notice.textContent=msg; notice.className='notice '+(bad?'error':'success'); };
 async function save(){
  const content={}; document.querySelectorAll('[data-field]').forEach(el=>content[el.dataset.field]=el.value);
  const seo={}; document.querySelectorAll('[data-seo]').forEach(el=>seo[el.dataset.seo]=el.value);
  const buttons=[$('#saveAll'),$('#saveBottom')].filter(Boolean); buttons.forEach(b=>{b.disabled=true;b.dataset.oldText=b.textContent;b.textContent='در حال ذخیره…';});
  try { const r=await fetch('../api/save.php',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':window.FASTILIE_CSRF},body:JSON.stringify({content,seo})}); const j=await r.json(); if(!r.ok||!j.ok) throw new Error(j.error||'ذخیره انجام نشد'); show('تغییرات با موفقیت ذخیره شد.'); }
  catch(e){show(e.message||'خطا در ارتباط با سرور',true);}
  finally{buttons.forEach(b=>{b.disabled=false;b.textContent=b.dataset.oldText||'ذخیره تغییرات';});}
 }
 $('#saveAll')?.addEventListener('click',save); $('#saveBottom')?.addEventListener('click',save);
 document.querySelectorAll('[data-upload]').forEach(input=>input.addEventListener('change',async()=>{
  const file=input.files?.[0]; if(!file)return; const fd=new FormData(); fd.append('key',input.dataset.upload); fd.append('file',file);
  const current=input.closest('.image-control')?.querySelector('.image-current');
  try { if(current)current.textContent='در حال بارگذاری…'; const r=await fetch('../api/upload.php',{method:'POST',headers:{'X-CSRF-Token':window.FASTILIE_CSRF},body:fd}); const j=await r.json(); if(!r.ok||!j.ok)throw new Error(j.error||'آپلود انجام نشد'); if(current)current.textContent=j.url; const preview=input.closest('.image-control')?.querySelector('.upload-preview'); if(preview){let img=preview.querySelector('img');if(!img){img=document.createElement('img');img.alt='پیش‌نمایش تصویر';preview.querySelector('.upload-placeholder')?.replaceWith(img);if(!preview.querySelector('.upload-meta'))preview.append(img);}img.src='../../'+j.url.replace(/^\//,'');img.style.display='block';const title=preview.querySelector('.upload-meta b');if(title)title.textContent='تصویر بارگذاری شده';} show('تصویر با موفقیت بارگذاری شد.'); }
  catch(e){if(current)current.textContent='بارگذاری ناموفق بود';show(e.message||'خطا در آپلود',true);} finally {input.value='';}
 }));
 const menu=$('#mobileMenu'),sidebar=$('#sidebar'); menu?.addEventListener('click',()=>sidebar?.classList.toggle('open'));
 sidebar?.querySelectorAll('a').forEach(a=>a.addEventListener('click',()=>{sidebar.classList.remove('open');sidebar.querySelectorAll('.side-link').forEach(x=>x.classList.remove('active'));a.classList.add('active');}));
})();
