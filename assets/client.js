/* Fastilie frontend connector. Use data-fastilie="field_key" on elements. */
(() => {
 const script=document.currentScript;
 const endpoint=script?.dataset.endpoint || '/fastilie/api/content.php';
 const apply=(data)=>{
  document.querySelectorAll('[data-fastilie]').forEach(el=>{
   const key=el.getAttribute('data-fastilie'); const value=data.content?.[key];
   if(value===undefined||value===null)return;
   el.textContent=String(value);
  });
  document.querySelectorAll('[data-fastilie-src]').forEach(el=>{
   const key=el.getAttribute('data-fastilie-src'); const value=data.images?.[key];
   if(typeof value==='string' && value.startsWith('/')) el.setAttribute('src',value);
  });
  document.querySelectorAll('[data-fastilie-href]').forEach(el=>{
   const key=el.getAttribute('data-fastilie-href'); const value=data.content?.[key];
   if(typeof value==='string' && /^(https?:|mailto:|tel:|\/)/i.test(value)) el.setAttribute('href',value);
  });
  window.Fastilie={data,refresh:load};
  document.dispatchEvent(new CustomEvent('fastilie:ready',{detail:data}));
 };
 async function load(){try{const r=await fetch(endpoint,{credentials:'same-origin',cache:'no-store'});if(!r.ok)throw new Error('Fastilie API '+r.status);const data=await r.json();if(data.ok)apply(data);}catch(e){console.error('[Fastilie]',e);}}
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',load,{once:true});else load();
})();
