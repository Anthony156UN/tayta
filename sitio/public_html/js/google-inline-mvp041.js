(()=>{
'use strict';
let sdkPromise;
function sdk(){
 if(window.google?.accounts?.id)return Promise.resolve(window.google.accounts.id);
 if(!sdkPromise)sdkPromise=new Promise((resolve,reject)=>{
  const script=document.createElement('script');script.src='https://accounts.google.com/gsi/client?hl=es';script.async=true;
  const timeout=setTimeout(()=>{script.remove();reject(new Error('Tiempo agotado'));},12000);
  script.onload=()=>{clearTimeout(timeout);window.google?.accounts?.id?resolve(window.google.accounts.id):reject(new Error('Google no disponible'));};
  script.onerror=()=>{clearTimeout(timeout);script.remove();reject(new Error('Google no disponible'));};document.head.append(script);
 }).catch(e=>{sdkPromise=null;throw e;});
 return sdkPromise;
}
function mount(nodes,next=''){
 let closed=false,submitted=false;
 const views=nodes.filter(Boolean).map(root=>{
  const divider=document.createElement('div');divider.className='tg-divider';divider.textContent='O continúa con';
  const slot=document.createElement('div');slot.className='tg-slot';
  const status=document.createElement('p');status.className='tg-message';status.setAttribute('role','status');status.textContent='Cargando acceso seguro…';
  const fallback=document.createElement('a');fallback.className='tg-fallback';fallback.href='/api/google.php?next='+encodeURIComponent(next);fallback.textContent='Abrir acceso alternativo con Google';fallback.hidden=true;
  root.replaceChildren(divider,slot,status,fallback);return {root,slot,status,fallback};
 });
 const update=(message,showFallback=false)=>views.forEach(v=>{v.status.textContent=message;v.fallback.hidden=!showFallback;});
 const fail=()=>{if(closed)return;views.forEach(v=>v.slot.replaceChildren());update('No se pudo cargar Google. Puedes usar tu contraseña o el acceso alternativo.',true);};
 const abort=new AbortController();
 (async()=>{
  try{
   const g=await sdk();if(closed)return;
   const response=await fetch('/api/google.php?init=1&next='+encodeURIComponent(next),{credentials:'same-origin',cache:'no-store',headers:{'X-Tayta-Google':'inline'},signal:abort.signal});
   const cfg=await response.json();if(closed)return;
   if(response.status===409&&cfg.error){update(cfg.error,true);return;}
   if(!response.ok||!cfg.client||!cfg.nonce||!cfg.csrf)throw new Error('Sesión no disponible');
   const issued=Date.now();
   g.initialize({client_id:cfg.client,nonce:cfg.nonce,ux_mode:'popup',auto_select:false,callback:r=>{
    if(closed||submitted||typeof r?.credential!=='string'||!r.credential)return;
    if(Date.now()-issued>9*60*1000){update('La sesión de Google venció. Cierra y vuelve a abrir el formulario, o usa el acceso alternativo.',true);return;}
    submitted=true;update('Verificando identidad…');
    const form=document.createElement('form');form.method='POST';form.action='/api/google.php';form.hidden=true;
    Object.entries({csrf:cfg.csrf,action:'google',intento:cfg.nonce,credential:r.credential}).forEach(([name,value])=>{const field=document.createElement('input');field.type='hidden';field.name=name;field.value=value;form.append(field);});
    document.body.append(form);form.submit();
   }});
   views.forEach(v=>g.renderButton(v.slot,{type:'standard',theme:'outline',size:'large',text:'continue_with',shape:'rectangular',locale:'es',width:Math.min(400,Math.max(200,Math.floor(v.root.clientWidth||300)))}));
   update('');
  }catch(e){if(!closed)fail();}
 })();
 return ()=>{closed=true;abort.abort();views.forEach(v=>v.root.replaceChildren());};
}
window.TaytaGoogleInline={mount};
function start(){const nodes=[...document.querySelectorAll('[data-tayta-google]')];if(nodes.length)mount(nodes,nodes[0].dataset.taytaGoogle||'');}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start,{once:true});else start();
})();
