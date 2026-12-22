'use strict';
document.querySelectorAll('.stars').forEach(group=>{const inputs=[...group.querySelectorAll('input')];const paint=()=>{const n=Number(inputs.find(i=>i.checked)?.value||0);inputs.forEach(i=>i.closest('label').classList.toggle('filled',Number(i.value)<=n));};group.addEventListener('change',paint);paint();});
const rating=document.querySelector('[data-auto-rating]');if(rating&&typeof HTMLDialogElement!=='undefined'){const id=rating.querySelector('[name=inscripcion]').value;let show=true;try{show=!sessionStorage.getItem('rating-dismissed-'+id);}catch{}if(show){const dialog=document.createElement('dialog');dialog.setAttribute('aria-label','Valora tu clase');const close=document.createElement('button');close.type='button';close.className='btn small';close.textContent='Más tarde';dialog.append(close);const placeholder=document.createComment('rating');rating.before(placeholder);dialog.append(rating);document.body.append(dialog);const dismiss=()=>{try{sessionStorage.setItem('rating-dismissed-'+id,'1');}catch{}placeholder.replaceWith(rating);dialog.remove();};close.addEventListener('click',()=>dialog.close());dialog.addEventListener('close',dismiss);dialog.showModal();}}
// Display total for a plan; server always recomputes using persisted tariff.
document.querySelectorAll('[data-qty]').forEach(q=>{const a=q.form?.querySelector('[data-amount]');if(!a)return;q.addEventListener('change',()=>{const n=Number(q.value);if(Number.isInteger(n)&&n>=1&&n<=Number(q.max))a.value=(n*Number(q.dataset.unit)/100).toFixed(2);});});
// A class access page follows the server lifecycle without trying to control Meet.
const watch=document.querySelector('[data-watch-class]');if(watch){let busy=false;const checkClass=async()=>{if(document.hidden||busy)return;busy=true;try{const r=await fetch('?r=estado_clase_alumno&id='+encodeURIComponent(watch.dataset.watchClass),{cache:'no-store',credentials:'same-origin'});if(r.ok&&(await r.json()).cerrada)location.assign('?r=mis_clases');}catch{}finally{busy=false;}};document.addEventListener('visibilitychange',checkClass);window.addEventListener('focus',checkClass);setInterval(checkClass,30000);}
document.documentElement.classList.add('js');const navButton=document.querySelector('.navtoggle');if(navButton){navButton.addEventListener('click',()=>{const nav=document.getElementById('mainnav');const open=nav.classList.toggle('open');navButton.setAttribute('aria-expanded',String(open));});}
const interests=[...document.querySelectorAll('input[name="intereses[]"]')];function limitInterests(){const n=interests.filter(x=>x.checked).length;interests.forEach(x=>{x.disabled=n>=3&&!x.checked;});}if(interests.length){interests.forEach(x=>x.addEventListener('change',limitInterests));limitInterests();}

// Keep the mobile menu keyboard focus predictable; Escape returns to its opener.
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&navButton){const nav=document.getElementById('mainnav');if(nav?.classList.contains('open')){nav.classList.remove('open');navButton.setAttribute('aria-expanded','false');navButton.focus();}}});

// Preview only the local profile file. The existing server upload remains authoritative.
document.querySelectorAll('[data-profile-preview]').forEach(form=>{
  const input=form.querySelector('input[name="foto"]');
  const box=form.querySelector('[data-profile-preview-box]');
  const image=form.querySelector('[data-profile-preview-image]');
  const status=form.querySelector('[data-profile-preview-status]');
  if(!input||!box||!image||!status||typeof FileReader==='undefined')return;
  let version=0;
  let active=null;
  const announce=text=>{status.textContent=text;status.hidden=!text;};
  const clear=()=>{
    version++;
    if(active?.readyState===1)active.abort();
    active=null;
    box.hidden=true;
    image.removeAttribute('src');
    announce('');
    return version;
  };
  input.addEventListener('change',()=>{
    const ticket=clear(), file=input.files?.[0];
    if(!file)return;
    if(!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size<1||file.size>2097152){
      announce('Elige una imagen JPG, PNG o WebP de hasta 2 MB.');
      return;
    }
    const reader=new FileReader();
    active=reader;
    const unreadable=()=>{if(ticket===version)announce('No se pudo mostrar la imagen. Elige otra fotografía.');};
    reader.addEventListener('error',unreadable);
    reader.addEventListener('load',()=>{
      if(ticket!==version)return;
      active=null;
      const data=reader.result;
      if(typeof data!=='string'||!/^data:image\/(?:jpeg|png|webp);base64,/i.test(data)){unreadable();return;}
      const decoded=new Image();
      decoded.addEventListener('error',unreadable);
      decoded.addEventListener('load',()=>{
        if(ticket!==version)return;
        image.src=data;
        box.hidden=false;
        announce('Vista previa. La foto se cambia al guardar.');
      });
      decoded.src=data;
    });
    reader.readAsDataURL(file);
  });
  form.addEventListener('reset',clear);
});


const announcementVisitKey='tayta.announcements.visit.v2';
const announcementVisit=document.body.dataset.taytaVisit;
const announcementNavigation=performance.getEntriesByType('navigation')[0]?.type;
let seenAnnouncement=false;
if(announcementVisit){
  try{
    const old=JSON.parse(sessionStorage.getItem(announcementVisitKey)||'null');
    const isNew=announcementNavigation!=='reload'&&announcementNavigation!=='back_forward'&&announcementVisit==='entry';
    const isStale=announcementVisit==='unknown'&&(!old||Date.now()-old.time>30*60*1000);
    seenAnnouncement=!isNew&&!isStale&&old?.seen===true;
    sessionStorage.setItem(announcementVisitKey,JSON.stringify({seen:seenAnnouncement,time:Date.now()}));
  }catch{
    seenAnnouncement=announcementVisit==='internal'||announcementNavigation==='reload'||announcementNavigation==='back_forward';
  }
}
document.querySelectorAll('[data-announcement-modal]').forEach(dialog=>{
  const launcher=dialog.parentElement.querySelector('[data-announcement-open]');
  const close=dialog.querySelector('[data-announcement-close]');
  if(!launcher||!close||typeof dialog.showModal!=='function')return;
  launcher.hidden=false;
  const open=()=>{if(!dialog.open)dialog.showModal();};
  launcher.addEventListener('click',open);
  close.addEventListener('click',()=>dialog.close());
  dialog.addEventListener('close',()=>launcher.focus({preventScroll:true}));
  dialog.addEventListener('click',event=>{if(event.target===dialog)dialog.close();});
  const seen=()=>{
    seenAnnouncement=true;
    try{sessionStorage.setItem(announcementVisitKey,JSON.stringify({seen:true,time:Date.now()}));}catch{}
  };
  const autoOpen=()=>{
    if(seenAnnouncement)return;
    open();
    seen();
  };
  launcher.addEventListener('click',seen);
  const firstDialog=document.querySelector('dialog[open]');
  if(firstDialog)firstDialog.addEventListener('close',autoOpen,{once:true});
  else autoOpen();
  window.addEventListener('pagehide',()=>{if(dialog.open)dialog.close();},{once:true});
});