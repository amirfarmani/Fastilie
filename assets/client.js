/* Fastilie automatic connector: mapping is discovered and stored by the server. */
(() => {
 const endpoint='/api/content.php';
 const safeUrl=v=>typeof v==='string' && /^(https?:|mailto:|tel:|\/|\.\.?\/)/i.test(v);
 const apply=data=>{
  for(const item of (data.mapping||[])){
   if(!item || !item.key || !item.selector)continue;
   let node;try{node=document.querySelector(item.selector)}catch(_){continue}
   if(!node)continue;
   if(item.kind==='text' && Object.prototype.hasOwnProperty.call(data.content||{},item.key))node.textContent=String(data.content[item.key]);
   if(item.kind==='image'){const value=data.images?.[item.key];if(typeof value==='string'&&safeUrl(value))node.setAttribute('src',value)}
   if(item.kind==='link'){const value=data.content?.[item.key];if(safeUrl(value))node.setAttribute('href',value)}
  }
  window.Fastilie={data,refresh:load};
  document.dispatchEvent(new CustomEvent('fastilie:ready',{detail:data}));
 };
 async function load(){try{const r=await fetch(endpoint,{credentials:'same-origin',cache:'no-store'});if(!r.ok)throw new Error('Fastilie API '+r.status);const data=await r.json();if(data.ok)apply(data)}catch(e){console.error('[Fastilie]',e)}}
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',load,{once:true});else load();
})();
