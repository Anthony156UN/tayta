'use strict';
document.querySelectorAll('[data-tayta-info]').forEach(link=>{
 const dialog=document.getElementById('tayta-info-'+link.dataset.taytaInfo);
 if(!dialog||typeof dialog.showModal!=='function')return;
 const close=dialog.querySelector('[data-tayta-info-close]');
 if(!close)return;
 link.addEventListener('click',event=>{
   if(event.defaultPrevented||event.button!==0||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;
   event.preventDefault(); if(!dialog.open)dialog.showModal();close.focus();
 });
 close.addEventListener('click',()=>dialog.close());
 dialog.addEventListener('close',()=>link.focus());
});