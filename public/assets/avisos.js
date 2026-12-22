'use strict';
document.querySelectorAll('[data-tayta-avisos]').forEach(drop=>{
 const trigger=drop.querySelector('summary');
 if(!trigger)return;
 drop.addEventListener('keydown',event=>{
   if(event.key==='Escape'&&drop.open){event.preventDefault();event.stopPropagation();drop.open=false;trigger.focus();}
 });
 document.addEventListener('click',event=>{if(drop.open&&!drop.contains(event.target))drop.open=false;});
});