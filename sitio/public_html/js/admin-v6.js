'use strict';
(()=>{
 const boxes=id=>Array.from(document.querySelectorAll('input[name="elegidos[]"]')).filter(el=>el.getAttribute('form')===id);
 const update=id=>{const all=boxes(id),n=all.filter(x=>x.checked).length;const master=document.querySelector('[data-select-all="'+id+'"]');if(master){master.checked=n===all.length&&n>0;master.indeterminate=n>0&&n<all.length;}const count=document.querySelector('[data-selected="'+id+'"]');if(count)count.textContent=n+' seleccionados';const btn=document.querySelector('[data-notify="'+id+'"]');if(btn)btn.disabled=n===0;return n;};
 document.querySelectorAll('[data-select-all]').forEach(el=>{const id=el.dataset.selectAll;el.addEventListener('change',()=>{boxes(id).forEach(x=>x.checked=el.checked);update(id);});boxes(id).forEach(x=>x.addEventListener('change',()=>update(id)));update(id);});
 document.querySelectorAll('[data-notify]').forEach(el=>el.addEventListener('click',()=>{const id=el.dataset.notify,n=update(id),dialog=document.getElementById('dialog-'+id);if(!n||!dialog)return;dialog.querySelector('[data-recipient-count]').textContent=n+' destinatarios seleccionados';dialog.showModal();}));
 document.querySelectorAll('[data-close-dialog]').forEach(el=>el.addEventListener('click',()=>el.closest('dialog').close()));
 document.querySelectorAll('.v6-dialog form').forEach(f=>f.addEventListener('submit',ev=>{if(!update(f.id)){ev.preventDefault();f.closest('dialog').close();}}));
})();
